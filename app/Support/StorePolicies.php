<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Store policy pages (return, shipping, privacy, terms) written in
 * Settings > Ecommerce > Policies and shown by the storefront at
 * /return-policy, /shipping-policy, /privacy-policy and /terms.
 *
 * A policy with no text is off: it gets no page and no footer link, so a
 * store that never fills this tab sees no change. Google Merchant Center
 * and Meta ads ask for these pages, which is why they stay reachable
 * while the store is in coming soon mode.
 *
 * The text is plain text with a little formatting the storefront
 * understands: a line starting "## " is a heading, "- " a list item, and a
 * blank line starts a new paragraph. No HTML is rendered.
 */
class StorePolicies
{
    /** slug => default title. The slug is also the storefront path. */
    public const POLICIES = [
        'return-policy' => 'Return & Refund Policy',
        'shipping-policy' => 'Shipping Policy',
        'privacy-policy' => 'Privacy Policy',
        'terms' => 'Terms & Conditions',
    ];

    public const MAX_LENGTH = 20000;

    public static function key(string $slug, string $field): string
    {
        return 'policy_'.str_replace('-', '_', $slug).'_'.$field;
    }

    public static function title(string $slug): string
    {
        $title = trim((string) Setting::get(self::key($slug, 'title'), ''));

        return $title !== '' ? $title : self::POLICIES[$slug];
    }

    public static function content(string $slug): string
    {
        return trim((string) Setting::get(self::key($slug, 'content'), ''));
    }

    /** One policy for the storefront, or null when it has no text. */
    public static function find(string $slug): ?array
    {
        if (! array_key_exists($slug, self::POLICIES)) {
            return null;
        }

        $content = self::content($slug);
        if ($content === '') {
            return null;
        }

        return [
            'slug' => $slug,
            'title' => self::title($slug),
            'content' => $content,
            'updated_at' => Setting::get(self::key($slug, 'updated_at')) ?: null,
        ];
    }

    /** Footer links: the policies that have text, in a fixed order. */
    public static function forApi(): array
    {
        $links = [];
        foreach (array_keys(self::POLICIES) as $slug) {
            if (self::content($slug) !== '') {
                $links[] = ['slug' => $slug, 'title' => self::title($slug)];
            }
        }

        return $links;
    }
}
