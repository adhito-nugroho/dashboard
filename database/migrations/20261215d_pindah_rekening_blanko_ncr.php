<?php

declare(strict_types=1);

/**
 * Migration: Pindahkan transaksi "Pengadaan Blanko NCR PAPBD" (Invoice GO,
 * INV-20261207-620621, Rp 1.005.000) dari rekening 5.1.02.01.01.0025
 * (Belanja Alat/Bahan untuk Kegiatan Kantor- Kertas dan Cover) ke
 * 5.1.02.01.01.0024 (Belanja Alat/Bahan untuk Kegiatan Kantor-Alat Tulis Kantor)
 * pada sub kegiatan 3.28.01.1.06.04 (Penyediaan Bahan Logistik Kantor).
 *
 * Rekening diresolusi dari kode (bukan id) supaya aman di database server.
 * Idempoten: bila transaksi sudah di rekening tujuan, 0 baris diubah.
 */

function invoicego_ncr_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

$invoicego_ncr_kodeSub = '3.28.01.1.06.04';
$invoicego_ncr_subFrag = 'Bahan Logistik';

$invoicego_ncr_cari = function (string $kodeRek) use ($pdo, $invoicego_ncr_kodeSub, $invoicego_ncr_subFrag): ?int {
    $sql = 'SELECT r.id
            FROM rekening r
            JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
            WHERE r.kode_rekening = :rek
              AND (sk.kode_sub_kegiatan = :sub OR sk.nama_sub_kegiatan LIKE :frag)
            ORDER BY (sk.kode_sub_kegiatan = :sub2) DESC
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':rek'  => $kodeRek,
        ':sub'  => $invoicego_ncr_kodeSub,
        ':sub2' => $invoicego_ncr_kodeSub,
        ':frag' => '%' . $invoicego_ncr_subFrag . '%',
    ]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
};

$invoicego_ncr_rekBaru = $invoicego_ncr_cari('5.1.02.01.01.0024');
$invoicego_ncr_rekLama = $invoicego_ncr_cari('5.1.02.01.01.0025');

if (!$invoicego_ncr_rekBaru || !$invoicego_ncr_rekLama) {
    invoicego_ncr_log('Lewati: rekening 5.1.02.01.01.0024 / 0025 pada sub kegiatan 3.28.01.1.06.04 tidak ditemukan', 'warning');
} else {
    $stmt = $pdo->prepare(
        "UPDATE transaksi
         SET rekening_id = :baru
         WHERE rekening_id = :lama
           AND nilai = 1005000
           AND (nomor_bukti = 'INV-20261207-620621' OR uraian LIKE '%Pengadaan Blanko NCR PAPBD%')"
    );
    $stmt->execute([
        ':baru' => $invoicego_ncr_rekBaru,
        ':lama' => $invoicego_ncr_rekLama,
    ]);
    invoicego_ncr_log(
        'Rekening transaksi Pengadaan Blanko NCR PAPBD dipindah ke 5.1.02.01.01.0024: ' . $stmt->rowCount() . ' baris.',
        'success'
    );
    unset($stmt);
}

unset($invoicego_ncr_cari, $invoicego_ncr_rekBaru, $invoicego_ncr_rekLama);
