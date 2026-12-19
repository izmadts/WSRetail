<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\PurchaseItem;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PurchaseReturnController extends Controller
{
    public function index()
    {
        $returns = PurchaseReturn::with('supplier', 'purchase', 'createdBy')
            ->orderBy('created_at', 'desc')
            ->get();
        return view('admin.purchase-returns.index', compact('returns'));
    }

    public function create()
    {
        // Matches Purchase::scopeReceived() - 'partial' was previously
        // missing, so a partially-paid purchase (real stock/payable already
        // posted) couldn't be picked for a return through this screen.
        $purchases = Purchase::whereIn('status', ['received', 'partial', 'paid'])
            ->with('supplier')
            ->orderBy('created_at', 'desc')
            ->get();
        return view('admin.purchase-returns.create', compact('purchases'));
    }

    public function getPurchaseDetails($purchaseId)
    {
        $purchase = Purchase::with('items.product', 'supplier')->findOrFail($purchaseId);
        return response()->json($purchase);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'purchase_id' => 'required|exists:purchases,id',
            'return_date' => 'required|date',
            'reason' => 'nullable|string',
            'refund_method' => 'required|in:cash,credit,cheque,bank_transfer',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.purchase_item_id' => 'required|exists:purchase_items,id',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.tax' => 'nullable|numeric|min:0',
            'items.*.total_price' => 'required|numeric|min:0',
        ]);

        $purchase = Purchase::findOrFail($validated['purchase_id']);

        if (!in_array($purchase->status, ['received', 'partial', 'paid'])) {
            throw ValidationException::withMessages([
                'purchase_id' => "Purchase {$purchase->invoice_no} is {$purchase->status} - only received goods can be returned.",
            ]);
        }

        // Each line must belong to THIS purchase, can't exceed what's left
        // to return, and can't be valued above what was paid for it. The
        // product and variant come from the purchase line, not the form.
        $itemsData = [];
        foreach ($validated['items'] as $item) {
            $purchaseItem = PurchaseItem::with('product')->find($item['purchase_item_id']);
            if (!$purchaseItem || (int) $purchaseItem->purchase_id !== (int) $purchase->id) {
                throw ValidationException::withMessages([
                    'items' => 'One of the returned items does not belong to purchase ' . $purchase->invoice_no . '.',
                ]);
            }

            // whereHas('purchaseReturn') respects PurchaseReturn's soft-delete
            // scope - without it, a deleted return's items kept permanently
            // counting as "already returned" even though its stock/ledger
            // effect had been fully undone.
            $alreadyReturned = PurchaseReturnItem::where('purchase_item_id', $purchaseItem->id)
                ->whereHas('purchaseReturn')
                ->sum('quantity');
            $availableToReturn = round((float) $purchaseItem->quantity - (float) $alreadyReturned, 2);
            $name = $purchaseItem->product->name ?? 'item';

            if ((float) $item['quantity'] > $availableToReturn + 0.0001) {
                throw ValidationException::withMessages([
                    'items' => "Cannot return {$item['quantity']} of \"{$name}\" - only {$availableToReturn} available to return.",
                ]);
            }

            // Price per unit can't be above the original line's; tax is the
            // original line's tax for this share of the quantity, and the
            // discount at least that share of the original discount (the form
            // sends the WHOLE line's discount/tax even for a partial return).
            $quantity = (float) $item['quantity'];
            $share = (float) $purchaseItem->quantity > 0 ? $quantity / (float) $purchaseItem->quantity : 0;
            if ((float) $item['unit_price'] > (float) $purchaseItem->unit_price + 0.001) {
                throw ValidationException::withMessages([
                    'items' => "\"{$name}\": unit price Rs. " . number_format((float) $item['unit_price'], 2) . ' is higher than the original Rs. ' . number_format((float) $purchaseItem->unit_price, 2) . '.',
                ]);
            }
            $tax = round((float) $purchaseItem->tax * $share, 2);
            $discount = max(round((float) ($item['discount'] ?? 0), 2), round((float) $purchaseItem->discount * $share, 2));
            $lineTotal = round($quantity * (float) $item['unit_price'] - $discount + $tax, 2);

            $paidPerUnit = (float) $purchaseItem->quantity > 0 ? (float) $purchaseItem->total_price / (float) $purchaseItem->quantity : 0;
            $maxLine = round($paidPerUnit * $quantity, 2);
            if ($lineTotal > $maxLine + 0.01 || $lineTotal < 0) {
                throw ValidationException::withMessages([
                    'items' => "\"{$name}\": return value Rs. " . number_format($lineTotal, 2) . " is more than was paid for it (Rs. " . number_format($maxLine, 2) . " for {$quantity}).",
                ]);
            }

            $itemsData[] = [
                'purchase_item_id' => $purchaseItem->id,
                'product_id' => $purchaseItem->product_id,
                'product_variant_id' => $purchaseItem->product_variant_id,
                'quantity' => $quantity,
                'unit_price' => (float) $item['unit_price'],
                'discount' => $discount,
                'tax' => $tax,
                'total_price' => $lineTotal,
            ];
        }

        // sub_total is the gross amount; discount and tax are applied once
        // on top of it. (They used to be inside sub_total AND applied again,
        // so a line discount was taken off twice.)
        $subTotal = collect($itemsData)->sum(fn ($i) => $i['quantity'] * $i['unit_price']);
        $totalDiscount = collect($itemsData)->sum('discount');
        $totalTax = collect($itemsData)->sum('tax');
        $totalAmount = round($subTotal - $totalDiscount + $totalTax, 2);

        // A cash/bank/cheque refund means the supplier pays money back, which
        // is only possible for what we actually paid on this invoice (minus
        // earlier refunds). Anything beyond that must be 'credit' (reduces
        // what we owe). Ported from WSERP.
        if ($validated['refund_method'] !== 'credit') {
            $alreadyRefunded = (float) PurchaseReturn::where('purchase_id', $purchase->id)
                ->where('refund_method', '!=', 'credit')
                ->sum('total_amount');
            $refundable = max(0, round((float) $purchase->paid_amount - $alreadyRefunded, 2));

            if ($totalAmount > $refundable + 0.01) {
                throw ValidationException::withMessages([
                    'refund_method' => 'This return is Rs. ' . number_format($totalAmount, 2)
                        . ' but only Rs. ' . number_format($refundable, 2)
                        . ' has been paid to the supplier on invoice ' . $purchase->invoice_no . ' that can be refunded in cash/bank/cheque.'
                        . ' Choose "Credit" (reduces what you owe the supplier) instead.',
                ]);
            }
        }

        try {
            DB::transaction(function () use ($validated, $purchase, $itemsData, $subTotal, $totalDiscount, $totalTax, $totalAmount) {
            // Create purchase return
            $purchaseReturn = PurchaseReturn::create([
                'purchase_id' => $validated['purchase_id'],
                'supplier_id' => $purchase->supplier_id,
                'return_date' => $validated['return_date'],
                'reason' => $validated['reason'] ?? null,
                'sub_total' => $subTotal,
                'discount' => $totalDiscount,
                'tax' => $totalTax,
                'total_amount' => $totalAmount,
                'refund_method' => $validated['refund_method'],
                'notes' => $validated['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            // Create return items
            foreach ($itemsData as $itemData) {
                $purchaseReturn->items()->create($itemData);
            }

            // Items now exist, so it's safe to apply stock + accounting.
            $purchaseReturn->refresh();
            $purchaseReturn->updateStockAndAccounts();
            });
        } catch (\Exception $e) {
            // Catches PurchaseReturn's defensive throws (a missing
            // chart-of-accounts entry, etc.) - without this they surfaced as
            // a raw 500 error page instead of telling the admin what
            // actually went wrong.
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('admin.purchase-returns.index')
            ->with('success', 'Purchase return created successfully!');
    }

    public function show(PurchaseReturn $purchaseReturn)
    {
        $purchaseReturn->load('supplier', 'purchase', 'items.product', 'createdBy');
        return view('admin.purchase-returns.show', compact('purchaseReturn'));
    }

    public function destroy(PurchaseReturn $purchaseReturn)
    {
        try {
            // Model's deleting event handles reversing stock + accounting
            // (this event now actually exists - see PurchaseReturn::boot()).
            $purchaseReturn->delete();
        } catch (\Exception $e) {
            // Most likely: the returned-out stock has since been sold or
            // moved elsewhere, so undoing this return would take it negative.
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.purchase-returns.index')
            ->with('success', 'Purchase return deleted successfully!');
    }
}
