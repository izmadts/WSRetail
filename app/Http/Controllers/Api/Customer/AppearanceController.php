<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\Setting;

/**
 * Public - no customer token, no integration key - the storefront needs
 * this before any visitor has connected (logo/hero/nav on the homepage
 * itself). Same public-endpoint precedent as RedirectController::lookup.
 * Settings are written by Admin\AppearanceSettingsController.
 */
class AppearanceController extends ApiController
{
    public function show()
    {
        $colorDefaults = [
            'header_bg' => '#111827',
            'hero_bg' => '#111827',
            'hero_text' => '#ffffff',
            'accent' => '#2563eb',
            'footer_bg' => '#111827',
        ];

        return $this->success([
            'brand_name' => Setting::get('storefront_brand_name', config('app.name')),
            'footer_text' => Setting::get('storefront_footer_text', ''),
            'logo_url' => ($logo = Setting::get('storefront_logo')) ? asset($logo) : null,
            'hero' => [
                'image_url' => ($hero = Setting::get('storefront_hero_image')) ? asset($hero) : null,
                'title' => Setting::get('storefront_hero_title', ''),
                'subtitle' => Setting::get('storefront_hero_subtitle', ''),
                'cta_text' => Setting::get('storefront_hero_cta_text', ''),
                'cta_url' => Setting::get('storefront_hero_cta_url', ''),
            ],
            'nav_links' => json_decode(Setting::get('storefront_nav_links', '[]'), true) ?: [],
            'section_colors' => array_merge($colorDefaults, json_decode(Setting::get('storefront_section_colors', '{}'), true) ?: []),
            'guest_browsing_enabled' => Setting::get('storefront_guest_browsing_enabled', '1') === '1',
            'allow_backorders' => Setting::get('storefront_allow_backorders', '0') === '1',
            // Settings > Ecommerce > Marketing. Public IDs only - the Meta
            // Conversions API token is never sent (see MetaConversionsService).
            // Blank = that tag/button is off on the storefront.
            // Blank when the Marketing module isn't licensed: no tags, no
            // WhatsApp button on the storefront.
            'marketing' => \App\Support\Modules::enabled('marketing') ? [
                'meta_pixel_id' => Setting::get('marketing_meta_pixel_id', ''),
                'ga4_measurement_id' => Setting::get('marketing_ga4_measurement_id', ''),
                'google_ads_id' => Setting::get('marketing_google_ads_id', ''),
                'google_ads_purchase_label' => Setting::get('marketing_google_ads_purchase_label', ''),
                'tiktok_pixel_id' => Setting::get('marketing_tiktok_pixel_id', ''),
                'whatsapp_number' => Setting::get('marketing_whatsapp_number', ''),
                'whatsapp_message' => Setting::get('marketing_whatsapp_message', ''),
                'whatsapp_order_enabled' => Setting::get('marketing_whatsapp_order_enabled', '0') === '1',
                // ISO code sent with ad/analytics purchase values.
                'currency' => Setting::get('currency_code', 'PKR'),
            ] : [
                'meta_pixel_id' => '', 'ga4_measurement_id' => '', 'google_ads_id' => '',
                'google_ads_purchase_label' => '', 'tiktok_pixel_id' => '',
                'whatsapp_number' => '', 'whatsapp_message' => '', 'whatsapp_order_enabled' => false,
                'currency' => Setting::get('currency_code', 'PKR'),
            ],
            // Storefront behaviour toggles (Settings > Ecommerce > Store).
            'storefront_options' => \App\Support\StorefrontOptions::forApi(),
            // Reviews, coupons, prepaid discount and checkout upsell
            // (Settings > Ecommerce > Reviews / Offers).
            'sales' => \App\Support\SalesSettings::forApi(),
            // Launch page in place of the shop (Settings > Ecommerce > Coming Soon).
            'coming_soon' => \App\Support\ComingSoon::forApi(),
            // Footer links to the policy pages that have text
            // (Settings > Ecommerce > Policies). Text: GET /policies/{slug}.
            'policies' => \App\Support\StorePolicies::forApi(),
        ]);
    }
}
