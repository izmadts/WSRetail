<?php

namespace App\Services\Storefront;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\Setting;
use App\Support\ProductStorePage;
use App\Support\SalesSettings;

/**
 * Prices a storefront cart on the server: retail prices, pack offers, the
 * checkout upsell, coupon, prepaid discount and shipping. Used both by the
 * checkout preview (POST /public/checkout/quote) and by order placement,
 * so what the shopper is shown is what the order is saved with.
 */
class CheckoutPricing
{
    /**
     * @param array $lines items[] as validated: product_id, quantity, product_variant_id?, upsell?
     * @throws CheckoutPricingException for a line that can't be ordered
     */
    public function price(array $lines, ?string $couponCode = null, ?string $paymentMethod = null, ?string $phone = null): array
    {
        $items = [];
        $upsellUsed = false;
        $subTotal = 0.0;
        $upsell = SalesSettings::upsellProduct();
        $allowBackorders = Setting::get('storefront_allow_backorders', '0') === '1';

        foreach ($lines as $line) {
            $product = Product::find($line['product_id']);

            if (!$product || !$product->is_active) {
                throw new CheckoutPricingException("Product #{$line['product_id']} is not available.");
            }
            if (!$product->is_retail) {
                throw new CheckoutPricingException("\"{$product->name}\" is not available for retail orders.");
            }

            // A variant product's price and stock live on the chosen variant.
            $variant = null;
            $variantId = $line['product_variant_id'] ?? null;
            if ($product->has_variants) {
                if (!$variantId) {
                    throw new CheckoutPricingException("Please choose an option (e.g. size or color) for \"{$product->name}\".");
                }
                $variant = $product->variants()->where('id', $variantId)->where('is_active', true)->first();
                if (!$variant) {
                    throw new CheckoutPricingException("The chosen option of \"{$product->name}\" is not available.");
                }
            } elseif ($variantId) {
                throw new CheckoutPricingException("\"{$product->name}\" has no options to choose from.");
            }

            $quantity = (float) $line['quantity'];
            // The offer is one unit at the special price per order: only the
            // first line flagged as the upsell gets it, so repeating the line
            // can't buy more units at the offer price (later ones are priced
            // normally, like any other line).
            $isUpsell = !$upsellUsed && !empty($line['upsell']) && $upsell && $upsell->id === $product->id;
            if ($isUpsell) {
                $upsellUsed = true;
                $quantity = 1.0; // the special price is for one unit
            }

            $stockSource = $variant ?? $product;
            $name = $variant ? "{$product->name} ({$variant->label})" : $product->name;

            if ($quantity > (float) $stockSource->current_stock && !$allowBackorders) {
                throw new CheckoutPricingException('Only ' . (float) $stockSource->current_stock . " of \"{$name}\" is currently in stock.");
            }

            if ($isUpsell) {
                $unitPrice = SalesSettings::upsellPrice($product);
                $total = $unitPrice;
                $pack = null;
            } elseif ($variant) {
                $unitPrice = (float) $variant->sale_price;
                $total = round($unitPrice * $quantity, 2);
                $pack = null;
            } else {
                $priced = ProductStorePage::priceFor($product, $quantity);
                [$unitPrice, $total, $pack] = [$priced['unit_price'], $priced['total'], $priced['pack']];
            }

            if ($unitPrice <= 0) {
                throw new CheckoutPricingException("\"{$name}\" has no price yet and can't be ordered online.");
            }

            $subTotal += $total;
            $items[] = [
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => 0,
                'tax' => 0,
                'total_price' => $total,
                // Preview-only extras, stripped before saving.
                '_name' => $name,
                '_pack' => $pack,
                '_upsell' => $isUpsell,
            ];
        }

        $subTotal = round($subTotal, 2);
        $details = [];
        $couponError = null;
        $coupon = null;
        $discount = 0.0;

        $code = Coupon::normalizeCode($couponCode);
        if ($code !== '') {
            $coupon = \App\Support\Modules::enabled('offers') ? Coupon::findByCode($code) : null;
            $couponError = $coupon ? $coupon->problemWith($subTotal, $phone) : 'This coupon code is not valid.';
            if ($couponError) {
                $coupon = null;
            } else {
                $amount = $coupon->discountFor($subTotal);
                $discount += $amount;
                $details[] = ['type' => 'coupon', 'code' => $coupon->code, 'amount' => $amount, 'free_shipping' => $coupon->free_shipping];
            }
        }

        if (SalesSettings::isPrepaid($paymentMethod)) {
            $amount = SalesSettings::prepaidDiscount($subTotal - $discount);
            if ($amount > 0) {
                $discount += $amount;
                $details[] = ['type' => 'prepaid', 'percent' => SalesSettings::prepaidPercent(), 'method' => $paymentMethod, 'amount' => $amount];
            }
        }

        $discount = min($discount, $subTotal);
        $shipping = ($coupon && $coupon->free_shipping) ? 0.0 : $this->shipping($subTotal);

        return [
            'items' => $items,
            'sub_total' => $subTotal,
            'discount' => $discount,
            'discount_details' => $details,
            'coupon_code' => $coupon?->code,
            'coupon_error' => $couponError,
            'shipping' => $shipping,
            'total' => round($subTotal - $discount + $shipping, 2),
        ];
    }

    /** Items ready for SaleItem::create (preview-only keys removed). */
    public static function saleItems(array $priced): array
    {
        return array_map(fn ($i) => array_diff_key($i, array_flip(['_name', '_pack', '_upsell'])), $priced['items']);
    }

    /**
     * Settings > Ecommerce > Shipping: a flat rate, waived once the order
     * subtotal (before discounts) reaches the free-shipping threshold.
     */
    public function shipping(float $subTotal): float
    {
        $threshold = Setting::get('shipping_free_threshold', '');
        if ($threshold !== '' && $threshold !== null && $subTotal >= (float) $threshold) {
            return 0.0;
        }

        return (float) Setting::get('shipping_flat_rate', 0);
    }
}
