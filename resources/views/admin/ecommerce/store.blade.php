@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Store')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')

@if (session('success'))
    <div class="rounded-xl bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm mb-6 max-w-2xl">{{ session('success') }}</div>
@endif

<form action="{{ route('admin.settings.ecommerce.store.update') }}" method="POST" class="space-y-6 max-w-2xl">
    @csrf

    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-store text-purple-600 mr-2"></i> Store Details</h4>
            <p class="mt-1 text-sm text-gray-500">
                Storefront-facing details - shown on receipts/order confirmations and used to build SEO redirect
                links (Settings &gt; Integrations &gt; SEO Redirects). App name, currency, and logo stay in
                <a href="{{ route('admin.settings.general') }}" class="text-purple-600 hover:underline">General Settings</a>.
            </p>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Storefront URL
                    <x-help-tooltip>The public URL of your customer-facing storefront (e.g. the Next.js app), such as https://shop.yourdomain.com. Used to build full links in SEO redirect exports and elsewhere a customer-facing URL is needed.</x-help-tooltip>
                </label>
                <input type="url" name="storefront_url" value="{{ old('storefront_url', $settings['storefront_url']) }}" placeholder="https://shop.yourdomain.com" maxlength="255"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                @error('storefront_url')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Store Address</label>
                <textarea name="store_address" rows="2" maxlength="500" placeholder="e.g. 123 Mall Road, Lahore, Pakistan"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">{{ old('store_address', $settings['store_address']) }}</textarea>
                @error('store_address')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Support Phone</label>
                    <input type="tel" name="store_phone" value="{{ old('store_phone', $settings['store_phone']) }}" placeholder="+92 300 1234567" maxlength="30"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                    @error('store_phone')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Support Email</label>
                    <input type="email" name="store_email" value="{{ old('store_email', $settings['store_email']) }}" placeholder="support@yourdomain.com" maxlength="255"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                    @error('store_email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    </div>

    {{-- Storefront options --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-sliders-h text-purple-600 mr-2"></i> Storefront Options</h4>
            <p class="mt-1 text-sm text-gray-500">Product page and checkout behaviour on the storefront.</p>
        </div>
        <div class="p-6 space-y-5">
            <div>
                <input type="hidden" name="storefront_buy_now_enabled" value="0">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="storefront_buy_now_enabled" value="1"
                        {{ old('storefront_buy_now_enabled', $options['storefront_buy_now_enabled']) ? 'checked' : '' }}
                        class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                    <span class="text-sm font-medium text-gray-700">Show "Buy now" on product pages</span>
                </label>
                <p class="mt-1 text-xs text-gray-500">Adds the item to the cart and goes straight to checkout.</p>
            </div>
            <div>
                <input type="hidden" name="storefront_city_suggestions_enabled" value="0">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="storefront_city_suggestions_enabled" value="1"
                        {{ old('storefront_city_suggestions_enabled', $options['storefront_city_suggestions_enabled']) ? 'checked' : '' }}
                        class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                    <span class="text-sm font-medium text-gray-700">Suggest Pakistani cities at checkout</span>
                </label>
                <p class="mt-1 text-xs text-gray-500">Only suggestions while typing - customers can still enter any city. Turn off if you sell outside Pakistan.</p>
            </div>
            <div>
                <label for="storefront_checkout_notes" class="block text-sm font-medium text-gray-700 mb-1">Checkout reassurance notes</label>
                <textarea id="storefront_checkout_notes" name="storefront_checkout_notes" rows="3" maxlength="600"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">{{ old('storefront_checkout_notes', $options['storefront_checkout_notes']) }}</textarea>
                <p class="mt-1 text-xs text-gray-500">One per line (up to 5), shown with a tick under the order button. Leave empty to show none - e.g. remove the cash line if you don't offer Cash on Delivery.</p>
                @error('storefront_checkout_notes')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    <div class="flex gap-3">
        <button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-lg font-medium hover:bg-purple-700 transition-colors duration-200">
            <i class="fas fa-save mr-1"></i> Save Store Settings
        </button>
    </div>
</form>
@endsection
