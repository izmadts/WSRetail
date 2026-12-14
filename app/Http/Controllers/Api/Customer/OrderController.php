<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\Sale;
use App\Models\Product;
use App\Models\Setting;
use App\Http\Resources\Api\SaleResource;
use App\Services\MetaConversionsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OrderController extends ApiController
{
    /**
     * Orders placed here are plain Sale rows (source=customer_app,
     * status=draft) - the same model/table/reports the admin already
     * uses, not a separate "order" concept. Nothing is deducted or posted
     * to the ledger at this point: SaleService::applyStockAndAccounting
     * no-ops for any status other than confirmed/paid, so a draft sale has
     * zero stock/accounting effect until an admin confirms it (POST
     * /admin/sales/{id}/confirm).
     */
    public function index(Request $request)
    {
        $query = Sale::where('customer_id', $this->customer()->id)
            ->with('items.product', 'items.variant')
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $sales = $query->paginate($request->input('per_page', 20));

        return $this->paginated($sales, fn ($s) => new SaleResource($s));
    }

    public function show($id)
    {
        $sale = Sale::where('customer_id', $this->customer()->id)
            ->with('items.product', 'items.variant', 'payments', 'activeShipment')
            ->find($id);

        if (!$sale) {
            return $this->error('Order not found.', 404);
        }

        return $this->success(new SaleResource($sale));
    }

    /**
     * The customer/storefront API is a retail-only channel, full stop -
     * not conditional on customer_group. A customer's customer_group still
     * exists and still defaults to Retail at /connect (useful for
     * reporting/reconciliation elsewhere in WSRetail), but this endpoint
     * set never consults it: every order here prices and filters against
     * sale_price/is_retail, regardless of what an admin later sets that
     * field to for other purposes.
     */
    private function resolveChannel()
    {
        return [
            'price_field' => 'sale_price',
            'availability_flag' => 'is_retail',
            'label' => 'retail',
        ];
    }

    /**
     * Settings > Ecommerce > Shipping: a single flat rate, waived once the
     * order subtotal reaches the free-shipping threshold (0/blank
     * threshold = never free). Admin-created sales (POS/manual) never call
     * this - shipping only applies to storefront checkout.
     */
    private function calculateShipping(float $subTotal): float
    {
        $threshold = Setting::get('shipping_free_threshold', '');
        if ($threshold !== '' && $threshold !== null && $subTotal >= (float) $threshold) {
            return 0.0;
        }

        return (float) Setting::get('shipping_flat_rate', 0);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'sale_date' => 'required|date',
            'payment_term' => 'required|in:cash,credit',
            // The checkout method the shopper picked (e.g. "Cash on
            // Delivery", "Card") - free text, not an accounting field.
            // Distinct from payment_term, which only classifies cash-vs-
            // credit for the ledger.
            'payment_method' => 'nullable|string|max:100',
            // The term the shopper is REQUESTING for a credit order - not
            // an approval. It only sets this order's own due_date (how long
            // until admin expects to be paid); it never touches the
            // customer's own credit_limit/credit_days, which stay an
            // admin-only policy field (see Customer::$fillable / the admin
            // customer edit form) precisely so a shopper can't self-grant
            // their own credit. Admin sees the requested due date on the
            // pending-confirmation screen and confirms/rejects accordingly.
            'credit_days' => 'required_if:payment_term,credit|nullable|integer|in:7,15,30',
            'notes' => 'nullable|string',
            // Optional - a shopper checking out with a different ship-to
            // than their saved profile address. Stored as a point-in-time
            // snapshot on the order, same shape used for imported orders
            // (see IntegrationImportService), not written back to the
            // Customer's own saved address.
            'shipping_address' => 'nullable|array',
            'shipping_address.name' => 'nullable|string|max:255',
            'shipping_address.address_1' => 'nullable|string|max:255',
            'shipping_address.address_2' => 'nullable|string|max:255',
            'shipping_address.city' => 'nullable|string|max:100',
            'shipping_address.state' => 'nullable|string|max:100',
            'shipping_address.postcode' => 'nullable|string|max:20',
            'shipping_address.country' => 'nullable|string|max:100',
            'shipping_address.phone' => 'nullable|string|max:50',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            // Required for a variant product (it has no price/stock of its
            // own), refused for a plain one - checked per line below.
            'items.*.product_variant_id' => 'nullable|integer',
            // Optional ad-tracking context from the storefront, used only to
            // report the purchase to Meta's Conversions API (see
            // MetaConversionsService). Never stored on the order.
            'tracking' => 'nullable|array',
            'tracking.event_id' => 'nullable|string|max:100',
            'tracking.event_source_url' => 'nullable|string|max:1000',
            'tracking.fbp' => 'nullable|string|max:500',
            'tracking.fbc' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }

        $validated = $validator->validated();
        $channel = $this->resolveChannel();
        $customer = $this->customer();

        // Price is resolved server-side from the product record, never
        // trusted from the app.
        $itemsData = [];
        $subTotal = 0;

        foreach ($validated['items'] as $line) {
            $product = Product::find($line['product_id']);

            if (!$product || !$product->is_active) {
                return $this->error("Product #{$line['product_id']} is not available.", 422);
            }

            if (!$product->{$channel['availability_flag']}) {
                return $this->error("\"{$product->name}\" is not available for {$channel['label']} orders.", 422);
            }

            // A variant product's price and stock live on the chosen variant
            // (its own columns are unused), so the line must name one.
            $variant = null;
            $variantId = $line['product_variant_id'] ?? null;
            if ($product->has_variants) {
                if (!$variantId) {
                    return $this->error("Please choose an option (e.g. size or color) for \"{$product->name}\".", 422);
                }
                $variant = $product->variants()->where('id', $variantId)->where('is_active', true)->first();
                if (!$variant) {
                    return $this->error("The chosen option of \"{$product->name}\" is not available.", 422);
                }
            } elseif ($variantId) {
                return $this->error("\"{$product->name}\" has no options to choose from.", 422);
            }

            $stockSource = $variant ?? $product;
            $name = $variant ? "{$product->name} ({$variant->label})" : $product->name;

            if ((float) $line['quantity'] > (float) $stockSource->current_stock && Setting::get('storefront_allow_backorders', '0') !== '1') {
                return $this->error("Only " . (float) $stockSource->current_stock . " of \"{$name}\" is currently in stock.", 422);
            }

            $unitPrice = (float) ($channel['price_field'] === 'wholesale_price' ? $stockSource->wholesale_price : $stockSource->sale_price);

            // Never let a line through at Rs 0 because a price is missing.
            if ($unitPrice <= 0) {
                return $this->error("\"{$name}\" has no price yet and can't be ordered online.", 422);
            }

            $totalPrice = round($unitPrice * (float) $line['quantity'], 2);
            $subTotal += $totalPrice;

            $itemsData[] = [
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'quantity' => $line['quantity'],
                'unit_price' => $unitPrice,
                'discount' => 0,
                'tax' => 0,
                'total_price' => $totalPrice,
            ];
        }

        $shippingCost = $this->calculateShipping($subTotal);
        $total = $subTotal + $shippingCost;

        // Online Order Desk: link the order to a normalised phone, and apply
        // the blocklist / per-day limit from Settings > Ecommerce > Orders.
        $contactPhone = \App\Support\Phone::normalize($validated['shipping_address']['phone'] ?? null)
            ?? \App\Support\Phone::normalize($customer->phone);
        if ($contactPhone) {
            $refusal = 'We could not place this order online. Please contact the store to order.';
            if (\App\Support\OrderDeskSettings::get('orders_blocked_action') === 'reject'
                && \App\Models\BlockedPhone::where('phone', $contactPhone)->exists()) {
                return $this->error($refusal, 422);
            }
            $max = \App\Support\OrderDeskSettings::maxPerDay();
            if ($max > 0 && \App\Support\OrderDeskSettings::get('orders_limit_action') === 'reject'
                && Sale::where('contact_phone', $contactPhone)->where('source', 'customer_app')
                    ->where('created_at', '>', now()->subDay())->count() >= $max) {
                return $this->error('You have reached the daily order limit. Please contact the store to place more orders.', 422);
            }
        }

        $sale = DB::transaction(function () use ($customer, $validated, $itemsData, $subTotal, $shippingCost, $total, $contactPhone) {
            $sale = Sale::create([
                'customer_id' => $customer->id,
                'source' => 'customer_app',
                'sale_date' => $validated['sale_date'],
                // Whatever the customer picked at checkout (Cash on
                // Delivery vs credit/account) - recordPayment(), called by
                // whoever confirms/collects, is what actually moves this
                // toward partial/paid; picking "cash" here does not imply
                // payment has already happened.
                'payment_term' => $validated['payment_term'],
                'payment_method' => $validated['payment_method'] ?? null,
                // The shopper's requested payoff date for a credit order -
                // see the credit_days validation rule above for why this is
                // a per-order request, not a customer-level credit grant.
                'due_date' => $validated['payment_term'] === 'credit'
                    ? \Carbon\Carbon::parse($validated['sale_date'])->addDays((int) $validated['credit_days'])
                    : null,
                'status' => 'draft',
                'sub_total' => $subTotal,
                'discount' => 0,
                'tax' => 0,
                'shipping_cost' => $shippingCost,
                'total_amount' => $total,
                'paid_amount' => 0,
                'due_amount' => $total,
                'notes' => $validated['notes'] ?? null,
                'shipping_address' => $validated['shipping_address'] ?? null,
                'contact_phone' => $contactPhone,
                'confirmation_status' => 'new',
                'created_by' => null,
            ]);

            foreach ($itemsData as $itemData) {
                $sale->items()->create($itemData);
            }

            $customer->incrementOrderCount();

            return $sale;
        });

        // After the response is sent, so a slow or failing Meta API never
        // delays or breaks checkout.
        $meta = app(MetaConversionsService::class);
        if ($meta->isConfigured()) {
            $tracking = $validated['tracking'] ?? [];
            $ip = $request->ip();
            $userAgent = substr((string) $request->userAgent(), 0, 500);
            dispatch(fn () => $meta->sendPurchase($sale->fresh(), $tracking, $ip, $userAgent))->afterResponse();
        }

        return $this->success(
            new SaleResource($sale->load('items.product', 'items.variant')),
            'Order placed! It is pending confirmation from the admin.',
            201
        );
    }

    /**
     * Only while still pending - once an admin confirms it, stock and
     * ledger entries exist and cancelling becomes a real reversal, not a
     * customer-facing action (contact the admin instead).
     */
    public function cancel($id)
    {
        $sale = Sale::where('customer_id', $this->customer()->id)->find($id);

        if (!$sale) {
            return $this->error('Order not found.', 404);
        }

        if ($sale->status !== 'draft') {
            return $this->error('This order has already been processed and can no longer be cancelled here - contact the admin.', 422);
        }

        $sale->update(['status' => 'cancelled']);

        return $this->success(new SaleResource($sale), 'Order cancelled.');
    }
}
