<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Location;
use App\Models\Expense;
use App\Services\SaleService;
use App\Services\CustomerCreditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class SaleController extends Controller
{
    protected $saleService;
    protected $creditService;

    public function __construct(SaleService $saleService, CustomerCreditService $creditService)
    {
        $this->saleService = $saleService;
        $this->creditService = $creditService;
    }

    public function index()
    {
        // A POS Manager has no reason to browse the full sales list - keep
        // them on the one screen they're meant to live in.
        if (Auth::user()->isPosManager()) {
            return redirect()->route('admin.sales.pos');
        }

        $sales = Sale::with('customer', 'createdBy')
            ->orderBy('created_at', 'desc')
            ->get();
        return view('admin.sales.index', compact('sales'));
    }

    /**
     * Sales imported from a connected e-commerce platform (see
     * Settings > Integrations) - same Sale/SaleItem records as everything
     * else, just filtered to source != the normal in-app channels so an
     * admin can see what came in from WooCommerce etc. at a glance.
     */
    public function ecommerceOrders()
    {
        $sales = Sale::whereNotIn('source', ['web', 'pos', 'customer_app'])
            ->with('customer', 'createdBy')
            ->orderBy('created_at', 'desc')
            ->get();

        return view('admin.sales.ecommerce', compact('sales'));
    }

    public function create()
    {
        if (Auth::user()->isPosManager()) {
            return redirect()->route('admin.sales.pos');
        }

        $customers = Customer::active()->with('customerGroup')->orderBy('name')->get();
        $products = Product::active()->inStock()->with('activeVariants.attributeValues')->orderBy('name')->get();
        $locations = Location::active()->orderBy('name')->get();
        $productsForJs = $this->productsForJs($products);
        return view('admin.sales.create', compact('customers', 'products', 'locations', 'productsForJs'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'location_id' => 'nullable|exists:locations,id',
            'sale_date' => 'required|date',
            'payment_term' => 'required|in:cash,credit',
            'status' => 'required|in:draft,confirmed',
            'amount_received' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|in:cash,bank_transfer,cheque,credit_card',
            'sub_total' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'discount_type' => 'nullable|in:fixed,percentage',
            'tax' => 'nullable|numeric|min:0',
            'shipping_cost' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.product_variant_id' => 'nullable|exists:product_variants,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.tax' => 'nullable|numeric|min:0',
        ]);

        $this->assertVariantsBelong($validated['items']);

        // A user locked to one location (typically a POS Manager) can never
        // sell as another location, no matter what the submitted form said -
        // the hidden/hidden-away field on the client is a convenience, not
        // the actual gate.
        if (Auth::user()->location_id) {
            $validated['location_id'] = Auth::user()->location_id;
        }

        try {
            $sale = $this->storeSale($validated);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            // Catches SaleService's defensive throws (insufficient stock, a
            // missing chart-of-accounts entry) - without this they surfaced
            // as a raw 500 error page instead of telling the admin what
            // actually went wrong. DB::transaction() below still rolls back
            // correctly regardless of what happens to the exception here.
            return back()->with('error', $e->getMessage())->withInput();
        }

        // The POS screen sends this so a checkout lands on the printable
        // receipt instead of the admin sales list - a POS Manager can't
        // even reach that list (see index()/create() above).
        if ($request->input('redirect_to') === 'receipt') {
            return redirect()->route('admin.sales.receipt', $sale)
                ->with('success', 'Sale completed!');
        }

        return redirect()->route('admin.sales.index')
            ->with('success', 'Sale created successfully! Stock and accounting updated.');
    }

    /**
     * A line's variant must be one of that line's product's variants - a
     * mismatched pair moved one product's variant stock while booking the
     * sale against another product.
     */
    private function assertVariantsBelong(array $items): void
    {
        foreach ($items as $i => $item) {
            if (!empty($item['product_variant_id']) && !\App\Models\ProductVariant::where('id', $item['product_variant_id'])->where('product_id', $item['product_id'])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "items.{$i}.product_variant_id" => 'The selected variant does not belong to that product.',
                ]);
            }
        }
    }

    private function storeSale(array $validated)
    {
        return DB::transaction(function () use ($validated) {
            $customer = Customer::find($validated['customer_id']);
            $subTotal = 0;
            $itemsData = [];

            foreach ($validated['items'] as $item) {
                $itemTotal = $item['quantity'] * $item['unit_price'];
                $itemDiscount = $item['discount'] ?? 0;
                $itemTax = $item['tax'] ?? 0;
                $totalPrice = $itemTotal - $itemDiscount + $itemTax;
                
                $subTotal += $totalPrice;
                $itemsData[] = [
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $item['product_variant_id'] ?? null,
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount' => $item['discount'] ?? 0,
                    'tax' => $item['tax'] ?? 0,
                    'total_price' => $totalPrice,
                ];
            }

            $discountAmount = ($validated['discount_type'] ?? 'fixed') === 'percentage'
                ? ($subTotal * ($validated['discount'] ?? 0) / 100)
                : ($validated['discount'] ?? 0);

            $totalAmount = $subTotal - $discountAmount + ($validated['tax'] ?? 0) + ($validated['shipping_cost'] ?? 0);

            $amountReceived = (float) ($validated['amount_received'] ?? 0);
            if ($amountReceived > $totalAmount) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'amount_received' => 'Amount received cannot exceed the sale total.',
                ]);
            }

            // A 'cash' sale posts its FULL total straight to the Cash account
            // the moment it's confirmed (SaleService::postAccounting) - there
            // is no receivable behind a cash sale to collect the rest from
            // later. Confirming one for less than the full total would
            // overstate Cash by the shortfall with nothing tracking the
            // difference. If the customer isn't paying it all today, this
            // has to be a Credit sale instead.
            if ($validated['status'] !== 'draft' && $validated['payment_term'] === 'cash' && abs($amountReceived - $totalAmount) > 0.01) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'amount_received' => 'A cash sale must be paid in full. Enter the full amount received, save as Draft instead, or choose Credit payment term if the customer will pay over time.',
                ]);
            }

            // A real payment can't be received against a draft/quote - if
            // money changed hands, the sale is confirmed, regardless of what
            // the form's status field happened to submit. status only ever
            // reaches 'paid'/'partial' via recordPayment() below, never by
            // being written directly here - that's what let a sale be
            // labeled "Paid" with $0 actually recorded.
            $status = $amountReceived > 0 ? 'confirmed' : $validated['status'];

            // Credit-hold / credit-limit gate - both off by default, admin
            // opt-in via Settings > Credit. A draft sale hasn't posted a
            // receivable yet, so it's not gated here.
            if ($status !== 'draft' && $validated['payment_term'] === 'credit') {
                $blockMessage = $this->creditService->creditGateMessage($customer, $totalAmount);
                if ($blockMessage) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'customer_id' => $blockMessage,
                    ]);
                }
            }

            $sale = Sale::create([
                'customer_id' => $validated['customer_id'],
                'location_id' => $validated['location_id'] ?? null,
                'sale_date' => $validated['sale_date'],
                'payment_term' => $validated['payment_term'],
                'status' => $status,
                'sub_total' => $subTotal,
                'discount' => $validated['discount'] ?? 0,
                'discount_type' => $validated['discount_type'] ?? 'fixed',
                'tax' => $validated['tax'] ?? 0,
                'shipping_cost' => $validated['shipping_cost'] ?? 0,
                'total_amount' => $totalAmount,
                'paid_amount' => 0,
                'due_amount' => $totalAmount,
                'notes' => $validated['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            foreach ($itemsData as $itemData) {
                $sale->items()->create($itemData);
            }

            // Once per sale, not once per line item.
            $customer->incrementOrderCount();

            $this->saleService->applyStockAndAccounting($sale);

            if ($amountReceived > 0) {
                // recordPayment() sets paid_amount/due_amount/status itself
                // (it flips to 'paid' once due_amount reaches 0, 'partial'
                // otherwise) - routing an instant full payment through here
                // (instead of creating the row already status='paid') keeps
                // the payment trail/accounting consistent for a
                // pay-in-full-at-checkout sale.
                $this->saleService->recordPayment($sale, $amountReceived, $validated['payment_method'] ?? 'cash', $validated['sale_date']);
            }

            return $sale;
        });
    }

    /**
     * ✅ ADD THIS METHOD - Display sale details
     */
    public function show(Sale $sale)
    {
        $sale->load('customer', 'location', 'items.product', 'payments', 'createdBy', 'shipments', 'contactLogs.user');

        // Online Order Desk panel (online-store orders only).
        $desk = null;
        if ($sale->source === 'customer_app' && \App\Support\Modules::enabled('order_desk')) {
            $desk = [
                'risk' => app(\App\Services\OrderRiskService::class)->forSale($sale),
                'whatsapp' => \App\Support\Phone::whatsappLink($sale->contact_phone, \App\Support\OrderDeskSettings::confirmMessage($sale)),
            ];
        }

        // Courier booking panel data - only when Leopards is connected.
        $leopards = \App\Services\Couriers\LeopardsClient::connected();
        $courier = null;
        if ($leopards) {
            $address = (array) ($sale->shipping_address ?? []);
            $courier = [
                'test_mode' => $leopards->isTestMode(),
                'cities' => rescue(fn () => $leopards->cities(), [], false),
                'city_id' => $leopards->matchCityId($address['city'] ?? null),
                'city_text' => $address['city'] ?? '',
                'name' => $address['name'] ?? $sale->customer?->name ?? '',
                'phone' => $address['phone'] ?? $sale->customer?->phone ?? '',
                'address' => trim(implode(', ', array_filter([$address['address_1'] ?? null, $address['address_2'] ?? null, $address['city'] ?? null]))),
                'cod' => max(0, (float) $sale->due_amount),
                'weight' => $leopards->defaultWeightGrams(),
            ];
        }

        return view('admin.sales.show', compact('sale', 'courier', 'desk'));
    }

    /**
     * Standalone printable receipt - its own bare HTML document (no admin
     * chrome), sized per Settings > POS Settings' paper size, and the
     * landing page the POS checkout redirects to. Reachable for any sale
     * (not POS-only) since a regular admin sale can be reprinted the same
     * way.
     */
    public function receipt(Sale $sale)
    {
        $sale->load('customer', 'location', 'items.product', 'payments', 'createdBy');
        $posSettings = \App\Models\PosSetting::current();
        return view('admin.sales.receipt', compact('sale', 'posSettings'));
    }

    public function edit(Sale $sale)
    {
        if ($sale->status == 'paid') {
            return back()->with('error', 'Cannot edit a paid sale!');
        }

        $customers = Customer::active()->with('customerGroup')->orderBy('name')->get();
        // Union "currently active" locations with the sale's own location
        // (if any) so an edit doesn't blank out a location that's since been
        // deactivated.
        $locations = Location::where('is_active', true)
            ->orWhere('id', $sale->location_id)
            ->orderBy('name')
            ->get();
        $sale->load('items', 'customer.customerGroup', 'location');

        // Union "currently sellable" products with whatever this sale's
        // existing items already reference, so an item on a product that's
        // since gone inactive/out-of-stock still shows correctly instead of
        // the edit form silently blanking its selection.
        $existingProductIds = $sale->items->pluck('product_id');
        $products = Product::where(function ($q) {
                $q->where('is_active', true)->inStock();
            })
            ->orWhereIn('id', $existingProductIds)
            ->with('activeVariants.attributeValues')
            ->orderBy('name')
            ->get();

        $productsForJs = $this->productsForJs($products);
        return view('admin.sales.edit', compact('sale', 'customers', 'products', 'locations', 'productsForJs'));
    }

    /**
     * Flat product data for the sale form's Alpine component - it filters
     * this client-side by is_retail/is_wholesale to match the selected
     * customer's group, and reads sale_price/wholesale_price to auto-fill
     * the right price for that group instead of always defaulting to retail.
     */
    private function productsForJs($products)
    {
        return $products->map(fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'code' => $p->code,
            'sale_price' => (float) $p->sale_price,
            'wholesale_price' => (float) $p->wholesale_price,
            'purchase_price' => (float) $p->purchase_price,
            'current_stock' => (float) $p->current_stock,
            'is_retail' => (bool) $p->is_retail,
            'is_wholesale' => (bool) $p->is_wholesale,
            'category_id' => $p->category_id,
            'image' => $p->image ? asset($p->image) : null,
            'has_variants' => (bool) $p->has_variants,
            'variants' => $p->relationLoaded('activeVariants')
                ? $p->activeVariants->map(fn ($v) => [
                    'id' => $v->id,
                    'label' => $v->label,
                    'sale_price' => (float) $v->sale_price,
                    'wholesale_price' => (float) $v->wholesale_price,
                    'purchase_price' => (float) $v->purchase_price,
                    'current_stock' => (float) $v->current_stock,
                ])->values()
                : [],
        ])->values();
    }

    /**
     * The cashier-style checkout screen (topbar "POS" button) - click-to-add
     * product grid + cart, instead of create()'s manual line-item rows. It
     * still submits to store() below, so every rule that applies to a normal
     * sale (credit gate, stock/accounting) applies here too -
     * this is just a faster front end onto the same endpoint, not a
     * parallel sale-creation path.
     */
    public function pos()
    {
        $customers = Customer::active()->with('customerGroup')->orderBy('name')->get();
        $products = Product::active()->inStock()->with('activeVariants.attributeValues')->orderBy('name')->get();
        $categories = \App\Models\Category::active()
            ->whereIn('id', $products->pluck('category_id')->unique())
            ->orderBy('name')
            ->get(['id', 'name']);

        // A user locked to one location (typically a POS Manager) never
        // sees a switcher - just their one location, fixed. Everyone else
        // (admin/manager) gets the full active list, same as before.
        $lockedLocation = Auth::user()->location_id ? Location::find(Auth::user()->location_id) : null;
        $locations = $lockedLocation ? collect([$lockedLocation]) : Location::active()->orderBy('name')->get();

        $productsForJs = $this->productsForJs($products);
        $posSettings = \App\Models\PosSetting::current();

        return view('admin.sales.pos', compact(
            'customers', 'categories', 'locations', 'lockedLocation',
            'productsForJs', 'posSettings'
        ));
    }

    public function update(Request $request, Sale $sale)
    {
        if ($sale->status == 'paid') {
            return back()->with('error', 'Cannot update a paid sale!');
        }

        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'location_id' => 'nullable|exists:locations,id',
            'sale_date' => 'required|date',
            'payment_term' => 'required|in:cash,credit',
            // 'partial'/'paid' deliberately excluded - those are derived
            // from recorded payments (SaleService::recordPayment), never
            // picked directly, or a sale could land on 'paid' with $0 paid.
            'status' => 'required|in:draft,confirmed',
            'sub_total' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'discount_type' => 'nullable|in:fixed,percentage',
            'tax' => 'nullable|numeric|min:0',
            'shipping_cost' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.product_variant_id' => 'nullable|exists:product_variants,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.tax' => 'nullable|numeric|min:0',
        ]);

        $this->assertVariantsBelong($validated['items']);

        // Same rule as creation for counter sales: a 'cash' sale is meant to be
        // paid in full. This form doesn't collect a payment, so a counter sale
        // that still owes money can't be (re)labeled 'cash' here - Add Payment
        // settles it, or Credit is the right term. Storefront/Woo orders are
        // cash-on-delivery by nature: they stay 'cash' while unpaid, and
        // SaleService posts the unpaid part to Receivable, so they can still
        // be edited.
        $isOnlineOrder = in_array($sale->source, ['customer_app', 'woocommerce'], true);
        if (!$isOnlineOrder && $validated['status'] !== 'draft' && $validated['payment_term'] === 'cash' && (float) $sale->due_amount > 0.01) {
            return back()->with('error', 'This sale still has an outstanding balance, so it cannot be set to Cash. Use Credit instead, or record the remaining payment first via Add Payment.');
        }

        try {
            DB::transaction(function () use ($validated, $sale) {
                $itemsData = [];

                foreach ($validated['items'] as $item) {
                    $itemTotal = $item['quantity'] * $item['unit_price'];
                    $itemDiscount = $item['discount'] ?? 0;
                    $itemTax = $item['tax'] ?? 0;
                    $totalPrice = $itemTotal - $itemDiscount + $itemTax;

                    $itemsData[] = [
                        'product_id' => $item['product_id'],
                        'product_variant_id' => $item['product_variant_id'] ?? null,
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'discount' => $item['discount'] ?? 0,
                        'tax' => $item['tax'] ?? 0,
                        'total_price' => $totalPrice,
                    ];
                }

                $sale->update([
                    'customer_id' => $validated['customer_id'],
                    'location_id' => $validated['location_id'] ?? null,
                    'sale_date' => $validated['sale_date'],
                    'payment_term' => $validated['payment_term'],
                    'status' => $validated['status'],
                    'discount' => $validated['discount'] ?? 0,
                    'discount_type' => $validated['discount_type'] ?? 'fixed',
                    'tax' => $validated['tax'] ?? 0,
                    'shipping_cost' => $validated['shipping_cost'] ?? 0,
                    'notes' => $validated['notes'] ?? null,
                ]);

                // Reverses old stock/accounting, syncs items, re-applies fresh
                // stock/accounting (also recalculates sub_total/total_amount/
                // due_amount from the new items via Sale::calculateTotals()).
                $this->saleService->syncItemsAndUpdate($sale, $itemsData);
            });
        } catch (\Exception $e) {
            // Catches SaleService's defensive throws (insufficient stock, a
            // missing chart-of-accounts entry) - without this they surfaced
            // as a raw 500 error page instead of telling the admin what
            // actually went wrong.
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('admin.sales.index')
            ->with('success', 'Sale updated successfully! Stock and accounting adjusted.');
    }

    public function destroy(Sale $sale)
    {
        if ($sale->status == 'paid') {
            return back()->with('error', 'Cannot delete a paid sale!');
        }

        // Deleting also wiped the payments already received, taking real
        // money off the Cash/Bank books with no trace. A sale with payments
        // or returns has to be undone through a Sales Return (which refunds
        // properly) instead.
        if ((float) $sale->paid_amount > 0.009 || $sale->payments()->exists()) {
            return back()->with('error', 'This sale already has Rs. ' . number_format((float) $sale->paid_amount, 2) . ' received against it, so it cannot be deleted. Use a Sales Return to take the goods back and refund the customer.');
        }
        if (\App\Models\SalesReturn::where('sale_id', $sale->id)->exists()) {
            return back()->with('error', 'This sale has a sales return recorded against it. Delete that return first.');
        }

        try {
            DB::transaction(function () use ($sale) {
                $this->saleService->reverseForDeletion($sale);
                $sale->delete();
            });
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.sales.index')
            ->with('success', 'Sale deleted successfully! Stock and accounting reversed.');
    }

    /**
     * Commits a still-draft sale - flips it to confirmed and runs
     * SaleService::applyStockAndAccounting (a draft sale has no stock/ledger
     * effect yet, see the status gate at the top of that method). Primarily
     * for customer-placed orders (source=customer_app), which only an admin
     * can confirm/reject, but works for any draft.
     */
    public function confirm(Sale $sale)
    {
        if ($sale->status !== 'draft') {
            return back()->with('error', 'Only a draft sale can be confirmed.');
        }

        $sale->status = 'confirmed';
        $sale->save();

        try {
            $this->saleService->applyStockAndAccounting($sale);
        } catch (\Exception $e) {
            // Most likely: stock this draft reserved got sold elsewhere in
            // the meantime. Roll the status change back so the sale stays a
            // confirmable draft instead of getting stuck 'confirmed' with no
            // stock/ledger effect behind it.
            $sale->status = 'draft';
            $sale->saveQuietly();
            return back()->with('error', $e->getMessage());
        }

        if ($sale->source === 'customer_app') {
            $sale->forceFill(['confirmation_status' => 'confirmed', 'follow_up_at' => null])->saveQuietly();
            \App\Models\OrderContactLog::record($sale, 'confirmed', request('note'));
        }

        return back()->with('success', 'Order confirmed - stock and accounting updated.');
    }

    /**
     * No reversal needed - a draft sale never had stock or ledger entries
     * posted in the first place.
     */
    public function reject(Sale $sale)
    {
        if ($sale->status !== 'draft') {
            return back()->with('error', 'Only a draft sale can be rejected.');
        }

        $sale->update(['status' => 'cancelled']);

        if ($sale->source === 'customer_app') {
            $sale->forceFill(['confirmation_status' => 'cancelled', 'follow_up_at' => null])->saveQuietly();
            \App\Models\OrderContactLog::record($sale, 'cancelled', request('note'));
        }

        return back()->with('success', 'Order rejected.');
    }

    public function addPayment(Request $request, Sale $sale)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:' . $sale->due_amount,
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:cash,bank_transfer,cheque,credit_card',
            'reference_no' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'bank_service_charge' => 'nullable|numeric|min:0',
        ]);

        try {
            // Single call: creates the payment row, updates paid/due/recovery%/
            // status, and posts the payment journal entry for credit sales - on
            // every payment, not just the one that finally reaches $0 due. A
            // credit sale paid off in 3 installments needs all 3 to hit the
            // ledger, not just the last one.
            $this->saleService->recordPayment(
                $sale,
                $validated['amount'],
                $validated['payment_method'],
                $validated['payment_date'],
                $validated['reference_no'] ?? null,
                $validated['notes'] ?? null
            );

            Expense::recordBankServiceCharge(
                $validated['bank_service_charge'] ?? 0,
                $validated['payment_date'],
                $validated['payment_method'],
                "Bank charge for payment on Sale #{$sale->invoice_no}"
            );
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Payment added successfully!');
    }
}