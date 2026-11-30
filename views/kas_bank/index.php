<?php
$namaBulanMap = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
$bulanTampil = $namaBulanMap[$bulan] ?? (string)$bulan;

$flash     = $_SESSION['flash_message'] ?? null;
$flashType = $_SESSION['flash_type'] ?? 'info';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

// Angka ringkasan dipakai beberapa blok; cast sekali agar konsisten.
$saldoKas       = (float) $ringkasan['saldo_kas_saat_ini'];
$guMenunggu     = (float) $ringkasan['gu_menunggu_cair'];
$proyeksiKas    = (float) $ringkasan['proyeksi_kas_setelah_cair'];
$danaTuDiKas    = (float) $ringkasan['dana_tu_di_kas'];
$danaGuDiKas    = (float) $ringkasan['dana_gu_di_kas'];

$plafondUp      = (float) $ringkasan['plafond_up'];
$terpakaiPlafon = (float) $ringkasan['terpakai_plafon_up'];
$sisaPlafon     = (float) $ringkasan['sisa_plafon_up'];
// Plafon = batas SATU putaran GU. Kapasitas bulanan = plafon × maksimal
// putaran (batas teoretis). Terpakai = realisasi GU nyata (SUM nilai GU),
// bukan plafon — nilai tiap GU dihitung dari SPJ sehingga bisa di bawah plafon.
$siklusGu        = max(1, (int) $ringkasan['siklus_gu']);
$kapasitasPlafon = (float) $ringkasan['kapasitas_plafon'];
$pctPlafon       = $kapasitasPlafon > 0 ? min(100, max(0, $terpakaiPlafon / $kapasitasPlafon * 100)) : 0;

$realisasiGu   = (float) $ringkasan['realisasi_gu'];
$realisasiTu   = (float) $ringkasan['realisasi_tu'];
$belanjaBelumDiganti  = (float) $ringkasan['belanja_belum_diganti'];
$belanjaBelumJumlah   = (int) $ringkasan['belanja_belum_diganti_jumlah'];
$potensiGu     = (float) $ringkasan['potensi_gu'];
$sisaPutaranGu = (int) $ringkasan['sisa_putaran_gu'];
$lebihPlafon   = (float) $ringkasan['belanja_lebih_plafon'];
$proyeksiTerpakai = (float) $ringkasan['proyeksi_terpakai'];
$proyeksiSisa     = (float) $ringkasan['proyeksi_sisa'];
$selisihRekonsiliasi = (float) $ringkasan['selisih_rekonsiliasi'];
$saldoSeharusnya     = (float) $ringkasan['saldo_seharusnya'];

// Skala bar = kapasitas bulanan. Segmen 1 realisasi GU (solid), segmen 2
// potensi GU berikutnya (pola pucat), sisanya track abu-abu.
$pctRealisasi = $kapasitasPlafon > 0 ? min(100, $realisasiGu / $kapasitasPlafon * 100) : 0;
$pctPotensi   = $kapasitasPlafon > 0 ? min(100 - $pctRealisasi, $potensiGu / $kapasitasPlafon * 100) : 0;
$pctProyeksi  = $kapasitasPlafon > 0 ? min(100, $proyeksiTerpakai / $kapasitasPlafon * 100) : 0;

// Proyeksi hanya berbeda dari saldo bila ada GU menunggu cair.
$proyeksiBerbeda = abs($proyeksiKas - $saldoKas) >= 0.01;
?>

<div class="container-fluid px-4 py-3 kb-page">
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flashType === 'error' ? 'danger' : ($flashType === 'success' ? 'success' : 'info') ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($flash) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>

    <!-- Header: judul + filter + aksi utama sejajar -->
    <div class="kb-head">
        <div>
            <h1 class="kb-head__title">
                <i class="bi bi-bank text-primary me-2"></i>Buku Pembantu Kas &amp; Monitoring UP/GU
            </h1>
            <p class="kb-head__sub">
                Pencatatan saldo kas/bank, pemantauan pencairan GU, dan akumulasi SPJ belanja periode
                <strong class="text-dark"><?= htmlspecialchars($bulanTampil) ?> <?= (int) $tahun ?></strong>.
            </p>
        </div>

        <div class="kb-head__actions">
            <form method="GET" action="<?= base_url('kas-bank') ?>" class="kb-filter"
                  aria-label="Filter periode kas dan bank">
                <label class="visually-hidden" for="kbFilterBulan">Bulan</label>
                <select name="bulan" id="kbFilterBulan" class="form-select form-select-sm">
                    <?php foreach ($namaBulanMap as $m => $nama): ?>
                        <option value="<?= $m ?>" <?= $m === $bulan ? 'selected' : '' ?>><?= $nama ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="visually-hidden" for="kbFilterTahun">Tahun</label>
                <select name="tahun" id="kbFilterTahun" class="form-select form-select-sm">
                    <?php for ($y = (int) date('Y') + 1; $y >= 2024; $y--): ?>
                        <option value="<?= $y ?>" <?= $y === (int) $tahun ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-primary px-3">
                    <i class="bi bi-filter me-1"></i>Tampilkan
                </button>
            </form>

            <button type="button" class="btn btn-success px-3 kb-head__cta" data-bs-toggle="modal" data-bs-target="#modalTambahKas">
                <i class="bi bi-plus-circle me-1"></i>Catat GU / Penerimaan
            </button>
        </div>
    </div>

    <!-- Kartu ringkasan -->
    <div class="row g-3 mb-4">
        <!-- 1. Saldo Kas/Bank Riil -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 kb-kpi kb-kpi--saldo">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="kb-kpi__label">Saldo Kas/Bank Riil</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Tersedia</span>
                </div>
                <div class="kb-kpi__value font-monospace text-white"><?= rp($saldoKas) ?></div>
                <div class="border-top border-secondary-subtle pt-2 mt-1 mb-1" style="border-color: rgba(255,255,255,0.15) !important;">
                    <div class="d-flex justify-content-between align-items-center gap-2" title="Pencairan TU dikurangi belanja dari dana TU dan setoran sisa TU">
                        <span class="kb-kpi__label mb-0" style="color:#bfdbfe;">Uang TU</span>
                        <span class="font-monospace fw-bold" style="color:#fde68a;"><?= rp($danaTuDiKas) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center gap-2 mt-1" title="Saldo kas di luar dana TU — dana operasional UP/GU">
                        <span class="kb-kpi__label mb-0" style="color:#bfdbfe;">Uang GU</span>
                        <span class="font-monospace fw-bold" style="color:#86efac;"><?= rp($danaGuDiKas) ?></span>
                    </div>
                </div>
                <p class="kb-kpi__note"><i class="bi bi-wallet2 me-1"></i>Uang fisik/bank siap pakai</p>
            </div>
        </div>

        <!-- 2. GU Menunggu Cair -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card shadow-sm rounded-4 kb-kpi kb-kpi--warn">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="kb-kpi__label text-warning-emphasis">GU Menunggu Cair</span>
                    <span class="kb-kpi__icon text-warning-emphasis" aria-hidden="true"><i class="bi bi-hourglass-split"></i></span>
                </div>
                <div class="kb-kpi__value font-monospace text-warning-emphasis"><?= rp($guMenunggu) ?></div>
                <p class="kb-kpi__note text-warning-emphasis">SPJ diajukan ke Kasda (proses SP2D)</p>
            </div>
        </div>

        <!-- 3. Belanja terverifikasi yang belum diganti GU (potensi GU) -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card shadow-sm rounded-4 kb-kpi kb-kpi--accent">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="kb-kpi__label text-primary-emphasis">Belanja Terverifikasi, Belum Diganti</span>
                    <span class="kb-kpi__icon text-primary-emphasis" aria-hidden="true"><i class="bi bi-receipt"></i></span>
                </div>
                <div class="kb-kpi__value font-monospace text-primary-emphasis"><?= rp($belanjaBelumDiganti) ?></div>
                <p class="kb-kpi__note">
                    <?= (int) $belanjaBelumJumlah ?> transaksi · potensi nilai GU berikutnya
                </p>
            </div>
        </div>

        <!-- 4. Proyeksi Kas Setelah GU Cair -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card shadow-sm rounded-4 kb-kpi kb-kpi--success <?= $proyeksiBerbeda ? '' : 'kb-kpi--muted' ?>">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="kb-kpi__label text-success-emphasis">Proyeksi Kas</span>
                    <span class="kb-kpi__icon text-success-emphasis" aria-hidden="true"><i class="bi bi-graph-up-arrow"></i></span>
                </div>
                <div class="kb-kpi__value font-monospace <?= $proyeksiBerbeda ? 'text-success-emphasis' : 'text-secondary' ?>">
                    <?= rp($proyeksiKas) ?>
                </div>
                <p class="kb-kpi__note">
                    <?php if ($proyeksiBerbeda): ?>
                        Saldo riil + GU yang segera cair (+<?= rp($proyeksiKas - $saldoKas) ?>)
                    <?php else: ?>
                        Sama dengan saldo — belum ada GU menunggu cair
                    <?php endif; ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Panel plafon UP: progress + stepper mekanisme -->
    <div class="card shadow-sm rounded-4 mb-4 kb-plafon">
        <div class="kb-plafon__row mb-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <i class="bi bi-info-circle-fill text-primary" aria-hidden="true"></i>
                <span class="kb-plafon__label">
                    Plafon UP/GU <?= (int) $tahun ?>:
                    <span class="kb-plafon__value font-monospace text-dark"><?= rp($plafondUp) ?></span>
                    <span class="text-muted" title="Maksimal 2 putaran GU per bulan, dihitung dari tanggal cair (GU yang belum cair dihitung pada tanggal pengajuan).">/ putaran · maks <?= $siklusGu ?> putaran =
                        <span class="font-monospace text-dark"><?= rp($kapasitasPlafon) ?></span></span>
                </span>
                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2"
                        style="font-size:0.75rem;" data-bs-toggle="modal" data-bs-target="#modalPlafonUp">
                    <i class="bi bi-pencil-square me-1"></i>Ubah
                </button>
            </div>
            <div class="d-flex align-items-center gap-3 flex-wrap small">
                <span class="text-muted">Terpakai saat ini
                    <strong class="font-monospace text-dark"><?= rp($terpakaiPlafon) ?></strong>
                    <span class="text-muted">(<?= number_format($pctPlafon, 1, ',', '.') ?>%)</span>
                </span>
                <span class="text-muted">Sisa
                    <strong class="font-monospace <?= $sisaPlafon < 0 ? 'text-danger' : 'text-success' ?>"><?= rp($sisaPlafon) ?></strong>
                </span>
            </div>
        </div>

        <div class="kb-progress kb-progress--split kb-progress--siklus" role="img"
             aria-label="Realisasi GU <?= rp($realisasiGu) ?>, potensi GU berikutnya <?= rp($potensiGu) ?>, dari kapasitas <?= rp($kapasitasPlafon) ?> bulan <?= htmlspecialchars($bulanTampil) ?> <?= (int) $tahun ?>">
            <div class="kb-progress__bar kb-progress__bar--gu" style="width: <?= number_format($pctRealisasi, 2, '.', '') ?>%;"></div>
            <?php if ($potensiGu > 0): ?>
                <div class="kb-progress__bar kb-progress__bar--potensi"
                     style="width: <?= number_format($pctPotensi, 2, '.', '') ?>%;"
                     title="Perkiraan, belum diajukan. Nilai final mengikuti SPJ yang diajukan."></div>
            <?php endif; ?>
            <?php for ($i = 1; $i < $siklusGu; $i++): ?>
                <span class="kb-progress__mark" style="left: <?= number_format($i * 100 / $siklusGu, 2, '.', '') ?>%;"></span>
            <?php endfor; ?>
        </div>
        <div class="d-flex justify-content-between small text-muted mt-1 flex-wrap gap-2">
            <span class="kb-legend">
                <span class="kb-legend__dot kb-legend__dot--gu"></span>
                Realisasi GU <strong class="font-monospace text-dark"><?= rp($realisasiGu) ?></strong>
                <?php if ($potensiGu > 0): ?>
                    <span class="ms-2"><span class="kb-legend__dot kb-legend__dot--potensi"></span>
                    Potensi GU berikutnya <strong class="font-monospace text-dark"><?= rp($potensiGu) ?></strong></span>
                <?php endif; ?>
                <span class="ms-2"><span class="kb-legend__dot kb-legend__dot--tu"></span>
                Realisasi TU <strong class="font-monospace text-dark"><?= rp($realisasiTu) ?></strong></span>
                <span class="text-muted">(di luar plafon GU)</span>
            </span>
        </div>
        <div class="d-flex justify-content-between small mt-1 flex-wrap gap-2">
            <span class="text-muted">
                Proyeksi setelah GU berikutnya:
                <strong class="font-monospace text-dark"><?= rp($proyeksiTerpakai) ?></strong>
                <span class="text-muted">(<?= number_format($pctProyeksi, 2, ',', '.') ?>%)</span>
            </span>
            <span class="text-muted">Sisa <strong class="font-monospace <?= $proyeksiSisa < 0 ? 'text-danger' : 'text-success' ?>"><?= rp($proyeksiSisa) ?></strong></span>
        </div>

        <?php if ($lebihPlafon > 0): ?>
            <div class="alert alert-warning py-2 px-3 mt-2 mb-0 small" role="alert">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Belanja belum diganti melebihi plafon per putaran. Selisih <strong><?= rp($lebihPlafon) ?></strong>
                tidak bisa masuk GU putaran ini.
            </div>
        <?php endif; ?>

        <?php if (abs($selisihRekonsiliasi) >= 0.01): ?>
            <div class="alert alert-light border py-2 px-3 mt-2 mb-0 small text-muted" role="status">
                <i class="bi bi-calculator me-1"></i>
                Selisih rekonsiliasi <strong><?= rp($selisihRekonsiliasi) ?></strong>
                (saldo <?= rp($saldoKas) ?> vs plafon − belanja belum diganti <?= rp($saldoSeharusnya) ?>),
                dengan asumsi tidak ada dana TU yang terpakai.
            </div>
        <?php endif; ?>

        <?php if ($sisaPutaranGu <= 0): ?>
            <div class="alert alert-info py-2 px-3 mt-2 mb-0 small" role="alert">
                <i class="bi bi-info-circle me-1"></i>
                Putaran GU bulan ini sudah penuh (<?= $siklusGu ?>x). Pengajuan GU berikutnya dilakukan bulan depan.
            </div>
        <?php endif; ?>

        <div class="kb-stepper" role="list" aria-label="Mekanisme GU">
            <div class="kb-stepper__step" role="listitem"><i class="bi bi-receipt" aria-hidden="true"></i>Belanja diverifikasi</div>
            <span class="kb-stepper__arrow" aria-hidden="true"><i class="bi bi-arrow-right"></i></span>
            <div class="kb-stepper__step" role="listitem"><i class="bi bi-file-earmark-check" aria-hidden="true"></i>SPJ</div>
            <span class="kb-stepper__arrow" aria-hidden="true"><i class="bi bi-arrow-right"></i></span>
            <div class="kb-stepper__step is-active" role="listitem"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>GU</div>
            <span class="kb-stepper__arrow" aria-hidden="true"><i class="bi bi-arrow-right"></i></span>
            <div class="kb-stepper__step" role="listitem"><i class="bi bi-cash-coin" aria-hidden="true"></i>Kas kembali</div>
        </div>
    </div>

    <!-- Tabel mutasi (full width) + panel belanja ringkas -->
    <div class="row g-4">
        <!-- Riwayat Penerimaan Kas / Pencairan GU -->
        <div class="col-12 col-xxl-8">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center border-bottom flex-wrap gap-2">
                    <div class="kb-min0">
                        <h2 class="h6 fw-bold mb-0 text-dark">
                            <i class="bi bi-arrow-down-left-circle text-success me-2" aria-hidden="true"></i>Penerimaan Kas &amp; Status Pencairan GU
                        </h2>
                        <small class="text-muted">Saldo awal, pencairan UP, dan pengajuan/pencairan dana GU</small>
                    </div>
                    <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace">
                        Cair: <?= rp($ringkasan['total_penerimaan_cair']) ?>
                    </span>
                </div>
                <div class="card-body p-0">
                    <div class="kb-scroll">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 kb-table">
                                <caption class="visually-hidden">Daftar mutasi penerimaan kas dan status pencairan GU</caption>
                                <thead class="table-light">
                                    <tr>
                                        <th scope="col" class="ps-4 sticky-col col-tanggal">Tanggal</th>
                                        <th scope="col" class="col-status">Jenis &amp; Status</th>
                                        <th scope="col" class="col-bukti">No. Bukti / SP2D</th>
                                        <th scope="col" class="col-ket">Keterangan</th>
                                        <th scope="col" class="text-end col-nominal">Nominal</th>
                                        <th scope="col" class="text-center pe-4 col-aksi">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($mutasiList)): ?>
                                        <tr>
                                            <td colspan="6">
                                                <div class="kb-empty">
                                                    <i class="bi bi-inbox" aria-hidden="true"></i>
                                                    Belum ada catatan mutasi penerimaan di periode ini.
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($mutasiList as $m): ?>
                                            <?php
                                            // Label jenis dipisah dari warna & arah. Badge dibatasi
                                            // dua: (1) jenis+arah, (2) status pencairan.
                                            $jenisLabel = [
                                                'saldo_awal' => 'Saldo Awal',
                                                'up'         => 'Pencairan UP',
                                                'gu'         => 'Pencairan GU',
                                                'tu'         => 'Pencairan TU',
                                                'setoran'    => 'Setoran Kas',
                                                'lainnya'    => 'Lainnya',
                                            ][$m['jenis']] ?? 'Penerimaan';

                                            $isPending = ($m['status'] === 'menunggu_cair');
                                            $isKeluar  = ($m['arah'] ?? 'masuk') === 'keluar';
                                            $isTu      = ($m['jenis_dana'] ?? 'UP_GU') === 'TU';
                                            $nominal   = (float) $m['nominal'];

                                            // Warna jenis mengikuti makna: TU info, setoran/keluar
                                            // danger, GU/UP primary.
                                            if ($isKeluar) {
                                                $jenisClass = 'bg-danger-subtle text-danger-emphasis border-danger-subtle';
                                            } elseif ($isTu) {
                                                $jenisClass = 'bg-info-subtle text-info-emphasis border-info-subtle';
                                            } elseif ($m['jenis'] === 'gu' || $m['jenis'] === 'up') {
                                                $jenisClass = 'bg-primary-subtle text-primary-emphasis border-primary-subtle';
                                            } else {
                                                $jenisClass = 'bg-secondary-subtle text-secondary-emphasis border-secondary-subtle';
                                            }

                                            $statusClass = $isPending
                                                ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle'
                                                : 'bg-success-subtle text-success-emphasis border-success-subtle';
                                            ?>
                                            <tr>
                                                <td class="ps-4 sticky-col col-tanggal">
                                                    <span class="fw-semibold text-dark font-monospace" style="font-size:0.8rem;">
                                                        <?= date('d/m/Y', strtotime($m['tanggal'])) ?>
                                                    </span>
                                                    <?php if (!empty($m['tanggal_cair']) && $m['status'] === 'cair'): ?>
                                                        <small class="d-block text-success" style="font-size:0.68rem;" title="Tanggal cair ke bank">
                                                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Cair <?= date('d/m/Y', strtotime($m['tanggal_cair'])) ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </td>

                                                <td class="col-status">
                                                    <div class="kb-badges">
                                                        <span class="badge border <?= $jenisClass ?>">
                                                            <?php if ($isKeluar): ?>
                                                                <i class="bi bi-arrow-up-right me-1" aria-hidden="true"></i>
                                                            <?php else: ?>
                                                                <i class="bi bi-arrow-down-left me-1" aria-hidden="true"></i>
                                                            <?php endif; ?>
                                                            <?= htmlspecialchars($jenisLabel) ?>
                                                        </span>
                                                        <span class="badge border <?= $statusClass ?>">
                                                            <?php if ($isPending): ?>
                                                                <i class="bi bi-hourglass me-1" aria-hidden="true"></i>Menunggu
                                                            <?php else: ?>
                                                                <i class="bi bi-check2 me-1" aria-hidden="true"></i>Cair
                                                            <?php endif; ?>
                                                        </span>
                                                    </div>
                                                </td>

                                                <td class="col-bukti font-monospace text-muted" style="font-size:0.78rem;">
                                                    <?= htmlspecialchars($m['nomor_bukti'] ?: '-') ?>
                                                </td>

                                                <td class="col-ket">
                                                    <span class="kb-ket__title" title="<?= htmlspecialchars($m['keterangan']) ?>">
                                                        <?= htmlspecialchars($m['keterangan']) ?>
                                                    </span>
                                                    <small class="kb-ket__meta">
                                                        <i class="bi bi-wallet2 me-1" aria-hidden="true"></i><?= $isTu ? 'Dana TU' : 'Dana UP/GU' ?>
                                                        <?php if (!empty($m['nomor_bukti'])): ?>
                                                            &middot; <?= htmlspecialchars($m['nomor_bukti']) ?>
                                                        <?php endif; ?>
                                                    </small>
                                                    <?php if ($isPending): ?>
                                                        <form method="POST" action="<?= base_url('kas-bank/cairkan/' . (int) $m['id']) ?>" class="mt-1"
                                                              onsubmit="return confirm('Tandai dana GU ini sudah cair dan masuk ke rekening kas/bank?')">
                                                            <input type="hidden" name="tanggal_cair" value="<?= date('Y-m-d') ?>">
                                                            <button type="submit" class="btn btn-sm btn-success py-0 px-2 fw-semibold" style="font-size:0.72rem;">
                                                                <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Tandai Sudah Cair
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>

                                                <td class="text-end col-nominal">
                                                    <span class="kb-nominal font-monospace fw-bold <?= $isPending ? 'text-warning-emphasis' : ($isKeluar ? 'text-danger' : 'text-success') ?>">
                                                        <?= $isKeluar ? '−' : '+' ?> <?= rp($nominal) ?>
                                                    </span>
                                                </td>

                                                <td class="text-center pe-4 col-aksi">
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm btn-light p-1 rounded-circle" type="button"
                                                                data-bs-toggle="dropdown" aria-expanded="false"
                                                                aria-label="Aksi untuk mutasi tanggal <?= date('d/m/Y', strtotime($m['tanggal'])) ?>">
                                                            <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
                                                        </button>
                                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0" style="font-size:0.85rem;">
                                                            <?php if ($isPending): ?>
                                                                <li>
                                                                    <form method="POST" action="<?= base_url('kas-bank/cairkan/' . (int) $m['id']) ?>">
                                                                        <button type="submit" class="dropdown-item text-success fw-semibold">
                                                                            <i class="bi bi-check-circle me-2" aria-hidden="true"></i>Tandai Cair
                                                                        </button>
                                                                    </form>
                                                                </li>
                                                            <?php endif; ?>
                                                            <li>
                                                                <button class="dropdown-item btn-edit-kas"
                                                                        data-id="<?= (int) $m['id'] ?>"
                                                                        data-tanggal="<?= htmlspecialchars($m['tanggal']) ?>"
                                                                        data-jenis="<?= htmlspecialchars($m['jenis']) ?>"
                                                                        data-arah="<?= htmlspecialchars($m['arah'] ?? 'masuk') ?>"
                                                                        data-jenis-dana="<?= htmlspecialchars($m['jenis_dana'] ?? 'UP_GU') ?>"
                                                                        data-status="<?= htmlspecialchars($m['status']) ?>"
                                                                        data-nomor="<?= htmlspecialchars($m['nomor_bukti'] ?? '') ?>"
                                                                        data-keterangan="<?= htmlspecialchars($m['keterangan']) ?>"
                                                                        data-nominal="<?= (float) $m['nominal'] ?>">
                                                                    <i class="bi bi-pencil me-2 text-warning" aria-hidden="true"></i>Edit
                                                                </button>
                                                            </li>
                                                            <li>
                                                                <form method="POST" action="<?= base_url('kas-bank/delete/' . (int) $m['id']) ?>"
                                                                      onsubmit="return confirm('Hapus catatan mutasi kas ini?')">
                                                                    <button type="submit" class="dropdown-item text-danger">
                                                                        <i class="bi bi-trash me-2" aria-hidden="true"></i>Hapus
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        </ul>
                                                    </div>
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

        <!-- Panel Belanja Terverifikasi (daftar ringkas) -->
        <div class="col-12 col-xxl-4">
            <div class="card border-0 shadow-sm rounded-4 h-100 d-flex flex-column">
                <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center border-bottom flex-wrap gap-2">
                    <div class="kb-min0">
                        <h2 class="h6 fw-bold mb-0 text-dark">
                            <i class="bi bi-receipt text-danger me-2" aria-hidden="true"></i>Belanja Terverifikasi
                        </h2>
                        <small class="text-muted">Belum di-SPJ — siap diajukan GU</small>
                    </div>
                    <a href="<?= base_url('transaksi?status=diverifikasi&tahun=' . (int) $tahun) ?>"
                       class="btn btn-sm btn-outline-primary" style="font-size:0.75rem;">Lihat Semua</a>
                </div>

                <div class="flex-grow-1">
                    <?php if (empty($belanjaList)): ?>
                        <div class="kb-empty">
                            <i class="bi bi-inbox" aria-hidden="true"></i>
                            Belum ada pengeluaran terverifikasi pada periode ini.
                        </div>
                    <?php else: ?>
                        <ul class="list-unstyled mb-0">
                            <?php foreach (array_slice($belanjaList, 0, 6) as $b): ?>
                                <li class="kb-belanja__item">
                                    <div class="kb-min0">
                                        <span class="kb-belanja__no">
                                            <?= htmlspecialchars($b['nomor_bukti'] ?: '-') ?>
                                            <span class="text-muted fw-normal" style="font-size:0.68rem;">
                                                &middot; <?= date('d/m/Y', strtotime($b['tanggal_efektif'] ?? $b['tanggal'])) ?>
                                            </span>
                                        </span>
                                        <div class="kb-belanja__uraian" title="<?= htmlspecialchars($b['uraian']) ?>">
                                            <?= htmlspecialchars($b['uraian']) ?>
                                        </div>
                                        <div class="kb-belanja__meta">
                                            <?php if (!empty($b['nama_penerima'])): ?>
                                                <i class="bi bi-person me-1" aria-hidden="true"></i><?= htmlspecialchars($b['nama_penerima']) ?>
                                                &middot;
                                            <?php endif; ?>
                                            <?= htmlspecialchars($b['nama_seksi'] ?? '-') ?>
                                        </div>
                                    </div>
                                    <span class="kb-belanja__nilai font-monospace text-danger">− <?= rp($b['nilai']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if (count($belanjaList) > 6): ?>
                            <a href="<?= base_url('transaksi?status=diverifikasi&tahun=' . (int) $tahun) ?>"
                               class="kb-belanja__more text-decoration-none">
                                Lihat <?= count($belanjaList) - 6 ?> transaksi lainnya
                                <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="card-footer bg-light py-3 px-3 mt-auto">
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Siap diajukan GU (belum diganti)</span>
                        <span class="font-monospace fw-semibold text-dark"><?= rp($belanjaBelumDiganti) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Sudah masuk SPJ GU</span>
                        <span class="font-monospace text-secondary"><?= rp($ringkasan['pengeluaran_sudah_spj_gu']) ?></span>
                    </div>
                    <?php if ((float) $ringkasan['pengeluaran_dana_tu'] > 0): ?>
                        <div class="d-flex justify-content-between align-items-center small mb-1">
                            <span class="text-muted">Dibayar dari dana TU</span>
                            <span class="font-monospace text-secondary"><?= rp($ringkasan['pengeluaran_dana_tu']) ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between align-items-center pt-2 mt-1 border-top">
                        <span class="small fw-semibold text-dark">Total belanja periode ini</span>
                        <strong class="font-monospace text-dark"><?= rp($ringkasan['total_pengeluaran_kas']) ?></strong>
                    </div>
                    <div class="text-muted mt-1" style="font-size:0.7rem;">
                        Saldo kas = saldo awal + penerimaan cair &minus; total belanja ini.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL UBAH PLAFON UP/GU -->
<div class="modal fade" id="modalPlafonUp" tabindex="-1" aria-labelledby="modalPlafonUpLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-primary text-white py-3 px-4 rounded-top-4">
                <h5 class="modal-title fw-bold fs-6" id="modalPlafonUpLabel">
                    <i class="bi bi-sliders me-2"></i>Plafon UP/GU <?= $tahun ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= base_url('kas-bank/plafon') ?>">
                <div class="modal-body p-4">
                    <input type="hidden" name="tahun" value="<?= $tahun ?>">
                    <label class="form-label small fw-bold text-dark">Plafon Tahun Anggaran <?= $tahun ?> (Rp) <span class="text-danger">*</span></label>
                    <input type="text" name="nominal" class="form-control font-monospace fs-5 fw-bold text-primary input-currency"
                           value="<?= rp($ringkasan['plafond_up'], false) ?>" required>
                    <small class="text-muted" style="font-size:0.7rem;">
                        Berlaku untuk tahun <?= $tahun ?>. Tahun lain memakai nilainya sendiri.
                    </small>
                </div>
                <div class="modal-footer bg-light px-4 py-3 rounded-bottom-4">
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-save me-1"></i>Simpan Plafon
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH PENERIMAAN / PENCAIRAN GU -->
<div class="modal fade" id="modalTambahKas" tabindex="-1" aria-labelledby="modalTambahKasLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-primary text-white py-3 px-4 rounded-top-4">
                <h5 class="modal-title fw-bold fs-6" id="modalTambahKasLabel">
                    <i class="bi bi-plus-circle me-2"></i>Catat Pengajuan GU / Penerimaan Kas
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= base_url('kas-bank/store') ?>">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Tanggal Pengajuan / Penerimaan <span class="text-danger">*</span></label>
                        <input type="date" name="tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Jenis Mutasi <span class="text-danger">*</span></label>
                            <select name="jenis" id="tambahJenis" class="form-select" required>
                                <option value="gu" selected>Pencairan GU (Ganti Uang)</option>
                                <option value="saldo_awal">Saldo Awal Bulan</option>
                                <option value="up">Pencairan UP (Uang Persediaan)</option>
                                <option value="tu">Pencairan TU (Tambah Uang)</option>
                                <option value="setoran">Setoran Kas / Pengembalian</option>
                                <option value="lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Status Dana <span class="text-danger">*</span></label>
                            <select name="status" class="form-select" required>
                                <option value="menunggu_cair">⏳ Menunggu Cair (Proses Kasda)</option>
                                <option value="cair">✅ Sudah Cair (Masuk Kas/Bank)</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Kantong Dana <span class="text-danger">*</span></label>
                            <select name="jenis_dana" id="tambahJenisDana" class="form-select" required>
                                <option value="UP_GU" selected>UP/GU — Dana Operasional</option>
                                <option value="TU">TU — Tambah Uang</option>
                            </select>
                            <small class="text-muted" style="font-size:0.7rem;">Dana UP/GU tidak boleh melebihi plafon.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Arah Arus <span class="text-danger">*</span></label>
                            <select name="arah" id="tambahArah" class="form-select" required>
                                <option value="masuk" selected>⬇ Masuk — menambah kas</option>
                                <option value="keluar">⬆ Keluar — mengurangi kas</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Nomor Bukti / SP2D / Ref Bank</label>
                        <input type="text" name="nomor_bukti" class="form-control" placeholder="Contoh: SP2D-GU/09/2026 atau Bukti Transfer">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Keterangan <span class="text-danger">*</span></label>
                        <textarea name="keterangan" class="form-control" rows="2" placeholder="Contoh: Pengajuan GU SPJ Periode 1-15 September 2026" required></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Nominal (Rp) <span class="text-danger">*</span></label>
                        <input type="text" name="nominal" class="form-control font-monospace fs-5 fw-bold text-success input-currency" placeholder="0" required>
                    </div>
                </div>
                <div class="modal-footer bg-light px-4 py-3 rounded-bottom-4">
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-save me-1"></i>Simpan Mutasi Kas
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL EDIT MUTASI KAS -->
<div class="modal fade" id="modalEditKas" tabindex="-1" aria-labelledby="modalEditKasLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-warning text-dark py-3 px-4 rounded-top-4">
                <h5 class="modal-title fw-bold fs-6" id="modalEditKasLabel">
                    <i class="bi bi-pencil-square me-2"></i>Edit Mutasi Kas & Bank
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formEditKas" method="POST" action="">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Tanggal <span class="text-danger">*</span></label>
                        <input type="date" name="tanggal" id="editTanggal" class="form-control" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Jenis Mutasi <span class="text-danger">*</span></label>
                            <select name="jenis" id="editJenis" class="form-select" required>
                                <option value="gu">Pencairan GU (Ganti Uang)</option>
                                <option value="saldo_awal">Saldo Awal Bulan</option>
                                <option value="up">Pencairan UP (Uang Persediaan)</option>
                                <option value="tu">Pencairan TU (Tambah Uang)</option>
                                <option value="setoran">Setoran Kas / Pengembalian</option>
                                <option value="lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Status Dana <span class="text-danger">*</span></label>
                            <select name="status" id="editStatus" class="form-select" required>
                                <option value="menunggu_cair">⏳ Menunggu Cair</option>
                                <option value="cair">✅ Sudah Cair</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Kantong Dana <span class="text-danger">*</span></label>
                            <select name="jenis_dana" id="editJenisDana" class="form-select" required>
                                <option value="UP_GU">UP/GU — Dana Operasional</option>
                                <option value="TU">TU — Tambah Uang</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Arah Arus <span class="text-danger">*</span></label>
                            <select name="arah" id="editArah" class="form-select" required>
                                <option value="masuk">⬇ Masuk — menambah kas</option>
                                <option value="keluar">⬆ Keluar — mengurangi kas</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Nomor Bukti / SP2D / Ref Bank</label>
                        <input type="text" name="nomor_bukti" id="editNomorBukti" class="form-control">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Keterangan <span class="text-danger">*</span></label>
                        <textarea name="keterangan" id="editKeterangan" class="form-control" rows="2" required></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Nominal (Rp) <span class="text-danger">*</span></label>
                        <input type="text" name="nominal" id="editNominal" class="form-control font-monospace fs-5 fw-bold text-success input-currency" required>
                    </div>
                </div>
                <div class="modal-footer bg-light px-4 py-3 rounded-bottom-4">
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning btn-sm px-4 fw-semibold">
                        <i class="bi bi-save me-1"></i>Perbarui Mutasi
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Format input currency ribuan. Nilai input mentah boleh desimal
    // ("1555.5"); ambil bagian integer-nya saja agar tidak jadi "1.555,5"
    // lalu 100x lipat saat disubmit server (bug "1.555.0").
    const integerDigits = (raw) => {
        let s = String(raw || '').trim();
        if (/^\d+\.\d{1,2}$/.test(s)) s = s.split('.')[0]; // desimal DB -> bulat
        return s.replace(/[^\d]/g, '');
    };
    const formatRibuan = (digits) => digits ? new Intl.NumberFormat('id-ID').format(Number(digits)) : '';
    const currencyInputs = document.querySelectorAll('.input-currency');
    currencyInputs.forEach(input => {
        if (input.dataset.kbCurrencyInit) return;
        input.dataset.kbCurrencyInit = '1';
        input.addEventListener('input', function() {
            this.value = formatRibuan(integerDigits(this.value));
        });
    });

    // Modal Edit handler
    const modalEditEl = document.getElementById('modalEditKas');
    const formEdit = document.getElementById('formEditKas');
    const editTanggal = document.getElementById('editTanggal');
    const editJenis = document.getElementById('editJenis');
    const editStatus = document.getElementById('editStatus');
    const editJenisDana = document.getElementById('editJenisDana');
    const editArah = document.getElementById('editArah');
    const editNomorBukti = document.getElementById('editNomorBukti');
    const editKeterangan = document.getElementById('editKeterangan');
    const editNominal = document.getElementById('editNominal');

    document.querySelectorAll('.btn-edit-kas').forEach(btn => {
        btn.addEventListener('click', function() {
            const id = this.getAttribute('data-id');
            const tgl = this.getAttribute('data-tanggal');
            const jenis = this.getAttribute('data-jenis');
            const status = this.getAttribute('data-status');
            const nomor = this.getAttribute('data-nomor');
            const ket = this.getAttribute('data-keterangan');

            formEdit.action = `<?= base_url('kas-bank/update/') ?>${id}`;
            editTanggal.value = tgl;
            editJenis.value = jenis;
            if (editStatus) editStatus.value = status;
            if (editJenisDana) editJenisDana.value = this.getAttribute('data-jenis-dana') || 'UP_GU';
            if (editArah) editArah.value = this.getAttribute('data-arah') || 'masuk';
            editNomorBukti.value = nomor;
            editKeterangan.value = ket;
            // data-nominal adalah desimal DB ("1555.00"); pakai integer murni
            // agar tidak tampil "1.555,5" lalu terkirim 100x lipat.
            editNominal.value = formatRibuan(integerDigits(this.getAttribute('data-nominal') || '0'));

            const modal = new bootstrap.Modal(modalEditEl);
            modal.show();
        });
    });

    // Jenis mutasi menentukan kantong dana & arah yang paling mungkin.
    // Admin tetap bisa mengubahnya manual bila perlu.
    const jenisPreset = {
        gu:          { dana: 'UP_GU', arah: 'masuk'  },
        up:          { dana: 'UP_GU', arah: 'masuk'  },
        saldo_awal:  { dana: 'UP_GU', arah: 'masuk'  },
        tu:          { dana: 'TU',    arah: 'masuk'  },
        setoran:     { dana: 'TU',    arah: 'keluar' },
    };
    const applyPreset = (jenisEl, danaEl, arahEl) => {
        if (!jenisEl || !danaEl || !arahEl) return;
        jenisEl.addEventListener('change', function() {
            const preset = jenisPreset[this.value];
            if (!preset) return;
            danaEl.value = preset.dana;
            arahEl.value = preset.arah;
        });
    };
    applyPreset(
        document.getElementById('tambahJenis'),
        document.getElementById('tambahJenisDana'),
        document.getElementById('tambahArah')
    );

    // Indikator visual konten tabel yang masih bisa di-scroll horizontal.
    document.querySelectorAll('.kb-page .kb-scroll').forEach(function (wrap) {
        const scroller = wrap.querySelector('.table-responsive');
        if (!scroller) return;
        const sync = function () {
            const overflowing = scroller.scrollWidth > scroller.clientWidth + 1;
            wrap.classList.toggle('is-overflowing', overflowing);
            wrap.classList.toggle(
                'is-scrolled-end',
                scroller.scrollLeft + scroller.clientWidth >= scroller.scrollWidth - 1
            );
        };
        scroller.addEventListener('scroll', sync, { passive: true });
        window.addEventListener('resize', sync);
        sync();
    });

    // State loading sederhana: kunci tombol submit agar tidak dobel-klik.
    document.querySelectorAll('.kb-page form').forEach(function (form) {
        form.addEventListener('submit', function () {
            const btn = form.querySelector('button[type="submit"]');
            if (!btn || btn.dataset.kbBusy) return;
            btn.dataset.kbBusy = '1';
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Menyimpan…';
        });
    });
});
</script>
