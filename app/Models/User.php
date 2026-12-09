<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use InvalidArgumentException;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'tema',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tema' => 'dark',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Check constraint tema tidak portabel untuk ditambahkan ke tabel yang
     * sudah ada (SQLite tidak mendukung ALTER TABLE ADD CONSTRAINT, MySQL
     * mendukungnya), jadi nilai tema dijaga di model agar berlaku sama di
     * kedua database.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if (! in_array($user->tema, ['light', 'dark'], true)) {
                throw new InvalidArgumentException(
                    'Tema harus light atau dark.'
                );
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
