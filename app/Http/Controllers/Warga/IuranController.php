<?php

namespace App\Http\Controllers\Warga;

use App\Http\Controllers\Controller;
use App\Models\Iuran;
use App\Services\IuranService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class IuranController extends Controller
{
    // Tampilkan halaman status iuran 12 bulan milik keluarga warga yang lagi login
    public function index(Request $request, IuranService $iuranService)
    {
        $user = auth()->user();

        $keluarga = $user->ambilKeluarga();
        $kepala   = $user->ambilKepalaKeluarga();

        $now = Carbon::now('Asia/Jakarta');
        $tahunBerjalan = $now->year;
        $bulanBerjalan = $now->month;

        $tahunDipilih = (int) $request->input('tahun', $tahunBerjalan);

        if ($keluarga) {
            $iuranService->generateLazyIuranKeluarga($keluarga, $tahunBerjalan);
        }

        $daftarTahun = $keluarga 
            ? Iuran::where('keluarga_id', $keluarga->id)->distinct()->pluck('tahun')->toArray()
            : [];
        if (!in_array($tahunBerjalan, $daftarTahun)) {
            $daftarTahun[] = $tahunBerjalan;
        }
        rsort($daftarTahun);

        $cards12Bulan = $keluarga
            ? $iuranService->formatCards12Bulan($keluarga, $tahunDipilih, $tahunBerjalan, $bulanBerjalan)
            : [];

        $tarifStandar      = $iuranService->ambilNominalStandar();
        $catatanTarifAdmin = $iuranService->ambilCatatanTarifAdmin();

        $iuranBulanBerjalan = $keluarga 
            ? $keluarga->iurans()
                ->where('tahun', $tahunBerjalan)
                ->where('bulan', $bulanBerjalan)
                ->first()
            : null;

        $isBulanIniLunas      = $iuranBulanBerjalan?->status === 'lunas';
        $nominalBulanBerjalan = $iuranBulanBerjalan ? (float) $iuranBulanBerjalan->nominal : $tarifStandar;

        return view('warga.iuran', compact(
            'keluarga',
            'kepala',
            'tahunBerjalan',
            'bulanBerjalan',
            'tahunDipilih',
            'daftarTahun',
            'cards12Bulan',
            'isBulanIniLunas',
            'nominalBulanBerjalan',
            'tarifStandar',
            'catatanTarifAdmin'
        ));
    }
}
