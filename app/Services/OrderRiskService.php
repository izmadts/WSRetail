<?php

namespace App\Services;

use App\Models\BlockedPhone;
use App\Models\Sale;
use App\Support\OrderDeskSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fake/risky COD order signals for online orders, worked out from the
 * order's normalised phone: blocklist, earlier fake/cancelled orders,
 * courier returns vs deliveries, and how many orders that phone placed
 * in the 24 hours up to this one. Computed live so a return recorded
 * yesterday shows on today's order. Batched: a fixed handful of queries
 * per page, whatever the number of orders.
 */
class OrderRiskService
{
    /** @return array<int, array> keyed by sale id */
    public function forSales(Collection $sales): array
    {
        $phones = $sales->pluck('contact_phone')->filter()->unique()->values();
        if ($phones->isEmpty()) {
            return $sales->mapWithKeys(fn ($s) => [$s->id => $this->summarise([], 0)])->all();
        }

        $blocked = BlockedPhone::whereIn('phone', $phones)->pluck('phone')->flip();

        $history = Sale::whereIn('contact_phone', $phones)
            ->selectRaw("contact_phone,
                SUM(CASE WHEN confirmation_status = 'fake' THEN 1 ELSE 0 END) AS fake,
                SUM(CASE WHEN status = 'cancelled' AND (confirmation_status IS NULL OR confirmation_status <> 'fake') THEN 1 ELSE 0 END) AS cancelled")
            ->groupBy('contact_phone')
            ->get()->keyBy('contact_phone');

        $shipping = DB::table('shipments')
            ->join('sales', 'sales.id', '=', 'shipments.sale_id')
            ->whereIn('sales.contact_phone', $phones)
            ->whereNull('shipments.voided_at')
            ->where('shipments.is_final', true)
            ->selectRaw("sales.contact_phone,
                SUM(CASE WHEN LOWER(shipments.status) LIKE '%return%' THEN 1 ELSE 0 END) AS returned,
                SUM(CASE WHEN LOWER(shipments.status) NOT LIKE '%return%' THEN 1 ELSE 0 END) AS delivered")
            ->groupBy('sales.contact_phone')
            ->get()->keyBy('contact_phone');

        $earliest = $sales->min('created_at');
        $recent = Sale::whereIn('contact_phone', $phones)
            ->where('source', 'customer_app')
            ->where('created_at', '>=', $earliest ? $earliest->copy()->subDay() : now()->subDay())
            ->get(['id', 'contact_phone', 'created_at'])
            ->groupBy('contact_phone');

        $result = [];
        foreach ($sales as $sale) {
            $phone = $sale->contact_phone;
            if (!$phone) {
                $result[$sale->id] = $this->summarise([], 0);
                continue;
            }

            $inWindow = collect($recent[$phone] ?? [])->filter(
                fn ($o) => $o->created_at <= $sale->created_at && $o->created_at > $sale->created_at->copy()->subDay()
            )->count();

            $result[$sale->id] = $this->summarise([
                'blocked' => isset($blocked[$phone]),
                'fake' => (int) ($history[$phone]->fake ?? 0),
                'cancelled' => (int) ($history[$phone]->cancelled ?? 0),
                'returned' => (int) ($shipping[$phone]->returned ?? 0),
                'delivered' => (int) ($shipping[$phone]->delivered ?? 0),
            ], $inWindow);
        }

        return $result;
    }

    public function forSale(Sale $sale): array
    {
        return $this->forSales(collect([$sale]))[$sale->id];
    }

    private function summarise(array $c, int $recent): array
    {
        $c += ['blocked' => false, 'fake' => 0, 'cancelled' => 0, 'returned' => 0, 'delivered' => 0];
        $max = OrderDeskSettings::maxPerDay();

        $flags = [];
        if ($c['blocked']) {
            $flags[] = 'Blocked number';
        }
        if ($c['fake']) {
            $flags[] = $c['fake'] . ' fake before';
        }
        if ($c['returned']) {
            $flags[] = $c['returned'] . ' returned';
        }
        if ($c['cancelled'] >= 2) {
            $flags[] = $c['cancelled'] . ' cancelled';
        }
        if ($max > 0 && $recent > $max) {
            $flags[] = $recent . ' orders in 24h';
        }

        $level = match (true) {
            $c['blocked'] || $c['fake'] > 0 || $c['returned'] >= 2 => 'high',
            $flags !== [] => 'medium',
            $c['delivered'] > 0 => 'trusted',
            default => 'new',
        };

        return $c + ['recent' => $recent, 'flags' => $flags, 'level' => $level];
    }
}
