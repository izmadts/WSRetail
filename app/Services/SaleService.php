<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Traits\AccountingTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Single source of truth for everything that happens to stock and
 * accounting as a result of a sale: creating it, editing it, deleting it,
 * and recording payments against it. Mirrors PurchaseService's shape.
 *
 * All "apply"/"reverse" methods are idempotent - they check whether the
 * relevant StockMovement rows already exist before acting, so it is always
 * safe to call them more than once for the same sale. Nothing else in the
 * app (models, controllers) should create StockMovement or JournalEntry
 * rows for a sale directly - always go through this service.
 */
class SaleService
{
    use AccountingTrait;

    /**
     * Apply stock + inventory/revenue accounting for a sale.
     * IDEMPOTENT: no-op if stock movements already exist for this sale.
     */
    public function applyStockAndAccounting(Sale $sale)
    {
        DB::transaction(function () use ($sale) {
            // 'partial' included alongside 'confirmed'/'paid' - a sale with
            // a real partial payment is a completely normal state, and
            // omitting it here meant editing such a sale (syncItemsAndUpdate
            // calls this to re-apply after reversing) silently skipped
            // re-posting its stock/accounting, permanently losing them.
            if (!in_array($sale->status, ['confirmed', 'paid', 'partial'])) {
                return;
            }

            $alreadyApplied = StockMovement::where('reference_type', 'sale')
                ->where('reference_id', $sale->id)
                ->exists();

            if ($alreadyApplied) {
                Log::info('Stock/accounting already applied for sale, skipping', ['sale_id' => $sale->id]);
                return;
            }

            $sale->load('items', 'customer');

            $this->updateStock($sale);
            $this->createStockMovements($sale);
            $this->postAccounting($sale);
        });
    }

    /**
     * Reverse stock + inventory/revenue accounting for a sale. IDEMPOTENT:
     * no-op if no stock movements exist.
     *
     * Used by both the edit flow (syncItemsAndUpdate, which re-applies fresh
     * afterward) and full deletion (reverseForDeletion, below). Deliberately
     * does NOT touch recorded payments - editing a sale must leave its
     * payment history alone; deletion handles payments itself.
     */
    public function reverseStockAndAccounting(Sale $sale)
    {
        DB::transaction(function () use ($sale) {
            $hasMovements = StockMovement::where('reference_type', 'sale')
                ->where('reference_id', $sale->id)
                ->exists();

            if (!$hasMovements) {
                Log::info('No stock movements to reverse for sale, skipping', ['sale_id' => $sale->id]);
                return;
            }

            $sale->load('items');

            $this->reverseStock($sale);
            $this->deleteStockMovements($sale);
            $this->deleteJournalEntries($sale, 'sale');
        });
    }

    /**
     * Full teardown for a sale that's being deleted outright: reverses
     * stock/accounting (via reverseStockAndAccounting above), then also
     * removes any payments recorded against it and their journal
     * entries - without this, deleting a partially-paid sale leaves its
     * Cash/Receivable payment entries in the ledger forever with no sale
     * behind them. Not used by edits; those keep payment history intact.
     */
    public function reverseForDeletion(Sale $sale)
    {
        DB::transaction(function () use ($sale) {
            $this->reverseStockAndAccounting($sale);
            $this->deleteJournalEntries($sale, 'sale_payment');
            $sale->payments()->delete();
        });
    }

    /**
     * Reverse items + re-apply stock/accounting when a sale is edited.
     * Payments already recorded are left untouched. Sub-total is always
     * recomputed from the new item set (not trusted from the caller) so
     * revenue/COGS get re-posted for what the sale actually contains now,
     * not whatever total was on record before the edit.
     */
    public function syncItemsAndUpdate(Sale $sale, array $newItemsData)
    {
        DB::transaction(function () use ($sale, $newItemsData) {
            $this->reverseStockAndAccounting($sale);

            $sale->items()->delete();
            foreach ($newItemsData as $itemData) {
                $sale->items()->create($itemData);
            }

            $sale->refresh();
            $sale->sub_total = $sale->items()->sum('total_price');
            $sale->calculateTotals();

            // A sale that already carries real payments can't be silently
            // downgraded to draft/confirmed by whatever the edit form's
            // status field happened to submit - it must keep reflecting
            // what's actually been paid, same rule recordPayment() applies.
            if ((float) $sale->paid_amount > 0) {
                $sale->status = $sale->due_amount <= 0 ? 'paid' : 'partial';
            }

            $sale->save();

            if (in_array($sale->status, ['confirmed', 'paid', 'partial'])) {
                $this->applyStockAndAccounting($sale);
            }
        });
    }

    /**
     * Record a payment against a sale: creates the payment row, updates
     * paid_amount/due_amount/recovery_percentage/status, and posts the
     * cash-from-receivable journal entry for credit sales.
     */
    public function recordPayment(Sale $sale, $amount, $method = 'cash', $date = null, $referenceNo = null, $notes = null)
    {
        DB::transaction(function () use ($sale, $amount, $method, $date, $referenceNo, $notes) {
            $sale->payments()->create([
                'customer_id' => $sale->customer_id,
                'payment_date' => $date ?? now(),
                'amount' => $amount,
                'payment_method' => $method,
                'reference_no' => $referenceNo,
                'notes' => $notes ?? "Payment for Sale #{$sale->invoice_no}",
            ]);

            $sale->paid_amount = $sale->paid_amount + $amount;
            $sale->refreshDueAndStatus(true); // credit returns still reduce what is due
            $sale->save();

            $this->postPaymentAccounting($sale, $amount, $method);

            Log::info('Payment recorded for sale', [
                'sale_id' => $sale->id,
                'amount' => $amount,
                'paid_amount' => $sale->paid_amount,
                'due_amount' => $sale->due_amount,
                'status' => $sale->status,
            ]);
        });
    }

    // =============================================
    // INTERNAL HELPERS
    // =============================================

    /**
     * A variant line item's stock normally lives on the ProductVariant row,
     * not the parent Product - resolves and locks whichever one actually
     * holds the quantity for this item.
     *
     * Exception: a use_shared_stock product's variant (a packaging size
     * portioned out of one bulk pool - e.g. a 100g packet of loose
     * coriander powder bought/stocked only in kg) has no stock of its own.
     * Selling it really draws down the PARENT PRODUCT's stock, scaled by
     * the variant's conversion_factor - returned here as
     * [stockable, quantityToApply] so callers never need to know which
     * case they're in. The variant's own current_stock is left for
     * Product::syncSharedStockVariants() to keep display-correct instead.
     */
    private function resolveStockTarget($item): array
    {
        if ($item->product_variant_id) {
            $variant = \App\Models\ProductVariant::where('id', $item->product_variant_id)->lockForUpdate()->first();
            if (!$variant) {
                return [null, 0.0];
            }

            $usesSharedStock = $variant->conversion_factor
                && Product::where('id', $variant->product_id)->value('use_shared_stock');

            if ($usesSharedStock) {
                $product = Product::where('id', $variant->product_id)->lockForUpdate()->first();
                return [$product, floatval($item->quantity) * floatval($variant->conversion_factor)];
            }

            return [$variant, floatval($item->quantity)];
        }

        return [Product::where('id', $item->product_id)->lockForUpdate()->first(), floatval($item->quantity)];
    }

    /**
     * A storefront order placed while "Allow backorders" is on was accepted
     * with no stock on hand on purpose, so confirming it must not fail the
     * stock check - stock goes negative until the goods are purchased.
     * Admin/POS sales keep the strict check.
     */
    private function allowsBackorder(Sale $sale): bool
    {
        return $sale->source === 'customer_app'
            && \App\Models\Setting::get('storefront_allow_backorders', '0') === '1';
    }

    private function updateStock(Sale $sale)
    {
        $sharedStockProducts = [];
        $allowBackorder = $this->allowsBackorder($sale);

        foreach ($sale->items as $item) {
            // Locked for the duration of the enclosing transaction so two
            // sales of the same product submitted at nearly the same moment
            // can't both read the same starting stock and both pass the
            // sufficiency check below (a lost-update race that could
            // oversell into negative stock).
            [$stockable, $quantity] = $this->resolveStockTarget($item);
            if ($stockable) {
                if ($stockable->current_stock < $quantity && !$allowBackorder) {
                    $label = $stockable instanceof \App\Models\ProductVariant ? $stockable->label : $stockable->name;
                    throw new \Exception("Insufficient stock for product: {$label}. Available: {$stockable->current_stock}, Required: {$quantity}");
                }
                $stockable->current_stock = floatval($stockable->current_stock) - $quantity;
                $stockable->save();
                if ($stockable instanceof Product && $stockable->use_shared_stock) {
                    $sharedStockProducts[$stockable->id] = $stockable;
                }
            }
        }

        foreach ($sharedStockProducts as $product) {
            $product->syncSharedStockVariants();
        }
    }

    private function reverseStock(Sale $sale)
    {
        $sharedStockProducts = [];

        foreach ($sale->items as $item) {
            [$stockable, $quantity] = $this->resolveStockTarget($item);
            if ($stockable) {
                $stockable->current_stock = floatval($stockable->current_stock) + $quantity;
                $stockable->save();
                if ($stockable instanceof Product && $stockable->use_shared_stock) {
                    $sharedStockProducts[$stockable->id] = $stockable;
                }
            }
        }

        foreach ($sharedStockProducts as $product) {
            $product->syncSharedStockVariants();
        }
    }

    private function createStockMovements(Sale $sale)
    {
        foreach ($sale->items as $item) {
            [$stockable, $quantity] = $this->resolveStockTarget($item);
            if ($stockable) {
                // stock_before/after reflect whatever row actually moved
                // (the bulk product, for a shared-stock variant) - quantity
                // stays in the line item's own unit (e.g. "3" packets, not
                // "0.3" kg) since that's what a human reading this movement
                // against a variant label actually expects to see.
                $oldStock = floatval($stockable->current_stock) + $quantity;

                StockMovement::create([
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'type' => 'out',
                    'reference_type' => 'sale',
                    'reference_id' => $sale->id,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'total_price' => $item->total_price,
                    'stock_before' => $oldStock,
                    'stock_after' => $stockable->current_stock,
                    'notes' => "Sale #{$sale->invoice_no}" . ($sale->customer ? " - Customer: {$sale->customer->name}" : ''),
                ]);
            }
        }
    }

    private function deleteStockMovements(Sale $sale)
    {
        StockMovement::where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->delete();
    }

    private function postAccounting(Sale $sale)
    {
        $inventoryAccount = Account::where('code', '1030')->first();
        $revenueAccount = Account::where('code', '4010')->first();
        $receivableAccount = Account::where('code', '1040')->first();
        $cashAccount = Account::where('code', '1010')->first();

        // Thrown (not logged-and-skipped) because updateStock() has already
        // run by the time this executes - silently returning would leave
        // inventory moved with zero ledger trail. The whole call is wrapped
        // in applyStockAndAccounting()'s DB::transaction, so throwing here
        // correctly rolls the stock change back too.
        if (!$inventoryAccount || !$revenueAccount) {
            throw new \Exception("Cannot post sale accounting: required chart-of-accounts entries (1030/4010) not found for sale #{$sale->id}.");
        }

        if (!$receivableAccount || !$cashAccount) {
            throw new \Exception("Cannot post sale accounting: required chart-of-accounts entries (1010/1040) not found for sale #{$sale->id}.");
        }

        // Only money actually in hand can be debited to Cash. A cash-term
        // sale used to debit Cash for its FULL total at posting, even when
        // nothing had been paid yet - every storefront COD order (always
        // payment_term 'cash', paid 0) overstated Cash by its whole total on
        // confirm. Now whatever isn't paid yet goes to Receivable, exactly
        // like a credit sale, and postPaymentAccounting() draws it down as
        // real payments arrive.
        //
        // Payments that already posted their own 'sale_payment' entry are
        // not counted again here, so a repost (edit, Reconcile) of a sale
        // whose payments are already on the books gives the same result.
        $postedPayments = (float) JournalEntry::where('reference_type', 'sale_payment')
            ->where('reference_id', $sale->id)
            ->where('type', 'debit')
            ->sum('amount');
        $paidNow = $sale->payment_term == 'cash'
            ? max(0, round((float) $sale->paid_amount - $postedPayments, 2))
            : 0.0;
        $paidNow = min($paidNow, round((float) $sale->total_amount, 2));
        $dueNow = round((float) $sale->total_amount - $paidNow, 2);

        $entries = [];
        if ($paidNow > 0.009) {
            $entries[] = [
                'account_id' => $cashAccount->id,
                'type' => 'debit',
                'amount' => $paidNow,
                'description' => "Cash Sale #{$sale->invoice_no}",
            ];
        }
        if ($dueNow > 0.009 || $paidNow <= 0.009) { // a Rs 0 sale still gets its pair of rows
            $entries[] = [
                'account_id' => $receivableAccount->id,
                'type' => 'debit',
                'amount' => $dueNow,
                'description' => ($sale->payment_term == 'cash' ? "Sale #{$sale->invoice_no} - payment still due" : "Credit Sale #{$sale->invoice_no}")
                    . ($sale->customer ? " - Customer: {$sale->customer->name}" : ''),
            ];
        }

        $entries[] = [
            'account_id' => $revenueAccount->id,
            'type' => 'credit',
            'amount' => $sale->total_amount,
            'description' => "Sale Revenue #{$sale->invoice_no}",
        ];

        // COGS: debit expense, credit inventory for the cost of goods sold.
        // Snapshot each item's unit cost the first time it's applied so a
        // later sales return can reverse COGS at the price actually posted
        // here, not whatever the product's cost has drifted to by then.
        $cogsAmount = 0;
        foreach ($sale->items as $item) {
            $unitCost = $item->unit_cost;
            if ($unitCost === null) {
                $costSource = $item->product_variant_id
                    ? \App\Models\ProductVariant::find($item->product_variant_id)
                    : Product::find($item->product_id);
                $unitCost = floatval($costSource->purchase_price ?? 0);
                $item->unit_cost = $unitCost;
                $item->saveQuietly();
            }
            $cogsAmount += floatval($item->quantity) * floatval($unitCost);
        }

        if ($cogsAmount > 0) {
            $cogsAccount = Account::where('code', '5010')->first();
            if ($cogsAccount) {
                $entries[] = [
                    'account_id' => $cogsAccount->id,
                    'type' => 'debit',
                    'amount' => $cogsAmount,
                    'description' => "COGS for Sale #{$sale->invoice_no}",
                ];

                $entries[] = [
                    'account_id' => $inventoryAccount->id,
                    'type' => 'credit',
                    'amount' => $cogsAmount,
                    'description' => "Inventory reduction for Sale #{$sale->invoice_no}",
                ];
            }
        }

        $this->postDoubleEntry($entries, 'sale', $sale->id, $sale->sale_date);

        Log::info("Accounting entries posted for sale: {$sale->invoice_no}");
    }

    private function postPaymentAccounting(Sale $sale, $amount, $method = 'cash', $date = null)
    {
        // Guards against posting a payment (Dr Cash / Cr Receivable) for a
        // sale whose own Dr Receivable / Cr Revenue entry was never posted
        // (e.g. still 'draft') - that would credit down a receivable
        // balance that was never actually debited up. A cash-term draft is
        // left alone: postAccounting() debits Cash for what was paid once
        // it's confirmed.
        $hasBaseEntry = JournalEntry::where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->exists();
        if (!$hasBaseEntry) {
            if ($sale->payment_term !== 'credit') {
                return;
            }
            throw new \Exception("Cannot record payment: Sale #{$sale->invoice_no} has not been confirmed/posted yet.");
        }

        // Only a sale that posted a Receivable leg has anything to collect.
        // Older cash sales debited Cash for the full total at posting, so a
        // payment against one of those must not post again.
        $hasReceivableLeg = JournalEntry::where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->where('account_id', Account::where('code', '1040')->value('id'))
            ->where('type', 'debit')
            ->exists();
        if (!$hasReceivableLeg) {
            return;
        }

        // Routes to Cash(1010) or Bank(1020) based on the payment method the
        // form actually collected - same 2-way split Expense/Income already
        // use (Expense.php:103). Previously this always hit 1010 regardless
        // of $method, so a payment explicitly recorded as "Bank Transfer" or
        // "Cheque" via Add Payment silently posted to Cash instead - the
        // Cash account absorbed money that never touched it while Bank
        // never moved, which is exactly what a real bank reconciliation
        // would catch as wrong. Confirmed live: a bank-transfer payment
        // left the Bank account balance untouched before this fix.
        $debitAccount = $method === 'cash'
            ? Account::where('code', '1010')->first()
            : Account::where('code', '1020')->first();
        $receivableAccount = Account::where('code', '1040')->first();

        if (!$debitAccount || !$receivableAccount) {
            throw new \Exception("Cannot post sale payment accounting: required chart-of-accounts entries (1010/1020/1040) not found for sale #{$sale->id}.");
        }

        $this->postDoubleEntry([
            [
                'account_id' => $debitAccount->id,
                'type' => 'debit',
                'amount' => $amount,
                'description' => "Payment received for Sale #{$sale->invoice_no}",
            ],
            [
                'account_id' => $receivableAccount->id,
                'type' => 'credit',
                'amount' => $amount,
                'description' => "Payment received for Sale #{$sale->invoice_no}",
            ],
        ], 'sale_payment', $sale->id, $date ? \Carbon\Carbon::parse($date) : null);
    }

    private function deleteJournalEntries(Sale $sale, $referenceType = 'sale')
    {
        JournalEntry::where('reference_type', $referenceType)
            ->where('reference_id', $sale->id)
            ->delete();
    }

    /**
     * Repost ONLY the 'sale' journal entries, without touching stock. See
     * PurchaseService::repostAccountingOnly() for why this exists -
     * applyStockAndAccounting()'s idempotency guard checks
     * StockMovement, not JournalEntry, so it can't repair a sale whose
     * StockMovement rows exist but whose journal entries were lost. Caller
     * is responsible for confirming the sale's status still warrants
     * posting (see applyStockAndAccounting()'s own status check).
     */
    public function repostAccountingOnly(Sale $sale): bool
    {
        if (JournalEntry::where('reference_type', 'sale')->where('reference_id', $sale->id)->exists()) {
            return false;
        }

        $sale->load('items', 'customer');

        DB::transaction(function () use ($sale) {
            $this->postAccounting($sale);
        });

        return true;
    }

    /**
     * Repost ALL 'sale_payment' journal entries for a sale from its real
     * SalePayment rows - same "delete everything, replay from source" idea
     * as PurchaseService::repostAllPaymentAccounting().
     */
    public function repostAllPaymentAccounting(Sale $sale): void
    {
        DB::transaction(function () use ($sale) {
            $this->deleteJournalEntries($sale, 'sale_payment');

            // postPaymentAccounting() itself skips a sale that never posted a
            // Receivable leg (an older cash sale paid in full at posting).
            foreach ($sale->payments()->orderBy('payment_date')->get() as $payment) {
                $this->postPaymentAccounting($sale, $payment->amount, $payment->payment_method, $payment->payment_date);
            }
        });
    }
}
