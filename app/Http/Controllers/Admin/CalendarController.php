<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Calendar\GetCalendarEventsAction;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\FonnteApiService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CalendarController extends Controller
{
    /**
     * Display the check-in/check-out calendar page.
     */
    public function index()
    {
        return Inertia::render('Admin/Calendar/Index');
    }

    /**
     * Return check-in/check-out events for a cluster within a date range (used by FullCalendar).
     */
    public function events(Request $request)
    {
        $validated = $request->validate([
            'cluster_id' => 'required|integer|exists:clusters,id',
            'start' => 'required|date',
            'end' => 'required|date',
        ]);

        $events = app(GetCalendarEventsAction::class)->execute(
            (int) $validated['cluster_id'],
            $validated['start'],
            $validated['end'],
            Auth::user()
        );

        if ($events === null) {
            return response()->json([], 403);
        }

        return response()->json($events);
    }

    public function sendReminder(Request $request, FonnteApiService $fonnteService)
    {
        $validated = $request->validate(['transaction_id' => 'required|integer|exists:transactions,id']);
        $user = Auth::user();
        $transaction = Transaction::with(['room.boardingHouse', 'user.tenant'])->findOrFail($validated['transaction_id']);
        $boardingHouse = $transaction->room?->boardingHouse;
        abort_unless($boardingHouse, 404);
        abort_if($user->hasRole('Pemilik') && (int) $boardingHouse->owner_id !== (int) $user->id, 403);
        abort_if($user->hasRole('Pengelola') && (int) $boardingHouse->pengelola_id !== (int) $user->id, 403);

        $phone = preg_replace('/[\\s()+-]/', '', $transaction->user?->tenant?->phone ?? '');
        $phone = preg_replace('/^0/', '62', $phone);
        if (str_starts_with($phone, '8')) $phone = '62' . $phone;
        abort_unless(preg_match('/^628[0-9]{8,11}$/', $phone), 422, 'Nomor WhatsApp penghuni tidak valid.');

        $result = DB::transaction(function () use ($transaction, $phone, $boardingHouse, $fonnteService) {
            $bill = Transaction::query()->lockForUpdate()->find($transaction->id);
            if (! $bill || ! in_array($bill->status, [Transaction::STATUS_PENDING, Transaction::STATUS_INCOMPLETE], true)) {
                abort(422, 'Tagihan ini tidak lagi menunggu pembayaran.');
            }
            $remaining = max(0, (int) $bill->total_price - (int) $bill->paymentSuccess()->sum('amount'));
            if ($remaining <= 0) {
                abort(422, 'Tidak ada tagihan tertunda untuk penghuni ini.');
            }
            $today = Carbon::today();
            if ($bill->last_reminder_sent_at?->gte($today)) {
                abort(429, 'Reminder untuk tagihan ini sudah dikirim hari ini.');
            }

            $message = "Halo *{$transaction->user->name}*,\n\nIni adalah pengingat pembayaran dari *{$boardingHouse->name}*.\n" .
                "Sisa tagihan kamar *{$transaction->room->name}* sebesar *Rp " . number_format($remaining, 0, ',', '.') . "*.\n" .
                "Jatuh tempo: *" . Carbon::parse($transaction->jatuh_tempo)->format('d M Y') . "*.\n\nMohon segera melakukan pembayaran. Terima kasih.";
            $response = $fonnteService->sendMessage($phone, $message);
            if (($response['success'] ?? false) !== true) {
                throw new \RuntimeException($response['message'] ?? 'API menolak pengiriman pesan.');
            }
            $bill->last_reminder_sent_at = now();
            $bill->save();

            return ['success' => true];
        });

        return response()->json($result);
    }

    /**
     * Kirim manual laporan penghuni yang masa sewanya habis 7 hari ke depan ke WA admin.
     */
    public function sendExpiringReport()
    {
        $exitCode = Artisan::call('rental:send-expiring-report', ['--days' => 7]);
        $output = trim(Artisan::output());

        if ($exitCode !== 0) {
            return response()->json(['message' => $output ?: 'Laporan gagal dikirim.'], 500);
        }

        return response()->json(['success' => true, 'message' => $output]);
    }
}
