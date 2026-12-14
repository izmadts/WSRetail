@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Shipping')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')

@if (session('success'))
    <div class="rounded-xl bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm mb-6 max-w-2xl">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="rounded-xl bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm mb-6 max-w-2xl">{{ session('error') }}</div>
@endif

<form action="{{ route('admin.settings.ecommerce.shipping.update') }}" method="POST" class="space-y-6 max-w-2xl">
    @csrf

    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-truck text-purple-600 mr-2"></i> Shipping</h4>
            <p class="mt-1 text-sm text-gray-500">
                A single flat rate applied to every order placed through the Customer API (storefront checkout), with
                an optional free-shipping threshold. Not per-zone/per-city rates - orders created directly in the
                admin (POS/manual sales) are unaffected, since shipping doesn't apply to in-person retail.
            </p>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Flat Shipping Rate
                    <x-help-tooltip>Added to every storefront order's total. Set to 0 for always-free shipping.</x-help-tooltip>
                </label>
                <input type="number" step="0.01" min="0" max="100000" name="shipping_flat_rate" value="{{ old('shipping_flat_rate', $settings['shipping_flat_rate']) }}" required placeholder="e.g. 150"
                    class="w-full sm:w-1/3 px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                @error('shipping_flat_rate')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Free Shipping Threshold
                    <x-help-tooltip>Orders with a subtotal at or above this amount get free shipping automatically. Leave blank to disable - the flat rate always applies.</x-help-tooltip>
                </label>
                <input type="number" step="0.01" min="0" max="10000000" name="shipping_free_threshold" value="{{ old('shipping_free_threshold', $settings['shipping_free_threshold']) }}" placeholder="e.g. 3000 - leave blank to disable"
                    class="w-full sm:w-1/3 px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                @error('shipping_free_threshold')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    <div class="flex gap-3">
        <button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-lg font-medium hover:bg-purple-700 transition-colors duration-200">
            <i class="fas fa-save mr-1"></i> Save Shipping Settings
        </button>
    </div>
</form>

{{-- Courier companies: Leopards (booking + tracking from each order's page) --}}
@if (!\App\Support\Modules::enabled('courier'))
    <div class="bg-white rounded-xl shadow-card p-5 mt-6 max-w-2xl text-sm text-gray-600">
        <i class="fas fa-lock text-gray-400 mr-1"></i>
        <span class="font-medium text-gray-900">Courier integration</span> (Leopards booking, slips and tracking) is not included in your WSRetail license. Contact your provider to add it.
    </div>
@else
    @php($leo = $leopards->isConnected() ? ($leopards->credentials ?? []) : [])
    <div class="bg-white rounded-xl shadow-card overflow-hidden mt-6 max-w-2xl" id="leopards" x-data="{ edit: {{ $leopards->isConnected() ? 'false' : 'true' }} }">
        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-amber-100 flex items-center justify-center"><i class="fas fa-truck text-amber-600 text-lg"></i></div>
                <div>
                    <h4 class="text-base font-semibold text-gray-900">Leopards Courier</h4>
                    <p class="text-xs text-gray-500">Book COD / non-COD parcels from an order, print the slip, and track delivery automatically</p>
                </div>
            </div>
            @if ($leopards->isConnected())
                <span class="px-2.5 py-1 rounded-full text-xs font-medium {{ !empty($leo['test_mode']) ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800' }}"><i class="fas fa-check-circle mr-1"></i> Connected{{ !empty($leo['test_mode']) ? ' (Test)' : '' }}</span>
            @elseif ($leopards->status === 'error')
                <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-red-100 text-red-700">Error</span>
            @else
                <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-600">Not connected</span>
            @endif
        </div>

        <div class="p-6">
            @if ($leopards->isConnected())
                <div class="flex flex-wrap items-center justify-between gap-2 bg-gray-50 rounded-lg px-4 py-3 mb-4 text-sm">
                    <span class="text-gray-600"><i class="fas fa-key mr-1 text-gray-400"></i> API key ending {{ substr($leo['api_key'] ?? '', -4) }} &middot; origin: {{ $leo['origin_city'] ?? 'self' }} &middot; default {{ $leo['default_weight_grams'] ?? 500 }} g</span>
                    <div class="flex gap-3">
                        <button type="button" @click="edit = !edit" class="text-blue-600 hover:text-blue-800 text-xs font-medium">Edit settings</button>
                        <form method="POST" action="{{ route('admin.settings.ecommerce.shipping.leopards.disconnect') }}" onsubmit="return confirm('Disconnect Leopards? Booked shipments keep their tracking numbers.')">
                            @csrf
                            <button class="text-red-600 hover:text-red-800 text-xs font-medium">Disconnect</button>
                        </form>
                    </div>
                </div>
                <p class="text-xs text-gray-500">Book a parcel from any confirmed order's page (Sales &gt; order &gt; <strong>Courier</strong>). Statuses refresh every hour.</p>
            @elseif ($leopards->status === 'error' && $leopards->last_error)
                <p class="text-xs text-red-600 mb-3">Last error: {{ $leopards->last_error }}</p>
            @endif

            <form method="POST" action="{{ route('admin.settings.ecommerce.shipping.leopards.connect') }}" class="space-y-3 mt-4" x-show="edit" x-cloak>
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">API Key {{ $leopards->isConnected() ? '(leave blank to keep)' : '*' }}</label>
                        <input type="text" name="api_key" {{ $leopards->isConnected() ? '' : 'required' }} autocomplete="off" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">API Password {{ $leopards->isConnected() ? '(leave blank to keep)' : '*' }}</label>
                        <input type="password" name="api_password" {{ $leopards->isConnected() ? '' : 'required' }} autocomplete="new-password" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Origin city</label>
                        <input type="text" name="origin_city" value="{{ old('origin_city', $leo['origin_city'] ?? 'self') }}" placeholder="self" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        <p class="text-[11px] text-gray-400 mt-0.5"><code>self</code> = your account's city, or a Leopards city ID</p>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Default parcel weight (grams)</label>
                        <input type="number" name="default_weight_grams" min="1" max="50000" value="{{ old('default_weight_grams', $leo['default_weight_grams'] ?? 500) }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Shipper name on slip</label>
                        <input type="text" name="shipper_name" maxlength="100" value="{{ old('shipper_name', $leo['shipper_name'] ?? '') }}" placeholder="self (account name)" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Shipper phone</label>
                        <input type="text" name="shipper_phone" maxlength="30" value="{{ old('shipper_phone', $leo['shipper_phone'] ?? '') }}" placeholder="self" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Shipper email</label>
                        <input type="email" name="shipper_email" maxlength="150" value="{{ old('shipper_email', $leo['shipper_email'] ?? '') }}" placeholder="self" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Shipper address</label>
                        <input type="text" name="shipper_address" maxlength="255" value="{{ old('shipper_address', $leo['shipper_address'] ?? '') }}" placeholder="self" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="test_mode" value="1" {{ old('test_mode', $leo['test_mode'] ?? false) ? 'checked' : '' }} class="rounded border-gray-300">
                    Test mode (Leopards staging server - no real parcels)
                </label>
                <button class="px-4 py-2 bg-purple-600 text-white rounded-lg text-sm font-medium hover:bg-purple-700">
                    <i class="fas fa-plug mr-1"></i> Save & Test Connection
                </button>
                <p class="text-xs text-gray-500">Get the API key and password from the Leopards merchant portal (API settings). Leave shipper fields blank to use your Leopards account details. Credentials are stored encrypted.</p>
            </form>
        </div>
    </div>
@endif

@endsection
