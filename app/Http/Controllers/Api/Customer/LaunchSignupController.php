<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\LaunchSignup;
use App\Support\ComingSoon;
use Illuminate\Http\Request;

/** Public: a visitor on the coming soon page asks to be told when the store opens. */
class LaunchSignupController extends ApiController
{
    public function store(Request $request)
    {
        if (!ComingSoon::enabled() || ComingSoon::get('coming_soon_signups_enabled') !== '1') {
            return $this->error('Sign-ups are closed.', 422);
        }

        $v = $request->validate([
            'name' => 'nullable|string|max:100',
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s().]*$/'],
            'city' => 'nullable|string|max:100',
        ]);

        $phone = LaunchSignup::normalizePhone($v['phone']);
        if (strlen($phone) < 10 || strlen($phone) > 15) {
            return $this->error('Please enter a valid mobile number.', 422);
        }

        LaunchSignup::updateOrCreate(['phone' => $phone], array_filter([
            'name' => isset($v['name']) ? trim($v['name']) : null,
            'city' => isset($v['city']) ? trim($v['city']) : null,
        ]));

        return $this->success(['phone' => $phone], 'Thank you! We will message you when we open.');
    }
}
