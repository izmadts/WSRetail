<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Sale extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'invoice_no', 'customer_id', 'location_id', 'source', 'external_order_id', 'sale_date', 'due_date',
        'payment_term', 'payment_method', 'status', 'sub_total', 'discount', 'discount_type', 'coupon_code', 'discount_details',
        'tax', 'shipping_cost', 'total_amount',
        'paid_amount', 'due_amount', 'refunded_amount', 'notes',
        'billing_address', 'shipping_address', 'created_by',
        'contact_phone', 'confirmation_status', 'confirmation_attempts', 'follow_up_at'
    ];

    protected $casts = [
        'sale_date' => 'date',
        'due_date' => 'date',
        'sub_total' => 'decimal:2',
        'discount' => 'decimal:2',
        'discount_details' => 'array',
        'tax' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'due_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'billing_address' => 'array',
        'shipping_address' => 'array',
        'follow_up_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($sale) {
            if (empty($sale->invoice_no)) {
                // Temporary placeholder, unique on its own - swapped for the
                // pretty id-based number right after insert (see created()
                // below). Avoids the collision window a timestamp-only
                // scheme has when two sales land in the same second.
                $sale->invoice_no = 'SA-TMP-' . (string) Str::uuid();
            }
            $sale->calculateTotals();
        });

        static::created(function ($sale) {
            if (str_starts_with($sale->invoice_no, 'SA-TMP-')) {
                $sale->invoice_no = 'SA-' . $sale->created_at->format('ymd') . '-' . str_pad($sale->id, 5, '0', STR_PAD_LEFT);
                $sale->saveQuietly();
            }
        });

        static::updating(function ($sale) {
            $sale->calculateTotals();
        });
    }

    public function contactLogs()
    {
        return $this->hasMany(OrderContactLog::class)->latest('id');
    }

    /** Online-store orders still waiting for a call/WhatsApp confirmation. */
    public function scopeAwaitingConfirmation($query)
    {
        return $query->where('source', 'customer_app')->where('status', 'draft');
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class)->latest('id');
    }

    /** The current (non-voided) courier booking, if any. */
    public function activeShipment()
    {
        return $this->hasOne(Shipment::class)->whereNull('voided_at')->latestOfMany();
    }

    public function calculateTotals()
    {
        $discountAmount = $this->discount_type == 'percentage'
            ? ($this->sub_total * $this->discount / 100)
            : $this->discount;

        $this->total_amount = $this->sub_total - $discountAmount + $this->tax + $this->shipping_cost;
        // refunded_amount defaults to 0 in the database but isn't
        // necessarily set on the in-memory model yet the first time this
        // runs (creating() fires before the insert) - null-coalesce so a
        // brand-new sale doesn't compute due_amount against null.
        // Only CREDIT returns reduce what is still owed. A cash/bank refund
        // gives the money back instead, so due doesn't move (see
        // creditReturnedAmount()).
        $this->due_amount = $this->total_amount - $this->paid_amount - $this->creditReturnedAmount();
    }

    /**
     * Total of this sale's returns settled as 'credit' - the ones that reduce
     * what the customer owes (SalesReturn::reverseAccounting credits
     * Receivable for them). A cash/bank/cheque refund hands money back, so it
     * leaves due alone. refunded_amount keeps the total of ALL returns, for
     * display.
     */
    public function creditReturnedAmount(?int $excludeReturnId = null): float
    {
        if (!$this->exists) {
            return 0.0;
        }

        return (float) SalesReturn::where('sale_id', $this->id)
            ->where('refund_method', 'credit')
            ->when($excludeReturnId, fn ($q) => $q->where('id', '!=', $excludeReturnId))
            ->sum('total_amount');
    }

    /**
     * The one place due_amount/status are derived after payments and
     * returns. Doesn't save. Status is only re-derived for a posted sale
     * unless $alwaysSetStatus.
     */
    public function refreshDueAndStatus(bool $alwaysSetStatus = false, ?int $excludeReturnId = null): void
    {
        $this->due_amount = round((float) $this->total_amount - (float) $this->paid_amount - $this->creditReturnedAmount($excludeReturnId), 2);

        if ($alwaysSetStatus || in_array($this->status, ['confirmed', 'partial', 'paid'])) {
            $this->status = $this->due_amount <= 0.01
                ? 'paid'
                : ((float) $this->paid_amount > 0.01 ? 'partial' : 'confirmed');
        }
    }

    // Accessors
    //
    // Missing until now - every other status-bearing model in this app
    // (Expense, MoneyTransfer, ...) has these, but Sale
    // never did. resources/views/admin/sales/index.blade.php already
    // references $sale->status_label/status_color, so the status badge on
    // every sales list has been rendering blank this whole time - not a
    // template bug, a missing accessor.
    public function getStatusLabelAttribute()
    {
        $labels = [
            'draft' => 'Draft',
            'confirmed' => 'Confirmed',
            'partial' => 'Partial',
            'paid' => 'Paid',
            'cancelled' => 'Cancelled',
        ];
        return $labels[$this->status] ?? ucfirst($this->status);
    }

    public function getStatusColorAttribute()
    {
        $colors = [
            'draft' => 'bg-gray-100 text-gray-800',
            'confirmed' => 'bg-blue-100 text-blue-800',
            'partial' => 'bg-yellow-100 text-yellow-800',
            'paid' => 'bg-green-100 text-green-800',
            'cancelled' => 'bg-red-100 text-red-800',
        ];
        return $colors[$this->status] ?? 'bg-gray-100 text-gray-800';
    }

    // Relationships
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments()
    {
        return $this->hasMany(SalePayment::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->whereIn('status', ['draft', 'confirmed', 'partial']);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'paid');
    }

    // Orders placed by a customer through the customer API, still awaiting
    // an admin to confirm (which is what actually commits stock and posts
    // ledger entries - see SaleService::applyStockAndAccounting).
    public function scopePendingCustomerOrders($query)
    {
        return $query->where('source', 'customer_app')->where('status', 'draft');
    }

    // Helpers
    public function isPaid()
    {
        return $this->due_amount <= 0;
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    /** e.g. "coupon HERB10, prepaid 5%" - where a storefront discount came from. */
    public function discountSourceLabel(): string
    {
        return collect($this->discount_details ?? [])->map(fn ($d) => match ($d['type'] ?? null) {
            'coupon' => 'coupon ' . ($d['code'] ?? ''),
            'prepaid' => 'prepaid ' . ($d['percent'] ?? '') . '%',
            default => null,
        })->filter()->implode(', ');
    }
}
