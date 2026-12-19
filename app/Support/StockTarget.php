<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductVariant;

/**
 * Works out which row actually holds the stock for a (product, variant)
 * line, the same way SaleService does for sales:
 *
 *  - no variant            -> the Product itself
 *  - a normal variant      -> the ProductVariant row
 *  - a variant of a use_shared_stock product (a packet size portioned out
 *    of one bulk pool) -> the parent Product, with the quantity scaled by
 *    the variant's conversion_factor
 *
 * Returns [stockable|null, quantityToApply]. The row is locked for update,
 * so callers must already be inside a DB transaction. Returns, purchase
 * returns and stock adjustments all go through this, so they move the same
 * row that the original sale or purchase moved.
 */
class StockTarget
{
    public static function resolve(int $productId, ?int $variantId, float $quantity): array
    {
        if ($variantId) {
            $variant = ProductVariant::where('id', $variantId)->lockForUpdate()->first();
            if (!$variant) {
                return [null, 0.0];
            }

            $usesSharedStock = $variant->conversion_factor
                && Product::where('id', $variant->product_id)->value('use_shared_stock');

            if ($usesSharedStock) {
                $product = Product::where('id', $variant->product_id)->lockForUpdate()->first();

                return [$product, $quantity * (float) $variant->conversion_factor];
            }

            return [$variant, $quantity];
        }

        return [Product::where('id', $productId)->lockForUpdate()->first(), $quantity];
    }

    /**
     * Add (positive) or remove (negative) stock. Refuses to go below zero
     * unless $allowNegative. Keeps shared-stock packet sizes in step.
     * Returns [stockable, stockBefore, stockAfter], or null when the row no
     * longer exists.
     */
    public static function move(int $productId, ?int $variantId, float $delta, bool $allowNegative = false): ?array
    {
        [$stockable, $qty] = self::resolve($productId, $variantId, abs($delta));
        if (!$stockable) {
            return null;
        }

        $signed = $delta < 0 ? -$qty : $qty;
        $before = (float) $stockable->current_stock;
        $after = round($before + $signed, 2);

        if ($after < -0.0001 && !$allowNegative) {
            throw new \Exception('Not enough stock for ' . self::label($stockable)
                . '. Available: ' . number_format($before, 2) . ', required: ' . number_format(abs($signed), 2) . '.');
        }

        $stockable->current_stock = $after;
        $stockable->save();

        if ($stockable instanceof Product && $stockable->use_shared_stock) {
            $stockable->syncSharedStockVariants();
        }

        return [$stockable, $before, $after];
    }

    /** Unit cost of the line: the variant's own cost when it has one, else the product's. */
    public static function unitCost(int $productId, ?int $variantId): float
    {
        if ($variantId) {
            $variant = ProductVariant::find($variantId);
            if ($variant && $variant->purchase_price !== null) {
                return (float) $variant->purchase_price;
            }
        }

        return (float) (Product::where('id', $productId)->value('purchase_price') ?? 0);
    }

    public static function label($stockable): string
    {
        if ($stockable instanceof ProductVariant) {
            $name = Product::where('id', $stockable->product_id)->value('name');

            return trim($name . ' - ' . $stockable->label);
        }

        return (string) $stockable->name;
    }
}
