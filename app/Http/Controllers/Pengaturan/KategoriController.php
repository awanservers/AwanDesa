<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Models\KategoriReferensi as Kategori;
use App\Support\Audit;
use App\Support\KategoriReferensi;
use App\Support\PelanggaranUnik;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kategori master penduduk per jenis (agama, pendidikan, dan
 * seterusnya). Lihat berizin kategori.lihat, ubah berizin
 * kategori.ubah (admin lolos keduanya). Kategori yang sudah
 * dipakai penduduk tidak dapat dihapus permanen; nonaktifkan saja
 * agar statistik dan riwayat lama tetap utuh, sedangkan formulir
 * dan import berhenti menawarkannya.
 */
class KategoriController extends Controller
{
    public function index(Request $request): Response
    {
        $semua = Kategori::query()
            ->orderBy('urutan')->orderBy('nama')->get()
            ->groupBy('jenis');

        $jenis = [];
        foreach (KategoriReferensi::LABEL as $kunci => $label) {
            $jenis[] = [
                'jenis' => $kunci,
                'label' => $label,
                'kategori' => ($semua->get($kunci) ?? collect())
                    ->map(fn (Kategori $k): array => [
                        'id' => $k->id,
                        'nama' => $k->nama,
                        'urutan' => $k->urutan,
                        'aktif' => (bool) $k->aktif,
                        'jumlah_terpakai' => KategoriReferensi::jumlahTerpakai($k),
                    ])->all(),
            ];
        }

        return Inertia::render('Pengaturan/Kategori', [
            'tab' => array_key_exists((string) $request->query('tab'), KategoriReferensi::LABEL)
                ? (string) $request->query('tab')
                : array_key_first(KategoriReferensi::LABEL),
            'jenis' => $jenis,
            'izin' => ['ubah' => $request->user()->can('kategori.ubah')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'jenis' => ['required', Rule::in(array_keys(KategoriReferensi::LABEL))],
            'nama' => ['required', 'string', 'max:100'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'jenis.required' => 'Jenis kategori wajib dipilih.',
            'jenis.in' => 'Jenis kategori tidak dikenal.',
            'nama.required' => 'Nama kategori wajib diisi.',
            'nama.max' => 'Nama kategori maksimal 100 karakter.',
            'urutan.integer' => 'Urutan harus berupa angka.',
        ]);
        $nama = trim($data['nama']);
        $this->pastikanNamaBoleh($data['jenis'], $nama, null);

        try {
            $kategori = Kategori::create([
                'jenis' => $data['jenis'],
                'kode' => KategoriReferensi::kode($nama),
                'nama' => $nama,
                'urutan' => $data['urutan'] ?? ((int) Kategori::query()
                    ->where('jenis', $data['jenis'])->max('urutan') + 1),
                'aktif' => true,
            ]);
        } catch (QueryException $e) {
            // Hanya tabrakan unik yang berarti "sudah ada"; data
            // terlalu panjang untuk kolom adalah soal batas panjang.
            if (PelanggaranUnik::adalah($e)) {
                throw ValidationException::withMessages([
                    'nama' => 'Kategori dengan nama tersebut sudah ada pada jenis ini.',
                ]);
            }
            if ((int) ($e->errorInfo[1] ?? 0) === 1406
                || str_contains(strtolower($e->getMessage()), 'too long')) {
                throw ValidationException::withMessages([
                    'nama' => 'Nama kategori terlalu panjang. Maksimal 100 karakter dan ringkasannya maksimal 80 karakter; persingkat nama lalu coba lagi.',
                ]);
            }
            throw $e;
        }
        // Membuat ulang kategori baku yang pernah dihapus keras
        // membatalkan tombstone-nya, agar sinkronisasi berikutnya
        // tidak lagi melewatkannya.
        KategoriReferensi::lupakanTerhapus($kategori->jenis, $kategori->kode);
        Audit::catat($request->user(), 'kategori_dibuat', $kategori, [
            'jenis' => [null, $kategori->jenis],
            'nama' => [null, $kategori->nama],
            'urutan' => [null, $kategori->urutan],
            'aktif' => [null, true],
        ]);

        return redirect()->route('pengaturan.kategori.index')
            ->with('status', "Kategori {$kategori->nama} berhasil ditambahkan.");
    }

    public function update(Request $request, Kategori $kategori): RedirectResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'urutan' => ['required', 'integer', 'min:0', 'max:9999'],
        ], [
            'nama.required' => 'Nama kategori wajib diisi.',
            'nama.max' => 'Nama kategori maksimal 100 karakter.',
            'urutan.required' => 'Urutan wajib diisi.',
            'urutan.integer' => 'Urutan harus berupa angka.',
        ]);
        $nama = trim($data['nama']);
        $this->pastikanNamaBoleh($kategori->jenis, $nama, $kategori->id, cekKode: false);

        $sebelum = ['nama' => $kategori->nama, 'urutan' => $kategori->urutan];
        // Kode sengaja tidak berubah saat nama diganti: import lama
        // yang memakai nama/kode awal tetap menemukan kategori ini,
        // statistik mengelompokkan per id sehingga ikut nama baru.
        $kategori->update(['nama' => $nama, 'urutan' => $data['urutan']]);
        $perubahan = [];
        foreach (['nama' => $nama, 'urutan' => $data['urutan']] as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($request->user(), 'kategori_diubah', $kategori, $perubahan);
        }

        return redirect()->route('pengaturan.kategori.index')
            ->with('status', "Kategori {$kategori->nama} berhasil diperbarui.");
    }

    public function nonaktifkan(Request $request, Kategori $kategori): RedirectResponse
    {
        return $this->ubahAktif($request, $kategori, false);
    }

    public function aktifkan(Request $request, Kategori $kategori): RedirectResponse
    {
        return $this->ubahAktif($request, $kategori, true);
    }

    public function destroy(Request $request, Kategori $kategori): RedirectResponse
    {
        $terpakai = KategoriReferensi::jumlahTerpakai($kategori);
        if ($terpakai > 0) {
            throw ValidationException::withMessages([
                'kategori' => "Kategori {$kategori->nama} dipakai {$terpakai} data penduduk dan tidak dapat dihapus permanen. Nonaktifkan saja.",
            ]);
        }
        $nama = $kategori->nama;
        $jenis = $kategori->jenis;
        // Kategori baku yang dihapus keras dicatat sebagai tombstone
        // agar sinkronisasi update/restore tidak menghidupkannya lagi.
        KategoriReferensi::catatTerhapus($kategori);
        $kategori->delete();
        Audit::catat($request->user(), 'kategori_dihapus', $kategori, [
            'jenis' => [$jenis, null],
            'nama' => [$nama, null],
        ]);

        return redirect()->route('pengaturan.kategori.index')
            ->with('status', "Kategori {$nama} berhasil dihapus.");
    }

    private function ubahAktif(Request $request, Kategori $kategori, bool $aktif): RedirectResponse
    {
        if ((bool) $kategori->aktif !== $aktif) {
            $kategori->update(['aktif' => $aktif]);
            Audit::catat(
                $request->user(),
                $aktif ? 'kategori_diaktifkan' : 'kategori_dinonaktifkan',
                $kategori,
                ['aktif' => [! $aktif, $aktif]],
            );
        }

        return redirect()->route('pengaturan.kategori.index')->with(
            'status',
            $aktif
                ? "Kategori {$kategori->nama} diaktifkan kembali."
                : "Kategori {$kategori->nama} dinonaktifkan dan tidak lagi ditawarkan pada formulir/import.",
        );
    }

    private function pastikanNamaBoleh(
        string $jenis,
        string $nama,
        ?int $abaikanId,
        bool $cekKode = true,
    ): void {
        // Kolom kode ringkasan nama hanya 80 karakter: nama 81-100
        // karakter tanpa spasi melewatinya dan dulu di MySQL
        // meledak jadi pesan "sudah ada" yang salah. Cek ini hanya
        // saat membuat baru; rename tidak mengubah kode, jadi nama
        // panjang hasil rename tetap sah selama <= 100 karakter.
        if ($cekKode && mb_strlen(KategoriReferensi::kode($nama)) > 80) {
            throw ValidationException::withMessages([
                'nama' => 'Nama kategori terlalu panjang. Maksimal 100 karakter dan ringkasannya maksimal 80 karakter; persingkat nama lalu coba lagi.',
            ]);
        }
        if ($nama === '' || KategoriReferensi::kode($nama) === '') {
            throw ValidationException::withMessages([
                'nama' => 'Nama kategori wajib berisi huruf atau angka.',
            ]);
        }
        $bentrok = Kategori::query()
            ->where('jenis', $jenis)
            ->when($abaikanId !== null, fn ($q) => $q->whereKeyNot($abaikanId))
            ->where(fn ($q) => $q
                ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
                ->orWhere('kode', KategoriReferensi::kode($nama)))
            ->exists();
        // Nama yang slug-nya sama dengan kode lama kategori ini
        // sendiri (rename) bukan bentrok; pemeriksaan di atas sudah
        // mengabaikan barisnya.
        if ($bentrok) {
            throw ValidationException::withMessages([
                'nama' => 'Kategori dengan nama tersebut sudah ada pada jenis ini.',
            ]);
        }
    }
}
