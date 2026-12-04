<?php

use PHPUnit\Framework\TestCase;

final class ManajemenUserViewsTest extends TestCase
{
    protected function setUp(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/admin-web/public/index.php';
        $_GET = [];
    }

    public function test_management_titles_are_shown_once_inside_styled_cards(): void
    {
        $pages = [
            ['admin/index.php', 'Manajemen Admin', 'admin'],
            ['siswa/index.php', 'Manajemen Siswa', 'siswa'],
            ['guru/index.php', 'Manajemen Guru', 'guru'],
        ];

        foreach ($pages as [$view, $title, $role]) {
            [$html, $hidePageHeading] = $this->render($view);

            self::assertTrue($hidePageHeading, $title);
            self::assertSame(
                1,
                substr_count(
                    $html,
                    '<h5 class="font-weight-bold text-dark mb-1">' . $title . '</h5>',
                ),
                $title,
            );
            self::assertStringNotContainsString('<header class="page-heading', $html, $title);
            self::assertStringContainsString('.user-card-heading', $html, $title);
            self::assertStringContainsString('user-card-heading d-flex', $html, $title);
            self::assertStringContainsString('?page=bulk-users&amp;role=' . $role, $html, $title);
        }
    }

    public function test_bulk_account_page_has_upload_and_excel_compatible_template_actions(): void
    {
        [$html, $hidePageHeading] = $this->render('bulk.php', [[
            'row_number' => 2,
            'data' => [
                'nama' => 'Siswa Uji',
                'username' => 'siswa-uji',
                'email' => 'siswa@example.test',
                'password' => 'SecretPassword123',
                'kelas_id' => '1',
                'status' => 'aktif',
            ],
            'errors' => [],
        ]]);

        self::assertTrue($hidePageHeading);
        self::assertStringContainsString('Pembuatan Akun Massal Siswa', $html);
        self::assertStringContainsString('Unduh Template Excel (.xlsx)', $html);
        self::assertStringContainsString('accept=".xlsx', $html);
        self::assertStringContainsString('enctype="multipart/form-data"', $html);
        self::assertStringContainsString('Periksa Data', $html);
        self::assertStringContainsString('Data Siswa + Akun', $html);
        self::assertStringContainsString('biodata lengkap Siswa', $html);
        self::assertStringContainsString('Simpan Perubahan dan Periksa Ulang', $html);
        self::assertStringContainsString('rows[0][nama]', $html);
        self::assertStringContainsString('rows[0][password]', $html);
        self::assertStringNotContainsString('SecretPassword123', $html);
    }

    public function test_bulk_teacher_page_explains_that_the_template_contains_teacher_profile_data(): void
    {
        [$html] = $this->render('bulk.php', [], 'guru');

        self::assertStringContainsString('Pembuatan Akun Massal Guru', $html);
        self::assertStringContainsString('Data Guru + Akun', $html);
        self::assertStringContainsString('biodata lengkap Guru', $html);
    }

    private function render(string $view, array $bulkRows = [], string $bulkRole = 'siswa'): array
    {
        $viewPath = dirname(__DIR__) . '/app/Views/admin/manajemen_user/' . $view;
        $adminUsers = [];
        $adminPagination = [];
        $studentUsers = [];
        $studentPagination = [];
        $teacherUsers = [];
        $teacherPagination = [];
        $adminPageError = null;
        $adminPageSuccess = null;
        $adminFlash = null;
        $adminUserName = 'Admin';
        $adminUserRole = 'Administrator';
        $academicYearLabel = '2026/2027';
        $routerUrl = '/admin-web/public/index.php';
        $csrfToken = 'test-token';
        $bulkRows = $view === 'bulk.php' ? $bulkRows : [];
        $bulkPreviewToken = $bulkRows !== [] ? 'preview-token' : null;

        ob_start();
        require $viewPath;

        return [(string) ob_get_clean(), $hidePageHeading];
    }
}
