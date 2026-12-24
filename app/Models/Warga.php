<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Warga extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'keluarga_id',
        'nik',
        'nama',
        'tempat_lahir',
        'tanggal_lahir',
        'jenis_kelamin',
        'agama',
        'pendidikan_terakhir',
        'alamat',
        'pekerjaan',
        'status_hubungan',
        'status_warga',
    ];

    protected $casts = [
        'tanggal_lahir' => 'date',
    ];

    public function keluarga()
    {
        return $this->belongsTo(Keluarga::class, 'keluarga_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function suratPemohon()
    {
        return $this->hasMany(Surat::class, 'pemohon_id');
    }

    public function suratTujuan()
    {
        return $this->hasMany(Surat::class, 'warga_tujuan_id');
    }

    public function riwayatPerubahan()
    {
        return $this->hasMany(Riwayat_Perubahan::class, 'warga_id');
    }

    // Urutkan anggota sesuai hierarki Kartu Keluarga lalu tanggal lahir tertua
    public function scopeUrutHierarkiKk($query)
    {
        return $query->orderByRaw("CASE 
            WHEN status_hubungan = 'kepala_keluarga' THEN 1 
            WHEN status_hubungan = 'suami' THEN 2 
            WHEN status_hubungan = 'istri' THEN 3 
            WHEN status_hubungan = 'anak' THEN 4 
            WHEN status_hubungan = 'menantu' THEN 5 
            WHEN status_hubungan = 'cucu' THEN 6 
            WHEN status_hubungan = 'orang_tua' THEN 7 
            WHEN status_hubungan = 'mertua' THEN 8 
            WHEN status_hubungan = 'famili_lain' THEN 9 
            ELSE 10 
        END ASC")->orderBy('tanggal_lahir', 'asc');
    }

    // Alihkan kepemilikan akun KK jika pemilik keluar dari status hidup; hapus akun jika seluruh anggota habis
    public function prosesTransferAkunOtomatis(): void
    {
        $akunLama = $this->user;
        $keluargaId = $this->keluarga_id;

        $this->update(['user_id' => null]);

        if (! $akunLama) {
            return;
        }

        if ($akunLama->username !== $this->nik) {
            return;
        }

        $anggotaHidup = self::where('keluarga_id', $keluargaId)
            ->where('status_warga', 'hidup')
            ->where('id', '!=', $this->id)
            ->get();

        if ($anggotaHidup->isEmpty()) {
            $akunLama->delete();
            return;
        }

        // Prioritas pewaris akun: Kepala Keluarga -> Pasangan -> Anak 17+ tertua -> Anggota tertua
        $pemilikBaru = $anggotaHidup->firstWhere('status_hubungan', 'kepala_keluarga');

        if (! $pemilikBaru) {
            $pemilikBaru = $anggotaHidup->first(fn ($w) => in_array($w->status_hubungan, ['istri', 'suami']));
        }

        if (! $pemilikBaru) {
            $pemilikBaru = $anggotaHidup
                ->filter(function ($w) {
                    if ($w->status_hubungan !== 'anak' || empty($w->tanggal_lahir)) {
                        return false;
                    }
                    return Carbon::parse($w->tanggal_lahir)->age >= 17;
                })
                ->sortBy('tanggal_lahir')
                ->first();
        }

        if (! $pemilikBaru) {
            $pemilikBaru = $anggotaHidup->sortBy('tanggal_lahir')->first();
        }

        if ($pemilikBaru) {
            $akunLama->update([
                'username' => $pemilikBaru->nik,
            ]);

            $pemilikBaru->update([
                'user_id' => $akunLama->id,
            ]);
        }
    }

    public static function normalisasiJenisKelamin(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        return ($value === 'perempuan') ? 'perempuan' : 'laki_laki';
    }

    public static function normalisasiStatusHubungan(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        $v = strtolower(trim(str_replace(['-', ' '], '_', $value)));
        $allowed = [
            'kepala_keluarga', 'suami', 'istri', 'anak', 'menantu',
            'cucu', 'orang_tua', 'mertua', 'famili_lain', 'lainnya',
        ];

        if (in_array($v, $allowed)) {
            return $v;
        }

        return match ($v) {
            'anak_kandung' => 'anak',
            'kepala' => 'kepala_keluarga',
            'famili' => 'famili_lain',
            default => 'lainnya',
        };
    }

    public static function normalisasiAgama(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        $v = strtolower(trim($value));
        $allowed = ['islam', 'katolik', 'protestan', 'buddha', 'hindu', 'konghucu'];

        if (in_array($v, $allowed)) {
            return $v;
        }

        if (str_contains($v, 'kristen') || str_contains($v, 'protestan')) {
            return 'protestan';
        }
        if (str_contains($v, 'katolik')) {
            return 'katolik';
        }

        return 'islam';
    }

    public const DAFTAR_PENDIDIKAN = [
        'tidak_belum_sekolah' => 'Tidak / Belum Sekolah',
        'belum_tamat_sd'      => 'Belum Tamat SD / Sederajat',
        'sd_sederajat'        => 'SD / Sederajat',
        'smp_sederajat'       => 'SMP / Sederajat',
        'sma_sederajat'       => 'SLTA / SMA / SMK / Sederajat',
        'd1_d2'               => 'Diploma I / II',
        'd3'                  => 'Diploma III',
        'd4_s1'               => 'Diploma IV / Strata 1 (S1)',
        's2'                  => 'Strata 2 (S2)',
        's3'                  => 'Strata 3 (S3)',
    ];

    public static function normalisasiPendidikan(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        if (isset(self::DAFTAR_PENDIDIKAN[$value])) {
            return $value;
        }

        $key = array_search($value, self::DAFTAR_PENDIDIKAN);

        return $key !== false ? $key : 'tidak_belum_sekolah';
    }

    public static function normalisasiStatusWarga(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        $v = strtolower(trim(str_replace([' ', '-', '(', ')'], '_', $value)));
        if (str_contains($v, 'hidup')) {
            return 'hidup';
        }
        if (str_contains($v, 'pindah_kk')) {
            return 'pindah_kk';
        }
        if (str_contains($v, 'pindah_rumah') || str_contains($v, 'pindah')) {
            return 'pindah_rumah';
        }
        if (str_contains($v, 'meninggal')) {
            return 'meninggal';
        }

        return 'hidup';
    }
}
