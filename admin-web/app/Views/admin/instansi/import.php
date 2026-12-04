<?php
require_once dirname(__DIR__, 3) . '/Support/Csrf.php';
require_once dirname(__DIR__, 3) . '/Support/AdminInstansiImport.php';

$pageTitle = 'Import Data Instansi Mitra';
$activePage = 'instansi-mitra';
$hidePageHeading = true;
$csrfToken = AdminCsrf::token();
$instansiImportResults = $instansiImportResults ?? null;
$instansiImportError = $instansiImportError ?? null;
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$results = is_array($instansiImportResults ?? null) ? $instansiImportResults : [];
$resultRows = is_array($results['rows'] ?? null) ? $results['rows'] : [];

ob_start();
?>
<style>
    .page-heading { display: none !important; }
    .bulk-card { background: #fff; border: 1px solid #e8edf2; border-radius: 12px; box-shadow: 0 .15rem .5rem rgba(58,59,69,.05); padding: 1.5rem; }
    .bulk-title { color: #0f1d3a; font-size: 1.4rem; font-weight: 800; margin: 0; }
    .bulk-subtitle { color: #64748b; font-size: .85rem; margin: .35rem 0 1.25rem; }
    .bulk-upload { border: 2px dashed #cbd5e1; border-radius: 12px; background: #f8fafc; padding: 1.1rem; }
    .bulk-table th { background: #f8f9fc; white-space: nowrap; }
</style>

<div class="bulk-card">
    <div class="d-flex align-items-center justify-content-between flex-wrap mb-3">
        <div>
            <div class="small text-muted mb-1"><a href="?page=data-mitra">Data Instansi Mitra</a> &gt; Import Data</div>
            <h1 class="bulk-title">Import Data Instansi Mitra</h1>
            <p class="bulk-subtitle mb-0">Unggah data instansi dan kuota menggunakan template Excel.</p>
        </div>
        <a class="btn btn-outline-success mt-2" href="?page=instansi-import-template">
            <i class="fas fa-file-excel mr-1"></i> Unduh Template Excel (.xlsx)
        </a>
    </div>

    <?php if (is_string($instansiImportError ?? null) && $instansiImportError !== ''): ?>
        <div class="alert alert-danger"><?= $escape($instansiImportError) ?></div>
    <?php endif; ?>

    <div class="alert alert-light border">
        <strong>Petunjuk</strong>
        <ol class="mb-0 mt-2 pl-3">
            <li>Isi kolom pada lembar Data Instansi sesuai form Tambah Instansi. Jangan mengubah judul kolom.</li>
            <li>Gunakan ID Periode dari lembar Referensi Periode.</li>
            <li>Nama, jenis, penanggung jawab, kontak, alamat, koordinat, radius, periode, dan kuota wajib diisi.</li>
            <li>Format jenis: internal atau eksternal. Maksimal <?= AdminInstansiImport::MAX_ROWS ?> baris per unggahan.</li>
            <li>Unggah file .xlsx dengan ukuran maksimal 2 MB.</li>
        </ol>
    </div>

    <form method="post" enctype="multipart/form-data" action="?page=instansi-import" class="mb-4">
        <input type="hidden" name="action" value="master-instance-import">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <div class="form-row align-items-end">
            <div class="form-group col-md-8 mb-2">
                <div class="bulk-upload">
                    <label for="instansi-file">File data instansi (.xlsx)</label>
                    <input class="form-control-file" id="instansi-file" name="instansi_file" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                </div>
            </div>
            <div class="form-group col-md-4 mb-2">
                <button class="btn btn-primary" type="submit"><i class="fas fa-file-import mr-1"></i> Import Data</button>
                <a class="btn btn-outline-secondary" href="?page=data-mitra">Kembali</a>
            </div>
        </div>
    </form>

    <?php if ($results !== []): ?>
        <hr>
        <h2 class="h5 font-weight-bold">Ringkasan Hasil Import</h2>
        <div class="row mb-3">
            <div class="col-md-4"><strong>Total baris:</strong> <?= (int) ($results['total'] ?? count($resultRows)) ?></div>
            <div class="col-md-4 text-success"><strong>Berhasil:</strong> <?= (int) ($results['success'] ?? 0) ?></div>
            <div class="col-md-4 text-danger"><strong>Gagal:</strong> <?= (int) ($results['failed'] ?? 0) ?></div>
        </div>
        <?php if ($resultRows !== []): ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered bulk-table">
                    <thead><tr><th>Baris Excel</th><th>Nama Instansi</th><th>Hasil</th><th>Keterangan</th></tr></thead>
                    <tbody>
                    <?php foreach ($resultRows as $resultRow): ?>
                        <tr>
                            <td><?= (int) ($resultRow['row_number'] ?? 0) ?></td>
                            <td><?= $escape($resultRow['nama'] ?? '-') ?></td>
                            <td><?= !empty($resultRow['success']) ? '<span class="text-success">Berhasil</span>' : '<span class="text-danger">Gagal</span>' ?></td>
                            <td><?= $escape($resultRow['message'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/admin.php';
?>
