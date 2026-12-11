<?php

namespace App\Services;

use App\Models\Pengumuman;
use App\Models\User;
use App\Support\Audit;
use App\Support\WaktuKonten;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Logika pengumuman website publik yang dipakai bersama panel
 * web dan API Android (kontrak §5.6): daftar, detail formulir,
 * validasi masa tampil, status tampil, dan audit hanya ada di
 * sini agar kedua jalur tidak menyimpang. Izin per aksi tetap
 * dicek pemanggil (rute panel can:..., rute API izin.api:...).
 *
 * Sisi masa tampil yang kosong berarti tanpa batas di sisi itu;
 * berakhir tidak boleh sebelum mulai tampil. Isian masa tampil
 * adalah jam dinding Jakarta, disimpan UTC (WaktuKonten).
 * Pengumuman yang belum mulai atau sudah kedaluwarsa tidak
 * tampil publik (scope aktif() pada model).
 */
class KontenPengumumanService
{
    /** @return array{tambah: bool, ubah: bool, hapus: bool} */
    public function izin(Request $request): array
    {
        $user = $request->user();

        return [
            'tambah' => $user->can('konten.tambah'),
            'ubah' => $user->can('konten.ubah'),
            'hapus' => $user->can('konten.hapus'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function daftarPengumuman(): array
    {
        return Pengumuman::query()
            ->orderByDesc('id')
            ->get()
            ->map(fn (Pengumuman $p): array => $this->barisPengumuman($p))
            ->all();
    }

    /** @return array<string, mixed> */
    public function barisPengumuman(Pengumuman $pengumuman): array
    {
        return [
            'id' => $pengumuman->id,
            'judul' => $pengumuman->judul,
            'isi' => $pengumuman->isi,
            'mulai_tampil_pada' => WaktuKonten::tampil(
                $pengumuman->mulai_tampil_pada,
            ),
            'berakhir_tampil_pada' => WaktuKonten::tampil(
                $pengumuman->berakhir_tampil_pada,
            ),
            'status_tampil' => $this->statusTampil($pengumuman),
        ];
    }

    /**
     * Detail pengumuman untuk formulir ubah (panel dan app):
     * masa tampil bentuk isian formulir Jakarta agar bisa
     * dikirim balik apa adanya, plus bentuk tampil dan status.
     *
     * @return array<string, mixed>
     */
    public function detailPengumuman(Pengumuman $pengumuman): array
    {
        return [
            'id' => $pengumuman->id,
            'judul' => $pengumuman->judul,
            'isi' => $pengumuman->isi,
            'mulai_tampil_pada' => WaktuKonten::keFormulir(
                $pengumuman->mulai_tampil_pada,
            ),
            'berakhir_tampil_pada' => WaktuKonten::keFormulir(
                $pengumuman->berakhir_tampil_pada,
            ),
            'mulai_tampil_pada_tampil' => WaktuKonten::tampil(
                $pengumuman->mulai_tampil_pada,
            ),
            'berakhir_tampil_pada_tampil' => WaktuKonten::tampil(
                $pengumuman->berakhir_tampil_pada,
            ),
            'status_tampil' => $this->statusTampil($pengumuman),
        ];
    }

    /** @return array{pengumuman: Pengumuman, pesan: string} */
    public function buatPengumuman(User $user, Request $request): array
    {
        $pengumuman = Pengumuman::create($this->validasi($request));

        Audit::catat($user, 'pengumuman_dibuat', $pengumuman, array_map(
            fn ($nilai): array => [null, $nilai],
            $this->potretAudit($pengumuman),
        ));

        return [
            'pengumuman' => $pengumuman,
            'pesan' => "Pengumuman {$pengumuman->judul} berhasil ditambahkan.",
        ];
    }

    /** @return array{pengumuman: Pengumuman, pesan: string} */
    public function perbaruiPengumuman(
        User $user,
        Request $request,
        Pengumuman $pengumuman,
    ): array {
        $sebelum = $this->potretAudit($pengumuman);
        $pengumuman->update($this->validasi($request));

        $perubahan = [];
        foreach ($this->potretAudit($pengumuman->fresh()) as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($user, 'pengumuman_diubah', $pengumuman, $perubahan);
        }

        return [
            'pengumuman' => $pengumuman,
            'pesan' => "Pengumuman {$pengumuman->judul} berhasil diperbarui.",
        ];
    }

    /** Hapus pengumuman; mengembalikan pesan. */
    public function hapusPengumuman(User $user, Pengumuman $pengumuman): string
    {
        $judul = $pengumuman->judul;
        $potret = $this->potretAudit($pengumuman);
        $pengumuman->delete();
        Audit::catat($user, 'pengumuman_dihapus', $pengumuman, array_map(
            fn ($nilai): array => [$nilai, null],
            $potret,
        ));

        return "Pengumuman {$judul} berhasil dihapus.";
    }

    private function statusTampil(Pengumuman $pengumuman): string
    {
        if ($pengumuman->mulai_tampil_pada !== null
            && $pengumuman->mulai_tampil_pada->isFuture()) {
            return 'belum_tampil';
        }
        if ($pengumuman->berakhir_tampil_pada !== null
            && $pengumuman->berakhir_tampil_pada->isPast()) {
            return 'kedaluwarsa';
        }

        return 'aktif';
    }

    /** @return array<string, mixed> */
    private function validasi(Request $request): array
    {
        $data = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'isi' => ['required', 'string', 'max:20000'],
            'mulai_tampil_pada' => WaktuKonten::aturanFormulir(false),
            // Berakhir tepat saat mulai sah; sebelum mulai ditolak.
            // Aturan ini hanya mengikat bila kedua sisi diisi.
            'berakhir_tampil_pada' => [
                ...WaktuKonten::aturanFormulir(false),
                'after_or_equal:mulai_tampil_pada',
            ],
        ], [
            'judul.required' => 'Judul pengumuman wajib diisi.',
            'judul.max' => 'Judul pengumuman maksimal 200 karakter.',
            'isi.required' => 'Isi pengumuman wajib diisi.',
            'isi.max' => 'Isi pengumuman terlalu panjang.',
            'mulai_tampil_pada.date_format' => 'Mulai tampil tidak valid.',
            'berakhir_tampil_pada.date_format' => 'Berakhir tampil tidak valid.',
            'berakhir_tampil_pada.after_or_equal' => 'Berakhir tampil tidak boleh sebelum mulai tampil.',
        ]);

        $judul = trim($data['judul']);
        if ($judul === '') {
            throw ValidationException::withMessages([
                'judul' => 'Judul pengumuman wajib diisi.',
            ]);
        }
        $isi = trim($data['isi']);
        if ($isi === '') {
            throw ValidationException::withMessages([
                'isi' => 'Isi pengumuman wajib diisi.',
            ]);
        }

        return [
            'judul' => $judul,
            'isi' => $isi,
            'mulai_tampil_pada' => WaktuKonten::dariFormulir(
                $data['mulai_tampil_pada'] ?? null,
            ),
            'berakhir_tampil_pada' => WaktuKonten::dariFormulir(
                $data['berakhir_tampil_pada'] ?? null,
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function potretAudit(Pengumuman $pengumuman): array
    {
        return [
            'judul' => $pengumuman->judul,
            'isi' => $this->ringkasTeks($pengumuman->isi),
            'mulai_tampil_pada' => WaktuKonten::teksAudit(
                $pengumuman->mulai_tampil_pada,
            ),
            'berakhir_tampil_pada' => WaktuKonten::teksAudit(
                $pengumuman->berakhir_tampil_pada,
            ),
        ];
    }

    /**
     * Teks panjang tidak disalin utuh ke audit log; cukup panjang
     * dan sidik hash-nya sebagai bukti isi berubah.
     */
    private function ringkasTeks(?string $teks): ?string
    {
        if ($teks === null) {
            return null;
        }

        return mb_strlen($teks).' karakter (sha256: '
            .substr(hash('sha256', $teks), 0, 16).')';
    }
}
