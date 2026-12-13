<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Storefront behaviour options (Settings > Ecommerce > Store). They default
 * to ON / filled in, matching how the storefront behaved before they
 * existed; an admin turns them off, or clears the notes to hide them.
 */
class StorefrontOptions
{
    public const DEFAULT_CHECKOUT_NOTES = "Pay cash when your parcel arrives\nWe call or WhatsApp you to confirm before dispatch";

    public const CHECKOUT_NOTES_MAX_LINES = 5;

    public const CHECKOUT_NOTE_MAX_LENGTH = 120;

    /** Values for the admin form. */
    public static function forForm(): array
    {
        return [
            'storefront_buy_now_enabled' => Setting::get('storefront_buy_now_enabled', '1') === '1',
            'storefront_city_suggestions_enabled' => Setting::get('storefront_city_suggestions_enabled', '1') === '1',
            'storefront_checkout_notes' => (string) Setting::get('storefront_checkout_notes', self::DEFAULT_CHECKOUT_NOTES),
        ];
    }

    /** Options as the storefront API sends them. */
    public static function forApi(): array
    {
        $form = self::forForm();

        return [
            'buy_now_enabled' => $form['storefront_buy_now_enabled'],
            'city_suggestions_enabled' => $form['storefront_city_suggestions_enabled'],
            'checkout_notes' => self::noteLines($form['storefront_checkout_notes']),
        ];
    }

    public static function rules(): array
    {
        return [
            'storefront_buy_now_enabled' => ['nullable', 'boolean'],
            'storefront_city_suggestions_enabled' => ['nullable', 'boolean'],
            'storefront_checkout_notes' => ['nullable', 'string', 'max:600', function ($attribute, $value, $fail) {
                $lines = self::noteLines((string) $value, limit: false);
                if (count($lines) > self::CHECKOUT_NOTES_MAX_LINES) {
                    $fail('Keep the checkout notes to ' . self::CHECKOUT_NOTES_MAX_LINES . ' lines or fewer.');
                }
                foreach ($lines as $line) {
                    if (mb_strlen($line) > self::CHECKOUT_NOTE_MAX_LENGTH) {
                        $fail('Each checkout note line can be at most ' . self::CHECKOUT_NOTE_MAX_LENGTH . ' characters.');
                        break;
                    }
                }
            }],
        ];
    }

    /**
     * Saves whichever options are in the request. The form sends a hidden
     * "0" before each checkbox, so a field that is absent is left alone.
     */
    public static function save(\Illuminate\Http\Request $request): void
    {
        foreach (['storefront_buy_now_enabled', 'storefront_city_suggestions_enabled'] as $key) {
            if ($request->has($key)) {
                Setting::set($key, $request->boolean($key) ? '1' : '0');
            }
        }

        if ($request->has('storefront_checkout_notes')) {
            // Saved even when empty: an empty value hides the notes.
            Setting::set('storefront_checkout_notes', implode("\n", self::noteLines((string) $request->input('storefront_checkout_notes'))));
        }
    }

    private static function noteLines(string $notes, bool $limit = true): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $notes)), fn ($l) => $l !== ''));

        return $limit ? array_slice($lines, 0, self::CHECKOUT_NOTES_MAX_LINES) : $lines;
    }
}
