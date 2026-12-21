<?php

namespace App\Http\Controllers\Api\Customer;

use App\Support\StorePolicies;

/**
 * Public - the storefront's /return-policy, /shipping-policy,
 * /privacy-policy and /terms pages. Written in Settings > Ecommerce >
 * Policies (Admin\PolicySettingsController).
 */
class PolicyController extends ApiController
{
    public function show(string $slug)
    {
        $policy = StorePolicies::find($slug);
        if (! $policy) {
            return $this->error('Policy not found.', 404);
        }

        return $this->success($policy);
    }
}
