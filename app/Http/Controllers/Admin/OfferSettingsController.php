<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Support\SalesSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Settings > Ecommerce > Offers: coupons, prepaid discount and the checkout upsell. */
class OfferSettingsController extends Controller
{
    public function index()
    {
        $coupons = Coupon::orderByDesc('is_active')->orderBy('code')->get();
        $usage = Sale::whereIn('coupon_code', $coupons->pluck('code'))->where('status', '!=', 'cancelled')
            ->selectRaw('coupon_code, COUNT(*) as n')->groupBy('coupon_code')->pluck('n', 'coupon_code');
        $paymentMethods = PaymentMethod::ordered()->get();
        $products = Product::active()->where('is_retail', true)->where('has_variants', false)->orderBy('name')->get(['id', 'name', 'sale_price']);
        $settings = [];
        foreach (array_keys(SalesSettings::DEFAULTS) as $key) {
            $settings[$key] = SalesSettings::get($key);
        }
        $settings['prepaid_ids'] = SalesSettings::prepaidMethodIds();

        return view('admin.ecommerce.offers', compact('coupons', 'usage', 'paymentMethods', 'products', 'settings'));
    }

    public function updateSettings(Request $request)
    {
        $v = $request->validate([
            'offers_prepaid_percent' => 'required|numeric|min:0|max:50',
            'offers_prepaid_max' => 'nullable|numeric|min:0',
            'offers_prepaid_methods' => 'nullable|array',
            'offers_prepaid_methods.*' => 'integer|exists:payment_methods,id',
            'offers_upsell_product_id' => 'nullable|required_if:offers_upsell_enabled,1|integer|exists:products,id',
            'offers_upsell_price' => 'nullable|numeric|min:0',
            'offers_upsell_headline' => 'nullable|string|max:150',
        ]);

        SalesSettings::set('offers_prepaid_percent', (float) $v['offers_prepaid_percent']);
        SalesSettings::set('offers_prepaid_max', $v['offers_prepaid_max'] ?? '');
        SalesSettings::set('offers_prepaid_methods', json_encode(array_map('intval', $v['offers_prepaid_methods'] ?? [])));
        SalesSettings::set('offers_upsell_enabled', $request->boolean('offers_upsell_enabled') ? '1' : '0');
        SalesSettings::set('offers_upsell_product_id', $v['offers_upsell_product_id'] ?? '');
        SalesSettings::set('offers_upsell_price', $v['offers_upsell_price'] ?? '');
        SalesSettings::set('offers_upsell_headline', trim($v['offers_upsell_headline'] ?? '') ?: SalesSettings::DEFAULTS['offers_upsell_headline']);

        return back()->with('success', 'Offer settings saved.');
    }

    private function couponRules(?Coupon $coupon = null): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($coupon?->id)],
            'description' => 'nullable|string|max:255',
            'type' => 'required|in:' . implode(',', array_keys(Coupon::TYPES)),
            'value' => ['required', 'numeric', 'min:0', fn ($attr, $val, $fail) => request('type') === 'percent' && $val > 100 ? $fail('A percentage can be at most 100.') : null],
            'min_subtotal' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'usage_limit' => 'nullable|integer|min:1',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
        ];
    }

    private function couponData(Request $request, array $v): array
    {
        $v['code'] = Coupon::normalizeCode($v['code']);
        $v['free_shipping'] = $request->boolean('free_shipping');
        $v['once_per_customer'] = $request->boolean('once_per_customer');
        $v['is_active'] = $request->boolean('is_active');

        return $v;
    }

    public function storeCoupon(Request $request)
    {
        $request->merge(['code' => Coupon::normalizeCode($request->input('code'))]);
        Coupon::create($this->couponData($request, $request->validate($this->couponRules())));

        return back()->with('success', 'Coupon created.');
    }

    public function updateCoupon(Request $request, Coupon $coupon)
    {
        $request->merge(['code' => Coupon::normalizeCode($request->input('code'))]);
        $coupon->update($this->couponData($request, $request->validate($this->couponRules($coupon))));

        return back()->with('success', "Coupon {$coupon->code} saved.");
    }

    public function destroyCoupon(Coupon $coupon)
    {
        // Orders keep the code text, so their history stays readable.
        $coupon->delete();

        return back()->with('success', "Coupon {$coupon->code} deleted.");
    }
}
