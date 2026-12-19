<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SalesReturnController extends Controller
{
    public function index()
    {
        $returns = SalesReturn::with('customer', 'sale', 'createdBy')
            ->orderBy('created_at', 'desc')
            ->get();
        return view('admin.sales-returns.index', compact('returns'));
    }

    public function create()
    {
        // A confirmed (unpaid credit) sale already has real stock/revenue
        // posted and is just as legitimate a target for a return as a paid
        // or partially-paid one - excluding it just forced a workaround.
        $sales = Sale::whereIn('status', ['confirmed', 'partial', 'paid'])
            ->with('customer')
            ->orderBy('created_at', 'desc')
            ->get();
        return view('admin.sales-returns.create', compact('sales'));
    }

    public function getSaleDetails($saleId)
    {
        $sale = Sale::with('items.product', 'customer')->findOrFail($saleId);
        return response()->json($sale);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'sale_id' => 'required|exists:sales,id',
            'return_date' => 'required|date',
            'reason' => 'nullable|string',
            'refund_method' => 'required|in:cash,credit,cheque,bank_transfer',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.sale_item_id' => 'required|exists:sale_items,id',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.tax' => 'nullable|numeric|min:0',
            'items.*.total_price' => 'required|numeric|min:0',
        ]);

        $sale = Sale::findOrFail($validated['sale_id']);

        // Only a posted sale has stock and revenue to reverse - a draft or
        // cancelled one never moved anything.
        if (!in_array($sale->status, ['confirmed', 'partial', 'paid'])) {
            throw ValidationException::withMessages([
                'sale_id' => "Sale {$sale->invoice_no} is {$sale->status} - only a confirmed, partial or paid sale can be returned.",
            ]);
        }

        // Every line is checked against the sale line it claims to return:
        // it must belong to THIS sale, can't exceed what's left to return,
        // and can't be refunded at more than it was sold for. The product
        // and variant are taken from the sale line, never from the form.
        // Before this, a return could name another sale's item, or a price
        // of 999 for an item sold at 150, and the extra was paid out.
        $itemsData = [];
        foreach ($validated['items'] as $item) {
            $saleItem = SaleItem::with('product')->find($item['sale_item_id']);
            if (!$saleItem || (int) $saleItem->sale_id !== (int) $sale->id) {
                throw ValidationException::withMessages([
                    'items' => 'One of the returned items does not belong to sale ' . $sale->invoice_no . '.',
                ]);
            }

            // whereHas('salesReturn') matters here: SalesReturnItem rows
            // aren't soft-deleted themselves, only their parent SalesReturn
            // is, so a plain where() would still count a deleted return.
            $alreadyReturned = SalesReturnItem::where('sale_item_id', $saleItem->id)
                ->whereHas('salesReturn')
                ->sum('quantity');
            $available = round((float) $saleItem->quantity - (float) $alreadyReturned, 2);
            $name = $saleItem->product->name ?? 'item';

            if ((float) $item['quantity'] > $available + 0.0001) {
                throw ValidationException::withMessages([
                    'items' => "Cannot return {$item['quantity']} of \"{$name}\" - only {$available} remaining available to return.",
                ]);
            }

            // Price per unit can't be above the original line's; tax is the
            // original line's tax for this share of the quantity, and the
            // discount at least that share of the original discount (the form
            // sends the WHOLE line's discount/tax even for a partial return).
            $quantity = (float) $item['quantity'];
            $share = (float) $saleItem->quantity > 0 ? $quantity / (float) $saleItem->quantity : 0;
            if ((float) $item['unit_price'] > (float) $saleItem->unit_price + 0.001) {
                throw ValidationException::withMessages([
                    'items' => "\"{$name}\": unit price Rs. " . number_format((float) $item['unit_price'], 2) . ' is higher than the original Rs. ' . number_format((float) $saleItem->unit_price, 2) . '.',
                ]);
            }
            $tax = round((float) $saleItem->tax * $share, 2);
            $discount = max(round((float) ($item['discount'] ?? 0), 2), round((float) $saleItem->discount * $share, 2));
            $lineTotal = round($quantity * (float) $item['unit_price'] - $discount + $tax, 2);

            // What this many units really cost the customer on the sale line
            // (its own discount and tax included).
            $soldPerUnit = (float) $saleItem->quantity > 0 ? (float) $saleItem->total_price / (float) $saleItem->quantity : 0;
            $maxLine = round($soldPerUnit * $quantity, 2);
            if ($lineTotal > $maxLine + 0.01 || $lineTotal < 0) {
                throw ValidationException::withMessages([
                    'items' => "\"{$name}\": return value Rs. " . number_format($lineTotal, 2) . " is more than it was sold for (Rs. " . number_format($maxLine, 2) . " for {$quantity}).",
                ]);
            }

            $itemsData[] = [
                'sale_item_id' => $saleItem->id,
                'product_id' => $saleItem->product_id,
                'product_variant_id' => $saleItem->product_variant_id,
                'quantity' => $quantity,
                'unit_price' => (float) $item['unit_price'],
                'discount' => $discount,
                'tax' => $tax,
                'total_price' => $lineTotal,
            ];
        }

        // sub_total is the gross pre-discount/tax total (matching Sale's own
        // convention) - discount/tax are applied once, on top of it.
        $subTotal = collect($itemsData)->sum(fn ($i) => $i['quantity'] * $i['unit_price']);
        $totalDiscount = collect($itemsData)->sum('discount');
        $totalTax = collect($itemsData)->sum('tax');
        $totalAmount = round($subTotal - $totalDiscount + $totalTax, 2);

        // All returns together can't exceed the sale's own total (this also
        // covers an invoice-level discount the line prices don't show).
        $previousReturns = (float) SalesReturn::where('sale_id', $sale->id)->sum('total_amount');
        $returnable = round((float) $sale->total_amount - $previousReturns, 2);
        if ($totalAmount > $returnable + 0.01) {
            throw ValidationException::withMessages([
                'items' => 'This return is Rs. ' . number_format($totalAmount, 2) . ' but only Rs. ' . number_format(max(0, $returnable), 2)
                    . ' of invoice ' . $sale->invoice_no . ' is left to return.',
            ]);
        }

        // A cash/bank/cheque refund pays money OUT, so it can only give back
        // what the customer actually paid on this invoice (minus earlier
        // refunds paid out). Anything beyond that was never paid and must be
        // settled as 'credit' (reduces what they owe). Ported from WSERP.
        if ($validated['refund_method'] !== 'credit') {
            $alreadyRefunded = (float) SalesReturn::where('sale_id', $sale->id)
                ->where('refund_method', '!=', 'credit')
                ->sum('total_amount');
            $refundable = max(0, round((float) $sale->paid_amount - $alreadyRefunded, 2));

            if ($totalAmount > $refundable + 0.01) {
                throw ValidationException::withMessages([
                    'refund_method' => 'This return is Rs. ' . number_format($totalAmount, 2)
                        . ' but the customer has only paid Rs. ' . number_format($refundable, 2)
                        . ' on invoice ' . $sale->invoice_no . ' that can be refunded in cash/bank/cheque.'
                        . ' Choose "Credit" (reduces what the customer owes) instead.',
                ]);
            }
        }

        try {
            DB::transaction(function () use ($validated, $sale, $itemsData, $subTotal, $totalDiscount, $totalTax, $totalAmount) {
            $salesReturn = SalesReturn::create([
                'sale_id' => $validated['sale_id'],
                'customer_id' => $sale->customer_id,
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

            foreach ($itemsData as $itemData) {
                $salesReturn->items()->create($itemData);
            }

            // Items now exist - safe to reverse stock/accounting.
            // (This used to run in a model created() hook that fired before
            // any items existed, making it a silent no-op.)
            $salesReturn->load('items.product', 'items.saleItem');
            $salesReturn->reverseStockAndAccounting();
            });
        } catch (\Exception $e) {
            // Catches SalesReturn's defensive throws (a missing
            // chart-of-accounts entry, etc.) - without this they surfaced as
            // a raw 500 error page instead of telling the admin what
            // actually went wrong.
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('admin.sales-returns.index')
            ->with('success', 'Sales return created successfully!');
    }

    public function show(SalesReturn $salesReturn)
    {
        $salesReturn->load('customer', 'sale', 'items.product', 'createdBy');
        return view('admin.sales-returns.show', compact('salesReturn'));
    }

    public function destroy(SalesReturn $salesReturn)
    {
        try {
            // Model's deleting event will handle reversing
            $salesReturn->delete();
        } catch (\Exception $e) {
            // Most likely: some of the returned stock has since been sold or
            // moved elsewhere, so undoing this return would take it negative.
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.sales-returns.index')
            ->with('success', 'Sales return deleted successfully!');
    }
}
