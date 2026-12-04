<?php
require_once dirname(__DIR__, 3) . '/Support/AdminBulkAccountImport.php';

$role = (string) ($bulkRole ?? 'siswa');
$roleLabels = ['admin' => 'Admin', 'siswa' => 'Siswa', 'guru' => 'Guru'];
$roleLabel = $roleLabels[$role] ?? 'Akun';
$dataSheetName = match ($role) {
    'siswa' => 'Data Siswa + Akun',
    'guru' => 'Data Guru + Akun',
    default => 'Data Akun',
};
$listPage = ['admin' => 'manajemen-admin', 'siswa' => 'manajemen-siswa', 'guru' => 'manajemen-guru'][$role] ?? 'manajemen-user';
$pageTitle = 'Pembuatan Akun Massal ' . $roleLabel;
$activePage = 'user-' . ($role === 'siswa' ? 'siswa' : ($role === 'guru' ? 'guru' : 'admin'));
$hidePageHeading = true;
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$bulkRows = $bulkRows ?? null;
$bulkResults = $bulkResults ?? null;
$bulkError = $bulkError ?? null;
$bulkNotice = $bulkNotice ?? null;
$csrfToken = $csrfToken ?? '';
$bulkPreviewToken = $bulkPreviewToken ?? null;
$rows = is_array($bulkRows ?? null) ? $bulkRows : [];
$results = is_array($bulkResults ?? null) ? $bulkResults : [];
$maxRows = (int) ($bulkMaxRows ?? 100);
$invalidCount = count(array_filter($rows, static fn ($row): bool => !empty($row['errors'])));
$canGenerate = $rows !== [] && $invalidCount === 0 && is_string($bulkPreviewToken ?? null);
$statusOptions = $role === 'admin'
    ? ['aktif', 'nonaktif', 'ditangguhkan']
    : ['aktif', 'nonaktif'];
$columns = AdminBulkAccountImport::columnLabels($role);
$fieldMaxLengths = [
    'nama' => 120,
    'nip' => 30,
    'username' => $role === 'admin' ? 60 : ($role === 'siswa' ? 20 : 30),
    'email' => 150,
    'password' => 255,
    'nisn' => 20,
    'nis' => 30,
    'no_hp' => 25,
    'nama_orang_tua' => 120,
    'no_hp_orang_tua' => 25,
    'alamat' => 5000,
];

ob_start();
?>
<style>
    .page-heading { display: none !important; }
    .bulk-card { background: #fff; border: 1px solid #e8edf2; border-radius: 12px; box-shadow: 0 .15rem .5rem rgba(58,59,69,.05); padding: 1.5rem; }
    .bulk-title { color: #0f1d3a; font-size: 1.4rem; font-weight: 800; margin: 0; }
    .bulk-subtitle { color: #64748b; font-size: .85rem; margin: .35rem 0 1.25rem; }
    .bulk-table th { background: #f8f9fc; white-space: nowrap; }
</style>

<div class="bulk-card">
    <div class="d-flex align-items-center justify-content-between flex-wrap mb-3">
        <div>
            <div class="small text-muted mb-1"><a href="?page=<?= $escape($listPage) ?>">Manajemen <?= $escape($roleLabel) ?></a> &gt; Pembuatan Massal</div>
            <h1 class="bulk-title">Pembuatan Akun Massal <?= $escape($roleLabel) ?></h1>
            <p class="bulk-subtitle mb-0">Isi tabel Excel, periksa hasil validasi, lalu generate akun.</p>
        </div>
        <a class="btn btn-outline-success mt-2" href="?page=bulk-users-template&amp;role=<?= $escape($role) ?>">
            <i class="fas fa-file-excel mr-1"></i> Unduh Template Excel (.xlsx)
        </a>
    </div>

    <?php if (is_string($bulkError ?? null) && $bulkError !== ''): ?>
        <div class="alert alert-danger"><?= $escape($bulkError) ?></div>
    <?php endif; ?>
    <?php if (is_string($bulkNotice ?? null) && $bulkNotice !== ''): ?>
        <div class="alert alert-info"><?= $escape($bulkNotice) ?></div>
    <?php endif; ?>

    <div class="alert alert-light border">
        <strong>Petunjuk</strong>
        <ol class="mb-0 mt-2 pl-3">
            <li>Lembar <strong><?= $escape($dataSheetName) ?></strong> memuat kolom akun login dan biodata lengkap <?= $escape($roleLabel) ?> dalam satu baris.</li>
            <li>Siswa dan guru memiliki lembar referensi kelas/jurusan. Jangan mengubah judul kolom pada template.</li>
            <li>Password awal minimal 8 karakter. Guru dan siswa wajib mengisi email pemulihan.</li>
            <li>Simpan sebagai .xlsx lalu unggah. Maksimal <?= $maxRows ?> akun per unggahan; password tidak ditampilkan dalam pratinjau.</li>
        </ol>
    </div>

    <form method="post" enctype="multipart/form-data" action="?page=bulk-users&amp;role=<?= $escape($role) ?>" class="mb-4">
        <input type="hidden" name="action" value="bulk-account-preview">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <div class="form-row align-items-end">
            <div class="form-group col-md-8 mb-2">
                <label for="account-file">File data akun (.xlsx)</label>
                <input class="form-control-file" id="account-file" name="account_file" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,.csv,text/csv" required>
            </div>
            <div class="form-group col-md-4 mb-2">
                <button class="btn btn-primary" type="submit"><i class="fas fa-search mr-1"></i> Periksa Data</button>
                <a class="btn btn-outline-secondary" href="?page=<?= $escape($listPage) ?>">Kembali</a>
            </div>
        </div>
    </form>

    <?php if ($rows !== []): ?>
        <hr>
        <h2 class="h5 font-weight-bold">Hasil Pengecekan</h2>
        <p class="small text-muted">
            <?= count($rows) ?> baris ditemukan.
            <?= $invalidCount === 0 ? 'Semua data lolos pengecekan format.' : $invalidCount . ' baris perlu diperbaiki sebelum akun dapat dibuat.' ?>
        </p>
        <p class="small text-muted">Klik kolom untuk mengedit data. Password yang ada tidak ditampilkan; isi kolom password hanya jika ingin menggantinya.</p>
        <form method="post" action="?page=bulk-users&amp;role=<?= $escape($role) ?>" class="mb-3">
            <input type="hidden" name="action" value="bulk-account-update">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <input type="hidden" name="preview_token" value="<?= $escape($bulkPreviewToken) ?>">
            <div class="table-responsive">
                <table class="table table-sm table-bordered bulk-table">
                        <thead><tr><th>Baris Excel</th><?php foreach ($columns as $label): ?><th><?= $escape($label) ?></th><?php endforeach; ?><th>Validasi</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $index => $row): ?>
                            <?php $data = is_array($row['data'] ?? null) ? $row['data'] : []; $errors = is_array($row['errors'] ?? null) ? $row['errors'] : []; ?>
                            <tr>
                                <td><?= (int) ($row['row_number'] ?? 0) ?></td>
                                    <?php foreach ($columns as $field => $label): ?>
                                        <?php
                                        $value = (string) ($data[$field] ?? '');
                                        $ariaLabel = $label . ' baris ' . (int) ($row['row_number'] ?? 0);
                                        ?>
                                        <td>
                                            <?php if (in_array($field, ['status', 'status_bimbingan'], true)): ?>
                                                <select class="form-control form-control-sm" name="rows[<?= (int) $index ?>][<?= $escape($field) ?>]" aria-label="<?= $escape($ariaLabel) ?>">
                                                    <option value=""><?= $field === 'status_bimbingan' ? 'Otomatis aktif' : 'Pilih status' ?></option>
                                                    <?php foreach ($statusOptions as $statusOption): ?>
                                                        <option value="<?= $escape($statusOption) ?>" <?= strtolower($value) === $statusOption ? 'selected' : '' ?>><?= $escape(ucfirst($statusOption)) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            <?php elseif ($field === 'jenis_kelamin'): ?>
                                                <select class="form-control form-control-sm" name="rows[<?= (int) $index ?>][<?= $escape($field) ?>]" aria-label="<?= $escape($ariaLabel) ?>">
                                                    <option value="">Pilih</option>
                                                    <option value="L" <?= strtoupper($value) === 'L' ? 'selected' : '' ?>>L</option>
                                                    <option value="P" <?= strtoupper($value) === 'P' ? 'selected' : '' ?>>P</option>
                                                </select>
                                            <?php else: ?>
                                                <input class="form-control form-control-sm" type="<?= $field === 'password' ? 'password' : 'text' ?>" name="rows[<?= (int) $index ?>][<?= $escape($field) ?>]" value="<?= $field === 'password' ? '' : $escape($value) ?>" <?= isset($fieldMaxLengths[$field]) ? 'maxlength="' . (int) $fieldMaxLengths[$field] . '"' : '' ?> <?= $field === 'password' ? 'placeholder="Kosong = tetap" autocomplete="new-password"' : '' ?> aria-label="<?= $escape($ariaLabel) ?>">
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                <td>
                                    <?php if ($errors === []): ?>
                                        <span class="text-success"><i class="fas fa-check-circle mr-1"></i>Siap</span>
                                    <?php else: ?>
                                        <ul class="text-danger mb-0 pl-3"><?php foreach ($errors as $error): ?><li><?= $escape($error) ?></li><?php endforeach; ?></ul>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button class="btn btn-primary" type="submit"><i class="fas fa-check mr-1"></i> Simpan Perubahan dan Periksa Ulang</button>
        </form>
        <?php if ($canGenerate): ?>
            <form method="post" action="?page=bulk-users&amp;role=<?= $escape($role) ?>" onsubmit="return confirm('Buat <?= count($rows) ?> akun <?= $escape($roleLabel) ?> sekarang?')">
                <input type="hidden" name="action" value="bulk-account-generate">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="preview_token" value="<?= $escape($bulkPreviewToken) ?>">
                <button class="btn btn-success" type="submit"><i class="fas fa-user-plus mr-1"></i> Generate <?= count($rows) ?> Akun</button>
            </form>
        <?php else: ?>
            <div class="alert alert-warning mb-0">Perbaiki data yang ditandai, lalu klik Simpan Perubahan dan Periksa Ulang.</div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($results !== []): ?>
        <hr>
        <h2 class="h5 font-weight-bold">Hasil Pembuatan Akun</h2>
        <p class="small text-muted"><?= (int) ($bulkCreatedCount ?? 0) ?> berhasil, <?= count($results) - (int) ($bulkCreatedCount ?? 0) ?> gagal.</p>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bulk-table">
                <thead><tr><th>Baris CSV</th><th>Username</th><th>Hasil</th><th>Keterangan</th></tr></thead>
                <tbody><?php foreach ($results as $result): ?>
                    <tr>
                        <td><?= (int) ($result['row_number'] ?? 0) ?></td>
                        <td><?= $escape($result['username'] ?? '') ?></td>
                        <td><?= !empty($result['success']) ? '<span class="text-success">Berhasil</span>' : '<span class="text-danger">Gagal</span>' ?></td>
                        <td><?= $escape($result['message'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table>
        </div>
        <?php if (is_string($bulkReturnPage ?? null)): ?>
            <a class="btn btn-primary" href="?page=<?= $escape($bulkReturnPage) ?>">Kembali ke Manajemen <?= $escape($roleLabel) ?></a>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/admin.php';
?>
