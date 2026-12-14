<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray($request)
    {
        // Only active variants are offered; a variant product has no price or
        // stock of its own, so its figures come from these.
        $variants = $this->has_variants
            ? $this->variants->where('is_active', true)->sortBy('sale_price')->values()
            : collect();
        $stock = $this->has_variants ? (float) $variants->sum('current_stock') : (float) $this->current_stock;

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
            // Product page sections (blank = hidden) and pack offers - see
            // App\Support\ProductStorePage.
            'benefits' => $this->lines($this->benefits),
            'ingredients' => $this->ingredients,
            'how_to_use' => $this->how_to_use,
            'precautions' => $this->precautions,
            'urdu_description' => $this->urdu_description,
            'faqs' => array_values($this->faqs ?? []),
            'pack_offers' => \App\Support\ProductStorePage::packs($this->resource),
            // Approved reviews, when the listing loaded the aggregates.
            'rating' => $this->when(
                array_key_exists('reviews_count', $this->resource->getAttributes()) && \App\Support\Modules::enabled('reviews'),
                fn () => [
                    'average' => $this->reviews_avg_rating !== null ? round((float) $this->reviews_avg_rating, 1) : null,
                    'count' => (int) $this->reviews_count,
                ]
            ),
            'unit' => $this->unit,
            // Retail price only. This resource feeds the customer API, which
            // is retail-only (OrderController::resolveChannel) and partly
            // public (/public/products): cost (purchase_price) and wholesale
            // rates must never be sent to shoppers or competitors. For a
            // variant product this is the cheapest variant ("from" price).
            'sale_price' => (float) ($this->has_variants ? ($variants->min('sale_price') ?? 0) : $this->sale_price),
            // Optional "was" price for a struck-through discount display;
            // only for a plain product and only when above sale_price.
            'compare_at_price' => (\App\Support\Modules::enabled('offers') && !$this->has_variants && $this->compare_at_price !== null && (float) $this->compare_at_price > (float) $this->sale_price)
                ? (float) $this->compare_at_price
                : null,
            'current_stock' => $stock,
            'in_stock' => $stock > 0,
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
            // What a shopper chooses between. Ordering a variant product
            // needs one of these ids as items[].product_variant_id.
            // "attributes" maps attribute name => value (e.g. Color => Pink).
            'variants' => $variants->map(fn ($v) => [
                'id' => $v->id,
                'label' => $v->label,
                'sku' => $v->sku,
                'sale_price' => (float) $v->sale_price,
                'current_stock' => (float) $v->current_stock,
                'in_stock' => (float) $v->current_stock > 0,
                'image' => $v->image,
                'attributes' => $v->relationLoaded('attributeValues')
                    ? $v->attributeValues
                        ->filter(fn ($av) => $av->attribute)
                        ->mapWithKeys(fn ($av) => [$av->attribute->name => $av->value])
                        ->all()
                    : (object) [],
            ])->all(),
        ];
    }

    private function lines(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text))));
    }
}
