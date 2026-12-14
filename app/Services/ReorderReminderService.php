<?php

namespace App\Services;

use App\Models\ReorderReminder;
use App\Support\OrderDeskSettings;
use Illuminate\Support\Facades\DB;

/**
 * Repeat-order reminders. For every confirmed sale of a product that has
 * a course length (Product::course_days), one reminder per sale+product
 * falls due "course_days x quantity - lead days" after the sale date. A
 * reminder closes itself when the customer buys that product again, or
 * when its sale is cancelled. Idempotent: safe to run as often as wanted.
 */
class ReorderReminderService
{
    /** Only look this far back for new sales to remind about. */
    public const LOOKBACK_DAYS = 180;

    public function sync(): int
    {
        if (!OrderDeskSettings::reorderEnabled()) {
            return 0;
        }

        $lead = (int) OrderDeskSettings::get('orders_reorder_lead_days');

        $rows = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->whereIn('sales.status', ['confirmed', 'partial', 'paid'])
            ->whereNull('sales.deleted_at')
            ->whereNotNull('products.course_days')
            ->where('products.course_days', '>', 0)
            ->where('sales.sale_date', '>=', now()->subDays(self::LOOKBACK_DAYS)->toDateString())
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('reorder_reminders')
                ->whereColumn('reorder_reminders.sale_id', 'sales.id')
                ->whereColumn('reorder_reminders.product_id', 'sale_items.product_id'))
            ->groupBy('sales.id', 'sales.customer_id', 'sales.sale_date', 'sale_items.product_id', 'products.course_days')
            ->selectRaw('sales.id AS sale_id, sales.customer_id, sales.sale_date, sale_items.product_id, products.course_days, SUM(sale_items.quantity) AS qty')
            ->get();

        $now = now();
        $insert = [];
        foreach ($rows as $row) {
            $days = max(1, (int) floor((float) $row->qty)) * (int) $row->course_days - $lead;
            $insert[] = [
                'customer_id' => $row->customer_id,
                'sale_id' => $row->sale_id,
                'product_id' => $row->product_id,
                'due_on' => \Carbon\Carbon::parse($row->sale_date)->addDays(max(0, $days))->toDateString(),
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($insert, 500) as $chunk) {
            DB::table('reorder_reminders')->insertOrIgnore($chunk);
        }

        $this->closeStale();

        return count($insert);
    }

    private function closeStale(): void
    {
        // The customer already bought the same product again.
        ReorderReminder::where('status', 'pending')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('sales as later')
                ->join('sale_items as li', 'li.sale_id', '=', 'later.id')
                ->join('sales as original', 'original.id', '=', 'reorder_reminders.sale_id')
                ->whereColumn('later.customer_id', 'reorder_reminders.customer_id')
                ->whereColumn('li.product_id', 'reorder_reminders.product_id')
                ->whereColumn('later.sale_date', '>=', 'original.sale_date')
                ->where('later.id', '>', DB::raw('reorder_reminders.sale_id'))
                ->whereIn('later.status', ['draft', 'confirmed', 'partial', 'paid'])
                ->whereNull('later.deleted_at'))
            ->update(['status' => 'reordered', 'updated_at' => now()]);

        // The original sale was cancelled or deleted.
        ReorderReminder::where('status', 'pending')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('sales')
                ->whereColumn('sales.id', 'reorder_reminders.sale_id')
                ->where(fn ($w) => $w->where('sales.status', 'cancelled')->orWhereNotNull('sales.deleted_at')))
            ->update(['status' => 'skipped', 'updated_at' => now()]);
    }
}
