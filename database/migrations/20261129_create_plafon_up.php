<?php

declare(strict_types=1);

/**
 * Migration: plafon Uang Persediaan (UP/GU) per tahun anggaran.
 *
 * Sebelumnya plafon hanya konstanta KasBank::DEFAULT_PLAFOND_UP sehingga
 * perubahan nilai menuntut deploy ulang. Nilai plafon ikut berubah tiap
 * tahun anggaran, jadi disimpan di tabel ini.
 *
 * Bila satu tahun belum punya baris, aplikasi memakai default konstanta
 * (Rp 84.117.000) agar perilaku lama tidak berubah.
 */

if (!isset($pdo) && class_exists('Database')) {
    $pdo = Database::getConnection();
}

$pdo->exec("
    CREATE TABLE IF NOT EXISTS `plafon_up` (
        `tahun`      SMALLINT      NOT NULL COMMENT 'Tahun anggaran',
        `nominal`    DECIMAL(15,2) NOT NULL COMMENT 'Plafon UP/GU untuk tahun ini (Rp)',
        `updated_at` TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

        PRIMARY KEY (`tahun`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
      COMMENT='Plafon UP/GU per tahun anggaran'
");
