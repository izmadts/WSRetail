<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedPhone;
use App\Models\Setting;
use App\Support\OrderDeskSettings;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Settings > Ecommerce > Orders (admin-only, like the other ecommerce tabs). */
class OrderSettingsController extends Controller
{
    public function edit()
    {
        $settings = OrderDeskSettings::all();
        $blocked = BlockedPhone::with('createdBy')->latest()->paginate(50);

        return view('admin.ecommerce.orders', compact('settings', 'blocked'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate(OrderDeskSettings::rules());

        foreach (array_keys(OrderDeskSettings::DEFAULTS) as $key) {
            $value = $key === 'orders_reorder_enabled'
                ? ($request->boolean($key) ? '1' : '0')
                : trim((string) $validated[$key]);
            Setting::set($key, $value);
        }

        return back()->with('success', 'Order settings saved.');
    }

    public function block(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string|max:30',
            'reason' => 'nullable|string|max:255',
        ]);

        $phone = Phone::normalize($validated['phone']);
        if (!$phone) {
            return back()->withErrors(['phone' => 'Enter a valid phone number.'])->withInput();
        }

        BlockedPhone::updateOrCreate(['phone' => $phone], [
            'reason' => $validated['reason'] ?? null,
            'created_by' => Auth::id(),
        ]);

        return back()->with('success', "{$phone} blocked.");
    }

    public function unblock(BlockedPhone $blockedPhone)
    {
        $blockedPhone->delete();

        return back()->with('success', "{$blockedPhone->phone} unblocked.");
    }
}
