<?php

declare(strict_types=1);

/**
 * Migration: Ubah awalan uraian transaksi mamin Invoice GO menjadi
 * "Belanja Pengadaan Makanan dan Minuman ..." (sebelumnya "Belanja Makanan dan Minuman ...").
 *
 * Berlaku untuk 8 transaksi mamin tanggal 2026-12-15 (Invoice GO Marketplace).
 * Idempoten: setelah diubah, pola lama tidak cocok lagi.
 */

function invoicego_mamin_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

$invoicego_lama = '123.6.6 Belanja Makanan dan Minuman ';
$invoicego_baru = '123.6.6 Belanja Pengadaan Makanan dan Minuman ';

$stmt = $pdo->prepare(
    "UPDATE transaksi
     SET uraian = CONCAT(:baru, SUBSTRING(uraian, CHAR_LENGTH(:lama) + 1))
     WHERE tanggal = '2026-12-15'
       AND uraian LIKE :pola"
);
$stmt->execute([
    ':baru' => $invoicego_baru,
    ':lama' => $invoicego_lama,
    ':pola' => $invoicego_lama . '%',
]);

invoicego_mamin_log(
    'Uraian mamin Invoice GO diperbarui menjadi "Belanja Pengadaan Makanan dan Minuman": ' . $stmt->rowCount() . ' baris.',
    'success'
);

unset($stmt, $invoicego_lama, $invoicego_baru);
