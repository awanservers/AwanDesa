<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken;

/**
 * Token Sanctum aplikasi Android (kontrak §2.2). Selain kolom
 * bawaan Sanctum, token memuat batas jendela konfirmasi kata
 * sandi aksi sensitif (§2.3) yang melekat pada token ini saja:
 * HP lain milik akun yang sama tetap harus konfirmasi sendiri.
 */
class TokenApi extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    /** @var list<string> */
    protected $fillable = [
        'name',
        'token',
        'abilities',
        'konfirmasi_sandi_sampai',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'abilities' => 'array',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'konfirmasi_sandi_sampai' => 'datetime',
    ];

    /** Jendela konfirmasi sandi token ini masih berlaku? */
    public function konfirmasiSandiBerlaku(): bool
    {
        return $this->konfirmasi_sandi_sampai !== null
            && $this->konfirmasi_sandi_sampai->isFuture();
    }
}
