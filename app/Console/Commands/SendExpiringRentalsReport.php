<?php

namespace App\Console\Commands;

use App\Models\UserRooms;
use App\Services\FonnteApiService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SendExpiringRentalsReport extends Command
{
    protected $signature = 'rental:send-expiring-report
                            {--days=7 : Rentang hari ke depan yang dicek}
                            {--to= : Nomor WA tujuan (default dari config services.fonnte.report_target)}
                            {--dry-run : Tampilkan pesan tanpa mengirim WA}';

    protected $description = 'Kirim daftar penghuni yang masa sewanya habis dalam N hari ke depan ke WhatsApp admin';

    public function handle(FonnteApiService $fonnteService): int
    {
        $days = max(1, (int) $this->option('days'));
        $today = CarbonImmutable::today();
        $until = $today->addDays($days);
        $target = $this->option('to') ?: config('services.fonnte.report_target');

        if (! $target) {
            $this->error('Nomor tujuan belum diatur (FONNTE_REPORT_TARGET).');

            return self::FAILURE;
        }

        $items = collect();
        UserRooms::query()
            ->where('status', 'checked_in')
            ->with(['user', 'room.boardingHouse', 'plan'])
            ->chunkById(200, function ($tenancies) use ($today, $until, $items) {
                foreach ($tenancies as $tenancy) {
                    $endDate = $this->currentPeriodEnd($tenancy, $today);
                    if ($endDate && $endDate->betweenIncluded($today, $until)) {
                        $items->push([
                            'name' => $tenancy->user->name ?? '-',
                            'room' => $tenancy->room->name ?? '-',
                            'kos' => $tenancy->room->boardingHouse->name ?? '-',
                            'end' => $endDate,
                        ]);
                    }
                }
            });

        $message = $this->buildMessage($items->sortBy('end')->values(), $today, $until);

        if ($this->option('dry-run')) {
            $this->line($message);

            return self::SUCCESS;
        }

        $result = $fonnteService->sendMessage($target, $message);
        if (($result['success'] ?? false) !== true) {
            Log::error('Gagal kirim laporan sewa habis', ['error' => $result]);
            $this->error('Gagal mengirim: '.($result['message'] ?? 'unknown'));

            return self::FAILURE;
        }

        $this->info("Laporan terkirim ke {$target} ({$items->count()} penghuni).");

        return self::SUCCESS;
    }

    /**
     * Akhir periode sewa yang sedang berjalan. end_date tidak diperpanjang saat
     * perpanjangan dibayar, jadi dihitung dari start_date + kelipatan durasi paket
     * (sama dengan logika billing:create-monthly). Fallback ke end_date.
     */
    private function currentPeriodEnd(UserRooms $tenancy, CarbonImmutable $today): ?CarbonImmutable
    {
        $duration = (int) ($tenancy->plan->duration ?? 0);

        if ($tenancy->start_date && $duration > 0) {
            $start = CarbonImmutable::parse($tenancy->start_date)->startOfDay();
            $months = max(0, ($today->year - $start->year) * 12 + $today->month - $start->month);
            $index = max(1, intdiv($months, $duration));
            // Mundur satu siklus bila perlu, lalu cari akhir periode pertama yang >= hari ini.
            for ($i = max(1, $index - 1); ; $i++) {
                $end = $start->addMonthsNoOverflow($i * $duration);
                if ($end->gte($today)) {
                    return $end;
                }
            }
        }

        return $tenancy->end_date ? CarbonImmutable::parse($tenancy->end_date)->startOfDay() : null;
    }

    private function buildMessage($items, CarbonImmutable $today, CarbonImmutable $until): string
    {
        $header = "*Laporan Masa Sewa Akan Habis*\n";
        $header .= "Periode: {$today->format('d M Y')} - {$until->format('d M Y')}\n\n";

        if ($items->isEmpty()) {
            return $header.'Tidak ada penghuni yang masa sewanya habis dalam periode ini.';
        }

        $lines = $items->map(function ($item, $i) use ($today) {
            $diff = (int) $today->diffInDays($item['end'], false);
            $when = $diff === 0 ? 'HARI INI' : "{$diff} hari lagi";

            return ($i + 1).". *{$item['name']}*\n   {$item['kos']} - {$item['room']}\n   Habis: {$item['end']->format('d M Y')} ({$when})";
        })->implode("\n\n");

        return $header."Total: {$items->count()} penghuni\n\n".$lines;
    }
}
