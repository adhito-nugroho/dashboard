<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
<style>
[x-cloak] { display: none !important; }
.uraian-clamp {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    text-overflow: ellipsis;
    word-break: break-word;
}
.btn-action-icon {
    width: 32px;
    height: 32px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    font-size: 0.825rem;
    line-height: 1;
    transition: all 0.15s ease;
}
.btn-action-icon:hover {
    transform: translateY(-1px);
}
/* Mode Compact / Density */
.table-compact th,
.table-compact td {
    padding-top: 0.35rem !important;
    padding-bottom: 0.35rem !important;
    padding-left: 0.6rem !important;
    padding-right: 0.6rem !important;
    font-size: 0.8rem !important;
}
.table-compact .btn-action-icon {
    width: 28px !important;
    height: 28px !important;
    font-size: 0.75rem !important;
}
.table-compact .badge {
    padding: 0.2rem 0.5rem !important;
    font-size: 0.7rem !important;
}
.table-compact .mobile-tx-card {
    padding: 0.65rem 0.85rem !important;
    margin-bottom: 0.6rem !important;
}
/* Visual Grouping Surat Tugas Rombongan */
.st-group-row {
    background-color: #f6faf7;
}
.st-group-row:hover {
    background-color: #eef4ef;
}
/* Tema hijau halaman: override aksen bersama */
.ux-filter-toggle { color: #1b4332; }
.ux-expand-btn { color: #166534; }
.pagination .page-item.active .page-link {
    background-color: #1b4332;
    border-color: #1b4332;
    color: #fff;
}
.pagination .page-link { color: #1b4332; }
.pagination .page-link:hover { color: #14532d; }
.filter-pill {
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 700;
    padding: 0.35rem 0.85rem;
    border: 1px solid #e2e8f0;
    background: #fff;
    color: #475569;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    transition: all 0.15s;
}
.filter-pill.active {
    background: #1b4332;
    color: #fff;
    border-color: #1b4332;
    box-shadow: 0 2px 6px rgba(27,67,50,0.25);
}
.filter-pill:hover { text-decoration: none; border-color: #1b4332; color: #1b4332; }
.filter-pill.active:hover { color: #fff; }
.filter-pill .count-badge {
    background: #f1f5f9;
    color: #334155;
    font-size: 0.7rem;
    font-weight: 700;
    padding: 0.1rem 0.35rem;
    border-radius: 999px;
    min-width: 1.1rem;
    text-align: center;
    line-height: 1.2;
}
.filter-pill.active .count-badge {
    background: rgba(255,255,255,0.22);
    color: #fff;
}
.pill-scroll {
    overflow-x: auto;
    white-space: nowrap;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}
.pill-scroll::-webkit-scrollbar { display: none; }
.filter-card {
    border-bottom: 1px solid #e2e8f0;
}
.search-wrap {
    position: relative;
}
.search-clear {
    position: absolute;
    right: 0.55rem;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: #94a3b8;
    font-size: 1rem;
    line-height: 1;
    cursor: pointer;
    display: none;
    padding: 0.15rem;
}
.search-clear.visible { display: block; }
.search-clear:hover { color: #334155; }
@media (max-width: 767.98px) {
    .pill-scroll { flex-wrap: nowrap !important; overflow-x: auto; padding-bottom: 0.25rem; }
    .filter-month-year { flex: 0 0 100% !important; max-width: 100% !important; }
    .search-col, .btn-col { flex: 0 0 100% !important; max-width: 100% !important; }
    .btn-col .btn { width: 100%; }
}
.jenis-chip {
    font-size: 0.7rem;
    font-weight: 700;
    padding: 0.18rem 0.45rem;
    border-radius: 999px;
    border: 1px solid;
    white-space: nowrap;
}
.jenis-chip.perjadin { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
.jenis-chip.belanja { background: #f0fdf4; color: #15803d; border-color: #bbf7d0; }
.jenis-chip.honorarium { background: #faf5ff; color: #7c3aed; border-color: #e9d5ff; }
.jenis-chip.lainnya { background: #f1f5f9; color: #475569; border-color: #cbd5e1; }
.table-sticky-wrap {
    max-height: 62vh;
    overflow: auto;
}
.table-sticky-wrap thead th {
    position: sticky;
    top: 0;
    z-index: 5;
    background: #f8fafc !important;
    box-shadow: 0 1px 0 #e2e8f0;
}
.mobile-tx-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 1rem;
    margin-bottom: 0.9rem;
    border-left: 4px solid #3b82f6;
}
.mobile-tx-card .mc-label {
    font-size: 0.68rem;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    margin-bottom: 0.15rem;
}
.mobile-tx-card .mc-value { font-size: 0.875rem; color: #0f172a; margin-bottom: 0.6rem; }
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
/* Rekap nilai transaksi (seluruh hasil filter, bukan per halaman) */
.seksi-rekap {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.75rem;
    margin-bottom: 1rem;
}
@media (max-width: 991.98px) {
    .seksi-rekap { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.seksi-rekap-card {
    display: block;
    min-width: 0;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-left: 4px solid #cbd5e1;
    border-radius: 12px;
    padding: 0.7rem 0.9rem;
    box-shadow: 0 0.125rem 0.25rem rgba(15, 23, 42, 0.04);
    color: inherit;
    text-decoration: none;
    transition: box-shadow 0.15s ease, border-color 0.15s ease;
}
a.seksi-rekap-card:hover {
    border-color: #94a3b8;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
    color: inherit;
    text-decoration: none;
}
.seksi-rekap-card.total {
    border-left-color: #1b4332;
    background: linear-gradient(180deg, #f5faf7, #fff);
}
.seksi-rekap-card.menunggu { border-left-color: #f59e0b; }
.seksi-rekap-card.verifikasi { border-left-color: #16a34a; }
.seksi-rekap-card.tolak { border-left-color: #dc2626; }
.seksi-rekap-card.active {
    outline: 2px solid #1b4332;
    outline-offset: -2px;
}
.seksi-rekap-label {
    display: block;
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748b;
    margin-bottom: 0.1rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.seksi-rekap-value {
    display: block;
    font-size: 1.15rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.25;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.seksi-rekap-card.total .seksi-rekap-value {
    font-size: 1.3rem;
    color: #1b4332;
}
.seksi-rekap-sub {
    display: block;
    font-size: 0.72rem;
    color: #64748b;
    margin-top: 0.1rem;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
            <h3 style="font-weight:800;color:#0f172a;letter-spacing:-0.02em;margin-bottom:0.25rem;">
                <i class="bi bi-receipt me-2" style="color:#1b4332;"></i>Transaksi Saya
            </h3>
        <p class="text-muted mb-0" style="font-size:0.875rem;">Daftar transaksi anggaran yang diajukan oleh seksi Anda.</p>
    </div>
    <div class="d-flex gap-2 align-items-center flex-shrink-0">
        <button type="button" id="btnUnduhBku" class="btn btn-outline-success btn-sm fw-semibold px-3 py-2" style="border-radius:8px;" title="Unduh BKU bulan & tahun yang aktif">
            <i class="bi bi-file-earmark-excel me-1"></i>BKU
        </button>
        <a href="<?= base_url('seksi/transaksi/create') ?>" class="btn btn-cta px-3 py-2 fw-semibold">
            <i class="bi bi-plus-circle me-1"></i> Tambah Transaksi
        </a>
    </div>
</div>

<?php
// filter values passed from controller
$curStatus = $filters['status'] ?? ($_GET['status'] ?? '');
$curBulan  = $filters['bulan'] ?? (isset($_GET['bulan']) && $_GET['bulan']!=='' ? (int)$_GET['bulan'] : null);
$curTahun  = $filters['tahun'] ?? (isset($_GET['tahun']) && $_GET['tahun']!=='' ? (int)$_GET['tahun'] : null);
$curQ      = $filters['q'] ?? ($_GET['q'] ?? '');
$curInputDari   = $filters['input_dari'] ?? ($_GET['input_dari'] ?? '');
$curInputSampai = $filters['input_sampai'] ?? ($_GET['input_sampai'] ?? '');
$hasInputFilter = $curInputDari !== '' || $curInputSampai !== '';
$hasFilter = $hasFilter ?? ($curStatus!=='' || $curBulan!==null || $curTahun!==null || $curQ!=='' || $hasInputFilter);
$totalFiltered = $pagination['total'] ?? (is_array($transaksis)?count($transaksis):0);
$isFilteredEmpty = $hasFilter && empty($transaksis) && $totalFiltered===0;
$kotaTujuanKosongMap = $kotaTujuanKosongMap ?? [];
$jumlahKotaKosong = count(array_filter($kotaTujuanKosongMap));
?>

<?php if ($jumlahKotaKosong > 0): ?>
    <div class="alert alert-warning d-flex align-items-start gap-2 shadow-sm mb-3" role="alert" style="border-radius:12px;">
        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
        <div class="small">
            <strong><?= $jumlahKotaKosong ?> transaksi Perjalanan Dinas pada halaman ini belum tertaut ke Kota Tujuan.</strong>
            <div>Tombol SPD PDF dinonaktifkan sementara. Lengkapi field <em>Kota Tujuan</em> pada Surat Tugas di aplikasi Surat Tugas terlebih dahulu.</div>
        </div>
    </div>
<?php endif; ?>

<!-- FILTER BAR -->
<div class="card border-0 shadow-sm mb-3 filter-card" style="border-radius:14px;">
    <div class="card-body p-3">
        <form method="GET" action="<?= base_url('seksi/transaksi') ?>" id="filterForm" class="row g-2 align-items-end">
            <div class="col-12 d-flex align-items-center gap-2">
                <div class="d-flex gap-2 pill-scroll flex-grow-1">
                    <?php
                    $statusOpts = [''=> 'Semua', 'diajukan'=>'Menunggu Verifikasi','diverifikasi'=>'Diverifikasi','ditolak'=>'Ditolak'];
                    $counts = $statusCounts ?? [''=>0,'diajukan'=>0,'diverifikasi'=>0,'ditolak'=>0];
                    foreach ($statusOpts as $val=>$label):
                        $active = ($curStatus === $val) || ($val==='' && $curStatus==='');
                        $qs = array_filter(['status'=>$val===''?null:$val,'bulan'=>$curBulan,'tahun'=>$curTahun,'q'=>$curQ?:null,'input_dari'=>$curInputDari?:null,'input_sampai'=>$curInputSampai?:null,'per_page'=>$pagination['perPage'] ?? 10]);
                        $href = base_url('seksi/transaksi') . ($qs ? '?' . http_build_query($qs) : '');
                        $cnt = $counts[$val] ?? 0;
                    ?>
                    <a href="<?= $href ?>" class="filter-pill <?= $active?'active':'' ?>"><?= $label ?> <span class="count-badge"><?= $cnt ?></span></a>
                    <?php endforeach; ?>
                    <input type="hidden" name="status" value="<?= htmlspecialchars($curStatus) ?>">
                    <input type="hidden" name="per_page" value="<?= (int) ($pagination['perPage'] ?? 10) ?>">
                </div>
            </div>
            <div class="col-md-3 col-6 filter-month-year">
                <label class="form-label small fw-semibold mb-1">Bulan</label>
                <select name="bulan" class="form-select form-select-sm">
                    <option value="">Semua Bulan</option>
                    <?php for($m=1;$m<=12;$m++): $mn=[1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'][$m]; ?>
                    <option value="<?= $m ?>" <?= (int)$curBulan===$m?'selected':'' ?>><?= $mn ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-3 col-6 filter-month-year">
                <label class="form-label small fw-semibold mb-1">Tahun</label>
                <select name="tahun" class="form-select form-select-sm">
                    <option value="">Semua Tahun</option>
                    <?php foreach(($tahunList ?? [(int)date('Y')]) as $y): ?>
                    <option value="<?= $y ?>" <?= (int)$curTahun===(int)$y?'selected':'' ?>><?= $y ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 col-12 search-col">
                <label class="form-label small fw-semibold mb-1">Cari uraian / no bukti</label>
                <div class="search-wrap">
                    <input type="text" name="q" id="qInput" value="<?= htmlspecialchars($curQ) ?>" class="form-control form-control-sm pe-4" placeholder="Ketik uraian atau nomor bukti..." autocomplete="off">
                    <button type="button" id="qClear" class="search-clear <?= $curQ!==''?'visible':'' ?>" aria-label="Clear" title="Bersihkan pencarian"><i class="bi bi-x-circle-fill"></i></button>
                </div>
            </div>
            <div class="col-md-2 col-12 d-flex gap-2 btn-col filter-search-row">
                <button type="submit" class="btn btn-sm flex-fill fw-semibold" style="background:#1b4332;border-color:#1b4332;color:#fff;" title="Terapkan filter bulan, tahun, dan pencarian">
                    <i class="bi bi-search me-1"></i>Cari
                </button>
                <a href="<?= base_url('seksi/transaksi') ?>" id="resetFilterBtn" class="btn btn-outline-secondary btn-sm flex-shrink-0" style="<?= $hasFilter?'':'display:none;' ?>" title="Reset semua filter ke awal"><i class="bi bi-x-circle me-1"></i>Reset</a>
                <button type="button" id="btnToggleDensity" class="btn btn-outline-secondary btn-sm flex-shrink-0 fw-semibold" data-bs-toggle="tooltip" data-bs-placement="top" title="Ubah Kerapatan Tampilan (Normal / Compact)">
                    <i class="bi bi-distribute-vertical" id="densityIcon"></i>
                </button>
            </div>
            <div class="col-12">
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none ux-filter-toggle" data-bs-toggle="collapse" data-bs-target="#filterLanjutanSeksi" aria-expanded="<?= $hasInputFilter ? 'true' : 'false' ?>" aria-controls="filterLanjutanSeksi" style="font-size:0.78rem;font-weight:600;">
                    <i class="bi bi-chevron-down me-1"></i>Filter Lanjutan (Diinput Pada)
                    <?php if ($hasInputFilter): ?>
                        <span class="ux-filter-count ms-1"><?= ($curInputDari !== '' ? 1 : 0) + ($curInputSampai !== '' ? 1 : 0) ?></span>
                    <?php endif; ?>
                </button>
                <div class="collapse <?= $hasInputFilter ? 'show' : '' ?>" id="filterLanjutanSeksi">
                    <div class="row g-2 align-items-end pt-2">
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-1" for="inputDari">Diinput Dari</label>
                            <input type="date" name="input_dari" id="inputDari" value="<?= htmlspecialchars($curInputDari) ?>" class="form-control form-control-sm" max="<?= date('Y-m-d') ?>" title="Tanggal data diinput ke sistem">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-1" for="inputSampai">Diinput Sampai</label>
                            <input type="date" name="input_sampai" id="inputSampai" value="<?= htmlspecialchars($curInputSampai) ?>" class="form-control form-control-sm" max="<?= date('Y-m-d') ?>" title="Tanggal data diinput ke sistem">
                        </div>
                        <div class="col-12 col-md-6 d-flex align-items-end gap-2 flex-wrap">
                            <span class="form-text text-muted small mb-1">Isi tanggal lalu tekan <strong>Cari</strong> atau Enter.</span>
                            <button type="button" id="btnClearInputDate" class="btn btn-sm btn-light border text-secondary mb-1" title="Kosongkan kedua tanggal input lalu terapkan">
                                <i class="bi bi-eraser me-1"></i>Kosongkan Tanggal
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<?php
// ---- Rekap nilai: seluruh hasil filter, bukan hanya baris di halaman ini ----
$rekapNominal    = is_array($rekapNominal ?? null) ? $rekapNominal : [];
$rekapPerStatus  = $rekapNominal['per_status'] ?? [];
$rekapJumlahAll  = (int) ($rekapNominal['jumlah'] ?? 0);
$rekapTotalAll   = (float) ($rekapNominal['total'] ?? 0);
$rekapAktif      = ($curStatus !== '' && isset($rekapPerStatus[$curStatus]))
    ? $rekapPerStatus[$curStatus]
    : ['jumlah' => $rekapJumlahAll, 'total' => $rekapTotalAll];
$rekapStatusMeta = [
    'diajukan'     => ['Menunggu Verifikasi', 'menunggu', 'bi-hourglass-split'],
    'diverifikasi' => ['Diverifikasi', 'verifikasi', 'bi-check2-circle'],
    'ditolak'      => ['Ditolak', 'tolak', 'bi-x-circle'],
];
$rekapQsBase = array_filter([
    'bulan'        => $curBulan,
    'tahun'        => $curTahun,
    'q'            => $curQ !== '' ? $curQ : null,
    'input_dari'   => $curInputDari !== '' ? $curInputDari : null,
    'input_sampai' => $curInputSampai !== '' ? $curInputSampai : null,
    'per_page'     => $pagination['perPage'] ?? 10,
], static fn ($v) => $v !== null && $v !== '');
?>
<?php if ($rekapJumlahAll > 0 || $hasFilter): ?>
<div class="seksi-rekap" role="status" aria-label="Rekap nilai transaksi">
    <div class="seksi-rekap-card total">
        <span class="seksi-rekap-label">Total Nilai<?= $curStatus !== '' ? ' &middot; ' . htmlspecialchars($statusOpts[$curStatus] ?? $curStatus) : '' ?></span>
        <span class="seksi-rekap-value" title="Rp <?= number_format($rekapAktif['total'], 0, ',', '.') ?>">
            Rp <?= number_format($rekapAktif['total'], 0, ',', '.') ?>
        </span>
        <span class="seksi-rekap-sub">
            <?= number_format($rekapAktif['jumlah'], 0, ',', '.') ?> transaksi
            <?= $hasFilter ? '&middot; sesuai filter aktif' : '&middot; seluruh data' ?>
        </span>
    </div>
    <?php foreach ($rekapStatusMeta as $stKey => [$stLabel, $stClass, $stIcon]):
        $stRekap = $rekapPerStatus[$stKey] ?? ['jumlah' => 0, 'total' => 0.0];
        $stHref = base_url('seksi/transaksi') . '?' . http_build_query(['status' => $stKey] + $rekapQsBase);
    ?>
    <a href="<?= htmlspecialchars($stHref) ?>"
       class="seksi-rekap-card <?= $stClass ?> <?= $curStatus === $stKey ? 'active' : '' ?>"
       title="Tampilkan transaksi berstatus <?= htmlspecialchars($stLabel) ?>">
        <span class="seksi-rekap-label"><i class="bi <?= $stIcon ?> me-1"></i><?= htmlspecialchars($stLabel) ?></span>
        <span class="seksi-rekap-value" title="Rp <?= number_format($stRekap['total'], 0, ',', '.') ?>">
            Rp <?= number_format($stRekap['total'], 0, ',', '.') ?>
        </span>
        <span class="seksi-rekap-sub"><?= number_format($stRekap['jumlah'], 0, ',', '.') ?> transaksi</span>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm" style="border-radius:14px;overflow:hidden;">
    <div class="card-body p-0">
        <?php if (empty($transaksis)): ?>
            <?php
                $emptyTitle = 'Belum Ada Transaksi yang Diajukan';
                $emptySubtitle = 'Seksi Anda belum pernah mengajukan transaksi belanja. Klik tombol di bawah untuk mulai menginput transaksi baru.';
                $emptyIcon = 'bi-receipt-cutoff';
                $emptyIconColor = '#3b82f6';
                $emptyIconBg = '#eff6ff';

                if ($curStatus === 'diverifikasi') {
                    $emptyTitle = 'Belum Ada Transaksi yang Diverifikasi';
                    $emptySubtitle = 'Transaksi belanja yang telah disetujui oleh admin/verifikator akan tampil di sini.';
                    $emptyIcon = 'bi-check2-circle';
                    $emptyIconColor = '#16a34a';
                    $emptyIconBg = '#f0fdf4';
                } elseif ($curStatus === 'ditolak') {
                    $emptyTitle = 'Belum Ada Transaksi yang Ditolak';
                    $emptySubtitle = 'Bagus! Tidak ada transaksi belanja seksi Anda yang ditolak oleh verifikator.';
                    $emptyIcon = 'bi-shield-check';
                    $emptyIconColor = '#059669';
                    $emptyIconBg = '#ecfdf5';
                } elseif ($curStatus === 'diajukan') {
                    $emptyTitle = 'Tidak Ada Transaksi yang Menunggu Verifikasi';
                    $emptySubtitle = 'Semua pengajuan transaksi belanja seksi Anda saat ini sudah diproses.';
                    $emptyIcon = 'bi-inbox';
                    $emptyIconColor = '#d97706';
                    $emptyIconBg = '#fef3c7';
                } elseif ($hasFilter) {
                    $emptyTitle = 'Tidak ada transaksi yang cocok dengan filter ini.';
                    $emptySubtitle = 'Coba ubah filter status, bulan, tahun, atau kata kunci pencarian Anda.';
                    $emptyIcon = 'bi-search';
                    $emptyIconColor = '#64748b';
                    $emptyIconBg = '#f1f5f9';
                }
            ?>
            <div class="text-center py-5 px-3">
                <div style="width:68px;height:68px;border-radius:50%;background:<?= $emptyIconBg ?>;color:<?= $emptyIconColor ?>;display:inline-flex;align-items:center;justify-content:center;font-size:1.8rem;margin-bottom:1rem;">
                    <i class="bi <?= $emptyIcon ?>"></i>
                </div>
                <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($emptyTitle) ?></h5>
                <p class="text-muted mx-auto mb-4" style="max-width:440px;font-size:0.875rem;">
                    <?= htmlspecialchars($emptySubtitle) ?>
                </p>
                <?php if ($hasFilter): ?>
                    <a href="<?= base_url('seksi/transaksi') ?>" class="btn btn-outline-secondary btn-sm px-3 py-1.5 fw-semibold" style="border-radius:8px;">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Filter
                    </a>
                <?php else: ?>
                    <a href="<?= base_url('seksi/transaksi/create') ?>" class="btn btn-cta px-4 py-2 fw-semibold">
                        <i class="bi bi-plus-circle me-1"></i> Tambah Transaksi Sekarang
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php
                // Hitung kemunculan ST untuk visual grouping ringan
                $stCounts = [];
                foreach ($transaksis as $t) {
                    $stNum = trim((string)($t['nomor_surat_tugas'] ?? ''));
                    if ($stNum !== '') {
                        $stCounts[$stNum] = ($stCounts[$stNum] ?? 0) + 1;
                    }
                }
            ?>

            <!-- DESKTOP TABLE -->
            <div class="table-responsive table-sticky-wrap d-none d-md-block">
                <table class="table table-hover align-middle mb-0" style="font-size:0.875rem;">
                    <thead class="table-light text-muted" style="font-size:0.8rem;text-transform:uppercase;letter-spacing:0.04em;">
                        <tr>
                            <th class="ps-3 py-3" style="width:10%;">Tanggal</th>
                            <th style="width:18%;">Sub Kegiatan</th>
                            <th style="width:16%;">Rekening</th>
                            <th style="width:24%;">Uraian & Penerima</th>
                            <th class="text-end text-nowrap pe-4" style="width:12%;">Nilai (Rp)</th>
                            <th class="text-center" style="width:9%;">Status</th>
                            <th class="text-center pe-3" style="width:11%; min-width:145px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $prevSt = null;
                        foreach ($transaksis as $t): 
                            $status = $t['status'] ?? 'diverifikasi';
                            $badge = match ($status) {
                                'diajukan'     => ['Menunggu Verifikasi', 'warning', '#fefce8', '#854d0e', '#fef08a'],
                                'diverifikasi' => ['Diverifikasi', 'success', '#f0fdf4', '#166534', '#bbf7d0'],
                                'ditolak'      => ['Ditolak', 'danger', '#fef2f2', '#991b1b', '#fecaca'],
                                default        => [ucfirst($status), 'secondary', '#f1f5f9', '#475569', '#e2e8f0'],
                            };
                            $bolehEdit = in_array($status, ['diajukan','ditolak'], true);

                            $jenisMap = [
                                'perjalanan_dinas'=> ['Perjadin','perjadin'],
                                'belanja'=> ['Belanja','belanja'],
                                'honorarium'=> ['Honor','honorarium'],
                                'lainnya'=> ['Lainnya','lainnya'],
                            ];
                            $jv = $t['jenis_transaksi'] ?? '';
                            $jenisInfo = $jenisMap[$jv] ?? null;
                            $uraianFull = $t['uraian'] ?? '';
                            $namaPenerima = $t['nama_penerima'] ?? '';
                            $noBukti = $t['nomor_bukti'] ?? '-';
                            $noST = trim((string)($t['nomor_surat_tugas'] ?? ''));

                            // Cek apakah transaksi ini berbagi Nomor ST yang sama (>= 2 transaksi)
                            $isSharedSt = ($noST !== '' && ($stCounts[$noST] ?? 0) >= 2);
                            $isNewStGroup = ($isSharedSt && $noST !== $prevSt);
                            $prevSt = $noST;
                            // Aksen border kiri konsisten dgn status baris
                            $rowBorderColor = match ($status) {
                                'diajukan' => '#f59e0b',
                                'diverifikasi' => '#16a34a',
                                'ditolak' => '#dc2626',
                                default => '#cbd5e1',
                            };
                        ?>
                        <tr class="<?= $isSharedSt ? 'st-group-row' : '' ?>" style="<?= $isNewStGroup ? 'border-top: 2px solid #cbd5e1;' : '' ?>">
                            <td class="ps-3" style="border-left: 3px solid <?= $rowBorderColor ?>;">
                                <div class="fw-semibold text-dark"><?= date('d/m/Y', strtotime($t['tanggal'])) ?></div>
                                <div class="font-monospace text-secondary" style="font-size:0.75rem;">
                                    <?= htmlspecialchars($noBukti) ?>
                                    <?php if ($status === 'diajukan' || stripos($noBukti, 'DRAFT') !== false): ?>
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary border-0" style="font-size:0.62rem;padding:0 3px;">Draft</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($t['created_at'])): ?>
                                    <div class="text-muted small text-nowrap" style="font-size:0.7rem;" title="Tanggal data diinput ke sistem">Diinput: <?= date('d/m/y H:i', strtotime($t['created_at'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark" style="font-size:0.825rem;"><?= htmlspecialchars($t['nama_sub_kegiatan'] ?? '-') ?></div>
                                <small class="text-muted font-monospace" style="font-size:0.75rem;"><?= htmlspecialchars($t['kode_sub_kegiatan'] ?? '') ?></small>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark text-truncate" style="max-width:220px;font-size:0.825rem;" title="<?= htmlspecialchars($t['nama_rekening'] ?? '') ?>">
                                    <?= htmlspecialchars($t['nama_rekening'] ?? '-') ?>
                                </div>
                                <small class="font-monospace d-block text-truncate" style="font-size:0.75rem;color:#94a3b8;max-width:220px;" title="<?= htmlspecialchars($t['kode_rekening'] ?? '') ?>">
                                    <?= htmlspecialchars($t['kode_rekening'] ?? '') ?>
                                </small>
                            </td>
                            <td style="min-width:220px;">
                                <?php if ($jenisInfo): ?>
                                    <div class="mb-1">
                                        <span class="jenis-chip <?= $jenisInfo[1] ?>"><?= $jenisInfo[0] ?></span>
                                        <?php if (($t['sumber_dana'] ?? 'UP') === 'LS'): ?>
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:0.65rem;" title="Dibayar langsung Bank Jatim Kas Daerah — tidak mengurangi kas">LS</span>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif (($t['sumber_dana'] ?? 'UP') === 'LS'): ?>
                                    <div class="mb-1">
                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:0.65rem;" title="Dibayar langsung Bank Jatim Kas Daerah — tidak mengurangi kas">LS</span>
                                    </div>
                                <?php endif; ?>
                                <div class="d-flex align-items-start gap-1">
                                    <div class="uraian-text text-dark fw-medium flex-grow-1 uraian-clamp ux-clamp-2" id="su-<?= $t['id'] ?>" style="font-size:0.85rem;word-break:break-word;white-space:normal;">
                                        <?= htmlspecialchars($uraianFull) ?>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-light border p-1 px-1.5 btn-copy-uraian flex-shrink-0" data-bs-toggle="tooltip" data-bs-placement="top" title="Salin uraian">
                                        <i class="bi bi-clipboard"></i>
                                    </button>
                                </div>
                                <?php if (mb_strlen((string) $uraianFull) > 100): ?>
                                    <button type="button" class="ux-expand-btn mt-1"
                                            data-uraian-expand data-uraian-target="su-<?= $t['id'] ?>"
                                            data-label-open="Selengkapnya" data-label-close="Tutup"
                                            aria-expanded="false">
                                        Selengkapnya
                                    </button>
                                <?php endif; ?>
                                <?php if (!empty($namaPenerima) || !empty($noST)): ?>
                                    <div class="small text-muted text-truncate" style="max-width:270px;font-size:0.75rem;">
                                        <?php if (!empty($namaPenerima)): ?>
                                            <span class="me-2"><i class="bi bi-person-fill text-secondary me-1"></i><?= htmlspecialchars($namaPenerima) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($noST)): ?>
                                            <span><i class="bi bi-file-earmark-text me-1"></i>ST: <?= htmlspecialchars($noST) ?><?php if ($isSharedSt): ?> <span class="badge bg-indigo-subtle text-primary border border-indigo-subtle" style="font-size:0.65rem;padding:0.1rem 0.3rem;">Rombongan</span><?php endif; ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap fw-bold text-dark pe-4">
                                Rp <?= number_format($t['nilai'], 0, ',', '.') ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex flex-column align-items-center justify-content-center">
                                    <span style="font-size:0.75rem;font-weight:700;padding:0.3rem 0.65rem;border-radius:999px;background:<?= $badge[2] ?>;color:<?= $badge[3] ?>;border:1px solid <?= $badge[4] ?>;white-space:nowrap;">
                                        <?= $badge[0] ?>
                                    </span>
                                    <?php if ($status === 'diverifikasi' && !empty($t['tanggal_lunas_dibayar'])): ?>
                                        <div class="small text-success mt-1" style="font-size:0.72rem;" data-bs-toggle="tooltip" data-bs-placement="top" title="Diverifikasi pada <?= date('d/m/Y', strtotime($t['tanggal_lunas_dibayar'])) ?>"><i class="bi bi-check-circle me-1"></i><?= date('d/m/Y', strtotime($t['tanggal_lunas_dibayar'])) ?></div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($status === 'ditolak' && !empty($t['catatan_verifikasi'])): ?>
                                    <div class="mt-1">
                                        <button type="button" class="btn btn-link p-0 text-danger" style="font-size:0.75rem;text-decoration:none;" data-bs-toggle="modal" data-bs-target="#modalTolak-<?= $t['id'] ?>">
                                            <i class="bi bi-info-circle"></i> Alasan
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center pe-3">
                                <div class="d-inline-flex align-items-center justify-content-center gap-1">
                                    <?php if ($bolehEdit): ?>
                                        <a href="<?= base_url('seksi/transaksi/edit/' . $t['id']) ?>"
                                           class="btn btn-outline-primary btn-action-icon"
                                           data-bs-toggle="tooltip" data-bs-placement="top" title="Edit Transaksi">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <form method="POST" action="<?= base_url('seksi/transaksi/delete/' . $t['id']) ?>"
                                              class="d-inline m-0 p-0"
                                              onsubmit="return confirm('Apakah Anda yakin ingin menghapus transaksi ini?')">
                                            <button type="submit" class="btn btn-outline-danger btn-action-icon" data-bs-toggle="tooltip" data-bs-placement="top" title="Hapus Transaksi">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border-0 px-2 py-2"
                                              style="font-size:0.75rem;"
                                              title="Terkunci (sudah diverifikasi)">
                                            <i class="bi bi-lock-fill me-1"></i>Terkunci
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($bolehEdit): ?>
                                        <span class="vr mx-1 my-auto" style="height:24px;opacity:.25;" aria-hidden="true"></span>
                                    <?php endif; ?>

                                    <?php if (($t['jenis_transaksi'] ?? '') === 'perjalanan_dinas'): ?>
                                        <a href="<?= base_url('seksi/transaksi/unduh-rincian-biaya?transaksi_id=' . $t['id']) ?>"
                                           target="_blank" rel="noopener"
                                           class="btn btn-outline-success btn-action-icon"
                                           data-bs-toggle="tooltip" data-bs-placement="top" title="Preview / Cetak PDF Rincian Biaya SPPD">
                                            <i class="bi bi-file-earmark-pdf"></i>
                                        </a>
                                        <?php if (!empty($kotaTujuanKosongMap[$t['id']])): ?>
                                            <button type="button"
                                                    class="btn btn-outline-secondary btn-action-icon"
                                                    disabled
                                                    data-bs-toggle="tooltip" data-bs-placement="top" title="Kota Tujuan belum diisi di aplikasi Surat Tugas — SPD PDF tidak dapat dibuat">
                                                <i class="bi bi-file-earmark-x"></i>
                                            </button>
                                        <?php else: ?>
                                            <div class="btn-group">
                                                <a href="<?= base_url('spj/spd-transaksi/' . $t['id']) ?>"
                                                   target="_blank" rel="noopener"
                                                   class="btn btn-outline-success btn-action-icon"
                                                   data-bs-toggle="tooltip" data-bs-placement="top" title="Pratinjau PDF SPD (alat angkut default sesuai jabatan)">
                                                    <i class="bi bi-file-earmark-text"></i>
                                                </a>
                                                <button type="button"
                                                        class="btn btn-outline-success btn-action-icon dropdown-toggle dropdown-toggle-split"
                                                        data-bs-toggle="dropdown" aria-expanded="false"
                                                        title="Pilih alat angkut SPD">
                                                    <span class="visually-hidden">Pilih alat angkut SPD</span>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li><h6 class="dropdown-header">Alat Angkut SPD</h6></li>
                                                    <li>
                                                        <a class="dropdown-item" target="_blank" rel="noopener"
                                                           href="<?= base_url('spj/spd-transaksi/' . $t['id']) ?>?alat_angkut=pribadi">
                                                            <i class="bi bi-car-front me-2"></i>Kendaraan Pribadi
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item" target="_blank" rel="noopener"
                                                           href="<?= base_url('spj/spd-transaksi/' . $t['id']) ?>?alat_angkut=dinas">
                                                            <i class="bi bi-car-front-fill me-2"></i>Kendaraan Dinas
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        <?php endif; ?>
                                        <?php
                                            $l2StId = (int) ($t['surat_tugas_ref_id'] ?? 0);
                                            $l2Nip  = preg_replace('/[^0-9]/', '', (string) ($t['pegawai_nip'] ?? ''));
                                            if (!empty($kotaTujuanKosongMap[$t['id']]) || $l2StId <= 0 || $l2Nip === ''):
                                        ?>
                                            <button type="button"
                                                    class="btn btn-outline-secondary btn-action-icon"
                                                    disabled
                                                    data-bs-toggle="tooltip" data-bs-placement="top"
                                                    title="<?= !empty($kotaTujuanKosongMap[$t['id']]) ? 'Kota Tujuan belum diisi di aplikasi Surat Tugas — lembar 2 SPPD tidak dapat dibuat' : 'Data Surat Tugas / NIP pegawai belum lengkap — lembar 2 SPPD tidak dapat dibuat' ?>">
                                                <i class="bi bi-file-earmark-plus"></i>
                                            </button>
                                        <?php else: ?>
                                            <a href="#"
                                               data-sppd2-st="<?= $l2StId ?>"
                                               data-sppd2-nip="<?= htmlspecialchars($l2Nip, ENT_QUOTES) ?>"
                                               class="btn btn-outline-success btn-action-icon"
                                               data-bs-toggle="tooltip" data-bs-placement="top" title="Isi &amp; Cetak Lembar 2 SPPD (overlay)">
                                                <i class="bi bi-file-earmark-plus"></i>
                                            </a>
                                        <?php endif; ?>
                                    <?php elseif ($bolehEdit): ?>
                                        <!-- Placeholder invisible agar layout tetap konsisten dan tidak loncat -->
                                        <span class="btn-action-icon" style="visibility:hidden;" aria-hidden="true"></span>
                                    <?php endif; ?>
                                    <a href="<?= base_url('kuitansi/cetak/' . $t['id']) ?>"
                                       target="_blank" rel="noopener"
                                       class="btn btn-outline-success btn-action-icon"
                                       data-bs-toggle="tooltip" data-bs-placement="top" title="Unduh / Pratinjau PDF Kuitansi (215x165mm)">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- MOBILE CARD LIST -->
            <div class="d-md-none p-3">
                <?php foreach ($transaksis as $t): ?>
                    <?php
                        $status = $t['status'] ?? 'diverifikasi';
                        $badge = match ($status) {
                            'diajukan'     => ['Menunggu Verifikasi', '#fefce8', '#854d0e', '#fef08a'],
                            'diverifikasi' => ['Diverifikasi', '#f0fdf4', '#166534', '#bbf7d0'],
                            'ditolak'      => ['Ditolak', '#fef2f2', '#991b1b', '#fecaca'],
                            default        => [ucfirst($status), '#f1f5f9', '#475569', '#e2e8f0'],
                        };
                        $bolehEdit = in_array($status, ['diajukan','ditolak'], true);
                        $jv = $t['jenis_transaksi'] ?? '';
                        $jenisMap2 = ['perjalanan_dinas'=>['Perjadin','perjadin'],'belanja'=>['Belanja','belanja'],'honorarium'=>['Honor','honorarium'],'lainnya'=>['Lainnya','lainnya']];
                        $jenisInfo2 = $jenisMap2[$jv] ?? null;
                        $noST = trim((string)($t['nomor_surat_tugas'] ?? ''));
                        $isSharedSt = ($noST !== '' && ($stCounts[$noST] ?? 0) >= 2);
                        $noBuktiM = $t['nomor_bukti'] ?? '-';
                        $isDraftM = ($status === 'diajukan' || stripos((string)($t['nomor_bukti'] ?? ''), 'DRAFT') !== false);
                        $rowBorderColorM = match ($status) {
                            'diajukan' => '#f59e0b',
                            'diverifikasi' => '#16a34a',
                            'ditolak' => '#dc2626',
                            default => '#cbd5e1',
                        };
                    ?>
                    <div class="mobile-tx-card" style="border-left: 4px solid <?= $rowBorderColorM ?>;">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <div class="mc-label">Tanggal / No Bukti</div>
                                <div class="mc-value fw-semibold"><?= date('d/m/Y', strtotime($t['tanggal'])) ?></div>
                                <div class="font-monospace text-secondary" style="font-size:0.75rem;"><?= htmlspecialchars($noBuktiM) ?>
                                    <?php if ($isDraftM): ?> <span class="badge bg-secondary bg-opacity-10 text-secondary border-0" style="font-size:0.62rem;padding:0 3px;">Draft</span><?php endif; ?>
                                </div>
                                <?php if (!empty($t['created_at'])): ?><div class="text-muted small text-nowrap" style="font-size:0.7rem;">Diinput: <?= date('d/m/y H:i', strtotime($t['created_at'])) ?></div><?php endif; ?>
                            </div>
                            <div class="text-end flex-shrink-0">
                                <span style="font-size:0.7rem;font-weight:700;padding:0.25rem 0.6rem;border-radius:999px;background:<?= $badge[1] ?>;color:<?= $badge[2] ?>;border:1px solid <?= $badge[3] ?>;"><?= $badge[0] ?></span>
                                <?php if ($status === 'diverifikasi' && !empty($t['tanggal_lunas_dibayar'])): ?><div class="small text-success mt-1" style="font-size:0.7rem;" data-bs-toggle="tooltip" data-bs-placement="top" title="Diverifikasi pada <?= date('d/m/Y', strtotime($t['tanggal_lunas_dibayar'])) ?>"><i class="bi bi-check-circle me-1"></i><?= date('d/m/Y', strtotime($t['tanggal_lunas_dibayar'])) ?></div><?php endif; ?>
                            </div>
                        </div>
                        <?php if($jenisInfo2): ?><span class="jenis-chip <?= $jenisInfo2[1] ?> mb-2 d-inline-block"><?= $jenisInfo2[0] ?></span><?php endif; ?>
                        <?php if(($t['sumber_dana'] ?? 'UP') === 'LS'): ?><span class="badge bg-info-subtle text-info-emphasis border border-info-subtle mb-2 d-inline-block" style="font-size:0.65rem;" title="Dibayar langsung Bank Jatim Kas Daerah — tidak mengurangi kas">LS</span><?php endif; ?>
                        <div class="mc-label">Sub Kegiatan</div>
                        <div class="mc-value"><?= htmlspecialchars($t['kode_sub_kegiatan'] ?? '') ?> - <?= htmlspecialchars($t['nama_sub_kegiatan'] ?? '-') ?></div>
                        <div class="mc-label">Rekening</div>
                        <div class="mc-value">
                            <div class="fw-semibold text-dark"><?= htmlspecialchars($t['nama_rekening'] ?? '-') ?></div>
                            <small class="font-monospace d-block" style="font-size:0.75rem;color:#94a3b8;"><?= htmlspecialchars($t['kode_rekening'] ?? '') ?></small>
                        </div>
                        <div class="mc-label">Uraian</div>
                        <div class="d-flex align-items-start gap-1 mb-1">
                            <div class="uraian-text text-dark fw-medium flex-grow-1 uraian-clamp ux-clamp-2" id="sum-<?= $t['id'] ?>" style="font-size:0.875rem;word-break:break-word;white-space:normal;">
                                <?= htmlspecialchars($t['uraian']) ?>
                            </div>
                            <button type="button" class="btn btn-sm btn-light border p-1 px-1.5 btn-copy-uraian flex-shrink-0" data-bs-toggle="tooltip" data-bs-placement="top" title="Salin uraian">
                                <i class="bi bi-clipboard"></i>
                            </button>
                        </div>
                        <?php if (mb_strlen((string) ($t['uraian'] ?? '')) > 100): ?>
                            <button type="button" class="ux-expand-btn mb-1"
                                    data-uraian-expand data-uraian-target="sum-<?= $t['id'] ?>"
                                    data-label-open="Selengkapnya" data-label-close="Tutup"
                                    aria-expanded="false">
                                Selengkapnya
                            </button>
                        <?php endif; ?>
                        <?php if(!empty($t['nama_penerima'])): ?><div class="small text-muted"><i class="bi bi-person-fill me-1"></i><?= htmlspecialchars($t['nama_penerima']) ?></div><?php endif; ?>
                        <?php if(!empty($noST)): ?>
                            <div class="small text-muted"><i class="bi bi-file-earmark-text me-1"></i>ST: <?= htmlspecialchars($noST) ?><?php if($isSharedSt): ?> <span class="badge bg-indigo-subtle text-primary border" style="font-size:0.65rem;">Rombongan</span><?php endif; ?></div>
                        <?php endif; ?>
                        <div class="mc-label mt-2">Nilai</div>
                        <div class="mc-value fw-bold">Rp <?= number_format($t['nilai'], 0, ',', '.') ?></div>
                        <?php if($status==='ditolak' && !empty($t['catatan_verifikasi'])): ?>
                        <button type="button" class="btn btn-sm btn-outline-danger mt-1" data-bs-toggle="modal" data-bs-target="#modalTolak-<?= $t['id'] ?>"><i class="bi bi-info-circle me-1"></i>Alasan Ditolak</button>
                        <?php endif; ?>
                        <div class="d-flex gap-2 mt-3 align-items-center">
                            <?php if($bolehEdit): ?>
                                <a href="<?= base_url('seksi/transaksi/edit/'.$t['id']) ?>" class="btn btn-sm btn-outline-primary flex-fill" data-bs-toggle="tooltip" title="Edit Transaksi"><i class="bi bi-pencil me-1"></i>Edit</a>
                                <form method="POST" action="<?= base_url('seksi/transaksi/delete/'.$t['id']) ?>" class="flex-fill" onsubmit="return confirm('Apakah Anda yakin ingin menghapus transaksi ini?')">
                                    <button type="submit" class="btn btn-sm btn-outline-danger w-100" data-bs-toggle="tooltip" title="Hapus Transaksi"><i class="bi bi-trash me-1"></i>Hapus</button>
                                </form>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border-0 px-2 py-2" title="Terkunci (sudah diverifikasi)"><i class="bi bi-lock-fill me-1"></i>Terkunci</span>
                            <?php endif; ?>
                            <?php if(($t['jenis_transaksi'] ?? '') === 'perjalanan_dinas'): ?>
                                <a href="<?= base_url('seksi/transaksi/unduh-rincian-biaya?transaksi_id=' . $t['id']) ?>"
                                   target="_blank" rel="noopener"
                                   class="btn btn-sm btn-outline-success <?= $bolehEdit ? 'flex-shrink-0' : 'flex-fill' ?>"
                                   data-bs-toggle="tooltip" title="Preview / Cetak PDF Rincian Biaya SPPD">
                                    <i class="bi bi-file-earmark-pdf me-1"></i>PDF
                                </a>
                            <?php endif; ?>
                            <a href="<?= base_url('kuitansi/cetak/' . $t['id']) ?>"
                               target="_blank" rel="noopener"
                               class="btn btn-sm btn-outline-success <?= $bolehEdit ? 'flex-shrink-0' : 'flex-fill' ?>"
                               data-bs-toggle="tooltip" title="Unduh / Pratinjau PDF Kuitansi (215x165mm)">
                                <i class="bi bi-printer me-1"></i>Kuitansi
                            </a>
                            <?php if(($t['jenis_transaksi'] ?? '') === 'perjalanan_dinas'): ?>
                                <?php if (!empty($kotaTujuanKosongMap[$t['id']])): ?>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary <?= $bolehEdit ? 'flex-shrink-0' : 'flex-fill' ?>"
                                            disabled
                                            data-bs-toggle="tooltip" title="Kota Tujuan belum diisi di aplikasi Surat Tugas — SPD PDF tidak dapat dibuat">
                                        <i class="bi bi-file-earmark-x me-1"></i>SPD PDF
                                    </button>
                                <?php else: ?>
                                    <div class="btn-group <?= $bolehEdit ? 'flex-shrink-0' : 'flex-fill' ?>">
                                        <a href="<?= base_url('spj/spd-transaksi/' . $t['id']) ?>"
                                           target="_blank" rel="noopener"
                                           class="btn btn-sm btn-outline-success <?= $bolehEdit ? 'flex-shrink-0' : 'flex-fill' ?>"
                                           data-bs-toggle="tooltip" title="Pratinjau PDF SPD (alat angkut default sesuai jabatan)">
                                            <i class="bi bi-file-earmark-text me-1"></i>SPD PDF
                                        </a>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-success dropdown-toggle dropdown-toggle-split"
                                                data-bs-toggle="dropdown" aria-expanded="false"
                                                title="Pilih alat angkut SPD">
                                            <span class="visually-hidden">Pilih alat angkut SPD</span>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li><h6 class="dropdown-header">Alat Angkut SPD</h6></li>
                                            <li>
                                                <a class="dropdown-item" target="_blank" rel="noopener"
                                                   href="<?= base_url('spj/spd-transaksi/' . $t['id']) ?>?alat_angkut=pribadi">
                                                    <i class="bi bi-car-front me-2"></i>Kendaraan Pribadi
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item" target="_blank" rel="noopener"
                                                   href="<?= base_url('spj/spd-transaksi/' . $t['id']) ?>?alat_angkut=dinas">
                                                    <i class="bi bi-car-front-fill me-2"></i>Kendaraan Dinas
                                                </a>
                                            </li>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                                <?php
                                    $l2StIdM = (int) ($t['surat_tugas_ref_id'] ?? 0);
                                    $l2NipM  = preg_replace('/[^0-9]/', '', (string) ($t['pegawai_nip'] ?? ''));
                                    if (!empty($kotaTujuanKosongMap[$t['id']]) || $l2StIdM <= 0 || $l2NipM === ''):
                                ?>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary <?= $bolehEdit ? 'flex-shrink-0' : 'flex-fill' ?>"
                                            disabled
                                            data-bs-toggle="tooltip"
                                            title="<?= !empty($kotaTujuanKosongMap[$t['id']]) ? 'Kota Tujuan belum diisi di aplikasi Surat Tugas — lembar 2 SPPD tidak dapat dibuat' : 'Data Surat Tugas / NIP pegawai belum lengkap — lembar 2 SPPD tidak dapat dibuat' ?>">
                                        <i class="bi bi-file-earmark-plus me-1"></i>Lembar 2
                                    </button>
                                <?php else: ?>
                                    <a href="#"
                                       data-sppd2-st="<?= $l2StIdM ?>"
                                       data-sppd2-nip="<?= htmlspecialchars($l2NipM, ENT_QUOTES) ?>"
                                       class="btn btn-sm btn-outline-success <?= $bolehEdit ? 'flex-shrink-0' : 'flex-fill' ?>"
                                       data-bs-toggle="tooltip" title="Isi &amp; Cetak Lembar 2 SPPD (overlay)">
                                        <i class="bi bi-file-earmark-plus me-1"></i>Lembar 2
                                    </a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($pagination)): ?>
                <?php
                    $pgTotal = (int) $pagination['totalPages'];
                    $pgCur = (int) $pagination['page'];
                    $pgPerPage = max(1, (int) $pagination['perPage']);
                    $pgFrom = (($pgCur - 1) * $pgPerPage) + 1;
                    $pgTo = min((int) $pagination['total'], $pgCur * $pgPerPage);
                    $perPageOptions = $pagination['perPageOptions'] ?? [10, 20, 30, 40, 50];

                    $qsBase = array_filter([
                        'status' => $curStatus ?: null,
                        'bulan' => $curBulan,
                        'tahun' => $curTahun,
                        'q' => $curQ ?: null,
                        'input_dari' => $curInputDari ?: null,
                        'input_sampai' => $curInputSampai ?: null,
                        'per_page' => $pgPerPage,
                    ], static fn ($value) => $value !== null && $value !== '');

                    $pageUrl = static function (int $page) use ($pagination, $qsBase): string {
                        return $pagination['baseUrl'] . '?' . http_build_query($qsBase + ['page' => $page]);
                    };

                    if ($pgTotal <= 7) {
                        $pgNums = range(1, $pgTotal);
                    } else {
                        $pgNums = [1];
                        $lo = max(2, $pgCur - 2);
                        $hi = min($pgTotal - 1, $pgCur + 2);
                        if ($pgCur <= 3) {
                            $lo = 2;
                            $hi = 5;
                        }
                        if ($pgCur >= $pgTotal - 2) {
                            $lo = $pgTotal - 4;
                            $hi = $pgTotal - 1;
                        }
                        if ($lo > 2) {
                            $pgNums[] = '…';
                        }
                        for ($p = $lo; $p <= $hi; $p++) {
                            $pgNums[] = $p;
                        }
                        if ($hi < $pgTotal - 1) {
                            $pgNums[] = '…';
                        }
                        $pgNums[] = $pgTotal;
                    }
                ?>
                <nav class="p-3 border-top" aria-label="Navigasi halaman transaksi">
                    <?php if ($pgTotal > 1): ?>
                    <ul class="pagination pagination-sm flex-wrap justify-content-center mb-0">
                        <li class="page-item <?= $pgCur <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $pgCur <= 1 ? '#' : htmlspecialchars($pageUrl($pgCur - 1)) ?>" aria-label="Halaman sebelumnya" <?= $pgCur <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>>
                                <i class="bi bi-chevron-left"></i>
                            </a>
                        </li>
                        <?php foreach ($pgNums as $p): ?>
                            <?php if ($p === '…'): ?>
                                <li class="page-item disabled" aria-hidden="true"><span class="page-link">…</span></li>
                            <?php else: ?>
                                <li class="page-item <?= (int) $p === $pgCur ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= htmlspecialchars($pageUrl((int) $p)) ?>" <?= (int) $p === $pgCur ? 'aria-current="page"' : '' ?>><?= (int) $p ?></a>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <li class="page-item <?= $pgCur >= $pgTotal ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $pgCur >= $pgTotal ? '#' : htmlspecialchars($pageUrl($pgCur + 1)) ?>" aria-label="Halaman berikutnya" <?= $pgCur >= $pgTotal ? 'aria-disabled="true" tabindex="-1"' : '' ?>>
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        </li>
                    </ul>
                    <?php endif; ?>
                    <div class="d-flex align-items-center justify-content-center gap-3 flex-wrap small text-muted mt-2">
                        <span>
                            Menampilkan <strong class="text-dark"><?= $pgFrom ?>&ndash;<?= $pgTo ?></strong> dari <strong class="text-dark"><?= (int) $pagination['total'] ?></strong> transaksi
                            <?php if ($pgTotal > 1): ?>&middot; Halaman <?= $pgCur ?>/<?= $pgTotal ?><?php endif; ?>
                        </span>
                        <label class="d-inline-flex align-items-center gap-1 mb-0" for="trxPerPageSeksi">
                            Tampilkan
                            <select id="trxPerPageSeksi" class="form-select form-select-sm per-page-select">
                                <?php foreach ($perPageOptions as $opt): ?>
                                    <option value="<?= (int) $opt ?>" <?= (int) $opt === $pgPerPage ? 'selected' : '' ?>><?= (int) $opt ?></option>
                                <?php endforeach; ?>
                            </select>
                            data
                        </label>
                    </div>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Uraian Lengkap -->
<div class="modal fade" id="modalUraian" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content" style="border-radius:14px;">
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="bi bi-file-text me-1"></i> Detail Uraian</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-2"><small class="text-muted fw-semibold">Uraian Lengkap</small><div id="muUraian" class="text-dark" style="white-space:pre-wrap;"></div></div>
        <div class="mb-2"><small class="text-muted fw-semibold">Nama Penerima</small><div id="muPenerima" class="text-dark">-</div></div>
        <div class="mb-2"><small class="text-muted fw-semibold">Nomor Bukti</small><div id="muBukti" class="font-monospace">-</div></div>
        <div class="mb-0"><small class="text-muted fw-semibold">Nomor Surat Tugas</small><div id="muST" class="font-monospace">-</div></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button></div>
    </div>
  </div>
</div>

<!-- Modal Alasan Ditolak per baris -->
<?php foreach($transaksis as $t): if(($t['status']??'')==='ditolak' && !empty($t['catatan_verifikasi'])): ?>
<div class="modal fade" id="modalTolak-<?= $t['id'] ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-sm">
    <div class="modal-content" style="border-radius:14px;">
      <div class="modal-header bg-danger-subtle">
        <h6 class="modal-title fw-bold text-danger"><i class="bi bi-x-circle me-1"></i> Alasan Penolakan</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body small"><?= nl2br(htmlspecialchars($t['catatan_verifikasi'])) ?></div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Tutup</button></div>
    </div>
  </div>
</div>
<?php endif; endforeach; ?>

<script>
document.addEventListener('DOMContentLoaded', function(){
    // Search UX - Enter, clear x, debounce 350ms
    const form = document.getElementById('filterForm');
    const qInput = document.getElementById('qInput');
    const qClear = document.getElementById('qClear');
    const resetBtn = document.getElementById('resetFilterBtn');
    function updateResetVisibility(){
        if(!resetBtn || !qInput) return;
        const hasQ = qInput.value.trim() !== '';
        const selBulan = form ? form.querySelector('select[name="bulan"]').value : '';
        const selTahun = form ? form.querySelector('select[name="tahun"]').value : '';
        // status pills active check: presence of active not Semua already implies filter, but we also check window location
        const hasOther = selBulan !== '' || selTahun !== '' || hasQ;
        // status pill active is captured via server hasFilter but update live for q
        if(hasQ || hasOther) resetBtn.style.display = '';
        else {
            // fallback to server hasFilter for status pills
            const serverHas = <?= json_encode($hasFilter) ?>;
            resetBtn.style.display = serverHas ? '' : 'none';
        }
    }
    function toggleClear(){
        if(!qInput || !qClear) return;
        if(qInput.value.trim() !== '') qClear.classList.add('visible');
        else qClear.classList.remove('visible');
        updateResetVisibility();
    }
    if(qInput){
        qInput.addEventListener('keyup', function(e){
            if(e.key === 'Enter'){
                e.preventDefault();
                form.submit();
            }
        });
        let debounceTimer;
        qInput.addEventListener('input', function(){
            toggleClear();
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function(){
                // auto submit only if value changed (debounce)
                if(qInput.value !== <?= json_encode($curQ) ?>){
                    form.submit();
                }
            }, 350);
        });
        toggleClear();
    }
    if(qClear && qInput){
        qClear.addEventListener('click', function(){
            qInput.value = '';
            toggleClear();
            form.submit();
        });
    }
    // pill active handling for filter form (optional)
    document.querySelectorAll('.filter-pill').forEach(function(p){
        p.addEventListener('click', function(e){
            // allow normal link navigation
        });
    });

    // Mode Density Toggle (Normal vs Compact) dengan localStorage
    const densityBtn = document.getElementById('btnToggleDensity');
    const densityIcon = document.getElementById('densityIcon');
    const txTable = document.querySelector('.table-responsive table');
    const mobileContainer = document.querySelector('.d-md-none');

    function applyDensity(mode) {
        if (mode === 'compact') {
            if (txTable) txTable.classList.add('table-compact');
            if (mobileContainer) mobileContainer.classList.add('table-compact');
            if (densityIcon) densityIcon.className = 'bi bi-list-ul';
            if (densityBtn) setDensityTip('Ubah ke Mode Normal (Renggang)');
        } else {
            if (txTable) txTable.classList.remove('table-compact');
            if (mobileContainer) mobileContainer.classList.remove('table-compact');
            if (densityIcon) densityIcon.className = 'bi bi-distribute-vertical';
            if (densityBtn) setDensityTip('Ubah ke Mode Compact (Rapat)');
        }
        localStorage.setItem('seksi_tx_density', mode);
    }

    // Sinkron teks tooltip Bootstrap (data-bs-original-title) + title native
    function setDensityTip(text) {
        if (!densityBtn) return;
        densityBtn.title = text;
        densityBtn.setAttribute('data-bs-original-title', text);
    }

    const savedDensity = localStorage.getItem('seksi_tx_density') || 'normal';
    applyDensity(savedDensity);

    if (densityBtn) {
        densityBtn.addEventListener('click', function() {
            const isCompact = txTable ? txTable.classList.contains('table-compact') : (localStorage.getItem('seksi_tx_density') === 'compact');
            applyDensity(isCompact ? 'normal' : 'compact');
        });
    }

        // Tombol Salin Uraian (delegasi: tampil penuh + copy)
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.btn-copy-uraian');
        if (!btn) return;
        var textEl = btn.parentElement ? btn.parentElement.querySelector('.uraian-text') : null;
        var text = textEl ? textEl.innerText.trim() : '';
        if (!text) return;
        function done(ok, btn) {
            var icon = btn.querySelector('i');
            function tip(text, show) {
                try {
                    if (typeof bootstrap === 'undefined') return;
                    var inst = bootstrap.Tooltip.getInstance(btn) || new bootstrap.Tooltip(btn);
                    btn.setAttribute('data-bs-original-title', text);
                    if (inst.setContent) inst.setContent({ '.tooltip-inner': text });
                    if (show) inst.show(); else inst.hide();
                } catch (e) {}
            }
            if (ok && icon) {
                icon.className = 'bi bi-check-lg text-success';
                tip('Tersalin!', true);
                setTimeout(function() {
                    icon.className = 'bi bi-clipboard';
                    tip('Salin uraian', false);
                }, 1500);
            }
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function() { done(true, btn); }, function() { done(false, btn); });
        } else {
            // Fallback browser lama / non-HTTPS
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { done(document.execCommand('copy'), btn); }
            catch (err) { done(false, btn); }
            document.body.removeChild(ta);
        }
    });

    // Tombol Unduh Excel BKU
    var btnBku = document.getElementById('btnUnduhBku');    if (btnBku && form) {
        btnBku.addEventListener('click', function() {
            var selBulan = form.querySelector('select[name="bulan"]').value;
            var selTahun = form.querySelector('select[name="tahun"]').value;
            if (!selBulan || !selTahun) {
                alert('Pilih Bulan dan Tahun terlebih dahulu untuk mengunduh BKU');
                return;
            }
            var url = <?= json_encode(base_url('seksi/transaksi/bku')) ?>;
            url += '?bulan=' + encodeURIComponent(selBulan) + '&tahun=' + encodeURIComponent(selTahun);
            window.location.href = url;
        });
    }

    // Kosongkan Tanggal (Filter Lanjutan): kosongkan kedua input lalu terapkan
    var btnClearDate = document.getElementById('btnClearInputDate');
    if (btnClearDate && form) {
        btnClearDate.addEventListener('click', function() {
            var d1 = document.getElementById('inputDari');
            var d2 = document.getElementById('inputSampai');
            if (d1) d1.value = '';
            if (d2) d2.value = '';
            form.submit();
        });
    }

    // Pemilih jumlah data per halaman: muat ulang dengan per_page baru,
    // filter lain tetap terbawa, kembali ke halaman 1.
    var perPageSelect = document.getElementById('trxPerPageSeksi');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', function() {
            var params = new URLSearchParams(window.location.search);
            params.set('per_page', perPageSelect.value);
            params.delete('page');
            window.location.search = params.toString();
        });
    }

    // Aktifkan tooltip Bootstrap pada tombol ikon aksi
    if (typeof bootstrap !== 'undefined') {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            try { bootstrap.Tooltip.getOrCreateInstance(el); } catch (e) {}
        });
    }

});
</script>
<script src="<?= base_url('js/transaksi-ui.js') ?>"></script>
<?php include __DIR__ . '/../spj/_sppd2_modal.php'; ?>
