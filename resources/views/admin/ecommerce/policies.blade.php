@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Policies')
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

<form action="{{ route('admin.settings.ecommerce.policies.update') }}" method="POST" class="space-y-6 max-w-3xl">
    @csrf

    <div class="rounded-xl bg-blue-50 border border-blue-200 text-blue-900 px-4 py-3 text-sm">
        <p>Each policy with text gets its own page on the storefront and a link in the footer. Leave a policy blank to hide it. Google Merchant Center and Meta ads ask for these pages, so they stay open even in coming soon mode.</p>
        <p class="mt-2">Formatting: start a line with <code>## </code> for a heading and <code>- </code> for a list item. Leave an empty line between paragraphs.</p>
    </div>

    @foreach ($policies as $slug => $policy)
        <div class="bg-white rounded-xl shadow-card overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between gap-4">
                <div>
                    <h4 class="text-lg font-semibold text-gray-900">{{ $policy['default_title'] }}</h4>
                    <p class="mt-1 text-sm text-gray-500">
                        Page: <code>/{{ $slug }}</code>
                        @if ($policy['content'] !== '' && $policy['updated_at'])
                            &middot; last changed {{ $policy['updated_at'] }}
                        @endif
                    </p>
                </div>
                @if ($policy['content'] !== '')
                    <span class="inline-block px-2 py-0.5 rounded text-xs font-semibold bg-green-100 text-green-700">Shown</span>
                @else
                    <span class="inline-block px-2 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-500">Hidden</span>
                @endif
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Page title <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input type="text" name="policies[{{ $slug }}][title]" value="{{ old("policies.$slug.title", $policy['title']) }}" maxlength="100" placeholder="{{ $policy['default_title'] }}" class="{{ $input }}">
                    @error("policies.$slug.title")<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Text</label>
                    <textarea name="policies[{{ $slug }}][content]" rows="12" maxlength="{{ \App\Support\StorePolicies::MAX_LENGTH }}" class="{{ $input }} font-mono text-sm">{{ old("policies.$slug.content", $policy['content']) }}</textarea>
                    @error("policies.$slug.content")<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    @endforeach

    <div class="flex justify-end">
        <button type="submit" class="px-6 py-2.5 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium">
            <i class="fas fa-save mr-1"></i> Save Policies
        </button>
    </div>
</form>
@endsection
