<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedPhone;
use App\Models\OrderContactLog;
use App\Models\ReorderReminder;
use App\Models\Sale;
use App\Services\OrderRiskService;
use App\Services\ReorderReminderService;
use App\Support\OrderDeskSettings;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Sales > Online Order Desk: where customer service confirms online-store
 * (COD) orders by call/WhatsApp, follows up the ones that didn't answer,
 * marks fakes, and works the repeat-order reminder list.
 */
class OrderDeskController extends Controller
{
    public const FOLLOW_UP_STATUSES = ['no_answer', 'call_back', 'whatsapp_sent'];

    public function index(Request $request, OrderRiskService $risk, ReorderReminderService $reminders)
    {
        $tab = in_array($request->query('tab'), ['confirm', 'follow-up', 'reminders'], true) ? $request->query('tab') : 'confirm';

        // Keep the reminder list fresh without a cron, at most every 10 minutes.
        if (Cache::add('order-desk.reminder-sync', true, now()->addMinutes(10))) {
            $reminders->sync();
        }

        $counts = [
            'confirm' => $this->toConfirm()->count(),
            'follow-up' => $this->toFollowUp()->count(),
            'reminders' => $this->dueReminders()->count(),
        ];

        $orders = collect();
        $riskBySale = [];
        $reminderRows = collect();

        if ($tab === 'reminders') {
            $reminderRows = $this->dueReminders()->with('customer', 'product', 'sale')->orderBy('due_on')->paginate(50)->withQueryString();
        } else {
            $query = $tab === 'confirm'
                ? $this->toConfirm()->oldest()
                : $this->toFollowUp()->orderByRaw('follow_up_at IS NULL')->orderBy('follow_up_at');
            $orders = $query->with('customer', 'items.product', 'items.variant')->paginate(50)->withQueryString();
            $riskBySale = $risk->forSales($orders->getCollection());
        }

        return view('admin.sales.order-desk', compact('tab', 'counts', 'orders', 'riskBySale', 'reminderRows'));
    }

    public function contact(Request $request, Sale $sale)
    {
        $validated = $request->validate([
            'outcome' => 'required|in:no_answer,call_back,whatsapp_sent,note',
            'note' => 'nullable|string|max:500',
            'follow_up_at' => 'nullable|date|after:now',
        ]);

        if ($validated['outcome'] === 'note') {
            if (blank($validated['note'] ?? null)) {
                return back()->with('error', 'Write a note first.');
            }
            OrderContactLog::record($sale, 'note', $validated['note']);

            return back()->with('success', 'Note added.');
        }

        if ($sale->source !== 'customer_app' || $sale->status !== 'draft') {
            return back()->with('error', 'Only online orders awaiting confirmation can be updated here.');
        }

        $followUp = isset($validated['follow_up_at'])
            ? \Carbon\Carbon::parse($validated['follow_up_at'])
            : match ($validated['outcome']) {
                'no_answer' => now()->addHours(2),
                'whatsapp_sent' => now()->addHours(4),
                default => now()->addDay(),
            };

        $sale->forceFill([
            'confirmation_status' => $validated['outcome'],
            'confirmation_attempts' => min(255, $sale->confirmation_attempts + ($validated['outcome'] === 'no_answer' ? 1 : 0)),
            'follow_up_at' => $followUp,
        ])->saveQuietly();

        OrderContactLog::record($sale, $validated['outcome'], $validated['note'] ?? null);

        return back()->with('success', $sale->invoice_no . ': ' . OrderContactLog::OUTCOMES[$validated['outcome']] . ' - follow up ' . $followUp->diffForHumans() . '.');
    }

    public function markFake(Request $request, Sale $sale)
    {
        $validated = $request->validate([
            'note' => 'nullable|string|max:500',
            'block_phone' => 'nullable|boolean',
        ]);

        if ($sale->status !== 'draft') {
            return back()->with('error', 'Only an unconfirmed order can be marked fake.');
        }

        $sale->forceFill(['status' => 'cancelled', 'confirmation_status' => 'fake', 'follow_up_at' => null])->save();
        OrderContactLog::record($sale, 'fake', $validated['note'] ?? null);

        $message = "{$sale->invoice_no} marked fake and cancelled.";
        if ($request->boolean('block_phone') && $sale->contact_phone) {
            BlockedPhone::firstOrCreate(['phone' => $sale->contact_phone], [
                'reason' => 'Fake order ' . $sale->invoice_no,
                'created_by' => Auth::id(),
            ]);
            $message .= " {$sale->contact_phone} blocked.";
        }

        return back()->with('success', $message);
    }

    public function reminder(Request $request, ReorderReminder $reminder)
    {
        $validated = $request->validate(['status' => 'required|in:contacted,skipped']);

        $reminder->update([
            'status' => $validated['status'],
            'handled_by' => Auth::id(),
            'handled_at' => now(),
        ]);

        return back()->with('success', 'Reminder marked ' . $validated['status'] . '.');
    }

    /** WhatsApp link for a reminder row (used by the view). */
    public static function reminderLink(ReorderReminder $reminder): ?string
    {
        $phone = $reminder->sale?->contact_phone ?: $reminder->customer?->phone;
        $name = ($reminder->sale?->shipping_address['name'] ?? null) ?: ($reminder->customer->name ?? '');

        return Phone::whatsappLink($phone, OrderDeskSettings::reorderMessage($name, $reminder->product->name ?? ''));
    }

    private function toConfirm()
    {
        return Sale::awaitingConfirmation()->where(fn ($q) => $q->whereNull('confirmation_status')->orWhere('confirmation_status', 'new'));
    }

    private function toFollowUp()
    {
        return Sale::awaitingConfirmation()->whereIn('confirmation_status', self::FOLLOW_UP_STATUSES);
    }

    private function dueReminders()
    {
        return ReorderReminder::where('status', 'pending')->where('due_on', '<=', now()->addDays(3)->toDateString());
    }
}
