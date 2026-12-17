<?php

declare(strict_types=1);

/**
 * Migration:
 * 1) Ganti uraian 15 transaksi yang sudah diinput (Invoice GO, tanggal 2026-12-15)
 *    dengan uraian resmi dari Kwitansi Pengadaan (format Surat Pesanan/EP).
 *    Hanya kolom uraian yang diubah.
 * 2) Tambah 10 transaksi SP/EP Desember 2026 yang belum ada di database
 *    (Pupuk, Ajir, Papan Nama, Bibit Mangrove, Tas Souvenir).
 *
 * Sumber uraian: Kwitansi Pengadaan (P).xlsx sheet INPUT (CDK Wilayah Bojonegoro).
 * Status transaksi = 'diajukan', sumber dana = 'UP' (dibayar dari kas TU/GU).
 *
 * Klasifikasi dana (berdasarkan Pengajuan TU & Rencana GU Desember 2026):
 * - TU : item 1, 3-10, 12-23, 25
 * - GU : item 2 (Penilaian RKT), 11 (ATK Bahan Logistik Kantor), 24 (Tas Souvenir KTH)
 * Catatan: aplikasi hanya menyimpan sumber_dana UP/LS; klasifikasi TU/GU di atas
 * adalah informasi dokumen (tautan pengajuan_tu_id/pengajuan_gu_id dibiarkan NULL
 * karena tabel pengajuan masih kosong).
 *
 * Rekening diresolusi berdasarkan (kode sub kegiatan + kode rekening), bukan id.
 * Idempoten: baris baru dicek berdasarkan nomor_bukti/nilai/uraian.
 */

function trx_sp_des_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

function trx_sp_des_resolve_rekening(PDO $pdo, string $kodeSub, string $kodeRek): ?array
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

// ---------------------------------------------------------------------------
// 1) Update uraian 15 transaksi yang sudah diinput (Invoice GO)
//    [nomor_bukti lama, nilai, uraian baru]
// ---------------------------------------------------------------------------
$trx_sp_des_updates = [
    ['INV-20261125-612088', 14400000,
        '123.6.6 Belanja Makanan dan Minuman dalam rangka Pelatihan Pengolahan Umbi-Umbian CDK Wilayah Bojonegoro Tahun 2026, tanggal 23 s.d 24 November 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261122-612088 Tanggal 23 November 2026. An. Dapur Ara (Nunuk Eka Puspita)'],
    ['INV-20261215-613328', 2880000,
        '123.6.6 Belanja Makanan dan Minuman dalam rangka Closing Meeting Monitoring RTT Semester I Tahun 2026 pada Perum Perhutani lingkup Cabang Dinas Kehutanan Wilayah Bojonegoro, tanggal 24 November 2026. Sub Kegiatan Penilaian Rencana Kerja Tahunan Pemanfaatan Hutan Produksi. Sesuai Surat Pesanan Nomor: SP-20261123-613328 Tanggal 23 November 2026. An. UD. Airlangga Food (Okky Armelia Arta Mustika)'],
    ['INV-20261215-613312', 3240000,
        '123.6.6 Belanja Makanan dan Minuman dalam rangka Rapat Pembinaan Rehabilitasi Hutan dan Lahan di Luar Kawasan Hutan, tanggal 24 November 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: SP-20261123-613312 Tanggal 23 November 2026. An. UD. Airlangga Food (Okky Armelia Arta Mustika)'],
    ['INV-20261215-613320', 6480000,
        '123.6.6 Belanja Makanan dan Minuman dalam rangka Rapat Persiapan Pelaksanaan Pembangunan Hutan Rakyat Tahun 2026, tanggal 26 November 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: SP-20261123-613320 Tanggal 23 November 2026. An. UD. Airlangga Food (Okky Armelia Arta Mustika)'],
    ['INV-20261215-613326', 3600000,
        '123.6.6 Belanja Makanan dan Minuman dalam rangka Rapat Penguatan Kelembagaan Kelompok Tani Hutan, tanggal 27 November 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261123-613326 Tanggal 23 November 2026. An. UD. Airlangga Food (Okky Armelia Arta Mustika)'],
    ['INV-20261215-617304', 2880000,
        '123.6.6 Belanja Makanan dan Minuman dalam rangka Rapat Pembinaan Hilirisasi Produk Kelompok Tani Hutan, tanggal 30 November 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261127-617304 Tanggal 30 November 2026. An. UD. Airlangga Food (Okky Armelia Arta Mustika)'],
    ['INV-20261215-617305', 3600000,
        '123.6.6 Belanja Makanan dan Minuman dalam rangka Rapat Pembinaan Hilirisasi Produk Kelompok Tani Hutan, tanggal 30 November 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261127-617305 Tanggal 30 November 2026. An. UD. Airlangga Food (Okky Armelia Arta Mustika)'],
    ['INV-20261215-625414', 4680000,
        '123.6.6 Belanja Makanan dan Minuman dalam rangka Rapat Pembentukan Pengurus Asosiasi Petani Hutan Indonesia (APHI) CDK Wilayah Bojonegoro, tanggal 10 Desember 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261209-625414 Tanggal 10 Desember 2026. An. UD. Airlangga Food (Okky Armelia Arta Mustika)'],
    ['INV-20261209-619646', 28640000,
        '123.6.6 Belanja Barang untuk Diserahkan kepada Masyarakat (PAPBD). Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261201-619646 Tanggal 01 Desember 2026. An. CV. Bintang Perkasa Raya (Setia Budi Prasojo)'],
    ['INV-20261209-619647', 24800000,
        '123.6.6 Belanja Drum Silase CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261201-619647 Tanggal 01 Desember 2026. An. Agathis Makmur Jaya Mandiri (Muhammad Nur Falahuddin)'],
    ['INV-20261207-620621', 1005000,
        '123.6.6 Belanja Alat/Bahan untuk Kegiatan Kantor-Alat Tulis Kantor (PAPBD). Sub Kegiatan Penyediaan Bahan Logistik Kantor. Sesuai Surat Pesanan Nomor: SP-20261202-620621 Tanggal 02 Desember 2026. An. CV. Cahaya Pustaka (Handani)'],
    ['INV-20261213-622184', 45000000,
        '123.6.6 Belanja Modal Personal Komputer CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Pengadaan Peralatan dan Mesin Lainnya. Sesuai Surat Pesanan Nomor: SP-20261204-622184 Tanggal 07 Desember 2026. An. CV. Cahaya Pustaka (Hamdani)'],
    ['INV-20261214-622191', 31000000,
        '123.6.6 Belanja Modal Personal Komputer (Laptop) CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Pengadaan Peralatan dan Mesin Lainnya. Sesuai Surat Pesanan Nomor: SP-20261204-622191 Tanggal 07 Desember 2026. An. CV. Bintang Perkasa Raya (Setia Budi Prasojo)'],
    ['INV-20261214-625055', 24000000,
        '123.6.6 Belanja Mesin Kopi Espresso CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261209-625055 Tanggal 09 Desember 2026. An. CV. Bintang Perkasa Raya (Setia Budi Prasojo)'],
    ['INV-20261214-625142', 39500000,
        '123.6.6 Belanja Barang Pengembangan Produk Usaha Kopi CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261209-625142 Tanggal 09 Desember 2026. An. CV. Cahaya Pustaka (Handani)'],
];

$trx_sp_des_cariUraian = $pdo->prepare(
    "SELECT id FROM transaksi
     WHERE nilai = :nilai
       AND tanggal = '2026-12-15'
       AND (nomor_bukti = :bukti OR uraian LIKE :pola)
     ORDER BY id
     LIMIT 1"
);
$trx_sp_des_updUraian = $pdo->prepare(
    'UPDATE transaksi SET uraian = :uraian WHERE id = :id'
);

// ---------------------------------------------------------------------------
// 2) Insert 10 transaksi baru (SP/EP Desember 2026)
//    [nomor_bukti (EP), tanggal, vendor, nilai, kode sub kegiatan, kode rekening, uraian]
// ---------------------------------------------------------------------------
$trx_sp_des_inserts = [
    ['EP-01M732N5AKY3Q0V3SSTH8BFKKD', '2026-12-14', 'AGATHIS MAKMUR JAYA MANDIRI', 52725000,
        '3.28.03.1.04.0002', '5.1.02.01.01.0039',
        '123.6.6 Belanja Pupuk Pembuatan Hutan Rakyat CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: EP-01M732N5AKY3Q0V3SSTH8BFKKD Tanggal 20 November 2026. An. Agathis Makmur Jaya Mandiri (Muhammad Nur Falahuddin)'],
    ['EP-01M734QQWV42WKTFB97FSB47TD', '2026-12-14', 'AGATHIS MAKMUR JAYA MANDIRI', 31274250,
        '3.28.03.1.04.0004', '5.1.02.01.01.0039',
        '123.6.6 Belanja Pupuk Penghijauan Lingkungan CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: EP-01M734QQWV42WKTFB97FSB47TD Tanggal 20 November 2026. An. Agathis Makmur Jaya Mandiri (Muhammad Nur Falahuddin)'],
    ['EP-01M8HCRAR449VCT3FBVBVRJ5A9', '2026-12-14', 'AGATHIS MAKMUR JAYA MANDIRI', 122819835,
        '3.28.03.1.04.0004', '5.1.02.01.01.0039',
        '123.6.6 Belanja Ajir Penghijauan Lingkungan CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: EP-01M8HCRAR449VCT3FBVBVRJ5A9 Tanggal 07 Desember 2026. An. Agathis Makmur Jaya Mandiri (Muhammad Nur Falahuddin)'],
    ['EP-01M7331H9DJWJZX3K5F8XNE1A7', '2026-12-14', 'SATIVA SELARAS', 6243750,
        '3.28.03.1.04.0002', '5.1.02.01.01.0039',
        '123.6.6 Belanja Papan Nama Kegiatan Pembuatan Hutan Rakyat CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: EP-01M7331H9DJWJZX3K5F8XNE1A7 Tanggal 16 November 2026. An. Sativa Selaras (Siswanto Biantoro)'],
    ['EP-01M733E1RYCPBXBP7A3VZA67ER', '2026-12-14', 'SATIVA SELARAS', 4578750,
        '3.28.03.1.04.0004', '5.1.02.01.01.0039',
        '123.6.6 Belanja Papan Nama Kegiatan Penghijauan Lingkungan CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: EP-01M733E1RYCPBXBP7A3VZA67ER Tanggal 16 November 2026. An. Sativa Selaras (Siswanto Biantoro)'],
    ['EP-01M72YKF83R14P799KKXY4JATR', '2026-12-14', 'SATIVA SELARAS', 44955000,
        '3.28.03.1.04.0002', '5.1.02.01.01.0039',
        '123.6.6 Belanja Ajir Pembuatan Hutan Rakyat CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: EP-01M72YKF83R14P799KKXY4JATR Tanggal 19 November 2026. An. Sativa Selaras (Siswanto Biantoro)'],
    ['EP-01M7Q7R8JTH85DT7MH0Y0EGSXJ', '2026-12-14', 'CONCORDIA', 69300000,
        '3.28.03.1.04.0009', '5.1.02.01.01.0008',
        '123.6.6 Belanja Bibit Kegiatan RHL Mangrove FOLU Net Sink. Sub Kegiatan Rehabilitasi Mangrove Di Luar Kawasan Hutan. Sesuai Surat Pesanan Nomor: EP-01M7Q7R8JTH85DT7MH0Y0EGSXJ Tanggal 30 November 2026. An. Concordia (Achmad Choderi)'],
    ['EP-01M9J14EEK4JT5MC7YYH65Q5A6', '2026-12-15', 'ANTASENA BUMI PERSADA', 4000005,
        '3.28.03.1.04.0002', '5.1.02.01.01.0035',
        '123.6.6 Belanja Tas Souvenir dan Isi (PAPBD) T.A 2026. Sub Kegiatan Pembangunan Hutan Rakyat di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: EP-01M9J14EEK4JT5MC7YYH65Q5A6 Tanggal 14 Desember 2026. An. Antasena Bumi Persada (Rizal Putra Dharmawan)'],
    ['EP-01M9J1XDS5A7BY3RW9CD2GQZ5W', '2026-12-16', 'ANTASENA BUMI PERSADA', 2000002,
        '3.28.05.1.01.0002', '5.1.02.01.01.0035',
        '123.6.6 Belanja Tas Souvenir dan Isi (PAPBD). Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: EP-01M9J1XDS5A7BY3RW9CD2GQZ5W Tanggal 14 Desember 2026. An. Antasena Bumi Persada (Rizal Putra Dharmawan)'],
    ['EP-01M9J1FTZ6R5ZT24NXFY23GT5X', '2026-12-16', 'ANTASENA BUMI PERSADA', 7000009,
        '3.28.03.1.04.0004', '5.1.02.01.01.0035',
        '123.6.6 Belanja Tas Souvenir dan Isi (PAPBD) 2026. Sub Kegiatan Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara. Sesuai Surat Pesanan Nomor: EP-01M9J1FTZ6R5ZT24NXFY23GT5X Tanggal 14 Desember 2026. An. Antasena Bumi Persada (Rizal Putra Dharmawan)'],
];

$trx_sp_des_cek = $pdo->prepare(
    'SELECT id FROM transaksi
     WHERE nilai = :nilai
       AND (nomor_bukti = :bukti OR uraian LIKE :pola)
     LIMIT 1'
);
$trx_sp_des_insert = $pdo->prepare(
    'INSERT INTO transaksi
        (tanggal, seksi_id, rekening_id, uraian, nama_penerima, jenis_transaksi, nilai, nomor_bukti, status, sumber_dana)
     VALUES
        (:tanggal, :seksi_id, :rekening_id, :uraian, :nama_penerima, :jenis_transaksi, :nilai, :nomor_bukti, :status, :sumber_dana)'
);

$trx_sp_des_updated = 0;
$trx_sp_des_updateSkipped = 0;
$trx_sp_des_inserted = 0;
$trx_sp_des_insertSkipped = 0;

$pdo->beginTransaction();
try {
    foreach ($trx_sp_des_updates as [$buktiLama, $nilai, $uraianBaru]) {
        $trx_sp_des_cariUraian->execute([
            ':nilai' => $nilai,
            ':bukti' => $buktiLama,
            ':pola'  => '%Invoice ' . $buktiLama . '%',
        ]);
        $target = $trx_sp_des_cariUraian->fetch(PDO::FETCH_ASSOC);
        if (!$target) {
            trx_sp_des_log("Lewati update {$buktiLama}: transaksi tidak ditemukan / uraian sudah diperbarui", 'warning');
            $trx_sp_des_updateSkipped++;
            continue;
        }
        $trx_sp_des_updUraian->execute([
            ':uraian' => $uraianBaru,
            ':id'     => (int) $target['id'],
        ]);
        $trx_sp_des_updated++;
    }

    foreach ($trx_sp_des_inserts as [$ep, $tanggal, $vendor, $nilai, $kodeSub, $kodeRek, $uraian]) {
        $trx_sp_des_cek->execute([
            ':nilai' => $nilai,
            ':bukti' => $ep,
            ':pola'  => '%' . $ep . '%',
        ]);
        if ($trx_sp_des_cek->fetch(PDO::FETCH_ASSOC)) {
            trx_sp_des_log("Lewati insert {$ep}: transaksi sudah ada", 'warning');
            $trx_sp_des_insertSkipped++;
            continue;
        }

        $target = trx_sp_des_resolve_rekening($pdo, $kodeSub, $kodeRek);
        if (!$target) {
            trx_sp_des_log("Lewati insert {$ep}: rekening {$kodeRek} / sub kegiatan {$kodeSub} tidak ditemukan", 'warning');
            $trx_sp_des_insertSkipped++;
            continue;
        }

        $trx_sp_des_insert->execute([
            ':tanggal'         => $tanggal,
            ':seksi_id'        => (int) $target['seksi_id'],
            ':rekening_id'     => (int) $target['rekening_id'],
            ':uraian'          => $uraian,
            ':nama_penerima'   => $vendor,
            ':jenis_transaksi' => 'belanja',
            ':nilai'           => $nilai,
            ':nomor_bukti'     => $ep,
            ':status'          => 'diajukan',
            ':sumber_dana'     => 'UP',
        ]);
        $trx_sp_des_inserted++;
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

trx_sp_des_log(
    "Update uraian SP/EP selesai: {$trx_sp_des_updated} baris diubah, {$trx_sp_des_updateSkipped} dilewati. "
    . "Insert transaksi SP/EP selesai: {$trx_sp_des_inserted} baris ditambahkan, {$trx_sp_des_insertSkipped} dilewati.",
    'success'
);

unset(
    $trx_sp_des_updates,
    $trx_sp_des_cariUraian,
    $trx_sp_des_updUraian,
    $trx_sp_des_inserts,
    $trx_sp_des_cek,
    $trx_sp_des_insert
);
