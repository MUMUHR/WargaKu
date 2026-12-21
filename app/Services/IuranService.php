<?php

namespace App\Services;

use App\Models\Iuran;
use App\Models\Keluarga;
use Carbon\Carbon;

// Logika utama buat ngurus semua proses iuran warga
class IuranService
{
    public const DAFTAR_BULAN = [
        1 => 'Januari', 
        2 => 'Februari', 
        3 => 'Maret', 
        4 => 'April',
        5 => 'Mei', 
        6 => 'Juni', 
        7 => 'Juli', 
        8 => 'Agustus',
        9 => 'September', 
        10 => 'Oktober', 
        11 => 'November', 
        12 => 'Desember',
    ];

    // Ambil harga/tarif iuran terbaru yang lagi berlaku (default Rp 75.000 kalau belum ada)
    public function ambilNominalStandar(): float
    {
        $nominal = Iuran::orderByRaw("CASE WHEN status = 'belum_lunas' THEN 1 ELSE 0 END DESC")
            ->orderByDesc('tahun')
            ->orderByDesc('bulan')
            ->orderByDesc('id')
            ->value('nominal');

        return (float) ($nominal ?? config('wargaku.nominal_iuran_awal', 75000));
    }

    // Ambil catatan keterangan iuran terbaru yang ditulis admin
    public function ambilCatatanTarifAdmin(): string
    {
        $catatan = Iuran::whereNotNull('catatan')
            ->where('catatan', '!=', '')
            ->orderByRaw("CASE WHEN status = 'belum_lunas' THEN 1 ELSE 0 END DESC")
            ->orderByDesc('tahun')
            ->orderByDesc('bulan')
            ->orderByDesc('id')
            ->value('catatan');

        return $catatan ?? 'Iuran operasional kebersihan sampah, keamanan pos ronda 24 jam, & kas sosial RT 04.';
    }

    // Cek mulai bulan berapa KK ini wajib bayar di tahun tertentu (13 artinya belum terdaftar)
    public function hitungBulanAwalTagih(Keluarga $keluarga, int $tahun): int
    {
        if (!$keluarga->created_at) {
            return 1;
        }

        $waktuDaftar  = $keluarga->created_at->copy()->timezone('Asia/Jakarta');
        $createdYear  = $waktuDaftar->year;
        $createdMonth = $waktuDaftar->month;

        if ($tahun < $createdYear) {
            return 13;
        }

        return ($tahun > $createdYear) ? 1 : $createdMonth;
    }

    // Otomatis bikin tagihan bulanan yang belum ada buat 1 KK yang masih aktif
    public function generateLazyIuranKeluarga(Keluarga $keluarga, int $tahun): void
    {
        if (!$keluarga->wargas()->where('status_warga', 'hidup')->exists()) {
            return;
        }

        $bulanAwal = $this->hitungBulanAwalTagih($keluarga, $tahun);
        if ($bulanAwal > 12) {
            return;
        }

        $existingBulan = Iuran::where('keluarga_id', $keluarga->id)
            ->where('tahun', $tahun)
            ->pluck('bulan')
            ->flip()
            ->all();

        $nominalDefault = null;
        $catatanDefault = null;
        $now            = now('Asia/Jakarta');
        $dataBaru       = [];

        for ($b = $bulanAwal; $b <= 12; $b++) {
            if (isset($existingBulan[$b])) {
                continue;
            }

            $nominalDefault ??= $this->ambilNominalStandar();
            $catatanDefault ??= $this->ambilCatatanTarifAdmin();

            $dataBaru[] = [
                'keluarga_id'   => $keluarga->id,
                'bulan'         => $b,
                'tahun'         => $tahun,
                'nominal'       => $nominalDefault,
                'status'        => 'belum_lunas',
                'catatan'       => $catatanDefault,
                'tanggal_bayar' => null,
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        if (!empty($dataBaru)) {
            Iuran::insertOrIgnore($dataBaru);
        }
    }

    // Otomatis bikin tagihan bulanan yang belum ada buat semua KK aktif sekaligus
    public function generateLazyIuranSemuaKeluargaAktif(int $tahun): void
    {
        $keluargasAktif = Keluarga::select('id', 'created_at')
            ->whereHas('wargas', function ($q) {
                $q->where('status_warga', 'hidup');
            })->get();

        if ($keluargasAktif->isEmpty()) {
            return;
        }

        $existingBulanPerKeluarga = Iuran::where('tahun', $tahun)
            ->select('keluarga_id', 'bulan')
            ->get()
            ->groupBy('keluarga_id')
            ->map(fn($items) => $items->pluck('bulan')->flip()->all());

        $nominalDefault = null;
        $catatanDefault = null;
        $now            = now('Asia/Jakarta');
        $dataBaru       = [];

        foreach ($keluargasAktif as $keluarga) {
            $bulanAwal = $this->hitungBulanAwalTagih($keluarga, $tahun);
            if ($bulanAwal > 12) {
                continue;
            }

            $bulanAda = $existingBulanPerKeluarga[$keluarga->id] ?? [];

            for ($b = $bulanAwal; $b <= 12; $b++) {
                if (isset($bulanAda[$b])) {
                    continue;
                }

                $nominalDefault ??= $this->ambilNominalStandar();
                $catatanDefault ??= $this->ambilCatatanTarifAdmin();

                $dataBaru[] = [
                    'keluarga_id'   => $keluarga->id,
                    'bulan'         => $b,
                    'tahun'         => $tahun,
                    'nominal'       => $nominalDefault,
                    'status'        => 'belum_lunas',
                    'catatan'       => $catatanDefault,
                    'tanggal_bayar' => null,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ];
            }
        }

        if (!empty($dataBaru)) {
            foreach (array_chunk($dataBaru, 100) as $chunk) {
                Iuran::insertOrIgnore($chunk);
            }
        }
    }

    // Siapkan data 12 kotak bulan (Jan-Des) beserta status lunas/belum/menunggak buat halaman warga
    public function formatCards12Bulan(Keluarga $keluarga, int $tahunDipilih, int $tahunBerjalan, int $bulanBerjalan): array
    {
        $iuranRecords = Iuran::where('keluarga_id', $keluarga->id)
            ->where('tahun', $tahunDipilih)
            ->get()
            ->keyBy('bulan');

        $bulanAwalTagih = $this->hitungBulanAwalTagih($keluarga, $tahunDipilih);
        $nominalStandar = $this->ambilNominalStandar();
        $cards12Bulan   = [];

        for ($b = 1; $b <= 12; $b++) {
            $namaBln = self::DAFTAR_BULAN[$b] ?? "Bulan {$b}";
            $record  = $iuranRecords->get($b);

            if (!$record && $b < $bulanAwalTagih) {
                $cards12Bulan[] = [
                    'bulan'               => $b,
                    'nama_bulan'          => "{$namaBln} {$tahunDipilih}",
                    'nominal_format'      => '-',
                    'status'              => 'na',
                    'badge_label'         => 'N/A',
                    'badge_class'         => 'month-badge--na',
                    'penanda_berjalan'    => false,
                    'info_tanggal'        => '-',
                    'is_lunas'            => false,
                    'footer_text'         => 'Dikecualikan dari Kewajiban',
                    'catatan'             => 'Dikecualikan dari kewajiban iuran',
                    'card_modifier_class' => 'month-card--na',
                ];
                continue;
            }

            $isLunas         = $record && $record->status === 'lunas';
            $isBulanBerjalan = !$isLunas && ($tahunDipilih === $tahunBerjalan && $b === $bulanBerjalan);
            $isMenunggak     = !$isLunas && (($tahunDipilih < $tahunBerjalan) || ($tahunDipilih === $tahunBerjalan && $b < $bulanBerjalan));

            $nominalValue  = $record ? (float) $record->nominal : $nominalStandar;
            $nominalFormat = 'Rp ' . number_format($nominalValue, 0, ',', '.');
            $catatan       = ($record && !empty($record->catatan)) ? $record->catatan : 'Iuran Kebersihan & Keamanan RT 04';

            if ($isLunas) {
                $tglBayar     = $record->tanggal_bayar ? Carbon::parse($record->tanggal_bayar)->locale('id')->translatedFormat('d M Y') : '-';
                $badgeLabel   = 'LUNAS';
                $badgeClass   = 'month-badge--lunas';
                $cardModifier = '';
                $infoTanggal  = "Dibayar: {$tglBayar}";
            } elseif ($isBulanBerjalan) {
                $badgeLabel   = 'BELUM LUNAS';
                $badgeClass   = 'month-badge--belum';
                $cardModifier = 'month-card--active';
                $infoTanggal  = '-';
            } elseif ($isMenunggak) {
                $badgeLabel   = 'MENUNGGAK';
                $badgeClass   = 'month-badge--menunggak';
                $cardModifier = 'month-card--menunggak';
                $infoTanggal  = '-';
            } else {
                $badgeLabel   = 'BELUM LUNAS';
                $badgeClass   = 'month-badge--belum';
                $cardModifier = '';
                $infoTanggal  = '-';
            }

            $cards12Bulan[] = [
                'bulan'               => $b,
                'nama_bulan'          => "{$namaBln} {$tahunDipilih}",
                'nominal_format'      => $nominalFormat,
                'status'              => $isLunas ? 'lunas' : 'belum_lunas',
                'badge_label'         => $badgeLabel,
                'badge_class'         => $badgeClass,
                'penanda_berjalan'    => $isBulanBerjalan,
                'info_tanggal'        => $infoTanggal,
                'is_lunas'            => $isLunas,
                'footer_text'         => 'Kas Wajib Bulanan RT 04',
                'catatan'             => $catatan,
                'card_modifier_class' => $cardModifier,
            ];
        }

        return $cards12Bulan;
    }

    // Simpan perubahan status 1 tagihan iuran jadi lunas ke database
    public function catatPelunasan(Iuran $iuran, ?string $tanggalBayar = null, ?float $nominal = null, ?string $catatan = null): Iuran
    {
        $waktuBayar = !empty($tanggalBayar)
            ? Carbon::parse($tanggalBayar, 'Asia/Jakarta')->setTimeFrom(Carbon::now('Asia/Jakarta'))
            : Carbon::now('Asia/Jakarta');

        $updateData = [
            'status'        => 'lunas',
            'tanggal_bayar' => $waktuBayar,
        ];

        if ($nominal !== null) {
            $updateData['nominal'] = max(0, $nominal);
        }

        if ($catatan !== null) {
            $updateData['catatan'] = trim($catatan) ?: null;
        }

        $iuran->update($updateData);

        return $iuran;
    }

    // Ubah nominal & catatan tagihan yang belum lunas mulai bulan ini sampai Desember
    public function aturStandarIuran(float $nominalBaru, ?string $catatanBaru, int $tahunBerjalan, int $bulanBerjalan): int
    {
        $updateData = [
            'nominal' => max(0, $nominalBaru),
        ];

        if ($catatanBaru !== null && trim($catatanBaru) !== '') {
            $updateData['catatan'] = trim($catatanBaru);
        }

        return Iuran::where('status', 'belum_lunas')
            ->where('tahun', $tahunBerjalan)
            ->where('bulan', '>=', $bulanBerjalan)
            ->update($updateData);
    }

    // Hitung 4 angka ringkasan kas (total masuk, KK lunas, belum lunas, dan total tunggakan) buat admin
    public function hitungStatistikAdmin(int $tahunBerjalan, int $bulanBerjalan): array
    {
        return [
            'totalPenerimaanKas' => (float) Iuran::where('status', 'lunas')->sum('nominal'),

            'totalKkLunasBulanIni' => Iuran::where('status', 'lunas')
                ->where('tahun', $tahunBerjalan)
                ->where('bulan', $bulanBerjalan)
                ->count(),

            'totalKkBelumBulanIni' => Iuran::where('status', 'belum_lunas')
                ->where('tahun', $tahunBerjalan)
                ->where('bulan', $bulanBerjalan)
                ->count(),

            'totalTunggakanKeseluruhan' => Iuran::where('status', 'belum_lunas')
                ->where('tahun', $tahunBerjalan)
                ->where('bulan', '<=', $bulanBerjalan)
                ->count(),
        ];
    }
}
