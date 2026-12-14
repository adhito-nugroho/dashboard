<?php
/**
 * Admin Dashboard — Verification Command Center
 * 
 * Variables from DashboardController::index():
 *   $tahun, $statusCounts, $recentPending, $recentActivity,
 *   $pendingBySeksi, $monthlyTrend, $pendingCount
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Helper: format rupiah
function formatRp(float $v): string {
    return 'Rp ' . number_format($v, 0, ',', '.');
}

// Helper: relative time
function timeAgo(string $datetime): string {
    $ts = strtotime($datetime);
    if (!$ts) return '-';
    $diff = time() - $ts;
    if ($diff < 60)    return 'Baru saja';
    if ($diff < 3600)  return floor($diff / 60) . ' menit lalu';
    if ($diff < 86400) return floor($diff / 3600) . ' jam lalu';
    if ($diff < 604800) return floor($diff / 86400) . ' hari lalu';
    return date('d M Y', $ts);
}

$bulanNames = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des'];
$bulanNamesFull = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
$periodeBulan = ($bulanNamesFull[(int) date('n')] ?? date('F')) . ' ' . date('Y');
$maxPendingSeksi = 0;
foreach ($pendingBySeksi as $ps) {
    if ((int) $ps['cnt'] > $maxPendingSeksi) $maxPendingSeksi = (int) $ps['cnt'];
}
?>

<style>
/* Scoped Dashboard Admin: perbaikan stacking agar panel tidak tertimpa header sticky.
   (Tidak menaikkan z-index header global supaya dropdown Bootstrap z-1000
   di halaman lain tidak tertutup header.) */
.admin-dash { position: relative; z-index: 1; }
.header { background: #ffffff; }
/* Guard: netralkan border/outline nyasar di kontainer teratas halaman ini */
.admin-dash, .admin-dash-header { border-top: 0; outline: none; box-shadow: none; }
/* Feed aktivitas bisa diklik */
.admin-feed-link:hover .admin-timeline__text { text-decoration: underline; }
/* Tombol primer Dashboard Admin = hijau brand sidebar (#1b2f23, hover #101d16).
   Properti background/border ditulis eksplisit karena style.css global
   meng-hardcode .btn-primary{background:var(--primary)} sehingga
   override variabel --bs-btn-bg saja tidak terbaca. */
.admin-dash .btn-primary {
    --bs-btn-bg: #1b2f23;
    --bs-btn-border-color: #1b2f23;
    --bs-btn-hover-bg: #101d16;
    --bs-btn-hover-border-color: #101d16;
    --bs-btn-active-bg: #101d16;
    --bs-btn-active-border-color: #101d16;
    --bs-btn-disabled-bg: #1b2f23;
    --bs-btn-disabled-border-color: #1b2f23;
    background: #1b2f23;
    border-color: #1b2f23;
}
.admin-dash .btn-primary:hover {
    background: #101d16;
    border-color: #101d16;
}
</style>

<div class="admin-dash">
    <!-- Header -->
    <div class="admin-dash-header d-flex flex-wrap justify-content-between align-items-end animate-fade-in-up">
        <div>
            <h2><i class="bi bi-shield-check me-2" style="color:var(--primary);"></i>Dashboard Admin</h2>
            <p>Pusat verifikasi transaksi anggaran — Tahun <strong style="color:var(--gray-600);"><?= $tahun ?></strong></p>
        </div>
        <div class="d-flex align-items-center gap-2 mt-2 mt-md-0">
            <form method="GET" action="<?= base_url() ?>" style="background:#fff;border:1px solid var(--gray-200);border-radius:var(--radius-full);padding:0.35rem 0.5rem 0.35rem 1rem;display:inline-flex;align-items:center;gap:0.5rem;box-shadow:var(--shadow-xs);">
                <i class="bi bi-calendar3" style="color:var(--primary);font-size:var(--fs-md);"></i>
                <select class="form-select form-select-sm border-0 bg-transparent fw-bold py-0" name="tahun" onchange="this.form.submit()" style="width:auto;cursor:pointer;box-shadow:none;color:var(--primary);font-size:var(--fs-base);padding-right:2rem;">
                    <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                    <option value="<?= $y ?>" <?= $tahun == $y ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </form>
        </div>
    </div>

    <!-- Antrian Verifikasi (dipindah ke atas, full-width) -->
    <div class="mb-4 animate-fade-in-up" style="animation-delay:0.02s;">
        <div class="admin-queue">
                <div class="admin-queue__header">
                    <div class="admin-queue__title">
                        <i class="bi bi-inbox" style="color:var(--warning);"></i>
                        Antrian Verifikasi
                        <?php if ($pendingCount > 0): ?>
                            <span class="admin-queue__count"><?= $pendingCount ?></span>
                        <?php endif; ?>
                    </div>
                    <a href="<?= base_url('transaksi') ?>?status=diajukan" class="btn btn-sm btn-outline-secondary px-3" style="font-size:var(--fs-sm);border-radius:var(--radius-full);">
                        Lihat Semua <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>

                <?php if (empty($recentPending)): ?>
                    <div class="admin-queue__empty" style="padding:0.75rem 1rem;max-height:80px;display:flex;align-items:center;justify-content:center;gap:0.5rem;">
                        <i class="bi bi-check-circle" style="font-size:1rem;display:inline;margin:0;opacity:0.5;"></i>
                        <span style="font-size:var(--fs-sm);font-weight:600;color:var(--gray-500);">Tidak ada transaksi menunggu verifikasi.</span>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th class="text-nowrap">Tanggal</th>
                                    <th>Seksi</th>
                                    <th>Rekening</th>
                                    <th class="text-nowrap">No. Dokumen</th>
                                    <th style="min-width:180px;width:30%;">Uraian</th>
                                    <th class="text-end text-nowrap">Nilai</th>
                                    <th class="text-center text-nowrap col-aksi" style="width:124px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentPending as $trx): ?>
                                <tr>
                                    <td class="align-middle text-nowrap">
                                        <span class="fw-medium text-dark"><?= date('d', strtotime($trx['tanggal'])) . ' ' . ($bulanNames[(int) date('n', strtotime($trx['tanggal']))] ?? date('M', strtotime($trx['tanggal']))) . ' ' . date('Y', strtotime($trx['tanggal'])) ?></span>
                                    </td>
                                    <td class="align-middle">
                                        <span style="font-size:var(--fs-sm);font-weight:700;color:var(--gray-700);background:var(--gray-50);border:1px solid var(--gray-200);padding:1px 6px;border-radius:4px;">
                                            <?= htmlspecialchars($trx['kode_seksi']) ?>
                                        </span>
                                    </td>
                                    <td class="align-middle">
                                        <span style="font-family:monospace;font-size:var(--fs-sm);color:var(--gray-600);background:var(--gray-50);border:1px solid var(--gray-200);padding:1px 6px;border-radius:4px;">
                                            <?= htmlspecialchars($trx['kode_rekening']) ?>
                                        </span>
                                    </td>
                                    <td class="align-middle text-nowrap">
                                        <span style="font-family:monospace;font-size:var(--fs-sm);color:var(--gray-600);" title="<?= htmlspecialchars($trx['nomor_bukti'] ?? '') ?>">
                                            <?= htmlspecialchars(trim((string)($trx['nomor_bukti'] ?? '')) !== '' ? $trx['nomor_bukti'] : '—') ?>
                                        </span>
                                    </td>
                                    <td class="align-middle">
                                        <div class="uraian-truncate" title="<?= htmlspecialchars($trx['uraian']) ?>">
                                            <?= htmlspecialchars($trx['uraian']) ?>
                                        </div>
                                    </td>
                                    <td class="align-middle text-end text-nowrap">
                                        <span class="fw-bold text-dark" style="font-family:monospace;font-size:var(--fs-base);">
                                            <?= number_format($trx['nilai'], 0, ',', '.') ?>
                                        </span>
                                    </td>
                                    <td class="align-middle text-center col-aksi">
                                        <div class="d-inline-flex align-items-center justify-content-center gap-2">
                                            <a href="<?= base_url('transaksi/show/' . $trx['id']) ?>" 
                                               class="quick-action-btn quick-action-btn--view"
                                               title="Detail">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <button type="button" 
                                                    class="quick-action-btn quick-action-btn--verify btn-dash-verif"
                                                    data-id="<?= $trx['id'] ?>"
                                                    data-nomor="<?= htmlspecialchars($trx['nomor_bukti'] ?? '') ?>"
                                                    data-nilai="Rp <?= number_format((float)$trx['nilai'], 0, ',', '.') ?>"
                                                    title="Verifikasi">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                            <button type="button" 
                                                    class="quick-action-btn quick-action-btn--reject btn-dash-tolak"
                                                    data-id="<?= $trx['id'] ?>"
                                                    data-nomor="<?= htmlspecialchars($trx['nomor_bukti'] ?? '') ?>"
                                                    data-nilai="Rp <?= number_format((float)$trx['nilai'], 0, ',', '.') ?>"
                                                    title="Tolak">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
    </div>

    <!-- BARIS 1 (baru) — Serapan Anggaran -->
    <?php
        $stTotal = $serapanTotal ?? ['pagu' => 0, 'realisasi' => 0, 'sisa' => 0, 'persen' => 0];
        $stOver = $stTotal['persen'] > 100;
        $stBarColor = $stOver ? '#dc2626' : '#1b2f23';
    ?>
    <div class="card border-0 shadow-sm rounded-4 mb-4 p-3 p-md-4 bg-white animate-fade-in-up" style="border: 1px solid #e2e8f0 !important;">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
            <div>
                <span class="badge fw-semibold" style="font-size:0.7rem;background:#eef2ff;color:var(--primary);border:1px solid #c7d2fe;">
                    SERAPAN ANGGARAN <?= $tahun ?>
                </span>
                <div class="fw-bold font-monospace mt-1" style="font-size:1.9rem;line-height:1.1;color:<?= $stBarColor ?>;white-space:nowrap;">
                    <?= number_format($stTotal['persen'], 2) ?>%
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <div class="px-3 py-2 rounded-3 border" style="background:#f8fafc;border-color:#e2e8f0 !important;min-width:150px;">
                    <div class="text-muted" style="font-size:0.7rem;">Realisasi</div>
                    <div class="fw-bold font-monospace text-dark" style="font-size:0.95rem;">Rp <?= number_format($stTotal['realisasi'], 0, ',', '.') ?></div>
                </div>
                <div class="px-3 py-2 rounded-3 border" style="background:#eef2ff;border-color:#c7d2fe !important;min-width:150px;">
                    <div class="text-muted" style="font-size:0.7rem;">Pagu Anggaran</div>
                    <div class="fw-bold font-monospace text-dark" style="font-size:0.95rem;">Rp <?= number_format($stTotal['pagu'], 0, ',', '.') ?></div>
                </div>
                <div class="px-3 py-2 rounded-3 border" style="background:<?= $stOver ? '#fef2f2' : '#f0fdf4' ?>;border-color:<?= $stOver ? '#fecaca' : '#bbf7d0' ?> !important;min-width:150px;">
                    <div class="text-muted" style="font-size:0.7rem;">Sisa Pagu</div>
                    <div class="fw-bold font-monospace" style="font-size:0.95rem;color:<?= $stOver ? '#dc2626' : 'var(--success)' ?>;">Rp <?= number_format($stTotal['sisa'], 0, ',', '.') ?></div>
                </div>
            </div>
        </div>
        <div class="progress" style="height:10px;border-radius:6px;background:#eef1f8;">
            <div class="progress-bar" role="progressbar" style="width:<?= min($stTotal['persen'], 100) ?>%;border-radius:6px;background:<?= $stBarColor ?>;" aria-valuenow="<?= round($stTotal['persen'], 2) ?>" aria-valuemin="0" aria-valuemax="100"></div>
        </div>
    </div>

    <!-- Widget Saldo Kas/Bank (UP/GU) -->
    <?php if (!empty($kasRingkasan)): ?>
    <div class="card border-0 shadow-sm rounded-4 mb-4 p-3 bg-white animate-fade-in-up" style="border: 1px solid #e2e8f0 !important;">
        <!-- Baris atas: label periode (kiri) + tombol Kelola (kanan) -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold" style="font-size:0.7rem;">
                    KAS & BANK (UP/GU)
                </span>
                <span class="text-muted small">Periode <?= htmlspecialchars($periodeBulan) ?></span>
            </div>
            <a href="<?= base_url('kas-bank') ?>" class="btn btn-primary btn-sm fw-semibold px-3 py-2 rounded-3 shadow-sm d-inline-flex align-items-center gap-2">
                <i class="bi bi-arrow-right-circle"></i>
                <span>Kelola Kas & GU</span>
            </a>
        </div>

        <!-- Baris utama: saldo (kiri) + 3 metrik sejajar sama tinggi (kanan) -->
        <div class="row g-3 align-items-stretch">
            <div class="col-12 col-xl-5 d-flex align-items-center gap-3">
                <div class="p-3 rounded-4 bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center flex-shrink-0" style="width: 50px; height: 50px;">
                    <i class="bi bi-bank2 fs-4"></i>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2 mb-0.5">
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-0.5" style="font-size:0.7rem;">
                            <i class="bi bi-check-circle me-1"></i>Saldo Kas Riil
                        </span>
                    </div>
                    <div class="h3 fw-bold mb-0 font-monospace text-dark" style="white-space:nowrap;font-size:clamp(1.1rem, 1.1rem + 1vw, 1.75rem);">
                        Rp <?= number_format($kasRingkasan['saldo_kas_saat_ini'], 0, ',', '.') ?>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-7">
                <div class="row row-cols-1 row-cols-sm-3 g-2 h-100">
                    <!-- GU Menunggu Cair -->
                    <div class="col d-flex">
                        <div class="w-100 h-100 px-3 py-2 rounded-3 border" style="background: #fffbeb; border-color: #fde68a !important;">
                            <div class="text-xs fw-semibold text-warning-emphasis" style="font-size:0.72rem;">
                                <i class="bi bi-hourglass-split me-1"></i>GU Menunggu Cair (SPJ Lalu):
                            </div>
                            <div class="fw-bold font-monospace text-warning-emphasis fs-6 mb-0 mt-1">
                                Rp <?= number_format($kasRingkasan['gu_menunggu_cair'], 0, ',', '.') ?>
                            </div>
                            <div class="text-muted mt-1" style="font-size:0.65rem;">
                                <i class="bi bi-plus-circle me-1"></i>menambah proyeksi
                            </div>
                        </div>
                    </div>

                    <!-- Belanja Siap GU -->
                    <div class="col d-flex">
                        <div class="w-100 h-100 px-3 py-2 rounded-3 border" style="background: #f8fafc; border-color: #e2e8f0 !important;">
                            <div class="text-xs fw-semibold" style="color: #475569; font-size:0.72rem;">
                                <svg class="me-1" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px;"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/></svg>Belanja Bulan Ini (Siap GU):
                            </div>
                            <div class="fw-bold font-monospace fs-6 mb-0 mt-1" style="color: #334155;">
                                Rp <?= number_format($kasRingkasan['belanja_siap_gu'], 0, ',', '.') ?>
                            </div>
                            <div class="text-muted mt-1" style="font-size:0.65rem;">
                                <i class="bi bi-dash-circle me-1"></i>belum termasuk proyeksi
                            </div>
                        </div>
                    </div>

                    <!-- Proyeksi Kas Setelah Cair -->
                    <div class="col d-flex">
                        <div class="w-100 h-100 px-3 py-2 rounded-3 border" style="background: #f0fdf4; border-color: #bbf7d0 !important;" title="Saldo Kas Riil + GU yang menunggu pencairan">
                            <div class="text-xs fw-semibold text-success" style="font-size:0.72rem;">
                                <svg class="me-1" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px;"><path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/></svg>Hasil Proyeksi:
                            </div>
                            <div class="fw-bold font-monospace text-success fs-6 mb-0 mt-1">
                                Rp <?= number_format($kasRingkasan['proyeksi_kas_setelah_cair'], 0, ',', '.') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Rumus proyeksi (angka dari variabel yang sama seperti sebelumnya, TIDAK diubah) -->
        <div class="mt-3 pt-3 border-top">
            <div class="d-flex flex-wrap align-items-center gap-2 font-monospace" style="font-size:0.8rem;">
                <span class="badge bg-success-subtle text-success border border-success-subtle fw-semibold" style="font-size:0.68rem;">
                    <i class="bi bi-graph-up-arrow me-1"></i>Proyeksi
                </span>
                <span class="text-muted">Saldo Kas</span>
                <strong class="text-dark">Rp <?= number_format($kasRingkasan['saldo_kas_saat_ini'], 0, ',', '.') ?></strong>
                <span class="text-muted">+</span>
                <span class="text-muted">GU Menunggu Cair</span>
                <strong class="text-warning-emphasis">Rp <?= number_format($kasRingkasan['gu_menunggu_cair'], 0, ',', '.') ?></strong>
                <span class="text-muted">=</span>
                <strong class="text-success">Proyeksi Rp <?= number_format($kasRingkasan['proyeksi_kas_setelah_cair'], 0, ',', '.') ?></strong>
            </div>
            <div class="text-muted mt-1" style="font-size:0.66rem;">
                <i class="bi bi-info-circle me-1"></i>jika SPJ diajukan dan cair
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Row 1: Status Summary Cards -->
    <div class="row g-3 mb-4 animate-fade-in-up" style="animation-delay:0.05s;">
        <!-- Menunggu Verifikasi -->
        <div class="col-6 col-lg-4">
            <a href="<?= base_url('transaksi') ?>?status=diajukan&tahun=<?= $tahun ?>" class="admin-stat-card admin-stat-card--pending">
                <div class="d-flex align-items-start justify-content-between mb-2">
                    <div class="admin-stat-card__icon">
                        <i class="bi bi-clock-history"></i>
                    </div>
                </div>
                <div class="admin-stat-card__count"><?= $statusCounts['diajukan']['count'] ?></div>
                <div class="admin-stat-card__label">Menunggu Verifikasi</div>
                <div class="admin-stat-card__value mt-1"><?= formatRp($statusCounts['diajukan']['total']) ?></div>
            </a>
        </div>

        <!-- Terverifikasi -->
        <div class="col-6 col-lg-4">
            <a href="<?= base_url('transaksi') ?>?status=diverifikasi&tahun=<?= $tahun ?>" class="admin-stat-card admin-stat-card--verified">
                <div class="d-flex align-items-start justify-content-between mb-2">
                    <div class="admin-stat-card__icon">
                        <i class="bi bi-check-circle"></i>
                    </div>
                </div>
                <div class="admin-stat-card__count"><?= $statusCounts['diverifikasi']['count'] ?></div>
                <div class="admin-stat-card__label">Terverifikasi</div>
                <div class="admin-stat-card__value mt-1"><?= formatRp($statusCounts['diverifikasi']['total']) ?></div>
            </a>
        </div>

        <!-- Ditolak -->
        <div class="col-6 col-lg-4">
            <a href="<?= base_url('transaksi') ?>?status=ditolak&tahun=<?= $tahun ?>" class="admin-stat-card admin-stat-card--rejected">
                <div class="d-flex align-items-start justify-content-between mb-2">
                    <div class="admin-stat-card__icon">
                        <i class="bi bi-x-circle"></i>
                    </div>
                </div>
                <div class="admin-stat-card__count"><?= $statusCounts['ditolak']['count'] ?></div>
                <div class="admin-stat-card__label">Ditolak</div>
                <div class="admin-stat-card__value mt-1"><?= formatRp($statusCounts['ditolak']['total']) ?></div>
            </a>
        </div>

        <!-- Total -->
        <!-- disembunyikan sementara: duplikat penuh dari kartu Terverifikasi, grid diset 3 kolom -->
        <!--
        <div class="col-6 col-lg-3">
            <a href="<?= base_url('transaksi') ?>?tahun=<?= $tahun ?>" class="admin-stat-card admin-stat-card--total">
                <div class="d-flex align-items-start justify-content-between mb-2">
                    <div class="admin-stat-card__icon">
                        <i class="bi bi-receipt-cutoff"></i>
                    </div>
                </div>
                <div class="admin-stat-card__count"><?= $statusCounts['all']['count'] ?></div>
                <div class="admin-stat-card__label">Total Transaksi</div>
                <div class="admin-stat-card__value mt-1"><?= formatRp($statusCounts['all']['total']) ?></div>
            </a>
        </div>
        -->
    </div>

    <!-- Row 2: Serapan per Seksi + Aktivitas Terkini -->
    <div class="row g-3 mb-4 animate-fade-in-up" style="animation-delay:0.05s;">
        <div class="col-12 col-lg-6">
            <!-- Serapan per Seksi (posisi menggantikan Pending per Seksi) -->
            <div class="admin-panel h-100">
                <div class="admin-panel__header">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px;"><path d="M3 3v18h18"/><path d="M7 15l4-6 4 3 5-7"/></svg>
                    Serapan per Seksi
                </div>
                <div class="admin-panel__body">
                    <?php $spList = $serapanPerSeksi ?? []; ?>
                    <?php if (empty($spList)): ?>
                        <div class="text-center d-flex align-items-center justify-content-center gap-2" style="padding:0.75rem 1rem;max-height:80px;color:var(--gray-400);font-size:var(--fs-sm);">
                            <i class="bi bi-check-circle" style="font-size:1rem;opacity:0.5;"></i>
                            <span>Belum ada data serapan.</span>
                        </div>
                    <?php else: ?>
                        <?php foreach ($spList as $sp):
                            $spPct = (float) ($sp['persen'] ?? 0);
                            $spW = max(4, (int) min(100, $spPct));
                            $isYatim = ((int) ($sp['id'] ?? 0)) === 0;
                            $spBar = ((float) ($sp['pagu'] ?? 0)) <= 0 ? '#94a3b8' : ($spPct > 100 ? '#dc2626' : '#1b2f23');
                            $spPctClass = $isYatim ? 'seksi-meter__pct--warn' : ($spPct > 100 ? 'seksi-meter__pct--over' : '');
                            $spTip = htmlspecialchars(($sp['nama_seksi'] ?? '') . ' — Rp ' . number_format((float) ($sp['realisasi'] ?? 0), 0, ',', '.') . ' dari Rp ' . number_format((float) ($sp['pagu'] ?? 0), 0, ',', '.') . ' (' . number_format($spPct, 2) . '%)');
                            if ($isYatim) {
                                $spTip .= ' — transaksi/pagu yang rantainya putus (tidak masuk seksi mana pun)';
                            }
                        ?>
                        <div class="seksi-meter" title="<?= $spTip ?>">
                            <div class="seksi-meter__top">
                                <div class="seksi-meter__name">
                                    <span class="seksi-meter__code" title="<?= htmlspecialchars($sp['nama_seksi'] ?? '') ?>"><?= htmlspecialchars($sp['kode_seksi']) ?></span>
                                    <span class="seksi-meter__pct <?= $spPctClass ?>"><?= number_format($spPct, 1) ?>%</span>
                                </div>
                                <div class="seksi-meter__value"><?= formatRp((float) ($sp['realisasi'] ?? 0)) ?></div>
                            </div>
                            <div class="seksi-meter__track">
                                <div class="seksi-meter__fill" style="width:<?= $spW ?>%;background:<?= $isYatim ? '#f59e0b' : $spBar ?>;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <!-- Aktivitas Terkini -->
            <div class="admin-panel h-100">
                <div class="admin-panel__header">
                    <i class="bi bi-clock-history" style="color:var(--primary);"></i>
                    Aktivitas Terkini
                </div>
                <div class="admin-panel__body" style="padding-top:0.5rem;padding-bottom:0.5rem;">
                    <?php if (empty($recentActivity)): ?>
                        <div class="text-center py-3" style="color:var(--gray-400);font-size:var(--fs-sm);">
                            Belum ada aktivitas verifikasi
                        </div>
                    <?php else: ?>
                        <ul class="admin-timeline">
                            <?php foreach ($recentActivity as $act): 
                                $isVerified = $act['status'] === 'diverifikasi';
                                $icon = $isVerified ? 'verified' : 'rejected';
                                $verb = $isVerified ? 'memverifikasi' : 'menolak';
                                $feedUraian = trim((string)($act['uraian'] ?? ''));
                                if (function_exists('mb_strimwidth')) {
                                    $feedUraian = mb_strimwidth($feedUraian, 0, 60, '…');
                                } elseif (strlen($feedUraian) > 60) {
                                    $feedUraian = substr($feedUraian, 0, 60) . '…';
                                }
                                $feedTs = strtotime($act['diverifikasi_at'] ?? '');
                                $feedPrefix = trim((string)($act['nomor_bukti'] ?? '')) !== '' ? '[' . $act['nomor_bukti'] . '] ' : '';
                            ?>
                            <li class="admin-timeline__item">
                                <div class="admin-timeline__dot admin-timeline__dot--<?= $icon ?>"></div>
                                <a href="<?= base_url('transaksi/show/' . (int)$act['id']) ?>" class="admin-feed-link" style="color:inherit;text-decoration:none;display:flex;gap:0.5rem;align-items:flex-start;flex:1;min-width:0;" title="Lihat Detail Transaksi">
                                    <div class="admin-timeline__text">
                                        <strong><?= htmlspecialchars($act['kode_seksi']) ?></strong>
                                        <span class="badge <?= $isVerified ? 'text-success-emphasis bg-success-subtle border border-success-subtle' : 'text-danger-emphasis bg-danger-subtle border border-danger-subtle' ?>" style="font-size:0.62rem;vertical-align:-1px;">
                                            <i class="bi <?= $isVerified ? 'bi-check-circle-fill' : 'bi-x-circle-fill' ?> me-1"></i><?= $isVerified ? 'Terverifikasi' : 'Ditolak' ?>
                                        </span>
                                        <span style="color:var(--gray-800);font-weight:600;"><?= formatRp((float)$act['nilai']) ?></span>
                                        <?php if ($feedUraian !== ''): ?>
                                            <span class="d-block text-truncate" style="color:var(--gray-500);font-weight:400;max-width:100%;" title="<?= htmlspecialchars($feedPrefix . ($act['uraian'] ?? '')) ?>"><?= htmlspecialchars($feedPrefix . $feedUraian) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="admin-timeline__time" <?= $feedTs ? 'title="' . date('d', $feedTs) . ' ' . ($bulanNames[(int) date('n', $feedTs)] ?? date('M', $feedTs)) . ' ' . date('Y, H:i', $feedTs) . '"' : '' ?>><?= $feedTs ? date('d', $feedTs) . ' ' . ($bulanNames[(int) date('n', $feedTs)] ?? date('M', $feedTs)) . ' ' . date('H:i', $feedTs) : '' ?></div>
                                </a>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Row 3: Pending per Seksi + Monthly Trend -->
    <div class="row g-3 animate-fade-in-up" style="animation-delay:0.15s;">
        <!-- Pending per Seksi -->
        <div class="col-12 col-lg-4">
            <div class="admin-panel">
                <div class="admin-panel__header">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--warning)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px;"><path d="M3 3v18h18"/><path d="M7 15l4-6 4 3 5-7"/></svg>
                    Pending per Seksi
                </div>
                <div class="admin-panel__body" style="max-height:360px;overflow-y:auto;">
                    <?php if (empty($pendingBySeksi)): ?>
                        <div class="text-center d-flex align-items-center justify-content-center gap-2" style="padding:0.75rem 1rem;max-height:80px;color:var(--gray-400);font-size:var(--fs-sm);">
                            <i class="bi bi-check-circle" style="font-size:1rem;opacity:0.5;"></i>
                            <span>Tidak ada transaksi pending.</span>
                        </div>
                    <?php else: ?>
                        <?php foreach ($pendingBySeksi as $ps):
                            $pct = $maxPendingSeksi > 0 ? ((int)$ps['cnt'] / $maxPendingSeksi) * 100 : 0;
                        ?>
                        <div class="seksi-bar-row" title="<?= htmlspecialchars(($ps['nama_seksi'] ?? '') . ' — ' . (int)$ps['cnt'] . ' transaksi pending — ' . formatRp((float)$ps['total_nilai'])) ?>">
                            <div class="seksi-bar-info">
                                <span class="seksi-bar-label"><?= htmlspecialchars($ps['kode_seksi']) ?></span>
                                <span class="seksi-bar-name"><?= htmlspecialchars($ps['nama_seksi'] ?? '') ?></span>
                            </div>
                            <div class="seksi-bar-track">
                                <div class="seksi-bar-fill" style="width:<?= max(8, $pct) ?>%;">
                                    <span><?= (int)$ps['cnt'] ?></span>
                                </div>
                            </div>
                            <div class="seksi-bar-value"><?= formatRp((float)$ps['total_nilai']) ?></div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Monthly Trend -->
        <div class="col-12 col-lg-8">
            <div class="admin-trend h-100">
                <div class="admin-trend__header">
                    <span id="trendTitle">
                        <i class="bi bi-graph-up" style="color:var(--primary);"></i>
                        Tren Transaksi Bulanan <?= $tahun ?> (jumlah transaksi)
                    </span>
                    <span class="btn-group btn-group-sm ms-auto" role="group" aria-label="Mode chart">
                        <button type="button" class="btn btn-outline-secondary active" id="trendModeCount" aria-pressed="true">Jumlah Transaksi</button>
                        <button type="button" class="btn btn-outline-secondary" id="trendModeValue" aria-pressed="false">Nilai (Rp)</button>
                    </span>
                </div>
                <div class="admin-trend__body">
                    <canvas id="adminTrendChart" height="85"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tolak (Dashboard) -->
<div class="modal fade" id="modalDashTolak" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form class="modal-content border-0 shadow" id="formDashTolak" method="POST">
            <div class="modal-header py-2" style="background:var(--status-danger-bg);border-bottom:1px solid var(--status-danger-border);">
                <h6 class="modal-title fw-bold" style="color:var(--danger);font-size:var(--fs-base);"><i class="bi bi-x-circle me-2"></i>Tolak Transaksi</h6>
                <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="rounded-3 border p-2 mb-3" style="background:var(--gray-50);border-color:var(--gray-200) !important;">
                    <div class="d-flex justify-content-between gap-2" style="font-size:var(--fs-sm);">
                        <span class="text-muted">No. Dokumen</span>
                        <span class="fw-semibold text-dark text-end" id="tolakNomor">—</span>
                    </div>
                    <div class="d-flex justify-content-between gap-2 mt-1" style="font-size:var(--fs-sm);">
                        <span class="text-muted">Nilai</span>
                        <span class="fw-bold text-dark" id="tolakNilai">—</span>
                    </div>
                </div>
                <label for="dashCatatan" class="form-label" style="font-size:var(--fs-sm);font-weight:600;color:var(--gray-600);">Alasan Penolakan</label>
                <textarea id="dashCatatan" name="catatan_verifikasi" class="form-control form-control-sm" rows="3" placeholder="Tuliskan alasan..." required style="font-size:var(--fs-sm);"></textarea>
            </div>
            <div class="modal-footer py-2 border-top">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-danger">Tolak</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Verifikasi (Dashboard) -->
<div class="modal fade" id="modalDashVerif" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-header py-2" style="background:var(--status-success-bg);border-bottom:1px solid var(--status-success-border);">
                <h6 class="modal-title fw-bold" style="color:var(--success);font-size:var(--fs-base);"><i class="bi bi-check-circle me-2"></i>Verifikasi Transaksi</h6>
                <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="rounded-3 border p-2 mb-2" style="background:var(--gray-50);border-color:var(--gray-200) !important;">
                    <div class="d-flex justify-content-between gap-2" style="font-size:var(--fs-sm);">
                        <span class="text-muted">No. Dokumen</span>
                        <span class="fw-semibold text-dark text-end" id="verifNomor">—</span>
                    </div>
                    <div class="d-flex justify-content-between gap-2 mt-1" style="font-size:var(--fs-sm);">
                        <span class="text-muted">Nilai</span>
                        <span class="fw-bold text-dark" id="verifNilai">—</span>
                    </div>
                </div>
                <div class="mb-2">
                    <label for="dashVerifDana" class="form-label small fw-semibold mb-1">Dibayar dari Dana</label>
                    <select id="dashVerifDana" class="form-select form-select-sm">
                        <option value="">GU — Ganti Uang (default)</option>
                        <?php foreach (($pengajuanTuOptions ?? []) as $tu): ?>
                            <option value="<?= (int) $tu['id'] ?>">TU — <?= htmlspecialchars((string) ($tu['sub_kegiatan_label'] ?? '')) ?><?= !empty($tu['kode_rekening_gabungan']) ? ' · Rek ' . htmlspecialchars((string) $tu['kode_rekening_gabungan']) : '' ?> · sisa Rp <?= number_format((float) ($tu['sisa_tersedia'] ?? 0), 0, ',', '.') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="mb-0 text-muted" style="font-size:var(--fs-sm);">Setujui transaksi ini?</p>
            </div>
            <div class="modal-footer py-2 border-top">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-sm btn-success" id="verifConfirm">Verifikasi</button>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>

<script>
(function() {
    'use strict';

    // ── Quick Actions: Verify (konfirmasi via modal, tampil no. dokumen + nilai) ──
    let verifyId = null;
    const modalVerif   = document.getElementById('modalDashVerif');
    const verifNomorEl = document.getElementById('verifNomor');
    const verifNilaiEl = document.getElementById('verifNilai');

    function submitVerifikasi(id) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = BASE_URL + 'transaksi/verifikasi/' + id;
        form.style.display = 'none';
        const danaSel = document.getElementById('dashVerifDana');
        const danaInput = document.createElement('input');
        danaInput.type = 'hidden';
        danaInput.name = 'pengajuan_tu_id';
        danaInput.value = danaSel ? danaSel.value : '';
        form.appendChild(danaInput);
        document.body.appendChild(form);
        form.submit();
    }

    document.querySelectorAll('.btn-dash-verif').forEach(btn => {
        btn.addEventListener('click', function() {
            verifyId = this.dataset.id;
            const nomor = this.dataset.nomor || '—';
            const nilai = this.dataset.nilai || '—';
            if (!modalVerif) {
                if (!confirm('Verifikasi transaksi ' + (nomor !== '—' ? nomor : '#' + verifyId) + ' (' + nilai + ')?')) return;
                submitVerifikasi(verifyId);
                return;
            }
            if (verifNomorEl) verifNomorEl.textContent = nomor;
            if (verifNilaiEl) verifNilaiEl.textContent = nilai;
            const dashDanaSel = document.getElementById('dashVerifDana');
            if (dashDanaSel) dashDanaSel.value = '';
            new bootstrap.Modal(modalVerif).show();
        });
    });

    const verifConfirmBtn = document.getElementById('verifConfirm');
    if (verifConfirmBtn) {
        verifConfirmBtn.addEventListener('click', function() {
            if (verifyId) submitVerifikasi(verifyId);
        });
    }

    // ── Quick Actions: Reject (info no. dokumen + nilai) ──
    let rejectId = null;
    const modalTolak   = document.getElementById('modalDashTolak');
    const formTolak    = document.getElementById('formDashTolak');
    const tolakNomorEl = document.getElementById('tolakNomor');
    const tolakNilaiEl = document.getElementById('tolakNilai');

    document.querySelectorAll('.btn-dash-tolak').forEach(btn => {
        btn.addEventListener('click', function() {
            rejectId = this.dataset.id;
            if (tolakNomorEl) tolakNomorEl.textContent = this.dataset.nomor || '—';
            if (tolakNilaiEl) tolakNilaiEl.textContent = this.dataset.nilai || '—';
            formTolak.action = BASE_URL + 'transaksi/tolak/' + rejectId;
            new bootstrap.Modal(modalTolak).show();
        });
    });

    // ── Chart: Monthly Trend ──
    const ctx = document.getElementById('adminTrendChart');
    if (ctx) {
        const monthLabels = <?= json_encode(array_values($bulanNames)) ?>;
        const trendData   = <?= json_encode(array_values($monthlyTrend)) ?>;
        const valueTrend  = <?= json_encode($monthlyValueTrend ?? ['diajukan' => array_fill(0, 12, 0), 'diverifikasi' => array_fill(0, 12, 0), 'ditolak' => array_fill(0, 12, 0)]) ?>;

        const diajukan     = trendData.map(d => d.diajukan);
        const diverifikasi = trendData.map(d => d.diverifikasi);
        const ditolak      = trendData.map(d => d.ditolak);

        const isAllZero = arr => arr.every(v => v == 0);
        let trendMode = 'count'; // 'count' | 'value'

        const trendChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: monthLabels,
                datasets: [
                    {
                        label: 'Diajukan',
                        data: diajukan,
                        hidden: isAllZero(diajukan),
                        backgroundColor: 'rgba(245, 158, 11, 0.7)',
                        borderColor: '#f59e0b',
                        borderWidth: 1,
                        borderRadius: 4,
                        barPercentage: 0.7,
                        categoryPercentage: 0.8,
                        maxBarThickness: 48
                    },
                    {
                        label: 'Terverifikasi',
                        data: diverifikasi,
                        hidden: isAllZero(diverifikasi),
                        backgroundColor: 'rgba(5, 150, 105, 0.7)',
                        borderColor: '#059669',
                        borderWidth: 1,
                        borderRadius: 4,
                        barPercentage: 0.7,
                        categoryPercentage: 0.8,
                        maxBarThickness: 48
                    },
                    {
                        label: 'Ditolak',
                        data: ditolak,
                        hidden: isAllZero(ditolak),
                        backgroundColor: 'rgba(220, 38, 38, 0.5)',
                        borderColor: '#dc2626',
                        borderWidth: 1,
                        borderRadius: 4,
                        barPercentage: 0.7,
                        categoryPercentage: 0.8,
                        maxBarThickness: 48
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                font: { family: 'Inter' },
                plugins: {
                    legend: {
                        position: 'top',
                        align: 'end',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'rectRounded',
                            padding: 16,
                            font: { size: 11, family: 'Inter', weight: '600' },
                            filter: function(legendItem, chartData) {
                                const ds = chartData.datasets[legendItem.datasetIndex];
                                return ds && !(ds.data || []).every(v => v == 0);
                            }
                        }
                    },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        titleFont: { size: 12, family: 'Inter', weight: '700' },
                        bodyFont: { size: 11, family: 'Inter' },
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: function(c) {
                                if (trendMode === 'value') {
                                    return ' ' + c.dataset.label + ': Rp ' + Number(c.raw).toLocaleString('id-ID');
                                }
                                return ' ' + c.dataset.label + ': ' + c.raw + ' transaksi';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: {
                            font: { size: 11, family: 'Inter', weight: '600' },
                            color: '#94a3b8'
                        }
                    },
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Jumlah Transaksi',
                            color: '#64748b',
                            font: { size: 11, family: 'Inter', weight: '600' }
                        },
                        ticks: {
                            maxTicksLimit: 6,
                            precision: 0,
                            font: { size: 11, family: 'Inter' },
                            color: '#94a3b8'
                        },
                        grid: {
                            color: 'rgba(0,0,0,0.04)',
                            drawBorder: false
                        }
                    }
                }
            }
        });

        // ── Chart mode toggle: Jumlah Transaksi / Nilai (Rp) ──
        const trendTitleEl = document.getElementById('trendTitle');
        const btnModeCount = document.getElementById('trendModeCount');
        const btnModeValue = document.getElementById('trendModeValue');
        const trendYear = <?= json_encode($tahun) ?>;
        const countSeries = { diajukan: diajukan, diverifikasi: diverifikasi, ditolak: ditolak };

        function seriesKey(label) {
            return label === 'Diajukan' ? 'diajukan' : (label === 'Terverifikasi' ? 'diverifikasi' : 'ditolak');
        }

        function setTrendMode(mode) {
            trendMode = mode;
            const src = mode === 'value' ? valueTrend : countSeries;
            trendChart.data.datasets.forEach(ds => {
                ds.data = src[seriesKey(ds.label)] || [];
            });
            const yScale = trendChart.options.scales && trendChart.options.scales.y;
            if (yScale && yScale.title) {
                yScale.title.text = (mode === 'value' ? 'Nilai (Rp)' : 'Jumlah Transaksi');
            }
            trendChart.update();
            if (trendTitleEl) {
                trendTitleEl.innerHTML = '<i class="bi bi-graph-up" style="color:var(--primary);"></i> '
                    + 'Tren Transaksi Bulanan ' + trendYear
                    + (mode === 'value' ? ' (nilai (Rp))' : ' (jumlah transaksi)');
            }
            if (btnModeCount && btnModeValue) {
                const isValue = mode === 'value';
                btnModeCount.classList.toggle('active', !isValue);
                btnModeValue.classList.toggle('active', isValue);
                btnModeCount.setAttribute('aria-pressed', String(!isValue));
                btnModeValue.setAttribute('aria-pressed', String(isValue));
            }
        }

        if (btnModeCount) btnModeCount.addEventListener('click', () => setTrendMode('count'));
        if (btnModeValue) btnModeValue.addEventListener('click', () => setTrendMode('value'));
    }
})();
</script>
