<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Rekapitulasi presensi dan jurnal PKL untuk halaman Laporan Admin.
 *
 * Ketentuan:
 * - Beberapa sesi pada tanggal yang sama dihitung satu hari.
 * - Izin dan sakit dihitung berdasarkan jadwal presensi.
 * - Pengajuan izin dan sakit hanya dihitung jika disetujui.
 * - Kehadiran memiliki prioritas jika terjadi benturan dengan izin/sakit.
 * - Hari terjadwal yang sudah lewat tanpa catatan dihitung alpha.
 * - Tanggal mendatang tidak dihitung.
 * - Penempatan dibatalkan tidak ikut dihitung.
 */
class LaporanService
{
    public const BATAS_BARIS = 5000;

    /**
     * Mengambil pilihan filter periode dan jurusan.
     */
    public function filter(): array
    {
        $periode = array_map(
            static fn (object $row): array => [
                'id' => (int) $row->id,
                'nama' => $row->nama,
                'tanggal_mulai' => $row->tanggal_mulai,
                'tanggal_selesai' => $row->tanggal_selesai,
                'status' => $row->status,
            ],
            DB::select(
                'SELECT id, nama, tanggal_mulai, tanggal_selesai, status
                 FROM periode_pkl
                 ORDER BY tanggal_mulai DESC, id DESC'
            )
        );

        $jurusan = array_map(
            static fn (object $row): array => [
                'kode' => strtoupper((string) $row->kode),
                'nama' => $row->nama,
            ],
            DB::select(
                "SELECT kode, nama
                 FROM jurusan
                 WHERE kode IS NOT NULL AND kode <> ''
                 ORDER BY kode ASC"
            )
        );

        return [
            'periode' => $periode,
            'jurusan' => $jurusan,
            'periode_default_id' => $this->periodeDefaultId($periode),
        ];
    }

    /**
     * Menentukan periode default.
     */
    public function periodeDefaultId(?array $periode = null): ?int
    {
        $periode ??= $this->filter()['periode'];

        foreach ($periode as $item) {
            if ($item['status'] === 'berjalan') {
                return $item['id'];
            }
        }

        return $periode[0]['id'] ?? null;
    }

    /**
     * Mengambil detail periode.
     */
    public function periode(?int $periodeId): ?array
    {
        $periodeId ??= $this->periodeDefaultId();

        if ($periodeId === null) {
            return null;
        }

        $row = DB::selectOne(
            'SELECT id, nama, tanggal_mulai, tanggal_selesai, status
             FROM periode_pkl
             WHERE id = ?',
            [$periodeId]
        );

        return $row ? [
            'id' => (int) $row->id,
            'nama' => $row->nama,
            'tanggal_mulai' => $row->tanggal_mulai,
            'tanggal_selesai' => $row->tanggal_selesai,
            'status' => $row->status,
        ] : null;
    }

    /**
     * Mengambil detail jurusan.
     */
    public function jurusan(?string $kode): ?array
    {
        if ($kode === null || $kode === '') {
            return null;
        }

        $row = DB::selectOne(
            'SELECT kode, nama
             FROM jurusan
             WHERE kode = ?',
            [strtoupper($kode)]
        );

        return $row ? [
            'kode' => strtoupper((string) $row->kode),
            'nama' => $row->nama,
        ] : null;
    }

    /**
     * Rekap presensi per siswa.
     *
     * Perhitungan dilakukan berdasarkan tanggal unik yang memiliki sesi
     * presensi, sehingga beberapa shift pada tanggal yang sama tidak
     * menggandakan jumlah hari.
     */
    public function presensi(?int $periodeId, ?string $jurusan): array
    {
        $periode = $this->periode($periodeId);
        $jurusanData = $this->jurusan($jurusan);

        if ($periode === null) {
            return $this->kosong('presensi', null, $jurusanData);
        }

        $joinDetail = "
            LEFT JOIN (
                SELECT
                    jadwal.penempatan_id,

                    SUM(
                        CASE
                            WHEN COALESCE(harian.ada_hadir, 0) = 1
                            THEN 1 ELSE 0
                        END
                    ) AS hadir,

                    SUM(
                        CASE
                            WHEN COALESCE(harian.ada_hadir, 0) = 0
                             AND (
                                COALESCE(harian.ada_izin, 0) = 1
                                OR EXISTS (
                                    SELECT 1
                                    FROM pengajuan_izin pi
                                    WHERE pi.penempatan_id = jadwal.penempatan_id
                                      AND pi.jenis = 'izin'
                                      AND pi.status = 'disetujui'
                                      AND jadwal.tanggal BETWEEN
                                          pi.tanggal_mulai AND pi.tanggal_selesai
                                )
                             )
                            THEN 1 ELSE 0
                        END
                    ) AS izin,

                    SUM(
                        CASE
                            WHEN COALESCE(harian.ada_hadir, 0) = 0
                             AND COALESCE(harian.ada_izin, 0) = 0
                             AND (
                                COALESCE(harian.ada_sakit, 0) = 1
                                OR EXISTS (
                                    SELECT 1
                                    FROM pengajuan_izin pi
                                    WHERE pi.penempatan_id = jadwal.penempatan_id
                                      AND pi.jenis = 'sakit'
                                      AND pi.status = 'disetujui'
                                      AND jadwal.tanggal BETWEEN
                                          pi.tanggal_mulai AND pi.tanggal_selesai
                                )
                             )
                            THEN 1 ELSE 0
                        END
                    ) AS sakit,

                    SUM(
                        CASE
                            WHEN COALESCE(harian.ada_hadir, 0) = 0
                             AND COALESCE(harian.ada_izin, 0) = 0
                             AND COALESCE(harian.ada_sakit, 0) = 0
                             AND COALESCE(harian.ada_belum_lengkap, 0) = 0
                             AND (
                                COALESCE(harian.ada_alpha, 0) = 1
                                OR harian.penempatan_id IS NULL
                             )
                             AND NOT EXISTS (
                                SELECT 1
                                FROM pengajuan_izin pi
                                WHERE pi.penempatan_id = jadwal.penempatan_id
                                  AND pi.status = 'disetujui'
                                  AND jadwal.tanggal BETWEEN
                                      pi.tanggal_mulai AND pi.tanggal_selesai
                             )
                            THEN 1 ELSE 0
                        END
                    ) AS alpha,

                    SUM(
                        CASE
                            WHEN COALESCE(harian.ada_hadir, 0) = 0
                             AND COALESCE(harian.ada_izin, 0) = 0
                             AND COALESCE(harian.ada_sakit, 0) = 0
                             AND COALESCE(harian.ada_alpha, 0) = 0
                             AND COALESCE(harian.ada_belum_lengkap, 0) = 1
                            THEN 1 ELSE 0
                        END
                    ) AS belum_lengkap,

                    MAX(harian.presensi_terakhir) AS presensi_terakhir

                FROM (
                    SELECT DISTINCT
                        pp2.id AS penempatan_id,
                        sp.tanggal
                    FROM penempatan_pkl pp2
                    INNER JOIN sesi_presensi sp
                        ON sp.tanggal BETWEEN ? AND ?
                    INNER JOIN pengaturan_presensi peng
                        ON peng.id = sp.pengaturan_id
                       AND peng.instansi_id = pp2.instansi_id
                    LEFT JOIN sesi_presensi_penempatan spp
                        ON spp.sesi_id = sp.id
                       AND spp.penempatan_id = pp2.id
                    WHERE pp2.status <> 'dibatalkan'
                      AND (
                          spp.penempatan_id IS NOT NULL
                          OR NOT EXISTS (
                              SELECT 1
                              FROM sesi_presensi_penempatan spp2
                              WHERE spp2.sesi_id = sp.id
                          )
                      )
                ) jadwal

                LEFT JOIN (
                    SELECT
                        p.penempatan_id,
                        p.tanggal,
                        MAX(p.status_harian = 'hadir') AS ada_hadir,
                        MAX(p.status_harian = 'izin') AS ada_izin,
                        MAX(p.status_harian = 'sakit') AS ada_sakit,
                        MAX(p.status_harian = 'alpha') AS ada_alpha,
                        MAX(p.status_harian = 'belum_lengkap') AS ada_belum_lengkap,
                        MAX(p.tanggal) AS presensi_terakhir
                    FROM presensi p
                    GROUP BY p.penempatan_id, p.tanggal
                ) harian
                    ON harian.penempatan_id = jadwal.penempatan_id
                   AND harian.tanggal = jadwal.tanggal

                WHERE jadwal.tanggal <= CURDATE()

                GROUP BY jadwal.penempatan_id
            ) p ON p.penempatan_id = pp.id
        ";

        $joinBindings = [
            $periode['tanggal_mulai'],
            $periode['tanggal_selesai'],
        ];

        [$sql, $bindings] = $this->kerangka(
            "
                COALESCE(SUM(p.hadir), 0) AS hadir,
                COALESCE(SUM(p.izin), 0) AS izin,
                COALESCE(SUM(p.sakit), 0) AS sakit,
                COALESCE(SUM(p.alpha), 0) AS alpha,
                COALESCE(SUM(p.belum_lengkap), 0) AS belum_lengkap,
                MAX(p.presensi_terakhir) AS presensi_terakhir
            ",
            $joinDetail,
            $periode['id'],
            $jurusanData['kode'] ?? null,
            $joinBindings
        );

        $hasil = DB::select($sql, $bindings);

        $terpotong = count($hasil) > self::BATAS_BARIS;
        $hasil = array_slice($hasil, 0, self::BATAS_BARIS);

        $rows = [];

        $total = [
            'hadir' => 0,
            'izin' => 0,
            'sakit' => 0,
            'alpha' => 0,
            'belum_lengkap' => 0,
        ];

        $terakhir = null;

        foreach ($hasil as $row) {
            $hadir = (int) $row->hadir;
            $izin = (int) $row->izin;
            $sakit = (int) $row->sakit;
            $alpha = (int) $row->alpha;
            $belum = (int) $row->belum_lengkap;

            $hari = $hadir + $izin + $sakit + $alpha + $belum;

            $total['hadir'] += $hadir;
            $total['izin'] += $izin;
            $total['sakit'] += $sakit;
            $total['alpha'] += $alpha;
            $total['belum_lengkap'] += $belum;

            if (
                $row->presensi_terakhir !== null
                && (
                    $terakhir === null
                    || $row->presensi_terakhir > $terakhir
                )
            ) {
                $terakhir = $row->presensi_terakhir;
            }

            $rows[] = [
                'nis' => $row->nis,
                'nama' => $row->nama,
                'kelas' => $row->kelas,
                'instansi' => $row->instansi,
                'hadir' => $hadir,
                'izin' => $izin,
                'sakit' => $sakit,
                'alpha' => $alpha,
                'belum_lengkap' => $belum,
                'persentase' => $hari > 0
                    ? round($hadir / $hari * 100, 1)
                    : null,
            ];
        }

        $hariTotal = array_sum($total);

        return [
            'periode' => $periode,
            'jurusan' => $jurusanData,
            'ringkasan' => [
                'total_siswa' => count($rows),
                'total_hari_tercatat' => $hariTotal,
                'hadir' => $total['hadir'],
                'izin' => $total['izin'],
                'sakit' => $total['sakit'],
                'alpha' => $total['alpha'],
                'belum_lengkap' => $total['belum_lengkap'],
                'persentase_kehadiran' => $hariTotal > 0
                    ? round($total['hadir'] / $hariTotal * 100, 1)
                    : null,
                'presensi_terakhir' => $terakhir,
            ],
            'rows' => $rows,
            'terpotong' => $terpotong,
        ];
    }

    /**
     * Rekap jurnal kegiatan per siswa.
     */
    public function jurnal(?int $periodeId, ?string $jurusan): array
    {
        $periode = $this->periode($periodeId);
        $jurusanData = $this->jurusan($jurusan);

        if ($periode === null) {
            return $this->kosong('jurnal', null, $jurusanData);
        }

        [$sql, $bindings] = $this->kerangka(
            "
                COUNT(jr.id) AS masuk,
                COALESCE(
                    SUM(CASE WHEN jr.status = 'disetujui' THEN 1 ELSE 0 END),
                    0
                ) AS terverifikasi,
                COALESCE(
                    SUM(CASE WHEN jr.status = 'menunggu' THEN 1 ELSE 0 END),
                    0
                ) AS menunggu,
                COALESCE(
                    SUM(CASE WHEN jr.status = 'revisi' THEN 1 ELSE 0 END),
                    0
                ) AS revisi
            ",
            'LEFT JOIN jurnal jr ON jr.penempatan_id = pp.id',
            $periode['id'],
            $jurusanData['kode'] ?? null
        );

        $hasil = DB::select($sql, $bindings);

        $terpotong = count($hasil) > self::BATAS_BARIS;
        $hasil = array_slice($hasil, 0, self::BATAS_BARIS);

        $rows = [];

        $total = [
            'masuk' => 0,
            'terverifikasi' => 0,
            'menunggu' => 0,
            'revisi' => 0,
        ];

        foreach ($hasil as $row) {
            $item = [
                'nis' => $row->nis,
                'nama' => $row->nama,
                'kelas' => $row->kelas,
                'instansi' => $row->instansi,
                'masuk' => (int) $row->masuk,
                'terverifikasi' => (int) $row->terverifikasi,
                'menunggu' => (int) $row->menunggu,
                'revisi' => (int) $row->revisi,
            ];

            foreach ($total as $kunci => $_) {
                $total[$kunci] += $item[$kunci];
            }

            $rows[] = $item;
        }

        return [
            'periode' => $periode,
            'jurusan' => $jurusanData,
            'ringkasan' => [
                'total_siswa' => count($rows),
                'jurnal_masuk' => $total['masuk'],
                'terverifikasi' => $total['terverifikasi'],
                'perlu_review' => $total['menunggu'],
                'revisi' => $total['revisi'],
                'persentase_terverifikasi' => $total['masuk'] > 0
                    ? round($total['terverifikasi'] / $total['masuk'] * 100, 1)
                    : null,
            ],
            'rows' => $rows,
            'terpotong' => $terpotong,
        ];
    }

    /**
     * Ringkasan laporan presensi dan jurnal.
     */
    public function ringkasan(?int $periodeId, ?string $jurusan): array
    {
        $presensi = $this->presensi($periodeId, $jurusan);
        $jurnal = $this->jurnal($periodeId, $jurusan);

        return [
            'periode' => $presensi['periode'],
            'jurusan' => $presensi['jurusan'],
            'presensi' => $presensi['ringkasan'],
            'jurnal' => $jurnal['ringkasan'],
        ];
    }

    /**
     * Kerangka query satu baris per penempatan PKL.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function kerangka(
        string $agregat,
        string $joinDetail,
        int $periodeId,
        ?string $jurusanKode,
        array $joinBindings = []
    ): array {
        $bindings = array_merge($joinBindings, [$periodeId]);

        $filterJurusan = '';

        if ($jurusanKode !== null) {
            $filterJurusan = ' AND j.kode = ?';
            $bindings[] = $jurusanKode;
        }

        $sql = "
            SELECT
                s.nis,
                s.nama_lengkap AS nama,
                k.nama AS kelas,
                i.nama AS instansi,
                {$agregat}
            FROM penempatan_pkl pp
            JOIN siswa s ON s.id = pp.siswa_id
            JOIN instansi i ON i.id = pp.instansi_id
            LEFT JOIN kelas k ON k.id = s.kelas_id
            LEFT JOIN jurusan j ON j.id = k.jurusan_id
            {$joinDetail}
            WHERE pp.periode_id = ?
              AND pp.status <> 'dibatalkan'
              {$filterJurusan}
            GROUP BY
                pp.id,
                s.id,
                s.nis,
                s.nama_lengkap,
                k.nama,
                i.nama
            ORDER BY k.nama ASC, s.nama_lengkap ASC
            LIMIT " . (self::BATAS_BARIS + 1);

        return [$sql, $bindings];
    }

    /**
     * Respons laporan kosong.
     */
    private function kosong(
        string $jenis,
        ?array $periode,
        ?array $jurusan
    ): array {
        $ringkasan = $jenis === 'presensi'
            ? [
                'total_siswa' => 0,
                'total_hari_tercatat' => 0,
                'hadir' => 0,
                'izin' => 0,
                'sakit' => 0,
                'alpha' => 0,
                'belum_lengkap' => 0,
                'persentase_kehadiran' => null,
                'presensi_terakhir' => null,
            ]
            : [
                'total_siswa' => 0,
                'jurnal_masuk' => 0,
                'terverifikasi' => 0,
                'perlu_review' => 0,
                'revisi' => 0,
                'persentase_terverifikasi' => null,
            ];

        return [
            'periode' => $periode,
            'jurusan' => $jurusan,
            'ringkasan' => $ringkasan,
            'rows' => [],
            'terpotong' => false,
        ];
    }
}
