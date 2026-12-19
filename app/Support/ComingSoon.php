<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * "Coming soon" mode for the storefront (Settings > Ecommerce > Coming Soon).
 * While it is on, the storefront shows one launch page instead of the shop.
 * Anyone with the preview link still sees the full shop, so the team can add
 * products and test checkout before opening.
 */
class ComingSoon
{
    public const DEFAULTS = [
        'coming_soon_enabled' => '0',
        'coming_soon_title' => 'Something pure is on its way',
        'coming_soon_message' => 'We are getting ready to open. Leave your number and we will tell you first.',
        'coming_soon_secondary_text' => '',
        'coming_soon_launch_at' => '',
        'coming_soon_signups_enabled' => '1',
        'coming_soon_image' => '',
        'coming_soon_video_desktop' => '',
        'coming_soon_video_mobile' => '',
        'coming_soon_preview_key' => '',
    ];

    public const MEDIA = [
        'coming_soon_image' => ['rules' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096', 'prefix' => 'image'],
        'coming_soon_video_desktop' => ['rules' => 'nullable|file|mimetypes:video/mp4,video/webm|max:30720', 'prefix' => 'desktop'],
        'coming_soon_video_mobile' => ['rules' => 'nullable|file|mimetypes:video/mp4,video/webm|max:30720', 'prefix' => 'mobile'],
    ];

    public const UPLOAD_DIR = 'uploads/coming-soon';

    public static function get(string $key): string
    {
        return (string) Setting::get($key, self::DEFAULTS[$key] ?? '');
    }

    public static function enabled(): bool
    {
        return self::get('coming_soon_enabled') === '1';
    }

    /** The secret that unlocks the shop while coming soon is on; made on first use. */
    public static function previewKey(): string
    {
        $key = self::get('coming_soon_preview_key');
        if ($key === '') {
            $key = self::regeneratePreviewKey();
        }

        return $key;
    }

    public static function regeneratePreviewKey(): string
    {
        $key = Str::random(32);
        Setting::set('coming_soon_preview_key', $key);

        return $key;
    }

    public static function forForm(): array
    {
        $values = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            $values[$key] = self::get($key);
        }
        $values['coming_soon_preview_key'] = self::previewKey();

        return $values;
    }

    /**
     * What the public storefront API sends. The preview key itself is never
     * sent: only its SHA-256, which the storefront compares against the
     * ?preview= value a team member opens.
     */
    public static function forApi(): array
    {
        $url = fn (string $key) => ($path = self::get($key)) !== '' ? asset($path) : null;

        return [
            'enabled' => self::enabled(),
            'title' => self::get('coming_soon_title'),
            'message' => self::get('coming_soon_message'),
            'secondary_text' => self::get('coming_soon_secondary_text'),
            'launch_at' => self::get('coming_soon_launch_at') !== ''
                ? \Illuminate\Support\Carbon::parse(self::get('coming_soon_launch_at'), config('app.timezone'))->toIso8601String()
                : null,
            'signups_enabled' => self::get('coming_soon_signups_enabled') === '1',
            'image_url' => $url('coming_soon_image'),
            'video_desktop_url' => $url('coming_soon_video_desktop'),
            'video_mobile_url' => $url('coming_soon_video_mobile'),
            'preview_key_sha256' => hash('sha256', self::previewKey()),
        ];
    }

    public static function rules(): array
    {
        $rules = [
            'coming_soon_enabled' => ['nullable', 'boolean'],
            'coming_soon_title' => ['required', 'string', 'max:120'],
            'coming_soon_message' => ['nullable', 'string', 'max:500'],
            'coming_soon_secondary_text' => ['nullable', 'string', 'max:200'],
            'coming_soon_launch_at' => ['nullable', 'date'],
            'coming_soon_signups_enabled' => ['nullable', 'boolean'],
        ];
        foreach (self::MEDIA as $key => $media) {
            $rules[$key] = $media['rules'];
            $rules['remove_' . $key] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    public static function save(Request $request, array $validated): void
    {
        foreach (['coming_soon_enabled', 'coming_soon_signups_enabled'] as $key) {
            Setting::set($key, $request->boolean($key) ? '1' : '0');
        }
        foreach (['coming_soon_title', 'coming_soon_message', 'coming_soon_secondary_text'] as $key) {
            Setting::set($key, trim((string) ($validated[$key] ?? '')));
        }
        Setting::set('coming_soon_launch_at', !empty($validated['coming_soon_launch_at'])
            ? \Illuminate\Support\Carbon::parse($validated['coming_soon_launch_at'])->format('Y-m-d H:i')
            : '');

        foreach (self::MEDIA as $key => $media) {
            if ($request->hasFile($key)) {
                self::deleteFile(self::get($key));
                $file = $request->file($key);
                $name = $media['prefix'] . '-' . time() . '-' . Str::random(6) . '.' . $file->extension();
                $file->move(public_path(self::UPLOAD_DIR), $name);
                Setting::set($key, self::UPLOAD_DIR . '/' . $name);
            } elseif ($request->boolean('remove_' . $key)) {
                self::deleteFile(self::get($key));
                Setting::set($key, '');
            }
        }
    }

    private static function deleteFile(string $path): void
    {
        if ($path !== '' && str_starts_with($path, self::UPLOAD_DIR . '/') && is_file(public_path($path))) {
            @unlink(public_path($path));
        }
    }
}
