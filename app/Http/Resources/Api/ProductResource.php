<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'slug' => $this->slug,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category?->name),
            'description' => $this->description,
            'short_description' => $this->short_description,
            'brand' => $this->brand,
            'unit' => $this->unit,
            // Retail price only. This resource feeds the customer API, which
            // is retail-only (OrderController::resolveChannel) and partly
            // public (/public/products): cost (purchase_price) and wholesale
            // rates must never be sent to shoppers or competitors.
            'sale_price' => (float) ($this->has_variants ? $this->variants->min('sale_price') : $this->sale_price),
            'current_stock' => (float) $this->totalStock(),
            'in_stock' => $this->totalStock() > 0,
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'length' => $this->length !== null ? (float) $this->length : null,
            'width' => $this->width !== null ? (float) $this->width : null,
            'height' => $this->height !== null ? (float) $this->height : null,
            'is_retail' => (bool) $this->is_retail,
            'is_wholesale' => (bool) $this->is_wholesale,
            'has_variants' => (bool) $this->has_variants,
            // Relative paths, same convention as "image" below - the
            // storefront builds the full URL itself (see API Documentation
            // > Products). "image" stays the primary/thumbnail for
            // existing single-image UI; "images" is the full gallery.
            'image' => $this->image,
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($img) => $img->path)),
        ];
    }
}
