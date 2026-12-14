<?php

namespace App\Support;

use App\Models\License;

/**
 * Paid add-on modules, unlocked per license by the license server
 * (wsretail-license-server config/modules.php has the same keys: never
 * rename one, only add). Everything else - ERP, POS, inventory,
 * accounting, the basic storefront - is in every license.
 *
 * The list comes from the server on every activation/check-in and is
 * cached on the license row. Null means "all modules": an old server that
 * doesn't send the list, an install that hasn't checked in since this
 * update, and a Full license all keep every feature on.
 *
 * Gating is done at the few places each feature starts (settings pages,
 * the public API, checkout pricing, courier/CAPI clients), so a locked
 * module simply behaves as if it were switched off in its settings.
 */
class Modules
{
    public const CATALOG = [
        'marketing' => [
            'label' => 'Marketing & tracking',
            'description' => 'Meta Pixel + Conversions API, GA4/Google Ads, TikTok pixel, WhatsApp chat and order button.',
        ],
        'offers' => [
            'label' => 'Offers & coupons',
            'description' => 'Coupon codes, prepaid discount, pack offers, checkout upsell, compare-at prices.',
        ],
        'reviews' => [
            'label' => 'Product reviews',
            'description' => 'Star ratings and reviews on the storefront, with moderation and store replies.',
        ],
        'landing_pages' => [
            'label' => 'Ad landing pages',
            'description' => 'Single-product landing pages for ad campaigns.',
        ],
        'order_desk' => [
            'label' => 'Online Order Desk',
            'description' => 'COD order confirmation, fake-order protection, number blocklist, repeat-order reminders.',
        ],
        'courier' => [
            'label' => 'Courier integration',
            'description' => 'Book Leopards parcels, print slips and track deliveries from the order page.',
        ],
    ];

    /** Per-request cache of the licensed list; false = not loaded yet. */
    private static array|null|false $licensed = false;

    /** The licensed keys, or null for "all modules". */
    public static function licensed(): ?array
    {
        if (self::$licensed === false) {
            self::$licensed = self::load();
        }

        return self::$licensed;
    }

    public static function enabled(string $key): bool
    {
        $licensed = self::licensed();

        return $licensed === null || in_array($key, $licensed, true);
    }

    public static function label(string $key): string
    {
        return self::CATALOG[$key]['label'] ?? $key;
    }

    /** Call after the license row changes (activation/check-in, tests). */
    public static function flush(): void
    {
        self::$licensed = false;
    }

    private static function load(): ?array
    {
        try {
            // Before this update is migrated the column is simply absent,
            // so the attribute reads as null = all modules.
            $modules = License::current()->modules;
        } catch (\Throwable $e) {
            return null; // e.g. no database during install
        }

        return is_array($modules) ? array_values(array_filter($modules, 'is_string')) : null;
    }
}
