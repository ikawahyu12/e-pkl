<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use setasign\Fpdi\Fpdi;
use Throwable;

class LaporanArsipService
{
    public const DISK = 'local';

    public function __construct(
        private readonly LaporanService $laporan,
        private readonly LaporanExporter $exporter,
    ) {}

    public function buat(
        string $jenis,
        string $format,
        ?int $periodeId,
        ?string $jurusan,
        ?int $userId
    ): ?array {
        $data = $jenis === 'jurnal'
            ? $this->laporan->jurnal($periodeId, $jurusan)
            : $this->laporan->presensi($periodeId, $jurusan);

        if ($data['periode'] === null) {
            return null;
        }

        if ($format === 'pdf') {
            $data = $this->lengkapiData($jenis, $data);
            $isi = $this->buatPdf($jenis, $data);
        } else {
            $isi = $this->exporter->render($jenis, 'xls', $data);
        }

        $jurusanKode = $data['jurusan']['kode'] ?? null;
        $ekstensi = $format === 'pdf' ? 'pdf' : 'xls';

        $nama = $this->exporter->namaBerkas(
            $jenis,
            $data['periode']['nama'],
            $jurusanKode,
            $ekstensi
        );

        $path = 'laporan/'.bin2hex(random_bytes(16)).'.'.$ekstensi;
        $disk = Storage::disk(self::DISK);

        if (! $disk->put($path, $isi)) {
            throw new RuntimeException('Berkas laporan gagal disimpan.');
        }

        try {
            $jurusanId = $jurusanKode === null
                ? null
                : DB::selectOne(
                    'SELECT id FROM jurusan WHERE kode = ?',
                    [$jurusanKode]
                )?->id;

            DB::insert(
                'INSERT INTO laporan_arsip
                    (jenis, format, periode_id, jurusan_id, nama_berkas,
                     path, ukuran, dibuat_oleh, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $jenis,
                    $format,
                    $data['periode']['id'],
                    $jurusanId,
                    $nama,
                    $path,
                    strlen($isi),
                    $userId,
                    gmdate('Y-m-d H:i:s'),
                ]
            );

            $id = (int) DB::getPdo()->lastInsertId();
            $arsip = $this->temukan($id);

            if ($arsip === null) {
                throw new RuntimeException('Metadata arsip tidak ditemukan.');
            }

            return [
                'arsip' => $this->tanpaPath($arsip),
                'isi' => $isi,
            ];
        } catch (Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
    }

    /**
     * Mengambil detail jurnal/presensi dan lampirannya.
     */
    private function lengkapiData(string $jenis, array $data): array
    {
        $periode = $data['periode'];
        $periodeId = (int) $periode['id'];
        $mulai = $periode['tanggal_mulai'];
        $selesai = $periode['tanggal_selesai'];
        $jurusanKode = $data['jurusan']['kode'] ?? null;

        $filterJurusan = '';
        $bindingsJurusan = [];

        if ($jurusanKode !== null) {
            $filterJurusan = ' AND j.kode = ?';
            $bindingsJurusan[] = $jurusanKode;
        }

        $detail = [];
        $lampiran = [];
        $pdfBukti = [];

        if ($jenis === 'jurnal') {
            $rows = DB::select(
                "SELECT
                    jr.id,
                    jr.tanggal,
                    jr.judul,
                    jr.kegiatan,
                    jr.hasil,
                    jr.kendala,
                    jr.status,
                    jr.catatan_guru,
                    s.nis,
                    s.nama_lengkap AS nama
                 FROM jurnal jr
                 INNER JOIN penempatan_pkl pp
                    ON pp.id = jr.penempatan_id
                 INNER JOIN siswa s
                    ON s.id = pp.siswa_id
                 LEFT JOIN kelas k
                    ON k.id = s.kelas_id
                 LEFT JOIN jurusan j
                    ON j.id = k.jurusan_id
                 WHERE pp.periode_id = ?
                   AND pp.status <> 'dibatalkan'
                   AND jr.tanggal BETWEEN ? AND ?
                   {$filterJurusan}
                 ORDER BY jr.tanggal, s.nama_lengkap",
                array_merge(
                    [$periodeId, $mulai, $selesai],
                    $bindingsJurusan
                )
            );

            $detailRows = [];

            foreach ($rows as $row) {
                $detailRows[] = [
                    'tanggal' => $row->tanggal,
                    'nis' => $row->nis,
                    'nama' => $row->nama,
                    'judul' => $row->judul,
                    'kegiatan' => $row->kegiatan,
                    'hasil' => $row->hasil,
                    'kendala' => $row->kendala,
                    'status' => $row->status,
                    'catatan_guru' => $row->catatan_guru,
                ];

                $files = DB::select(
                    'SELECT nama_file, path_file, mime_type
                     FROM jurnal_lampiran
                     WHERE jurnal_id = ?
                     ORDER BY id',
                    [$row->id]
                );

                foreach ($files as $file) {
                    $this->prosesLampiran(
                        $file,
                        'Jurnal '.$row->tanggal.' - '.$row->nama,
                        $lampiran,
                        $pdfBukti
                    );
                }
            }

            $detail[] = [
                'judul' => 'Detail Jurnal Kegiatan',
                'columns' => [
                    'tanggal',
                    'nis',
                    'nama',
                    'judul',
                    'kegiatan',
                    'hasil',
                    'kendala',
                    'status',
                    'catatan_guru',
                ],
                'rows' => $detailRows,
            ];
        } else {
            $rows = DB::select(
                "SELECT
                    p.tanggal,
                    p.status_harian,
                    p.waktu_masuk,
                    p.waktu_pulang,
                    sp.nama_shift,
                    s.nis,
                    s.nama_lengkap AS nama
                 FROM presensi p
                 INNER JOIN penempatan_pkl pp
                    ON pp.id = p.penempatan_id
                 INNER JOIN siswa s
                    ON s.id = pp.siswa_id
                 LEFT JOIN kelas k
                    ON k.id = s.kelas_id
                 LEFT JOIN jurusan j
                    ON j.id = k.jurusan_id
                 LEFT JOIN sesi_presensi sp
                    ON sp.id = p.sesi_id
                 WHERE pp.periode_id = ?
                   AND pp.status <> 'dibatalkan'
                   AND p.tanggal BETWEEN ? AND ?
                   {$filterJurusan}
                 ORDER BY p.tanggal, s.nama_lengkap",
                array_merge(
                    [$periodeId, $mulai, $selesai],
                    $bindingsJurusan
                )
            );

            $detailPresensi = [];

            foreach ($rows as $row) {
                $detailPresensi[] = [
                    'tanggal' => $row->tanggal,
                    'nis' => $row->nis,
                    'nama' => $row->nama,
                    'shift' => $row->nama_shift,
                    'status' => $row->status_harian,
                    'waktu_masuk' => $row->waktu_masuk,
                    'waktu_pulang' => $row->waktu_pulang,
                ];
            }

            $detail[] = [
                'judul' => 'Detail Presensi',
                'columns' => [
                    'tanggal',
                    'nis',
                    'nama',
                    'shift',
                    'status',
                    'waktu_masuk',
                    'waktu_pulang',
                ],
                'rows' => $detailPresensi,
            ];

            $izinRows = DB::select(
                "SELECT
                    pi.id,
                    pi.jenis,
                    pi.tanggal_mulai,
                    pi.tanggal_selesai,
                    pi.alasan,
                    pi.status,
                    pi.catatan_guru,
                    s.nis,
                    s.nama_lengkap AS nama
                 FROM pengajuan_izin pi
                 INNER JOIN penempatan_pkl pp
                    ON pp.id = pi.penempatan_id
                 INNER JOIN siswa s
                    ON s.id = pp.siswa_id
                 LEFT JOIN kelas k
                    ON k.id = s.kelas_id
                 LEFT JOIN jurusan j
                    ON j.id = k.jurusan_id
                 WHERE pp.periode_id = ?
                   AND pp.status <> 'dibatalkan'
                   AND pi.status = 'disetujui'
                   AND pi.tanggal_mulai <= ?
                   AND pi.tanggal_selesai >= ?
                   {$filterJurusan}
                 ORDER BY pi.tanggal_mulai, s.nama_lengkap",
                array_merge(
                    [$periodeId, $selesai, $mulai],
                    $bindingsJurusan
                )
            );

            $detailIzin = [];

            foreach ($izinRows as $row) {
                $detailIzin[] = [
                    'jenis' => strtoupper($row->jenis),
                    'nis' => $row->nis,
                    'nama' => $row->nama,
                    'tanggal_mulai' => $row->tanggal_mulai,
                    'tanggal_selesai' => $row->tanggal_selesai,
                    'alasan' => $row->alasan,
                    'status' => $row->status,
                    'catatan_guru' => $row->catatan_guru,
                ];

                $files = DB::select(
                    'SELECT nama_file, path_file, mime_type
                     FROM pengajuan_izin_lampiran
                     WHERE pengajuan_id = ?
                     ORDER BY id',
                    [$row->id]
                );

                foreach ($files as $file) {
                    $this->prosesLampiran(
                        $file,
                        strtoupper($row->jenis).' - '.$row->nama,
                        $lampiran,
                        $pdfBukti
                    );
                }
            }

            $detail[] = [
                'judul' => 'Detail Pengajuan Izin dan Sakit Disetujui',
                'columns' => [
                    'jenis',
                    'nis',
                    'nama',
                    'tanggal_mulai',
                    'tanggal_selesai',
                    'alasan',
                    'status',
                    'catatan_guru',
                ],
                'rows' => $detailIzin,
            ];
        }

        $data['detail'] = $detail;
        $data['lampiran'] = $lampiran;
        $data['pdf_bukti'] = array_values(array_unique($pdfBukti));

        return $data;
    }

    /**
     * Menyiapkan gambar untuk DomPDF atau PDF bukti untuk FPDI.
     */
    private function prosesLampiran(
        object $file,
        string $keterangan,
        array &$lampiran,
        array &$pdfBukti
    ): void {
        $path = (string) ($file->path_file ?? '');

        if ($path === '') {
            return;
        }

        $disk = Storage::disk(self::DISK);

        if (! $disk->exists($path)) {
            return;
        }

        $mime = strtolower(
            (string) ($file->mime_type ?? $disk->mimeType($path) ?? '')
        );

        if (
            $mime === 'application/pdf'
            || str_ends_with(strtolower($path), '.pdf')
        ) {
            $pdfBukti[] = $disk->path($path);
            return;
        }

        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return;
        }

        $isi = $disk->get($path);

        if ($isi === '') {
            return;
        }

        $lampiran[] = [
            'nama' => $keterangan.' - '.($file->nama_file ?? basename($path)),
            'mime_type' => $mime,
            'url' => 'data:'.$mime.';base64,'.base64_encode($isi),
        ];
    }

    /**
     * Menghasilkan PDF asli dan menggabungkan bukti PDF.
     */
    private function buatPdf(string $jenis, array $data): string
    {
        $html = $this->exporter->render($jenis, 'pdf', $data);

        $isiPdf = Pdf::loadHTML($html)
            ->setPaper('a4', 'landscape')
            ->output();

        if (! str_starts_with($isiPdf, '%PDF-')) {
            throw new RuntimeException(
                'DomPDF tidak menghasilkan dokumen PDF yang valid.'
            );
        }

        $pdfBukti = $data['pdf_bukti'] ?? [];

        if ($pdfBukti === []) {
            return $isiPdf;
        }

        return $this->gabungkanPdf($isiPdf, $pdfBukti);
    }

    /**
     * Menggabungkan PDF laporan dan seluruh PDF bukti.
     */
    private function gabungkanPdf(string $laporanPdf, array $pdfBukti): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'epkl_laporan_');

        if ($temp === false) {
            throw new RuntimeException('Gagal membuat file sementara PDF.');
        }

        try {
            file_put_contents($temp, $laporanPdf);

            $pdf = new Fpdi();

            $this->masukkanHalamanPdf($pdf, $temp);

            foreach ($pdfBukti as $path) {
                if (! is_file($path) || ! is_readable($path)) {
                    throw new RuntimeException(
                        'File bukti PDF tidak ditemukan: '.$path
                    );
                }

                $this->masukkanHalamanPdf($pdf, $path);
            }

            $hasil = $pdf->Output('S');

            if (! str_starts_with($hasil, '%PDF-')) {
                throw new RuntimeException('Hasil penggabungan PDF tidak valid.');
            }

            return $hasil;
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Gagal menggabungkan PDF laporan: '.$e->getMessage(),
                0,
                $e
            );
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    private function masukkanHalamanPdf(Fpdi $pdf, string $path): void
    {
        $jumlah = $pdf->setSourceFile($path);

        for ($i = 1; $i <= $jumlah; $i++) {
            $template = $pdf->importPage($i);
            $ukuran = $pdf->getTemplateSize($template);

            $pdf->AddPage(
                $ukuran['orientation'],
                [$ukuran['width'], $ukuran['height']]
            );

            $pdf->useTemplate($template);
        }
    }

    /**
     * Riwayat arsip.
     */
    public function daftar(
        ?int $periodeId,
        ?string $jurusan,
        int $batas = 50
    ): array {
        $periodeId ??= $this->laporan->periodeDefaultId();

        if ($periodeId === null) {
            return [];
        }

        $bindings = [$periodeId];
        $filterJurusan = '';

        if ($jurusan !== null && $jurusan !== '') {
            $filterJurusan = ' AND (a.jurusan_id IS NULL OR j.kode = ?)';
            $bindings[] = strtoupper($jurusan);
        }

        $batas = max(1, min($batas, 200));

        $rows = DB::select(
            $this->pilih().'
             WHERE a.periode_id = ?'.$filterJurusan.'
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT '.$batas,
            $bindings
        );

        return array_map(
            fn (object $row): array =>
                $this->tanpaPath($this->bentuk($row)),
            $rows
        );
    }

    public function temukan(int $id): ?array
    {
        $row = DB::selectOne(
            $this->pilih().' WHERE a.id = ?',
            [$id]
        );

        return $row ? $this->bentuk($row) : null;
    }

    public function baca(string $path): ?string
    {
        $disk = Storage::disk(self::DISK);

        return $disk->exists($path)
            ? $disk->get($path)
            : null;
    }

    private function tanpaPath(array $arsip): array
    {
        unset($arsip['path']);

        return $arsip;
    }

    private function pilih(): string
    {
        return 'SELECT
                    a.id,
                    a.jenis,
                    a.format,
                    a.periode_id,
                    p.nama AS periode_nama,
                    j.kode AS jurusan_kode,
                    a.nama_berkas,
                    a.path,
                    a.ukuran,
                    a.created_at
                FROM laporan_arsip a
                JOIN periode_pkl p
                    ON p.id = a.periode_id
                LEFT JOIN jurusan j
                    ON j.id = a.jurusan_id';
    }

    private function bentuk(object $row): array
    {
        $jurusan = $row->jurusan_kode === null
            ? null
            : strtoupper((string) $row->jurusan_kode);

        return [
            'id' => (int) $row->id,
            'jenis' => $row->jenis,
            'format' => $row->format,
            'periode_id' => (int) $row->periode_id,
            'periode_nama' => $row->periode_nama,
            'jurusan' => $jurusan,
            'nama_berkas' => $row->nama_berkas,
            'keterangan' => $this->exporter->keterangan(
                $row->jenis,
                $jurusan
            ),
            'ukuran' => (int) $row->ukuran,
            'path' => $row->path,
            'dibuat_pada' => gmdate(
                'Y-m-d\TH:i:s\Z',
                (int) strtotime($row->created_at.' UTC')
            ),
        ];
    }
}
