@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Reviews')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')
@include('admin.ecommerce.partials.flash')

@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500';
@endphp

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 max-w-6xl mb-6">
    <form action="{{ route('admin.settings.ecommerce.reviews.settings') }}" method="POST" class="bg-white rounded-xl shadow-card overflow-hidden">
        @csrf
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-star text-purple-600 mr-2"></i> Review Rules</h4>
            <p class="mt-1 text-sm text-gray-500">Star ratings and comments on the website's product pages.</p>
        </div>
        <div class="p-6 space-y-3 text-sm">
            <label class="flex items-start gap-2"><input type="checkbox" name="reviews_enabled" value="1" class="mt-0.5 rounded" @checked($settings['reviews_enabled'])>
                <span><span class="font-medium text-gray-800">Show reviews on the website</span><span class="block text-xs text-gray-500">Off hides ratings and the review form everywhere.</span></span></label>
            <label class="flex items-start gap-2"><input type="checkbox" name="reviews_buyers_only" value="1" class="mt-0.5 rounded" @checked($settings['reviews_buyers_only'])>
                <span><span class="font-medium text-gray-800">Only customers who ordered the product can review it</span><span class="block text-xs text-gray-500">Reviews from buyers get a "Verified buyer" badge either way.</span></span></label>
            <label class="flex items-start gap-2"><input type="checkbox" name="reviews_auto_approve" value="1" class="mt-0.5 rounded" @checked($settings['reviews_auto_approve'])>
                <span><span class="font-medium text-gray-800">Publish new reviews straight away</span><span class="block text-xs text-gray-500">Off: each review waits below until you publish it.</span></span></label>
            <button type="submit" class="mt-2 px-4 py-2 bg-purple-600 text-white rounded-lg text-sm font-medium hover:bg-purple-700">Save rules</button>
        </div>
    </form>

    <form action="{{ route('admin.settings.ecommerce.reviews.store') }}" method="POST" class="bg-white rounded-xl shadow-card overflow-hidden">
        @csrf
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-comment-dots text-purple-600 mr-2"></i> Add a Customer's Review</h4>
            <p class="mt-1 text-sm text-gray-500">For feedback a real customer sent you on WhatsApp or by phone. Please only add genuine reviews.</p>
        </div>
        <div class="p-6 grid grid-cols-2 gap-3">
            <select name="product_id" required class="{{ $input }} col-span-2">
                <option value="">Product…</option>
                @foreach ($products as $p)<option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->name }}</option>@endforeach
            </select>
            <input name="name" required maxlength="100" placeholder="Customer name" value="{{ old('name') }}" class="{{ $input }}">
            <input name="city" maxlength="100" placeholder="City" value="{{ old('city') }}" class="{{ $input }}">
            <select name="rating" class="{{ $input }} col-span-2">
                @for ($r = 5; $r >= 1; $r--)<option value="{{ $r }}">{{ str_repeat('★', $r) }} ({{ $r }})</option>@endfor
            </select>
            <textarea name="body" rows="2" maxlength="2000" placeholder="What they said" class="{{ $input }} col-span-2">{{ old('body') }}</textarea>
            <button type="submit" class="col-span-2 px-4 py-2 bg-purple-600 text-white rounded-lg text-sm font-medium hover:bg-purple-700">Add review</button>
        </div>
    </form>
</div>

<div class="bg-white rounded-xl shadow-card overflow-hidden max-w-6xl">
    <div class="px-6 py-3 border-b border-gray-200 flex flex-wrap gap-2 text-sm">
        @foreach (\App\Models\ProductReview::STATUSES as $key => $label)
            <a href="{{ route('admin.settings.ecommerce.reviews', ['status' => $key]) }}"
               class="px-3 py-1.5 rounded-full {{ $status === $key ? 'bg-purple-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
        @endforeach
    </div>
    <div class="divide-y divide-gray-100">
        @forelse ($reviews as $review)
            <div class="px-6 py-4">
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-yellow-500">{{ str_repeat('★', $review->rating) }}<span class="text-gray-300">{{ str_repeat('★', 5 - $review->rating) }}</span></span>
                    <span class="font-medium text-gray-900">{{ $review->name }}</span>
                    @if ($review->city)<span class="text-gray-500">· {{ $review->city }}</span>@endif
                    @if ($review->is_verified_buyer)<span class="px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-xs">Verified buyer</span>@endif
                    @if ($review->source === 'admin')<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 text-xs">Added by store</span>@endif
                    <span class="text-gray-400 text-xs">on {{ $review->product?->name ?? 'deleted product' }} · {{ $review->created_at->format('d M Y') }}</span>
                </div>
                @if ($review->body)<p class="mt-1 text-sm text-gray-700 whitespace-pre-line">{{ $review->body }}</p>@endif
                <div class="mt-2 flex flex-wrap items-start gap-2">
                    @foreach (['approved' => ['Publish', 'bg-green-600 hover:bg-green-700'], 'rejected' => ['Hide', 'bg-gray-500 hover:bg-gray-600']] as $to => [$label, $cls])
                        @if ($review->status !== $to)
                            <form action="{{ route('admin.settings.ecommerce.reviews.update', $review) }}" method="POST">@csrf @method('PUT')
                                <input type="hidden" name="status" value="{{ $to }}">
                                <button class="px-3 py-1 text-xs text-white rounded-lg {{ $cls }}">{{ $label }}</button>
                            </form>
                        @endif
                    @endforeach
                    <form action="{{ route('admin.settings.ecommerce.reviews.update', $review) }}" method="POST" class="flex-1 min-w-[240px] flex gap-2">@csrf @method('PUT')
                        <input name="admin_reply" maxlength="1000" value="{{ $review->admin_reply }}" placeholder="Public reply from the store (optional)" class="{{ $input }} py-1 text-xs">
                        <button class="px-3 py-1 text-xs border border-gray-300 rounded-lg hover:bg-gray-50">Save reply</button>
                    </form>
                    <form action="{{ route('admin.settings.ecommerce.reviews.destroy', $review) }}" method="POST" onsubmit="return confirm('Delete this review?')">@csrf @method('DELETE')
                        <button class="px-3 py-1 text-xs text-red-600 hover:text-red-800"><i class="fas fa-trash"></i></button>
                    </form>
                </div>
            </div>
        @empty
            <p class="px-6 py-8 text-center text-sm text-gray-500">No reviews here.</p>
        @endforelse
    </div>
    @if ($reviews->hasPages())<div class="px-6 py-3 border-t border-gray-200">{{ $reviews->links() }}</div>@endif
</div>
@endsection
