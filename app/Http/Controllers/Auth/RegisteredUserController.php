<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Keluarga;
use App\Models\User;
use App\Models\Warga;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class RegisteredUserController extends Controller
{
    public function create()
    {
        return view('public.register');
    }

    // Tolak NIK aktif/meninggal/pindah_rumah dan No. KK ganda; izinkan warga pindah_kk membentuk KK baru
    public function store(Request $request)
    {
        $request->validate([
            'no_kk'                 => ['required', 'string', 'size:16'],
            'status_tempat_tinggal' => ['required', 'in:tetap,kontrak,kos,menumpang'],
            'nik'                   => ['required', 'string', 'size:16'],
            'nama'                  => ['required', 'string', 'max:100'],
            'status_hubungan'       => ['nullable', 'string'],
            'jenis_kelamin'         => ['required', 'in:laki_laki,perempuan'],
            'alamat'                => ['required', 'string'],
            'no_hp'                 => ['required', 'string', 'max:20'],
        ], [
            'no_kk.required'                 => 'Nomor Kartu Keluarga (KK) wajib diisi.',
            'no_kk.size'                     => 'Nomor Kartu Keluarga harus tepat 16 digit.',
            'status_tempat_tinggal.required' => 'Silakan pilih status tempat tinggal Anda.',
            'status_tempat_tinggal.in'       => 'Pilihan status tempat tinggal tidak valid.',

            'nik.required'                   => 'Nomor Induk Kependudukan (NIK) wajib diisi.',
            'nik.size'                       => 'NIK harus tepat 16 digit.',
            'nama.required'                  => 'Nama lengkap wajib diisi sesuai KTP.',
            'nama.max'                       => 'Nama lengkap tidak boleh lebih dari 100 karakter.',
            'jenis_kelamin.required'         => 'Silakan pilih jenis kelamin Anda.',
            'jenis_kelamin.in'               => 'Pilihan jenis kelamin tidak valid.',

            'alamat.required'                => 'Alamat domisili lengkap wajib diisi.',
            'no_hp.required'                 => 'Nomor WhatsApp / HP aktif wajib diisi.',
            'no_hp.max'                      => 'Nomor WhatsApp / HP tidak boleh lebih dari 20 karakter.',
        ]);

        $noKk = trim($request->no_kk);
        $nik = trim($request->nik);

        $existingWarga = Warga::where('nik', $nik)->first();
        $kkSudahAda = Keluarga::where('no_kk', $noKk)->exists();

        if ($existingWarga) {
            if ($existingWarga->status_warga === 'hidup') {
                throw ValidationException::withMessages([
                    'nik' => 'NIK ini sudah terdaftar sebagai warga aktif dalam sistem. Silakan langsung masuk (login) ke akun Anda.',
                ]);
            }

            if ($existingWarga->status_warga === 'meninggal') {
                throw ValidationException::withMessages([
                    'nik' => 'NIK ini tercatat dengan status telah meninggal dunia. Silakan hubungi Pengurus RT jika terdapat kekeliruan data.',
                ]);
            }

            if ($existingWarga->status_warga === 'pindah_rumah') {
                throw ValidationException::withMessages([
                    'nik' => 'NIK ini tercatat telah pindah domisili keluar wilayah RT 04. Silakan hubungi Pengurus RT untuk aktivasi ulang.',
                ]);
            }

            if ($existingWarga->status_warga === 'pindah_kk') {
                if ($kkSudahAda) {
                    throw ValidationException::withMessages([
                        'no_kk' => 'Nomor Kartu Keluarga ini sudah terdaftar. Warga berstatus pindah KK yang ingin bergabung ke KK yang sudah ada harus melalui penambahan anggota oleh Admin RT.',
                    ]);
                }
            }
        } else {
            if ($kkSudahAda) {
                throw ValidationException::withMessages([
                    'no_kk' => 'Nomor Kartu Keluarga ini sudah terdaftar dalam sistem. Silakan masuk (login) menggunakan akun KK Anda atau hubungi Admin RT untuk menambah anggota.',
                ]);
            }
        }

        DB::transaction(function () use ($request, $existingWarga, $noKk, $nik) {
            $statusHubungan = Warga::normalisasiStatusHubungan($request->input('status_hubungan')) ?? 'kepala_keluarga';

            $keluarga = Keluarga::create([
                'no_kk'          => $noKk,
                'status_ekonomi' => 'mampu',
                'status_tinggal' => $request->status_tempat_tinggal,
                'alamat'         => $request->alamat,
            ]);

            // Username dan password awal akun KK menggunakan NIK pendaftar
            $user = User::where('username', $nik)->first();
            if ($user) {
                $user->update([
                    'password' => Hash::make($nik),
                    'no_telp'  => $request->no_hp,
                    'role'     => 'warga',
                ]);
            } else {    
                $user = User::create([
                    'username' => $nik,
                    'password' => Hash::make($nik),
                    'no_telp'  => $request->no_hp,
                    'role'     => 'warga',
                ]);
            }

            if ($existingWarga && $existingWarga->status_warga === 'pindah_kk') {
                $existingWarga->update([
                    'keluarga_id'         => $keluarga->id,
                    'user_id'             => $user->id,
                    'nama'                => $request->nama,
                    'tempat_lahir'        => $request->tempat_lahir ?? $existingWarga->tempat_lahir,
                    'tanggal_lahir'       => $request->tanggal_lahir ?? $existingWarga->tanggal_lahir,
                    'jenis_kelamin'       => $request->jenis_kelamin,
                    'agama'               => Warga::normalisasiAgama($request->agama) ?? $existingWarga->agama,
                    'pendidikan_terakhir' => Warga::normalisasiPendidikan($request->pendidikan ?? null) ?? $existingWarga->pendidikan_terakhir,
                    'pekerjaan'           => $request->pekerjaan ?? $existingWarga->pekerjaan,
                    'alamat'              => $request->alamat,
                    'status_hubungan'     => $statusHubungan,
                    'status_warga'        => 'hidup',
                ]);
            } else {
                Warga::create([
                    'user_id'             => $user->id,
                    'keluarga_id'         => $keluarga->id,
                    'nik'                 => $nik,
                    'nama'                => $request->nama,
                    'tempat_lahir'        => $request->tempat_lahir ?? null,
                    'tanggal_lahir'       => $request->tanggal_lahir ?? null,
                    'jenis_kelamin'       => $request->jenis_kelamin,
                    'agama'               => Warga::normalisasiAgama($request->agama),
                    'pendidikan_terakhir' => Warga::normalisasiPendidikan($request->pendidikan ?? null),
                    'pekerjaan'           => $request->pekerjaan ?? null,
                    'alamat'              => $request->alamat,
                    'status_hubungan'     => $statusHubungan,
                    'status_warga'        => 'hidup',
                ]);
            }

            event(new Registered($user));

            Auth::login($user);
        });

        return redirect()->route('warga.beranda')
            ->with('success', 'Pendaftaran akun berhasil! Kartu Keluarga baru telah terdaftar dan akun Anda kini aktif.');
    }
}
