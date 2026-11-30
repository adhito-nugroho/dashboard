<?php

declare(strict_types=1);

/**
 * Test plafon UP/GU vs nilai GU aktual vs potensi GU berikutnya.
 *
 * Domain yang dijaga:
 * - Plafon = batas PER PUTARAN, bukan nilai GU. Nilai GU berasal dari SPJ.
 * - Kapasitas bulanan = plafon × maksimal putaran (batas teoretis).
 * - Realisasi GU = SUM nilai GU yang benar-benar diajukan.
 * - Potensi GU = min(belanja terverifikasi belum diganti, plafon).
 * - TU tidak dihitung terhadap plafon, realisasi, potensi, maupun sisa.
 */

require_once __DIR__ . '/../config/load_env.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/Models/KasBank.php';

use App\Models\KasBank;

function cek(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException('GAGAL: ' . $msg);
    }
    echo "  [OK] {$msg}\n";
}

echo "=== TEST PLAFON UP/GU, REALISASI, DAN POTENSI GU ===\n";

$db  = Database::getConnection();
$kas = new KasBank($db);

// Tahun uji khusus agar tidak mengganggu data riil maupun test lain.
$tahun = 2031;
$tag   = 'TESTGU-' . date('His');
$createdKas = [];

$seksiId = (int) $db->query("SELECT id FROM seksi ORDER BY id LIMIT 1")->fetchColumn();
$rekeningId = (int) $db->query("
    SELECT r.id FROM rekening r
    INNER JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
    WHERE sk.seksi_id = {$seksiId}
    ORDER BY r.id LIMIT 1
")->fetchColumn();

$buatGu = function (string $tanggal, float $nominal, ?string $tanggalCair = null) use ($kas, &$createdKas): int {
    $status = $tanggalCair !== null ? 'cair' : 'menunggu_cair';
    $id = $kas->create($tanggal, 'gu', null, 'TEST GU', $nominal, 1, $status, $tanggalCair);
    $createdKas[] = $id;
    return $id;
};

$insertTrx = $db->prepare("
    INSERT INTO transaksi
        (tanggal, tanggal_lunas_dibayar, seksi_id, rekening_id, uraian, nilai,
         status, sumber_dana, pengajuan_gu_id, diverifikasi_at)
    VALUES (:tanggal, :lunas, :seksi, :rekening, :uraian, :nilai,
            'diverifikasi', 'UP', :gu, :verif)
");
$belanja = function (string $tanggal, float $nilai, ?int $pengajuanGuId = null) use ($insertTrx, $seksiId, $rekeningId, $tag): void {
    $insertTrx->execute([
        ':tanggal'  => $tanggal,
        ':lunas'    => $tanggal,
        ':seksi'    => $seksiId,
        ':rekening' => $rekeningId,
        ':uraian'   => $tag . ' belanja',
        ':nilai'    => $nilai,
        ':gu'       => $pengajuanGuId,
        ':verif'    => $tanggal . ' 09:00:00',
    ]);
};

try {
    cek($kas->setPlafonUp($tahun, 84117000.0), 'plafon tahun uji tersimpan (konfigurasi, bukan hardcode)');

    // ── 1. Satu GU cair + belanja belum diganti ──────────────────────────
    echo "\n1. GU cair 84.078.438 + belanja belum diganti 84.050.582\n";
    $buatGu("{$tahun}-06-17", 84078438.0, "{$tahun}-06-26");
    $belanja("{$tahun}-06-20", 84050582.0);

    $r = $kas->getRingkasan(6, $tahun);
    printf("  realisasi=%.0f (%.2f%%) sisa=%.0f | potensi=%.0f proyeksi=%.0f (%.2f%%) sisa=%.0f\n",
        $r['realisasi_gu'], $r['realisasi_gu'] / $r['kapasitas_plafon'] * 100, $r['sisa_plafon_up'],
        $r['potensi_gu'], $r['proyeksi_terpakai'], $r['proyeksi_terpakai'] / $r['kapasitas_plafon'] * 100,
        $r['proyeksi_sisa']);

    cek(abs($r['realisasi_gu'] - 84078438.0) < 0.01, 'realisasi GU = 84.078.438');
    cek(abs($r['kapasitas_plafon'] - 168234000.0) < 0.01, 'kapasitas bulanan = 168.234.000');
    cek(abs($r['realisasi_gu'] / $r['kapasitas_plafon'] * 100 - 49.977) < 0.01, 'persen terpakai ≈ 50,0%');
    cek(abs($r['sisa_plafon_up'] - 84155562.0) < 0.01, 'sisa saat ini = 84.155.562');
    cek(abs($r['potensi_gu'] - 84050582.0) < 0.01, 'potensi GU = 84.050.582 (bukan plafon)');
    cek(abs($r['proyeksi_terpakai'] - 168129020.0) < 0.01, 'proyeksi = 168.129.020');
    cek(abs($r['proyeksi_terpakai'] / $r['kapasitas_plafon'] * 100 - 99.9376) < 0.01, 'proyeksi ≈ 99,94%');
    cek(abs($r['proyeksi_sisa'] - 104980.0) < 0.01, 'sisa proyeksi = 104.980');

    // ── 6. Belanja yang sudah masuk GU tidak ikut dihitung ────────────────
    echo "\n6. Belanja yang sudah masuk GU #1 tidak terhitung\n";
    $belanja("{$tahun}-06-10", 5000000.0, 999999);
    $r6 = $kas->getRingkasan(6, $tahun);
    cek(abs($r6['belanja_belum_diganti'] - 84050582.0) < 0.01,
        'belanja milik GU #1 tidak menambah belanja belum diganti');

    // ── 2. Belanja belum diganti melebihi plafon ──────────────────────────
    echo "\n2. Belanja belum diganti 90.000.000 (di atas plafon)\n";
    $belanja("{$tahun}-07-10", 90000000.0);
    $r2 = $kas->getRingkasan(7, $tahun);
    cek(abs($r2['potensi_gu'] - 84117000.0) < 0.01, 'potensi GU dipotong di plafon (84.117.000)');
    cek(abs($r2['belanja_lebih_plafon'] - 5883000.0) < 0.01,
        'selisih di atas plafon = 5.883.000 (untuk peringatan)');

    // ── 3. Sudah 2 GU: potensi tidak tampil, GU ke-3 ditolak ──────────────
    echo "\n3. Putaran GU bulan ini penuh\n";
    $buatGu("{$tahun}-08-05", 30000000.0, "{$tahun}-08-07");
    $buatGu("{$tahun}-08-20", 40000000.0, "{$tahun}-08-25");
    $belanja("{$tahun}-08-26", 10000000.0);
    $r3 = $kas->getRingkasan(8, $tahun);
    cek($r3['jumlah_gu_bulan'] === 2, 'terdeteksi 2 GU pada bulan itu');
    cek($r3['sisa_putaran_gu'] === 0, 'sisa putaran = 0');
    cek(abs($r3['potensi_gu']) < 0.01, 'segmen potensi GU tidak ditampilkan (0)');

    $ditolak3 = false;
    try {
        $buatGu("{$tahun}-08-28", 1000000.0);
    } catch (RuntimeException $e) {
        $ditolak3 = str_contains($e->getMessage(), 'maksimal');
    }
    cek($ditolak3, 'pengajuan GU ke-3 pada bulan yang sama ditolak');

    // ── 4. TU tidak mengubah realisasi/potensi/sisa ───────────────────────
    echo "\n4. TU di luar plafon GU\n";
    $sebelum = $kas->getRingkasan(6, $tahun);
    $idTu = $kas->create("{$tahun}-06-15", 'tu', null, 'TEST TU', 411204502.0, 1, 'cair', "{$tahun}-06-15", 'masuk', 'TU');
    $createdKas[] = $idTu;
    $sesudah = $kas->getRingkasan(6, $tahun);

    cek(abs($sesudah['realisasi_gu'] - $sebelum['realisasi_gu']) < 0.01, 'realisasi GU tidak terpengaruh TU');
    cek(abs($sesudah['potensi_gu'] - $sebelum['potensi_gu']) < 0.01, 'potensi GU tidak terpengaruh TU');
    cek(abs($sesudah['sisa_plafon_up'] - $sebelum['sisa_plafon_up']) < 0.01, 'sisa kapasitas tidak terpengaruh TU');

    // ── 5. Perubahan plafon mengubah kapasitas & potensi ──────────────────
    echo "\n5. Plafon diubah lewat konfigurasi\n";
    $buatGu("{$tahun}-01-10", 30000000.0, "{$tahun}-01-12");
    $belanja("{$tahun}-01-15", 20000000.0);
    $awal = $kas->getRingkasan(1, $tahun);
    cek(abs($awal['kapasitas_plafon'] - 168234000.0) < 0.01, 'kapasitas awal = 168.234.000');
    cek(abs($awal['potensi_gu'] - 20000000.0) < 0.01, 'potensi awal = 20.000.000');
    $pctAwal = $awal['realisasi_gu'] / $awal['kapasitas_plafon'] * 100;

    cek($kas->setPlafonUp($tahun, 10000000.0), 'plafon diubah menjadi 10.000.000');
    $baru = $kas->getRingkasan(1, $tahun);
    cek(abs($baru['kapasitas_plafon'] - 20000000.0) < 0.01, 'kapasitas ikut berubah (10 jt × 2)');
    cek(abs($baru['potensi_gu'] - 10000000.0) < 0.01, 'potensi ikut dipotong plafon baru');
    $pctBaru = $baru['realisasi_gu'] / $baru['kapasitas_plafon'] * 100;
    cek($pctBaru > $pctAwal, 'persentase terpakai ikut berubah');

    echo "\nSEMUA TEST PLAFON, REALISASI, DAN POTENSI GU LOLOS.\n";
} catch (Throwable $e) {
    // Jangan exit() di sini: exit melewati finally sehingga data uji tertinggal.
    $gagal = $e->getMessage();
} finally {
    foreach ($createdKas as $id) {
        try { $db->prepare('DELETE FROM kas_bank WHERE id = ?')->execute([$id]); } catch (Throwable $e) {}
    }
    $db->prepare('DELETE FROM transaksi WHERE uraian LIKE :tag')->execute([':tag' => $tag . '%']);
    $db->prepare('DELETE FROM plafon_up WHERE tahun = ?')->execute([$tahun]);
    echo "Cleanup selesai.\n";
}

if (isset($gagal)) {
    echo "\n" . $gagal . "\n";
    exit(1);
}
