@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Orders')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')

@if (session('success'))
    <div class="rounded-xl bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm mb-6 max-w-3xl">{{ session('success') }}</div>
@endif
@if ($errors->any())
    <div class="rounded-xl bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm mb-6 max-w-3xl">
        <ul class="list-disc list-inside space-y-0.5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form action="{{ route('admin.settings.ecommerce.orders.update') }}" method="POST" class="space-y-6 max-w-3xl">
    @csrf

    {{-- Confirmation --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-phone-alt text-purple-600 mr-2"></i> Order Confirmation</h4>
            <p class="mt-1 text-sm text-gray-500">Online orders wait on <a href="{{ route('admin.sales.order-desk') }}" class="text-purple-600 hover:underline">Sales &gt; Online Order Desk</a> until someone confirms them by call or WhatsApp.</p>
        </div>
        <div class="p-6">
            <label class="block text-sm font-medium text-gray-700 mb-1">WhatsApp confirmation message</label>
            <textarea name="orders_confirm_message" rows="4" maxlength="1000" required
                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">{{ old('orders_confirm_message', $settings['orders_confirm_message']) }}</textarea>
            <p class="mt-1 text-xs text-gray-500">Placeholders: <code>{name}</code> <code>{invoice}</code> <code>{total}</code> <code>{items}</code> <code>{store}</code>. Write it in Urdu or Roman Urdu if your customers prefer.</p>
        </div>
    </div>

    {{-- Fake orders --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-user-shield text-purple-600 mr-2"></i> Fake Order Protection</h4>
            <p class="mt-1 text-sm text-gray-500">Every online order shows its phone's history (fake, returned, delivered). These rules decide what happens at checkout.</p>
        </div>
        <div class="p-6 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Max orders per phone in 24 hours</label>
                    <input type="number" name="orders_max_per_phone_per_day" min="0" max="100" required value="{{ old('orders_max_per_phone_per_day', $settings['orders_max_per_phone_per_day']) }}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <p class="mt-1 text-xs text-gray-500">0 = no limit.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">When the limit is reached</label>
                    <select name="orders_limit_action" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        @foreach (\App\Support\OrderDeskSettings::ACTIONS as $value => $label)
                        <option value="{{ $value }}" @selected(old('orders_limit_action', $settings['orders_limit_action']) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Orders from a blocked number</label>
                    <select name="orders_blocked_action" class="w-full sm:w-1/2 px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        @foreach (\App\Support\OrderDeskSettings::ACTIONS as $value => $label)
                        <option value="{{ $value }}" @selected(old('orders_blocked_action', $settings['orders_blocked_action']) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Refused orders see: "We could not place this order online. Please contact the store to order."</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Reorder reminders --}}
    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-redo text-purple-600 mr-2"></i> Repeat Order Reminders</h4>
            <p class="mt-1 text-sm text-gray-500">For products with a <strong>Course length (days)</strong> set on the product form. When a customer's course is about to finish they appear on the Order Desk's Reminders tab.</p>
        </div>
        <div class="p-6 space-y-4">
            <input type="hidden" name="orders_reorder_enabled" value="0">
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="orders_reorder_enabled" value="1" {{ old('orders_reorder_enabled', $settings['orders_reorder_enabled']) === '1' ? 'checked' : '' }}
                    class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                <span class="text-sm font-medium text-gray-700">Create repeat order reminders</span>
            </label>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Remind this many days before the course ends</label>
                <input type="number" name="orders_reorder_lead_days" min="0" max="60" required value="{{ old('orders_reorder_lead_days', $settings['orders_reorder_lead_days']) }}"
                    class="w-full sm:w-1/3 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">WhatsApp reminder message</label>
                <textarea name="orders_reorder_message" rows="3" maxlength="1000" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">{{ old('orders_reorder_message', $settings['orders_reorder_message']) }}</textarea>
                <p class="mt-1 text-xs text-gray-500">Placeholders: <code>{name}</code> <code>{product}</code> <code>{store}</code>.</p>
            </div>
        </div>
    </div>

    <div class="flex gap-3">
        <button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-lg font-medium hover:bg-purple-700 transition-colors duration-200">
            <i class="fas fa-save mr-1"></i> Save Order Settings
        </button>
    </div>
</form>

{{-- Blocked numbers --}}
<div class="bg-white rounded-xl shadow-card overflow-hidden mt-6 max-w-3xl" id="blocked">
    <div class="px-6 py-4 border-b border-gray-200">
        <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-ban text-purple-600 mr-2"></i> Blocked Numbers</h4>
        <p class="mt-1 text-sm text-gray-500">Numbers are also blocked from an order with "Mark fake + block". Any format works (0300-1234567, +92 300 1234567).</p>
    </div>
    <div class="p-6 space-y-4">
        <form method="POST" action="{{ route('admin.settings.ecommerce.orders.block') }}" class="flex flex-wrap gap-2">
            @csrf
            <input type="text" name="phone" required maxlength="30" placeholder="Phone number" value="{{ old('phone') }}" class="flex-1 min-w-[160px] px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <input type="text" name="reason" maxlength="255" placeholder="Reason (optional)" class="flex-[2] min-w-[200px] px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <button class="px-4 py-2 bg-gray-900 text-white rounded-lg text-sm font-medium hover:bg-gray-800"><i class="fas fa-ban mr-1"></i> Block</button>
        </form>

        @if ($blocked->isEmpty())
            <p class="text-sm text-gray-500">No blocked numbers.</p>
        @else
        <div class="divide-y divide-gray-100">
            @foreach ($blocked as $row)
            <div class="flex items-center justify-between gap-3 py-2 text-sm">
                <div>
                    <span class="font-mono font-medium">{{ $row->phone }}</span>
                    @if ($row->reason)<span class="text-gray-500"> - {{ $row->reason }}</span>@endif
                    <p class="text-xs text-gray-400">{{ $row->created_at->format('d-m-Y') }}{{ $row->createdBy ? ' by ' . $row->createdBy->name : '' }}</p>
                </div>
                <form method="POST" action="{{ route('admin.settings.ecommerce.orders.unblock', $row) }}" onsubmit="return confirm('Unblock {{ $row->phone }}?')">
                    @csrf @method('DELETE')
                    <button class="text-xs text-red-600 hover:text-red-800 font-medium">Unblock</button>
                </form>
            </div>
            @endforeach
        </div>
        {{ $blocked->links() }}
        @endif
    </div>
</div>
@endsection
