<?php

namespace Tests\Feature;

use Tests\Feature\Support\KosinAjaScenarioTestCase;

class Bug17HargaDesimalTest extends KosinAjaScenarioTestCase
{
    public function test_bug17_retesting_harga_desimal_tampil_akurat(): void
    {
        $data = $this->kos();

        // Simpan tarif pecahan melalui endpoint.
        $this->actingAs($data['admin'])
            ->post(route('admin.kamar.harga.store', [
                'kamar' => $data['kamar']->id_kamar,
            ]), [
                'harga' => '850000.60',
                'id_periode' => $data['periode']->id_penagihan,
                'isactive' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $harga = $data['kamar']->hargaKamars()
            ->latest('id_harga_kamar')
            ->firstOrFail();

        // Harga database tidak dibulatkan.
        $this->assertSame(
            '850000.60',
            $harga->harga
        );

        // Periksa daftar harga Admin Kos.
        $this->get(route('admin.kamar.harga.index', [
            'kamar' => $data['kamar']->id_kamar,
        ]))
            ->assertOk()
            ->assertSee('Rp 850.000,60')
            ->assertDontSee('Rp 850.001');

        // Periksa form edit.
        $this->get(route('admin.kamar.harga.edit', [
            'kamar' => $data['kamar']->id_kamar,
            'harga' => $harga->id_harga_kamar,
        ]))
            ->assertOk()
            ->assertSee('value="850000.60"', false)
            ->assertSee('step="0.01"', false);

        // Periksa katalog kamar.
        $this->get(route(
            'detailKamar',
            $data['kamar']->id_kamar
        ))
            ->assertOk()
            ->assertSee('Rp 850.000,60');
    }

    public function test_bug17_harga_lebih_dari_dua_desimal_ditolak(): void
    {
        $data = $this->kos();

        $jumlahAwal = $data['kamar']
            ->hargaKamars()
            ->count();

        $this->actingAs($data['admin'])
            ->post(route('admin.kamar.harga.store', [
                'kamar' => $data['kamar']->id_kamar,
            ]), [
                'harga' => '850000.123',
                'id_periode' => $data['periode']->id_penagihan,
                'isactive' => 1,
            ])
            ->assertSessionHasErrors('harga');

        $this->assertSame(
            $jumlahAwal,
            $data['kamar']->hargaKamars()->count()
        );
    }

    public function test_bug17_regression_harga_baru_tidak_mengubah_tagihan_lama(): void
    {
        $data = $this->hunian($this->kos());

        // Siapkan harga awal Rp850.000.
        $hargaLama = $data['harga'];

        $hargaLama->update([
            'harga' => 850000,
        ]);

        $tagihan = $this->tagihan($data);

        // Lunasi tagihan lama.
        $this->pembayaran(
            $tagihan,
            850000,
            'diterima',
            now()->toDateTimeString(),
            ''
        );

        $tagihan->refresh();
        $tagihan->syncFinancialStatus();

        $this->assertEquals(
            850000,
            $tagihan->fresh()->total_tagihan
        );

        $this->assertSame(
            'lunas',
            $tagihan->fresh()->status
        );

        // Admin mengubah tarif menjadi Rp900.000.
        $this->actingAs($data['admin'])
            ->put(route('admin.kamar.harga.update', [
                'kamar' => $data['kamar']->id_kamar,
                'harga' => $hargaLama->id_harga_kamar,
            ]), [
                'harga' => 900000,
                'id_periode' => $data['periode']->id_penagihan,
                'isactive' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        // Harga baru tersedia.
        $this->assertDatabaseHas('harga_kamars', [
            'id_kamar' => $data['kamar']->id_kamar,
            'harga' => 900000,
            'isactive' => 1,
        ]);

        // Tagihan lama tidak ikut berubah.
        $tagihan->refresh();

        $this->assertEquals(
            850000,
            $tagihan->total_tagihan
        );

        $this->assertEquals(
            0,
            $tagihan->sisa_tagihan
        );

        $this->assertSame(
            'lunas',
            $tagihan->status
        );

        // Harga baru tampil pada daftar harga.
        $this->get(route('admin.kamar.harga.index', [
            'kamar' => $data['kamar']->id_kamar,
        ]))
            ->assertOk()
            ->assertSee('Rp 900.000');
    }
}