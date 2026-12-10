<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Instance;
use App\Repositories\PerjadinRepository;
use App\Repositories\SuratTugasRepository;

/**
 * Service untuk dokumen SPD (Surat Perjalanan Dinas, PDF) — kelengkapan SPJ
 * perjalanan dinas, melengkapi Kuitansi & Rincian Biaya.
 *
 * Aturan otomatis (tanpa form input):
 * - Alat angkut : default "Kendaraan Pribadi", kecuali Kepala CDK (mis.
 *                 Endang Handayani) default "Kendaraan Dinas". Pilihan dapat
 *                 diganti lewat parameter ?alat_angkut=pribadi|dinas.
 * - Tingkat biaya: Kepala CDK => D, Kepala Seksi => E, selain itu => F.
 * - Pengikut    : dikosongkan.
 * - Akun        : kode rekening transaksi perjalanan dinas terkait
 *                 (Biasa 5.1.02.04.01.0001 / Dalam Kota 5.1.02.04.01.0003);
 *                 fallback ke Biasa bila tidak ada transaksi.
 * - Kota tujuan : field "Kota Tujuan" aplikasi Surat Tugas. Bila kosong,
 *                 buildData() menandai 'kota_tujuan_kosong' = true agar
 *                 pemanggil bisa menampilkan notifikasi (bukan mencetak SPD
 *                 dengan tujuan yang salah).
 */
class SpdExportService
{
    public const AKUN_DEFAULT = '5.1.02.04.01.0001';

    public const ALAT_ANGKUT_PRIBADI = 'Kendaraan Pribadi';
    public const ALAT_ANGKUT_DINAS   = 'Kendaraan Dinas';

    // Alias identitas instansi (sumber tunggal: App\Core\Instance).
    public const INSTANSI = Instance::INSTANSI;
    public const TEMPAT_BERANGKAT = Instance::TEMPAT_BERANGKAT;

    private SuratTugasRepository $suratTugas;
    private PerjadinRepository $perjadin;

    public function __construct(
        ?SuratTugasRepository $suratTugas = null,
        ?PerjadinRepository $perjadin = null
    ) {
        $this->suratTugas = $suratTugas ?? new SuratTugasRepository();
        $this->perjadin = $perjadin ?? new PerjadinRepository();
    }

    /**
     * Logo kop: versi kecil (30KB) agar file unduhan tetap ringan.
     * Fallback ke logo asli bila file kecil belum ada.
     */
    private function logoPath(): string
    {
        $kecil = __DIR__ . '/../../public/images/logo_jatim_kecil.png';
        if (is_file($kecil)) {
            return $kecil;
        }
        return __DIR__ . '/../../public/images/logo_jatim.png';
    }

    // ──────────────────────────────────────────────────────────
    // DATA
    // ──────────────────────────────────────────────────────────

    /**
     * Susun data SPD untuk satu pegawai dalam satu Surat Tugas.
     * Return null bila ST/pegawai tidak ditemukan.
     *
     * @param string|null $alatAngkut null => default sesuai jabatan
     *                                (Kepala CDK: Dinas, lainnya: Pribadi);
     *                                "pribadi"/"dinas" => pilihan eksplisit.
     */
    public function buildData(int $suratTugasId, string $nip, ?string $alatAngkut = null): ?array
    {
        $st = $this->suratTugas->find($suratTugasId);
        if ($st === null) {
            return null;
        }

        $peg = $this->suratTugas->findPegawai($suratTugasId, $nip);
        if ($peg === null) {
            return null;
        }

        $jabatanFull = trim((string) ($peg['jabatan'] ?? ''));
        $isKepalaCdk = stripos($jabatanFull, 'Kepala Cabang') !== false
            || stripos($jabatanFull, 'Kepala CDK') !== false;
        $isKasie = stripos($jabatanFull, 'Kepala Seksi') !== false;

        // Cari transaksi perjalanan dinas terkait (untuk akun + lokasi tujuan).
        $akun = self::AKUN_DEFAULT;
        $lokasi = '';
        $trx = $this->perjadin->findSpdAccount($suratTugasId, (string) $st['nomor_surat'], (string) $peg['nip'], (string) $peg['nama']);
        if ($trx !== null) {
            if (!empty($trx['kode_rekening'])) {
                $akun = trim((string) $trx['kode_rekening']);
            }
            $lokasi = trim((string) ($trx['lokasi_kegiatan'] ?? ''));
        }

        // Kota tujuan diambil dari field "Kota Tujuan" aplikasi Surat Tugas.
        // Fallback ke lokasi kegiatan transaksi, lalu ke tempat berangkat.
        $kotaTujuan = trim((string) ($st['kota_tujuan'] ?? ''));

        $tglMulai = (string) $st['tanggal_mulai'];
        $tglSelesai = (string) $st['tanggal_selesai'] !== '' ? (string) $st['tanggal_selesai'] : $tglMulai;
        $lama = max(1, (int) round((strtotime($tglSelesai) - strtotime($tglMulai)) / 86400) + 1);

        $kpaNama = Instance::kpaNama();
        $kpaNip = Instance::kpaNip();

        return [
            'kpa_nama_full' => $kpaNama,
            'kpa_nip' => $kpaNip,
            'pegawai_nama' => trim((string) $peg['nama']),
            'pegawai_nip' => preg_replace('/[^0-9]/', '', (string) $peg['nip']),
            'pangkat' => $this->formatPangkat((string) ($peg['pangkat'] ?? '')),
            'jabatan' => $this->shortJabatan($jabatanFull),
            'tingkat' => $isKepalaCdk ? 'D' : ($isKasie ? 'E' : 'F'),
            'alat_angkut' => $this->normalizeAlatAngkut(
                $alatAngkut,
                $isKepalaCdk ? self::ALAT_ANGKUT_DINAS : self::ALAT_ANGKUT_PRIBADI
            ),
            'maksud' => trim((string) $st['untuk']),
            'tempat_berangkat' => self::TEMPAT_BERANGKAT,
            'kota_tujuan' => $kotaTujuan,
            'kota_tujuan_kosong' => $kotaTujuan === '',
            'tempat_tujuan' => $kotaTujuan !== '' ? $kotaTujuan : ($lokasi !== '' ? $lokasi : self::TEMPAT_BERANGKAT),
            'lama_hari' => $lama,
            'lama_text' => $lama . ' (' . strtolower($this->terbilangId($lama)) . ') hari',
            'tgl_berangkat' => $this->formatTanggalIndo($tglMulai),
            'tgl_kembali' => $this->formatTanggalIndo($tglSelesai),
            'tgl_dikeluarkan' => $this->formatTanggalIndo((string) ($st['tanggal_surat'] ?? $tglMulai)),
            'instansi' => self::INSTANSI,
            'akun' => $akun,
            'nomor_surat' => (string) $st['nomor_surat'],
        ];
    }

    /**
     * Susun data SPD langsung dari satu baris transaksi db_anggaran.
     * ST di-resolve via surat_tugas_ref_id, fallback cocokkan nomor_surat_tugas.
     * Return null bila ST/NIP tidak bisa di-resolve.
     */
    public function buildDataFromTransaksi(array $trx, ?string $alatAngkut = null): ?array
    {
        $stId = (int) ($trx['surat_tugas_ref_id'] ?? 0);
        if ($stId <= 0) {
            $nomor = trim((string) ($trx['nomor_surat_tugas'] ?? ''));
            if ($nomor === '') {
                return null;
            }
            $found = $this->resolveStIdByNomor($nomor);
            if ($found === null) {
                return null;
            }
            $stId = $found;
        }
        $nip = trim((string) ($trx['pegawai_nip'] ?? ''));
        if ($nip === '' || $nip === '-') {
            return null;
        }
        return $this->buildData($stId, $nip, $alatAngkut);
    }

    /**
     * Normalisasi pilihan alat angkut SPD. Nilai kosong/tidak dikenal
     * memakai $default (Kepala CDK: Dinas, lainnya: Pribadi).
     */
    public function normalizeAlatAngkut(?string $value, string $default = self::ALAT_ANGKUT_PRIBADI): string
    {
        $v = strtolower(trim((string) $value));

        if (in_array($v, ['dinas', 'kendaraan dinas'], true)) {
            return self::ALAT_ANGKUT_DINAS;
        }
        if (in_array($v, ['pribadi', 'kendaraan pribadi'], true)) {
            return self::ALAT_ANGKUT_PRIBADI;
        }

        return $default;
    }

    /**
     * Cari ID Surat Tugas dari nomornya (cocok persis dulu, lalu LIKE).
     */
    public function resolveStIdByNomor(string $nomor): ?int
    {
        return $this->suratTugas->resolveIdByNomor($nomor);
    }

    /**
     * "Kepala Seksi Tata Kelola dan Usaha Kehutanan di Cabang Dinas ..."
     * => "Kepala Seksi TKUK". Jabatan tanpa embel "pada/di ..." dibiarkan utuh.
     */
    public function shortJabatan(string $jabatan): string
    {
        $jabatan = trim(preg_replace('/\s+/', ' ', $jabatan));
        if ($jabatan === '') {
            return '-';
        }
        $parts = preg_split('/\s+(?:pada|di)\s+/i', $jabatan, 2);
        $short = trim((string) ($parts[0] ?? $jabatan));
        $short = str_ireplace('Tata Kelola dan Usaha Kehutanan', 'TKUK', $short);
        return $short === '' ? $jabatan : $short;
    }

    /**
     * "Penata Tingkat I /III-d" => "Penata Tingkat I, III/d".
     */
    public function formatPangkat(string $pangkat): string
    {
        $pangkat = trim(preg_replace('/\s+/', ' ', $pangkat));
        if ($pangkat === '') {
            return '-';
        }
        $out = preg_replace('#\s*/\s*([IVX]+)\s*-\s*([a-z])#i', ', $1/$2', $pangkat);
        return $out ?? $pangkat;
    }

    /**
     * Peta id Surat Tugas => apakah "Kota Tujuan" kosong.
     * Dipakai untuk menandai banyak baris (daftar transaksi) tanpa N+1 query.
     * Return [] bila koneksi/kolom tidak tersedia (fitur di aplikasi lama).
     *
     * @param array<int, int|string> $suratTugasIds
     * @return array<int, bool>
     */
    public function kotaTujuanKosongMap(array $suratTugasIds): array
    {
        return $this->suratTugas->kotaTujuanKosongMap($suratTugasIds);
    }

    /**
     * Pesan notifikasi standar saat Kota Tujuan belum diisi di aplikasi
     * Surat Tugas.
     */
    public function kotaTujuanKosongMessage(string $nomorSurat = ''): string
    {
        $nomor = trim($nomorSurat);
        $prefix = $nomor !== '' ? 'Surat Tugas ' . $nomor . ' ' : 'Surat Tugas ini ';
        return $prefix . 'belum mengisi field "Kota Tujuan" di aplikasi Surat Tugas. '
            . 'Mohon lengkapi Kota Tujuan terlebih dahulu agar kolom "Tempat Tujuan" pada SPD PDF terisi dengan benar.';
    }

    public function formatTanggalIndo(?string $dateStr): string
    {
        if (!$dateStr) {
            return date('j F Y');
        }
        $t = strtotime($dateStr);
        if (!$t) {
            return $dateStr;
        }
        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        return ((int) date('j', $t)) . ' ' . ($bulan[(int) date('n', $t)] ?? date('F', $t)) . ' ' . date('Y', $t);
    }

    private function terbilangId(int $n): string
    {
        if (function_exists('kuitansi_terbilang')) {
            return kuitansi_terbilang($n);
        }
        $satuan = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
        if ($n < 12) {
            return $satuan[$n];
        }
        if ($n < 20) {
            return $this->terbilangId($n - 10) . ' Belas';
        }
        return $this->terbilangId((int) ($n / 10)) . ' Puluh' . ($n % 10 ? ' ' . $this->terbilangId($n % 10) : '');
    }

    // ──────────────────────────────────────────────────────────
    // PDF (FPDF)
    // ──────────────────────────────────────────────────────────

    public function downloadPdf(array $d): void
    {
        $pdf = $this->generatePdf($d);
        $filename = 'SPD_' . $this->safeName($d['pegawai_nama']) . '.pdf';
        header('Content-Type: application/pdf');
        // Inline (I) seperti kuitansi: pratinjau di tab baru, bukan unduhan langsung.
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        $pdf->Output('I', $filename);
        exit;
    }

    /**
     * Render dokumen SPD ke objek FPDF (A4 portrait). Dipisah dari
     * downloadPdf() agar bisa diuji tanpa header HTTP / exit.
     *
     * SPD wajib 1 lembar. Kasus jarang: teks panjang (nama, jabatan, maksud
     * perjalanan) membuat blok footer tumpah ke halaman 2. Di situ dokumen
     * dirender ulang dengan skala lebih rapat sampai muat satu halaman.
     * Skala terkecil tetap dipakai walau belum muat, agar cetak tidak gagal.
     */
    public function generatePdf(array $d): \FPDF
    {
        $pdf = null;
        foreach ([1.0, 0.97, 0.94, 0.90, 0.86, 0.82, 0.78, 0.72, 0.66] as $scale) {
            $pdf = $this->renderSpd($d, $scale);
            if ($pdf->PageNo() <= 1) {
                break;
            }
        }

        return $pdf;
    }

    /**
     * @param float $scale 1.0 = normal; <1 merapatkan baris tabel & footer.
     */
    private function renderSpd(array $d, float $scale = 1.0): \FPDF
    {
        require_once __DIR__ . '/../../lib/fpdf.php';
        $pdf = new \FPDF('P', 'mm', 'A4');
        // Margin 15mm agar tabel 180mm (W) tepat di tengah halaman A4.
        $pdf->SetMargins(15, 10, 15);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();
        $W = 180; // lebar area cetak (210 - 2x15)
        $txt = fn(string $s): string => $this->pdfText($s);

        // ── Kop ──
        $logo = $this->logoPath();
        if (is_file($logo)) {
            // Lebar 15mm (tinggi ±21mm) agar pas di dalam blok kop,
            // tidak melewati garis ganda di bawahnya.
            $pdf->Image($logo, 15, 10, 15);
        }
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->SetY(10);
        $pdf->Cell($W, 5, $txt('PEMERINTAH PROVINSI JAWA TIMUR'), 0, 1, 'C');
        $pdf->Cell($W, 5, $txt('DINAS KEHUTANAN'), 0, 1, 'C');
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell($W, 6, $txt('CABANG DINAS WILAYAH BOJONEGORO'), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 8);
        $pdf->Cell($W, 4, $txt('Jalan Hayamwuruk Nomor 9, Karangpacar, Bojonegoro, Jawa Timur 62119'), 0, 1, 'C');
        $pdf->Cell($W, 4, $txt('Tlp./Fak. (0353) 2898161, Pos-el cdkwilayahbojonegoro@jatimprov.go.id'), 0, 1, 'C');
        $y = $pdf->GetY() + 1;
        $pdf->SetLineWidth(0.6);
        $pdf->Line(15, $y, 195, $y);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(15, $y + 1, 195, $y + 1);
        $pdf->SetY($y + 5);

        // ── Lembar Ke / Kode Nomor ──
        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell(100, 6, '', 0, 0);
        $pdf->Cell(30, 6, $txt('Lembar Ke'), 0, 0);
        $pdf->Cell(50, 6, $txt(':  Satu'), 0, 1);
        $pdf->Cell(100, 6, '', 0, 0);
        $pdf->Cell(30, 6, $txt('Kode Nomor'), 0, 0);
        $pdf->Cell(50, 6, $txt(':  1'), 0, 1);
        $pdf->Ln(2);

        // ── Judul ──
        $pdf->SetFont('Arial', 'BU', 12);
        $pdf->Cell($W, 7, $txt('SURAT PERJALANAN DINAS (SPD)'), 0, 1, 'C');
        $pdf->Ln(2);

        // ── Tabel ──
        $wNo = 10;
        $wUraian = 68;
        $wIsi = $W - $wNo - $wUraian; // 102
        $lh = 5.5 * $scale;
        $pad = 2.0 * $scale;
        $pdf->SetFont('Arial', '', 11);

        $row = function (string $no, string $uraian, string $isi) use ($pdf, $txt, $wNo, $wUraian, $wIsi, $lh, $pad): void {
            $h = $this->pdfRowHeight($pdf, [[$wNo, $no], [$wUraian, $uraian], [$wIsi, $isi]], $lh, $pad);
            $this->pdfCheckBreak($pdf, $h);
            $x0 = $pdf->GetX();
            $y0 = $pdf->GetY();
            foreach ([[$wNo, $no, 'C'], [$wUraian, $uraian, 'L'], [$wIsi, $isi, 'L']] as [$w, $t, $a]) {
                $x = $pdf->GetX();
                $pdf->Rect($x, $y0, $w, $h);
                $pdf->SetXY($x + 1, $y0 + 1);
                $pdf->MultiCell($w - 2, $lh, $txt($t), 0, $a);
                $pdf->SetXY($x + $w, $y0);
            }
            $pdf->SetXY($x0, $y0 + $h);
        };

        $row('1', 'Kuasa Pengguna Anggaran', $d['kpa_nama_full']);
        $row('2', "Nama/NIP Pegawai Yang Melaksanakan\nPerjalanan Dinas", $d['pegawai_nama'] . "\nNIP " . $d['pegawai_nip']);
        $row(
            '3',
            "a. Pangkat dan Golongan\nb. Jabatan/Instansi\nc. Tingkat Biaya Perjalanan Dinas",
            "a. " . $d['pangkat'] . "\nb. " . $d['jabatan'] . "\nc. " . $d['tingkat']
        );
        $row('4', 'Maksud Perjalanan Dinas', $d['maksud']);
        $row('5', 'Alat Angkut Yang Dipergunakan', $d['alat_angkut']);
        $row(
            '6',
            "a. Tempat Berangkat\nb. Tempat Tujuan",
            "a. " . $d['tempat_berangkat'] . "\nb. " . $d['tempat_tujuan']
        );
        $row(
            '7',
            "a. Lama Perjalanan Dinas\nb. Tanggal Berangkat\nc. Tanggal Harus Kembali/Tiba Ditempat Baru",
            "a. " . $d['lama_text'] . "\nb. " . $d['tgl_berangkat'] . "\nc. " . $d['tgl_kembali']
        );

        // Baris 8 — Pengikut (isi dipecah dua kolom)
        $wTgl = $wIsi / 2;
        $wKet = $wIsi - $wTgl;
        $h8 = $this->pdfRowHeight($pdf, [[$wNo, '8'], [$wUraian, 'Pengikut :          Nama'], [$wTgl, 'Tanggal Lahir'], [$wKet, 'Keterangan']], $lh, $pad);
        $this->pdfCheckBreak($pdf, $h8);
        $x0 = $pdf->GetX();
        $y0 = $pdf->GetY();
        foreach ([[$wNo, '8', 'C'], [$wUraian, 'Pengikut :          Nama', 'L'], [$wTgl, 'Tanggal Lahir', 'C'], [$wKet, 'Keterangan', 'C']] as [$w, $t, $a]) {
            $x = $pdf->GetX();
            $pdf->Rect($x, $y0, $w, $h8);
            $pdf->SetXY($x + 1, $y0 + 1);
            $pdf->MultiCell($w - 2, $lh, $txt($t), 0, $a);
            $pdf->SetXY($x + $w, $y0);
        }
        $pdf->SetXY($x0, $y0 + $h8);
        $h8b = $lh * 2 + $pad;
        $this->pdfCheckBreak($pdf, $h8b);
        $x0 = $pdf->GetX();
        $y0 = $pdf->GetY();
        foreach ([[$wNo, '', 'C'], [$wUraian, "1.\n2.", 'L'], [$wTgl, '', 'C'], [$wKet, '', 'C']] as [$w, $t, $a]) {
            $x = $pdf->GetX();
            $pdf->Rect($x, $y0, $w, $h8b);
            $pdf->SetXY($x + 1, $y0 + 1);
            $pdf->MultiCell($w - 2, $lh, $txt($t), 0, $a);
            $pdf->SetXY($x + $w, $y0);
        }
        $pdf->SetXY($x0, $y0 + $h8b);

        $row('9', "Pembebanan Anggaran\na. Instansi\nb. Akun", "\na. " . $d['instansi'] . "\nb. " . $d['akun']);
        $row('10', 'Keterangan Lain-lain', ' ');
        $yAfterTable = $pdf->GetY();
        $pdf->Ln(3 * $scale);

        // ── Footer (blok kanan) ──
        // Baris footer duplikat gaya sel tabel (x sama). Bila sisa ruang di
        // bawah kurang, footer digeser ke atas secukupnya — TIDAK melewati
        // bawah tabel agar tidak menimpa baris 10. Kalau tetap tidak muat,
        // FPDF pindah halaman dan generatePdf() mengulang dengan skala lebih
        // rapat.
        $footerH = (24 + 14) * $scale; // 5 baris teks + ruang tanda tangan
        $overflow = ($pdf->GetY() + $footerH) - ($pdf->GetPageHeight() - 15);
        if ($overflow > 0) {
            $pdf->SetY(max($pdf->GetY() - $overflow, $yAfterTable));
        }
        $fLh = 6 * $scale;
        $signGap = 14 * $scale;
        $pdf->SetX(15 + $wNo + $wUraian);
        $pdf->Cell($wIsi, $fLh, $txt('Dikeluarkan di         : Bojonegoro'), 0, 1);
        $pdf->SetX(15 + $wNo + $wUraian);
        $pdf->Cell($wIsi, $fLh, $txt('Tanggal                  : ' . $d['tgl_dikeluarkan']), 0, 1);
        $pdf->Ln(2 * $scale);
        $pdf->SetX(15 + $wNo + $wUraian);
        $pdf->Cell($wIsi, $fLh, $txt('Kuasa Pengguna Anggaran'), 0, 1);
        $pdf->Ln($signGap);
        $pdf->SetX(15 + $wNo + $wUraian);
        $pdf->SetFont('Arial', 'U', 11);
        $pdf->Cell($wIsi, $fLh, $txt($d['kpa_nama_full']), 0, 1);
        $pdf->SetX(15 + $wNo + $wUraian);
        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell($wIsi, $fLh, $txt('NIP ' . $d['kpa_nip']), 0, 1);

        return $pdf;
    }

    // ── Helper FPDF ──

    private function pdfText(string $s): string
    {
        if (function_exists('kuitansi_pdf_text')) {
            return kuitansi_pdf_text($s);
        }
        $out = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s);
        return $out === false ? $s : $out;
    }

    /** Hitung jumlah baris wrap untuk lebar kolom tertentu (font aktif). */
    private function pdfNbLines(\FPDF $pdf, float $w, string $text): int
    {
        // MultiCell dipanggil dengan lebar w-2 dan FPDF membungkus teks pada
        // lebar sel minus 2 x cMargin (1 mm), jadi ruang efektif = w - 4.
        // Bila dihitung w - 2, baris bisa terlewat dan tinggi baris kurang.
        $maxW = $w - 4.0;
        if ($maxW <= 0) {
            return 1;
        }
        $spaceW = $pdf->GetStringWidth(' ');
        $lines = 0;
        foreach (explode("\n", $text) as $para) {
            if (trim($para) === '') {
                $lines++;
                continue;
            }
            $cur = 0.0;
            $extra = 0;
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $ww = $pdf->GetStringWidth($word);
                if ($cur > 0 && $cur + $spaceW + $ww > $maxW) {
                    $extra++;
                    $cur = $ww;
                } else {
                    $cur += ($cur > 0 ? $spaceW : 0) + $ww;
                }
            }
            $lines += $extra + 1;
        }
        return max(1, $lines);
    }

    /** @param array<int, array{0:float,1:string}> $cells */
    private function pdfRowHeight(\FPDF $pdf, array $cells, float $lh, float $pad = 2.0): float
    {
        $max = 1;
        foreach ($cells as [$w, $t]) {
            $max = max($max, $this->pdfNbLines($pdf, $w, $this->pdfText($t)));
        }
        return $max * $lh + $pad;
    }

    private function pdfCheckBreak(\FPDF $pdf, float $h): void
    {
        // Margin bawah 15mm (lihat SetAutoPageBreak(true, 15)).
        if ($pdf->GetY() + $h > $pdf->GetPageHeight() - 15) {
            $pdf->AddPage();
        }
    }

    private function safeName(string $nama): string
    {
        $safe = preg_replace('/[^A-Za-z0-9]+/', '_', trim($nama));
        $safe = trim((string) $safe, '_');
        return $safe !== '' ? $safe : 'Pegawai';
    }
}
