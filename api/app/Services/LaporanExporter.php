<?php

namespace App\Services;

use DateTime;
use DateTimeZone;

class LaporanExporter
{
    private const SEKOLAH = 'SMK Al Fattah Ngawak Kertosono';

    private const BULAN = [
        1 => 'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember',
    ];

    /**
     * Membentuk tabel ringkasan laporan.
     */
    public function tabel(string $jenis, array $data): array
    {
        $ringkasan = $data['ringkasan'] ?? [];
        $rows = [];

        if ($jenis === 'presensi') {
            foreach (($data['rows'] ?? []) as $item) {
                $rows[] = [
                    $item['nis'] ?? '-',
                    $item['nama'] ?? '-',
                    $item['kelas'] ?? '-',
                    $item['instansi'] ?? '-',
                    (int) ($item['hadir'] ?? 0),
                    (int) ($item['izin'] ?? 0),
                    (int) ($item['sakit'] ?? 0),
                    (int) ($item['alpha'] ?? 0),
                    (int) ($item['belum_lengkap'] ?? 0),
                ];
            }

            $summary = [
                ['Total Siswa', (int) ($ringkasan['total_siswa'] ?? 0)],
                ['Total Hari Terjadwal yang Dihitung', (int) ($ringkasan['total_hari_tercatat'] ?? 0)],
                ['Jumlah Hadir', (int) ($ringkasan['hadir'] ?? 0)],
                ['Jumlah Izin', (int) ($ringkasan['izin'] ?? 0)],
                ['Jumlah Sakit', (int) ($ringkasan['sakit'] ?? 0)],
                ['Jumlah Alpha', (int) ($ringkasan['alpha'] ?? 0)],
                ['Jumlah Belum Lengkap', (int) ($ringkasan['belum_lengkap'] ?? 0)],
                ['Presensi Terakhir', $ringkasan['presensi_terakhir'] ?? '-'],
            ];

            $result = [
                'title' => 'Rekap Presensi Siswa PKL',
                'columns' => [
                    'NIS',
                    'Nama Siswa',
                    'Kelas',
                    'Instansi Mitra',
                    'Hadir',
                    'Izin',
                    'Sakit',
                    'Alpha',
                    'Belum Lengkap',
                ],
            ];
        } else {
            foreach (($data['rows'] ?? []) as $item) {
                $rows[] = [
                    $item['nis'] ?? '-',
                    $item['nama'] ?? '-',
                    $item['kelas'] ?? '-',
                    $item['instansi'] ?? '-',
                    (int) ($item['masuk'] ?? 0),
                    (int) ($item['terverifikasi'] ?? 0),
                    (int) ($item['menunggu'] ?? 0),
                    (int) ($item['revisi'] ?? 0),
                ];
            }

            $summary = [
                ['Total Siswa', (int) ($ringkasan['total_siswa'] ?? 0)],
                ['Total Jurnal Masuk', (int) ($ringkasan['jurnal_masuk'] ?? 0)],
                ['Jumlah Jurnal Terverifikasi', (int) ($ringkasan['terverifikasi'] ?? 0)],
                ['Jumlah Jurnal Perlu Review', (int) ($ringkasan['perlu_review'] ?? 0)],
                ['Jumlah Jurnal Revisi', (int) ($ringkasan['revisi'] ?? 0)],
            ];

            $result = [
                'title' => 'Rekap Jurnal Kegiatan Siswa PKL',
                'columns' => [
                    'NIS',
                    'Nama Siswa',
                    'Kelas',
                    'Instansi Mitra',
                    'Jurnal Masuk',
                    'Terverifikasi',
                    'Perlu Review',
                    'Revisi',
                ],
            ];
        }

        if (! empty($data['terpotong'])) {
            $summary[] = [
                'Catatan',
                'Data dibatasi pada '.count($rows).' baris pertama. Periksa filter atau batas laporan.',
            ];
        }

        return $result + [
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    /**
     * Merender laporan HTML untuk DomPDF atau Excel.
     */
    public function render(string $jenis, string $format, array $data): string
    {
        $tabel = $this->tabel($jenis, $data);

        $judul = $this->e($tabel['title']);
        $periode = $data['periode'] ?? [];
        $jurusan = $data['jurusan']['kode'] ?? 'Semua Jurusan';

        $namaPeriode = $periode['nama'] ?? '-';
        $tanggalMulai = $periode['tanggal_mulai'] ?? null;
        $tanggalSelesai = $periode['tanggal_selesai'] ?? null;

        $rentang = '-';

        if ($tanggalMulai && $tanggalSelesai) {
            $rentang = $this->e($tanggalMulai).' s.d. '.$this->e($tanggalSelesai);
        }

        $waktuCetak = new DateTime('now', new DateTimeZone('Asia/Jakarta'));

        $kepala = '
            <header class="kop">
                <h2>'.self::SEKOLAH.'</h2>
                <div class="garis"></div>
                <h3>'.$judul.'</h3>
                <table class="metadata">
                    <tr>
                        <td><strong>Periode</strong></td>
                        <td>: '.$this->e($namaPeriode).'</td>
                    </tr>
                    <tr>
                        <td><strong>Tanggal Periode</strong></td>
                        <td>: '.$rentang.'</td>
                    </tr>
                    <tr>
                        <td><strong>Jurusan</strong></td>
                        <td>: '.$this->e($jurusan).'</td>
                    </tr>
                    <tr>
                        <td><strong>Tanggal Cetak</strong></td>
                        <td>: '.$this->e($this->tanggal($waktuCetak)).' WIB</td>
                    </tr>
                </table>
            </header>
        ';

        $isi = $kepala
            .$this->tabelHtml($tabel)
            .$this->renderDetail($data)
            .$this->renderLampiran($data);

        if ($format === 'xls') {
            return "\xEF\xBB\xBF"
                .'<!DOCTYPE html><html lang="id"><head>'
                .'<meta charset="utf-8">'
                .'<title>'.$judul.'</title>'
                .'<style>'.$this->css().'</style>'
                .'</head><body>'
                .$isi
                .'</body></html>';
        }

        return '<!DOCTYPE html>'
            .'<html lang="id">'
            .'<head>'
            .'<meta charset="utf-8">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>'.$judul.' | E-PKL</title>'
            .'<style>'.$this->css().'</style>'
            .'</head>'
            .'<body>'
            .'<main class="dokumen">'
            .$isi
            .'</main>'
            .'</body>'
            .'</html>';
    }

    /**
     * Membuat nama file laporan.
     */
    public function namaBerkas(
        string $jenis,
        string $periodeNama,
        ?string $jurusanKode,
        string $ext
    ): string {
        $slug = trim(
            (string) preg_replace(
                '/[^A-Za-z0-9]+/',
                '_',
                str_replace('/', '-', $periodeNama)
            ),
            '_'
        );

        $jurusan = $jurusanKode === null
            ? 'SemuaJurusan'
            : strtoupper($jurusanKode);

        $jenisNama = $jenis === 'jurnal' ? 'Jurnal' : 'Presensi';

        return 'Rekap_'.$jenisNama.'_'
            .$jurusan.'_'
            .($slug !== '' ? $slug : 'Periode')
            .'.'.$ext;
    }

    /**
     * Keterangan arsip laporan.
     */
    public function keterangan(string $jenis, ?string $jurusanKode): string
    {
        return ($jenis === 'jurnal' ? 'Logbook Harian' : 'Presensi Siswa')
            .' • '
            .($jurusanKode === null
                ? 'Semua Jurusan'
                : 'Jurusan '.strtoupper($jurusanKode));
    }

    /**
     * Tabel ringkasan utama.
     */
    private function tabelHtml(array $tabel): string
    {
        $html = '
            <section class="bagian">
                <h4>Ringkasan Data Siswa</h4>
                <table class="data">
                    <thead><tr>
        ';

        foreach ($tabel['columns'] as $kolom) {
            $html .= '<th>'.$this->e($kolom).'</th>';
        }

        $html .= '</tr></thead><tbody>';

        if (empty($tabel['rows'])) {
            $html .= '<tr><td colspan="'.count($tabel['columns']).'" class="kosong">'
                .'Tidak ada data laporan pada periode dan filter yang dipilih.'
                .'</td></tr>';
        } else {
            foreach ($tabel['rows'] as $baris) {
                $html .= '<tr>';

                foreach ($baris as $indeks => $sel) {
                    $class = $indeks === 0 ? ' class="teks"' : '';

                    $html .= '<td'.$class.'>'.$this->e($sel).'</td>';
                }

                $html .= '</tr>';
            }
        }

        $html .= '</tbody></table></section>';

        if (! empty($tabel['summary'])) {
            $html .= '
                <section class="bagian">
                    <h4>Total Keseluruhan</h4>
                    <table class="ringkasan"><tbody>
            ';

            foreach ($tabel['summary'] as $item) {
                $html .= '<tr>'
                    .'<th>'.$this->e($item[0]).'</th>'
                    .'<td>'.$this->e($item[1]).'</td>'
                    .'</tr>';
            }

            $html .= '</tbody></table></section>';
        }

        return $html;
    }

    /**
     * Detail jurnal, presensi, izin, dan sakit.
     */
    private function renderDetail(array $data): string
    {
        $detail = $data['detail'] ?? [];

        if (! is_array($detail) || $detail === []) {
            return '';
        }

        $html = '';

        foreach ($detail as $kelompok) {
            if (! is_array($kelompok)) {
                continue;
            }

            $judul = $kelompok['judul'] ?? 'Detail Laporan';
            $kolom = $kelompok['columns'] ?? [];
            $baris = $kelompok['rows'] ?? [];

            if (! is_array($kolom) || $kolom === []) {
                continue;
            }

            $html .= '<section class="bagian detail">';
            $html .= '<h4>'.$this->e($judul).'</h4>';
            $html .= '<table class="data"><thead><tr>';

            foreach ($kolom as $namaKolom) {
                $html .= '<th>'.$this->e($namaKolom).'</th>';
            }

            $html .= '</tr></thead><tbody>';

            if (! is_array($baris) || $baris === []) {
                $html .= '<tr><td colspan="'.count($kolom).'" class="kosong">'
                    .'Tidak ada data.'
                    .'</td></tr>';
            } else {
                foreach ($baris as $item) {
                    $html .= '<tr>';

                    foreach ($kolom as $key) {
                        $nilai = is_array($item)
                            ? ($item[$key] ?? '-')
                            : '-';

                        $html .= '<td>'.$this->e($nilai).'</td>';
                    }

                    $html .= '</tr>';
                }
            }

            $html .= '</tbody></table></section>';
        }

        return $html;
    }

    /**
     * Daftar foto lampiran.
     */
    private function renderLampiran(array $data): string
    {
        $lampiran = $data['lampiran'] ?? [];

        if (! is_array($lampiran) || $lampiran === []) {
            return '';
        }

        $html = '<section class="bagian lampiran">';
        $html .= '<h4>Lampiran Foto</h4>';

        $adaFoto = false;

        foreach ($lampiran as $item) {
            if (! is_array($item)) {
                continue;
            }

            $path = $item['url'] ?? null;
            $nama = $item['nama'] ?? 'Lampiran';
            $mime = strtolower((string) ($item['mime_type'] ?? ''));

            if (
                ! is_string($path)
                || $path === ''
                || ! str_starts_with($mime, 'image/')
            ) {
                continue;
            }

            $adaFoto = true;

            $html .= '
                <figure class="foto">
                    <img src="'.$this->e($path).'" alt="'.$this->e($nama).'">
                    <figcaption>'.$this->e($nama).'</figcaption>
                </figure>
            ';
        }

        if (! $adaFoto) {
            $html .= '<p>Tidak ada lampiran foto pada laporan ini.</p>';
        }

        return $html.'</section>';
    }

    /**
     * CSS PDF dan spreadsheet.
     */
    private function css(): string
    {
        return '
            * {
                box-sizing: border-box;
            }

            body {
                font-family: DejaVu Sans, Arial, sans-serif;
                color: #172033;
                margin: 22px;
                font-size: 10px;
                line-height: 1.45;
            }

            .dokumen {
                width: 100%;
            }

            .kop {
                text-align: center;
                margin-bottom: 20px;
            }

            .kop h2 {
                font-size: 17px;
                margin: 0 0 5px;
            }

            .kop h3 {
                font-size: 14px;
                margin: 15px 0 10px;
            }

            .garis {
                border-top: 3px double #172033;
                margin: 8px 0;
            }

            .metadata {
                width: 100%;
                border-collapse: collapse;
                margin-top: 10px;
                text-align: left;
            }

            .metadata td {
                border: 0;
                padding: 2px 5px;
            }

            .metadata td:first-child {
                width: 125px;
            }

            .bagian {
                margin-top: 18px;
            }

            .bagian h4 {
                font-size: 12px;
                margin: 0 0 8px;
                page-break-after: avoid;
            }

            table.data,
            table.ringkasan {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 12px;
            }

            .data th,
            .data td,
            .ringkasan th,
            .ringkasan td {
                border: 1px solid #b9c5d3;
                padding: 6px;
                text-align: left;
                vertical-align: top;
                word-wrap: break-word;
            }

            .data th {
                background: #eaf0fa;
                font-weight: bold;
                text-align: center;
            }

            .data thead {
                display: table-header-group;
            }

            .data tr {
                page-break-inside: avoid;
            }

            .ringkasan th {
                width: 250px;
                background: #f3f6fa;
            }

            .kosong {
                text-align: center !important;
                padding: 15px !important;
            }

            .teks {
                mso-number-format: "\\\\@";
            }

            .foto {
                width: 46%;
                display: inline-block;
                margin: 8px 1%;
                vertical-align: top;
                text-align: center;
                page-break-inside: avoid;
            }

            .foto img {
                width: auto;
                max-width: 100%;
                max-height: 330px;
            }

            .foto figcaption {
                margin-top: 5px;
                font-size: 9px;
                word-wrap: break-word;
            }

            .lampiran {
                page-break-before: auto;
            }

            @media print {
                body {
                    margin: 12mm;
                }

                .data tr {
                    page-break-inside: avoid;
                }
            }
        ';
    }

    private function tanggal(DateTime $waktu): string
    {
        $waktu->setTimezone(new DateTimeZone('Asia/Jakarta'));

        return $waktu->format('j')
            .' '.self::BULAN[(int) $waktu->format('n')]
            .' '.$waktu->format('Y, H:i');
    }

    private function e(mixed $nilai): string
    {
        if ($nilai === null) {
            return '-';
        }

        if (is_bool($nilai)) {
            $nilai = $nilai ? 'Ya' : 'Tidak';
        } elseif (is_array($nilai) || is_object($nilai)) {
            $nilai = json_encode($nilai, JSON_UNESCAPED_UNICODE) ?: '-';
        }

        return htmlspecialchars(
            (string) $nilai,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}
