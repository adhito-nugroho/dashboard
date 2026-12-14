<?php

declare(strict_types=1);

/**
 * Test verifikasi transaksi dengan pilihan dana GU (default) atau TU.
 *
 * Aturan yang dijaga:
 * 1. Default verifikasi = GU, pengajuan_tu_id tetap kosong.
 * 2. Memilih TU mengaitkan transaksi ke pengajuan_tu_id.
 * 3. Dana TU harus berstatus cair.
 * 4. Total nilai transaksi yang diverifikasi tidak boleh melebihi sisa dana TU
 *    (ditegakkan, bukan sekadar peringatan).
 * 5. Batal verifikasi melepas tautan TU.
 *
 * Data uji disemai sementara lalu dihapus di akhir.
 */

require_once __DIR__ . '/../config/load_env.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

use App\Controllers\TransaksiController;
use App\Models\Kegiatan;
use App\Models\Pagu;
use App\Models\PengajuanTu;
use App\Models\Program;
use App\Models\Rak;
use App\Models\Rekening;
use App\Models\Seksi;
use App\Models\SubKegiatan;
use App\Models\Transaksi;

function ok(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException('GAGAL: ' . $msg);
    }
    echo "  [OK] {$msg}\n";
}

echo "=== TEST VERIFIKASI DANA GU/TU ===\n";

$db       = Database::getConnection();
$trans    = new Transaksi($db);
$tuModel  = new PengajuanTu($db);
$tag      = 'TEST-VERIF-TU-' . date('His');

$seksiId = (int) $db->query("SELECT id FROM seksi ORDER BY id LIMIT 1")->fetchColumn();
$rek = $db->query("
    SELECT r.id FROM rekening r
    INNER JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
    WHERE sk.seksi_id = {$seksiId}
    ORDER BY r.id LIMIT 1
")->fetch(PDO::FETCH_ASSOC);
if (!$rek) {
    echo "SKIP: tidak ada rekening untuk seksi {$seksiId}\n";
    exit(0);
}
$rekeningId = (int) $rek['id'];

$insertTu = $db->prepare("
    INSERT INTO pengajuan_tu
        (nomor_pengajuan, tanggal_pengajuan, seksi_id, rekening_id, tahun, bulan,
         kebutuhan, keperluan, status, nomor_sp2d, tanggal_cair, nominal_cair,
         batas_spj, nominal_digunakan, nominal_disetor)
    VALUES
        (:nomor, '2026-12-01', :seksi, :rekening, 2026, 12,
         1000000, :keperluan, :status, 'SP2D-TEST', '2026-12-02', :nominal,
         '2027-01-01', 0, 0)
");
$insertTuRek = $db->prepare("
    INSERT INTO pengajuan_tu_rekening (pengajuan_tu_id, rekening_id, nominal)
    VALUES (:tu, :rekening, :nominal)
");

$createdTu  = [];
$createdTrx = [];

try {
    // TU cair Rp 1.000.000 dan TU yang belum cair sebagai pembanding.
    $insertTu->execute([
        ':nomor' => $tag . '-CAIR', ':seksi' => $seksiId, ':rekening' => $rekeningId,
        ':keperluan' => 'TEST dana TU cair', ':status' => 'cair', ':nominal' => 1000000,
    ]);
    $tuId = (int) $db->lastInsertId();
    $createdTu[] = $tuId;
    // Satu TU dicakup beberapa rekening pada sub kegiatan yang sama.
    $rekSameSub = $db->query("
        SELECT id, kode_rekening FROM rekening
        WHERE sub_kegiatan_id = (SELECT sub_kegiatan_id FROM rekening WHERE id = {$rekeningId})
        ORDER BY kode_rekening LIMIT 2
    ")->fetchAll(PDO::FETCH_ASSOC);
    if (!$rekSameSub) {
        $rekSameSub = [['id' => $rekeningId, 'kode_rekening' => '']];
    }
    $nominalPerRek = (int) round(1000000 / count($rekSameSub));
    foreach ($rekSameSub as $rr) {
        $insertTuRek->execute([':tu' => $tuId, ':rekening' => (int) $rr['id'], ':nominal' => $nominalPerRek]);
    }

    $insertTu->execute([
        ':nomor' => $tag . '-BELUM', ':seksi' => $seksiId, ':rekening' => $rekeningId,
        ':keperluan' => 'TEST dana TU belum cair', ':status' => 'disetujui', ':nominal' => 100000,
    ]);
    $tuBelumCairId = (int) $db->lastInsertId();
    $createdTu[] = $tuBelumCairId;
    $insertTuRek->execute([':tu' => $tuBelumCairId, ':rekening' => $rekeningId, ':nominal' => 100000]);

    $id1 = $trans->createSeksi('2026-12-05', $seksiId, $rekeningId, $tag . ' A', 600000, $tag . '/A', 1);
    $id2 = $trans->createSeksi('2026-12-05', $seksiId, $rekeningId, $tag . ' B', 600000, $tag . '/B', 1);
    $createdTrx = [$id1, $id2];

    $ctrl = new TransaksiController(
        $trans,
        new Seksi($db),
        new Pagu($db),
        new Rak($db),
        new Program($db),
        new Kegiatan($db),
        new SubKegiatan($db),
        new Rekening($db)
    );
    $resolve = new ReflectionMethod(TransaksiController::class, 'resolvePengajuanTu');
    $resolve->setAccessible(true);

    echo "\n1. Dana TU yang belum cair ditolak\n";
    [$resId, $resErr] = $resolve->invoke($ctrl, [$id1], (string) $tuBelumCairId);
    ok($resId === null && $resErr !== null, 'pengajuan TU non-cair tidak bisa dipakai');
    ok(str_contains((string) $resErr, 'cair'), 'pesan menyebut status harus cair');

    echo "\n2. Default GU tidak mengaitkan TU\n";
    [$resId, $resErr] = $resolve->invoke($ctrl, [$id1], '');
    ok($resId === null && $resErr === null, 'pilihan kosong = GU, tanpa error');

    echo "\n3. Nilai melebihi sisa dana TU ditolak\n";
    [$resId, $resErr] = $resolve->invoke($ctrl, [$id1, $id2], (string) $tuId);
    ok($resId === null && str_contains((string) $resErr, 'melebihi sisa dana TU'),
        'total 1,2jt > sisa 1jt ditolak');

    echo "\n4. Verifikasi dengan dana TU mengaitkan transaksi\n";
    [$resId, $resErr] = $resolve->invoke($ctrl, [$id1], (string) $tuId);
    ok($resId === $tuId && $resErr === null, 'transaksi pertama lolos validasi');
    ok($trans->verifikasi($id1, 'diverifikasi', 1, '', '2026-12-05', $tuId) === true,
        'verifikasi sukses');
    $trx1 = $trans->getById($id1);
    ok((int) ($trx1['pengajuan_tu_id'] ?? 0) === $tuId, 'pengajuan_tu_id terisi');
    ok(abs($tuModel->getSisaDana($tuId) - 400000) < 0.01, 'sisa dana TU menjadi 400rb');

    echo "\n5. Transaksi berikutnya melebihi sisa yang tersisa ditolak\n";
    [$resId, $resErr] = $resolve->invoke($ctrl, [$id2], (string) $tuId);
    ok($resId === null && str_contains((string) $resErr, 'melebihi sisa dana TU'),
        '600rb > sisa 400rb ditolak');

    echo "\n6. Batal verifikasi melepas tautan TU\n";
    ok($trans->batalVerifikasi($id1) === true, 'batal verifikasi sukses');
    $trx1 = $trans->getById($id1);
    ok(empty($trx1['pengajuan_tu_id']), 'pengajuan_tu_id dikosongkan');
    ok(($trx1['status'] ?? '') === 'diajukan', 'status kembali diajukan');
    ok(abs($tuModel->getSisaDana($tuId) - 1000000) < 0.01, 'sisa dana TU pulih 1jt');

    echo "\n7. Opsi TU cair bersisa tersedia untuk modal verifikasi\n";
    $opsi = $tuModel->getCairDenganSisa();
    $match = array_values(array_filter($opsi, fn($r) => (int) $r['id'] === $tuId));
    ok(count($match) === 1, 'TU cair muncul di opsi');
    ok(abs((float) ($match[0]['sisa_tersedia'] ?? 0) - 1000000) < 0.01, 'sisa_tersedia terisi benar');
    ok(trim((string) ($match[0]['sub_kegiatan_label'] ?? '')) !== '', 'label sub kegiatan terisi');
    ok(trim((string) ($match[0]['kode_rekening_gabungan'] ?? '')) !== '', 'kode rekening terisi');
    $kodeDiharapkan = array_filter(array_column($rekSameSub, 'kode_rekening'));
    foreach ($kodeDiharapkan as $kode) {
        ok(str_contains((string) $match[0]['kode_rekening_gabungan'], $kode),
            "kode rekening {$kode} tampil di opsi");
    }
    ok(!array_filter($opsi, fn($r) => (int) $r['id'] === $tuBelumCairId), 'TU non-cair tidak muncul');

    echo "\n8. Verifikasi tanpa pilihan = GU\n";
    ok($trans->verifikasi($id2, 'diverifikasi', 1, '', '2026-12-05', null) === true,
        'verifikasi GU sukses');
    $trx2 = $trans->getById($id2);
    ok(empty($trx2['pengajuan_tu_id']), 'pengajuan_tu_id tetap kosong');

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
