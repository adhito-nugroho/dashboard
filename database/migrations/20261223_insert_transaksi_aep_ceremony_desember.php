<?php

declare(strict_types=1);

/**
 * Migration: Import 4 transaksi Belanja AEP & Jasa Penyelenggaraan Acara
 * CDK Wilayah Bojonegoro (Desember 2026).
 *
 * - Status  = 'diajukan' agar siap diverifikasi lewat aplikasi.
 * - Sumber dana = 'UP' (metode GU/TU/LS dipilih saat verifikasi).
 * - Rekening 5.1.02.01.01.0039 (Belanja Barang untuk Dijual/Diserahkan
 *   kepada Masyarakat) pada sub kegiatan 3.28.05.1.01.0002 (Penguatan dan
 *   Pendampingan Kelembagaan Kelompok Tani Hutan) untuk 3 baris AEP.
 * - Rekening 5.1.02.02.01.0047 (Belanja Jasa Penyelenggaraan Acara) pada
 *   sub kegiatan 3.28.03.1.04.0004 (Pembangunan Penghijauan Lingkungan)
 *   untuk 1 baris Ceremony.
 * - Nomor bukti memakai format draft aplikasi.
 * - Idempoten: baris dengan kombinasi penerima + nilai + uraian yang sama
 *   akan dilewati.
 */

function aep_des23_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

function aep_des23_bulanRomawi(int $bulan): string
{
    $map = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV',
        5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII',
        9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];
    return $map[$bulan] ?? 'I';
}

function aep_des23_resolve_rekening(PDO $pdo, string $kodeSub, string $kodeRek): ?array
{
    $sql = 'SELECT r.id AS rekening_id, sk.id AS sub_kegiatan_id, sk.seksi_id
            FROM rekening r
            JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
            WHERE r.kode_rekening = :rek AND sk.kode_sub_kegiatan = :sub
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':rek' => $kodeRek, ':sub' => $kodeSub]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

// [tanggal, penerima, nilai, kode sub kegiatan, kode rekening, uraian]
$aep_des23_rows = [
    ['2026-12-21', 'Yanto Tanjung', 16370280, '3.28.05.1.01.0002', '5.1.02.01.01.0039',
        'Belanja AEP untuk Diserahkan kepada Masyarakat CDK Wilayah Bojonegoro (PAPBD 2026). Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: EP-01MA4W8QCKADWJ5ZR4VTXFSXZ2 Tanggal 21 Desember 2026. An. ADI SETIA UTAMA JAYA (Yanto Tanjung)'],
    ['2026-12-23', 'setia budi prasojo', 3400000, '3.28.05.1.01.0002', '5.1.02.01.01.0039',
        'Belanja AEP untuk Diserahkan kepada Masyarakat  (Hand Sprayer) CDK Wilayah Bojonegoro 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: INV-20261223-630132 Tanggal 23 Desember 2026. An. SETIA BUDI PRASOJO (CV. BINTANG PERKASA RAYA)'],
    ['2026-12-18', 'm. hamdani', 85499999, '3.28.05.1.01.0002', '5.1.02.01.01.0039',
        'Belanja AEP untuk Diserahkan kepada Masyarakat CDK Wilayah Bojonegoro (PAPBD 2026). Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: EP-01M9QAXCQXNYYA9SQFJPDN2J6Z Tanggal 18 Desember 2026. An. M HAMDANI (CAHAYA PUSTAKA )'],
    ['2026-12-23', 'lemontea', 104751000, '3.28.03.1.04.0004', '5.1.02.02.01.0047',
        "Belanja Jasa Penyelenggaraan Acara Ceremony di Tuban CDK Wilayah Bojonegoro\nPAPBD 2026 An. LemonTea Wijaya Corps"],
];

$aep_des23_cek = $pdo->prepare(
    'SELECT id FROM transaksi
     WHERE nama_penerima = :penerima
       AND nilai = :nilai
       AND uraian = :uraian
     LIMIT 1'
);

$aep_des23_countBulan = $pdo->prepare(
    'SELECT COUNT(*) FROM transaksi WHERE MONTH(tanggal) = :bulan AND YEAR(tanggal) = :tahun'
);
$aep_des23_maxDraft = $pdo->prepare(
    "SELECT nomor_bukti FROM transaksi
     WHERE MONTH(tanggal) = :bulan AND YEAR(tanggal) = :tahun
       AND nomor_bukti LIKE '123.6.6/GU/DRAFT-%'"
);

$aep_des23_insert = $pdo->prepare(
    'INSERT INTO transaksi
        (tanggal, seksi_id, rekening_id, uraian, nama_penerima, jenis_transaksi, nilai, nomor_bukti, status, sumber_dana)
     VALUES
        (:tanggal, :seksi_id, :rekening_id, :uraian, :nama_penerima, :jenis_transaksi, :nilai, :nomor_bukti, :status, :sumber_dana)'
);

$aep_des23_next = [];
$aep_des23_inserted = 0;
$aep_des23_skipped = 0;

$pdo->beginTransaction();
try {
    foreach ($aep_des23_rows as [$tanggal, $penerima, $nilai, $kodeSub, $kodeRek, $uraian]) {
        $aep_des23_cek->execute([
            ':penerima' => $penerima,
            ':nilai'    => $nilai,
            ':uraian'   => $uraian,
        ]);
        if ($aep_des23_cek->fetch(PDO::FETCH_ASSOC)) {
            aep_des23_log("Lewati ({$penerima}): transaksi sudah ada", 'warning');
            $aep_des23_skipped++;
            continue;
        }

        $target = aep_des23_resolve_rekening($pdo, $kodeSub, $kodeRek);
        if (!$target) {
            aep_des23_log("Lewati ({$penerima}): rekening {$kodeRek} / sub kegiatan {$kodeSub} tidak ditemukan", 'warning');
            $aep_des23_skipped++;
            continue;
        }

        $bulan = (int) substr($tanggal, 5, 2);
        $tahun = (int) substr($tanggal, 0, 4);
        $key = $tahun . '-' . $bulan;

        if (!isset($aep_des23_next[$key])) {
            $aep_des23_countBulan->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            $totalCount = (int) $aep_des23_countBulan->fetchColumn();

            $aep_des23_maxDraft->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            $maxDraft = 0;
            foreach ($aep_des23_maxDraft->fetchAll(PDO::FETCH_COLUMN) as $nb) {
                if (preg_match('#^123\.6\.6/GU/DRAFT-(\d+)#i', (string) $nb, $m)) {
                    $maxDraft = max($maxDraft, (int) $m[1]);
                }
            }
            $aep_des23_next[$key] = max($maxDraft, $totalCount) + 1;
        }

        $nomorBukti = sprintf(
            '123.6.6/GU/DRAFT-%d/%s/%d',
            $aep_des23_next[$key],
            aep_des23_bulanRomawi($bulan),
            $tahun
        );
        $aep_des23_next[$key]++;

        $aep_des23_insert->execute([
            ':tanggal'         => $tanggal,
            ':seksi_id'        => (int) $target['seksi_id'],
            ':rekening_id'     => (int) $target['rekening_id'],
            ':uraian'          => $uraian,
            ':nama_penerima'   => $penerima,
            ':jenis_transaksi' => 'belanja',
            ':nilai'           => $nilai,
            ':nomor_bukti'     => $nomorBukti,
            ':status'          => 'diajukan',
            ':sumber_dana'     => 'UP',
        ]);
        $aep_des23_inserted++;
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

aep_des23_log("Import transaksi AEP & Ceremony Desember 2026 selesai: {$aep_des23_inserted} baris ditambahkan, {$aep_des23_skipped} dilewati.", 'success');

unset(
    $aep_des23_rows,
    $aep_des23_cek,
    $aep_des23_countBulan,
    $aep_des23_maxDraft,
    $aep_des23_insert,
    $aep_des23_next
);
