<?php

namespace App\Models;

use App\Models\Builders\AuditLogBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Catatan audit: hanya dapat ditambah, tidak dapat diubah atau dihapus
 * dari aplikasi.
 */
class AuditLog extends Model
{
    protected $table = 'audit_log';

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'username',
        'aksi',
        'model_type',
        'model_id',
        'perubahan',
        'ip',
        'user_agent',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Audit log tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new LogicException('Audit log tidak dapat dihapus.');
        });
    }

    /**
     * Builder khusus yang menolak operasi massal ubah/hapus, yang tidak
     * memicu event model.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    public function newEloquentBuilder($query): AuditLogBuilder
    {
        return new AuditLogBuilder($query);
    }

    /**
     * saveQuietly() melewati event updating, jadi penolakan juga di sini.
     */
    protected function performUpdate(Builder $query): never
    {
        throw new LogicException('Audit log tidak dapat diubah.');
    }

    /**
     * deleteQuietly() melewati event deleting, jadi penolakan juga di sini.
     */
    protected function performDeleteOnModel(): never
    {
        throw new LogicException('Audit log tidak dapat dihapus.');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function model(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'model_type', 'model_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'perubahan' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
