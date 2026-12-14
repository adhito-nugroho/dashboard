<?php
/**
 * View: Rincian konfigurasi transfer perjalanan dinas (read-only).
 * Variabel: $batch, $groups, $totals, $guMap
 */
$batch  = $batch  ?? [];
$groups = $groups ?? [];
$totals = $totals ?? ['jml' => 0, 'nilai' => 0.0, 'potongan' => 0.0, 'bersih' => 0.0];
$guMap  = $guMap  ?? [];

$rp = static fn($v): string => 'Rp ' . number_format((float) $v, 0, ',', '.');
$fmtTanggal = static function ($tgl): string {
    $tgl = trim((string) $tgl);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $tgl, $m)) {
        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }
    return $tgl === '' ? '-' : $tgl;
};
$tanggalSimpan = $fmtTanggal(substr((string) ($batch['created_at'] ?? ''), 0, 10));
$jamSimpan = substr((string) ($batch['created_at'] ?? ''), 11, 5);
?>
<div class="container-fluid px-4 py-3">

    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="<?= base_url('transfer-perjadin') ?>">Transfer Perjalanan Dinas</a></li>
            <li class="breadcrumb-item active">Rincian</li>
        </ol>
    </nav>

    <div class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                <div>
                    <h5 class="fw-bold mb-1 text-dark">
                        <i class="bi bi-list-ul text-primary me-2"></i><?= htmlspecialchars((string) ($batch['nama'] ?? '-')) ?>
                    </h5>
                    <div class="text-muted small">
                        Rincian konfigurasi transfer yang sudah tersimpan (read-only) — bukan aksi transfer ulang.
                    </div>
                    <div class="text-muted small mt-1">
                        <i class="bi bi-clock-history me-1"></i>Disimpan: <?= htmlspecialchars($tanggalSimpan) ?>
                        <?= $jamSimpan !== '' ? ' ' . htmlspecialchars($jamSimpan) : '' ?>
                    </div>
                </div>
                <a href="<?= base_url('transfer-perjadin') ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Kembali
                </a>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body py-3">
                    <div class="text-muted small">Jumlah Transaksi</div>
                    <div class="fw-bold fs-5"><?= number_format((int) ($totals['jml'] ?? 0), 0, ',', '.') ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body py-3">
                    <div class="text-muted small">Total Penerimaan</div>
                    <div class="fw-bold fs-5 text-primary"><?= $rp($totals['nilai'] ?? 0) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body py-3">
                    <div class="text-muted small">Total Potongan</div>
                    <div class="fw-bold fs-5 text-danger"><?= $rp($totals['potongan'] ?? 0) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body py-3">
                    <div class="text-muted small">Penerimaan Bersih</div>
                    <div class="fw-bold fs-5 text-success"><?= $rp($totals['bersih'] ?? 0) ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php if (empty($groups)): ?>
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body text-center text-muted py-4">
                <i class="bi bi-inbox d-block mb-2 opacity-50" style="font-size:1.6rem;"></i>
                Konfigurasi ini belum berisi transaksi.
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($groups as $g): ?>
            <div class="card border-0 shadow-sm rounded-4 mb-3">
                <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <span class="text-muted small">Transfer Ke</span>
                        <div class="fw-bold text-dark"><?= htmlspecialchars((string) $g['label']) ?></div>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-light text-secondary border me-2"><?= (int) $g['jml'] ?> transaksi</span>
                        <span class="fw-semibold">Bersih: <?= $rp($g['bersih']) ?></span>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0" style="font-size:.85rem;">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3 text-center" style="width:42px;">No</th>
                                <th class="text-nowrap" style="width:96px;">Tanggal</th>
                                <th>Nama Penerima</th>
                                <th>Uraian</th>
                                <th class="text-nowrap">No. ST</th>
                                <th class="text-end text-nowrap">Penerimaan</th>
                                <th class="text-end text-nowrap">Potongan</th>
                                <th class="text-end text-nowrap">Bersih</th>
                                <th class="text-center pe-3">Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 0; foreach ($g['rows'] as $r):
                                $no++;
                                $nilai    = (float) ($r['nilai'] ?? 0);
                                $potongan = (float) ($r['potongan'] ?? 0);
                                $guInfo   = $guMap[(int) ($r['id'] ?? 0)] ?? null;
                            ?>
                                <tr>
                                    <td class="ps-3 text-center text-muted"><?= $no ?></td>
                                    <td class="text-nowrap"><?= htmlspecialchars($fmtTanggal($r['tanggal'] ?? '')) ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars((string) ($r['nama_penerima'] ?? '-')) ?></div>
                                        <?php if (!empty($r['pegawai_nip'])): ?>
                                            <div class="text-muted" style="font-size:.72rem;">NIP: <?= htmlspecialchars((string) $r['pegawai_nip']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars((string) ($r['uraian'] ?? '')) ?></td>
                                    <td class="text-nowrap"><?= htmlspecialchars((string) (($r['nomor_surat_tugas'] ?? '') !== '' ? $r['nomor_surat_tugas'] : '-')) ?></td>
                                    <td class="text-end text-nowrap"><?= number_format($nilai, 0, ',', '.') ?></td>
                                    <td class="text-end text-nowrap"><?= number_format($potongan, 0, ',', '.') ?></td>
                                    <td class="text-end text-nowrap fw-semibold"><?= number_format($nilai - $potongan, 0, ',', '.') ?></td>
                                    <td class="text-center pe-3">
                                        <?php if ($guInfo !== null): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"
                                                  title="Sudah masuk <?= htmlspecialchars((string) ($guInfo['nomor'] ?? '')) ?> (<?= htmlspecialchars((string) ($guInfo['status'] ?? '')) ?>) — dilewati saat unduh">
                                                <i class="bi bi-exclamation-triangle me-1"></i>Sudah SPJ GU
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="5" class="ps-3 text-end fw-bold">Subtotal</td>
                                <td class="text-end text-nowrap fw-bold"><?= number_format((float) $g['nilai'], 0, ',', '.') ?></td>
                                <td class="text-end text-nowrap fw-bold"><?= number_format((float) $g['potongan'], 0, ',', '.') ?></td>
                                <td class="text-end text-nowrap fw-bold text-success"><?= number_format((float) $g['bersih'], 0, ',', '.') ?></td>
                                <td class="pe-3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white py-3 px-4">
                <span class="fw-bold"><i class="bi bi-calculator me-2 text-success"></i>Grand Total</span>
            </div>
            <div class="card-body py-3 px-4">
                <div class="row g-3 text-center">
                    <div class="col-md-3 col-6">
                        <div class="text-muted small">Jumlah Transaksi</div>
                        <div class="fw-bold fs-5"><?= number_format((int) $totals['jml'], 0, ',', '.') ?></div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="text-muted small">Penerimaan</div>
                        <div class="fw-bold fs-5 text-primary"><?= $rp($totals['nilai']) ?></div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="text-muted small">Potongan</div>
                        <div class="fw-bold fs-5 text-danger"><?= $rp($totals['potongan']) ?></div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="text-muted small">Penerimaan Bersih</div>
                        <div class="fw-bold fs-5 text-success"><?= $rp($totals['bersih']) ?></div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
