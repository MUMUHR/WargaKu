<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'username',
        'password',
        'no_telp',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function wargas()
    {
        return $this->hasMany(Warga::class, 'user_id');
    }

    // Warga yang NIK-nya menjadi username akun KK
    public function wargaPemilik()
    {
        return $this->hasOne(Warga::class, 'nik', 'username');
    }

    public function keluarga()
    {
        return $this->hasOneThrough(Keluarga::class, Warga::class, 'user_id', 'id', 'id', 'keluarga_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isWarga(): bool
    {
        return $this->role === 'warga';
    }

    public function ambilKepalaKeluarga()
    {
        return $this->wargaPemilik
            ?? $this->wargas()->where('status_warga', 'hidup')->where('status_hubungan', 'kepala_keluarga')->first()
            ?? $this->wargas()->where('status_warga', 'hidup')->first()
            ?? $this->wargas()->first();
    }

    public function ambilKeluarga()
    {
        return $this->ambilKepalaKeluarga()?->keluarga
            ?? $this->wargas()->first()?->keluarga
            ?? $this->keluarga;
    }
}
