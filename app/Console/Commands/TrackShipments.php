<?php

namespace App\Console\Commands;

use App\Models\Shipment;
use App\Services\Couriers\ShipmentTracker;
use Illuminate\Console\Command;

class TrackShipments extends Command
{
    protected $signature = 'couriers:track';

    protected $description = 'Refresh courier status for shipments that are not delivered or returned yet';

    public function handle(ShipmentTracker $tracker): int
    {
        $count = 0;
        $checked = 0;

        Shipment::trackable()->orderBy('id')->chunkById(200, function ($shipments) use ($tracker, &$count, &$checked) {
            $checked += $shipments->count();
            $count += $tracker->refresh($shipments);
        });

        $this->info("Checked {$checked} shipment(s), {$count} status update(s).");

        return self::SUCCESS;
    }
}
