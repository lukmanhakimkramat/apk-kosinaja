<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug18JatuhTempoWibTest extends KosinAjaScenarioTestCase
{
    public static function skenarioJatuhTempo(): array
    {
        $waktu = [
            'Sebelum tengah malam WIB' => [
                '2026-10-20 16:59:59', 'pending'
            ],

            'Tepat tengah malam WIB' => [
                '2026-10-20 17:00:00', 'telat'
            ],

            'Sebelum tengah malam UTC' => [
                '2026-10-20 23:59:59', 'telat'
            ],

            'Tepat tengah malam UTC' => [
                '2026-10-21 00:00:00', 'telat'
            ],
        ];

        $skenario = [];

        foreach ($waktu as $nama => [$utc, $status]) {
            $skenario['Retesting belum bayar - ' . $nama] = [
                $utc,
                0,
                $status,
            ];

            $skenario['Regression cicilan - ' . $nama] = [
                $utc,
                300000,
                $status,
            ];

            $skenario['Regression lunas - ' . $nama] = [
                $utc,
                800000,
                'lunas',
            ];
        }

        return $skenario;
    }

    #[DataProvider('skenarioJatuhTempo')]
    public function test_bug18_status_tagihan_mengikuti_wib(
        string $waktuUtc,
        int $nominalDibayar,
        string $statusDiharapkan
    ): void {
        $data = $this->hunian($this->kos());
        $tagihan = $this->tagihan($data);

        $tagihan->update([
            'tanggal_jatuh_tempo' => '2026-10-20',
        ]);

        // Siapkan kondisi belum bayar, cicilan atau lunas.
        if ($nominalDibayar > 0) {
            $this->pembayaran(
                $tagihan,
                $nominalDibayar,
                'diterima',
                '2026-10-10 10:00:00',
                ''
            );
        }

        // Simulasikan waktu UTC tanpa mengubah jam komputer.
        $this->travelTo(
            Carbon::parse($waktuUtc, 'UTC')
        );

        $tagihan->refresh();

        // Periksa hasil perhitungan status.
        $this->assertSame(
            $statusDiharapkan,
            $tagihan->calculateFinancialStatus()
        );

        // Periksa sinkronisasi status ke database.
        $tagihan->syncFinancialStatus();

        $this->assertSame(
            $statusDiharapkan,
            $tagihan->fresh()->status
        );

        // Pastikan nominal sisa tagihan tidak berubah.
        $this->assertEquals(
            800000 - $nominalDibayar,
            $tagihan->fresh()->sisa_tagihan
        );
    }
}