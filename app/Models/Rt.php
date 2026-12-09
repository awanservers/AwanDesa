<?php

namespace App\Models;

use Database\Factories\RtFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rt extends Model
{
    /** @use HasFactory<RtFactory> */
    use HasFactory;

    protected $table = 'rt';

    protected $fillable = [
        'rw_id',
        'nama',
    ];

    /**
     * @return BelongsTo<Rw, $this>
     */
    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class);
    }
}
