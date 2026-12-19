<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LaunchSignup;
use App\Models\Setting;
use App\Support\ComingSoon;
use Illuminate\Http\Request;

/** Settings > Ecommerce > Coming Soon: launch page switch, its content and the "tell me first" list. */
class ComingSoonSettingsController extends Controller
{
    public function edit()
    {
        $settings = ComingSoon::forForm();
        $storefrontUrl = rtrim((string) Setting::get('storefront_url', ''), '/');
        $previewUrl = $storefrontUrl !== '' ? $storefrontUrl . '/?preview=' . $settings['coming_soon_preview_key'] : null;
        $signups = LaunchSignup::latest()->paginate(50);

        return view('admin.ecommerce.coming-soon', compact('settings', 'previewUrl', 'signups'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate(ComingSoon::rules());
        ComingSoon::save($request, $validated);

        return back()->with('success', ComingSoon::enabled()
            ? 'Saved. The storefront now shows the coming soon page (it can take up to a minute to update).'
            : 'Saved. Coming soon is off: the full store is visible.');
    }

    public function regeneratePreviewKey()
    {
        ComingSoon::regeneratePreviewKey();

        return back()->with('success', 'New preview link made. The old link no longer opens the store.');
    }

    public function exportSignups()
    {
        $rows = LaunchSignup::orderBy('created_at')->get(['name', 'phone', 'city', 'created_at']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Phone', 'City', 'Signed up']);
            foreach ($rows as $row) {
                fputcsv($out, [$row->name, $row->phone, $row->city, $row->created_at?->format('Y-m-d H:i')]);
            }
            fclose($out);
        }, 'launch-signups-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    public function destroySignup(LaunchSignup $signup)
    {
        $signup->delete();

        return back()->with('success', 'Number removed from the list.');
    }
}
