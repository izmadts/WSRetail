<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends storefront purchases to Meta's Conversions API from the server.
 *
 * The browser pixel loses a share of purchases to ad blockers and iOS
 * tracking limits; this server copy fills that gap. Both carry the same
 * event_id, which the storefront generates and sends with the order, so
 * Meta counts the purchase once.
 *
 * Off unless Settings > Ecommerce > Marketing has both a Pixel ID and an
 * access token. Never throws: a Meta outage or a bad token must not affect
 * the shopper's order, so failures are only logged.
 */
class MetaConversionsService
{
    public function isConfigured(): bool
    {
        return filled($this->pixelId()) && filled($this->accessToken());
    }

    /**
     * @param array $tracking From the storefront: event_id, event_source_url,
     *                        fbp, fbc. All optional.
     */
    public function sendPurchase(Sale $sale, array $tracking, ?string $clientIp, ?string $userAgent): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        try {
            $payload = ['data' => [$this->purchaseEvent($sale, $tracking, $clientIp, $userAgent)]];

            if (filled($code = Setting::get('marketing_meta_test_event_code'))) {
                $payload['test_event_code'] = $code;
            }

            $response = Http::timeout((int) config('services.meta.timeout', 5))
                ->asJson()
                ->post($this->endpoint(), $payload + ['access_token' => $this->accessToken()]);

            if ($response->failed()) {
                Log::warning('Meta Conversions API rejected a Purchase event.', [
                    'sale_id' => $sale->id,
                    'status' => $response->status(),
                    'error' => $response->json('error.message'),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Meta Conversions API call failed.', ['sale_id' => $sale->id, 'error' => $e->getMessage()]);
            return false;
        }
    }

    /** The event body, public so it can be checked without a network call. */
    public function purchaseEvent(Sale $sale, array $tracking, ?string $clientIp, ?string $userAgent): array
    {
        $sale->loadMissing('customer', 'items');
        $customer = $sale->customer;
        $address = is_array($sale->shipping_address) ? $sale->shipping_address : [];

        $name = trim((string) ($address['name'] ?? $customer?->name ?? ''));
        $nameParts = preg_split('/\s+/', $name, 2) ?: [];
        $phone = $this->normalizePhone($address['phone'] ?? $customer?->phone ?? null);
        $city = $address['city'] ?? $customer?->city ?? null;

        $userData = array_filter([
            'ph' => $this->hashed($phone),
            'fn' => $this->hashed($nameParts[0] ?? null),
            'ln' => $this->hashed($nameParts[1] ?? null),
            'ct' => $this->hashed($city ? preg_replace('/[^a-z]/', '', mb_strtolower($city)) : null),
            'country' => $this->hashed('pk'),
            'external_id' => $customer ? $this->hashed((string) $customer->id) : null,
            'client_ip_address' => $clientIp,
            'client_user_agent' => $userAgent,
            'fbp' => $this->cleanCookie($tracking['fbp'] ?? null),
            'fbc' => $this->cleanCookie($tracking['fbc'] ?? null),
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);

        $contents = $sale->items->map(fn ($item) => [
            'id' => (string) ($item->product_variant_id ? "{$item->product_id}-{$item->product_variant_id}" : $item->product_id),
            'quantity' => (float) $item->quantity,
            'item_price' => (float) $item->unit_price,
        ])->values()->all();

        return array_filter([
            'event_name' => 'Purchase',
            'event_time' => ($sale->created_at ?? now())->getTimestamp(),
            'event_id' => $this->eventId($sale, $tracking),
            'action_source' => 'website',
            'event_source_url' => $this->cleanUrl($tracking['event_source_url'] ?? null),
            'user_data' => $userData,
            'custom_data' => [
                'currency' => Setting::get('currency_code', 'PKR'),
                'value' => (float) $sale->total_amount,
                'order_id' => $sale->invoice_no,
                'content_type' => 'product',
                'content_ids' => array_column($contents, 'id'),
                'contents' => $contents,
                'num_items' => (int) array_sum(array_column($contents, 'quantity')),
            ],
        ], fn ($v) => $v !== null);
    }

    /** Pakistani numbers to 92XXXXXXXXXX; other digits passed through. */
    public function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0092')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '03') && strlen($digits) === 11) {
            $digits = '92' . substr($digits, 1);
        } elseif (str_starts_with($digits, '3') && strlen($digits) === 10) {
            $digits = '92' . $digits;
        }

        return $digits;
    }

    private function eventId(Sale $sale, array $tracking): string
    {
        $id = (string) ($tracking['event_id'] ?? '');

        // The storefront's id lets Meta match this with the browser event;
        // without one, a stable per-order id still prevents double counts
        // if this is ever re-sent.
        return preg_match('/^[A-Za-z0-9_.:-]{8,100}$/', $id) ? $id : 'order-' . $sale->id;
    }

    private function hashed(?string $value): ?array
    {
        $value = trim(mb_strtolower((string) $value));
        return $value === '' ? null : [hash('sha256', $value)];
    }

    /** _fbp / _fbc look like fb.1.1700000000000.123; reject anything else. */
    private function cleanCookie(?string $value): ?string
    {
        return is_string($value) && preg_match('/^fb\.\d\.\d+\.\S{1,500}$/', $value) ? $value : null;
    }

    private function cleanUrl(?string $url): ?string
    {
        return is_string($url) && preg_match('#^https?://#i', $url) && strlen($url) <= 1000 ? $url : null;
    }

    private function endpoint(): string
    {
        return sprintf('https://graph.facebook.com/%s/%s/events', config('services.meta.graph_version', 'v24.0'), $this->pixelId());
    }

    private function pixelId(): ?string
    {
        return Setting::get('marketing_meta_pixel_id') ?: null;
    }

    private function accessToken(): ?string
    {
        $stored = Setting::get('marketing_meta_capi_token');
        if (blank($stored)) {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable $e) {
            // APP_KEY changed since the token was saved: treat as not set.
            return null;
        }
    }
}
