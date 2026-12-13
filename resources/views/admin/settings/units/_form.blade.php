@csrf
@if(isset($unit))
@method('PUT')
@endif
<div class="space-y-4">
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Label <span class="text-red-500">*</span></label>
        <input type="text" name="label" value="{{ old('label', $unit->label ?? '') }}" required maxlength="100" placeholder="e.g. Dozen (dz)"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
        <p class="mt-1 text-xs text-gray-500">What staff see in the product form's Unit dropdown.</p>
        @error('label')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Short Name <span class="text-red-500">*</span></label>
        <input type="text" name="name" value="{{ old('name', $unit->name ?? '') }}" required maxlength="50" placeholder="e.g. dozen"
            class="w-full sm:w-1/2 px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
        <p class="mt-1 text-xs text-gray-500">
            Saved on each product and shown on invoices, the API and the storefront.
            @if(isset($unit) && $unit->products_count > 0)
                <span class="text-amber-700">Changing it also updates the {{ $unit->products_count }} product(s) using this unit.</span>
            @endif
        </p>
        @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>

    <label class="flex items-center">
        <input type="checkbox" name="is_active" value="1" {{ old('is_active', $unit->is_active ?? true) ? 'checked' : '' }}
            class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded">
        <span class="ml-2 text-sm text-gray-700">Active (offered for new products)</span>
    </label>

    <div class="flex gap-3">
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg font-medium hover:bg-blue-700 transition-colors duration-200">
            <i class="fas fa-save mr-1"></i> Save
        </button>
        <a href="{{ route('admin.settings.units.index') }}" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg font-medium hover:bg-gray-300 transition-colors duration-200">
            Cancel
        </a>
    </div>
</div>
