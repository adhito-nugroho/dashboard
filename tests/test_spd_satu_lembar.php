<?php
declare(strict_types=1);

/**
 * SPD harus selalu 1 lembar.
 * Kasus jarang: teks panjang (nama jabatan, maksud perjalanan) mendorong
 * blok footer ke halaman 2. generatePdf() merapatkan skala sampai muat.
 * Murni tanpa DB.
 */

require_once __DIR__ . '/../config/load_env.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../vendor/autoload.php';

use App\Services\SpdExportService;

$svc = new SpdExportService();

function data(array $override = []): array
{
    return array_merge([
        'kpa_nama_full'   => 'Endang Handayani, S.P., M.Si',
        'kpa_nip'         => '197603282000032003',
        'pegawai_nama'    => 'Andika Adi Sanjaya Putra, S.E., M.Sos.',
        'pegawai_nip'     => '198402142010011011',
        'pangkat'         => 'Penata Muda / III a',
        'jabatan'         => 'Kepala Seksi Tata Kelola dan Usaha Kehutanan',
        'tingkat'         => 'E',
        'alat_angkut'     => 'Kendaraan Pribadi',
        'maksud'          => 'Koordinasi penyusunan rencana kerja',
        'tempat_berangkat' => 'Bojonegoro',
        'tempat_tujuan'   => 'Surabaya',
        'lama_text'       => '3 (tiga) hari',
        'tgl_berangkat'   => '24 November 2026',
        'tgl_kembali'     => '26 November 2026',
        'tgl_dikeluarkan' => '26 November 2026',
        'instansi'        => 'Cabang Dinas Kehutanan Wilayah Bojonegoro',
        'akun'            => '5.1.02.04.01.0001',
    ], $override);
}

$failed = false;
function check(string $label, bool $ok): void
{
    global $failed;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
    if (!$ok) { $failed = true; }
}

// 1. Data normal: 1 halaman.
$pdf = $svc->generatePdf(data());
check('SPD data normal = 1 halaman', $pdf->PageNo() === 1, 'halaman=' . $pdf->PageNo());

// 2. Teks sangat panjang pada kolom-kolom tabel: tetap 1 halaman.
$pdf = $svc->generatePdf(data([
    'pegawai_nama' => str_repeat('Nama Pegawai Yang Sangat Panjang Sekali, ', 3) . 'S.P.',
    'jabatan'      => 'Kepala Seksi Tata Kelola dan Usaha Kehutanan pada Cabang Dinas Kehutanan Wilayah Bojonegoro Provinsi Jawa Timur',
    'maksud'       => str_repeat('Koordinasi penyusunan rencana kerja dan evaluasi capaian kinerja ', 4),
    'tempat_tujuan' => 'Surabaya, Sidoarjo, Gresik, Malang, dan sekitarnya',
    'instansi'     => 'Cabang Dinas Kehutanan Wilayah Bojonegoro Provinsi Jawa Timur Republik Indonesia',
]));
check('SPD teks panjang = 1 halaman', $pdf->PageNo() === 1, 'halaman=' . $pdf->PageNo());

// 3. Nama KPA sangat panjang (footer ikut mendorong): tetap 1 halaman.
$pdf = $svc->generatePdf(data([
    'kpa_nama_full' => str_repeat('Endang Handayani, S.P., M.Si., ', 4),
]));
check('SPD nama KPA panjang = 1 halaman', $pdf->PageNo() === 1, 'halaman=' . $pdf->PageNo());

exit($failed ? 1 : 0);
