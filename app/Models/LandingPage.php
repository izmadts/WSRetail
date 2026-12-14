<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An ads landing page the storefront serves at /lp/{slug} (Settings > Ecommerce > Landing Pages). */
class LandingPage extends Model
{
    protected $fillable = [
        'slug', 'title', 'product_id', 'headline', 'subheadline', 'hero_image', 'offer_text',
        'benefits', 'body', 'cta_text', 'show_reviews', 'show_faqs', 'show_whatsapp', 'is_active',
    ];

    protected $casts = [
        'show_reviews' => 'boolean',
        'show_faqs' => 'boolean',
        'show_whatsapp' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
