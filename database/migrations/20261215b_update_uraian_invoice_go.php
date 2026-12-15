<?php

declare(strict_types=1);

/**
 * Migration: Perbaiki uraian 15 transaksi pembayaran Invoice GO (Marketplace) TA 2026
 *
 * Format uraian baru (mengikuti contoh uraian BKU):
 *   123.6.6 <paket> Sub Kegiatan <nama sub kegiatan> pada CDK Wilayah Bojonegoro
 *   sesuai Invoice <no invoice> tanggal <tgl invoice> AN <penerima>
 *
 * Patokan pencarian baris: nilai + nama_penerima + awalan uraian lama
 * (uraian lama = "<paket> — <vendor>") + tanggal 2026-12-15.
 * Tidak memakai id/nomor_bukti karena nomor_bukti bisa berubah setelah verifikasi.
 * Idempoten: baris yang uraiannya sudah baru tidak akan cocok lagi dengan awalan lama.
 */

function invoicego_uraian_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

// invoice, vendor, awalan uraian lama (= nama paket), nilai, tanggal invoice,
// nama paket baru (uraian), nama sub kegiatan
$invoicego_uraian_rows = [
    ['INV-20261125-612088', 'DAPUR ARA', 'Mamin Pelatihan Pengolahan Umbi-Umbian', 14400000,
        '25 November 2026', 'Belanja Makanan dan Minuman Pelatihan Pengolahan Umbi-Umbian',
        'Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan'],
    ['INV-20261215-613312', 'UD. AIRLANGGA FOOD', 'Mamin Rapat Pembinaan Rehabilitasi Hutan dan Lahan di Luar Kawasan Hutan', 3240000,
        '15 Desember 2026', 'Belanja Makanan dan Minuman Rapat Pembinaan Rehabilitasi Hutan dan Lahan di Luar Kawasan Hutan',
        'Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara'],
    ['INV-20261215-613320', 'UD. AIRLANGGA FOOD', 'Mamin Rapat Persiapan Pelaksanaan Pembangunan Hutan Rakyat Tahun 2026', 6480000,
        '15 Desember 2026', 'Belanja Makanan dan Minuman Rapat Persiapan Pelaksanaan Pembangunan Hutan Rakyat Tahun 2026',
        'Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara'],
    ['INV-20261215-613326', 'UD. AIRLANGGA FOOD', 'Mamin Rapat Penguatan Kelembagaan Kelompok Tani Hutan', 3600000,
        '15 Desember 2026', 'Belanja Makanan dan Minuman Rapat Penguatan Kelembagaan Kelompok Tani Hutan',
        'Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan'],
    ['INV-20261215-613328', 'UD. AIRLANGGA FOOD', 'Mamin Closing Meeting Monitoring RTT Semester I Tahun 2026 pada Perum Perhutani', 2880000,
        '15 Desember 2026', 'Belanja Makanan dan Minuman Closing Meeting Monitoring RTT Semester I Tahun 2026 pada Perum Perhutani',
        'Penilaian Rencana Kerja Tahunan Pemanfaatan Hutan Produksi'],
    ['INV-20261215-617304', 'UD. AIRLANGGA FOOD', 'Mamin Sub Keg Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan', 2880000,
        '15 Desember 2026', 'Belanja Makanan dan Minuman Rapat Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan',
        'Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan'],
    ['INV-20261215-617305', 'UD. AIRLANGGA FOOD', 'Mamin Sub Keg Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan 2', 3600000,
        '15 Desember 2026', 'Belanja Makanan dan Minuman Rapat Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan',
        'Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan'],
    ['INV-20261215-625414', 'UD. AIRLANGGA FOOD', 'Mamin Rapat Pembentukan Pengurus Asosiasi Petani Hutan Indonesia (APHI)', 4680000,
        '15 Desember 2026', 'Belanja Makanan dan Minuman Rapat Pembentukan Pengurus Asosiasi Petani Hutan Indonesia (APHI)',
        'Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan'],
    ['INV-20261209-619646', 'CV. BINTANG PERKASA RAYA', 'Pengadaan Barang Yang Diserahkan Masyarakat (Baglog Jamur Timur-Cetakan Gula Merah)', 28640000,
        '9 Desember 2026', 'Pengadaan Barang Yang Diserahkan kepada Masyarakat (Baglog Jamur Tiram dan Cetakan Gula Merah)',
        'Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan'],
    ['INV-20261209-619647', 'UD. CV. AGATHIS MAKMUR JAYA MANDIRI', 'Pengadaan Drum Silase PAPBD', 24800000,
        '9 Desember 2026', 'Pengadaan Drum Silase PAPBD',
        'Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan'],
    ['INV-20261207-620621', 'CV. CAHAYA PUSTAKA', 'Pengadaan Blanko NCR PAPBD', 1005000,
        '7 Desember 2026', 'Pengadaan Blanko NCR PAPBD',
        'Penyediaan Bahan Logistik Kantor'],
    ['INV-20261213-622184', 'CV. CAHAYA PUSTAKA', 'Belanja Modal Personal Komputer (Pengadaan Laptop dan AIO PC) PAPBD CDK Bojonegoro', 45000000,
        '13 Desember 2026', 'Belanja Modal Personal Komputer (Pengadaan Laptop dan AIO PC) PAPBD CDK Bojonegoro',
        'Pengadaan Peralatan dan Mesin Lainnya'],
    ['INV-20261214-622191', 'CV. BINTANG PERKASA RAYA', 'Belanja Modal Personal Komputer (Laptop) PAPBD', 31000000,
        '14 Desember 2026', 'Belanja Modal Personal Komputer (Laptop) PAPBD',
        'Pengadaan Peralatan dan Mesin Lainnya'],
    ['INV-20261214-625055', 'CV. BINTANG PERKASA RAYA', 'Belanja Mesin Kopi Espresso PAPBD', 24000000,
        '14 Desember 2026', 'Belanja Mesin Kopi Espresso PAPBD',
        'Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan'],
    ['INV-20261214-625142', 'CV. CAHAYA PUSTAKA', 'Belanja Barang Pengembangan Produk Usaha Kopi', 39500000,
        '14 Desember 2026', 'Belanja Barang Pengembangan Produk Usaha Kopi',
        'Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan'],
];

$invoicego_uraian_cari = $pdo->prepare(
    "SELECT id, uraian FROM transaksi
     WHERE nilai = :nilai
       AND nama_penerima = :vendor
       AND tanggal = '2026-12-15'
       AND uraian LIKE :awalan
     ORDER BY id
     LIMIT 1"
);
$invoicego_uraian_update = $pdo->prepare(
    'UPDATE transaksi SET uraian = :uraian WHERE id = :id'
);

$invoicego_uraian_updated = 0;
$invoicego_uraian_skipped = 0;

$pdo->beginTransaction();
try {
    foreach ($invoicego_uraian_rows as $row) {
        [$invoice, $vendor, $awalanLama, $nilai, $tanggalInvoice, $paketBaru, $namaSub] = $row;

        $invoicego_uraian_cari->execute([
            ':nilai'  => $nilai,
            ':vendor' => $vendor,
            ':awalan' => $awalanLama . '%',
        ]);
        $target = $invoicego_uraian_cari->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            invoicego_uraian_log("Lewati {$invoice}: transaksi tidak ditemukan / uraian sudah diperbarui", 'warning');
            $invoicego_uraian_skipped++;
            continue;
        }

        $uraianBaru = '123.6.6 ' . $paketBaru
            . ' Sub Kegiatan ' . $namaSub
            . ' pada CDK Wilayah Bojonegoro'
            . ' sesuai Invoice ' . $invoice
            . ' tanggal ' . $tanggalInvoice
            . ' AN ' . $vendor;

        $invoicego_uraian_update->execute([
            ':uraian' => $uraianBaru,
            ':id'     => (int) $target['id'],
        ]);
        $invoicego_uraian_updated++;
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

invoicego_uraian_log(
    "Perbaikan uraian Invoice GO selesai: {$invoicego_uraian_updated} baris diubah, {$invoicego_uraian_skipped} dilewati.",
    'success'
);

unset($invoicego_uraian_rows, $invoicego_uraian_cari, $invoicego_uraian_update);
