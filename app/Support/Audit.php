<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    /**
     * Kunci yang nilainya tidak pernah ditulis apa adanya ke audit log,
     * di tingkat mana pun. Audit cukup membuktikan perubahan terjadi,
     * bukan menyimpan rahasianya.
     */
    private const KUNCI_SENSITIF = '/(password|kata[_-]?sandi|token|secret|rahasia|api[_-]?key|private|remember|session|cookie|credential|kunci[_-]?(privat|rahasia))/i';

    /**
     * Catat satu aksi ke audit log.
     *
     * @param  array<string, mixed>  $perubahan  mis. ['nama' => ['Lama', 'Baru']]
     */
    public static function catat(User $user, string $aksi, Model $model, array $perubahan): void
    {
        $request = app()->bound('request') ? request() : null;

        AuditLog::create([
            'user_id' => $user->getKey(),
            'username' => $user->username ?? $user->name,
            'aksi' => $aksi,
            'model_type' => $model::class,
            'model_id' => $model->getKey(),
            'perubahan' => self::samarkan($perubahan),
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }

    /** @param  array<string, mixed>  $perubahan
     * @return array<string, mixed> */
    private static function samarkan(array $perubahan): array
    {
        foreach ($perubahan as $kunci => $nilai) {
            if (is_string($kunci) && preg_match(self::KUNCI_SENSITIF, $kunci) === 1) {
                $perubahan[$kunci] = '[disamarkan]';
            } elseif (is_array($nilai)) {
                $perubahan[$kunci] = self::samarkan($nilai);
            }
        }

        return $perubahan;
    }
}
