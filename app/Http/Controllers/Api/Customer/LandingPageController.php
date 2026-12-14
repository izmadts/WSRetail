<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Resources\Api\ProductResource;
use App\Models\LandingPage;
use App\Models\ProductReview;
use App\Support\SalesSettings;

/** Public ad landing pages, served by the storefront at /lp/{slug}. */
class LandingPageController extends ApiController
{
    public function show(string $slug)
    {
        $page = \App\Support\Modules::enabled('landing_pages')
            ? LandingPage::where('slug', $slug)->where('is_active', true)->first()
            : null;
        if (!$page) {
            return $this->error('Page not found.', 404);
        }

        $product = $page->product()
            ->where('is_active', true)->where('is_retail', true)
            ->with('category', 'variants.attributeValues.attribute', 'images')
            ->first();

        $productData = null;
        $reviews = [];
        $summary = null;
        if ($product) {
            $productData = (new ProductResource($product))->resolve();
            $productData['price'] = $productData['sale_price'];
            $productData['price_field'] = 'sale_price';

            if ($page->show_reviews && SalesSettings::flag('reviews_enabled')) {
                $summary = ReviewController::summary($product->id);
                $reviews = ProductReview::approved()->where('product_id', $product->id)
                    ->orderByDesc('rating')->latest()->limit(6)->get()
                    ->map(fn ($r) => ReviewController::present($r))->all();
            }
        }

        return $this->success([
            'slug' => $page->slug,
            'title' => $page->title,
            'headline' => $page->headline,
            'subheadline' => $page->subheadline,
            'hero_image' => $page->hero_image,
            'offer_text' => $page->offer_text,
            'benefits' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $page->benefits)))),
            'body' => $page->body,
            'cta_text' => $page->cta_text ?: 'Order now',
            'show_faqs' => $page->show_faqs,
            'show_whatsapp' => $page->show_whatsapp,
            'product' => $productData,
            'review_summary' => $summary,
            'reviews' => $reviews,
        ]);
    }
}
