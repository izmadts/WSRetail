@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Offers')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')
@include('admin.ecommerce.partials.flash')

@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500';
    $currency = \App\Models\Setting::get('currency_symbol', 'Rs.');
@endphp

<form action="{{ route('admin.settings.ecommerce.offers.settings') }}" method="POST" class="grid grid-cols-1 lg:grid-cols-2 gap-6 max-w-6xl mb-6">
    @csrf
    {{-- Prepaid discount --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-wallet text-purple-600 mr-2"></i> Prepaid Discount</h4>
            <p class="mt-1 text-sm text-gray-500">Reward shoppers who pay in advance (fewer returned COD parcels). Shown at checkout next to those payment options.</p>
        </div>
        <div class="p-6 space-y-4">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Discount %</label>
                    <input type="number" name="offers_prepaid_percent" min="0" max="50" step="0.5" required value="{{ old('offers_prepaid_percent', $settings['offers_prepaid_percent']) }}" class="{{ $input }}">
                    <p class="mt-1 text-xs text-gray-500">0 = off.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Maximum ({{ $currency }})</label>
                    <input type="number" name="offers_prepaid_max" min="0" step="1" value="{{ old('offers_prepaid_max', $settings['offers_prepaid_max']) }}" placeholder="No cap" class="{{ $input }}">
                </div>
            </div>
            <div>
                <p class="text-sm font-medium text-gray-700 mb-1">Payment options that count as prepaid</p>
                @forelse ($paymentMethods as $m)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="offers_prepaid_methods[]" value="{{ $m->id }}" class="rounded" @checked(in_array($m->id, old('offers_prepaid_methods', $settings['prepaid_ids'])))>
                        {{ $m->name }} @unless($m->is_enabled)<span class="text-xs text-gray-400">(disabled)</span>@endunless</label>
                @empty
                    <p class="text-sm text-gray-500">Add payment options (e.g. Bank Transfer, JazzCash) on the <a href="{{ route('admin.settings.ecommerce.payment') }}" class="text-purple-600 hover:underline">Payment</a> tab first.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Checkout upsell --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden" x-data="{ on: {{ old('offers_upsell_enabled', $settings['offers_upsell_enabled']) === '1' ? 'true' : 'false' }} }">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-gift text-purple-600 mr-2"></i> Checkout Offer (Upsell)</h4>
            <p class="mt-1 text-sm text-gray-500">One extra product offered at checkout with a single tick, e.g. a small soap at a special price.</p>
        </div>
        <div class="p-6 space-y-4">
            <label class="flex items-center gap-2 text-sm font-medium text-gray-800"><input type="checkbox" name="offers_upsell_enabled" value="1" x-model="on" class="rounded"> Show a checkout offer</label>
            <div x-show="on" class="space-y-3">
                <select name="offers_upsell_product_id" class="{{ $input }}">
                    <option value="">Product…</option>
                    @foreach ($products as $p)
                        <option value="{{ $p->id }}" @selected(old('offers_upsell_product_id', $settings['offers_upsell_product_id']) == $p->id)>{{ $p->name }} ({{ $currency }} {{ number_format($p->sale_price) }})</option>
                    @endforeach
                </select>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Special price for one unit ({{ $currency }})</label>
                    <input type="number" name="offers_upsell_price" min="0" step="1" value="{{ old('offers_upsell_price', $settings['offers_upsell_price']) }}" placeholder="Blank = normal price" class="{{ $input }}">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Headline</label>
                    <input name="offers_upsell_headline" maxlength="150" value="{{ old('offers_upsell_headline', $settings['offers_upsell_headline']) }}" class="{{ $input }}">
                </div>
                <p class="text-xs text-gray-500">Products with variants can't be offered here.</p>
            </div>
        </div>
    </div>

    <div class="lg:col-span-2"><button type="submit" class="px-5 py-2 bg-purple-600 text-white rounded-lg text-sm font-medium hover:bg-purple-700">Save offer settings</button></div>
</form>

{{-- Coupons --}}
<div class="bg-white rounded-xl shadow-card overflow-hidden max-w-6xl" x-data="{ editing: null }">
    <div class="px-6 py-4 border-b border-gray-200">
        <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-ticket-alt text-purple-600 mr-2"></i> Coupon Codes</h4>
        <p class="mt-1 text-sm text-gray-500">Codes shoppers type at checkout, e.g. for influencers or WhatsApp broadcasts. Orders cancelled later give their use back.</p>
    </div>

    @php
        $couponFields = function (?\App\Models\Coupon $c) use ($input) {
            return view('admin.ecommerce.partials.coupon-fields', ['c' => $c, 'input' => $input])->render();
        };
    @endphp

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-600 text-xs uppercase">
                <tr><th class="px-4 py-2 text-left">Code</th><th class="px-4 py-2 text-left">Discount</th><th class="px-4 py-2 text-left">Rules</th><th class="px-4 py-2 text-left">Used</th><th class="px-4 py-2 text-left">Status</th><th class="px-4 py-2"></th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($coupons as $c)
                    <tr>
                        <td class="px-4 py-2 font-mono font-semibold">{{ $c->code }}@if($c->description)<span class="block font-sans font-normal text-xs text-gray-500">{{ $c->description }}</span>@endif</td>
                        <td class="px-4 py-2">{{ $c->type === 'percent' ? rtrim(rtrim(number_format($c->value, 2), '0'), '.') . '%' : $currency . ' ' . number_format($c->value) }}{{ $c->free_shipping ? ' + free delivery' : '' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-600">
                            @if($c->min_subtotal)Min {{ $currency }} {{ number_format($c->min_subtotal) }}<br>@endif
                            @if($c->max_discount)Max off {{ $currency }} {{ number_format($c->max_discount) }}<br>@endif
                            @if($c->once_per_customer)Once per phone<br>@endif
                            @if($c->starts_on || $c->ends_on){{ $c->starts_on?->format('d M') ?? '…' }} – {{ $c->ends_on?->format('d M Y') ?? '…' }}@endif
                        </td>
                        <td class="px-4 py-2">{{ $usage[$c->code] ?? 0 }}{{ $c->usage_limit ? ' / ' . $c->usage_limit : '' }}</td>
                        <td class="px-4 py-2">@if($c->is_active)<span class="px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-xs">Active</span>@else<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 text-xs">Off</span>@endif</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">
                            <button type="button" @click="editing = editing === {{ $c->id }} ? null : {{ $c->id }}" class="text-purple-600 hover:underline text-xs">Edit</button>
                            <form action="{{ route('admin.settings.ecommerce.offers.coupons.destroy', $c) }}" method="POST" class="inline" onsubmit="return confirm('Delete coupon {{ $c->code }}?')">@csrf @method('DELETE')
                                <button class="ml-2 text-red-600 hover:text-red-800 text-xs"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <tr x-show="editing === {{ $c->id }}" x-cloak class="bg-purple-50/40">
                        <td colspan="6" class="px-4 py-4">
                            <form action="{{ route('admin.settings.ecommerce.offers.coupons.update', $c) }}" method="POST">@csrf @method('PUT')
                                {!! $couponFields($c) !!}
                                <button class="mt-3 px-4 py-2 bg-purple-600 text-white rounded-lg text-sm">Save {{ $c->code }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">No coupons yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <form action="{{ route('admin.settings.ecommerce.offers.coupons.store') }}" method="POST" class="px-6 py-5 border-t border-gray-200 bg-gray-50">
        @csrf
        <p class="text-sm font-semibold text-gray-800 mb-3">New coupon</p>
        {!! $couponFields(null) !!}
        <button class="mt-3 px-4 py-2 bg-purple-600 text-white rounded-lg text-sm font-medium hover:bg-purple-700">Create coupon</button>
    </form>
</div>
@endsection
