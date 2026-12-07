<?php

namespace App\Services;

use App\Models\RincianBiaya;

require_once __DIR__ . '/../../lib/fpdf.php';
require_once __DIR__ . '/../../config/terbilang.php';

class KuitansiPdfService
{
    /**
     * 13 elemen_key — HARUS match persis dengan seed tabel kalibrasi_kuitansi_elemen
     * dan dengan daftar kanvas di views/kuitansi/kalibrasi.php.
     * Teks jabatan TTD ("Setuju dibayar" dll) SENGAJA tidak ada: sudah pre-printed
     * di kertas NCR, jadi tidak digambar ulang. Yang dicetak hanya nama + NIP.
     */
    public const ELEMEN_KEYS = [
        'no_bku', 'no_program', 'no_kegiatan',
        'terima_dari', 'jumlah_terbilang', 'uraian',
        'terbilang_rp', 'tempat_tanggal',
        'ttd_kpa_nama', 'ttd_kpa_nip',
        'ttd_bendahara_nama', 'ttd_bendahara_nip',
        'ttd_penerima_nama',
    ];

    private array $koordinat;

    /** Posisi aktif per elemen_key: ['key' => ['x_mm'=>f,'y_mm'=>f,'max_width_mm'=>f|null]] */
    private array $pos = [];

    /** Repo/pencari rincian biaya (lazy): sumber "Tempat & Tanggal (cetak)". */
    private ?RincianBiaya $rincianBiaya = null;

    public function __construct(?RincianBiaya $rincianBiaya = null)
    {
        $this->koordinat = require __DIR__ . '/../../config/koordinat_kuitansi.php';
        $this->pos = self::defaultPositions($this->koordinat);
        $this->rincianBiaya = $rincianBiaya;
    }

    public function getKoordinat(): array
    {
        return $this->koordinat;
    }

    /**
     * Posisi default dari config (dipakai jika DB belum ada / key belum tersimpan).
     * Diukur dari scan NCR asli. Baris nama tepat di garis titik-titik (y=150),
     * NIP di bawahnya (y=156), jabatan di y=122.
     */
    public static function defaultPositions(array $koordinat): array
    {
        $t1 = $koordinat['ttd1'] ?? ['x_mm' => 47, 'y_mm' => 122];
        $t2 = $koordinat['ttd2'] ?? ['x_mm' => 107, 'y_mm' => 122];
        $t3 = $koordinat['ttd3'] ?? ['x_mm' => 168, 'y_mm' => 122];
        $g = fn($c) => ['x_mm' => (float) ($c['x_mm'] ?? 0), 'y_mm' => (float) ($c['y_mm'] ?? 0), 'max_width_mm' => null, 'is_wrap' => null];

        $p = [];
        foreach (['no_bku', 'no_program', 'no_kegiatan', 'terima_dari', 'jumlah_terbilang', 'uraian', 'terbilang_rp', 'tempat_tanggal'] as $k) {
            $p[$k] = $g($koordinat[$k] ?? []);
        }
        // uraian: default wrap, lebar dari config (null = pakai w_mm config).
        $p['uraian']['is_wrap'] = 1;

        // Nama/NIP di garis titik-titik. ttd1/2/3 hanya jangkar x (teks jabatan
        // tidak digambar — sudah pre-printed di NCR).
        $p['ttd_kpa_nama'] = ['x_mm' => (float) $t1['x_mm'] + 19, 'y_mm' => 150, 'max_width_mm' => null, 'is_wrap' => null];
        $p['ttd_kpa_nip'] = ['x_mm' => (float) $t1['x_mm'] + 19, 'y_mm' => 156, 'max_width_mm' => null, 'is_wrap' => null];
        $p['ttd_bendahara_nama'] = ['x_mm' => (float) $t2['x_mm'] + 19, 'y_mm' => 150, 'max_width_mm' => null, 'is_wrap' => null];
        $p['ttd_bendahara_nip'] = ['x_mm' => (float) $t2['x_mm'] + 19, 'y_mm' => 156, 'max_width_mm' => null, 'is_wrap' => null];
        $p['ttd_penerima_nama'] = ['x_mm' => (float) $t3['x_mm'] + 16, 'y_mm' => 150, 'max_width_mm' => null, 'is_wrap' => null];
        return $p;
    }

    /** Timpa posisi aktif dari DB (hasil KalibrasiKuitansiElemen::getAll()). */
    public function setPositions(array $pos): void
    {
        foreach ($pos as $key => $v) {
            if (!in_array($key, self::ELEMEN_KEYS, true) || !is_array($v)) {
                continue;
            }
            $this->pos[$key] = [
                'x_mm' => (float) ($v['x_mm'] ?? $this->pos[$key]['x_mm'] ?? 0),
                'y_mm' => (float) ($v['y_mm'] ?? $this->pos[$key]['y_mm'] ?? 0),
            ];
            if (array_key_exists('max_width_mm', $v)) {
                $w = $v['max_width_mm'];
                $this->pos[$key]['max_width_mm'] = ($w === null || $w === '') ? null : (float) $w;
            } else {
                $this->pos[$key]['max_width_mm'] = $this->pos[$key]['max_width_mm'] ?? null;
            }
            if (array_key_exists('is_wrap', $v)) {
                $wr = $v['is_wrap'];
                $this->pos[$key]['is_wrap'] = ($wr === null || $wr === '') ? null : ((int) $wr ? 1 : 0);
            } else {
                $this->pos[$key]['is_wrap'] = $this->pos[$key]['is_wrap'] ?? null;
            }
        }
    }

    public function getPositions(): array
    {
        return $this->pos;
    }

    private function newPdf(): \FPDF
    {
        $w = (float) ($this->koordinat['page']['width_mm'] ?? 215);
        $h = (float) ($this->koordinat['page']['height_mm'] ?? 165);
        // PERHATIAN: FPDF menukar size[0]/size[1] untuk orientasi 'L'
        // (w = size[1], h = size[0]), jadi oper [h, w] agar MediaBox = 215x165.
        // Pernah terbalik ([w, h] -> box 165x215 + isi meluber) sehingga
        // printer me-scale/rotate sendiri: huruf jadi raksasa & posisi kacau.
        $pdf = new \FPDF('L', 'mm', [$h, $w]);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->AddPage();
        return $pdf;
    }

    /** Lebar gambar: override max_width_mm per-elemen, lalu w_mm config / peta ttd_widths. */
    private function widthOf(string $key): float
    {
        $override = $this->pos[$key]['max_width_mm'] ?? null;
        if ($override !== null && (float) $override > 0) {
            return (float) $override;
        }
        if ($key === 'uraian') {
            return (float) ($this->koordinat['uraian']['w_mm'] ?? 170);
        }
        $tw = $this->koordinat['ttd_widths'] ?? [];
        if (isset($tw[$key])) {
            return (float) $tw[$key];
        }
        return (float) ($this->koordinat[$key]['w_mm'] ?? 60);
    }

    /** Wrap? override is_wrap per-elemen; default: uraian=wrap, lainnya=single. */
    private function isWrap(string $key): bool
    {
        $wr = $this->pos[$key]['is_wrap'] ?? null;
        if ($wr !== null) {
            return (bool) $wr;
        }
        return $key === 'uraian';
    }

    private function field(\FPDF $pdf, string $key, string $text, ?bool $multi = null): void
    {
        $c = $this->koordinat[$key] ?? ['font' => 'Helvetica', 'style' => '', 'size' => 10, 'align' => 'L', 'h_mm' => 6];
        $p = $this->pos[$key] ?? ['x_mm' => 0, 'y_mm' => 0];
        $pdf->SetFont($c['font'] ?? 'Helvetica', $c['style'] ?? '', (int) ($c['size'] ?? 10));
        $pdf->SetXY((float) $p['x_mm'], (float) $p['y_mm']);
        $text = kuitansi_pdf_text($text);
        $wrap = $multi ?? $this->isWrap($key);
        // Teks dengan newline eksplisit selalu wrap agar tidak hilang.
        if (str_contains($text, "\n")) {
            $wrap = true;
        }
        if ($wrap) {
            $pdf->MultiCell($this->widthOf($key), (float) ($c['line_h_mm'] ?? $c['h_mm'] ?? 6), $text, 0, $c['align'] ?? 'L');
        } else {
            $pdf->Cell($this->widthOf($key), (float) ($c['h_mm'] ?? 6), $text, 0, 0, $c['align'] ?? 'L');
        }
    }

    /** Satu baris TTD (nama underline, NIP biasa). Wrap mengikuti setelan kalibrasi. */
    private function ttdLine(\FPDF $pdf, string $key, string $text, string $style = ''): void
    {
        $p = $this->pos[$key] ?? ['x_mm' => 0, 'y_mm' => 0];
        $w = $this->widthOf($key);
        $pdf->SetFont('Helvetica', $style, 9);
        $pdf->SetXY((float) $p['x_mm'], (float) $p['y_mm']);
        $t = kuitansi_pdf_text($text);
        $wrap = $this->isWrap($key) || str_contains($t, "\n");
        if ($wrap) {
            $pdf->MultiCell($w, 5, $t, 0, 'C');
        } else {
            $pdf->Cell($w, 5, $t, 0, 0, 'C');
        }
    }

    /**
     * "Tempat & Tanggal" cetak — diambil dari kolom yang sama dengan input
     * transaksi ("Tempat & Tanggal (cetak)" pada rincian biaya perjadin).
     * Nilainya sudah berformat "Bojonegoro, 7 Desember 2026" (tanggal akhir
     * perjalanan). Blanko NCR sudah pre-printed "Bojonegoro, ...", jadi yang
     * dicetak hanya tanggalnya; bila nilainya bukan format itu, dipakai apa adanya.
     * Fallback: tanggal efektif transaksi.
     */
    private function tempatTanggalCetak(array $trx): string
    {
        $raw = '';
        try {
            $model = $this->rincianBiaya ??= new RincianBiaya(\Database::getConnection());
            $rincian = $model->getByTransaksiId((int) ($trx['id'] ?? 0));
            $raw = trim((string) ($rincian['header']['tempat_tanggal'] ?? ''));
        } catch (\Throwable $e) {
            // Kuitansi tetap bisa dicetak walau rincian biaya tak terbaca.
            error_log('KuitansiPdfService::tempatTanggalCetak error: ' . $e->getMessage());
        }

        if ($raw === '') {
            return kuitansi_tanggal_id((string) ($trx['tanggal'] ?? date('Y-m-d')));
        }

        // Buang prefix tempat yang sudah pre-printed di blanko.
        if (preg_match('/^\s*[^,]*,\s*(.+)$/u', $raw, $m)) {
            return trim($m[1]);
        }

        return $raw;
    }

    /**
     * Bangun data cetak dari satu baris transaksi (hasil Transaksi::getById, sudah JOIN).
     * Murni ISI teks — penempatan murni dari posisi per-elemen.
     */
    public function buildData(array $trx): array
    {
        $nilai = (float) ($trx['nilai'] ?? 0);
        // Tanggal cetak mengikuti "Tempat & Tanggal (cetak)" input transaksi
        // (= tanggal akhir perjalanan dinas).

        return [
            // Nomor kuitansi / no_bku dikosongkan pada cetakan kuitansi
            'no_bku' => '',
            'no_program' => trim((string) ($trx['kode_program'] ?? '')),
            'no_kegiatan' => trim((string) ($trx['kode_kegiatan'] ?? '')),
            // "Terima dari" boleh dikosongkan — default kosong.
            'terima_dari' => '',
            'jumlah_terbilang' => kuitansi_terbilang($nilai) . ' Rupiah',
            'uraian' => (string) ($trx['uraian'] ?? ''),
            'terbilang_rp' => number_format($nilai, 0, ',', '.'),
            'tempat_tanggal' => $this->tempatTanggalCetak($trx),
            'kpa_nama' => (string) ($_ENV['KPA_NAMA'] ?? getenv('KPA_NAMA') ?: 'ENDANG HANDAYANI, S.P., M.Si.'),
            'kpa_nip' => (string) ($_ENV['KPA_NIP'] ?? getenv('KPA_NIP') ?: '19760328 200003 2 003'),
            'bendahara_nama' => (string) ($_ENV['BENDAHARA_NAMA'] ?? getenv('BENDAHARA_NAMA') ?: 'ADHITO NUGROHO, S.Kom.'),
            'bendahara_nip' => (string) ($_ENV['BENDAHARA_NIP'] ?? getenv('BENDAHARA_NIP') ?: '19840214 201001 1 011'),
            'penerima_nama' => (string) ($trx['nama_penerima'] ?? ''),
            'nilai' => $nilai,
        ];
    }

    /**
     * Teks contoh per elemen_key dari satu transaksi asli — untuk pratinjau
     * kanvas kalibrasi (bukan dummy). Key tidak dikenal diabaikan pemanggil.
     */
    public function sampleTexts(array $trx): array
    {
        $d = $this->buildData($trx);
        return [
            'no_bku' => $d['no_bku'],
            'no_program' => $d['no_program'],
            'no_kegiatan' => $d['no_kegiatan'],
            'terima_dari' => $d['terima_dari'],
            'jumlah_terbilang' => $d['jumlah_terbilang'],
            'uraian' => $d['uraian'],
            'terbilang_rp' => $d['terbilang_rp'],
            'tempat_tanggal' => $d['tempat_tanggal'],
            'ttd_kpa_nama' => $d['kpa_nama'],
            'ttd_kpa_nip' => $d['kpa_nip'] !== '' ? ('NIP. ' . $d['kpa_nip']) : '',
            'ttd_bendahara_nama' => $d['bendahara_nama'],
            'ttd_bendahara_nip' => $d['bendahara_nip'] !== '' ? ('NIP. ' . $d['bendahara_nip']) : '',
            'ttd_penerima_nama' => $d['penerima_nama'],
        ];
    }

    /**
     * Render dokumen PDF kuitansi (objek FPDF sebelum di-Output).
     */
    private function renderKuitansi(array $trx): \FPDF
    {
        $d = $this->buildData($trx);
        $pdf = $this->newPdf();

        $this->field($pdf, 'no_bku', $d['no_bku']);
        $this->field($pdf, 'no_program', $d['no_program']);
        $this->field($pdf, 'no_kegiatan', $d['no_kegiatan']);
        $this->field($pdf, 'terima_dari', $d['terima_dari']);
        $this->field($pdf, 'jumlah_terbilang', $d['jumlah_terbilang']);
        $this->field($pdf, 'uraian', $d['uraian']);
        $this->field($pdf, 'terbilang_rp', $d['terbilang_rp']);
        $this->field($pdf, 'tempat_tanggal', $d['tempat_tanggal']);

        $this->ttdLine($pdf, 'ttd_kpa_nama', $d['kpa_nama'] !== '' ? $d['kpa_nama'] : '........................', 'U');
        $this->ttdLine($pdf, 'ttd_kpa_nip', $d['kpa_nip'] !== '' ? ('NIP. ' . $d['kpa_nip']) : '');
        $this->ttdLine($pdf, 'ttd_bendahara_nama', $d['bendahara_nama'] !== '' ? $d['bendahara_nama'] : '........................', 'U');
        $this->ttdLine($pdf, 'ttd_bendahara_nip', $d['bendahara_nip'] !== '' ? ('NIP. ' . $d['bendahara_nip']) : '');
        $this->ttdLine($pdf, 'ttd_penerima_nama', $d['penerima_nama'] !== '' ? $d['penerima_nama'] : '........................', 'U');

        return $pdf;
    }

    /**
     * Generate PDF kuitansi untuk satu transaksi. Stream langsung ke browser (print).
     * Koordinat dari kalibrasi_kuitansi_elemen (di-inject via setPositions).
     */
    public function streamKuitansi(array $trx): void
    {
        $pdf = $this->renderKuitansi($trx);
        $fname = 'kuitansi_' . preg_replace('/[^A-Za-z0-9-_]+/', '_', (string) ($trx['nomor_bukti'] ?? $trx['id'] ?? 'transaksi')) . '.pdf';
        $pdf->Output('I', $fname);
    }

    /**
     * "Cetak Uji": crosshair/garis tipis di posisi tiap elemen dari STATE KANVAS
     * client (belum tentu tersimpan). Dummy — bukan data transaksi asli.
     * $keys: batasi elemen yang digambar (default semua yang dicetak).
     */
    public function streamTestPage(?array $positions = null, ?array $keys = null): void
    {
        if (is_array($positions)) {
            $this->setPositions($positions);
        }
        $keys = $keys === null
            ? self::ELEMEN_KEYS
            : array_values(array_intersect(self::ELEMEN_KEYS, $keys));
        $pdf = $this->newPdf();
        $pageW = (float) ($this->koordinat['page']['width_mm'] ?? 215);
        $pageH = (float) ($this->koordinat['page']['height_mm'] ?? 165);

        $pdf->SetDrawColor(150, 150, 150);
        $pdf->Rect(2, 2, $pageW - 4, $pageH - 4);

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetXY(5, 4);
        $pdf->Cell(200, 5, kuitansi_pdf_text('UJI KALIBRASI KUITANSI 215x165mm (per-elemen)'));

        $labels = [
            'no_bku' => 'No. BKU/HAL', 'no_program' => 'No. Program/Kegiatan',
            'no_kegiatan' => 'No. Kegiatan', 'terima_dari' => 'Terima dari',
            'jumlah_terbilang' => 'Jumlah (terbilang)', 'uraian' => 'Untuk Pembayaran (uraian)',
            'terbilang_rp' => 'Terbilang Rp (angka)', 'tempat_tanggal' => 'Tempat & tanggal',
            'ttd_kpa_nama' => 'TTD KPA - Nama',
            'ttd_kpa_nip' => 'TTD KPA - NIP',
            'ttd_bendahara_nama' => 'TTD Bendahara - Nama', 'ttd_bendahara_nip' => 'TTD Bendahara - NIP',
            'ttd_penerima_nama' => 'TTD Penerima - Nama',
        ];

        foreach ($keys as $key) {
            $p = $this->pos[$key] ?? ['x_mm' => 0, 'y_mm' => 0];
            $x = (float) $p['x_mm'];
            $y = (float) $p['y_mm'];
            $w = $this->widthOf($key);
            if ($key === 'uraian') {
                $h = 24;
            } elseif ($this->isWrap($key)) {
                $h = 12;
            } else {
                $h = 6;
            }

            $pdf->SetDrawColor(200, 30, 30);
            $pdf->Rect($x, $y, $w, $h);

            $r = 3;
            $pdf->Line($x - $r, $y, $x + $r, $y);
            $pdf->Line($x, $y - $r, $x, $y + $r);

            $pdf->SetFont('Arial', '', 7);
            $pdf->SetTextColor(200, 30, 30);
            $pdf->SetXY($x + 1, $y + 1);
            $wrapTag = $this->isWrap($key) ? 'wrap' : '1-baris';
            $pdf->Cell($w - 2, 4, kuitansi_pdf_text(($labels[$key] ?? $key) . sprintf(' (%g,%g,%gmm,%s)', $x, $y, $w, $wrapTag)));
            $pdf->SetTextColor(0, 0, 0);
        }

        $pdf->SetFont('Arial', '', 8);
        $pdf->SetXY(5, $pageH - 10);
        $pdf->Cell(200, 5, kuitansi_pdf_text('Bandingkan dengan kertas NCR fisik, geser elemen di kanvas, ulangi sampai pas, lalu Simpan.'));

        $pdf->Output('I', 'uji-kalibrasi-kuitansi.pdf');
    }
}
