<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan v0.2.1: nomor urut surat berjalan per kode klasifikasi
 * per tahun, bukan per jenis surat.
 *
 * Di v0.2.0 penghitungnya per (jenis, tahun), padahal beberapa jenis
 * berbagi kode klasifikasi yang sama (470 untuk domisili/SKTM/belum
 * menikah/umum), sehingga surat pertama tiap jenis pada bulan yang
 * sama terbit dengan nomor lengkap yang identik. Mulai migrasi ini
 * penghitung berkunci (kode_klasifikasi, tahun); SuratService
 * membuat barisnya dulu (insertOrIgnore) lalu menguncinya dalam
 * transaksi penerbitan, jadi dua operator bersamaan tetap unik.
 *
 * Nomor lengkap juga dibekukan eksplisit di kolom
 * nomor_lengkap_beku (beserta kode_klasifikasi saat terbit) dan
 * semua tampilan (arsip, detail, cetak, ekspor, verifikasi publik)
 * membaca kolom beku itu, bukan me-render ulang dari pengaturan
 * jenis/pola saat ini. Surat lama dibekukan apa adanya dari
 * nomor_lengkap yang berlaku saat migrasi; tidak ada renumber,
 * termasuk nomor identik warisan v0.2.0 yang memang sudah terbit.
 *
 * Nilai penghitung gabungan adalah nilai terbesar dari penghitung
 * lama jenis-jenis berkode sama dan nomor urut terbesar surat lama
 * berkode snapshot sama, agar urutan tidak pernah mundur dan nomor
 * baru tidak menabrak nomor lama walau kode jenis pernah diubah
 * admin sesudah suratnya terbit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('surat')
            || ! Schema::hasTable('penghitung_nomor_surat')) {
            return;
        }

        // Kolom beku di surat; nullable agar baris yang dibuat di
        // luar SuratService (atau restore lama) tidak gagal, dan
        // tampilan punya cadangan snapshot/nomor_lengkap.
        Schema::table('surat', function (Blueprint $table): void {
            if (! Schema::hasColumn('surat', 'kode_klasifikasi')) {
                $table->string('kode_klasifikasi', 20)->nullable();
            }
            if (! Schema::hasColumn('surat', 'nomor_lengkap_beku')) {
                $table->string('nomor_lengkap_beku', 100)->nullable()->index();
            }
        });

        // Index biasa pengganti untuk FK jenis_surat_id WAJIB ada
        // sebelum unik lama dilepas (perbaikan v0.2.2). Di
        // MySQL/MariaDB unik komposit (jenis_surat_id, tahun,
        // nomor_urut) adalah satu-satunya index yang menopang FK
        // jenis_surat_id, jadi melepasnya langsung ditolak galat
        // 1553 "Cannot drop index ... needed in a foreign key
        // constraint" — persis yang menggagalkan update v0.2.1 di
        // hosting. SQLite tidak punya aturan ini sehingga tes
        // tidak menangkapnya. Urutan yang benar di MySQL: tambah
        // index biasa (jenis_surat_id) dulu, baru drop unik lama.
        // Pemeriksaan hasIndex membuat langkah ini idempoten untuk
        // situs yang migrasinya sempat gagal di tengah (kolom beku
        // sudah terbuat, unik lama masih ada) maupun yang index
        // penggantinya sudah terbuat pada percobaan sebelumnya.
        if (! Schema::hasIndex('surat', 'surat_jenis_surat_id_index')
            && ! Schema::hasIndex('surat', ['jenis_surat_id'])) {
            Schema::table('surat', function (Blueprint $table): void {
                $table->index('jenis_surat_id', 'surat_jenis_surat_id_index');
            });
        }

        // Unik lama (jenis, tahun, nomor_urut) dilepas: jenis yang
        // berganti kode klasifikasi sah mendapat nomor urut yang
        // sama di bawah kode barunya, dan unik pengganti per kode
        // tidak dapat dipasang karena nomor identik warisan
        // v0.2.0 memang sudah terbit. Jaminan anti-dobel
        // penerbitan baru adalah penghitung per kode yang dikunci
        // dalam transaksi plus unik (kode, tahun) di penghitung.
        if (Schema::hasIndex('surat', ['jenis_surat_id', 'tahun', 'nomor_urut'])) {
            Schema::table('surat', function (Blueprint $table): void {
                $table->dropUnique(['jenis_surat_id', 'tahun', 'nomor_urut']);
            });
        }

        $this->bekukanSuratLama();
        $gabungan = $this->gabunganPenghitung();

        // Tabel penghitung dibuat ulang dengan kunci baru; cara ini
        // portabel SQLite/MySQL dibanding melepas FK + unik lama
        // satu per satu. Tidak ada tabel lain yang ber-FK ke sini.
        Schema::drop('penghitung_nomor_surat');
        Schema::create('penghitung_nomor_surat', function (Blueprint $table): void {
            $table->id();
            $table->string('kode_klasifikasi', 20);
            $table->unsignedInteger('tahun');
            $table->unsignedInteger('nilai_terakhir')->default(0);
            $table->timestamps();
            // Satu baris penghitung per kode per tahun; baris ini
            // dikunci dalam transaksi penerbitan agar dua operator
            // bersamaan tidak mendapat nomor yang sama.
            $table->unique(['kode_klasifikasi', 'tahun']);
        });

        $sekarang = now();
        foreach ($gabungan as $baris) {
            DB::table('penghitung_nomor_surat')->insert([
                ...$baris,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('penghitung_nomor_surat')) {
            return;
        }

        // Kembalikan penghitung per jenis sebaik mungkin: tiap
        // baris per kode dipetakan ke jenis pertama berkode itu;
        // kode yang sudah tidak punya jenis (warisan snapshot)
        // tidak dapat dipetakan dan dibuang. Nomor beku di surat
        // ikut dilepas; nomor_lengkap tidak pernah diubah migrasi
        // ini, jadi tidak ada nomor yang hilang.
        $lama = DB::table('penghitung_nomor_surat')->get();
        Schema::drop('penghitung_nomor_surat');
        Schema::create('penghitung_nomor_surat', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jenis_surat_id')->constrained('jenis_surat')->cascadeOnDelete();
            $table->unsignedInteger('tahun');
            $table->unsignedInteger('nilai_terakhir')->default(0);
            $table->timestamps();
            $table->unique(['jenis_surat_id', 'tahun']);
        });

        if (Schema::hasTable('jenis_surat')) {
            $jenisPerKode = [];
            foreach (DB::table('jenis_surat')->orderBy('id')->get() as $jenis) {
                $jenisPerKode[$jenis->kode_klasifikasi] ??= $jenis->id;
            }
            foreach ($lama as $baris) {
                $jenisId = $jenisPerKode[$baris->kode_klasifikasi] ?? null;
                if ($jenisId === null) {
                    continue;
                }
                DB::table('penghitung_nomor_surat')->insertOrIgnore([
                    'jenis_surat_id' => $jenisId,
                    'tahun' => $baris->tahun,
                    'nilai_terakhir' => $baris->nilai_terakhir,
                    'created_at' => $baris->created_at,
                    'updated_at' => $baris->updated_at,
                ]);
            }
        }

        if (Schema::hasTable('surat')) {
            if (Schema::hasIndex('surat', ['nomor_lengkap_beku'])) {
                Schema::table('surat', function (Blueprint $table): void {
                    $table->dropIndex(['nomor_lengkap_beku']);
                });
            }
            Schema::table('surat', function (Blueprint $table): void {
                $kolom = array_values(array_filter(
                    ['nomor_lengkap_beku', 'kode_klasifikasi'],
                    fn (string $nama): bool => Schema::hasColumn('surat', $nama),
                ));
                if ($kolom !== []) {
                    $table->dropColumn($kolom);
                }
            });
            // Unik lama dipasang lagi; dapat gagal bila selama
            // v0.2.1 ada jenis berganti kode dengan nomor urut
            // berulang, dan itu memang tidak dapat digulung balik.
            if (! Schema::hasIndex('surat', ['jenis_surat_id', 'tahun', 'nomor_urut'])) {
                Schema::table('surat', function (Blueprint $table): void {
                    $table->unique(['jenis_surat_id', 'tahun', 'nomor_urut']);
                });
            }
            // Unik lama sudah menopang FK jenis_surat_id lagi, jadi
            // index biasa pengganti dari up() boleh dilepas; urutan
            // ini penting di MySQL/MariaDB (kebalikan galat 1553).
            if (Schema::hasIndex('surat', 'surat_jenis_surat_id_index')) {
                Schema::table('surat', function (Blueprint $table): void {
                    $table->dropIndex('surat_jenis_surat_id_index');
                });
            }
        }
    }

    /**
     * Isi kolom beku surat lama dari nomor yang berlaku saat ini:
     * nomor_lengkap apa adanya dan kode dari snapshot saat terbit
     * (cadangan kode jenis saat ini bila snapshot tidak memuatnya).
     * Hanya baris yang belum beku yang disentuh.
     */
    private function bekukanSuratLama(): void
    {
        $kodeJenis = Schema::hasTable('jenis_surat')
            ? DB::table('jenis_surat')->pluck('kode_klasifikasi', 'id')
            : collect();

        DB::table('surat')
            ->select([
                'id', 'jenis_surat_id', 'nomor_lengkap',
                'snapshot->jenis->kode_klasifikasi as kode_snapshot',
            ])
            ->whereNull('nomor_lengkap_beku')
            ->orderBy('id')
            ->chunkById(500, function ($baris) use ($kodeJenis): void {
                foreach ($baris as $surat) {
                    $kode = trim((string) ($surat->kode_snapshot ?? ''));
                    if ($kode === '') {
                        $kode = trim((string) ($kodeJenis[$surat->jenis_surat_id] ?? ''));
                    }
                    DB::table('surat')->where('id', $surat->id)->update([
                        'nomor_lengkap_beku' => $surat->nomor_lengkap,
                        'kode_klasifikasi' => $kode !== '' ? $kode : null,
                    ]);
                }
            });
    }

    /**
     * Nilai penghitung gabungan per (kode, tahun): terbesar dari
     * penghitung lama (dipetakan lewat kode jenis saat ini) dan
     * nomor urut terbesar surat lama per kode beku snapshotnya.
     *
     * @return list<array{kode_klasifikasi: string, tahun: int, nilai_terakhir: int}>
     */
    private function gabunganPenghitung(): array
    {
        /** @var array<string, array{kode_klasifikasi: string, tahun: int, nilai_terakhir: int}> $gabungan */
        $gabungan = [];
        $catat = function (?string $kode, int $tahun, int $nilai) use (&$gabungan): void {
            $kode = trim((string) $kode);
            if ($kode === '' || $tahun <= 0) {
                return;
            }
            $kunci = $kode."\0".$tahun;
            if (! isset($gabungan[$kunci])
                || $nilai > $gabungan[$kunci]['nilai_terakhir']) {
                $gabungan[$kunci] = [
                    'kode_klasifikasi' => $kode,
                    'tahun' => $tahun,
                    'nilai_terakhir' => $nilai,
                ];
            }
        };

        if (Schema::hasColumn('penghitung_nomor_surat', 'jenis_surat_id')
            && Schema::hasTable('jenis_surat')) {
            $kodeJenis = DB::table('jenis_surat')
                ->pluck('kode_klasifikasi', 'id');
            foreach (DB::table('penghitung_nomor_surat')->get() as $baris) {
                $catat(
                    $kodeJenis[$baris->jenis_surat_id] ?? null,
                    (int) $baris->tahun,
                    (int) $baris->nilai_terakhir,
                );
            }
        } elseif (Schema::hasColumn('penghitung_nomor_surat', 'kode_klasifikasi')) {
            // Migrasi dijalankan ulang di atas skema baru.
            foreach (DB::table('penghitung_nomor_surat')->get() as $baris) {
                $catat(
                    $baris->kode_klasifikasi,
                    (int) $baris->tahun,
                    (int) $baris->nilai_terakhir,
                );
            }
        }

        // Surat lama: urutan berkode snapshot tidak boleh dipakai
        // ulang walau penghitung jenisnya sudah berpindah kode.
        foreach (DB::table('surat')
            ->selectRaw('kode_klasifikasi, tahun, MAX(nomor_urut) as terbesar')
            ->whereNotNull('kode_klasifikasi')
            ->groupBy('kode_klasifikasi', 'tahun')
            ->get() as $baris) {
            $catat(
                $baris->kode_klasifikasi,
                (int) $baris->tahun,
                (int) $baris->terbesar,
            );
        }

        return array_values($gabungan);
    }
};
