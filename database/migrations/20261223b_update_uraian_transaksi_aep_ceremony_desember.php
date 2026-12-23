<?php

declare(strict_types=1);

/**
 * Migration: Perbarui uraian, tanggal, dan nama penerima 4 transaksi
 * AEP & Jasa Penyelenggaraan Acara CDK Wilayah Bojonegoro (Desember 2026)
 * yang sebelumnya diinput lewat migrasi 20261223.
 *
 * Idempoten: baris yang uraiannya sudah sesuai akan dilewati.
 */

function aep_des23b_log(string $msg, string $type = 'info'): void
{
    if (function_exists('migration_log')) {
        migration_log($msg, $type);
        return;
    }
    echo '[' . strtoupper($type) . '] ' . $msg . PHP_EOL;
}

function aep_des23b_resolve_rekening(PDO $pdo, string $kodeSub, string $kodeRek): ?int
{
    $stmt = $pdo->prepare(
        'SELECT r.id FROM rekening r
         JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
         WHERE r.kode_rekening = :rek AND sk.kode_sub_kegiatan = :sub
         LIMIT 1'
    );
    $stmt->execute([':rek' => $kodeRek, ':sub' => $kodeSub]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

// [nilai, kode sub, kode rek, penerima lama, tanggal baru, penerima baru, uraian baru]
$aep_des23b_rows = [
    [104751000, '3.28.03.1.04.0004', '5.1.02.02.01.0047', 'lemontea', '2026-12-16', 'Affan Gofar',
        'Belanja Jasa Penyelenggaraan Acara Ceremony CDK Wilayah Bojonegoro PAPBD 2026 di Bumi Perkemahan Tuban, Desa Ngawun Kecamatan Parengan Kabupaten Tuban, Tanggal 16 Desember 2026. Sub Kegiatan Pembangunan Penghijauan Lingkungan di Luar Kawasan Hutan Negara. Sesuai Surat Perintah Kerja (SPK) Nomor: 000.3.2/ 493 /123.6.6/2026 tanggal 15 Desember 2026. An. CV. Lemontea Wijaya Corps (Affan Gofar)'],
    [16370280, '3.28.05.1.01.0002', '5.1.02.01.01.0039', 'Yanto Tanjung', '2026-12-23', 'Yanto Tanjung',
        'Belanja AEP untuk Diserahkan kepada Masyarakat CDK Wilayah Bojonegoro (PAPBD 2026). Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: EP-01MA4W8QCKADWJ5ZR4VTXFSXZ2 Tanggal 21 Desember 2026. An. Adi Setia Utama Jaya (Yanto Tanjung)'],
    [85499999, '3.28.05.1.01.0002', '5.1.02.01.01.0039', 'm. hamdani', '2026-12-23', 'M Hamdani',
        'Belanja Barang untuk Diserahkan kepada Masyarakat CDK Wilayah Bojonegoro PAPBD 2026. Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: EP-01M9QAXCQXNYYA9SQFJPDN2J6Z Tanggal 18 Desember 2026. An. Cahaya Pustaka (M Hamdani)'],
    [3400000, '3.28.05.1.01.0002', '5.1.02.01.01.0039', 'setia budi prasojo', '2026-12-22', 'Setia Budi Prasojo',
        'Belanja AEP untuk Diserahkan kepada Masyarakat CDK Wilayah Bojonegoro (PAPBD 2026). Sub Kegiatan Penguatan dan Pendampingan Kelembagaan Kelompok Tani Hutan. Sesuai Surat Pesanan Nomor: SP-20261218-630132 Tanggal 18 Desember 2026. An. CV. Bintang Perkasa Raya (Setia Budi Prasojo)'],
];

// Pencocokan case-sensitive (BINARY) agar perbedaan kapitalisasi uraian
// tetap dianggap belum sesuai dan ikut diperbarui.
$cekSudah = $pdo->prepare(
    'SELECT id FROM transaksi
     WHERE BINARY uraian = :uraian
       AND nilai = :nilai
       AND tanggal = :tanggal
       AND BINARY nama_penerima = :penerima
     LIMIT 1'
);
$cariLama = $pdo->prepare(
    'SELECT id FROM transaksi
     WHERE rekening_id = :rekening_id AND nilai = :nilai AND nama_penerima = :penerima
     ORDER BY id DESC LIMIT 1'
);
$update = $pdo->prepare(
    'UPDATE transaksi
     SET uraian = :uraian, tanggal = :tanggal, nama_penerima = :penerima
     WHERE id = :id'
);

$updated = 0;
$skipped = 0;

$pdo->beginTransaction();
try {
    foreach ($aep_des23b_rows as [$nilai, $kodeSub, $kodeRek, $penerimaLama, $tanggalBaru, $penerimaBaru, $uraianBaru]) {
        $cekSudah->execute([
            ':uraian'   => $uraianBaru,
            ':nilai'    => $nilai,
            ':tanggal'  => $tanggalBaru,
            ':penerima' => $penerimaBaru,
        ]);
        if ($cekSudah->fetchColumn() !== false) {
            aep_des23b_log("Lewati ({$penerimaBaru}): uraian sudah sesuai", 'warning');
            $skipped++;
            continue;
        }

        $rekeningId = aep_des23b_resolve_rekening($pdo, $kodeSub, $kodeRek);
        if (!$rekeningId) {
            aep_des23b_log("Lewati ({$penerimaBaru}): rekening {$kodeRek} / sub {$kodeSub} tidak ditemukan", 'warning');
            $skipped++;
            continue;
        }

        $cariLama->execute([
            ':rekening_id' => $rekeningId,
            ':nilai'       => $nilai,
            ':penerima'    => $penerimaLama,
        ]);
        $id = $cariLama->fetchColumn();
        if ($id === false) {
            aep_des23b_log("Lewati ({$penerimaBaru}): transaksi lama (penerima {$penerimaLama}) tidak ditemukan", 'warning');
            $skipped++;
            continue;
        }

        $update->execute([
            ':uraian'    => $uraianBaru,
            ':tanggal'   => $tanggalBaru,
            ':penerima'  => $penerimaBaru,
            ':id'        => (int) $id,
        ]);
        aep_des23b_log("Diperbarui id {$id}: {$penerimaBaru} ({$tanggalBaru})", 'success');
        $updated++;
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

aep_des23b_log("Update uraian transaksi AEP & Ceremony selesai: {$updated} diperbarui, {$skipped} dilewati.", 'success');

unset($aep_des23b_rows, $cekSudah, $cariLama, $update);
