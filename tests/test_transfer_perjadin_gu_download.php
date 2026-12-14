<?php

declare(strict_types=1);

/**
 * Test unduhan transfer perjadin saat ada baris yang sudah masuk SPJ GU.
 *
 * Aturan yang dijaga:
 * 1. Baris yang sudah SPJ GU dikeluarkan dari data unduhan (tidak ditransfer ulang).
 * 2. Unduhan tetap bisa dibuat dari baris sisanya.
 * 3. Excel menyertakan sheet "Catatan" yang memberi tahu baris yang dilewati.
 *
 * Data uji disemai sementara lalu dihapus di akhir.
 */

require_once __DIR__ . '/../config/load_env.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

use App\Controllers\TransferPerjadinController;
use App\Models\Seksi;
use App\Models\TransferPerjadin;
use App\Services\TransferPerjadinExportService;

function ok(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException('GAGAL: ' . $msg);
    }
    echo "  [OK] {$msg}\n";
}

echo "=== TEST UNDUH TRANSFER PERJADIN DENGAN BARIS SPJ GU ===\n";

$db    = Database::getConnection();
$model = new TransferPerjadin($db);
$tag   = 'TEST-TRP-' . date('His');

$seksiId = (int) $db->query("SELECT id FROM seksi ORDER BY id LIMIT 1")->fetchColumn();
$rekeningId = (int) $db->query("
    SELECT r.id FROM rekening r
    INNER JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
    WHERE sk.seksi_id = {$seksiId}
    ORDER BY r.id LIMIT 1
")->fetchColumn();
if ($seksiId <= 0 || $rekeningId <= 0) {
    echo "SKIP: data seksi/rekening tidak tersedia\n";
    exit(0);
}

$createdTrx = [];
$guId = 0;
$batchId = 0;

try {
    // Pengajuan GU untuk menandai dua transaksi sudah masuk SPJ GU.
    $db->prepare("
        INSERT INTO pengajuan_gu (nomor_pengajuan, tanggal_pengajuan, keterangan, total_nominal, status)
        VALUES (:nomor, '2026-12-01', 'TEST', 0, 'cair')
    ")->execute([':nomor' => 'SPJ-GU-TEST-' . $tag]);
    $guId = (int) $db->lastInsertId();

    $insTrx = $db->prepare("
        INSERT INTO transaksi
            (tanggal, seksi_id, rekening_id, uraian, nama_penerima, nilai, status,
             sumber_dana, pengajuan_gu_id)
        VALUES ('2026-12-05', :seksi, :rekening, :uraian, :nama, :nilai,
                'diverifikasi', 'UP', :gu)
    ");
    $insTrx->execute([
        ':seksi' => $seksiId, ':rekening' => $rekeningId,
        ':uraian' => $tag . ' GU 1', ':nama' => 'PEGAWAI GU SATU',
        ':nilai' => 500000, ':gu' => $guId,
    ]);
    $idGu1 = (int) $db->lastInsertId();
    $createdTrx[] = $idGu1;
    $insTrx->execute([
        ':seksi' => $seksiId, ':rekening' => $rekeningId,
        ':uraian' => $tag . ' GU 2', ':nama' => 'PEGAWAI GU DUA',
        ':nilai' => 400000, ':gu' => $guId,
    ]);
    $idGu2 = (int) $db->lastInsertId();
    $createdTrx[] = $idGu2;
    $insTrx->execute([
        ':seksi' => $seksiId, ':rekening' => $rekeningId,
        ':uraian' => $tag . ' BUKAN GU', ':nama' => 'PEGAWAI BIASA',
        ':nilai' => 300000, ':gu' => null,
    ]);
    $idBiasa = (int) $db->lastInsertId();
    $createdTrx[] = $idBiasa;

    $batchId = $model->createBatch($tag, 1);
    $insTp = $db->prepare("
        INSERT INTO transfer_perjadin (transaksi_id, transfer_ke, potongan, batch_id)
        VALUES (:trx, :ke, 0, :batch)
    ");
    foreach ([$idGu1 => 'PEGAWAI GU SATU', $idGu2 => 'PEGAWAI GU DUA', $idBiasa => 'PEGAWAI BIASA'] as $tid => $ke) {
        $insTp->execute([':trx' => $tid, ':ke' => $ke, ':batch' => $batchId]);
    }

    $guMap = $model->getGuTransaksiMap([$idGu1, $idGu2, $idBiasa]);
    ok(count($guMap) === 2, 'dua transaksi terdeteksi sudah SPJ GU');

    $ctrl = new TransferPerjadinController($model, new Seksi($db));
    $ref  = new ReflectionMethod(TransferPerjadinController::class, 'getBatchExportRows');
    $ref->setAccessible(true);
    $rows = $ref->invoke($ctrl, $batchId, array_keys($guMap));

    ok(count($rows) === 1, 'hanya baris non-GU yang masuk data unduhan');
    ok(($rows[0]['nama'] ?? '') === 'PEGAWAI BIASA', 'baris yang tersisa benar');
    ok(abs((float) ($rows[0]['nilai'] ?? 0) - 300000) < 0.01, 'nilai baris yang tersisa benar');

    // Excel: tetap terbentuk, ada sheet Catatan berisi baris yang dilewati.
    $ss = (new TransferPerjadinExportService())->buildSpreadsheet($rows, $guMap);
    ok($ss->getSheetByName('Rekap') !== null, 'sheet Rekap ada');
    ok($ss->getSheetByName('Detail') !== null, 'sheet Detail ada');
    $catatan = $ss->getSheetByName('Catatan');
    ok($catatan !== null, 'sheet Catatan ada');

    $teksCatatan = '';
    for ($r = 1; $r <= 8; $r++) {
        $teksCatatan .= (string) $catatan->getCell('A' . $r)->getValue() . ' ';
        $teksCatatan .= (string) $catatan->getCell('B' . $r)->getValue() . ' ';
    }
    ok(str_contains($teksCatatan, 'PEGAWAI GU SATU'), 'nama baris GU 1 tercatat di Catatan');
    ok(str_contains($teksCatatan, 'PEGAWAI GU DUA'), 'nama baris GU 2 tercatat di Catatan');
    ok(str_contains($teksCatatan, 'SPJ-GU-TEST-' . $tag), 'nomor SPJ GU tercatat di Catatan');

    $detail = $ss->getSheetByName('Detail');
    $teksDetail = '';
    for ($r = 5; $r <= 7; $r++) {
        $teksDetail .= (string) $detail->getCell('B' . $r)->getValue() . ' ';
    }
    ok(str_contains($teksDetail, 'PEGAWAI BIASA'), 'baris non-GU tetap ada di Detail');
    ok(!str_contains($teksDetail, 'PEGAWAI GU'), 'baris GU tidak ikut di Detail');

    echo "\n3. Halaman rincian read-only\n";
    $batch   = $model->getBatch($batchId);
    $rowsAll = $model->getBatchTransaksi($batchId);
    $grpRef  = new ReflectionMethod(TransferPerjadinController::class, 'buildRincianGroups');
    $grpRef->setAccessible(true);
    ['groups' => $groups, 'totals' => $totals] = $grpRef->invoke($ctrl, $rowsAll);

    ok((int) $totals['jml'] === 3, 'rincian memuat 3 transaksi');
    ok(abs((float) $totals['nilai'] - 1200000) < 0.01, 'total penerimaan rincian 1,2jt');

    ob_start();
    include __DIR__ . '/../views/transfer_perjadin/show.php';
    $html = ob_get_clean();

    ok(str_contains($html, 'bukan aksi transfer ulang'), 'halaman ditandai read-only');
    ok(str_contains($html, 'PEGAWAI GU SATU') && str_contains($html, 'PEGAWAI BIASA'),
        'semua baris (termasuk yang sudah GU) tampil di rincian');
    ok(str_contains($html, 'Sudah SPJ GU'), 'badge "Sudah SPJ GU" tampil');
    ok(str_contains($html, 'Grand Total'), 'grand total tampil');
    ok(str_contains($html, 'Rp 1.200.000'), 'total penerimaan terformat tampil');

    echo "\nSEMUA TEST LULUS.\n";
} finally {
    if ($batchId > 0) {
        $db->exec("DELETE FROM transfer_perjadin WHERE batch_id = {$batchId}");
        $db->exec("DELETE FROM transfer_perjadin_batch WHERE id = {$batchId}");
    }
    if ($createdTrx) {
        $in = implode(',', array_map('intval', $createdTrx));
        $db->exec("DELETE FROM transaksi WHERE id IN ({$in})");
    }
    if ($guId > 0) {
        $db->exec("DELETE FROM pengajuan_gu WHERE id = {$guId}");
    }
}
