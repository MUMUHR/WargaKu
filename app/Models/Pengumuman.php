<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pengumuman extends Model
{
    use HasFactory;

    protected $table = 'pengumumen';

    protected $fillable = [
        'judul',
        'isi',
        'gambar',
        'status_publikasi',
    ];

    /**
     * Cast attributes.
     */
    protected function casts(): array
    {
        return [
            'status_publikasi' => \App\Enums\StatusPublikasi::class,
        ];
    }
}