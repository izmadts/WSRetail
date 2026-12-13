@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Marketing')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')

@if (session('success'))
    <div class="rounded-xl bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm mb-6 max-w-3xl">{{ session('success') }}</div>
@endif

@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500';
@endphp

<form action="{{ route('admin.settings.ecommerce.marketing.update') }}" method="POST" class="space-y-6 max-w-3xl">
    @csrf

    <p class="text-sm text-gray-500">All fields are optional. A blank field means that tag is not loaded on the storefront. Changes reach the storefront within about a minute.</p>

    {{-- Meta --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fab fa-facebook text-purple-600 mr-2"></i> Meta (Facebook &amp; Instagram)</h4>
            <p class="mt-1 text-sm text-gray-500">The storefront sends PageView, ViewContent, AddToCart, InitiateCheckout and Purchase. With a Conversions API token, Purchase is also sent from this server, so ad blockers and iOS don't hide it (Meta removes the duplicate).</p>
        </div>
        <div class="p-6 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Pixel ID</label>
                    <input type="text" name="marketing_meta_pixel_id" value="{{ old('marketing_meta_pixel_id', $settings['marketing_meta_pixel_id']) }}" placeholder="e.g. 123456789012345" inputmode="numeric" class="{{ $input }}">
                    <p class="mt-1 text-xs text-gray-500">Events Manager &rarr; Data sources &rarr; your pixel.</p>
                    @error('marketing_meta_pixel_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Test Event Code <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input type="text" name="marketing_meta_test_event_code" value="{{ old('marketing_meta_test_event_code', $settings['marketing_meta_test_event_code']) }}" placeholder="e.g. TEST12345" class="{{ $input }}">
                    <p class="mt-1 text-xs text-gray-500">Only while testing in Events Manager &rarr; Test events. Clear it before going live.</p>
                    @error('marketing_meta_test_event_code')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Conversions API Access Token</label>
                <input type="password" name="marketing_meta_capi_token" value="" autocomplete="new-password"
                    placeholder="{{ $settings['has_meta_capi_token'] ? 'Saved - leave blank to keep it' : 'Paste the token from Events Manager' }}" class="{{ $input }}">
                <p class="mt-1 text-xs text-gray-500">Events Manager &rarr; your pixel &rarr; Settings &rarr; Conversions API &rarr; Generate access token. Stored encrypted and never shown again.</p>
                @error('marketing_meta_capi_token')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                @if($settings['has_meta_capi_token'])
                <label class="mt-2 flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="remove_meta_capi_token" value="1" class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                    <span class="text-sm text-gray-700">Remove the saved token</span>
                </label>
                @endif
            </div>
        </div>
    </div>

    {{-- Google --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fab fa-google text-purple-600 mr-2"></i> Google (Analytics &amp; Ads)</h4>
            <p class="mt-1 text-sm text-gray-500">Loaded with one Google tag. Sends view_item, add_to_cart, begin_checkout and purchase. For Google Merchant Center, submit <code class="text-xs bg-gray-100 px-1 rounded">/feeds/products.xml</code> on your storefront as the product feed.</p>
        </div>
        <div class="p-6 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">GA4 Measurement ID</label>
                    <input type="text" name="marketing_ga4_measurement_id" value="{{ old('marketing_ga4_measurement_id', $settings['marketing_ga4_measurement_id']) }}" placeholder="G-XXXXXXXXXX" class="{{ $input }}">
                    @error('marketing_ga4_measurement_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Google Ads Tag ID</label>
                    <input type="text" name="marketing_google_ads_id" value="{{ old('marketing_google_ads_id', $settings['marketing_google_ads_id']) }}" placeholder="AW-123456789" class="{{ $input }}">
                    @error('marketing_google_ads_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Google Ads Purchase Conversion Label</label>
                <input type="text" name="marketing_google_ads_purchase_label" value="{{ old('marketing_google_ads_purchase_label', $settings['marketing_google_ads_purchase_label']) }}" placeholder="e.g. AbC-D_efG-h12_34-567" class="{{ $input }}">
                <p class="mt-1 text-xs text-gray-500">Google Ads &rarr; Goals &rarr; Conversions &rarr; your Purchase action &rarr; Tag setup: the part after the slash in <code>send_to: 'AW-123456789/<b>label</b>'</code>.</p>
                @error('marketing_google_ads_purchase_label')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    {{-- TikTok --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fab fa-tiktok text-purple-600 mr-2"></i> TikTok</h4>
        </div>
        <div class="p-6">
            <label class="block text-sm font-medium text-gray-700 mb-1">TikTok Pixel ID</label>
            <input type="text" name="marketing_tiktok_pixel_id" value="{{ old('marketing_tiktok_pixel_id', $settings['marketing_tiktok_pixel_id']) }}" placeholder="e.g. C1A2B3C4D5E6F7G8H9I0" class="{{ $input }}">
            <p class="mt-1 text-xs text-gray-500">TikTok Ads Manager &rarr; Assets &rarr; Events &rarr; Web events.</p>
            @error('marketing_tiktok_pixel_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
    </div>

    {{-- WhatsApp --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fab fa-whatsapp text-purple-600 mr-2"></i> WhatsApp</h4>
            <p class="mt-1 text-sm text-gray-500">A number here shows a floating WhatsApp chat button on every storefront page.</p>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">WhatsApp Number</label>
                <input type="text" name="marketing_whatsapp_number" value="{{ old('marketing_whatsapp_number', $settings['marketing_whatsapp_number']) }}" placeholder="923001234567" inputmode="tel" class="{{ $input }}">
                <p class="mt-1 text-xs text-gray-500">With country code, no + or leading 0 (Pakistan: 92 then the number without 0).</p>
                @error('marketing_whatsapp_number')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Chat Greeting <span class="text-gray-400 font-normal">(optional)</span></label>
                <input type="text" name="marketing_whatsapp_message" value="{{ old('marketing_whatsapp_message', $settings['marketing_whatsapp_message']) }}" maxlength="300" placeholder="Assalam o Alaikum! Mujhe is bare mein maloomat chahiye:" class="{{ $input }}">
                <p class="mt-1 text-xs text-gray-500">Pre-filled text when a visitor opens the chat.</p>
                @error('marketing_whatsapp_message')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="marketing_whatsapp_order_enabled" value="1"
                        {{ old('marketing_whatsapp_order_enabled', $settings['marketing_whatsapp_order_enabled']) ? 'checked' : '' }}
                        class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                    <span class="text-sm font-medium text-gray-700">Show "Order on WhatsApp" on product pages</span>
                </label>
                <p class="mt-1 text-xs text-gray-500">Opens WhatsApp with the product, option, price and link filled in. These orders are not created here automatically: enter them under Sales so stock and accounts stay correct.</p>
            </div>
        </div>
    </div>

    <div class="flex gap-3">
        <button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-lg font-medium hover:bg-purple-700 transition-colors duration-200">
            <i class="fas fa-save mr-1"></i> Save Marketing Settings
        </button>
    </div>
</form>
@endsection
