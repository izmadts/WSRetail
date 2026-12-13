<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

/**
 * Settings > Ecommerce > Appearance - everything the Next.js storefront's
 * public GET /api/v1/customer/appearance endpoint reads (see
 * App\Http\Controllers\Api\Customer\AppearanceController). Kept as its own
 * sub-tab, separate from Store/Payment/Shipping, since it's a distinct
 * concern (how the storefront looks/behaves vs. store operations).
 */
class AppearanceSettingsController extends Controller
{
    public function edit()
    {
        $settings = [
            'storefront_brand_name' => Setting::get('storefront_brand_name', config('app.name')),
            'storefront_footer_text' => Setting::get('storefront_footer_text', ''),
            'storefront_logo' => Setting::get('storefront_logo'),
            'storefront_hero_image' => Setting::get('storefront_hero_image'),
            'storefront_hero_title' => Setting::get('storefront_hero_title', ''),
            'storefront_hero_subtitle' => Setting::get('storefront_hero_subtitle', ''),
            'storefront_hero_cta_text' => Setting::get('storefront_hero_cta_text', ''),
            'storefront_hero_cta_url' => Setting::get('storefront_hero_cta_url', ''),
            'storefront_nav_links' => json_decode(Setting::get('storefront_nav_links', '[]'), true) ?: [],
            'storefront_section_colors' => json_decode(Setting::get('storefront_section_colors', '{}'), true) ?: [],
            'storefront_guest_browsing_enabled' => Setting::get('storefront_guest_browsing_enabled', '1') === '1',
            'storefront_allow_backorders' => Setting::get('storefront_allow_backorders', '0') === '1',
        ];

        $colorDefaults = [
            'header_bg' => '#111827',
            'hero_bg' => '#111827',
            'hero_text' => '#ffffff',
            'accent' => '#2563eb',
            'footer_bg' => '#111827',
        ];
        $settings['storefront_section_colors'] = array_merge($colorDefaults, $settings['storefront_section_colors']);

        return view('admin.ecommerce.appearance', compact('settings'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'storefront_brand_name' => 'required|string|max:100',
            'storefront_footer_text' => 'nullable|string|max:255',
            'storefront_logo' => 'nullable|image|mimes:jpeg,png,jpg,svg|max:1024',
            'storefront_hero_image' => 'nullable|image|mimes:jpeg,png,jpg|max:4096',
            'storefront_hero_title' => 'nullable|string|max:150',
            'storefront_hero_subtitle' => 'nullable|string|max:300',
            'storefront_hero_cta_text' => 'nullable|string|max:50',
            'storefront_hero_cta_url' => 'nullable|string|max:255',
            'nav_links' => 'nullable|array',
            'nav_links.*.label' => 'nullable|string|max:50',
            'nav_links.*.url' => 'nullable|string|max:255',
            'colors' => 'nullable|array',
            'colors.header_bg' => 'nullable|string|max:20',
            'colors.hero_bg' => 'nullable|string|max:20',
            'colors.hero_text' => 'nullable|string|max:20',
            'colors.accent' => 'nullable|string|max:20',
            'colors.footer_bg' => 'nullable|string|max:20',
            'storefront_guest_browsing_enabled' => 'nullable|boolean',
            'storefront_allow_backorders' => 'nullable|boolean',
        ]);

        foreach ([
            'storefront_brand_name', 'storefront_footer_text', 'storefront_hero_title',
            'storefront_hero_subtitle', 'storefront_hero_cta_text', 'storefront_hero_cta_url',
        ] as $key) {
            Setting::set($key, $validated[$key] ?? '');
        }

        // Drop blank rows a user left empty when adding/removing nav link
        // fields client-side, rather than storing empty {label:'',url:''}s.
        $navLinks = collect($validated['nav_links'] ?? [])
            ->filter(fn ($link) => filled($link['label'] ?? null) && filled($link['url'] ?? null))
            ->values()
            ->all();
        Setting::set('storefront_nav_links', json_encode($navLinks));

        Setting::set('storefront_section_colors', json_encode($validated['colors'] ?? []));

        Setting::set('storefront_guest_browsing_enabled', $request->boolean('storefront_guest_browsing_enabled') ? '1' : '0');
        Setting::set('storefront_allow_backorders', $request->boolean('storefront_allow_backorders') ? '1' : '0');

        if ($request->hasFile('storefront_logo')) {
            $old = Setting::get('storefront_logo');
            if ($old && file_exists(public_path($old))) {
                unlink(public_path($old));
            }
            $path = $request->file('storefront_logo')->store('uploads/settings', 'public');
            Setting::set('storefront_logo', 'storage/' . $path);
        }

        if ($request->hasFile('storefront_hero_image')) {
            $old = Setting::get('storefront_hero_image');
            if ($old && file_exists(public_path($old))) {
                unlink(public_path($old));
            }
            $path = $request->file('storefront_hero_image')->store('uploads/settings', 'public');
            Setting::set('storefront_hero_image', 'storage/' . $path);
        }

        return back()->with('success', 'Appearance settings saved.');
    }
}
