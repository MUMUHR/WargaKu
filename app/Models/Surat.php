<?php

namespace App\Models;

use App\Enums\StatusSurat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Surat extends Model
{
    use HasFactory;

    protected $table = 'surats';

    protected $fillable = [
        'pemohon_id',
        'warga_tujuan_id',
        'keperluan',
        'nomor_surat',
        'status',
        'alasan',
    ];

    protected $casts = [
        'status' => StatusSurat::class,
    ];

    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(Warga::class, 'pemohon_id');
    }

    public function wargaTujuan(): BelongsTo
    {
        return $this->belongsTo(Warga::class, 'warga_tujuan_id');
    }

    public function isMenunggu(): bool
    {
        return $this->status === StatusSurat::MENUNGGU || $this->status?->value === 'menunggu';
    }

    public function isDisetujui(): bool
    {
        return $this->status === StatusSurat::DISETUJUI || $this->status?->value === 'disetujui';
    }

    public function isDitolak(): bool
    {
        return $this->status === StatusSurat::DITOLAK || $this->status?->value === 'ditolak';
    }

    public function isDibatalkan(): bool
    {
        return $this->status === StatusSurat::DIBATALKAN || $this->status?->value === 'dibatalkan';
    }

    // Format NNN/SP/RT04/{bulan_romawi}/{tahun}, reset ke 001 tiap pergantian tahun
    public static function generateNomorSurat(?int $tahun = null, ?int $bulan = null): string
    {
        $tahun = $tahun ?? (int) now()->format('Y');
        $bulan = $bulan ?? (int) now()->format('n');

        $bulanRomawiList = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];
        $bulanRomawi = $bulanRomawiList[$bulan] ?? 'I';

        $suratTahunIni = self::where('nomor_surat', 'like', "%/{$tahun}")
            ->pluck('nomor_surat');

        $maxUrutan = 0;
        foreach ($suratTahunIni as $no) {
            if (preg_match('/^(\d+)\/SP\//i', $no, $m)) {
                $num = (int) $m[1];
                if ($num > $maxUrutan) {
                    $maxUrutan = $num;
                }
            }
        }

        $nextUrutan = $maxUrutan + 1;
        $nomorUrutPad = str_pad((string) $nextUrutan, 3, '0', STR_PAD_LEFT);

        return "{$nomorUrutPad}/SP/RT04/{$bulanRomawi}/{$tahun}";
    }

    // Urutkan prioritas: menunggu -> disetujui -> lainnya, lalu terbaru
    public function scopeUrutPrioritasStatus($query)
    {
        return $query->orderByRaw("CASE WHEN status = 'menunggu' THEN 1 WHEN status = 'disetujui' THEN 2 ELSE 3 END")
            ->latest('id');
    }
}
