<?php

namespace Tests\Feature;

use App\Notifications\AdminPaymentLateReminder;
use App\Notifications\PaymentLateReminder;
use App\Notifications\PaymentReminder;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class PaymentReminderTest extends KosinAjaScenarioTestCase
{
    private function runAt(string $utc): void
    {
        $this->travelTo(Carbon::parse($utc, 'UTC'));
        $this->artisan('app:check-payment-reminder')->assertSuccessful();
    }

    public static function titles(): array
    {
        return [
            'H-3' => ['17', 'Pengingat Pembayaran'],
            'H-1' => ['19', 'Besok Jatuh Tempo'],
            'H' => ['20', 'Jatuh Tempo Hari Ini'],
        ];
    }

    #[DataProvider('titles')]
    public function test_judul_dan_pengiriman_ulang(string $day, string $title): void
    {
        $data = $this->hunian($this->kos());
        $this->tagihan($data);
        $this->runAt("2026-10-$day 08:00:00");
        $this->runAt("2026-10-$day 08:05:00");

        $this->assertSame($title, $data['penghuni']->notifications()->sole()->data['title']);
        $this->assertSame('admin_jatuh_tempo', $data['admin']->notifications()->sole()->data['jenis_reminder']);
    }

    public function test_status_dan_jadwal_telat_tanpa_login(): void
    {
        $data = $this->hunian($this->kos());
        $tagihan = $this->tagihan($data);
        $this->pembayaran($tagihan, 300000, 'diterima');
        foreach ([21 => 1, 22 => 1, 23 => 2, 24 => 2, 26 => 3] as $day => $count) {
            $this->runAt("2026-10-$day 08:00:00");
            $this->assertSame('telat', $tagihan->fresh()->status);
            $this->assertSame($count, $data['penghuni']->notifications()->where('type', PaymentLateReminder::class)->count());
            $this->assertSame($count, $data['admin']->notifications()->where('type', AdminPaymentLateReminder::class)->count());
        }
    }

    public function test_lunas_tidak_dikirimi_reminder_meski_status_belum_sinkron(): void
    {
        $data = $this->hunian($this->kos());
        $tagihan = $this->tagihan($data);
        $this->pembayaran($tagihan, 800000, 'diterima');
        $this->runAt('2026-10-20 08:00:00');
        $this->runAt('2026-10-21 08:00:00');
        $this->assertSame('lunas', $tagihan->fresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_reminder_tengah_malam_dan_deduplikasi_mengikuti_wib(): void
    {
        $data = $this->hunian($this->kos());
        $this->tagihan($data);
        $this->runAt('2026-10-20 16:59:59');
        $this->runAt('2026-10-20 17:00:00');
        $this->runAt('2026-10-21 00:01:00');
        $this->assertSame(1, $data['penghuni']->notifications()->where('type', PaymentReminder::class)->count());
        $this->assertSame(1, $data['penghuni']->notifications()->where('type', PaymentLateReminder::class)->count());
        $this->assertSame('2026-10-21', $data['admin']->notifications()->where('type', AdminPaymentLateReminder::class)->sole()->data['tanggal']);
        $this->assertSame(2, $data['admin']->notifications()->count());
    }

    public static function mixedDates(): array
    {
        return ['H+2 dulu' => [19, 20], 'H+1 dulu' => [20, 19]];
    }

    #[DataProvider('mixedDates')]
    public function test_ringkasan_admin_per_tagihan(int $first, int $second): void
    {
        $data = $this->hunian($this->kos());
        foreach ([$first, $second] as $day) {
            $this->tagihan($data)->update(['tanggal_jatuh_tempo' => "2026-10-$day", 'status' => 'telat']);
        }
        $this->runAt('2026-10-21 08:00:00');
        $this->runAt('2026-10-21 08:01:00');
        $this->assertSame(1, $data['penghuni']->notifications()->count());
        $this->assertSame(1, $data['admin']->notifications()->sole()->data['jumlah_telat']);
    }

    public function test_ringkasan_terpisah_antar_kos(): void
    {
        $one = $this->hunian($this->kos('Kos A'));
        $two = $this->hunian($this->kos('Kos B'));
        $this->tagihan($one);
        $this->tagihan($two)->update(['tanggal_jatuh_tempo' => '2026-10-22']);
        $this->runAt('2026-10-21 08:00:00');
        $this->assertSame('admin_telat', $one['admin']->notifications()->sole()->data['jenis_reminder']);
        $this->assertSame('admin_jatuh_tempo', $two['admin']->notifications()->sole()->data['jenis_reminder']);
    }
}
