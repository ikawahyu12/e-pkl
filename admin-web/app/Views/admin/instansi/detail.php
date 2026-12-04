
<?php
/**
 * Admin > Data Instansi > Detail Instansi Mitra
 * Letak file: app/Views/admin/instansi/detail.php
 */
$providedInstance = $instansi ?? null;
$instance = is_array($providedInstance) ? $providedInstance : [];
$instanceQuotas = is_array($instance['kuota_periode'] ?? null) ? $instance['kuota_periode'] : [];
$providedPics = $pics ?? null;
$pics = is_array($providedPics)
    ? $providedPics
    : (is_array($instance['pic_instansi'] ?? null) ? $instance['pic_instansi'] : []);
$providedPlacements = $siswaList ?? null;
$placements = is_array($providedPlacements) ? $providedPlacements : [];
$adminPageError = $adminPageError ?? null;
$adminPageSuccess = $adminPageSuccess ?? null;
$csrfToken = $csrfToken ?? '';
$instansi = [
    'id' => $instance['id'] ?? 0,
    'nama_instansi' => $instance['nama'] ?? '',
    'jenis_instansi' => $instance['jenis'] ?? '',
    'alamat' => $instance['alamat'] ?? '',
    'telepon' => $instance['telepon'] ?? '',
    'email' => $instance['email'] ?? '',
    'penanggung_jawab' => $instance['nama_penanggung_jawab'] ?? '',
    'status' => $instance['status'] ?? '',
    'latitude' => $instance['latitude'] ?? null,
    'longitude' => $instance['longitude'] ?? null,
    'radius_geofence_meter' => $instance['radius_geofence_meter'] ?? null,
];
$urlDaftar = '?page=data-mitra';
$id_instansi = (int) ($instance['id'] ?? $_GET['id'] ?? 0);
$siswaList = [];
foreach ($placements as $placement) {
    if (!is_array($placement) || !is_array($placement['siswa'] ?? null)) {
        continue;
    }
    $student = $placement['siswa'];
    $siswaList[] = [
        'id_siswa' => $student['id'] ?? '',
        'nis' => $student['nis'] ?? $student['nisn'] ?? '',
        'nama_siswa' => $student['nama_lengkap'] ?? '',
        'kelas' => is_array($student['kelas'] ?? null) ? ($student['kelas']['nama'] ?? '') : '',
        'no_hp' => $student['no_hp'] ?? '',
        'status' => $student['status_siswa'] ?? '',
    ];
}
$terisi = count($siswaList);
$kuota = 0;
foreach ($instanceQuotas as $quotaRow) {
    if (is_array($quotaRow) && is_numeric($quotaRow['kuota_siswa'] ?? null)) {
        $kuota += (int) $quotaRow['kuota_siswa'];
    }
}
$isPenuh = $kuota > 0 && $terisi >= $kuota;

// ==========================================
// 5. FORMAT DATA
// ==========================================
$e = static fn($v): string => htmlspecialchars(
    (string) $v,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$val = static fn($v): string => trim((string) $v) === ''
    ? '-'
    : htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$pageTitle = 'Detail Instansi Mitra';
$activePage = 'instansi-mitra';

ob_start();
?>

<style>
    .page-heading {
        display: none !important;
    }

    /* CSS Tombol & Header */
    .dt-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: .75rem;
        flex-wrap: wrap;
        margin-bottom: 1rem;
    }

    .dt-crumb {
        font-size: .72rem;
        color: #64748b;
        margin-bottom: .45rem;
    }

    .dt-crumb a {
        color: #64748b;
        text-decoration: none;
    }

    .dt-crumb .sep {
        margin: 0 .3rem;
    }

    .dt-crumb .now {
        color: #1e293b;
    }

    .dt-title {
        font-size: 1.45rem;
        font-weight: 800;
        color: #0f1d3a;
        margin: 0;
    }

    .dt-sub {
        font-size: .8rem;
        color: #64748b;
        margin: .25rem 0 0;
    }

    .dt-actions {
        display: flex;
        gap: .5rem;
        flex-wrap: wrap;
    }

    .dt-btn {
        display: inline-flex;
        align-items: center;
        height: 36px;
        padding: 0 1rem;
        border-radius: 9px;
        font-size: .78rem;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        border: 1px solid transparent;
        background: none;
    }

    .dt-btn-back {
        background: #fff;
        border-color: #e2e8f0;
        color: #334155;
        font-weight: 500;
    }

    .dt-btn-back:hover {
        background: #f8fafc;
        color: #334155;
        text-decoration: none;
    }

    .dt-btn-edit {
        background: #1e56a0;
        color: #fff;
    }

    .dt-btn-edit:hover {
        background: #184685;
        color: #fff;
        text-decoration: none;
    }

    /* CSS Card */
    .dt-card {
        background: #fff;
        border: 1px solid #eef2f7;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(16,24,40,.06);
        padding: 1.4rem 1.6rem;
        height: 100%;
        margin-bottom: 1.5rem;
    }

    .dt-profile {
        display: flex;
        align-items: center;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .dt-avatar {
        width: 60px;
        height: 60px;
        border-radius: 10px;
        background: #e6effc;
        color: #1d56c9;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
        flex-shrink: 0;
    }

    .dt-name {
        font-size: 1.2rem;
        font-weight: 800;
        color: #0f1d3a;
        margin: 0;
    }

    .dt-meta {
        font-size: .8rem;
        color: #64748b;
        margin-top: .15rem;
    }

    .dt-pill {
        margin-left: auto;
        background: #dcfce7;
        color: #15803d;
        border: 1px solid #bbf7d0;
        border-radius: 999px;
        font-size: .68rem;
        font-weight: 700;
        padding: .25rem .9rem;
    }

    .dt-pill.nonaktif {
        background: #fee2e2;
        color: #dc2626;
        border-color: #fecaca;
    }

    /* Badge Kuota */
    .dt-badge-kuota {
        margin-left: auto;
        background: #dbe8fb;
        color: #2a5aa0;
        border-radius: 8px;
        padding: .4rem .8rem;
        font-size: .75rem;
        font-weight: 700;
    }

    .dt-badge-kuota.penuh {
        background: #fee2e2;
        color: #dc2626;
    }

    .dt-sec {
        font-size: .68rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #94a3b8;
        margin: 0 0 .5rem;
    }

    .dt-row {
        display: flex;
        gap: 1rem;
        padding: .65rem 0;
        border-bottom: 1px solid #f1f5f9;
        font-size: .8rem;
    }

    .dt-row:last-child {
        border-bottom: 0;
    }

    .dt-row .k {
        width: 170px;
        flex-shrink: 0;
        color: #64748b;
    }

    .dt-row .v {
        color: #1e293b;
        font-weight: 600;
        word-break: break-word;
    }

    /* CSS Tabel Siswa */
    .dt-table {
        width: 100%;
        border-collapse: collapse;
        font-size: .8rem;
    }

    .dt-table th {
        text-align: left;
        padding: .75rem;
        background: #f8fafc;
        color: #475569;
        font-weight: 600;
        border-bottom: 1px solid #e2e8f0;
    }

    .dt-table td {
        padding: .75rem;
        border-bottom: 1px solid #f1f5f9;
        color: #1e293b;
    }

    .dt-table tr:last-child td {
        border-bottom: none;
    }

    .dt-badge {
        padding: .2rem .6rem;
        border-radius: 99px;
        font-size: .65rem;
        font-weight: 600;
    }

    .dt-badge-aktif {
        background: #dcfce7;
        color: #15803d;
    }

    .dt-badge-selesai {
        background: #dbeafe;
        color: #1d4ed8;
    }

    /* Responsif */
    @media (max-width: 576px) {
        .dt-row {
            flex-direction: column;
            gap: .25rem;
        }

        .dt-row .k {
            width: 100%;
        }

        .dt-card {
            padding: 1rem;
        }
    }
</style>

<div class="dt">
    <?php if (is_string($adminPageError ?? null)): ?>
        <div class="alert alert-danger"><?= $e($adminPageError) ?></div>
    <?php endif; ?>
    <?php if (is_string($adminPageSuccess ?? null)): ?>
        <div class="alert alert-success"><?= $e($adminPageSuccess) ?></div>
    <?php endif; ?>

    <!-- HEADER -->
    <div class="dt-top">
        <div>
            <div class="dt-crumb">
                <a href="<?= $e($urlDaftar) ?>">Data Instansi</a>
                <span class="sep">/</span>
                Detail
                <span class="sep">/</span>
                <span class="now"><?= $e($instansi['nama_instansi']) ?></span>
            </div>

            <h1 class="dt-title">Detail Instansi Mitra</h1>
            <p class="dt-sub">
                Informasi profil instansi dan daftar siswa yang sedang PKL
            </p>
        </div>

        <div class="dt-actions">
            <a href="<?= $e($urlDaftar) ?>" class="dt-btn dt-btn-back">
                <i class="fas fa-arrow-left mr-2"></i>Kembali
            </a>

            <a href="?page=edit-mitra&id=<?= $id_instansi ?>" class="dt-btn dt-btn-edit">
                <i class="fas fa-pen mr-2"></i>Edit Instansi
            </a>

            <form method="post" action="?page=detail-mitra" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="action" value="master-instance-status">
                <input type="hidden" name="instansi_id" value="<?= $id_instansi ?>">
                <input type="hidden" name="status" value="<?= ($instansi['status'] ?? '') === 'aktif' ? 'nonaktif' : 'aktif' ?>">
                <button class="dt-btn dt-btn-back" type="submit">
                    <?= ($instansi['status'] ?? '') === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                </button>
            </form>
        </div>
    </div>

    <!-- KARTU PROFIL INSTANSI -->
    <div class="dt-card" style="height:auto;">
        <div class="dt-profile">

            <div class="dt-avatar">
                <i class="fas fa-building"></i>
            </div>

            <div>
                <h2 class="dt-name">
                    <?= $e($instansi['nama_instansi']) ?>
                </h2>

                <div class="dt-meta">
                    Jenis: <?= $val($instansi['jenis_instansi']) ?>
                </div>
            </div>

            <!-- KUOTA DINAMIS -->
            <div class="dt-badge-kuota <?= $isPenuh ? 'penuh' : '' ?>">
                <i class="fas fa-users mr-1"></i>
                <?= $terisi ?> / <?= $kuota ?> Siswa
            </div>

        </div>

        <div class="row">
            <div class="col-lg-6 mb-4">
                <div class="dt-card" style="height:auto;">
                    <h2 class="dt-sec">PIC Instansi</h2>
                    <form method="post" action="?page=detail-mitra" class="mb-3">
                        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="action" value="master-pic-create">
                        <input type="hidden" name="instansi_id" value="<?= $id_instansi ?>">
                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label for="pic-nama">Nama PIC</label>
                                <input class="form-control" id="pic-nama" name="nama" maxlength="120" required>
                            </div>
                            <div class="form-group col-md-6">
                                <label for="pic-jabatan">Jabatan</label>
                                <input class="form-control" id="pic-jabatan" name="jabatan" maxlength="100">
                            </div>
                            <div class="form-group col-md-6">
                                <label for="pic-no-hp">Nomor WhatsApp</label>
                                <input class="form-control" id="pic-no-hp" name="no_hp" maxlength="25">
                            </div>
                            <div class="form-group col-md-6">
                                <label for="pic-email">Email</label>
                                <input class="form-control" id="pic-email" name="email" type="email" maxlength="150">
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm" type="submit">Tambah PIC</button>
                    </form>

                    <?php if ($pics === []): ?>
                        <p class="text-muted mb-0">Belum ada PIC terdaftar.</p>
                    <?php else: ?>
                        <?php foreach ($pics as $pic): ?>
                            <?php if (!is_array($pic)) { continue; } ?>
                            <?php $picActive = (bool) ($pic['aktif'] ?? false); ?>
                            <div class="d-flex justify-content-between align-items-center border-top py-2">
                                <div>
                                    <strong><?= $val($pic['nama'] ?? '') ?></strong>
                                    <div class="small text-muted">
                                        <?= $val($pic['jabatan'] ?? '') ?>
                                        <?php if (($pic['no_hp'] ?? '') !== ''): ?> · <?= $val($pic['no_hp']) ?><?php endif; ?>
                                        <?php if (($pic['email'] ?? '') !== ''): ?> · <?= $val($pic['email']) ?><?php endif; ?>
                                    </div>
                                </div>
                                <form method="post" action="?page=detail-mitra" class="ml-2">
                                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                    <input type="hidden" name="action" value="master-pic-status">
                                    <input type="hidden" name="instansi_id" value="<?= $id_instansi ?>">
                                    <input type="hidden" name="pic_id" value="<?= (int) ($pic['id'] ?? 0) ?>">
                                    <input type="hidden" name="aktif" value="<?= $picActive ? '0' : '1' ?>">
                                    <button class="btn btn-sm <?= $picActive ? 'btn-outline-secondary' : 'btn-outline-success' ?>" type="submit">
                                        <?= $picActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-6 mb-4">
                <div class="dt-card" style="height:auto;">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="dt-sec mb-0">Kuota Periode PKL</h2>
                        <a class="btn btn-sm btn-outline-primary" href="?page=kuota-instansi&amp;instansi_id=<?= $id_instansi ?>">Kelola Kuota</a>
                    </div>
                    <?php if ($instanceQuotas === []): ?>
                        <p class="text-muted mb-0">Belum ada kuota periode yang diatur.</p>
                    <?php else: ?>
                        <?php foreach ($instanceQuotas as $quotaRow): ?>
                            <?php if (!is_array($quotaRow)) { continue; } ?>
                            <?php
                            $period = is_array($quotaRow['periode'] ?? null) ? $quotaRow['periode'] : [];
                            $quotaValue = $quotaRow['kuota_siswa'] ?? null;
                            ?>
                            <div class="dt-row">
                                <div class="k"><?= $val($period['nama'] ?? 'Periode PKL') ?></div>
                                <div class="v"><?= $quotaValue === null ? 'Tanpa batas' : $val($quotaValue) . ' siswa' ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row">

        <!-- INFORMASI INSTANSI -->
        <div class="col-lg-5 mb-4">

            <div class="dt-card" style="height:auto;">

                <div class="dt-sec">
                    Informasi Perusahaan
                </div>

                <div class="dt-row">
                    <div class="k">Nama Instansi</div>
                    <div class="v"><?= $val($instansi['nama_instansi']) ?></div>
                </div>

                <div class="dt-row">
                    <div class="k">Jenis Instansi</div>
                    <div class="v"><?= ucfirst($val($instansi['jenis_instansi'])) ?></div>
                </div>

                <div class="dt-row">
                    <div class="k">Status Instansi</div>
                    <div class="v"><?= $val($instansi['status']) ?></div>
                </div>

                <div class="dt-row">
                    <div class="k">Penanggung Jawab</div>
                    <div class="v"><?= $val($instansi['penanggung_jawab']) ?></div>
                </div>

                <div class="dt-row">
                    <div class="k">No. Telepon / WA</div>
                    <div class="v"><?= $val($instansi['telepon']) ?></div>
                </div>

                <div class="dt-row">
                    <div class="k">Email</div>
                    <div class="v"><?= $val($instansi['email']) ?></div>
                </div>

                <div class="dt-row">
                    <div class="k">Alamat Lengkap</div>
                    <div class="v"><?= $val($instansi['alamat']) ?></div>
                </div>

                <!-- INFORMASI KOORDINAT -->
                <div class="dt-row">
                    <div class="k">
                        <i class="fas fa-map-marker-alt mr-1"></i>Latitude
                    </div>
                    <div class="v">
                        <?= $val($instansi['latitude']) ?>
                    </div>
                </div>

                <div class="dt-row">
                    <div class="k">
                        <i class="fas fa-map-marker-alt mr-1"></i>Longitude
                    </div>
                    <div class="v">
                        <?= $val($instansi['longitude']) ?>
                    </div>
                </div>

                <div class="dt-row">
                    <div class="k">
                        <i class="fas fa-location-crosshairs mr-1"></i>Radius Geofence
                    </div>
                    <div class="v">
                        <?= $instansi['radius_geofence_meter'] !== null
                            ? number_format((float) $instansi['radius_geofence_meter'], 0, ',', '.') . ' Meter'
                            : '-' ?>
                    </div>
                </div>

            </div>
        </div>

        <!-- DAFTAR SISWA PKL -->
        <div class="col-lg-7 mb-4">

            <div class="dt-card" style="height:auto;">

                <div class="dt-sec mb-3" style="font-size:.75rem;">
                    Daftar Siswa PKL di Instansi Ini
                </div>

                <div class="table-responsive">

                    <table class="dt-table">

                        <thead>
                            <tr>
                                <th width="5%">No</th>
                                <th>NIS</th>
                                <th>Nama Siswa</th>
                                <th>Kelas</th>
                                <th>No. HP</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($siswaList)): ?>

                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">
                                        <i class="fas fa-info-circle mb-2"
                                           style="font-size:1.5rem; color:#cbd5e1;"></i>
                                        <br>
                                        Belum ada siswa yang ditempatkan di instansi ini.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($siswaList as $i => $s): ?>

                                    <tr>
                                        <td><?= $i + 1 ?></td>

                                        <td><?= $val($s['nis']) ?></td>

                                        <td style="font-weight:600;">
                                            <?= $val($s['nama_siswa']) ?>
                                        </td>

                                        <td><?= $val($s['kelas']) ?></td>

                                        <td><?= $val($s['no_hp']) ?></td>

                                        <td>
                                            <span class="dt-badge <?= $s['status'] === 'Selesai'
                                                ? 'dt-badge-selesai'
                                                : 'dt-badge-aktif' ?>">
                                                <?= $val($s['status']) ?>
                                            </span>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/admin.php';
