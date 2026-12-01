<?php

namespace App\Http\Controllers\Api\V1\Siswa;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\PenempatanPkl;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfilController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $siswa = $user->siswa;

        if (! $siswa) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan',
            ], 404);
        }

        $siswa->load('kelas.jurusan');
        $kelasOptions = Kelas::query()
            ->with('jurusan:id,nama')
            ->orderBy('nama')
            ->get(['id', 'nama', 'jurusan_id']);

        $penempatan = PenempatanPkl::with(['instansi', 'pic', 'guru'])
            ->where('siswa_id', $siswa->id)
            ->where('status', '!=', 'dibatalkan')
            ->orderByDesc('tanggal_mulai')
            ->first();

        $pkl = null;
        $guruPembimbing = null;

        if ($penempatan) {
            $picInstansi = $penempatan->pic;
            if (! $picInstansi && $penempatan->instansi) {
                $picInstansi = $penempatan->instansi
                    ->picInstansi()
                    ->where('aktif', true)
                    ->orderBy('nama')
                    ->first();
            }

            $namaPembimbingLapangan = trim((string) ($picInstansi?->nama ?? ''));
            $kontakPembimbingLapangan = trim((string) ($picInstansi?->no_hp ?? ''));

            if ($namaPembimbingLapangan === '') {
                $namaPembimbingLapangan = trim((string) ($penempatan->instansi?->nama_penanggung_jawab ?? ''));
            }
            if ($kontakPembimbingLapangan === '') {
                $kontakPembimbingLapangan = trim((string) ($penempatan->instansi?->telepon ?? ''));
            }

            $pkl = [
                'status'              => $penempatan->status,
                'nama_perusahaan'     => $penempatan->instansi?->nama,
                'alamat_instansi'     => $penempatan->instansi?->alamat,
                'pembimbing_lapangan' => $namaPembimbingLapangan ?: null,
                'kontak_pembimbing'   => $kontakPembimbingLapangan ?: null,
                'tanggal_mulai'       => $penempatan->tanggal_mulai?->toDateString(),
                'tanggal_selesai'     => $penempatan->tanggal_selesai?->toDateString(),
            ];

            if ($penempatan->guru) {
                $guruUser = User::find($penempatan->guru->user_id);
                $guruPembimbing = [
                    'nama'  => $penempatan->guru->nama_lengkap,
                    'no_hp' => $penempatan->guru->no_hp,
                    'email' => $guruUser?->email,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'username'        => $user->username,
                'email'           => $user->email,
                'nama_tampilan'   => $user->nama_tampilan,
                'foto_url'        => $user->foto_profil
                    ? Storage::disk('public')->url($user->foto_profil)
                    : null,
                'kelas_id'        => $siswa->kelas_id,
                'kelas'           => $siswa->kelas?->nama,
                'jurusan'         => $siswa->kelas?->jurusan?->nama,
                'kelas_options'   => $kelasOptions,
                'siswa'           => $siswa,
                'pkl'             => $pkl,
                'guru_pembimbing' => $guruPembimbing,
            ],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'nama_lengkap' => 'nullable|string|max:120',
            'no_hp'        => 'nullable|string|max:20',
            'alamat'       => 'nullable|string',
            'kelas_id'     => ['sometimes', 'required', 'integer', Rule::exists('kelas', 'id')],
            'foto'         => 'nullable|image|max:2048',
        ]);

        $user = $request->user();
        $siswa = $user->siswa;

        if (! $siswa) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan',
            ], 404);
        }

        $nama = trim($data['nama_lengkap'] ?? '');

        $siswa->update([
            'nama_lengkap' => $nama !== '' ? $nama : $siswa->nama_lengkap,
            'no_hp'        => $data['no_hp'] ?? $siswa->no_hp,
            'alamat'       => $data['alamat'] ?? $siswa->alamat,
            'kelas_id'     => $data['kelas_id'] ?? $siswa->kelas_id,
        ]);

        if ($nama !== '') {
            $user->nama_tampilan = $nama;
        }

        if ($request->hasFile('foto')) {
            if ($user->foto_profil) {
                Storage::disk('public')->delete($user->foto_profil);
            }
            $user->foto_profil = $request->file('foto')->store('foto-siswa', 'public');
        }

        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui',
            'data'    => $siswa->fresh(),
        ]);
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'password_lama' => 'required|string',
            'password_baru' => 'required|string|min:8|confirmed|different:password_lama',
        ]);

        $user = $request->user();

        if (! Hash::check($data['password_lama'], $user->password_hash)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi lama salah.',
            ], 422);
        }

        $user->password_hash = Hash::make($data['password_baru']);
        $user->wajib_ganti_password = false;
        $user->save();

        // Logout perangkat lain, token yang sedang dipakai tetap hidup
        $currentId = $request->user()->currentAccessToken()?->id;
        $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil diubah.',
        ]);
    }
}