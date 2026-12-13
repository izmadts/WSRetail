<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;

class CategoryController extends ApiController
{
    /**
     * Active categories that have at least one retail-eligible product -
     * the customer/storefront API is a retail-only channel, always (see the
     * note on Api\Customer\OrderController::resolveChannel). In-stock is
     * additionally required unless Settings > Ecommerce > Appearance >
     * Inventory has backorders enabled (see ProductController::index).
     */
    public function index()
    {
        $query = Product::active()->sellable()->where('is_retail', true)->whereNotNull('category_id');

        if (Setting::get('storefront_allow_backorders', '0') !== '1') {
            $query->inStock();
        }

        $categoryIds = $query->distinct()->pluck('category_id');

        $categories = Category::active()
            ->whereIn('id', $categoryIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        return $this->success($categories);
    }
}
