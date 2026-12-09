<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    private ?string $berkasKunciTerpasang = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Suite ini menguji aplikasi yang sudah terpasang: berkas
        // kunci terpasang dibuat sementara agar rute non-installer
        // tidak diarahkan ke /install. InstallerTest menimpa path ini
        // dengan berkasnya sendiri untuk menguji keadaan belum
        // terpasang.
        $this->berkasKunciTerpasang = tempnam(
            sys_get_temp_dir(),
            'awandesa-terpasang-'
        ) ?: null;
        if ($this->berkasKunciTerpasang !== null) {
            config([
                'awandesa.installer.lock_path' => $this->berkasKunciTerpasang,
            ]);
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->berkasKunciTerpasang !== null
            && is_file($this->berkasKunciTerpasang)) {
            @unlink($this->berkasKunciTerpasang);
        }
    }
}
