<?php

namespace App\Controllers;

use App\Models\Pagu;
use App\Models\Rak;
use App\Models\Transaksi;
use App\Models\Seksi;
use App\Models\Program;
use App\Models\Kegiatan;
use App\Models\SubKegiatan;
use App\Models\KasBank;
use App\Services\SerapanReportService;

class DashboardController {
    private Pagu $paguModel;
    private Rak $rakModel;
    private Transaksi $transaksiModel;
    private Seksi $seksiModel;
    private Program $programModel;
    private Kegiatan $kegiatanModel;
    private SubKegiatan $subKegiatanModel;
    private ?KasBank $kasBankModel;
    private SerapanReportService $serapanService;

    // In-memory request caches to eliminate N+1 queries
    private ?array $allPagusCache = null;
    private array $rakByYearCache = [];
    private array $rakTotalByYearCache = [];
    private array $transaksiByYearCache = [];
    private array $transaksiTotalByYearCache = [];
    private ?array $seksiCache = null;
    
    public function __construct(
        Pagu $paguModel,
        Rak $rakModel,
        Transaksi $transaksiModel,
        Seksi $seksiModel,
        Program $programModel,
        Kegiatan $kegiatanModel,
        SubKegiatan $subKegiatanModel,
        ?KasBank $kasBankModel = null,
        ?SerapanReportService $serapanService = null
    ) {
        $this->paguModel = $paguModel;
        $this->rakModel = $rakModel;
        $this->transaksiModel = $transaksiModel;
        $this->seksiModel = $seksiModel;
        $this->programModel = $programModel;
        $this->kegiatanModel = $kegiatanModel;
        $this->subKegiatanModel = $subKegiatanModel;
        $this->kasBankModel = $kasBankModel;
        $this->serapanService = $serapanService ?? new SerapanReportService(\Database::getConnection());
    }
    
    /**
     * Display dashboard
     */
    public function index(): void {
        $tahun = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');

        // ── Admin Dashboard (separate view) ──
        if (!empty($_SESSION['is_admin']) && (!isset($_GET['view']) || $_GET['view'] !== 'public')) {
            $statusCounts      = $this->transaksiModel->getCountByStatus($tahun);
            $recentPending     = $this->transaksiModel->getRecentPending(10);
            $recentActivity    = $this->transaksiModel->getRecentActivityDetail(5);
            $pendingBySeksi    = $this->transaksiModel->getPendingCountBySeksi($tahun);
            $monthlyTrend      = $this->transaksiModel->getMonthlySubmissionTrend($tahun);
            $monthlyValueTrend = $this->transaksiModel->getMonthlyValueTrend($tahun);
            $serapanTotal      = $this->transaksiModel->getSerapanTotal($tahun);
            $serapanPerSeksi   = $this->transaksiModel->getSerapanPerSeksi($tahun);
            $pendingCount      = $this->transaksiModel->countPending();

            $bulanIni          = (int) date('m');
            $kasRingkasan      = $this->kasBankModel ? $this->kasBankModel->getRingkasan($bulanIni, $tahun) : null;

            // Opsi "dibayar dari dana TU" pada modal verifikasi (default GU).
            $pengajuanTuOptions = [];
            try {
                $pengajuanTuOptions = (new \App\Models\PengajuanTu(\Database::getConnection()))->getCairDenganSisa();
            } catch (\Throwable $e) {
                error_log('Gagal memuat opsi pengajuan TU: ' . $e->getMessage());
            }

            $pageTitle  = 'Dashboard Admin';
            $activePage = 'dashboard';
            $viewFile   = __DIR__ . '/../../views/dashboard/admin.php';

            include __DIR__ . '/../../views/layout.php';
            return;
        }

        // ── Public Dashboard (unchanged) ──
        // Get filter parameters
        $filters = [
            'seksi_id' => isset($_GET['seksi_id']) && $_GET['seksi_id'] !== '' ? (int) $_GET['seksi_id'] : null,
            'program_id' => isset($_GET['program_id']) && $_GET['program_id'] !== '' ? (int) $_GET['program_id'] : null,
            'kegiatan_id' => isset($_GET['kegiatan_id']) && $_GET['kegiatan_id'] !== '' ? (int) $_GET['kegiatan_id'] : null,
            'sub_kegiatan_id' => isset($_GET['sub_kegiatan_id']) && $_GET['sub_kegiatan_id'] !== '' ? (int) $_GET['sub_kegiatan_id'] : null,
        ];
        
        // Get filter options
        $filterOptions = $this->getFilterOptions($filters);
        
        // Get statistics with filters
        $stats = $this->getStatistics($tahun, $filters);
        
        // Get monthly data for chart with filters
        $monthlyData = $this->getMonthlyData($tahun, $filters);

        // Get monthly absorption details grouped by sub kegiatan and rekening
        $monthlyAbsorptionDetails = $this->getMonthlyAbsorptionDetails($tahun, $filters);
        
        // Get serapan percentage with filters
        $serapan = $this->getSerapan($tahun, $filters);
        
        // Get breakdown data
        $breakdownData = $this->getBreakdownData($tahun, $filters);
        
        // Get hierarchical data
        $hierarchicalData = $this->getHierarchicalData($tahun, $filters);

        // Get deviation details (sub kegiatan & rekening yang tidak sesuai RAK)
        $deviationDetails = $this->getDeviationDetails($tahun, $filters);

        // Get semester rekap (sisa dana per semester per rekening)
        $semesterRekap = $this->getSemesterRekapData($tahun, $filters);

        // Rekap pagu & realisasi per tagar (mengikuti filter dashboard)
        $tagRecap = $this->getTagRecap($tahun, $filters);

        // Page Title
        $pageTitle = 'CDK Wilayah Bojonegoro';
        $activePage = 'dashboard';
        $viewFile = __DIR__ . '/../../views/dashboard/index.php';
        
        include __DIR__ . '/../../views/layout.php';
    }
    
    /**
     * Get filter options based on current filters
     * 
     * @param array $filters
     * @return array
     */
    private function getFilterOptions(array $filters): array {
        // Get all seksi (not filtered)
        $seksiOptions = $this->seksiModel->getAll();
        
        // Get programs - filter by seksi if selected
        $programOptions = [];
        if (!empty($filters['seksi_id'])) {
            // Get programs that have sub_kegiatan with this seksi_id
            $allPrograms = $this->programModel->getAll();
            $allSubKegiatan = $this->subKegiatanModel->getAll();
            
            // Find sub_kegiatan with this seksi_id
            $validSubKegiatanIds = array_column(
                array_filter($allSubKegiatan, function($sk) use ($filters) {
                    return $sk['seksi_id'] == $filters['seksi_id'];
                }),
                'id'
            );
            
            // Find kegiatan that have these sub_kegiatan
            $allKegiatan = $this->kegiatanModel->getAll();
            $validKegiatanIds = array_unique(array_column(
                array_filter($allSubKegiatan, function($sk) use ($validSubKegiatanIds) {
                    return in_array($sk['id'], $validSubKegiatanIds);
                }),
                'kegiatan_id'
            ));
            
            // Find programs that have these kegiatan
            $validProgramIds = array_unique(array_column(
                array_filter($allKegiatan, function($k) use ($validKegiatanIds) {
                    return in_array($k['id'], $validKegiatanIds);
                }),
                'program_id'
            ));
            
            // Filter programs
            $programOptions = array_filter($allPrograms, function($p) use ($validProgramIds) {
                return in_array($p['id'], $validProgramIds);
            });
        } else {
            $programOptions = $this->programModel->getAll();
        }
        
        // Get kegiatan - filter by program if selected
        $kegiatanOptions = [];
        if (!empty($filters['program_id'])) {
            $kegiatanOptions = $this->kegiatanModel->getAll();
            $kegiatanOptions = array_filter($kegiatanOptions, function($k) use ($filters) {
                return $k['program_id'] == $filters['program_id'];
            });
        } elseif (!empty($filters['seksi_id'])) {
            // Filter by seksi
            $allKegiatan = $this->kegiatanModel->getAll();
            $allSubKegiatan = $this->subKegiatanModel->getAll();
            
            $validSubKegiatanIds = array_column(
                array_filter($allSubKegiatan, function($sk) use ($filters) {
                    return $sk['seksi_id'] == $filters['seksi_id'];
                }),
                'id'
            );
            
            $validKegiatanIds = array_unique(array_column(
                array_filter($allSubKegiatan, function($sk) use ($validSubKegiatanIds) {
                    return in_array($sk['id'], $validSubKegiatanIds);
                }),
                'kegiatan_id'
            ));
            
            $kegiatanOptions = array_filter($allKegiatan, function($k) use ($validKegiatanIds) {
                return in_array($k['id'], $validKegiatanIds);
            });
        } else {
            $kegiatanOptions = $this->kegiatanModel->getAll();
        }
        
        // Get sub_kegiatan - filter by kegiatan or seksi if selected
        $subKegiatanOptions = [];
        if (!empty($filters['kegiatan_id'])) {
            $allSubKegiatan = $this->subKegiatanModel->getAll();
            $subKegiatanOptions = array_filter($allSubKegiatan, function($sk) use ($filters) {
                return $sk['kegiatan_id'] == $filters['kegiatan_id'];
            });
        } elseif (!empty($filters['program_id'])) {
            // Filter by program
            $allSubKegiatan = $this->subKegiatanModel->getAll();
            $allKegiatan = $this->kegiatanModel->getAll();
            
            $validKegiatanIds = array_column(
                array_filter($allKegiatan, function($k) use ($filters) {
                    return $k['program_id'] == $filters['program_id'];
                }),
                'id'
            );
            
            $subKegiatanOptions = array_filter($allSubKegiatan, function($sk) use ($validKegiatanIds) {
                return in_array($sk['kegiatan_id'], $validKegiatanIds);
            });
        } elseif (!empty($filters['seksi_id'])) {
            // Filter by seksi
            $allSubKegiatan = $this->subKegiatanModel->getAll();
            $subKegiatanOptions = array_filter($allSubKegiatan, function($sk) use ($filters) {
                return $sk['seksi_id'] == $filters['seksi_id'];
            });
        } else {
            $subKegiatanOptions = $this->subKegiatanModel->getAll();
        }
        
        return [
            'seksi' => array_values($seksiOptions),
            'program' => array_values($programOptions),
            'kegiatan' => array_values($kegiatanOptions),
            'sub_kegiatan' => array_values($subKegiatanOptions)
        ];
    }
    
    /**
     * Get statistics for a year with filters
     * 
     * @param int $tahun
     * @param array $filters
     * @return array
     */
    private function getStatistics(int $tahun, array $filters = []): array {
        // Get all pagu for the year from cache
        $pagus = $this->getPagusCache();
        $totalPagu = 0;
        $totalRak = 0;
        $totalRealisasi = 0;
        
        foreach ($pagus as $pagu) {
            if ($pagu['tahun'] == $tahun && $this->matchesFilters($pagu, $filters)) {
                $totalPagu += (float) $pagu['nilai_pagu'];
                
                // Get total RAK for this rekening and year (cached batch)
                $rakTotal = $this->getRakTotalByRekeningAndYear((int) $pagu['rekening_id'], $tahun);
                $totalRak += $rakTotal;
                
                // Get total transactions for this rekening and year (cached batch)
                $transaksiTotal = $this->getTransaksiTotalByRekeningAndYear((int) $pagu['rekening_id'], $tahun);
                $totalRealisasi += $transaksiTotal;
            }
        }
        
        $sisaAnggaran = $totalPagu - $totalRealisasi;
        $percentage = $totalPagu > 0 ? ($totalRealisasi / $totalPagu) * 100 : 0;
        
        return [
            'tahun' => $tahun,
            'total_pagu' => $totalPagu,
            'total_rak' => $totalRak,
            'total_realisasi' => $totalRealisasi,
            'sisa_anggaran' => $sisaAnggaran,
            'percentage' => $percentage
        ];
    }
    
    /**
     * Get monthly data for chart
     * 
     * @param int $tahun
     * @param array $filters
     * @return array
     */
    private function getMonthlyData(int $tahun, array $filters = []): array {
        $monthlyRak = array_fill(1, 12, 0);
        $monthlyRealisasi = array_fill(1, 12, 0);
        $monthlyAlerts = [];
        
        // Get all pagu for the year from cache
        $pagus = $this->getPagusCache();
        
        foreach ($pagus as $pagu) {
            if ($pagu['tahun'] == $tahun && $this->matchesFilters($pagu, $filters)) {
                $rid = (int) $pagu['rekening_id'];
                // Get RAK data for each month (cached batch)
                $raks = $this->getRakByRekeningAndYear($rid, $tahun);
                foreach ($raks as $rak) {
                    $monthlyRak[(int)$rak['bulan']] += (float) $rak['nilai_rak'];
                }
                
                // Get transactions for each month (cached batch)
                $transaksis = $this->getTransaksiByRekeningAndYear($rid, $tahun);
                foreach ($transaksis as $transaksi) {
                    $bulan = Transaksi::bulanEfektifRealisasi($transaksi);
                    if ($bulan >= 1 && $bulan <= 12) {
                        $monthlyRealisasi[$bulan] += (float) $transaksi['nilai'];
                    }
                }
            }
        }
        
        // Check for alerts: Realisasi > RAK (over) atau Realisasi < RAK (under).
        // Hanya bulan yang sudah SELESAI yang dinilai. Bulan berjalan belum final
        // (realisasi bisa bertambah) sehingga tidak dicatat sebagai under/over.
        $currentMonth = (int) date('n');
        $currentYear  = (int) date('Y');
        for ($bulan = 1; $bulan <= 12; $bulan++) {
            if ($tahun > $currentYear) continue;                       // tahun mendatang: belum ada penilaian
            if ($currentYear == $tahun && $bulan >= $currentMonth) continue; // bulan berjalan & future

            if ($monthlyRak[$bulan] > 0) {
                if ($monthlyRealisasi[$bulan] > $monthlyRak[$bulan]) {
                    $monthlyAlerts[] = [
                        'type'       => 'over',
                        'bulan'      => $bulan,
                        'rak'        => $monthlyRak[$bulan],
                        'realisasi'  => $monthlyRealisasi[$bulan]
                    ];
                } elseif ($monthlyRealisasi[$bulan] < $monthlyRak[$bulan]) {
                    $monthlyAlerts[] = [
                        'type'       => 'under',
                        'bulan'      => $bulan,
                        'rak'        => $monthlyRak[$bulan],
                        'realisasi'  => $monthlyRealisasi[$bulan]
                    ];
                }
            }
        }
        
        return [
            'rak' => $monthlyRak,
            'realisasi' => $monthlyRealisasi,
            'alerts' => $monthlyAlerts
        ];
    }
    
    /**
     * Get serapan (absorption) percentage
     * 
     * @param int $tahun
     * @param array $filters
     * @return float
     */
    private function getSerapan(int $tahun, array $filters = []): float {
        $totalPagu = 0;
        $totalRealisasi = 0;
        
        $pagus = $this->getPagusCache();
        foreach ($pagus as $pagu) {
            if ($pagu['tahun'] == $tahun && $this->matchesFilters($pagu, $filters)) {
                $totalPagu += (float) $pagu['nilai_pagu'];
                $transaksiTotal = $this->getTransaksiTotalByRekeningAndYear((int) $pagu['rekening_id'], $tahun);
                $totalRealisasi += $transaksiTotal;
            }
        }
        
        return $totalPagu > 0 ? ($totalRealisasi / $totalPagu) * 100 : 0;
    }
    
    /**
     * Check if pagu matches filters
     * 
     * @param array $pagu
     * @param array $filters
     * @return bool
     */
    private function matchesFilters(array $pagu, array $filters): bool {
        // Check seksi filter
        if (!empty($filters['seksi_id'])) {
            if (!isset($pagu['sub_kegiatan_seksi_id']) || $pagu['sub_kegiatan_seksi_id'] != $filters['seksi_id']) {
                return false;
            }
        }
        
        // Check program filter
        if (!empty($filters['program_id'])) {
            if (!isset($pagu['program_id']) || $pagu['program_id'] != $filters['program_id']) {
                return false;
            }
        }
        
        // Check kegiatan filter
        if (!empty($filters['kegiatan_id'])) {
            if (!isset($pagu['kegiatan_id']) || $pagu['kegiatan_id'] != $filters['kegiatan_id']) {
                return false;
            }
        }
        
        // Check sub_kegiatan filter
        if (!empty($filters['sub_kegiatan_id'])) {
            if (!isset($pagu['sub_kegiatan_id']) || $pagu['sub_kegiatan_id'] != $filters['sub_kegiatan_id']) {
                return false;
            }
        }
        
        return true;
    }
    
    
    /**
     * Rekap pagu & realisasi per tagar RKA, mengikuti filter dashboard.
     *
     * @return array<int, array{tagar:string,label:string,count:int,pagu:float,realisasi:float,sisa:float,serapan:float}>
     */
    private function getTagRecap(int $tahun, array $filters = []): array
    {
        $agg = [];
        foreach ($this->getPagusCache() as $p) {
            if ((int) ($p['tahun'] ?? 0) !== $tahun || !$this->matchesFilters($p, $filters)) {
                continue;
            }

            $tag = trim((string) ($p['tagar'] ?? ''));
            if ($tag === '') {
                $tag = '#PAD';
            }
            $key = $tag;
            if (!isset($agg[$key])) {
                $agg[$key] = [
                    'tagar' => $key,
                    'label' => $key,
                    'count' => 0,
                    'pagu' => 0.0,
                    'realisasi' => 0.0,
                    'sisa' => 0.0,
                    'serapan' => 0.0,
                ];
            }

            $pagu = (float) ($p['nilai_pagu'] ?? 0);
            $realisasi = $this->getTransaksiTotalByRekeningAndYear((int) ($p['rekening_id'] ?? 0), $tahun);
            $agg[$key]['count']++;
            $agg[$key]['pagu'] += $pagu;
            $agg[$key]['realisasi'] += $realisasi;
            $agg[$key]['sisa'] += $pagu - $realisasi;
        }

        foreach ($agg as &$t) {
            $t['serapan'] = $t['pagu'] > 0 ? ($t['realisasi'] / $t['pagu']) * 100 : 0.0;
        }
        unset($t);
        uasort($agg, fn($a, $b) => $b['pagu'] <=> $a['pagu']);

        return array_values($agg);
    }

    /**
     * Get breakdown data for visualization
     * 
     * @param int $tahun
     * @param array $filters
     * @return array
     */
    private function getBreakdownData(int $tahun, array $filters): array {
        $pagus = $this->getPagusCache();
        $breakdown = [];
        $bulanBerjalan = $tahun == (int) date('Y') ? (int) date('n') : 12;
        $seksiMap = $this->getSeksiMap();
        
        foreach ($pagus as $pagu) {
            if ($pagu['tahun'] == $tahun && $this->matchesFilters($pagu, $filters)) {
                $rid = (int) $pagu['rekening_id'];
                $paguVal = (float) $pagu['nilai_pagu'];
                $realisasiVal = $this->getTransaksiTotalByRekeningAndYear($rid, $tahun);
                
                // Hitung RAK kumulatif s/d bulan berjalan untuk rekening ini (cached batch)
                $rakKumulatifVal = 0;
                $raks = $this->getRakByRekeningAndYear($rid, $tahun);
                foreach ($raks as $rak) {
                    if ((int)$rak['bulan'] <= $bulanBerjalan) {
                        $rakKumulatifVal += (float) $rak['nilai_rak'];
                    }
                }

                // Determine breakdown level based on filters
                if (empty($filters['seksi_id'])) {
                    // Group by seksi (cached mapping)
                    $sid = $pagu['sub_kegiatan_seksi_id'] ?? null;
                    if ($sid && isset($seksiMap[$sid])) {
                        $key = $seksiMap[$sid];
                        if (!isset($breakdown[$key])) {
                            $breakdown[$key] = ['pagu' => 0, 'realisasi' => 0, 'rak_kumulatif' => 0];
                        }
                        $breakdown[$key]['pagu'] += $paguVal;
                        $breakdown[$key]['realisasi'] += $realisasiVal;
                        $breakdown[$key]['rak_kumulatif'] += $rakKumulatifVal;
                    }
                } elseif (empty($filters['program_id'])) {
                    // Group by program - data already in pagu
                    $key = $pagu['nama_program'] ?? 'Unknown';
                    if (!isset($breakdown[$key])) {
                        $breakdown[$key] = ['pagu' => 0, 'realisasi' => 0, 'rak_kumulatif' => 0];
                    }
                    $breakdown[$key]['pagu'] += $paguVal;
                    $breakdown[$key]['realisasi'] += $realisasiVal;
                    $breakdown[$key]['rak_kumulatif'] += $rakKumulatifVal;
                } elseif (empty($filters['kegiatan_id'])) {
                    // Group by kegiatan - data already in pagu
                    $key = $pagu['nama_kegiatan'] ?? 'Unknown';
                    if (!isset($breakdown[$key])) {
                        $breakdown[$key] = ['pagu' => 0, 'realisasi' => 0, 'rak_kumulatif' => 0];
                    }
                    $breakdown[$key]['pagu'] += $paguVal;
                    $breakdown[$key]['realisasi'] += $realisasiVal;
                    $breakdown[$key]['rak_kumulatif'] += $rakKumulatifVal;
                } else {
                    // Group by sub_kegiatan - data already in pagu
                    $key = $pagu['nama_sub_kegiatan'] ?? 'Unknown';
                    if (!isset($breakdown[$key])) {
                        $breakdown[$key] = ['pagu' => 0, 'realisasi' => 0, 'rak_kumulatif' => 0];
                    }
                    $breakdown[$key]['pagu'] += $paguVal;
                    $breakdown[$key]['realisasi'] += $realisasiVal;
                    $breakdown[$key]['rak_kumulatif'] += $rakKumulatifVal;
                }
            }
        }
        
        return $breakdown;
    }
    
    /**
     * Get hierarchical structure of budget
     * 
     * @param int $tahun
     * @param array $filters
     * @return array
     */
    private function getHierarchicalData(int $tahun, array $filters): array {
        $pagus = $this->getPagusCache();
        
        // Fetch seksi data for mapping
        $seksis = $this->seksiModel->getAll();
        $seksiMap = [];
        $seksiKodeMap = [];
        foreach ($seksis as $s) {
            $seksiMap[$s['id']] = $s['nama_seksi'];
            $seksiKodeMap[$s['id']] = $s['kode_seksi'] ?? '';
        }
        
        $hierarchy = [];
        
        foreach ($pagus as $pagu) {
            if ($pagu['tahun'] == $tahun && $this->matchesFilters($pagu, $filters)) {
                $sid = $pagu['sub_kegiatan_seksi_id'] ?? 0;
                $pid = $pagu['program_id'];
                $kid = $pagu['kegiatan_id'];
                $skid = $pagu['sub_kegiatan_id'];
                $rid = (int) $pagu['rekening_id'];
                
                $realisasiRek = $this->getTransaksiTotalByRekeningAndYear($rid, $tahun);
                $paguRek = (float) $pagu['nilai_pagu'];
                
                if (!isset($hierarchy[$sid])) {
                    $hierarchy[$sid] = [
                        'type' => 'Seksi',
                        'kode' => $seksiKodeMap[$sid] ?? '-',
                        'nama' => $seksiMap[$sid] ?? 'Tidak Diketahui',
                        'pagu' => 0,
                        'realisasi' => 0,
                        'children' => []
                    ];
                }
                
                if (!isset($hierarchy[$sid]['children'][$pid])) {
                    $hierarchy[$sid]['children'][$pid] = [
                        'type' => 'Program',
                        'kode' => $pagu['kode_program'] ?? '',
                        'nama' => $pagu['nama_program'] ?? '',
                        'pagu' => 0,
                        'realisasi' => 0,
                        'children' => []
                    ];
                }
                
                if (!isset($hierarchy[$sid]['children'][$pid]['children'][$kid])) {
                    $hierarchy[$sid]['children'][$pid]['children'][$kid] = [
                        'type' => 'Kegiatan',
                        'kode' => $pagu['kode_kegiatan'] ?? '',
                        'nama' => $pagu['nama_kegiatan'] ?? '',
                        'pagu' => 0,
                        'realisasi' => 0,
                        'children' => []
                    ];
                }
                
                if (!isset($hierarchy[$sid]['children'][$pid]['children'][$kid]['children'][$skid])) {
                    $hierarchy[$sid]['children'][$pid]['children'][$kid]['children'][$skid] = [
                        'type' => 'Sub Kegiatan',
                        'kode' => $pagu['kode_sub_kegiatan'] ?? '',
                        'nama' => $pagu['nama_sub_kegiatan'] ?? '',
                        'pagu' => 0,
                        'realisasi' => 0,
                        'children' => []
                    ];
                }
                
                $hierarchy[$sid]['children'][$pid]['children'][$kid]['children'][$skid]['children'][$rid] = [
                    'type' => 'Belanja',
                    'kode' => $pagu['kode_rekening'] ?? '',
                    'nama' => $pagu['nama_rekening'] ?? '',
                    'pagu' => $paguRek,
                    'realisasi' => $realisasiRek,
                    'children' => []
                ];
                
                // Accumulate totals upwards
                $hierarchy[$sid]['children'][$pid]['children'][$kid]['children'][$skid]['pagu'] += $paguRek;
                $hierarchy[$sid]['children'][$pid]['children'][$kid]['children'][$skid]['realisasi'] += $realisasiRek;
                
                $hierarchy[$sid]['children'][$pid]['children'][$kid]['pagu'] += $paguRek;
                $hierarchy[$sid]['children'][$pid]['children'][$kid]['realisasi'] += $realisasiRek;
                
                $hierarchy[$sid]['children'][$pid]['pagu'] += $paguRek;
                $hierarchy[$sid]['children'][$pid]['realisasi'] += $realisasiRek;
                
                $hierarchy[$sid]['pagu'] += $paguRek;
                $hierarchy[$sid]['realisasi'] += $realisasiRek;
            }
        }
        
        // Sort keys by kode
        uasort($hierarchy, fn($a, $b) => strcmp($a['kode'], $b['kode']));
        foreach($hierarchy as &$s) {
            uasort($s['children'], fn($a, $b) => strcmp($a['kode'], $b['kode']));
            foreach($s['children'] as &$p) {
                uasort($p['children'], fn($a, $b) => strcmp($a['kode'], $b['kode']));
                foreach($p['children'] as &$k) {
                    uasort($k['children'], fn($a, $b) => strcmp($a['kode'], $b['kode']));
                    foreach($k['children'] as &$sk) {
                        uasort($sk['children'], fn($a, $b) => strcmp($a['kode'], $b['kode']));
                    }
                }
            }
        }
        
        return $hierarchy;
    }

    /**
     * Get monthly absorption grouped by sub kegiatan and rekening.
     *
     * @param int $tahun
     * @param array $filters
     * @return array
     */
    private function getMonthlyAbsorptionDetails(int $tahun, array $filters): array {
        // Didelegasikan ke service pusat — angka identik dengan export Excel.
        return $this->serapanService->absorption($this->getPagusCache(), $tahun, $filters);
    }

    /**
     * Get deviation details: sub kegiatan & rekening that deviate from RAK plan
     * Returns list of sub_kegiatan with rekening that have realisasi != rak
     *
     * @param int $tahun
     * @param array $filters
     * @return array
     */
    private function getDeviationDetails(int $tahun, array $filters): array {
        $pagus = $this->getPagusCache();
        $currentMonth = (int) date('n');
        $currentYear  = (int) date('Y');

        $subKegiatanMap = [];

        foreach ($pagus as $pagu) {
            if ($pagu['tahun'] != $tahun || !$this->matchesFilters($pagu, $filters)) continue;

            $skid   = $pagu['sub_kegiatan_id'];
            $rid    = (int) $pagu['rekening_id'];
            $skNama = $pagu['nama_sub_kegiatan'] ?? 'Unknown';
            $skKode = $pagu['kode_sub_kegiatan'] ?? '';
            $rNama  = $pagu['nama_rekening']  ?? 'Unknown';
            $rKode  = $pagu['kode_rekening']  ?? '';

            // Get RAK per month for this rekening (cached batch)
            $raks = $this->getRakByRekeningAndYear($rid, $tahun);
            $rakByMonth = [];
            foreach ($raks as $r) {
                $rakByMonth[(int)$r['bulan']] = (float)$r['nilai_rak'];
            }

            // Get realisasi per month (cached batch)
            $transaksis = $this->getTransaksiByRekeningAndYear($rid, $tahun);
            $realisasiByMonth = [];
            foreach ($transaksis as $t) {
                $b = Transaksi::bulanEfektifRealisasi($t);
                $realisasiByMonth[$b] = ($realisasiByMonth[$b] ?? 0) + (float)$t['nilai'];
            }

            // Rekening yang sudah ada penyerapan di bulan manapun (sebelum/sesudah bulan RAK)
            // tidak perlu ditampilkan — hanya tampilkan yang belum ada penyerapan sama sekali
            $totalRealisasiRekening = array_sum($realisasiByMonth);
            if ($totalRealisasiRekening > 0) continue;

            // Check deviation per month
            $rekeningDeviations = [];
            for ($b = 1; $b <= 12; $b++) {
                // Hanya bulan yang sudah selesai (bulan berjalan belum final).
                if ($currentYear == $tahun && $b >= $currentMonth) continue;
                // Skip months with no RAK planned
                if (($rakByMonth[$b] ?? 0) == 0) continue;

                $rakVal  = $rakByMonth[$b];
                $realVal = $realisasiByMonth[$b] ?? 0;

                // Hanya tampilkan deviasi yang di bawah RAK (realisasi < rak)
                if ($realVal < $rakVal) {
                    $rekeningDeviations[] = [
                        'bulan'     => $b,
                        'rak'       => $rakVal,
                        'realisasi' => $realVal,
                        'selisih'   => $realVal - $rakVal,
                        'type'      => 'under',
                    ];
                }
            }

            if (empty($rekeningDeviations)) continue;

            if (!isset($subKegiatanMap[$skid])) {
                $subKegiatanMap[$skid] = [
                    'kode' => $skKode,
                    'nama' => $skNama,
                    'rekening' => []
                ];
            }

            $subKegiatanMap[$skid]['rekening'][$rid] = [
                'kode'       => $rKode,
                'nama'       => $rNama,
                'deviations' => $rekeningDeviations,
            ];
        }

        return $subKegiatanMap;
    }

    /**
     * Get semester rekap: sisa dana yang bisa ditarik per semester per rekening.
     * Sisa dihitung dari (Total RAK semester) - (Total Realisasi semester).
     * Semester 1 = Jan-Jun, Semester 2 = Jul-Des.
     *
     * @param int   $tahun
     * @param array $filters
     * @return array Grouped by sub kegiatan
     */
    private function getSemesterRekapData(int $tahun, array $filters): array {
        // Didelegasikan ke service pusat — angka identik dengan export Excel.
        return $this->serapanService->semester($this->getPagusCache(), $tahun, $filters);
    }

    // ──────────────────────────────────────────────────────────
    // BATCH CACHING HELPERS (OPTIMASI N+1 QUERY)
    // ──────────────────────────────────────────────────────────

    private function getPagusCache(): array {
        if ($this->allPagusCache === null) {
            $this->allPagusCache = $this->paguModel->getAll();
        }
        return $this->allPagusCache;
    }

    private function loadRakByYear(int $tahun): void {
        if (isset($this->rakByYearCache[$tahun])) {
            return;
        }
        $db = \Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM rak WHERE tahun = :tahun ORDER BY bulan ASC");
        $stmt->execute([':tahun' => $tahun]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $byRekening = [];
        $totalByRekening = [];
        foreach ($rows as $r) {
            $rid = (int) $r['rekening_id'];
            $byRekening[$rid][] = $r;
            $totalByRekening[$rid] = ($totalByRekening[$rid] ?? 0) + (float) $r['nilai_rak'];
        }
        $this->rakByYearCache[$tahun] = $byRekening;
        $this->rakTotalByYearCache[$tahun] = $totalByRekening;
    }

    private function getRakByRekeningAndYear(int $rekeningId, int $tahun): array {
        $this->loadRakByYear($tahun);
        return $this->rakByYearCache[$tahun][$rekeningId] ?? [];
    }

    private function getRakTotalByRekeningAndYear(int $rekeningId, int $tahun): float {
        $this->loadRakByYear($tahun);
        return (float) ($this->rakTotalByYearCache[$tahun][$rekeningId] ?? 0);
    }

    private function loadTransaksiByYear(int $tahun): void {
        if (isset($this->transaksiByYearCache[$tahun])) {
            return;
        }
        $db = \Database::getConnection();
        try {
            $stmt = $db->prepare("
                SELECT * FROM transaksi
                WHERE YEAR(COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal)) = :tahun
                AND status = 'diverifikasi'
                ORDER BY COALESCE(tanggal_lunas_dibayar, DATE(diverifikasi_at), tanggal) DESC
            ");
            $stmt->execute([':tahun' => $tahun]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            // Fallback jika kolom status belum ada (lingkungan lokal belum migrate)
            $stmt = $db->prepare("
                SELECT * FROM transaksi 
                WHERE YEAR(tanggal) = :tahun
                ORDER BY tanggal DESC
            ");
            $stmt->execute([':tahun' => $tahun]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }

        $byRekening = [];
        $totalByRekening = [];
        foreach ($rows as $t) {
            $rid = (int) $t['rekening_id'];
            $byRekening[$rid][] = $t;
            $totalByRekening[$rid] = ($totalByRekening[$rid] ?? 0) + (float) $t['nilai'];
        }
        $this->transaksiByYearCache[$tahun] = $byRekening;
        $this->transaksiTotalByYearCache[$tahun] = $totalByRekening;
    }

    private function getTransaksiByRekeningAndYear(int $rekeningId, int $tahun): array {
        $this->loadTransaksiByYear($tahun);
        return $this->transaksiByYearCache[$tahun][$rekeningId] ?? [];
    }

    private function getTransaksiTotalByRekeningAndYear(int $rekeningId, int $tahun): float {
        $this->loadTransaksiByYear($tahun);
        return (float) ($this->transaksiTotalByYearCache[$tahun][$rekeningId] ?? 0);
    }

    private function getSeksiMap(): array {
        if ($this->seksiCache === null) {
            $seksis = $this->seksiModel->getAll();
            $this->seksiCache = [];
            foreach ($seksis as $s) {
                $this->seksiCache[$s['id']] = $s['nama_seksi'];
            }
        }
        return $this->seksiCache;
    }
}

