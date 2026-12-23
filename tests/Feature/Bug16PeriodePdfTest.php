<?php

namespace Tests\Feature;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug16PeriodePdfTest extends KosinAjaScenarioTestCase
{
    public static function periodeValid(): array
    {
        return [
            'Retesting tanggal lengkap' => [
                '2026-12-01', '2026-12',
                'Desember 2026', '2026-12-23',
            ],

            'Retesting tahun dan bulan' => [
                '2026-12', '2026-12',
                'Desember 2026', '2026-12-23',
            ],

            'Regression akhir bulan' => [
                '2026-02', '2026-02',
                'Februari 2026', '2026-03-31',
            ],

            'Regression tahun kabisat' => [
                '2028-02', '2028-02',
                'Februari 2028', '2028-03-31',
            ],
        ];
    }

    #[DataProvider('periodeValid')]
    public function test_bug16_periode_riwayat_dan_pdf_konsisten(
        string $input,
        string $periode,
        string $judul,
        string $tanggalServer
    ): void {
        app()->setLocale('id');
        Carbon::setLocale('id');

        $this->travelTo(
            Carbon::parse(
                $tanggalServer . ' 12:00:00',
                'Asia/Jakarta'
            )
        );

        $data = $this->hunian($this->kos());
        $tagihan = $this->tagihan($data);

        $awalWib = CarbonImmutable::createFromFormat(
            '!Y-m',
            $periode,
            'Asia/Jakarta'
        );

        $akhirWib = $awalWib->addMonth();

        $awalUtc = $awalWib->setTimezone('UTC');
        $akhirUtc = $akhirWib->setTimezone('UTC');

        // Sesuaikan periode tagihan dengan periode pengujian.
        $tagihan->forceFill([
            'tanggal_mulai' =>
                $awalWib->toDateString(),

            'tanggal_selesai' =>
                $awalWib->endOfMonth()->toDateString(),

            'tanggal_jatuh_tempo' =>
                $awalWib->addDays(19)->toDateString(),
        ])->save();

        // Transaksi pada awal bulan WIB.
        $p1 = $this->pembayaran(
            $tagihan,
            500,
            'diterima',
            $awalUtc->toDateTimeString(),
            ''
        );

        // Transaksi sebelum pergantian bulan.
        $p2 = $this->pembayaran(
            $tagihan,
            1000,
            'diterima',
            $akhirUtc->subSecond()->toDateTimeString(),
            ''
        );

        // Sebelum periode: tidak boleh masuk laporan.
        $this->pembayaran(
            $tagihan,
            200,
            'diterima',
            $awalUtc->subSecond()->toDateTimeString(),
            ''
        );

        // Tepat pukul 00.00 WIB bulan berikutnya:
        // tidak boleh masuk laporan.
        $this->pembayaran(
            $tagihan,
            300,
            'diterima',
            $akhirUtc->toDateTimeString(),
            ''
        );

        $expectedIds = [
            $p1->id_pembayaran,
            $p2->id_pembayaran,
        ];

        // Periksa halaman riwayat pembayaran.
        $response = $this->actingAs($data['admin'])
            ->get(route('admin.tagihan.riwayat', [
                'bulan' => $input,
            ]));

        $response->assertOk()
            ->assertViewHas('bulanTahun', $periode)
            ->assertViewHas(
                'totalNominalRiwayat',
                fn ($total) => (float) $total === 1500.0
            );

        $this->assertEqualsCanonicalizing(
            $expectedIds,
            $response->viewData('riwayat')->modelKeys()
        );

        // Periksa isi yang diteruskan ke generator PDF.
        $generator = Pdf::getFacadeRoot();

        Pdf::shouldReceive('loadView')
            ->once()
            ->andReturnUsing(function ($view, $data) use (
                $generator,
                $periode,
                $judul,
                $expectedIds
            ) {
                $this->assertSame(
                    $periode,
                    $data['bulanInput']
                );

                $this->assertEqualsCanonicalizing(
                    $expectedIds,
                    $data['pembayaran']->modelKeys()
                );

                $this->assertEquals(
                    1500,
                    $data['totalNominal']
                );

                $html = view($view, $data)->render();

                $this->assertStringContainsString(
                    'Periode: ' . $judul,
                    $html
                );

                return $generator->loadView($view, $data);
            });

        // Periksa hasil ekspor PDF.
        $pdf = $this->get(
            route('admin.tagihan.export-pdf', [
                'bulan' => $input,
            ])
        );

        $pdf->assertOk()
            ->assertDownload(
                'laporan-pembayaran-' . $periode . '.pdf'
            );

        $this->assertStringStartsWith(
            '%PDF-',
            $pdf->getContent()
        );

        // Simpan PDF untuk bukti laporan.
        file_put_contents(
            storage_path('app/BUG16-' . $input . '.pdf'),
            $pdf->getContent()
        );
    }

    public static function periodeTidakValid(): array
    {
        return [
            'Bulan tidak valid' => ['2026-13'],
            'Tanggal tidak valid' => ['2026-02-30'],
            'Format tidak valid' => ['abc'],
        ];
    }

    #[DataProvider('periodeTidakValid')]
    public function test_bug16_periode_tidak_valid_ditolak(
        string $input
    ): void {
        $data = $this->kos();

        $this->actingAs($data['admin'])
            ->get(route('admin.tagihan.riwayat', [
                'bulan' => $input,
            ]))
            ->assertStatus(422);

        $this->get(
            route('admin.tagihan.export-pdf', [
                'bulan' => $input,
            ])
        )->assertStatus(422);
    }
}