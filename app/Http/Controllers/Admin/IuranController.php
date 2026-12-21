<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Iuran;
use App\Services\IuranService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class IuranController extends Controller
{
    // Tampilkan halaman kelola iuran admin (statistik kas, daftar tunggakan, dan riwayat lunas)
    public function index(Request $request, IuranService $iuranService)
    {
        $now = Carbon::now('Asia/Jakarta');
        $tahunBerjalan = (int) $request->input('tahun', $now->year);
        $bulanBerjalan = (int) $request->input('bulan', $now->month);

        $iuranService->generateLazyIuranSemuaKeluargaAktif($now->year);

        $stat = $iuranService->hitungStatistikAdmin($tahunBerjalan, $bulanBerjalan);
        $totalPenerimaanKas = $stat['totalPenerimaanKas'];
        $totalKkLunasBulanIni = $stat['totalKkLunasBulanIni'];
        $totalKkBelumBulanIni = $stat['totalKkBelumBulanIni'];
        $totalTunggakanKeseluruhan = $stat['totalTunggakanKeseluruhan'];

        $nominalWajibSaatIni = $iuranService->ambilNominalStandar();
        $catatanTerkini = $iuranService->ambilCatatanTarifAdmin();

        $relasiKeluargaHidup = [
            'keluarga.kepalaKeluarga' => fn ($q) => $q->where('status_warga', 'hidup'),
            'keluarga.wargas' => fn ($q) => $q->where('status_warga', 'hidup'),
        ];

        $tunggakanQuery = Iuran::with($relasiKeluargaHidup)
            ->where('status', 'belum_lunas')
            ->where('tahun', $tahunBerjalan);

        if ($request->filled('search_tunggakan')) {
            $this->terapkanFilterPencarian($tunggakanQuery, $request->input('search_tunggakan'));
        }

        if ($request->filled('filter_ekonomi')) {
            $eko = $request->input('filter_ekonomi');
            $tunggakanQuery->whereHas('keluarga', function ($kq) use ($eko) {
                $kq->where('status_ekonomi', $eko);
            });
        }

        $daftarTunggakan = $tunggakanQuery
            ->orderByRaw('CASE WHEN bulan = ? THEN 1 WHEN bulan < ? THEN 2 ELSE 3 END ASC', [$bulanBerjalan, $bulanBerjalan])
            ->orderBy('bulan', 'desc')
            ->orderBy('keluarga_id', 'asc')
            ->get();

        $riwayatQuery = Iuran::with($relasiKeluargaHidup)
            ->where('status', 'lunas');

        if ($request->filled('search_riwayat')) {
            $this->terapkanFilterPencarian($riwayatQuery, $request->input('search_riwayat'));
        }

        if ($request->filled('filter_bulan')) {
            $riwayatQuery->where('bulan', (int) $request->input('filter_bulan'));
        }

        if ($request->filled('filter_tahun')) {
            $riwayatQuery->where('tahun', (int) $request->input('filter_tahun'));
        }

        $daftarRiwayat = $riwayatQuery
            ->orderBy('tanggal_bayar', 'desc')
            ->orderBy('updated_at', 'desc')
            ->get();

        $totalTerverifikasiLunas = $daftarRiwayat->sum('nominal');

        $namaBulanBerjalan = IuranService::DAFTAR_BULAN[$bulanBerjalan] ?? 'Bulan '.$bulanBerjalan;
        $periodeAktifTeks = "{$namaBulanBerjalan} {$tahunBerjalan}";

        return view('admin.iuran', compact(
            'tahunBerjalan',
            'bulanBerjalan',
            'namaBulanBerjalan',
            'periodeAktifTeks',
            'totalPenerimaanKas',
            'totalKkLunasBulanIni',
            'totalKkBelumBulanIni',
            'totalTunggakanKeseluruhan',
            'nominalWajibSaatIni',
            'catatanTerkini',
            'daftarTunggakan',
            'daftarRiwayat',
            'totalTerverifikasiLunas'
        ));
    }

    // Tandai 1 tagihan iuran KK jadi lunas saat admin klik konfirmasi bayar
    public function tandaiLunas(Request $request, int $id, IuranService $iuranService)
    {
        $iuran = Iuran::with('keluarga')->findOrFail($id);

        $validated = $request->validate([
            'tanggal_bayar' => ['nullable', 'date'],
            'nominal' => ['nullable', 'numeric', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $nominal = isset($validated['nominal'])
            ? (float) $validated['nominal']
            : null;

        $iuranService->catatPelunasan(
            $iuran,
            $validated['tanggal_bayar'] ?? null,
            $nominal,
            $validated['catatan'] ?? null
        );

        $bulanNama = IuranService::DAFTAR_BULAN[$iuran->bulan] ?? 'Bulan '.$iuran->bulan;
        $noKk = $iuran->keluarga?->no_kk ?? '-';

        return redirect()->back()->with('success', "Pembayaran iuran KK No. {$noKk} periode {$bulanNama} {$iuran->tahun} berhasil dicatat LUNAS.");
    }

    // Simpan perubahan tarif iuran bulanan baru dari form admin (berlaku bulan ini s.d. Desember)
    public function aturStandarIuran(Request $request, IuranService $iuranService)
    {
        $validated = $request->validate([
            'nominal' => ['required', 'numeric', 'min:1000'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $now = Carbon::now('Asia/Jakarta');
        $tahunBerjalan = $now->year;
        $bulanBerjalan = $now->month;
        $nominalBaru = (float) $validated['nominal'];
        $catatanBaru = isset($validated['catatan']) ? trim($validated['catatan']) : null;

        $affected = $iuranService->aturStandarIuran($nominalBaru, $catatanBaru, $tahunBerjalan, $bulanBerjalan);

        $namaBulan = IuranService::DAFTAR_BULAN[$bulanBerjalan] ?? 'Bulan '.$bulanBerjalan;
        $nominalFmt = 'Rp '.number_format($nominalBaru, 0, ',', '.');

        return redirect()->back()->with('success', "Standar iuran bulanan berhasil diperbarui menjadi {$nominalFmt} / KK mulai periode {$namaBulan} {$tahunBerjalan} hingga akhir tahun ({$affected} baris diperbarui).");
    }

    // Filter pencarian data iuran berdasarkan No. KK, nama warga yang masih hidup, atau alamat
    private function terapkanFilterPencarian(Builder $query, string $keyword): void
    {
        $q = trim($keyword);
        if ($q === '') {
            return;
        }

        $query->whereHas('keluarga', function ($kq) use ($q) {
            $kq->where('no_kk', 'like', "%{$q}%")
                ->orWhereHas('wargas', function ($wq) use ($q) {
                    $wq->where('status_warga', 'hidup')
                        ->where(function ($sub) use ($q) {
                            $sub->where('nama', 'like', "%{$q}%")
                                ->orWhere('alamat', 'like', "%{$q}%");
                        });
                });
        });
    }
}
