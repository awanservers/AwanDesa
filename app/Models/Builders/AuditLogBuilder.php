<?php

namespace App\Models\Builders;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Audit log hanya dapat ditambah. Operasi massal lewat builder tidak
 * memicu event model, jadi ditolak di sini juga.
 *
 * @extends Builder<AuditLog>
 */
class AuditLogBuilder extends Builder
{
    public function update(array $values): never
    {
        throw new LogicException('Audit log tidak dapat diubah.');
    }

    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw new LogicException('Audit log tidak dapat diubah.');
    }

    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw new LogicException('Audit log tidak dapat diubah.');
    }

    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw new LogicException('Audit log tidak dapat diubah.');
    }

    public function delete(): never
    {
        throw new LogicException('Audit log tidak dapat dihapus.');
    }

    public function forceDelete(): never
    {
        throw new LogicException('Audit log tidak dapat dihapus.');
    }

    public function truncate(): never
    {
        throw new LogicException('Audit log tidak dapat dihapus.');
    }
}
