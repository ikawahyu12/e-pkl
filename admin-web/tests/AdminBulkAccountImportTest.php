<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/app/Support/AdminBulkAccountImport.php';

final class AdminBulkAccountImportTest extends TestCase
{
    private function archiveEntryContent(PharData $archive, string $path): string
    {
        $entry = $archive[$path];
        if (!($entry instanceof PharFileInfo)) {
            throw new RuntimeException('Arsip XLSX tidak berisi entry file yang valid.');
        }

        return $entry->getContent();
    }

    public function test_duplicate_usernames_in_csv_are_reported_on_both_rows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'epkl-bulk-');
        self::assertNotFalse($path);

        try {
            file_put_contents($path, implode("\n", [
                'nama,username,email,password,status',
                'Admin Satu,admin-1,,Password123,aktif',
                'Admin Dua,ADMIN-1,,Password456,aktif',
            ]));

            $result = AdminBulkAccountImport::readCsv($path, 'admin');

            self::assertCount(2, $result['rows']);
            self::assertStringContainsString('Username duplikat', implode(' ', $result['rows'][0]['errors']));
            self::assertStringContainsString('Username duplikat', implode(' ', $result['rows'][1]['errors']));
            self::assertSame('', $result['rows'][0]['data']['email']);
        } finally {
            unlink($path);
        }
    }

    public function test_student_row_requires_email_and_a_valid_class_when_classes_exist(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'epkl-bulk-');
        self::assertNotFalse($path);

        try {
            file_put_contents($path, implode("\n", [
                'nama,username,email,password,nisn,nis,kelas_id,jenis_kelamin,no_hp,alamat,nama_orang_tua,no_hp_orang_tua,status',
                'Siswa Uji,1234567890,,Password123,1234567890,,999,L,08123456789,,,,aktif',
            ]));

            $result = AdminBulkAccountImport::readCsv($path, 'siswa', [1, 2]);

            self::assertCount(1, $result['rows']);
            $errors = implode(' ', $result['rows'][0]['errors']);
            self::assertStringContainsString('Email wajib diisi', $errors);
            self::assertStringContainsString('ID kelas tidak ditemukan', $errors);
        } finally {
            unlink($path);
        }
    }

    public function test_edited_rows_are_revalidated_and_duplicate_values_are_reported(): void
    {
        $rows = [
            [
                'row_number' => 2,
                'data' => [
                    'nama' => 'Siswa Satu Baru',
                    'username' => 'siswa-duplikat',
                    'email' => 'satu@example.test',
                    'password' => 'Password123',
                    'nisn' => '1234567890',
                    'nis' => '',
                    'kelas_id' => '1',
                    'jenis_kelamin' => 'L',
                    'no_hp' => '08123456789',
                    'alamat' => '',
                    'nama_orang_tua' => '',
                    'no_hp_orang_tua' => '',
                    'status' => 'aktif',
                ],
                'errors' => ['Kesalahan lama'],
            ],
            [
                'row_number' => 3,
                'data' => [
                    'nama' => 'Siswa Dua',
                    'username' => 'SISWA-DUPLIKAT',
                    'email' => 'email-tidak-valid',
                    'password' => 'Password456',
                    'nisn' => '9876543210',
                    'nis' => '',
                    'kelas_id' => '99',
                    'jenis_kelamin' => 'P',
                    'no_hp' => '08123456789',
                    'alamat' => '',
                    'nama_orang_tua' => '',
                    'no_hp_orang_tua' => '',
                    'status' => 'tidak-valid',
                ],
                'errors' => [],
            ],
        ];

        $validated = AdminBulkAccountImport::validateRows($rows, 'siswa', [1, 2]);

        self::assertSame('Siswa Satu Baru', $validated[0]['data']['nama']);
        self::assertStringContainsString('Username duplikat', implode(' ', $validated[0]['errors']));
        self::assertStringNotContainsString('Kesalahan lama', implode(' ', $validated[0]['errors']));
        $secondRowErrors = implode(' ', $validated[1]['errors']);
        self::assertStringContainsString('Username duplikat', $secondRowErrors);
        self::assertStringContainsString('Email tidak valid', $secondRowErrors);
        self::assertStringContainsString('ID kelas tidak ditemukan', $secondRowErrors);
        self::assertStringContainsString('Status harus salah satu', $secondRowErrors);
    }

    public function test_formatted_xlsx_template_imports_account_rows_from_shared_strings(): void
    {
        $basePath = tempnam(sys_get_temp_dir(), 'epkl-xlsx-');
        self::assertNotFalse($basePath);
        unlink($basePath);
        $path = $basePath . '.xlsx';

        try {
            AdminBulkAccountImport::writeXlsxTemplate($path, 'admin');
            $archive = new PharData($path, 0, null, Phar::ZIP);
            $archive['xl/sharedStrings.xml'] = '<?xml version="1.0" encoding="UTF-8"?>'
                . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="5" uniqueCount="5">'
                . '<si><t>Admin Uji</t></si><si><t>admin-uji</t></si><si><t>uji@example.test</t></si>'
                . '<si><t>Password123</t></si><si><t>aktif</t></si></sst>';
            $sheet = $this->archiveEntryContent($archive, 'xl/worksheets/sheet2.xml');
            $row = '<row r="2"><c r="A2" t="s"><v>0</v></c><c r="B2" t="s"><v>1</v></c>'
                . '<c r="C2" t="s"><v>2</v></c><c r="D2" t="s"><v>3</v></c><c r="E2" t="s"><v>4</v></c></row>';
            $archive['xl/worksheets/sheet2.xml'] = str_replace('</sheetData>', $row . '</sheetData>', $sheet);
            unset($archive);

            $parsed = AdminBulkAccountImport::readXlsx($path, 'admin');

            self::assertCount(1, $parsed['rows']);
            self::assertSame('admin-uji', $parsed['rows'][0]['data']['username']);
            self::assertSame([], $parsed['rows'][0]['errors']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_student_template_round_trips_all_profile_fields_and_reference_class(): void
    {
        $basePath = tempnam(sys_get_temp_dir(), 'epkl-student-xlsx-');
        self::assertNotFalse($basePath);
        unlink($basePath);
        $path = $basePath . '.xlsx';

        try {
            AdminBulkAccountImport::writeXlsxTemplate($path, 'siswa', [[
                'id' => 7,
                'nama' => 'XII RPL 1',
                'jurusan' => ['kode' => 'RPL', 'nama' => 'Rekayasa Perangkat Lunak'],
            ]]);
            $archive = new PharData($path, 0, null, Phar::ZIP);
            self::assertStringContainsString('Data Siswa + Akun', $this->archiveEntryContent($archive, 'xl/workbook.xml'));
            self::assertStringContainsString('XII RPL 1', $this->archiveEntryContent($archive, 'xl/worksheets/sheet3.xml'));
            self::assertStringContainsString('RPL - Rekayasa Perangkat Lunak', $this->archiveEntryContent($archive, 'xl/worksheets/sheet3.xml'));
            $values = [
                'Siswa Uji',
                'nisn-uji',
                'siswa@example.test',
                'Password123',
                '0012345678',
                '00123',
                '7',
                'L',
                '08123456789',
                'Alamat siswa',
                'Nama wali',
                '081398765432',
                'aktif',
            ];
            $cells = '';
            foreach ($values as $index => $value) {
                $column = chr(65 + $index);
                $escapedValue = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= '<c r="' . $column . '2" t="inlineStr"><is><t>' . $escapedValue . '</t></is></c>';
            }
            $sheet = $this->archiveEntryContent($archive, 'xl/worksheets/sheet2.xml');
            $archive['xl/worksheets/sheet2.xml'] = str_replace('</sheetData>', '<row r="2">' . $cells . '</row></sheetData>', $sheet);
            unset($archive);

            $parsed = AdminBulkAccountImport::readXlsx($path, 'siswa', [7]);

            self::assertSame([], $parsed['rows'][0]['errors']);
            self::assertSame('0012345678', $parsed['rows'][0]['data']['nisn']);
            self::assertSame('00123', $parsed['rows'][0]['data']['nis']);
            self::assertSame('Nama wali', $parsed['rows'][0]['data']['nama_orang_tua']);
            self::assertSame('081398765432', $parsed['rows'][0]['data']['no_hp_orang_tua']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_teacher_import_validates_full_profile_and_jurusan_reference(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'epkl-teacher-csv-');
        self::assertNotFalse($path);

        try {
            file_put_contents($path, implode("\n", [
                'nama,nip,username,email,password,jenis_kelamin,no_hp,alamat,jurusan_id,kuota_bimbingan,status_bimbingan,status',
                'Guru Uji,00123,guru-uji,guru@example.test,Password123,P,08123456789,Alamat guru,9,15,aktif,aktif',
            ]));

            $result = AdminBulkAccountImport::readCsv($path, 'guru', [], [1, 2]);

            self::assertCount(1, $result['rows']);
            self::assertStringContainsString('ID jurusan tidak ditemukan', implode(' ', $result['rows'][0]['errors']));
            self::assertSame('00123', $result['rows'][0]['data']['nip']);
        } finally {
            unlink($path);
        }
    }

    public function test_teacher_template_round_trips_all_profile_fields_and_reference_department(): void
    {
        $basePath = tempnam(sys_get_temp_dir(), 'epkl-teacher-xlsx-');
        self::assertNotFalse($basePath);
        unlink($basePath);
        $path = $basePath . '.xlsx';

        try {
            AdminBulkAccountImport::writeXlsxTemplate(
                $path,
                'guru',
                [],
                [['id' => 9, 'kode' => 'RPL', 'nama' => 'Rekayasa Perangkat Lunak']]
            );
            $archive = new PharData($path, 0, null, Phar::ZIP);
            self::assertStringContainsString('Data Guru + Akun', $this->archiveEntryContent($archive, 'xl/workbook.xml'));
            self::assertStringContainsString('Rekayasa Perangkat Lunak', $this->archiveEntryContent($archive, 'xl/worksheets/sheet3.xml'));
            $values = [
                'Guru Uji',
                'NIP-123',
                'guru-uji',
                'guru@example.test',
                'Password123',
                'L',
                '08123456789',
                'Alamat guru',
                '9',
                '15',
                'aktif',
                'aktif',
            ];
            $cells = '';
            foreach ($values as $index => $value) {
                $column = chr(65 + $index);
                $escapedValue = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= '<c r="' . $column . '2" t="inlineStr"><is><t>' . $escapedValue . '</t></is></c>';
            }
            $sheet = $this->archiveEntryContent($archive, 'xl/worksheets/sheet2.xml');
            $archive['xl/worksheets/sheet2.xml'] = str_replace('</sheetData>', '<row r="2">' . $cells . '</row></sheetData>', $sheet);
            unset($archive);

            $parsed = AdminBulkAccountImport::readXlsx($path, 'guru', [], [9]);

            self::assertSame([], $parsed['rows'][0]['errors']);
            self::assertSame('NIP-123', $parsed['rows'][0]['data']['nip']);
            self::assertSame('9', $parsed['rows'][0]['data']['jurusan_id']);
            self::assertSame('15', $parsed['rows'][0]['data']['kuota_bimbingan']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
