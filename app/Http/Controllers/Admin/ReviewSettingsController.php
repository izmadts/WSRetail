<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductReview;
use App\Support\SalesSettings;
use Illuminate\Http\Request;

/** Settings > Ecommerce > Reviews: review rules and moderation. */
class ReviewSettingsController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'pending');
        $reviews = ProductReview::with('product:id,name')
            ->when(array_key_exists($status, ProductReview::STATUSES), fn ($q) => $q->where('status', $status))
            ->latest()->paginate(30)->withQueryString();

        $counts = ProductReview::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $products = Product::active()->where('is_retail', true)->orderBy('name')->get(['id', 'name']);
        $settings = [
            'reviews_enabled' => SalesSettings::flag('reviews_enabled'),
            'reviews_auto_approve' => SalesSettings::flag('reviews_auto_approve'),
            'reviews_buyers_only' => SalesSettings::flag('reviews_buyers_only'),
        ];

        return view('admin.ecommerce.reviews', compact('reviews', 'counts', 'status', 'products', 'settings'));
    }

    public function updateSettings(Request $request)
    {
        foreach (['reviews_enabled', 'reviews_auto_approve', 'reviews_buyers_only'] as $key) {
            SalesSettings::set($key, $request->boolean($key) ? '1' : '0');
        }

        return back()->with('success', 'Review settings saved.');
    }

    /** A review a customer sent by WhatsApp/message, typed in by the store. */
    public function store(Request $request)
    {
        $v = $request->validate([
            'product_id' => 'required|exists:products,id',
            'name' => 'required|string|max:100',
            'city' => 'nullable|string|max:100',
            'rating' => 'required|integer|min:1|max:5',
            'body' => 'nullable|string|max:2000',
        ]);

        ProductReview::create($v + ['status' => 'approved', 'source' => 'admin', 'is_verified_buyer' => false]);

        return back()->with('success', 'Review added and published.');
    }

    public function update(Request $request, ProductReview $review)
    {
        $v = $request->validate([
            'status' => 'nullable|in:' . implode(',', array_keys(ProductReview::STATUSES)),
            'admin_reply' => 'nullable|string|max:1000',
        ]);
        if ($request->has('status')) {
            $review->status = $v['status'];
        }
        if ($request->has('admin_reply')) {
            $review->admin_reply = trim((string) $v['admin_reply']) ?: null;
        }
        $review->save();

        return back()->with('success', 'Review updated.');
    }

    public function destroy(ProductReview $review)
    {
        $review->delete();

        return back()->with('success', 'Review deleted.');
    }
}
