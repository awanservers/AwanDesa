<?php

namespace App\Services;

use App\Models\Agenda;
use App\Models\User;
use App\Support\Audit;
use App\Support\WaktuKonten;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Logika agenda kegiatan desa yang dipakai bersama panel web dan
 * API Android (kontrak §5.6): daftar, detail formulir, validasi,
 * status mendatang/lampau, dan audit hanya ada di sini agar kedua
 * jalur tidak menyimpang. Izin per aksi tetap dicek pemanggil
 * (rute panel can:..., rute API izin.api:...).
 *
 * Waktu selesai boleh kosong (agenda sesaat); bila diisi tidak
 * boleh sebelum waktu mulai. Isian waktu adalah jam dinding
 * Jakarta, disimpan UTC (WaktuKonten).
 */
class KontenAgendaService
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
    public function daftarAgenda(): array
    {
        // Kolom waktu tersimpan UTC; now() UTC membandingkan
        // instannya, tampilan dikembalikan ke jam Jakarta.
        $sekarang = now('UTC');

        return Agenda::query()
            ->orderByDesc('mulai_pada')->orderByDesc('id')
            ->get()
            ->map(fn (Agenda $a): array => $this->barisAgenda($a, $sekarang))
            ->all();
    }

    /** @return array<string, mixed> */
    public function barisAgenda(Agenda $agenda, ?CarbonInterface $sekarang = null): array
    {
        $sekarang ??= now('UTC');

        return [
            'id' => $agenda->id,
            'judul' => $agenda->judul,
            'mulai_pada' => WaktuKonten::tampil($agenda->mulai_pada),
            'selesai_pada' => WaktuKonten::tampil($agenda->selesai_pada),
            'lokasi' => $agenda->lokasi,
            'keterangan' => $agenda->keterangan,
            // Sama dengan scope mendatang(): tanpa selesai,
            // agenda lampau begitu waktu mulainya lewat.
            'mendatang' => $agenda->mulai_pada->greaterThanOrEqualTo($sekarang)
                || ($agenda->selesai_pada !== null
                    && $agenda->selesai_pada->greaterThanOrEqualTo($sekarang)),
        ];
    }

    /**
     * Detail agenda untuk formulir ubah (panel dan app): waktu
     * bentuk isian formulir Jakarta agar bisa dikirim balik apa
     * adanya, plus bentuk tampil dan status mendatang.
     *
     * @return array<string, mixed>
     */
    public function detailAgenda(Agenda $agenda): array
    {
        return [
            'id' => $agenda->id,
            'judul' => $agenda->judul,
            'mulai_pada' => WaktuKonten::keFormulir($agenda->mulai_pada),
            'selesai_pada' => WaktuKonten::keFormulir($agenda->selesai_pada),
            'mulai_pada_tampil' => WaktuKonten::tampil($agenda->mulai_pada),
            'selesai_pada_tampil' => WaktuKonten::tampil($agenda->selesai_pada),
            'lokasi' => $agenda->lokasi,
            'keterangan' => $agenda->keterangan,
            'mendatang' => $this->barisAgenda($agenda)['mendatang'],
        ];
    }

    /** @return array{agenda: Agenda, pesan: string} */
    public function buatAgenda(User $user, Request $request): array
    {
        $agenda = Agenda::create($this->validasi($request));

        Audit::catat($user, 'agenda_dibuat', $agenda, array_map(
            fn ($nilai): array => [null, $nilai],
            $this->potretAudit($agenda),
        ));

        return [
            'agenda' => $agenda,
            'pesan' => "Agenda {$agenda->judul} berhasil ditambahkan.",
        ];
    }

    /** @return array{agenda: Agenda, pesan: string} */
    public function perbaruiAgenda(User $user, Request $request, Agenda $agenda): array
    {
        $sebelum = $this->potretAudit($agenda);
        $agenda->update($this->validasi($request));

        $perubahan = [];
        foreach ($this->potretAudit($agenda->fresh()) as $kolom => $nilai) {
            if ($sebelum[$kolom] !== $nilai) {
                $perubahan[$kolom] = [$sebelum[$kolom], $nilai];
            }
        }
        if ($perubahan !== []) {
            Audit::catat($user, 'agenda_diubah', $agenda, $perubahan);
        }

        return [
            'agenda' => $agenda,
            'pesan' => "Agenda {$agenda->judul} berhasil diperbarui.",
        ];
    }

    /** Hapus agenda; mengembalikan pesan. */
    public function hapusAgenda(User $user, Agenda $agenda): string
    {
        $judul = $agenda->judul;
        $potret = $this->potretAudit($agenda);
        $agenda->delete();
        Audit::catat($user, 'agenda_dihapus', $agenda, array_map(
            fn ($nilai): array => [$nilai, null],
            $potret,
        ));

        return "Agenda {$judul} berhasil dihapus.";
    }

    /** @return array<string, mixed> */
    private function validasi(Request $request): array
    {
        $data = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'mulai_pada' => WaktuKonten::aturanFormulir(true),
            // Selesai tepat saat mulai sah; sebelum mulai ditolak.
            'selesai_pada' => [...WaktuKonten::aturanFormulir(false), 'after_or_equal:mulai_pada'],
            'lokasi' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:5000'],
        ], [
            'judul.required' => 'Judul agenda wajib diisi.',
            'judul.max' => 'Judul agenda maksimal 200 karakter.',
            'mulai_pada.required' => 'Waktu mulai wajib diisi.',
            'mulai_pada.date_format' => 'Waktu mulai tidak valid.',
            'selesai_pada.date_format' => 'Waktu selesai tidak valid.',
            'selesai_pada.after_or_equal' => 'Waktu selesai tidak boleh sebelum waktu mulai.',
            'lokasi.max' => 'Lokasi maksimal 255 karakter.',
            'keterangan.max' => 'Keterangan maksimal 5000 karakter.',
        ]);

        $judul = trim($data['judul']);
        if ($judul === '') {
            throw ValidationException::withMessages([
                'judul' => 'Judul agenda wajib diisi.',
            ]);
        }

        return [
            'judul' => $judul,
            'mulai_pada' => WaktuKonten::dariFormulir($data['mulai_pada']),
            'selesai_pada' => WaktuKonten::dariFormulir(
                $data['selesai_pada'] ?? null,
            ),
            'lokasi' => $this->teksOpsional($data['lokasi'] ?? null),
            'keterangan' => $this->teksOpsional($data['keterangan'] ?? null),
        ];
    }

    /** @return array<string, mixed> */
    private function potretAudit(Agenda $agenda): array
    {
        return [
            'judul' => $agenda->judul,
            'mulai_pada' => WaktuKonten::teksAudit($agenda->mulai_pada),
            'selesai_pada' => WaktuKonten::teksAudit($agenda->selesai_pada),
            'lokasi' => $agenda->lokasi,
            'keterangan' => $this->ringkasTeks($agenda->keterangan),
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

    /** Teks isian form: dipangkas, kosong menjadi null. */
    private function teksOpsional(mixed $nilai): ?string
    {
        $teks = is_string($nilai) ? trim($nilai) : null;

        return $teks === '' ? null : $teks;
    }
}
