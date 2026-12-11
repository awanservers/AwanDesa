<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\KatalogIzin;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use InvalidArgumentException;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'tema',
        'aktif',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tema' => 'light',
        'aktif' => true,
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
            'aktif' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /**
     * Izin yang diberikan langsung ke akun ini (di luar paket peran).
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function isAdmin(): bool
    {
        return $this->roles->contains('name', 'admin');
    }

    /** Nama peran utama akun (satu akun memegang satu peran). */
    public function peran(): ?string
    {
        return $this->roles->first()?->name;
    }

    /**
     * Izin efektif: gabungan izin langsung dan izin paket peran.
     * Admin memegang seluruh katalog.
     *
     * @return list<string>
     */
    public function izinEfektif(): array
    {
        if ($this->isAdmin()) {
            return KatalogIzin::semua();
        }

        $izin = $this->permissions->pluck('name')
            ->merge($this->roles->flatMap(
                fn (Role $role) => $role->permissions->pluck('name')
            ))
            ->filter(fn (string $nama): bool => in_array($nama, KatalogIzin::semua(), true))
            ->unique()
            ->values()
            ->all();

        sort($izin);

        return $izin;
    }

    public function punyaIzin(string $izin): bool
    {
        return in_array($izin, KatalogIzin::semua(), true)
            && ($this->isAdmin() || in_array($izin, $this->izinEfektif(), true));
    }

    /** Ganti peran akun dengan satu peran dari katalog. */
    public function sinkronPeran(string $peran): void
    {
        KatalogIzin::sinkronkan();
        $role = Role::where('name', $peran)->firstOrFail();
        $this->roles()->sync([$role->id]);
        $this->unsetRelation('roles');
    }

    /**
     * Ganti izin langsung akun dengan daftar dari katalog.
     *
     * @param  list<string>  $izin
     */
    public function sinkronIzin(array $izin): void
    {
        KatalogIzin::sinkronkan();
        $ids = Permission::whereIn('name', $izin)->pluck('id');
        $this->permissions()->sync($ids);
        $this->unsetRelation('permissions');
    }
}
