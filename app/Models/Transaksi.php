<?php

namespace App\Models;

use PDO;
use PDOException;

class Transaksi
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Get transactions with flexible filters (bulan, tahun, kegiatan_id, sub_kegiatan_id)
     *
     * @param int|null $bulan
     * @param int|null $tahun
     * @param int|null $kegiatanId
     * @param int|null $subKegiatanId
     * @return array
     */
    public function getWithFilters(?int $bulan = null, ?int $tahun = null, ?int $kegiatanId = null, ?int $subKegiatanId = null, ?string $status = null, ?string $dari = null, ?string $sampai = null, ?string $inputDari = null, ?string $inputSampai = null, ?string $q = null, ?int $seksiId = null, ?string $metode = null): array
    {
        try {
            $conditions = [];
            $params = [];

            // Filter periode tanggal memakai tanggal efektif yang sama
            // (tanggal lunas dibayar → diverifikasi_at → tanggal bukti).
            $tglEfektif = 'DATE(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal))';
            if ($dari !== null && $dari !== '') {
                $conditions[] = "{$tglEfektif} >= :dari";
                $params[':dari'] = $dari;
            }
            if ($sampai !== null && $sampai !== '') {
                $conditions[] = "{$tglEfektif} <= :sampai";
                $params[':sampai'] = $sampai;
            }
            // Filter tanggal input ke sistem (created_at; fallback ke tanggal
            // transaksi bila created_at NULL pada data lama).
            $tglInput = 'DATE(COALESCE(t.created_at, t.tanggal))';
            if ($inputDari !== null && $inputDari !== '') {
                $conditions[] = "{$tglInput} >= :input_dari";
                $params[':input_dari'] = $inputDari;
            }
            if ($inputSampai !== null && $inputSampai !== '') {
                $conditions[] = "{$tglInput} <= :input_sampai";
                $params[':input_sampai'] = $inputSampai;
            }
            // Pencarian kata kunci (uraian / nomor bukti / penerima). Opsional.
            if ($q !== null && trim($q) !== '') {
                $conditions[] = '(t.uraian LIKE :q_uraian OR t.nomor_bukti LIKE :q_bukti OR t.nama_penerima LIKE :q_penerima)';
                $kw = '%' . trim($q) . '%';
                $params[':q_uraian'] = $kw;
                $params[':q_bukti'] = $kw;
                $params[':q_penerima'] = $kw;
            }
            if ($bulan !== null) {
                $conditions[] = 'MONTH(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :bulan';
                $params[':bulan'] = $bulan;
            }
            if ($tahun !== null) {
                $conditions[] = 'YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :tahun';
                $params[':tahun'] = $tahun;
            }
            if ($status !== null && $status !== '') {
                $conditions[] = 't.status = :status';
                $params[':status'] = $status;
            }
            // Filter metode pembayaran: LS (langsung), TU (dana tambah uang),
            // GU (UP via kas bendahara, belum ditautkan ke pengajuan TU).
            if ($metode !== null && $metode !== '') {
                if ($metode === 'LS') {
                    $conditions[] = "t.sumber_dana = 'LS'";
                } elseif ($metode === 'TU') {
                    $conditions[] = 't.pengajuan_tu_id IS NOT NULL';
                } elseif ($metode === 'GU') {
                    $conditions[] = "(t.sumber_dana = 'UP' AND t.pengajuan_tu_id IS NULL)";
                }
            }
            if ($seksiId !== null) {
                $conditions[] = 's.id = :seksi_id';
                $params[':seksi_id'] = $seksiId;
            }
            if ($subKegiatanId !== null) {
                $conditions[] = 'r.sub_kegiatan_id = :sub_kegiatan_id';
                $params[':sub_kegiatan_id'] = $subKegiatanId;
            } elseif ($kegiatanId !== null) {
                $conditions[] = 'sk.kegiatan_id = :kegiatan_id';
                $params[':kegiatan_id'] = $kegiatanId;
            }

            $where = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

            $stmt = $this->db->prepare("
                SELECT t.*, 
                       s.kode_seksi, s.nama_seksi,
                       r.kode_rekening, r.nama_rekening,
                       sk.kode_sub_kegiatan, sk.nama_sub_kegiatan,
                       k.kode_kegiatan, k.nama_kegiatan,
                       p.kode_program, p.nama_program
                FROM transaksi t
                INNER JOIN seksi s ON t.seksi_id = s.id
                INNER JOIN rekening r ON t.rekening_id = r.id
                INNER JOIN sub_kegiatan sk ON r.sub_kegiatan_id = sk.id
                INNER JOIN kegiatan k ON sk.kegiatan_id = k.id
                INNER JOIN program p ON k.program_id = p.id
                {$where}
                ORDER BY CASE t.status WHEN 'diajukan' THEN 0 WHEN 'ditolak' THEN 1 ELSE 2 END ASC, COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal) DESC, t.id DESC
            ");
            foreach ($params as $key => $val) {
                $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error fetching transactions with filters: ' . $e->getMessage());
            throw new \RuntimeException('Failed to fetch transactions');
        }
    }

    /**
     * Get all transactions with related information
     * 
     * @return array
     */
    public function getAll(): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT t.*, 
                       s.kode_seksi, s.nama_seksi,
                       r.kode_rekening, r.nama_rekening,
                       sk.kode_sub_kegiatan, sk.nama_sub_kegiatan,
                       k.kode_kegiatan, k.nama_kegiatan,
                       p.kode_program, p.nama_program
                FROM transaksi t
                INNER JOIN seksi s ON t.seksi_id = s.id
                INNER JOIN rekening r ON t.rekening_id = r.id
                INNER JOIN sub_kegiatan sk ON r.sub_kegiatan_id = sk.id
                INNER JOIN kegiatan k ON sk.kegiatan_id = k.id
                INNER JOIN program p ON k.program_id = p.id
                ORDER BY CASE t.status WHEN 'diajukan' THEN 0 WHEN 'ditolak' THEN 1 ELSE 2 END ASC, t.tanggal DESC, t.id DESC
            ");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error fetching transactions: ' . $e->getMessage());
            throw new \RuntimeException('Failed to fetch transactions');
        }
    }

    /**
     * Get transaction by ID
     * 
     * @param int $id
     * @return array|null
     */
    public function getById(int $id): ?array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT t.*, 
                       s.kode_seksi, s.nama_seksi,
                       r.kode_rekening, r.nama_rekening,
                       sk.kode_sub_kegiatan, sk.nama_sub_kegiatan,
                       k.kode_kegiatan, k.nama_kegiatan,
                       p.kode_program, p.nama_program
                FROM transaksi t
                INNER JOIN seksi s ON t.seksi_id = s.id
                INNER JOIN rekening r ON t.rekening_id = r.id
                INNER JOIN sub_kegiatan sk ON r.sub_kegiatan_id = sk.id
                INNER JOIN kegiatan k ON sk.kegiatan_id = k.id
                INNER JOIN program p ON k.program_id = p.id
                WHERE t.id = :id
            ");
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: null;
        } catch (PDOException $e) {
            error_log('Error fetching transaction: ' . $e->getMessage());
            throw new \RuntimeException('Failed to fetch transaction');
        }
    }

    /**
     * Get transactions by rekening and year
     * 
     * @param int $rekeningId
     * @param int $tahun
     * @return array
     */
    public function getByRekeningAndYear(int $rekeningId, int $tahun): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM transaksi
                WHERE rekening_id = :rekening_id
                AND YEAR(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :tahun
                AND status = 'diverifikasi'
                ORDER BY COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal) DESC
            ");
            $stmt->bindParam(':rekening_id', $rekeningId, PDO::PARAM_INT);
            $stmt->bindParam(':tahun', $tahun, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error fetching transactions: ' . $e->getMessage());
            throw new \RuntimeException('Failed to fetch transactions');
        }
    }

    /**
     * Normalisasi sumber dana: 'LS' (langsung Bank Jatim Kasda ke rekanan,
     * tidak mengurangi kas bendahara) atau 'UP' (via kas bendahara, default).
     */
    public static function normalizeSumberDana(mixed $value): string
    {
        return (is_string($value) && strtoupper(trim($value)) === 'LS') ? 'LS' : 'UP';
    }

    /**
     * Tanggal efektif realisasi: tanggal lunas dibayar bila ada,
     * fallback ke tanggal verifikasi (diverifikasi_at), terakhir tanggal bukti.
     * Definisi tunggal supaya dashboard, laporan Excel, BKU, dan kas
     * mencatat realisasi pada bulan yang SAMA (bulan diverifikasi/dibayar).
     * Return 'Y-m-d'.
     */
    public static function tanggalEfektifRealisasi(array $row): string
    {
        if (!empty($row['tanggal_lunas_dibayar'])) {
            $ts = strtotime((string) $row['tanggal_lunas_dibayar']);
            if ($ts !== false) {
                return date('Y-m-d', $ts);
            }
        }
        if (!empty($row['diverifikasi_at'])) {
            $ts = strtotime((string) $row['diverifikasi_at']);
            if ($ts !== false) {
                return date('Y-m-d', $ts);
            }
        }
        return (string) ($row['tanggal'] ?? date('Y-m-d'));
    }

    /**
     * Bulan (1-12) pencatatan realisasi = bulan dari tanggal efektif.
     */
    public static function bulanEfektifRealisasi(array $row): int
    {
        return (int) date('n', strtotime(self::tanggalEfektifRealisasi($row)));
    }

    /**
     * Tahun pencatatan realisasi = tahun dari tanggal efektif.
     */
    public static function tahunEfektifRealisasi(array $row): int
    {
        return (int) date('Y', strtotime(self::tanggalEfektifRealisasi($row)));
    }

    /**
     * Normalisasi tanggal lunas dibayar (input admin saat verifikasi / edit).
     * Return 'Y-m-d' bila valid, null bila kosong/tidak valid.
     */
    public static function normalizeTanggalLunas(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $value));
        if (!checkdate($m, $d, $y)) {
            return null;
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d', $ts);
    }

    /**
     * Ubah tanggal lunas dibayar transaksi yang SUDAH diverifikasi.
     * Tanggal ini menentukan bulan kas/BKU transaksi tersebut tercatat.
     * $tanggalLunas null/kosong => dikosongkan (laporan fallback ke diverifikasi_at).
     * Return false bila transaksi tidak ada / belum diverifikasi.
     */
    public function updateTanggalLunas(int $id, mixed $tanggalLunas): bool
    {
        try {
            $trx = $this->getById($id);
            if (!$trx || ($trx['status'] ?? '') !== 'diverifikasi') {
                return false;
            }
            $tgl = self::normalizeTanggalLunas($tanggalLunas);
            // Nilai kosong eksplisit ('' / null) => NULL; string tak-valid ditolak.
            if ($tgl === null && is_string($tanggalLunas) && trim($tanggalLunas) !== '') {
                return false;
            }
            $stmt = $this->db->prepare("
                UPDATE transaksi
                SET tanggal_lunas_dibayar = :tanggal_lunas
                WHERE id = :id AND status = 'diverifikasi'
            ");
            if ($tgl === null) {
                $stmt->bindValue(':tanggal_lunas', null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue(':tanggal_lunas', $tgl, PDO::PARAM_STR);
            }
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            return $stmt->execute();
        } catch (PDOException $e) {
            error_log('Error updating tanggal lunas: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Create new transaction
     *
     * @param string $tanggal
     * @param int $seksiId
     * @param int $rekeningId
     * @param string $uraian
     * @param float $nilai
     * @param string $nomorBukti
     * @param string $sumberDana 'UP' (kas bendahara) atau 'LS' (langsung Kasda)
     * @return int Inserted ID
     */
    public function create(string $tanggal, int $seksiId, int $rekeningId, string $uraian, float $nilai, string $nomorBukti, string $sumberDana = 'UP'): int
    {
        try {
            $sumberDana = self::normalizeSumberDana($sumberDana);
            $stmt = $this->db->prepare("
                INSERT INTO transaksi (tanggal, seksi_id, rekening_id, uraian, nilai, nomor_bukti, sumber_dana)
                VALUES (:tanggal, :seksi_id, :rekening_id, :uraian, :nilai, :nomor_bukti, :sumber_dana)
            ");
            $stmt->bindParam(':tanggal', $tanggal, PDO::PARAM_STR);
            $stmt->bindParam(':seksi_id', $seksiId, PDO::PARAM_INT);
            $stmt->bindParam(':rekening_id', $rekeningId, PDO::PARAM_INT);
            $stmt->bindParam(':uraian', $uraian, PDO::PARAM_STR);
            $stmt->bindParam(':nilai', $nilai, PDO::PARAM_STR);
            $stmt->bindParam(':nomor_bukti', $nomorBukti, PDO::PARAM_STR);
            $stmt->bindParam(':sumber_dana', $sumberDana, PDO::PARAM_STR);
            $stmt->execute();
            return (int) $this->db->lastInsertId();
        } catch (PDOException $e) {
            error_log('Error creating transaction: ' . $e->getMessage());
            throw new \RuntimeException('Failed to create transaction');
        }
    }

    /**
     * Create new transaction (input oleh seksi, status 'diajukan') dengan dukungan field BKU & Surat Tugas
     *
     * @return int Inserted ID
     */
    public function createSeksi(
        string $tanggal,
        int $seksiId,
        int $rekeningId,
        string $uraian,
        float $nilai,
        string $nomorBukti,
        int $inputBy,
        ?string $namaPenerima = null,
        string $jenisTransaksi = 'lainnya',
        ?string $nomorSuratTugas = null,
        ?string $tanggalSuratTugas = null,
        ?string $tanggalPelaksanaan = null,
        ?string $lokasiKegiatan = null,
        ?int $suratTugasRefId = null,
        ?string $pegawaiNip = null,
        string $sumberDana = 'UP'
    ): int {
        try {
            $sumberDana = self::normalizeSumberDana($sumberDana);
            $stmt = $this->db->prepare("
                INSERT INTO transaksi (
                    tanggal, seksi_id, rekening_id, uraian, nilai, nomor_bukti, status, input_by,
                    nama_penerima, jenis_transaksi, nomor_surat_tugas, tanggal_surat_tugas,
                    tanggal_pelaksanaan, lokasi_kegiatan, surat_tugas_ref_id, pegawai_nip, sumber_dana
                ) VALUES (
                    :tanggal, :seksi_id, :rekening_id, :uraian, :nilai, :nomor_bukti, 'diajukan', :input_by,
                    :nama_penerima, :jenis_transaksi, :nomor_surat_tugas, :tanggal_surat_tugas,
                    :tanggal_pelaksanaan, :lokasi_kegiatan, :surat_tugas_ref_id, :pegawai_nip, :sumber_dana
                )
            ");
            $stmt->bindParam(':tanggal', $tanggal, PDO::PARAM_STR);
            $stmt->bindParam(':seksi_id', $seksiId, PDO::PARAM_INT);
            $stmt->bindParam(':rekening_id', $rekeningId, PDO::PARAM_INT);
            $stmt->bindParam(':uraian', $uraian, PDO::PARAM_STR);
            $stmt->bindParam(':nilai', $nilai, PDO::PARAM_STR);
            $stmt->bindParam(':nomor_bukti', $nomorBukti, PDO::PARAM_STR);
            $stmt->bindParam(':input_by', $inputBy, PDO::PARAM_INT);
            $stmt->bindParam(':nama_penerima', $namaPenerima, PDO::PARAM_STR);
            $stmt->bindParam(':jenis_transaksi', $jenisTransaksi, PDO::PARAM_STR);
            $stmt->bindParam(':nomor_surat_tugas', $nomorSuratTugas, PDO::PARAM_STR);
            $stmt->bindParam(':tanggal_surat_tugas', $tanggalSuratTugas, PDO::PARAM_STR);
            $stmt->bindParam(':tanggal_pelaksanaan', $tanggalPelaksanaan, PDO::PARAM_STR);
            $stmt->bindParam(':lokasi_kegiatan', $lokasiKegiatan, PDO::PARAM_STR);
            $stmt->bindParam(':surat_tugas_ref_id', $suratTugasRefId, PDO::PARAM_INT);
            $stmt->bindParam(':pegawai_nip', $pegawaiNip, PDO::PARAM_STR);
            $stmt->bindParam(':sumber_dana', $sumberDana, PDO::PARAM_STR);
            $stmt->execute();
            return (int) $this->db->lastInsertId();
        } catch (PDOException $e) {
            error_log('Error creating seksi transaction: ' . $e->getMessage());
            throw new \RuntimeException('Failed to create transaction');
        }
    }

    public static function getBulanRomawi(int $bulan): string
    {
        $map = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV',
            5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII',
            9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'
        ];
        return $map[$bulan] ?? 'I';
    }

    /**
     * Hitung nomor bukti resmi berikutnya untuk transaksi yang diverifikasi pada bulan & tahun tersebut.
     * Format: 123.6.6/GU/{nomor_urut}/{BULAN_ROMAWI}/{TAHUN}
     * nomor_urut berurutan dari 1, 2, 3... berdasarkan transaksi yang berstatus diverifikasi.
     */
    public function getNextNomorBuktiResmi(int $bulan, int $tahun): string
    {
        $bulanRomawi = self::getBulanRomawi($bulan);
        $stmt = $this->db->prepare("
            SELECT nomor_bukti 
            FROM transaksi 
            WHERE status = 'diverifikasi' 
              AND MONTH(tanggal) = :bulan 
              AND YEAR(tanggal) = :tahun
        ");
        $stmt->execute([':bulan' => $bulan, ':tahun' => $tahun]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $maxUrut = 0;
        foreach ($rows as $r) {
            $nb = (string) ($r['nomor_bukti'] ?? '');
            if (preg_match('#^123\.6\.6/GU/(\d+)/#i', $nb, $m)) {
                $urut = (int) $m[1];
                if ($urut > $maxUrut) {
                    $maxUrut = $urut;
                }
            }
        }

        $nextUrut = $maxUrut + 1;
        return sprintf('123.6.6/GU/%d/%s/%d', $nextUrut, $bulanRomawi, $tahun);
    }

    /**
     * Generate list nomor bukti sementara (draft) untuk transaksi baru yang diajukan
     * Format: 123.6.6/GU/DRAFT-{urut}/{BULAN_ROMAWI}/{TAHUN}
     */
    public function getNextNomorBuktiDraft(int $bulan, int $tahun, int $countRequested = 1): array
    {
        $bulanRomawi = self::getBulanRomawi($bulan);
        $stmt = $this->db->prepare("
            SELECT nomor_bukti 
            FROM transaksi 
            WHERE MONTH(tanggal) = :bulan 
              AND YEAR(tanggal) = :tahun
        ");
        $stmt->execute([':bulan' => $bulan, ':tahun' => $tahun]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $maxDraft = 0;
        $totalCount = count($rows);
        foreach ($rows as $r) {
            $nb = (string) ($r['nomor_bukti'] ?? '');
            if (preg_match('#^123\.6\.6/GU/DRAFT-(\d+)#i', $nb, $m)) {
                $draftNum = (int) $m[1];
                if ($draftNum > $maxDraft) {
                    $maxDraft = $draftNum;
                }
            }
        }

        $startUrut = max($maxDraft, $totalCount);
        $list = [];
        for ($i = 1; $i <= $countRequested; $i++) {
            $list[] = sprintf('123.6.6/GU/DRAFT-%d/%s/%d', $startUrut + $i, $bulanRomawi, $tahun);
        }
        return $list;
    }

    /**
     * Verifikasi atau tolak transaksi oleh admin/bendahara.
     * Status 'diverifikasi' => diberikan nomor bukti resmi sesuai urutan verifikasi,
     *   tanggal_lunas_dibayar = tanggal yang dipilih admin (default hari ini / tanggal SPJ dibayar).
     * Status lain (ditolak) => tanggal lunas dikosongkan lagi.
     *
     * $pengajuanTuId diisi bila admin memilih transaksi dibayar dari dana TU
     * (default null). $sumberDana = 'LS' untuk pembayaran langsung Kasda ke
     * rekanan (default 'UP' = GU/TU via kas bendahara).
     */
    public function verifikasi(int $id, string $status, int $verifBy, string $catatan, ?string $tanggalLunas = null, ?int $pengajuanTuId = null, string $sumberDana = 'UP'): bool
    {
        try {
            $trx = $this->getById($id);
            if (!$trx) {
                return false;
            }

            if ($status === 'diverifikasi') {
                $currentNomor = trim((string) ($trx['nomor_bukti'] ?? ''));
                $isDraft = (
                    $trx['status'] !== 'diverifikasi' ||
                    $currentNomor === '' ||
                    stripos($currentNomor, 'DRAFT') !== false ||
                    stripos($currentNomor, 'TEMP') !== false
                );

                $nomorBuktiResmi = $currentNomor;
                if ($isDraft) {
                    $time = strtotime($trx['tanggal']) ?: time();
                    $bulan = (int) date('m', $time);
                    $tahun = (int) date('Y', $time);
                    $nomorBuktiResmi = $this->getNextNomorBuktiResmi($bulan, $tahun);
                }

                $stmt = $this->db->prepare("
                    UPDATE transaksi
                    SET status = 'diverifikasi',
                        nomor_bukti = :nomor_bukti,
                        diverifikasi_by = :verif_by,
                        diverifikasi_at = NOW(),
                        tanggal_lunas_dibayar = :tanggal_lunas,
                        catatan_verifikasi = :catatan,
                        pengajuan_tu_id = :pengajuan_tu_id,
                        sumber_dana = :sumber_dana
                    WHERE id = :id
                ");
                $tglLunas = self::normalizeTanggalLunas($tanggalLunas) ?? date('Y-m-d');
                // TU selalu via kas bendahara (UP); LS hanya bila dipilih eksplisit
                // dan tidak ditautkan ke pengajuan TU.
                $sumberDanaNorm = $pengajuanTuId !== null ? 'UP' : self::normalizeSumberDana($sumberDana);
                $stmt->bindParam(':nomor_bukti', $nomorBuktiResmi, PDO::PARAM_STR);
                $stmt->bindParam(':verif_by', $verifBy, PDO::PARAM_INT);
                $stmt->bindParam(':tanggal_lunas', $tglLunas, PDO::PARAM_STR);
                $stmt->bindParam(':catatan', $catatan, PDO::PARAM_STR);
                $stmt->bindValue(':pengajuan_tu_id', $pengajuanTuId, $pengajuanTuId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $stmt->bindParam(':sumber_dana', $sumberDanaNorm, PDO::PARAM_STR);
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                return true;
            } else {
                $stmt = $this->db->prepare("
                    UPDATE transaksi
                    SET status = :status,
                        diverifikasi_by = :verif_by,
                        diverifikasi_at = NOW(),
                        tanggal_lunas_dibayar = NULL,
                        catatan_verifikasi = :catatan
                    WHERE id = :id
                ");
                $stmt->bindParam(':status', $status, PDO::PARAM_STR);
                $stmt->bindParam(':verif_by', $verifBy, PDO::PARAM_INT);
                $stmt->bindParam(':catatan', $catatan, PDO::PARAM_STR);
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                return true;
            }
        } catch (PDOException $e) {
            error_log('Error verifying transaction: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Batalkan verifikasi (unverifikasi) oleh admin/bendahara.
     * Hanya untuk status 'diverifikasi' -> kembali 'diajukan', nomor bukti dikembalikan ke draft,
     * tanggal lunas dan info verifikator dikosongkan. Return false bila status bukan diverifikasi.
     *
     * Pengaman SPJ/GU: bila transaksi sudah tercakup pengajuan yang SUDAH CAIR
     * (atau status pengajuan tak-diajukan), batal ditolak agar riwayat GU
     * tidak rusak. Bila pengajuan masih 'diajukan', tautan dilepas otomatis.
     */
    public function batalVerifikasi(int $id): bool
    {
        try {
            $trx = $this->getById($id);
            if (!$trx || $trx['status'] !== 'diverifikasi') {
                return false;
            }

            if (!empty($trx['pengajuan_gu_id'])) {
                $stmtP = $this->db->prepare('SELECT status FROM pengajuan_gu WHERE id = :id');
                $stmtP->execute([':id' => (int) $trx['pengajuan_gu_id']]);
                $statusP = $stmtP->fetchColumn();
                if ($statusP === false) {
                    // Pengajuan sudah dihapus: bersihkan tautan yatim.
                    $this->db->prepare('UPDATE transaksi SET pengajuan_gu_id = NULL WHERE id = :id')
                        ->execute([':id' => $id]);
                } elseif ($statusP !== 'diajukan') {
                    return false;
                }
                // status 'diajukan': tautan dilepas di UPDATE bawah.
            }

            // Pengaman SPJ TU: batal verifikasi tidak boleh merusak TU yang
            // sudah ditutup (selesai). TU yang masih cair boleh dilepas.
            if (!empty($trx['pengajuan_tu_id'])) {
                $stmtT = $this->db->prepare('SELECT status FROM pengajuan_tu WHERE id = :id');
                $stmtT->execute([':id' => (int) $trx['pengajuan_tu_id']]);
                $statusT = $stmtT->fetchColumn();
                if ($statusT === 'selesai') {
                    return false;
                }
            }

            $time = strtotime($trx['tanggal']) ?: time();
            $bulan = (int) date('m', $time);
            $tahun = (int) date('Y', $time);
            $bulanRomawi = self::getBulanRomawi($bulan);
            $draftNomor = sprintf('123.6.6/GU/DRAFT-%d/%s/%d', $id, $bulanRomawi, $tahun);

            $stmt = $this->db->prepare("
                UPDATE transaksi
                SET status = 'diajukan',
                    nomor_bukti = :draft_nomor,
                    diverifikasi_by = NULL,
                    diverifikasi_at = NULL,
                    tanggal_lunas_dibayar = NULL,
                    pengajuan_gu_id = NULL,
                    pengajuan_tu_id = NULL,
                    sumber_dana = 'UP',
                    catatan_verifikasi = NULL
                WHERE id = :id AND status = 'diverifikasi'
            ");
            $stmt->bindParam(':draft_nomor', $draftNomor, PDO::PARAM_STR);
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Error membatalkan verifikasi: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get transaksi milik seksi dengan filter & search & pagination (untuk halaman 'Transaksi Saya')
     * Params null = tidak difilter. $q mencari uraian/nomor_bukti (LIKE).
     */
    public function getBySeksiFiltered(?int $inputBy, ?string $status = null, ?int $bulan = null, ?int $tahun = null, ?string $q = null, ?int $limit = null, ?int $offset = null, ?string $inputDari = null, ?string $inputSampai = null): array
    {
        try {
            $conditions = [];
            $params = [];
            if ($inputBy !== null) {
                $conditions[] = 't.input_by = :input_by';
                $params[':input_by'] = $inputBy;
            }
            if ($status !== null && $status !== '' && $status !== 'semua') {
                $conditions[] = 't.status = :status';
                $params[':status'] = $status;
            }
            if ($bulan !== null && $bulan >= 1 && $bulan <= 12) {
                $conditions[] = 'MONTH(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :bulan';
                $params[':bulan'] = $bulan;
            }
            if ($tahun !== null && $tahun > 0) {
                $conditions[] = 'YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :tahun';
                $params[':tahun'] = $tahun;
            }
            if ($q !== null && trim($q) !== '') {
                $conditions[] = '(t.uraian LIKE :q_uraian OR t.nomor_bukti LIKE :q_bukti OR t.nama_penerima LIKE :q_penerima)';
                $kw = '%' . trim($q) . '%';
                $params[':q_uraian'] = $kw;
                $params[':q_bukti'] = $kw;
                $params[':q_penerima'] = $kw;
            }
            // Filter tanggal input ke sistem (created_at; fallback ke tanggal transaksi bila NULL).
            $tglInput = 'DATE(COALESCE(t.created_at, t.tanggal))';
            if ($inputDari !== null && $inputDari !== '') {
                $conditions[] = "{$tglInput} >= :input_dari";
                $params[':input_dari'] = $inputDari;
            }
            if ($inputSampai !== null && $inputSampai !== '') {
                $conditions[] = "{$tglInput} <= :input_sampai";
                $params[':input_sampai'] = $inputSampai;
            }
            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
            $limitSql = '';
            if ($limit !== null && $limit > 0) {
                $limitSql = ' LIMIT ' . (int)$limit;
                if ($offset !== null && $offset >= 0) $limitSql .= ' OFFSET ' . (int)$offset;
            }
            $sql = "
                SELECT t.*,
                       s.kode_seksi, s.nama_seksi,
                       r.kode_rekening, r.nama_rekening,
                       sk.kode_sub_kegiatan, sk.nama_sub_kegiatan,
                       k.kode_kegiatan, k.nama_kegiatan,
                       p.kode_program, p.nama_program,
                       u.username AS input_oleh
                FROM transaksi t
                INNER JOIN seksi s ON t.seksi_id = s.id
                INNER JOIN rekening r ON t.rekening_id = r.id
                INNER JOIN sub_kegiatan sk ON r.sub_kegiatan_id = sk.id
                INNER JOIN kegiatan k ON sk.kegiatan_id = k.id
                INNER JOIN program p ON k.program_id = p.id
                LEFT JOIN users u ON u.id = t.input_by
                {$where}
                ORDER BY CASE t.status WHEN 'diajukan' THEN 0 WHEN 'ditolak' THEN 1 ELSE 2 END ASC, t.id DESC{$limitSql}";
            $stmt = $this->db->prepare($sql);
            foreach ($params as $k => $v) {
                $type = is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR;
                $stmt->bindValue($k, $v, $type);
            }
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error fetching seksi filtered: ' . $e->getMessage());
            return [];
        }
    }

    public function countBySeksiFiltered(?int $inputBy, ?string $status = null, ?int $bulan = null, ?int $tahun = null, ?string $q = null, ?string $inputDari = null, ?string $inputSampai = null): int
    {
        try {
            $conditions = [];
            $params = [];
            if ($inputBy !== null) {
                $conditions[] = 't.input_by = :input_by';
                $params[':input_by'] = $inputBy;
            }
            if ($status !== null && $status !== '' && $status !== 'semua') {
                $conditions[] = 't.status = :status';
                $params[':status'] = $status;
            }
            if ($bulan !== null && $bulan >= 1 && $bulan <= 12) {
                $conditions[] = 'MONTH(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :bulan';
                $params[':bulan'] = $bulan;
            }
            if ($tahun !== null && $tahun > 0) {
                $conditions[] = 'YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :tahun';
                $params[':tahun'] = $tahun;
            }
            if ($q !== null && trim($q) !== '') {
                $conditions[] = '(t.uraian LIKE :q_uraian OR t.nomor_bukti LIKE :q_bukti OR t.nama_penerima LIKE :q_penerima)';
                $kw = '%' . trim($q) . '%';
                $params[':q_uraian'] = $kw;
                $params[':q_bukti'] = $kw;
                $params[':q_penerima'] = $kw;
            }
            // Filter tanggal input ke sistem (created_at; fallback ke tanggal transaksi bila NULL).
            $tglInput = 'DATE(COALESCE(t.created_at, t.tanggal))';
            if ($inputDari !== null && $inputDari !== '') {
                $conditions[] = "{$tglInput} >= :input_dari";
                $params[':input_dari'] = $inputDari;
            }
            if ($inputSampai !== null && $inputSampai !== '') {
                $conditions[] = "{$tglInput} <= :input_sampai";
                $params[':input_sampai'] = $inputSampai;
            }
            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM transaksi t {$where}");
            foreach ($params as $k => $v) {
                $type = is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR;
                $stmt->bindValue($k, $v, $type);
            }
            $stmt->execute();
            return (int)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log('Error count seksi filtered: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Hitung jumlah per status untuk pill (Opsi A: filter bulan/tahun/q aktif, ignore status).
     * 1 query GROUP BY, tidak N+1. Menghormati workflow.
     */
    public function getStatusCountsBySeksi(?int $inputBy, ?int $bulan = null, ?int $tahun = null, ?string $q = null, ?string $inputDari = null, ?string $inputSampai = null): array
    {
        try {
            $conditions = [];
            $params = [];
            if ($inputBy !== null) {
                $conditions[] = 't.input_by = :input_by';
                $params[':input_by'] = $inputBy;
            }
            if ($bulan !== null && $bulan >= 1 && $bulan <= 12) {
                $conditions[] = 'MONTH(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :bulan';
                $params[':bulan'] = $bulan;
            }
            if ($tahun !== null && $tahun > 0) {
                $conditions[] = 'YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :tahun';
                $params[':tahun'] = $tahun;
            }
            if ($q !== null && trim($q) !== '') {
                $conditions[] = '(t.uraian LIKE :q_uraian OR t.nomor_bukti LIKE :q_bukti OR t.nama_penerima LIKE :q_penerima)';
                $kw = '%' . trim($q) . '%';
                $params[':q_uraian'] = $kw;
                $params[':q_bukti'] = $kw;
                $params[':q_penerima'] = $kw;
            }
            // Filter tanggal input ke sistem (created_at; fallback ke tanggal transaksi bila NULL).
            $tglInput = 'DATE(COALESCE(t.created_at, t.tanggal))';
            if ($inputDari !== null && $inputDari !== '') {
                $conditions[] = "{$tglInput} >= :input_dari";
                $params[':input_dari'] = $inputDari;
            }
            if ($inputSampai !== null && $inputSampai !== '') {
                $conditions[] = "{$tglInput} <= :input_sampai";
                $params[':input_sampai'] = $inputSampai;
            }
            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
            $stmt = $this->db->prepare("SELECT t.status, COUNT(*) as cnt FROM transaksi t {$where} GROUP BY t.status");
            foreach ($params as $k => $v) {
                $type = is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR;
                $stmt->bindValue($k, $v, $type);
            }
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            $all = 0; foreach ($rows as $c) $all += (int)$c;
            return [
                '' => $all,
                'diajukan' => (int)($rows['diajukan'] ?? 0),
                'diverifikasi' => (int)($rows['diverifikasi'] ?? 0),
                'ditolak' => (int)($rows['ditolak'] ?? 0),
            ];
        } catch (PDOException $e) {
            error_log('Error status counts: ' . $e->getMessage());
            return [''=>0,'diajukan'=>0,'diverifikasi'=>0,'ditolak'=>0];
        }
    }

    /**
     * Rekap nominal (jumlah baris + total nilai) per status untuk halaman 'Transaksi Saya'.
     * Filter bulan/tahun/q/tanggal input dihormati, status sengaja diabaikan agar
     * rekap per status bisa dipakai sekaligus sebagai counter & total seluruh data.
     *
     * @return array{jumlah:int,total:float,per_status:array<string,array{jumlah:int,total:float}>}
     */
    public function getNominalRekapBySeksi(?int $inputBy, ?int $bulan = null, ?int $tahun = null, ?string $q = null, ?string $inputDari = null, ?string $inputSampai = null): array
    {
        $empty = [
            'jumlah' => 0,
            'total' => 0.0,
            'per_status' => [
                'diajukan' => ['jumlah' => 0, 'total' => 0.0],
                'diverifikasi' => ['jumlah' => 0, 'total' => 0.0],
                'ditolak' => ['jumlah' => 0, 'total' => 0.0],
            ],
        ];
        try {
            $conditions = [];
            $params = [];
            if ($inputBy !== null) {
                $conditions[] = 't.input_by = :input_by';
                $params[':input_by'] = $inputBy;
            }
            if ($bulan !== null && $bulan >= 1 && $bulan <= 12) {
                $conditions[] = 'MONTH(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :bulan';
                $params[':bulan'] = $bulan;
            }
            if ($tahun !== null && $tahun > 0) {
                $conditions[] = 'YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :tahun';
                $params[':tahun'] = $tahun;
            }
            if ($q !== null && trim($q) !== '') {
                $conditions[] = '(t.uraian LIKE :q_uraian OR t.nomor_bukti LIKE :q_bukti OR t.nama_penerima LIKE :q_penerima)';
                $kw = '%' . trim($q) . '%';
                $params[':q_uraian'] = $kw;
                $params[':q_bukti'] = $kw;
                $params[':q_penerima'] = $kw;
            }
            // Filter tanggal input ke sistem (created_at; fallback ke tanggal transaksi bila NULL).
            $tglInput = 'DATE(COALESCE(t.created_at, t.tanggal))';
            if ($inputDari !== null && $inputDari !== '') {
                $conditions[] = "{$tglInput} >= :input_dari";
                $params[':input_dari'] = $inputDari;
            }
            if ($inputSampai !== null && $inputSampai !== '') {
                $conditions[] = "{$tglInput} <= :input_sampai";
                $params[':input_sampai'] = $inputSampai;
            }
            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
            $stmt = $this->db->prepare("
                SELECT t.status, COUNT(*) AS jumlah, COALESCE(SUM(t.nilai), 0) AS total
                FROM transaksi t
                {$where}
                GROUP BY t.status
            ");
            foreach ($params as $k => $v) {
                $type = is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR;
                $stmt->bindValue($k, $v, $type);
            }
            $stmt->execute();

            $rekap = $empty;
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $statusKey = (string) ($row['status'] ?? '');
                $jumlah = (int) ($row['jumlah'] ?? 0);
                $total = (float) ($row['total'] ?? 0);
                $rekap['jumlah'] += $jumlah;
                $rekap['total'] += $total;
                if (isset($rekap['per_status'][$statusKey])) {
                    $rekap['per_status'][$statusKey] = ['jumlah' => $jumlah, 'total' => $total];
                }
            }
            return $rekap;
        } catch (PDOException $e) {
            error_log('Error nominal rekap seksi: ' . $e->getMessage());
            return $empty;
        }
    }

    /**
     * Get transaksi milik seksi (untuk halaman 'Transaksi Saya') — legacy wrapper, tetap kompatibel
     */
    public function getBySeksi(int $seksiId, ?int $inputBy = null): array
    {
        if ($inputBy !== null) return $this->getBySeksiFiltered($inputBy);
        try {
            $stmt = $this->db->prepare("
                    SELECT t.*,
                           s.kode_seksi, s.nama_seksi,
                           r.kode_rekening, r.nama_rekening,
                           sk.kode_sub_kegiatan, sk.nama_sub_kegiatan,
                           k.kode_kegiatan, k.nama_kegiatan,
                           p.kode_program, p.nama_program,
                           u.username AS input_oleh
                    FROM transaksi t
                    INNER JOIN seksi s ON t.seksi_id = s.id
                    INNER JOIN rekening r ON t.rekening_id = r.id
                    INNER JOIN sub_kegiatan sk ON r.sub_kegiatan_id = sk.id
                    INNER JOIN kegiatan k ON sk.kegiatan_id = k.id
                    INNER JOIN program p ON k.program_id = p.id
                    LEFT JOIN users u ON u.id = t.input_by
                    WHERE t.seksi_id = :seksi_id
                    ORDER BY t.tanggal DESC, t.id DESC
                ");
            $stmt->bindParam(':seksi_id', $seksiId, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error fetching seksi transactions: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Daftar ringkas transaksi terbaru untuk pemilih contoh di kalibrasi kuitansi.
     * $seksiId null = semua seksi (admin pusat).
     */
    public function listRecentForPicker(?int $seksiId, int $limit = 50): array
    {
        try {
            $limit = max(1, min(200, $limit));
            $sql = "
                    SELECT t.id, t.tanggal, t.nomor_bukti, t.uraian, t.nilai,
                           t.nama_penerima, t.seksi_id, s.nama_seksi
                    FROM transaksi t
                    INNER JOIN seksi s ON t.seksi_id = s.id
                    " . ($seksiId !== null ? "WHERE t.seksi_id = :seksi_id" : "") . "
                    ORDER BY t.tanggal DESC, t.id DESC
                    LIMIT {$limit}
                ";
            $stmt = $this->db->prepare($sql);
            if ($seksiId !== null) {
                $stmt->bindParam(':seksi_id', $seksiId, PDO::PARAM_INT);
            }
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error listing recent transactions: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Update transaction oleh seksi (hanya jika status masih 'diajukan' atau 'ditolak') dengan field BKU
     */
    public function updateSeksi(
        int $id,
        int $inputBy,
        string $tanggal,
        int $seksiId,
        int $rekeningId,
        string $uraian,
        float $nilai,
        string $nomorBukti,
        ?string $namaPenerima = null,
        string $jenisTransaksi = 'lainnya',
        ?string $nomorSuratTugas = null,
        ?string $tanggalSuratTugas = null,
        ?string $tanggalPelaksanaan = null,
        ?string $lokasiKegiatan = null,
        ?int $suratTugasRefId = null,
        ?string $sumberDana = null
    ): bool {
        try {
            $setSumber = '';
            if ($sumberDana !== null) {
                $setSumber = ', sumber_dana = :sumber_dana';
            }
            $stmt = $this->db->prepare("
                UPDATE transaksi
                SET tanggal = :tanggal,
                    seksi_id = :seksi_id,
                    rekening_id = :rekening_id,
                    uraian = :uraian,
                    nilai = :nilai,
                    nomor_bukti = :nomor_bukti,
                    nama_penerima = :nama_penerima,
                    jenis_transaksi = :jenis_transaksi,
                    nomor_surat_tugas = :nomor_surat_tugas,
                    tanggal_surat_tugas = :tanggal_surat_tugas,
                    tanggal_pelaksanaan = :tanggal_pelaksanaan,
                    lokasi_kegiatan = :lokasi_kegiatan,
                    surat_tugas_ref_id = :surat_tugas_ref_id{$setSumber}
                WHERE id = :id AND input_by = :input_by AND status IN ('diajukan','ditolak')
            ");
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->bindParam(':input_by', $inputBy, PDO::PARAM_INT);
            $stmt->bindParam(':tanggal', $tanggal, PDO::PARAM_STR);
            $stmt->bindParam(':seksi_id', $seksiId, PDO::PARAM_INT);
            $stmt->bindParam(':rekening_id', $rekeningId, PDO::PARAM_INT);
            $stmt->bindParam(':uraian', $uraian, PDO::PARAM_STR);
            $stmt->bindParam(':nilai', $nilai, PDO::PARAM_STR);
            $stmt->bindParam(':nomor_bukti', $nomorBukti, PDO::PARAM_STR);
            $stmt->bindParam(':nama_penerima', $namaPenerima, PDO::PARAM_STR);
            $stmt->bindParam(':jenis_transaksi', $jenisTransaksi, PDO::PARAM_STR);
            $stmt->bindParam(':nomor_surat_tugas', $nomorSuratTugas, PDO::PARAM_STR);
            $stmt->bindParam(':tanggal_surat_tugas', $tanggalSuratTugas, PDO::PARAM_STR);
            $stmt->bindParam(':tanggal_pelaksanaan', $tanggalPelaksanaan, PDO::PARAM_STR);
            $stmt->bindParam(':lokasi_kegiatan', $lokasiKegiatan, PDO::PARAM_STR);
            $stmt->bindParam(':surat_tugas_ref_id', $suratTugasRefId, PDO::PARAM_INT);
            if ($sumberDana !== null) {
                $sumberDana = self::normalizeSumberDana($sumberDana);
                $stmt->bindParam(':sumber_dana', $sumberDana, PDO::PARAM_STR);
            }
            $stmt->execute();
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Error updating seksi transaction: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete transaction oleh seksi (hanya jika status masih 'diajukan' atau 'ditolak')
     */
    public function deleteSeksi(int $id, int $inputBy): bool
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM transaksi WHERE id = :id AND input_by = :input_by AND status IN ('diajukan','ditolak')");
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->bindParam(':input_by', $inputBy, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Error deleting seksi transaction: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Update transaction
     * 
     * @param int $id
     * @param string $tanggal
     * @param int $seksiId
     * @param int $rekeningId
     * @param string $uraian
     * @param float $nilai
     * @param string $nomorBukti
     * @return bool
     */
    public function update(int $id, string $tanggal, int $seksiId, int $rekeningId, string $uraian, float $nilai, string $nomorBukti, ?string $sumberDana = null): bool
    {
        try {
            $setSumber = '';
            if ($sumberDana !== null) {
                $setSumber = ', sumber_dana = :sumber_dana';
            }
            $stmt = $this->db->prepare("
                UPDATE transaksi 
                SET tanggal = :tanggal,
                    seksi_id = :seksi_id,
                    rekening_id = :rekening_id,
                    uraian = :uraian,
                    nilai = :nilai,
                    nomor_bukti = :nomor_bukti{$setSumber}
                WHERE id = :id
            ");
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->bindParam(':tanggal', $tanggal, PDO::PARAM_STR);
            $stmt->bindParam(':seksi_id', $seksiId, PDO::PARAM_INT);
            $stmt->bindParam(':rekening_id', $rekeningId, PDO::PARAM_INT);
            $stmt->bindParam(':uraian', $uraian, PDO::PARAM_STR);
            $stmt->bindParam(':nilai', $nilai, PDO::PARAM_STR);
            $stmt->bindParam(':nomor_bukti', $nomorBukti, PDO::PARAM_STR);
            if ($sumberDana !== null) {
                $sumberDana = self::normalizeSumberDana($sumberDana);
                $stmt->bindParam(':sumber_dana', $sumberDana, PDO::PARAM_STR);
            }

            $result = $stmt->execute();
            $rowCount = $stmt->rowCount();

            // Log for debugging
            error_log("Update transaksi ID {$id}: execute={$result}, rowCount={$rowCount}");

            // Return true if execute succeeded and at least one row was updated
            return $result && $rowCount > 0;
        } catch (PDOException $e) {
            error_log('Error updating transaction: ' . $e->getMessage());
            throw new \RuntimeException('Failed to update transaction');
        }
    }

    /**
     * Cari transaksi perjalanan dinas yang sudah ada untuk Surat Tugas + pegawai
     * yang sama. Status 'ditolak' diabaikan agar transaksi yang ditolak tetap
     * bisa diajukan ulang dengan benar.
     *
     * @param int|null $suratTugasRefId id surat tugas di db_surat_tugas
     * @param string $nomorSuratTugas nomor surat tugas (fallback bila ref id kosong)
     * @param string $nip NIP pegawai (prioritas utama pencocokan)
     * @param string $nama nama penerima (fallback bila NIP kosong/tidak tercatat)
     * @param int[] $excludeIds id transaksi yang tidak ikut diperiksa (sedang diedit)
     * @return array<int, array<string,mixed>>
     */
    public function findPerjadinDuplikat(?int $suratTugasRefId, string $nomorSuratTugas, string $nip, string $nama, array $excludeIds = []): array
    {
        $stId = (int) ($suratTugasRefId ?? 0);
        $nomor = trim($nomorSuratTugas);
        $nama = trim($nama);
        $nipNorm = str_replace(' ', '', trim($nip));

        if (($stId <= 0 && $nomor === '') || ($nipNorm === '' && $nama === '')) {
            return [];
        }

        $conds = [
            "jenis_transaksi = 'perjalanan_dinas'",
            "status <> 'ditolak'",
        ];
        $params = [];

        // Transaksi yang sedang diedit tidak boleh dianggap dobel dengan dirinya sendiri.
        $excludeIds = array_values(array_unique(array_filter(
            array_map('intval', $excludeIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($excludeIds !== []) {
            $exPlaceholders = [];
            foreach ($excludeIds as $i => $id) {
                $exPlaceholders[] = ':ex' . $i;
                $params[':ex' . $i] = $id;
            }
            $conds[] = 'id NOT IN (' . implode(', ', $exPlaceholders) . ')';
        }

        if ($stId > 0 && $nomor !== '') {
            $conds[] = '(surat_tugas_ref_id = :st OR TRIM(COALESCE(nomor_surat_tugas, \'\')) = :no)';
            $params[':st'] = $stId;
            $params[':no'] = $nomor;
        } elseif ($stId > 0) {
            $conds[] = 'surat_tugas_ref_id = :st';
            $params[':st'] = $stId;
        } else {
            $conds[] = 'TRIM(COALESCE(nomor_surat_tugas, \'\')) = :no';
            $params[':no'] = $nomor;
        }

        if ($nipNorm !== '' && $nama !== '') {
            // NIP jadi kunci utama; nama hanya dipakai untuk data lama yang NIP-nya kosong.
            $conds[] = "(REPLACE(COALESCE(pegawai_nip, ''), ' ', '') = :nip
                         OR (COALESCE(TRIM(pegawai_nip), '') = '' AND TRIM(COALESCE(nama_penerima, '')) = :nama))";
            $params[':nip'] = $nipNorm;
            $params[':nama'] = $nama;
        } elseif ($nipNorm !== '') {
            $conds[] = "REPLACE(COALESCE(pegawai_nip, ''), ' ', '') = :nip";
            $params[':nip'] = $nipNorm;
        } else {
            $conds[] = "TRIM(COALESCE(nama_penerima, '')) = :nama";
            $params[':nama'] = $nama;
        }

        try {
            $stmt = $this->db->prepare("
                SELECT id, nomor_bukti, tanggal, tanggal_surat_tugas, tanggal_pelaksanaan,
                       status, nilai, nama_penerima, pegawai_nip, surat_tugas_ref_id,
                       nomor_surat_tugas
                FROM transaksi
                WHERE " . implode(' AND ', $conds) . "
                ORDER BY id DESC
            ");
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error finding perjadin duplicate: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Delete transaction.
     * Data turunan ikut dibersihkan: rincian biaya perjalanan dinas dilepas,
     * konfigurasi transfer terkait dihapus, dan pengajuan GU disinkronkan.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $guIds = $this->cleanupBeforeDelete([$id]);

            $stmt = $this->db->prepare("DELETE FROM transaksi WHERE id = :id");
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $ok = $stmt->execute();

            $this->recalcPengajuanGu($guIds);

            if ($ownTransaction) {
                $this->db->commit();
            }
            return $ok;
        } catch (PDOException $e) {
            if ($ownTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Error deleting transaction: ' . $e->getMessage());
            throw new \RuntimeException('Failed to delete transaction');
        }
    }

    /**
     * Verifikasi banyak transaksi sekaligus dalam satu database transaction.
     * Hanya yang berstatus 'diajukan' yang diproses (mamakai logika yang sama
     * dengan verifikasi satuan: nomor bukti resmi + tanggal lunas pilihan admin,
     * default hari ini); sisanya dilewati agar tidak mengubah data yang sudah final.
     * $pengajuanTuId mengaitkan seluruh transaksi ke satu pengajuan TU (opsional).
     * $sumberDana = 'LS' untuk pembayaran langsung (default 'UP' = GU/TU).
     *
     * @param int[] $ids
     * @return array{verified:int, skipped:int}
     */
    public function verifikasiBatch(array $ids, int $verifBy, ?string $tanggalLunas = null, ?int $pengajuanTuId = null, string $sumberDana = 'UP'): array
    {
        $validIds = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        if (empty($validIds)) {
            return ['verified' => 0, 'skipped' => 0];
        }
        // Proses sesuai urutan pengajuan (id ASC), bukan urutan baris di layar
        // (yang terbaru di atas), agar nomor bukti resmi dan urutan BKU tetap
        // sama seperti saat transaksi diajukan.
        sort($validIds, SORT_NUMERIC);

        $verified = 0;
        $skipped = 0;
        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            foreach ($validIds as $id) {
                $trx = $this->getById($id);
                if (!$trx || ($trx['status'] ?? '') !== 'diajukan') {
                    $skipped++;
                    continue;
                }
                if ($this->verifikasi($id, 'diverifikasi', $verifBy, '', $tanggalLunas, $pengajuanTuId, $sumberDana)) {
                    $verified++;
                } else {
                    $skipped++;
                }
            }
            if ($ownTransaction) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction) {
                $this->db->rollBack();
            }
            error_log('Error in Transaksi::verifikasiBatch: ' . $e->getMessage());
            throw new \RuntimeException('Gagal verifikasi batch transaksi: ' . $e->getMessage());
        }
        return ['verified' => $verified, 'skipped' => $skipped];
    }

    /**
     * Delete multiple transactions by IDs in a single database transaction.
     * Data turunan ikut dibersihkan (rincian biaya, konfigurasi transfer,
     * pengajuan GU) — lihat cleanupBeforeDelete().
     * 
     * @param int[] $ids
     * @return int Number of deleted transactions
     */
    public function deleteBatch(array $ids): int
    {
        $validIds = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
        if (empty($validIds)) {
            return 0;
        }

        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $placeholders = implode(',', array_fill(0, count($validIds), '?'));

            $guIds = $this->cleanupBeforeDelete($validIds);

            // Hapus data transaksi
            $stmt = $this->db->prepare("DELETE FROM transaksi WHERE id IN ($placeholders)");
            $stmt->execute($validIds);
            $deletedCount = $stmt->rowCount();

            $this->recalcPengajuanGu($guIds);

            if ($ownTransaction) {
                $this->db->commit();
            }
            return $deletedCount;
        } catch (PDOException $e) {
            if ($ownTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Error in Transaksi::deleteBatch: ' . $e->getMessage());
            throw new \RuntimeException('Gagal menghapus batch transaksi: ' . $e->getMessage());
        }
    }

    /**
     * Bersihkan data turunan sebelum transaksi dihapus:
     *  - rincian_biaya_perjalanan_dinas dilepas (transaksi_id = NULL),
     *  - konfigurasi transfer perjalanan dinas terkait dihapus, batch yang
     *    menjadi kosong ikut dihapus,
     *  - pengajuan GU terdampak dicatat untuk dihitung ulang setelah baris
     *    transaksi benar-benar hilang.
     *
     * @param int[] $ids
     * @return int[] id pengajuan GU yang perlu disinkronkan
     */
    private function cleanupBeforeDelete(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $guIds = [];
        try {
            $stmt = $this->db->prepare("
                SELECT DISTINCT pengajuan_gu_id
                FROM transaksi
                WHERE pengajuan_gu_id IS NOT NULL AND id IN ($placeholders)
            ");
            $stmt->execute($ids);
            $guIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        } catch (\Throwable $e) {
            error_log('Notice reading pengajuan_gu_id on delete: ' . $e->getMessage());
        }

        try {
            $this->db->prepare("UPDATE rincian_biaya_perjalanan_dinas SET transaksi_id = NULL WHERE transaksi_id IN ($placeholders)")
                ->execute($ids);
        } catch (\Throwable $e) {
            error_log('Notice unlinking rincian_biaya_perjalanan_dinas on delete: ' . $e->getMessage());
        }

        try {
            $stmt = $this->db->prepare("
                SELECT DISTINCT batch_id
                FROM transfer_perjadin
                WHERE batch_id IS NOT NULL AND transaksi_id IN ($placeholders)
            ");
            $stmt->execute($ids);
            $batchIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

            $this->db->prepare("DELETE FROM transfer_perjadin WHERE transaksi_id IN ($placeholders)")
                ->execute($ids);

            $stmtEmpty = $this->db->prepare("
                DELETE FROM transfer_perjadin_batch
                WHERE id = :batch_id
                  AND NOT EXISTS (SELECT 1 FROM transfer_perjadin tp WHERE tp.batch_id = :batch_check)
            ");
            foreach ($batchIds as $batchId) {
                $stmtEmpty->execute([':batch_id' => $batchId, ':batch_check' => $batchId]);
            }
        } catch (\Throwable $e) {
            error_log('Notice cleaning transfer_perjadin on delete: ' . $e->getMessage());
        }

        return $guIds;
    }

    /**
     * Sinkronkan pengajuan GU yang masih 'diajukan' setelah transaksi dihapus:
     * total nominal dan baris kas menunggu cair mengikuti jumlah transaksi
     * tersisa; pengajuan yang tidak punya transaksi lagi dihapus bersama baris
     * kasnya. GU yang sudah 'cair' dibiarkan sebagai catatan historis.
     *
     * @param int[] $guIds
     */
    private function recalcPengajuanGu(array $guIds): void
    {
        foreach (array_unique($guIds) as $guId) {
            $guId = (int) $guId;
            if ($guId <= 0) {
                continue;
            }

            $stmt = $this->db->prepare("SELECT id, status, kas_bank_id FROM pengajuan_gu WHERE id = :id");
            $stmt->execute([':id' => $guId]);
            $gu = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$gu || ($gu['status'] ?? '') !== 'diajukan') {
                continue;
            }

            $stmt = $this->db->prepare("SELECT COALESCE(SUM(nilai), 0) FROM transaksi WHERE pengajuan_gu_id = :id");
            $stmt->execute([':id' => $guId]);
            $sisa = (float) $stmt->fetchColumn();

            if ($sisa <= 0) {
                $this->db->prepare("DELETE FROM pengajuan_gu WHERE id = :id")->execute([':id' => $guId]);
                if (!empty($gu['kas_bank_id'])) {
                    $this->db->prepare("DELETE FROM kas_bank WHERE id = :id")->execute([':id' => (int) $gu['kas_bank_id']]);
                }
                continue;
            }

            $this->db->prepare("UPDATE pengajuan_gu SET total_nominal = :total WHERE id = :id")
                ->execute([':total' => $sisa, ':id' => $guId]);
            if (!empty($gu['kas_bank_id'])) {
                $this->db->prepare("UPDATE kas_bank SET nominal = :total WHERE id = :id AND status = 'menunggu_cair'")
                    ->execute([':total' => $sisa, ':id' => (int) $gu['kas_bank_id']]);
            }
        }
    }

    /**
     * Get all transactions filtered by month and year
     * 
     * @param int $bulan Month (1-12)
     * @param int $tahun Year
     * @return array
     */
    public function getByMonthYear(int $bulan, int $tahun): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT t.*, 
                       s.kode_seksi, s.nama_seksi,
                       r.kode_rekening, r.nama_rekening,
                       sk.kode_sub_kegiatan, sk.nama_sub_kegiatan,
                       k.kode_kegiatan, k.nama_kegiatan,
                       p.kode_program, p.nama_program
                FROM transaksi t
                INNER JOIN seksi s ON t.seksi_id = s.id
                INNER JOIN rekening r ON t.rekening_id = r.id
                INNER JOIN sub_kegiatan sk ON r.sub_kegiatan_id = sk.id
                INNER JOIN kegiatan k ON sk.kegiatan_id = k.id
                INNER JOIN program p ON k.program_id = p.id
                WHERE MONTH(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :bulan 
                  AND YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :tahun
                ORDER BY COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal) DESC, t.id DESC
            ");
            $stmt->bindParam(':bulan', $bulan, PDO::PARAM_INT);
            $stmt->bindParam(':tahun', $tahun, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error fetching transactions by month: ' . $e->getMessage());
            throw new \RuntimeException('Failed to fetch transactions');
        }
    }

    /**
     * Get total transactions for rekening and year
     * 
     * @param int $rekeningId
     * @param int $tahun
     * @return float
     */
    public function getTotalByRekeningAndYear(int $rekeningId, int $tahun): float
    {
        try {
            $stmt = $this->db->prepare("
                SELECT COALESCE(SUM(nilai), 0) as total
                FROM transaksi
                WHERE rekening_id = :rekening_id
                AND YEAR(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :tahun
                AND status = 'diverifikasi'
            ");
            $stmt->bindParam(':rekening_id', $rekeningId, PDO::PARAM_INT);
            $stmt->bindParam(':tahun', $tahun, PDO::PARAM_INT);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return (float) ($result['total'] ?? 0);
        } catch (PDOException $e) {
            error_log('Error calculating total transactions: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Total nilai transaksi yang MENGIKAT anggaran: status 'diajukan' (menunggu
     * verifikasi) + 'diverifikasi'. Dipakai khusus validasi input agar pengajuan
     * yang belum diverifikasi ikut mengurangi sisa pagu — bukan untuk laporan
     * realisasi (gunakan getTotalByRekeningAndYear()).
     *
     * @param int[] $excludeIds transaksi yang sedang diedit (nilainya tidak dihitung)
     */
    public function getTotalKomitmenByRekeningAndYear(int $rekeningId, int $tahun, array $excludeIds = []): float
    {
        try {
            $excludeIds = array_values(array_unique(array_filter(
                array_map('intval', $excludeIds),
                static fn (int $id): bool => $id > 0
            )));

            $sql = "
                SELECT COALESCE(SUM(nilai), 0) as total
                FROM transaksi
                WHERE rekening_id = :rekening_id
                AND YEAR(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :tahun
                AND status IN ('diajukan', 'diverifikasi')
            ";
            if ($excludeIds !== []) {
                $placeholders = [];
                foreach ($excludeIds as $i => $id) {
                    $placeholders[] = ':ex' . $i;
                }
                $sql .= ' AND id NOT IN (' . implode(', ', $placeholders) . ')';
            }

            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':rekening_id', $rekeningId, PDO::PARAM_INT);
            $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
            foreach ($excludeIds as $i => $id) {
                $stmt->bindValue(':ex' . $i, $id, PDO::PARAM_INT);
            }
            $stmt->execute();
            return (float) ($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
        } catch (PDOException $e) {
            error_log('Error calculating komitmen transactions: ' . $e->getMessage());
            return 0;
        }
    }

    // ================================================================
    // Admin Dashboard Methods
    // ================================================================

    /**
     * Count transactions grouped by status for a given year, including totals.
     *
     * @return array ['diajukan'=>['count'=>n,'total'=>f], 'diverifikasi'=>..., 'ditolak'=>..., 'all'=>...]
     */
    public function getCountByStatus(int $tahun): array
    {
        $out = [
            'diajukan'     => ['count' => 0, 'total' => 0.0],
            'diverifikasi' => ['count' => 0, 'total' => 0.0],
            'ditolak'      => ['count' => 0, 'total' => 0.0],
            'all'          => ['count' => 0, 'total' => 0.0],
        ];
        try {
            $stmt = $this->db->prepare("
                SELECT status, COUNT(*) AS cnt, COALESCE(SUM(nilai), 0) AS total
                FROM transaksi
                WHERE YEAR(tanggal) = :tahun
                GROUP BY status
            ");
            $stmt->bindParam(':tahun', $tahun, PDO::PARAM_INT);
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $s = $row['status'] ?? 'diverifikasi';
                if (isset($out[$s])) {
                    $out[$s]['count'] = (int) $row['cnt'];
                    $out[$s]['total'] = (float) $row['total'];
                }
                $out['all']['count'] += (int) $row['cnt'];
                $out['all']['total'] += (float) $row['total'];
            }
        } catch (PDOException $e) {
            error_log('getCountByStatus error: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Get most recent pending (diajukan) transactions, joined with seksi & rekening.
     */
    public function getRecentPending(int $limit = 10): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT t.*, 
                       s.kode_seksi, s.nama_seksi,
                       r.kode_rekening, r.nama_rekening
                FROM transaksi t
                INNER JOIN seksi s ON t.seksi_id = s.id
                INNER JOIN rekening r ON t.rekening_id = r.id
                WHERE t.status = 'diajukan'
                ORDER BY t.tanggal DESC, t.id DESC
                LIMIT :lim
            ");
            $stmt->bindParam(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('getRecentPending error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Get recently processed (verified/rejected) transactions for the activity timeline.
     */
    public function getRecentActivity(int $limit = 10): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT t.id, t.uraian, t.nilai, t.status, t.tanggal,
                       t.diverifikasi_at, t.catatan_verifikasi,
                       s.kode_seksi, s.nama_seksi
                FROM transaksi t
                INNER JOIN seksi s ON t.seksi_id = s.id
                WHERE t.status IN ('diverifikasi', 'ditolak')
                  AND t.diverifikasi_at IS NOT NULL
                ORDER BY t.diverifikasi_at DESC
                LIMIT :lim
            ");
            $stmt->bindParam(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('getRecentActivity error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Count pending transactions per seksi for the current year.
     */
    public function getPendingCountBySeksi(int $tahun): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT s.kode_seksi, s.nama_seksi,
                       COUNT(*) AS cnt,
                       COALESCE(SUM(t.nilai), 0) AS total_nilai
                FROM transaksi t
                INNER JOIN seksi s ON t.seksi_id = s.id
                WHERE t.status = 'diajukan'
                  AND YEAR(t.tanggal) = :tahun
                GROUP BY s.id, s.kode_seksi, s.nama_seksi
                ORDER BY cnt DESC
            ");
            $stmt->bindParam(':tahun', $tahun, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('getPendingCountBySeksi error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Monthly trend: count of submitted transactions per month for a year.
     * Returns array keyed 1-12 with sub-keys 'diajukan', 'diverifikasi', 'ditolak'.
     */
    public function getMonthlySubmissionTrend(int $tahun): array
    {
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $out[$m] = ['diajukan' => 0, 'diverifikasi' => 0, 'ditolak' => 0];
        }
        try {
            $stmt = $this->db->prepare("
                SELECT MONTH(tanggal) AS bln, status, COUNT(*) AS cnt
                FROM transaksi
                WHERE YEAR(tanggal) = :tahun
                GROUP BY MONTH(tanggal), status
                ORDER BY bln
            ");
            $stmt->bindParam(':tahun', $tahun, PDO::PARAM_INT);
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $m = (int) $row['bln'];
                $s = $row['status'] ?? 'diverifikasi';
                if (isset($out[$m][$s])) {
                    $out[$m][$s] = (int) $row['cnt'];
                }
            }
        } catch (PDOException $e) {
            error_log('getMonthlySubmissionTrend error: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Nilai rupiah per bulan per status untuk satu tahun (mode "Nilai (Rp)"
     * pada chart Tren Transaksi Bulanan).
     * Basis bulan & status SAMA dengan getMonthlySubmissionTrend
     * (MONTH/YEAR(tanggal)) agar kedua mode sebanding.
     * Definisi realisasi SAMA dengan serapan: status apa pun ikut
     * (termasuk LS), tanpa filter sumber_dana.
     *
     * @return array{diajukan:float[12], diverifikasi:float[12], ditolak:float[12]}
     */
    public function getMonthlyValueTrend(int $tahun): array
    {
        $out = [
            'diajukan' => array_fill(0, 12, 0.0),
            'diverifikasi' => array_fill(0, 12, 0.0),
            'ditolak' => array_fill(0, 12, 0.0),
        ];
        try {
            $stmt = $this->db->prepare("
                SELECT MONTH(tanggal) AS bln, status, COALESCE(SUM(nilai), 0) AS total
                FROM transaksi
                WHERE YEAR(tanggal) = :tahun
                GROUP BY MONTH(tanggal), status
                ORDER BY bln
            ");
            $stmt->bindParam(':tahun', $tahun, PDO::PARAM_INT);
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $m = (int) $row['bln'];
                $s = $row['status'] ?? 'diverifikasi';
                if ($m >= 1 && $m <= 12 && isset($out[$s])) {
                    $out[$s][$m - 1] = (float) $row['total'];
                }
            }
        } catch (PDOException $e) {
            error_log('getMonthlyValueTrend error: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Sama dengan getRecentActivity, ditambah t.nomor_bukti untuk feed
     * aktivitas (format "[no. bukti] uraian"). Fungsi lama tidak diubah.
     */
    public function getRecentActivityDetail(int $limit = 10): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT t.id, t.uraian, t.nilai, t.status, t.tanggal,
                       t.nomor_bukti, t.diverifikasi_at, t.catatan_verifikasi,
                       s.kode_seksi, s.nama_seksi
                FROM transaksi t
                INNER JOIN seksi s ON t.seksi_id = s.id
                WHERE t.status IN ('diverifikasi', 'ditolak')
                  AND t.diverifikasi_at IS NOT NULL
                ORDER BY t.diverifikasi_at DESC
                LIMIT :lim
            ");
            $stmt->bindParam(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('getRecentActivityDetail error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Total serapan tahun berjalan untuk kartu "Serapan Anggaran".
     * Definisi SAMA dengan halaman serapan: pagu = SUM(pagu.nilai_pagu),
     * realisasi = SUM(transaksi.nilai) berstatus diverifikasi per tahun
     * tanggal efektif (lunas dibayar / diverifikasi / tanggal bukti),
     * termasuk LS. Sisa = pagu - realisasi.
     *
     * @return array{pagu:float, realisasi:float, sisa:float, persen:float}
     */
    public function getSerapanTotal(int $tahun): array
    {
        try {
            $stmtPagu = $this->db->prepare("
                SELECT COALESCE(SUM(nilai_pagu), 0) AS total
                FROM pagu
                WHERE tahun = :tahun
            ");
            $stmtPagu->bindParam(':tahun', $tahun, PDO::PARAM_INT);
            $stmtPagu->execute();
            $pagu = (float) ($stmtPagu->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

            $stmtReal = $this->db->prepare("
                SELECT COALESCE(SUM(nilai), 0) AS total
                FROM transaksi
                WHERE status = 'diverifikasi'
                  AND YEAR(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :tahun
            ");
            $stmtReal->bindParam(':tahun', $tahun, PDO::PARAM_INT);
            $stmtReal->execute();
            $realisasi = (float) ($stmtReal->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

            return [
                'pagu' => $pagu,
                'realisasi' => $realisasi,
                'sisa' => $pagu - $realisasi,
                'persen' => $pagu > 0 ? ($realisasi / $pagu) * 100 : 0,
            ];
        } catch (PDOException $e) {
            error_log('getSerapanTotal error: ' . $e->getMessage());
            return ['pagu' => 0, 'realisasi' => 0, 'sisa' => 0, 'persen' => 0];
        }
    }

    /**
     * Serapan per seksi: semua seksi tampil walau realisasi 0.
     * Pagu & realisasi diatribusikan via rekening -> sub_kegiatan -> seksi,
     * definisi SAMA dengan halaman serapan (diverifikasi per tahun tanggal
     * efektif, termasuk LS).
     *
     * @return array<int, array{id:int, kode_seksi:string, nama_seksi:string, pagu:float, realisasi:float, persen:float}>
     */
    public function getSerapanPerSeksi(int $tahun): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT s.id, s.kode_seksi, s.nama_seksi,
                       COALESCE(p.pagu, 0) AS pagu,
                       COALESCE(r.realisasi, 0) AS realisasi
                FROM seksi s
                LEFT JOIN (
                    SELECT sk.seksi_id, SUM(pg.nilai_pagu) AS pagu
                    FROM pagu pg
                    INNER JOIN rekening rk ON rk.id = pg.rekening_id
                    INNER JOIN sub_kegiatan sk ON sk.id = rk.sub_kegiatan_id
                    WHERE pg.tahun = :tahun_pagu
                    GROUP BY sk.seksi_id
                ) p ON p.seksi_id = s.id
                LEFT JOIN (
                    SELECT sk.seksi_id, SUM(t.nilai) AS realisasi
                    FROM transaksi t
                    INNER JOIN rekening rk ON rk.id = t.rekening_id
                    INNER JOIN sub_kegiatan sk ON sk.id = rk.sub_kegiatan_id
                    WHERE t.status = 'diverifikasi'
                      AND YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :tahun_trx
                    GROUP BY sk.seksi_id
                ) r ON r.seksi_id = s.id
                ORDER BY s.kode_seksi ASC
            ");
            $stmt->bindValue(':tahun_pagu', $tahun, PDO::PARAM_INT);
            $stmt->bindValue(':tahun_trx', $tahun, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$row) {
                $row['id'] = (int) $row['id'];
                $row['pagu'] = (float) $row['pagu'];
                $row['realisasi'] = (float) $row['realisasi'];
                $row['persen'] = $row['pagu'] > 0 ? ($row['realisasi'] / $row['pagu']) * 100 : 0;
            }
            unset($row);

            // Pengaman silent undercount: transaksi/pagu yang rantainya putus
            // (rekening NULL/menunjuk entitas hilang, sub_kegiatan tanpa seksi)
            // tidak masuk baris seksi mana pun. Kumpulkan sebagai "Tanpa Seksi"
            // agar total panel selalu cocok dengan getSerapanTotal.
            // Muncul di UI hanya bila nilainya > 0.
            $stmtY = $this->db->prepare("
                SELECT COALESCE(SUM(t.nilai), 0) AS realisasi_yatim
                FROM transaksi t
                LEFT JOIN rekening rk ON rk.id = t.rekening_id
                LEFT JOIN sub_kegiatan sk ON sk.id = rk.sub_kegiatan_id
                LEFT JOIN seksi s2 ON s2.id = sk.seksi_id
                WHERE t.status = 'diverifikasi'
                  AND YEAR(COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal)) = :tahun_yatim
                  AND s2.id IS NULL
            ");
            $stmtY->bindValue(':tahun_yatim', $tahun, PDO::PARAM_INT);
            $stmtY->execute();
            $realisasiYatim = (float) ($stmtY->fetch(PDO::FETCH_ASSOC)['realisasi_yatim'] ?? 0);

            $stmtP = $this->db->prepare("
                SELECT COALESCE(SUM(pg.nilai_pagu), 0) AS pagu_yatim
                FROM pagu pg
                LEFT JOIN rekening rk ON rk.id = pg.rekening_id
                LEFT JOIN sub_kegiatan sk ON sk.id = rk.sub_kegiatan_id
                LEFT JOIN seksi s2 ON s2.id = sk.seksi_id
                WHERE pg.tahun = :tahun_pagu_yatim
                  AND s2.id IS NULL
            ");
            $stmtP->bindValue(':tahun_pagu_yatim', $tahun, PDO::PARAM_INT);
            $stmtP->execute();
            $paguYatim = (float) ($stmtP->fetch(PDO::FETCH_ASSOC)['pagu_yatim'] ?? 0);

            if ($realisasiYatim > 0 || $paguYatim > 0) {
                $rows[] = [
                    'id' => 0,
                    'kode_seksi' => '-',
                    'nama_seksi' => 'Tanpa Seksi',
                    'pagu' => $paguYatim,
                    'realisasi' => $realisasiYatim,
                    'persen' => $paguYatim > 0 ? ($realisasiYatim / $paguYatim) * 100 : 0,
                ];
            }
            return $rows;
        } catch (PDOException $e) {
            error_log('getSerapanPerSeksi error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Count all pending transactions (for sidebar badge).
     */
    public function countPending(): int
    {
        try {
            $stmt = $this->db->query("SELECT COUNT(*) FROM transaksi WHERE status = 'diajukan'");
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log('countPending error: ' . $e->getMessage());
            return 0;
        }
    }
}

