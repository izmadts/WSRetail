<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A discount code a shopper types at checkout (Settings > Ecommerce >
 * Offers). Usage is counted from the orders that carry the code, so a
 * cancelled order gives its use back automatically.
 */
class Coupon extends Model
{
    public const TYPES = ['percent' => '% off the order', 'fixed' => 'Fixed amount off'];

    protected $fillable = [
        'code', 'description', 'type', 'value', 'min_subtotal', 'max_discount',
        'free_shipping', 'usage_limit', 'once_per_customer', 'starts_on', 'ends_on', 'is_active',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_subtotal' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'free_shipping' => 'boolean',
        'once_per_customer' => 'boolean',
        'usage_limit' => 'integer',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_active' => 'boolean',
    ];

    public static function normalizeCode(?string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    public static function findByCode(?string $code): ?self
    {
        $code = static::normalizeCode($code);

        return $code === '' ? null : static::where('code', $code)->first();
    }

    /** Orders that used this code and were not cancelled. */
    public function usedCount(): int
    {
        return Sale::where('coupon_code', $this->code)->where('status', '!=', 'cancelled')->count();
    }

    /**
     * Why the code can't be used on this order, or null when it can.
     * $phone is the normalised contact phone, when known.
     */
    public function problemWith(float $subTotal, ?string $phone = null): ?string
    {
        $today = now()->startOfDay();
        if (!$this->is_active || ($this->starts_on && $this->starts_on->gt($today))) {
            return 'This coupon code is not valid.';
        }
        if ($this->ends_on && $this->ends_on->lt($today)) {
            return 'This coupon code has expired.';
        }
        if ($this->min_subtotal !== null && $subTotal < (float) $this->min_subtotal) {
            return 'This coupon needs an order of at least ' . Setting::get('currency_symbol', 'Rs.') . ' ' . number_format((float) $this->min_subtotal) . '.';
        }
        if ($this->usage_limit !== null && $this->usedCount() >= $this->usage_limit) {
            return 'This coupon code has been fully used.';
        }
        if ($this->once_per_customer && $phone && Sale::where('coupon_code', $this->code)
            ->where('contact_phone', $phone)->where('status', '!=', 'cancelled')->exists()) {
            return 'You have already used this coupon code.';
        }

        return null;
    }

    public function discountFor(float $subTotal): float
    {
        $discount = $this->type === 'fixed'
            ? (float) $this->value
            : $subTotal * (float) $this->value / 100;
        if ($this->max_discount !== null && (float) $this->max_discount > 0) {
            $discount = min($discount, (float) $this->max_discount);
        }

        return round(min($discount, $subTotal));
    }
}
