<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Http\Request;

/**
 * The "Online Store Page" part of the product form: page sections
 * (benefits, ingredients, how to use, precautions, Urdu description,
 * FAQs) and pack offers ("3 bottles for Rs 3900").
 */
class ProductStorePage
{
    public const TEXT_FIELDS = ['benefits', 'ingredients', 'how_to_use', 'precautions', 'urdu_description'];

    public static function rules(): array
    {
        return [
            'benefits' => 'nullable|string|max:5000',
            'ingredients' => 'nullable|string|max:5000',
            'how_to_use' => 'nullable|string|max:5000',
            'precautions' => 'nullable|string|max:5000',
            'urdu_description' => 'nullable|string|max:10000',
            'faqs' => 'nullable|array|max:20',
            'faqs.*.q' => 'nullable|string|max:300',
            'faqs.*.a' => 'nullable|string|max:2000',
            'pack_offers' => 'nullable|array|max:6',
            'pack_offers.*.qty' => 'nullable|integer|min:2|max:100',
            'pack_offers.*.price' => 'nullable|numeric|min:1',
            'pack_offers.*.label' => 'nullable|string|max:80',
        ];
    }

    /** Clean form values ready for Product::fill(). Blank rows are dropped. */
    public static function fromRequest(Request $request, bool $hasVariants): array
    {
        $data = [];
        foreach (self::TEXT_FIELDS as $field) {
            $value = trim((string) $request->input($field, ''));
            $data[$field] = $value === '' ? null : $value;
        }

        $faqs = collect($request->input('faqs', []))
            ->map(fn ($f) => ['q' => trim((string) ($f['q'] ?? '')), 'a' => trim((string) ($f['a'] ?? ''))])
            ->filter(fn ($f) => $f['q'] !== '' && $f['a'] !== '')
            ->values()->all();
        $data['faqs'] = $faqs ?: null;

        // Pack prices are per plain product; a variant product prices per option.
        $packs = $hasVariants ? [] : collect($request->input('pack_offers', []))
            ->filter(fn ($p) => !empty($p['qty']) && !empty($p['price']))
            ->map(fn ($p) => [
                'qty' => (int) $p['qty'],
                'price' => round((float) $p['price'], 2),
                'label' => trim((string) ($p['label'] ?? '')) ?: null,
            ])
            ->unique('qty')->sortBy('qty')->values()->all();
        $data['pack_offers'] = $packs ?: null;

        return $data;
    }

    /** Valid pack offers, smallest first; each cheaper per unit than buying singly. */
    public static function packs(Product $product): array
    {
        if ($product->has_variants || empty($product->pack_offers) || !Modules::enabled('offers')) {
            return [];
        }
        $unit = (float) $product->sale_price;

        return collect($product->pack_offers)
            ->filter(fn ($p) => ($p['qty'] ?? 0) >= 2 && ($p['price'] ?? 0) > 0 && $p['price'] / $p['qty'] < $unit)
            ->sortBy('qty')->values()->all();
    }

    /**
     * Line total for $qty units: the biggest pack that fits sets the per-unit
     * price, e.g. packs of 3 for 3900 make 4 units cost 4 x 1300.
     *
     * @return array{unit_price: float, total: float, pack: ?array}
     */
    public static function priceFor(Product $product, float $qty): array
    {
        $unit = (float) $product->sale_price;
        $pack = collect(self::packs($product))->filter(fn ($p) => $p['qty'] <= $qty)->last();
        if (!$pack) {
            return ['unit_price' => $unit, 'total' => round($unit * $qty, 2), 'pack' => null];
        }

        return [
            'unit_price' => round($pack['price'] / $pack['qty'], 2),
            'total' => round($pack['price'] * $qty / $pack['qty'], 2),
            'pack' => $pack,
        ];
    }
}
