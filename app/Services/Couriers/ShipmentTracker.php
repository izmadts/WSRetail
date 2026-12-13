<?php

namespace App\Services\Couriers;

use App\Models\Shipment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/** Refreshes courier statuses for booked shipments. */
class ShipmentTracker
{
    /** Returns how many shipments got a status back. */
    public function refresh(Collection $shipments): int
    {
        $leopards = $shipments->where('courier', Shipment::COURIER_LEOPARDS)->filter(fn ($s) => $s->tracking_number);
        if ($leopards->isEmpty()) {
            return 0;
        }

        $client = LeopardsClient::connected();
        if (!$client) {
            return 0;
        }

        $updated = 0;
        foreach ($leopards->chunk(50) as $chunk) {
            try {
                $statuses = $client->track($chunk->pluck('tracking_number')->all());
            } catch (CourierException $e) {
                Log::warning('Leopards tracking failed', ['error' => $e->getMessage()]);
                continue;
            }

            foreach ($chunk as $shipment) {
                $status = $statuses[$shipment->tracking_number] ?? null;
                $shipment->last_tracked_at = now();
                if ($status !== null) {
                    $shipment->status = $status;
                    $shipment->is_final = Shipment::statusIsFinal($status);
                    $updated++;
                }
                $shipment->save();
            }
        }

        return $updated;
    }
}
