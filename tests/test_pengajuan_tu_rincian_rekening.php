<?php

declare(strict_types=1);

/**
 * Test rincian pemakaian per rekening pada halaman detail TU.
 *
 * Yang dijaga:
 * 1. Tabel Rincian Rekening menampilkan kolom Terpakai & Sisa per rekening.
 * 2. Hanya transaksi terverifikasi yang dihitung; transaksi diajukan diabaikan.
 * 3. Rekening yang dipakai tetapi tidak tercantum di rincian TU tetap tampil
 *    sebagai "di luar rincian" agar pemakaiannya tidak hilang dari laporan.
 *
 * Data uji disemai sementara lalu dihapus di akhir.
 */

require_once __DIR__ . '/../config/load_env.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

use App\Models\PengajuanTu;

function ok(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException('GAGAL: ' . $msg);
    }
    echo "  [OK] {$msg}\n";
}

echo "=== TEST RINCIAN REKENING TERPAKAI PADA DETAIL TU ===\n";

$db   = Database::getConnection();
$tag  = 'TEST-TU-REK-' . date('His');

// Cari sub kegiatan dengan minimal 3 rekening agar bisa menguji rekening
// "di luar rincian".
$sub = $db->query("
    SELECT sub_kegiatan_id
    FROM rekening
    GROUP BY sub_kegiatan_id
    HAVING COUNT(*) >= 3
    ORDER BY COUNT(*) DESC
    LIMIT 1
")->fetchColumn();
if (!$sub) {
    echo "SKIP: tidak ada sub kegiatan dengan >= 3 rekening\n";
    exit(0);
}
$subKegiatanId = (int) $sub;
$rekenings = $db->query("
    SELECT id, kode_rekening, nama_rekening
    FROM rekening
    WHERE sub_kegiatan_id = {$subKegiatanId}
    ORDER BY kode_rekening
    LIMIT 3
")->fetchAll(PDO::FETCH_ASSOC);
$seksiId = (int) $db->query("
    SELECT seksi_id FROM sub_kegiatan WHERE id = {$subKegiatanId}
")->fetchColumn();

$rekPlanned1 = $rekenings[0];
$rekPlanned2 = $rekenings[1];
$rekLuar     = $rekenings[2];

$createdTu  = [];
$createdTrx = [];

try {
    $insTu = $db->prepare("
        INSERT INTO pengajuan_tu
            (nomor_pengajuan, tanggal_pengajuan, seksi_id, rekening_id, tahun, bulan,
             kebutuhan, keperluan, status, nomor_sp2d, tanggal_cair, nominal_cair,
             batas_spj, nominal_digunakan, nominal_disetor)
        VALUES
            (:nomor, '2026-12-01', :seksi, :rekening, 2026, 12,
             1000000, :keperluan, 'selesai', 'SP2D-TEST', '2026-12-02', 1000000,
             '2027-01-01', 550000, 450000)
    ");
    $insTu->execute([
        ':nomor' => $tag, ':seksi' => $seksiId, ':rekening' => (int) $rekPlanned1['id'],
        ':keperluan' => 'TEST rincian rekening TU',
    ]);
    $tuId = (int) $db->lastInsertId();
    $createdTu[] = $tuId;

    $insRek = $db->prepare("
        INSERT INTO pengajuan_tu_rekening (pengajuan_tu_id, rekening_id, nominal)
        VALUES (:tu, :rekening, :nominal)
    ");
    $insRek->execute([':tu' => $tuId, ':rekening' => (int) $rekPlanned1['id'], ':nominal' => 600000]);
    $insRek->execute([':tu' => $tuId, ':rekening' => (int) $rekPlanned2['id'], ':nominal' => 400000]);

    $insTrx = $db->prepare("
        INSERT INTO transaksi
            (tanggal, tanggal_lunas_dibayar, seksi_id, rekening_id, uraian, nilai,
             status, sumber_dana, pengajuan_tu_id)
        VALUES ('2026-12-05', '2026-12-05', :seksi, :rekening, :uraian, :nilai,
                :status, 'UP', :tu)
    ");
    $insTrx->execute([
        ':seksi' => $seksiId, ':rekening' => (int) $rekPlanned1['id'],
        ':uraian' => $tag . ' rekening 1', ':nilai' => 250000,
        ':status' => 'diverifikasi', ':tu' => $tuId,
    ]);
    $createdTrx[] = (int) $db->lastInsertId();
    $insTrx->execute([
        ':seksi' => $seksiId, ':rekening' => (int) $rekLuar['id'],
        ':uraian' => $tag . ' rekening luar', ':nilai' => 300000,
        ':status' => 'diverifikasi', ':tu' => $tuId,
    ]);
    $createdTrx[] = (int) $db->lastInsertId();
    // Transaksi diajukan tidak boleh ikut sebagai terpakai.
    $insTrx->execute([
        ':seksi' => $seksiId, ':rekening' => (int) $rekPlanned2['id'],
        ':uraian' => $tag . ' masih diajukan', ':nilai' => 100000,
        ':status' => 'diajukan', ':tu' => $tuId,
    ]);
    $createdTrx[] = (int) $db->lastInsertId();

    $model = new PengajuanTu($db);
    $data  = $model->getByIdWithTransaksi($tuId);
    ok($data !== null, 'detail TU termuat');

    $programs = [];
    ob_start();
    include __DIR__ . '/../views/pengajuan_tu/show.php';
    $html = ob_get_clean();

    ok(str_contains($html, 'Rincian Rekening &amp; Pemakaian') || str_contains($html, 'Rincian Rekening & Pemakaian'),
        'judul rincian rekening tampil');
    ok(str_contains($html, $rekPlanned1['kode_rekening']), 'rekening rencana 1 tampil');
    ok(str_contains($html, $rekPlanned2['kode_rekening']), 'rekening rencana 2 tampil');
    ok(str_contains($html, 'di luar rincian'), 'rekening di luar rincian ditandai');
    ok(str_contains($html, $rekLuar['kode_rekening']), 'rekening luar tetap tampil');
    // Total terpakai = 250rb + 300rb (transaksi diajukan tidak dihitung).
    ok(str_contains($html, '550.000'), 'total terpakai 550.000 tampil');
    ok(!str_contains($html, '650.000'), 'transaksi diajukan 100rb tidak ikut terpakai');

    echo "\nSEMUA TEST LULUS.\n";
} finally {
    if ($createdTrx) {
        $in = implode(',', array_map('intval', $createdTrx));
        $db->exec("DELETE FROM transaksi WHERE id IN ({$in})");
    }
    if ($createdTu) {
        $in = implode(',', array_map('intval', $createdTu));
        $db->exec("DELETE FROM pengajuan_tu_rekening WHERE pengajuan_tu_id IN ({$in})");
        $db->exec("DELETE FROM pengajuan_tu WHERE id IN ({$in})");
    }
}
