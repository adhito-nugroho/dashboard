<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;

class KasBank
{
    private PDO $db;
    public const DEFAULT_PLAFOND_UP = 84117000.00;

    /**
     * Maksimal putaran GU per bulan. Plafon hanya batas per putaran, jadi
     * kapasitas bulanan = plafon × MAX_GU_PER_BULAN — batas teoretis, bukan
     * nilai yang otomatis cair.
     */
    public const MAX_GU_PER_BULAN = 2;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Plafon UP/GU berlaku per tahun anggaran. Tahun yang belum diatur
     * memakai DEFAULT_PLAFOND_UP agar perilaku lama tetap sama.
     */
    public function getPlafonUp(int $tahun): float
    {
        try {
            $stmt = $this->db->prepare('SELECT nominal FROM plafon_up WHERE tahun = :tahun');
            $stmt->execute([':tahun' => $tahun]);
            $nominal = $stmt->fetchColumn();
            return $nominal === false ? self::DEFAULT_PLAFOND_UP : (float) $nominal;
        } catch (PDOException $e) {
            error_log('Error fetching plafon_up: ' . $e->getMessage());
            return self::DEFAULT_PLAFOND_UP;
        }
    }

    public function setPlafonUp(int $tahun, float $nominal): bool
    {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO plafon_up (tahun, nominal) VALUES (:tahun, :nominal)
                ON DUPLICATE KEY UPDATE nominal = VALUES(nominal)
            ");
            return $stmt->execute([':tahun' => $tahun, ':nominal' => $nominal]);
        } catch (PDOException $e) {
            error_log('Error saving plafon_up: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Ambil semua transaksi mutasi kas/bank pada bulan & tahun tertentu.
     * Basis bulan = tanggal efektif kas (COALESCE(tanggal_cair, tanggal)),
     * sama seperti BKU & ringkasan saldo, bukan bulan input pengajuan.
     */
    public function getByPeriode(int $bulan, int $tahun): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT k.*, u.username AS created_by_name
                FROM kas_bank k
                LEFT JOIN users u ON k.created_by = u.id
                WHERE MONTH(COALESCE(k.tanggal_cair, k.tanggal)) = :bulan
                  AND YEAR(COALESCE(k.tanggal_cair, k.tanggal)) = :tahun
                ORDER BY COALESCE(k.tanggal_cair, k.tanggal) ASC, k.id ASC
            ");
            $stmt->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error fetching kas_bank: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Baseline saldo awal: baris jenis 'saldo_awal' CAIR terakhir dengan
     * tanggal efektif (tanggal_cair fallback tanggal) <= $batasAkhir ('Y-m-d').
     * Return null bila belum pernah ada saldo_awal.
     *
     * @return array{id:int, tanggal:string, nominal:float}|null
     */
    public function getBaselineSaldoAwal(string $batasAkhir): ?array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT id, COALESCE(tanggal_cair, tanggal) AS tgl_efektif, nominal
                FROM kas_bank
                WHERE jenis = 'saldo_awal' AND status = 'cair'
                  AND COALESCE(tanggal_cair, tanggal) <= :batas
                ORDER BY COALESCE(tanggal_cair, tanggal) DESC, id DESC
                LIMIT 1
            ");
            $stmt->execute([':batas' => $batasAkhir]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            return [
                'id'      => (int) $row['id'],
                'tanggal' => (string) $row['tgl_efektif'],
                'nominal' => (float) $row['nominal'],
            ];
        } catch (PDOException $e) {
            error_log('Error fetching baseline saldo awal: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Posisi saldo kas berjalan s/d tanggal $batasAkhir (inklusif, 'Y-m-d').
     * Satu-satunya sumber kebenaran saldo — dipakai dashboard (getRingkasan)
     * maupun BKU agar angkanya selalu sama:
     * - Penerimaan = baris CAIR dengan arah 'masuk' (pencairan GU/UP/TU).
     * - Pengeluaran kas = baris CAIR dengan arah 'keluar' (mis. setoran
     *   sisa TU kembali ke Kasda) + belanja UP diverifikasi.
     * - Bila ada baseline saldo_awal: nominal baseline + masuk - keluar sejak
     *   baseline (belanja lama sebelum baseline dianggap sudah tercermin).
     * - Bila belum ada: kumulatif murni seluruh histori.
     */
    public function getSaldoPerTanggal(string $batasAkhir): float
    {
        try {
            $baseline = $this->getBaselineSaldoAwal($batasAkhir);
            $sejakSql = $baseline !== null
                ? 'AND COALESCE(tanggal_cair, tanggal) >= :base_tgl'
                : '';
            $sejakTrxSql = $baseline !== null
                ? 'AND COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal) >= :base_tgl'
                : '';
            $params = [':batas' => $batasAkhir];
            if ($baseline !== null) {
                $params[':base_tgl'] = $baseline['tanggal'];
            }

            $stmtIn = $this->db->prepare("
                SELECT COALESCE(SUM(nominal), 0)
                FROM kas_bank
                WHERE status = 'cair'
                  AND arah   = 'masuk'
                  {$sejakSql}
                  " . ($baseline !== null ? 'AND id != :base_id' : '') . "
                  AND COALESCE(tanggal_cair, tanggal) <= :batas
            ");
            $stmtIn->execute($baseline !== null
                ? $params + [':base_id' => $baseline['id']]
                : $params);
            $masuk = (float) $stmtIn->fetchColumn();

            // Setoran/pengembalian ke Kasda mengurangi kas — dulu ikut terjumlah
            // sebagai penerimaan sehingga saldo membengkak 2x nilainya.
            $stmtKasKeluar = $this->db->prepare("
                SELECT COALESCE(SUM(nominal), 0)
                FROM kas_bank
                WHERE status = 'cair'
                  AND arah   = 'keluar'
                  {$sejakSql}
                  AND COALESCE(tanggal_cair, tanggal) <= :batas
            ");
            $stmtKasKeluar->execute($params);
            $keluarKas = (float) $stmtKasKeluar->fetchColumn();

            $stmtOut = $this->db->prepare("
                SELECT COALESCE(SUM(nilai), 0)
                FROM transaksi
                WHERE status = 'diverifikasi'
                  AND sumber_dana = 'UP'
                  {$sejakTrxSql}
                  AND COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal) <= :batas
            ");
            $stmtOut->execute($params);
            $keluar = (float) $stmtOut->fetchColumn();

            return ($baseline !== null ? $baseline['nominal'] : 0.0) + $masuk - $keluarKas - $keluar;
        } catch (PDOException $e) {
            error_log('Error calculating saldo per tanggal: ' . $e->getMessage());
            return 0.0;
        }
    }

    /**
     * Ambil data mutasi kas_bank berdasarkan ID
     */
    public function getById(int $id): ?array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT k.*, u.username AS created_by_name
                FROM kas_bank k
                LEFT JOIN users u ON k.created_by = u.id
                WHERE k.id = :id
            ");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (PDOException $e) {
            error_log('Error fetching kas_bank by id: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Tambah mutasi penerimaan kas/bank baru.
     *
     * @param string $arah      'masuk' (menambah kas) atau 'keluar' (mengurangi kas)
     * @param string $jenisDana 'UP_GU' (operasional, kena plafon) atau 'TU'
     */
    public function create(
        string $tanggal,
        string $jenis,
        ?string $nomorBukti,
        string $keterangan,
        float $nominal,
        int $createdBy,
        string $status = 'cair',
        ?string $tanggalCair = null,
        string $arah = 'masuk',
        string $jenisDana = 'UP_GU'
    ): int {
        try {
            $time = strtotime($tanggal) ?: time();
            $bulan = (int) date('m', $time);
            $tahun = (int) date('Y', $time);

            if ($status === 'cair' && empty($tanggalCair)) {
                $tanggalCair = $tanggal;
            }

            $arah      = in_array($arah, ['masuk', 'keluar'], true) ? $arah : 'masuk';
            $jenisDana = in_array($jenisDana, ['UP_GU', 'TU'], true) ? $jenisDana : 'UP_GU';

            // Aturan GU dihitung per tanggal cair (fallback tanggal pengajuan
            // bila belum cair) — lihat assertPlafonUpGu.
            if ($jenisDana === 'UP_GU' && $arah === 'masuk') {
                $this->assertPlafonUpGu($nominal, (string) ($tanggalCair ?? $tanggal));
            }

            $stmt = $this->db->prepare("
                INSERT INTO kas_bank (tanggal, tanggal_cair, tahun, bulan, jenis, arah, jenis_dana, status, nomor_bukti, keterangan, nominal, created_by)
                VALUES (:tanggal, :tanggal_cair, :tahun, :bulan, :jenis, :arah, :jenis_dana, :status, :nomor_bukti, :keterangan, :nominal, :created_by)
            ");
            $stmt->execute([
                ':tanggal'      => $tanggal,
                ':tanggal_cair' => $tanggalCair,
                ':tahun'        => $tahun,
                ':bulan'        => $bulan,
                ':jenis'        => $jenis,
                ':arah'         => $arah,
                ':jenis_dana'   => $jenisDana,
                ':status'       => $status,
                ':nomor_bukti'  => !empty($nomorBukti) ? trim($nomorBukti) : null,
                ':keterangan'   => trim($keterangan),
                ':nominal'      => $nominal,
                ':created_by'   => $createdBy,
            ]);
            return (int) $this->db->lastInsertId();
        } catch (PDOException $e) {
            error_log('Error creating kas_bank: ' . $e->getMessage());
            throw new \RuntimeException('Gagal menambahkan mutasi kas: ' . $e->getMessage());
        }
    }

    /**
     * Aturan GU per putaran:
     * 1. Satu GU tidak boleh melebihi plafon (plafon = batas per putaran).
     * 2. Maksimal MAX_GU_PER_BULAN GU dalam satu bulan — GU berikutnya ditolak.
     *
     * Basis bulan untuk aturan (2) = **tanggal cair** (COALESCE(tanggal_cair,
     * tanggal)). Keputusan ini disengaja: LPJ akhir bulan dicairkan awal/pertengahan
     * bulan berikutnya, lalu belanja dan SPJ lagi hingga cair sebelum akhir bulan
     * yang sama — sehingga satu bulan bisa berisi 2x PUTARAN CAIR. GU yang belum
     * cair belum punya tanggal_cair dan dihitung pada tanggal pengajuannya.
     *
     * Dana UP/GU yang tidak terpakai menjadi GU berikutnya atau TU; kelebihan
     * di atas plafon pada satu pengajuan wajib dicatat sebagai TU.
     * Dilempar sebagai exception agar input ditolak, bukan sekadar peringatan.
     *
     * Dipanggil dari seluruh jalur yang bisa MENAMBAH kas UP/GU: create()
     * (cair maupun menunggu_cair) dan update().
     *
     * @param string   $tanggalEfektif tanggal cair; untuk GU yang belum cair
     *                            pemanggil mengirim tanggal pengajuan
     * @param int|null $kecualiId baris yang sedang diedit — dikeluarkan dulu
     *                            agar tidak dihitung ganda
     * @throws \RuntimeException bila melebihi plafon atau putaran bulan penuh
     */
    private function assertPlafonUpGu(
        float $nominalBaru,
        string $tanggalEfektif,
        ?float $plafond = null,
        ?int $kecualiId = null
    ): void {
        $time  = strtotime($tanggalEfektif) ?: time();
        $bulan = (int) date('m', $time);
        $tahun = (int) date('Y', $time);
        $plafond ??= $this->getPlafonUp($tahun);

        // (1) Satu GU tidak boleh melebihi plafon.
        if ($nominalBaru > $plafond + 0.01) {
            throw new \RuntimeException(sprintf(
                'Nilai GU Rp %s melebihi plafon Rp %s per putaran. '
                . 'Ajukan sebagian sebagai GU berikutnya, atau catat kelebihan sebagai TU (Tambah Uang).',
                number_format($nominalBaru, 0, ',', '.'),
                number_format($plafond, 0, ',', '.')
            ));
        }

        // (2) Maksimal MAX_GU_PER_BULAN GU per bulan (basis tanggal cair).
        $stmtJumlah = $this->db->prepare("
            SELECT COUNT(*)
            FROM kas_bank
            WHERE jenis = 'gu'
              AND arah = 'masuk'
              AND jenis_dana = 'UP_GU'
              AND MONTH(COALESCE(tanggal_cair, tanggal)) = :bulan
              AND YEAR(COALESCE(tanggal_cair, tanggal)) = :tahun
              " . ($kecualiId !== null ? 'AND id <> :kecuali' : '') . "
        ");
        $paramsJumlah = [':bulan' => $bulan, ':tahun' => $tahun];
        if ($kecualiId !== null) {
            $paramsJumlah[':kecuali'] = $kecualiId;
        }
        $stmtJumlah->execute($paramsJumlah);
        $sudahAda = (int) $stmtJumlah->fetchColumn();

        if ($sudahAda >= self::MAX_GU_PER_BULAN) {
            throw new \RuntimeException(sprintf(
                'Bulan ini sudah memiliki %d GU (maksimal %d per bulan). '
                . 'Pengajuan GU berikutnya dilakukan bulan depan; sisa dana yang tidak terpakai dicatat sebagai TU.',
                $sudahAda,
                self::MAX_GU_PER_BULAN
            ));
        }
    }

    /**
     * Update mutasi kas/bank.
     */
    public function update(
        int $id,
        string $tanggal,
        string $jenis,
        ?string $nomorBukti,
        string $keterangan,
        float $nominal,
        string $status = 'cair',
        ?string $tanggalCair = null,
        string $arah = 'masuk',
        string $jenisDana = 'UP_GU'
    ): bool {
        try {
            $time = strtotime($tanggal) ?: time();
            $bulan = (int) date('m', $time);
            $tahun = (int) date('Y', $time);

            if ($status === 'cair' && empty($tanggalCair)) {
                $tanggalCair = $tanggal;
            }

            $arah      = in_array($arah, ['masuk', 'keluar'], true) ? $arah : 'masuk';
            $jenisDana = in_array($jenisDana, ['UP_GU', 'TU'], true) ? $jenisDana : 'UP_GU';

            // Edit bisa menaikkan nominal dana operasional melewati plafon.
            if ($jenisDana === 'UP_GU' && $arah === 'masuk') {
                $this->assertPlafonUpGu($nominal, (string) ($tanggalCair ?? $tanggal), null, $id);
            }

            $stmt = $this->db->prepare("
                UPDATE kas_bank
                SET tanggal = :tanggal,
                    tanggal_cair = :tanggal_cair,
                    tahun = :tahun,
                    bulan = :bulan,
                    jenis = :jenis,
                    arah = :arah,
                    jenis_dana = :jenis_dana,
                    status = :status,
                    nomor_bukti = :nomor_bukti,
                    keterangan = :keterangan,
                    nominal = :nominal
                WHERE id = :id
            ");
            return $stmt->execute([
                ':tanggal'      => $tanggal,
                ':tanggal_cair' => $tanggalCair,
                ':tahun'        => $tahun,
                ':bulan'        => $bulan,
                ':jenis'        => $jenis,
                ':arah'         => $arah,
                ':jenis_dana'   => $jenisDana,
                ':status'       => $status,
                ':nomor_bukti'  => !empty($nomorBukti) ? trim($nomorBukti) : null,
                ':keterangan'   => trim($keterangan),
                ':nominal'      => $nominal,
                ':id'           => $id,
            ]);
        } catch (PDOException $e) {
            error_log('Error updating kas_bank: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Tandai mutasi kas (GU) sebagai sudah cair.
     *
     * Tidak ada pemeriksaan plafon di sini: dana yang menunggu cair sudah
     * dihitung sebagai komitmen UP/GU saat dicatat, jadi mencairkannya hanya
     * memindahkan angka dari komitmen ke saldo — totalnya tidak berubah.
     */
    public function tandaiCair(int $id, ?string $tanggalCair = null): bool
    {
        try {
            $tgl = !empty($tanggalCair) ? $tanggalCair : date('Y-m-d');

            $stmt = $this->db->prepare("
                UPDATE kas_bank
                SET status = 'cair',
                    tanggal_cair = :tanggal_cair
                WHERE id = :id
            ");
            return $stmt->execute([
                ':tanggal_cair' => $tgl,
                ':id'           => $id,
            ]);
        } catch (PDOException $e) {
            error_log('Error marking kas_bank as cair: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Hapus mutasi kas/bank
     */
    public function delete(int $id): bool
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM kas_bank WHERE id = :id");
            return $stmt->execute([':id' => $id]);
        } catch (PDOException $e) {
            error_log('Error deleting kas_bank: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Posisi Uang TU (Tambah Uang) yang masih dipegang bendahara s/d tanggal
     * $batasAkhir (inklusif). Rumus sama dengan komposisi di getRingkasan():
     * pencairan TU masuk − belanja dari dana TU − setoran/keluar dana TU.
     */
    public function getDanaTuPerTanggal(string $batasAkhir): float
    {
        try {
            $stmtMasuk = $this->db->prepare("
                SELECT COALESCE(SUM(nominal), 0)
                FROM kas_bank
                WHERE jenis_dana = 'TU' AND arah = 'masuk' AND status = 'cair'
                  AND COALESCE(tanggal_cair, tanggal) <= :batas
            ");
            $stmtMasuk->execute([':batas' => $batasAkhir]);
            $masuk = (float) $stmtMasuk->fetchColumn();

            $stmtBelanja = $this->db->prepare("
                SELECT COALESCE(SUM(t.nilai), 0)
                FROM transaksi t
                WHERE t.status = 'diverifikasi'
                  AND t.pengajuan_tu_id IS NOT NULL
                  AND COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal) <= :batas
            ");
            $stmtBelanja->execute([':batas' => $batasAkhir]);
            $belanja = (float) $stmtBelanja->fetchColumn();

            $stmtKeluar = $this->db->prepare("
                SELECT COALESCE(SUM(nominal), 0)
                FROM kas_bank
                WHERE jenis_dana = 'TU' AND arah = 'keluar' AND status = 'cair'
                  AND COALESCE(tanggal_cair, tanggal) <= :batas
            ");
            $stmtKeluar->execute([':batas' => $batasAkhir]);
            $keluar = (float) $stmtKeluar->fetchColumn();

            return max(0.0, $masuk - $belanja - $keluar);
        } catch (PDOException $e) {
            error_log('Error calculating dana TU per tanggal: ' . $e->getMessage());
            return 0.0;
        }
    }

    /**
     * Komposisi saldo kas/bank per tanggal: total, Uang TU, dan Uang GU.
     *
     * @return array{total:float, dana_tu:float, dana_gu:float}
     */
    public function getSaldoPerKantongPerTanggal(string $batasAkhir): array
    {
        $saldo = $this->getSaldoPerTanggal($batasAkhir);
        $danaTu = $this->getDanaTuPerTanggal($batasAkhir);

        return [
            'total'   => $saldo,
            'dana_tu' => $danaTu,
            'dana_gu' => $saldo - $danaTu,
        ];
    }

    /**
     * Riwayat mutasi pelimpahan dana ke BP untuk satu tahun anggaran.
     */
    public function getPelimpahanByTahun(int $tahun): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT k.*, u.username AS created_by_name
                FROM kas_bank k
                LEFT JOIN users u ON k.created_by = u.id
                WHERE k.jenis = 'pelimpahan'
                  AND k.tahun = :tahun
                ORDER BY k.tanggal DESC, k.id DESC
            ");
            $stmt->execute([':tahun' => $tahun]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error fetching pelimpahan BP: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Catat pelimpahan sisa dana kas/bank ke Bendahara Pengeluaran (BP).
     *
     * Nominal default = seluruh saldo pada tanggal pelimpahan sehingga saldo
     * menjadi Rp0. Bila saldo mencakup Uang TU, nominal dialokasikan otomatis
     * ke kantong UP/GU lalu TU agar komposisi kantong tetap tidak negatif.
     *
     * @return array{ids:int[], rows:array<int,array{jenis_dana:string, nominal:float}>, saldo_sebelum:float, saldo_sesudah:float}
     * @throws \RuntimeException bila nominal tidak valid / melebihi saldo
     */
    public function catatPelimpahanBp(
        string $tanggal,
        float $nominal,
        ?string $nomorBukti,
        string $keterangan,
        int $createdBy
    ): array {
        $nominal = round($nominal, 2);
        if ($nominal <= 0) {
            throw new \RuntimeException('Nominal pelimpahan harus lebih besar dari 0.');
        }

        $komposisi = $this->getSaldoPerKantongPerTanggal($tanggal);
        $saldo = (float) $komposisi['total'];

        if ($saldo <= 0.005) {
            throw new \RuntimeException('Tidak ada saldo kas yang dapat dilimpahkan pada tanggal tersebut (saldo sudah Rp0).');
        }
        if ($nominal > $saldo + 0.005) {
            throw new \RuntimeException(sprintf(
                'Nominal pelimpahan Rp %s melebihi saldo kas per %s (Rp %s).',
                number_format($nominal, 0, ',', '.'),
                date('d/m/Y', strtotime($tanggal)),
                number_format($saldo, 0, ',', '.')
            ));
        }

        $guTersedia = max(0.0, min((float) $komposisi['dana_gu'], $saldo));
        $tuTersedia = max(0.0, min((float) $komposisi['dana_tu'], $saldo - $guTersedia));

        $dariGu = round(min($nominal, $guTersedia), 2);
        $dariTu = round($nominal - $dariGu, 2);
        if ($dariTu > $tuTersedia + 0.01) {
            throw new \RuntimeException('Komposisi saldo tidak konsisten: nominal pelimpahan melebihi dana yang tersedia.');
        }
        if ($dariTu < 0) {
            $dariTu = 0.0;
        }

        $alokasi = [];
        if ($dariGu > 0.004) {
            $alokasi[] = ['jenis_dana' => 'UP_GU', 'nominal' => $dariGu];
        }
        if ($dariTu > 0.004) {
            $alokasi[] = ['jenis_dana' => 'TU', 'nominal' => $dariTu];
        }
        if ($alokasi === []) {
            throw new \RuntimeException('Nominal pelimpahan terlalu kecil untuk dicatat.');
        }

        $nomorBukti = $nomorBukti !== null && trim($nomorBukti) !== '' ? trim($nomorBukti) : null;
        $keterangan = trim($keterangan);

        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $ids = [];
            $split = count($alokasi) > 1;
            foreach ($alokasi as $bagian) {
                $ketBaris = $keterangan;
                if ($split) {
                    $ketBaris .= $bagian['jenis_dana'] === 'TU' ? ' (Uang TU)' : ' (Uang GU)';
                }
                $ids[] = $this->create(
                    $tanggal,
                    'pelimpahan',
                    $nomorBukti,
                    $ketBaris,
                    (float) $bagian['nominal'],
                    $createdBy,
                    'cair',
                    $tanggal,
                    'keluar',
                    $bagian['jenis_dana']
                );
            }
            if ($ownTransaction) {
                $this->db->commit();
            }

            return [
                'ids'           => $ids,
                'rows'          => $alokasi,
                'saldo_sebelum' => $saldo,
                'saldo_sesudah' => $this->getSaldoPerTanggal($tanggal),
            ];
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof \RuntimeException) {
                throw $e;
            }
            throw new \RuntimeException('Gagal mencatat pelimpahan ke BP: ' . $e->getMessage());
        }
    }

    /**
     * Hitung ringkasan kas & bank (SALDO BERJALAN / KUMULATIF):
     * - Saldo kas riil = saldo awal baseline (saldo_awal terakhir <= akhir periode)
     *   + seluruh penerimaan CAIR sejak baseline s/d akhir periode
     *   - seluruh belanja UP diverifikasi sejak baseline s/d akhir periode.
     *   Baseline dipakai agar belanja lama sebelum saldo awal (mis. Jan) yang
     *   sudah tercermin di saldo awal Sept tidak mengurangi saldo dua kali.
     *   Jika belum ada baris saldo_awal, fallback ke kumulatif murni
     *   (seluruh cair - seluruh keluar) agar minus data yang hilang tetap terlihat.
     * - GU menunggu cair = kumulatif (seluruh pengajuan s/d akhir periode),
     *   agar SPJ bulan lalu tetap tampil saat filter bulan berjalan.
     * - Komposisi saldo: dana_tu_di_kas = pencairan TU - belanja dari TU -
     *   setoran sisa TU; dana_gu_di_kas = saldo kas - dana TU (dana
     *   operasional UP/GU). Keduanya kumulatif s/d akhir periode.
     * - Rincian per-bulan (saldo_awal, pencairan_up/gu, total_penerimaan_cair,
     *   total_pengeluaran_diverifikasi, belanja_siap_gu) tetap dipertahankan
     *   untuk tabel & badge periode berjalan.
     */
    public function getRingkasan(int $bulan, int $tahun, ?float $plafondUp = null): array
    {
        $plafondUp ??= $this->getPlafonUp($tahun);
        try {
            // 1. Rincian penerimaan CAIR periode berjalan (untuk tabel & badge).
            //    Basis bulan = tanggal efektif kas (COALESCE(tanggal_cair, tanggal)),
            //    konsisten dengan getByPeriode, BKU, dan sumber saldo dashboard.
            $stmtCair = $this->db->prepare("
                SELECT jenis, SUM(nominal) as total
                FROM kas_bank
                WHERE MONTH(COALESCE(tanggal_cair, tanggal)) = :bulan
                  AND YEAR(COALESCE(tanggal_cair, tanggal)) = :tahun
                  AND status = 'cair'
                GROUP BY jenis
            ");
            $stmtCair->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            $cairRows = $stmtCair->fetchAll(PDO::FETCH_KEY_PAIR);

            $saldoAwal      = (float) ($cairRows['saldo_awal'] ?? 0);
            $pencairanUp    = (float) ($cairRows['up'] ?? 0);
            $pencairanGu    = (float) ($cairRows['gu'] ?? 0);
            $penerimaanLain = (float) (($cairRows['setoran'] ?? 0) + ($cairRows['lainnya'] ?? 0));
            $totalPenerimaanCair = $saldoAwal + $pencairanUp + $pencairanGu + $penerimaanLain;

            // 2. Belanja UP diverifikasi periode berjalan yang BELUM di-SPJ-kan
            //    (siap diajukan GU berikutnya; yang sudah tercakup pengajuan
            //    tidak dihitung lagi agar tidak klaim ganda). Belanja yang
            //    dibayar dari dana TU dikecualikan — TU diselesaikan lewat
            //    SPJ TU/setoran sisa, bukan diajukan sebagai GU.
            $stmtTrx = $this->db->prepare("
                SELECT COALESCE(SUM(nilai), 0)
                FROM transaksi
                WHERE status = 'diverifikasi'
                  AND sumber_dana = 'UP'
                  AND pengajuan_gu_id IS NULL
                  AND pengajuan_tu_id IS NULL
                  AND MONTH(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :bulan
                  AND YEAR(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :tahun
            ");
            $stmtTrx->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            $totalPengeluaranDiverifikasi = (float) $stmtTrx->fetchColumn();

            // 2b. Rincian seluruh belanja UP periode ini untuk rekonsiliasi kas:
            //     total kas keluar = siap GU + sudah di-SPJ GU + belanja dana TU.
            $stmtKeluar = $this->db->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN pengajuan_gu_id IS NOT NULL THEN nilai ELSE 0 END), 0) AS sudah_spj_gu,
                    COALESCE(SUM(CASE WHEN pengajuan_gu_id IS NULL AND pengajuan_tu_id IS NOT NULL THEN nilai ELSE 0 END), 0) AS dana_tu,
                    COALESCE(SUM(nilai), 0) AS total_kas
                FROM transaksi
                WHERE status = 'diverifikasi'
                  AND sumber_dana = 'UP'
                  AND MONTH(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :bulan
                  AND YEAR(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :tahun
            ");
            $stmtKeluar->execute([':bulan' => $bulan, ':tahun' => $tahun]);
            $keluarRows = $stmtKeluar->fetch(PDO::FETCH_ASSOC) ?: [];
            $pengeluaranSudahSpj = (float) ($keluarRows['sudah_spj_gu'] ?? 0);
            $pengeluaranDanaTu   = (float) ($keluarRows['dana_tu'] ?? 0);
            $totalPengeluaranKas = (float) ($keluarRows['total_kas'] ?? 0);

            // 3. Saldo berjalan kumulatif s/d akhir periode diminta.
            //    Satu sumber kebenaran dengan BKU (getSaldoPerTanggal).
            $cutoff = sprintf('%04d-%02d-%02d', $tahun, $bulan, (int) date('t', mktime(0, 0, 0, $bulan, 1, $tahun)));

            $baselineInfo    = $this->getBaselineSaldoAwal($cutoff);
            $baselineTanggal = $baselineInfo['tanggal'] ?? null;
            $baselineNominal = $baselineInfo['nominal'] ?? 0.0;
            $saldoKasSaatIni = $this->getSaldoPerTanggal($cutoff);

            // 4. GU menunggu cair KUMULATIF s/d cutoff (bukan hanya bulan ini),
            //    agar pengajuan SPJ bulan lalu tetap tampil di bulan berjalan.
            //    Hanya dana operasional (UP_GU): GU TU bukan potensi GU.
            $stmtPending = $this->db->prepare("
                SELECT COALESCE(SUM(nominal), 0)
                FROM kas_bank
                WHERE status = 'menunggu_cair'
                  AND arah = 'masuk'
                  AND jenis_dana = 'UP_GU'
                  AND tanggal <= :cutoff
            ");
            $stmtPending->execute([':cutoff' => $cutoff]);
            $guMenungguCair = (float) $stmtPending->fetchColumn();

            // 5. Proyeksi Saldo Kas setelah GU yang menunggu cair masuk
            $proyeksiKasSetelahCair = $saldoKasSaatIni + $guMenungguCair;

            // 6. Belanja terverifikasi yang BELUM diganti GU (potensi GU
            //    berikutnya). Hanya belanja setelah batas GU terakhir pada
            //    periode ini, dan tidak memuat belanja yang sudah masuk pengajuan
            //    GU mana pun (pengajuan_gu_id IS NULL). Belanja dari dana TU
            //    dikecualikan karena TU ditutup lewat setoran, bukan GU.
            $awalBulan = sprintf('%04d-%02d-01', $tahun, $bulan);
            // Batas "GU terakhir" = tanggal GU DIAJUKAN, bukan tanggal cair:
            // belanja setelah SPJ itu ditutup memang milik putaran berikutnya,
            // sedangkan belanja yang sudah tercakup dikecualikan oleh
            // pengajuan_gu_id IS NULL di bawah.
            $stmtGuTerakhir = $this->db->prepare("
                SELECT tanggal
                FROM kas_bank
                WHERE jenis = 'gu' AND arah = 'masuk' AND jenis_dana = 'UP_GU'
                  AND COALESCE(tanggal_cair, tanggal) <= :cutoff
                ORDER BY tanggal DESC, id DESC
                LIMIT 1
            ");
            $stmtGuTerakhir->execute([':cutoff' => $cutoff]);
            $tglGuTerakhir = $stmtGuTerakhir->fetchColumn() ?: null;

            $bawahBelanja = $awalBulan;
            if ($tglGuTerakhir !== null && $tglGuTerakhir > $bawahBelanja) {
                $bawahBelanja = (string) $tglGuTerakhir;
            }

            $stmtBelanjaBelum = $this->db->prepare("
                SELECT COALESCE(SUM(nilai), 0) AS total, COUNT(*) AS jml
                FROM transaksi
                WHERE status = 'diverifikasi'
                  AND sumber_dana = 'UP'
                  AND pengajuan_gu_id IS NULL
                  AND pengajuan_tu_id IS NULL
                  AND COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal) >= :bawah
                  AND COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal) <= :cutoff
            ");
            $stmtBelanjaBelum->execute([':bawah' => $bawahBelanja, ':cutoff' => $cutoff]);
            $belanjaBelumRow      = $stmtBelanjaBelum->fetch(PDO::FETCH_ASSOC) ?: [];
            $belanjaBelumDiganti  = (float) ($belanjaBelumRow['total'] ?? 0);
            $belanjaBelumJumlah   = (int) ($belanjaBelumRow['jml'] ?? 0);

            // Baris "Belanja Bulan Ini" tetap memakai rekap periode berjalan
            // (bukan hanya setelah GU terakhir) untuk tabel rincian.
            $belanjaSiapGu = $totalPengeluaranDiverifikasi;

            // 7. Komposisi saldo kas s/d cutoff:
            //    - Uang TU = pencairan TU - belanja yang dibayar dari TU - setoran sisa TU.
            //      Dana ini masih "dipegang" dan wajib di-SPJ-kan/disetor.
            //    - Uang GU = sisa saldo kas di luar dana TU (dana operasional UP/GU).
            $stmtTuMasuk = $this->db->prepare("
                SELECT COALESCE(SUM(nominal), 0)
                FROM kas_bank
                WHERE jenis_dana = 'TU' AND arah = 'masuk' AND status = 'cair'
                  AND COALESCE(tanggal_cair, tanggal) <= :cutoff
            ");
            $stmtTuMasuk->execute([':cutoff' => $cutoff]);
            $tuMasuk = (float) $stmtTuMasuk->fetchColumn();

            $stmtTuKeluar = $this->db->prepare("
                SELECT COALESCE(SUM(t.nilai), 0)
                FROM transaksi t
                WHERE t.status = 'diverifikasi'
                  AND t.pengajuan_tu_id IS NOT NULL
                  AND COALESCE(t.tanggal_lunas_dibayar, DATE(t.diverifikasi_at), t.tanggal) <= :cutoff
            ");
            $stmtTuKeluar->execute([':cutoff' => $cutoff]);
            $tuKeluar = (float) $stmtTuKeluar->fetchColumn();

            $stmtTuSetor = $this->db->prepare("
                SELECT COALESCE(SUM(nominal), 0)
                FROM kas_bank
                WHERE jenis_dana = 'TU' AND arah = 'keluar' AND status = 'cair'
                  AND COALESCE(tanggal_cair, tanggal) <= :cutoff
            ");
            $stmtTuSetor->execute([':cutoff' => $cutoff]);
            $tuSetor = (float) $stmtTuSetor->fetchColumn();

            $danaTuDiKas = max(0.0, $tuMasuk - $tuKeluar - $tuSetor);
            $danaGuDiKas = $saldoKasSaatIni - $danaTuDiKas;

            // 8. Realisasi GU bulan berjalan = SUM nilai GU yang BENAR-BENAR
            //    diajukan (kas_bank jenis 'gu'), bukan plafon dan bukan total
            //    belanja. Nilai tiap GU dihitung dari SPJ, jadi bisa di bawah
            //    plafon. Status menunggu_cair & cair sama-sama dihitung: begitu
            //    diajukan, jatah putaran bulan itu sudah terpakai.
            //
            //    Basis bulan = TANGGAL CAIR (COALESCE(tanggal_cair, tanggal)).
            //    Keputusan ini disengaja: siklus nyata adalah pengajuan LPJ akhir
            //    bulan lalu cair awal bulan berikutnya, kemudian belanja dan
            //    ditutup SPJ lagi hingga cair sebelum akhir bulan yang sama —
            //    artinya satu bulan bisa berisi 2x CAIR GU. GU yang belum cair
            //    belum punya tanggal_cair sehingga jatuh ke tanggal pengajuan.
            //    Aturan 2 putaran per bulan (assertPlafonUpGu) memakai basis ini.
            //    TU dihitung terpisah dan tidak mengurangi kapasitas GU.
            $stmtGuBulan = $this->db->prepare("
                SELECT COALESCE(SUM(nominal), 0) AS total, COUNT(*) AS jml
                FROM kas_bank
                WHERE jenis = 'gu'
                  AND arah = 'masuk'
                  AND jenis_dana = 'UP_GU'
                  AND MONTH(COALESCE(tanggal_cair, tanggal)) = :bulan
                  AND YEAR(COALESCE(tanggal_cair, tanggal)) = :tahun
                  AND COALESCE(tanggal_cair, tanggal) <= :cutoff
            ");
            $stmtGuBulan->execute([':bulan' => $bulan, ':tahun' => $tahun, ':cutoff' => $cutoff]);
            $guBulanRow    = $stmtGuBulan->fetch(PDO::FETCH_ASSOC) ?: [];
            $realisasiGu   = (float) ($guBulanRow['total'] ?? 0);
            $jumlahGuBulan = (int) ($guBulanRow['jml'] ?? 0);

            // Realisasi TU bulan berjalan: belanja yang dibayar dari dana TU.
            $stmtTuBulan = $this->db->prepare("
                SELECT COALESCE(SUM(nilai), 0)
                FROM transaksi
                WHERE status = 'diverifikasi'
                  AND pengajuan_tu_id IS NOT NULL
                  AND MONTH(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :bulan
                  AND YEAR(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :tahun
                  AND COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal) <= :cutoff
            ");
            $stmtTuBulan->execute([':bulan' => $bulan, ':tahun' => $tahun, ':cutoff' => $cutoff]);
            $realisasiTu = (float) $stmtTuBulan->fetchColumn();

            // 9. Kapasitas bulanan = plafon × maksimal putaran (batas teoretis).
            //    Potensi GU berikutnya = min(belanja belum diganti, plafon),
            //    hanya bila putaran bulan ini masih tersedia. Nilai final GU
            //    tetap mengikuti SPJ yang benar-benar diajukan.
            $kapasitasPlafon  = $plafondUp * self::MAX_GU_PER_BULAN;
            $terpakaiPlafonUp = $realisasiGu;

            $sisaPutaranGu    = max(0, self::MAX_GU_PER_BULAN - $jumlahGuBulan);
            $potensiGu        = $sisaPutaranGu > 0 ? min($belanjaBelumDiganti, $plafondUp) : 0.0;
            // Belanja yang tidak muat di putaran berikutnya (di atas plafon).
            $belanjaLebihPlafon = $belanjaBelumDiganti > $plafondUp
                ? $belanjaBelumDiganti - $plafondUp
                : 0.0;

            $proyeksiTerpakai = min($kapasitasPlafon, $realisasiGu + $potensiGu);
            $proyeksiSisa     = $kapasitasPlafon - $proyeksiTerpakai;

            // Rekonsiliasi: dengan asumsi dana UP awal = plafon dan TU tidak
            // terpakai, saldo seharusnya = plafon − belanja belum diganti.
            $saldoSeharusnya = $plafondUp - $belanjaBelumDiganti;
            $selisihRekonsiliasi = $saldoKasSaatIni - $saldoSeharusnya;

            return [
                'bulan'                          => $bulan,
                'tahun'                          => $tahun,
                'plafond_up'                     => $plafondUp,
                'saldo_awal'                     => $saldoAwal,
                'pencairan_up'                   => $pencairanUp,
                'pencairan_gu'                   => $pencairanGu,
                'penerimaan_lain'                => $penerimaanLain,
                'total_penerimaan_cair'          => $totalPenerimaanCair,
                'total_pengeluaran_diverifikasi' => $totalPengeluaranDiverifikasi,
                'saldo_kas_saat_ini'             => $saldoKasSaatIni,
                'gu_menunggu_cair'               => $guMenungguCair,
                'belanja_siap_gu'                => $belanjaSiapGu,
                'pengeluaran_sudah_spj_gu'       => $pengeluaranSudahSpj,
                'pengeluaran_dana_tu'            => $pengeluaranDanaTu,
                'total_pengeluaran_kas'          => $totalPengeluaranKas,
                'proyeksi_kas_setelah_cair'      => $proyeksiKasSetelahCair,
                'dana_tu_di_kas'                 => $danaTuDiKas,
                'dana_gu_di_kas'                 => $danaGuDiKas,
                // Plafon hanya batas per putaran; kapasitas bulanan =
                // plafon × MAX_GU_PER_BULAN. Terpakai = realisasi GU nyata.
                'siklus_gu'                      => self::MAX_GU_PER_BULAN,
                'kapasitas_plafon'               => $kapasitasPlafon,
                'terpakai_plafon_up'             => $terpakaiPlafonUp,
                'sisa_plafon_up'                 => $kapasitasPlafon - $terpakaiPlafonUp,
                // Realisasi bulan berjalan untuk segmen progress (GU vs TU).
                'realisasi_gu'                   => $realisasiGu,
                'realisasi_tu'                   => $realisasiTu,
                // Potensi GU berikutnya = min(belanja belum diganti, plafon).
                // Perkiraan, bukan realisasi; nilai final mengikuti SPJ.
                'jumlah_gu_bulan'                => $jumlahGuBulan,
                'sisa_putaran_gu'                => $sisaPutaranGu,
                'belanja_belum_diganti'          => $belanjaBelumDiganti,
                'belanja_belum_diganti_jumlah'   => $belanjaBelumJumlah,
                'batas_belanja'                  => $bawahBelanja,
                'belanja_lebih_plafon'           => $belanjaLebihPlafon,
                'potensi_gu'                     => $potensiGu,
                'proyeksi_terpakai'              => $proyeksiTerpakai,
                'proyeksi_sisa'                  => $proyeksiSisa,
                'selisih_rekonsiliasi'           => $selisihRekonsiliasi,
                'saldo_seharusnya'               => $saldoSeharusnya,
                'cutoff'                         => $cutoff,
                'baseline_tanggal'               => $baselineTanggal,
                'baseline_nominal'               => $baselineNominal,
            ];
        } catch (PDOException $e) {
            error_log('Error calculating ringkasan kas: ' . $e->getMessage());
            return [
                'bulan'                          => $bulan,
                'tahun'                          => $tahun,
                'plafond_up'                     => $plafondUp,
                'saldo_awal'                     => 0,
                'pencairan_up'                   => 0,
                'pencairan_gu'                   => 0,
                'penerimaan_lain'                => 0,
                'total_penerimaan_cair'          => 0,
                'total_pengeluaran_diverifikasi' => 0,
                'saldo_kas_saat_ini'             => 0,
                'gu_menunggu_cair'               => 0,
                'belanja_siap_gu'                => 0,
                'pengeluaran_sudah_spj_gu'       => 0,
                'pengeluaran_dana_tu'            => 0,
                'total_pengeluaran_kas'          => 0,
                'proyeksi_kas_setelah_cair'      => 0,
                'dana_tu_di_kas'                 => 0,
                'dana_gu_di_kas'                 => 0,
                'siklus_gu'                      => self::MAX_GU_PER_BULAN,
                'kapasitas_plafon'               => $plafondUp * self::MAX_GU_PER_BULAN,
                'terpakai_plafon_up'             => 0,
                'sisa_plafon_up'                 => $plafondUp * self::MAX_GU_PER_BULAN,
                'realisasi_gu'                   => 0,
                'realisasi_tu'                   => 0,
                'jumlah_gu_bulan'                => 0,
                'sisa_putaran_gu'                => self::MAX_GU_PER_BULAN,
                'belanja_belum_diganti'          => 0,
                'belanja_belum_diganti_jumlah'   => 0,
                'batas_belanja'                  => sprintf('%04d-%02d-01', $tahun, $bulan),
                'belanja_lebih_plafon'           => 0,
                'potensi_gu'                     => 0,
                'proyeksi_terpakai'              => 0,
                'proyeksi_sisa'                  => $plafondUp * self::MAX_GU_PER_BULAN,
                'selisih_rekonsiliasi'           => 0,
                'saldo_seharusnya'               => 0,
                'cutoff'                         => sprintf('%04d-%02d-01', $tahun, $bulan),
                'baseline_tanggal'               => null,
                'baseline_nominal'               => 0.0,
            ];
        }
    }
}
