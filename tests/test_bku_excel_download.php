<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/load_env.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';

// Test sorting comparator BKU: tanggal efektif ASC, penerimaan sebelum
// pengeluaran, dan pengeluaran pada tanggal sama mengikuti urutan input
// (id ASC) baik masih draft maupun sudah diverifikasi.
$testRows = [
    ['id' => 10, 'type' => 'pengeluaran', 'nomor_bukti' => '123.6.6/GU/2/IX/2026',  'tanggal' => '2026-09-05', 'tanggal_lunas_dibayar' => '2026-09-02', 'status' => 'diverifikasi'],
    ['id' => 2,  'type' => 'pengeluaran', 'nomor_bukti' => '123.6.6/GU/DRAFT-5/IX/2026', 'tanggal' => '2026-09-01', 'tanggal_lunas_dibayar' => '2026-09-02', 'status' => 'diajukan'],
    ['id' => 5,  'type' => 'pengeluaran', 'nomor_bukti' => '123.6.6/GU/1/IX/2026',  'tanggal' => '2026-09-01', 'tanggal_lunas_dibayar' => '2026-09-02', 'status' => 'diverifikasi'],
    ['id' => 7,  'type' => 'pengeluaran', 'nomor_bukti' => '123.6.6/GU/10/IX/2026', 'tanggal' => '2026-09-01', 'tanggal_lunas_dibayar' => '2026-09-01', 'status' => 'diverifikasi'],
];

$bkuItems = [];
foreach ($testRows as $t) {
    $rawTgl = !empty($t['tanggal_lunas_dibayar']) ? $t['tanggal_lunas_dibayar'] : $t['tanggal'];
    $bkuItems[] = [
        'type'          => $t['type'],
        'tanggal_sort'  => $rawTgl,
        'nomor_bukti'   => $t['nomor_bukti'],
        'urutan_input'  => (int) $t['id'],
    ];
}

usort($bkuItems, function ($a, $b) {
    $tglA = (string) ($a['tanggal_sort'] ?? '');
    $tglB = (string) ($b['tanggal_sort'] ?? '');
    if ($tglA !== $tglB) {
        return strcmp($tglA, $tglB);
    }

    $isPenerimaanA = ($a['type'] ?? '') === 'penerimaan';
    $isPenerimaanB = ($b['type'] ?? '') === 'penerimaan';
    if ($isPenerimaanA && !$isPenerimaanB) return -1;
    if (!$isPenerimaanA && $isPenerimaanB) return 1;

    if (!$isPenerimaanA && !$isPenerimaanB) {
        $idA = (int) ($a['urutan_input'] ?? 0);
        $idB = (int) ($b['urutan_input'] ?? 0);
        if ($idA !== $idB) {
            return $idA <=> $idB;
        }
    }

    return strnatcasecmp((string) ($a['nomor_bukti'] ?? ''), (string) ($b['nomor_bukti'] ?? ''));
});

assert($bkuItems[0]['urutan_input'] === 7, 'Tanggal paling awal (01/09) harus di urutan pertama');
assert($bkuItems[1]['urutan_input'] === 2, 'Tanggal 02/09 urutan input id=2 harus sebelum id=5');
assert($bkuItems[2]['urutan_input'] === 5, 'Tanggal 02/09 urutan input id=5 harus sebelum id=10 meski nomor bukti resmi lebih kecil');
assert($bkuItems[3]['urutan_input'] === 10, 'Tanggal 02/09 urutan input id=10 harus terakhir');

// Test tanggal display
foreach ($bkuItems as $t) {
    $rawTgl = $t['tanggal_sort'];
    $tglDisplay = date('d/m/Y', strtotime($rawTgl));
    if ($t['urutan_input'] === 7) {
        assert($tglDisplay === '01/09/2026', 'Tanggal harus tanggal verifikasi 01/09/2026');
    }
}

echo "✓ Test BKU Excel sorting (urutan input dipertahankan setelah verifikasi) & tanggal verifikasi lolos!\n";
