<?php

namespace App\Actions\Calendar;

use App\Models\BoardingHouse;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserRooms;

class GetCalendarEventsAction
{
    /**
     * Get check-in/check-out calendar events for a cluster within a date range.
     *
     * @return array|null Null when the cluster is outside the user's scope.
     */
    public function execute(int $clusterId, string $start, string $end, User $user): ?array
    {
        $isPemilik = $user->hasRole('Pemilik');
        $isPengelola = $user->hasRole('Pengelola');

        $boardingHouseQuery = BoardingHouse::query()->where('cluster_id', $clusterId);

        if ($isPemilik) {
            $boardingHouseQuery->where('owner_id', $user->id);
        } elseif ($isPengelola) {
            $boardingHouseQuery->where('pengelola_id', $user->id);
        }

        $boardingHouseIds = $boardingHouseQuery->pluck('id');

        if ($boardingHouseIds->isEmpty()) {
            return null;
        }

        $events = [];

        // Check-in aktual
        $checkins = UserRooms::whereNotNull('start_date')
            ->whereDate('start_date', '>=', $start)->whereDate('start_date', '<', $end)
            ->whereHas('room', function ($q) use ($boardingHouseIds) {
                $q->whereIn('boarding_house_id', $boardingHouseIds);
            })
            ->with(['user', 'room.boardingHouse'])
            ->get();

        foreach ($checkins as $userRoom) {
            $events[] = [
                'id' => 'checkin-' . $userRoom->id,
                'title' => 'Check-in: ' . ($userRoom->user->name ?? 'N/A'),
                'start' => \Carbon\Carbon::parse($userRoom->start_date)->toDateString(),
                'allDay' => true,
                'color' => '#22c55e',
                'extendedProps' => [
                    'type' => 'checkin',
                    'tenant' => $userRoom->user->name ?? 'N/A',
                    'room' => $userRoom->room->name ?? '-',
                    'boarding_house' => $userRoom->room->boardingHouse->name ?? '-',
                    'status' => $userRoom->status,
                ],
            ];
        }

        // Check-out aktual
        $checkouts = UserRooms::whereNotNull('end_date')
            ->whereDate('end_date', '>=', $start)->whereDate('end_date', '<', $end)
            ->whereHas('room', function ($q) use ($boardingHouseIds) {
                $q->whereIn('boarding_house_id', $boardingHouseIds);
            })
            ->with(['user', 'room.boardingHouse'])
            ->get();

        foreach ($checkouts as $userRoom) {
            $events[] = [
                'id' => 'checkout-' . $userRoom->id,
                'title' => 'Check-out: ' . ($userRoom->user->name ?? 'N/A'),
                'start' => \Carbon\Carbon::parse($userRoom->end_date)->toDateString(),
                'allDay' => true,
                'color' => '#ef4444',
                'extendedProps' => [
                    'type' => 'checkout',
                    'tenant' => $userRoom->user->name ?? 'N/A',
                    'room' => $userRoom->room->name ?? '-',
                    'boarding_house' => $userRoom->room->boardingHouse->name ?? '-',
                    'status' => $userRoom->status,
                ],
            ];
        }

        // Rencana booking (belum check-in)
        $plannedBookings = Transaction::where('type', Transaction::TYPE_BOOKED)
            ->whereIn('status', [Transaction::STATUS_PENDING, Transaction::STATUS_COMPLETED])
            ->whereNotNull('planned_checkin_date')
            ->whereDate('planned_checkin_date', '>=', $start)->whereDate('planned_checkin_date', '<', $end)
            ->whereHas('room', function ($q) use ($boardingHouseIds) {
                $q->whereIn('boarding_house_id', $boardingHouseIds);
            })
            ->whereHas('userRoom', function ($q) {
                $q->where('status', '!=', 'checked_in');
            })
            ->with(['user', 'room.boardingHouse'])
            ->get();

        foreach ($plannedBookings as $transaction) {
            $events[] = [
                'id' => 'planned-' . $transaction->id,
                'title' => 'Rencana Check-in: ' . ($transaction->user->name ?? 'N/A'),
                'start' => $transaction->planned_checkin_date->toDateString(),
                'allDay' => true,
                'color' => '#f59e0b',
                'extendedProps' => [
                    'type' => 'planned',
                    'tenant' => $transaction->user->name ?? 'N/A',
                    'room' => $transaction->room->name ?? '-',
                    'boarding_house' => $transaction->room->boardingHouse->name ?? '-',
                    'status' => $transaction->status,
                ],
            ];
        }

        // Each open transaction is its own payment event; its due date is the source of truth.
        $paymentTransactions = Transaction::query()
            ->whereIn('status', [Transaction::STATUS_PENDING, Transaction::STATUS_INCOMPLETE])
            ->whereNotNull('jatuh_tempo')
            ->whereDate('jatuh_tempo', '>=', $start)->whereDate('jatuh_tempo', '<', $end)
            ->whereHas('room', fn ($q) => $q->whereIn('boarding_house_id', $boardingHouseIds))
            ->with(['user', 'userRoom', 'room.boardingHouse', 'payments'])
            ->get();

        foreach ($paymentTransactions as $transaction) {
            $outstanding = max(0, (int) $transaction->total_price - (int) $transaction->payments
                ->where('payment_status', 'success')->sum('amount'));

            $events[] = [
                'id' => 'payment-due-' . $transaction->id,
                'title' => 'Pembayaran: ' . ($transaction->user->name ?? 'N/A') . ' (' . ($transaction->room->name ?? '-') . ')',
                'allDay' => true,
                'start' => $transaction->jatuh_tempo->toDateString(),
                'color' => '#8b5cf6',
                'extendedProps' => [
                    'type' => 'payment',
                    'transaction_id' => $transaction->id,
                    'tenant' => $transaction->user->name ?? 'N/A',
                    'room' => $transaction->room->name ?? '-',
                    'boarding_house' => $transaction->room->boardingHouse->name ?? '-',
                    'status' => $transaction->status === Transaction::STATUS_INCOMPLETE ? 'Dibayar sebagian' : 'Belum dibayar',
                    'amount' => $outstanding,
                    'jatuh_tempo' => $transaction->jatuh_tempo->toDateString(),
                ],
            ];
        }

        return $events;
    }
}
