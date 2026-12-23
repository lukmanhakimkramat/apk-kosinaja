<?php

namespace App\Console\Commands;

use App\Models\Tagihan;
use App\Notifications\AdminPaymentLateReminder;
use App\Notifications\AdminPaymentReminder;
use App\Notifications\PaymentLateReminder;
use App\Notifications\PaymentReminder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class CheckPaymentReminder extends Command
{
    protected $signature = 'app:check-payment-reminder';

    protected $description = 'Mengirim pengingat pembayaran tagihan';

    private const TITLES = [
        3 => 'Pengingat Pembayaran',
        1 => 'Besok Jatuh Tempo',
        0 => 'Jatuh Tempo Hari Ini',
    ];

    public function handle(): int
    {
        $today = CarbonImmutable::today('Asia/Jakarta');
        $start = $today->utc();
        $end = $today->addDay()->utc();
        $summaries = [];

        // Status tersimpan bisa tertinggal jika belum ada yang membuka halaman tagihan.
        $bills = Tagihan::with(['user', 'kamar.kost.user', 'hargaKamar', 'pembayaran'])
            ->whereIn('status', ['pending', 'telat'])
            ->whereDate('tanggal_jatuh_tempo', '<=', $today->addDays(3))
            ->lazyById(200, 'id_tagihan');

        foreach ($bills as $bill) {
            if ($bill->syncFinancialStatus() === 'lunas') {
                continue;
            }

            // Tanggal jatuh tempo adalah tanggal kalender, bukan timestamp UTC.
            $due = CarbonImmutable::parse($bill->tanggal_jatuh_tempo->toDateString(), 'Asia/Jakarta');
            $days = (int) $today->diffInDays($due, false);
            $late = $days < 0;
            // Setelah jatuh tempo: H+1, H+3, H+6, lalu setiap tiga hari.
            $scheduled = $late
                ? ($days === -1 || $days % 3 === 0)
                : isset(self::TITLES[$days]);

            if (! $scheduled) {
                continue;
            }

            $admin = $bill->kamar?->kost?->user;
            if ($admin) {
                $type = $late ? AdminPaymentLateReminder::class : AdminPaymentReminder::class;
                $summaries[$admin->id][$type] ??= ['admin' => $admin, 'count' => 0];
                $summaries[$admin->id][$type]['count']++;
            }

            $resident = $bill->user;
            if (! $resident) {
                continue;
            }

            $notification = $late
                ? new PaymentLateReminder($bill)
                : new PaymentReminder($bill, self::TITLES[$days]);

            $sent = $resident->notifications()
                ->where('type', $notification::class)
                ->where('data->tagihan_id', $bill->id_tagihan)
                ->where('created_at', '>=', $start)
                ->where('created_at', '<', $end)
                ->exists();

            if (! $sent) {
                $resident->notify($notification);
            }
        }

        // Ringkas hanya tagihan yang masuk jadwal, termasuk saat command diulang.
        foreach ($summaries as $byType) {
            foreach ($byType as $type => ['admin' => $admin, 'count' => $count]) {
                $sent = $admin->notifications()
                    ->where('type', $type)
                    ->where('data->tanggal', $today->toDateString())
                    ->exists();

                if (! $sent) {
                    $admin->notify(new $type($count));
                }
            }
        }

        $this->info('Payment reminder selesai dikirim.');

        return self::SUCCESS;
    }
}
