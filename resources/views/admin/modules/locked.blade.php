@extends('layouts.admin')

@section('title', \App\Support\Modules::label($module))
@section('page-title', \App\Support\Modules::label($module))

@section('content')
@if (request()->routeIs('admin.settings.ecommerce.*'))
    @include('admin.settings.partials.tabs')
    @include('admin.ecommerce.partials.tabs')
@endif

<div class="bg-white rounded-xl shadow-card p-8 max-w-2xl text-center mx-auto">
    <div class="w-14 h-14 rounded-full bg-purple-50 text-purple-600 flex items-center justify-center mx-auto mb-4">
        <i class="fas fa-lock text-xl"></i>
    </div>
    <h2 class="text-lg font-semibold text-gray-900 mb-1">{{ \App\Support\Modules::label($module) }}</h2>
    <p class="text-sm text-gray-600 mb-4">{{ \App\Support\Modules::CATALOG[$module]['description'] ?? '' }}</p>
    <p class="text-sm text-gray-500">
        This module is not included in your WSRetail license{{ ($plan = \App\Models\License::current()->plan) ? ' (' . $plan . ' plan)' : '' }}.
        Contact your WSRetail provider to add it - it switches on here automatically once your license is upgraded.
    </p>
    @if (auth()->user()?->isAdmin())
        <a href="{{ route('admin.license.index') }}" class="inline-block mt-5 px-4 py-2 bg-gray-900 text-white rounded-lg text-sm font-medium hover:bg-gray-800">
            <i class="fas fa-key mr-1"></i> View license
        </a>
    @endif
</div>
@endsection
