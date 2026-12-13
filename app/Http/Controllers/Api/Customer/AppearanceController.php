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
        ]);
    }
}
