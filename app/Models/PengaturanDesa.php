<?php

namespace App\Models;

use Database\Factories\PengaturanDesaFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use LogicException;

/**
 * Pengaturan desa satu baris (singleton). Selalu ambil lewat current();
 * nama aplikasi AwanDesa terpisah dari nama_desa di sini.
 */
class PengaturanDesa extends Model
{
    /** @use HasFactory<PengaturanDesaFactory> */
    use HasFactory;

    protected $table = 'pengaturan_desa';

    /** Pola nomor surat bawaan; penanda diganti saat surat diterbitkan. */
    public const POLA_NOMOR_SURAT_BAWAAN = '{kode}/{nomor_urut}/{kode_desa}/{bulan_romawi}/{tahun}';

    /** Penanda yang boleh dipakai di pola nomor surat. */
    public const PENANDA_NOMOR_SURAT = [
        'kode', 'nomor_urut', 'kode_desa', 'bulan_romawi', 'tahun',
    ];

    protected $attributes = [
        'pola_nomor_surat' => self::POLA_NOMOR_SURAT_BAWAAN,
    ];

    protected $fillable = [
        'nama_desa',
        'kecamatan',
        'kabupaten',
        'provinsi',
        'kode_wilayah',
        'alamat',
        'telepon',
        'email',
        'jam_layanan',
        'website',
        'kode_pos',
        'kode_desa_singkat',
        'pola_nomor_surat',
        'logo_path',
        'nama_kepala_desa',
        'sambutan_kepala_desa',
        'turnstile_site_key',
        'turnstile_secret_key',
        'foto_sampul_beranda_path',
        'terpasang_at',
        'versi_terpasang',
    ];

    protected static function booted(): void
    {
        static::creating(function (): void {
            if (static::query()->exists()) {
                throw new LogicException(
                    'Pengaturan desa hanya boleh satu baris; gunakan PengaturanDesa::current().'
                );
            }
        });
    }

    /**
     * Baris pengaturan desa; dibuat kosong bila belum ada (sebelum
     * wizard pemasangan mengisi identitas desa).
     */
    public static function current(): self
    {
        $pengaturan = static::query()->first();

        if ($pengaturan !== null) {
            return $pengaturan;
        }

        try {
            return static::query()->create();
        } catch (QueryException|LogicException $e) {
            // Kalah race: request lain membuat barisnya lebih dulu, lalu
            // guard model atau constraint unik kolom kunci menolak insert
            // kita. Ambil baris pemenang; kalau tetap tidak ada, errornya
            // bukan race.
            return static::query()->first() ?? throw $e;
        }
    }

    /**
     * Kode desa singkat awal dari nama desa, misalnya "Sukamaju"
     * menjadi "Ds-Sukamaju" dan "Suka Maju" menjadi "Ds-SukaMaju".
     * Dipakai saat pengaturan pertama disimpan dan kode belum diisi;
     * sesudah itu kode dapat diubah admin dan tidak mengikuti nama.
     * Batas gabungan 17 karakter agar totalnya pas kolom 20
     * ("Ds-" + 17) dan nama seperti "Persemakmuran" (13) tidak
     * terpotong menjadi "Ds-Persemakmura" seperti batas lama 12.
     */
    public static function kodeDesaSingkatDariNama(string $namaDesa): string
    {
        $kata = preg_split('/[^A-Za-z0-9]+/', trim($namaDesa)) ?: [];
        $gabung = '';
        foreach ($kata as $satu) {
            if ($satu !== '') {
                $gabung .= ucfirst(strtolower($satu));
            }
        }
        $gabung = substr($gabung, 0, 17);

        return 'Ds-'.($gabung !== '' ? $gabung : 'Desa');
    }

    /** Secret Turnstile tidak pernah ikut serialisasi model. */
    protected $hidden = [
        'turnstile_secret_key',
    ];

    /** Captcha aktif hanya bila site key dan secret key sama-sama terisi. */
    public function turnstileAktif(): bool
    {
        return filled(trim((string) $this->turnstile_site_key))
            && $this->turnstileSecretTerisi();
    }

    /** Apakah secret tersimpan (tanpa mendekripsinya). */
    public function turnstileSecretTerisi(): bool
    {
        $mentah = $this->attributes['turnstile_secret_key'] ?? null;

        return is_string($mentah) && trim($mentah) !== '';
    }

    /**
     * Secret Turnstile terdekripsi, atau null bila kosong/tidak dapat
     * didekripsi (mis. APP_KEY berganti setelah restore). Pemanggil
     * wajib fail-closed pada null saat captcha aktif, bukan meledak.
     */
    public function turnstileSecret(): ?string
    {
        if (! $this->turnstileSecretTerisi()) {
            return null;
        }

        try {
            $secret = $this->turnstile_secret_key;
        } catch (DecryptException) {
            return null;
        }

        return is_string($secret) && trim($secret) !== '' ? trim($secret) : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'terpasang_at' => 'datetime',
            'versi' => 'integer',
            // Terenkripsi APP_KEY saat disimpan; tidak pernah dikirim
            // ke frontend (lihat $hidden dan controller pengaturan).
            'turnstile_secret_key' => 'encrypted',
        ];
    }
}
