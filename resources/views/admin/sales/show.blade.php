@extends('layouts.admin')

@section('title', 'Sale Details')
@section('page-title', 'Sale: ' . $sale->invoice_no)

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white rounded-xl shadow-card overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
                <div><span class="text-sm font-medium text-gray-700"><i class="fas fa-file-invoice text-gray-400 mr-2"></i> Sale Details</span></div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('admin.sales.receipt', $sale) }}" target="_blank" class="px-3 py-1.5 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700">Print Receipt</a>
                    @if($sale->status != 'paid' && $sale->status != 'cancelled')
                    <a href="{{ route('admin.sales.edit', $sale) }}" class="px-3 py-1.5 bg-yellow-600 text-white text-sm rounded-lg hover:bg-yellow-700">Edit</a>
                    @endif
                    <a href="{{ route('admin.sales.index') }}" class="px-3 py-1.5 bg-gray-200 text-gray-700 text-sm rounded-lg hover:bg-gray-300">Back</a>
                </div>
            </div>
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><p class="text-sm text-gray-500">Invoice No</p><p class="font-medium text-gray-900">{{ $sale->invoice_no }}</p></div>
                <div><p class="text-sm text-gray-500">Customer</p><p class="font-medium text-gray-900">{{ $sale->customer->name ?? 'N/A' }}</p></div>
                @if($sale->location)
                <div><p class="text-sm text-gray-500">Location</p><p class="font-medium text-gray-900">{{ $sale->location->name }} <span class="text-xs text-gray-500">({{ ucfirst($sale->location->pos_type) }})</span></p></div>
                @endif
                <div><p class="text-sm text-gray-500">Sale Date</p><p class="font-medium text-gray-900">{{ $sale->sale_date->format('d-m-Y') }}</p></div>
                <div><p class="text-sm text-gray-500">Payment Term</p><p class="font-medium text-gray-900">{{ ucfirst($sale->payment_term) }}</p></div>
                @if($sale->payment_term === 'credit' && $sale->due_date)
                <div><p class="text-sm text-gray-500">Requested Payoff Date</p><p class="font-medium text-gray-900">{{ $sale->due_date->format('d-m-Y') }} <span class="text-xs text-gray-500">({{ (int) $sale->sale_date->diffInDays($sale->due_date) }} days requested)</span></p></div>
                @endif
                <div><p class="text-sm text-gray-500">Status</p><span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $sale->status_color }}">{{ $sale->status_label }}</span></div>
                <div><p class="text-sm text-gray-500">Source</p><p class="font-medium text-gray-900">
                    @if($sale->source === 'customer_app')
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800"><i class="fas fa-globe mr-1"></i> Online Store / Customer App</span>
                    @else
                        {{ ucfirst($sale->source ?? 'web') }}
                    @endif
                </p></div>
                <div class="md:col-span-2"><p class="text-sm text-gray-500">Notes</p><p class="text-sm text-gray-900">{{ $sale->notes ?? '-' }}</p></div>
            </div>
        </div>
        
        <!-- Items -->
        <div class="bg-white rounded-xl shadow-card overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200"><h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-list text-gray-400 mr-2"></i> Items</h4></div>
            <div class="p-6 overflow-x-auto">
                <table class="w-full"><thead><tr class="border-b border-gray-200"><th class="text-left text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Product</th><th class="text-right text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Qty</th><th class="text-right text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Price</th><th class="text-right text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Disc</th><th class="text-right text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Tax</th><th class="text-right text-xs font-medium text-gray-500 uppercase tracking-wider py-2 px-2">Total</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($sale->items as $item)
                        <tr><td class="py-2 px-2 font-medium">{{ $item->product->name ?? 'N/A' }}{{ $item->variant ? ' (' . $item->variant->label . ')' : '' }}</td><td class="py-2 px-2 text-right">{{ number_format($item->quantity, 2) }}</td><td class="py-2 px-2 text-right">Rs. {{ number_format($item->unit_price, 2) }}</td><td class="py-2 px-2 text-right">Rs. {{ number_format($item->discount, 2) }}</td><td class="py-2 px-2 text-right">Rs. {{ number_format($item->tax, 2) }}</td><td class="py-2 px-2 text-right font-medium">Rs. {{ number_format($item->total_price, 2) }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-gray-50 font-medium"><tr><td colspan="5" class="text-right py-2 px-2">Sub Total:</td><td class="text-right py-2 px-2">Rs. {{ number_format($sale->sub_total, 2) }}</td></tr>
                    @if($sale->discount > 0)<tr><td colspan="5" class="text-right py-2 px-2">Discount{{ $sale->discountSourceLabel() ? ' (' . $sale->discountSourceLabel() . ')' : '' }}:</td><td class="text-right py-2 px-2 text-red-600">- Rs. {{ number_format($sale->discount, 2) }}</td></tr>@endif
                    @if($sale->tax > 0)<tr><td colspan="5" class="text-right py-2 px-2">Tax:</td><td class="text-right py-2 px-2">Rs. {{ number_format($sale->tax, 2) }}</td></tr>@endif
                    @if($sale->shipping_cost > 0)<tr><td colspan="5" class="text-right py-2 px-2">Shipping:</td><td class="text-right py-2 px-2">Rs. {{ number_format($sale->shipping_cost, 2) }}</td></tr>@endif
                    <tr class="text-lg"><td colspan="5" class="text-right py-2 px-2 font-bold">Grand Total:</td><td class="text-right py-2 px-2 font-bold text-blue-600">Rs. {{ number_format($sale->total_amount, 2) }}</td></tr></tfoot>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Right Column -->
    <div class="lg:col-span-1 space-y-6">
        <div class="bg-white rounded-xl shadow-card overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200"><h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-credit-card text-gray-400 mr-2"></i> Payment Summary</h4></div>
            <div class="p-6 space-y-3">
                <div class="flex justify-between"><span class="text-sm text-gray-500">Total Amount</span><span class="font-medium text-gray-900">Rs. {{ number_format($sale->total_amount, 2) }}</span></div>
                <div class="flex justify-between"><span class="text-sm text-gray-500">Paid Amount</span><span class="font-medium text-green-600">Rs. {{ number_format($sale->paid_amount, 2) }}</span></div>
                <div class="flex justify-between border-t border-gray-200 pt-3"><span class="text-sm font-medium text-gray-700">Due Amount</span><span class="font-bold {{ $sale->due_amount > 0 ? 'text-red-600' : 'text-green-600' }}">Rs. {{ number_format($sale->due_amount, 2) }}</span></div>
            </div>
        </div>
        
        @if($desk)
        @php($dRisk = $desk['risk'])
        <div class="bg-white rounded-xl shadow-card overflow-hidden" id="confirmation">
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-headset text-purple-600 mr-2"></i> Order Confirmation</h4>
                <a href="{{ route('admin.sales.order-desk') }}" class="text-xs text-purple-600 hover:underline">Order Desk</a>
            </div>
            <div class="p-6 space-y-3 text-sm">
                <div class="flex flex-wrap gap-1">
                    @php($lvl = ['high' => ['bg-red-100 text-red-800', 'High risk'], 'medium' => ['bg-amber-100 text-amber-800', 'Check'], 'trusted' => ['bg-green-100 text-green-800', 'Trusted'], 'new' => ['bg-gray-100 text-gray-600', 'New customer']][$dRisk['level']])
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $lvl[0] }}">{{ $lvl[1] }}</span>
                    @foreach($dRisk['flags'] as $flag)<span class="px-2 py-0.5 rounded-full text-[11px] bg-red-50 text-red-700">{{ $flag }}</span>@endforeach
                    @if($dRisk['delivered'])<span class="px-2 py-0.5 rounded-full text-[11px] bg-green-50 text-green-700">{{ $dRisk['delivered'] }} delivered</span>@endif
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-gray-500">Phone</span>
                    @if($sale->contact_phone)<a href="tel:+{{ $sale->contact_phone }}" class="font-mono text-blue-600 hover:underline">+{{ $sale->contact_phone }}</a>@else<span class="text-red-600">none</span>@endif
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-gray-500">Status</span>
                    <span class="font-medium">{{ \App\Models\OrderContactLog::OUTCOMES[$sale->confirmation_status] ?? ($sale->confirmation_status === 'new' || !$sale->confirmation_status ? 'Not contacted yet' : ucfirst($sale->confirmation_status)) }}</span>
                </div>
                @if($sale->follow_up_at && $sale->status === 'draft')
                <div class="flex items-center justify-between"><span class="text-gray-500">Follow up</span><span class="{{ $sale->follow_up_at->isPast() ? 'text-red-600 font-medium' : '' }}">{{ $sale->follow_up_at->format('d-m-Y H:i') }}</span></div>
                @endif
                @if($desk['whatsapp'])
                <a href="{{ $desk['whatsapp'] }}" target="_blank" rel="noopener" class="block text-center px-3 py-2 rounded-lg text-sm font-medium bg-[#25D366] text-white hover:brightness-95"><i class="fab fa-whatsapp mr-1"></i> WhatsApp confirmation message</a>
                @endif

                @if($sale->status === 'draft')
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.sales.contact', $sale) }}">@csrf<input type="hidden" name="outcome" value="no_answer"><button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-amber-500 text-white hover:bg-amber-600">No answer</button></form>
                    <form method="POST" action="{{ route('admin.sales.contact', $sale) }}">@csrf<input type="hidden" name="outcome" value="whatsapp_sent"><button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-white border border-gray-300 text-gray-700">WhatsApp sent</button></form>
                    <form method="POST" action="{{ route('admin.sales.contact', $sale) }}">@csrf<input type="hidden" name="outcome" value="call_back"><button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-white border border-gray-300 text-gray-700">Call back tomorrow</button></form>
                </div>
                <form method="POST" action="{{ route('admin.sales.mark-fake', $sale) }}" class="flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3" onsubmit="return confirm('Mark {{ $sale->invoice_no }} as fake and cancel it?');">
                    @csrf
                    <label class="text-xs text-gray-700 inline-flex items-center gap-1"><input type="checkbox" name="block_phone" value="1" checked class="rounded border-gray-300"> Block number</label>
                    <button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-red-600 text-white hover:bg-red-700">Mark fake</button>
                </form>
                @endif

                <form method="POST" action="{{ route('admin.sales.contact', $sale) }}" class="flex gap-2 border-t border-gray-100 pt-3">
                    @csrf <input type="hidden" name="outcome" value="note">
                    <input type="text" name="note" maxlength="500" required placeholder="Add a note…" class="flex-1 px-3 py-1.5 border border-gray-300 rounded-lg text-xs">
                    <button class="px-3 py-1.5 rounded-lg text-xs font-medium bg-gray-900 text-white">Add</button>
                </form>

                @if($sale->contactLogs->isNotEmpty())
                <div class="border-t border-gray-100 pt-3 space-y-2">
                    @foreach($sale->contactLogs as $log)
                    <div class="text-xs">
                        <span class="font-medium text-gray-800">{{ $log->label() }}</span>
                        <span class="text-gray-400">· {{ $log->created_at->format('d-m H:i') }}{{ $log->user ? ' · ' . $log->user->name : '' }}</span>
                        @if($log->note)<p class="text-gray-600">{{ $log->note }}</p>@endif
                    </div>
                    @endforeach
                </div>
                @endif
            </div>
        </div>
        @endif

        @php($activeShipment = $sale->shipments->firstWhere('voided_at', null))
        @if($activeShipment || $courier || $sale->shipments->isNotEmpty())
        <div class="bg-white rounded-xl shadow-card overflow-hidden" id="courier">
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-truck text-amber-600 mr-2"></i> Courier</h4>
                @if($courier && $courier['test_mode'])<span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-yellow-100 text-yellow-800">TEST MODE</span>@endif
            </div>
            <div class="p-6 space-y-3">
                @if($activeShipment)
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between"><span class="text-gray-500">Courier</span><span class="font-medium">{{ ucfirst($activeShipment->courier) }}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Tracking #</span><span class="font-mono font-medium">{{ $activeShipment->tracking_number }}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Status</span><span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $activeShipment->statusColor() }}">{{ $activeShipment->status ?? 'Booked' }}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">COD</span><span>Rs. {{ number_format($activeShipment->cod_amount, 0) }}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">To</span><span>{{ $activeShipment->destination_city ?? $activeShipment->destination_city_id }}</span></div>
                        @if($activeShipment->last_tracked_at)<p class="text-[11px] text-gray-400">Checked {{ $activeShipment->last_tracked_at->diffForHumans() }}</p>@endif
                    </div>
                    <div class="flex flex-wrap gap-2 pt-1">
                        @if($activeShipment->slip_url)
                        <a href="{{ $activeShipment->slip_url }}" target="_blank" rel="noopener noreferrer" class="px-3 py-1.5 bg-gray-900 text-white text-xs rounded-lg hover:bg-gray-800"><i class="fas fa-print mr-1"></i> Print slip</a>
                        @endif
                        <form method="POST" action="{{ route('admin.sales.shipments.track', $activeShipment) }}">@csrf<button class="px-3 py-1.5 bg-blue-600 text-white text-xs rounded-lg hover:bg-blue-700"><i class="fas fa-sync mr-1"></i> Refresh status</button></form>
                        <form method="POST" action="{{ route('admin.sales.shipments.void', $activeShipment) }}" onsubmit="return confirm('Void this booking in WSRetail so the order can be booked again? Cancel it in the Leopards portal too.');">@csrf<button class="px-3 py-1.5 bg-gray-200 text-gray-700 text-xs rounded-lg hover:bg-gray-300">Void</button></form>
                    </div>
                @elseif($courier && in_array($sale->status, ['confirmed', 'partial', 'paid']))
                    @if($errors->any())
                        <div class="rounded-lg bg-red-50 border border-red-200 text-red-700 px-3 py-2 text-xs"><ul class="list-disc list-inside">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    <form method="POST" action="{{ route('admin.sales.shipments.store', $sale) }}" class="space-y-3" onsubmit="this.querySelector('button[type=submit]').disabled = true;">
                        @csrf
                        <div>
                            <label class="block text-xs text-gray-500 mb-1">Destination city * @if($courier['city_text'] && !$courier['city_id'])<span class="text-amber-600">(customer typed "{{ $courier['city_text'] }}")</span>@endif</label>
                            <select name="destination_city_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                <option value="">Select city</option>
                                @foreach($courier['cities'] as $city)
                                <option value="{{ $city['id'] }}" @selected(old('destination_city_id', $courier['city_id']) == $city['id'])>{{ $city['name'] }}</option>
                                @endforeach
                            </select>
                            @if(empty($courier['cities']))<p class="text-xs text-red-600 mt-1">Could not load the Leopards city list - check the connection under Settings &gt; Ecommerce &gt; Shipping.</p>@endif
                        </div>
                        <div><label class="block text-xs text-gray-500 mb-1">Receiver name *</label><input type="text" name="consignee_name" required maxlength="100" value="{{ old('consignee_name', $courier['name']) }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                        <div class="grid grid-cols-2 gap-2">
                            <div><label class="block text-xs text-gray-500 mb-1">Phone *</label><input type="text" name="consignee_phone" required maxlength="30" value="{{ old('consignee_phone', $courier['phone']) }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                            <div><label class="block text-xs text-gray-500 mb-1">Phone 2</label><input type="text" name="consignee_phone_2" maxlength="30" value="{{ old('consignee_phone_2') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                        </div>
                        <div><label class="block text-xs text-gray-500 mb-1">Address *</label><textarea name="consignee_address" required maxlength="500" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">{{ old('consignee_address', $courier['address']) }}</textarea></div>
                        <div class="grid grid-cols-3 gap-2">
                            <div><label class="block text-xs text-gray-500 mb-1">COD (Rs.)</label><input type="number" name="cod_amount" min="0" max="{{ (float) $sale->total_amount }}" step="1" required value="{{ old('cod_amount', round($courier['cod'])) }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                            <div><label class="block text-xs text-gray-500 mb-1">Weight (g)</label><input type="number" name="weight_grams" min="1" max="50000" required value="{{ old('weight_grams', $courier['weight']) }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                            <div><label class="block text-xs text-gray-500 mb-1">Pieces</label><input type="number" name="pieces" min="1" max="99" required value="{{ old('pieces', 1) }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                        </div>
                        <div><label class="block text-xs text-gray-500 mb-1">Instructions for rider</label><input type="text" name="special_instructions" maxlength="250" value="{{ old('special_instructions', 'Call before delivery') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                        <p class="text-[11px] text-gray-500">COD = amount the rider collects. Set 0 for prepaid orders.</p>
                        <button type="submit" class="w-full px-4 py-2 bg-amber-600 text-white rounded-lg font-medium hover:bg-amber-700"><i class="fas fa-truck mr-1"></i> Book with Leopards</button>
                    </form>
                @elseif($courier)
                    <p class="text-sm text-gray-500">Confirm the order to book a courier.</p>
                @endif

                @foreach($sale->shipments->whereNotNull('voided_at') as $old)
                    <p class="text-[11px] text-gray-400 border-t border-gray-100 pt-2">Voided: {{ ucfirst($old->courier) }} {{ $old->tracking_number }} ({{ $old->voided_at->format('d-m-Y') }})</p>
                @endforeach
            </div>
        </div>
        @endif

        @if($sale->status === 'draft')
        <div class="bg-white rounded-xl shadow-card overflow-hidden border-2 border-purple-200">
            <div class="px-6 py-4 border-b border-gray-200"><h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-hourglass-half text-purple-600 mr-2"></i> Pending Confirmation</h4></div>
            <div class="p-6 space-y-3">
                <p class="text-sm text-gray-500">This order hasn't been confirmed yet - stock and accounting are only committed once confirmed.</p>
                <div class="flex gap-2">
                    <form action="{{ route('admin.sales.confirm', $sale) }}" method="POST" class="flex-1">
                        @csrf
                        <button type="submit" class="w-full px-4 py-2 bg-green-600 text-white rounded-lg font-medium hover:bg-green-700"><i class="fas fa-check mr-1"></i> Confirm</button>
                    </form>
                    <form action="{{ route('admin.sales.reject', $sale) }}" method="POST" class="flex-1" onsubmit="return confirm('Reject this order?');">
                        @csrf
                        <button type="submit" class="w-full px-4 py-2 bg-red-600 text-white rounded-lg font-medium hover:bg-red-700"><i class="fas fa-times mr-1"></i> Reject</button>
                    </form>
                </div>
            </div>
        </div>
        @endif

        @if($sale->due_amount > 0 && $sale->status != 'cancelled' && $sale->status != 'draft')
        <div class="bg-white rounded-xl shadow-card overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200"><h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-plus-circle text-green-600 mr-2"></i> Add Payment</h4></div>
            <div class="p-6" x-data="{ method: 'cash' }">
                <form action="{{ route('admin.sales.add-payment', $sale) }}" method="POST">
                    @csrf
                    <div class="space-y-3">
                        <div><label class="block text-sm font-medium text-gray-700 mb-1">Amount <span class="text-red-500">*</span></label><input type="number" step="0.01" name="amount" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" min="0.01" max="{{ $sale->due_amount }}" required><p class="text-xs text-gray-500 mt-1">Max: Rs. {{ number_format($sale->due_amount, 2) }}</p></div>
                        <div><label class="block text-sm font-medium text-gray-700 mb-1">Payment Date <span class="text-red-500">*</span></label><input type="date" name="payment_date" value="{{ date('Y-m-d') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" required></div>
                        <div><label class="block text-sm font-medium text-gray-700 mb-1">Payment Method <span class="text-red-500">*</span></label><select name="payment_method" x-model="method" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" required><option value="cash">Cash</option><option value="bank_transfer">Bank Transfer</option><option value="cheque">Cheque</option><option value="credit_card">Credit Card</option></select></div>
                        <div x-show="method !== 'cash'" x-cloak>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Bank Service Charge (Optional)
                                <x-help-tooltip>If the bank deducted a service charge for this transfer/cheque/card payment, enter it here - it'll be auto-recorded as a separate paid Expense (category "Bank Charges") dated the same day, so it shows up in the Expense list without any extra data entry.</x-help-tooltip>
                            </label>
                            <input type="number" step="0.01" name="bank_service_charge" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="0.00">
                        </div>
                        <div><label class="block text-sm font-medium text-gray-700 mb-1">Reference No</label><input type="text" name="reference_no" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Cheque no / Transaction ID"></div>
                        <button type="submit" class="w-full px-4 py-2 bg-green-600 text-white rounded-lg font-medium hover:bg-green-700 transition-colors duration-200"><i class="fas fa-check mr-1"></i> Record Payment</button>
                    </div>
                </form>
            </div>
        </div>
        @endif
        
        @if($sale->payments->count() > 0)
        <div class="bg-white rounded-xl shadow-card overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200"><h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-history text-gray-400 mr-2"></i> Payment History</h4></div>
            <div class="p-6 space-y-3">
                @foreach($sale->payments as $payment)
                <div class="border-b border-gray-100 pb-3 last:border-0 last:pb-0">
                    <div class="flex justify-between"><div><p class="font-medium text-gray-900">Rs. {{ number_format($payment->amount, 2) }}</p><p class="text-xs text-gray-500">{{ $payment->payment_date->format('d-m-Y') }}</p></div><div class="text-right"><span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">{{ ucfirst(str_replace('_', ' ', $payment->payment_method)) }}</span>@if($payment->reference_no)<p class="text-xs text-gray-500 mt-1">{{ $payment->reference_no }}</p>@endif</div></div>
                </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
