<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\KasBank;
use App\Models\Transaksi;

class KasBankController
{
    private KasBank $kasBankModel;
    private Transaksi $transaksiModel;

    public function __construct(KasBank $kasBankModel, Transaksi $transaksiModel)
    {
        $this->kasBankModel = $kasBankModel;
        $this->transaksiModel = $transaksiModel;
    }

    private function requireAdmin(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['is_admin'])) {
            $_SESSION['flash_message'] = 'Akses ditolak: Fitur Kas & Bank hanya untuk admin/bendahara';
            $_SESSION['flash_type'] = 'error';
            header('Location: ' . base_url('login'));
            exit;
        }
    }

    /**
     * Halaman Buku Pembantu Kas & Rekapitulasi UP/GU
     */
    public function index(): void
    {
        $this->requireAdmin();

        $bulan = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int) $_GET['bulan'] : (int) date('m');
        $tahun = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int) $_GET['tahun'] : (int) date('Y');

        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) date('m');
        }
        if ($tahun < 2000 || $tahun > 2100) {
            $tahun = (int) date('Y');
        }

        $ringkasan = $this->kasBankModel->getRingkasan($bulan, $tahun);
        $mutasiList = $this->kasBankModel->getByPeriode($bulan, $tahun);

        // Ambil daftar transaksi belanja diverifikasi yang BELUM diganti GU
        // (potensi GU berikutnya) di periode ini untuk rincian kartu & tabel.
        // Basis bulan & tanggal tampil = TANGGAL BAYAR (sama seperti BKU), dan
        // batas bawah mengikuti GU terakhir agar belanja yang sudah masuk GU
        // tidak terhitung lagi. Belanja dari dana TU dikecualikan.
        $batasBelanja = (string) ($ringkasan['batas_belanja'] ?? sprintf('%04d-%02d-01', $tahun, $bulan));
        $cutoff = (string) $ringkasan['cutoff'];
        $db = \Database::getConnection();
        $stmtTrx = $db->prepare("
            SELECT t.id, t.tanggal, t.tanggal_lunas_dibayar,
                COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal) AS tanggal_efektif,
                t.nomor_bukti, t.uraian, t.nama_penerima, t.nilai, s.nama_seksi
            FROM transaksi t
            INNER JOIN seksi s ON t.seksi_id = s.id
            WHERE t.status = 'diverifikasi'
              AND t.sumber_dana = 'UP'
              AND t.pengajuan_gu_id IS NULL
              AND t.pengajuan_tu_id IS NULL
              AND COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal) >= :batas
              AND COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal) <= :cutoff
            ORDER BY tanggal_efektif ASC, t.id ASC
        ");
        $stmtTrx->execute([':batas' => $batasBelanja, ':cutoff' => $cutoff]);
        $belanjaList = $stmtTrx->fetchAll(\PDO::FETCH_ASSOC);

        $pageTitle = 'Kas & Bank (UP/GU)';
        $activePage = 'kas_bank';
        // Topbar memakai breadcrumb agar tidak mengulang judul halaman yang sama.
        $pageBreadcrumb = [
            ['label' => 'Monitoring Anggaran', 'url' => base_url()],
            ['label' => 'Kas & Bank (UP/GU)', 'url' => null],
        ];
        $viewFile = __DIR__ . '/../../views/kas_bank/index.php';

        include __DIR__ . '/../../views/layout.php';
    }

    /**
     * Simpan mutasi penerimaan kas baru
     */
    public function store(): void
    {
        $this->requireAdmin();

        $tanggal     = trim($_POST['tanggal'] ?? '');
        $jenis       = trim($_POST['jenis'] ?? 'gu');
        $status      = in_array($_POST['status'] ?? '', ['menunggu_cair', 'cair'], true) ? $_POST['status'] : ($jenis === 'gu' ? 'menunggu_cair' : 'cair');
        $nomorBukti  = trim($_POST['nomor_bukti'] ?? '');
        $keterangan  = trim($_POST['keterangan'] ?? '');
        $nominalRaw  = str_replace(['.', ','], ['', '.'], $_POST['nominal'] ?? '0');
        $nominal     = (float) $nominalRaw;
        $tanggalCair = !empty($_POST['tanggal_cair']) ? trim($_POST['tanggal_cair']) : ($status === 'cair' ? $tanggal : null);
        $arah        = in_array($_POST['arah'] ?? '', ['masuk', 'keluar'], true) ? $_POST['arah'] : 'masuk';
        $jenisDana   = in_array($_POST['jenis_dana'] ?? '', ['UP_GU', 'TU'], true) ? $_POST['jenis_dana'] : 'UP_GU';
        $userId      = (int) ($_SESSION['user_id'] ?? 1);

        if (empty($tanggal) || !strtotime($tanggal)) {
            $this->redirectWithMessage(base_url('kas-bank'), 'error', 'Tanggal mutasi tidak valid');
            return;
        }

        if (empty($keterangan)) {
            $this->redirectWithMessage(base_url('kas-bank'), 'error', 'Keterangan mutasi wajib diisi');
            return;
        }

        if ($nominal <= 0) {
            $this->redirectWithMessage(base_url('kas-bank'), 'error', 'Nominal mutasi harus lebih besar dari 0');
            return;
        }

        try {
            $this->kasBankModel->create($tanggal, $jenis, $nomorBukti, $keterangan, $nominal, $userId, $status, $tanggalCair, $arah, $jenisDana);
            $this->redirectWithMessage(base_url('kas-bank?bulan=' . date('n', strtotime($tanggal)) . '&tahun=' . date('Y', strtotime($tanggal))), 'success', 'Mutasi kas berhasil disimpan');
        } catch (\RuntimeException $e) {
            // Guard plafon UP/GU: pesannya sudah lengkap dan actionable.
            $this->redirectWithMessage(base_url('kas-bank'), 'error', $e->getMessage());
        } catch (\Throwable $e) {
            $this->redirectWithMessage(base_url('kas-bank'), 'error', 'Gagal menyimpan mutasi kas: ' . $e->getMessage());
        }
    }

    /**
     * Tandai mutasi GU sebagai sudah cair
     */
    public function cairkan(int $id): void
    {
        $this->requireAdmin();

        $record = $this->kasBankModel->getById($id);
        if (!$record) {
            $this->redirectWithMessage(base_url('kas-bank'), 'error', 'Data mutasi tidak ditemukan');
            return;
        }

        $tanggalCair = !empty($_POST['tanggal_cair']) ? trim($_POST['tanggal_cair']) : date('Y-m-d');

        $bulan = $record['bulan'];
        $tahun = $record['tahun'];

        try {
            $ok = $this->kasBankModel->tandaiCair($id, $tanggalCair);
        } catch (\RuntimeException $e) {
            // Guard plafon UP/GU saat pengajuan GU benar-benar dicairkan.
            $this->redirectWithMessage(base_url("kas-bank?bulan={$bulan}&tahun={$tahun}"), 'error', $e->getMessage());
            return;
        }

        $this->redirectWithMessage(
            base_url("kas-bank?bulan={$bulan}&tahun={$tahun}"),
            $ok ? 'success' : 'error',
            $ok ? 'Dana GU berhasil ditandai cair dan saldo kas telah diperbarui' : 'Gagal mengubah status pencairan'
        );
    }

    /**
     * Update catatan mutasi kas
     */
    public function update(int $id): void
    {
        $this->requireAdmin();

        $tanggal     = trim($_POST['tanggal'] ?? '');
        $jenis       = trim($_POST['jenis'] ?? 'gu');
        $status      = in_array($_POST['status'] ?? '', ['menunggu_cair', 'cair'], true) ? $_POST['status'] : 'cair';
        $nomorBukti  = trim($_POST['nomor_bukti'] ?? '');
        $keterangan  = trim($_POST['keterangan'] ?? '');
        $nominalRaw  = str_replace(['.', ','], ['', '.'], $_POST['nominal'] ?? '0');
        $nominal     = (float) $nominalRaw;
        $tanggalCair = !empty($_POST['tanggal_cair']) ? trim($_POST['tanggal_cair']) : ($status === 'cair' ? $tanggal : null);

        // Arah & kantong dana dipertahankan bila form tidak mengirimkannya.
        $existing   = $this->kasBankModel->getById($id);
        $arah       = in_array($_POST['arah'] ?? '', ['masuk', 'keluar'], true)
            ? $_POST['arah']
            : ($existing['arah'] ?? 'masuk');
        $jenisDana  = in_array($_POST['jenis_dana'] ?? '', ['UP_GU', 'TU'], true)
            ? $_POST['jenis_dana']
            : ($existing['jenis_dana'] ?? 'UP_GU');

        if (empty($tanggal) || empty($keterangan) || $nominal <= 0) {
            $this->redirectWithMessage(base_url('kas-bank'), 'error', 'Data mutasi tidak lengkap');
            return;
        }

        try {
            $ok = $this->kasBankModel->update($id, $tanggal, $jenis, $nomorBukti, $keterangan, $nominal, $status, $tanggalCair, $arah, $jenisDana);
            $this->redirectWithMessage(
                base_url('kas-bank?bulan=' . date('n', strtotime($tanggal)) . '&tahun=' . date('Y', strtotime($tanggal))),
                $ok ? 'success' : 'error',
                $ok ? 'Mutasi kas berhasil diperbarui' : 'Gagal memperbarui mutasi kas'
            );
        } catch (\RuntimeException $e) {
            // Guard plafon UP/GU: pesannya sudah lengkap dan actionable.
            $this->redirectWithMessage(base_url('kas-bank'), 'error', $e->getMessage());
        }
    }

    /**
     * Ubah plafon UP/GU tahun anggaran yang sedang dilihat.
     */
    public function updatePlafon(): void
    {
        $this->requireAdmin();

        $tahun   = (int) ($_POST['tahun'] ?? 0);
        $nominal = (float) str_replace(['.', ','], ['', '.'], $_POST['nominal'] ?? '0');

        if ($tahun < 2000 || $tahun > 2100) {
            $this->redirectWithMessage(base_url('kas-bank'), 'error', 'Tahun anggaran tidak valid');
            return;
        }

        if ($nominal <= 0) {
            $this->redirectWithMessage(base_url("kas-bank?tahun={$tahun}"), 'error', 'Plafon harus lebih besar dari 0');
            return;
        }

        $ok = $this->kasBankModel->setPlafonUp($tahun, $nominal);
        $this->redirectWithMessage(
            base_url("kas-bank?tahun={$tahun}"),
            $ok ? 'success' : 'error',
            $ok
                ? 'Plafon UP/GU tahun ' . $tahun . ' disimpan: Rp ' . number_format($nominal, 0, ',', '.')
                : 'Gagal menyimpan plafon UP/GU'
        );
    }

    /**
     * Hapus mutasi kas
     */
    public function delete(int $id): void
    {
        $this->requireAdmin();

        $record = $this->kasBankModel->getById($id);
        if (!$record) {
            $this->redirectWithMessage(base_url('kas-bank'), 'error', 'Data mutasi tidak ditemukan');
            return;
        }

        $bulan = $record['bulan'];
        $tahun = $record['tahun'];
        $ok = $this->kasBankModel->delete($id);

        $this->redirectWithMessage(
            base_url("kas-bank?bulan={$bulan}&tahun={$tahun}"),
            $ok ? 'success' : 'error',
            $ok ? 'Mutasi kas berhasil dihapus' : 'Gagal menghapus mutasi kas'
        );
    }

    private function redirectWithMessage(string $url, string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
        header('Location: ' . $url);
        exit;
    }
}
