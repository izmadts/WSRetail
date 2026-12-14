<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Category;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index()
    {
        $products = Product::with(['category', 'variants'])->orderBy('name')->get();
        return view('admin.products.index', compact('products'));
    }

    public function create()
    {
        $categories = Category::active()->get();
        $units = Unit::forProductForm();
        return view('admin.products.create', compact('categories', 'units'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'nullable|string|unique:products',
            'name' => 'required|string|max:255|unique:products',
            'category_id' => 'required|exists:categories,id',
            'unit' => ['required', 'string', 'max:50', Rule::in(Unit::forProductForm()->pluck('name')->all())],
            'purchase_price' => 'required_if:has_variants,0|nullable|numeric|min:0',
            'sale_price' => 'required_if:has_variants,0|nullable|numeric|min:0',
            // Display-only "was" price; must be above sale_price to mean
            // anything. Ignored for variant products (cleared below).
            'compare_at_price' => $request->boolean('has_variants') ? 'nullable' : 'nullable|numeric|gt:sale_price',
            'course_days' => 'nullable|integer|min:1|max:365',
            ...\App\Support\ProductStorePage::rules(),
            'wholesale_price' => 'nullable|numeric|min:0',
            'current_stock' => 'nullable|numeric|min:0',
            'min_stock_level' => 'nullable|numeric|min:0',
            'max_stock_level' => 'nullable|numeric|min:0',
            'barcode' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'is_active' => 'boolean',
            'is_retail' => 'boolean',
            'is_wholesale' => 'boolean',
            'has_variants' => 'boolean',
            'use_shared_stock' => 'boolean',
            'variants_json' => 'required_if:has_variants,1|nullable|string',
        ]);

        // Defaulting a missing key to true here would make an explicit
        // uncheck of either box unrepresentable - unchecked checkboxes send
        // no key at all, so "true" and "absent" would be indistinguishable
        // and the guard below could never actually trigger. The form's own
        // checked-by-default markup is what gives a fresh create both true.
        $validated['is_retail'] = $request->boolean('is_retail');
        $validated['is_wholesale'] = $request->boolean('is_wholesale');
        $validated['has_variants'] = $request->boolean('has_variants');
        $validated['use_shared_stock'] = $validated['has_variants'] && $request->boolean('use_shared_stock');
        $validated = array_merge($validated, \App\Support\ProductStorePage::fromRequest($request, $validated['has_variants']));

        if (!$validated['is_retail'] && !$validated['is_wholesale']) {
            return back()->withErrors(['is_retail' => 'Product must be available for at least Retail or Wholesale.'])->withInput();
        }

        $variants = null;
        if ($validated['has_variants']) {
            $variants = $this->parseAndValidateVariants($request->input('variants_json'), $validated['use_shared_stock']);
            if ($variants instanceof \Illuminate\Http\RedirectResponse) {
                return $variants;
            }
        }

        if ($request->hasFile('image')) {
            $image = $request->file('image');
            $imageName = time() . '.' . $image->extension();
            $image->move(public_path('uploads/products'), $imageName);
            $validated['image'] = 'uploads/products/' . $imageName;
        }

        if (empty($validated['code'])) {
            $validated['code'] = 'PRD-' . strtoupper(Str::random(8));
        }

        // A plain variant product's own price/stock columns are unused
        // (each variant carries its own - see ProductVariant) - zeroed out
        // here rather than left as whatever the disabled form fields
        // happened to hold, so the parent row can never be mistaken for
        // real data. A use_shared_stock product is different: current_stock
        // (and min/max levels) IS the real, only stock fact - each variant
        // is just a packaging-size view into this same bulk pool (see
        // Product::syncSharedStockVariants) - and purchase_price must stay
        // real too, since it's what postOpeningStock()/PurchaseService cost
        // the bulk stock's ledger value at (a variant's own purchase_price
        // is a separate, per-packet figure used only for that variant's own
        // COGS on sale). sale_price/wholesale_price genuinely stay unused
        // either way - customers only ever buy a priced variant, never the
        // bare product (see the customer API's ProductController::index).
        if ($validated['has_variants']) {
            // Variants carry their own prices; a product-level "was" price
            // would sit next to the wrong figure.
            $validated['compare_at_price'] = null;
        }
        if ($validated['has_variants'] && !$validated['use_shared_stock']) {
            $validated['purchase_price'] = 0;
            $validated['sale_price'] = 0;
            $validated['wholesale_price'] = 0;
            $validated['current_stock'] = 0;
        } elseif ($validated['has_variants'] && $validated['use_shared_stock']) {
            $validated['purchase_price'] = $validated['purchase_price'] ?? 0;
            $validated['sale_price'] = 0;
            $validated['wholesale_price'] = 0;
            $validated['current_stock'] = $validated['current_stock'] ?? 0;
        } else {
            $validated['wholesale_price'] = $validated['wholesale_price'] ?? $validated['sale_price'];
            $validated['current_stock'] = $validated['current_stock'] ?? 0;
        }
        $validated['min_stock_level'] = $validated['min_stock_level'] ?? 0;
        $validated['max_stock_level'] = $validated['max_stock_level'] ?? 0;
        $validated['is_active'] = $request->boolean('is_active', true);

        unset($validated['variants_json']);

        $product = DB::transaction(function () use ($validated, $variants) {
            $product = Product::create($validated);

            if ($variants) {
                $this->saveVariants($product, $variants);
            }

            // Authoritative pass: whatever "stock" the variant builder UI
            // sent per row is just a preview - this is the one place that
            // actually derives each shared-stock variant's current_stock
            // from the product's own, so it's correct even if the JS math
            // and the server ever disagree.
            if ($product->use_shared_stock) {
                $product->syncSharedStockVariants();
            }

            return $product;
        });

        $product->postOpeningStock();
        if (!$product->use_shared_stock) {
            foreach ($product->variants as $variant) {
                $this->postVariantOpeningStock($product, $variant);
            }
        }

        return redirect()->route('admin.products.index')
            ->with('success', 'Product created successfully!');
    }

    public function show(Product $product)
    {
        $product->load('category', 'stockMovements', 'variants.attributeValues.attribute');
        return view('admin.products.show', compact('product'));
    }

    public function edit(Product $product)
    {
        $categories = Category::active()->get();
        $product->load('variants.attributeValues.attribute');
        $units = Unit::forProductForm($product->unit);
        return view('admin.products.edit', compact('product', 'categories', 'units'));
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', Rule::unique('products')->ignore($product->id)],
            'name' => ['required', 'string', 'max:255', Rule::unique('products')->ignore($product->id)],
            'category_id' => 'required|exists:categories,id',
            'unit' => ['required', 'string', 'max:50', Rule::in(Unit::forProductForm($product->unit)->pluck('name')->all())],
            'purchase_price' => 'required_if:has_variants,0|nullable|numeric|min:0',
            'sale_price' => 'required_if:has_variants,0|nullable|numeric|min:0',
            // Display-only "was" price; must be above sale_price to mean
            // anything. Ignored for variant products (cleared below).
            'compare_at_price' => ($product->has_variants || $request->boolean('has_variants')) ? 'nullable' : 'nullable|numeric|gt:sale_price',
            'course_days' => 'nullable|integer|min:1|max:365',
            ...\App\Support\ProductStorePage::rules(),
            'wholesale_price' => 'nullable|numeric|min:0',
            'min_stock_level' => 'nullable|numeric|min:0',
            'max_stock_level' => 'nullable|numeric|min:0',
            'barcode' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'is_active' => 'boolean',
            'is_retail' => 'boolean',
            'is_wholesale' => 'boolean',
            'has_variants' => 'boolean',
            'existing_variants_json' => 'nullable|string',
            'new_variants_json' => 'nullable|string',
        ]);

        // current_stock is intentionally not validated/accepted here - the
        // edit form marks it read-only, but that's only enforced client-side
        // unless it's also dropped from the mass-assigned data. Stock may
        // only change via sales, purchases, returns, and stock adjustments,
        // each of which leaves a StockMovement + ledger trail; a direct
        // product edit must not be able to silently desync it.
        unset($validated['current_stock']);

        $validated['is_retail'] = $request->boolean('is_retail');
        $validated['is_wholesale'] = $request->boolean('is_wholesale');
        // A product that already has variants can't have that turned off
        // here - it's a one-way switch made at creation, since flipping it
        // off would orphan every existing variant's sale/purchase history.
        $validated['has_variants'] = $product->has_variants || $request->boolean('has_variants');
        // Same one-way rule for shared-stock mode specifically - toggling
        // it mid-life would leave existing stock/ledger history straddling
        // two incompatible meanings of current_stock, so it's fixed at
        // creation and simply carried forward here untouched.
        $validated['use_shared_stock'] = $product->use_shared_stock;
        $validated = array_merge($validated, \App\Support\ProductStorePage::fromRequest($request, $validated['has_variants']));

        if (!$validated['is_retail'] && !$validated['is_wholesale']) {
            return back()->withErrors(['is_retail' => 'Product must be available for at least Retail or Wholesale.'])->withInput();
        }

        $newVariants = null;
        if ($validated['has_variants'] && $request->filled('new_variants_json')) {
            $newVariants = $this->parseAndValidateVariants($request->input('new_variants_json'), $validated['use_shared_stock']);
            if ($newVariants instanceof \Illuminate\Http\RedirectResponse) {
                return $newVariants;
            }
        }

        if ($request->hasFile('image')) {
            if ($product->image && file_exists(public_path($product->image))) {
                unlink(public_path($product->image));
            }

            $image = $request->file('image');
            $imageName = time() . '.' . $image->extension();
            $image->move(public_path('uploads/products'), $imageName);
            $validated['image'] = 'uploads/products/' . $imageName;
        }

        // A variant product doesn't send sale_price at all (its own price
        // columns are unused, disabled on the form) - the fallback below
        // only makes sense when it was actually submitted.
        if (!$validated['has_variants']) {
            $validated['wholesale_price'] = $validated['wholesale_price'] ?? $validated['sale_price'];
        }
        $validated['min_stock_level'] = $validated['min_stock_level'] ?? 0;
        $validated['max_stock_level'] = $validated['max_stock_level'] ?? 0;
        // is_active was never assigned from the request at all - an
        // unchecked checkbox sends no key, so it was silently missing from
        // $validated and the mass update left the column untouched no
        // matter what the admin selected.
        $validated['is_active'] = $request->boolean('is_active');

        // See the matching note in store() - a use_shared_stock product's
        // purchase_price stays real (it's what values the bulk stock in
        // the ledger); only sale/wholesale price stay unused since
        // customers only ever buy a priced variant.
        if ($validated['has_variants']) {
            // Variants carry their own prices; a product-level "was" price
            // would sit next to the wrong figure.
            $validated['compare_at_price'] = null;
        }
        if ($validated['has_variants'] && !$validated['use_shared_stock']) {
            $validated['purchase_price'] = 0;
            $validated['sale_price'] = 0;
            $validated['wholesale_price'] = 0;
        } elseif ($validated['has_variants'] && $validated['use_shared_stock']) {
            $validated['purchase_price'] = $validated['purchase_price'] ?? $product->purchase_price;
            $validated['sale_price'] = 0;
            $validated['wholesale_price'] = 0;
        }

        $existingVariantEdits = $request->filled('existing_variants_json')
            ? json_decode($request->input('existing_variants_json'), true)
            : [];

        unset($validated['existing_variants_json'], $validated['new_variants_json']);

        $createdVariants = collect();

        DB::transaction(function () use ($validated, $product, $existingVariantEdits, $newVariants, &$createdVariants) {
            $product->update($validated);

            foreach ($existingVariantEdits ?? [] as $edit) {
                $variant = $product->variants()->find($edit['id'] ?? null);
                if (!$variant) {
                    continue;
                }
                $variant->update([
                    'sku' => $edit['sku'] ?? $variant->sku,
                    'barcode' => $edit['barcode'] ?? null,
                    'conversion_factor' => $product->use_shared_stock
                        ? ($edit['conversion_factor'] ?? $variant->conversion_factor)
                        : null,
                    'purchase_price' => $edit['purchase_price'] ?? 0,
                    'sale_price' => $edit['sale_price'] ?? 0,
                    'wholesale_price' => $edit['wholesale_price'] ?? 0,
                    'min_stock_level' => $edit['min_stock_level'] ?? 0,
                    'max_stock_level' => $edit['max_stock_level'] ?? 0,
                    'is_active' => !empty($edit['is_active']),
                ]);
            }

            if ($newVariants) {
                $createdVariants = $this->saveVariants($product, $newVariants);
            }

            // Conversion factors may have just changed above (existing
            // variant edits) or new packaging-size variants may have just
            // been added - either way, re-derive every variant's displayed
            // stock from the product's own real figure.
            if ($product->use_shared_stock) {
                $product->syncSharedStockVariants();
            }
        });

        // Only the variants just created - NOT product->variants as a
        // whole, which would re-post (and double the ledger for) every
        // variant from a previous edit too. (postVariantOpeningStock()
        // itself no-ops for a use_shared_stock product - see its own note.)
        foreach ($createdVariants as $variant) {
            $this->postVariantOpeningStock($product, $variant);
        }

        return redirect()->route('admin.products.index')
            ->with('success', 'Product updated successfully!');
    }

    public function destroy(Product $product)
    {
        // A hard delete here would cascade and wipe out sale/purchase line
        // items and stock history for this product (see the FKs on
        // sale_items/purchase_items/stock_movements/stock_adjustments) while
        // leaving the journal entries already posted for those transactions
        // behind, unable to be traced back to anything. Block it outright
        // once the product has any real history - including through any of
        // its variants, since product_variants cascade-deletes with the
        // product while sale/purchase/stock rows only null out their
        // product_variant_id, which would silently strip which variant was
        // actually sold from otherwise-intact history.
        $hasHistory = $product->saleItems()->exists()
            || $product->purchaseItems()->exists()
            || $product->stockMovements()->exists()
            || \App\Models\SaleItem::whereIn('product_variant_id', $product->variants()->pluck('id'))->exists()
            || \App\Models\PurchaseItem::whereIn('product_variant_id', $product->variants()->pluck('id'))->exists()
            || \App\Models\StockMovement::whereIn('product_variant_id', $product->variants()->pluck('id'))->exists();

        if ($hasHistory) {
            return back()->with('error', 'Cannot delete this product - it has sales, purchases, or stock history. Deactivate it instead.');
        }

        if ($product->image && file_exists(public_path($product->image))) {
            unlink(public_path($product->image));
        }

        $product->delete();
        return redirect()->route('admin.products.index')
            ->with('success', 'Product deleted successfully!');
    }

    public function toggleStatus(Product $product)
    {
        $product->is_active = !$product->is_active;
        $product->save();
        
        return back()->with('success', 'Product status updated!');
    }

    public function lowStock()
    {
        $products = Product::with('category')->lowStock()->get();
        return view('admin.products.low-stock', compact('products'));
    }

    /**
     * Decodes + validates the variant-builder's payload. Returns the
     * decoded array on success, or a redirect-back-with-errors response the
     * caller must return immediately if validation failed - kept a plain
     * method rather than a Form Request since the shape being validated is
     * inside a JSON string field, not a normal nested form array.
     */
    private function parseAndValidateVariants(?string $json, bool $useSharedStock = false)
    {
        $variants = json_decode($json ?? '', true);

        if (!is_array($variants) || count($variants) === 0) {
            return back()->withErrors(['variants_json' => 'Generate at least one variant.'])->withInput();
        }

        $seenSkus = [];
        foreach ($variants as $i => $row) {
            $sku = trim($row['sku'] ?? '');
            if ($sku === '') {
                return back()->withErrors(['variants_json' => "Variant #" . ($i + 1) . " is missing a SKU."])->withInput();
            }
            if (isset($seenSkus[$sku]) || ProductVariant::where('sku', $sku)->exists()) {
                return back()->withErrors(['variants_json' => "SKU \"{$sku}\" is already used by another variant."])->withInput();
            }
            $seenSkus[$sku] = true;

            if (empty($row['attribute_value_ids']) || !is_array($row['attribute_value_ids'])) {
                return back()->withErrors(['variants_json' => "Variant #" . ($i + 1) . " has no attribute values."])->withInput();
            }

            // A shared-stock product's whole stock model depends on every
            // packaging-size variant declaring how much of the base unit it
            // represents - a missing/zero factor would divide by zero (or
            // silently show infinite stock) the moment
            // Product::syncSharedStockVariants() runs.
            if ($useSharedStock && (float) ($row['conversion_factor'] ?? 0) <= 0) {
                return back()->withErrors(['variants_json' => "Variant #" . ($i + 1) . " (\"{$row['label']}\") needs a conversion factor greater than 0 - how much of this product's base unit one of it equals."])->withInput();
            }
        }

        return $variants;
    }

    /**
     * @return \Illuminate\Support\Collection<int, ProductVariant> the
     *     variants just created - callers use this to post opening stock
     *     for ONLY these, never by re-scanning $product->variants (which
     *     would include already-posted ones and double their ledger entry
     *     on every subsequent edit that adds more variants).
     */
    private function saveVariants(Product $product, array $variants): \Illuminate\Support\Collection
    {
        return collect($variants)->map(function ($row) use ($product) {
            $variant = $product->variants()->create([
                'sku' => trim($row['sku']),
                'barcode' => $row['barcode'] ?? null,
                'label' => $row['label'] ?? '',
                'conversion_factor' => $product->use_shared_stock ? ($row['conversion_factor'] ?? null) : null,
                'purchase_price' => $row['purchase_price'] ?? 0,
                'sale_price' => $row['sale_price'] ?? 0,
                'wholesale_price' => $row['wholesale_price'] ?? ($row['sale_price'] ?? 0),
                // For a shared-stock product this is only ever a preview -
                // overwritten authoritatively right after by
                // Product::syncSharedStockVariants() in store()/update().
                'current_stock' => $row['stock'] ?? 0,
                'min_stock_level' => $row['min_stock_level'] ?? 0,
                'max_stock_level' => $row['max_stock_level'] ?? 0,
                'is_active' => true,
            ]);

            $variant->attributeValues()->sync($row['attribute_value_ids']);

            return $variant;
        });
    }

    /**
     * Mirrors Product::postOpeningStock() for a single variant - a variant
     * created with a non-zero starting stock gets a real 'opening'
     * StockMovement + ledger entry instead of the number just sitting in
     * current_stock with nothing behind it. Idempotent the same way.
     */
    private function postVariantOpeningStock(Product $product, ProductVariant $variant): void
    {
        // A use_shared_stock variant holds no independent stock fact - its
        // current_stock is just a materialized view of the product's own
        // (see Product::syncSharedStockVariants). The product's own
        // postOpeningStock() already posted the real ledger entry for that
        // bulk value; posting again per-variant here would count the same
        // physical stock's value multiple times over.
        if ($product->use_shared_stock || (float) $variant->current_stock <= 0) {
            return;
        }

        // Deliberately a DIFFERENT reference_type from Product's own
        // 'opening' (not just a different reference_id) - AccountReconciliationService
        // hardcodes 'opening' reference_id as a Product primary key
        // (App\Services\AccountReconciliationService::TWO_ROW_TYPES mapping
        // et al.); reusing it with a variant's id here would let a variant
        // id collide with an unrelated product's id and corrupt that
        // reconciliation tool's scan.
        if (\App\Models\StockMovement::where('reference_type', 'opening_variant')
            ->where('product_variant_id', $variant->id)->exists()) {
            return;
        }

        \App\Models\StockMovement::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'type' => 'in',
            'reference_type' => 'opening_variant',
            'reference_id' => $variant->id,
            'quantity' => $variant->current_stock,
            'unit_price' => $variant->purchase_price,
            'total_price' => round((float) $variant->current_stock * (float) $variant->purchase_price, 2),
            'stock_before' => 0,
            'stock_after' => $variant->current_stock,
            'notes' => "Opening stock for {$product->name} ({$variant->label})",
        ]);

        $amount = round((float) $variant->current_stock * (float) $variant->purchase_price, 2);
        if ($amount <= 0) {
            return;
        }

        $inventoryAccount = \App\Models\Account::where('code', '1030')->first();
        $openingEquityAccount = \App\Models\Account::where('code', '3020')->first();

        if (!$inventoryAccount || !$openingEquityAccount) {
            return;
        }

        $product->postDoubleEntry([
            [
                'account_id' => $inventoryAccount->id,
                'type' => 'debit',
                'amount' => $amount,
                'description' => "Opening stock - {$product->name} ({$variant->label})",
            ],
            [
                'account_id' => $openingEquityAccount->id,
                'type' => 'credit',
                'amount' => $amount,
                'description' => "Opening stock - {$product->name} ({$variant->label})",
            ],
        ], 'opening_variant', $variant->id);
    }
}