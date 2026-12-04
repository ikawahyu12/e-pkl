<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/app/Support/Csrf.php';

final class AdminInstansiImportViewTest extends TestCase
{
    public function test_instance_import_uses_the_same_full_page_upload_pattern_as_bulk_user_import(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/admin-web/public/index.php';
        $viewPath = dirname(__DIR__) . '/app/Views/admin/instansi/import.php';
        $instansiImportError = null;
        $instansiImportResults = [];
        $csrfToken = AdminCsrf::token();
        $adminUserName = 'Admin';
        $adminUserRole = 'Administrator';
        $academicYearLabel = '2026/2027';
        $routerUrl = '/admin-web/public/index.php';

        ob_start();
        require $viewPath;
        $html = (string) ob_get_clean();

        self::assertStringContainsString('class="bulk-card"', $html);
        self::assertStringContainsString('Unduh Template Excel (.xlsx)', $html);
        self::assertStringContainsString('action="?page=instansi-import"', $html);
        self::assertStringContainsString('name="csrf_token" value="' . $csrfToken . '"', $html);
        self::assertStringContainsString('name="instansi_file"', $html);
        self::assertStringNotContainsString('data-target="#slModalImport"', $html);
    }
}
