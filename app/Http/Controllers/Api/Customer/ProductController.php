<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\Product;
use App\Models\Setting;
use App\Http\Resources\Api\ProductResource;
use Illuminate\Http\Request;

class ProductController extends ApiController
{
    /**
     * The customer/storefront API is a retail-only channel - always
     * sale_price/is_retail, unconditionally. Not driven by customer_group -
     * see the same note on OrderController::resolveChannel.
     */
    public function index(Request $request)
    {
        $query = Product::active()
            ->where('is_retail', true)
            ->sellable()
            ->with('category', 'variants.attributeValues.attribute', 'images')
            ->withCount(['reviews' => fn ($q) => $q->where('status', 'approved')])
            ->withAvg(['reviews' => fn ($q) => $q->where('status', 'approved')], 'rating')
            ->orderBy('name');

        // Out-of-stock products stay hidden from the catalog by default -
        // Settings > Ecommerce > Appearance > Inventory lets an admin show
        // them anyway (with in_stock:false, see below) so the storefront can
        // offer them on backorder instead of just disappearing.
        if (Setting::get('storefront_allow_backorders', '0') !== '1') {
            $query->inStock();
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        $products = $query->get();

        $data = $products->map(function ($product) {
            $resource = (new ProductResource($product))->resolve();
            $resource['price'] = $resource['sale_price'];
            $resource['price_field'] = 'sale_price';
            return $resource;
        });

        return $this->success($data->values());
    }
}
