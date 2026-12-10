<?php

namespace App\Controllers;

use AdminApiClient;
use AdminBulkAccountImport;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class ManajemenUserController
{
    private AdminApiClient $api;
    private string $adminRoot;
    private string $routerUrl;

    public function __construct(AdminApiClient $api, string $adminRoot, string $routerUrl)
    {
        $this->api = $api;
        $this->adminRoot = $adminRoot;
        $this->routerUrl = $routerUrl;
    }

    public function handlePost(string $routePage, string $requestMethod): void
    {
        $api = $this->api;
        $routerUrl = $this->routerUrl;
        $redirectToAdminPage = static function (string $page, array $parameters = []) use ($routerUrl): never {
            $query = http_build_query(['page' => $page] + $parameters);
            header('Location: ' . $routerUrl . '?' . $query);
            exit;
        };

        $bulkRole = $_GET['role'] ?? 'siswa';
        $bulkRoles = ['admin', 'siswa', 'guru'];
        $bulkAction = $_POST['action'] ?? null;
        $bulkPageUrl = static function (string $role) use ($routerUrl): string {
            return $routerUrl . '?' . http_build_query(['page' => 'bulk-users', 'role' => $role]);
        };

        if (
            $requestMethod === 'POST'
            && $routePage === 'bulk-users'
            && is_string($bulkAction)
            && in_array($bulkAction, ['bulk-account-preview', 'bulk-account-update', 'bulk-account-generate'], true)
        ) {
            if (!\AdminCsrf::verify($_POST['csrf_token'] ?? null)) {
                http_response_code(419);
                echo '419 - Sesi formulir tidak valid atau telah kedaluwarsa.';
                exit;
            }

            if (!is_string($bulkRole) || !in_array($bulkRole, $bulkRoles, true)) {
                http_response_code(400);
                echo 'Role akun tidak valid.';
                exit;
            }

            if ($bulkAction === 'bulk-account-preview') {
                unset($_SESSION['bulk_account_preview'], $_SESSION['bulk_account_results'], $_SESSION['bulk_account_error'], $_SESSION['bulk_account_notice']);
                try {
                    $classIds = [];
                    $departmentIds = [];
                    if ($bulkRole === 'siswa') {
                        $classResult = $api->adminStudentClasses((string) ($_SESSION['admin_token'] ?? ''));
                        if ($classResult['status'] < 200 || $classResult['status'] >= 300 || !is_array($classResult['body']['data'] ?? null)) {
                            throw new RuntimeException($classResult['body']['message'] ?? 'Daftar kelas tidak dapat dimuat untuk validasi.');
                        }
                        $bulkClasses = $classResult['body']['data'];
                        $classIds = array_values(array_map(
                            static fn ($class): int => (int) ($class['id'] ?? 0),
                            $bulkClasses
                        ));
                    } elseif ($bulkRole === 'guru') {
                        $departmentResult = $api->adminTeacherDepartments((string) ($_SESSION['admin_token'] ?? ''));
                        if ($departmentResult['status'] < 200 || $departmentResult['status'] >= 300 || !is_array($departmentResult['body']['data'] ?? null)) {
                            throw new RuntimeException($departmentResult['body']['message'] ?? 'Daftar jurusan tidak dapat dimuat untuk validasi.');
                        }
                        $departmentIds = array_values(array_map(
                            static fn ($department): int => (int) ($department['id'] ?? 0),
                            $departmentResult['body']['data']
                        ));
                    }

                    $upload = $_FILES['account_file'] ?? null;
                    if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        if (is_array($upload) && (int) ($upload['error'] ?? 0) === UPLOAD_ERR_INI_SIZE) {
                            throw new InvalidArgumentException('Ukuran file melebihi batas server. Maksimal 2 MB.');
                        }
                        throw new InvalidArgumentException('Pilih file CSV yang dapat diunggah.');
                    }
                    $extension = strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION));
                    if (!is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
                        throw new InvalidArgumentException('File unggahan tidak valid.');
                    }

                    if ($extension === 'xlsx') {
                        $parsed = AdminBulkAccountImport::readXlsx($upload['tmp_name'], $bulkRole, $classIds, $departmentIds ?? []);
                    } elseif ($extension === 'csv') {
                        $parsed = AdminBulkAccountImport::readCsv($upload['tmp_name'], $bulkRole, $classIds, $departmentIds ?? []);
                    } else {
                        throw new InvalidArgumentException('Format file harus Excel .xlsx atau CSV.');
                    }
                    $_SESSION['bulk_account_preview'] = [
                        'role' => $bulkRole,
                        'token' => bin2hex(random_bytes(32)),
                        'created_at' => time(),
                        'rows' => $parsed['rows'],
                    ];
                    unset($_SESSION['bulk_account_error'], $_SESSION['bulk_account_results']);
                } catch (Throwable $exception) {
                    error_log('Admin bulk account preview failed: ' . $exception->getMessage());
                    $_SESSION['bulk_account_error'] = $exception instanceof InvalidArgumentException
                        ? $exception->getMessage()
                        : 'File tidak dapat diperiksa. Pastikan API tersedia dan coba lagi.';
                }

                header('Location: ' . $bulkPageUrl($bulkRole));
                exit;
            }

            $preview = $_SESSION['bulk_account_preview'] ?? null;
            $submittedToken = $_POST['preview_token'] ?? null;
            if (
                !is_array($preview)
                || ($preview['role'] ?? null) !== $bulkRole
                || !is_string($submittedToken)
                || !is_string($preview['token'] ?? null)
                || !hash_equals($preview['token'], $submittedToken)
                || !is_int($preview['created_at'] ?? null)
                || $preview['created_at'] < time() - 1800
                || !is_array($preview['rows'] ?? null)
            ) {
                unset($_SESSION['bulk_account_preview']);
                $_SESSION['bulk_account_error'] = 'Pratinjau telah kedaluwarsa atau tidak valid. Unggah file kembali.';
                header('Location: ' . $bulkPageUrl($bulkRole));
                exit;
            }

            if ($bulkAction === 'bulk-account-update') {
                try {
                    $submittedRows = $_POST['rows'] ?? null;
                    if (!is_array($submittedRows) || count($submittedRows) !== count($preview['rows'])) {
                        throw new InvalidArgumentException('Daftar baris yang diedit tidak sesuai pratinjau.');
                    }

                    $classIds = [];
                    $departmentIds = [];
                    if ($bulkRole === 'siswa') {
                        $classResult = $api->adminStudentClasses((string) ($_SESSION['admin_token'] ?? ''));
                        if ($classResult['status'] < 200 || $classResult['status'] >= 300 || !is_array($classResult['body']['data'] ?? null)) {
                            throw new RuntimeException($classResult['body']['message'] ?? 'Daftar kelas tidak dapat dimuat untuk validasi.');
                        }
                        $classIds = array_values(array_map(
                            static fn ($class): int => (int) ($class['id'] ?? 0),
                            $classResult['body']['data']
                        ));
                    } elseif ($bulkRole === 'guru') {
                        $departmentResult = $api->adminTeacherDepartments((string) ($_SESSION['admin_token'] ?? ''));
                        if ($departmentResult['status'] < 200 || $departmentResult['status'] >= 300 || !is_array($departmentResult['body']['data'] ?? null)) {
                            throw new RuntimeException($departmentResult['body']['message'] ?? 'Daftar jurusan tidak dapat dimuat untuk validasi.');
                        }
                        $departmentIds = array_values(array_map(
                            static fn ($department): int => (int) ($department['id'] ?? 0),
                            $departmentResult['body']['data']
                        ));
                    }

                    $fieldNames = array_keys(AdminBulkAccountImport::columnLabels($bulkRole));
                    $updatedRows = [];
                    foreach ($preview['rows'] as $index => $row) {
                        $submittedRow = $submittedRows[$index] ?? null;
                        if (!is_array($submittedRow) || !is_array($row['data'] ?? null)) {
                            throw new InvalidArgumentException('Data baris pratinjau tidak valid.');
                        }

                        $data = $row['data'];
                        foreach ($fieldNames as $fieldName) {
                            $value = $submittedRow[$fieldName] ?? null;
                            if (!is_string($value) && !is_numeric($value)) {
                                throw new InvalidArgumentException('Semua kolom harus dikirim sebagai teks.');
                            }
                            $value = trim((string) $value);
                            if ($fieldName === 'password' && $value === '') {
                                continue;
                            }
                            $data[$fieldName] = $value;
                        }
                        $updatedRows[] = [
                            'row_number' => (int) ($row['row_number'] ?? 0),
                            'data' => $data,
                            'errors' => [],
                        ];
                    }

                    $preview['rows'] = AdminBulkAccountImport::validateRows(
                        $updatedRows,
                        $bulkRole,
                        $classIds,
                        $departmentIds ?? []
                    );
                    $preview['token'] = bin2hex(random_bytes(32));
                    $preview['created_at'] = time();
                    $_SESSION['bulk_account_preview'] = $preview;
                    $_SESSION['bulk_account_notice'] = 'Perubahan disimpan. Periksa kembali validasi sebelum membuat akun.';
                    unset($_SESSION['bulk_account_error']);
                } catch (InvalidArgumentException $exception) {
                    $_SESSION['bulk_account_error'] = $exception->getMessage();
                } catch (Throwable $exception) {
                    error_log('Admin bulk account edit failed: ' . $exception->getMessage());
                    $_SESSION['bulk_account_error'] = 'Perubahan tidak dapat diperiksa. Pastikan API tersedia dan coba lagi.';
                }

                header('Location: ' . $bulkPageUrl($bulkRole));
                exit;
            }

            foreach ($preview['rows'] as $row) {
                if (!is_array($row) || !empty($row['errors'])) {
                    $_SESSION['bulk_account_error'] = 'Data masih memiliki kesalahan validasi. Periksa kembali pratinjau sebelum membuat akun.';
                    header('Location: ' . $bulkPageUrl($bulkRole));
                    exit;
                }
            }

            unset($_SESSION['bulk_account_preview']);
            $token = $_SESSION['admin_token'] ?? '';
            $results = [];
            $createdCount = 0;
            foreach ($preview['rows'] as $row) {
                $data = is_array($row['data'] ?? null) ? $row['data'] : [];
                $payload = [
                    'nama' => $data['nama'] ?? '',
                    'username' => $data['username'] ?? '',
                    'password' => $data['password'] ?? '',
                    'status' => strtolower($data['status'] ?? 'aktif'),
                ];
                if (($data['email'] ?? '') !== '') {
                    $payload['email'] = $data['email'];
                }

                try {
                    if (!is_string($token) || $token === '') {
                        throw new RuntimeException('Sesi Admin tidak valid. Silakan login kembali.');
                    }
                    if ($bulkRole === 'admin') {
                        $response = $api->createAdminUser($token, $payload);
                    } elseif ($bulkRole === 'guru') {
                        foreach (['nip', 'jenis_kelamin', 'no_hp', 'alamat'] as $field) {
                            $payload[$field] = ($data[$field] ?? '') !== '' ? $data[$field] : null;
                        }
                        $payload['jurusan_id'] = ($data['jurusan_id'] ?? '') !== '' ? (int) $data['jurusan_id'] : null;
                        $payload['kuota_bimbingan'] = ($data['kuota_bimbingan'] ?? '') !== ''
                            ? (int) $data['kuota_bimbingan']
                            : 0;
                        $payload['status_bimbingan'] = strtolower($data['status_bimbingan'] ?? '') ?: 'aktif';
                        $response = $api->createAdminTeacher($token, $payload);
                    } else {
                        $payload['kelas_id'] = ($data['kelas_id'] ?? '') !== '' ? (int) $data['kelas_id'] : null;
                        foreach ([
                            'nisn',
                            'nis',
                            'jenis_kelamin',
                            'no_hp',
                            'alamat',
                            'nama_orang_tua',
                            'no_hp_orang_tua',
                        ] as $field) {
                            $payload[$field] = ($data[$field] ?? '') !== '' ? $data[$field] : null;
                        }
                        $response = $api->createAdminStudent($token, $payload);
                    }

                    $success = $response['status'] >= 200 && $response['status'] < 300;
                    $message = $response['body']['message'] ?? ($success ? 'Akun berhasil dibuat.' : 'Akun ditolak oleh server.');
                    $errors = $response['body']['errors'] ?? [];
                    if (!$success && is_array($errors)) {
                        $fieldErrors = [];
                        foreach ($errors as $messages) {
                            foreach ((array) $messages as $fieldMessage) {
                                if (is_string($fieldMessage)) {
                                    $fieldErrors[] = $fieldMessage;
                                }
                            }
                        }
                        if ($fieldErrors !== []) {
                            $message .= ' ' . implode(' ', array_unique($fieldErrors));
                        }
                    }
                } catch (Throwable $exception) {
                    error_log('Admin bulk account generation failed on CSV row ' . (int) ($row['row_number'] ?? 0) . ': ' . $exception->getMessage());
                    $success = false;
                    $message = 'Permintaan gagal karena koneksi API tidak tersedia.';
                }

                if ($success) {
                    $createdCount++;
                }
                $results[] = [
                    'row_number' => (int) ($row['row_number'] ?? 0),
                    'username' => (string) ($data['username'] ?? ''),
                    'success' => $success,
                    'message' => $message,
                ];
            }

            $_SESSION['bulk_account_results'] = [
                'role' => $bulkRole,
                'results' => $results,
                'created_count' => $createdCount,
                'return_page' => ['admin' => 'manajemen-admin', 'siswa' => 'manajemen-siswa', 'guru' => 'manajemen-guru'][$bulkRole],
            ];
            header('Location: ' . $bulkPageUrl($bulkRole));
            exit;
        }

        $adminUserAction = $_POST['action'] ?? null;

        if (
            $requestMethod === 'POST'
            && is_string($adminUserAction)
            && in_array($adminUserAction, [
                'admin-user-create',
                'admin-user-update',
                'admin-user-delete',
                'student-user-create',
                'student-user-update',
                'student-user-delete',
                'teacher-user-create',
                'teacher-user-update',
                'teacher-user-delete',
            ], true)
        ) {
            if (!\AdminCsrf::verify($_POST['csrf_token'] ?? null)) {
                http_response_code(419);
                echo '419 - Sesi formulir tidak valid atau telah kedaluwarsa.';
                exit;
            }

            $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            $accountType = str_starts_with($adminUserAction, 'student-')
                ? 'student'
                : (str_starts_with($adminUserAction, 'teacher-') ? 'teacher' : 'admin');
            $operation = match (true) {
                str_ends_with($adminUserAction, '-create') => 'create',
                str_ends_with($adminUserAction, '-update') => 'update',
                default => 'delete',
            };
            $listPage = match ($accountType) {
                'student' => 'manajemen-siswa',
                'teacher' => 'manajemen-guru',
                default => 'manajemen-admin',
            };
            $pageAfterFailure = match ([$accountType, $operation]) {
                ['admin', 'create'] => 'create-admin',
                ['admin', 'update'] => 'edit-admin',
                ['student', 'create'] => 'create-siswa',
                ['student', 'update'] => 'edit-siswa',
                ['teacher', 'create'] => 'create-guru',
                ['teacher', 'update'] => 'edit-guru',
                default => $listPage,
            };
            $redirectParameters = $operation === 'update' && $userId !== false
                ? ['id' => $userId]
                : [];
            $formInput = [];

            foreach (['nama', 'nama_tampilan', 'username', 'email', 'email_akun', 'kelas_id', 'status', 'alasan_kode', 'alasan_detail'] as $field) {
                if (isset($_POST[$field]) && is_string($_POST[$field])) {
                    $formInput[$field] = $_POST[$field];
                }
            }

            try {
                $token = $_SESSION['admin_token'] ?? '';

                if (!is_string($token) || $token === '') {
                    throw new RuntimeException('Sesi Admin tidak valid. Silakan login kembali.');
                }

                if ($accountType === 'admin' && $operation === 'create') {
                    $payload = array_intersect_key($_POST, array_flip([
                        'nama',
                        'nama_tampilan',
                        'username',
                        'email',
                        'password',
                        'status',
                    ]));
                    $result = $api->createAdminUser($token, $payload);
                } elseif ($accountType === 'admin' && $operation === 'update') {
                    if ($userId === false) {
                        throw new InvalidArgumentException('ID Admin tidak valid.');
                    }

                    $payload = array_intersect_key($_POST, array_flip([
                        'nama',
                        'nama_tampilan',
                        'username',
                        'email',
                        'status',
                    ]));

                    if (isset($_POST['password']) && is_string($_POST['password']) && $_POST['password'] !== '') {
                        $payload['password'] = $_POST['password'];
                    }

                    $result = $api->updateAdminUser($token, $userId, $payload);
                } elseif ($accountType === 'student' && $operation === 'create') {
                    $payload = array_intersect_key($_POST, array_flip(['nama', 'username', 'email', 'password', 'kelas_id', 'status']));
                    $result = $api->createAdminStudent($token, $payload);
                } elseif ($accountType === 'student' && $operation === 'update') {
                    if ($userId === false) {
                        throw new InvalidArgumentException('ID siswa tidak valid.');
                    }

                    $payload = array_intersect_key($_POST, array_flip(['nama', 'username', 'email_akun', 'kelas_id']));
                    if (isset($_POST['password']) && is_string($_POST['password']) && $_POST['password'] !== '') {
                        $payload['password'] = $_POST['password'];
                    }
                    $result = $api->updateAdminStudent($token, $userId, $payload);
                    if (
                        $result['status'] >= 200
                        && $result['status'] < 300
                        && isset($_POST['status'])
                        && is_string($_POST['status'])
                    ) {
                        $status = strtolower(trim($_POST['status']));
                        $reasonCode = isset($_POST['alasan_kode']) && is_string($_POST['alasan_kode'])
                            ? $_POST['alasan_kode']
                            : null;
                        $reasonDetail = isset($_POST['alasan_detail']) && is_string($_POST['alasan_detail'])
                            ? $_POST['alasan_detail']
                            : null;
                        $result = $api->updateAdminStudentStatus(
                            $token,
                            $userId,
                            $status,
                            $reasonCode,
                            $reasonDetail
                        );
                    }
                } elseif ($accountType === 'teacher' && $operation === 'create') {
                    $payload = array_intersect_key($_POST, array_flip(['nama', 'username', 'email', 'password', 'status']));
                    $result = $api->createAdminTeacher($token, $payload);
                } elseif ($accountType === 'teacher' && $operation === 'update') {
                    if ($userId === false) {
                        throw new InvalidArgumentException('ID guru tidak valid.');
                    }

                    $payload = array_intersect_key($_POST, array_flip(['nama', 'username', 'email_akun', 'status']));
                    if (isset($_POST['password']) && is_string($_POST['password']) && $_POST['password'] !== '') {
                        $payload['password'] = $_POST['password'];
                    }
                    if (isset($payload['status']) && is_string($payload['status'])) {
                        $payload['status'] = strtolower(trim($payload['status']));
                    }
                    if (($payload['status'] ?? null) === 'nonaktif') {
                        try {
                            $assignmentResult = $api->adminTeacherActivePlacements($token, $userId);
                        } catch (RuntimeException $exception) {
                            throw new InvalidArgumentException(
                                'Penonaktifan dibatalkan karena daftar penempatan aktif Guru tidak dapat dimuat.',
                                0,
                                $exception
                            );
                        }
                        $assignmentData = $assignmentResult['body']['data'] ?? null;
                        if (
                            $assignmentResult['status'] < 200
                            || $assignmentResult['status'] >= 300
                            || ($assignmentResult['body']['success'] ?? false) !== true
                            || !is_array($assignmentData)
                            || !is_array($assignmentData['penempatan'] ?? null)
                            || !is_array($assignmentData['guru_pengganti'] ?? null)
                        ) {
                            throw new InvalidArgumentException(
                                'Penonaktifan dibatalkan karena daftar penempatan aktif Guru gagal dimuat '
                                . 'atau respons API tidak valid.'
                            );
                        }

                        $formReassignments = $_POST['reassignments'] ?? [];
                        if (!is_array($formReassignments)) {
                            $formReassignments = [];
                        }
                        $payload['reassignments'] = [];
                        foreach ($formReassignments as $assignment) {
                            if (!is_array($assignment)) {
                                continue;
                            }
                            $payload['reassignments'][] = [
                                'penempatan_id' => $assignment['penempatan_id'] ?? null,
                                'guru_baru_id' => $assignment['guru_baru_id'] ?? null,
                                'alasan' => $assignment['alasan'] ?? null,
                            ];
                        }
                    }
                    $result = $api->updateAdminTeacher($token, $userId, $payload);
                } elseif ($accountType === 'student') {
                    if ($userId === false) {
                        throw new InvalidArgumentException('ID siswa tidak valid.');
                    }
                    $result = $api->deleteAdminStudent($token, $userId);
                } elseif ($accountType === 'teacher') {
                    if ($userId === false) {
                        throw new InvalidArgumentException('ID guru tidak valid.');
                    }
                    $result = $api->deleteAdminTeacher($token, $userId);
                } else {
                    if ($userId === false) {
                        throw new InvalidArgumentException('ID Admin tidak valid.');
                    }
                    $result = $api->deleteAdminUser($token, $userId);
                }

                if ($result['status'] >= 200 && $result['status'] < 300) {
                    $_SESSION['admin_flash'] = [
                        'type' => 'success',
                        'message' => $result['body']['message'] ?? 'Perubahan akun berhasil disimpan.',
                    ];
                    $redirectToAdminPage($listPage);
                }

                $_SESSION['admin_flash'] = [
                    'type' => 'danger',
                    'message' => $result['body']['message'] ?? 'Perubahan akun gagal disimpan.',
                    'errors' => $result['body']['errors'] ?? [],
                    'input' => $formInput,
                ];
            } catch (Throwable $exception) {
                error_log('Admin user management API error: ' . $exception->getMessage());
                $_SESSION['admin_flash'] = [
                    'type' => 'danger',
                    'message' => $exception instanceof InvalidArgumentException
                        ? $exception->getMessage()
                            : 'Tidak dapat menyimpan perubahan akun. Periksa koneksi server autentikasi.',
                    'input' => $formInput,
                ];
            }

            $redirectToAdminPage($pageAfterFailure, $redirectParameters);
        }

    }

    public function showPage(string $routePage, array $viewContext): void
    {
        extract($viewContext, EXTR_SKIP);
        $api = $this->api;
        $adminRoot = $this->adminRoot;
        $bulkRole = $_GET['role'] ?? 'siswa';
        $bulkRoles = ['admin', 'siswa', 'guru'];

        switch ($routePage) {
            case 'bulk-users-template':
                $templateRole = $_GET['role'] ?? 'siswa';
                if (!is_string($templateRole) || !in_array($templateRole, $bulkRoles, true)) {
                    http_response_code(400);
                    echo 'Role akun tidak valid.';
                    break;
                }

                $templateClasses = [];
                $templateDepartments = [];
                if ($templateRole === 'siswa') {
                    try {
                        $classResult = $api->adminStudentClasses($adminApiToken);
                        if ($classResult['status'] < 200 || $classResult['status'] >= 300 || !is_array($classResult['body']['data'] ?? null)) {
                            throw new RuntimeException($classResult['body']['message'] ?? 'Daftar kelas tidak dapat dimuat.');
                        }
                        $templateClasses = $classResult['body']['data'];
                    } catch (Throwable $exception) {
                        error_log('Student class template reference failed: ' . $exception->getMessage());
                        http_response_code(503);
                        echo 'Daftar kelas belum tersedia untuk membuat template. Coba lagi setelah koneksi pulih.';
                        break;
                    }
                } elseif ($templateRole === 'guru') {
                    try {
                        $departmentResult = $api->adminTeacherDepartments($adminApiToken);
                        if (
                            $departmentResult['status'] < 200
                            || $departmentResult['status'] >= 300
                            || !is_array($departmentResult['body']['data'] ?? null)
                        ) {
                            throw new RuntimeException($departmentResult['body']['message'] ?? 'Daftar jurusan tidak dapat dimuat.');
                        }
                        $templateDepartments = $departmentResult['body']['data'];
                    } catch (Throwable $exception) {
                        error_log('Teacher department template reference failed: ' . $exception->getMessage());
                        http_response_code(503);
                        echo 'Daftar jurusan belum tersedia untuk membuat template. Coba lagi setelah koneksi pulih.';
                        break;
                    }
                }

                $temporaryBase = tempnam(sys_get_temp_dir(), 'epkl-template-');
                if ($temporaryBase === false) {
                    throw new RuntimeException('File sementara template tidak dapat dibuat.');
                }
                unlink($temporaryBase);
                $templatePath = $temporaryBase . '.xlsx';
                try {
                    AdminBulkAccountImport::writeXlsxTemplate(
                        $templatePath,
                        $templateRole,
                        $templateClasses,
                        $templateDepartments
                    );
                    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                    $templateFilename = in_array($templateRole, ['siswa', 'guru'], true)
                        ? 'template-akun-' . $templateRole . '-biodata-v3.xlsx'
                        : 'template-akun-admin-v2.xlsx';
                    header('Content-Disposition: attachment; filename="' . $templateFilename . '"');
                    header('Cache-Control: no-store, private');
                    header('Pragma: no-cache');
                    header('X-Content-Type-Options: nosniff');
                    if (readfile($templatePath) === false) {
                        throw new RuntimeException('File Excel template tidak dapat dikirim.');
                    }
                } finally {
                    if (is_file($templatePath)) {
                        unlink($templatePath);
                    }
                }
                exit;

            case 'bulk-users':
                $bulkMaxRows = AdminBulkAccountImport::MAX_ROWS;
                if (!is_string($bulkRole) || !in_array($bulkRole, $bulkRoles, true)) {
                    http_response_code(404);
                    $adminPageError = 'Role akun tidak valid.';
                    break;
                }

                $bulkError = $_SESSION['bulk_account_error'] ?? null;
                unset($_SESSION['bulk_account_error']);
                $bulkNotice = $_SESSION['bulk_account_notice'] ?? null;
                unset($_SESSION['bulk_account_notice']);
                $bulkResultsState = $_SESSION['bulk_account_results'] ?? null;
                if (is_array($bulkResultsState) && ($bulkResultsState['role'] ?? null) === $bulkRole) {
                    $bulkResults = $bulkResultsState['results'] ?? [];
                    $bulkCreatedCount = (int) ($bulkResultsState['created_count'] ?? 0);
                    $bulkReturnPage = (string) ($bulkResultsState['return_page'] ?? '');
                    unset($_SESSION['bulk_account_results']);
                }
                $bulkPreview = $_SESSION['bulk_account_preview'] ?? null;
                if (
                    is_array($bulkPreview)
                    && ($bulkPreview['role'] ?? null) === $bulkRole
                    && is_int($bulkPreview['created_at'] ?? null)
                    && $bulkPreview['created_at'] >= time() - 1800
                ) {
                    $bulkRows = $bulkPreview['rows'] ?? [];
                    $bulkPreviewToken = $bulkPreview['token'] ?? null;
                } elseif (is_array($bulkPreview)) {
                    unset($_SESSION['bulk_account_preview']);
                    $bulkNotice = 'Pratinjau sebelumnya telah kedaluwarsa. Silakan unggah file kembali.';
                }

                require $adminRoot . '/app/Views/admin/manajemen_user/bulk.php';
                break;

            case 'manajemen-admin':
                $search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
                $statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
                $listPage = isset($_GET['list_page']) && is_string($_GET['list_page'])
                    ? filter_var($_GET['list_page'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : 1;
                $listPage = $listPage === false ? 1 : $listPage;

                try {
                    $result = $api->adminUsers($adminApiToken, [
                        'search' => $search,
                        'status' => $statusFilter,
                        'per_page' => 15,
                        'page' => $listPage,
                    ]);

                    if ($result['status'] >= 200 && $result['status'] < 300) {
                        $adminUsers = $result['body']['data']['users'] ?? [];
                        $adminPagination = $result['body']['data']['pagination'] ?? [];
                    } else {
                        $adminPageError = $result['body']['message'] ?? 'Daftar akun Admin tidak dapat dimuat.';
                        $adminUsers = [];
                        $adminPagination = [];
                    }
                } catch (Throwable $exception) {
                    error_log('Admin user list API error: ' . $exception->getMessage());
                    $adminPageError = 'Tidak dapat memuat akun Admin dari server. Periksa koneksi API.';
                    $adminUsers = [];
                    $adminPagination = [];
                }

                require $adminRoot . '/app/Views/admin/manajemen_user/admin/index.php';
                break;

            case 'create-admin':
                $admin = [
                    'nama' => '',
                    'nama_tampilan' => '',
                    'username' => '',
                    'email' => '',
                    'status' => 'aktif',
                ];

                if (is_array($adminFlash['input'] ?? null)) {
                    $admin = array_merge($admin, $adminFlash['input']);
                }

                require $adminRoot . '/app/Views/admin/manajemen_user/admin/create.php';
                break;

            case 'edit-admin':
            case 'detail-admin':
                $adminId = isset($_GET['id']) && is_string($_GET['id'])
                    ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : false;

                if ($adminId === false) {
                    http_response_code(404);
                    $adminPageError = 'ID Admin tidak valid.';
                } else {
                    try {
                        $result = $api->adminUser($adminApiToken, $adminId);

                        if ($result['status'] >= 200 && $result['status'] < 300) {
                            $admin = $result['body']['data'] ?? null;

                            if (!is_array($admin)) {
                                $adminPageError = 'Respons detail Admin tidak valid.';
                            } elseif (is_array($adminFlash['input'] ?? null)) {
                                $admin = array_merge($admin, $adminFlash['input']);
                            }
                        } else {
                            http_response_code($result['status'] === 404 ? 404 : 503);
                            $adminPageError = $result['body']['message'] ?? 'Data Admin tidak dapat dimuat.';
                        }
                    } catch (Throwable $exception) {
                        error_log('Admin user detail API error: ' . $exception->getMessage());
                        http_response_code(503);
                        $adminPageError = 'Tidak dapat memuat detail Admin dari server. Periksa koneksi API.';
                    }
                }

                if ($routePage === 'detail-admin') {
                    require $adminRoot . '/app/Views/admin/manajemen_user/admin/detail.php';
                    break;
                }

                require $adminRoot . '/app/Views/admin/manajemen_user/admin/edit.php';
                break;

            case 'manajemen-guru':
                $search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
                $statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
                $listPage = isset($_GET['list_page']) && is_string($_GET['list_page'])
                    ? filter_var($_GET['list_page'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : 1;
                $listPage = $listPage === false ? 1 : $listPage;

                try {
                    $result = $api->adminTeachers($adminApiToken, [
                        'search' => $search,
                        'status' => $statusFilter,
                        'per_page' => 15,
                        'page' => $listPage,
                    ]);

                    if ($result['status'] >= 200 && $result['status'] < 300) {
                        $teacherUsers = $result['body']['data']['users'] ?? [];
                        $teacherPagination = $result['body']['data']['pagination'] ?? [];
                    } else {
                        $adminPageError = $result['body']['message'] ?? 'Daftar akun guru tidak dapat dimuat.';
                        $teacherUsers = [];
                        $teacherPagination = [];
                    }
                } catch (Throwable $exception) {
                    error_log('Teacher user list API error: ' . $exception->getMessage());
                    $adminPageError = 'Tidak dapat memuat akun guru dari server. Periksa koneksi API.';
                    $teacherUsers = [];
                    $teacherPagination = [];
                }

                require $adminRoot . '/app/Views/admin/manajemen_user/guru/index.php';
                break;

            case 'create-guru':
                $guru = [
                    'nama' => '',
                    'username' => '',
                    'status' => 'aktif',
                ];
                if (is_array($adminFlash['input'] ?? null)) {
                    $guru = array_merge($guru, $adminFlash['input']);
                }
                require $adminRoot . '/app/Views/admin/manajemen_user/guru/create.php';
                break;

            case 'edit-guru':
            case 'detail-guru':
                $teacherId = isset($_GET['id']) && is_string($_GET['id'])
                    ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : false;
                $guru = null;
                $teacherResponsibilities = ['penempatan' => [], 'guru_pengganti' => []];
                $teacherResponsibilitiesLoaded = false;
                if ($teacherId === false) {
                    http_response_code(404);
                    $adminPageError = 'ID guru tidak valid.';
                } else {
                    try {
                        $result = $api->adminTeacher($adminApiToken, $teacherId);
                        if ($result['status'] >= 200 && $result['status'] < 300) {
                            $guru = $result['body']['data'] ?? null;
                            if (!is_array($guru)) {
                                $adminPageError = 'Respons detail guru tidak valid.';
                            } elseif (is_array($adminFlash['input'] ?? null)) {
                                $guru = array_merge($guru, $adminFlash['input']);
                            }
                            if (is_array($guru)) {
                                $assignmentResult = $api->adminTeacherActivePlacements($adminApiToken, $teacherId);
                                if (
                                    $assignmentResult['status'] >= 200
                                    && $assignmentResult['status'] < 300
                                    && ($assignmentResult['body']['success'] ?? false) === true
                                ) {
                                    $assignmentData = $assignmentResult['body']['data'] ?? null;
                                    if (
                                        is_array($assignmentData)
                                        && is_array($assignmentData['penempatan'] ?? null)
                                        && is_array($assignmentData['guru_pengganti'] ?? null)
                                    ) {
                                        $teacherResponsibilities = $assignmentData;
                                        $teacherResponsibilitiesLoaded = true;
                                    } else {
                                        http_response_code(503);
                                        $adminPageError = 'Respons daftar penempatan aktif Guru tidak valid. '
                                            . 'Status akun tidak dapat diubah sampai data berhasil dimuat.';
                                    }
                                } else {
                                    http_response_code(503);
                                    $adminPageError = $assignmentResult['body']['message']
                                        ?? 'Daftar penempatan aktif Guru tidak dapat dimuat. '
                                            . 'Status akun tidak dapat diubah sampai data berhasil dimuat.';
                                }
                            }
                        } else {
                            http_response_code($result['status'] === 404 ? 404 : 503);
                            $adminPageError = $result['body']['message'] ?? 'Data guru tidak dapat dimuat.';
                        }
                    } catch (Throwable $exception) {
                        error_log('Teacher user detail API error: ' . $exception->getMessage());
                        http_response_code(503);
                        $adminPageError = 'Tidak dapat memuat detail atau daftar penempatan aktif Guru. '
                            . 'Periksa koneksi API; status akun tidak dapat diubah sampai data berhasil dimuat.';
                    }
                }

                if ($routePage === 'detail-guru') {
                    require $adminRoot . '/app/Views/admin/manajemen_user/guru/detail.php';
                    break;
                }

                require $adminRoot . '/app/Views/admin/manajemen_user/guru/edit.php';
                break;

            case 'manajemen-siswa':
            case 'manajemen-user':
                $search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
                $statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
                $listPage = isset($_GET['list_page']) && is_string($_GET['list_page'])
                    ? filter_var($_GET['list_page'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : 1;
                $listPage = $listPage === false ? 1 : $listPage;

                try {
                    $result = $api->adminStudents($adminApiToken, [
                        'search' => $search,
                        'status' => $statusFilter,
                        'per_page' => 15,
                        'page' => $listPage,
                    ]);

                    if ($result['status'] >= 200 && $result['status'] < 300) {
                        $studentUsers = $result['body']['data']['users'] ?? [];
                        $studentPagination = $result['body']['data']['pagination'] ?? [];
                        $studentClasses = $result['body']['data']['classes'] ?? [];
                    } else {
                        $adminPageError = $result['body']['message'] ?? 'Daftar akun siswa tidak dapat dimuat.';
                        $studentUsers = [];
                        $studentPagination = [];
                        $studentClasses = [];
                    }
                } catch (Throwable $exception) {
                    error_log('Student user list API error: ' . $exception->getMessage());
                    $adminPageError = 'Tidak dapat memuat akun siswa dari server. Periksa koneksi API.';
                    $studentUsers = [];
                    $studentPagination = [];
                    $studentClasses = [];
                }

                require $adminRoot . '/app/Views/admin/manajemen_user/siswa/index.php';
                break;

            case 'create-siswa':
                $siswa = [
                    'nama' => '',
                    'username' => '',
                    'kelas_id' => '',
                    'status' => 'aktif',
                ];
                if (is_array($adminFlash['input'] ?? null)) {
                    $siswa = array_merge($siswa, $adminFlash['input']);
                }
                try {
                    $result = $api->adminStudentClasses($adminApiToken);
                    $studentClasses = $result['status'] >= 200 && $result['status'] < 300
                        ? ($result['body']['data'] ?? [])
                        : [];
                    if ($studentClasses === []) {
                        $adminPageError = $result['body']['message'] ?? 'Daftar kelas belum tersedia.';
                    }
                } catch (Throwable $exception) {
                    error_log('Student class list API error: ' . $exception->getMessage());
                    $studentClasses = [];
                    $adminPageError = 'Tidak dapat memuat daftar kelas dari server.';
                }
                require $adminRoot . '/app/Views/admin/manajemen_user/siswa/create.php';
                break;

            case 'edit-siswa':
            case 'detail-siswa':
                $studentId = isset($_GET['id']) && is_string($_GET['id'])
                    ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : false;
                $siswa = null;
                $studentClasses = [];
                if ($studentId === false) {
                    http_response_code(404);
                    $adminPageError = 'ID siswa tidak valid.';
                } else {
                    try {
                        $result = $api->adminStudent($adminApiToken, $studentId);
                        if ($result['status'] >= 200 && $result['status'] < 300) {
                            $siswa = $result['body']['data'] ?? null;
                            if (!is_array($siswa)) {
                                $adminPageError = 'Respons detail siswa tidak valid.';
                            } elseif (is_array($adminFlash['input'] ?? null)) {
                                $siswa = array_merge($siswa, $adminFlash['input']);
                            }
                        } else {
                            http_response_code($result['status'] === 404 ? 404 : 503);
                            $adminPageError = $result['body']['message'] ?? 'Data siswa tidak dapat dimuat.';
                        }

                        $classResult = $api->adminStudentClasses($adminApiToken);
                        if ($classResult['status'] >= 200 && $classResult['status'] < 300) {
                            $studentClasses = $classResult['body']['data'] ?? [];
                        }
                    } catch (Throwable $exception) {
                        error_log('Student user detail API error: ' . $exception->getMessage());
                        http_response_code(503);
                        $adminPageError = 'Tidak dapat memuat detail siswa dari server. Periksa koneksi API.';
                    }
                }

                if ($routePage === 'detail-siswa') {
                    require $adminRoot . '/app/Views/admin/manajemen_user/siswa/detail.php';
                    break;
                }

                require $adminRoot . '/app/Views/admin/manajemen_user/siswa/edit.php';
                break;

            default:
                return;
        }
    }
}
