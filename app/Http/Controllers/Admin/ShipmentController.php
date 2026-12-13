<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Models\Sale;
use App\Models\Shipment;
use App\Services\Couriers\CourierException;
use App\Services\Couriers\LeopardsClient;
use App\Services\Couriers\ShipmentTracker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Courier bookings: connecting the Leopards account (Settings > Ecommerce > Shipping,
 * admin-only) and booking / tracking / voiding a shipment from a sale.
 */
class ShipmentController extends Controller
{
    public function connectLeopards(Request $request)
    {
        $request->merge(['test_mode' => $request->boolean('test_mode')]);

        $validated = $request->validate([
            'api_key' => 'nullable|string|min:8|max:255',
            'api_password' => 'nullable|string|max:255',
            'test_mode' => 'boolean',
            'origin_city' => ['nullable', 'regex:/^(self|\d{1,10})$/'],
            'shipper_name' => 'nullable|string|max:100',
            'shipper_phone' => 'nullable|string|max:30',
            'shipper_email' => 'nullable|email|max:150',
            'shipper_address' => 'nullable|string|max:255',
            'default_weight_grams' => 'nullable|integer|min:1|max:50000',
        ], [
            'origin_city.regex' => 'Origin city must be "self" or a Leopards city ID (numbers only).',
        ]);

        $integration = Integration::firstOrCreate(['platform' => LeopardsClient::PLATFORM], ['status' => 'disconnected']);

        // A blank key/password on re-save keeps the stored one.
        $apiKey = trim($validated['api_key'] ?? '');
        if ($apiKey === '') {
            $apiKey = $integration->credentials['api_key'] ?? '';
        }
        if ($apiKey === '') {
            return back()->withErrors(['api_key' => 'The API key is required.'])->withInput($request->except('api_password'));
        }

        $password = $validated['api_password'] ?? '';
        if ($password === '') {
            $password = $integration->credentials['api_password'] ?? '';
        }
        if ($password === '') {
            return back()->withErrors(['api_password' => 'The API password is required.'])->withInput($request->except('api_password'));
        }

        $credentials = [
            'api_key' => $apiKey,
            'api_password' => $password,
            'test_mode' => $validated['test_mode'],
            'origin_city' => $validated['origin_city'] ?? 'self',
            'shipper_name' => $validated['shipper_name'] ?? '',
            'shipper_phone' => $validated['shipper_phone'] ?? '',
            'shipper_email' => $validated['shipper_email'] ?? '',
            'shipper_address' => $validated['shipper_address'] ?? '',
            'default_weight_grams' => (int) ($validated['default_weight_grams'] ?? 500),
        ];

        try {
            $count = count((new LeopardsClient($credentials))->cities(fresh: true));
        } catch (CourierException $e) {
            $integration->update(['status' => 'error', 'last_error_at' => now(), 'last_error' => $e->getMessage()]);

            return back()->with('error', 'Could not connect to Leopards: ' . $e->getMessage())->withInput($request->except('api_password'));
        }

        $integration->update([
            'status' => 'connected',
            'credentials' => $credentials,
            'connected_at' => $integration->connected_at ?? now(),
            'last_error' => null,
            'last_error_at' => null,
        ]);

        return back()->with('success', "Leopards connected" . ($credentials['test_mode'] ? ' (TEST mode)' : '') . " - {$count} cities loaded.");
    }

    public function disconnectLeopards()
    {
        Integration::where('platform', LeopardsClient::PLATFORM)->update([
            'status' => 'disconnected',
            'credentials' => null,
        ]);

        return back()->with('success', 'Leopards disconnected. Existing shipments keep their tracking numbers.');
    }

    public function store(Request $request, Sale $sale)
    {
        $client = LeopardsClient::connected();
        if (!$client) {
            return back()->with('error', 'Connect Leopards under Settings > Ecommerce > Shipping first.');
        }

        if (!in_array($sale->status, ['confirmed', 'partial', 'paid'], true)) {
            return back()->with('error', 'Confirm the order before booking a courier.');
        }

        $validated = $request->validate([
            'destination_city_id' => ['required', 'regex:/^\d{1,10}$/'],
            'weight_grams' => 'required|integer|min:1|max:50000',
            'pieces' => 'required|integer|min:1|max:99',
            'cod_amount' => 'required|numeric|min:0|max:' . max(0, (float) $sale->total_amount),
            'consignee_name' => 'required|string|max:100',
            'consignee_phone' => 'required|string|max:30',
            'consignee_phone_2' => 'nullable|string|max:30',
            'consignee_address' => 'required|string|max:500',
            'special_instructions' => 'nullable|string|max:250',
        ], [
            'destination_city_id.required' => 'Pick the destination city.',
        ]);

        $cityName = collect(rescue(fn () => $client->cities(), [], false))->firstWhere('id', $validated['destination_city_id'])['name'] ?? null;

        // Lock the sale row so two clicks can't book the same order twice.
        try {
            $shipment = DB::transaction(function () use ($sale, $client, $validated, $cityName) {
                Sale::whereKey($sale->id)->lockForUpdate()->first();

                if (Shipment::where('sale_id', $sale->id)->active()->exists()) {
                    throw new CourierException('This order already has an active shipment. Void it first to book again.');
                }

                $booked = $client->bookPacket($validated + [
                    'order_id' => $sale->invoice_no,
                    'consignee_email' => $sale->customer?->email ?? '',
                ]);

                return Shipment::create([
                    'sale_id' => $sale->id,
                    'courier' => Shipment::COURIER_LEOPARDS,
                    'tracking_number' => $booked['track_number'],
                    'slip_url' => $booked['slip_url'],
                    'status' => 'Booked',
                    'weight_grams' => $validated['weight_grams'],
                    'pieces' => $validated['pieces'],
                    'cod_amount' => $validated['cod_amount'],
                    'destination_city_id' => $validated['destination_city_id'],
                    'destination_city' => $cityName,
                    'booked_by' => Auth::id(),
                ]);
            });
        } catch (CourierException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return back()->with('success', 'Booked with Leopards' . ($client->isTestMode() ? ' (TEST mode)' : '') . ". Tracking: {$shipment->tracking_number}");
    }

    public function track(Shipment $shipment, ShipmentTracker $tracker)
    {
        if ($shipment->isVoided()) {
            return back()->with('error', 'This shipment was voided.');
        }

        $updated = $tracker->refresh(collect([$shipment]));

        return back()->with($updated ? 'success' : 'error', $updated
            ? 'Status updated: ' . $shipment->fresh()->status
            : 'No status from the courier yet - try again later.');
    }

    /**
     * Marks a booking as void in WSRetail only (e.g. cancelled in the
     * Leopards portal, or booked with wrong details) so the order can be
     * booked again. It does not cancel anything at Leopards.
     */
    public function void(Shipment $shipment)
    {
        if (!$shipment->isVoided()) {
            $shipment->update(['voided_at' => now()]);
        }

        return back()->with('success', "Shipment {$shipment->tracking_number} voided here. Cancel it in the Leopards portal too if it was not picked up.");
    }
}
