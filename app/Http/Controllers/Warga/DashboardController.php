<?php

namespace App\Http\Controllers\Warga;

use App\Http\Controllers\Controller;
use App\Models\Surat;
use App\Services\IuranService;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(IuranService $iuranService)
    {
        $user = auth()->user();
        
        $keluarga = $user->ambilKeluarga();
        $kepala   = $user->ambilKepalaKeluarga();

        $anggotaKeluarga = $keluarga ? $keluarga->wargas : collect();
        $anggotaHidup = $anggotaKeluarga->where('status_warga', 'hidup');

        $now           = Carbon::now('Asia/Jakarta')->locale('id');
        $bulanBerjalan = $now->month;
        $tahunBerjalan = $now->year;
        $namaBulan     = $now->translatedFormat('F');

        $iuranBulanIni = null;
        $isIuranLunas  = false;
        $nominalIuran  = $iuranService->ambilNominalStandar();

        if ($keluarga) {
            $iuranBulanIni = $keluarga->iurans()
                ->where('bulan', $bulanBerjalan)
                ->where('tahun', $tahunBerjalan)
                ->first();

            if ($iuranBulanIni) {
                $nominalIuran = (float) $iuranBulanIni->nominal;
                $isIuranLunas = ($iuranBulanIni->status === 'lunas');
            }
        }

        $wargaIds = $anggotaKeluarga->pluck('id')->all();

        $totalSuratMenunggu         = 0;
        $totalSuratSelesai          = 0;
        $totalPerubahanDataMenunggu = 0;
        $riwayatSuratTerakhir       = collect();

        if (!empty($wargaIds)) {
            $baseSuratQuery = Surat::where(function ($q) use ($wargaIds) {
                $q->whereIn('pemohon_id', $wargaIds)
                  ->orWhereIn('warga_tujuan_id', $wargaIds);
            });

            $totalSuratMenunggu = (clone $baseSuratQuery)->where('status', 'menunggu')->count();
            $totalSuratSelesai  = (clone $baseSuratQuery)->where('status', 'disetujui')->count();

            $riwayatSuratTerakhir = (clone $baseSuratQuery)
                ->with(['pemohon', 'wargaTujuan'])
                ->latest()
                ->take(5)
                ->get();
        }

        if ($keluarga) {
            $totalPerubahanDataMenunggu = $keluarga->riwayatPerubahan()
                ->where('status', 'menunggu')
                ->count();
        }

        return view('warga.beranda', compact(
            'user',
            'kepala',
            'keluarga',
            'namaBulan',
            'tahunBerjalan',
            'nominalIuran',
            'isIuranLunas',
            'iuranBulanIni',
            'totalSuratMenunggu',
            'totalSuratSelesai',
            'totalPerubahanDataMenunggu',
            'riwayatSuratTerakhir'
        ));
    }
}
