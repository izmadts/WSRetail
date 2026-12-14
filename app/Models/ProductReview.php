<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A shopper's star rating and comment, shown on the product page once approved. */
class ProductReview extends Model
{
    public const STATUSES = ['pending' => 'Waiting', 'approved' => 'Published', 'rejected' => 'Hidden'];

    protected $fillable = [
        'product_id', 'customer_id', 'name', 'city', 'rating', 'body',
        'status', 'is_verified_buyer', 'source', 'admin_reply',
    ];

    protected $casts = [
        'rating' => 'integer',
        'is_verified_buyer' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /** Whether this customer has a live (not cancelled) order containing the product. */
    public static function customerBought(int $customerId, int $productId): bool
    {
        return Sale::where('customer_id', $customerId)
            ->where('status', '!=', 'cancelled')
            ->whereHas('items', fn ($q) => $q->where('product_id', $productId))
            ->exists();
    }
}
