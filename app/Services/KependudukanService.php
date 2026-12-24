<?php

namespace App\Services;

use App\Models\Keluarga;
use App\Models\Riwayat_Perubahan;
use App\Models\User;
use App\Models\Warga;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use DomainException;

class KependudukanService
{
    public function hitungStatistikKependudukan(): array
    {
        return [
            'totalKkAktif' => Keluarga::whereHas('wargas', fn ($q) => $q->where('status_warga', 'hidup'))->count(),
            'totalWargaHidup' => Warga::where('status_warga', 'hidup')->count(),
            'totalLakiLaki' => Warga::where('status_warga', 'hidup')->where('jenis_kelamin', 'laki_laki')->count(),
            'totalPerempuan' => Warga::where('status_warga', 'hidup')->where('jenis_kelamin', 'perempuan')->count(),
            'totalMenungguVerifikasi' => Riwayat_Perubahan::where('status', 'menunggu')->count(),
        ];
    }

    public function getKeluargaQuery(Request $request): Builder
    {
        $query = Keluarga::with([
            'kepalaKeluarga' => fn ($q) => $q->where('status_warga', 'hidup'),
            'wargas' => fn ($q) => $q->where('status_warga', 'hidup'),
        ])->withCount([
            'wargas as jumlah_anggota_hidup' => fn ($q) => $q->where('status_warga', 'hidup'),
        ]);

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('no_kk', 'like', "%{$search}%")
                    ->orWhereHas('wargas', function ($wq) use ($search) {
                        $wq->where('nama', 'like', "%{$search}%")
                            ->orWhere('alamat', 'like', "%{$search}%")
                            ->orWhere('nik', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('status_tinggal')) {
            $query->where('status_tinggal', $request->input('status_tinggal'));
        }

        if ($request->filled('status_ekonomi')) {
            $query->where('status_ekonomi', $request->input('status_ekonomi'));
        }

        return $query;
    }

    public function tambahAnggotaOlehAdmin(Keluarga $keluarga, array $data): Warga
    {
        $nik = trim($data['nik'] ?? '');
        if (empty($nik)) {
            throw new InvalidArgumentException('Nomor Induk Kependudukan (NIK) wajib diisi.');
        }

        $existingWarga = Warga::where('nik', $nik)->first();
        $akunKk = $this->ambilAkunKeluarga($keluarga);
        $userId = $akunKk?->id;
        $alamat = $data['alamat'] ?? $keluarga->alamat;

        if ($existingWarga) {
            if ($existingWarga->keluarga_id == $keluarga->id && $existingWarga->status_warga === 'hidup') {
                throw new InvalidArgumentException('NIK sudah terdaftar pada Kartu Keluarga ini.');
            }

            // Alihkan warga pindah_kk ke KK tujuan tanpa duplikasi baris NIK
            if ($existingWarga->status_warga === 'pindah_kk') {
                $existingWarga->update(array_merge([
                    'keluarga_id'   => $keluarga->id,
                    'user_id'       => $userId,
                    'nama'          => $data['nama'],
                    'tempat_lahir'  => $data['tempat_lahir'] ?? $existingWarga->tempat_lahir,
                    'tanggal_lahir' => $data['tanggal_lahir'] ?? $existingWarga->tanggal_lahir,
                    'pekerjaan'     => $data['pekerjaan'] ?? $existingWarga->pekerjaan,
                    'alamat'        => $alamat,
                    'status_warga'  => 'hidup',
                ], $this->normalisasiAtributWarga($data, $existingWarga)));

                return $existingWarga;
            }

            throw new InvalidArgumentException('NIK sudah terdaftar dalam Kartu Keluarga lain.');
        }

        return Warga::create(array_merge([
            'keluarga_id'   => $keluarga->id,
            'user_id'       => $userId,
            'nik'           => $nik,
            'nama'          => $data['nama'],
            'tempat_lahir'  => $data['tempat_lahir'] ?? null,
            'tanggal_lahir' => $data['tanggal_lahir'] ?? null,
            'pekerjaan'     => $data['pekerjaan'] ?? null,
            'alamat'        => $alamat,
            'status_warga'  => 'hidup',
        ], $this->normalisasiAtributWarga($data)));
    }

    public function koreksiDataWarga(Warga $warga, array $data): Warga
    {
        $statusLama = $warga->status_warga;
        $statusBaru = Warga::normalisasiStatusWarga($data['status_warga'] ?? $data['status_keberadaan'] ?? null) ?? $statusLama;

        $updateData = array_merge([
            'nama'          => $data['nama'] ?? $warga->nama,
            'tempat_lahir'  => $data['tempat_lahir'] ?? $warga->tempat_lahir,
            'tanggal_lahir' => $data['tanggal_lahir'] ?? $warga->tanggal_lahir,
            'pekerjaan'     => $data['pekerjaan'] ?? $warga->pekerjaan,
            'alamat'        => $data['alamat'] ?? $warga->alamat,
            'status_warga'  => $statusBaru,
        ], $this->normalisasiAtributWarga($data, $warga));

        $newNik = ! empty($data['nik']) ? trim($data['nik']) : null;
        if ($newNik && $newNik !== $warga->nik) {
            $nikSudahAda = Warga::where('nik', $newNik)->where('id', '!=', $warga->id)->exists();
            if ($nikSudahAda) {
                throw new InvalidArgumentException("NIK {$newNik} sudah digunakan oleh warga lain.");
            }

            $updateData['nik'] = $newNik;

            // Sinkronkan username akun KK jika terikat dengan NIK lama
            if ($warga->user && $warga->user->username === $warga->nik) {
                $warga->user->update(['username' => $newNik]);
            }
        }

        $warga->update($updateData);

        if ($statusLama === 'hidup' && in_array($statusBaru, ['pindah_kk', 'meninggal', 'pindah_rumah'])) {
            $warga->prosesTransferAkunOtomatis();
        }

        return $warga;
    }

    public function ubahStatusKeluarga(Keluarga $keluarga, string $statusTinggal, string $statusEkonomi): Keluarga
    {
        $keluarga->update([
            'status_tinggal' => $statusTinggal,
            'status_ekonomi' => $statusEkonomi,
        ]);

        return $keluarga;
    }

    // Reset kata sandi akun KK kembali ke NIK pemilik akun aktif
    public function resetPasswordKeluarga(Keluarga $keluarga): User
    {
        $akun = $this->ambilAkunKeluarga($keluarga);

        if (! $akun) {
            throw new InvalidArgumentException('Akun login untuk Kartu Keluarga ini belum ditemukan.');
        }

        $akun->update([
            'password' => Hash::make($akun->username),
        ]);

        return $akun;
    }

    public function hapusAnggota(Warga $warga): void
    {
        // Kepala keluarga tidak boleh dihapus selama masih ada anggota hidup lain
        if ($warga->status_hubungan === 'kepala_keluarga') {
            $anggotaLain = Warga::where('keluarga_id', $warga->keluarga_id)
                ->where('id', '!=', $warga->id)
                ->where('status_warga', 'hidup')
                ->count();

            if ($anggotaLain > 0) {
                throw new DomainException("Tidak dapat menghapus Kepala Keluarga ({$warga->nama}) karena masih ada {$anggotaLain} anggota keluarga lainnya. Ubah status hubungan kepala keluarga terlebih dahulu.");
            }
        }

        $warga->prosesTransferAkunOtomatis();

        $warga->delete();
    }

    public function hapusKeluarga(Keluarga $keluarga): void
    {
        DB::transaction(function () use ($keluarga) {
            $akun = $this->ambilAkunKeluarga($keluarga);

            if ($akun && $akun->role !== 'admin') {
                $akun->delete();
            }

            $keluarga->delete();
        });
    }

    private function normalisasiAtributWarga(array $data, ?Warga $warga = null): array
    {
        return [
            'jenis_kelamin' => Warga::normalisasiJenisKelamin($data['jenis_kelamin'] ?? $data['jk'] ?? null)
                ?? $warga?->jenis_kelamin ?? 'laki_laki',
            'status_hubungan' => Warga::normalisasiStatusHubungan($data['status_hubungan'] ?? $data['shdk'] ?? null)
                ?? $warga?->status_hubungan ?? 'anak',
            'agama' => Warga::normalisasiAgama($data['agama'] ?? null)
                ?? $warga?->agama ?? 'islam',
            'pendidikan_terakhir' => Warga::normalisasiPendidikan($data['pendidikan_terakhir'] ?? $data['pendidikan'] ?? null)
                ?? $warga?->pendidikan_terakhir ?? 'tidak_belum_sekolah',
        ];
    }

    public function ambilAkunKeluarga(Keluarga $keluarga): ?User
    {
        return $keluarga->ambilAkunUser();
    }
}
