<?php

namespace App\Http\Controllers\Warga;

use App\Enums\StatusSurat;
use App\Http\Controllers\Controller;
use App\Models\Surat;
use App\Models\Warga;
use Illuminate\Http\Request;

class SuratController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        $kepala = $user->ambilKepalaKeluarga();
        $keluarga = $user->ambilKeluarga();

        $anggotaKeluarga = $keluarga
            ? $keluarga->wargas()->where('status_warga', 'hidup')->urutHierarkiKk()->get()
            : collect();

        // Sertakan seluruh anggota (termasuk non-aktif) agar riwayat surat lama keluarga tetap tampil
        $keluargaWargaIds = $this->ambilDaftarIdKeluarga($user);

        $allSurats = Surat::with(['pemohon', 'wargaTujuan'])
            ->where(function ($q) use ($keluargaWargaIds) {
                $q->whereIn('pemohon_id', $keluargaWargaIds)
                  ->orWhereIn('warga_tujuan_id', $keluargaWargaIds);
            })
            ->urutPrioritasStatus()
            ->get();

        $statMenunggu = $allSurats->filter(fn($s) => $s->isMenunggu())->count();
        $statDisetujui = $allSurats->filter(fn($s) => $s->isDisetujui())->count();
        $statDitolak = $allSurats->filter(fn($s) => $s->isDitolak())->count();
        $totalSurat = $allSurats->count();

        $alamatKeluarga = ($kepala && !empty($kepala->alamat))
            ? $kepala->alamat
            : ($anggotaKeluarga->first(fn($w) => !empty($w->alamat))?->alamat ?? 'Jl. Melati Blok A No. 1, RT 04');

        $dataWargaMap = [];
        foreach ($anggotaKeluarga as $w) {
            $salutation = match ($w->status_hubungan) {
                'kepala_keluarga', 'suami' => 'Bpk. ',
                'istri' => 'Ibu ',
                default => '',
            };
            $tglLahirFormat = $w->tanggal_lahir ? $w->tanggal_lahir->translatedFormat('d F Y') : '-';
            $umur = $w->tanggal_lahir ? ' (' . $w->tanggal_lahir->age . ' Th)' : '';

            $dataWargaMap[$w->id] = [
                'id' => $w->id,
                'nama' => $salutation . $w->nama,
                'namaLengkap' => $w->nama,
                'nik' => $w->nik,
                'ttl' => ($w->tempat_lahir ? $w->tempat_lahir . ', ' : '') . $tglLahirFormat . $umur,
                'ttlSurat' => ($w->tempat_lahir ? $w->tempat_lahir . ', ' : '') . $tglLahirFormat,
                'jk' => $w->jenis_kelamin === 'laki_laki' ? 'Laki-Laki' : 'Perempuan',
                'agama' => ucfirst($w->agama ?? 'Islam'),
                'alamat' => $w->alamat ?? $alamatKeluarga,
                'hubungan' => ucwords(str_replace('_', ' ', $w->status_hubungan ?? 'Anggota')),
            ];
        }

        return view('warga.surat', compact(
            'allSurats',
            'anggotaKeluarga',
            'keluarga',
            'kepala',
            'statMenunggu',
            'statDisetujui',
            'statDitolak',
            'totalSurat',
            'dataWargaMap',
            'alamatKeluarga'
        ));
    }

    public function simpan(Request $request)
    {
        $request->validate([
            'warga_tujuan_id' => 'required|exists:wargas,id',
            'keperluan'       => 'required|string|min:5|max:1000',
        ], [
            'warga_tujuan_id.required' => 'Silakan pilih anggota keluarga yang diajukan surat.',
            'warga_tujuan_id.exists'   => 'Anggota keluarga yang dipilih tidak valid.',
            'keperluan.required'       => 'Keperluan pengajuan surat pengantar wajib diisi.',
            'keperluan.min'            => 'Keperluan pengajuan minimal berisi 5 karakter.',
        ]);

        $user = auth()->user();
        $kepala = $user->ambilKepalaKeluarga();
        $keluarga = $user->ambilKeluarga();

        $targetWarga = Warga::findOrFail($request->input('warga_tujuan_id'));

        // Pastikan warga tujuan berada dalam KK yang sama dan berstatus hidup
        if (! $keluarga || $targetWarga->keluarga_id !== $keluarga->id) {
            return back()->with('error', 'Anda hanya dapat mengajukan permohonan surat untuk anggota dalam Kartu Keluarga Anda.')->withInput();
        }

        if ($targetWarga->status_warga !== 'hidup') {
            return back()->with('error', 'Surat pengantar hanya dapat diajukan untuk anggota keluarga yang berstatus hidup.')->withInput();
        }

        $pemohon = $user->wargaPemilik ?? $kepala ?? $targetWarga;

        Surat::create([
            'pemohon_id'      => $pemohon->id,
            'warga_tujuan_id' => $targetWarga->id,
            'keperluan'       => trim($request->input('keperluan')),
            'nomor_surat'     => null,
            'status'          => StatusSurat::MENUNGGU,
            'alasan'          => null,
        ]);

        return redirect()->route('warga.surat')
            ->with('success', 'Pengajuan surat pengantar berhasil dikirim dan masuk dalam antrean verifikasi Pengurus RT 04.');
    }

    public function batalkan(Request $request, int $id)
    {
        $surat = Surat::findOrFail($id);
        $keluargaWargaIds = $this->ambilDaftarIdKeluarga(auth()->user());

        if (!in_array($surat->pemohon_id, $keluargaWargaIds) && !in_array($surat->warga_tujuan_id, $keluargaWargaIds)) {
            return back()->with('error', 'Anda tidak memiliki hak untuk membatalkan pengajuan surat ini.');
        }

        if (!$surat->isMenunggu()) {
            return back()->with('error', 'Hanya pengajuan surat dengan status Menunggu Verifikasi yang dapat dibatalkan.');
        }

        $surat->status = StatusSurat::DIBATALKAN;
        $surat->save();

        return redirect()->route('warga.surat')
            ->with('success', 'Pengajuan surat pengantar berhasil dibatalkan.');
    }

    public function cetak(int $id)
    {
        $surat = Surat::with(['pemohon', 'wargaTujuan'])->findOrFail($id);
        $keluargaWargaIds = $this->ambilDaftarIdKeluarga(auth()->user());

        if (!in_array($surat->pemohon_id, $keluargaWargaIds) && !in_array($surat->warga_tujuan_id, $keluargaWargaIds)) {
            return redirect()->route('warga.surat')->with('error', 'Anda tidak memiliki hak akses untuk mencetak surat ini.');
        }

        if (!$surat->isDisetujui()) {
            return redirect()->route('warga.surat')->with('error', 'Surat belum disetujui oleh Pengurus RT dan belum dapat dicetak.');
        }

        return view('warga.surat-cetak', compact('surat'));
    }

    private function ambilDaftarIdKeluarga($user): array
    {
        $keluarga = $user->ambilKeluarga();
        if ($keluarga) {
            return $keluarga->wargas()->pluck('id')->all();
        }

        $kepala = $user->ambilKepalaKeluarga();
        return $kepala ? [$kepala->id] : [];
    }
}
