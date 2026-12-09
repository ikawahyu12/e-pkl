<?php

namespace App\Services;

use App\Models\Notifikasi;
use App\Models\PenempatanPkl;

class GuruNotificationService
{
    public function buatUntukPenempatan(
        PenempatanPkl $penempatan,
        string $judul,
        string $pesan,
        string $tipe
    ): ?Notifikasi {
        $userId = $penempatan->guru?->user_id;
        if ($userId === null) {
            return null;
        }

        return Notifikasi::query()->create([
            'user_id' => $userId,
            'judul' => $judul,
            'pesan' => $pesan,
            'tipe' => $tipe,
            'tautan' => '/guru/siswa/'.$penempatan->siswa_id,
            'created_at' => now(),
        ]);
    }
}
