<?php

namespace App\Http\Controllers\Konten;

use App\Http\Controllers\Controller;
use App\Models\PengaturanDesa;
use App\Support\Audit;
use App\Support\FotoKonten;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Sambutan kepala desa dan foto sampul beranda di pengaturan konten.
 * Keduanya tersimpan pada baris tunggal pengaturan desa
 * (sambutan_kepala_desa, foto_sampul_beranda_path), bukan tabel
 * sendiri. Halaman dibuka dengan konten.lihat; menyimpan adalah
 * aksi ubah (konten.ubah), bukan tambah, karena tidak ada baris
 * baru yang dibuat. Foto sampul di-encode ulang seperti foto
 * konten lain sehingga EXIF hilang.
 */
class SambutanController extends Controller
{
    use KontenBersama;

    private const DIREKTORI_FOTO = 'konten/beranda';

    public function index(Request $request): Response
    {
        $pengaturan = PengaturanDesa::current();

        return Inertia::render('Konten/Sambutan', [
            'nama_kepala_desa' => $pengaturan->nama_kepala_desa,
            'sambutan_kepala_desa' => $pengaturan->sambutan_kepala_desa,
            'foto_sampul_url' => FotoKonten::url(
                $pengaturan->foto_sampul_beranda_path,
            ),
            'izin' => [
                'ubah' => $request->user()->can('konten.ubah'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sambutan_kepala_desa' => ['nullable', 'string', 'max:5000'],
            'foto_sampul' => $this->aturanFoto(wajib: false),
            'hapus_foto_sampul' => ['nullable', 'boolean'],
        ], [
            'sambutan_kepala_desa.max' => 'Sambutan maksimal 5000 karakter.',
            ...$this->pesanFoto('foto_sampul', 'Foto sampul beranda'),
        ]);

        $pengaturan = PengaturanDesa::current();
        $fotoBaru = $request->hasFile('foto_sampul')
            ? FotoKonten::simpan(
                $request->file('foto_sampul'),
                self::DIREKTORI_FOTO,
                'foto_sampul',
            )
            : null;
        $fotoLama = $pengaturan->foto_sampul_beranda_path;

        $ubahan = [
            'sambutan_kepala_desa' => $this->teksOpsional(
                $data['sambutan_kepala_desa'] ?? null,
            ),
        ];
        if ($fotoBaru !== null) {
            $ubahan['foto_sampul_beranda_path'] = $fotoBaru;
        } elseif ($request->boolean('hapus_foto_sampul')) {
            $ubahan['foto_sampul_beranda_path'] = null;
        }

        $sebelum = $this->potretAudit($pengaturan);
        try {
            $pengaturan->update($ubahan);
        } catch (Throwable $e) {
            FotoKonten::hapus($fotoBaru);
            throw $e;
        }

        // Berkas lama dibersihkan hanya setelah data baru tersimpan.
        if (array_key_exists('foto_sampul_beranda_path', $ubahan)
            && $ubahan['foto_sampul_beranda_path'] !== $fotoLama) {
            FotoKonten::hapus($fotoLama);
        }

        $perubahan = [];
        foreach ($this->potretAudit($pengaturan->fresh()) as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($request->user(), 'sambutan_diubah', $pengaturan, $perubahan);
        }

        return redirect()->route('konten.sambutan.index')
            ->with('status', 'Sambutan dan foto sampul beranda berhasil disimpan.');
    }

    /**
     * Teks sambutan tidak disalin utuh ke audit log; cukup ringkasan
     * panjang + hash-nya, sama seperti isi artikel.
     *
     * @return array<string, mixed>
     */
    private function potretAudit(PengaturanDesa $pengaturan): array
    {
        return [
            'sambutan_kepala_desa' => $this->ringkasTeks(
                $pengaturan->sambutan_kepala_desa,
            ),
            'foto_sampul_beranda_path' => $pengaturan->foto_sampul_beranda_path,
        ];
    }
}
