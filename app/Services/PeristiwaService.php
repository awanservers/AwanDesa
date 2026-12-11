<?php

namespace App\Services;

use App\Models\Dusun;
use App\Models\KategoriReferensi as Kategori;
use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\PeristiwaPenduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Support\Audit;
use App\Support\OpsiWilayah;
use App\Support\TautanPerangkat;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan peristiwa penduduk: lahir, meninggal, pindah datang,
 * pindah keluar, dan perubahan data penting.
 *
 * Status aktif penduduk hanya berubah lewat peristiwa ini, sehingga
 * statistik penduduk aktif selalu punya dasar riwayat. Semua mutasi
 * berjalan dalam satu transaksi bersama auditnya, dengan urutan kunci
 * baris penduduk (urut id) lalu baris keluarga (urut id) dan
 * pengulangan saat deadlock, sama seperti jalur penduduk/keluarga.
 */
class PeristiwaService
{
    /** Kolom yang boleh diubah lewat peristiwa perubahan data. */
    private const KOLOM_PERUBAHAN = [
        'nama', 'nik', 'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir',
        'agama_id', 'pendidikan_id', 'pekerjaan_id', 'status_perkawinan_id',
        'hubungan_keluarga_id', 'status_domisili_id', 'golongan_darah_id',
        'disabilitas_id', 'dusun_id', 'rw_id', 'rt_id', 'alamat',
        'domisili_luar', 'punya_ktp', 'punya_kk', 'nama_ayah', 'nama_ibu',
        'telepon',
    ];

    private const KATEGORI = [
        'agama_id' => 'agama', 'pendidikan_id' => 'pendidikan',
        'pekerjaan_id' => 'pekerjaan',
        'status_perkawinan_id' => 'status_perkawinan',
        'hubungan_keluarga_id' => 'hubungan_keluarga',
        'status_domisili_id' => 'status_domisili',
        'golongan_darah_id' => 'golongan_darah',
        'disabilitas_id' => 'disabilitas',
    ];

    /**
     * Validasi masukan catat peristiwa dari formulir panel dan API
     * Android: satu aturan agar keduanya tidak menyimpang.
     *
     * @return array{jenis: string, tanggal: string, data: array<string, mixed>}
     */
    public function validasiMasukanCatat(Request $request): array
    {
        $valid = $request->validate([
            'jenis' => ['required', Rule::in(PeristiwaPenduduk::JENIS)],
            'tanggal' => ['required', 'date'],
            'versi' => ['required', 'integer'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'tujuan' => ['nullable', 'string', 'max:255'],
            'asal' => ['nullable', 'string', 'max:255'],
            'sebab' => ['nullable', 'string', 'max:255'],
            'kepala_pengganti_id' => ['nullable', 'integer'],
            'keluarga_id' => ['nullable', 'integer'],
            'dusun_id' => ['nullable', 'integer'],
            'rw_id' => ['nullable', 'integer'],
            'rt_id' => ['nullable', 'integer'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'domisili_luar' => ['nullable', 'boolean'],
            'perubahan' => ['nullable', 'array'],
            'perubahan_kolom' => ['nullable', 'string', 'max:40'],
            'perubahan_nilai' => ['nullable', 'string', 'max:500'],
        ], [
            'jenis.required' => 'Jenis peristiwa wajib dipilih.',
            'tanggal.required' => 'Tanggal peristiwa wajib diisi.',
            'versi.required' => 'Versi data wajib disertakan.',
        ]);

        $data = $this->saringMasukan($valid);
        unset($data['jenis'], $data['tanggal']);
        // Formulir perubahan data mengirim satu kolom dan nilai baru.
        if (! empty($valid['perubahan_kolom'])) {
            $data['perubahan'] = [
                $valid['perubahan_kolom'] => $valid['perubahan_nilai'] ?? '',
            ];
        }
        unset($data['perubahan_kolom'], $data['perubahan_nilai']);
        $data['user'] = $request->user();

        return [
            'jenis' => $valid['jenis'],
            'tanggal' => $valid['tanggal'],
            'data' => $data,
        ];
    }

    /**
     * Validasi masukan koreksi peristiwa (panel dan API sama).
     *
     * @return array{data: array<string, mixed>, alasan: string}
     */
    public function validasiMasukanKoreksi(Request $request): array
    {
        $valid = $request->validate([
            'alasan_koreksi' => ['required', 'string', 'min:3', 'max:255'],
            'tanggal' => ['nullable', 'date'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'dibatalkan' => ['nullable', 'boolean'],
            'versi' => ['required', 'integer'],
        ], [
            'versi.required' => 'Versi riwayat wajib disertakan.',
            'alasan_koreksi.required' => 'Alasan koreksi wajib diisi.',
            'alasan_koreksi.min' => 'Alasan koreksi minimal 3 karakter.',
        ]);

        return [
            'data' => $this->saringMasukan($valid),
            'alasan' => $valid['alasan_koreksi'],
        ];
    }

    /**
     * Buang nilai kosong tanpa membuang false (mis. dibatalkan=false
     * atau domisili_luar=false harus tetap sampai ke layanan).
     *
     * @param  array<string, mixed>  $valid
     * @return array<string, mixed>
     */
    private function saringMasukan(array $valid): array
    {
        return array_filter(
            array_map(fn ($nilai) => $nilai === '' ? null : $nilai, $valid),
            fn ($nilai) => $nilai !== null,
        );
    }

    /**
     * Catat satu peristiwa dan terapkan akibatnya pada status aktif,
     * keluarga, dan kepala keluarga.
     *
     * $data yang dikenal: user (pencatat untuk audit; bawaan pengguna
     * login), versi (kunci optimistis penduduk), keterangan, tujuan
     * (pindah keluar, wajib), asal (pindah datang), sebab (meninggal),
     * kepala_pengganti_id (meninggal/pindah keluar kepala keluarga),
     * keluarga_id/dusun_id/rw_id/rt_id/alamat/domisili_luar (domisili
     * baru pindah datang), perubahan (peta kolom => nilai baru untuk
     * perubahan data, wajib beserta keterangan alasannya), awal
     * (peristiwa pertama saat penduduk baru dibuat: lahir atau pindah
     * datang dari status aktif, hanya bila riwayat masih kosong).
     *
     * @param  array<string, mixed>  $data
     */
    public function catat(Penduduk $p, string $jenis, Carbon $tanggal, array $data): PeristiwaPenduduk
    {
        if (! in_array($jenis, PeristiwaPenduduk::JENIS, true)) {
            $this->gagal('jenis', 'Jenis peristiwa tidak dikenal.');
        }
        $user = $data['user'] ?? auth()->user();
        $awal = ! empty($data['awal']);
        unset($data['user'], $data['awal']);
        $tanggal = $tanggal->copy()->startOfDay();

        return DB::transaction(function () use ($p, $jenis, $tanggal, $data, $user, $awal): PeristiwaPenduduk {
            $penggantiId = isset($data['kepala_pengganti_id'])
                ? (int) $data['kepala_pengganti_id'] : null;
            $pendudukTerkunci = $this->kunciPenduduk(
                array_filter([$p->id, $penggantiId]),
            );
            $terkunci = $pendudukTerkunci->get($p->id)
                ?? $this->gagal('penduduk', 'Data penduduk tidak ditemukan.');
            if (isset($data['versi']) && (int) $data['versi'] !== $terkunci->versi) {
                $this->gagal('versi', 'Data ini sudah diubah pengguna lain. Muat ulang halaman untuk melihat data terbaru.');
            }

            $keluargaTerkunci = $this->kunciKeluargaTerkait($terkunci, $data);
            $keluargaKepala = $keluargaTerkunci
                ->firstWhere('kepala_keluarga_id', $terkunci->id);

            if ($awal) {
                $this->pastikanPeristiwaAwal($terkunci, $jenis);
            }
            $this->pastikanTanggal($terkunci, $jenis, $tanggal);
            $this->pastikanTransisi($terkunci, $jenis, $awal);

            $statusLama = $terkunci->status_aktif;
            $rincian = $awal ? ['awal' => true] : [];
            $privat = [];
            $keterangan = isset($data['keterangan'])
                ? trim((string) $data['keterangan']) : null;

            switch ($jenis) {
                case 'lahir':
                    break;
                case 'meninggal':
                    $terkunci->status_aktif = 'meninggal';
                    if (! empty($data['sebab'])) {
                        $rincian['sebab'] = trim((string) $data['sebab']);
                    }
                    break;
                case 'pindah_keluar':
                    $tujuan = trim((string) ($data['tujuan'] ?? ''));
                    if ($tujuan === '') {
                        $this->gagal('tujuan', 'Tujuan pindah wajib diisi.');
                    }
                    $rincian['tujuan'] = $tujuan;
                    $terkunci->status_aktif = 'pindah';
                    break;
                case 'pindah_datang':
                    // Satu-satunya jalan pengaktifan kembali.
                    $terkunci->status_aktif = 'aktif';
                    if (! empty($data['asal'])) {
                        $rincian['asal'] = trim((string) $data['asal']);
                    }
                    $privat['domisili'] = $this->terapkanDomisiliBaru(
                        $terkunci, $data, $keluargaTerkunci,
                    );
                    // Selisih terbaca ikut tampil di riwayat; nilai
                    // asli (id keluarga/wilayah) tetap hanya privat.
                    $selisihDomisili = $this->selisihDomisiliTampil(
                        $privat['domisili'], $keluargaTerkunci,
                    );
                    if ($selisihDomisili !== []) {
                        $rincian['domisili'] = $selisihDomisili;
                    }
                    break;
                case 'perubahan_data':
                    if ($keterangan === null || $keterangan === '') {
                        $this->gagal('keterangan', 'Alasan perubahan data wajib diisi.');
                    }
                    $hasil = $this->terapkanPerubahan(
                        $terkunci, $data['perubahan'] ?? null, $tanggal,
                    );
                    $rincian['perubahan'] = $hasil['selisih'];
                    $privat['perubahan'] = [
                        'lama' => $hasil['lama'], 'baru' => $hasil['baru'],
                    ];
                    if (isset($hasil['baru']['tanggal_lahir'])) {
                        $this->selaraskanPeristiwaLahir(
                            $terkunci, $hasil['baru']['tanggal_lahir'], $user,
                        );
                    }
                    break;
            }

            if ($penggantiId !== null && $keluargaKepala === null) {
                $this->gagal('kepala_pengganti_id', 'Penduduk ini bukan kepala keluarga, jadi tidak perlu kepala pengganti.');
            }
            if ($keluargaKepala !== null
                && in_array($jenis, ['meninggal', 'pindah_keluar'], true)) {
                $rincian += $this->tanganiKepalaKeluar(
                    $keluargaKepala, $terkunci, $penggantiId,
                    $pendudukTerkunci, $tanggal, $user,
                );
            }

            $terkunci->versi = $terkunci->versi + 1;
            $terkunci->save();

            $peristiwa = PeristiwaPenduduk::create([
                'penduduk_id' => $terkunci->id,
                'keluarga_id' => $terkunci->keluarga_id,
                'jenis' => $jenis,
                'tanggal' => $tanggal->format('Y-m-d'),
                'keterangan' => $keterangan === '' ? null : $keterangan,
                'data' => $rincian === [] ? null : $rincian,
                'data_privat' => $privat === [] ? null : $privat,
                'dicatat_oleh' => $user?->id,
                'versi' => 1,
            ]);

            if ($user instanceof User) {
                Audit::catat($user, 'peristiwa_dicatat', $terkunci, [
                    'jenis' => [null, $jenis],
                    'tanggal' => [null, $tanggal->format('Y-m-d')],
                    'status_aktif' => [$statusLama, $terkunci->status_aktif],
                    'keterangan' => [null, $keterangan],
                    'rincian' => [null, $rincian],
                ]);
            }

            // Perangkat aktif tidak boleh tertaut penduduk yang sudah
            // meninggal atau pindah keluar; tautannya dilepas dan
            // tercatat di audit dalam transaksi yang sama.
            if ($terkunci->status_aktif !== 'aktif') {
                TautanPerangkat::lepasPenduduk(
                    $user instanceof User ? $user : null,
                    $terkunci,
                    $terkunci->status_aktif === 'meninggal'
                        ? 'Penduduk tercatat meninggal.'
                        : 'Penduduk tercatat pindah keluar.',
                );
            }

            return $peristiwa;
        }, 3);
    }

    /**
     * Koreksi riwayat yang salah catat. Baris tidak pernah dihapus:
     * tanggal/keterangan dapat diperbaiki, atau peristiwa dibatalkan,
     * selalu dengan alasan dan audit. Pembatalan menghitung ulang
     * status aktif dari riwayat yang masih berlaku dan memulihkan
     * kepala keluarga bila keluarga masih tanpa kepala.
     *
     * @param  array<string, mixed>  $data  tanggal, keterangan,
     *                                      dibatalkan, versi
     */
    public function koreksi(PeristiwaPenduduk $peristiwa, array $data, string $alasan, ?User $user = null): PeristiwaPenduduk
    {
        $alasan = trim($alasan);
        if (mb_strlen($alasan) < 3) {
            $this->gagal('alasan_koreksi', 'Alasan koreksi wajib diisi, minimal 3 karakter.');
        }
        $user ??= auth()->user();

        return DB::transaction(function () use ($peristiwa, $data, $alasan, $user): PeristiwaPenduduk {
            $terkunci = Penduduk::query()->whereKey($peristiwa->penduduk_id)
                ->lockForUpdate()->firstOrFail();
            $keluargaTerkunci = $this->kunciKeluargaTerkait($terkunci, [
                'keluarga_id' => array_filter([
                    $peristiwa->keluarga_id,
                    $peristiwa->data_privat['domisili']['baru']['keluarga_id'] ?? null,
                ]),
            ]);
            $baris = PeristiwaPenduduk::query()->whereKey($peristiwa->id)
                ->lockForUpdate()->firstOrFail();
            if (! isset($data['versi'])) {
                $this->gagal('versi', 'Versi riwayat wajib disertakan.');
            }
            if ((int) $data['versi'] !== $baris->versi) {
                $this->gagal('versi', 'Riwayat ini sudah dikoreksi pengguna lain. Muat ulang halaman.');
            }
            if ($baris->dibatalkan_pada !== null) {
                $this->gagal('peristiwa', 'Peristiwa yang sudah dibatalkan tidak dapat dikoreksi lagi.');
            }

            $sebelum = [
                'tanggal' => $baris->tanggal->format('Y-m-d'),
                'keterangan' => $baris->keterangan,
                'dibatalkan' => false,
            ];

            if (isset($data['tanggal'])) {
                $tanggalBaru = Carbon::parse((string) $data['tanggal'])->startOfDay();
                $this->pastikanTanggalKoreksi($terkunci, $baris, $tanggalBaru);
                // Tanda tanpa kepala mengikuti tanggal peristiwa yang
                // menyebabkannya, selama kepala belum diganti.
                $keluarga = $baris->keluarga_id !== null
                    ? $keluargaTerkunci->get($baris->keluarga_id) : null;
                if ($keluarga !== null && $keluarga->kepala_keluarga_id === null
                    && $keluarga->tanpa_kepala_sejak?->format('Y-m-d') === $sebelum['tanggal']) {
                    $keluarga->tanpa_kepala_sejak = $tanggalBaru->format('Y-m-d');
                    $keluarga->versi = $keluarga->versi + 1;
                    $keluarga->save();
                }
                $baris->tanggal = $tanggalBaru->format('Y-m-d');
            }
            if (array_key_exists('keterangan', $data)) {
                $baris->keterangan = trim((string) $data['keterangan']) ?: null;
            }

            $statusLama = $terkunci->status_aktif;
            if (! empty($data['dibatalkan'])) {
                if (! empty($baris->data['awal'])) {
                    $this->gagal('peristiwa', 'Peristiwa awal pencatatan penduduk tidak dapat dibatalkan. Koreksi tanggal atau keterangannya, atau catat peristiwa berikutnya.');
                }
                $this->pastikanUrutanTanpa($terkunci, $baris);
                $dipulihkan = $this->pulihkanKeadaan($terkunci, $baris, $keluargaTerkunci, $user);
                $baris->dibatalkan_pada = now();
                $baris->save();
                $terkunci->status_aktif = $this->statusDariRiwayat($terkunci->id);
                $this->pulihkanKepala($terkunci, $baris, $keluargaTerkunci, $user);
                if ($dipulihkan || $terkunci->status_aktif !== $statusLama) {
                    $terkunci->versi = $terkunci->versi + 1;
                    $terkunci->save();
                }
            }

            $baris->alasan_koreksi = $alasan;
            $baris->dikoreksi_oleh = $user?->id;
            $baris->dikoreksi_pada = now();
            $baris->versi = $baris->versi + 1;
            $baris->save();

            if ($user instanceof User) {
                Audit::catat($user, 'peristiwa_dikoreksi', $terkunci, [
                    'peristiwa_id' => [null, $baris->id],
                    'jenis' => [null, $baris->jenis],
                    'tanggal' => [$sebelum['tanggal'], $baris->tanggal->format('Y-m-d')],
                    'keterangan' => [$sebelum['keterangan'], $baris->keterangan],
                    'dibatalkan' => [false, $baris->dibatalkan_pada !== null],
                    'status_aktif' => [$statusLama, $terkunci->status_aktif],
                    'alasan_koreksi' => [null, $alasan],
                ]);
            }

            // Koreksi juga dapat membuat penduduk tidak aktif lagi;
            // tautan perangkat aktif dilepas seperti peristiwa biasa.
            if ($terkunci->status_aktif !== 'aktif') {
                TautanPerangkat::lepasPenduduk(
                    $user instanceof User ? $user : null,
                    $terkunci,
                    'Status penduduk menjadi tidak aktif setelah koreksi peristiwa.',
                );
            }

            return $baris->fresh();
        }, 3);
    }

    /** @param  list<int>  $ids
     *  @return Collection<int, Penduduk> */
    private function kunciPenduduk(array $ids): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return Penduduk::query()->whereIn('id', $ids)
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * Kunci keluarga penduduk, keluarga yang dikepalainya, dan keluarga
     * tujuan bila ada; selalu setelah baris penduduk dan urut id.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, Keluarga>
     */
    private function kunciKeluargaTerkait(Penduduk $terkunci, array $data): Collection
    {
        return Keluarga::query()
            ->where(function ($q) use ($terkunci, $data): void {
                $q->where('kepala_keluarga_id', $terkunci->id);
                if ($terkunci->keluarga_id !== null) {
                    $q->orWhere('id', $terkunci->keluarga_id);
                }
                foreach ((array) ($data['keluarga_id'] ?? []) as $keluargaId) {
                    if (! empty($keluargaId)) {
                        $q->orWhere('id', (int) $keluargaId);
                    }
                }
            })
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function pastikanTanggal(Penduduk $p, string $jenis, Carbon $tanggal): void
    {
        if ($tanggal->gt(now()->startOfDay())) {
            $this->gagal('tanggal', 'Tanggal peristiwa tidak boleh di masa depan.');
        }
        if ($tanggal->lt($p->tanggal_lahir->copy()->startOfDay())) {
            $this->gagal('tanggal', 'Tanggal peristiwa tidak boleh sebelum tanggal lahir penduduk.');
        }
        if ($jenis === 'lahir') {
            if (! $tanggal->equalTo($p->tanggal_lahir->copy()->startOfDay())) {
                $this->gagal('tanggal', 'Tanggal peristiwa lahir harus sama dengan tanggal lahir penduduk.');
            }
            $sudahAda = PeristiwaPenduduk::query()
                ->where('penduduk_id', $p->id)->where('jenis', 'lahir')
                ->whereNull('dibatalkan_pada')->exists();
            if ($sudahAda) {
                $this->gagal('jenis', 'Peristiwa lahir penduduk ini sudah tercatat.');
            }

            return;
        }
        // Kronologis: peristiwa baru tidak boleh mendahului riwayat
        // terakhir; kesalahan tanggal lama diperbaiki lewat koreksi.
        $terakhir = PeristiwaPenduduk::query()
            ->where('penduduk_id', $p->id)->whereNull('dibatalkan_pada')
            ->orderByDesc('tanggal')->orderByDesc('id')->first();
        if ($terakhir !== null && $tanggal->lt($terakhir->tanggal->copy()->startOfDay())) {
            $this->gagal('tanggal', 'Tanggal peristiwa tidak boleh sebelum peristiwa terakhir ('.$terakhir->tanggal->format('d-m-Y').'). Gunakan koreksi bila riwayat lama yang salah.');
        }
    }

    /** Peristiwa awal hanya lahir/pindah datang dan riwayat masih kosong. */
    private function pastikanPeristiwaAwal(Penduduk $p, string $jenis): void
    {
        if (! in_array($jenis, ['lahir', 'pindah_datang'], true)
            || $p->status_aktif !== 'aktif'
            || PeristiwaPenduduk::query()->where('penduduk_id', $p->id)
                ->whereNull('dibatalkan_pada')->exists()) {
            $this->gagal('jenis', 'Peristiwa awal hanya untuk penduduk baru yang dicatat lewat kelahiran atau pindah datang.');
        }
    }

    private function pastikanTransisi(Penduduk $p, string $jenis, bool $awal = false): void
    {
        if ($awal && $jenis === 'pindah_datang') {
            // Penduduk baru hasil pindah datang langsung aktif; ia
            // belum pernah tercatat pindah keluar dari desa ini.
            return;
        }
        $boleh = match ($p->status_aktif) {
            'aktif' => ['lahir', 'meninggal', 'pindah_keluar', 'perubahan_data'],
            'pindah' => ['pindah_datang', 'meninggal', 'perubahan_data'],
            default => [],
        };
        if (in_array($jenis, $boleh, true)) {
            return;
        }
        $pesan = match (true) {
            $p->status_aktif === 'meninggal' => 'Penduduk sudah tercatat meninggal. Peristiwa baru tidak dapat dicatat; gunakan koreksi bila catatan meninggal keliru.',
            $jenis === 'pindah_datang' => 'Penduduk masih aktif di desa ini, jadi pindah datang tidak dapat dicatat.',
            $jenis === 'pindah_keluar' => 'Penduduk sudah tercatat pindah keluar.',
            default => 'Peristiwa ini tidak sesuai dengan status penduduk saat ini.',
        };
        $this->gagal('jenis', $pesan);
    }

    /**
     * Kepala keluarga meninggal/pindah: ganti kepala bila pengganti
     * ditunjuk, atau tandai keluarga tanpa kepala sejak tanggal
     * peristiwa. Tidak pernah diam-diam.
     *
     * @param  Collection<int, Penduduk>  $pendudukTerkunci
     * @return array<string, mixed>
     */
    private function tanganiKepalaKeluar(
        Keluarga $keluarga, Penduduk $kepala, ?int $penggantiId,
        Collection $pendudukTerkunci,
        Carbon $tanggal, mixed $user,
    ): array {
        $sebelum = $keluarga->kepala_keluarga_id;
        if ($penggantiId !== null) {
            $pengganti = $pendudukTerkunci->get($penggantiId);
            if ($pengganti === null || $pengganti->id === $kepala->id
                || $pengganti->keluarga_id !== $keluarga->id
                || $pengganti->status_aktif !== 'aktif') {
                $this->gagal('kepala_pengganti_id', 'Kepala pengganti harus anggota aktif keluarga ini.');
            }
            $keluarga->kepala_keluarga_id = $pengganti->id;
            $keluarga->tanpa_kepala_sejak = null;
            $rincian = ['kepala_pengganti_id' => $pengganti->id];
        } else {
            $keluarga->kepala_keluarga_id = null;
            $keluarga->tanpa_kepala_sejak = $tanggal->format('Y-m-d');
            $rincian = ['tanpa_kepala_sejak' => $tanggal->format('Y-m-d')];
        }
        $keluarga->versi = $keluarga->versi + 1;
        $keluarga->save();

        if ($user instanceof User) {
            Audit::catat($user, 'keluarga_diubah', $keluarga, [
                'kepala_keluarga_id' => [$sebelum, $keluarga->kepala_keluarga_id],
                'tanpa_kepala_sejak' => [null, $keluarga->tanpa_kepala_sejak?->format('Y-m-d')],
            ]);
        }

        return $rincian;
    }

    /**
     * Domisili baru saat pindah datang: keluarga dan/atau wilayah.
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Keluarga>  $keluargaTerkunci
     */
    /**
     * @return array{lama: array<string, mixed>, baru: array<string, mixed>}
     */
    private function terapkanDomisiliBaru(
        Penduduk $p, array $data,
        Collection $keluargaTerkunci,
    ): array {
        $lama = [];
        $baru = [];
        $catat = function (string $kolom) use ($p, &$lama): void {
            $lama[$kolom] = $p->{$kolom};
        };
        if (array_key_exists('keluarga_id', $data)) {
            $catat('keluarga_id');
            $keluargaId = $data['keluarga_id'] === null
                ? null : (int) $data['keluarga_id'];
            if ($keluargaId !== null && ! $keluargaTerkunci->has($keluargaId)) {
                $this->gagal('keluarga_id', 'Keluarga tujuan tidak ditemukan.');
            }
            $p->keluarga_id = $keluargaId;
        }
        foreach (['dusun_id', 'rw_id', 'rt_id'] as $kolom) {
            if (isset($data[$kolom])) {
                $catat($kolom);
                $p->{$kolom} = (int) $data[$kolom];
            }
        }
        if (isset($data['dusun_id']) || isset($data['rw_id']) || isset($data['rt_id'])) {
            OpsiWilayah::pastikanHierarki($p->dusun_id, $p->rw_id, $p->rt_id, true);
        }
        if (array_key_exists('alamat', $data)) {
            $catat('alamat');
            $p->alamat = trim((string) $data['alamat']) ?: null;
        }
        if (array_key_exists('domisili_luar', $data)) {
            $catat('domisili_luar');
            $p->domisili_luar = (bool) $data['domisili_luar'];
        }
        foreach (array_keys($lama) as $kolom) {
            $baru[$kolom] = $p->{$kolom};
        }

        return ['lama' => $lama, 'baru' => $baru];
    }

    /**
     * Selisih domisili/KK pindah datang untuk riwayat tampil: hanya
     * kolom yang berubah, keluarga terbaca label kepala dan nomor KK
     * tersamar (atau Tanpa KK), wilayah terbaca namanya.
     *
     * @param  array{lama: array<string, mixed>, baru: array<string, mixed>}  $domisili
     * @param  Collection<int, Keluarga>  $keluargaTerkunci
     * @return array<string, array{mixed, mixed}>
     */
    private function selisihDomisiliTampil(array $domisili, Collection $keluargaTerkunci): array
    {
        $selisih = [];
        foreach ($domisili['lama'] as $kolom => $lama) {
            $baru = $domisili['baru'][$kolom] ?? null;
            if ((string) ($lama ?? '') === (string) ($baru ?? '')) {
                continue;
            }
            $selisih[$kolom] = $kolom === 'keluarga_id'
                ? [
                    $this->labelKeluarga($lama, $keluargaTerkunci),
                    $this->labelKeluarga($baru, $keluargaTerkunci),
                ]
                : [
                    $this->nilaiTampil($kolom, $lama),
                    $this->nilaiTampil($kolom, $baru),
                ];
        }

        return $selisih;
    }

    /**
     * Label keluarga terbaca: nama kepala dan nomor KK tersamar;
     * tanpa keluarga berarti Tanpa KK. Keluarga/kepala yang sudah
     * terhapus lunak tetap terbaca agar riwayat lama tidak kosong.
     *
     * @param  Collection<int, Keluarga>  $keluargaTerkunci
     */
    private function labelKeluarga(mixed $keluargaId, Collection $keluargaTerkunci): string
    {
        if ($keluargaId === null || $keluargaId === '') {
            return 'Tanpa KK';
        }
        $keluarga = $keluargaTerkunci->get((int) $keluargaId)
            ?? Keluarga::withTrashed()->find((int) $keluargaId);
        if ($keluarga === null) {
            return 'Tanpa KK';
        }
        $kepala = $keluarga->kepala_keluarga_id !== null
            ? Penduduk::withTrashed()->whereKey($keluarga->kepala_keluarga_id)
                ->value('nama')
            : null;
        $label = 'Keluarga '.($kepala ?: 'tanpa kepala');
        $kk = Penduduk::samarkan($keluarga->nomor_kk);

        return $kk !== null ? "{$label} (KK {$kk})" : $label;
    }

    /**
     * Terapkan perubahan data penting. Selisih tampil memakai nama
     * kategori/wilayah dan nomor tersamar; nilai lama/baru asli hanya
     * disimpan privat untuk pemulihan pembatalan.
     *
     * @return array{selisih: array<string, array{mixed, mixed}>, lama: array<string, mixed>, baru: array<string, mixed>}
     */
    private function terapkanPerubahan(Penduduk $p, mixed $perubahan, Carbon $tanggal): array
    {
        if (! is_array($perubahan) || $perubahan === []) {
            $this->gagal('perubahan', 'Isi perubahan data wajib disertakan.');
        }
        $selisih = [];
        $nilaiLama = [];
        $nilaiBaru = [];
        foreach ($perubahan as $kolom => $nilai) {
            if (! in_array($kolom, self::KOLOM_PERUBAHAN, true)) {
                $this->gagal('perubahan', "Kolom {$kolom} tidak dapat diubah lewat peristiwa perubahan data.");
            }
            $nilai = $this->validasiNilaiPerubahan($p, $kolom, $nilai, $tanggal);
            $lama = $kolom === 'tanggal_lahir'
                ? $p->tanggal_lahir->format('Y-m-d') : $p->{$kolom};
            if ((string) ($lama ?? '') === (string) ($nilai ?? '')) {
                continue;
            }
            $p->{$kolom} = $nilai;
            $nilaiLama[$kolom] = $lama;
            $nilaiBaru[$kolom] = $nilai;
            $selisih[$kolom] = [
                $this->nilaiTampil($kolom, $lama),
                $this->nilaiTampil($kolom, $nilai),
            ];
        }
        if ($selisih === []) {
            $this->gagal('perubahan', 'Tidak ada data yang berubah dari nilai sekarang.');
        }
        if (isset($selisih['dusun_id']) || isset($selisih['rw_id']) || isset($selisih['rt_id'])) {
            OpsiWilayah::pastikanHierarki($p->dusun_id, $p->rw_id, $p->rt_id, true);
        }

        return ['selisih' => $selisih, 'lama' => $nilaiLama, 'baru' => $nilaiBaru];
    }

    /** Nilai untuk riwayat tampil: nama kategori/wilayah, nomor tersamar. */
    private function nilaiTampil(string $kolom, mixed $nilai): mixed
    {
        if ($nilai === null) {
            return null;
        }
        if (isset(self::KATEGORI[$kolom])) {
            return Kategori::query()->whereKey((int) $nilai)->value('nama') ?? $nilai;
        }
        $model = match ($kolom) {
            'dusun_id' => Dusun::class,
            'rw_id' => Rw::class,
            'rt_id' => Rt::class,
            default => null,
        };
        if ($model !== null) {
            return $model::query()->whereKey((int) $nilai)->value('nama') ?? $nilai;
        }

        return $this->samarkanNilai($kolom, $nilai);
    }

    /** Tanggal peristiwa lahir mengikuti tanggal lahir hasil perubahan. */
    private function selaraskanPeristiwaLahir(
        Penduduk $p, string $tanggalLahir, mixed $user = null,
    ): void {
        $lahir = PeristiwaPenduduk::query()
            ->where('penduduk_id', $p->id)->where('jenis', 'lahir')
            ->whereNull('dibatalkan_pada')->lockForUpdate()->first();
        if ($lahir !== null
            && $lahir->tanggal->format('Y-m-d') !== $tanggalLahir) {
            $sebelum = $lahir->tanggal->format('Y-m-d');
            $lahir->tanggal = $tanggalLahir;
            $lahir->versi = $lahir->versi + 1;
            $lahir->save();
            if ($user instanceof User) {
                Audit::catat($user, 'peristiwa_disesuaikan', $p, [
                    'peristiwa_id' => [null, $lahir->id],
                    'tanggal_peristiwa_lahir' => [$sebelum, $tanggalLahir],
                ]);
            }
        }
    }

    private function validasiNilaiPerubahan(Penduduk $p, string $kolom, mixed $nilai, Carbon $tanggal): mixed
    {
        if (isset(self::KATEGORI[$kolom])) {
            if ($nilai === null || $nilai === '') {
                if (in_array($kolom, ['golongan_darah_id', 'disabilitas_id'], true)) {
                    return null;
                }
                $this->gagal($kolom, 'Kategori wajib dipilih.');
            }
            $ada = Kategori::query()->whereKey((int) $nilai)
                ->where('jenis', self::KATEGORI[$kolom])->exists();
            if (! $ada) {
                $this->gagal($kolom, 'Kategori yang dipilih tidak ditemukan.');
            }

            return (int) $nilai;
        }

        return match ($kolom) {
            'nama', 'tempat_lahir' => trim((string) $nilai) !== ''
                ? trim((string) $nilai)
                : $this->gagal($kolom, 'Nilai wajib diisi.'),
            'nik' => $this->validasiNik($p, (string) $nilai),
            'jenis_kelamin' => in_array($nilai, ['L', 'P'], true)
                ? $nilai : $this->gagal($kolom, 'Jenis kelamin harus L atau P.'),
            'tanggal_lahir' => $this->validasiTanggalLahir($p, (string) $nilai, $tanggal),
            'dusun_id', 'rw_id', 'rt_id' => (int) $nilai,
            'domisili_luar', 'punya_ktp', 'punya_kk' => (bool) $nilai,
            'telepon' => trim((string) $nilai) === '' ? null
                : (preg_match('/^[0-9+\-\s()]+$/', trim((string) $nilai)) === 1
                    ? trim((string) $nilai)
                    : $this->gagal($kolom, 'Nomor telepon hanya boleh berisi angka dan tanda + - ( ).')),
            default => trim((string) $nilai) === '' ? null : trim((string) $nilai),
        };
    }

    private function validasiNik(Penduduk $p, string $nik): string
    {
        if (preg_match('/^\d{16}$/', $nik) !== 1) {
            $this->gagal('nik', 'NIK harus 16 digit angka.');
        }
        $dipakai = Penduduk::query()->where('nik', $nik)
            ->whereKeyNot($p->id)->exists();
        if ($dipakai) {
            $this->gagal('nik', 'NIK tersebut sudah terdaftar pada penduduk lain.');
        }

        return $nik;
    }

    private function validasiTanggalLahir(Penduduk $p, string $nilai, Carbon $tanggalPeristiwa): string
    {
        try {
            $lahir = Carbon::parse($nilai)->startOfDay();
        } catch (\Throwable) {
            $this->gagal('tanggal_lahir', 'Tanggal lahir tidak valid.');
        }
        if ($lahir->gt(now()->startOfDay()) || $lahir->gt($tanggalPeristiwa)) {
            $this->gagal('tanggal_lahir', 'Tanggal lahir tidak boleh setelah tanggal peristiwa atau di masa depan.');
        }
        // Tidak boleh melewati peristiwa lain yang sudah tercatat;
        // peristiwa lahir sendiri ikut diselaraskan sesudahnya.
        $terawal = PeristiwaPenduduk::query()
            ->where('penduduk_id', $p->id)->where('jenis', '!=', 'lahir')
            ->whereNull('dibatalkan_pada')
            ->orderBy('tanggal')->orderBy('id')->first();
        if ($terawal !== null && $lahir->gt($terawal->tanggal->copy()->startOfDay())) {
            $this->gagal('tanggal_lahir', 'Tanggal lahir tidak boleh setelah peristiwa '.$terawal->jenis.' pada '.$terawal->tanggal->format('d-m-Y').' yang sudah tercatat.');
        }

        return $lahir->format('Y-m-d');
    }

    private function samarkanNilai(string $kolom, mixed $nilai): mixed
    {
        if ($nilai === null) {
            return null;
        }
        if ($kolom === 'nik') {
            return Penduduk::samarkan((string) $nilai);
        }
        if ($kolom === 'telepon') {
            return '***'.substr((string) $nilai, -3);
        }

        return $nilai;
    }

    private function pastikanTanggalKoreksi(Penduduk $p, PeristiwaPenduduk $baris, Carbon $tanggal): void
    {
        if ($tanggal->gt(now()->startOfDay())) {
            $this->gagal('tanggal', 'Tanggal peristiwa tidak boleh di masa depan.');
        }
        if ($tanggal->lt($p->tanggal_lahir->copy()->startOfDay())) {
            $this->gagal('tanggal', 'Tanggal peristiwa tidak boleh sebelum tanggal lahir penduduk.');
        }
        if ($baris->jenis === 'lahir'
            && ! $tanggal->equalTo($p->tanggal_lahir->copy()->startOfDay())) {
            $this->gagal('tanggal', 'Tanggal peristiwa lahir harus sama dengan tanggal lahir penduduk.');
        }
        // Tetangga menurut posisi dalam urutan tanggal (id hanya
        // penentu seri), bukan id mentah: peristiwa lahir yang dicatat
        // belakangan tetap tetangga paling awal.
        $riwayat = PeristiwaPenduduk::query()
            ->where('penduduk_id', $p->id)->whereNull('dibatalkan_pada')
            ->orderBy('tanggal')->orderBy('id')->get();
        $posisi = $riwayat->search(fn ($r) => $r->id === $baris->id);
        $sebelum = $posisi !== false && $posisi > 0 ? $riwayat[$posisi - 1] : null;
        $sesudah = $posisi !== false ? ($riwayat[$posisi + 1] ?? null) : null;
        if ($sebelum !== null && $baris->jenis !== 'lahir'
            && $tanggal->lt($sebelum->tanggal->copy()->startOfDay())) {
            $this->gagal('tanggal', 'Tanggal koreksi tidak boleh sebelum peristiwa sebelumnya ('.$sebelum->tanggal->format('d-m-Y').').');
        }
        if ($sesudah !== null && $tanggal->gt($sesudah->tanggal->copy()->startOfDay())) {
            $this->gagal('tanggal', 'Tanggal koreksi tidak boleh setelah peristiwa berikutnya ('.$sesudah->tanggal->format('d-m-Y').').');
        }
    }

    /**
     * Pembatalan peristiwa tengah hanya boleh bila urutan riwayat
     * yang tersisa tetap masuk akal sebagai transisi status.
     */
    private function pastikanUrutanTanpa(Penduduk $p, PeristiwaPenduduk $baris): void
    {
        $status = 'aktif';
        $riwayat = PeristiwaPenduduk::query()
            ->where('penduduk_id', $p->id)->whereNull('dibatalkan_pada')
            ->whereKeyNot($baris->id)
            ->orderBy('tanggal')->orderBy('id')->get();
        foreach ($riwayat as $peristiwa) {
            $awal = ! empty($peristiwa->data['awal']);
            $boleh = match ($status) {
                'aktif' => ['lahir', 'meninggal', 'pindah_keluar', 'perubahan_data'],
                'pindah' => ['pindah_datang', 'meninggal', 'perubahan_data'],
                default => [],
            };
            if ($awal && $peristiwa->jenis === 'pindah_datang') {
                $boleh[] = 'pindah_datang';
            }
            if (! in_array($peristiwa->jenis, $boleh, true)) {
                $this->gagal('peristiwa', 'Peristiwa ini tidak dapat dibatalkan karena riwayat sesudahnya bergantung padanya ('.PeristiwaPenduduk::LABEL[$peristiwa->jenis].' '.$peristiwa->tanggal->format('d-m-Y').'). Batalkan peristiwa sesudahnya terlebih dahulu bila memang keliru.');
            }
            $status = match ($peristiwa->jenis) {
                'meninggal' => 'meninggal',
                'pindah_keluar' => 'pindah',
                'lahir', 'pindah_datang' => 'aktif',
                default => $status,
            };
        }
    }

    /**
     * Pulihkan keadaan sebelum peristiwa yang dibatalkan, hanya bila
     * aman: nilai sekarang masih sama dengan hasil peristiwa ini.
     * Bila sudah ditimpa perubahan berikutnya, pembatalan ditolak
     * eksplisit agar tidak menimpa data yang lebih baru.
     */
    /**
     * @param  Collection<int, Keluarga>  $keluargaTerkunci
     */
    private function pulihkanKeadaan(
        Penduduk $p, PeristiwaPenduduk $baris,
        Collection $keluargaTerkunci, ?User $user,
    ): bool {
        if ($baris->jenis === 'perubahan_data') {
            $privat = $baris->data_privat['perubahan'] ?? null;
            if (! is_array($privat)) {
                $this->gagal('peristiwa', 'Peristiwa perubahan data lama ini tidak menyimpan nilai sebelumnya, jadi tidak dapat dibatalkan otomatis. Catat peristiwa perubahan data baru untuk mengembalikan nilai.');
            }
            foreach ($privat['baru'] as $kolom => $nilaiBaru) {
                $sekarang = $kolom === 'tanggal_lahir'
                    ? $p->tanggal_lahir->format('Y-m-d') : $p->{$kolom};
                if ((string) ($sekarang ?? '') !== (string) ($nilaiBaru ?? '')) {
                    $this->gagal('peristiwa', 'Perubahan data ini sudah ditimpa perubahan berikutnya, jadi tidak dapat dibatalkan. Catat peristiwa perubahan data baru bila nilai perlu dikembalikan.');
                }
            }
            if (isset($privat['lama']['nik'])) {
                $dipakai = Penduduk::query()->where('nik', $privat['lama']['nik'])
                    ->whereKeyNot($p->id)->exists();
                if ($dipakai) {
                    $this->gagal('peristiwa', 'NIK lama sudah dipakai penduduk lain, jadi pembatalan tidak dapat memulihkannya.');
                }
            }
            foreach ($privat['lama'] as $kolom => $nilaiLama) {
                $p->{$kolom} = $nilaiLama;
            }
            if (isset($privat['lama']['tanggal_lahir'])) {
                $this->selaraskanPeristiwaLahir($p, $privat['lama']['tanggal_lahir'], $user);
            }

            return true;
        }

        if ($baris->jenis === 'pindah_datang') {
            // Kepala keluarga terlindung seperti jalur lain: selama
            // masih kepala keluarga tujuan, pembatalan akan
            // meninggalkan kepala bukan anggota berstatus pindah.
            if ($keluargaTerkunci->contains('kepala_keluarga_id', $p->id)) {
                $this->gagal('peristiwa', 'Penduduk ini masih kepala keluarga tujuan. Ganti kepala keluarga terlebih dahulu sebelum membatalkan pindah datang.');
            }
            $privat = $baris->data_privat['domisili'] ?? null;
            if (! is_array($privat)) {
                $this->gagal('peristiwa', 'Peristiwa pindah datang lama ini tidak menyimpan domisili sebelumnya, jadi tidak dapat dibatalkan otomatis.');
            }
            foreach ($privat['baru'] as $kolom => $nilaiBaru) {
                if ((string) ($p->{$kolom} ?? '') !== (string) ($nilaiBaru ?? '')) {
                    $this->gagal('peristiwa', 'Keluarga atau domisili sudah berubah lagi sesudah pindah datang ini, jadi pembatalannya ditolak. Perbaiki lewat peristiwa berikutnya.');
                }
            }
            foreach ($privat['lama'] as $kolom => $nilaiLama) {
                $p->{$kolom} = $nilaiLama;
            }

            return $privat['lama'] !== [];
        }

        return false;
    }

    /** Status aktif menurut riwayat yang masih berlaku. */
    private function statusDariRiwayat(int $pendudukId): string
    {
        $status = 'aktif';
        $riwayat = PeristiwaPenduduk::query()
            ->where('penduduk_id', $pendudukId)->whereNull('dibatalkan_pada')
            ->orderBy('tanggal')->orderBy('id')->get();
        foreach ($riwayat as $peristiwa) {
            $status = match ($peristiwa->jenis) {
                'meninggal' => 'meninggal',
                'pindah_keluar' => 'pindah',
                'lahir', 'pindah_datang' => 'aktif',
                default => $status,
            };
        }

        return $status;
    }

    /**
     * Pembatalan peristiwa kepala keluar: pulihkan kepala hanya bila
     * keluarga masih tanpa kepala dan penduduk kembali aktif sebagai
     * anggotanya. Pengganti yang sudah ditunjuk tidak diganggu.
     *
     * @param  Collection<int, Keluarga>  $keluargaTerkunci
     */
    private function pulihkanKepala(
        Penduduk $p, PeristiwaPenduduk $baris,
        Collection $keluargaTerkunci, mixed $user,
    ): void {
        if (! in_array($baris->jenis, ['meninggal', 'pindah_keluar'], true)
            || $baris->keluarga_id === null || $p->status_aktif !== 'aktif'
            || $p->keluarga_id !== $baris->keluarga_id) {
            return;
        }
        $keluarga = $keluargaTerkunci->get($baris->keluarga_id);
        if ($keluarga === null || $keluarga->kepala_keluarga_id !== null
            || $keluarga->tanpa_kepala_sejak === null) {
            return;
        }
        $keluarga->kepala_keluarga_id = $p->id;
        $keluarga->tanpa_kepala_sejak = null;
        $keluarga->versi = $keluarga->versi + 1;
        $keluarga->save();
        if ($user instanceof User) {
            Audit::catat($user, 'keluarga_diubah', $keluarga, [
                'kepala_keluarga_id' => [null, $p->id],
                'tanpa_kepala_sejak' => [$baris->tanggal->format('Y-m-d'), null],
            ]);
        }
    }

    private function gagal(string $kolom, string $pesan): never
    {
        throw ValidationException::withMessages([$kolom => $pesan]);
    }
}
