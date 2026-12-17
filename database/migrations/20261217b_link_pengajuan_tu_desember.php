<?php

declare(strict_types=1);

/**
 * Migration: Tautkan 25 transaksi SP/EP Desember 2026 ke pengajuan_tu
 * yang sudah ada di database server.
 *
 * Di aplikasi, transaksi dianggap TU bila transaksi.pengajuan_tu_id terisi;
 * bila NULL maka otomatis dianggap GU (sumber dana kas bendahara).
 *
 * Aturan pencocokan:
 * - Transaksi dicari berdasarkan nilai + nomor dokumen SP/EP (pada uraian)
 *   atau nomor bukti lama (INV-... untuk 15 transaksi Invoice GO).
 * - Pengajuan TU dicari pada tahun & bulan transaksi (Desember 2026),
 *   status 'cair', dan mencakup rekening transaksi (pengajuan_tu_rekening
 *   atau rekening_id utama pengajuan_tu).
 * - Hanya 22 transaksi klasifikasi TU yang ditautkan. 3 transaksi GU
 *   (item 2, 11, 24) dibiarkan pengajuan_tu_id NULL (default GU).
 * - Transaksi yang sudah punya pengajuan_tu_id tidak ditimpa.
 *
 * Idempoten & aman di database lokal yang tabel pengajuan_tu-nya masih
 * kosong: baris yang tidak menemukan pengajuan akan dilewati dengan warning.
 */

function trx_link_tu_des_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

$trx_link_tu_des_tahun = 2026;
$trx_link_tu_des_bulan = 12;

// [nomor dokumen SP/EP, nilai, nomor bukti lama (INV-...) atau null]
$trx_link_tu_des_items = [
    ['SP-20261122-612088', 14400000, 'INV-20261125-612088'],
    ['SP-20261123-613312', 3240000, 'INV-20261215-613312'],
    ['SP-20261123-613320', 6480000, 'INV-20261215-613320'],
    ['SP-20261123-613326', 3600000, 'INV-20261215-613326'],
    ['SP-20261127-617304', 2880000, 'INV-20261215-617304'],
    ['SP-20261127-617305', 3600000, 'INV-20261215-617305'],
    ['SP-20261209-625414', 4680000, 'INV-20261215-625414'],
    ['SP-20261201-619646', 28640000, 'INV-20261209-619646'],
    ['SP-20261201-619647', 24800000, 'INV-20261209-619647'],
    ['SP-20261204-622184', 45000000, 'INV-20261213-622184'],
    ['SP-20261204-622191', 31000000, 'INV-20261214-622191'],
    ['SP-20261209-625055', 24000000, 'INV-20261214-625055'],
    ['SP-20261209-625142', 39500000, 'INV-20261214-625142'],
    ['EP-01M732N5AKY3Q0V3SSTH8BFKKD', 52725000, null],
    ['EP-01M734QQWV42WKTFB97FSB47TD', 31274250, null],
    ['EP-01M8HCRAR449VCT3FBVBVRJ5A9', 122819835, null],
    ['EP-01M7331H9DJWJZX3K5F8XNE1A7', 6243750, null],
    ['EP-01M733E1RYCPBXBP7A3VZA67ER', 4578750, null],
    ['EP-01M72YKF83R14P799KKXY4JATR', 44955000, null],
    ['EP-01M7Q7R8JTH85DT7MH0Y0EGSXJ', 69300000, null],
    ['EP-01M9J14EEK4JT5MC7YYH65Q5A6', 4000005, null],
    ['EP-01M9J1FTZ6R5ZT24NXFY23GT5X', 7000009, null],
];

$trx_link_tu_des_cariTrx = $pdo->prepare(
    "SELECT id, seksi_id, rekening_id, pengajuan_tu_id
     FROM transaksi
     WHERE nilai = :nilai
       AND (
           uraian LIKE :pola_doc
           OR (:bukti_lama IS NOT NULL AND (nomor_bukti = :bukti_lama2 OR uraian LIKE :pola_lama))
       )
     ORDER BY (uraian LIKE :pola_doc_order) DESC, id ASC
     LIMIT 1"
);

$trx_link_tu_des_cariTu = $pdo->prepare(
    "SELECT pt.id, pt.nomor_pengajuan, pt.seksi_id
     FROM pengajuan_tu pt
     WHERE pt.tahun = :tahun
       AND pt.bulan = :bulan
       AND pt.status = 'cair'
       AND (
           pt.rekening_id = :rek
           OR EXISTS (
               SELECT 1 FROM pengajuan_tu_rekening ptr
               WHERE ptr.pengajuan_tu_id = pt.id AND ptr.rekening_id = :rek2
           )
       )
     ORDER BY
       (pt.seksi_id = :seksi) DESC,
       (pt.rekening_id = :rek3) DESC,
       pt.tanggal_pengajuan ASC,
       pt.id ASC
     LIMIT 1"
);

$trx_link_tu_des_setTu = $pdo->prepare(
    'UPDATE transaksi SET pengajuan_tu_id = :tu WHERE id = :id AND pengajuan_tu_id IS NULL'
);

$trx_link_tu_des_linked  = 0;
$trx_link_tu_des_skipped = 0;

$pdo->beginTransaction();
try {
    foreach ($trx_link_tu_des_items as [$doc, $nilai, $buktiLama]) {
        $trx_link_tu_des_cariTrx->execute([
            ':nilai'         => $nilai,
            ':pola_doc'      => '%' . $doc . '%',
            ':pola_doc_order' => '%' . $doc . '%',
            ':bukti_lama'    => $buktiLama,
            ':bukti_lama2'   => $buktiLama,
            ':pola_lama'     => '%' . ($buktiLama ?? '') . '%',
        ]);
        $trx = $trx_link_tu_des_cariTrx->fetch(PDO::FETCH_ASSOC);
        if (!$trx) {
            trx_link_tu_des_log("Lewati {$doc}: transaksi nilai {$nilai} tidak ditemukan", 'warning');
            $trx_link_tu_des_skipped++;
            continue;
        }

        if (!empty($trx['pengajuan_tu_id'])) {
            trx_link_tu_des_log("Lewati {$doc}: transaksi #{$trx['id']} sudah tertaut ke pengajuan TU #{$trx['pengajuan_tu_id']}", 'info');
            $trx_link_tu_des_skipped++;
            continue;
        }

        $trx_link_tu_des_cariTu->execute([
            ':tahun' => $trx_link_tu_des_tahun,
            ':bulan' => $trx_link_tu_des_bulan,
            ':rek'   => (int) $trx['rekening_id'],
            ':rek2'  => (int) $trx['rekening_id'],
            ':seksi' => (int) $trx['seksi_id'],
            ':rek3'  => (int) $trx['rekening_id'],
        ]);
        $tu = $trx_link_tu_des_cariTu->fetch(PDO::FETCH_ASSOC);
        if (!$tu) {
            trx_link_tu_des_log(
                "Lewati {$doc}: pengajuan TU cair Desember 2026 untuk rekening #{$trx['rekening_id']} (transaksi #{$trx['id']}) tidak ditemukan",
                'warning'
            );
            $trx_link_tu_des_skipped++;
            continue;
        }

        $trx_link_tu_des_setTu->execute([
            ':tu' => (int) $tu['id'],
            ':id' => (int) $trx['id'],
        ]);
        if ($trx_link_tu_des_setTu->rowCount() > 0) {
            $trx_link_tu_des_linked++;
            trx_link_tu_des_log(
                "Transaksi #{$trx['id']} ({$doc}) ditautkan ke pengajuan TU #{$tu['id']} {$tu['nomor_pengajuan']}",
                'info'
            );
        } else {
            $trx_link_tu_des_skipped++;
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

trx_link_tu_des_log(
    "Tautan pengajuan TU Desember 2026 selesai: {$trx_link_tu_des_linked} transaksi ditautkan, {$trx_link_tu_des_skipped} dilewati/di-skip.",
    $trx_link_tu_des_linked > 0 ? 'success' : 'warning'
);

unset(
    $trx_link_tu_des_tahun,
    $trx_link_tu_des_bulan,
    $trx_link_tu_des_items,
    $trx_link_tu_des_cariTrx,
    $trx_link_tu_des_cariTu,
    $trx_link_tu_des_setTu
);
