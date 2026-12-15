<?php

declare(strict_types=1);

/**
 * Migration: Import 15 transaksi pembayaran Invoice GO (Marketplace) TA 2026
 *
 * Sumber data: Rekap_Pembayaran_Invoice_GO.xlsx (CDK Wilayah Bojonegoro).
 * Status transaksi = 'diajukan' agar diverifikasi lewat aplikasi.
 * Sumber dana     = 'UP' (dibayar dari dana TU / Tambah Uang).
 *
 * Rekening diresolusi berdasarkan (kode sub kegiatan + kode rekening), bukan id,
 * supaya aman dijalankan pada database server yang id-nya bisa berbeda.
 * Idempoten: baris dengan nomor_bukti yang sudah ada akan dilewati.
 */

function invoicego_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

/**
 * Cari rekening_id + seksi_id dari kode sub kegiatan & kode rekening.
 * Fallback ke pencarian nama sub kegiatan bila kode tidak sama persis
 * (mis. 3.28.01.1.06.04 vs 3.28.01.1.06.0004).
 */
function invoicego_resolve_rekening(PDO $pdo, string $kodeSub, string $kodeRek, string $namaSubFrag): ?array
{
    $sql = 'SELECT r.id AS rekening_id, sk.id AS sub_kegiatan_id, sk.seksi_id
            FROM rekening r
            JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
            WHERE r.kode_rekening = :rek AND sk.kode_sub_kegiatan = :sub
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':rek' => $kodeRek, ':sub' => $kodeSub]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return $row;
    }

    $sql = 'SELECT r.id AS rekening_id, sk.id AS sub_kegiatan_id, sk.seksi_id
            FROM rekening r
            JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
            WHERE r.kode_rekening = :rek AND sk.nama_sub_kegiatan LIKE :nama
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':rek' => $kodeRek, ':nama' => '%' . $namaSubFrag . '%']);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

$invoicego_tanggal    = '2026-12-15';
$invoicego_sumberDana = 'UP';
$invoicego_status     = 'diajukan';

// invoice, vendor, nama paket, nilai, kode sub kegiatan, kode rekening, fragmen nama sub kegiatan
$invoicego_rows = [
    ['INV-20261125-612088', 'DAPUR ARA', 'Mamin Pelatihan Pengolahan Umbi-Umbian', 14400000, '3.28.05.1.01.0002', '5.1.02.01.01.0052', 'Penguatan dan Pendampingan Kelembagaan'],
    ['INV-20261215-613312', 'UD. AIRLANGGA FOOD', 'Mamin Rapat Pembinaan Rehabilitasi Hutan dan Lahan di Luar Kawasan Hutan', 3240000, '3.28.03.1.04.0002', '5.1.02.01.01.0052', 'Pembangunan Hutan Rakyat'],
    ['INV-20261215-613320', 'UD. AIRLANGGA FOOD', 'Mamin Rapat Persiapan Pelaksanaan Pembangunan Hutan Rakyat Tahun 2026', 6480000, '3.28.03.1.04.0002', '5.1.02.01.01.0052', 'Pembangunan Hutan Rakyat'],
    ['INV-20261215-613326', 'UD. AIRLANGGA FOOD', 'Mamin Rapat Penguatan Kelembagaan Kelompok Tani Hutan', 3600000, '3.28.05.1.01.0002', '5.1.02.01.01.0052', 'Penguatan dan Pendampingan Kelembagaan'],
    ['INV-20261215-613328', 'UD. AIRLANGGA FOOD', 'Mamin Closing Meeting Monitoring RTT Semester I Tahun 2026 pada Perum Perhutani', 2880000, '3.28.03.1.03.0010', '5.1.02.01.01.0052', 'Penilaian Rencana Kerja Tahunan'],
    ['INV-20261215-617304', 'UD. AIRLANGGA FOOD', 'Mamin Sub Keg Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan', 2880000, '3.28.05.1.01.0002', '5.1.02.01.01.0052', 'Penguatan dan Pendampingan Kelembagaan'],
    ['INV-20261215-617305', 'UD. AIRLANGGA FOOD', 'Mamin Sub Keg Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan 2', 3600000, '3.28.05.1.01.0002', '5.1.02.01.01.0052', 'Penguatan dan Pendampingan Kelembagaan'],
    ['INV-20261215-625414', 'UD. AIRLANGGA FOOD', 'Mamin Rapat Pembentukan Pengurus Asosiasi Petani Hutan Indonesia (APHI)', 4680000, '3.28.05.1.01.0002', '5.1.02.01.01.0052', 'Penguatan dan Pendampingan Kelembagaan'],
    ['INV-20261209-619646', 'CV. BINTANG PERKASA RAYA', 'Pengadaan Barang Yang Diserahkan Masyarakat (Baglog Jamur Timur-Cetakan Gula Merah)', 28640000, '3.28.05.1.01.0002', '5.1.02.01.01.0039', 'Penguatan dan Pendampingan Kelembagaan'],
    ['INV-20261209-619647', 'UD. CV. AGATHIS MAKMUR JAYA MANDIRI', 'Pengadaan Drum Silase PAPBD', 24800000, '3.28.05.1.01.0002', '5.1.02.01.01.0039', 'Penguatan dan Pendampingan Kelembagaan'],
    ['INV-20261207-620621', 'CV. CAHAYA PUSTAKA', 'Pengadaan Blanko NCR PAPBD', 1005000, '3.28.01.1.06.04', '5.1.02.01.01.0025', 'Bahan Logistik'],
    ['INV-20261213-622184', 'CV. CAHAYA PUSTAKA', 'Belanja Modal Personal Komputer (Pengadaan Laptop dan AIO PC) PAPBD CDK Bojonegoro', 45000000, '3.28.01.1.07.0006', '5.2.02.10.01.0002', 'Pengadaan Peralatan dan Mesin Lainnya'],
    ['INV-20261214-622191', 'CV. BINTANG PERKASA RAYA', 'Belanja Modal Personal Komputer (Laptop) PAPBD', 31000000, '3.28.01.1.07.0006', '5.2.02.10.01.0002', 'Pengadaan Peralatan dan Mesin Lainnya'],
    ['INV-20261214-625055', 'CV. BINTANG PERKASA RAYA', 'Belanja Mesin Kopi Espresso PAPBD', 24000000, '3.28.05.1.01.0002', '5.1.02.01.01.0039', 'Penguatan dan Pendampingan Kelembagaan'],
    ['INV-20261214-625142', 'CV. CAHAYA PUSTAKA', 'Belanja Barang Pengembangan Produk Usaha Kopi', 39500000, '3.28.05.1.01.0002', '5.1.02.01.01.0039', 'Penguatan dan Pendampingan Kelembagaan'],
];

$invoicego_cekNomor = $pdo->prepare('SELECT COUNT(*) FROM transaksi WHERE nomor_bukti = ?');
$invoicego_insert   = $pdo->prepare(
    'INSERT INTO transaksi
        (tanggal, seksi_id, rekening_id, uraian, nama_penerima, jenis_transaksi, nilai, nomor_bukti, status, sumber_dana)
     VALUES
        (:tanggal, :seksi_id, :rekening_id, :uraian, :nama_penerima, :jenis_transaksi, :nilai, :nomor_bukti, :status, :sumber_dana)'
);

$invoicego_inserted = 0;
$invoicego_skipped  = 0;

$pdo->beginTransaction();
try {
    foreach ($invoicego_rows as $row) {
        [$invoice, $vendor, $paket, $nilai, $kodeSub, $kodeRek, $namaFrag] = $row;

        $invoicego_cekNomor->execute([$invoice]);
        if ((int) $invoicego_cekNomor->fetchColumn() > 0) {
            invoicego_log("Lewati {$invoice} (sudah ada)", 'warning');
            $invoicego_skipped++;
            continue;
        }

        $target = invoicego_resolve_rekening($pdo, $kodeSub, $kodeRek, $namaFrag);
        if (!$target) {
            invoicego_log("Lewati {$invoice}: rekening {$kodeRek} / sub kegiatan {$kodeSub} tidak ditemukan", 'warning');
            $invoicego_skipped++;
            continue;
        }

        $invoicego_insert->execute([
            ':tanggal'       => $invoicego_tanggal,
            ':seksi_id'      => (int) $target['seksi_id'],
            ':rekening_id'   => (int) $target['rekening_id'],
            ':uraian'        => $paket . ' — ' . $vendor,
            ':nama_penerima' => $vendor,
            ':jenis_transaksi' => 'belanja',
            ':nilai'         => $nilai,
            ':nomor_bukti'   => $invoice,
            ':status'        => $invoicego_status,
            ':sumber_dana'   => $invoicego_sumberDana,
        ]);
        $invoicego_inserted++;
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

invoicego_log("Import Invoice GO selesai: {$invoicego_inserted} baris ditambahkan, {$invoicego_skipped} dilewati.", 'success');

unset($invoicego_rows, $invoicego_cekNomor, $invoicego_insert);
