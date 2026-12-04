<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/app/Support/AdminInstansiImport.php';

final class AdminInstansiImportTest extends TestCase
{
    private function archiveEntryContent(PharData $archive, string $path): string
    {
        $entry = $archive[$path];
        if (!($entry instanceof PharFileInfo)) {
            throw new RuntimeException('Arsip XLSX tidak berisi entry file yang valid.');
        }

        return $entry->getContent();
    }

    public function test_template_is_a_valid_xlsx_without_ziparchive_or_sample_rows(): void
    {
        $basePath = tempnam(sys_get_temp_dir(), 'epkl-instansi-xlsx-');
        self::assertNotFalse($basePath);
        unlink($basePath);
        $path = $basePath . '.xlsx';

        try {
            AdminInstansiImport::writeTemplate($path, [
                ['id' => 42, 'nama' => 'Periode Uji', 'status' => 'berjalan'],
            ]);

            self::assertFileExists($path);
            $archive = new PharData($path, 0, null, Phar::ZIP);
            $worksheet = $this->archiveEntryContent($archive, 'xl/worksheets/sheet2.xml');
            $reference = $this->archiveEntryContent($archive, 'xl/worksheets/sheet3.xml');
            self::assertStringContainsString('Penanggung Jawab/Pembimbing', $worksheet);
            self::assertStringContainsString('ID Periode PKL', $worksheet);
            self::assertStringContainsString('Periode Uji', $reference);
            self::assertStringNotContainsString('PT Contoh Mitra', $worksheet);
            self::assertCount(10, AdminInstansiImport::labels());
            unset($archive);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_import_reads_form_fields_and_rejects_unknown_periods(): void
    {
        $basePath = tempnam(sys_get_temp_dir(), 'epkl-instansi-row-');
        self::assertNotFalse($basePath);
        unlink($basePath);
        $path = $basePath . '.xlsx';
        $data = [
            'nama' => 'Instansi Uji',
            'jenis' => 'eksternal',
            'nama_penanggung_jawab' => 'Pembimbing Uji',
            'telepon' => '08123456789',
            'alamat' => 'Alamat uji',
            'latitude' => '-7.1234567',
            'longitude' => '112.1234567',
            'radius_geofence_meter' => '100',
            'periode_id' => '42',
            'kuota_siswa' => '5',
        ];

        try {
            AdminInstansiImport::writeTemplate($path, [['id' => 42, 'nama' => 'Periode Uji']]);
            $archive = new PharData($path, 0, null, Phar::ZIP);
            $cells = '';
            foreach (array_values($data) as $index => $value) {
                $column = chr(65 + $index);
                $escapedValue = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= '<c r="' . $column . '2" t="inlineStr"><is><t>' . $escapedValue . '</t></is></c>';
            }
            $sheet = $this->archiveEntryContent($archive, 'xl/worksheets/sheet2.xml');
            $archive['xl/worksheets/sheet2.xml'] = str_replace('</sheetData>', '<row r="2">' . $cells . '</row></sheetData>', $sheet);
            unset($archive);

            $parsed = AdminInstansiImport::readTemplate($path, [42]);
            self::assertSame([], $parsed['rows'][0]['errors']);
            self::assertSame('Pembimbing Uji', $parsed['rows'][0]['data']['nama_penanggung_jawab']);
            self::assertSame('5', $parsed['rows'][0]['data']['kuota_siswa']);

            $parsedWithUnknownPeriod = AdminInstansiImport::readTemplate($path, [99]);
            self::assertStringContainsString(
                'ID Periode PKL tidak ditemukan',
                implode(' ', $parsedWithUnknownPeriod['rows'][0]['errors'])
            );
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_import_rejects_quota_and_radius_values_outside_database_limits(): void
    {
        $errors = AdminInstansiImport::validateRow([
            'nama' => 'Instansi Uji',
            'jenis' => 'eksternal',
            'nama_penanggung_jawab' => 'Pembimbing Uji',
            'telepon' => '08123456789',
            'alamat' => 'Alamat uji',
            'latitude' => '-7.1234567',
            'longitude' => '112.1234567',
            'radius_geofence_meter' => '4294967296',
            'periode_id' => '42',
            'kuota_siswa' => '4294967296',
        ], [42]);

        self::assertStringContainsString('Radius Geofence harus berupa angka', implode(' ', $errors));
        self::assertStringContainsString('Kuota PKL harus berupa angka', implode(' ', $errors));
    }
}
