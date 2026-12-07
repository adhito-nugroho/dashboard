<?php
declare(strict_types=1);

/**
 * "Tempat & Tanggal" kuitansi diambil dari kolom yang sama dengan input
 * transaksi: rincian_biaya_perjalanan_dinas.tempat_tanggal (berisi tanggal
 * akhir perjalanan dinas, mis. "Bojonegoro, 7 Desember 2026").
 * Tidak butuh DB: model RincianBiaya diganti stub.
 */

require_once __DIR__ . '/../config/load_env.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../vendor/autoload.php';

use App\Models\RincianBiaya;
use App\Services\KuitansiPdfService;

$stub = new class extends RincianBiaya {
    public array $byTransaksi = [];
    public function __construct() {}
    public function getByTransaksiId(int $transaksiId): ?array
    {
        return $this->byTransaksi[$transaksiId] ?? null;
    }
};

$svc = new KuitansiPdfService($stub);

$failed = false;
function check(string $label, bool $ok): void
{
    global $failed;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
    if (!$ok) { $failed = true; }
}

// 1. Nilai dari input transaksi; prefix "Bojonegoro," sudah pre-printed di blanko.
$stub->byTransaksi[1] = ['header' => ['tempat_tanggal' => 'Bojonegoro, 7 Desember 2026']];
$d = $svc->buildData([
    'id' => 1, 'nilai' => 300000, 'nomor_bukti' => '123.6.6/GU/DRAFT-1/XI/2026',
    'uraian' => 'Perjalanan Dinas', 'tanggal' => '2026-12-01',
    'jenis_transaksi' => 'perjalanan_dinas',
]);
check('pakai tempat_tanggal input transaksi, tanpa prefix tempat', $d['tempat_tanggal'] === '7 Desember 2026');

// 2. Tanggal akhir perjadin berbeda dari tanggal bukti -> yang dipakai tanggal input.
$stub->byTransaksi[2] = ['header' => ['tempat_tanggal' => 'Bojonegoro, 25 November 2026']];
$d = $svc->buildData([
    'id' => 2, 'nilai' => 100000, 'tanggal' => '2026-12-07', 'jenis_transaksi' => 'perjalanan_dinas',
]);
check('bukan tanggal bukti transaksi', $d['tempat_tanggal'] === '25 November 2026');

// 3. Tanpa rincian biaya -> fallback tanggal transaksi (perilaku lama).
$d = $svc->buildData(['id' => 3, 'nilai' => 50000, 'tanggal' => '2026-12-07']);
check('rincian tidak ada -> fallback tanggal transaksi', $d['tempat_tanggal'] === '7 Desember 2026');

// 4. tempat_tanggal kosong -> fallback tanggal transaksi.
$stub->byTransaksi[4] = ['header' => ['tempat_tanggal' => '']];
$d = $svc->buildData(['id' => 4, 'nilai' => 1, 'tanggal' => '2026-11-22']);
check('tempat_tanggal kosong -> fallback', $d['tempat_tanggal'] === '22 November 2026');

// 5. Nilai tanpa pola "Tempat, tanggal" dipakai apa adanya.
$stub->byTransaksi[5] = ['header' => ['tempat_tanggal' => '7 Desember 2026']];
$d = $svc->buildData(['id' => 5, 'nilai' => 1, 'tanggal' => '2026-12-01']);
check('nilai tanpa prefix dipakai apa adanya', $d['tempat_tanggal'] === '7 Desember 2026');

// 6. DB bermasalah -> tetap tercetak (fallback).
$broken = new class extends RincianBiaya {
    public function __construct() {}
    public function getByTransaksiId(int $transaksiId): ?array { throw new RuntimeException('db down'); }
};
$d = (new KuitansiPdfService($broken))->buildData(['id' => 6, 'nilai' => 1, 'tanggal' => '2026-12-31']);
check('DB error -> fallback tanpa exception', $d['tempat_tanggal'] === '31 Desember 2026');

exit($failed ? 1 : 0);
