<?php

namespace App\Support;

use App\Models\Sale;
use App\Models\Setting;

/**
 * Settings > Ecommerce > Orders: confirmation and reorder message
 * templates, order limits per phone, blocklist behaviour and reorder
 * reminder timing.
 */
class OrderDeskSettings
{
    public const DEFAULTS = [
        'orders_confirm_message' => "Hello {name}, thank you for your order {invoice} of {total} from {store}.\nItems: {items}\nPlease reply YES to confirm and we will dispatch it.",
        'orders_reorder_message' => "Hello {name}, your {product} from {store} should be running low by now. Reply here if you'd like us to send a refill.",
        'orders_max_per_phone_per_day' => '3',
        'orders_limit_action' => 'flag',
        'orders_blocked_action' => 'reject',
        'orders_reorder_enabled' => '1',
        'orders_reorder_lead_days' => '5',
    ];

    public const ACTIONS = ['flag' => 'Accept but flag for review', 'reject' => 'Refuse the order'];

    public static function get(string $key): string
    {
        return (string) Setting::get($key, self::DEFAULTS[$key]);
    }

    public static function all(): array
    {
        $values = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            $values[$key] = self::get($key);
        }

        return $values;
    }

    public static function rules(): array
    {
        return [
            'orders_confirm_message' => ['required', 'string', 'max:1000'],
            'orders_reorder_message' => ['required', 'string', 'max:1000'],
            'orders_max_per_phone_per_day' => ['required', 'integer', 'min:0', 'max:100'],
            'orders_limit_action' => ['required', 'in:' . implode(',', array_keys(self::ACTIONS))],
            'orders_blocked_action' => ['required', 'in:' . implode(',', array_keys(self::ACTIONS))],
            'orders_reorder_enabled' => ['nullable', 'boolean'],
            'orders_reorder_lead_days' => ['required', 'integer', 'min:0', 'max:60'],
        ];
    }

    public static function maxPerDay(): int
    {
        return (int) self::get('orders_max_per_phone_per_day');
    }

    public static function reorderEnabled(): bool
    {
        return \App\Support\Modules::enabled('order_desk') && self::get('orders_reorder_enabled') === '1';
    }

    public static function storeName(): string
    {
        return (string) (Setting::get('app_name') ?: config('app.name', 'our store'));
    }

    /** The confirmation WhatsApp text for an order. */
    public static function confirmMessage(Sale $sale): string
    {
        $sale->loadMissing('customer', 'items.product', 'items.variant');
        $items = $sale->items->map(fn ($i) => rtrim(rtrim(number_format((float) $i->quantity, 2), '0'), '.') . ' x ' . ($i->product->name ?? 'Item') . ($i->variant ? ' (' . $i->variant->label . ')' : ''))->implode(', ');

        return self::fill(self::get('orders_confirm_message'), [
            'name' => self::customerName($sale),
            'invoice' => $sale->invoice_no,
            'total' => Setting::get('currency_symbol', 'Rs.') . ' ' . number_format((float) $sale->total_amount, 0),
            'items' => $items,
        ]);
    }

    public static function reorderMessage(string $customerName, string $productName): string
    {
        return self::fill(self::get('orders_reorder_message'), ['name' => $customerName, 'product' => $productName]);
    }

    public static function customerName(Sale $sale): string
    {
        return (string) (($sale->shipping_address['name'] ?? null) ?: ($sale->customer->name ?? ''));
    }

    private static function fill(string $template, array $values): string
    {
        $values['store'] = self::storeName();
        $replace = [];
        foreach ($values as $k => $v) {
            $replace['{' . $k . '}'] = (string) $v;
        }

        return strtr($template, $replace);
    }
}
