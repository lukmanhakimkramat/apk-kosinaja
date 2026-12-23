<?php
namespace App\Http\Controllers;
use App\Models\HargaKamar;
use App\Models\KamarKost;
use App\Models\PeriodePenagihan;
use Illuminate\Http\Request;
use App\Models\Tagihan;
use Illuminate\Support\Facades\DB;
class HargaKamarController extends Controller
{
    private function owned(KamarKost $kamar, Request $r){ abort_if($kamar->id_kost !== $r->user()->kost->id, 403); }
    public function index(Request $r, KamarKost $kamar){ $this->owned($kamar,$r); return view('admin.kamar.harga.index',['kamar'=>$kamar,'items'=>$kamar->hargaKamars()->with('periode')->get()]); }
    public function create(Request $r, KamarKost $kamar){ $this->owned($kamar,$r); return view('admin.kamar.harga.form',['kamar'=>$kamar,'item'=>new HargaKamar,'periodes'=>PeriodePenagihan::all()]); }
public function store(Request $r, KamarKost $kamar)
{
    $this->owned($kamar, $r);

    $d = $r->validate([
        'harga' => 'required|numeric|min:0|decimal:0,2|max:999999999999.99',
        'id_periode' => 'required|exists:periode_penagihans,id_penagihan',
        'isactive' => 'nullable|boolean',
    ]);

    $d['id_kamar'] = $kamar->id_kamar;
    $d['isactive'] = $r->boolean('isactive');

    HargaKamar::create($d);

    return redirect()
        ->route('admin.kamar.harga.index', $kamar)
        ->with('success', 'Harga ditambah.');
}
    public function edit(Request $r, KamarKost $kamar, HargaKamar $harga){ $this->owned($kamar,$r); abort_if($harga->id_kamar!==$kamar->id_kamar,403); return view('admin.kamar.harga.form',['kamar'=>$kamar,'item'=>$harga,'periodes'=>PeriodePenagihan::all()]); }
public function update(
    Request $r,
    KamarKost $kamar,
    HargaKamar $harga
) {
    $this->owned($kamar, $r);

    abort_if(
        $harga->id_kamar !== $kamar->id_kamar,
        403
    );

    $d = $r->validate([
'harga' => 'required|numeric|min:0|decimal:0,2|max:999999999999.99',        'id_periode' => 'required|exists:periode_penagihans,id_penagihan',
        'isactive' => 'nullable|boolean',
    ]);

    $d['isactive'] = $r->boolean('isactive');

    $versiBaru = DB::transaction(function () use (
        $harga,
        $kamar,
        $d
    ) {
        $harga = HargaKamar::query()
            ->whereKey($harga->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        $harga->fill($d);

        $perubahanTarif = $harga->isDirty([
            'harga',
            'id_periode',
        ]);

        $sudahDigunakan = Tagihan::where(
            'id_harga_kamar',
            $harga->id_harga_kamar
        )->exists();

        if ($perubahanTarif && $sudahDigunakan) {

            // Pertahankan nominal dan periode harga lama.
            $harga->refresh();

            // Harga lama tidak dapat digunakan untuk tagihan baru.
            $harga->update([
                'isactive' => false,
            ]);

            // Buat versi harga baru.
            HargaKamar::create([
                'id_kamar' => $kamar->id_kamar,
                'harga' => $d['harga'],
                'id_periode' => $d['id_periode'],
                'isactive' => $d['isactive'],
            ]);

            return true;
        }

        // Harga yang belum digunakan tetap dapat diedit.
        $harga->save();

        return false;
    });

    return redirect()
        ->route('admin.kamar.harga.index', $kamar)
        ->with(
            'success',
            $versiBaru
                ? 'Harga baru berhasil dibuat. Tagihan lama tetap menggunakan harga sebelumnya.'
                : 'Harga diperbarui.'
        );
}
public function destroy(
    Request $r,
    KamarKost $kamar,
    HargaKamar $harga
) {
    $this->owned($kamar, $r);

    abort_if(
        $harga->id_kamar !== $kamar->id_kamar,
        403
    );

    $berhasilDihapus = DB::transaction(function () use ($harga) {
        $harga = HargaKamar::query()
            ->whereKey($harga->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        // Periksa apakah harga masih digunakan oleh tagihan.
        $sudahDigunakan = Tagihan::where(
            'id_harga_kamar',
            $harga->id_harga_kamar
        )->exists();

        if ($sudahDigunakan) {
            return false;
        }

        $harga->delete();

        return true;
    });

    if (!$berhasilDihapus) {
        return redirect()
            ->route('admin.kamar.harga.index', $kamar)
            ->withErrors([
                'harga' => 'Harga kamar tidak dapat dihapus karena masih digunakan oleh tagihan. Silakan nonaktifkan harga tersebut.'
            ]);
    }

    return back()->with(
        'success',
        'Harga dihapus.'
    );
}
}