<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StatusSurat;
use App\Http\Controllers\Controller;
use App\Models\Surat;
use Illuminate\Http\Request;

class SuratController extends Controller
{
    public function index(Request $request)
    {
        $statMenunggu = Surat::where('status', StatusSurat::MENUNGGU->value)->count();
        $statDisetujui = Surat::where('status', StatusSurat::DISETUJUI->value)->count();
        $statDitolak = Surat::where('status', StatusSurat::DITOLAK->value)->count();
        $totalSurat = Surat::count();

        $query = Surat::with(['pemohon', 'wargaTujuan']);

        if ($request->filled('status')) {
            $statusInput = strtolower($request->input('status'));
            $query->where('status', $statusInput);
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nomor_surat', 'like', "%{$search}%")
                  ->orWhere('keperluan', 'like', "%{$search}%")
                  ->orWhereHas('pemohon', function ($sub) use ($search) {
                      $sub->where('nama', 'like', "%{$search}%")
                          ->orWhere('nik', 'like', "%{$search}%");
                  })
                  ->orWhereHas('wargaTujuan', function ($sub) use ($search) {
                      $sub->where('nama', 'like', "%{$search}%")
                          ->orWhere('nik', 'like', "%{$search}%");
                  });
            });
        }

        $surats = $query->urutPrioritasStatus()->get();

        $rekomendasiNomorSurat = Surat::generateNomorSurat();

        return view('admin.surat', compact(
            'surats',
            'statMenunggu',
            'statDisetujui',
            'statDitolak',
            'totalSurat',
            'rekomendasiNomorSurat'
        ));
    }

    public function preview(int $id)
    {
        $surat = Surat::with(['pemohon', 'wargaTujuan'])->findOrFail($id);
        $rekomendasiNomorSurat = $surat->nomor_surat ?? Surat::generateNomorSurat();

        return view('admin.surat-preview', compact('surat', 'rekomendasiNomorSurat'));
    }

    public function setujui(Request $request, int $id)
    {
        $surat = Surat::findOrFail($id);

        if (! $surat->isMenunggu()) {
            return back()->with('error', 'Hanya permohonan surat dengan status Menunggu yang dapat disetujui.');
        }

        $nomorSurat = $request->filled('nomor_surat')
            ? trim($request->input('nomor_surat'))
            : Surat::generateNomorSurat();

        $isDuplicate = Surat::where('nomor_surat', $nomorSurat)
            ->where('id', '!=', $surat->id)
            ->exists();

        if ($isDuplicate) {
            return back()->with('error', "Nomor surat '{$nomorSurat}' sudah digunakan pada surat lain.")->withInput();
        }

        $surat->update([
            'nomor_surat' => $nomorSurat,
            'status'      => StatusSurat::DISETUJUI,
            'alasan'      => null,
        ]);

        return redirect()->route('admin.surat')
            ->with('success', "Permohonan surat pengantar untuk {$surat->wargaTujuan?->nama} berhasil disetujui dengan Nomor Surat: {$nomorSurat}.");
    }

    public function tolak(Request $request, int $id)
    {
        $surat = Surat::findOrFail($id);

        if (! $surat->isMenunggu()) {
            return back()->with('error', 'Hanya permohonan surat dengan status Menunggu yang dapat ditolak.');
        }

        $request->validate([
            'alasan' => 'nullable|string|max:1000',
        ]);

        $alasan = $request->filled('alasan')
            ? trim($request->input('alasan'))
            : 'Berkas permohonan belum melengkapi persyaratan administrasi lingkungan RT.';

        $surat->update([
            'status' => StatusSurat::DITOLAK,
            'alasan' => $alasan,
        ]);

        return redirect()->route('admin.surat')
            ->with('info', "Permohonan surat pengantar telah ditolak dengan catatan alasan.");
    }
}
