<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class BillingHistoryTest extends KosinAjaScenarioTestCase
{
    public static function statuses(): array
    {
        return [['diterima'], ['menunggu'], ['ditolak']];
    }

    #[DataProvider('statuses')]
    public function test_nonaktif_tetap_menyimpan_riwayat_transaksi(string $status): void
    {
        $d = $this->hunian($this->kos());
        $bill = $this->tagihan($d);
        $payment = $this->pembayaran($bill, 300000, $status);
        $this->actingAs($d['admin'])->put(route('admin.penghuni.nonaktifkan', $d['hunian']))
            ->assertSessionHas('success');
        $this->assertSame('nonaktif', $d['hunian']->fresh()->status);
        $this->assertModelExists($payment);
        $this->assertModelExists($bill);
        $this->assertEquals($status === 'diterima' ? 500000 : 800000, $bill->fresh()->sisa_tagihan);
    }

    public static function routes(): array
    {
        return [
            ['nonaktif', 'admin.penghuni.aktifkan'],
            ['menunggu', 'admin.pengajuan.approve'],
        ];
    }

    #[DataProvider('routes')]
    public function test_periode_baru_tidak_menghapus_pembayaran_lama(string $status, string $route): void
    {
        $d = $this->hunian($this->kos(), $status);
        $bill = $this->tagihan($d);
        $payment = $this->pembayaran($bill, 800000, 'diterima');
        $bill->syncFinancialStatus();
        $this->actingAs($d['admin'])->put(route($route, $d['hunian']), $this->dataHunian($d, [
            'tanggal_masuk' => '2026-11-01', 'tanggal_keluar' => '2026-12-01',
        ]))->assertSessionHas('success');
        $this->assertModelExists($payment);
        $this->assertSame('lunas', $bill->fresh()->status);
        $this->assertDatabaseCount('tagihans', 2);
    }

    #[DataProvider('routes')]
    public function test_periode_bertumpuk_tidak_menagih_dua_kali(string $status, string $route): void
    {
        $d = $this->hunian($this->kos(), $status);
        $bill = $this->tagihan($d);
        $payment = $this->pembayaran($bill, 300000, 'diterima');
        $this->actingAs($d['admin'])->put(route($route, $d['hunian']), $this->dataHunian($d))
            ->assertSessionHasErrors('tanggal_masuk');
        $this->assertSame($status, $d['hunian']->fresh()->status);
        $this->assertModelExists($payment);
        $this->assertDatabaseCount('tagihans', 1);
    }
}
