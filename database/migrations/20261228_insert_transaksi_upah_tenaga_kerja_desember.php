<?php

declare(strict_types=1);

/**
 * Migration: Import 4 transaksi Upah Tenaga Kerja RHL tanggal 26 Desember 2026
 * (CDK Wilayah Bojonegoro).
 *
 * - Status  = 'diajukan' agar siap diverifikasi lewat aplikasi.
 * - Sumber dana = 'UP'.
 * - Semua upah dibebankan ke rekening 5.1.02.02.01.0016
 *   (Belanja Jasa Tenaga Penanganan Prasarana dan Sarana Umum) pada sub kegiatan
 *   3.28.03.1.04.0004 (Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara).
 * - Nomor bukti memakai format draft aplikasi:
 *   123.6.6/GU/DRAFT-{urut}/{BULAN_ROMAWI}/{TAHUN}
 * - Rekening diresolusi berdasarkan (kode sub kegiatan + kode rekening).
 * - Idempoten: baris dengan kombinasi tanggal + penerima + nilai + uraian yang sama
 *   akan dilewati.
 */

function upah_des28_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

function upah_des28_bulanRomawi(int $bulan): string
{
    $map = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV',
        5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII',
        9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];
    return $map[$bulan] ?? 'I';
}

function upah_des28_resolve_rekening(PDO $pdo, string $kodeSub): ?array
{
    $sql = 'SELECT r.id AS rekening_id, sk.id AS sub_kegiatan_id, sk.seksi_id
            FROM rekening r
            JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
            WHERE r.kode_rekening = :rek AND sk.kode_sub_kegiatan = :sub
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':rek' => '5.1.02.02.01.0016', ':sub' => $kodeSub]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

// [tanggal, penerima, nilai, kode sub kegiatan, uraian]
$upah_des28_rows = [
    ['2026-12-26', 'H. Liwon Arifin', 27000000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penghijauan Lingkungan di Gapoktan Barokah Desa Kloposepuluh Kec. Sukodono Kab. Sidoarjo pada Tanggal 11-26 Desember 2026. Sub Kegiatan Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara a.n. H. Liwon Arifin'],
    ['2026-12-26', 'Moh. Alimin', 17064000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penanaman Mangrove di Pokmaswas Sinden Ayu Desa Campurejo Kec. Panceng Kab. Gresik pada Tanggal 15-26 Desember 2026. Sub Kegiatan Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara a.n. Moh. Alimin'],
    ['2026-12-26', 'Abd. Fadil', 17064000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penanaman Mangrove di Pokmaswas Tajungwidoro Desa Tajungwidoro Kec. Bungah Kab. Gresik pada Tanggal 15-26 Desember 2026. Sub Kegiatan Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara a.n. Abd. Fadil'],
    ['2026-12-26', 'Khulafaur Rosyidin', 17064000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penanaman Mangrove di Pokmas Insan Kamil Desa Wates Tanjung Kec. Wringinanom Kab. Gresik pada Tanggal 15-26 Desember 2026. Sub Kegiatan Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara a.n. Khulafaur Rosyidin'],
];

$upah_des28_cek = $pdo->prepare(
    'SELECT id FROM transaksi
     WHERE tanggal = :tanggal
       AND nama_penerima = :penerima
       AND nilai = :nilai
       AND uraian = :uraian
     LIMIT 1'
);

$upah_des28_countBulan = $pdo->prepare(
    'SELECT COUNT(*) FROM transaksi WHERE MONTH(tanggal) = :bulan AND YEAR(tanggal) = :tahun'
);
$upah_des28_maxDraft = $pdo->prepare(
    "SELECT nomor_bukti FROM transaksi
     WHERE MONTH(tanggal) = :bulan AND YEAR(tanggal) = :tahun
       AND nomor_bukti LIKE '123.6.6/GU/DRAFT-%'"
);

$upah_des28_insert = $pdo->prepare(
    'INSERT INTO transaksi
        (tanggal, seksi_id, rekening_id, uraian, nama_penerima, jenis_transaksi, nilai, nomor_bukti, status, sumber_dana)
     VALUES
        (:tanggal, :seksi_id, :rekening_id, :uraian, :nama_penerima, :jenis_transaksi, :nilai, :nomor_bukti, :status, :sumber_dana)'
);

$upah_des28_next = [];
$upah_des28_inserted = 0;
$upah_des28_skipped = 0;

$pdo->beginTransaction();
try {
    foreach ($upah_des28_rows as [$tanggal, $penerima, $nilai, $kodeSub, $uraian]) {
        $upah_des28_cek->execute([
            ':tanggal'  => $tanggal,
            ':penerima' => $penerima,
            ':nilai'    => $nilai,
            ':uraian'   => $uraian,
        ]);
        if ($upah_des28_cek->fetch(PDO::FETCH_ASSOC)) {
            upah_des28_log("Lewati ({$tanggal} / {$penerima}): transaksi sudah ada", 'warning');
            $upah_des28_skipped++;
            continue;
        }

        $target = upah_des28_resolve_rekening($pdo, $kodeSub);
        if (!$target) {
            upah_des28_log("Lewati ({$tanggal} / {$penerima}): rekening 5.1.02.02.01.0016 / sub kegiatan {$kodeSub} tidak ditemukan", 'warning');
            $upah_des28_skipped++;
            continue;
        }

        $bulan = (int) substr($tanggal, 5, 2);
        $tahun = (int) substr($tanggal, 0, 4);
        $key = $tahun . '-' . $bulan;

        if (!isset($upah_des28_next[$key])) {
            $upah_des28_countBulan->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            $totalCount = (int) $upah_des28_countBulan->fetchColumn();

            $upah_des28_maxDraft->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            $maxDraft = 0;
            foreach ($upah_des28_maxDraft->fetchAll(PDO::FETCH_COLUMN) as $nb) {
                if (preg_match('#^123\.6\.6/GU/DRAFT-(\d+)#i', (string) $nb, $m)) {
                    $maxDraft = max($maxDraft, (int) $m[1]);
                }
            }
            $upah_des28_next[$key] = max($maxDraft, $totalCount) + 1;
        }

        $nomorBukti = sprintf(
            '123.6.6/GU/DRAFT-%d/%s/%d',
            $upah_des28_next[$key],
            upah_des28_bulanRomawi($bulan),
            $tahun
        );
        $upah_des28_next[$key]++;

        $upah_des28_insert->execute([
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
        $upah_des28_inserted++;
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

upah_des28_log("Import Upah Tenaga Kerja 26 Desember 2026 selesai: {$upah_des28_inserted} baris ditambahkan, {$upah_des28_skipped} dilewati.", 'success');

unset(
    $upah_des28_rows,
    $upah_des28_cek,
    $upah_des28_countBulan,
    $upah_des28_maxDraft,
    $upah_des28_insert,
    $upah_des28_next
);
