<?php

declare(strict_types=1);

/**
 * Migration: Import 33 transaksi Upah Tenaga Kerja RHL/HR/Pengling Desember 2026
 * (CDK Wilayah Bojonegoro).
 *
 * - Status  = 'diajukan' agar siap diverifikasi lewat aplikasi.
 * - Sumber dana = 'UP'.
 * - Semua upah dibebankan ke rekening 5.1.02.02.01.0016
 *   (Belanja Jasa Tenaga Penanganan Prasarana dan Sarana Umum) pada sub kegiatan
 *   masing-masing (0002 HR, 0004 Pengling, 0009 Mangrove, 002 Penguatan KTH).
 * - Nomor bukti memakai format draft aplikasi:
 *   123.6.6/GU/DRAFT-{urut}/{BULAN_ROMAWI}/{TAHUN}
 * - Rekening diresolusi berdasarkan (kode sub kegiatan + kode rekening), bukan id.
 * - Idempoten: baris dengan kombinasi tanggal + penerima + nilai + uraian yang sama
 *   akan dilewati.
 */

function upah_des_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

function upah_des_bulanRomawi(int $bulan): string
{
    $map = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV',
        5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII',
        9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];
    return $map[$bulan] ?? 'I';
}

function upah_des_resolve_rekening(PDO $pdo, string $kodeSub): ?array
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
$upah_des_rows = [
    ['2026-11-28', 'Kusnandar', 1080000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan Pembangunan Hutan Rakyat, Jenis Pekerjaan Pembersihan Lahan di KTH Ngimbang Makmur Desa Ngimbang Kec. Palang Kab. Tuban pada Tanggal 28 November 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Kusnandar'],
    ['2026-12-01', 'Kusnandar', 3240000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Pemasangan Ajir, Pembuatan Lubang Tanam, dan Pemasangan Papan Nama di KTH Ngimbang Makmur Desa Ngimbang Kec. Palang Kab. Tuban pada Tanggal 29/11/2026 - 1/12/2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Kusnandar'],
    ['2026-12-03', 'Kusnandar', 2160000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Distribusi Bibit dan Pemupukan di KTH Ngimbang Makmur Desa Ngimbang Kec. Palang Kab. Tuban pada Tanggal 2-3 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Kusnandar'],
    ['2026-12-07', 'Kusnandar', 4320000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan Pembangunan Hutan Rakyat, Jenis Pekerjaan Penanaman Bibit di KTH Ngimbang Makmur Desa Ngimbang Kec. Palang Kab. Tuban pada Tanggal 4-7 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Kusnandar'],
    ['2026-11-28', 'Yaimin', 1080000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Pembangunan Hutan Rakyat, Jenis Pekerjaan Pembersihan Lahan di KTH Kedungpapak Desa Sidodadi Kec. Sukosewu Kab. Bojonegoro pada Tanggal 28 November 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Yaimin'],
    ['2026-12-01', 'Yaimin', 3240000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Pemasangan Ajir, Pembuatan Lubang Tanam, dan Pemasangan Papan Nama di KTH Kedungpapak Desa Sidodadi Kec. Sukosewu Kab. Bojonegoro pada Tanggal 29/11/2026 - 1/12/2026. Sub Kegiatan Pembangunan HR di Luar Kawasan Hutan Negara a.n. Yaimin'],
    ['2026-12-03', 'Yaimin', 2160000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Distribusi Bibit dan Pemupukan di KTH Kedungpapak Desa Sidodadi Kec. Sukosewu Kab. Bojonegoro pada Tanggal 2-3 Desember 2026. Sub Kegiatan Pembangunan HR di Luar Kawasan Hutan Negara a.n. Yaimin'],
    ['2026-12-07', 'Yaimin', 4320000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Penanaman Bibit di KTH Kedungpapak Desa Sidodadi Kec. Sukosewu Kab. Bojonegoro pada Tanggal 4-7 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Yaimin'],
    ['2026-12-01', 'Gumono', 540000, '3.28.05.1.01.0002',
        'Upah Tenaga Kerja Pembersihan Lahan di KTH Wono Joyo Desa Miyono Kec. Sekar Kab. Bojonegoro pada Tanggal 1 Desember 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan a.n. Gumono'],
    ['2026-12-03', 'Gumono', 1836000, '3.28.05.1.01.0002',
        'Upah Tenaga Kerja Pembuatan Lubang Tanam di KTH Wono Joyo Desa Miyono Kec. Sekar Kab. Bojonegoro pada Tanggal 2 - 3 Desember 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan a.n. Gumono'],
    ['2026-12-04', 'Gumono', 1080000, '3.28.05.1.01.0002',
        'Upah Tenaga Kerja Distribusi Bibit dan Pemupukan di KTH Wono Joyo Desa Miyono Kec. Sekar Kab. Bojonegoro pada Tanggal 4 Desember 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan a.n. Gumono'],
    ['2026-12-06', 'Gumono', 2160000, '3.28.05.1.01.0002',
        'Upah Tenaga Kerja Penanaman Bibit di KTH Wono Joyo Desa Miyono Kec. Sekar Kab. Bojonegoro pada Tanggal 5-6 Desember 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan a.n. Gumono'],
    ['2026-12-13', 'Didik Riyanto', 540000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Pembersihan Lahan di KTH Lestari Desa Pajeng Kec. Gondang Kab. Bojonegoro pada Tanggal 13 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Didik Riyanto'],
    ['2026-12-14', 'Didik Riyanto', 1080000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Pembuatan Lubang Tanam di KTH Lestari Desa Pajeng Kec. Gondang Kab. Bojonegoro pada Tanggal 14 Desember 2026. Sub Kegiatan Pembangunan HR di Luar Kawasan Hutan Negara a.n. Didik Riyanto'],
    ['2026-12-16', 'Didik Riyanto', 1620000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Pemasangan Ajir, Pemasangan Papan Nama, Distribusi Bibit dan Pemupukan di KTH Lestari Desa Pajeng Kec. Gondang Kab. Bojonegoro pada Tanggal 15-16 Desember 2026. Sub Kegiatan Pembangunan HR di Luar Kawasan Hutan Negara a.n. Didik Riyanto'],
    ['2026-12-19', 'Didik Riyanto', 3240000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Penanaman Bibit di KTH Lestari Desa Pajeng Kec. Gondang Kab. Bojonegoro pada Tanggal 16-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Didik Riyanto'],
    ['2026-12-20', 'Shodiq Machfudz, S.E.', 10800000, '3.28.03.1.04.0009',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penanaman Mangrove di KTHM Mandiri Lestari Kel. Tambak Sarioso Kec. Asemrowo Kota Surabaya pada Tanggal 11-20 Desember 2026. Sub Kegiatan Rehabilitasi Mangrove di Luar Kawasan Hutan a.n. Shodiq Machfudz, S.E.'],
    ['2026-12-20', 'M. Masyhadi Purwanto', 10800000, '3.28.03.1.04.0009',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penanaman Mangrove di KTH Randuboto Lestari Desa Randuboto Kec. Sidayu Kab. Gresik pada Tanggal 11-20 Desember 2026. Sub Kegiatan Rehabilitasi Mangrove di Luar Kawasan Hutan a.n. M. Masyhadi Purwanto'],
    ['2026-12-19', 'Galih Merdika Putra E.', 6480000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan RHL berupa Pembangunan Hutan Rakyat di KTH Rimba Barokah Desa Tlemang Kec. Ngimbang Kab. Lamongan pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Galih Merdika Putra E.'],
    ['2026-12-19', 'Sunjani', 6480000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan RHL berupa Pembangunan Hutan Rakyat di KTH Wono Jati Desa Katur Kec. Gayam Kab. Bojonegoro pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Sunjani'],
    ['2026-12-19', 'Muhammad Musyadad', 6480000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan RHL berupa Pembangunan Hutan Rakyat di KTH Harapan Desa Gayam Kec. Gayam Kab. Bojonegoro pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Muhammad Musyadad'],
    ['2026-12-19', 'Adi Riyanto, S.P.', 6480000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan RHL berupa Pembangunan Hutan Rakyat di KTH Wana Wiji Lestari Desa Geneng Kec. Margomulyo Kab. Bojonegoro pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Adi Riyanto, S.P.'],
    ['2026-12-19', 'Subowo', 6480000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan RHL berupa Pembangunan Hutan Rakyat di KTH Ngudi Makmur Desa Kedewan Kec. Kedewan Kab. Bojonegoro pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Subowo'],
    ['2026-12-19', 'Sampurno', 6480000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan RHL berupa Pembangunan Hutan Rakyat di KTH Tani Mulyo II Desa Tinawun Kec. Malo Kab. Bojonegoro pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Sampurno'],
    ['2026-12-19', 'Juritno', 6480000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan RHL berupa Pembangunan Hutan Rakyat di KTH Sabar Subur 2 Desa Tinumpuk Kec. Purwosari Kab. Bojonegoro pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Juritno'],
    ['2026-12-19', 'Lazim', 6480000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan RHL berupa Pembangunan Hutan Rakyat di KTH Jati Mulya Desa Talangkembar Kec. Montong Kab. Tuban pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Lazim'],
    ['2026-12-19', 'Sudi', 6480000, '3.28.03.1.04.0002',
        'Upah Tenaga Kerja Kegiatan RHL berupa Pembangunan Hutan Rakyat di KTH Tekad Makmur Desa Banyuurip Kec. Senori Kab. Tuban pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara a.n. Sudi'],
    ['2026-12-19', 'Suyadi', 6480000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penghijauan Lingkungan di KT Perkotaan Soponyono Kel. Warugunung Kec. Karangpilang Kota Surabaya pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Pengling di Luar KH Negara a.n. Suyadi'],
    ['2026-12-19', 'Asmaul Khusnah', 6480000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penghijauan Lingkungan di KT Perkotaan Lestari Kel. Kebonsari Kec. Jambangan Kota Surabaya pada Tanggal 13-19 Desember 2026. Sub Kegiatan Pembangunan Pengling di Luar KH Negara a.n. Asmaul Khusnah'],
    ['2026-12-20', 'Wardi', 8640000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penghijauan Lingkungan di KTH Sumber Makmur Satu Desa Katerban Kec. Senori Kab. Tuban pada Tanggal 13-20 Desember 2026. Sub Kegiatan Pembangunan Pengling di Luar Kawasan Hutan Negara a.n. Wardi'],
    ['2026-12-20', 'Sanyoto', 8640000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penghijauan Lingkungan di KTH Sumber Makmur Dua Desa Katerban Kec. Senori Kab. Tuban pada Tanggal 13-20 Desember 2026. Sub Kegiatan Pembangunan Pengling di Luar Kawasan Hutan Negara a.n. Sanyoto'],
    ['2026-12-20', 'Susanto', 8640000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penghijauan Lingkungan di KTH Wono Subur Desa Ngawun Kec. Parengan Kab. Tuban pada Tanggal 13-20 Desember 2026. Sub Kegiatan Pembangunan Pengling di Luar Kawasan Hutan Negara a.n. Susanto'],
    ['2026-12-20', 'Arianto', 8640000, '3.28.03.1.04.0004',
        'Upah Tenaga Kerja Kegiatan RHL berupa Penghijauan Lingkungan di KTH Giwang Makmur I Desa Rayung Kec. Senori Kab. Tuban pada Tanggal 13-20 Desember 2026. Sub Kegiatan Pembangunan Pengling di Luar Kawasan Hutan Negara a.n. Arianto'],
];

$upah_des_cek = $pdo->prepare(
    'SELECT id FROM transaksi
     WHERE tanggal = :tanggal
       AND nama_penerima = :penerima
       AND nilai = :nilai
       AND uraian = :uraian
     LIMIT 1'
);

$upah_des_countBulan = $pdo->prepare(
    'SELECT COUNT(*) FROM transaksi WHERE MONTH(tanggal) = :bulan AND YEAR(tanggal) = :tahun'
);
$upah_des_maxDraft = $pdo->prepare(
    "SELECT nomor_bukti FROM transaksi
     WHERE MONTH(tanggal) = :bulan AND YEAR(tanggal) = :tahun
       AND nomor_bukti LIKE '123.6.6/GU/DRAFT-%'"
);

$upah_des_insert = $pdo->prepare(
    'INSERT INTO transaksi
        (tanggal, seksi_id, rekening_id, uraian, nama_penerima, jenis_transaksi, nilai, nomor_bukti, status, sumber_dana)
     VALUES
        (:tanggal, :seksi_id, :rekening_id, :uraian, :nama_penerima, :jenis_transaksi, :nilai, :nomor_bukti, :status, :sumber_dana)'
);

$upah_des_next = [];
$upah_des_inserted = 0;
$upah_des_skipped = 0;

$pdo->beginTransaction();
try {
    foreach ($upah_des_rows as [$tanggal, $penerima, $nilai, $kodeSub, $uraian]) {
        $upah_des_cek->execute([
            ':tanggal'  => $tanggal,
            ':penerima' => $penerima,
            ':nilai'    => $nilai,
            ':uraian'   => $uraian,
        ]);
        if ($upah_des_cek->fetch(PDO::FETCH_ASSOC)) {
            upah_des_log("Lewati ({$tanggal} / {$penerima}): transaksi sudah ada", 'warning');
            $upah_des_skipped++;
            continue;
        }

        $target = upah_des_resolve_rekening($pdo, $kodeSub);
        if (!$target) {
            upah_des_log("Lewati ({$tanggal} / {$penerima}): rekening 5.1.02.02.01.0016 / sub kegiatan {$kodeSub} tidak ditemukan", 'warning');
            $upah_des_skipped++;
            continue;
        }

        $bulan = (int) substr($tanggal, 5, 2);
        $tahun = (int) substr($tanggal, 0, 4);
        $key = $tahun . '-' . $bulan;

        if (!isset($upah_des_next[$key])) {
            $upah_des_countBulan->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            $totalCount = (int) $upah_des_countBulan->fetchColumn();

            $upah_des_maxDraft->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            $maxDraft = 0;
            foreach ($upah_des_maxDraft->fetchAll(PDO::FETCH_COLUMN) as $nb) {
                if (preg_match('#^123\.6\.6/GU/DRAFT-(\d+)#i', (string) $nb, $m)) {
                    $maxDraft = max($maxDraft, (int) $m[1]);
                }
            }
            $upah_des_next[$key] = max($maxDraft, $totalCount) + 1;
        }

        $nomorBukti = sprintf(
            '123.6.6/GU/DRAFT-%d/%s/%d',
            $upah_des_next[$key],
            upah_des_bulanRomawi($bulan),
            $tahun
        );
        $upah_des_next[$key]++;

        $upah_des_insert->execute([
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
        $upah_des_inserted++;
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

upah_des_log("Import Upah Tenaga Kerja Desember 2026 selesai: {$upah_des_inserted} baris ditambahkan, {$upah_des_skipped} dilewati.", 'success');

unset(
    $upah_des_rows,
    $upah_des_cek,
    $upah_des_countBulan,
    $upah_des_maxDraft,
    $upah_des_insert,
    $upah_des_next
);
