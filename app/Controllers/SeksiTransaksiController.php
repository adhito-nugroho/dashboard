<?php

namespace App\Controllers;

require_once __DIR__ . '/../../config/database.php';

use App\Models\Transaksi;

/**
 * Input transaksi mandiri oleh role seksi (RLPM, TKUK) + halaman "Transaksi Saya".
 */
class SeksiTransaksiController
{
    private Transaksi $transaksiModel;

    public function __construct(?Transaksi $transaksiModel = null)
    {
        if ($transaksiModel) {
            $this->transaksiModel = $transaksiModel;
        } else {
            $this->transaksiModel = new Transaksi(\Database::getConnection());
        }
    }

    private function requireSeksi(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        // Admin juga boleh memakai form input transaksi ini (akses global semua seksi).
        if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['rlpm', 'tkuk', 'tu', 'seksi', 'admin'], true)) {
            header('Location: ' . base_url('login'));
            exit;
        }
    }

    private function isAdmin(): bool
    {
        return (($_SESSION['role'] ?? '') === 'admin');
    }

    private function userSeksiId(): int
    {
        return (int) ($_SESSION['seksi_id'] ?? 0);
    }

    /**
     * Query daftar program yang boleh diakses: admin = semua program,
     * seksi = hanya program yang punya sub kegiatan milik seksi tersebut.
     */
    private function programsForUser(\PDO $db, int $seksiId)
    {
        if ($this->isAdmin()) {
            return $db->query("SELECT id, kode_program, nama_program FROM program ORDER BY kode_program ASC");
        }
        $programs = $db->prepare("
            SELECT DISTINCT p.id, p.kode_program, p.nama_program
            FROM program p
            INNER JOIN kegiatan k ON k.program_id = p.id
            INNER JOIN sub_kegiatan sk ON sk.kegiatan_id = k.id
            WHERE sk.seksi_id = ?
            ORDER BY p.kode_program ASC
        ");
        $programs->execute([$seksiId]);
        return $programs;
    }

    /**
     * Seksi pemilik rekening (berdasarkan sub kegiatan). Untuk admin, seksi
     * transaksi mengikuti rekening yang dipilih; untuk seksi tetap seksi user.
     */
    private function seksiIdUntukRekening(int $rekeningId, int $seksiId, \PDO $db): int
    {
        if (!$this->isAdmin()) {
            return $seksiId;
        }
        $stmt = $db->prepare("
            SELECT sk.seksi_id
            FROM rekening r
            INNER JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
            WHERE r.id = ?
            LIMIT 1
        ");
        $stmt->execute([$rekeningId]);
        $val = $stmt->fetchColumn();
        return $val === false ? 0 : (int) $val;
    }

    /**
     * Halaman "Transaksi Saya" — daftar transaksi yang diinput user seksi ini.
     * Mendukung filter status/bulan/tahun/q + pagination (10/halaman).
     */
    public function index(): void
    {
        $this->requireSeksi();
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        $status = isset($_GET['status']) ? trim($_GET['status']) : '';
        $bulan  = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int)$_GET['bulan'] : null;
        $tahun  = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int)$_GET['tahun'] : null;
        $q      = isset($_GET['q']) ? trim($_GET['q']) : '';
        // Filter tanggal input ke sistem (created_at)
        $inputDari   = isset($_GET['input_dari'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['input_dari']))   ? trim((string) $_GET['input_dari'])   : null;
        $inputSampai = isset($_GET['input_sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $_GET['input_sampai'])) ? trim((string) $_GET['input_sampai']) : null;
        if ($inputDari !== null && !strtotime($inputDari)) {
            $inputDari = null;
        }
        if ($inputSampai !== null && !strtotime($inputSampai)) {
            $inputSampai = null;
        }
        if ($inputDari !== null && $inputSampai !== null && $inputDari > $inputSampai) {
            [$inputDari, $inputSampai] = [$inputSampai, $inputDari];
        }

        $allowedStatus = ['diajukan','diverifikasi','ditolak'];
        if ($status !== '' && !in_array($status, $allowedStatus, true)) $status = '';

        // Jumlah baris per halaman dipilih user (whitelist agar tidak ada nilai aneh)
        $perPageOptions = [10, 20, 30, 40, 50];
        $perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : 10;
        if (!in_array($perPage, $perPageOptions, true)) {
            $perPage = 10;
        }
        $page = max(1, (int)($_GET['page'] ?? 1));

        $total = $this->transaksiModel->countBySeksiFiltered($userId, $status ?: null, $bulan, $tahun, $q ?: null, $inputDari, $inputSampai);
        $totalPages = max(1, (int)ceil($total / $perPage));
        if ($page > $totalPages) $page = $totalPages;
        $offset = ($page - 1) * $perPage;

        $transaksis = $this->transaksiModel->getBySeksiFiltered($userId, $status ?: null, $bulan, $tahun, $q ?: null, $perPage, $offset, $inputDari, $inputSampai);

        // Notifikasi "Kota Tujuan" untuk tombol SPD PDF (lihat aplikasi Surat Tugas).
        $kotaTujuanKosongMap = $this->buildKotaTujuanKosongMap($transaksis);

        $hasFilter = ($status !== '' || $bulan !== null || $tahun !== null || $q !== '' || $inputDari !== null || $inputSampai !== null);
        $filters = ['status'=>$status,'bulan'=>$bulan,'tahun'=>$tahun,'q'=>$q,'input_dari'=>$inputDari,'input_sampai'=>$inputSampai,'per_page'=>$perPage];

        // Opsi A: hitung counter per pill hormati filter lain (ignore status) — 1 query GROUP BY, bukan N+1
        $statusCounts = $this->transaksiModel->getStatusCountsBySeksi($userId, $bulan, $tahun, $q ?: null, $inputDari, $inputSampai);

        // Rekap nominal (total uang + per status) untuk seluruh hasil filter, bukan per halaman.
        $rekapNominal = $this->transaksiModel->getNominalRekapBySeksi($userId, $bulan, $tahun, $q ?: null, $inputDari, $inputSampai);

        // tahun list untuk dropdown (dari transaksi user)
        $tahunList = [];
        try {
            $db = \Database::getConnection();
            $stmt = $db->prepare("SELECT DISTINCT YEAR(tanggal) as y FROM transaksi WHERE input_by=? ORDER BY y DESC");
            $stmt->execute([$userId]);
            $tahunList = array_column($stmt->fetchAll(), 'y');
        } catch (\Throwable $e) { $tahunList = []; }
        if (empty($tahunList)) $tahunList = [(int)date('Y')];

        $pagination = ['page'=>$page,'perPage'=>$perPage,'perPageOptions'=>$perPageOptions,'total'=>$total,'totalPages'=>$totalPages,'baseUrl'=>base_url('seksi/transaksi')];

        $pageTitle = 'Transaksi Saya';
        $activePage = 'transaksi';
        $viewFile = __DIR__ . '/../../views/seksi/transaksi_index.php';
        include __DIR__ . '/../../views/layout_seksi.php';
    }

    /**
     * Form input transaksi baru oleh seksi.
     */
    public function create(): void
    {
        $this->requireSeksi();
        $db = \Database::getConnection();
        $seksiId = $this->userSeksiId();

        // Program yang boleh diakses (admin: semua, seksi: milik seksi ini)
        $programs = $this->programsForUser($db, $seksiId);

        $pageTitle = 'Tambah Transaksi';
        $activePage = 'transaksicreate';
        $viewFile = __DIR__ . '/../../views/seksi/transaksi_form.php';
        $transaksi = null;
        $action = 'store';
        include __DIR__ . '/../../views/layout_seksi.php';
    }

    /**
     * Simpan transaksi baru oleh seksi (status 'diajukan').
     */
    public function store(): void
    {
        $this->requireSeksi();
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $seksiId = $this->userSeksiId();
        $db = \Database::getConnection();

        // Cek apakah input berupa batch multi-baris (items)
        if (isset($_POST['items']) && is_array($_POST['items']) && count($_POST['items']) > 0) {
            $this->storeBatchItems($_POST, $db, $userId, $seksiId);
            return;
        }

        $nilaiTransaksi = (float) str_replace(['.', ','], '', $_POST['nilai'] ?? '');
        $errors = $this->validate($_POST, $db, $seksiId);

        $jenisTransaksi = in_array($_POST['jenis_transaksi'] ?? '', ['perjalanan_dinas', 'belanja', 'honorarium', 'lainnya'], true)
            ? $_POST['jenis_transaksi']
            : 'lainnya';

        // Guard keras: satu pegawai pada satu Surat Tugas hanya boleh punya
        // SATU transaksi perjalanan dinas (status selain 'ditolak'). Tidak ada
        // lagi jalur konfirmasi untuk melanjutkan pengajuan dobel.
        if (empty($errors) && $jenisTransaksi === 'perjalanan_dinas') {
            $duplikat = $this->collectPerjadinDuplikat([[
                'surat_tugas_ref_id' => $_POST['surat_tugas_ref_id'] ?? 0,
                'nomor_surat_tugas' => $_POST['nomor_surat_tugas'] ?? '',
                'pegawai_nip' => $_POST['pegawai_nip'] ?? '',
                'nama_penerima' => $_POST['nama_penerima'] ?? '',
            ]]);
            if ($duplikat !== []) {
                $errors[] = $this->duplikatMessage($duplikat);
            }
        }

        // Kunci input: pengajuan yang melebihi sisa pagu tidak boleh disimpan.
        $rekeningId = (int) ($_POST['rekening_id'] ?? 0);
        if (empty($errors)) {
            if (!$this->rekeningMilikSeksi($rekeningId, $seksiId, $db)) {
                $errors[] = $this->isAdmin()
                    ? 'Rekening tidak ditemukan'
                    : 'Rekening tidak valid untuk seksi Anda';
            } else {
                $derivedSeksiId = $this->seksiIdUntukRekening($rekeningId, $seksiId, $db);
                if ($derivedSeksiId <= 0) {
                    $errors[] = 'Rekening tidak memiliki seksi — pastikan Sub Kegiatan sudah dikonfigurasi dengan benar';
                } else {
                    $seksiId = $derivedSeksiId;
                    $blokir = $this->blokirMelebihiSisaAnggaran(
                        $nilaiTransaksi,
                        $rekeningId,
                        (string) ($_POST['tanggal'] ?? ''),
                        $db
                    );
                    if ($blokir !== null) {
                        $errors[] = $blokir;
                    }
                }
            }
        }

        if (!empty($errors)) {
            $programs = $this->programsForUser($db, $seksiId);
            $pageTitle = 'Tambah Transaksi';
            $activePage = 'transaksicreate';
            $viewFile = __DIR__ . '/../../views/seksi/transaksi_form.php';
            $transaksi = $_POST;
            $action = 'store';
            $validationErrors = $errors;
            include __DIR__ . '/../../views/layout_seksi.php';
            return;
        }

        $id = $this->transaksiModel->createSeksi(
            $_POST['tanggal'],
            $seksiId,
            (int) $_POST['rekening_id'],
            trim($_POST['uraian']),
            $nilaiTransaksi,
            trim($_POST['nomor_bukti']),
            $userId,
            !empty(trim($_POST['nama_penerima'] ?? '')) ? trim($_POST['nama_penerima']) : null,
            $jenisTransaksi,
            !empty(trim($_POST['nomor_surat_tugas'] ?? '')) ? trim($_POST['nomor_surat_tugas']) : null,
            !empty($_POST['tanggal_surat_tugas']) ? $_POST['tanggal_surat_tugas'] : null,
            !empty($_POST['tanggal_pelaksanaan']) ? $_POST['tanggal_pelaksanaan'] : null,
            !empty(trim($_POST['lokasi_kegiatan'] ?? '')) ? trim($_POST['lokasi_kegiatan']) : null,
            !empty($_POST['surat_tugas_ref_id']) ? (int) $_POST['surat_tugas_ref_id'] : null,
            null,
            'UP'
        );

        $this->logAudit($userId, 'input_transaksi_seksi', 'transaksi', $id, 'Input transaksi oleh seksi menunggu verifikasi');

        $this->redirectWithMessage(base_url('seksi/transaksi'), 'success', 'Transaksi diajukan. Menunggu verifikasi admin.');
    }

    /**
     * Simpan batch item transaksi (misal dari multi-select Surat Tugas)
     */
    private function storeBatchItems(array $post, \PDO $db, int $userId, int $seksiId): void
    {
        $rekeningId = (int) ($post['rekening_id'] ?? 0);
        if (!$rekeningId || !$this->rekeningMilikSeksi($rekeningId, $seksiId, $db)) {
            $this->redirectWithMessage(base_url('seksi/transaksi/create'), 'error', 'Rekening belanja wajib dipilih dan harus valid untuk seksi Anda.');
            return;
        }
        $seksiId = $this->seksiIdUntukRekening($rekeningId, $seksiId, $db);
        if ($seksiId <= 0) {
            $this->redirectWithMessage(base_url('seksi/transaksi/create'), 'error', 'Rekening tidak memiliki seksi — periksa konfigurasi Sub Kegiatan.');
            return;
        }

        $tanggal = !empty($post['tanggal']) ? $post['tanggal'] : date('Y-m-d');
        $items = $post['items'];
        $createdCount = 0;
        $errors = [];

        // Guard keras: tolak seluruh pengajuan bila salah satu pegawai sudah
        // punya transaksi perjalanan dinas pada Surat Tugas yang sama.
        $duplikat = $this->collectPerjadinDuplikat($items);
        if ($duplikat !== []) {
            $this->redirectWithMessage(base_url('seksi/transaksi/create'), 'error', $this->duplikatMessage($duplikat));
            return;
        }
        // Guard dalam satu pengajuan: pegawai yang sama tidak boleh muncul 2x.
        $duplikatBatch = $this->collectDuplikatDalamBatch($items);
        if ($duplikatBatch !== []) {
            $this->redirectWithMessage(base_url('seksi/transaksi/create'), 'error', $this->duplikatBatchMessage($duplikatBatch));
            return;
        }

        // Kunci input: batalkan SELURUH batch sebelum ada baris tersimpan bila
        // total pengajuan melebihi sisa pagu rekening.
        $blokir = $this->blokirMelebihiSisaAnggaran(
            $this->totalPengajuanItems($items),
            $rekeningId,
            (string) $tanggal,
            $db
        );
        if ($blokir !== null) {
            $this->redirectWithMessage(base_url('seksi/transaksi/create'), 'error', $blokir);
            return;
        }

        // Instansiasi model rincian biaya (reuse koneksi yang sama)
        $rincianBiayaModel = new \App\Models\RincianBiaya($db);

        foreach ($items as $idx => $item) {
            $nomorBukti   = trim($item['nomor_bukti'] ?? '');
            $uraian       = trim($item['uraian'] ?? '');
            $rawNilai     = str_replace(['.', ','], '', $item['nilai'] ?? '0');
            $nilai        = (float) $rawNilai;
            $namaPenerima = trim($item['nama_penerima'] ?? '');
            $pegawaiNip   = trim($item['pegawai_nip'] ?? '');

            // Proses rincian komponen terlebih dahulu jika ada
            $komponen = $item['komponen'] ?? [];
            $detailsValid = [];
            $totalRincian = 0;
            if (is_array($komponen)) {
                foreach ($komponen as $k) {
                    $namaK = trim($k['nama_komponen'] ?? '');
                    if ($namaK === '') continue;
                    $harga  = (float) str_replace(['.', ','], ['', '.'], $k['harga_satuan'] ?? '0');
                    $hari   = isset($k['jumlah_hari']) && $k['jumlah_hari'] !== '' ? (float) $k['jumlah_hari'] : null;
                    $jml    = (float) str_replace(['.', ','], ['', '.'], $k['jumlah'] ?? '0');
                    if ($jml <= 0) $jml = $hari !== null ? $harga * $hari : $harga;
                    $detailsValid[] = [
                        'nama_komponen' => $namaK,
                        'harga_satuan'  => $harga,
                        'jumlah_hari'   => $hari,
                        'jumlah'        => $jml,
                        'keterangan'    => trim($k['keterangan'] ?? '') ?: null,
                    ];
                    $totalRincian += $jml;
                }
            }

            // Jika nilai transaksi belum terisi atau 0 tapi ada total rincian, otomatis gunakan total rincian
            if ($nilai <= 0 && $totalRincian > 0) {
                $nilai = $totalRincian;
            }

            if ($nomorBukti === '' || $uraian === '' || $nilai <= 0 || $namaPenerima === '') {
                $errors[] = "Baris #" . ($idx + 1) . " (" . ($namaPenerima ?: 'Penerima') . "): Nama penerima, nomor bukti, uraian, dan nilai harus valid.";
                continue;
            }

            // Ditetapkan sejumlah & dibayar semula: jika belum terisi, otomatis gunakan total rincian
            $ditetapkanRaw = (float) str_replace(['.', ','], ['', '.'], $item['ditetapkan_sejumlah'] ?? '0');
            $dibayarRaw    = (float) str_replace(['.', ','], ['', '.'], $item['dibayar_semula'] ?? '0');
            if ($ditetapkanRaw <= 0 && $totalRincian > 0) {
                $ditetapkanRaw = $totalRincian;
            }
            if ($dibayarRaw <= 0 && $totalRincian > 0) {
                $dibayarRaw = $totalRincian;
            }

            try {
                $id = $this->transaksiModel->createSeksi(
                    $tanggal,
                    $seksiId,
                    $rekeningId,
                    $uraian,
                    $nilai,
                    $nomorBukti,
                    $userId,
                    $namaPenerima ?: null,
                    'perjalanan_dinas',
                    !empty(trim($item['nomor_surat_tugas'] ?? '')) ? trim($item['nomor_surat_tugas']) : null,
                    !empty($item['tanggal_surat_tugas']) ? $item['tanggal_surat_tugas'] : null,
                    !empty($item['tanggal_pelaksanaan']) ? $item['tanggal_pelaksanaan'] : null,
                    !empty(trim($item['lokasi_kegiatan'] ?? '')) ? trim($item['lokasi_kegiatan']) : null,
                    !empty($item['surat_tugas_ref_id']) ? (int) $item['surat_tugas_ref_id'] : null,
                    $pegawaiNip ?: null,
                    'UP'
                );
                $this->logAudit($userId, 'input_transaksi_seksi', 'transaksi', $id, 'Input batch transaksi Surat Tugas an. ' . $namaPenerima);
                $createdCount++;

                if (!empty($detailsValid)) {
                    $stRefId    = !empty($item['surat_tugas_ref_id']) ? (int) $item['surat_tugas_ref_id'] : 0;
                    $nomorSurat = trim($item['nomor_surat_tugas'] ?? '');
                    $nipToSave  = $pegawaiNip !== '' ? $pegawaiNip : '-';
                    $rincianBiayaModel->upsertDariTransaksi(
                        $id,
                        $stRefId,
                        $nomorSurat,
                        $nipToSave,
                        $namaPenerima ?: 'Pegawai',
                        null, // pangkat tidak tersedia di form batch
                        null, // jabatan tidak tersedia di form batch
                        $ditetapkanRaw,
                        $dibayarRaw,
                        trim($item['tempat_tanggal'] ?? '') ?: null,
                        $userId,
                        $detailsValid
                    );
                }
            } catch (\Throwable $e) {
                $errors[] = "Gagal menyimpan baris #" . ($idx + 1) . ": " . $e->getMessage();
            }
        }

        if ($createdCount > 0) {
            $msg = "Berhasil mengajukan {$createdCount} transaksi perjalanan dinas.";
            if (!empty($errors)) {
                $msg .= " Catatan: " . implode(' ', $errors);
            }
            $this->redirectWithMessage(base_url('seksi/transaksi'), 'success', $msg);
        } else {
            $this->redirectWithMessage(base_url('seksi/transaksi/create'), 'error', 'Gagal menyimpan transaksi: ' . implode(' ', $errors));
        }
    }

    /**
     * Form edit transaksi oleh seksi (hanya status 'diajukan' & 'ditolak', diverifikasi terkunci).
     */
    public function edit(int $id): void
    {
        $this->requireSeksi();
        $db = \Database::getConnection();
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $seksiId = $this->userSeksiId();

        $transaksi = $this->transaksiModel->getById($id);
        if (!$transaksi || (int) $transaksi['input_by'] !== $userId || !in_array($transaksi['status'] ?? '', ['diajukan','ditolak'], true)) {
            $this->redirectWithMessage(base_url('seksi/transaksi'), 'error', 'Transaksi tidak dapat diedit');
            return;
        }

        $rekening = $db->prepare("SELECT * FROM rekening WHERE id = ?");
        $rekening->execute([$transaksi['rekening_id']]);
        $rekeningData = $rekening->fetch();

        $programs = $this->programsForUser($db, $seksiId);

        $transaksi['program_id'] = $rekeningData['program_id'] ?? '';
        $transaksi['kegiatan_id'] = $rekeningData['kegiatan_id'] ?? '';
        $transaksi['sub_kegiatan_id'] = $rekeningData['sub_kegiatan_id'] ?? '';

        // Query item batch + komponen biaya tersimpan
        $batchItemsData = [];
        $stMetadata = null;
        $rincianBiayaModel = new \App\Models\RincianBiaya($db);

        // Jika transaksi memiliki surat_tugas_ref_id, cari seluruh transaksi yang diajukan bersama dalam batch ini
        if (!empty($transaksi['surat_tugas_ref_id'])) {
            $stmtBatch = $db->prepare("
                SELECT t.*
                FROM transaksi t
                WHERE t.surat_tugas_ref_id = ?
                  AND t.seksi_id = ?
                  AND t.input_by = ?
                  AND t.status IN ('diajukan', 'ditolak')
                ORDER BY t.id ASC
            ");
            $batchSeksiId = $this->isAdmin() ? (int) ($transaksi['seksi_id'] ?? 0) : $seksiId;
            $stmtBatch->execute([$transaksi['surat_tugas_ref_id'], $batchSeksiId, $userId]);
            $rawBatch = $stmtBatch->fetchAll(\PDO::FETCH_ASSOC);
        } else {
            $rawBatch = [$transaksi];
        }

        if (empty($rawBatch)) {
            $rawBatch = [$transaksi];
        } else {
            // Pastikan $transaksi saat ini ada di dalam list
            $foundCurrent = false;
            foreach ($rawBatch as $b) {
                if ((int) $b['id'] === (int) $transaksi['id']) {
                    $foundCurrent = true;
                    break;
                }
            }
            if (!$foundCurrent) {
                array_unshift($rawBatch, $transaksi);
            }
        }

        $hasAnyComponents = false;
        foreach ($rawBatch as $itemTrx) {
            $rb = $rincianBiayaModel->getByTransaksiId((int) $itemTrx['id']);

            // Fallback jika belum terlink by transaksi_id tapi punya surat_tugas_id & nip
            if (!$rb && !empty($itemTrx['surat_tugas_ref_id']) && !empty($itemTrx['pegawai_nip'])) {
                $stmtFallback = $db->prepare("
                    SELECT id FROM rincian_biaya_perjalanan_dinas
                    WHERE surat_tugas_id = ? AND pegawai_nip = ? LIMIT 1
                ");
                $stmtFallback->execute([(int) $itemTrx['surat_tugas_ref_id'], $itemTrx['pegawai_nip']]);
                $rbId = $stmtFallback->fetchColumn();
                if ($rbId) {
                    $rb = $rincianBiayaModel->getByIdWithDetails((int) $rbId);
                }
            }

            $details = [];
            if ($rb && !empty($rb['details'])) {
                $hasAnyComponents = true;
                foreach ($rb['details'] as $d) {
                    $details[] = [
                        'nama_komponen' => $d['nama_komponen'] ?? '',
                        'harga_satuan'  => (float) ($d['harga_satuan'] ?? 0),
                        'jumlah_hari'   => isset($d['jumlah_hari']) && $d['jumlah_hari'] !== null ? (float) $d['jumlah_hari'] : '',
                        'jumlah'        => (float) ($d['jumlah'] ?? 0),
                        'keterangan'    => $d['keterangan'] ?? '',
                    ];
                }
            }

            $ditetapkan = isset($rb['header']['ditetapkan_sejumlah']) && (float) $rb['header']['ditetapkan_sejumlah'] > 0
                ? (float) $rb['header']['ditetapkan_sejumlah']
                : (float) $itemTrx['nilai'];
            $dibayar = isset($rb['header']['dibayar_semula']) && (float) $rb['header']['dibayar_semula'] > 0
                ? (float) $rb['header']['dibayar_semula']
                : (float) $itemTrx['nilai'];
            $tempatTgl = !empty($rb['header']['tempat_tanggal'])
                ? $rb['header']['tempat_tanggal']
                : '';

            $batchItemsData[] = [
                'id'                  => (int) $itemTrx['id'],
                'nama_penerima'       => $itemTrx['nama_penerima'] ?? '',
                'pegawai_nip'         => $itemTrx['pegawai_nip'] ?? '',
                'nomor_surat_tugas'   => $itemTrx['nomor_surat_tugas'] ?? '',
                'tanggal_surat_tugas' => $itemTrx['tanggal_surat_tugas'] ?? '',
                'tanggal_pelaksanaan' => $itemTrx['tanggal_pelaksanaan'] ?? '',
                'surat_tugas_ref_id'  => $itemTrx['surat_tugas_ref_id'] ?? '',
                'nomor_bukti'         => $itemTrx['nomor_bukti'] ?? '',
                'nilai'               => (float) $itemTrx['nilai'],
                'uraian'              => $itemTrx['uraian'] ?? '',
                'ditetapkan_sejumlah' => $ditetapkan,
                'dibayar_semula'      => $dibayar,
                'tempat_tanggal'      => $tempatTgl,
                'komponen'            => $details,
            ];
        }

        $stMetadata = null;
        $stRefId = !empty($transaksi['surat_tugas_ref_id']) ? (int) $transaksi['surat_tugas_ref_id'] : 0;
        $stNomor = trim($transaksi['nomor_surat_tugas'] ?? '');
        if (!$stNomor && !empty($transaksi['uraian'])) {
            if (preg_match('/Surat\s+(?:Perintah\s+)?Tugas\s+No\.?:\s*([^\s,]+)/i', $transaksi['uraian'], $mST)) {
                $stNomor = trim($mST[1]);
            }
        }

        if ($stRefId > 0 || !empty($stNomor)) {
            $stMetadata = [
                'id'              => $stRefId,
                'nomor_surat'     => $stNomor,
                'tanggal_surat'   => $transaksi['tanggal_surat_tugas'] ?? '',
                'tanggal_mulai'   => $transaksi['tanggal_pelaksanaan'] ?? '',
                'tanggal_selesai' => '',
                'lokasi'          => $transaksi['lokasi_kegiatan'] ?? '',
                'untuk'           => '',
            ];
            try {
                require_once __DIR__ . '/../../config/database_surat_tugas.php';
                $dbST = \DatabaseSuratTugas::getConnection();
                if ($dbST) {
                    if ($stRefId > 0) {
                        $stQuery = $dbST->prepare("SELECT id, nomor_surat, untuk, tanggal_mulai, tanggal_selesai, kota_tujuan FROM surat_tugas WHERE id = ? LIMIT 1");
                        $stQuery->execute([$stRefId]);
                    } else {
                        // Cari nomor_surat langsung atau substring nomor urut (contoh: 2605)
                        $rawNo = $stNomor;
                        if (preg_match('/\/([0-9]+)\//', $stNomor, $mRaw)) {
                            $rawNo = $mRaw[1];
                        } elseif (preg_match('/([0-9]+)/', $stNomor, $mRaw)) {
                            $rawNo = $mRaw[1];
                        }
                        $stQuery = $dbST->prepare("SELECT id, nomor_surat, untuk, tanggal_mulai, tanggal_selesai, kota_tujuan FROM surat_tugas WHERE nomor_surat = ? OR nomor_surat LIKE ? LIMIT 1");
                        $stQuery->execute([$stNomor, "%{$rawNo}%"]);
                    }
                    $stRow = $stQuery->fetch(\PDO::FETCH_ASSOC);
                    if ($stRow) {
                        $stMetadata['id'] = (int) $stRow['id'];
                        $stMetadata['untuk'] = $stRow['untuk'] ?? '';
                        $stMetadata['tanggal_mulai'] = $stRow['tanggal_mulai'] ?? $stMetadata['tanggal_mulai'];
                        $stMetadata['tanggal_selesai'] = $stRow['tanggal_selesai'] ?? '';
                        $stMetadata['kota_tujuan'] = $stRow['kota_tujuan'] ?? '';
                        if (empty($stMetadata['nomor_surat'])) {
                            $stMetadata['nomor_surat'] = $stRow['nomor_surat'] ?? '';
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Fallback aman jika database ST tidak dapat dihubungi
            }
        }

        // Syarat masuk mode batch saat edit:
        // 1. Jumlah item > 1 ATAU
        // 2. Transaksi memiliki komponen rincian biaya tersimpan ($hasAnyComponents === true)
        if (count($batchItemsData) <= 1 && !$hasAnyComponents) {
            $batchItemsData = [];
        }

        $pageTitle = 'Edit Transaksi';
        $activePage = 'transaksi';
        $viewFile = __DIR__ . '/../../views/seksi/transaksi_form.php';
        $action = 'update/' . $id;
        include __DIR__ . '/../../views/layout_seksi.php';
    }

    /**
     * Update transaksi oleh seksi (hanya status 'diajukan' & 'ditolak', diverifikasi terkunci).
     */
    public function update(int $id): void
    {
        $this->requireSeksi();
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $seksiId = $this->userSeksiId();
        $db = \Database::getConnection();

        $existing = $this->transaksiModel->getById($id);
        if (!$existing || (int) $existing['input_by'] !== $userId || !in_array($existing['status'] ?? '', ['diajukan','ditolak'], true)) {
            $this->redirectWithMessage(base_url('seksi/transaksi'), 'error', 'Transaksi tidak dapat diedit');
            return;
        }

        // Cek jika update berupa batch items
        if (isset($_POST['items']) && is_array($_POST['items']) && count($_POST['items']) > 0) {
            $this->updateBatchItems($id, $_POST, $db, $userId, $seksiId);
            return;
        }

        $errors = $this->validate($_POST, $db, $seksiId);
        if (!empty($errors)) {
            $_SESSION['flash_message'] = implode(' | ', $errors);
            $_SESSION['flash_type'] = 'error';
            header('Location: ' . base_url('seksi/transaksi/edit/' . $id));
            exit;
        }

        $rekeningId = (int) ($_POST['rekening_id'] ?? 0);
        if (!$this->rekeningMilikSeksi($rekeningId, $seksiId, $db)) {
            $this->redirectWithMessage(base_url('seksi/transaksi'), 'error', 'Rekening tidak valid untuk seksi Anda');
            return;
        }
        $seksiId = $this->seksiIdUntukRekening($rekeningId, $seksiId, $db);
        if ($seksiId <= 0) {
            $this->redirectWithMessage(base_url('seksi/transaksi'), 'error', 'Rekening tidak memiliki seksi — periksa konfigurasi Sub Kegiatan.');
            return;
        }

        // Kunci input: perubahan nilai juga tidak boleh melebihi sisa pagu.
        // Transaksi yang sedang diedit dikecualikan dari hitungan komitmen.
        $nilaiTransaksi = (float) str_replace(['.', ','], '', $_POST['nilai']);
        $blokir = $this->blokirMelebihiSisaAnggaran(
            $nilaiTransaksi,
            (int) $_POST['rekening_id'],
            (string) $_POST['tanggal'],
            $db,
            [$id]
        );
        if ($blokir !== null) {
            $_SESSION['flash_message'] = $blokir;
            $_SESSION['flash_type'] = 'error';
            header('Location: ' . base_url('seksi/transaksi/edit/' . $id));
            exit;
        }

        $jenisTransaksi = in_array($_POST['jenis_transaksi'] ?? '', ['perjalanan_dinas', 'belanja', 'honorarium', 'lainnya'], true)
            ? $_POST['jenis_transaksi']
            : 'lainnya';

        // Guard keras saat edit: jangan sampai perubahan ST/pegawai membuat
        // transaksi ini bentrok dengan transaksi lain. Dirinya dikecualikan.
        if ($jenisTransaksi === 'perjalanan_dinas') {
            $duplikat = $this->collectPerjadinDuplikat([[
                'surat_tugas_ref_id' => $_POST['surat_tugas_ref_id'] ?? 0,
                'nomor_surat_tugas' => $_POST['nomor_surat_tugas'] ?? '',
                'pegawai_nip' => $_POST['pegawai_nip'] ?? ($existing['pegawai_nip'] ?? ''),
                'nama_penerima' => $_POST['nama_penerima'] ?? '',
            ]], [$id]);
            if ($duplikat !== []) {
                $_SESSION['flash_message'] = $this->duplikatMessage($duplikat);
                $_SESSION['flash_type'] = 'error';
                header('Location: ' . base_url('seksi/transaksi/edit/' . $id));
                exit;
            }
        }

        $ok = $this->transaksiModel->updateSeksi(
            $id,
            $userId,
            $_POST['tanggal'],
            $seksiId,
            (int) $_POST['rekening_id'],
            trim($_POST['uraian']),
            $nilaiTransaksi,
            trim($_POST['nomor_bukti']),
            !empty(trim($_POST['nama_penerima'] ?? '')) ? trim($_POST['nama_penerima']) : null,
            $jenisTransaksi,
            !empty(trim($_POST['nomor_surat_tugas'] ?? '')) ? trim($_POST['nomor_surat_tugas']) : null,
            !empty($_POST['tanggal_surat_tugas']) ? $_POST['tanggal_surat_tugas'] : null,
            !empty($_POST['tanggal_pelaksanaan']) ? $_POST['tanggal_pelaksanaan'] : null,
            !empty(trim($_POST['lokasi_kegiatan'] ?? '')) ? trim($_POST['lokasi_kegiatan']) : null,
            !empty($_POST['surat_tugas_ref_id']) ? (int) $_POST['surat_tugas_ref_id'] : null,
            \App\Models\Transaksi::normalizeSumberDana($_POST['sumber_dana'] ?? 'UP')
        );

        $this->logAudit($userId, 'update_transaksi_seksi', 'transaksi', $id, $ok ? 'Update transaksi seksi' : 'Gagal update transaksi seksi');
        $this->redirectWithMessage(base_url('seksi/transaksi'), $ok ? 'success' : 'error', $ok ? 'Transaksi berhasil diperbarui' : 'Transaksi tidak dapat diperbarui');
    }

    /**
     * Simpan update batch item transaksi beserta rincian komponen biaya
     */
    private function updateBatchItems(int $sourceId, array $post, \PDO $db, int $userId, int $seksiId): void
    {
        $rekeningId = (int) ($post['rekening_id'] ?? 0);
        if (!$rekeningId || !$this->rekeningMilikSeksi($rekeningId, $seksiId, $db)) {
            $this->redirectWithMessage(base_url('seksi/transaksi/edit/' . $sourceId), 'error', 'Rekening belanja wajib dipilih dan harus valid untuk seksi Anda.');
            return;
        }
        $seksiId = $this->seksiIdUntukRekening($rekeningId, $seksiId, $db);
        if ($seksiId <= 0) {
            $this->redirectWithMessage(base_url('seksi/transaksi/edit/' . $sourceId), 'error', 'Rekening tidak memiliki seksi — periksa konfigurasi Sub Kegiatan.');
            return;
        }

        $tanggal = !empty($post['tanggal']) ? $post['tanggal'] : date('Y-m-d');
        $items = $post['items'];
        $updatedCount = 0;
        $errors = [];

        $rincianBiayaModel = new \App\Models\RincianBiaya($db);

        // Kunci input: total batch tidak boleh melebihi sisa pagu. Baris yang
        // sedang diedit dikecualikan agar nilainya tidak dihitung dua kali.
        $excludeIds = [];
        foreach ($items as $item) {
            $itemId = (int) ($item['id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }
            $row = $this->transaksiModel->getById($itemId);
            if ($row
                && (int) ($row['input_by'] ?? 0) === $userId
                && in_array($row['status'] ?? '', ['diajukan', 'ditolak'], true)) {
                $excludeIds[] = $itemId;
            }
        }
        $blokir = $this->blokirMelebihiSisaAnggaran(
            $this->totalPengajuanItems($items),
            $rekeningId,
            (string) $tanggal,
            $db,
            $excludeIds
        );
        if ($blokir !== null) {
            $this->redirectWithMessage(base_url('seksi/transaksi/edit/' . $sourceId), 'error', $blokir);
            return;
        }

        // Guard keras saat edit batch: baris yang sedang diedit dikecualikan,
        // tetapi bentrok dengan transaksi lain / duplikat dalam batch ditolak.
        $duplikat = $this->collectPerjadinDuplikat($items, $excludeIds);
        if ($duplikat !== []) {
            $this->redirectWithMessage(base_url('seksi/transaksi/edit/' . $sourceId), 'error', $this->duplikatMessage($duplikat));
            return;
        }
        $duplikatBatch = $this->collectDuplikatDalamBatch($items);
        if ($duplikatBatch !== []) {
            $this->redirectWithMessage(base_url('seksi/transaksi/edit/' . $sourceId), 'error', $this->duplikatBatchMessage($duplikatBatch));
            return;
        }

        foreach ($items as $idx => $item) {
            $itemId       = !empty($item['id']) ? (int) $item['id'] : null;
            $nomorBukti   = trim($item['nomor_bukti'] ?? '');
            $uraian       = trim($item['uraian'] ?? '');
            $rawNilai     = str_replace(['.', ','], '', $item['nilai'] ?? '0');
            $nilai        = (float) $rawNilai;
            $namaPenerima = trim($item['nama_penerima'] ?? '');
            $pegawaiNip   = trim($item['pegawai_nip'] ?? '');

            // Proses rincian komponen biaya
            $komponen = $item['komponen'] ?? [];
            $detailsValid = [];
            $totalRincian = 0;
            if (is_array($komponen)) {
                foreach ($komponen as $k) {
                    $namaK = trim($k['nama_komponen'] ?? '');
                    if ($namaK === '') continue;
                    $harga = (float) str_replace(['.', ','], ['', '.'], $k['harga_satuan'] ?? '0');
                    $hari  = isset($k['jumlah_hari']) && $k['jumlah_hari'] !== '' ? (float) $k['jumlah_hari'] : null;
                    $jml   = (float) str_replace(['.', ','], ['', '.'], $k['jumlah'] ?? '0');
                    if ($jml <= 0) $jml = $hari !== null ? $harga * $hari : $harga;
                    $detailsValid[] = [
                        'nama_komponen' => $namaK,
                        'harga_satuan'  => $harga,
                        'jumlah_hari'   => $hari,
                        'jumlah'        => $jml,
                        'keterangan'    => trim($k['keterangan'] ?? '') ?: null,
                    ];
                    $totalRincian += $jml;
                }
            }

            if ($nilai <= 0 && $totalRincian > 0) {
                $nilai = $totalRincian;
            }

            if ($nomorBukti === '' || $uraian === '' || $nilai <= 0 || $namaPenerima === '') {
                $errors[] = "Baris #" . ($idx + 1) . " (" . ($namaPenerima ?: 'Penerima') . "): Nama penerima, nomor bukti, uraian, dan nilai harus valid.";
                continue;
            }

            $ditetapkanRaw = (float) str_replace(['.', ','], ['', '.'], $item['ditetapkan_sejumlah'] ?? '0');
            $dibayarRaw    = (float) str_replace(['.', ','], ['', '.'], $item['dibayar_semula'] ?? '0');
            if ($ditetapkanRaw <= 0 && $totalRincian > 0) {
                $ditetapkanRaw = $totalRincian;
            }
            if ($dibayarRaw <= 0 && $totalRincian > 0) {
                $dibayarRaw = $totalRincian;
            }

            $stRefId      = !empty($item['surat_tugas_ref_id']) ? (int) $item['surat_tugas_ref_id'] : null;
            $nomorSurat   = !empty(trim($item['nomor_surat_tugas'] ?? '')) ? trim($item['nomor_surat_tugas']) : null;
            $tglSurat     = !empty($item['tanggal_surat_tugas']) ? $item['tanggal_surat_tugas'] : null;
            $tglPelaksana = !empty($item['tanggal_pelaksanaan']) ? $item['tanggal_pelaksanaan'] : null;
            $lokasi       = !empty(trim($item['lokasi_kegiatan'] ?? '')) ? trim($item['lokasi_kegiatan']) : null;

            try {
                $targetId = null;
                if ($itemId) {
                    $check = $this->transaksiModel->getById($itemId);
                    if ($check && (int) $check['input_by'] === $userId && in_array($check['status'] ?? '', ['diajukan', 'ditolak'], true)) {
                        $this->transaksiModel->updateSeksi(
                            $itemId,
                            $userId,
                            $tanggal,
                            $seksiId,
                            $rekeningId,
                            $uraian,
                            $nilai,
                            $nomorBukti,
                            $namaPenerima ?: null,
                            'perjalanan_dinas',
                            $nomorSurat,
                            $tglSurat,
                            $tglPelaksana,
                            $lokasi,
                            $stRefId,
                            \App\Models\Transaksi::normalizeSumberDana($post['sumber_dana'] ?? 'UP')
                        );
                        if ($pegawaiNip) {
                            $db->prepare("UPDATE transaksi SET pegawai_nip = ? WHERE id = ?")->execute([$pegawaiNip, $itemId]);
                        }
                        $targetId = $itemId;
                        $updatedCount++;
                    }
                }

                if (!$targetId) {
                    $targetId = $this->transaksiModel->createSeksi(
                        $tanggal,
                        $seksiId,
                        $rekeningId,
                        $uraian,
                        $nilai,
                        $nomorBukti,
                        $userId,
                        $namaPenerima ?: null,
                        'perjalanan_dinas',
                        $nomorSurat,
                        $tglSurat,
                        $tglPelaksana,
                        $lokasi,
                        $stRefId,
                        $pegawaiNip ?: null,
                        'UP'
                    );
                    $updatedCount++;
                }

                if (!empty($detailsValid) && $targetId) {
                    $nipToSave  = $pegawaiNip !== '' ? $pegawaiNip : '-';
                    $rincianBiayaModel->upsertDariTransaksi(
                        $targetId,
                        $stRefId ?: 0,
                        $nomorSurat ?: '',
                        $nipToSave,
                        $namaPenerima ?: 'Pegawai',
                        null,
                        null,
                        $ditetapkanRaw,
                        $dibayarRaw,
                        trim($item['tempat_tanggal'] ?? '') ?: null,
                        $userId,
                        $detailsValid
                    );
                }
            } catch (\Throwable $e) {
                $errors[] = "Gagal memperbarui baris #" . ($idx + 1) . ": " . $e->getMessage();
            }
        }

        if ($updatedCount > 0) {
            $msg = "Berhasil memperbarui {$updatedCount} transaksi perjalanan dinas.";
            if (!empty($errors)) {
                $msg .= " Catatan: " . implode(' ', $errors);
            }
            $this->logAudit($userId, 'update_transaksi_seksi_batch', 'transaksi', $sourceId, $msg);
            $this->redirectWithMessage(base_url('seksi/transaksi'), 'success', $msg);
        } else {
            $this->redirectWithMessage(base_url('seksi/transaksi/edit/' . $sourceId), 'error', 'Gagal memperbarui transaksi: ' . implode(' ', $errors));
        }
    }

    /**
     * Delete transaksi oleh seksi (hanya status 'diajukan' & 'ditolak', diverifikasi terkunci).
     */
    public function delete(int $id): void
    {
        $this->requireSeksi();
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        $ok = $this->transaksiModel->deleteSeksi($id, $userId);
        $this->logAudit($userId, 'delete_transaksi_seksi', 'transaksi', $id, $ok ? 'Hapus transaksi seksi' : 'Gagal hapus transaksi seksi');
        $this->redirectWithMessage(base_url('seksi/transaksi'), $ok ? 'success' : 'error', $ok ? 'Transaksi berhasil dihapus' : 'Transaksi tidak dapat dihapus');
    }

    /**
     * AJAX: Kegiatan milik seksi user (berdasarkan program_id).
     */
    public function getKegiatans(): void
    {
        $this->requireSeksi();
        header('Content-Type: application/json');
        $db = \Database::getConnection();
        $seksiId = $this->userSeksiId();
        $programId = (int) ($_GET['program_id'] ?? 0);

        if (!$programId) {
            echo json_encode([]);
            exit;
        }

        if ($this->isAdmin()) {
            $stmt = $db->prepare("
                SELECT DISTINCT k.id, k.kode_kegiatan, k.nama_kegiatan
                FROM kegiatan k
                INNER JOIN sub_kegiatan sk ON sk.kegiatan_id = k.id
                WHERE k.program_id = ?
                ORDER BY k.kode_kegiatan ASC
            ");
            $stmt->execute([$programId]);
        } else {
            $stmt = $db->prepare("
                SELECT DISTINCT k.id, k.kode_kegiatan, k.nama_kegiatan
                FROM kegiatan k
                INNER JOIN sub_kegiatan sk ON sk.kegiatan_id = k.id
                WHERE k.program_id = ? AND sk.seksi_id = ?
                ORDER BY k.kode_kegiatan ASC
            ");
            $stmt->execute([$programId, $seksiId]);
        }
        echo json_encode($stmt->fetchAll());
        exit;
    }

    /**
     * AJAX: Sub kegiatan milik seksi user (berdasarkan kegiatan_id).
     */
    public function getSubKegiatans(): void
    {
        $this->requireSeksi();
        header('Content-Type: application/json');
        $db = \Database::getConnection();
        $seksiId = $this->userSeksiId();
        $kegiatanId = (int) ($_GET['kegiatan_id'] ?? 0);

        if (!$kegiatanId) {
            echo json_encode([]);
            exit;
        }

        if ($this->isAdmin()) {
            $stmt = $db->prepare("
                SELECT id, kode_sub_kegiatan, nama_sub_kegiatan
                FROM sub_kegiatan
                WHERE kegiatan_id = ?
                ORDER BY kode_sub_kegiatan ASC
            ");
            $stmt->execute([$kegiatanId]);
        } else {
            $stmt = $db->prepare("
                SELECT id, kode_sub_kegiatan, nama_sub_kegiatan
                FROM sub_kegiatan
                WHERE kegiatan_id = ? AND seksi_id = ?
                ORDER BY kode_sub_kegiatan ASC
            ");
            $stmt->execute([$kegiatanId, $seksiId]);
        }
        echo json_encode($stmt->fetchAll());
        exit;
    }

    /**
     * AJAX: Rekening milik seksi user (berdasarkan sub_kegiatan_id).
     */
    public function getRekenings(): void
    {
        $this->requireSeksi();
        header('Content-Type: application/json');
        $db = \Database::getConnection();
        $seksiId = $this->userSeksiId();
        $subKegiatanId = (int) ($_GET['sub_kegiatan_id'] ?? 0);

        if (!$subKegiatanId) {
            echo json_encode([]);
            exit;
        }

        // Cek sub_kegiatan milik seksi (admin: semua sub kegiatan boleh diakses)
        if (!$this->isAdmin()) {
            $check = $db->prepare("SELECT COUNT(*) FROM sub_kegiatan WHERE id = ? AND seksi_id = ?");
            $check->execute([$subKegiatanId, $seksiId]);
            if ((int) $check->fetchColumn() === 0) {
                echo json_encode([]);
                exit;
            }
        } else {
            $check = $db->prepare("SELECT COUNT(*) FROM sub_kegiatan WHERE id = ?");
            $check->execute([$subKegiatanId]);
            if ((int) $check->fetchColumn() === 0) {
                echo json_encode([]);
                exit;
            }
        }

        $stmt = $db->prepare("
            SELECT id, kode_rekening, nama_rekening
            FROM rekening
            WHERE sub_kegiatan_id = ?
            ORDER BY kode_rekening ASC
        ");
        $stmt->execute([$subKegiatanId]);
        echo json_encode($stmt->fetchAll());
        exit;
    }

    /**
     * AJAX: Pencarian cepat hierarki klasifikasi milik seksi user (shortcut form).
     * GET ?q=...&mode=sub|rekening — hasil dibatasi seksi_id user.
     */
    public function cariKlasifikasi(): void
    {
        $this->requireSeksi();
        header('Content-Type: application/json');
        try {
            $model = new \App\Models\SubKegiatan(\Database::getConnection());
            $q = trim((string) ($_GET['q'] ?? ''));
            $mode = ($_GET['mode'] ?? 'sub') === 'rekening' ? 'rekening' : 'sub';
            echo json_encode($model->searchHierarchy($this->isAdmin() ? null : $this->userSeksiId(), $q, $mode));
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * AJAX: Generate nomor bukti sementara (draft) otomatis dengan format 123.6.6/GU/DRAFT-nomor_urut/BULAN_ROMAWI/TAHUN
     */
    public function generateNomorBukti(): void
    {
        $this->requireSeksi();
        header('Content-Type: application/json');
        try {
            $tanggal = $_GET['tanggal'] ?? date('Y-m-d');
            $time = strtotime($tanggal) ?: time();
            $bulan = (int) date('m', $time);
            $tahun = (int) date('Y', $time);
            $countRequested = max(1, (int) ($_GET['count'] ?? 1));

            $generated = $this->transaksiModel->getNextNomorBuktiDraft($bulan, $tahun, $countRequested);

            echo json_encode([
                'success' => true,
                'nomor_bukti' => $generated[0],
                'list' => $generated
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * AJAX: Sisa pagu anggaran rekening untuk tahun transaksi (hanya dikurangi transaksi 'diverifikasi')
     */
    public function getSisaPagu(): void
    {
        $this->requireSeksi();
        header('Content-Type: application/json');
        $db = \Database::getConnection();
        $seksiId = $this->userSeksiId();

        $rekeningId = (int) ($_GET['rekening_id'] ?? 0);
        $tahun = (int) ($_GET['tahun'] ?? (int) date('Y'));

        if (!$rekeningId || !$this->rekeningMilikSeksi($rekeningId, $seksiId, $db)) {
            echo json_encode(['pagu' => null, 'sisa_pagu' => null]);
            exit;
        }

        // Pagu rekening tahun tsb
        $stmtPagu = $db->prepare("SELECT nilai_pagu FROM pagu WHERE rekening_id = ? AND tahun = ?");
        $stmtPagu->execute([$rekeningId, $tahun]);
        $paguVal = $stmtPagu->fetchColumn();

        if ($paguVal === false) {
            echo json_encode(['pagu' => null, 'sisa_pagu' => null, 'message' => 'Pagu belum ditetapkan']);
            exit;
        }

        $pagu = (float) $paguVal;
        // Sisa untuk pengajuan = pagu - komitmen (diajukan + diverifikasi).
        // Transaksi yang sedang diedit dikecualikan lewat ?exclude_ids=1,2.
        $excludeIds = $this->validExcludeIds(
            (string) ($_GET['exclude_ids'] ?? ''),
            $rekeningId,
            $seksiId,
            $db
        );
        $komitmen = $this->transaksiModel->getTotalKomitmenByRekeningAndYear($rekeningId, $tahun, $excludeIds);
        $sisaPagu = $pagu - $komitmen;

        echo json_encode([
            'pagu' => $pagu,
            'realisasi' => $komitmen,
            'komitmen' => $komitmen,
            'exclude_ids' => $excludeIds,
            'sisa_pagu' => $sisaPagu,
            'formatted_sisa' => 'Rp ' . number_format($sisaPagu, 0, ',', '.'),
            'formatted_pagu' => 'Rp ' . number_format($pagu, 0, ',', '.'),
        ]);
        exit;
    }

    /**
     * Download BKU (Buku Kas Umum) seksi dalam format Excel.
     *
     * - Mencakup SEMUA status transaksi (diajukan, diverifikasi, ditolak).
     * - Filter bulan & tahun wajib diisi.
     * - Kolom Saldo (running balance) hanya ditampilkan jika role = 'admin'.
     *   Role seksi (tu/rlpm/tkuk) tidak mendapat kolom Saldo.
     * - Format kolom: No, Tanggal, Uraian, No Bukti, Pengeluaran, Status [, Saldo jika admin].
     */
    public function downloadBku(): void
    {
        $this->requireSeksi();

        $bulan = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int) $_GET['bulan'] : null;
        $tahun = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int) $_GET['tahun'] : null;

        if ($bulan === null || $tahun === null || $bulan < 1 || $bulan > 12 || $tahun < 2000) {
            http_response_code(400);
            echo 'Pilih Bulan dan Tahun terlebih dahulu untuk mengunduh BKU';
            exit;
        }

        // Tentukan apakah user berhak melihat kolom Saldo
        // Hanya role 'admin' yang mendapat kolom Saldo (running balance)
        $userRole    = $_SESSION['role'] ?? '';
        $tampilSaldo = ($userRole === 'admin');

        $seksiId = $this->userSeksiId();
        $db      = \Database::getConnection();
        $bkuAdminSemua = $this->isAdmin() && $seksiId <= 0;

        // Ambil nama seksi
        if ($bkuAdminSemua) {
            $namaSeksi = 'Seluruh Seksi';
        } else {
            $stmtSeksi = $db->prepare('SELECT nama_seksi FROM seksi WHERE id = ?');
            $stmtSeksi->execute([$seksiId]);
            $namaSeksi = $stmtSeksi->fetchColumn() ?: 'Seksi';
        }

        // Ambil SEMUA transaksi seksi ini pada bulan/tahun tanggal efektif
        // (lunas dibayar / verifikasi / tanggal bukti), urut tanggal efektif ASC lalu id ASC.
        // BKU kas seksi hanya mencatat arus kas bendahara (UP); LS dikecualikan.
        if ($bkuAdminSemua) {
            $stmt = $db->prepare("
                SELECT t.tanggal, t.tanggal_lunas_dibayar, t.diverifikasi_at, t.uraian, t.nomor_bukti, t.nilai, t.nama_penerima, t.status,
                       t.surat_tugas_ref_id, t.nomor_surat_tugas
                FROM transaksi t
                WHERE t.sumber_dana = 'UP'
                  AND MONTH(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :bulan
                  AND YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal))  = :tahun
                ORDER BY COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal) ASC, t.id ASC
            ");
            $stmt->execute([':bulan' => $bulan, ':tahun' => $tahun]);
        } else {
            $stmt = $db->prepare("
                SELECT t.tanggal, t.tanggal_lunas_dibayar, t.diverifikasi_at, t.uraian, t.nomor_bukti, t.nilai, t.nama_penerima, t.status,
                       t.surat_tugas_ref_id, t.nomor_surat_tugas
                FROM transaksi t
                WHERE t.seksi_id = :seksi_id
                  AND t.sumber_dana = 'UP'
                  AND MONTH(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :bulan
                  AND YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal))  = :tahun
                ORDER BY COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal) ASC, t.id ASC
            ");
            $stmt->execute([':seksi_id' => $seksiId, ':bulan' => $bulan, ':tahun' => $tahun]);
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Balik urutan baris dengan tanggal efektif sama + Surat Tugas sama.
        // Posisi baris lain tidak berubah; hanya isi grup SPT yang dibalik.
        $sptGroups = [];
        foreach ($rows as $i => $t) {
            $sptRef = (int) ($t['surat_tugas_ref_id'] ?? 0);
            $sptNomor = trim((string) ($t['nomor_surat_tugas'] ?? ''));
            if ($sptRef <= 0 && $sptNomor === '') {
                continue;
            }
            $tgl = !empty($t['tanggal_lunas_dibayar'])
                ? date('Y-m-d', strtotime($t['tanggal_lunas_dibayar']))
                : (!empty($t['diverifikasi_at']) ? date('Y-m-d', strtotime($t['diverifikasi_at'])) : (string) ($t['tanggal'] ?? ''));
            $key = $tgl . '|' . ($sptRef > 0 ? 'ref:' . $sptRef : 'no:' . strtoupper($sptNomor));
            $sptGroups[$key][] = $i;
        }
        foreach ($sptGroups as $indices) {
            if (count($indices) < 2) {
                continue;
            }
            $items = array_map(static fn($i) => $rows[$i], $indices);
            $items = array_reverse($items);
            foreach ($indices as $pos => $index) {
                $rows[$index] = $items[$pos];
            }
        }

        // Label status Indonesia
        $statusLabel = [
            'diajukan'     => 'Menunggu Verifikasi',
            'diverifikasi' => 'Diverifikasi',
            'ditolak'      => 'Ditolak',
        ];

        // Nama bulan Indonesia
        $namaBulanMap = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret',    4 => 'April',
            5 => 'Mei',     6 => 'Juni',     7 => 'Juli',      8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $namaBulan = $namaBulanMap[$bulan] ?? (string) $bulan;

        // ── Tentukan kolom sesuai role ─────────────────────────────────────
        // Tanpa saldo : A=No, B=Tanggal, C=Uraian, D=Penerima, E=No Bukti, F=Penerimaan, G=Pengeluaran, H=Status
        // Dengan saldo: A=No, B=Tanggal, C=Uraian, D=Penerima, E=No Bukti, F=Penerimaan, G=Pengeluaran, H=Saldo, I=Status
        $lastCol      = $tampilSaldo ? 'I' : 'H';
        $colLetters   = ['A','B','C','D','E','F','G','H','I'];

        // ── Generate Excel ─────────────────────────────────────────────────
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('BKU');

        // Header organisasi (baris 1–3)
        $sheet->mergeCells('A1:' . $lastCol . '1');
        $sheet->setCellValue('A1', 'BUKU KAS UMUM (BKU)');
        $sheet->mergeCells('A2:' . $lastCol . '2');
        $sheet->setCellValue('A2', strtoupper($namaSeksi));
        $sheet->mergeCells('A3:' . $lastCol . '3');
        $sheet->setCellValue('A3', 'Bulan: ' . $namaBulan . ' ' . $tahun . '  (Kas Seksi — transaksi LS tidak termasuk)');

        foreach (['A1', 'A2', 'A3'] as $cell) {
            $sheet->getStyle($cell)->applyFromArray([
                'font'      => ['bold' => true, 'size' => 12],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ]);
        }
        $sheet->getStyle('A1')->getFont()->setSize(14);

        // Header kolom (baris 5)
        $headers = ['No', 'Tanggal', 'Uraian / Keterangan', 'Penerima', 'No Bukti', 'Penerimaan (Rp)', 'Pengeluaran (Rp)'];
        if ($tampilSaldo) {
            $headers[] = 'Saldo (Rp)';
        }
        $headers[] = 'Status';

        foreach ($headers as $i => $h) {
            $sheet->setCellValue($colLetters[$i] . '5', $h);
        }

        $headerStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e40af']],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']]],
        ];
        $sheet->getStyle('A5:' . $lastCol . '5')->applyFromArray($headerStyle);
        $sheet->getRowDimension(5)->setRowHeight(24);

        // ── Baris data ────────────────────────────────────────────────────
        $dataRow   = 6;
        $no        = 1;
        $saldo     = 0.0;

        $borderStyle = [
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
        ];
        $altFill = [
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']],
        ];

        // Warna latar per status (untuk kolom Status)
        $statusFill = [
            'diajukan'     => ['rgb' => 'FEF9C3'], // kuning muda
            'diverifikasi' => ['rgb' => 'DCFCE7'], // hijau muda
            'ditolak'      => ['rgb' => 'FEE2E2'], // merah muda
        ];
        $statusColor = [
            'diajukan'     => ['rgb' => '854D0E'],
            'diverifikasi' => ['rgb' => '166534'],
            'ditolak'      => ['rgb' => '991B1B'],
        ];

        foreach ($rows as $t) {
            $nilai        = (float) ($t['nilai'] ?? 0);
            $statusKey    = $t['status'] ?? '';
            $uraianTampil = $t['uraian'] ?? '';
            $penerimaan   = 0.0;

            // Saldo berjalan (Penerimaan - Pengeluaran)
            if ($tampilSaldo && $statusKey !== 'ditolak') {
                $saldo -= $nilai;
            }

            // Nama penerima
            $penerimaTampil = trim((string) ($t['nama_penerima'] ?? ''));
            if ($penerimaTampil === '' && !empty($t['uraian'])) {
                if (preg_match('/(?:An\.|a\.n\.|A\.n\.)\s+([^,\.\n\r]+)/i', $t['uraian'], $mPenerima)) {
                    $penerimaTampil = trim($mPenerima[1]);
                }
            }
            if ($penerimaTampil === '') {
                $penerimaTampil = '-';
            }

            $sheet->setCellValue('A' . $dataRow, $no);
            $tglEfektifBku = !empty($t['tanggal_lunas_dibayar']) ? $t['tanggal_lunas_dibayar'] : (!empty($t['diverifikasi_at']) ? $t['diverifikasi_at'] : $t['tanggal']);
            $sheet->setCellValue('B' . $dataRow, date('d/m/Y', strtotime($tglEfektifBku)));
            $sheet->setCellValue('C' . $dataRow, $uraianTampil);
            $sheet->setCellValue('D' . $dataRow, $penerimaTampil);
            $sheet->setCellValue('E' . $dataRow, $t['nomor_bukti'] ?? '-');
            $sheet->setCellValue('F' . $dataRow, $penerimaan);
            $sheet->setCellValue('G' . $dataRow, $nilai);

            if ($tampilSaldo) {
                if ($statusKey !== 'ditolak') {
                    $sheet->setCellValue('H' . $dataRow, $saldo);
                    $sheet->getStyle('H' . $dataRow)->getNumberFormat()->setFormatCode('#,##0');
                } else {
                    $sheet->setCellValue('H' . $dataRow, '-');
                }
                $sheet->getStyle('H' . $dataRow)->getAlignment()
                    ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
                $statusCol = 'I';
            } else {
                $statusCol = 'H';
            }

            $sheet->setCellValue($statusCol . $dataRow, $statusLabel[$statusKey] ?? ucfirst($statusKey));

            $sheet->getStyle('F' . $dataRow)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('G' . $dataRow)->getNumberFormat()->setFormatCode('#,##0');

            // Border seluruh baris
            $sheet->getStyle('A' . $dataRow . ':' . $lastCol . $dataRow)->applyFromArray($borderStyle);

            // Zebra stripe
            if ($no % 2 === 0) {
                $sheet->getStyle('A' . $dataRow . ':' . $lastCol . $dataRow)->applyFromArray($altFill);
            }

            // Warna kolom status
            if (isset($statusFill[$statusKey])) {
                $sheet->getStyle($statusCol . $dataRow)->applyFromArray([
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => $statusFill[$statusKey]],
                    'font' => ['bold' => true, 'color' => $statusColor[$statusKey]],
                ]);
            }

            // Alignment per kolom
            $sheet->getStyle('A' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('B' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('C' . $dataRow)->getAlignment()->setWrapText(true);
            $sheet->getStyle('D' . $dataRow)->getAlignment()->setWrapText(true);
            $sheet->getStyle('E' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('F' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('G' . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle($statusCol . $dataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            $dataRow++;
            $no++;
        }

        // ── Baris total / kosong ───────────────────────────────────────────
        if (count($rows) === 0) {
            $sheet->mergeCells('A6:' . $lastCol . '6');
            $sheet->setCellValue('A6', 'Tidak ada transaksi pada periode ini.');
            $sheet->getStyle('A6')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('A6')->getFont()->setItalic(true);
            $sheet->getStyle('A6')->getFont()->getColor()->setRGB('64748B');
        } else {
            $totalRow = $dataRow;
            // Merge kolom label (A–E)
            $sheet->mergeCells('A' . $totalRow . ':E' . $totalRow);
            $sheet->setCellValue('A' . $totalRow, 'TOTAL');

            // Total penerimaan
            $sheet->setCellValue('F' . $totalRow, 0.0);
            $sheet->getStyle('F' . $totalRow)->getNumberFormat()->setFormatCode('#,##0');

            // Total pengeluaran
            $totalNilai = array_sum(array_column($rows, 'nilai'));
            $sheet->setCellValue('G' . $totalRow, (float) $totalNilai);
            $sheet->getStyle('G' . $totalRow)->getNumberFormat()->setFormatCode('#,##0');

            if ($tampilSaldo) {
                $sheet->setCellValue('H' . $totalRow, $saldo);
                $sheet->getStyle('H' . $totalRow)->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle('H' . $totalRow)->getAlignment()
                    ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            }

            $totalStyle = [
                'font'      => ['bold' => true],
                'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBEAFE']],
                'borders'   => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => '93C5FD']]],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT],
            ];
            $sheet->getStyle('A' . $totalRow . ':' . $lastCol . $totalRow)->applyFromArray($totalStyle);
            $sheet->getStyle('A' . $totalRow)->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        }

        // ── Lebar kolom ───────────────────────────────────────────────────
        $sheet->getColumnDimension('A')->setWidth(5);
        $sheet->getColumnDimension('B')->setWidth(13);
        $sheet->getColumnDimension('C')->setWidth(40);
        $sheet->getColumnDimension('D')->setWidth(26);
        $sheet->getColumnDimension('E')->setWidth(28);
        $sheet->getColumnDimension('F')->setWidth(20);
        $sheet->getColumnDimension('G')->setWidth(20);
        if ($tampilSaldo) {
            $sheet->getColumnDimension('H')->setWidth(20);
            $sheet->getColumnDimension('I')->setWidth(24);
        } else {
            $sheet->getColumnDimension('H')->setWidth(24);
        }

        // Pengaturan cetak / print setup (Landscape A4, fit to 1 page wide)
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);

        // ── Nama file & kirim ke browser ──────────────────────────────────
        $namaSeksiFile = preg_replace('/[^A-Za-z0-9\s\-]/', '', $namaSeksi);
        $namaSeksiFile = preg_replace('/\s+/', '_', trim($namaSeksiFile));
        $fileName = 'BKU_' . $namaSeksiFile . '_' . $namaBulan . '_' . $tahun . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * Pratinjau / cetak PDF Rincian Biaya untuk satu transaksi perjalanan dinas
     * (per pegawai).
     * Akses: GET /seksi/transaksi/unduh-rincian-biaya?transaksi_id=X
     */
    public function downloadRincianBiaya(): void
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (empty($_SESSION['user_id'])) {
            header('Location: ' . base_url('login'));
            exit;
        }

        $userId      = (int) ($_SESSION['user_id'] ?? 0);
        $isAdmin     = !empty($_SESSION['is_admin']);
        $transaksiId = (int) ($_GET['transaksi_id'] ?? 0);

        if (!$transaksiId) {
            http_response_code(400);
            echo 'ID Transaksi tidak valid.';
            exit;
        }

        $db = \Database::getConnection();

        // Admin bisa unduh semua, seksi hanya transaksi miliknya
        if ($isAdmin) {
            $stmtT = $db->prepare("SELECT * FROM transaksi WHERE id = ? LIMIT 1");
            $stmtT->execute([$transaksiId]);
        } else {
            $stmtT = $db->prepare("SELECT * FROM transaksi WHERE id = ? AND input_by = ? LIMIT 1");
            $stmtT->execute([$transaksiId, $userId]);
        }

        $transaksi = $stmtT->fetch(\PDO::FETCH_ASSOC);
        if (!$transaksi) {
            http_response_code(403);
            echo 'Transaksi tidak ditemukan atau Anda tidak memiliki akses.';
            exit;
        }

        $rincianModel = new \App\Models\RincianBiaya($db);
        $data = $rincianModel->findForTransaksi($transaksi);

        if (!$data) {
            http_response_code(404);
            echo 'Rincian biaya untuk transaksi ini belum diisi.';
            exit;
        }

        $header  = $data['header'];
        $details = $data['details'];

        $exportService = new \App\Services\RincianBiayaExportService();
        $exportService->streamPdf($header, $details, $transaksi);
    }

    /**
     * AJAX: Cari Surat Tugas dari db_surat_tugas (Read-only)
     */
    public function searchSuratTugas(): void
    {
        $this->requireSeksi();
        header('Content-Type: application/json');
        require_once __DIR__ . '/../../config/database_surat_tugas.php';

        $pdo = \DatabaseSuratTugas::getConnection();
        if (!$pdo) {
            echo json_encode([
                'success' => false,
                'message' => 'Layanan Database Surat Tugas sedang tidak dapat diakses.'
            ]);
            exit;
        }

        try {
            $q = trim($_GET['q'] ?? '');
            $bulan = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int) $_GET['bulan'] : null;
            $tahun = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int) $_GET['tahun'] : null;

            $conditions = [];
            $params = [];

            if ($q !== '') {
                // Gunakan unique named parameter untuk setiap kemunculan agar kompatibel dengan PDO tanpa emulate prepares
                $conditions[] = '(st.nomor_surat LIKE :kw_no OR st.untuk LIKE :kw_untuk OR p.nama LIKE :kw_pegawai)';
                $kw = '%' . $q . '%';
                $params[':kw_no'] = $kw;
                $params[':kw_untuk'] = $kw;
                $params[':kw_pegawai'] = $kw;
            }

            if ($bulan !== null && $bulan >= 1 && $bulan <= 12) {
                $conditions[] = 'MONTH(st.tanggal_mulai) = :bulan';
                $params[':bulan'] = $bulan;
            }

            if ($tahun !== null && $tahun > 2000) {
                $conditions[] = 'YEAR(st.tanggal_mulai) = :tahun';
                $params[':tahun'] = $tahun;
            }

            $whereSql = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

            $sql = "
                SELECT 
                    st.id, 
                    st.nomor_surat, 
                    st.tanggal_surat, 
                    st.untuk, 
                    st.tanggal_mulai, 
                    st.tanggal_selesai, 
                    st.dasar_surat,
                    st.kota_tujuan,
                    COUNT(DISTINCT pt.nip) AS total_pegawai,
                    GROUP_CONCAT(DISTINCT p.nama ORDER BY pt.urutan ASC SEPARATOR ', ') AS daftar_pegawai
                FROM surat_tugas st
                LEFT JOIN pegawai_tugas pt ON pt.id_surat_tugas = st.id
                LEFT JOIN pegawai p ON TRIM(p.nip) = TRIM(pt.nip)
                {$whereSql}
                GROUP BY st.id
                ORDER BY st.tanggal_mulai DESC, st.id DESC
                LIMIT 50
            ";

            $stmt = $pdo->prepare($sql);

            foreach ($params as $key => $val) {
                if (is_int($val)) {
                    $stmt->bindValue($key, $val, \PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($key, $val, \PDO::PARAM_STR);
                }
            }

            $stmt->execute();
            $results = $stmt->fetchAll();

            echo json_encode([
                'success' => true,
                'data' => $results
            ]);
        } catch (\Throwable $e) {
            $context = [
                'error' => $e->getMessage(),
                'sql' => preg_replace('/\s+/', ' ', $sql ?? ''),
                'params' => $params ?? [],
            ];
            error_log('Error searchSuratTugas: ' . json_encode($context));
            echo json_encode([
                'success' => false,
                'message' => 'Gagal mencari surat tugas: ' . $e->getMessage()
            ]);
        }
        exit;
    }

    /**
     * AJAX: Ambil daftar Pegawai untuk Surat Tugas tertentu (Read-only)
     * Menggunakan TRIM & collation-safe join untuk menangani spasi/format NIP yang tidak konsisten
     */
    public function getPegawaiSuratTugas(): void
    {
        $this->requireSeksi();
        header('Content-Type: application/json');
        require_once __DIR__ . '/../../config/database_surat_tugas.php';

        $pdo = \DatabaseSuratTugas::getConnection();
        if (!$pdo) {
            echo json_encode([
                'success' => false,
                'message' => 'Layanan Database Surat Tugas sedang tidak dapat diakses.'
            ]);
            exit;
        }

        $idST = (int) ($_GET['id_surat_tugas'] ?? 0);
        if (!$idST) {
            echo json_encode(['success' => false, 'message' => 'ID Surat Tugas wajib disertakan.']);
            exit;
        }

        try {
            // LEFT JOIN dengan normalisasi spasi agar semua pegawai tetap muncul meski NIP berformat beda
            $stmt = $pdo->prepare("
                SELECT 
                    pt.nip AS pt_nip,
                    COALESCE(p.nip, pt.nip) AS nip,
                    COALESCE(p.nama, pt.nip, 'Pegawai') AS nama,
                    p.pangkat,
                    p.jabatan,
                    pt.urutan
                FROM pegawai_tugas pt
                LEFT JOIN pegawai p ON (
                    p.nip = pt.nip 
                    OR REPLACE(p.nip, ' ', '') = REPLACE(pt.nip, ' ', '')
                )
                WHERE pt.id_surat_tugas = :id_surat_tugas
                ORDER BY pt.urutan ASC, p.nama ASC
            ");
            $stmt->bindParam(':id_surat_tugas', $idST, \PDO::PARAM_INT);
            $stmt->execute();
            $pegawais = $stmt->fetchAll();

            // Tandai pegawai yang sudah punya transaksi perjalanan dinas pada
            // ST ini (status selain ditolak) agar user waspada sebelum memilih.
            try {
                $stmtNo = $pdo->prepare('SELECT nomor_surat FROM surat_tugas WHERE id = :id LIMIT 1');
                $stmtNo->execute([':id' => $idST]);
                $nomorST = trim((string) ($stmtNo->fetchColumn() ?: ''));

                $db = \Database::getConnection();
                $conds = ["jenis_transaksi = 'perjalanan_dinas'", "status <> 'ditolak'"];
                $params = [];
                if ($nomorST !== '') {
                    $conds[] = "(surat_tugas_ref_id = :st OR TRIM(COALESCE(nomor_surat_tugas, '')) = :no)";
                    $params[':st'] = $idST;
                    $params[':no'] = $nomorST;
                } else {
                    $conds[] = 'surat_tugas_ref_id = :st';
                    $params[':st'] = $idST;
                }

                $stmtTrx = $db->prepare("
                    SELECT id, nomor_bukti, tanggal, tanggal_pelaksanaan, status, nilai,
                           nama_penerima, REPLACE(COALESCE(pegawai_nip, ''), ' ', '') AS nip_norm
                    FROM transaksi
                    WHERE " . implode(' AND ', $conds) . "
                    ORDER BY id DESC
                ");
                $stmtTrx->execute($params);

                $byNip = [];
                $byNama = [];
                foreach ($stmtTrx->fetchAll(\PDO::FETCH_ASSOC) as $trx) {
                    $info = [
                        'id' => (int) $trx['id'],
                        'nomor_bukti' => (string) ($trx['nomor_bukti'] ?? ''),
                        'tanggal' => (string) ($trx['tanggal'] ?? ''),
                        'tanggal_pelaksanaan' => (string) ($trx['tanggal_pelaksanaan'] ?? ''),
                        'status' => (string) ($trx['status'] ?? ''),
                        'nilai' => (float) ($trx['nilai'] ?? 0),
                    ];
                    $nipNorm = (string) ($trx['nip_norm'] ?? '');
                    if ($nipNorm !== '') {
                        $byNip[$nipNorm][] = $info;
                    } else {
                        $byNama[trim((string) ($trx['nama_penerima'] ?? ''))][] = $info;
                    }
                }

                foreach ($pegawais as &$p) {
                    $nipNorm = str_replace(' ', '', trim((string) ($p['nip'] ?? $p['pt_nip'] ?? '')));
                    $namaKey = trim((string) ($p['nama'] ?? ''));
                    $p['duplikat'] = array_merge(
                        $nipNorm !== '' ? ($byNip[$nipNorm] ?? []) : [],
                        $byNama[$namaKey] ?? []
                    );
                }
                unset($p);
            } catch (\Throwable $e) {
                error_log('Error getPegawaiSuratTugas duplikat: ' . $e->getMessage());
                foreach ($pegawais as &$p) {
                    $p['duplikat'] = [];
                }
                unset($p);
            }

            echo json_encode([
                'success' => true,
                'data' => $pegawais
            ]);
        } catch (\Throwable $e) {
            error_log('Error getPegawaiSuratTugas: ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => 'Gagal memuat pegawai: ' . $e->getMessage()
            ]);
        }
        exit;
    }

    /**
     * AJAX: deteksi transaksi perjalanan dinas dobel (Surat Tugas + pegawai)
     * sebelum form diajukan. Client memakai hasil ini untuk menampilkan modal
     * peringatan; validasi tetap diulang di server saat menyimpan.
     */
    public function cekDobel(): void
    {
        $this->requireSeksi();
        header('Content-Type: application/json');

        $items = $_POST['items'] ?? [];
        if (!is_array($items) || $items === []) {
            $items = [[
                'surat_tugas_ref_id' => $_POST['surat_tugas_ref_id'] ?? 0,
                'nomor_surat_tugas' => $_POST['nomor_surat_tugas'] ?? '',
                'pegawai_nip' => $_POST['pegawai_nip'] ?? '',
                'nama_penerima' => $_POST['nama_penerima'] ?? '',
            ]];
        }

        try {
            $rawExclude = $_POST['exclude_ids'] ?? [];
            if (is_string($rawExclude)) {
                $rawExclude = explode(',', $rawExclude);
            }
            $excludeIds = is_array($rawExclude)
                ? array_map('intval', $rawExclude)
                : [];

            echo json_encode([
                'success' => true,
                'duplikat' => $this->collectPerjadinDuplikat($items, $excludeIds),
            ]);
        } catch (\Throwable $e) {
            error_log('Error cekDobel: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Gagal memeriksa transaksi dobel.']);
        }
        exit;
    }

    /**
     * Kumpulkan transaksi perjalanan dinas yang sudah ada untuk tiap item
     * (Surat Tugas + pegawai sama), status selain 'ditolak'.
     *
     * @param array<int, array<string,mixed>> $items
     * @param int[] $excludeIds transaksi yang sedang diedit (tidak dianggap dobel)
     * @return array<int, array{nama:string,nip:string,nomor_surat_tugas:string,transaksi:array<int,array<string,mixed>>}>
     */
    private function collectPerjadinDuplikat(array $items, array $excludeIds = []): array
    {
        $hasil = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $nama = trim((string) ($item['nama_penerima'] ?? ''));
            $nip = trim((string) ($item['pegawai_nip'] ?? ''));
            $nomor = trim((string) ($item['nomor_surat_tugas'] ?? ''));
            $stRef = (int) ($item['surat_tugas_ref_id'] ?? 0);

            if ($nama === '' && $nip === '') {
                continue;
            }
            if ($stRef <= 0 && $nomor === '') {
                continue;
            }

            $rows = $this->transaksiModel->findPerjadinDuplikat($stRef > 0 ? $stRef : null, $nomor, $nip, $nama, $excludeIds);
            if ($rows === []) {
                continue;
            }

            $hasil[] = [
                'nama' => $nama !== '' ? $nama : (string) ($rows[0]['nama_penerima'] ?? ''),
                'nip' => $nip,
                'nomor_surat_tugas' => $nomor !== '' ? $nomor : (string) ($rows[0]['nomor_surat_tugas'] ?? ''),
                'transaksi' => $rows,
            ];
        }
        return $hasil;
    }

    private function duplikatMessage(array $duplikat): string
    {
        $parts = [];
        $shown = 0;
        foreach ($duplikat as $d) {
            $trx = $d['transaksi'][0] ?? [];
            $parts[] = ($d['nama'] !== '' ? $d['nama'] : 'Pegawai')
                . ' (No. bukti ' . ((string) ($trx['nomor_bukti'] ?? '') !== '' ? $trx['nomor_bukti'] : '-')
                . ', ' . ((string) ($trx['status'] ?? '') !== '' ? $trx['status'] : '-') . ')';
            $shown++;
            if ($shown >= 5) {
                break;
            }
        }

        $msg = 'Transaksi perjalanan dinas untuk Surat Tugas yang sama sudah ada: ' . implode('; ', $parts) . '.';
        if (count($duplikat) > $shown) {
            $msg .= ' dan ' . (count($duplikat) - $shown) . ' pegawai lainnya.';
        }
        return $msg . ' Transaksi tidak dapat diajukan lagi untuk pegawai tersebut pada Surat Tugas ini.';
    }

    /**
     * Deteksi pegawai yang sama muncul lebih dari sekali dalam satu batch.
     * @param array<int, array<string,mixed>> $items
     * @return array<int, array{nama:string,nomor:string,jumlah:int}>
     */
    private function collectDuplikatDalamBatch(array $items): array
    {
        $seen = [];
        $dup = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $nama = trim((string) ($item['nama_penerima'] ?? ''));
            $nip = (string) preg_replace('/\s+/', '', (string) ($item['pegawai_nip'] ?? ''));
            $nomor = trim((string) ($item['nomor_surat_tugas'] ?? ''));
            $stRef = (int) ($item['surat_tugas_ref_id'] ?? 0);

            if (($nip === '' && $nama === '') || ($stRef <= 0 && $nomor === '')) {
                continue;
            }
            $key = ($stRef > 0 ? 'st:' . $stRef : 'no:' . strtoupper($nomor))
                . '|' . ($nip !== '' ? 'nip:' . $nip : 'nama:' . strtoupper($nama));

            if (isset($seen[$key])) {
                $dup[$key] = [
                    'nama' => $nama !== '' ? $nama : 'Pegawai',
                    'nomor' => $nomor,
                    'jumlah' => ($dup[$key]['jumlah'] ?? 1) + 1,
                ];
            } else {
                $seen[$key] = true;
            }
        }
        return array_values($dup);
    }

    /** @param array<int, array{nama:string,nomor:string,jumlah:int}> $duplikat */
    private function duplikatBatchMessage(array $duplikat): string
    {
        $parts = [];
        foreach (array_slice($duplikat, 0, 5) as $d) {
            $parts[] = $d['nama'] . ($d['nomor'] !== '' ? ' (' . $d['nomor'] . ')' : '') . ' ×' . $d['jumlah'];
        }
        return 'Pegawai yang sama tidak boleh diajukan lebih dari sekali dalam satu Surat Tugas: '
            . implode('; ', $parts) . '. Hapus baris duplikat lalu ajukan ulang.';
    }

    private function validate(array $data, \PDO $db, int $seksiId): array
    {
        $errors = [];

        if (empty($data['tanggal'])) {
            $errors[] = 'Tanggal wajib diisi';
        } elseif (!strtotime($data['tanggal'])) {
            $errors[] = 'Format tanggal tidak valid';
        }

        if (empty($data['rekening_id'])) {
            $errors[] = 'Rekening wajib dipilih';
        }

        if (empty(trim($data['uraian'] ?? ''))) {
            $errors[] = 'Uraian wajib diisi';
        }

        if (empty($data['nilai'])) {
            $errors[] = 'Nilai wajib diisi';
        } else {
            $nilai = str_replace(['.', ','], '', $data['nilai']);
            if (!is_numeric($nilai) || (float) $nilai <= 0) {
                $errors[] = 'Nilai harus berupa angka lebih dari 0';
            }
        }

        if (empty(trim($data['nomor_bukti'] ?? ''))) {
            $errors[] = 'Nomor bukti wajib diisi';
        }

        if (empty(trim($data['nama_penerima'] ?? ''))) {
            $errors[] = 'Nama penerima/pihak ketiga wajib diisi';
        }

        $jenis = $data['jenis_transaksi'] ?? 'lainnya';
        if ($jenis === 'perjalanan_dinas') {
            if (empty(trim($data['nomor_surat_tugas'] ?? ''))) {
                $errors[] = 'Nomor Surat Tugas wajib diisi untuk jenis Perjalanan Dinas';
            }
            if (empty($data['tanggal_surat_tugas'])) {
                $errors[] = 'Tanggal Surat Tugas wajib diisi untuk jenis Perjalanan Dinas';
            } elseif (!strtotime($data['tanggal_surat_tugas'])) {
                $errors[] = 'Format Tanggal Surat Tugas tidak valid';
            }
            if (empty($data['tanggal_pelaksanaan'])) {
                $errors[] = 'Tanggal Pelaksanaan wajib diisi untuk jenis Perjalanan Dinas';
            } elseif (!strtotime($data['tanggal_pelaksanaan'])) {
                $errors[] = 'Format Tanggal Pelaksanaan tidak valid';
            }
        }

        return $errors;
    }

    private function rekeningMilikSeksi(int $rekeningId, int $seksiId, \PDO $db): bool
    {
        if (!$rekeningId) {
            return false;
        }
        // Admin boleh memakai rekening mana pun (semua seksi/sub kegiatan).
        if ($this->isAdmin()) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM rekening WHERE id = ?");
            $stmt->execute([$rekeningId]);
            return (int) $stmt->fetchColumn() > 0;
        }
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM rekening r
            INNER JOIN sub_kegiatan sk ON sk.id = r.sub_kegiatan_id
            WHERE r.id = ? AND sk.seksi_id = ?
        ");
        $stmt->execute([$rekeningId, $seksiId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Sisa pagu rekening untuk pengajuan = pagu - komitmen (diajukan + diverifikasi).
     * Null bila pagu belum ditetapkan.
     */
    private function sisaPaguRekening(int $rekeningId, int $tahun, \PDO $db, array $excludeIds = []): ?float
    {
        $stmt = $db->prepare("SELECT nilai_pagu FROM pagu WHERE rekening_id = ? AND tahun = ?");
        $stmt->execute([$rekeningId, $tahun]);
        $pagu = $stmt->fetchColumn();

        if ($pagu === false) {
            return null;
        }

        return (float) $pagu - $this->transaksiModel->getTotalKomitmenByRekeningAndYear($rekeningId, $tahun, $excludeIds);
    }

    /**
     * Pesan BLOKIR bila total pengajuan melebihi sisa pagu rekening.
     * Null = boleh disimpan.
     * @param int[] $excludeIds
     */
    private function blokirMelebihiSisaAnggaran(float $totalNilai, int $rekeningId, string $tanggal, \PDO $db, array $excludeIds = []): ?string
    {
        $ts = strtotime($tanggal);
        $tahun = $ts ? (int) date('Y', $ts) : (int) date('Y');

        $sisa = $this->sisaPaguRekening($rekeningId, $tahun, $db, $excludeIds);
        if ($sisa === null || $totalNilai <= $sisa + 0.01) {
            return null;
        }

        return 'Transaksi tidak dapat disimpan: nilai pengajuan (Rp ' . number_format($totalNilai, 0, ',', '.')
            . ') melebihi sisa anggaran rekening (Rp ' . number_format(max(0, $sisa), 0, ',', '.') . ')'
            . ($sisa < 0 ? ' — pagu rekening sudah terlampaui' : '')
            . '. Kurangi nilai transaksi atau pilih rekening lain.';
    }

    /**
     * Filter id transaksi yang boleh dikecualikan dari hitungan komitmen saat
     * edit: harus milik seksi & rekening yang sama dan belum diverifikasi.
     * @return int[]
     */
    private function validExcludeIds(string $raw, int $rekeningId, int $seksiId, \PDO $db): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', array_filter(explode(',', $raw), static fn ($v) => $v !== '')),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        if ($this->isAdmin()) {
            $stmt = $db->prepare("
                SELECT id FROM transaksi
                WHERE id IN ($placeholders)
                  AND rekening_id = ?
                  AND status IN ('diajukan', 'ditolak')
            ");
            $stmt->execute(array_merge($ids, [$rekeningId]));
        } else {
            $stmt = $db->prepare("
                SELECT id FROM transaksi
                WHERE id IN ($placeholders)
                  AND rekening_id = ?
                  AND seksi_id = ?
                  AND status IN ('diajukan', 'ditolak')
            ");
            $stmt->execute(array_merge($ids, [$rekeningId, $seksiId]));
        }
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Total nilai pengajuan dari item batch, memakai fallback total rincian
     * komponen yang sama dengan proses penyimpanan.
     */
    private function totalPengajuanItems(array $items): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $nilai = (float) str_replace(['.', ','], '', (string) ($item['nilai'] ?? '0'));
            if ($nilai <= 0) {
                $rincian = 0.0;
                $komponen = is_array($item['komponen'] ?? null) ? $item['komponen'] : [];
                foreach ($komponen as $k) {
                    if (!is_array($k) || trim((string) ($k['nama_komponen'] ?? '')) === '') {
                        continue;
                    }
                    $harga = (float) str_replace(['.', ','], ['', '.'], (string) ($k['harga_satuan'] ?? '0'));
                    $hari = isset($k['jumlah_hari']) && $k['jumlah_hari'] !== '' ? (float) $k['jumlah_hari'] : null;
                    $jml = (float) str_replace(['.', ','], ['', '.'], (string) ($k['jumlah'] ?? '0'));
                    if ($jml <= 0) {
                        $jml = $hari !== null ? $harga * $hari : $harga;
                    }
                    $rincian += $jml;
                }
                $nilai = $rincian;
            }
            $total += $nilai;
        }
        return $total;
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
     * Tugas-nya belum mengisi field "Kota Tujuan" (SPD PDF butuh field itu).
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
