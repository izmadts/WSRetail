@extends('layouts.admin')

@section('title', 'Online Order Desk')
@section('page-title', 'Online Order Desk')

@php
    $riskStyles = [
        'high' => ['bg-red-100 text-red-800', 'fa-exclamation-triangle', 'High risk'],
        'medium' => ['bg-amber-100 text-amber-800', 'fa-exclamation-circle', 'Check'],
        'trusted' => ['bg-green-100 text-green-800', 'fa-check-circle', 'Trusted'],
        'new' => ['bg-gray-100 text-gray-600', 'fa-user', 'New customer'],
    ];
    $statusLabels = \App\Models\OrderContactLog::OUTCOMES;
@endphp

@section('content')
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav class="flex flex-wrap gap-1 border-b border-gray-200 w-full">
            @foreach (['confirm' => ['fa-phone-alt', 'To confirm'], 'follow-up' => ['fa-clock', 'Follow-up'], 'reminders' => ['fa-redo', 'Repeat reminders']] as $key => [$icon, $label])
            <a href="{{ route('admin.sales.order-desk', ['tab' => $key]) }}"
               class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px {{ $tab === $key ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                <i class="fas {{ $icon }} mr-1"></i> {{ $label }}
                <span class="ml-1 px-1.5 py-0.5 rounded-full text-[11px] {{ $counts[$key] ? 'bg-purple-100 text-purple-700' : 'bg-gray-100 text-gray-500' }}">{{ $counts[$key] }}</span>
            </a>
            @endforeach
            @if (auth()->user()->role === 'admin')
            <a href="{{ route('admin.settings.ecommerce.orders') }}" class="ml-auto px-3 py-2.5 text-xs text-gray-500 hover:text-purple-600"><i class="fas fa-cog mr-1"></i> Settings</a>
            @endif
        </nav>
    </div>

    @if ($tab === 'reminders')
        @if ($reminderRows->isEmpty())
            <div class="bg-white rounded-xl shadow-card p-10 text-center text-sm text-gray-500">
                No reminders due. Set <strong>Course length (days)</strong> on products sold as a course, and customers will show up here a few days before they run out.
            </div>
        @else
            <div class="bg-white rounded-xl shadow-card divide-y divide-gray-100">
                @foreach ($reminderRows as $r)
                @php
                    $link = \App\Http\Controllers\Admin\OrderDeskController::reminderLink($r);
                @endphp
                <div class="p-4 flex flex-wrap items-center gap-3">
                    <div class="flex-1 min-w-[220px]">
                        <p class="font-medium text-gray-900">{{ $r->customer->name ?? 'Customer' }} <span class="text-gray-500 font-normal">· {{ $r->product->name ?? 'Product' }}</span></p>
                        <p class="text-xs text-gray-500">
                            Bought {{ $r->sale?->sale_date?->format('d-m-Y') }} (<a href="{{ route('admin.sales.show', $r->sale_id) }}" class="text-blue-600 hover:underline">{{ $r->sale->invoice_no ?? '#' . $r->sale_id }}</a>)
                            · due <span class="{{ $r->due_on->isPast() ? 'text-red-600 font-medium' : '' }}">{{ $r->due_on->isToday() ? 'today' : $r->due_on->diffForHumans() }}</span>
                            · {{ $r->sale?->contact_phone ?: $r->customer?->phone }}
                        </p>
                    </div>
                    @if ($link)
                    <a href="{{ $link }}" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-lg text-xs font-medium bg-[#25D366] text-white hover:brightness-95"><i class="fab fa-whatsapp mr-1"></i> WhatsApp</a>
                    @endif
                    <form method="POST" action="{{ route('admin.sales.order-desk.reminder', $r) }}">@csrf<input type="hidden" name="status" value="contacted"><button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-gray-900 text-white hover:bg-gray-800">Done</button></form>
                    <form method="POST" action="{{ route('admin.sales.order-desk.reminder', $r) }}">@csrf<input type="hidden" name="status" value="skipped"><button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-gray-200 text-gray-700 hover:bg-gray-300">Skip</button></form>
                </div>
                @endforeach
            </div>
            {{ $reminderRows->links() }}
        @endif
    @else
        @if ($orders->isEmpty())
            <div class="bg-white rounded-xl shadow-card p-10 text-center text-sm text-gray-500">
                {{ $tab === 'confirm' ? 'No new online orders waiting. 🎉' : 'Nothing to follow up.' }}
            </div>
        @else
            <div class="space-y-3">
                @foreach ($orders as $sale)
                @php
                    $risk = $riskBySale[$sale->id];
                    [$riskClass, $riskIcon, $riskLabel] = $riskStyles[$risk['level']];
                    $address = (array) ($sale->shipping_address ?? []);
                    $wa = \App\Support\Phone::whatsappLink($sale->contact_phone, \App\Support\OrderDeskSettings::confirmMessage($sale));
                @endphp
                <div class="bg-white rounded-xl shadow-card p-4 {{ $risk['level'] === 'high' ? 'border-l-4 border-red-500' : '' }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <a href="{{ route('admin.sales.show', $sale) }}" class="font-semibold text-gray-900 hover:text-purple-600">{{ $sale->invoice_no }}</a>
                            <span class="text-xs text-gray-500 ml-1">{{ $sale->created_at->diffForHumans() }}</span>
                            <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $riskClass }}"><i class="fas {{ $riskIcon }} mr-1"></i> {{ $riskLabel }}</span>
                            @foreach ($risk['flags'] as $flag)
                                <span class="ml-1 px-2 py-0.5 rounded-full text-[11px] bg-red-50 text-red-700">{{ $flag }}</span>
                            @endforeach
                            @if ($risk['delivered'])
                                <span class="ml-1 px-2 py-0.5 rounded-full text-[11px] bg-green-50 text-green-700">{{ $risk['delivered'] }} delivered</span>
                            @endif
                        </div>
                        <p class="text-lg font-bold text-gray-900">Rs. {{ number_format($sale->total_amount, 0) }}</p>
                    </div>

                    <div class="mt-2 grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="font-medium">{{ \App\Support\OrderDeskSettings::customerName($sale) ?: 'Customer' }}</p>
                            <p class="text-gray-600">
                                @if ($sale->contact_phone)<a href="tel:+{{ $sale->contact_phone }}" class="text-blue-600 hover:underline font-mono">+{{ $sale->contact_phone }}</a>@else<span class="text-red-600">No phone</span>@endif
                            </p>
                            <p class="text-gray-500 text-xs">{{ trim(implode(', ', array_filter([$address['address_1'] ?? null, $address['address_2'] ?? null, $address['city'] ?? null]))) ?: 'No address' }}</p>
                        </div>
                        <div class="text-gray-600 text-xs">
                            @foreach ($sale->items as $item)
                                <p>{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }} × {{ $item->product->name ?? 'Item' }}{{ $item->variant ? ' (' . $item->variant->label . ')' : '' }}</p>
                            @endforeach
                            @if ($sale->notes)<p class="mt-1 italic">“{{ $sale->notes }}”</p>@endif
                        </div>
                    </div>

                    @if ($tab === 'follow-up')
                    <p class="mt-2 text-xs text-gray-600">
                        <span class="font-medium">{{ $statusLabels[$sale->confirmation_status] ?? $sale->confirmation_status }}</span>
                        @if ($sale->confirmation_attempts) · {{ $sale->confirmation_attempts }} call{{ $sale->confirmation_attempts > 1 ? 's' : '' }} unanswered @endif
                        @if ($sale->follow_up_at) · follow up <span class="{{ $sale->follow_up_at->isPast() ? 'text-red-600 font-medium' : '' }}">{{ $sale->follow_up_at->diffForHumans() }}</span> @endif
                    </p>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-2" x-data="{ more: null }">
                        @if ($wa)
                        <a href="{{ $wa }}" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-lg text-xs font-medium bg-[#25D366] text-white hover:brightness-95"><i class="fab fa-whatsapp mr-1"></i> WhatsApp</a>
                        @endif
                        <form method="POST" action="{{ route('admin.sales.confirm', $sale) }}">@csrf<button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-green-600 text-white hover:bg-green-700"><i class="fas fa-check mr-1"></i> Confirm</button></form>
                        <form method="POST" action="{{ route('admin.sales.contact', $sale) }}">@csrf<input type="hidden" name="outcome" value="no_answer"><button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-amber-500 text-white hover:bg-amber-600"><i class="fas fa-phone-slash mr-1"></i> No answer</button></form>
                        <form method="POST" action="{{ route('admin.sales.contact', $sale) }}">@csrf<input type="hidden" name="outcome" value="whatsapp_sent"><button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-white border border-gray-300 text-gray-700 hover:bg-gray-50">WhatsApp sent</button></form>
                        <button type="button" @click="more = more === 'callback' ? null : 'callback'" class="px-3 py-1.5 rounded-lg text-xs font-medium bg-white border border-gray-300 text-gray-700 hover:bg-gray-50">Call back…</button>
                        <button type="button" @click="more = more === 'fake' ? null : 'fake'" class="px-3 py-1.5 rounded-lg text-xs font-medium bg-white border border-red-300 text-red-700 hover:bg-red-50">Fake…</button>
                        <form method="POST" action="{{ route('admin.sales.reject', $sale) }}" onsubmit="return confirm('Cancel {{ $sale->invoice_no }}? (customer cancelled / wrong order)');">@csrf<button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-white border border-gray-300 text-gray-500 hover:bg-gray-50">Cancel order</button></form>

                        <form x-show="more === 'callback'" x-cloak method="POST" action="{{ route('admin.sales.contact', $sale) }}" class="w-full flex flex-wrap gap-2 mt-1">
                            @csrf <input type="hidden" name="outcome" value="call_back">
                            <input type="datetime-local" name="follow_up_at" class="px-2 py-1.5 border border-gray-300 rounded-lg text-xs">
                            <input type="text" name="note" maxlength="500" placeholder="Note (e.g. call after 6pm)" class="flex-1 min-w-[160px] px-2 py-1.5 border border-gray-300 rounded-lg text-xs">
                            <button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-gray-900 text-white">Save</button>
                        </form>
                        <form x-show="more === 'fake'" x-cloak method="POST" action="{{ route('admin.sales.mark-fake', $sale) }}" class="w-full flex flex-wrap items-center gap-2 mt-1">
                            @csrf
                            <input type="text" name="note" maxlength="500" placeholder="Why? (e.g. number off, prank)" class="flex-1 min-w-[160px] px-2 py-1.5 border border-gray-300 rounded-lg text-xs">
                            <label class="text-xs text-gray-700 inline-flex items-center gap-1"><input type="checkbox" name="block_phone" value="1" checked class="rounded border-gray-300"> Block this number</label>
                            <button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-red-600 text-white">Mark fake</button>
                        </form>
                    </div>
                </div>
                @endforeach
            </div>
            {{ $orders->links() }}
        @endif
    @endif
</div>
@endsection
