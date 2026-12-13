<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    public const COURIER_LEOPARDS = 'leopards';

    /** Tracking stops after this many days even if no final status arrived. */
    public const TRACK_FOR_DAYS = 30;

    protected $fillable = [
        'sale_id', 'courier', 'tracking_number', 'slip_url', 'status', 'is_final',
        'weight_grams', 'pieces', 'cod_amount', 'destination_city_id', 'destination_city',
        'booked_by', 'last_tracked_at', 'voided_at',
    ];

    protected $casts = [
        'is_final' => 'boolean',
        'cod_amount' => 'decimal:2',
        'last_tracked_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function bookedBy()
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('voided_at');
    }

    /** Shipments still worth asking the courier about. */
    public function scopeTrackable($query)
    {
        return $query->active()
            ->where('is_final', false)
            ->whereNotNull('tracking_number')
            ->where('created_at', '>=', now()->subDays(self::TRACK_FOR_DAYS));
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * Courier status names aren't documented, so "final" is a loose match:
     * delivered (but not "undelivered") or returned to the shipper.
     */
    public static function statusIsFinal(?string $status): bool
    {
        $s = strtolower(trim((string) $status));
        if ($s === '') {
            return false;
        }

        return ($s === 'delivered' || (str_contains($s, 'delivered') && !str_contains($s, 'undelivered') && !str_contains($s, 'not delivered')))
            || str_contains($s, 'returned to shipper')
            || str_contains($s, 'return delivered');
    }

    public function statusColor(): string
    {
        $s = strtolower((string) $this->status);

        return match (true) {
            $this->isVoided() => 'bg-gray-100 text-gray-600',
            str_contains($s, 'return') => 'bg-red-100 text-red-800',
            $this->is_final => 'bg-green-100 text-green-800',
            default => 'bg-blue-100 text-blue-800',
        };
    }
}
