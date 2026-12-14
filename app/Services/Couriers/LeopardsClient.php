<?php

namespace App\Services\Couriers;

use App\Models\Integration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Leopards Courier merchant API (Pakistan): city list, packet booking and
 * tracking. Credentials live encrypted on the "leopards" Integration row,
 * entered per install under Settings > Ecommerce > Shipping, so every WSRetail customer uses
 * their own Leopards account.
 *
 * Leopards' public docs are thin; field names follow their merchant API
 * as used by existing client libraries. Responses are read defensively
 * (status 1 = success, otherwise "error"), and every failure surfaces as
 * a CourierException with a readable message - never a crash.
 */
class LeopardsClient
{
    public const PRODUCTION_URL = 'https://merchantapi.leopardscourier.com/api/';
    public const STAGING_URL = 'https://merchantapistaging.leopardscourier.com/api/';

    public const PLATFORM = 'leopards';

    public function __construct(private array $credentials)
    {
    }

    /** The client for this install's connected account, or null. */
    public static function connected(): ?self
    {
        // Not in this install's license: behaves as not connected, so the
        // order page, booking and the tracking command all stand down.
        if (!\App\Support\Modules::enabled('courier')) {
            return null;
        }

        $integration = Integration::where('platform', self::PLATFORM)->first();

        if (!$integration || !$integration->isConnected() || empty($integration->credentials['api_key'])) {
            return null;
        }

        return new self($integration->credentials);
    }

    public function isTestMode(): bool
    {
        return (bool) ($this->credentials['test_mode'] ?? false);
    }

    public function defaultWeightGrams(): int
    {
        $grams = (int) ($this->credentials['default_weight_grams'] ?? 0);

        return $grams > 0 ? $grams : 500;
    }

    /**
     * All Leopards cities as [['id' => '789', 'name' => 'Lahore'], ...],
     * sorted by name and cached for a day (the list rarely changes).
     */
    public function cities(bool $fresh = false): array
    {
        $key = 'leopards.cities.' . ($this->isTestMode() ? 'staging' : 'live') . '.' . md5((string) $this->credentials['api_key']);

        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addDay(), function () {
            $data = $this->call('get', 'getAllCities', []);

            $cities = [];
            foreach ((array) ($data['city_list'] ?? []) as $city) {
                if (!is_array($city)) {
                    continue;
                }
                $id = $city['id'] ?? $city['city_id'] ?? null;
                $name = $city['name'] ?? $city['city_name'] ?? null;
                if ($id !== null && $name !== null && $name !== '') {
                    $cities[] = ['id' => (string) $id, 'name' => trim((string) $name)];
                }
            }

            if ($cities === []) {
                throw new CourierException('Leopards returned an empty city list.');
            }

            usort($cities, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

            return $cities;
        });
    }

    /** Best-effort match of a free-text city (from checkout) to a Leopards city id. */
    public function matchCityId(?string $city): ?string
    {
        $needle = strtolower(trim((string) $city));
        if ($needle === '') {
            return null;
        }

        try {
            foreach ($this->cities() as $c) {
                if (strtolower($c['name']) === $needle) {
                    return $c['id'];
                }
            }
        } catch (CourierException) {
            return null;
        }

        return null;
    }

    /**
     * Books one packet. $packet keys: weight_grams, pieces, cod_amount,
     * order_id, destination_city_id, consignee_name, consignee_phone,
     * consignee_phone_2, consignee_email, consignee_address,
     * special_instructions. Returns ['track_number' => ..., 'slip_url' => ...].
     */
    public function bookPacket(array $packet): array
    {
        $shipper = fn (string $key) => ($v = trim((string) ($this->credentials[$key] ?? ''))) !== '' ? $v : 'self';

        $data = $this->call('post', 'bookPacket', [
            'booked_packet_weight' => (int) $packet['weight_grams'],
            'booked_packet_no_piece' => (int) $packet['pieces'],
            'booked_packet_collect_amount' => (int) round((float) $packet['cod_amount']),
            'booked_packet_order_id' => (string) $packet['order_id'],
            'origin_city' => $shipper('origin_city'),
            'destination_city' => (string) $packet['destination_city_id'],
            'shipment_name_eng' => $shipper('shipper_name'),
            'shipment_email' => $shipper('shipper_email'),
            'shipment_phone' => $shipper('shipper_phone'),
            'shipment_address' => $shipper('shipper_address'),
            'consignment_name_eng' => (string) $packet['consignee_name'],
            'consignment_email' => ($packet['consignee_email'] ?? '') !== '' ? $packet['consignee_email'] : 'self',
            'consignment_phone' => (string) $packet['consignee_phone'],
            'consignment_phone_two' => (string) ($packet['consignee_phone_2'] ?? ''),
            'consignment_address' => (string) $packet['consignee_address'],
            'special_instructions' => ($packet['special_instructions'] ?? '') !== '' ? $packet['special_instructions'] : 'n/a',
        ]);

        $track = trim((string) ($data['track_number'] ?? ''));
        if ($track === '') {
            throw new CourierException('Leopards accepted the request but returned no tracking number.');
        }

        $slip = (string) ($data['slip_link'] ?? '');

        return [
            'track_number' => $track,
            // Only keep a real https link - it is rendered as an <a href>.
            'slip_url' => preg_match('#^https://#i', $slip) ? $slip : null,
        ];
    }

    /**
     * Current status per tracking number: ['LE123...' => 'Delivered', ...].
     * Numbers Leopards doesn't return are simply absent.
     */
    public function track(array $trackingNumbers): array
    {
        $numbers = array_values(array_filter(array_map('trim', $trackingNumbers)));
        if ($numbers === []) {
            return [];
        }

        $data = $this->call('get', 'trackBookedPacket', ['track_numbers' => implode(',', $numbers)]);

        $statuses = [];
        foreach ((array) ($data['packet_list'] ?? []) as $packet) {
            if (!is_array($packet)) {
                continue;
            }
            $number = trim((string) ($packet['track_number'] ?? $packet['booked_packet_cn'] ?? ''));
            $status = $packet['booked_packet_status'] ?? $packet['status'] ?? null;
            if ($number !== '' && is_scalar($status) && trim((string) $status) !== '') {
                $statuses[$number] = mb_substr(trim((string) $status), 0, 150);
            }
        }

        return $statuses;
    }

    private function call(string $method, string $endpoint, array $params): array
    {
        $url = ($this->isTestMode() ? self::STAGING_URL : self::PRODUCTION_URL) . $endpoint . '/format/json/';
        $params = ['api_key' => $this->credentials['api_key'] ?? '', 'api_password' => $this->credentials['api_password'] ?? ''] + $params;

        try {
            $request = Http::timeout(20)->acceptJson();
            $response = $method === 'post' ? $request->asForm()->post($url, $params) : $request->get($url, $params);
        } catch (\Throwable $e) {
            throw new CourierException('Could not reach Leopards: ' . $e->getMessage());
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw new CourierException('Leopards returned an unexpected response (HTTP ' . $response->status() . ').');
        }

        if ((string) ($data['status'] ?? '') !== '1') {
            throw new CourierException('Leopards: ' . $this->errorText($data['error'] ?? null, $response->status()));
        }

        return $data;
    }

    private function errorText(mixed $error, int $httpStatus): string
    {
        if (is_array($error)) {
            $error = implode('; ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $error));
        }

        $error = trim((string) $error);

        return $error !== '' ? mb_substr($error, 0, 500) : 'request failed (HTTP ' . $httpStatus . ').';
    }
}
