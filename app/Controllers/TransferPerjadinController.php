<?php

declare(strict_types=1);

namespace App\Controllers;

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/database_surat_tugas.php';
require_once __DIR__ . '/../../config/helpers.php';

use App\Models\Seksi;
use App\Models\TransferPerjadin;
use App\Services\BankJatimTransferService;
use App\Services\TransferPerjadinExportService;

/**
 * Modul Transfer Perjalanan Dinas (admin/bendahara only) — berbasis TRANSAKSI.
 *
 * Alur:
 *   /transfer-perjadin          → index()  : daftar transaksi BELUM dikonfigurasi +
 *                                            input Transfer Ke & Potongan (massal) +
 *                                            daftar konfigurasi tersimpan
 *   /transfer-perjadin/save     → save()   : simpan konfigurasi bernama / batch (POST)
 *   /transfer-perjadin/export   → export() : unduh Excel per batch (?batch_id=) :
 *                                            Detail + Rekap pivot
 *   /transfer-perjadin/delete/{id} → delete(): hapus batch konfigurasi; transaksinya
 *                                            kembali ke daftar belum dikonfigurasi (POST)
 *
 * Penerimaan (gross) = transaksi.nilai. Penerimaan bersih = nilai - potongan.
 */
class TransferPerjadinController
{
    private TransferPerjadin $model;
    private Seksi $seksiModel;

    public function __construct(TransferPerjadin $model, Seksi $seksiModel)
    {
        $this->model = $model;
        $this->seksiModel = $seksiModel;
    }

    // ──────────────────────────────────────────────────────────
    // GUARD
    // ──────────────────────────────────────────────────────────

    private function requireAdmin(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['is_admin'])) {
            $_SESSION['flash_message'] = 'Akses ditolak: fitur Transfer Perjalanan Dinas hanya untuk admin/bendahara.';
            $_SESSION['flash_type'] = 'error';
            header('Location: ' . base_url('login'));
            exit;
        }
    }

    // ──────────────────────────────────────────────────────────
    // INDEX
    // ──────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->requireAdmin();

        $tahun = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int) $_GET['tahun'] : (int) date('Y');
        $inputDari = isset($_GET['input_dari']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['input_dari'])) ? trim((string) $_GET['input_dari']) : null;
        $inputSampai = isset($_GET['input_sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['input_sampai'])) ? trim((string) $_GET['input_sampai']) : null;
        $seksiId = isset($_GET['seksi_id']) && $_GET['seksi_id'] !== '' ? (int) $_GET['seksi_id'] : null;
        $q = trim((string) ($_GET['q'] ?? ''));

        $transaksiList = $this->model->getTransaksiPerjadin($tahun, $inputDari, $inputSampai, $seksiId, $q);
        $configMap = $this->model->getConfigMap();
        $batches = $this->model->getBatches();

        // Pagination tabel "Konfigurasi Tersimpan" (filter dipertahankan pada link halaman).
        $batchPerPage = 10;
        $batchPage = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
        $batchTotal = count($batches);
        $batchTotalPages = max(1, (int) ceil($batchTotal / $batchPerPage));
        if ($batchPage > $batchTotalPages) {
            $batchPage = $batchTotalPages;
        }
        $batchOffset = ($batchPage - 1) * $batchPerPage;
        $batches = array_slice($batches, $batchOffset, $batchPerPage);

        // Peringatan "sudah SPJ GU" per konfigurasi tersimpan. Baris tersebut
        // akan dilewati saat unduh agar tidak dibayar dua kali; peringatan
        // ditampilkan sebelum pengguna mengunduh.
        $batchTransaksiIds = [];
        $allBatchTrxIds    = [];
        foreach ($batches as $b) {
            $bid = (int) $b['id'];
            $ids = array_map(
                static fn(array $r): int => (int) $r['id'],
                $this->model->getBatchTransaksi($bid)
            );
            $batchTransaksiIds[$bid] = $ids;
            $allBatchTrxIds = array_merge($allBatchTrxIds, $ids);
        }
        $guMapIndex = $allBatchTrxIds !== [] ? $this->model->getGuTransaksiMap($allBatchTrxIds) : [];
        $guPerBatch = [];
        foreach ($batchTransaksiIds as $bid => $ids) {
            $guPerBatch[$bid] = array_intersect_key($guMapIndex, array_flip($ids));
        }

        $batchQuery = array_filter([
            'tahun' => (string) $tahun,
            'input_dari' => (string) ($inputDari ?? ''),
            'input_sampai' => (string) ($inputSampai ?? ''),
            'seksi_id' => $seksiId !== null ? (string) $seksiId : '',
            'q' => $q,
        ], static fn ($v) => $v !== '');
        $batchPaginationBase = base_url('transfer-perjadin');
        if ($batchQuery !== []) {
            $batchPaginationBase .= '?' . http_build_query($batchQuery) . '&';
        }

        $batchPagination = [
            'page' => $batchPage,
            'perPage' => $batchPerPage,
            'total' => $batchTotal,
            'totalPages' => $batchTotalPages,
            'baseUrl' => rtrim($batchPaginationBase, '&'),
        ];

        // Saran "Transfer Ke" dibatasi ke pegawai peserta Surat Tugas pada transaksi tsb.
        [$stIdByTransaksi, $namaListBySt] = $this->buildTransferKeLists($transaksiList);

        $seksiList = $this->seksiModel->getAll();

        $pageTitle = 'Transfer Perjalanan Dinas';
        $activePage = 'transfer_perjadin';
        $viewFile = __DIR__ . '/../../views/transfer_perjadin/index.php';
        include __DIR__ . '/../../views/layout.php';
    }

    // ──────────────────────────────────────────────────────────
    // SHOW / RINCIAN (read-only)
    // ──────────────────────────────────────────────────────────

    /**
     * Rincian konfigurasi transfer yang sudah tersimpan — hanya untuk dilihat,
     * bukan aksi transfer ulang. Baris dikelompokkan per penerima transfer
     * (Transfer Ke) beserta subtotal, dan baris yang sudah masuk SPJ GU
     * ditandai karena akan dilewati saat unduh.
     */
    public function show(int $batchId): void
    {
        $this->requireAdmin();

        $batch = $this->model->getBatch($batchId);
        if ($batch === null) {
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Konfigurasi tidak ditemukan.');
            return;
        }

        $rows  = $this->model->getBatchTransaksi($batchId);
        $guMap = $this->model->getGuTransaksiMap(
            array_map(static fn(array $r): int => (int) $r['id'], $rows)
        );
        ['groups' => $groups, 'totals' => $totals] = $this->buildRincianGroups($rows);

        $pageTitle  = 'Rincian Transfer — ' . $batch['nama'];
        $activePage = 'transfer_perjadin';
        $viewFile   = __DIR__ . '/../../views/transfer_perjadin/show.php';
        include __DIR__ . '/../../views/layout.php';
    }

    /**
     * Kelompokkan baris konfigurasi per Transfer Ke beserta subtotalnya
     * untuk halaman rincian (read-only).
     *
     * @param array<int, array<string, mixed>> $rows hasil TransferPerjadin::getBatchTransaksi()
     * @return array{groups: array<string, array<string, mixed>>, totals: array{jml:int, nilai:float, potongan:float, bersih:float}}
     */
    private function buildRincianGroups(array $rows): array
    {
        $groups = [];
        $totals = ['jml' => 0, 'nilai' => 0.0, 'potongan' => 0.0, 'bersih' => 0.0];
        foreach ($rows as $r) {
            $label = trim((string) ($r['transfer_ke'] ?? ''));
            if ($label === '') {
                $label = '(Belum ditentukan)';
            }
            $key = TransferPerjadinExportService::normNama($label);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'label' => $label, 'jml' => 0, 'nilai' => 0.0,
                    'potongan' => 0.0, 'bersih' => 0.0, 'rows' => [],
                ];
            }

            $nilai    = (float) ($r['nilai'] ?? 0);
            $potongan = (float) ($r['potongan'] ?? 0);
            $groups[$key]['jml']++;
            $groups[$key]['nilai']    += $nilai;
            $groups[$key]['potongan'] += $potongan;
            $groups[$key]['bersih']   += $nilai - $potongan;
            $groups[$key]['rows'][]    = $r;

            $totals['jml']++;
            $totals['nilai']    += $nilai;
            $totals['potongan'] += $potongan;
            $totals['bersih']   += $nilai - $potongan;
        }

        // Urutkan per penerima; penerima kosong diletakkan paling akhir.
        uksort($groups, 'strcmp');
        $emptyKey = TransferPerjadinExportService::normNama('(Belum ditentukan)');
        if (isset($groups[$emptyKey])) {
            $empty = $groups[$emptyKey];
            unset($groups[$emptyKey]);
            $groups[$emptyKey] = $empty;
        }

        return ['groups' => $groups, 'totals' => $totals];
    }

    // ──────────────────────────────────────────────────────────
    // SAVE
    // ──────────────────────────────────────────────────────────

    public function save(): void
    {
        $this->requireAdmin();

        $transferKeInput = $_POST['transfer_ke'] ?? [];
        $potonganInput = $_POST['potongan'] ?? [];
        $potonganBedaInput = $_POST['potongan_beda'] ?? [];
        $pilihStInput = $_POST['pilih_st'] ?? [];
        $stItemsInput = $_POST['st_items'] ?? [];
        if (!is_array($transferKeInput)) {
            $transferKeInput = [];
        }
        if (!is_array($potonganInput)) {
            $potonganInput = [];
        }
        if (!is_array($potonganBedaInput)) {
            $potonganBedaInput = [];
        }
        if (!is_array($pilihStInput)) {
            $pilihStInput = [];
        }
        if (!is_array($stItemsInput)) {
            $stItemsInput = [];
        }

        // Hanya transaksi pada Surat Tugas (grup) yang dicentang yang diproses.
        $ids = [];
        foreach ($pilihStInput as $groupKey => $v) {
            if ($v === '' || $v === '0' || $v === null || $v === false) {
                continue;
            }
            foreach (explode(',', (string) ($stItemsInput[$groupKey] ?? '')) as $id) {
                $id = (int) trim($id);
                if ($id > 0) {
                    $ids[$id] = true;
                }
            }
        }
        $ids = array_keys($ids);
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $namaBatch = trim((string) ($_POST['nama_konfigurasi'] ?? ''));

        $rows = [];
        foreach ($ids as $id) {
            $rows[$id] = [
                'transfer_ke' => trim((string) ($transferKeInput[$id] ?? '')),
                'potongan' => $this->parseRupiah($potonganInput[$id] ?? 0),
            ];
        }

        if ($rows === []) {
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'info', 'Pilih minimal satu Surat Tugas yang akan dikonfigurasi transfernya.');
        }

        $adaIsi = false;
        foreach ($rows as $cfg) {
            if (trim((string) $cfg['transfer_ke']) !== '' || (float) $cfg['potongan'] > 0) {
                $adaIsi = true;
                break;
            }
        }
        if (!$adaIsi) {
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'info', 'Tidak ada yang disimpan: isi Transfer Ke atau Potongan terlebih dahulu.');
        }
        if ($namaBatch === '') {
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Isi Nama Konfigurasi terlebih dahulu sebelum menyimpan.');
        }
        if (mb_strlen($namaBatch) > 150) {
            $namaBatch = mb_substr($namaBatch, 0, 150);
        }

        // Baris yang sengaja dibedakan (termasuk potongan 0) tidak boleh ditimpa acuan.
        $potBedaIds = [];
        foreach ($ids as $id) {
            if (!empty($potonganBedaInput[$id])) {
                $potBedaIds[(int) $id] = true;
            }
        }

        // Resolusi Surat Tugas tiap transaksi, lalu validasi & propagasi per ST.
        [$stByTrx, $participants] = $this->resolveStContext($rows);
        $diabaikan = $this->filterInvalidTransferKe($rows, $stByTrx, $participants);
        $propagated = $this->propagateWithinSt($rows, $stByTrx, $potBedaIds);

        // Pengaman pembayaran dobel: belanja yang sudah masuk SPJ GU sudah
        // dibayar lebih dulu, jadi tidak boleh ikut ditransfer lagi.
        $dilewatiGu = [];
        foreach ($this->model->getGuTransaksiMap(array_keys($rows)) as $trxId => $info) {
            if (!isset($rows[$trxId]) || trim((string) $rows[$trxId]['transfer_ke']) === '') {
                continue;
            }
            unset($rows[$trxId]);
            $dilewatiGu[] = ($info['nama'] !== '' ? $info['nama'] : 'Trx #' . $trxId)
                . ' — ' . $info['nomor'] . ' (' . $info['status'] . ')';
        }

        if ($dilewatiGu !== []) {
            $masihAda = false;
            foreach ($rows as $cfg) {
                if (trim((string) $cfg['transfer_ke']) !== '' || (float) $cfg['potongan'] > 0) {
                    $masihAda = true;
                    break;
                }
            }
            if (!$masihAda) {
                $this->redirectWithMessage(
                    base_url('transfer-perjadin'),
                    'error',
                    'Tidak ada yang disimpan. Semua baris yang dipilih sudah masuk SPJ GU dan kemungkinan sudah dibayar: '
                    . implode('; ', $dilewatiGu) . '.'
                );
            }
        }

        try {
            try {
                $batchId = $this->model->createBatch($namaBatch, $userId);
            } catch (\PDOException $e) {
                if (($e->getCode() ?? '') === '23000') {
                    $this->redirectWithMessage(
                        base_url('transfer-perjadin'),
                        'error',
                        'Nama konfigurasi "' . $namaBatch . '" sudah dipakai. Gunakan nama lain.'
                    );
                }
                throw $e;
            }
            $saved = $this->model->saveBulk($rows, $userId, $batchId);
            $message = 'Konfigurasi "' . $namaBatch . '" tersimpan (' . $saved . ' transaksi). Silakan unduh pada daftar konfigurasi tersimpan.';
            if ($propagated > 0) {
                $message .= ' ' . $propagated . ' baris lain otomatis disamakan (Transfer Ke per Surat Tugas, Potongan per grup Transfer Ke).';
            }
            if ($diabaikan > 0) {
                $message .= ' ' . $diabaikan . ' nama Transfer Ke diabaikan karena bukan pegawai pada Surat Tugas transaksi tersebut.';
            }
            if ($dilewatiGu !== []) {
                $message .= ' ' . count($dilewatiGu) . ' baris DILEWATI karena sudah masuk SPJ GU (kemungkinan sudah dibayar): '
                    . implode('; ', $dilewatiGu) . '. Periksa mutasi rekening sebelum mentransfer ulang.';
            }
            $this->redirectWithMessage(
                base_url('transfer-perjadin'),
                ($diabaikan > 0 || $dilewatiGu !== []) ? 'info' : 'success',
                $message
            );
        } catch (\Throwable $e) {
            error_log('TransferPerjadinController::save error: ' . $e->getMessage());
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Gagal menyimpan konfigurasi transfer.');
        }
    }

    // ──────────────────────────────────────────────────────────
    // EXPORT
    // ──────────────────────────────────────────────────────────

    public function export(): void
    {
        $this->requireAdmin();

        $batchId = isset($_GET['batch_id']) ? (int) $_GET['batch_id'] : 0;
        if ($batchId <= 0) {
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Pilih konfigurasi yang akan diunduh pada daftar konfigurasi tersimpan.');
            return;
        }

        $batch = $this->model->getBatch($batchId);
        if ($batch === null) {
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Konfigurasi tidak ditemukan.');
            return;
        }

        // Baris yang sudah masuk SPJ GU tidak boleh ditransfer ulang, tetapi
        // unduhan tetap dilanjutkan: baris tersebut dikeluarkan dari file dan
        // hanya dilaporkan sebagai catatan (di halaman + sheet "Catatan").
        $guRows = $this->barisSudahSpjGu($batchId);
        $rows = $this->getBatchExportRows($batchId, array_keys($guRows));

        if ($rows === [] && $guRows === []) {
            $this->redirectWithMessage(
                base_url('transfer-perjadin'),
                'error',
                'Konfigurasi "' . $batch['nama'] . '" belum berisi transaksi.'
            );
            return;
        }

        $filename = 'Transfer_Perjalanan_Dinas_'
            . TransferPerjadinExportService::safeFilename((string) $batch['nama'])
            . '_' . date('Ymd_His') . '.xlsx';
        try {
            (new TransferPerjadinExportService())->download($rows, $filename, $guRows);
        } catch (\Throwable $e) {
            error_log('TransferPerjadinController::export error: ' . $e->getMessage());
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Gagal membuat file Excel. Silakan coba lagi.');
        }
    }

    // ──────────────────────────────────────────────────────────
    // EXPORT BANK JATIM (CSV)
    // ──────────────────────────────────────────────────────────

    public function exportBankJatim(): void
    {
        $this->requireAdmin();

        $batchId = isset($_GET['batch_id']) ? (int) $_GET['batch_id'] : 0;
        if ($batchId <= 0) {
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Pilih konfigurasi yang akan diunduh pada daftar konfigurasi tersimpan.');
            return;
        }

        $batch = $this->model->getBatch($batchId);
        if ($batch === null) {
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Konfigurasi tidak ditemukan.');
            return;
        }

        // Sama seperti Excel: baris yang sudah SPJ GU dilewati, unduhan tetap
        // jalan. CSV Bank Jatim tidak boleh diberi komentar tambahan, jadi
        // pemberitahuannya lewat pesan halaman (flash).
        $guRows = $this->barisSudahSpjGu($batchId);
        $rows = $this->getBatchExportRows($batchId, array_keys($guRows));
        if ($rows === []) {
            $this->redirectWithMessage(
                base_url('transfer-perjadin'),
                'error',
                $guRows !== []
                    ? 'Semua transaksi pada konfigurasi "' . $batch['nama'] . '" sudah masuk SPJ GU, jadi tidak ada baris yang bisa ditransfer.'
                    : 'Konfigurasi "' . $batch['nama'] . '" belum berisi transaksi.'
            );
            return;
        }

        if ($guRows !== []) {
            $_SESSION['flash_message'] = $this->pesanLewatiUnduh($guRows);
            $_SESSION['flash_type'] = 'warning';
        }

        $config = require __DIR__ . '/../../config/bank_jatim.php';
        try {
            (new BankJatimTransferService($config))->download($rows, (string) $batch['nama']);
        } catch (\Throwable $e) {
            error_log('TransferPerjadinController::exportBankJatim error: ' . $e->getMessage());
            $message = $e instanceof \RuntimeException
                ? $e->getMessage()
                : 'Gagal membuat CSV Bank Jatim. Silakan coba lagi.';
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', $message);
        }
    }

    // ──────────────────────────────────────────────────────────
    // DELETE
    // ──────────────────────────────────────────────────────────

    public function delete(int $batchId): void
    {
        $this->requireAdmin();

        $batch = $batchId > 0 ? $this->model->getBatch($batchId) : null;
        if ($batch === null) {
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Konfigurasi tidak ditemukan.');
        }

        try {
            $restored = $this->model->deleteBatch($batchId);
            $this->redirectWithMessage(
                base_url('transfer-perjadin'),
                'success',
                'Konfigurasi "' . $batch['nama'] . '" dihapus. '
                . ($restored > 0
                    ? $restored . ' transaksi kembali ke daftar perjalanan dinas yang belum dikonfigurasi.'
                    : 'Tidak ada transaksi yang terhubung pada konfigurasi tersebut.')
            );
        } catch (\Throwable $e) {
            error_log('TransferPerjadinController::delete error: ' . $e->getMessage());
            $this->redirectWithMessage(base_url('transfer-perjadin'), 'error', 'Gagal menghapus konfigurasi transfer.');
        }
    }

    // ──────────────────────────────────────────────────────────
    // HELPERS
    // ──────────────────────────────────────────────────────────

    /**
     * @return array<int, array{uraian:string,nama:string,nilai:float,transfer_ke:string,potongan:float,pegawai_nip:string}>
     */
    /**
     * Baris dalam konfigurasi tersimpan yang sudah masuk SPJ GU.
     *
     * Diperiksa lagi saat unduh karena GU bisa dibuat setelah konfigurasi
     * disimpan; mengunduh file berarti siap dieksekusi di bank.
     *
     * @return array<int, array{nama:string, nomor:string, status:string}>
     */
    private function barisSudahSpjGu(int $batchId): array
    {
        $ids = array_map(
            static fn(array $r): int => (int) $r['id'],
            $this->model->getBatchTransaksi($batchId)
        );
        return $this->model->getGuTransaksiMap($ids);
    }

    /**
     * Pesan ringkas untuk baris yang dilewati karena sudah masuk SPJ GU.
     * Detail lengkap tetap ditampilkan pada peringatan di daftar konfigurasi
     * dan (untuk Excel) pada sheet "Catatan".
     *
     * @param array<int, array{nama:string, nomor:string, status:string}> $guRows
     */
    private function pesanLewatiUnduh(array $guRows): string
    {
        $nama = [];
        foreach ($guRows as $id => $info) {
            $namaInfo = trim((string) ($info['nama'] ?? ''));
            $nama[] = $namaInfo !== '' ? $namaInfo : 'Trx #' . $id;
        }
        $contoh = array_slice($nama, 0, 5);
        return 'Unduhan dilanjutkan tanpa ' . count($guRows) . ' baris yang sudah masuk SPJ GU: '
            . implode(', ', $contoh)
            . (count($nama) > count($contoh) ? ', dll.' : '')
            . ' (tidak ikut ditransfer agar tidak terjadi pembayaran ganda).';
    }

    private function getBatchExportRows(int $batchId, array $excludeIds = []): array
    {
        $exclude = array_flip(array_map('intval', $excludeIds));
        $configured = $this->model->getBatchTransaksi($batchId);
        $rows = [];
        foreach ($configured as $c) {
            if (isset($exclude[(int) ($c['id'] ?? 0)])) {
                continue;
            }
            $rows[] = [
                'uraian' => (string) ($c['uraian'] ?? ''),
                'nama' => (string) ($c['nama_penerima'] ?? ''),
                'nilai' => (float) ($c['nilai'] ?? 0),
                'transfer_ke' => (string) ($c['transfer_ke'] ?? ''),
                'potongan' => (float) ($c['potongan'] ?? 0),
                'pegawai_nip' => (string) ($c['pegawai_nip'] ?? ''),
            ];
        }
        return $rows;
    }

    private function parseRupiah($value): float
    {
        if (is_float($value) || is_int($value)) {
            return (float) $value;
        }
        $s = trim((string) $value);
        if ($s === '') {
            return 0.0;
        }
        $s = preg_replace('/[^0-9,.\-]/', '', $s) ?? '';
        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (str_contains($s, ',')) {
            $s = str_replace(',', '.', $s);
        } elseif (str_contains($s, '.')) {
            if (preg_match('/\.\d{3}(\D|$)/', $s)) {
                $s = str_replace('.', '', $s);
            }
        }
        return max(0.0, (float) $s);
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

    /**
     * Bangun peta id-transaksi => id Surat Tugas dan id-ST => daftar nama peserta.
     *
     * @return array{0: array<int,int>, 1: array<int, string[]>}
     */
    private function buildTransferKeLists(array $transaksiList): array
    {
        $stIds = [];
        $nomors = [];
        foreach ($transaksiList as $t) {
            $rid = (int) ($t['surat_tugas_ref_id'] ?? 0);
            if ($rid > 0) {
                $stIds[$rid] = true;
                continue;
            }
            $n = trim((string) ($t['nomor_surat_tugas'] ?? ''));
            if ($n !== '') {
                $nomors[$n] = true;
            }
        }

        $nomorToSt = $this->model->resolveSuratTugasIdsByNomor(array_keys($nomors));

        $stIdByTransaksi = [];
        foreach ($transaksiList as $t) {
            $tid = (int) $t['id'];
            $rid = (int) ($t['surat_tugas_ref_id'] ?? 0);
            if ($rid <= 0) {
                $n = trim((string) ($t['nomor_surat_tugas'] ?? ''));
                $rid = (int) ($nomorToSt[$n] ?? 0);
            }
            $stIdByTransaksi[$tid] = $rid;
            if ($rid > 0) {
                $stIds[$rid] = true;
            }
        }

        $participants = $this->model->getPegawaiNamesBySuratTugas(array_keys($stIds));

        $sets = [];
        foreach ($participants as $st => $names) {
            foreach ($names as $n) {
                $sets[(int) $st][$n] = true;
            }
        }
        // Pastikan penerima transaksi sendiri tetap muncul (mis. ST belum punya peserta).
        foreach ($transaksiList as $t) {
            $tid = (int) $t['id'];
            $st = $stIdByTransaksi[$tid] ?? 0;
            $nama = trim((string) ($t['nama_penerima'] ?? ''));
            if ($nama !== '') {
                $sets[$st][$nama] = true;
            }
        }

        $namaListBySt = [];
        foreach ($sets as $st => $set) {
            $list = array_keys($set);
            sort($list, SORT_NATURAL | SORT_FLAG_CASE);
            $namaListBySt[(int) $st] = $list;
        }

        return [$stIdByTransaksi, $namaListBySt];
    }

    /**
     * Resolusi Surat Tugas per transaksi + daftar peserta per ST.
     *
     * @param array<int, array{transfer_ke:string, potongan:float}> $rows
     * @return array{0: array<int,int>, 1: array<int, string[]>}
     */
    private function resolveStContext(array $rows): array
    {
        $refs = $this->model->getTransaksiStRefs(array_keys($rows));

        $nomors = [];
        foreach ($refs as $r) {
            if ($r['ref'] <= 0 && $r['nomor'] !== '') {
                $nomors[$r['nomor']] = true;
            }
        }
        $nomorToSt = $this->model->resolveSuratTugasIdsByNomor(array_keys($nomors));

        $stByTrx = [];
        $stIds = [];
        foreach ($refs as $id => $r) {
            $st = $r['ref'] > 0 ? $r['ref'] : (int) ($nomorToSt[$r['nomor']] ?? 0);
            $stByTrx[(int) $id] = $st;
            if ($st > 0) {
                $stIds[$st] = true;
            }
        }

        $participants = $this->model->getPegawaiNamesBySuratTugas(array_keys($stIds));

        return [$stByTrx, $participants];
    }

    /**
     * Kosongkan transfer_ke yang bukan pegawai pada ST transaksi bersangkutan.
     * Bila ST tidak punya data peserta, nilai dibiarkan (tidak dapat divalidasi).
     *
     * @param array<int, array{transfer_ke:string, potongan:float}> $rows
     * @param array<int,int> $stByTrx
     * @param array<int, string[]> $participants
     * @return int jumlah yang diabaikan
     */
    private function filterInvalidTransferKe(array &$rows, array $stByTrx, array $participants): int
    {
        $cleared = 0;
        foreach ($rows as $id => $cfg) {
            $ke = trim((string) $cfg['transfer_ke']);
            if ($ke === '') {
                continue;
            }
            $names = $participants[$stByTrx[(int) $id] ?? 0] ?? [];
            if ($names === []) {
                continue;
            }
            $allowed = [];
            foreach ($names as $n) {
                $allowed[$this->normNama($n)] = true;
            }
            if (!isset($allowed[$this->normNama($ke)])) {
                $rows[$id]['transfer_ke'] = '';
                $cleared++;
            }
        }
        return $cleared;
    }

    /**
     * Penyebaran nilai acuan saat menyimpan:
     *  - Transfer Ke : satu acuan per Surat Tugas (menyebar ke seluruh baris ST).
     *  - Potongan    : satu acuan per grup Transfer Ke di dalam ST, sehingga tiap
     *                  penerima transfer boleh punya potongan berbeda. Baris yang
     *                  ditandai "beda" ($potBedaIds) mempertahankan nilainya
     *                  sendiri, termasuk bila nilainya 0.
     * Hanya baris yang masih kosong (transfer_ke kosong / potongan <= 0) yang diisi.
     *
     * @param array<int, array{transfer_ke:string, potongan:float}> $rows
     * @param array<int,int> $stByTrx
     * @param array<int,bool> $potBedaIds
     * @return int jumlah baris yang diisi otomatis
     */
    private function propagateWithinSt(array &$rows, array $stByTrx, array $potBedaIds = []): int
    {
        $groups = [];
        foreach ($rows as $id => $cfg) {
            $st = $stByTrx[(int) $id] ?? 0;
            if ($st > 0) {
                $groups[$st][] = (int) $id;
            }
        }

        $filled = 0;
        foreach ($groups as $ids) {
            // 1) Transfer Ke — acuan berlaku untuk seluruh ST.
            $sourceKe = '';
            foreach ($ids as $id) {
                if (trim((string) $rows[$id]['transfer_ke']) !== '') {
                    $sourceKe = trim((string) $rows[$id]['transfer_ke']);
                    break;
                }
            }
            if ($sourceKe !== '') {
                foreach ($ids as $id) {
                    if (trim((string) $rows[$id]['transfer_ke']) === '') {
                        $rows[$id]['transfer_ke'] = $sourceKe;
                        $filled++;
                    }
                }
            }

            // 2) Potongan — acuan per grup Transfer Ke dalam ST ini.
            $potonganGroups = [];
            foreach ($ids as $id) {
                $key = $this->normNama((string) $rows[$id]['transfer_ke']);
                $potonganGroups[$key][] = (int) $id;
            }
            foreach ($potonganGroups as $groupIds) {
                $sourcePot = 0.0;
                foreach ($groupIds as $id) {
                    if (isset($potBedaIds[$id])) {
                        continue;
                    }
                    if ((float) $rows[$id]['potongan'] > 0) {
                        $sourcePot = (float) $rows[$id]['potongan'];
                        break;
                    }
                }
                if ($sourcePot <= 0) {
                    continue;
                }
                foreach ($groupIds as $id) {
                    if (isset($potBedaIds[$id])) {
                        continue;
                    }
                    if ((float) $rows[$id]['potongan'] <= 0) {
                        $rows[$id]['potongan'] = $sourcePot;
                        $filled++;
                    }
                }
            }
        }
        return $filled;
    }

    private function normNama(string $s): string
    {
        $s = strtoupper(trim($s));
        $s = preg_replace('/\s+/', ' ', $s) ?? $s;
        $s = preg_replace('/\s*,\s*/', ',', $s) ?? $s;
        $s = str_replace('.', '', $s);
        return trim($s, " ,");
    }
}
