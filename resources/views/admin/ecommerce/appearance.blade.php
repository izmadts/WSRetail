@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Appearance')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')

@if (session('success'))
    <div class="rounded-xl bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm mb-6 max-w-3xl">{{ session('success') }}</div>
@endif

<form action="{{ route('admin.settings.ecommerce.appearance.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6 max-w-3xl">
    @csrf

    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-signature text-purple-600 mr-2"></i> Branding</h4>
            <p class="mt-1 text-sm text-gray-500">Shown in the storefront's header and footer. Separate from the admin panel's own logo in <a href="{{ route('admin.settings.general') }}" class="text-purple-600 hover:underline">General Settings</a>.</p>
        </div>
        <div class="p-6 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Store Name <span class="text-red-500">*</span></label>
                    <input type="text" name="storefront_brand_name" value="{{ old('storefront_brand_name', $settings['storefront_brand_name']) }}" required maxlength="100"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                    @error('storefront_brand_name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Logo</label>
                    <input type="file" name="storefront_logo" accept="image/*"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                    @if($settings['storefront_logo'])
                    <img src="{{ asset($settings['storefront_logo']) }}" alt="Current logo" class="mt-2 h-10">
                    @endif
                    @error('storefront_logo')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Footer Text</label>
                <input type="text" name="storefront_footer_text" value="{{ old('storefront_footer_text', $settings['storefront_footer_text']) }}" maxlength="255" placeholder="e.g. &copy; 2026 Your Store. All rights reserved."
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                @error('storefront_footer_text')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-image text-purple-600 mr-2"></i> Hero Banner</h4>
            <p class="mt-1 text-sm text-gray-500">The large banner at the top of the storefront's homepage.</p>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Banner Image</label>
                <input type="file" name="storefront_hero_image" accept="image/*"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                @if($settings['storefront_hero_image'])
                <img src="{{ asset($settings['storefront_hero_image']) }}" alt="Current hero banner" class="mt-2 h-24 rounded-lg object-cover">
                @endif
                @error('storefront_hero_image')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Title</label>
                    <input type="text" name="storefront_hero_title" value="{{ old('storefront_hero_title', $settings['storefront_hero_title']) }}" maxlength="150" placeholder="Shop our full catalog online"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Subtitle</label>
                    <input type="text" name="storefront_hero_subtitle" value="{{ old('storefront_hero_subtitle', $settings['storefront_hero_subtitle']) }}" maxlength="300"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Button Text</label>
                    <input type="text" name="storefront_hero_cta_text" value="{{ old('storefront_hero_cta_text', $settings['storefront_hero_cta_text']) }}" maxlength="50" placeholder="Shop Now"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Button Link</label>
                    <input type="text" name="storefront_hero_cta_url" value="{{ old('storefront_hero_cta_url', $settings['storefront_hero_cta_url']) }}" maxlength="255" placeholder="/products"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                </div>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-card overflow-hidden" x-data="{ links: {{ Illuminate\Support\Js::from(old('nav_links', $settings['storefront_nav_links']) ?: [['label' => '', 'url' => '']]) }} }">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-bars text-purple-600 mr-2"></i> Navigation Links</h4>
            <p class="mt-1 text-sm text-gray-500">Extra links shown in the storefront's top navbar (e.g. About, Contact).</p>
        </div>
        <div class="p-6 space-y-3">
            <template x-for="(link, i) in links" :key="i">
                <div class="flex gap-3 items-start">
                    <div class="flex-1">
                        <input type="text" :name="`nav_links[${i}][label]`" x-model="link.label" placeholder="Label" maxlength="50"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div class="flex-1">
                        <input type="text" :name="`nav_links[${i}][url]`" x-model="link.url" placeholder="/about" maxlength="255"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <button type="button" @click="links.splice(i, 1)" class="px-3 py-2 text-gray-400 hover:text-red-600">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </template>
            <button type="button" @click="links.push({ label: '', url: '' })" class="text-sm text-purple-600 hover:underline">
                <i class="fas fa-plus mr-1"></i> Add link
            </button>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-palette text-purple-600 mr-2"></i> Section Colors</h4>
            <p class="mt-1 text-sm text-gray-500">Accent colors used per storefront section.</p>
        </div>
        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
            @foreach ([
                'header_bg' => 'Header Background',
                'hero_bg' => 'Hero Background',
                'hero_text' => 'Hero Text',
                'accent' => 'Buttons / Links',
                'footer_bg' => 'Footer Background',
            ] as $key => $label)
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $label }}</label>
                <div class="flex items-center gap-2">
                    <input type="color" name="colors[{{ $key }}]" value="{{ old('colors.' . $key, $settings['storefront_section_colors'][$key]) }}"
                        class="h-9 w-14 border border-gray-300 rounded cursor-pointer">
                    <span class="text-xs text-gray-500 font-mono">{{ $settings['storefront_section_colors'][$key] }}</span>
                </div>
            </div>
            @endforeach
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-door-open text-purple-600 mr-2"></i> Checkout</h4>
        </div>
        <div class="p-6">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="storefront_guest_browsing_enabled" value="1"
                    {{ old('storefront_guest_browsing_enabled', $settings['storefront_guest_browsing_enabled']) ? 'checked' : '' }}
                    class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                <span class="text-sm font-medium text-gray-700">Allow guest browsing</span>
            </label>
            <p class="mt-1 text-xs text-gray-500">When enabled, visitors can browse products without giving their name/phone first - only asked for it at checkout. When disabled, visitors must connect before seeing the catalog (the storefront's original behavior).</p>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-boxes text-purple-600 mr-2"></i> Inventory</h4>
        </div>
        <div class="p-6">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="storefront_allow_backorders" value="1"
                    {{ old('storefront_allow_backorders', $settings['storefront_allow_backorders']) ? 'checked' : '' }}
                    class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                <span class="text-sm font-medium text-gray-700">Allow ordering out-of-stock products</span>
            </label>
            <p class="mt-1 text-xs text-gray-500">When enabled, out-of-stock products still show in the storefront catalog with an "Out of stock - available on backorder" notice, and customers can still order them. When disabled, out-of-stock products are hidden from the catalog (the storefront's original behavior).</p>
        </div>
    </div>

    <div class="flex gap-3">
        <button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-lg font-medium hover:bg-purple-700 transition-colors duration-200">
            <i class="fas fa-save mr-1"></i> Save Appearance Settings
        </button>
    </div>
</form>
@endsection
