<?php

declare(strict_types=1);

/**
 * Migration: tambah jenis mutasi 'pelimpahan' pada tabel kas_bank.
 *
 * Dipakai menu Pelimpahan Dana ke BP (akhir tahun): sisa saldo kas/bank
 * dilimpahkan ke Bendahara Pengeluaran (BP) sebagai mutasi keluar sehingga
 * saldo kas tahun anggaran menjadi Rp0.
 */

if (!isset($pdo) && class_exists('Database')) {
    $pdo = Database::getConnection();
}

$tableExists = $pdo->query("
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kas_bank'
")->fetchColumn();

if ((int) $tableExists > 0) {
    $col = $pdo->query("SHOW COLUMNS FROM `kas_bank` LIKE 'jenis'")->fetch(PDO::FETCH_ASSOC);
    $type = (string) ($col['Type'] ?? '');

    if ($type !== '' && stripos($type, "'pelimpahan'") === false) {
        $pdo->exec("
            ALTER TABLE `kas_bank`
                MODIFY COLUMN `jenis`
                ENUM('saldo_awal','up','gu','tu','setoran','pelimpahan','lainnya')
                NOT NULL DEFAULT 'gu'
        ");
    }
}
