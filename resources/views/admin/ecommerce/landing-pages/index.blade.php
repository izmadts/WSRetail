@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Landing Pages')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')
@include('admin.ecommerce.partials.flash')

<div class="bg-white rounded-xl shadow-card overflow-hidden max-w-6xl">
    <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-bullseye text-purple-600 mr-2"></i> Ad Landing Pages</h4>
            <p class="mt-1 text-sm text-gray-500">One focused page per ad campaign: headline, offer, one product and an Order now button. Hidden from search engines.</p>
        </div>
        <a href="{{ route('admin.settings.ecommerce.landing-pages.create') }}" class="px-4 py-2 bg-purple-600 text-white rounded-lg text-sm font-medium hover:bg-purple-700"><i class="fas fa-plus mr-1"></i> New page</a>
    </div>
    @unless ($storeUrl)
        <p class="px-6 py-3 text-sm bg-yellow-50 text-yellow-800 border-b border-yellow-100">Set the Storefront URL on the <a href="{{ route('admin.settings.ecommerce.store') }}" class="underline">Store</a> tab to see each page's full link here.</p>
    @endunless
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-gray-600 text-xs uppercase">
            <tr><th class="px-4 py-2 text-left">Page</th><th class="px-4 py-2 text-left">Product</th><th class="px-4 py-2 text-left">Link for ads</th><th class="px-4 py-2 text-left">Status</th><th class="px-4 py-2"></th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($pages as $page)
                @php($link = ($storeUrl ?: '') . '/lp/' . $page->slug)
                <tr>
                    <td class="px-4 py-2"><span class="font-medium text-gray-900">{{ $page->title }}</span><span class="block text-xs text-gray-500">{{ $page->headline }}</span></td>
                    <td class="px-4 py-2">{{ $page->product?->name ?? '—' }}</td>
                    <td class="px-4 py-2 font-mono text-xs">@if($storeUrl)<a href="{{ $link }}" target="_blank" rel="noopener" class="text-purple-600 hover:underline">{{ $link }}</a>@else{{ $link }}@endif</td>
                    <td class="px-4 py-2">@if($page->is_active)<span class="px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-xs">Live</span>@else<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 text-xs">Off</span>@endif</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">
                        <a href="{{ route('admin.settings.ecommerce.landing-pages.edit', $page) }}" class="text-purple-600 hover:underline text-xs">Edit</a>
                        <form action="{{ route('admin.settings.ecommerce.landing-pages.destroy', $page) }}" method="POST" class="inline" onsubmit="return confirm('Delete this page? Ads pointing at it will show Not found.')">@csrf @method('DELETE')
                            <button class="ml-2 text-red-600 hover:text-red-800 text-xs"><i class="fas fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">No landing pages yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
