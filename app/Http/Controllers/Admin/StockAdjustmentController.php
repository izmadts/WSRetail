<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Support\StockTarget;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockAdjustmentController extends Controller
{
    public function index()
    {
        $adjustments = StockAdjustment::with('product', 'variant', 'createdBy')
            ->orderBy('created_at', 'desc')
            ->get();
        return view('admin.inventory.adjustments.index', compact('adjustments'));
    }

    public function create()
    {
        // Variants are loaded so a variant product can be adjusted per size/
        // colour - its stock lives on the variant rows, not the product.
        $products = Product::active()->with(['variants' => fn ($q) => $q->orderBy('id')])->orderBy('name')->get();
        return view('admin.inventory.adjustments.create', compact('products'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'product_variant_id' => 'nullable|exists:product_variants,id',
            'type' => 'required|in:in,out',
            'quantity' => 'required|numeric|min:0.01',
            'reason' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $variantId = $validated['product_variant_id'] ?? null;

        if ($variantId && !ProductVariant::where('id', $variantId)->where('product_id', $product->id)->exists()) {
            throw ValidationException::withMessages(['product_variant_id' => 'That variant does not belong to the selected product.']);
        }

        // A variant product keeps its stock on each variant (unless it's a
        // shared-stock product, whose stock is the bulk product itself), so
        // adjusting the parent would change a number nothing else reads.
        if (!$variantId && $product->has_variants && !$product->use_shared_stock) {
            throw ValidationException::withMessages(['product_variant_id' => "\"{$product->name}\" has variants - choose which variant (size/colour) to adjust."]);
        }

        try {
            DB::transaction(function () use ($validated, $product, $variantId) {
                $quantity = round((float) $validated['quantity'], 2);

                // Locks the row that actually holds the stock for the rest of
                // the transaction, so two adjustments at the same moment can't
                // both pass the "enough stock" check.
                $moved = StockTarget::move($product->id, $variantId, $validated['type'] === 'in' ? $quantity : -$quantity);
                if (!$moved) {
                    throw new \Exception('The selected item no longer exists.');
                }
                [, $oldStock, $newStock] = $moved;

                $adjustment = StockAdjustment::create([
                    'product_id' => $product->id,
                    'product_variant_id' => $variantId,
                    'type' => $validated['type'],
                    'quantity' => $quantity,
                    'stock_before' => $oldStock,
                    'stock_after' => $newStock,
                    'reason' => $validated['reason'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'created_by' => Auth::id(),
                ]);

                // reference_id ties this movement back to the adjustment that
                // caused it, so destroy() can find and reverse the right one.
                // unit_price is the current cost - the same value the ledger
                // entry posted below uses.
                $unitPrice = StockTarget::unitCost($product->id, $variantId);
                StockMovement::create([
                    'product_id' => $product->id,
                    'product_variant_id' => $variantId,
                    'type' => $validated['type'],
                    'reference_type' => 'adjustment',
                    'reference_id' => $adjustment->id,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'total_price' => round($quantity * $unitPrice, 2),
                    'stock_before' => $oldStock,
                    'stock_after' => $newStock,
                    'notes' => $validated['reason'] ?? 'Stock adjustment',
                ]);

                $adjustment->postAccounting();
            });
        } catch (\Exception $e) {
            // Catches the not-enough-stock guard and any chart-of-accounts
            // issue from postAccounting() - without this they surfaced as a
            // raw 500 error page.
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('admin.inventory.adjustments.index')
            ->with('success', 'Stock adjusted successfully!');
    }

    public function destroy(StockAdjustment $adjustment)
    {
        try {
            DB::transaction(function () use ($adjustment) {
                // Reverse the effect on the same row it changed: an "in"
                // adjustment added stock, so deleting it removes that stock
                // again (and vice versa for "out").
                $quantity = (float) $adjustment->quantity;
                try {
                    StockTarget::move($adjustment->product_id, $adjustment->product_variant_id, $adjustment->type === 'in' ? -$quantity : $quantity);
                } catch (\Exception $e) {
                    throw new \Exception('Cannot delete: reversing this adjustment would take stock negative (some of it may have been sold or moved since). ' . $e->getMessage());
                }

                StockMovement::where('reference_type', 'adjustment')
                    ->where('reference_id', $adjustment->id)
                    ->delete();

                $adjustment->reverseAccounting();
                $adjustment->delete();
            });
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Adjustment deleted and stock reversed successfully!');
    }
}
