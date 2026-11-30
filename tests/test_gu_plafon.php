<?php

declare(strict_types=1);

/**
 * Test aturan plafon UP/GU vs nilai GU aktual.
 *
 * Menjaga pemahaman domain yang pernah salah:
 * - Plafon = batas PER PUTARAN, bukan nilai GU. Nilai GU berasal dari SPJ.
 * - Kapasitas bulanan = plafon × maksimal putaran (batas teoretis).
 * - Realisasi GU = SUM nilai GU yang benar-benar diajukan, bukan 2 × plafon.
 * - TU tidak dihitung terhadap plafon GU.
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

echo "=== TEST PLAFON UP/GU vs NILAI GU AKTUAL ===\n";

$db  = Database::getConnection();
$kas = new KasBank($db);

// Bulan uji khusus agar tidak mengganggu data riil maupun test lain.
$tahun = 2031;
$bulan = 3;
$tag   = 'TESTGU-' . date('His');
$created = [];

$createGu = function (string $tanggal, float $nominal) use ($kas, &$created): int {
    $id = $kas->create($tanggal, 'gu', null, 'TEST', $nominal, 1, 'menunggu_cair');
    $created[] = $id;
    return $id;
};

try {
    // Plafon dikonfigurasi per tahun (tidak hardcode di logika).
    cek($kas->setPlafonUp($tahun, 84117000.0), 'plafon tahun uji tersimpan');

    // ── 1. Realisasi dari nilai GU nyata, bukan 2 × plafon ────────────────
    echo "\n1. GU #1 84.078.438 + GU #2 73.145.582\n";
    $createGu("{$tahun}-03-17", 84078438.0);
    $createGu("{$tahun}-03-26", 73145582.0);

    $r = $kas->getRingkasan($bulan, $tahun);
    printf("  realisasi_gu=%.0f kapasitas=%.0f sisa=%.0f pct=%.2f%%\n",
        $r['realisasi_gu'], $r['kapasitas_plafon'], $r['sisa_plafon_up'],
        $r['kapasitas_plafon'] > 0 ? $r['realisasi_gu'] / $r['kapasitas_plafon'] * 100 : 0);

    cek(abs($r['realisasi_gu'] - 157224020.0) < 0.01,
        'realisasi GU = jumlah nilai GU sebenarnya (157.224.020), bukan 168.234.000');
    cek(abs($r['kapasitas_plafon'] - 168234000.0) < 0.01,
        'kapasitas bulanan = plafon × 2 putaran');
    cek(abs($r['sisa_plafon_up'] - 11009980.0) < 0.01,
        'sisa kapasitas = 11.009.980');
    $pct = $r['realisasi_gu'] / $r['kapasitas_plafon'] * 100;
    cek(abs($pct - 93.45) < 0.05, 'persentase terpakai ≈ 93,5%');

    // ── 2. GU di atas plafon ditolak ──────────────────────────────────────
    echo "\n2. GU melebihi plafon satu putaran\n";
    $ditolak = false;
    try {
        $createGu("{$tahun}-04-05", 84117001.0);
    } catch (RuntimeException $e) {
        $ditolak = str_contains($e->getMessage(), 'plafon');
    }
    cek($ditolak, 'nilai GU > plafon ditolak');
    cek(abs($kas->getRingkasan(4, $tahun)['realisasi_gu']) < 0.01,
        'GU yang ditolak tidak menambah realisasi');

    // ── 3. GU ke-3 di bulan yang sama ditolak ─────────────────────────────
    echo "\n3. GU ke-3 dalam satu bulan\n";
    $ditolak3 = false;
    try {
        $createGu("{$tahun}-03-28", 1000000.0);
    } catch (RuntimeException $e) {
        $ditolak3 = str_contains($e->getMessage(), 'maksimal 2 per bulan')
            || str_contains($e->getMessage(), 'maksimal');
    }
    cek($ditolak3, 'pengajuan GU ke-3 pada bulan yang sama ditolak');
    cek(abs($kas->getRingkasan($bulan, $tahun)['realisasi_gu'] - 157224020.0) < 0.01,
        'realisasi GU tidak berubah setelah penolakan GU ke-3');

    // ── 4. TU tidak mengubah realisasi GU / sisa kapasitas ────────────────
    echo "\n4. TU di luar plafon GU\n";
    $sebelum = $kas->getRingkasan($bulan, $tahun);
    $idTu = $kas->create("{$tahun}-03-20", 'tu', null, 'TEST TU', 411204502.0, 1, 'cair', null, 'masuk', 'TU');
    $created[] = $idTu;
    $sesudah = $kas->getRingkasan($bulan, $tahun);

    cek(abs($sesudah['realisasi_gu'] - $sebelum['realisasi_gu']) < 0.01,
        'realisasi GU tidak terpengaruh TU');
    cek(abs($sesudah['sisa_plafon_up'] - $sebelum['sisa_plafon_up']) < 0.01,
        'sisa kapasitas GU tidak terpengaruh TU');
    cek(abs($sesudah['realisasi_tu'] - 0.0) < 0.01,
        'realisasi TU bersumber belanja TU, bukan pencairan TU');

    // ── 5. Perubahan plafon mengubah kapasitas ────────────────────────────
    echo "\n5. Plafon diubah lewat konfigurasi\n";
    cek($kas->setPlafonUp($tahun, 50000000.0), 'plafon diubah menjadi 50.000.000');
    $baru = $kas->getRingkasan($bulan, $tahun);
    cek(abs($baru['kapasitas_plafon'] - 100000000.0) < 0.01,
        'kapasitas bulanan ikut berubah (50 jt × 2 = 100 jt)');
    cek(abs($baru['sisa_plafon_up'] - (100000000.0 - 157224020.0)) < 0.01,
        'sisa kapasitas dihitung ulang (negatif: realisasi melampaui kapasitas baru)');

    echo "\nSEMUA TEST PLAFON UP/GU LOLOS.\n";
} catch (Throwable $e) {
    echo "\n" . $e->getMessage() . "\n";
    exit(1);
} finally {
    foreach ($created as $id) {
        $db->prepare('DELETE FROM kas_bank WHERE id = ?')->execute([$id]);
    }
    $db->prepare('DELETE FROM plafon_up WHERE tahun = ?')->execute([$tahun]);
    echo "Cleanup selesai.\n";
}
