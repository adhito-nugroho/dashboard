<?php
$flash = $_SESSION['flash_message'] ?? null;
$flashType = $_SESSION['flash_type'] ?? 'info';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

$saldoPerTanggal = (float) ($komposisi['total'] ?? 0);
$danaTu = (float) ($komposisi['dana_tu'] ?? 0);
$danaGu = (float) ($komposisi['dana_gu'] ?? 0);
$saldoAkhirTahun = (float) ($saldoAkhirTahun ?? 0);
$totalDilimpahkan = (float) ($totalDilimpahkan ?? 0);
$riwayat = $riwayat ?? [];
$tahun = (int) $tahun;
$tanggal = (string) $tanggal;
$bisaLimpah = $saldoPerTanggal > 0.005;
$keteranganDefault = 'Pelimpahan sisa dana kas/bank ke BP akhir tahun anggaran ' . $tahun;
?>

<div class="container-fluid px-4 py-3">
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flashType === 'error' ? 'danger' : ($flashType === 'success' ? 'success' : 'info') ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($flash) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">
                <i class="bi bi-arrow-up-right-circle text-primary me-2"></i>Pelimpahan Dana ke BP
            </h1>
            <p class="text-muted mb-0 small">
                Catat pelimpahan seluruh sisa saldo kas/bank ke Bendahara Pengeluaran (BP) pada akhir tahun anggaran
                agar saldo kas menjadi <strong class="text-dark">Rp 0</strong>.
            </p>
        </div>

        <form method="GET" action="<?= base_url('pelimpahan-bp') ?>" class="d-flex flex-wrap align-items-end gap-2">
            <div>
                <label for="filterTahun" class="form-label small fw-semibold mb-1">Tahun Anggaran</label>
                <select name="tahun" id="filterTahun" class="form-select form-select-sm">
                    <?php for ($y = (int) date('Y') + 1; $y >= 2024; $y--): ?>
                        <option value="<?= $y ?>" <?= $y === $tahun ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div>
                <label for="filterTanggal" class="form-label small fw-semibold mb-1">Tanggal Pelimpahan</label>
                <input type="date" name="tanggal" id="filterTanggal" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($tanggal) ?>" required>
            </div>
            <button type="submit" class="btn btn-sm btn-primary px-3">
                <i class="bi bi-arrow-repeat me-1"></i>Hitung Saldo
            </button>
        </form>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100" style="background:linear-gradient(135deg,#1e40af,#2563eb);color:#fff;">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-semibold" style="color:#dbeafe;">Saldo Kas per <?= date('d/m/Y', strtotime($tanggal)) ?></span>
                        <i class="bi bi-wallet2 opacity-75"></i>
                    </div>
                    <div class="fs-4 fw-bold font-monospace"><?= rp($saldoPerTanggal) ?></div>
                    <div class="small mt-2 pt-2 border-top" style="border-color:rgba(255,255,255,0.2) !important;">
                        <div class="d-flex justify-content-between">
                            <span style="color:#dbeafe;">Uang TU</span>
                            <span class="font-monospace"><?= rp($danaTu) ?></span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span style="color:#dbeafe;">Uang GU</span>
                            <span class="font-monospace"><?= rp($danaGu) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-semibold text-muted">Saldo Akhir Tahun <?= $tahun ?></span>
                        <i class="bi bi-calendar-check text-primary"></i>
                    </div>
                    <div class="fs-4 fw-bold font-monospace <?= abs($saldoAkhirTahun) < 0.005 ? 'text-success' : 'text-dark' ?>">
                        <?= rp($saldoAkhirTahun) ?>
                    </div>
                    <div class="small text-muted mt-2">Per 31/12/<?= $tahun ?></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-semibold text-muted">Total Pelimpahan <?= $tahun ?></span>
                        <i class="bi bi-arrow-up-right-circle text-success"></i>
                    </div>
                    <div class="fs-4 fw-bold font-monospace text-success"><?= rp($totalDilimpahkan) ?></div>
                    <div class="small text-muted mt-2"><?= count($riwayat) ?> baris catatan</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-semibold text-muted">Status Saldo</span>
                        <i class="bi bi-flag text-primary"></i>
                    </div>
                    <?php if (!$bisaLimpah): ?>
                        <div class="fs-5 fw-bold text-success">Saldo sudah Rp 0</div>
                        <div class="small text-muted mt-2">Tidak ada saldo yang perlu dilimpahkan per tanggal ini.</div>
                    <?php else: ?>
                        <div class="fs-5 fw-bold text-warning-emphasis">Siap dilimpahkan</div>
                        <div class="small text-muted mt-2">Seluruh saldo akan dipindahkan ke BP.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-5">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white py-3 px-4 border-bottom">
                    <h2 class="h6 fw-bold mb-0">
                        <i class="bi bi-send-check text-primary me-2"></i>Catat Pelimpahan ke BP
                    </h2>
                    <small class="text-muted">Tanggal saldo dihitung per <?= date('d/m/Y', strtotime($tanggal)) ?></small>
                </div>
                <div class="card-body p-4">
                    <?php if (!$bisaLimpah): ?>
                        <div class="alert alert-success mb-0">
                            <i class="bi bi-check-circle me-1"></i>
                            Saldo kas per <?= date('d/m/Y', strtotime($tanggal)) ?> sudah Rp 0. Tidak ada yang perlu dilimpahkan.
                        </div>
                    <?php else: ?>
                        <form method="POST" action="<?= base_url('pelimpahan-bp/simpan') ?>"
                              onsubmit="return confirm('Catat pelimpahan seluruh saldo <?= htmlspecialchars(rp($saldoPerTanggal)) ?> ke BP? Saldo kas per tanggal tersebut akan menjadi Rp 0.')">
                            <input type="hidden" name="tanggal" value="<?= htmlspecialchars($tanggal) ?>">

                            <div class="mb-3">
                                <label class="form-label small fw-bold">Nominal Dilimpahkan</label>
                                <input type="text" class="form-control font-monospace fs-5 fw-bold text-primary"
                                       value="<?= htmlspecialchars(rp($saldoPerTanggal)) ?>" readonly>
                                <div class="form-text">
                                    Nominal otomatis = seluruh saldo kas per <?= date('d/m/Y', strtotime($tanggal)) ?>.
                                    <?php if ($danaTu > 0.005): ?>
                                        Saldo akan dicatat otomatis per kantong: Uang GU <?= rp($danaGu) ?> dan Uang TU <?= rp($danaTu) ?>.
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="nomorBukti" class="form-label small fw-bold">Nomor Bukti / Referensi</label>
                                <input type="text" name="nomor_bukti" id="nomorBukti" class="form-control"
                                       placeholder="Contoh: BP-LIMPAH/12/<?= $tahun ?>" maxlength="100">
                            </div>

                            <div class="mb-3">
                                <label for="keterangan" class="form-label small fw-bold">Keterangan <span class="text-danger">*</span></label>
                                <textarea name="keterangan" id="keterangan" class="form-control" rows="3" required><?= htmlspecialchars($keteranganDefault) ?></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 fw-semibold">
                                <i class="bi bi-arrow-up-right-circle me-1"></i>Catat Pelimpahan &amp; Nolkan Saldo
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="card-footer bg-light px-4 py-3 small text-muted">
                    <i class="bi bi-info-circle me-1"></i>
                    Pelimpahan dicatat sebagai mutasi kas keluar, sehingga saldo kas tahun anggaran menjadi Rp 0.
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-7">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h2 class="h6 fw-bold mb-0">
                            <i class="bi bi-clock-history text-primary me-2"></i>Riwayat Pelimpahan <?= $tahun ?>
                        </h2>
                        <small class="text-muted">Catatan mutasi pelimpahan dana ke BP</small>
                    </div>
                    <a href="<?= base_url('kas-bank?tahun=' . $tahun . '&bulan=12') ?>" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-bank me-1"></i>Lihat Kas &amp; Bank
                    </a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Tanggal</th>
                                    <th>Nomor Bukti</th>
                                    <th>Keterangan</th>
                                    <th class="text-end">Nominal</th>
                                    <th class="text-center pe-4">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($riwayat)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-5">
                                            <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                                            Belum ada pelimpahan dana ke BP pada tahun <?= $tahun ?>.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($riwayat as $r): ?>
                                        <tr>
                                            <td class="ps-4 text-nowrap font-monospace small fw-semibold">
                                                <?= date('d/m/Y', strtotime((string) $r['tanggal'])) ?>
                                            </td>
                                            <td class="font-monospace small text-muted"><?= htmlspecialchars((string) ($r['nomor_bukti'] ?: '-')) ?></td>
                                            <td>
                                                <div class="small"><?= htmlspecialchars((string) $r['keterangan']) ?></div>
                                                <span class="badge bg-light text-dark border">
                                                    <?= ($r['jenis_dana'] ?? 'UP_GU') === 'TU' ? 'Dana TU' : 'Dana UP/GU' ?>
                                                </span>
                                            </td>
                                            <td class="text-end font-monospace fw-bold text-danger text-nowrap">
                                                − <?= rp($r['nominal']) ?>
                                            </td>
                                            <td class="text-center pe-4">
                                                <form method="POST" action="<?= base_url('pelimpahan-bp/hapus/' . (int) $r['id']) ?>"
                                                      onsubmit="return confirm('Hapus catatan pelimpahan ini? Saldo kas akan kembali bertambah.')">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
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
</div>
