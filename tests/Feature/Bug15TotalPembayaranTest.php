<?php

namespace Tests\Feature;

use App\Models\Pembayaran;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug15TotalPembayaranTest extends KosinAjaScenarioTestCase
{
    private function cekTotalPenghuni($penghuni, string $nominal): void
    {
        $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran'))
            ->assertOk()
            ->assertSeeInOrder([
                'Total Pembayaran Diterima',
                'Rp ' . $nominal,
                'Pembayaran yang telah diverifikasi',
            ]);
    }

    private function kirimPembayaran($penghuni, $tagihan, $nominal)
    {
        $this->actingAs($penghuni)
            ->post(route('penghuni.pembayaran.store'), [
                'id_tagihan' => $tagihan->id_tagihan,
                'nominal_pembayaran' => $nominal,
                'bukti_bayar' => UploadedFile::fake()
                    ->image('bukti.png'),
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        return $tagihan->pembayaran()
            ->latest('id_pembayaran')
            ->firstOrFail();
    }

    public function test_bug15_retesting_pembayaran_ditolak_tidak_dijumlahkan(): void
    {
        $data = $this->hunian($this->kos());
        $tagihan = $this->tagihan($data);

        // Pembayaran awal yang sudah diterima.
        Pembayaran::create([
            'id_tagihan' => $tagihan->id_tagihan,
            'nominal_pembayaran' => 799999.60,
            'tanggal_bayar' => now(),
            'bukti_bayar' => '',
            'status_validasi' => 'diterima',
        ]);

        $this->cekTotalPenghuni(
            $data['penghuni'],
            '799.999,60'
        );

        // Penghuni mengirim pelunasan Rp0,40.
        $pembayaran = $this->kirimPembayaran(
            $data['penghuni'],
            $tagihan,
            0.40
        );

        // Admin menolak pembayaran.
        $this->actingAs($data['admin'])
            ->post(route('admin.tagihan.tolak', $pembayaran))
            ->assertSessionHas('success');

        $this->assertSame(
            'ditolak',
            $pembayaran->fresh()->status_validasi
        );

        // Total tidak bertambah setelah ditolak.
        $this->cekTotalPenghuni(
            $data['penghuni'],
            '799.999,60'
        );

        // Penghuni mengirim ulang Rp0,40.
        $pembayaranBaru = $this->kirimPembayaran(
            $data['penghuni'],
            $tagihan,
            0.40
        );

        // Admin menyetujui pembayaran baru.
        $this->actingAs($data['admin'])
            ->post(route('admin.tagihan.validasi', $pembayaranBaru))
            ->assertSessionHas('success');

        $this->cekTotalPenghuni(
            $data['penghuni'],
            '800.000'
        );

        // Saldo harus nol.
        $this->assertEqualsWithDelta(
            0,
            $tagihan->fresh()->sisa_tagihan,
            0.001
        );

        // Transaksi yang ditolak tetap tersimpan.
        $this->assertDatabaseHas('pembayarans', [
            'id_pembayaran' => $pembayaran->id_pembayaran,
            'status_validasi' => 'ditolak',
        ]);
    }

    public function test_bug15_regression_total_cicilan_admin_dan_pdf(): void
    {
        $data = $this->hunian($this->kos());
        $tagihan = $this->tagihan($data);

        Pembayaran::create([
            'id_tagihan' => $tagihan->id_tagihan,
            'nominal_pembayaran' => 200000,
            'tanggal_bayar' => now(),
            'bukti_bayar' => '',
            'status_validasi' => 'diterima',
        ]);

        // Cicilan Rp300.000 masih menunggu.
        $pembayaran = $this->kirimPembayaran(
            $data['penghuni'],
            $tagihan,
            300000
        );

        $this->cekTotalPenghuni(
            $data['penghuni'],
            '200.000'
        );

        $this->assertEquals(
            600000,
            $tagihan->fresh()->sisa_tagihan
        );

        // Admin memvalidasi cicilan.
        $this->actingAs($data['admin'])
            ->post(route('admin.tagihan.validasi', $pembayaran))
            ->assertSessionHas('success');

        $this->cekTotalPenghuni(
            $data['penghuni'],
            '500.000'
        );

        $this->assertEquals(
            300000,
            $tagihan->fresh()->sisa_tagihan
        );

        $periode = now('Asia/Jakarta')->format('Y-m');

        // Periksa riwayat pembayaran Admin Kos.
        $this->actingAs($data['admin'])
            ->get(route('admin.tagihan.riwayat', [
                'bulan' => $periode,
            ]))
            ->assertOk()
            ->assertViewHas(
                'totalNominalRiwayat',
                fn ($total) => (float) $total === 500000.0
            );

        // Periksa data yang diteruskan ke PDF.
        $generator = Pdf::getFacadeRoot();

        Pdf::shouldReceive('loadView')
            ->once()
            ->andReturnUsing(function ($view, $data) use ($generator) {
                $this->assertEquals(
                    500000,
                    $data['totalNominal']
                );

                return $generator->loadView($view, $data);
            });

        $response = $this->get(
            route('admin.tagihan.export-pdf', [
                'bulan' => $periode,
            ])
        );

        $response->assertOk();

        $this->assertStringStartsWith(
            '%PDF-',
            $response->getContent()
        );
    }
}