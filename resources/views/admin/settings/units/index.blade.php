@extends('layouts.admin')

@section('title', 'Settings - Units')
@section('page-title', 'Settings')

@section('content')
@include('admin.settings.partials.tabs')

<div class="bg-white rounded-xl shadow-card overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
        <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-balance-scale text-blue-600 mr-2"></i> Product Units</h4>
        <a href="{{ route('admin.settings.units.create') }}" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 transition-colors duration-200">
            <i class="fas fa-plus mr-1"></i> Add Unit
        </a>
    </div>
    <div class="p-6 overflow-x-auto">
        <p class="mb-4 text-sm text-gray-500">These are the units offered in the Unit dropdown when adding or editing a product. A unit that products use cannot be deleted; mark it inactive to hide it from new products.</p>
        <table class="w-full">
            <thead>
                <tr class="border-b border-gray-200">
                    <th class="text-left text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Label</th>
                    <th class="text-left text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Short Name</th>
                    <th class="text-center text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Products</th>
                    <th class="text-center text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Status</th>
                    <th class="text-center text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($units as $unit)
                <tr class="hover:bg-gray-50 transition-colors duration-150">
                    <td class="py-2 px-2 font-medium text-gray-900">{{ $unit->label }}</td>
                    <td class="py-2 px-2 text-sm text-gray-600 font-mono">{{ $unit->name }}</td>
                    <td class="py-2 px-2 text-center text-sm text-gray-600">{{ $unit->products_count }}</td>
                    <td class="py-2 px-2 text-center">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $unit->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                            {{ $unit->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </td>
                    <td class="py-2 px-2 text-center">
                        <a href="{{ route('admin.settings.units.edit', $unit) }}" class="p-1.5 text-yellow-600 hover:bg-yellow-50 rounded-lg transition-colors duration-200 inline-block">
                            <i class="fas fa-edit text-sm"></i>
                        </a>
                        <form action="{{ route('admin.settings.units.destroy', $unit) }}" method="POST" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" onclick="return confirm('Delete this unit?')" class="p-1.5 text-red-600 hover:bg-red-50 rounded-lg transition-colors duration-200">
                                <i class="fas fa-trash text-sm"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="py-8 text-center text-gray-400">No units yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
