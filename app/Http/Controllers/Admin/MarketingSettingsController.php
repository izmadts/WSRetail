<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Settings > Ecommerce > Marketing - ad/analytics tags and the WhatsApp
 * order button for the Next.js storefront.
 *
 * Every field is optional and blank by default, so an installation that
 * never fills this tab gets a storefront with no tracking scripts and no
 * WhatsApp button - nothing changes for stores that don't use it.
 *
 * The public IDs (pixel/measurement/tag IDs, WhatsApp number) are sent to
 * the storefront by Api\Customer\AppearanceController under `marketing`.
 * The Meta Conversions API access token is a secret: it is read only by
 * App\Services\MetaConversionsService, never returned by any API, and the
 * form never echoes it back (leave blank to keep the saved one). It is
 * stored encrypted with the app key, like Integration credentials.
 */
class MarketingSettingsController extends Controller
{
    /** Plain text settings: key => validation rule. */
    private const TEXT_FIELDS = [
        'marketing_meta_pixel_id' => ['nullable', 'regex:/^\d{5,20}$/'],
        'marketing_meta_test_event_code' => ['nullable', 'string', 'max:50'],
        'marketing_ga4_measurement_id' => ['nullable', 'regex:/^G-[A-Z0-9]{4,20}$/'],
        'marketing_google_ads_id' => ['nullable', 'regex:/^AW-\d{5,20}$/'],
        'marketing_google_ads_purchase_label' => ['nullable', 'string', 'max:100'],
        'marketing_tiktok_pixel_id' => ['nullable', 'regex:/^[A-Z0-9]{10,40}$/'],
        'marketing_whatsapp_number' => ['nullable', 'regex:/^\d{10,15}$/'],
        'marketing_whatsapp_message' => ['nullable', 'string', 'max:300'],
    ];

    public function edit()
    {
        $settings = [];
        foreach (array_keys(self::TEXT_FIELDS) as $key) {
            $settings[$key] = Setting::get($key, '');
        }
        $settings['marketing_whatsapp_order_enabled'] = Setting::get('marketing_whatsapp_order_enabled', '0') === '1';
        $settings['has_meta_capi_token'] = filled(Setting::get('marketing_meta_capi_token'));

        return view('admin.ecommerce.marketing', compact('settings'));
    }

    public function update(Request $request)
    {
        // Normalise before validating, so "+92 300-1234567" and "AW-123 "
        // are accepted rather than rejected for formatting.
        $request->merge([
            'marketing_whatsapp_number' => preg_replace('/\D+/', '', (string) $request->input('marketing_whatsapp_number')),
            'marketing_ga4_measurement_id' => strtoupper(trim((string) $request->input('marketing_ga4_measurement_id'))),
            'marketing_google_ads_id' => strtoupper(trim((string) $request->input('marketing_google_ads_id'))),
            'marketing_tiktok_pixel_id' => strtoupper(trim((string) $request->input('marketing_tiktok_pixel_id'))),
            'marketing_meta_pixel_id' => trim((string) $request->input('marketing_meta_pixel_id')),
        ]);

        $validated = $request->validate(self::TEXT_FIELDS + [
            'marketing_meta_capi_token' => ['nullable', 'string', 'max:500'],
            'remove_meta_capi_token' => ['nullable', 'boolean'],
            'marketing_whatsapp_order_enabled' => ['nullable', 'boolean'],
        ], [
            'marketing_meta_pixel_id.regex' => 'The Meta Pixel ID is the number shown in Events Manager (digits only).',
            'marketing_ga4_measurement_id.regex' => 'The GA4 Measurement ID looks like G-XXXXXXXXXX.',
            'marketing_google_ads_id.regex' => 'The Google Ads tag ID looks like AW-123456789.',
            'marketing_tiktok_pixel_id.regex' => 'The TikTok Pixel ID is letters and digits, e.g. C1A2B3C4D5E6F7G8H9I0.',
            'marketing_whatsapp_number.regex' => 'Enter the WhatsApp number with country code, e.g. 923001234567.',
        ]);

        foreach (array_keys(self::TEXT_FIELDS) as $key) {
            Setting::set($key, trim((string) ($validated[$key] ?? '')));
        }

        Setting::set('marketing_whatsapp_order_enabled', $request->boolean('marketing_whatsapp_order_enabled') ? '1' : '0');

        // Blank token field = keep the saved token (it is never shown again).
        if ($request->boolean('remove_meta_capi_token')) {
            Setting::set('marketing_meta_capi_token', '');
        } elseif (filled($validated['marketing_meta_capi_token'] ?? null)) {
            Setting::set('marketing_meta_capi_token', Crypt::encryptString(trim($validated['marketing_meta_capi_token'])));
        }

        return back()->with('success', 'Marketing settings saved.');
    }
}
