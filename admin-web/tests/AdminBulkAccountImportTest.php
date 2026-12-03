<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/app/Support/AdminBulkAccountImport.php';

final class AdminBulkAccountImportTest extends TestCase
{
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
                'nama,username,email,password,kelas_id,status',
                'Siswa Uji,1234567890,,Password123,999,aktif',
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
                    'kelas_id' => '1',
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
                    'kelas_id' => '99',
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
            $sheet = $archive['xl/worksheets/sheet2.xml']->getContent();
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
}
