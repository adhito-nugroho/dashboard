<?php

namespace App\Controllers;

use App\Models\Transaksi;
use App\Models\Seksi;
use App\Models\Pagu;
use App\Models\Rak;
use App\Models\Program;
use App\Models\Kegiatan;
use App\Models\SubKegiatan;
use App\Models\Rekening;
use PDOException;

class TransaksiController
{
    private Transaksi $transaksiModel;
    private Seksi $seksiModel;
    private Pagu $paguModel;
    private Rak $rakModel;
    private Program $programModel;
    private Kegiatan $kegiatanModel;
    private SubKegiatan $subKegiatanModel;
    private Rekening $rekeningModel;

    public function __construct(
        Transaksi $transaksiModel,
        Seksi $seksiModel,
        Pagu $paguModel,
        Rak $rakModel,
        Program $programModel,
        Kegiatan $kegiatanModel,
        SubKegiatan $subKegiatanModel,
        Rekening $rekeningModel
    ) {
        $this->transaksiModel = $transaksiModel;
        $this->seksiModel = $seksiModel;
        $this->paguModel = $paguModel;
        $this->rakModel = $rakModel;
        $this->programModel = $programModel;
        $this->kegiatanModel = $kegiatanModel;
        $this->subKegiatanModel = $subKegiatanModel;
        $this->rekeningModel = $rekeningModel;
    }

    /**
     * Display list of transactions
     */
    public function index(): void
    {
        try {
            // Read all filter params
            $filterBulan      = isset($_GET['bulan'])          && $_GET['bulan']          !== '' ? (int) $_GET['bulan']          : null;
            $filterTahun      = isset($_GET['tahun'])          && $_GET['tahun']          !== '' ? (int) $_GET['tahun']          : (int) date('Y');
            $filterKegiatan   = isset($_GET['kegiatan_id'])    && $_GET['kegiatan_id']    !== '' ? (int) $_GET['kegiatan_id']    : null;
            $filterSubKegiatan = isset($_GET['sub_kegiatan_id']) && $_GET['sub_kegiatan_id'] !== '' ? (int) $_GET['sub_kegiatan_id'] : null;
            $filterSeksi        = isset($_GET['seksi_id']) && $_GET['seksi_id'] !== '' ? (int) $_GET['seksi_id'] : null;
            $filterStatus      = isset($_GET['status']) && $_GET['status'] !== '' ? $_GET['status'] : null;
            $filterMetode      = isset($_GET['metode']) && in_array($_GET['metode'], ['GU', 'TU', 'LS'], true) ? $_GET['metode'] : null;
            // Filter periode tanggal (format YYYY-MM-DD, tanggal efektif realisasi)
            $filterDari   = isset($_GET['dari'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['dari']))   ? trim((string) $_GET['dari'])   : null;
            $filterSampai = isset($_GET['sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['sampai'])) ? trim((string) $_GET['sampai']) : null;
            if ($filterDari !== null && !strtotime($filterDari)) {
                $filterDari = null;
            }
            if ($filterSampai !== null && !strtotime($filterSampai)) {
                $filterSampai = null;
            }
            // Tukar otomatis bila dari > sampai agar tidak menghasilkan data kosong
            if ($filterDari !== null && $filterSampai !== null && $filterDari > $filterSampai) {
                [$filterDari, $filterSampai] = [$filterSampai, $filterDari];
            }
            // Filter tanggal input ke sistem (created_at)
            $filterInputDari   = isset($_GET['input_dari'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['input_dari']))   ? trim((string) $_GET['input_dari'])   : null;
            $filterInputSampai = isset($_GET['input_sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['input_sampai'])) ? trim((string) $_GET['input_sampai']) : null;
            if ($filterInputDari !== null && !strtotime($filterInputDari)) {
                $filterInputDari = null;
            }
            if ($filterInputSampai !== null && !strtotime($filterInputSampai)) {
                $filterInputSampai = null;
            }
            if ($filterInputDari !== null && $filterInputSampai !== null && $filterInputDari > $filterInputSampai) {
                [$filterInputDari, $filterInputSampai] = [$filterInputSampai, $filterInputDari];
            }

            // Check if any filter is active
            $hasFilter = $filterBulan !== null || $filterKegiatan !== null || $filterSubKegiatan !== null || $filterSeksi !== null || $filterStatus !== null || $filterMetode !== null || $filterDari !== null || $filterSampai !== null || $filterInputDari !== null || $filterInputSampai !== null;
            // Bila periode tanggal diisi, filter Bulan/Tahun diabaikan (periode lebih spesifik)
            $queryBulan = ($filterDari !== null || $filterSampai !== null) ? null : $filterBulan;
            $queryTahun = ($filterDari !== null || $filterSampai !== null) ? null : $filterTahun;
            // Pencarian kata kunci (opsional, tidak mengubah perilaku bila kosong)
            $filterQ = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
            if ($filterQ !== '') {
                $hasFilter = true;
            }

            if ($hasFilter) {
                $transaksis = $this->transaksiModel->getWithFilters($queryBulan, $queryTahun, $filterKegiatan, $filterSubKegiatan, $filterStatus, $filterDari, $filterSampai, $filterInputDari, $filterInputSampai, $filterQ ?: null, $filterSeksi, $filterMetode);
            } else {
                $transaksis = $this->transaksiModel->getAll();
            }

            // Load kegiatan & sub_kegiatan for filter dropdowns
            $filterKegiatanList    = $this->kegiatanModel->getAll();
            $filterSubKegiatanList = $this->subKegiatanModel->getAll();
            $filterSeksiList       = $this->seksiModel->getAll();

            // Jumlah baris per halaman dipilih user (whitelist agar tidak ada nilai aneh)
            $perPageOptions = [10, 20, 30, 40, 50];
            $perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : 10;
            if (!in_array($perPage, $perPageOptions, true)) {
                $perPage = 10;
            }
            $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
            $total = count($transaksis);
            // Agregat seluruh hasil filter (sebelum dipotong per halaman)
            $filteredCount = $total;
            $filteredTotalNilai = 0.0;
            foreach ($transaksis as $row) {
                $filteredTotalNilai += (float) ($row['nilai'] ?? 0);
            }
            $totalPages = max(1, (int) ceil($total / $perPage));
            if ($page > $totalPages) {
                $page = $totalPages;
            }
            $offset = ($page - 1) * $perPage;
            $transaksis = array_slice($transaksis, $offset, $perPage);

            // Notifikasi "Kota Tujuan": tandai transaksi perjalanan dinas yang
            // Surat Tugas-nya belum mengisi Kota Tujuan (SPD PDF butuh field itu).
            $kotaTujuanKosongMap = $this->buildKotaTujuanKosongMap($transaksis);

            // Build baseUrl with filter params for pagination links
            $queryParams = array_filter([
                'bulan'           => $queryBulan,
                'tahun'           => $queryTahun,
                'kegiatan_id'     => $filterKegiatan,
                'sub_kegiatan_id' => $filterSubKegiatan,
                'seksi_id'        => $filterSeksi,
                'status'          => $filterStatus,
                'metode'          => $filterMetode,
                'dari'            => $filterDari,
                'sampai'          => $filterSampai,
                'input_dari'      => $filterInputDari,
                'input_sampai'    => $filterInputSampai,
                'q'               => $filterQ !== '' ? $filterQ : null,
                'per_page'        => $perPage,
            ], fn($v) => $v !== null);
            $paginationBase = base_url('transaksi') . '?' . http_build_query($queryParams) . '&';

            $pagination = [
                'page'       => $page,
                'perPage'    => $perPage,
                'perPageOptions' => $perPageOptions,
                'total'      => $total,
                'totalPages' => $totalPages,
                'baseUrl'    => rtrim($paginationBase, '&'),
            ];

            // Counter per status untuk badge pill (1 query GROUP BY per tahun aktif)
            $statusCounts = $this->transaksiModel->getCountByStatus($filterTahun);

            $pageTitle  = 'Transaksi';
            $activePage = 'transaksi';
            $viewFile   = __DIR__ . '/../../views/transaksi/index.php';

            // Opsi "dibayar dari dana TU" pada modal verifikasi (default GU).
            $pengajuanTuOptions = $this->pengajuanTuOptions();

            include __DIR__ . '/../../views/layout.php';
        } catch (\Exception $e) {
            $this->handleError('Failed to load transactions: ' . $e->getMessage());
        }
    }

    /**
     * Tampilkan detail satu transaksi (admin — read only) + rincian biaya SPJ terkait.
     */
    public function show(int $id): void
    {
        try {
            $transaksi = $this->transaksiModel->getById($id);
            if (!$transaksi) {
                $this->redirectWithMessage(base_url('transaksi'), 'error', 'Transaksi tidak ditemukan.');
                return;
            }

            // Load rincian biaya jika ada
            $db = \Database::getConnection();
            $rincianModel = new \App\Models\RincianBiaya($db);
            $rincianBiaya = $rincianModel->findForTransaksi($transaksi);

            // Notifikasi Kota Tujuan untuk tombol SPD PDF.
            $kotaTujuanKosong = false;
            if (($transaksi['jenis_transaksi'] ?? '') === 'perjalanan_dinas') {
                $map = $this->buildKotaTujuanKosongMap([$transaksi]);
                $kotaTujuanKosong = (bool) ($map[(int) $transaksi['id']] ?? false);
            }

            $pageTitle  = 'Detail Transaksi #' . $id;
            $activePage = 'transaksi';
            $viewFile   = __DIR__ . '/../../views/transaksi/show.php';

            // Opsi "dibayar dari dana TU" pada modal verifikasi (default GU).
            $pengajuanTuOptions = $this->pengajuanTuOptions();

            include __DIR__ . '/../../views/layout.php';
        } catch (\Exception $e) {
            $this->handleError('Gagal memuat transaksi: ' . $e->getMessage());
        }
    }

    /**
     * Show form for creating new transaction
     */
    public function create(): void
    {
        try {
            $programs = $this->programModel->getAll();

            $pageTitle = 'Tambah Transaksi';
            $activePage = 'transaksi';
            $viewFile = __DIR__ . '/../../views/transaksi/form.php';
            $transaksi = null;
            $action = 'store';

            include __DIR__ . '/../../views/layout.php';
        } catch (\Exception $e) {
            $this->handleError('Failed to load form: ' . $e->getMessage());
        }
    }

    /**
     * Store new transaction
     */
    public function store(): void
    {
        // Get seksi_id from rekening
        if (empty($_POST['rekening_id'])) {
            $errors = ['rekening_id' => 'Rekening wajib dipilih'];
            try {
                $programs = $this->programModel->getAll();
                $this->showFormWithErrors($errors, $_POST, [], $programs);
            } catch (\Exception $e) {
                $this->handleError('Failed to load form: ' . $e->getMessage());
            }
            return;
        }

        $rekening = $this->rekeningModel->getById((int) $_POST['rekening_id']);
        if (!$rekening) {
            $errors = ['rekening_id' => 'Rekening tidak valid'];
            try {
                $programs = $this->programModel->getAll();
                $this->showFormWithErrors($errors, $_POST, [], $programs);
            } catch (\Exception $e) {
                $this->handleError('Failed to load form: ' . $e->getMessage());
            }
            return;
        }

        // Dapatkan seksi_id: dari rekening (via JOIN sub_kegiatan) atau langsung dari sub_kegiatan
        $seksiId = $rekening['seksi_id'] ?? null;
        if (empty($seksiId) && !empty($rekening['sub_kegiatan_id'])) {
            $subKegiatan = $this->subKegiatanModel->getById((int) $rekening['sub_kegiatan_id']);
            $seksiId = $subKegiatan['seksi_id'] ?? null;
        }

        if (empty($seksiId)) {
            $errors = ['rekening_id' => 'Rekening tidak memiliki seksi — pastikan Sub Kegiatan sudah dikonfigurasi dengan benar'];
            try {
                $programs = $this->programModel->getAll();
                $this->showFormWithErrors($errors, $_POST, [], $programs);
            } catch (\Exception $e) {
                $this->handleError('Failed to load form: ' . $e->getMessage());
            }
            return;
        }

        // Set seksi_id from rekening
        $_POST['seksi_id'] = $seksiId;

        $errors = $this->validate($_POST);

        if (!empty($errors)) {
            try {
                $programs = $this->programModel->getAll();
                $this->showFormWithErrors($errors, $_POST, [], $programs);
            } catch (\Exception $e) {
                $this->handleError('Failed to load form: ' . $e->getMessage());
            }
            return;
        }

        try {
            $this->transaksiModel->create(
                $_POST['tanggal'],
                (int) $rekening['seksi_id'],
                (int) $_POST['rekening_id'],
                trim($_POST['uraian']),
                (float) str_replace(['.', ','], '', $_POST['nilai']),
                trim($_POST['nomor_bukti'])
            );

            $this->redirectWithMessage(base_url('transaksi'), 'success', 'Transaksi berhasil ditambahkan');
        } catch (\Exception $e) {
            $this->handleError('Gagal menambahkan transaksi: ' . $e->getMessage());
        }
    }

    /**
     * Store multiple transactions in batch
     */
    public function storeBatch(): void
    {
        // Filter out empty/zero value rows
        if (isset($_POST['rekenings']) && is_array($_POST['rekenings'])) {
            $_POST['rekenings'] = array_filter($_POST['rekenings'], function ($rekening) {
                if (empty($rekening['rekening_id'])) {
                    return false;
                }
                $nilai = str_replace(['.', ','], '', $rekening['nilai'] ?? '');
                return $nilai !== '' && (float)$nilai > 0;
            });
        }

        // Validate common fields
        $errors = [];

        if (empty($_POST['tanggal'])) {
            $errors['tanggal'] = 'Tanggal wajib diisi';
        } elseif (!strtotime($_POST['tanggal'])) {
            $errors['tanggal'] = 'Format tanggal tidak valid';
        }

        // Validate rekenings array
        if (empty($_POST['rekenings']) || !is_array($_POST['rekenings'])) {
            $errors['rekenings'] = 'Minimal harus ada 1 rekening';
        } else {
            foreach ($_POST['rekenings'] as $index => $rekening) {
                if (empty($rekening['rekening_id'])) {
                    $errors['rekenings'][$index]['rekening_id'] = 'Rekening wajib dipilih';
                } else {
                    // Validate rekening exists and has seksi_id
                    $rekeningData = $this->rekeningModel->getById((int) $rekening['rekening_id']);
                    if (!$rekeningData || empty($rekeningData['seksi_id'])) {
                        $errors['rekenings'][$index]['rekening_id'] = 'Rekening tidak valid atau tidak memiliki seksi';
                    }
                }
                if (empty(trim($rekening['uraian'] ?? ''))) {
                    $errors['rekenings'][$index]['uraian'] = 'Uraian wajib diisi';
                }
                if (empty($rekening['nilai'])) {
                    $errors['rekenings'][$index]['nilai'] = 'Nilai wajib diisi';
                } else {
                    $nilai = str_replace(['.', ','], '', $rekening['nilai']);
                    if (!is_numeric($nilai) || (float) $nilai <= 0) {
                        $errors['rekenings'][$index]['nilai'] = 'Nilai harus berupa angka lebih dari 0';
                    }
                }
                if (empty(trim($rekening['nomor_bukti'] ?? ''))) {
                    $errors['rekenings'][$index]['nomor_bukti'] = 'Nomor bukti wajib diisi';
                }
            }
        }

        if (!empty($errors)) {
            try {
                $programs = $this->programModel->getAll();
                $this->showBatchFormWithErrors($errors, $_POST, [], $programs);
            } catch (\Exception $e) {
                $this->handleError('Failed to load form: ' . $e->getMessage());
            }
            return;
        }

        try {
            $tanggal = $_POST['tanggal'];
            // Sumber dana LS tidak lagi dipilih saat pembuatan transaksi;
            // metode pembayaran (GU/TU/LS) dipilih saat verifikasi.
            $sumberDana = 'UP';
            $successCount = 0;
            $errorMessages = [];

            foreach ($_POST['rekenings'] as $rekening) {
                try {
                    // Get seksi_id from rekening
                    $rekeningId = (int) $rekening['rekening_id'];
                    $rekeningData = $this->rekeningModel->getById($rekeningId);

                    if (!$rekeningData) {
                        $errorMessages[] = "Rekening ID {$rekeningId}: Rekening tidak valid";
                        continue;
                    }

                    // Dapatkan seksi_id: dari rekening (JOIN) atau fallback langsung dari sub_kegiatan
                    $seksiIdRaw = $rekeningData['seksi_id'] ?? null;
                    if (empty($seksiIdRaw) && !empty($rekeningData['sub_kegiatan_id'])) {
                        $subKeg = $this->subKegiatanModel->getById((int) $rekeningData['sub_kegiatan_id']);
                        $seksiIdRaw = $subKeg['seksi_id'] ?? null;
                    }

                    if (empty($seksiIdRaw)) {
                        $errorMessages[] = "Rekening ID {$rekeningId}: Sub Kegiatan tidak memiliki seksi";
                        continue;
                    }

                    $seksiId = (int) $seksiIdRaw;

                    // Validate pagu for each transaction
                    $tahun = (int) date('Y', strtotime($tanggal));
                    $nilai = (float) str_replace(['.', ','], '', $rekening['nilai']);

                    // Check pagu
                    $pagus = $this->paguModel->getAll();
                    $pagu = null;
                    foreach ($pagus as $p) {
                        if ($p['rekening_id'] == $rekeningId && $p['tahun'] == $tahun) {
                            $pagu = $p;
                            break;
                        }
                    }

                    if (!$pagu) {
                        // Pagu belum ditetapkan — tetap izinkan transaksi, catat peringatan
                        error_log("Warning storeBatch: Pagu belum ditetapkan untuk rekening_id={$rekeningId} tahun={$tahun}");
                    } else {
                        // Komitmen = diajukan + diverifikasi. Baris yang sudah
                        // dibuat pada batch ini ikut terhitung pada iterasi
                        // berikutnya sehingga total batch tidak bisa menembus pagu.
                        $komitmen = $this->transaksiModel->getTotalKomitmenByRekeningAndYear($rekeningId, $tahun);
                        $sisaPagu = (float) $pagu['nilai_pagu'] - $komitmen;

                        if ($nilai > $sisaPagu + 0.01) {
                            $errorMessages[] = sprintf(
                                'Rekening ID %d: nilai (Rp %s) melebihi sisa anggaran (Rp %s) — transaksi tidak disimpan',
                                $rekeningId,
                                number_format($nilai, 0, ',', '.'),
                                number_format(max(0, $sisaPagu), 0, ',', '.')
                            );
                            continue;
                        }
                    }

                    // Create transaction
                    $this->transaksiModel->create(
                        $tanggal,
                        $seksiId,
                        $rekeningId,
                        trim($rekening['uraian']),
                        $nilai,
                        trim($rekening['nomor_bukti']),
                        $sumberDana
                    );
                    $successCount++;
                } catch (\Exception $e) {
                    $errorMessages[] = "Error pada rekening ID {$rekening['rekening_id']}: " . $e->getMessage();
                }
            }

            if ($successCount > 0) {
                $message = "Berhasil menambahkan {$successCount} transaksi" . ($sumberDana === 'LS' ? ' (sumber dana LS — tidak mengurangi kas bendahara)' : '');
                if (!empty($errorMessages)) {
                    $message .= ". " . count($errorMessages) . " transaksi gagal: " . implode(', ', array_slice($errorMessages, 0, 3));
                }
                $this->redirectWithMessage(base_url('transaksi'), 'success', $message);
            } else {
                $this->redirectWithMessage(base_url('transaksi'), 'error', 'Gagal menambahkan transaksi: ' . implode(', ', $errorMessages));
            }
        } catch (\Exception $e) {
            $this->handleError('Gagal menambahkan transaksi: ' . $e->getMessage());
        }
    }

    /**
     * Show form for editing transaction
     */
    public function edit(int $id): void
    {
        try {
            $transaksi = $this->transaksiModel->getById($id);

            if (!$transaksi) {
                $this->redirectWithMessage(base_url('transaksi'), 'error', 'Transaksi tidak ditemukan');
                return;
            }

            // Get rekening to find its hierarchy
            $rekening = $this->rekeningModel->getById((int) $transaksi['rekening_id']);

            if (!$rekening) {
                $this->redirectWithMessage(base_url('transaksi'), 'error', 'Data rekening tidak ditemukan');
                return;
            }

            $programs = $this->programModel->getAll();
            $kegiatans = $this->kegiatanModel->getByProgramId((int) ($rekening['program_id'] ?? 0));
            $subKegiatans = $this->subKegiatanModel->getByKegiatanId((int) ($rekening['kegiatan_id'] ?? 0));
            $rekenings = $this->rekeningModel->getBySubKegiatanId((int) ($rekening['sub_kegiatan_id'] ?? 0));

            // Merge transaction with hierarchy IDs for the form
            $transaksi['program_id'] = $rekening['program_id'] ?? '';
            $transaksi['kegiatan_id'] = $rekening['kegiatan_id'] ?? '';
            $transaksi['sub_kegiatan_id'] = $rekening['sub_kegiatan_id'] ?? '';

            // Pass data to view
            $pageTitle = 'Edit Transaksi';
            $activePage = 'transaksi';
            $viewFile = __DIR__ . '/../../views/transaksi/form.php';
            $action = 'update';

            include __DIR__ . '/../../views/layout.php';
        } catch (\Exception $e) {
            error_log('Error in edit transaksi: ' . $e->getMessage());
            $this->handleError('Gagal memuat transaksi: ' . $e->getMessage());
        }
    }

    /**
     * Update transaction
     */
    public function update(int $id): void
    {
        // Get existing transaction first
        $existingTransaksi = $this->transaksiModel->getById($id);
        if (!$existingTransaksi) {
            $this->redirectWithMessage(base_url('transaksi'), 'error', 'Transaksi tidak ditemukan');
            return;
        }

        // Get seksi_id from rekening
        if (empty($_POST['rekening_id'])) {
            $errors = ['rekening_id' => 'Rekening wajib dipilih'];
            try {
                $rekening = $this->rekeningModel->getById((int) $existingTransaksi['rekening_id']);
                $programs = $this->programModel->getAll();
                $kegiatans = $this->kegiatanModel->getByProgramId((int) ($rekening['program_id'] ?? 0));
                $subKegiatans = $this->subKegiatanModel->getByKegiatanId((int) ($rekening['kegiatan_id'] ?? 0));
                $rekenings = $this->rekeningModel->getBySubKegiatanId((int) ($rekening['sub_kegiatan_id'] ?? 0));

                $transaksi = array_merge($existingTransaksi, $_POST);
                $transaksi['program_id'] = $rekening['program_id'] ?? '';
                $transaksi['kegiatan_id'] = $rekening['kegiatan_id'] ?? '';
                $transaksi['sub_kegiatan_id'] = $rekening['sub_kegiatan_id'] ?? '';

                $this->showFormWithErrors($errors, $transaksi, [], $programs, $kegiatans, $subKegiatans, $rekenings);
            } catch (\Exception $e) {
                $this->handleError('Failed to load form: ' . $e->getMessage());
            }
            return;
        }

        $rekening = $this->rekeningModel->getById((int) $_POST['rekening_id']);
        if (!$rekening || empty($rekening['seksi_id'])) {
            $errors = ['rekening_id' => 'Rekening tidak valid atau tidak memiliki seksi'];
            try {
                $oldRekening = $this->rekeningModel->getById((int) $existingTransaksi['rekening_id']);
                $programs = $this->programModel->getAll();
                $kegiatans = $this->kegiatanModel->getByProgramId((int) ($oldRekening['program_id'] ?? 0));
                $subKegiatans = $this->subKegiatanModel->getByKegiatanId((int) ($oldRekening['kegiatan_id'] ?? 0));
                $rekenings = $this->rekeningModel->getBySubKegiatanId((int) ($oldRekening['sub_kegiatan_id'] ?? 0));

                $transaksi = array_merge($existingTransaksi, $_POST);
                $transaksi['program_id'] = $oldRekening['program_id'] ?? '';
                $transaksi['kegiatan_id'] = $oldRekening['kegiatan_id'] ?? '';
                $transaksi['sub_kegiatan_id'] = $oldRekening['sub_kegiatan_id'] ?? '';

                $this->showFormWithErrors($errors, $transaksi, [], $programs, $kegiatans, $subKegiatans, $rekenings);
            } catch (\Exception $e) {
                $this->handleError('Failed to load form: ' . $e->getMessage());
            }
            return;
        }

        // Set seksi_id from rekening
        $_POST['seksi_id'] = $rekening['seksi_id'];

        $errors = $this->validate($_POST, $id);

        if (!empty($errors)) {
            try {
                $programs = $this->programModel->getAll();
                $kegiatans = $this->kegiatanModel->getByProgramId((int) ($rekening['program_id'] ?? 0));
                $subKegiatans = $this->subKegiatanModel->getByKegiatanId((int) ($rekening['kegiatan_id'] ?? 0));
                $rekenings = $this->rekeningModel->getBySubKegiatanId((int) ($rekening['sub_kegiatan_id'] ?? 0));

                $transaksi = array_merge($existingTransaksi, $_POST);
                $transaksi['program_id'] = $rekening['program_id'] ?? '';
                $transaksi['kegiatan_id'] = $rekening['kegiatan_id'] ?? '';
                $transaksi['sub_kegiatan_id'] = $rekening['sub_kegiatan_id'] ?? '';

                $this->showFormWithErrors($errors, $transaksi, [], $programs, $kegiatans, $subKegiatans, $rekenings);
            } catch (\Exception $e) {
                $this->handleError('Failed to load form: ' . $e->getMessage());
            }
            return;
        }

        try {
            // Ensure session is started
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }

            // Execute update
            $result = $this->transaksiModel->update(
                $id,
                $_POST['tanggal'],
                (int) $rekening['seksi_id'],
                (int) $_POST['rekening_id'],
                trim($_POST['uraian']),
                (float) str_replace(['.', ','], '', $_POST['nilai']),
                trim($_POST['nomor_bukti']),
                $_POST['sumber_dana'] ?? null
            );

            // Tanggal lunas dibayar (khusus transaksi yang sudah diverifikasi)
            $lunasResult = null;
            if (($existingTransaksi['status'] ?? '') === 'diverifikasi' && array_key_exists('tanggal_lunas_dibayar', $_POST)) {
                $rawLunas = trim((string) $_POST['tanggal_lunas_dibayar']);
                if ($rawLunas !== '' && \App\Models\Transaksi::normalizeTanggalLunas($rawLunas) === null) {
                    $this->handleError('Tanggal lunas dibayar tidak valid (format YYYY-MM-DD)');
                    return;
                }
                $lunasResult = $this->transaksiModel->updateTanggalLunas($id, $rawLunas === '' ? null : $rawLunas);
            }

            // Cek apakah update berhasil (salah satu ada perubahan)
            if (!$result && !$lunasResult) {
                error_log("Update gagal: transaksi ID {$id} tidak diupdate");
                $this->handleError('Gagal memperbarui transaksi: Data tidak berubah');
                return;
            }

            // Redirect dengan flash message
            $_SESSION['flash_message'] = 'Transaksi berhasil diperbarui';
            $_SESSION['flash_type'] = 'success';

            $redirectUrl = base_url('transaksi');
            error_log("Redirecting to: " . $redirectUrl);

            // Immediately redirect without any other output
            if (!headers_sent()) {
                ob_end_clean(); // Clear all output buffers
                header('Location: ' . $redirectUrl);
                error_log("HTTP redirect sent to " . $redirectUrl);
                die();
            } else {
                error_log("Headers already sent, using JavaScript redirect");
                echo '<!DOCTYPE html>';
                echo '<html><head><script>window.location.href = "' . $redirectUrl . '";</script></head><body></body></html>';
                die();
            }
        } catch (\Exception $e) {
            error_log('Update transaksi error: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $this->handleError('Gagal memperbarui transaksi: ' . $e->getMessage());
        }
    }

    /**
     * Delete transaction
     */
    public function delete(int $id): void
    {
        try {
            $userId = (int) ($_SESSION['user_id'] ?? 0);
            $this->transaksiModel->delete($id);
            $this->logAudit($userId, 'delete_transaksi_admin', 'transaksi', $id, 'Hapus transaksi ID ' . $id);
            $this->redirectWithMessage(base_url('transaksi'), 'success', 'Transaksi berhasil dihapus');
        } catch (\Exception $e) {
            error_log('Error delete transaksi ID ' . $id . ': ' . $e->getMessage());
            $this->redirectWithMessage(base_url('transaksi'), 'error', 'Gagal menghapus transaksi. Terjadi kesalahan pada sistem.');
        }
    }

    /**
     * Delete multiple transactions
     */
    public function deleteBatch(): void
    {
        try {
            $ids = $_POST['ids'] ?? [];
            if (!is_array($ids) || empty($ids)) {
                $this->redirectWithMessage(base_url('transaksi'), 'error', 'Tidak ada transaksi yang dipilih untuk dihapus.');
                return;
            }

            $validIds = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
            if (empty($validIds)) {
                $this->redirectWithMessage(base_url('transaksi'), 'error', 'ID transaksi yang dipilih tidak valid.');
                return;
            }

            $deletedCount = $this->transaksiModel->deleteBatch($validIds);
            $userId = (int) ($_SESSION['user_id'] ?? 0);
            $this->logAudit($userId, 'delete_batch_transaksi_admin', 'transaksi', null, "Hapus massal {$deletedCount} transaksi: " . implode(',', $validIds));

            $redirectUrl = !empty($_POST['redirect_to']) ? $_POST['redirect_to'] : base_url('transaksi');
            $this->redirectWithMessage($redirectUrl, 'success', "Berhasil menghapus {$deletedCount} transaksi.");
        } catch (\Exception $e) {
            error_log('Error delete batch transaksi: ' . $e->getMessage());
            $redirectUrl = !empty($_POST['redirect_to']) ? $_POST['redirect_to'] : base_url('transaksi');
            $this->redirectWithMessage($redirectUrl, 'error', 'Gagal menghapus transaksi. Terjadi kesalahan pada sistem.');
        }
    }

    /**
     * Verifikasi banyak transaksi sekaligus (hanya yang berstatus 'diajukan').
     */
    public function verifikasiBatch(): void
    {
        try {
            $ids = $_POST['ids'] ?? [];
            if (!is_array($ids) || empty($ids)) {
                $this->redirectWithMessage(base_url('transaksi'), 'error', 'Tidak ada transaksi yang dipilih untuk diverifikasi.');
                return;
            }

            $validIds = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
            if (empty($validIds)) {
                $this->redirectWithMessage(base_url('transaksi'), 'error', 'ID transaksi yang dipilih tidak valid.');
                return;
            }

            $userId = (int) ($_SESSION['user_id'] ?? 0);
            $tanggalLunas = \App\Models\Transaksi::normalizeTanggalLunas($_POST['tanggal_lunas_dibayar'] ?? null);
            if (isset($_POST['tanggal_lunas_dibayar']) && trim((string) $_POST['tanggal_lunas_dibayar']) !== '' && $tanggalLunas === null) {
                $redirectUrl = !empty($_POST['redirect_to']) ? (string) $_POST['redirect_to'] : base_url('transaksi');
                $this->redirectWithMessage($redirectUrl, 'error', 'Tanggal lunas dibayar tidak valid (format YYYY-MM-DD)');
                return;
            }
            [$sumberDana, $pengajuanTuId, $tuError] = $this->resolveMetodePembayaran($validIds, $_POST['pengajuan_tu_id'] ?? null);
            if ($tuError !== null) {
                $redirectUrl = !empty($_POST['redirect_to']) ? (string) $_POST['redirect_to'] : base_url('transaksi');
                $this->redirectWithMessage($redirectUrl, 'error', $tuError);
                return;
            }
            $result = $this->transaksiModel->verifikasiBatch($validIds, $userId, $tanggalLunas, $pengajuanTuId, $sumberDana);
            $labelDana = $sumberDana === 'LS' ? 'LS' : ($pengajuanTuId !== null ? 'TU#' . $pengajuanTuId : 'GU');
            $this->logAudit($userId, 'verifikasi_batch_transaksi_admin', 'transaksi', null, "Verifikasi massal {$result['verified']} transaksi (lewati {$result['skipped']}, dana: {$labelDana}): " . implode(',', $validIds));
            $redirectUrl = !empty($_POST['redirect_to']) ? $_POST['redirect_to'] : base_url('transaksi');
            if ($result['verified'] > 0) {
                $msg = "Berhasil memverifikasi {$result['verified']} transaksi.";
                if ($result['skipped'] > 0) {
                    $msg .= " {$result['skipped']} dilewati (bukan status diajukan).";
                }
                $this->redirectWithMessage($redirectUrl, 'success', $msg);
            } else {
                $this->redirectWithMessage($redirectUrl, 'error', 'Tidak ada transaksi yang diverifikasi. Pastikan yang dipilih berstatus Menunggu Verifikasi.');
            }
        } catch (\Exception $e) {
            error_log('Error verifikasi batch transaksi: ' . $e->getMessage());
            $redirectUrl = !empty($_POST['redirect_to']) ? $_POST['redirect_to'] : base_url('transaksi');
            $this->redirectWithMessage($redirectUrl, 'error', 'Gagal memverifikasi transaksi. Terjadi kesalahan pada sistem.');
        }
    }

    /**
     * AJAX: Generate nomor bukti sementara (draft) otomatis format 123.6.6/GU/DRAFT-urut/BULAN_ROMAWI/TAHUN
     */
    public function generateNomorBukti(): void
    {
        header('Content-Type: application/json');
        try {
            $tanggal = $_GET['tanggal'] ?? date('Y-m-d');
            $time = strtotime($tanggal) ?: time();
            $bulan = (int) date('m', $time);
            $tahun = (int) date('Y', $time);
            $countRequested = max(1, (int) ($_GET['count'] ?? 1));

            $generated = $this->transaksiModel->getNextNomorBuktiDraft($bulan, $tahun, $countRequested);

            echo json_encode(['success' => true, 'nomor_bukti' => $generated[0], 'list' => $generated]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * AJAX: Get remaining pagu for rekening and year
     */
    public function getRemainingPagu(): void
    {
        header('Content-Type: application/json');
        try {
            $rekeningId = (int) ($_GET['rekening_id'] ?? 0);
            $tahun = (int) ($_GET['tahun'] ?? 0);

            if (!$rekeningId || !$tahun) {
                echo json_encode(['error' => 'Rekening ID and Tahun are required']);
                exit;
            }

            // Get pagu
            $pagus = $this->paguModel->getAll();
            $pagu = null;
            foreach ($pagus as $p) {
                if ($p['rekening_id'] == $rekeningId && $p['tahun'] == $tahun) {
                    $pagu = $p;
                    break;
                }
            }

            if (!$pagu) {
                echo json_encode([
                    'pagu' => null,
                    'total_rak' => 0,
                    'total_transaksi' => 0,
                    'remaining_pagu' => 0,
                    'message' => 'Pagu untuk rekening dan tahun ini belum ditetapkan'
                ]);
                exit;
            }

            // Get total RAK
            $totalRak = $this->rakModel->getTotalByRekeningAndYear($rekeningId, $tahun);

            // Get total komitmen (diajukan + diverifikasi) agar pengajuan pending
            // ikut mengurangi sisa yang ditampilkan.
            $totalTransaksi = $this->transaksiModel->getTotalKomitmenByRekeningAndYear($rekeningId, $tahun);

            // Calculate remaining pagu
            $remainingPagu = (float) $pagu['nilai_pagu'] - $totalRak - $totalTransaksi;

            echo json_encode([
                'pagu' => (float) $pagu['nilai_pagu'],
                'total_rak' => $totalRak,
                'total_transaksi' => $totalTransaksi,
                'remaining_pagu' => $remainingPagu
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * AJAX: Get accounts for a sub-activity with budget information for a specific year
     */
    public function getRekeningsWithBudget(): void
    {
        header('Content-Type: application/json');
        try {
            $subKegiatanId = (int) ($_GET['sub_kegiatan_id'] ?? 0);
            $tahun = (int) ($_GET['tahun'] ?? (int)date('Y'));

            if (!$subKegiatanId) {
                echo json_encode(['error' => 'Sub Kegiatan ID is required']);
                exit;
            }

            $rekenings = $this->rekeningModel->getBySubKegiatanId($subKegiatanId);

            // Get all pagus for mapping
            $pagus = $this->paguModel->getAll();
            $paguMap = [];
            foreach ($pagus as $p) {
                if ((int)$p['tahun'] === $tahun) {
                    $paguMap[(int)$p['rekening_id']] = (float) $p['nilai_pagu'];
                }
            }

            $result = [];
            foreach ($rekenings as $rekening) {
                $rekeningId = (int) $rekening['id'];
                $paguValue = $paguMap[$rekeningId] ?? null;
                $totalTransaksi = $this->transaksiModel->getTotalKomitmenByRekeningAndYear($rekeningId, $tahun);
                $sisaPagu = $paguValue !== null ? ($paguValue - $totalTransaksi) : null;

                $result[] = [
                    'id' => $rekeningId,
                    'kode_rekening' => $rekening['kode_rekening'],
                    'nama_rekening' => $rekening['nama_rekening'],
                    'seksi_id' => $rekening['seksi_id'],
                    'pagu' => $paguValue,
                    'total_transaksi' => $totalTransaksi,
                    'sisa_pagu' => $sisaPagu
                ];
            }

            echo json_encode($result);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * AJAX: Pencarian cepat hierarki klasifikasi (shortcut form transaksi).
     * GET ?q=...&mode=sub|rekening — global (admin). Prepared statement di model.
     */
    public function cariKlasifikasi(): void
    {
        header('Content-Type: application/json');
        try {
            $q = trim((string) ($_GET['q'] ?? ''));
            $mode = ($_GET['mode'] ?? 'sub') === 'rekening' ? 'rekening' : 'sub';
            echo json_encode($this->subKegiatanModel->searchHierarchy(null, $q, $mode));
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Validate form data
     * 
     * @param array $data
     * @param int|null $excludeId For update validation
     * @return array Errors
     */
    private function validate(array $data, ?int $excludeId = null): array
    {
        $errors = [];

        // Validate tanggal
        if (empty($data['tanggal'])) {
            $errors['tanggal'] = 'Tanggal wajib diisi';
        } elseif (!strtotime($data['tanggal'])) {
            $errors['tanggal'] = 'Format tanggal tidak valid';
        }

        // Validate seksi_id
        if (empty($data['seksi_id'])) {
            $errors['seksi_id'] = 'Seksi wajib dipilih';
        } elseif (!is_numeric($data['seksi_id'])) {
            $errors['seksi_id'] = 'Seksi tidak valid';
        }

        // Validate rekening_id
        if (empty($data['rekening_id'])) {
            $errors['rekening_id'] = 'Rekening wajib dipilih';
        } elseif (!is_numeric($data['rekening_id'])) {
            $errors['rekening_id'] = 'Rekening tidak valid';
        }

        // Validate uraian
        if (empty($data['uraian'])) {
            $errors['uraian'] = 'Uraian wajib diisi';
        } elseif (strlen(trim($data['uraian'])) > 500) {
            $errors['uraian'] = 'Uraian maksimal 500 karakter';
        }

        // Validate nilai
        if (empty($data['nilai'])) {
            $errors['nilai'] = 'Nilai wajib diisi';
        } else {
            $nilai = str_replace(['.', ','], '', $data['nilai']);
            if (!is_numeric($nilai)) {
                $errors['nilai'] = 'Nilai harus berupa angka';
            } elseif ((float) $nilai <= 0) {
                $errors['nilai'] = 'Nilai harus lebih dari 0';
            }
        }

        // Validate nomor_bukti
        if (empty($data['nomor_bukti'])) {
            $errors['nomor_bukti'] = 'Nomor bukti wajib diisi';
        } elseif (strlen(trim($data['nomor_bukti'])) > 100) {
            $errors['nomor_bukti'] = 'Nomor bukti maksimal 100 karakter';
        }

        // Check remaining pagu
        if (empty($errors['rekening_id']) && empty($errors['tanggal']) && empty($errors['nilai'])) {
            $rekeningId = (int) $data['rekening_id'];
            $tanggal    = $data['tanggal'];
            $tahun      = (int) date('Y', strtotime($tanggal));
            $nilai      = (float) str_replace(['.', ','], '', $data['nilai']);

            // Get pagu
            $pagus = $this->paguModel->getAll();
            $pagu  = null;
            foreach ($pagus as $p) {
                if ($p['rekening_id'] == $rekeningId && $p['tahun'] == $tahun) {
                    $pagu = $p;
                    break;
                }
            }

            if (!$pagu) {
                // Pagu belum ditetapkan — tampilkan peringatan tapi jangan blokir simpan
                // (transaksi tetap bisa diinput meskipun pagu belum ada)
                error_log("Warning: Pagu belum ditetapkan untuk rekening_id={$rekeningId} tahun={$tahun}");
            } else {
                // Komitmen = transaksi 'diajukan' + 'diverifikasi'. Transaksi
                // pending ikut mengurangi sisa agar beberapa pengajuan tidak
                // menembus pagu. Saat update, transaksi ini dikecualikan.
                $excludeIds = $excludeId ? [$excludeId] : [];
                $komitmen = $this->transaksiModel->getTotalKomitmenByRekeningAndYear($rekeningId, $tahun, $excludeIds);
                $sisaPagu = (float) $pagu['nilai_pagu'] - $komitmen;

                if ($nilai > $sisaPagu + 0.01) { // toleransi pembulatan 1 sen
                    $errors['nilai'] = sprintf(
                        'Nilai transaksi (Rp %s) melebihi sisa anggaran yang tersedia (Rp %s). Transaksi tidak dapat disimpan.',
                        number_format($nilai, 0, ',', '.'),
                        number_format(max(0, $sisaPagu), 0, ',', '.')
                    );
                }
            }
        }

        return $errors;
    }

    /**
     * Show form with validation errors
     */
    private function showFormWithErrors(array $errors, array $data, array $seksis, array $programs, array $kegiatans = [], array $subKegiatans = [], array $rekenings = []): void
    {
        // $seksis parameter kept for backward compatibility but not used
        $pageTitle = isset($data['id']) ? 'Edit Transaksi' : 'Tambah Transaksi';
        $activePage = 'transaksi';
        $viewFile = __DIR__ . '/../../views/transaksi/form.php';
        $transaksi = $data;
        $action = isset($data['id']) ? 'update' : 'store';
        $validationErrors = $errors;

        include __DIR__ . '/../../views/layout.php';
    }

    /**
     * Show batch form with validation errors
     */
    private function showBatchFormWithErrors(array $errors, array $data, array $seksis, array $programs): void
    {
        // $seksis parameter kept for backward compatibility but not used
        try {
            // Get programs if not provided
            if (empty($programs)) {
                $programs = $this->programModel->getAll();
            }

            $pageTitle = 'Tambah Transaksi';
            $activePage = 'transaksi';
            $viewFile = __DIR__ . '/../../views/transaksi/form.php';
            $transaksi = null;
            $action = 'store';
            $validationErrors = $errors;
            $batchData = $data;

            include __DIR__ . '/../../views/layout.php';
        } catch (\Exception $e) {
            $this->handleError('Failed to load form: ' . $e->getMessage());
        }
    }

    /**
     * Redirect with flash message
     */
    private function redirectWithMessage(string $url, string $type, string $message): void
    {
        // Ensure session is started
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
        header('Location: ' . $url);
        exit;
    }

    /**
     * Verifikasi transaksi oleh admin (status -> 'diverifikasi').
     * Tanggal lunas dibayar bisa dipilih via POST (default hari ini).
     */
    public function verifikasi(int $id): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $tanggalLunas = \App\Models\Transaksi::normalizeTanggalLunas($_POST['tanggal_lunas_dibayar'] ?? null);
        if (isset($_POST['tanggal_lunas_dibayar']) && trim((string) $_POST['tanggal_lunas_dibayar']) !== '' && $tanggalLunas === null) {
            $this->redirectWithMessage(base_url('transaksi'), 'error', 'Tanggal lunas dibayar tidak valid (format YYYY-MM-DD)');
            return;
        }
        [$sumberDana, $pengajuanTuId, $tuError] = $this->resolveMetodePembayaran([$id], $_POST['pengajuan_tu_id'] ?? null);
        if ($tuError !== null) {
            $redirectUrl = !empty($_POST['redirect_to']) ? (string) $_POST['redirect_to'] : base_url('transaksi');
            $this->redirectWithMessage($redirectUrl, 'error', $tuError);
            return;
        }
        $ok = $this->transaksiModel->verifikasi($id, 'diverifikasi', $userId, '', $tanggalLunas, $pengajuanTuId, $sumberDana);
        $labelDana = $sumberDana === 'LS' ? 'LS' : ($pengajuanTuId !== null ? 'TU#' . $pengajuanTuId : 'GU');
        $this->logAudit($userId, 'verifikasi_transaksi', 'transaksi', $id, 'Verifikasi transaksi id ' . $id . ' (lunas: ' . ($tanggalLunas ?? date('Y-m-d')) . ', dana: ' . $labelDana . ')');
        $redirectUrl = !empty($_POST['redirect_to']) ? (string) $_POST['redirect_to'] : base_url('transaksi');
        $this->redirectWithMessage($redirectUrl, $ok ? 'success' : 'error', $ok ? 'Transaksi berhasil diverifikasi (lunas: ' . date('d/m/Y', strtotime($tanggalLunas ?? date('Y-m-d'))) . ', metode: ' . $labelDana . ')' : 'Gagal memverifikasi transaksi');
    }

    /**
     * Ubah tanggal lunas dibayar transaksi yang sudah diverifikasi (admin only).
     * Tanggal ini menentukan bulan kas/BKU transaksi tersebut tercatat.
     */
    public function updateTanggalLunas(int $id): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['is_admin'])) {
            $this->redirectWithMessage(base_url('transaksi'), 'error', 'Akses ditolak: hanya admin');
            return;
        }
        $rawInput = $_POST['tanggal_lunas_dibayar'] ?? null;
        $bolehKosong = isset($_POST['kosongkan']) && $_POST['kosongkan'] === '1';
        if (!$bolehKosong && is_string($rawInput) && trim($rawInput) !== '' && \App\Models\Transaksi::normalizeTanggalLunas($rawInput) === null) {
            $redirectUrl = !empty($_POST['redirect_to']) ? (string) $_POST['redirect_to'] : base_url('transaksi/show/' . $id);
            $this->redirectWithMessage($redirectUrl, 'error', 'Tanggal lunas dibayar tidak valid (format YYYY-MM-DD)');
            return;
        }
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $ok = $this->transaksiModel->updateTanggalLunas($id, $bolehKosong ? null : $rawInput);
        if ($ok) {
            $tgl = \App\Models\Transaksi::normalizeTanggalLunas($rawInput);
            $this->logAudit($userId, 'update_tanggal_lunas', 'transaksi', $id, 'Ubah tanggal lunas transaksi id ' . $id . ' menjadi ' . ($tgl ?? 'NULL'));
        }
        $redirectUrl = !empty($_POST['redirect_to']) ? (string) $_POST['redirect_to'] : base_url('transaksi/show/' . $id);
        $this->redirectWithMessage($redirectUrl, $ok ? 'success' : 'error', $ok ? 'Tanggal lunas dibayar berhasil diperbarui' : 'Gagal memperbarui (pastikan transaksi sudah diverifikasi dan tanggal valid)');
    }

    /**
     * Tolak transaksi oleh admin (status -> 'ditolak') wajib catatan
     */
    public function tolak(int $id): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $catatan = trim($_POST['catatan_verifikasi'] ?? '');
        if ($catatan === '') {
            $this->redirectWithMessage(base_url('transaksi'), 'error', 'Catatan penolakan wajib diisi');
            return;
        }
        $ok = $this->transaksiModel->verifikasi($id, 'ditolak', $userId, $catatan);
        $this->logAudit($userId, 'tolak_transaksi', 'transaksi', $id, 'Tolak transaksi id ' . $id . ' - ' . $catatan);
        $this->redirectWithMessage(base_url('transaksi'), $ok ? 'success' : 'error', $ok ? 'Transaksi ditolak' : 'Gagal menolak transaksi');
    }

    /**
     * Batalkan verifikasi oleh admin (status diverifikasi -> diajukan).
     * Tanggal lunas + info verifikator dikosongkan; tercatat di audit log.
     */
    public function batalVerifikasi(int $id): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['is_admin'])) {
            $this->redirectWithMessage(base_url('transaksi'), 'error', 'Akses ditolak: hanya admin');
            return;
        }
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $ok = $this->transaksiModel->batalVerifikasi($id);
        $this->logAudit($userId, 'batal_verifikasi_transaksi', 'transaksi', $id, 'Batal verifikasi transaksi id ' . $id);
        $back = trim($_POST['from'] ?? '');
        $url = $back === 'show' ? base_url('transaksi/show/' . $id) : base_url('transaksi');
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash_message'] = $ok ? 'Verifikasi dibatalkan, transaksi kembali diajukan' : 'Gagal membatalkan (mungkin status sudah berubah)';
        $_SESSION['flash_type'] = $ok ? 'success' : 'error';
        header('Location: ' . $url);
        exit;
    }

    /**
     * Daftar pengajuan TU berstatus cair yang masih punya sisa dana, untuk
     * pilihan "dibayar dari dana TU" pada modal verifikasi. Default verifikasi
     * adalah dana GU, jadi daftar ini opsional.
     *
     * @return array<int, array<string, mixed>>
     */
    private function pengajuanTuOptions(): array
    {
        try {
            return (new \App\Models\PengajuanTu(\Database::getConnection()))->getCairDenganSisa();
        } catch (\Throwable $e) {
            error_log('Gagal memuat opsi pengajuan TU: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Resolusi metode pembayaran saat verifikasi: GU (default), TU, atau LS.
     * Nilai POST 'pengajuan_tu_id': '' / kosong = GU, 'LS' = Langsung,
     * angka = id pengajuan TU (metode TU).
     *
     * @param int[] $ids
     * @return array{0: string, 1: ?int, 2: ?string} [sumber_dana, pengajuan_tu_id, pesan error]
     */
    private function resolveMetodePembayaran(array $ids, mixed $raw): array
    {
        if (is_string($raw) && strtoupper(trim($raw)) === 'LS') {
            return ['LS', null, null];
        }
        [$pengajuanTuId, $error] = $this->resolvePengajuanTu($ids, $raw);
        if ($error !== null) {
            return ['UP', null, $error];
        }
        return ['UP', $pengajuanTuId, null];
    }

    /**
     * Validasi pilihan dana saat verifikasi.
     *
     * Kosong = dana GU (default). Bila diisi, transaksi akan dikaitkan ke
     * pengajuan TU tersebut; dana TU harus sudah cair dan total nilai transaksi
     * yang diverifikasi tidak boleh melebihi sisa dana TU (ditegakkan, bukan
     * sekadar peringatan).
     *
     * @param int[] $ids transaksi yang akan diverifikasi
     * @return array{0: ?int, 1: ?string} [pengajuan_tu_id, pesan error]
     */
    private function resolvePengajuanTu(array $ids, mixed $raw): array
    {
        if (is_array($raw)) {
            return [null, 'Pengajuan TU tidak valid'];
        }
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [null, null];
        }

        $tuId = (int) $raw;
        if ($tuId <= 0) {
            return [null, 'Pengajuan TU tidak valid'];
        }

        try {
            $db = \Database::getConnection();
            $tuModel = new \App\Models\PengajuanTu($db);
            $tu = $tuModel->getById($tuId);
            if (!$tu) {
                return [null, 'Pengajuan TU tidak ditemukan'];
            }
            if (($tu['status'] ?? '') !== 'cair') {
                return [null, 'Pengajuan TU harus berstatus cair agar bisa dipakai membayar'];
            }

            $total = 0.0;
            foreach ($ids as $id) {
                $trx = $this->transaksiModel->getById((int) $id);
                if ($trx && ($trx['status'] ?? '') === 'diajukan') {
                    $total += (float) ($trx['nilai'] ?? 0);
                }
            }

            $sisa = $tuModel->getSisaDana($tuId) ?? 0.0;

            if ($total > $sisa + 0.005) {
                return [null, sprintf(
                    'Nilai transaksi (Rp %s) melebihi sisa dana TU (Rp %s). Transaksi tidak dapat diverifikasi dengan dana TU ini.',
                    number_format($total, 0, ',', '.'),
                    number_format(max(0, $sisa), 0, ',', '.')
                )];
            }

            return [$tuId, null];
        } catch (\Throwable $e) {
            error_log('Gagal memvalidasi pengajuan TU: ' . $e->getMessage());
            return [null, 'Gagal memvalidasi dana TU: ' . $e->getMessage()];
        }
    }

    private function logAudit(int $userId, string $aksi, string $tabel, ?int $recordId, string $keterangan): void
    {
        try {
            $db = \Database::getConnection();
            $stmt = $db->prepare('INSERT INTO audit_log (user_id, aksi, tabel, record_id, keterangan) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$userId, $aksi, $tabel, $recordId, $keterangan]);
        } catch (\Exception $e) {
            error_log('audit_log error: ' . $e->getMessage());
        }
    }

    /**
     * Peta [id transaksi => true] untuk transaksi perjalanan dinas yang Surat
     * Tugas-nya belum mengisi field "Kota Tujuan" di aplikasi Surat Tugas.
     * Dipakai untuk notifikasi pada daftar/detail transaksi.
     *
     * @param array<int, array<string, mixed>> $transaksis
     * @return array<int, bool>
     */
    private function buildKotaTujuanKosongMap(array $transaksis): array
    {
        try {
            return (new \App\Repositories\SuratTugasRepository())->kotaTujuanKosongMapForTransaksi($transaksis);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Handle errors
     */
    private function handleError(string $message): void
    {
        error_log($message);
        // Tampilkan pesan error yang sebenarnya, bukan generic
        $this->redirectWithMessage(base_url('transaksi'), 'error', $message);
    }

    /**
     * Download BKU CDK Bojonegoro — satu BKU gabungan seluruh kantor (admin only).
     * Mengikuti filter yang aktif di halaman Transaksi:
     *
     * - Mode periode: bila query `dari`/`sampai` (YYYY-MM-DD) diisi, BKU mencakup
     *   rentang tanggal efektif tersebut (Bulan/Tahun diabaikan). Minimal satu
     *   dari keduanya wajib diisi pada mode ini.
     * - Mode bulanan: bila tanpa `dari`/`sampai`, filter Bulan & Tahun wajib.
     * - Filter Kegiatan/SubKegiatan/Status bersifat opsional pada kedua mode.
     * - Bila filter tanggal input (`input_dari`) aktif, saldo awal dihitung s/d
     *   H-1 tanggal input sehingga kolom Saldo mencerminkan kas pada tanggal itu
     *   (selaras dengan dashboard), bukan saldo awal bulan.
     * - Urut tanggal efektif ASC; pada tanggal sama penerimaan didahulukan,
     *   lalu pengeluaran mengikuti urutan input/pengajuan (id ASC) sehingga
     *   urutan tidak berubah setelah verifikasi.
     * - Kolom Tanggal menggunakan tanggal verifikasi (tanggal_lunas_dibayar / diverifikasi_at).
     * - Kolom: No, Tanggal, Seksi, Uraian, No Bukti, Pengeluaran (Rp), Saldo (Rp), Status.
     * - Nama file mode bulanan: BKU_CDK_Bojonegoro_[Bulan]_[Tahun].xlsx
     * - Nama file mode periode:  BKU_CDK_Bojonegoro_[dari]_sd_[sampai].xlsx
     */
    public function downloadBkuCdk(): void
    {
        // Respons berupa biner xlsx: pastikan TIDAK ada byte nyasar (whitespace,
        // BOM, notice/warning PHP) yang ikut terkirim dan merusak file.
        // - Bersihkan seluruh output buffer yang mungkin sudah terisi.
        // - Matikan display_errors selama unduhan (error tetap tercatat di log).
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        @ini_set('display_errors', '0');

        // Hanya admin yang boleh mengakses
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . base_url('login'));
            exit;
        }

        $bulan  = isset($_GET['bulan'])  && $_GET['bulan']  !== '' ? (int) $_GET['bulan']  : null;
        $tahun  = isset($_GET['tahun'])  && $_GET['tahun']  !== '' ? (int) $_GET['tahun']  : null;

        // Periode tanggal (mode unduhan mengikuti filter periode di halaman Transaksi)
        $dari   = isset($_GET['dari'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['dari']))   && strtotime(trim((string) $_GET['dari']))   ? trim((string) $_GET['dari'])   : null;
        $sampai = isset($_GET['sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['sampai'])) && strtotime(trim((string) $_GET['sampai'])) ? trim((string) $_GET['sampai']) : null;
        if ($dari !== null && $sampai !== null && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        $modePeriode = $dari !== null || $sampai !== null;

        if (!$modePeriode && ($bulan === null || $tahun === null || $bulan < 1 || $bulan > 12 || $tahun < 2000)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Pilih Bulan dan Tahun (atau isi Tanggal Dari/Sampai) terlebih dahulu untuk mengunduh BKU';
            exit;
        }

        // Filter opsional dari query string
        $filterKegiatan    = isset($_GET['kegiatan_id'])    && $_GET['kegiatan_id']    !== '' ? (int) $_GET['kegiatan_id']    : null;
        $filterSubKegiatan = isset($_GET['sub_kegiatan_id']) && $_GET['sub_kegiatan_id'] !== '' ? (int) $_GET['sub_kegiatan_id'] : null;
        $filterStatus      = isset($_GET['status'])          && $_GET['status']          !== '' ? $_GET['status']               : null;
        $filterSeksi       = isset($_GET['seksi_id'])        && $_GET['seksi_id']        !== '' ? (int) $_GET['seksi_id']        : null;

        // Filter tanggal input (created_at) — mengikuti filter "Diinput" di halaman Transaksi
        $filterInputDari   = isset($_GET['input_dari'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['input_dari']))   && strtotime(trim((string) $_GET['input_dari']))   ? trim((string) $_GET['input_dari'])   : null;
        $filterInputSampai = isset($_GET['input_sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['input_sampai'])) && strtotime(trim((string) $_GET['input_sampai'])) ? trim((string) $_GET['input_sampai']) : null;
        if ($filterInputDari !== null && $filterInputSampai !== null && $filterInputDari > $filterInputSampai) {
            [$filterInputDari, $filterInputSampai] = [$filterInputSampai, $filterInputDari];
        }
        // Pencarian kata kunci (uraian / nomor bukti / penerima)
        $filterQ = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
        if ($filterQ === '') {
            $filterQ = null;
        }

        $db = \Database::getConnection();

        // ── Bangun query dinamis ───────────────────────────────────────────
        // BKU bendahara hanya mencatat arus kas bendahara (sumber dana UP);
        // transaksi LS (langsung Kasda ke rekanan) tidak mengurangi kas.
        // Tanggal acuan = tanggal efektif (lunas dibayar → diverifikasi_at → tanggal bukti).
        $tglEfektif = 'COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)';
        $conditions = ["t.sumber_dana = 'UP'"];
        $params = [];
        if ($modePeriode) {
            if ($dari !== null) {
                $conditions[] = "DATE({$tglEfektif}) >= :dari";
                $params[':dari'] = $dari;
            }
            if ($sampai !== null) {
                $conditions[] = "DATE({$tglEfektif}) <= :sampai";
                $params[':sampai'] = $sampai;
            }
        } else {
            $conditions[] = "MONTH({$tglEfektif}) = :bulan";
            $conditions[] = "YEAR({$tglEfektif})  = :tahun";
            $params[':bulan'] = $bulan;
            $params[':tahun'] = $tahun;
        }

        if ($filterSubKegiatan !== null) {
            $conditions[] = 'r.sub_kegiatan_id = :sub_kegiatan_id';
            $params[':sub_kegiatan_id'] = $filterSubKegiatan;
        } elseif ($filterKegiatan !== null) {
            $conditions[] = 'sk.kegiatan_id = :kegiatan_id';
            $params[':kegiatan_id'] = $filterKegiatan;
        }

        if ($filterStatus !== null) {
            $conditions[] = 't.status = :status';
            $params[':status'] = $filterStatus;
        }

        if ($filterSeksi !== null) {
            $conditions[] = 's.id = :seksi_id';
            $params[':seksi_id'] = $filterSeksi;
        }

        // Filter tanggal input ke sistem (created_at; fallback tanggal transaksi)
        $tglInput = 'DATE(COALESCE(t.created_at, t.tanggal))';
        if ($filterInputDari !== null) {
            $conditions[] = "{$tglInput} >= :input_dari";
            $params[':input_dari'] = $filterInputDari;
        }
        if ($filterInputSampai !== null) {
            $conditions[] = "{$tglInput} <= :input_sampai";
            $params[':input_sampai'] = $filterInputSampai;
        }

        // Pencarian kata kunci (uraian / nomor bukti / penerima)
        if ($filterQ !== null) {
            $conditions[] = '(t.uraian LIKE :q_uraian OR t.nomor_bukti LIKE :q_bukti OR t.nama_penerima LIKE :q_penerima)';
            $kw = '%' . $filterQ . '%';
            $params[':q_uraian'] = $kw;
            $params[':q_bukti'] = $kw;
            $params[':q_penerima'] = $kw;
        }

        $where = 'WHERE ' . implode(' AND ', $conditions);

        $stmt = $db->prepare("
            SELECT
                t.id,
                t.tanggal,
                t.tanggal_lunas_dibayar,
                t.diverifikasi_at,
                t.surat_tugas_ref_id,
                t.nomor_surat_tugas,
                s.nama_seksi,
                t.uraian,
                t.nama_penerima,
                t.nomor_bukti,
                t.nilai,
                t.status
            FROM transaksi t
            INNER JOIN seksi    s  ON t.seksi_id    = s.id
            INNER JOIN rekening r  ON t.rekening_id = r.id
            INNER JOIN sub_kegiatan sk ON r.sub_kegiatan_id = sk.id
            {$where}
            ORDER BY t.nomor_bukti ASC, t.id ASC
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Ambil mutasi penerimaan kas/bank jika tidak memfilter sub_kegiatan/kegiatan spesifik
        $kasRows = [];
        if ($filterSubKegiatan === null && $filterKegiatan === null && $filterSeksi === null && $filterInputDari === null && $filterInputSampai === null && $filterQ === null && $filterStatus !== 'ditolak') {
            if ($modePeriode) {
                $kasConditions = ["status = 'cair'"];
                $kasParams = [];
                if ($dari !== null) {
                    $kasConditions[] = 'DATE(COALESCE(tanggal_cair, tanggal)) >= :dari';
                    $kasParams[':dari'] = $dari;
                }
                if ($sampai !== null) {
                    $kasConditions[] = 'DATE(COALESCE(tanggal_cair, tanggal)) <= :sampai';
                    $kasParams[':sampai'] = $sampai;
                }
                $stmtKas = $db->prepare("
                    SELECT
                        id,
                        tanggal,
                        tanggal_cair,
                        jenis,
                        arah,
                        status,
                        nomor_bukti,
                        keterangan,
                        nominal
                    FROM kas_bank
                    WHERE " . implode(' AND ', $kasConditions) . "
                    ORDER BY COALESCE(tanggal_cair, tanggal) ASC, id ASC
                ");
                $stmtKas->execute($kasParams);
            } else {
                $stmtKas = $db->prepare("
                    SELECT
                        id,
                        tanggal,
                        tanggal_cair,
                        jenis,
                        arah,
                        status,
                        nomor_bukti,
                        keterangan,
                        nominal
                    FROM kas_bank
                    WHERE MONTH(COALESCE(tanggal_cair, tanggal)) = :bulan
                      AND YEAR(COALESCE(tanggal_cair, tanggal))  = :tahun
                      AND status = 'cair'
                    ORDER BY COALESCE(tanggal_cair, tanggal) ASC, id ASC
                ");
                $stmtKas->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            }
            $kasRows = $stmtKas->fetchAll(\PDO::FETCH_ASSOC);
        }

        // Gabungkan penerimaan & pengeluaran ke dalam satu array item BKU
        $bkuItems = [];

        // 1. Mutasi Penerimaan Kas/Bank (Saldo Awal, Pencairan UP, Pencairan GU, Setoran/Lainnya)
        //    Baris dengan arah 'keluar' (mis. setoran sisa TU ke Kasda) bukan
        //    penerimaan — masuk ke kolom pengeluaran.
        foreach ($kasRows as $k) {
            $tglKas = !empty($k['tanggal_cair']) ? $k['tanggal_cair'] : ($k['tanggal'] ?? null);
            $isKeluar = ($k['arah'] ?? 'masuk') === 'keluar';
            $bkuItems[] = [
                'type'          => 'penerimaan',
                'id'            => 'kas_' . $k['id'],
                'tanggal_sort'  => $tglKas ?: ($tahun . '-' . str_pad((string) $bulan, 2, '0', STR_PAD_LEFT) . '-01'),
                'tanggal_raw'   => $tglKas,
                'nama_seksi'    => 'BENDAHARA',
                'uraian'        => $k['keterangan'] ?? 'Penerimaan Kas/Bank',
                'nama_penerima' => 'BENDAHARA',
                'nomor_bukti'   => $k['nomor_bukti'] ?? '-',
                'penerimaan'    => $isKeluar ? 0.0 : (float) ($k['nominal'] ?? 0),
                'pengeluaran'   => $isKeluar ? (float) ($k['nominal'] ?? 0) : 0.0,
                'status'        => $k['status'] ?: 'cair',
                'jenis'         => $k['jenis'] ?? 'penerimaan',
            ];
        }

        // 2. Mutasi Pengeluaran (Belanja/Transaksi Seksi)
        foreach ($rows as $t) {
            $rawTgl = null;
            if (!empty($t['tanggal_lunas_dibayar'])) {
                $rawTgl = $t['tanggal_lunas_dibayar'];
            } elseif (!empty($t['diverifikasi_at'])) {
                $rawTgl = date('Y-m-d', strtotime($t['diverifikasi_at']));
            } else {
                $rawTgl = $t['tanggal'] ?? null;
            }

            $bkuItems[] = [
                'type'          => 'pengeluaran',
                'id'            => 'trx_' . ($t['id'] ?? 0),
                'tanggal_sort'  => $rawTgl ?: '9999-12-31',
                'tanggal_raw'   => $rawTgl,
                'nama_seksi'    => $t['nama_seksi'] ?? '-',
                'uraian'        => $t['uraian'] ?? '',
                'nama_penerima' => $t['nama_penerima'] ?? '',
                'nomor_bukti'   => $t['nomor_bukti'] ?? '-',
                'penerimaan'    => 0.0,
                'pengeluaran'   => (float) ($t['nilai'] ?? 0),
                'status'        => $t['status'] ?? '',
                'jenis'         => 'pengeluaran',
                'urutan_input'  => (int) ($t['id'] ?? 0),
                'spt_ref'       => (int) ($t['surat_tugas_ref_id'] ?? 0),
                'spt_nomor'     => trim((string) ($t['nomor_surat_tugas'] ?? '')),
            ];
        }

        // Urutkan item BKU:
        // 1. Saldo awal selalu paling pertama
        // 2. Kronologis tanggal ASC
        // 3. Pada tanggal yang sama, Penerimaan didahulukan sebelum Pengeluaran
        // 4. Pengeluaran pada tanggal yang sama dipertahankan mengikuti urutan
        //    input/pengajuan (id ASC) — baik masih draft maupun sudah
        //    diverifikasi — agar urutan BKU tidak berubah setelah verifikasi.
        usort($bkuItems, function ($a, $b) {
            $isAwalA = ($a['jenis'] ?? '') === 'saldo_awal';
            $isAwalB = ($b['jenis'] ?? '') === 'saldo_awal';
            if ($isAwalA && !$isAwalB) return -1;
            if (!$isAwalA && $isAwalB) return 1;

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

            $nbA = (string) ($a['nomor_bukti'] ?? '');
            $nbB = (string) ($b['nomor_bukti'] ?? '');
            return strnatcasecmp($nbA, $nbB);
        });

        // Balik urutan baris PENGELUARAN yang tanggalnya sama dan Surat
        // Tugasnya sama. Posisi baris lain tidak berubah, jadi urutan global
        // tetap seperti semula; hanya isi grup SPT yang dibalik.
        $sptGroups = [];
        foreach ($bkuItems as $i => $item) {
            if (($item['type'] ?? '') !== 'pengeluaran') {
                continue;
            }
            $sptRef = (int) ($item['spt_ref'] ?? 0);
            $sptNomor = trim((string) ($item['spt_nomor'] ?? ''));
            if ($sptRef <= 0 && $sptNomor === '') {
                continue;
            }
            $tgl = (string) ($item['tanggal_raw'] ?? $item['tanggal_sort'] ?? '');
            $key = $tgl . '|' . ($sptRef > 0 ? 'ref:' . $sptRef : 'no:' . strtoupper($sptNomor));
            $sptGroups[$key][] = $i;
        }
        foreach ($sptGroups as $indices) {
            if (count($indices) < 2) {
                continue;
            }
            $items = array_map(static fn($i) => $bkuItems[$i], $indices);
            $items = array_reverse($items);
            foreach ($indices as $pos => $index) {
                $bkuItems[$index] = $items[$pos];
            }
        }

        // ── Konstanta ──────────────────────────────────────────────────────
        $namaBulanMap = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret',    4 => 'April',
            5 => 'Mei',     6 => 'Juni',     7 => 'Juli',      8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $namaBulan = $namaBulanMap[$bulan] ?? (string) $bulan;

        // ── Saldo awal periode: posisi kas berjalan s/d akhir bulan SEBELUM
        //    periode diminta (satu sumber dengan dashboard via KasBank).
        //    Tanpa ini, bulan tanpa penerimaan di bulan itu (mis. Oktober yang
        //    hanya punya kas September) mulai dari Rp 0 lalu langsung minus.
        //    Dilewati bila bulan ini sudah punya baris saldo_awal sendiri, atau
        //    bila BKU difilter kegiatan/sub-kegiatan (saldo kantor tidak relevan).
        $adaSaldoAwalBulanIni = false;
        foreach ($kasRows as $k) {
            if (($k['jenis'] ?? '') === 'saldo_awal') {
                $adaSaldoAwalBulanIni = true;
                break;
            }
        }
        // Mode periode tanpa tanggal awal (hanya `sampai`) dianggap sejak awal
        // pembukuan sehingga tidak ada saldo awal yang disisipkan.
        $bisaSaldoAwal = !$modePeriode || $dari !== null || $filterInputDari !== null;
        if (!$adaSaldoAwalBulanIni && $filterSubKegiatan === null && $filterKegiatan === null && $bisaSaldoAwal) {
            $kasBankModel = new \App\Models\KasBank($db);
            // Bila difilter tanggal input, saldo awal harus posisi H-1 tanggal
            // input (bukan awal bulan) agar saldo pada baris hasil filter
            // mencerminkan kas pada tanggal tersebut dan sama dengan dashboard.
            if ($filterInputDari !== null) {
                $awalPeriode    = $filterInputDari;
                $akhirBulanLalu = date('Y-m-d', strtotime($filterInputDari . ' -1 day'));
            } elseif ($modePeriode) {
                $awalPeriode    = $dari;
                $akhirBulanLalu = date('Y-m-d', strtotime($dari . ' -1 day'));
            } else {
                $awalPeriode    = sprintf('%04d-%02d-01', $tahun, $bulan);
                $akhirBulanLalu = date('Y-m-d', strtotime($awalPeriode . ' -1 day'));
            }
            $saldoAwalPeriode = $kasBankModel->getSaldoPerTanggal($akhirBulanLalu);
            if ($filterInputDari !== null && $bkuItems !== []) {
                // Saldo baris terakhir harus sama dengan posisi kas riil pada
                // tanggal transaksi (sumber: KasBank), bukan hanya saldo awal
                // + baris yang lolos filter. Selisih transaksi yang tidak ikut
                // filter diserap ke saldo awal agar total tetap konsisten.
                $tanggalAcuan = null;
                foreach ($bkuItems as $item) {
                    $tgl = (string) ($item['tanggal_sort'] ?? '');
                    if ($tgl === '' || $tgl === '9999-12-31') {
                        continue;
                    }
                    if ($tanggalAcuan === null || $tgl > $tanggalAcuan) {
                        $tanggalAcuan = $tgl;
                    }
                }
                if ($tanggalAcuan !== null) {
                    $nettoTampil = 0.0;
                    foreach ($bkuItems as $item) {
                        if (($item['jenis'] ?? '') === 'saldo_awal') {
                            continue;
                        }
                        if ($item['type'] === 'penerimaan') {
                            $nettoTampil += (float) ($item['penerimaan'] ?? 0);
                        } elseif (($item['status'] ?? '') === 'diverifikasi') {
                            $nettoTampil -= (float) ($item['pengeluaran'] ?? 0);
                        }
                    }
                    $saldoAwalPeriode = $kasBankModel->getSaldoPerTanggal($tanggalAcuan) - $nettoTampil;
                }
            }
            if (abs($saldoAwalPeriode) > 0.005) {
                $tsLalu = strtotime($akhirBulanLalu);
                $labelLalu = ($filterInputDari !== null || $modePeriode)
                    ? date('d/m/Y', $tsLalu)
                    : (($namaBulanMap[(int) date('n', $tsLalu)] ?? '') . ' ' . date('Y', $tsLalu));
                if ($saldoAwalPeriode >= 0) {
                    array_unshift($bkuItems, [
                        'type'          => 'penerimaan',
                        'id'            => 'saldo_awal_lalu',
                        'tanggal_sort'  => $awalPeriode,
                        'tanggal_raw'   => $awalPeriode,
                        'nama_seksi'    => 'BENDAHARA',
                        'uraian'        => 'Saldo awal kas bendahara s/d ' . $labelLalu,
                        'nama_penerima' => 'BENDAHARA',
                        'nomor_bukti'   => '-',
                        'penerimaan'    => $saldoAwalPeriode,
                        'pengeluaran'   => 0.0,
                        'status'        => 'saldo_awal',
                        'jenis'         => 'saldo_awal',
                    ]);
                } else {
                    array_unshift($bkuItems, [
                        'type'          => 'pengeluaran',
                        'id'            => 'saldo_awal_lalu',
                        'tanggal_sort'  => $awalPeriode,
                        'tanggal_raw'   => $awalPeriode,
                        'nama_seksi'    => 'BENDAHARA',
                        'uraian'        => 'Saldo awal kas bendahara s/d ' . $labelLalu . ' (minus)',
                        'nama_penerima' => 'BENDAHARA',
                        'nomor_bukti'   => '-',
                        'penerimaan'    => 0.0,
                        'pengeluaran'   => abs($saldoAwalPeriode),
                        'status'        => 'saldo_awal',
                        'jenis'         => 'saldo_awal',
                    ]);
                }
            }
        }

        $statusLabel = [
            'diajukan'     => 'Menunggu Verifikasi',
            'diverifikasi' => 'Diverifikasi',
            'ditolak'      => 'Ditolak',
            'cair'         => 'Cair (Kas/Bank)',
            'saldo_awal'   => 'Saldo Awal',
        ];
        $statusFill = [
            'diajukan'     => ['rgb' => 'FEF9C3'],
            'diverifikasi' => ['rgb' => 'DCFCE7'],
            'ditolak'      => ['rgb' => 'FEE2E2'],
            'cair'         => ['rgb' => 'E0F2FE'],
        ];
        $statusColor = [
            'diajukan'     => ['rgb' => '854D0E'],
            'diverifikasi' => ['rgb' => '166534'],
            'ditolak'      => ['rgb' => '991B1B'],
            'cair'         => ['rgb' => '0369A1'],
        ];

        // ── Spreadsheet ────────────────────────────────────────────────────
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('BKU CDK Bojonegoro');

        // Header organisasi (baris 1–3); 10 kolom: A–J
        $lastCol = 'J';
        $fmtPeriode = function (?string $ymd): string {
            $ts = $ymd !== null ? strtotime($ymd) : false;
            return $ts ? date('d/m/Y', $ts) : '…';
        };
        $labelPeriode = $modePeriode
            ? 'Periode: ' . $fmtPeriode($dari) . ' – ' . $fmtPeriode($sampai)
            : 'Bulan: ' . $namaBulan . ' ' . $tahun;
        foreach ([
            ['A1', 'BUKU KAS UMUM (BKU)', 14],
            ['A2', 'CDK WILAYAH BOJONEGORO', 12],
            ['A3', $labelPeriode . '  ·  Kas Bendahara (UP/GU — transaksi LS tidak termasuk)', 11],
        ] as [$cell, $val, $size]) {
            $sheet->mergeCells($cell . ':' . $lastCol . substr($cell, 1));
            $sheet->setCellValue($cell, $val);
            $sheet->getStyle($cell)->applyFromArray([
                'font'      => ['bold' => true, 'size' => $size],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ]);
        }

        // Header kolom (baris 5)
        $headers = ['No', 'Tanggal', 'Seksi', 'Uraian / Keterangan', 'Penerima', 'No Bukti', 'Penerimaan (Rp)', 'Pengeluaran (Rp)', 'Saldo (Rp)', 'Status'];
        $cols    = ['A','B','C','D','E','F','G','H','I','J'];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue($cols[$i] . '5', $h);
        }
        $sheet->getStyle('A5:J5')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']]],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(24);

        // ── Baris data ─────────────────────────────────────────────────────
        $dataRow          = 6;
        $no               = 1;
        $saldo            = 0.0;   // running balance: Saldo = Penerimaan - Pengeluaran
        $totalPenerimaan  = 0.0;
        $totalPengeluaran = 0.0;

        $borderStyle = [
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
        ];
        $altFill = [
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']],
        ];

        foreach ($bkuItems as $item) {
            $penerimaan  = (float) ($item['penerimaan'] ?? 0);
            $pengeluaran = (float) ($item['pengeluaran'] ?? 0);
            $statusKey   = $item['status'] ?? '';

            // Saldo berjalan MENGACU DASHBOARD (kas terealisasi): pemasukan cair
            // menambah saldo; pengeluaran hanya mengurangi bila 'diverifikasi'
            // (sudah dibayar). Baris 'diajukan'/'ditolak' tetap ditampilkan
            // sebagai jejak audit, tapi saldonya datar (tidak ikut total).
            if ($item['type'] === 'penerimaan') {
                $saldo           += $penerimaan;
                $totalPenerimaan += $penerimaan;
            } else {
                if ($statusKey === 'diverifikasi' || ($item['jenis'] ?? '') === 'saldo_awal') {
                    $saldo            -= $pengeluaran;
                    $totalPengeluaran += $pengeluaran;
                }
            }

            $uraianTampil = $item['uraian'] ?? '';
            $rawTgl       = $item['tanggal_raw'] ?? null;
            $tglTampil    = $rawTgl ? date('d/m/Y', strtotime($rawTgl)) : '-';

            // Nama penerima
            $penerimaTampil = trim((string) ($item['nama_penerima'] ?? ''));
            if ($penerimaTampil === '' && !empty($item['uraian'])) {
                if (preg_match('/(?:An\.|a\.n\.|A\.n\.)\s+([^,\.\n\r]+)/i', $item['uraian'], $mPenerima)) {
                    $penerimaTampil = trim($mPenerima[1]);
                }
            }
            if ($penerimaTampil === '') {
                $penerimaTampil = ($item['type'] === 'penerimaan') ? 'BENDAHARA' : '-';
            }

            $sheet->setCellValue('A' . $dataRow, $no);
            $sheet->setCellValue('B' . $dataRow, $tglTampil);
            $sheet->setCellValue('C' . $dataRow, $item['nama_seksi'] ?? '-');
            $sheet->setCellValue('D' . $dataRow, $uraianTampil);
            $sheet->setCellValue('E' . $dataRow, $penerimaTampil);
            $sheet->setCellValue('F' . $dataRow, $item['nomor_bukti'] ?? '-');
            $sheet->setCellValue('G' . $dataRow, $penerimaan);
            $sheet->setCellValue('H' . $dataRow, $pengeluaran);
            $sheet->setCellValue('I' . $dataRow, $saldo);
            $sheet->setCellValue('J' . $dataRow, $statusLabel[$statusKey] ?? ucfirst($statusKey));

            // Format angka
            $sheet->getStyle('G' . $dataRow)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('H' . $dataRow)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('I' . $dataRow)->getNumberFormat()->setFormatCode('#,##0');

            // Border + zebra
            $sheet->getStyle('A' . $dataRow . ':J' . $dataRow)->applyFromArray($borderStyle);
            if ($no % 2 === 0) {
                $sheet->getStyle('A' . $dataRow . ':J' . $dataRow)->applyFromArray($altFill);
            }

            // Warna kolom status
            if (isset($statusFill[$statusKey])) {
                $sheet->getStyle('J' . $dataRow)->applyFromArray([
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => $statusFill[$statusKey]],
                    'font' => ['bold' => true, 'color' => $statusColor[$statusKey]],
                ]);
            }

            // Alignment
            $sheet->getStyle('A' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('B' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('C' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('D' . $dataRow)->getAlignment()->setWrapText(true);
            $sheet->getStyle('E' . $dataRow)->getAlignment()->setWrapText(true);
            $sheet->getStyle('F' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('G' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('H' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('I' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('J' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            $dataRow++;
            $no++;
        }

        // ── Baris total / kosong ───────────────────────────────────────────
        if (count($bkuItems) === 0) {
            $sheet->mergeCells('A6:J6');
            $sheet->setCellValue('A6', 'Tidak ada mutasi transaksi pada periode ini.');
            $sheet->getStyle('A6')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('A6')->getFont()->setItalic(true);
            $sheet->getStyle('A6')->getFont()->getColor()->setRGB('64748B');
        } else {
            $totalRow = $dataRow;
            $sheet->mergeCells('A' . $totalRow . ':F' . $totalRow);
            $sheet->setCellValue('A' . $totalRow, 'TOTAL');

            // Total Penerimaan
            $sheet->setCellValue('G' . $totalRow, $totalPenerimaan);
            $sheet->getStyle('G' . $totalRow)->getNumberFormat()->setFormatCode('#,##0');

            // Total Pengeluaran
            $sheet->setCellValue('H' . $totalRow, $totalPengeluaran);
            $sheet->getStyle('H' . $totalRow)->getNumberFormat()->setFormatCode('#,##0');

            // Saldo Akhir (Penerimaan - Pengeluaran)
            $sheet->setCellValue('I' . $totalRow, $saldo);
            $sheet->getStyle('I' . $totalRow)->getNumberFormat()->setFormatCode('#,##0');

            $sheet->getStyle('A' . $totalRow . ':J' . $totalRow)->applyFromArray([
                'font'      => ['bold' => true],
                'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBEAFE']],
                'borders'   => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => '93C5FD']]],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT],
            ]);
            $sheet->getStyle('A' . $totalRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('G' . $totalRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('H' . $totalRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('I' . $totalRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        }

        // ── Lebar kolom ────────────────────────────────────────────────────
        $sheet->getColumnDimension('A')->setWidth(5);
        $sheet->getColumnDimension('B')->setWidth(13);
        $sheet->getColumnDimension('C')->setWidth(18);
        $sheet->getColumnDimension('D')->setWidth(40);
        $sheet->getColumnDimension('E')->setWidth(26);
        $sheet->getColumnDimension('F')->setWidth(28);
        $sheet->getColumnDimension('G')->setWidth(20);
        $sheet->getColumnDimension('H')->setWidth(20);
        $sheet->getColumnDimension('I')->setWidth(20);
        $sheet->getColumnDimension('J')->setWidth(22);

        // Pengaturan cetak / print setup (Landscape A4, fit to 1 page wide)
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);

        // ── Nama file & kirim ke browser ───────────────────────────────────
        // Ditulis dulu ke file sementara sehingga yang dikirim pasti utuh
        // (beserta Content-Length agar browser/Excel bisa mendeteksi truncation).
        $fileName = $modePeriode
            ? 'BKU_CDK_Bojonegoro_' . ($dari ?? 'awal') . '_sd_' . ($sampai ?? 'akhir') . '.xlsx'
            : 'BKU_CDK_Bojonegoro_' . $namaBulan . '_' . $tahun . '.xlsx';

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $tmpFile = tempnam(sys_get_temp_dir(), 'bku_cdk_');
        if ($tmpFile === false) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Gagal menyiapkan file sementara untuk unduhan BKU';
            exit;
        }
        try {
            $writer->save($tmpFile);
        } catch (\Throwable $e) {
            @unlink($tmpFile);
            error_log('downloadBkuCdk gagal menyusun xlsx: ' . $e->getMessage());
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Gagal menyusun file BKU. Detail tercatat di log server.';
            exit;
        }

        // Buang lagi semua buffer tepat sebelum mengirim biner.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $fileSize = filesize($tmpFile);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . $fileSize);
        header('Cache-Control: max-age=0');
        header('Pragma: public');

        readfile($tmpFile);
        @unlink($tmpFile);
        exit;
    }

    /**
     * Export data BKU untuk input SIPD.
     * Kolom: No, Tanggal Bayar, Uraian, Penerima, No Bukti, Nominal, Saldo Kas.
     * Hanya pengeluaran UP terverifikasi. Saldo kas mengikuti arus kas seperti BKU.
     *
     * Akses: GET /transaksi/bku-sipd?bulan=&tahun= atau ?dari=&sampai=
     */
    public function downloadBkuSipd(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        @ini_set('display_errors', '0');

        if (session_status() === PHP_SESSION_NONE) session_start();
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . base_url('login'));
            exit;
        }

        $bulan = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int) $_GET['bulan'] : null;
        $tahun = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int) $_GET['tahun'] : null;
        $dari = isset($_GET['dari']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['dari'])) && strtotime(trim((string) $_GET['dari']))
            ? trim((string) $_GET['dari']) : null;
        $sampai = isset($_GET['sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['sampai'])) && strtotime(trim((string) $_GET['sampai']))
            ? trim((string) $_GET['sampai']) : null;
        if ($dari !== null && $sampai !== null && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        $modePeriode = $dari !== null || $sampai !== null;

        if (!$modePeriode && ($bulan === null || $tahun === null || $bulan < 1 || $bulan > 12 || $tahun < 2000)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Pilih Bulan dan Tahun (atau isi Tanggal Dari/Sampai) terlebih dahulu untuk mengunduh SIPD';
            exit;
        }

        $filterKegiatan = isset($_GET['kegiatan_id']) && $_GET['kegiatan_id'] !== '' ? (int) $_GET['kegiatan_id'] : null;
        $filterSubKegiatan = isset($_GET['sub_kegiatan_id']) && $_GET['sub_kegiatan_id'] !== '' ? (int) $_GET['sub_kegiatan_id'] : null;
        $filterSeksi = isset($_GET['seksi_id']) && $_GET['seksi_id'] !== '' ? (int) $_GET['seksi_id'] : null;

        $db = \Database::getConnection();
        $tglEfektif = 'COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)';

        $conditions = ["t.sumber_dana = 'UP'", "t.status = 'diverifikasi'"];
        $params = [];
        if ($modePeriode) {
            if ($dari !== null) {
                $conditions[] = "DATE({$tglEfektif}) >= :dari";
                $params[':dari'] = $dari;
            }
            if ($sampai !== null) {
                $conditions[] = "DATE({$tglEfektif}) <= :sampai";
                $params[':sampai'] = $sampai;
            }
        } else {
            $conditions[] = "MONTH({$tglEfektif}) = :bulan";
            $conditions[] = "YEAR({$tglEfektif}) = :tahun";
            $params[':bulan'] = $bulan;
            $params[':tahun'] = $tahun;
        }
        if ($filterSubKegiatan !== null) {
            $conditions[] = 'r.sub_kegiatan_id = :sub_kegiatan_id';
            $params[':sub_kegiatan_id'] = $filterSubKegiatan;
        } elseif ($filterKegiatan !== null) {
            $conditions[] = 'sk.kegiatan_id = :kegiatan_id';
            $params[':kegiatan_id'] = $filterKegiatan;
        }
        if ($filterSeksi !== null) {
            $conditions[] = 's.id = :seksi_id';
            $params[':seksi_id'] = $filterSeksi;
        }

        $stmt = $db->prepare("
            SELECT t.id, {$tglEfektif} AS tanggal_efektif,
                   t.uraian, t.nama_penerima, t.nomor_bukti, t.nilai
            FROM transaksi t
            INNER JOIN seksi s ON t.seksi_id = s.id
            INNER JOIN rekening r ON t.rekening_id = r.id
            INNER JOIN sub_kegiatan sk ON r.sub_kegiatan_id = sk.id
            WHERE " . implode(' AND ', $conditions) . "
            ORDER BY {$tglEfektif} ASC, t.id ASC
        ");
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Penerimaan kas hanya dipakai untuk saldo, tidak ditampilkan sebagai baris.
        $kasRows = [];
        if ($filterKegiatan === null && $filterSubKegiatan === null && $filterSeksi === null) {
            $kasConditions = ["status = 'cair'"];
            $kasParams = [];
            if ($modePeriode) {
                if ($dari !== null) {
                    $kasConditions[] = 'DATE(COALESCE(tanggal_cair, tanggal)) >= :dari';
                    $kasParams[':dari'] = $dari;
                }
                if ($sampai !== null) {
                    $kasConditions[] = 'DATE(COALESCE(tanggal_cair, tanggal)) <= :sampai';
                    $kasParams[':sampai'] = $sampai;
                }
            } else {
                $kasConditions[] = 'MONTH(COALESCE(tanggal_cair, tanggal)) = :bulan';
                $kasConditions[] = 'YEAR(COALESCE(tanggal_cair, tanggal)) = :tahun';
                $kasParams[':bulan'] = $bulan;
                $kasParams[':tahun'] = $tahun;
            }
            $stmtKas = $db->prepare("
                SELECT id, tanggal, tanggal_cair, arah, nominal
                FROM kas_bank
                WHERE " . implode(' AND ', $kasConditions) . "
                ORDER BY COALESCE(tanggal_cair, tanggal) ASC, id ASC
            ");
            $stmtKas->execute($kasParams);
            $kasRows = $stmtKas->fetchAll(\PDO::FETCH_ASSOC);
        }

        $items = [];
        foreach ($kasRows as $k) {
            $tglKas = !empty($k['tanggal_cair']) ? $k['tanggal_cair'] : ($k['tanggal'] ?? null);
            $items[] = [
                'type' => 'penerimaan',
                'tanggal' => $tglKas ? date('Y-m-d', strtotime((string) $tglKas)) : '',
                'id' => (int) ($k['id'] ?? 0),
                // Arah 'keluar' (setoran sisa TU) mengurangi saldo, bukan menambah.
                'nominal' => (($k['arah'] ?? 'masuk') === 'keluar' ? -1 : 1) * (float) ($k['nominal'] ?? 0),
            ];
        }
        foreach ($rows as $t) {
            $items[] = [
                'type' => 'pengeluaran',
                'tanggal' => (string) ($t['tanggal_efektif'] ?? ''),
                'id' => (int) ($t['id'] ?? 0),
                'nomor_bukti' => (string) ($t['nomor_bukti'] ?? ''),
                'pengeluaran' => (float) ($t['nilai'] ?? 0),
                'raw' => $t,
            ];
        }
        usort($items, static function (array $a, array $b): int {
            if ($a['tanggal'] !== $b['tanggal']) {
                return strcmp($a['tanggal'], $b['tanggal']);
            }
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'penerimaan' ? -1 : 1;
            }
            // Pengeluaran pada tanggal yang sama mengikuti urutan input
            // (id ASC) agar urutan tidak berubah setelah verifikasi.
            $idA = (int) ($a['id'] ?? 0);
            $idB = (int) ($b['id'] ?? 0);
            if ($idA !== $idB) {
                return $idA <=> $idB;
            }
            return strnatcasecmp((string) ($a['nomor_bukti'] ?? ''), (string) ($b['nomor_bukti'] ?? ''));
        });

        $awalPeriode = $dari
            ?? ($modePeriode ? '1970-01-01' : sprintf('%04d-%02d-01', $tahun, $bulan));
        $sebelumPeriode = date('Y-m-d', strtotime($awalPeriode . ' -1 day'));
        $kasBankModel = new \App\Models\KasBank($db);
        $saldo = $kasBankModel->getSaldoPerTanggal($sebelumPeriode);

        $output = [];
        foreach ($items as $item) {
            if ($item['type'] === 'penerimaan') {
                $saldo += (float) $item['nominal'];
                continue;
            }
            $saldo -= (float) $item['pengeluaran'];
            $output[] = ['t' => $item['raw'], 'saldo' => $saldo];
        }

        $namaBulanMap = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $namaBulan = $modePeriode
            ? trim(($dari ?? 'awal') . ' s.d. ' . ($sampai ?? 'akhir'))
            : (($namaBulanMap[$bulan] ?? (string) $bulan) . ' ' . $tahun);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('SIPD');

        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', 'DATA BKU UNTUK INPUT SIPD');
        $sheet->mergeCells('A2:G2');
        $sheet->setCellValue('A2', 'CABANG DINAS KEHUTANAN (CDK) WILAYAH BOJONEGORO');
        $sheet->mergeCells('A3:G3');
        $sheet->setCellValue('A3', 'Periode: ' . $namaBulan . ' — hanya pengeluaran UP terverifikasi');

        foreach (['A1', 'A2'] as $cell) {
            $sheet->getStyle($cell)->applyFromArray([
                'font' => ['bold' => true, 'size' => $cell === 'A1' ? 14 : 11],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ]);
        }
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '6B7280']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);

        $headers = ['No', 'Tanggal Bayar', 'Uraian', 'Penerima', 'No Bukti', 'Nominal (Rp)', 'Saldo Kas (Rp)'];
        foreach ($headers as $i => $label) {
            $sheet->setCellValue(chr(65 + $i) . '5', $label);
        }
        $sheet->getStyle('A5:G5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A5F']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']]],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(24);

        $row = 6;
        $no = 1;
        foreach ($output as $out) {
            $t = $out['t'];
            $uraian = trim((string) ($t['uraian'] ?? ''));
            if (!str_starts_with($uraian, '123.6.6')) {
                $uraian = '123.6.6 ' . $uraian;
            }
            $penerima = trim((string) ($t['nama_penerima'] ?? ''));
            if ($penerima === '' && $uraian !== '') {
                if (preg_match('/(?:An\.|a\.n\.|A\.n\.)\s+([^,\.\n\r]+)/i', $uraian, $m)) {
                    $penerima = trim($m[1]);
                }
            }

            $sheet->setCellValue('A' . $row, $no);
            $sheet->setCellValue('B' . $row, date('d/m/Y', strtotime((string) $t['tanggal_efektif'])));
            $sheet->setCellValue('C' . $row, $uraian);
            $sheet->setCellValue('D' . $row, $penerima !== '' ? $penerima : '-');
            $sheet->setCellValue('E' . $row, $t['nomor_bukti'] ?? '-');
            $sheet->setCellValue('F' . $row, (float) $t['nilai']);
            $sheet->setCellValue('G' . $row, (float) $out['saldo']);

            $sheet->getStyle('A' . $row . ':G' . $row)->applyFromArray([
                'font' => ['size' => 9],
                'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
            ]);
            foreach (['F', 'G'] as $col) {
                $sheet->getStyle($col . $row)->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle($col . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            }
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            // Tinggi baris dibiarkan auto-fit seperti BKU agar uraian panjang
            // langsung terbaca tanpa terpotong.
            $row++;
            $no++;
        }

        $lastSaldo = $output !== [] ? (float) end($output)['saldo'] : $saldo;
        $totalRow = $row;
        $sheet->mergeCells('A' . $totalRow . ':E' . $totalRow);
        $sheet->setCellValue('A' . $totalRow, 'JUMLAH TOTAL (' . count($output) . ' transaksi)');
        $sheet->setCellValue('F' . $totalRow, $output !== [] ? '=SUM(F6:F' . ($totalRow - 1) . ')' : 0);
        $sheet->setCellValue('G' . $totalRow, $lastSaldo);
        $sheet->getStyle('A' . $totalRow . ':G' . $totalRow)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A5F']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM, 'color' => ['rgb' => 'FFFFFF']]],
        ]);
        foreach (['F', 'G'] as $col) {
            $sheet->getStyle($col . $totalRow)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle($col . $totalRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        }

        $sheet->mergeCells('A' . ($totalRow + 2) . ':G' . ($totalRow + 2));
        $sheet->setCellValue('A' . ($totalRow + 2), 'Dicetak ' . date('d-m-Y H:i') . ' dari Dashboard Anggaran CDK Wilayah Bojonegoro.');
        $sheet->getStyle('A' . ($totalRow + 2))->applyFromArray([
            'font' => ['italic' => true, 'size' => 8, 'color' => ['rgb' => '6B7280']],
        ]);

        $widths = ['A' => 5, 'B' => 14, 'C' => 70, 'D' => 28, 'E' => 28, 'F' => 18, 'G' => 18];
        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->freezePane('A6');

        $fileName = $modePeriode
            ? 'SIPD_CDK_Bojonegoro_' . ($dari ?? 'awal') . '_sd_' . ($sampai ?? 'akhir') . '.xlsx'
            : 'SIPD_CDK_Bojonegoro_' . str_replace(' ', '_', $namaBulan) . '.xlsx';

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $tmpFile = tempnam(sys_get_temp_dir(), 'bku_sipd_');
        if ($tmpFile === false) {
            http_response_code(500);
            echo 'Gagal menyiapkan file sementara untuk unduhan SIPD';
            exit;
        }
        try {
            $writer->save($tmpFile);
        } catch (\Throwable $e) {
            @unlink($tmpFile);
            error_log('downloadBkuSipd gagal menyusun xlsx: ' . $e->getMessage());
            http_response_code(500);
            echo 'Gagal menyusun file SIPD. Detail tercatat di log server.';
            exit;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $fileSize = filesize($tmpFile);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . $fileSize);
        header('Cache-Control: max-age=0');
        header('Pragma: public');
        readfile($tmpFile);
        @unlink($tmpFile);
        exit;
    }
}
