<?php

namespace Tests\Feature;

use Tests\TestCase;

class SessionSecureCookieTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $asli = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['APP_URL', 'SESSION_SECURE_COOKIE'] as $kunci) {
            $this->asli[$kunci] = getenv($kunci);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->asli as $kunci => $nilai) {
            $this->aturEnv($kunci, $nilai === false ? null : $nilai);
        }
        parent::tearDown();
    }

    private function aturEnv(string $kunci, ?string $nilai): void
    {
        if ($nilai === null) {
            putenv($kunci);
            unset($_ENV[$kunci], $_SERVER[$kunci]);
        } else {
            putenv("{$kunci}={$nilai}");
            $_ENV[$kunci] = $nilai;
            $_SERVER[$kunci] = $nilai;
        }
    }

    private function secureDariConfig(): bool
    {
        $config = require config_path('session.php');

        return (bool) $config['secure'];
    }

    public function test_kosong_pada_https_tetap_secure(): void
    {
        // Instalasi manual menyalin .env.example yang mengosongkan
        // SESSION_SECURE_COOKIE; itu tidak boleh meniadakan Secure.
        $this->aturEnv('APP_URL', 'https://awandesa.biz.id');
        $this->aturEnv('SESSION_SECURE_COOKIE', '');

        $this->assertTrue($this->secureDariConfig());
    }

    public function test_kosong_pada_http_lokal_tidak_secure(): void
    {
        $this->aturEnv('APP_URL', 'http://localhost');
        $this->aturEnv('SESSION_SECURE_COOKIE', '');

        $this->assertFalse($this->secureDariConfig());
    }

    public function test_tidak_diatur_mengikuti_app_url(): void
    {
        $this->aturEnv('SESSION_SECURE_COOKIE', null);
        $this->aturEnv('APP_URL', 'https://awandesa.biz.id');
        $this->assertTrue($this->secureDariConfig());

        $this->aturEnv('APP_URL', 'http://localhost');
        $this->assertFalse($this->secureDariConfig());
    }

    public function test_nilai_eksplisit_selalu_dihormati(): void
    {
        $this->aturEnv('APP_URL', 'https://awandesa.biz.id');
        $this->aturEnv('SESSION_SECURE_COOKIE', 'false');
        $this->assertFalse($this->secureDariConfig());

        $this->aturEnv('APP_URL', 'http://localhost');
        $this->aturEnv('SESSION_SECURE_COOKIE', 'true');
        $this->assertTrue($this->secureDariConfig());
    }
}
