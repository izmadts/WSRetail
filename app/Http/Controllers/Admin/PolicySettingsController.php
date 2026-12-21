<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\StorePolicies;
use Illuminate\Http\Request;

/**
 * Settings > Ecommerce > Policies - the return, shipping, privacy and terms
 * pages of the storefront. See App\Support\StorePolicies.
 */
class PolicySettingsController extends Controller
{
    public function edit()
    {
        $policies = [];
        foreach (StorePolicies::POLICIES as $slug => $defaultTitle) {
            $policies[$slug] = [
                'default_title' => $defaultTitle,
                'title' => (string) Setting::get(StorePolicies::key($slug, 'title'), ''),
                'content' => StorePolicies::content($slug),
                'updated_at' => Setting::get(StorePolicies::key($slug, 'updated_at')),
            ];
        }

        return view('admin.ecommerce.policies', compact('policies'));
    }

    public function update(Request $request)
    {
        $rules = [];
        foreach (array_keys(StorePolicies::POLICIES) as $slug) {
            $rules["policies.$slug.title"] = ['nullable', 'string', 'max:100'];
            $rules["policies.$slug.content"] = ['nullable', 'string', 'max:'.StorePolicies::MAX_LENGTH];
        }
        $validated = $request->validate($rules);

        foreach (array_keys(StorePolicies::POLICIES) as $slug) {
            $title = trim((string) data_get($validated, "policies.$slug.title", ''));
            // Windows line endings from the textarea would double the blank lines.
            $content = trim(str_replace("\r\n", "\n", (string) data_get($validated, "policies.$slug.content", '')));

            if ($content !== StorePolicies::content($slug)) {
                Setting::set(StorePolicies::key($slug, 'updated_at'), $content === '' ? '' : now()->toDateString());
            }
            Setting::set(StorePolicies::key($slug, 'title'), $title);
            Setting::set(StorePolicies::key($slug, 'content'), $content);
        }

        return back()->with('success', 'Policies saved.');
    }
}
