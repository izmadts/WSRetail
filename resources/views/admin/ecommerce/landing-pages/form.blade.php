@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Landing Page')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')
@include('admin.ecommerce.partials.flash')

@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500';
    $action = $page->exists ? route('admin.settings.ecommerce.landing-pages.update', $page) : route('admin.settings.ecommerce.landing-pages.store');
@endphp

<form action="{{ $action }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-xl shadow-card overflow-hidden max-w-4xl">
    @csrf
    @if ($page->exists) @method('PUT') @endif
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
        <h4 class="text-lg font-semibold text-gray-900">{{ $page->exists ? 'Edit landing page' : 'New landing page' }}</h4>
        <a href="{{ route('admin.settings.ecommerce.landing-pages') }}" class="text-sm text-gray-500 hover:text-gray-700">Back</a>
    </div>
    <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
        <label class="block"><span class="text-sm font-medium text-gray-700">Page name (browser tab)</span>
            <input name="title" required maxlength="255" value="{{ old('title', $page->title) }}" placeholder="Hair Oil – Winter Offer" class="{{ $input }} mt-1"></label>
        <label class="block"><span class="text-sm font-medium text-gray-700">Link name</span>
            <input name="slug" maxlength="100" value="{{ old('slug', $page->slug) }}" placeholder="hair-oil" class="{{ $input }} mt-1 font-mono">
            <span class="text-xs text-gray-500">Page opens at /lp/<em>link-name</em>. Blank = made from the page name.</span></label>
        <label class="block md:col-span-2"><span class="text-sm font-medium text-gray-700">Product</span>
            <select name="product_id" required class="{{ $input }} mt-1">
                <option value="">Choose…</option>
                @foreach ($products as $p)<option value="{{ $p->id }}" @selected(old('product_id', $page->product_id) == $p->id)>{{ $p->name }}</option>@endforeach
            </select>
            <span class="text-xs text-gray-500">Price, pack offers, ingredients and FAQs come from the product itself.</span></label>
        <label class="block md:col-span-2"><span class="text-sm font-medium text-gray-700">Headline</span>
            <input name="headline" required maxlength="255" value="{{ old('headline', $page->headline) }}" placeholder="Stop hair fall in 30 days – naturally" class="{{ $input }} mt-1"></label>
        <label class="block md:col-span-2"><span class="text-sm font-medium text-gray-700">Sub-headline</span>
            <input name="subheadline" maxlength="500" value="{{ old('subheadline', $page->subheadline) }}" class="{{ $input }} mt-1"></label>
        <label class="block"><span class="text-sm font-medium text-gray-700">Offer strip</span>
            <input name="offer_text" maxlength="255" value="{{ old('offer_text', $page->offer_text) }}" placeholder="Free delivery – today only" class="{{ $input }} mt-1"></label>
        <label class="block"><span class="text-sm font-medium text-gray-700">Button text</span>
            <input name="cta_text" maxlength="60" value="{{ old('cta_text', $page->cta_text) }}" placeholder="Order now – Cash on Delivery" class="{{ $input }} mt-1"></label>
        <label class="block"><span class="text-sm font-medium text-gray-700">Benefits (one per line)</span>
            <textarea name="benefits" rows="5" maxlength="3000" class="{{ $input }} mt-1">{{ old('benefits', $page->benefits) }}</textarea></label>
        <label class="block"><span class="text-sm font-medium text-gray-700">More text (optional)</span>
            <textarea name="body" rows="5" maxlength="10000" class="{{ $input }} mt-1">{{ old('body', $page->body) }}</textarea></label>
        <div class="md:col-span-2">
            <span class="text-sm font-medium text-gray-700">Banner image</span>
            @if ($page->hero_image)<img src="{{ asset($page->hero_image) }}" alt="" class="mt-1 mb-2 h-24 rounded-lg object-cover">@endif
            <input type="file" name="hero_image" accept="image/*" class="{{ $input }} mt-1">
            <span class="text-xs text-gray-500">Optional; the product photo is used when blank. JPG/PNG/WebP up to 3 MB.</span>
        </div>
        <div class="md:col-span-2 flex flex-wrap gap-x-6 gap-y-2 text-sm">
            @foreach (['show_reviews' => 'Show reviews', 'show_faqs' => 'Show product FAQs', 'show_whatsapp' => 'Show WhatsApp order button', 'is_active' => 'Page is live'] as $flag => $label)
                <label class="flex items-center gap-2"><input type="checkbox" name="{{ $flag }}" value="1" class="rounded" @checked(old($flag, $page->$flag))> {{ $label }}</label>
            @endforeach
        </div>
    </div>
    <div class="px-6 py-4 border-t border-gray-200 bg-gray-50">
        <button class="px-5 py-2 bg-purple-600 text-white rounded-lg text-sm font-medium hover:bg-purple-700">Save page</button>
    </div>
</form>
@endsection
