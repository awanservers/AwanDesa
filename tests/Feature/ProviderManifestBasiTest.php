<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Regresi kejadian live v0.9.0: update dari v0.8.4 dijalankan
 * UpdateService versi lama yang belum menyegarkan
 * bootstrap/cache/packages.php, jadi manifest basi tidak memuat
 * provider Sanctum/Dompdf dan semua rute auth:sanctum menjawab
 * 500 "Auth guard [sanctum] is not defined" — login berhasil,
 * beranda/penduduk gagal. Provider keduanya kini didaftarkan
 * eksplisit di bootstrap/providers.php; tes ini membuktikannya
 * dengan manifest basi sungguhan di proses PHP terpisah.
 */
class ProviderManifestBasiTest extends TestCase
{
    public function test_guard_sanctum_dan_pdf_hidup_walau_manifest_basi(): void
    {
        $cache = base_path('bootstrap/cache');
        $cadangan = [];
        foreach (['packages.php', 'services.php'] as $nama) {
            $cadangan[$nama] = File::exists("{$cache}/{$nama}")
                ? File::get("{$cache}/{$nama}")
                : null;
        }

        try {
            // Manifest basi ala instalasi sebelum v0.9.0: paket
            // Sanctum + Dompdf tidak ada di packages.php maupun
            // services.php terkompilasi lama (keduanya dibiarkan
            // ada, persis keadaan live sesudah update v0.9.0).
            $manifest = File::exists("{$cache}/packages.php")
                ? require "{$cache}/packages.php"
                : [];
            unset(
                $manifest['laravel/sanctum'],
                $manifest['barryvdh/laravel-dompdf'],
            );
            File::put(
                "{$cache}/packages.php",
                '<?php return '.var_export($manifest, true).";\n",
            );
            if (File::exists("{$cache}/services.php")) {
                $layanan = require "{$cache}/services.php";
                foreach (['providers', 'eager'] as $kunci) {
                    $layanan[$kunci] = array_values(array_diff(
                        $layanan[$kunci] ?? [],
                        [
                            'Laravel\\Sanctum\\SanctumServiceProvider',
                            'Barryvdh\\DomPDF\\ServiceProvider',
                        ],
                    ));
                }
                File::put(
                    "{$cache}/services.php",
                    '<?php return '.var_export($layanan, true).";\n",
                );
            }

            $proses = new Process([
                PHP_BINARY, 'artisan', 'tinker', '--execute',
                'auth()->guard("sanctum");'
                .'echo app()->bound("dompdf.wrapper") ? "PDF-OK " : "PDF-HILANG ";'
                .'echo "GUARD-OK";',
            ], base_path());
            $proses->setTimeout(60);
            $proses->run();

            $this->assertTrue(
                $proses->isSuccessful(),
                'Boot dengan manifest basi gagal: '
                    .$proses->getOutput().$proses->getErrorOutput(),
            );
            $this->assertStringContainsString('GUARD-OK', $proses->getOutput());
            $this->assertStringContainsString('PDF-OK', $proses->getOutput());
        } finally {
            foreach ($cadangan as $nama => $isi) {
                if ($isi === null) {
                    File::delete("{$cache}/{$nama}");
                } else {
                    File::put("{$cache}/{$nama}", $isi);
                }
            }
        }
    }
}
