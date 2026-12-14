{{-- $c: Coupon or null (new) --}}
<div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
    <label class="block"><span class="text-xs text-gray-600">Code</span>
        <input name="code" required maxlength="50" pattern="[A-Za-z0-9_\-]+" value="{{ $c?->code ?? old('code') }}" placeholder="HERB10" class="{{ $input }} uppercase font-mono"></label>
    <label class="block"><span class="text-xs text-gray-600">Type</span>
        <select name="type" class="{{ $input }}">@foreach (\App\Models\Coupon::TYPES as $k => $label)<option value="{{ $k }}" @selected(($c?->type ?? old('type', 'percent')) === $k)>{{ $label }}</option>@endforeach</select></label>
    <label class="block"><span class="text-xs text-gray-600">Value</span>
        <input type="number" name="value" required min="0" step="0.01" value="{{ $c ? (float) $c->value : old('value') }}" class="{{ $input }}"></label>
    <label class="block"><span class="text-xs text-gray-600">Description (internal)</span>
        <input name="description" maxlength="255" value="{{ $c?->description ?? old('description') }}" placeholder="e.g. Instagram influencer" class="{{ $input }}"></label>
    <label class="block"><span class="text-xs text-gray-600">Minimum order</span>
        <input type="number" name="min_subtotal" min="0" step="1" value="{{ $c?->min_subtotal !== null ? (float) $c?->min_subtotal : old('min_subtotal') }}" placeholder="None" class="{{ $input }}"></label>
    <label class="block"><span class="text-xs text-gray-600">Maximum discount</span>
        <input type="number" name="max_discount" min="0" step="1" value="{{ $c?->max_discount !== null ? (float) $c?->max_discount : old('max_discount') }}" placeholder="No cap" class="{{ $input }}"></label>
    <label class="block"><span class="text-xs text-gray-600">Total uses allowed</span>
        <input type="number" name="usage_limit" min="1" step="1" value="{{ $c?->usage_limit ?? old('usage_limit') }}" placeholder="Unlimited" class="{{ $input }}"></label>
    <div class="grid grid-cols-2 gap-2">
        <label class="block"><span class="text-xs text-gray-600">Starts</span>
            <input type="date" name="starts_on" value="{{ $c?->starts_on?->format('Y-m-d') ?? old('starts_on') }}" class="{{ $input }} px-2"></label>
        <label class="block"><span class="text-xs text-gray-600">Ends</span>
            <input type="date" name="ends_on" value="{{ $c?->ends_on?->format('Y-m-d') ?? old('ends_on') }}" class="{{ $input }} px-2"></label>
    </div>
    <div class="col-span-2 md:col-span-4 flex flex-wrap gap-x-6 gap-y-1">
        <label class="flex items-center gap-2"><input type="checkbox" name="free_shipping" value="1" class="rounded" @checked($c?->free_shipping)> Free delivery too</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="once_per_customer" value="1" class="rounded" @checked($c?->once_per_customer)> Once per phone number</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="rounded" @checked($c ? $c->is_active : true)> Active</label>
    </div>
</div>
