<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\Product;
use App\Models\ProductReview;
use App\Support\SalesSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Product reviews: public reading, and writing by a connected customer (Settings > Ecommerce > Reviews). */
class ReviewController extends ApiController
{
    public static function present(ProductReview $review): array
    {
        return [
            'id' => $review->id,
            'name' => $review->name,
            'city' => $review->city,
            'rating' => $review->rating,
            'body' => $review->body,
            'is_verified_buyer' => $review->is_verified_buyer,
            'admin_reply' => $review->admin_reply,
            'created_at' => $review->created_at?->toIso8601String(),
        ];
    }

    public static function summary(int $productId): array
    {
        $counts = ProductReview::approved()->where('product_id', $productId)
            ->selectRaw('rating, COUNT(*) as n')->groupBy('rating')->pluck('n', 'rating');
        $total = (int) $counts->sum();
        $sum = $counts->reduce(fn ($carry, $n, $rating) => $carry + $n * $rating, 0);

        return [
            'average' => $total ? round($sum / $total, 1) : null,
            'count' => $total,
            'breakdown' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($r) => [$r => (int) ($counts[$r] ?? 0)])->all(),
        ];
    }

    public function index(Request $request, $productId)
    {
        if (!SalesSettings::flag('reviews_enabled')) {
            return $this->success(['summary' => ['average' => null, 'count' => 0, 'breakdown' => (object) []], 'reviews' => []]);
        }

        $reviews = ProductReview::approved()->where('product_id', $productId)
            ->latest()->paginate(min(50, (int) $request->input('per_page', 10)));

        return $this->success([
            'summary' => self::summary((int) $productId),
            'reviews' => collect($reviews->items())->map(fn ($r) => self::present($r))->all(),
            'current_page' => $reviews->currentPage(),
            'last_page' => $reviews->lastPage(),
        ]);
    }

    public function store(Request $request, $productId)
    {
        if (!SalesSettings::flag('reviews_enabled')) {
            return $this->error('Reviews are turned off for this store.', 403);
        }

        $product = Product::active()->where('is_retail', true)->find($productId);
        if (!$product) {
            return $this->error('Product not found.', 404);
        }

        $validator = Validator::make($request->all(), [
            'rating' => 'required|integer|min:1|max:5',
            'body' => 'nullable|string|max:2000',
            'name' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
        ]);
        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }
        $v = $validator->validated();
        $customer = $this->customer();

        if (ProductReview::where('product_id', $product->id)->where('customer_id', $customer->id)->exists()) {
            return $this->error('You have already reviewed this product. Thank you!', 422);
        }

        $bought = ProductReview::customerBought($customer->id, $product->id);
        if (SalesSettings::flag('reviews_buyers_only') && !$bought) {
            return $this->error('Only customers who have ordered this product can review it.', 422);
        }

        $review = ProductReview::create([
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'name' => trim($v['name'] ?? '') ?: $customer->name,
            'city' => trim($v['city'] ?? '') ?: $customer->city,
            'rating' => $v['rating'],
            'body' => trim($v['body'] ?? '') ?: null,
            'status' => SalesSettings::flag('reviews_auto_approve') ? 'approved' : 'pending',
            'is_verified_buyer' => $bought,
            'source' => 'customer',
        ]);

        return $this->success(
            self::present($review) + ['status' => $review->status],
            $review->status === 'approved' ? 'Thank you for your review!' : 'Thank you! Your review will appear once the store has checked it.',
            201
        );
    }
}
