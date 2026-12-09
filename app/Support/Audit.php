<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Audit
{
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
            'perubahan' => $perubahan,
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }
}
