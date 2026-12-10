<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Zona waktu konten website publik: Asia/Jakarta, mengikuti pola
 * WaktuSurat.
 *
 * Timestamp aplikasi tetap UTC (config/app.php tidak diubah, agar
 * perilaku modul lain tidak bergeser); kolom waktu konten
 * (artikel.diterbitkan_pada, agenda.mulai_pada/selesai_pada,
 * pengumuman.mulai_tampil_pada/berakhir_tampil_pada) menyimpan
 * instan UTC. Hanya batas formulir dan tampilan yang memakai jam
 * dinding Jakarta: isian datetime-local admin dibaca sebagai WIB
 * lalu disimpan UTC, dan nilai tersimpan ditampilkan kembali
 * sebagai jam WIB yang sama. Tanpa ini agenda pukul 19.30 WIB
 * tersimpan apa adanya lalu dibandingkan dengan now() UTC,
 * sehingga baru dianggap lampau pukul 02.30 WIB.
 *
 * Karena kolomnya UTC, perbandingan scope/status terhadap now()
 * (UTC) sudah membandingkan instan yang benar; yang diperbaiki di
 * sini adalah konversi masuk dan keluarnya.
 */
class WaktuKonten
{
    public const ZONA = WaktuSurat::ZONA;

    /**
     * Format isian datetime-local yang diterima: menit, atau detik
     * bila peramban mengirimnya. Format lain ditolak validasi agar
     * tidak ada tafsir tanggal longgar yang diam-diam bergeser.
     */
    public const FORMAT_FORMULIR = 'Y-m-d\TH:i,Y-m-d\TH:i:s';

    /**
     * Aturan validasi isian waktu formulir konten.
     *
     * @return list<string>
     */
    public static function aturanFormulir(bool $wajib): array
    {
        return [
            $wajib ? 'required' : 'nullable',
            'date_format:'.self::FORMAT_FORMULIR,
        ];
    }

    /**
     * Isian formulir (jam dinding Jakarta) menjadi instan UTC siap
     * simpan; kosong tetap kosong.
     */
    public static function dariFormulir(?string $nilai): ?Carbon
    {
        if ($nilai === null || trim($nilai) === '') {
            return null;
        }

        $format = strlen(trim($nilai)) > 16 ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i';

        return Carbon::createFromFormat($format, trim($nilai), self::ZONA)
            ->setTimezone('UTC');
    }

    /** Nilai tersimpan (UTC) menjadi isian datetime-local Jakarta. */
    public static function keFormulir(?DateTimeInterface $waktu): ?string
    {
        return $waktu === null
            ? null
            : WaktuSurat::keJakarta($waktu)->format('Y-m-d\TH:i');
    }

    /** Nilai tersimpan (UTC) menjadi teks daftar admin Jakarta. */
    public static function tampil(?DateTimeInterface $waktu): ?string
    {
        return $waktu === null
            ? null
            : WaktuSurat::keJakarta($waktu)->format('d/m/Y, H:i');
    }

    /**
     * Lencana tanggal ringkas beranda (v0.3.5): angka tanggal dan
     * bulan singkat Indonesia dari jam Jakarta, mis. 17 / Des.
     *
     * @return array{angka: string, bulan: string}|null
     */
    public static function lencana(?DateTimeInterface $waktu): ?array
    {
        if ($waktu === null) {
            return null;
        }

        $jakarta = WaktuSurat::keJakarta($waktu);
        $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        return [
            'angka' => $jakarta->format('j'),
            'bulan' => $bulan[(int) $jakarta->format('n') - 1],
        ];
    }

    /**
     * Nilai tersimpan (UTC) menjadi teks potret audit: jam dinding
     * Jakarta yang diisi admin, bukan jam UTC kolomnya.
     */
    public static function teksAudit(?DateTimeInterface $waktu): ?string
    {
        return $waktu === null
            ? null
            : WaktuSurat::keJakarta($waktu)->format('Y-m-d H:i:s');
    }
}
