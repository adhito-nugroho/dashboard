<?php
// Start session for flash messages
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Get flash message
$flashMessage = $_SESSION['flash_message'] ?? null;
$flashType = $_SESSION['flash_type'] ?? 'info';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

// Resolve filter values (passed from controller, fallback safely)
$filterBulan        = $filterBulan ?? null;
$filterTahun        = $filterTahun ?? (int) date('Y');
$filterKegiatan     = $filterKegiatan ?? null;
$filterSubKegiatan  = $filterSubKegiatan ?? null;
$filterSeksi        = $filterSeksi ?? null;
$filterKegiatanList    = $filterKegiatanList ?? [];
$filterSubKegiatanList = $filterSubKegiatanList ?? [];
$filterSeksiList       = $filterSeksiList ?? [];
$filterStatus          = $filterStatus ?? null;
$filterMetode          = $filterMetode ?? null;
$filterDari            = $filterDari ?? null;
$filterSampai          = $filterSampai ?? null;
$filterInputDari       = $filterInputDari ?? null;
$filterInputSampai     = $filterInputSampai ?? null;
$filterQ               = $filterQ ?? null;
$statusCounts          = $statusCounts ?? [];
$filteredCount         = $filteredCount ?? (int) ($pagination['total'] ?? 0);
$filteredTotalNilai    = $filteredTotalNilai ?? null;
$isPeriodeAktif        = $filterDari !== null || $filterSampai !== null;
$isInputPeriodeAktif   = $filterInputDari !== null || $filterInputSampai !== null;

$statusLabels = [
    'diajukan'     => ['Menunggu Verifikasi', 'warning'],
    'diverifikasi' => ['Terverifikasi', 'success'],
    'ditolak'      => ['Ditolak', 'danger'],
];

$namaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
    4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September',
    10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

// Build active filter labels
$activeFilterLabels = [];
$fmtTgl = function ($ymd) {
    $ts = strtotime($ymd);
    return $ts ? date('d/m/Y', $ts) : $ymd;
};
if ($isPeriodeAktif) {
    if ($filterDari !== null && $filterSampai !== null) {
        $activeFilterLabels[] = $filterDari === $filterSampai
            ? 'Tanggal: ' . $fmtTgl($filterDari)
            : 'Periode: ' . $fmtTgl($filterDari) . ' – ' . $fmtTgl($filterSampai);
    } elseif ($filterDari !== null) {
        $activeFilterLabels[] = 'Dari: ' . $fmtTgl($filterDari);
    } else {
        $activeFilterLabels[] = 'Sampai: ' . $fmtTgl($filterSampai);
    }
} elseif ($filterBulan !== null) {
    $activeFilterLabels[] = $namaBulan[$filterBulan] . ' ' . $filterTahun;
}
if ($filterSubKegiatan !== null) {
    foreach ($filterSubKegiatanList as $sk) {
        if ($sk['id'] == $filterSubKegiatan) { $activeFilterLabels[] = $sk['kode_sub_kegiatan'] . ' ' . $sk['nama_sub_kegiatan']; break; }
    }
} elseif ($filterKegiatan !== null) {
    foreach ($filterKegiatanList as $kg) {
        if ($kg['id'] == $filterKegiatan) { $activeFilterLabels[] = $kg['kode_kegiatan'] . ' ' . $kg['nama_kegiatan']; break; }
    }
}
if ($filterSeksi !== null) {
    foreach ($filterSeksiList as $sx) {
        if ($sx['id'] == $filterSeksi) { $activeFilterLabels[] = 'Seksi: ' . $sx['nama_seksi']; break; }
    }
}
if ($filterStatus !== null && isset($statusLabels[$filterStatus])) {
    $activeFilterLabels[] = 'Status: ' . $statusLabels[$filterStatus][0];
}
if ($filterMetode !== null) {
    $metodeLabels = [
        'GU' => 'GU — Ganti Uang',
        'TU' => 'TU — Tambah Uang',
        'LS' => 'LS — Langsung',
    ];
    if (isset($metodeLabels[$filterMetode])) {
        $activeFilterLabels[] = 'Metode: ' . $metodeLabels[$filterMetode];
    }
}
if ($filterQ !== null && $filterQ !== '') {
    $activeFilterLabels[] = 'Cari: "' . $filterQ . '"';
}
if ($isInputPeriodeAktif) {
    if ($filterInputDari !== null && $filterInputSampai !== null) {
        $activeFilterLabels[] = $filterInputDari === $filterInputSampai
            ? 'Diinput: ' . $fmtTgl($filterInputDari)
            : 'Diinput: ' . $fmtTgl($filterInputDari) . ' – ' . $fmtTgl($filterInputSampai);
    } elseif ($filterInputDari !== null) {
        $activeFilterLabels[] = 'Diinput dari: ' . $fmtTgl($filterInputDari);
    } else {
        $activeFilterLabels[] = 'Diinput sampai: ' . $fmtTgl($filterInputSampai);
    }
}
$isFiltered = !empty($activeFilterLabels);
?>

<!-- Alpine.js CDN -->
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

<style>
/* Styling Design System Data Transaksi */
.badge-seksi {
    background-color: #f1f5f9;
    color: #334155;
    border: 1px solid #cbd5e1;
    font-weight: 700;
    font-size: 0.72rem;
    letter-spacing: 0.04em;
    border-radius: 4px;
    padding: 2px 7px;
    display: inline-block;
    line-height: 1.3;
}
.code-rekening {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
    background-color: #f8fafc;
    color: #0f172a;
    border: 1px solid #e2e8f0;
    font-size: 0.76rem;
    font-weight: 600;
    padding: 2px 7px;
    border-radius: 5px;
    display: inline-block;
    letter-spacing: 0.02em;
    line-height: 1.3;
}
.badge-status {
    font-size: 0.74rem;
    font-weight: 600;
    padding: 4px 9px;
    border-radius: 9999px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    line-height: 1.2;
    white-space: nowrap;
}
.badge-status-diajukan {
    background-color: #fffbeb;
    color: #b45309;
    border: 1px solid #fde68a;
}
.badge-status-diverifikasi {
    background-color: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}
.badge-status-ditolak {
    background-color: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}
.table-trx thead th {
    background-color: #f8fafc;
    color: #475569;
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 0.85rem 0.75rem;
    border-bottom: 2px solid #e2e8f0;
    border-top: none;
    white-space: nowrap;
}
.table-trx tbody td {
    padding: 0.85rem 0.75rem;
    font-size: 0.86rem;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.table-trx tbody tr {
    transition: background-color 0.15s ease;
}
.table-trx tbody tr:hover td {
    background-color: #f8fafc !important;
}
.uraian-clamp {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    text-overflow: ellipsis;
    line-height: 1.45;
    max-width: 320px;
    color: #1e293b;
}
.btn-action {
    width: 32px;
    height: 32px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    font-size: 0.85rem;
    line-height: 1;
    transition: all 0.15s ease;
    text-decoration: none;
    cursor: pointer;
}
.btn-action:hover {
    transform: translateY(-1px);
}
.btn-action-detail {
    background-color: #f8fafc;
    color: #475569;
    border: 1px solid #cbd5e1;
}
.btn-action-detail:hover {
    background-color: #e2e8f0;
    color: #0f172a;
}
.btn-action-verif {
    background-color: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}
.btn-action-verif:hover {
    background-color: #059669;
    color: #ffffff;
    border-color: #059669;
}
.btn-action-reject {
    background-color: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}
.btn-action-reject:hover {
    background-color: #dc2626;
    color: #ffffff;
    border-color: #dc2626;
}
.btn-action-edit {
    background-color: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
}
.btn-action-edit:hover {
    background-color: #2563eb;
    color: #ffffff;
    border-color: #2563eb;
}
.btn-action-delete {
    background-color: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}
.btn-action-delete:hover {
    background-color: #dc2626;
    color: #ffffff;
    border-color: #dc2626;
}
.btn-action-print {
    background-color: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}
.btn-action-print:hover {
    background-color: #059669;
    color: #ffffff;
    border-color: #059669;
}
.btn-action-undo {
    background-color: #fffbeb;
    color: #b45309;
    border: 1px solid #fde68a;
}
.btn-action-undo:hover {
    background-color: #d97706;
    color: #ffffff;
    border-color: #d97706;
}
.trx-checkbox {
    width: 1.2rem !important;
    height: 1.2rem !important;
    border: 2px solid #94a3b8 !important;
    border-radius: 4px !important;
    cursor: pointer !important;
    vertical-align: middle !important;
    transition: all 0.15s ease-in-out !important;
}
.trx-checkbox:hover {
    border-color: #4338ca !important;
    box-shadow: 0 0 0 3px rgba(67, 56, 202, 0.15) !important;
}
.trx-checkbox:checked {
    background-color: #4338ca !important;
    border-color: #4338ca !important;
}
.trx-checkbox:indeterminate {
    background-color: #4338ca !important;
    border-color: #4338ca !important;
}
.filter-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
}
.ux-status-pill .ux-filter-count { background: #f1f5f9; color: #334155; }
.ux-status-pill.active .ux-filter-count { background: rgba(255,255,255,.25); color: #fff; }
.ux-status-pills .ux-status-pill { border-color: #e2e8f0; }
.ux-status-pills .ux-status-pill.active { background: #1b4332; border-color: #1b4332; }
.ux-expand-btn { color: #166534; }
.pagination .page-item.active .page-link {
    background-color: #1b4332;
    border-color: #1b4332;
    color: #fff;
}
.pagination .page-link { color: #1b4332; }
.pagination .page-link:hover { color: #14532d; }

/* Ringkasan agregat hasil filter */
.trx-summary { display: flex; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
.trx-summary-card {
    flex: 1 1 220px;
    display: flex;
    align-items: center;
    gap: .75rem;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-left: 4px solid #1b4332;
    border-radius: 12px;
    padding: .7rem .95rem;
    box-shadow: 0 .125rem .25rem rgba(15, 23, 42, .04);
}
.trx-summary-card.accent { border-left-color: #10b981; }
.trx-summary-icon {
    width: 38px; height: 38px;
    display: flex; align-items: center; justify-content: center;
    border-radius: 10px;
    background: #eaf5ec; color: #1b4332;
    font-size: 1.05rem; flex-shrink: 0;
}
.trx-summary-icon.green { background: #e7f7ee; color: #0f7a4d; }
.trx-summary-label {
    display: block;
    font-size: .72rem;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #64748b;
    font-weight: 700;
}
.trx-summary-value {
    display: block;
    font-size: 1.05rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.25;
}
.trx-summary-value .unit { font-size: .75rem; font-weight: 600; color: #94a3b8; }

/* Selector jumlah data per halaman: beri ruang panah bawaan Bootstrap
   (padding .form-select global memangkasnya sehingga panah menimpa angka). */
.per-page-select {
    width: auto;
    padding: 0.25rem 1.75rem 0.25rem 0.5rem;
    background-position: right 0.5rem center;
    background-size: 12px 9px;
    font-size: 0.8rem;
    font-weight: 600;
}
</style>

<div class="transaksi-page-container">
    <!-- Flash Message -->
    <?php if ($flashMessage): ?>
        <div class="alert alert-<?= $flashType === 'error' ? 'danger' : ($flashType === 'success' ? 'success' : 'info') ?> alert-dismissible fade show shadow-sm mb-4" role="alert" data-auto-dismiss>
            <div class="d-flex align-items-center">
                <i class="bi bi-<?= $flashType === 'error' ? 'exclamation-circle-fill' : ($flashType === 'success' ? 'check-circle-fill' : 'info-circle-fill') ?> me-2 fs-5"></i>
                <div><?= htmlspecialchars($flashMessage) ?></div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Notifikasi: Kota Tujuan belum diisi pada Surat Tugas terkait -->
    <?php
        $kotaTujuanKosongMap = $kotaTujuanKosongMap ?? [];
        $jumlahKotaKosong = count(array_filter($kotaTujuanKosongMap));
    ?>
    <?php if ($jumlahKotaKosong > 0): ?>
        <div class="alert alert-warning d-flex align-items-start gap-2 shadow-sm mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill fs-5"></i>
            <div class="small">
                <strong><?= $jumlahKotaKosong ?> transaksi Perjalanan Dinas pada halaman ini belum tertaut ke Kota Tujuan.</strong>
                <div>Tombol SPD PDF dinonaktifkan sementara. Lengkapi field <em>Kota Tujuan</em> pada Surat Tugas di aplikasi Surat Tugas terlebih dahulu.</div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="trx-title-chip" style="background:#eaf5ec;color:#1b4332;">
                    <i class="bi bi-receipt-cutoff"></i>
                </span>
                <h1 class="trx-page-title">Data Transaksi</h1>
            </div>
            <p class="trx-page-sub ms-1">
                Monitoring riwayat realisasi anggaran, verifikasi pengajuan transaksi seksi, dan pembukuan BKU
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1 px-3 fw-medium" id="btn-unduh-bku" title="Unduh BKU gabungan seluruh kantor sesuai filter yang aktif">
                <i class="bi bi-file-earmark-excel"></i>
                <span>Unduh BKU</span>
            </button>
            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1 px-3 fw-medium" id="btn-unduh-sipd" title="Unduh data BKU format SIPD (hanya transaksi terverifikasi)">
                <i class="bi bi-file-earmark-excel"></i>
                <span>Unduh SIPD</span>
            </button>
            <a href="<?= base_url('transaksi/create') ?>" class="btn btn-cta px-3 py-2 shadow-sm" title="Input transaksi baru">
                <i class="bi bi-plus-lg"></i>
                <span>Input Transaksi (Batch)</span>
            </a>
        </div>
    </div>

    <!-- Tab Filter Status (akses tercepat, tepat di bawah judul) -->
    <?php
        $statusPillDefs = ['' => 'Semua', 'diajukan' => 'Menunggu Verifikasi', 'diverifikasi' => 'Diverifikasi', 'ditolak' => 'Ditolak'];
        $statusPillCounts = [
            ''             => (int) ($statusCounts['all']['count'] ?? 0),
            'diajukan'     => (int) ($statusCounts['diajukan']['count'] ?? 0),
            'diverifikasi' => (int) ($statusCounts['diverifikasi']['count'] ?? 0),
            'ditolak'      => (int) ($statusCounts['ditolak']['count'] ?? 0),
        ];
        $statusPillBase = [
            'bulan'           => $filterBulan,
            'tahun'           => $filterTahun,
            'kegiatan_id'     => $filterKegiatan,
            'sub_kegiatan_id' => $filterSubKegiatan,
            'seksi_id'        => $filterSeksi,
            'metode'          => $filterMetode,
            'dari'            => $filterDari,
            'sampai'          => $filterSampai,
            'input_dari'      => $filterInputDari,
            'input_sampai'    => $filterInputSampai,
            'q'               => $filterQ,
            'per_page'        => $pagination['perPage'] ?? 10,
        ];
    ?>
    <div class="ux-status-pills mb-3" role="tablist" aria-label="Filter status transaksi">
        <?php foreach ($statusPillDefs as $stVal => $stLabel): ?>
            <?php
                $pillQs = array_filter(array_merge($statusPillBase, ['status' => $stVal === '' ? null : $stVal]), fn($v) => $v !== null && $v !== '');
                $pillHref = base_url('transaksi') . ($pillQs ? '?' . http_build_query($pillQs) : '');
                $pillActive = ($filterStatus ?? '') === $stVal;
            ?>
            <a href="<?= $pillHref ?>" role="tab" aria-selected="<?= $pillActive ? 'true' : 'false' ?>"
               data-status="<?= htmlspecialchars($stVal) ?>"
               class="ux-status-pill <?= $pillActive ? 'active' : '' ?>">
                <?= htmlspecialchars($stLabel) ?>
                <span class="ux-filter-count" title="Jumlah transaksi tahun <?= $filterTahun ?>"><?= $statusPillCounts[$stVal] ?? 0 ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Filter Card (Structured 2-row layout) -->
    <div class="card filter-card border-0 shadow-sm mb-4">
        <div class="card-header trx-filter-head d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-2">
                <span style="color:#1b4332;"><i class="bi bi-funnel-fill"></i></span>
                <span class="trx-filter-title">Filter Data Transaksi</span>
                <?php if ($isFiltered): ?>
                    <span class="trx-filter-count">
                        <i class="bi bi-funnel me-1"></i><?= count($activeFilterLabels) ?> Filter Aktif
                    </span>
                <?php endif; ?>
            </div>
            <?php
                $advancedCount = ($filterDari !== null ? 1 : 0) + ($filterSampai !== null ? 1 : 0) + ($filterInputDari !== null ? 1 : 0) + ($filterInputSampai !== null ? 1 : 0);
                $advancedOpen = $advancedCount > 0;
            ?>
            <button type="button" class="btn btn-sm btn-outline-secondary ux-filter-toggle"
                    data-bs-toggle="collapse" data-bs-target="#filterLanjutan"
                    aria-expanded="<?= $advancedOpen ? 'true' : 'false' ?>" aria-controls="filterLanjutan"
                    title="Tampilkan/sembunyikan filter tanggal">
                <i class="bi bi-chevron-down me-1"></i>Filter Lanjutan
                <?php if ($advancedCount > 0): ?>
                    <span class="ux-filter-count ms-1"><?= $advancedCount ?></span>
                <?php endif; ?>
            </button>
        </div>
        <div class="card-body p-3" id="filterBody">
            <form method="GET" action="<?= base_url('transaksi') ?>" id="filterForm">
                <input type="hidden" name="per_page" value="<?= (int) ($pagination['perPage'] ?? 10) ?>">
                <!-- Baris 1: Kontrol Filter Sejajar -->
                <div class="row g-2 g-lg-3 align-items-end">
                    <!-- Bulan -->
                    <div class="col-12 col-sm-6 col-lg">
                        <label for="filter-bulan" class="form-label trx-filter-label" title="Bulan transaksi dibayar / diverifikasi">
                            <i class="bi bi-calendar-month text-muted"></i> Bulan Dibayar / Verifikasi
                        </label>
                        <select name="bulan" id="filter-bulan" class="form-select form-select-sm">
                            <option value="">-- Semua Bulan --</option>
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= $m ?>" <?= $filterBulan == $m ? 'selected' : '' ?>>
                                    <?= $namaBulan[$m] ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <!-- Tahun -->
                    <div class="col-12 col-sm-6 col-lg-auto" style="min-width: 110px;">
                        <label for="filter-tahun" class="form-label trx-filter-label">
                            <i class="bi bi-calendar3 text-muted"></i> Tahun
                        </label>
                        <select name="tahun" id="filter-tahun" class="form-select form-select-sm">
                            <?php for ($y = (int) date('Y'); $y >= (int) date('Y') - 5; $y--): ?>
                                <option value="<?= $y ?>" <?= $filterTahun == $y ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <!-- Sub Kegiatan -->
                    <div class="col-12 col-sm-6 col-lg">
                        <label for="filter-sub-kegiatan" class="form-label trx-filter-label">
                            <i class="bi bi-diagram-3 text-muted"></i> Sub Kegiatan
                        </label>
                        <select name="sub_kegiatan_id" id="filter-sub-kegiatan" class="form-select form-select-sm">
                            <option value="">-- Semua Sub Kegiatan --</option>
                            <?php foreach ($filterSubKegiatanList as $sk): ?>
                                <option value="<?= $sk['id'] ?>" <?= $filterSubKegiatan == $sk['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($sk['kode_sub_kegiatan'] . ' - ' . $sk['nama_sub_kegiatan']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Seksi -->
                    <div class="col-12 col-sm-6 col-lg">
                        <label for="filter-seksi" class="form-label trx-filter-label">
                            <i class="bi bi-people text-muted"></i> Seksi
                        </label>
                        <select name="seksi_id" id="filter-seksi" class="form-select form-select-sm">
                            <option value="">-- Semua Seksi --</option>
                            <?php foreach ($filterSeksiList as $sx): ?>
                                <option value="<?= $sx['id'] ?>" <?= $filterSeksi == $sx['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars(($sx['kode_seksi'] ?? '') . ' - ' . $sx['nama_seksi']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Metode Pembayaran -->
                    <div class="col-12 col-sm-6 col-lg">
                        <label for="filter-metode" class="form-label trx-filter-label" title="Metode pembayaran: GU (Ganti Uang), TU (Tambah Uang), LS (Langsung)">
                            <i class="bi bi-wallet2 text-muted"></i> Metode Pembayaran
                        </label>
                        <select name="metode" id="filter-metode" class="form-select form-select-sm">
                            <option value="">-- Semua Metode --</option>
                            <option value="GU" <?= $filterMetode === 'GU' ? 'selected' : '' ?>>GU — Ganti Uang</option>
                            <option value="TU" <?= $filterMetode === 'TU' ? 'selected' : '' ?>>TU — Tambah Uang</option>
                            <option value="LS" <?= $filterMetode === 'LS' ? 'selected' : '' ?>>LS — Langsung</option>
                        </select>
                    </div>

                    <!-- Cari kata kunci -->
                    <div class="col-12 col-sm-6 col-lg">
                        <label for="filter-q" class="form-label trx-filter-label">
                            <i class="bi bi-search text-muted"></i> Cari Uraian / No. Bukti / Penerima
                        </label>
                        <input type="search" name="q" id="filter-q" class="form-control form-control-sm"
                               value="<?= htmlspecialchars($filterQ ?? '') ?>"
                               placeholder="Ketik kata kunci..." autocomplete="off">
                    </div>
                </div>

                <!-- Filter Lanjutan (collapsible): Periode Tanggal -->
                <div class="collapse <?= $advancedOpen ? 'show' : '' ?>" id="filterLanjutan">
                    <div class="row g-2 g-lg-3 align-items-end pt-2">
                        <!-- Tanggal Dari -->
                        <div class="col-12 col-sm-6">
                            <label for="filter-dari" class="form-label trx-filter-label" title="Tanggal efektif realisasi (lunas dibayar / verifikasi / bukti)">
                                <i class="bi bi-calendar-event text-muted"></i> Tanggal Dari
                            </label>
                            <input type="date" name="dari" id="filter-dari" class="form-control form-control-sm"
                                   value="<?= htmlspecialchars($filterDari ?? '') ?>" max="<?= date('Y-m-d') ?>">
                        </div>

                        <!-- Tanggal Sampai -->
                        <div class="col-12 col-sm-6">
                            <label for="filter-sampai" class="form-label trx-filter-label" title="Tanggal efektif realisasi (lunas dibayar / verifikasi / bukti)">
                                <i class="bi bi-calendar-event text-muted"></i> Tanggal Sampai
                            </label>
                            <input type="date" name="sampai" id="filter-sampai" class="form-control form-control-sm"
                                   value="<?= htmlspecialchars($filterSampai ?? '') ?>" max="<?= date('Y-m-d') ?>">
                        </div>
                    </div>

                    <!-- Preset Periode Cepat -->
                    <div class="row g-2 g-lg-3 align-items-end mt-1">
                        <div class="col-12 col-sm-6 col-lg-4">
                            <label for="filter-input-dari" class="form-label trx-filter-label" title="Tanggal data diinput ke sistem (created_at)">
                                <i class="bi bi-cloud-upload text-muted"></i> Diinput Dari
                            </label>
                            <input type="date" name="input_dari" id="filter-input-dari" class="form-control form-control-sm"
                                   value="<?= htmlspecialchars($filterInputDari ?? '') ?>" max="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-lg-4">
                            <label for="filter-input-sampai" class="form-label trx-filter-label" title="Tanggal data diinput ke sistem (created_at)">
                                <i class="bi bi-cloud-upload text-muted"></i> Diinput Sampai
                            </label>
                            <input type="date" name="input_sampai" id="filter-input-sampai" class="form-control form-control-sm"
                                   value="<?= htmlspecialchars($filterInputSampai ?? '') ?>" max="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-12 col-lg-4">
                            <span class="form-label trx-filter-label d-block">
                                <i class="bi bi-lightning-charge text-muted"></i> Cepat
                            </span>
                            <div class="d-flex flex-wrap gap-1" role="group" aria-label="Preset periode cepat">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="today">Hari Ini</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="7">7 Hari Terakhir</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="30">30 Hari Terakhir</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="month">Bulan Ini</button>
                                <?php if ($isPeriodeAktif): ?>
                                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle align-self-center ms-1" title="Filter Bulan/Tahun diabaikan selama periode tanggal aktif">
                                        <i class="bi bi-info-circle me-1"></i>Periode aktif — Bulan/Tahun diabaikan
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Baris 2: Informasi Filter Aktif & Tombol Aksi -->
                <div class="trx-filter-foot d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
                    <!-- Status Filter Aktif -->
                    <div class="d-flex flex-wrap align-items-center gap-1">
                        <?php if ($isFiltered): ?>
                            <span class="trx-active-hint fw-semibold me-1"><i class="bi bi-funnel me-1"></i>Filter aktif:</span>
                            <?php foreach ($activeFilterLabels as $flabel): ?>
                                <span class="trx-active-chip">
                                    <?= htmlspecialchars($flabel) ?>
                                </span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="trx-active-hint">
                                <i class="bi bi-info-circle me-1"></i>Menampilkan seluruh riwayat transaksi tanpa filter khusus
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Tombol Aksi: hierarki primary > secondary > tertiary -->
                    <div class="d-flex flex-wrap align-items-center gap-2 w-100 w-md-auto justify-content-md-end">
                        <a href="<?= base_url('transaksi') ?>" class="btn-reset-tertiary" id="btn-reset">
                            <i class="bi bi-arrow-counterclockwise"></i>
                            <span>Reset</span>
                        </a>
                        <button type="submit" class="btn btn-sm btn-cta d-inline-flex align-items-center gap-1 px-3 fw-semibold" id="btn-filter">
                            <i class="bi bi-funnel-fill"></i>
                            <span>Terapkan Filter</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
    (function() {
        // Periode tanggal: bila diisi, Bulan/Tahun dinonaktifkan (diabaikan backend)
        const bulanSel  = document.getElementById('filter-bulan');
        const tahunSel  = document.getElementById('filter-tahun');
        const dariInput   = document.getElementById('filter-dari');
        const sampaiInput = document.getElementById('filter-sampai');
        function toISODate(d) {
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return y + '-' + m + '-' + day;
        }
        function syncBulanTahunState() {
            const periodeAktif = (dariInput && dariInput.value) || (sampaiInput && sampaiInput.value);
            [bulanSel, tahunSel].forEach(function (sel) {
                if (!sel) return;
                sel.disabled = !!periodeAktif;
                sel.title = periodeAktif ? 'Diabaikan selama filter periode tanggal aktif' : '';
            });
        }
        if (dariInput && sampaiInput) {
            dariInput.addEventListener('change', function () {
                if (sampaiInput.value && dariInput.value && sampaiInput.value < dariInput.value) {
                    sampaiInput.value = dariInput.value;
                }
                syncBulanTahunState();
            });
            sampaiInput.addEventListener('change', function () {
                if (dariInput.value && sampaiInput.value && sampaiInput.value < dariInput.value) {
                    dariInput.value = sampaiInput.value;
                }
                syncBulanTahunState();
            });
            syncBulanTahunState();

            // Preset cepat: Hari Ini / 7 / 30 hari / Bulan Ini
            document.querySelectorAll('[data-preset]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const now = new Date();
                    const preset = btn.getAttribute('data-preset');
                    let dari, sampai = toISODate(now);
                    if (preset === 'today') {
                        dari = sampai;
                    } else if (preset === '7' || preset === '30') {
                        const start = new Date(now);
                        start.setDate(start.getDate() - (parseInt(preset, 10) - 1));
                        dari = toISODate(start);
                    } else if (preset === 'month') {
                        dari = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-01';
                    }
                    if (dari) dariInput.value = dari;
                    sampaiInput.value = sampai;
                    syncBulanTahunState();
                });
            });
        }
    })();
    </script>

    <!-- Bulk Action Toolbar -->
    <div id="bulk-action-bar" class="d-none trx-bulkbar">
        <div class="d-flex align-items-center gap-2">
            <span class="trx-bulkbar-count">
                <i class="bi bi-check2-square"></i>
            </span>
            <span class="trx-bulkbar-text"><span id="selected-count" class="text-danger fw-bold">0</span> transaksi terpilih</span>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btn-uncheck-all">
                <i class="bi bi-x me-1"></i>Batal Pilih
            </button>
            <button type="button" class="btn btn-success btn-sm px-3 fw-medium shadow-sm" id="btn-bulk-verif">
                <i class="bi bi-check2-circle me-1"></i>Verifikasi Terpilih
            </button>
            <button type="button" class="btn btn-danger btn-sm px-3 fw-medium shadow-sm" id="btn-bulk-delete">
                <i class="bi bi-trash me-1"></i>Hapus Terpilih
            </button>
        </div>
    </div>

    <!-- Ringkasan agregat hasil filter (seluruh data, bukan per halaman) -->
    <?php if (!empty($transaksis)):
        $sumFiltered = $filteredTotalNilai;
        if ($sumFiltered === null) {
            $sumFiltered = 0.0;
            foreach ($transaksis as $tRow) { $sumFiltered += (float) ($tRow['nilai'] ?? 0); }
        }
    ?>
    <div class="trx-summary" role="status" aria-label="Ringkasan transaksi sesuai filter">
        <div class="trx-summary-card">
            <span class="trx-summary-icon"><i class="bi bi-list-check"></i></span>
            <div>
                <span class="trx-summary-label">Total Transaksi (Filter)</span>
                <span class="trx-summary-value"><?= number_format((int) $filteredCount, 0, ',', '.') ?> <span class="unit">transaksi</span></span>
            </div>
        </div>
        <div class="trx-summary-card accent">
            <span class="trx-summary-icon green"><i class="bi bi-cash-stack"></i></span>
            <div>
                <span class="trx-summary-label">Total Nilai (Filter)</span>
                <span class="trx-summary-value">Rp&nbsp;<?= number_format($sumFiltered, 0, ',', '.') ?></span>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Transactions Table Card -->
    <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
        <div class="card-body p-0">
            <?php if (empty($transaksis)): ?>
                <div class="p-5 text-center">
                    <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3" style="width: 64px; height: 64px;">
                        <i class="bi bi-inbox fs-2"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">
                        <?php if ($isPeriodeAktif): ?>
                            Tidak Ada Transaksi pada Periode <?= htmlspecialchars($filterDari ?? '…') ?> s/d <?= htmlspecialchars($filterSampai ?? '…') ?>
                        <?php elseif ($filterBulan !== null): ?>
                            Tidak Ada Transaksi pada <?= $namaBulan[$filterBulan] ?> <?= $filterTahun ?>
                        <?php else: ?>
                            Belum Ada Data Transaksi
                        <?php endif; ?>
                    </h6>
                    <p class="text-muted small mb-3">
                        <?php if ($isFiltered): ?>
                            Tidak ditemukan data transaksi yang sesuai dengan kriteria filter aktif saat ini.
                        <?php else: ?>
                            Belum ada riwayat transaksi anggaran yang tercatat di sistem.
                        <?php endif; ?>
                    </p>
                    <?php if ($filterBulan === null && !$isFiltered): ?>
                        <a href="<?= base_url('transaksi/create') ?>" class="btn btn-cta px-3 py-2 shadow-sm">
                            <i class="bi bi-plus-circle me-1"></i> Input Transaksi Pertama (Batch)
                        </a>
                    <?php else: ?>
                        <a href="<?= base_url('transaksi') ?>" class="btn btn-sm btn-outline-secondary px-3 py-2">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Semua Filter
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive trx-table-wrap">
                    <table class="table table-trx align-middle mb-0">
                        <thead>
                            <tr>
                                <th width="3%" class="text-center align-middle">
                                    <input type="checkbox" class="form-check-input trx-checkbox" id="check-all-trx" title="Pilih Semua di Halaman Ini">
                                </th>
                                <th width="3%" class="text-center">No</th>
                                <th width="9%">Tanggal Verifikasi / Bayar</th>
                                <th width="10%">Seksi</th>
                                <th width="36%">Uraian</th>
                                <th width="13%" class="text-end text-nowrap pe-3">Nilai (Rp)</th>
                                <th width="10%">Nomor Bukti</th>
                                <th width="11%" class="text-center">Status</th>
                                <th width="9%" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $totalNilai = 0;
                            foreach ($transaksis as $index => $transaksi): 
                                $totalNilai += (float) $transaksi['nilai'];
                                $st = $transaksi['status'] ?? 'diverifikasi';
                            ?>
                                <tr class="trx-row-main">
                                    <!-- Checkbox -->
                                    <td class="text-center align-middle">
                                        <input type="checkbox" class="form-check-input trx-checkbox row-trx-checkbox" value="<?= $transaksi['id'] ?>" data-status="<?= htmlspecialchars($st) ?>" data-nilai="<?= (float) $transaksi['nilai'] ?>">
                                    </td>

                                    <!-- No -->
                                    <td class="text-center text-muted font-monospace text-xs"><?= $index + 1 ?></td>

                                    <!-- Tanggal Verifikasi / Bayar (kosong bila belum diverifikasi/dibayar) -->
                                    <td>
                                        <?php if ($st === 'diverifikasi'): ?>
                                            <?php
                                                // Utamakan tanggal lunas dibayar; fallback ke waktu verifikasi,
                                                // lalu tanggal transaksi untuk data lama tanpa jejak verifikasi.
                                                $tglVerifBayar = !empty($transaksi['tanggal_lunas_dibayar'])
                                                    ? $transaksi['tanggal_lunas_dibayar']
                                                    : (!empty($transaksi['diverifikasi_at']) ? $transaksi['diverifikasi_at'] : $transaksi['tanggal']);
                                            ?>
                                            <span class="fw-medium text-dark"><?= date('d/m/Y', strtotime($tglVerifBayar)) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($transaksi['created_at'])): ?>
                                            <div class="small text-muted text-nowrap" style="font-size:0.72rem;" title="Tanggal data diinput ke sistem">Diinput: <?= date('d/m/y H:i', strtotime($transaksi['created_at'])) ?></div>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Seksi (badge kode saja; nama lengkap di strip detail) -->
                                    <td>
                                        <span class="badge-seksi"><?= htmlspecialchars($transaksi['kode_seksi']) ?></span>
                                    </td>

                                    <!-- Uraian (clamp 2 baris + selengkapnya) + tombol expand info anggaran -->
                                    <td>
                                        <div class="d-flex align-items-start gap-1">
                                            <button type="button" class="trx-expand" aria-expanded="false" aria-label="Tampilkan info anggaran" data-bs-toggle="tooltip" title="Info Seksi / Program / Kegiatan">
                                                <i class="bi bi-chevron-down"></i>
                                            </button>
                                            <div class="flex-grow-1" style="min-width:0;">
                                                <div class="uraian-clamp ux-clamp-2" id="uraian-<?= $transaksi['id'] ?>" style="font-size:0.85rem;word-break:break-word;white-space:normal;">
                                                    <?= htmlspecialchars($transaksi['uraian']) ?>
                                                </div>
                                                <?php if (mb_strlen((string) $transaksi['uraian']) > 100): ?>
                                                    <button type="button" class="ux-expand-btn mt-1"
                                                            data-uraian-expand data-uraian-target="uraian-<?= $transaksi['id'] ?>"
                                                            data-label-open="Selengkapnya" data-label-close="Tutup"
                                                            aria-expanded="false">
                                                        Selengkapnya
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Nilai (Right-aligned, tabular font, 1 baris) -->
                                    <td class="text-end text-nowrap pe-3">
                                        <span class="fw-bold text-dark font-monospace" style="font-size: 0.9rem;">
                                            Rp&nbsp;<?= number_format($transaksi['nilai'], 0, ',', '.') ?>
                                        </span>
                                    </td>

                                    <!-- Nomor Bukti -->
                                    <td>
                                        <div class="d-flex align-items-center gap-1 font-monospace text-xs <?= ($st === 'diajukan' || stripos((string)($transaksi['nomor_bukti'] ?? ''), 'DRAFT') !== false) ? 'text-warning-emphasis' : 'text-secondary' ?>">
                                            <i class="bi bi-receipt opacity-50"></i>
                                            <span><?= htmlspecialchars($transaksi['nomor_bukti'] ?: '-') ?></span>
                                            <?php if ($st === 'diajukan' || stripos((string)($transaksi['nomor_bukti'] ?? ''), 'DRAFT') !== false): ?>
                                                <span class="badge bg-secondary bg-opacity-10 text-secondary border-0" style="font-size:0.65rem;padding:1px 4px;">Draft</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>

                                    <!-- Status (Clear hierarchy, no clash with badges) -->
                                    <td class="text-center">
                                        <?php if (!empty($transaksi['pengajuan_tu_id'])): ?>
                                            <div class="mb-1">
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:0.68rem;" title="Belanja dibayar dari dana TU — tidak dihitung sebagai potensi GU">TU</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (($transaksi['sumber_dana'] ?? 'UP') === 'LS'): ?>
                                            <div class="mb-1">
                                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:0.68rem;" title="Dibayar langsung Bank Jatim Kas Daerah ke rekanan — tidak mengurangi kas bendahara">LS</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($st === 'diajukan'): ?>
                                            <span class="badge-status badge-status-diajukan">
                                                <i class="bi bi-clock-history"></i>
                                                <span>Menunggu Verifikasi</span>
                                            </span>
                                        <?php elseif ($st === 'diverifikasi'): ?>
                                            <span class="badge-status badge-status-diverifikasi">
                                                <i class="bi bi-check-circle-fill"></i>
                                                <span>Terverifikasi</span>
                                            </span>
                                            <?php
                                                $tglVerif = $transaksi['tanggal_lunas_dibayar'] ?? ($transaksi['diverifikasi_at'] ?? null);
                                            ?>
                                            <?php if (!empty($tglVerif)): ?>
                                                <div class="small text-success mt-1" data-bs-toggle="tooltip" title="Tanggal verifikasi"><i class="bi bi-check-circle me-1"></i><?= date('d/m/Y', strtotime($tglVerif)) ?></div>
                                            <?php endif; ?>
                                        <?php elseif ($st === 'ditolak'): ?>
                                            <span class="badge-status badge-status-ditolak">
                                                <i class="bi bi-x-circle-fill"></i>
                                                <span>Ditolak</span>
                                            </span>
                                            <?php if (!empty($transaksi['catatan_verifikasi'])): ?>
                                                <div class="small text-danger mt-1 cursor-pointer" data-bs-toggle="tooltip" title="<?= htmlspecialchars($transaksi['catatan_verifikasi']) ?>">
                                                    <i class="bi bi-info-circle me-1"></i><span class="text-xs">Catatan</span>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-secondary"><?= htmlspecialchars(ucfirst($st)) ?></span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Aksi (primer terlihat; sekunder di drawer titik-tiga) -->
                                    <td class="text-center">
                                        <div class="trx-actions d-flex align-items-center justify-content-center gap-1">
                                            <?php if (($transaksi['status'] ?? 'diverifikasi') === 'diajukan'): ?>
                                                <a href="<?= base_url('transaksi/show/' . $transaksi['id']) ?>" 
                                                   class="btn-action btn-action-detail" 
                                                   data-bs-toggle="tooltip" 
                                                   title="Lihat Detail Transaksi">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <button type="button" 
                                                        class="btn-action btn-action-verif btn-verifikasi" 
                                                        data-id="<?= $transaksi['id'] ?>"
                                                        data-bs-toggle="tooltip"
                                                        title="Verifikasi Transaksi">
                                                    <i class="bi bi-check-lg"></i>
                                                </button>
                                                <button type="button"
                                                        class="btn-action btn-action-more trx-more-btn"
                                                        aria-expanded="false"
                                                        aria-label="Aksi lainnya"
                                                        data-bs-toggle="tooltip"
                                                        title="Aksi lainnya">
                                                    <i class="bi bi-three-dots"></i>
                                                </button>
                                                <span class="trx-more-pane">
                                                    <button type="button" 
                                                            class="btn-action btn-action-reject btn-tolak" 
                                                            data-id="<?= $transaksi['id'] ?>"
                                                            data-bs-toggle="tooltip"
                                                            title="Tolak Transaksi">
                                                        <i class="bi bi-x-lg"></i>
                                                    </button>
                                                    <a href="<?= base_url('kuitansi/cetak/' . $transaksi['id']) ?>"
                                                       target="_blank" rel="noopener"
                                                       class="btn-action btn-action-print"
                                                       data-bs-toggle="tooltip"
                                                       title="Cetak Kuitansi (PDF 215x165mm)">
                                                        <i class="bi bi-printer"></i>
                                                    </a>
                                                    <?php if (($transaksi['jenis_transaksi'] ?? '') === 'perjalanan_dinas'): ?>
                                                    <?php if (!empty($kotaTujuanKosongMap[$transaksi['id']])): ?>
                                                    <button type="button"
                                                            class="btn-action btn-action-more"
                                                            disabled
                                                            data-bs-toggle="tooltip"
                                                            title="Kota Tujuan belum diisi di aplikasi Surat Tugas — SPD PDF tidak dapat dibuat">
                                                        <i class="bi bi-file-earmark-x"></i>
                                                    </button>
                                                    <?php else: ?>
                                                    <div class="btn-group">
                                                        <a href="<?= base_url('spj/spd-transaksi/' . $transaksi['id']) ?>"
                                                           target="_blank" rel="noopener"
                                                           class="btn-action btn-action-print"
                                                           data-bs-toggle="tooltip"
                                                           title="Pratinjau PDF SPD (alat angkut default sesuai jabatan)">
                                                            <i class="bi bi-file-earmark-text"></i>
                                                        </a>
                                                        <button type="button"
                                                                class="btn-action btn-action-print dropdown-toggle dropdown-toggle-split"
                                                                data-bs-toggle="dropdown" aria-expanded="false"
                                                                title="Pilih alat angkut SPD">
                                                            <span class="visually-hidden">Pilih alat angkut SPD</span>
                                                        </button>
                                                        <ul class="dropdown-menu dropdown-menu-end">
                                                            <li><h6 class="dropdown-header">Alat Angkut SPD</h6></li>
                                                            <li>
                                                                <a class="dropdown-item" target="_blank" rel="noopener"
                                                                   href="<?= base_url('spj/spd-transaksi/' . $transaksi['id']) ?>?alat_angkut=pribadi">
                                                                    <i class="bi bi-car-front me-2"></i>Kendaraan Pribadi
                                                                </a>
                                                            </li>
                                                            <li>
                                                                <a class="dropdown-item" target="_blank" rel="noopener"
                                                                   href="<?= base_url('spj/spd-transaksi/' . $transaksi['id']) ?>?alat_angkut=dinas">
                                                                    <i class="bi bi-car-front-fill me-2"></i>Kendaraan Dinas
                                                                </a>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                    <?php endif; ?>
                                                    <?php endif; ?>
                                                </span>
                                            <?php else: ?>
                                                <a href="<?= base_url('transaksi/show/' . $transaksi['id']) ?>" 
                                                   class="btn-action btn-action-detail" 
                                                   data-bs-toggle="tooltip" 
                                                   title="Lihat Detail Transaksi">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <a href="<?= base_url('kuitansi/cetak/' . $transaksi['id']) ?>"
                                                   target="_blank" rel="noopener"
                                                   class="btn-action btn-action-print"
                                                   data-bs-toggle="tooltip"
                                                   title="Cetak Kuitansi (PDF 215x165mm)">
                                                    <i class="bi bi-printer"></i>
                                                </a>
                                                <?php if (($transaksi['jenis_transaksi'] ?? '') === 'perjalanan_dinas'): ?>
                                                <?php if (!empty($kotaTujuanKosongMap[$transaksi['id']])): ?>
                                                <button type="button"
                                                        class="btn-action btn-action-more"
                                                        disabled
                                                        data-bs-toggle="tooltip"
                                                        title="Kota Tujuan belum diisi di aplikasi Surat Tugas — SPD PDF tidak dapat dibuat">
                                                    <i class="bi bi-file-earmark-x"></i>
                                                </button>
                                                <?php else: ?>
                                                <div class="btn-group">
                                                    <a href="<?= base_url('spj/spd-transaksi/' . $transaksi['id']) ?>"
                                                       target="_blank" rel="noopener"
                                                       class="btn-action btn-action-print"
                                                       data-bs-toggle="tooltip"
                                                       title="Pratinjau PDF SPD (alat angkut default sesuai jabatan)">
                                                        <i class="bi bi-file-earmark-text"></i>
                                                    </a>
                                                    <button type="button"
                                                            class="btn-action btn-action-print dropdown-toggle dropdown-toggle-split"
                                                            data-bs-toggle="dropdown" aria-expanded="false"
                                                            title="Pilih alat angkut SPD">
                                                        <span class="visually-hidden">Pilih alat angkut SPD</span>
                                                    </button>
                                                    <ul class="dropdown-menu dropdown-menu-end">
                                                        <li><h6 class="dropdown-header">Alat Angkut SPD</h6></li>
                                                        <li>
                                                            <a class="dropdown-item" target="_blank" rel="noopener"
                                                               href="<?= base_url('spj/spd-transaksi/' . $transaksi['id']) ?>?alat_angkut=pribadi">
                                                                <i class="bi bi-car-front me-2"></i>Kendaraan Pribadi
                                                            </a>
                                                        </li>
                                                        <li>
                                                            <a class="dropdown-item" target="_blank" rel="noopener"
                                                               href="<?= base_url('spj/spd-transaksi/' . $transaksi['id']) ?>?alat_angkut=dinas">
                                                                <i class="bi bi-car-front-fill me-2"></i>Kendaraan Dinas
                                                            </a>
                                                        </li>
                                                    </ul>
                                                </div>
                                                <?php endif; ?>
                                                <?php endif; ?>
                                                <button type="button"
                                                        class="btn-action btn-action-more trx-more-btn"
                                                        aria-expanded="false"
                                                        aria-label="Aksi lainnya"
                                                        data-bs-toggle="tooltip"
                                                        title="Aksi lainnya">
                                                    <i class="bi bi-three-dots"></i>
                                                </button>
                                                <span class="trx-more-pane">
                                                    <a href="<?= base_url('transaksi/edit/' . $transaksi['id']) ?>" 
                                                       class="btn-action btn-action-edit" 
                                                       data-bs-toggle="tooltip" 
                                                       title="Edit Transaksi">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                    <?php if (($transaksi['status'] ?? '') === 'diverifikasi'): ?>
                                                    <button type="button"
                                                            class="btn-action btn-action-edit btn-edit-lunas"
                                                            data-id="<?= $transaksi['id'] ?>"
                                                            data-tanggal="<?= htmlspecialchars($transaksi['tanggal_lunas_dibayar'] ?? '') ?>"
                                                            data-bs-toggle="tooltip"
                                                            title="Edit Tanggal Lunas Dibayar">
                                                        <i class="bi bi-calendar-check"></i>
                                                    </button>
                                                    <button type="button"
                                                            class="btn-action btn-action-undo btn-batal-verifikasi"
                                                            data-id="<?= $transaksi['id'] ?>"
                                                            data-bs-toggle="tooltip"
                                                            title="Batalkan Verifikasi (kembali diajukan)">
                                                        <i class="bi bi-arrow-counterclockwise"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <a href="<?= base_url('transaksi/delete/' . $transaksi['id']) ?>"
                                                       class="btn-action btn-action-delete"
                                                       data-bs-toggle="tooltip"
                                                       title="Hapus Transaksi"
                                                       onclick="return confirm('Apakah Anda yakin ingin menghapus transaksi ini?')">
                                                        <i class="bi bi-trash"></i>
                                                    </a>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <!-- Strip detail info anggaran (expand-on-click) -->
                                <tr class="trx-extra">
                                    <td colspan="9">
                                        <div class="trx-extra-grid">
                                            <div class="trx-extra-item">
                                                <span>Seksi</span>
                                                <strong><?= htmlspecialchars(($transaksi['kode_seksi'] ?? '-') . ' — ' . ($transaksi['nama_seksi'] ?? '-')) ?></strong>
                                            </div>
                                            <div class="trx-extra-item">
                                                <span>Program</span>
                                                <strong><code><?= htmlspecialchars($transaksi['kode_program'] ?? '-') ?></code> <?= htmlspecialchars($transaksi['nama_program'] ?? '') ?></strong>
                                            </div>
                                            <div class="trx-extra-item">
                                                <span>Kegiatan</span>
                                                <strong><code><?= htmlspecialchars($transaksi['kode_kegiatan'] ?? '-') ?></code> <?= htmlspecialchars($transaksi['nama_kegiatan'] ?? '') ?></strong>
                                            </div>
                                            <div class="trx-extra-item">
                                                <span>Sub Kegiatan</span>
                                                <strong><code><?= htmlspecialchars($transaksi['kode_sub_kegiatan'] ?? '-') ?></code> <?= htmlspecialchars($transaksi['nama_sub_kegiatan'] ?? '') ?></strong>
                                            </div>
                                            <div class="trx-extra-item">
                                                <span>Rekening</span>
                                                <strong><code><?= htmlspecialchars($transaksi['kode_rekening'] ?? '-') ?></code> <?= htmlspecialchars($transaksi['nama_rekening'] ?? '') ?></strong>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="5" class="text-end py-3 fw-bold text-secondary">
                                    Subtotal Halaman Ini
                                    <span class="fw-normal text-muted">(<?= count($transaksis) ?> transaksi)</span>:
                                </td>
                                <td class="text-end text-nowrap py-3 fw-bold text-dark font-monospace" style="font-size: 0.95rem;">
                                    Rp&nbsp;<?= number_format($totalNilai, 0, ',', '.') ?>
                                </td>
                                <td colspan="3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Pagination + pemilih jumlah data per halaman -->
                <?php if (!empty($pagination)): ?>
                <?php
                    $pgOffset = ($pagination['page'] - 1) * $pagination['perPage'];
                    $pgFrom = $pgOffset + 1;
                    $pgTo = min($pagination['total'], $pgOffset + $pagination['perPage']);
                    $perPageOptions = $pagination['perPageOptions'] ?? [10, 20, 30, 40, 50];
                ?>
                <div class="card-footer bg-white border-top py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <div class="trx-page-info">
                            Menampilkan <strong class="text-dark"><?= $pgFrom ?>–<?= $pgTo ?></strong> dari <strong class="text-dark"><?= $pagination['total'] ?></strong> transaksi
                        </div>
                        <label class="d-inline-flex align-items-center gap-2 mb-0 small text-muted" for="trxPerPage">
                            Tampilkan
                            <select id="trxPerPage" class="form-select form-select-sm per-page-select">
                                <?php foreach ($perPageOptions as $opt): ?>
                                    <option value="<?= (int) $opt ?>" <?= (int) $opt === (int) $pagination['perPage'] ? 'selected' : '' ?>><?= (int) $opt ?></option>
                                <?php endforeach; ?>
                            </select>
                            data
                        </label>
                    </div>
                    <?php if ($pagination['totalPages'] > 1): ?>
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= $pagination['page'] <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= $pagination['page'] <= 1 ? '#' : $pagination['baseUrl'] . '&page=' . ($pagination['page'] - 1) ?>" aria-label="Sebelumnya">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                </li>
                                <?php
                                    // Pagination truncated: tampilkan maksimal 7 nomor (1 … jendela … N)
                                    $pgTotal = $pagination['totalPages'];
                                    $pgCur = $pagination['page'];
                                    $pgNums = [];
                                    if ($pgTotal <= 7) {
                                        $pgNums = range(1, $pgTotal);
                                    } else {
                                        $pgNums = [1];
                                        $lo = max(2, $pgCur - 2);
                                        $hi = min($pgTotal - 1, $pgCur + 2);
                                        if ($pgCur <= 3) { $lo = 2; $hi = 5; }
                                        if ($pgCur >= $pgTotal - 2) { $lo = $pgTotal - 4; $hi = $pgTotal - 1; }
                                        if ($lo > 2) $pgNums[] = '…';
                                        for ($p = $lo; $p <= $hi; $p++) $pgNums[] = $p;
                                        if ($hi < $pgTotal - 1) $pgNums[] = '…';
                                        $pgNums[] = $pgTotal;
                                    }
                                    foreach ($pgNums as $p):
                                ?>
                                    <?php if ($p === '…'): ?>
                                        <li class="page-item disabled" aria-hidden="true"><span class="page-link">…</span></li>
                                    <?php else: ?>
                                        <li class="page-item <?= $p == $pagination['page'] ? 'active' : '' ?>" <?= $p == $pagination['page'] ? 'aria-current="page"' : '' ?>>
                                            <a class="page-link" href="<?= $pagination['baseUrl'] . '&page=' . $p ?>"><?= $p ?></a>
                                        </li>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <li class="page-item <?= $pagination['page'] >= $pagination['totalPages'] ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= $pagination['page'] >= $pagination['totalPages'] ? '#' : $pagination['baseUrl'] . '&page=' . ($pagination['page'] + 1) ?>" aria-label="Berikutnya">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Tolak -->
<div class="modal fade" id="modalTolak" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" id="formTolak" method="POST">
            <div class="modal-header trx-modal-head trx-modal-head-danger-soft">
                <h6 class="modal-title"><i class="bi bi-x-circle me-2"></i>Tolak Transaksi</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-2">
                    <label for="catatanVerifikasi" class="form-label trx-modal-label">
                        Catatan Penolakan <span class="text-danger">*</span>
                    </label>
                    <textarea name="catatan_verifikasi" id="catatanVerifikasi" class="form-control" rows="3" placeholder="Sebutkan alasan penolakan untuk diperbaiki oleh seksi pengaju..." required></textarea>
                </div>
            </div>
            <div class="modal-footer trx-modal-foot">
                <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-danger px-3 fw-medium">Tolak Transaksi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Verifikasi Satuan (dengan pilihan tanggal lunas dibayar) -->
<div class="modal fade" id="modalVerif" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" id="formVerif" method="POST">
            <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? base_url('transaksi')) ?>">
            <div class="modal-header trx-modal-head" style="background:#059669;color:#fff;">
                <h6 class="modal-title"><i class="bi bi-check2-circle me-2"></i>Verifikasi Transaksi</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <p class="mb-2 small">Verifikasi transaksi ini? Nomor bukti resmi akan diterbitkan otomatis.</p>
                <div class="mb-0">
                    <label for="verifTanggalLunas" class="form-label trx-modal-label">
                        Tanggal Lunas Dibayar <span class="text-danger">*</span>
                    </label>
                    <input type="date" name="tanggal_lunas_dibayar" id="verifTanggalLunas" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    <div class="form-text">Menentukan bulan kas/BKU transaksi ini tercatat. Default hari ini.</div>
                </div>
                <div class="mt-2 mb-0">
                    <label for="verifDana" class="form-label trx-modal-label">Dibayar dari Dana</label>
                    <select name="pengajuan_tu_id" id="verifDana" class="form-select">
                        <option value="">GU — Ganti Uang (default)</option>
                        <?php foreach (($pengajuanTuOptions ?? []) as $tu): ?>
                            <option value="<?= (int) $tu['id'] ?>">TU — <?= htmlspecialchars((string) ($tu['sub_kegiatan_label'] ?? '')) ?><?= !empty($tu['kode_rekening_gabungan']) ? ' · Rek ' . htmlspecialchars((string) $tu['kode_rekening_gabungan']) : '' ?> · sisa Rp <?= number_format((float) ($tu['sisa_tersedia'] ?? 0), 0, ',', '.') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Default GU. Pilih TU bila belanja ini dibayar dari dana TU.</div>
                </div>
            </div>
            <div class="modal-footer trx-modal-foot">
                <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-success px-3 fw-medium">
                    <i class="bi bi-check-lg me-1"></i> Ya, Verifikasi
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Tanggal Lunas (transaksi sudah diverifikasi) -->
<div class="modal fade" id="modalTanggalLunas" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" id="formTanggalLunas" method="POST">
            <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? base_url('transaksi')) ?>">
            <div class="modal-header trx-modal-head" style="background:#d97706;color:#fff;">
                <h6 class="modal-title"><i class="bi bi-calendar-check me-2"></i>Edit Tanggal Lunas Dibayar</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-2">
                    <label for="editTanggalLunas" class="form-label trx-modal-label">
                        Tanggal Lunas Dibayar
                    </label>
                    <input type="date" name="tanggal_lunas_dibayar" id="editTanggalLunas" class="form-control">
                    <div class="form-text">Tanggal ini menentukan bulan kas/BKU transaksi tercatat. Kosongkan + centang di bawah untuk mengosongkan.</div>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="kosongkan" value="1" id="kosongkanTanggalLunas">
                    <label class="form-check-label small" for="kosongkanTanggalLunas">
                        Kosongkan tanggal lunas (kembali "Belum lunas")
                    </label>
                </div>
            </div>
            <div class="modal-footer trx-modal-foot">
                <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-warning px-3 fw-medium text-dark">
                    <i class="bi bi-save me-1"></i> Simpan Tanggal
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Konfirmasi Verifikasi Banyak -->
<div class="modal fade" id="modalBulkVerif" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" id="formBulkVerif" method="POST" action="<?= base_url('transaksi/verifikasi-batch') ?>">
            <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? base_url('transaksi')) ?>">
            <div class="modal-header trx-modal-head" style="background:#059669;color:#fff;">
                <h6 class="modal-title"><i class="bi bi-check2-circle me-2"></i>Konfirmasi Verifikasi Banyak Transaksi</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <p class="mb-2">Verifikasi <strong id="modal-verif-count" class="text-success">0</strong> transaksi yang dipilih? Total nilai <strong id="modal-verif-total" class="font-monospace">Rp 0</strong>.</p>
                <div class="alert alert-info py-2 mb-2 small d-flex align-items-center gap-2">
                    <i class="bi bi-info-circle text-primary fs-5"></i>
                    <div>Hanya yang berstatus <strong>Menunggu Verifikasi</strong> yang diproses (diberi nomor bukti resmi + tanggal lunas di bawah). <span id="modal-verif-skip-wrap"><strong id="modal-verif-skip">0</strong> lainnya dilewati.</span></div>
                </div>
                <div class="mb-0">
                    <label for="bulkTanggalLunas" class="form-label trx-modal-label">
                        Tanggal Lunas Dibayar <span class="text-danger">*</span>
                    </label>
                    <input type="date" name="tanggal_lunas_dibayar" id="bulkTanggalLunas" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    <div class="form-text">Berlaku untuk semua transaksi yang diverifikasi sekaligus.</div>
                </div>
                <div class="mt-2 mb-0">
                    <label for="bulkDana" class="form-label trx-modal-label">Dibayar dari Dana</label>
                    <select name="pengajuan_tu_id" id="bulkDana" class="form-select">
                        <option value="">GU — Ganti Uang (default)</option>
                        <?php foreach (($pengajuanTuOptions ?? []) as $tu): ?>
                            <option value="<?= (int) $tu['id'] ?>">TU — <?= htmlspecialchars((string) ($tu['sub_kegiatan_label'] ?? '')) ?><?= !empty($tu['kode_rekening_gabungan']) ? ' · Rek ' . htmlspecialchars((string) $tu['kode_rekening_gabungan']) : '' ?> · sisa Rp <?= number_format((float) ($tu['sisa_tersedia'] ?? 0), 0, ',', '.') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Default GU. Berlaku untuk semua transaksi yang diverifikasi sekaligus.</div>
                </div>
                <div id="bulk-verif-inputs"></div>
            </div>
            <div class="modal-footer trx-modal-foot">
                <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-success px-3 fw-medium">
                    <i class="bi bi-check-lg me-1"></i> Ya, Verifikasi Sekarang
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Konfirmasi Hapus Banyak -->
<div class="modal fade" id="modalBulkDelete" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" id="formBulkDelete" method="POST" action="<?= base_url('transaksi/delete-batch') ?>">
            <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? base_url('transaksi')) ?>">
            <div class="modal-header trx-modal-head trx-modal-head-danger">
                <h6 class="modal-title"><i class="bi bi-exclamation-triangle-fill me-2"></i>Konfirmasi Hapus Banyak Transaksi</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <p class="mb-2">Apakah Anda yakin ingin menghapus <strong id="modal-delete-count" class="text-danger">0</strong> transaksi yang dipilih?</p>
                <div class="alert alert-warning py-2 mb-0 small d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-circle text-warning fs-5"></i>
                    <div>Data transaksi yang dihapus tidak dapat dikembalikan.</div>
                </div>
                <div id="bulk-delete-inputs"></div>
            </div>
            <div class="modal-footer trx-modal-foot">
                <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-danger px-3 fw-medium">
                    <i class="bi bi-trash me-1"></i> Ya, Hapus Sekarang
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const VERIF_BASE = '<?= rtrim(base_url(), '/') ?>';

    // Inisialisasi Tooltips Bootstrap
    if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    }

    // Verifikasi Transaksi (modal dengan pilihan tanggal lunas)
    const modalVerifEl = document.getElementById('modalVerif');
    const formVerif = document.getElementById('formVerif');
    const verifTanggalInput = document.getElementById('verifTanggalLunas');
    document.querySelectorAll('.btn-verifikasi').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            if (formVerif) formVerif.action = VERIF_BASE + '/transaksi/verifikasi/' + id;
            if (verifTanggalInput && !verifTanggalInput.value) {
                verifTanggalInput.value = new Date().toISOString().slice(0, 10);
            }
            // Setiap kali modal dibuka, dana kembali ke default GU.
            const verifDanaSel = document.getElementById('verifDana');
            if (verifDanaSel) verifDanaSel.value = '';
            if (modalVerifEl && typeof bootstrap !== 'undefined') {
                const modal = bootstrap.Modal.getInstance(modalVerifEl) || new bootstrap.Modal(modalVerifEl);
                modal.show();
            }
        });
    });

    // Edit Tanggal Lunas Dibayar (transaksi diverifikasi)
    const modalLunasEl = document.getElementById('modalTanggalLunas');
    const formLunas = document.getElementById('formTanggalLunas');
    const editLunasInput = document.getElementById('editTanggalLunas');
    const kosongkanCheck = document.getElementById('kosongkanTanggalLunas');
    document.querySelectorAll('.btn-edit-lunas').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            if (formLunas) formLunas.action = VERIF_BASE + '/transaksi/update-tanggal-lunas/' + id;
            if (editLunasInput) editLunasInput.value = btn.dataset.tanggal || '';
            if (kosongkanCheck) kosongkanCheck.checked = false;
            if (modalLunasEl && typeof bootstrap !== 'undefined') {
                const modal = bootstrap.Modal.getInstance(modalLunasEl) || new bootstrap.Modal(modalLunasEl);
                modal.show();
            }
        });
    });
    if (kosongkanCheck && editLunasInput) {
        kosongkanCheck.addEventListener('change', function () {
            editLunasInput.disabled = this.checked;
            if (this.checked) editLunasInput.value = '';
        });
    }

    // Batalkan Verifikasi
    document.querySelectorAll('.btn-batal-verifikasi').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            if (confirm('Batalkan verifikasi? Transaksi kembali berstatus diajukan dan tanggal lunas dikosongkan.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = VERIF_BASE + '/transaksi/batal-verifikasi/' + id;
                document.body.appendChild(form);
                form.submit();
            }
        });
    });

    // Tolak Transaksi Modal
    const modalTolakEl = document.getElementById('modalTolak');
    document.querySelectorAll('.btn-tolak').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            const form = document.getElementById('formTolak');
            if (form) form.action = VERIF_BASE + '/transaksi/tolak/' + id;
            if (modalTolakEl && typeof bootstrap !== 'undefined') {
                const modal = bootstrap.Modal.getInstance(modalTolakEl) || new bootstrap.Modal(modalTolakEl);
                modal.show();
            }
        });
    });

    // Bulk Delete Selection Logic
    const checkAll = document.getElementById('check-all-trx');
    const rowCheckboxes = document.querySelectorAll('.row-trx-checkbox');
    const bulkBar = document.getElementById('bulk-action-bar');
    const selectedCountEl = document.getElementById('selected-count');
    const modalDeleteCountEl = document.getElementById('modal-delete-count');
    const btnUncheck = document.getElementById('btn-uncheck-all');
    const btnBulkDelete = document.getElementById('btn-bulk-delete');
    const btnBulkVerif = document.getElementById('btn-bulk-verif');
    const modalBulkVerifEl = document.getElementById('modalBulkVerif');
    const modalVerifCountEl = document.getElementById('modal-verif-count');
    const modalVerifSkipEl = document.getElementById('modal-verif-skip');
    const modalVerifTotalEl = document.getElementById('modal-verif-total');
    const verifInputsContainer = document.getElementById('bulk-verif-inputs');

    function getCheckedBoxes() {
        return document.querySelectorAll('.row-trx-checkbox:checked');
    }

    function getEligibleBoxes() {
        return Array.from(getCheckedBoxes()).filter(cb => cb.dataset.status === 'diajukan');
    }
    const modalBulkDeleteEl = document.getElementById('modalBulkDelete');
    const inputsContainer = document.getElementById('bulk-delete-inputs');

    function updateSelectionState() {
        const checkedBoxes = getCheckedBoxes();
        const count = checkedBoxes.length;
        const eligible = getEligibleBoxes();

        if (selectedCountEl) selectedCountEl.textContent = count;
        if (modalDeleteCountEl) modalDeleteCountEl.textContent = count;
        if (modalVerifCountEl) modalVerifCountEl.textContent = eligible.length;
        if (modalVerifSkipEl) modalVerifSkipEl.textContent = count - eligible.length;
        if (modalVerifTotalEl) {
            const total = eligible.reduce((sum, cb) => sum + (parseFloat(cb.dataset.nilai) || 0), 0);
            modalVerifTotalEl.textContent = 'Rp ' + total.toLocaleString('id-ID');
        }

        if (btnBulkVerif) {
            btnBulkVerif.disabled = eligible.length === 0;
            btnBulkVerif.title = eligible.length === 0
                ? 'Pilih transaksi berstatus Menunggu Verifikasi'
                : 'Verifikasi ' + eligible.length + ' transaksi terpilih';
        }

        if (bulkBar) {
            if (count > 0) {
                bulkBar.classList.remove('d-none');
            } else {
                bulkBar.classList.add('d-none');
            }
        }

        if (checkAll && rowCheckboxes.length > 0) {
            checkAll.checked = count === rowCheckboxes.length;
            checkAll.indeterminate = count > 0 && count < rowCheckboxes.length;
        }
    }

    if (checkAll) {
        checkAll.addEventListener('change', function () {
            rowCheckboxes.forEach(cb => {
                cb.checked = checkAll.checked;
            });
            updateSelectionState();
        });
    }

    rowCheckboxes.forEach(cb => {
        cb.addEventListener('change', updateSelectionState);
    });

    if (btnUncheck) {
        btnUncheck.addEventListener('click', function () {
            if (checkAll) {
                checkAll.checked = false;
                checkAll.indeterminate = false;
            }
            rowCheckboxes.forEach(cb => {
                cb.checked = false;
            });
            updateSelectionState();
        });
    }

    if (btnBulkDelete) {
        btnBulkDelete.addEventListener('click', function () {
            const checkedBoxes = document.querySelectorAll('.row-trx-checkbox:checked');
            if (checkedBoxes.length === 0) {
                alert('Pilih setidaknya satu transaksi terlebih dahulu.');
                return;
            }

            if (inputsContainer) {
                inputsContainer.innerHTML = '';
                checkedBoxes.forEach(cb => {
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'ids[]';
                    hiddenInput.value = cb.value;
                    inputsContainer.appendChild(hiddenInput);
                });
            }

            if (modalBulkDeleteEl && typeof bootstrap !== 'undefined') {
                const modal = bootstrap.Modal.getInstance(modalBulkDeleteEl) || new bootstrap.Modal(modalBulkDeleteEl);
                modal.show();
            }
        });
    }

    if (btnBulkVerif) {
        btnBulkVerif.addEventListener('click', function () {
            const eligible = getEligibleBoxes();
            if (eligible.length === 0) {
                alert('Pilih setidaknya satu transaksi berstatus Menunggu Verifikasi.');
                return;
            }

            if (verifInputsContainer) {
                verifInputsContainer.innerHTML = '';
                getCheckedBoxes().forEach(cb => {
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'ids[]';
                    hiddenInput.value = cb.value;
                    verifInputsContainer.appendChild(hiddenInput);
                });
            }

            // Setiap kali modal dibuka, dana kembali ke default GU.
            const bulkDanaSel = document.getElementById('bulkDana');
            if (bulkDanaSel) bulkDanaSel.value = '';

            if (modalBulkVerifEl && typeof bootstrap !== 'undefined') {
                const modal = bootstrap.Modal.getInstance(modalBulkVerifEl) || new bootstrap.Modal(modalBulkVerifEl);
                modal.show();
            }
        });
    }

    // Initial check state
    updateSelectionState();

    // Tombol Unduh BKU CDK / SIPD — mengikuti filter yang aktif.
    function buildBkuFilterParams() {
        const params = new URLSearchParams();
        const dariEl = document.getElementById('filter-dari');
        const sampaiEl = document.getElementById('filter-sampai');
        const dariVal = dariEl ? dariEl.value : '';
        const sampaiVal = sampaiEl ? sampaiEl.value : '';
        if (dariVal || sampaiVal) {
            if (dariVal) params.set('dari', dariVal);
            if (sampaiVal) params.set('sampai', sampaiVal);
        } else {
            const selBulan = document.getElementById('filter-bulan').value;
            const selTahun = document.getElementById('filter-tahun').value;
            if (!selBulan || !selTahun) {
                alert('Pilih Bulan dan Tahun (atau isi Tanggal Dari/Sampai) terlebih dahulu untuk mengunduh');
                return null;
            }
            params.set('bulan', selBulan);
            params.set('tahun', selTahun);
        }
        const subKeg = document.getElementById('filter-sub-kegiatan').value;
        if (subKeg) params.set('sub_kegiatan_id', subKeg);
        const seksiEl = document.getElementById('filter-seksi');
        if (seksiEl && seksiEl.value) params.set('seksi_id', seksiEl.value);
        const statusEl = document.querySelector('.ux-status-pill.active');
        const status = statusEl ? (statusEl.dataset.status || '') : '';
        if (status) params.set('status', status);
        // Filter "Diinput" (created_at) & pencarian kata kunci — ikut sesuai filter aktif
        const inputDariEl = document.getElementById('filter-input-dari');
        const inputSampaiEl = document.getElementById('filter-input-sampai');
        if (inputDariEl && inputDariEl.value) params.set('input_dari', inputDariEl.value);
        if (inputSampaiEl && inputSampaiEl.value) params.set('input_sampai', inputSampaiEl.value);
        const qEl = document.getElementById('filter-q');
        if (qEl && qEl.value.trim() !== '') params.set('q', qEl.value.trim());
        return params;
    }

    const btnBku = document.getElementById('btn-unduh-bku');
    if (btnBku) {
        btnBku.addEventListener('click', function () {
            const params = buildBkuFilterParams();
            if (!params) return;
            window.location.href = VERIF_BASE + '/transaksi/bku-cdk?' + params.toString();
        });
    }

    const btnSipd = document.getElementById('btn-unduh-sipd');
    if (btnSipd) {
        btnSipd.addEventListener('click', function () {
            const params = buildBkuFilterParams();
            if (!params) return;
            // SIPD hanya butuh periode/wilayah, bukan filter status/input/pencarian.
            params.delete('status');
            params.delete('input_dari');
            params.delete('input_sampai');
            params.delete('q');
            window.location.href = VERIF_BASE + '/transaksi/bku-sipd?' + params.toString();
        });
    }
});
</script>

<script>
// Tahap 3 — toggle strip detail & drawer aksi (class-based, tanpa ID; logic lama tak disentuh)
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.trx-expand').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const row = btn.closest('tr');
            if (!row) return;
            const open = row.classList.toggle('trx-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
    document.querySelectorAll('.trx-more-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const box = btn.closest('.trx-actions');
            if (!box) return;
            const open = box.classList.toggle('trx-more-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    // Pemilih jumlah data per halaman: muat ulang dengan per_page baru,
    // filter lain tetap terbawa, kembali ke halaman 1.
    const perPageSelect = document.getElementById('trxPerPage');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', function () {
            const params = new URLSearchParams(window.location.search);
            params.set('per_page', perPageSelect.value);
            params.delete('page');
            window.location.search = params.toString();
        });
    }
});
</script>
<script src="<?= base_url('js/transaksi-ui.js') ?>"></script>
