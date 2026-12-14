<?php

namespace App\Support;

use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Setting;

/**
 * Settings > Ecommerce > Reviews and > Offers: review rules, prepaid
 * discount and the one-click checkout upsell. All values live in the
 * settings table, so every store using WSRetail sets its own.
 */
class SalesSettings
{
    public const DEFAULTS = [
        'reviews_enabled' => '1',
        'reviews_auto_approve' => '0',
        'reviews_buyers_only' => '0',
        'offers_prepaid_percent' => '0',
        'offers_prepaid_max' => '',
        'offers_prepaid_methods' => '[]',
        'offers_upsell_enabled' => '0',
        'offers_upsell_product_id' => '',
        'offers_upsell_price' => '',
        'offers_upsell_headline' => 'Add this to your order at a special price',
    ];

    public static function get(string $key): string
    {
        return (string) Setting::get($key, self::DEFAULTS[$key]);
    }

    public static function flag(string $key): bool
    {
        // A module the license doesn't include reads as switched off.
        if (str_starts_with($key, 'reviews_') && !Modules::enabled('reviews')) {
            return false;
        }
        if (str_starts_with($key, 'offers_') && !Modules::enabled('offers')) {
            return false;
        }

        return self::get($key) === '1';
    }

    public static function set(string $key, $value): void
    {
        Setting::set($key, (string) $value);
    }

    // ---- Prepaid discount -------------------------------------------------

    public static function prepaidPercent(): float
    {
        if (!Modules::enabled('offers')) {
            return 0.0;
        }

        return max(0, min(50, (float) self::get('offers_prepaid_percent')));
    }

    /** @return int[] payment_methods ids that count as paying in advance */
    public static function prepaidMethodIds(): array
    {
        $ids = json_decode(self::get('offers_prepaid_methods'), true);

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }

    /** Names as the storefront sends them in payment_method. */
    public static function prepaidMethodNames(): array
    {
        $ids = self::prepaidMethodIds();
        if (!$ids) {
            return [];
        }

        return PaymentMethod::enabled()->whereIn('id', $ids)->pluck('name')->all();
    }

    public static function isPrepaid(?string $paymentMethod): bool
    {
        return $paymentMethod !== null && self::prepaidPercent() > 0
            && in_array(mb_strtolower(trim($paymentMethod)), array_map('mb_strtolower', self::prepaidMethodNames()), true);
    }

    public static function prepaidDiscount(float $amount): float
    {
        $discount = $amount * self::prepaidPercent() / 100;
        $max = (float) self::get('offers_prepaid_max');
        if ($max > 0) {
            $discount = min($discount, $max);
        }

        return round(max(0, $discount));
    }

    // ---- Checkout upsell ----------------------------------------------------

    /** The product offered at checkout, when the offer is on and the product can be sold online. */
    public static function upsellProduct(): ?Product
    {
        if (!self::flag('offers_upsell_enabled') || self::get('offers_upsell_product_id') === '') {
            return null;
        }
        $product = Product::active()->where('is_retail', true)->where('has_variants', false)
            ->find((int) self::get('offers_upsell_product_id'));

        return $product && (float) $product->sale_price > 0 ? $product : null;
    }

    /** Special price for one unit, never above the normal price. */
    public static function upsellPrice(Product $product): float
    {
        $special = self::get('offers_upsell_price');
        $normal = (float) $product->sale_price;

        return ($special !== '' && (float) $special > 0) ? min((float) $special, $normal) : $normal;
    }

    /** The "sales" block of /appearance. */
    public static function forApi(): array
    {
        $upsell = self::upsellProduct();

        return [
            'reviews_enabled' => self::flag('reviews_enabled'),
            'reviews_buyers_only' => self::flag('reviews_buyers_only'),
            'coupons_enabled' => Modules::enabled('offers') && \App\Models\Coupon::where('is_active', true)->exists(),
            'prepaid_discount' => self::prepaidPercent() > 0 && self::prepaidMethodNames()
                ? [
                    'percent' => self::prepaidPercent(),
                    'max' => (float) self::get('offers_prepaid_max') ?: null,
                    'methods' => self::prepaidMethodNames(),
                ]
                : null,
            'upsell' => $upsell ? [
                'product_id' => $upsell->id,
                'name' => $upsell->name,
                'slug' => $upsell->slug,
                'image' => $upsell->image,
                'price' => self::upsellPrice($upsell),
                'regular_price' => (float) $upsell->sale_price,
                'headline' => self::get('offers_upsell_headline'),
            ] : null,
        ];
    }
}
