<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="theme-color" content="#0f172a">
    <title><?= htmlspecialchars($pageTitle ?? 'CDK Bojonegoro') ?></title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <!-- Custom CSS with cache busting -->
    <link rel="stylesheet" href="<?= base_url('css/style.css') ?>?v=<?= file_exists(__DIR__ . '/../public/css/style.css') ? filemtime(__DIR__ . '/../public/css/style.css') : time() ?>">

    <!-- Design Tokens -->
    <style>
    :root {
        --status-success: #059669;
        --status-success-bg: #ecfdf5;
        --status-success-border: #bbf7d0;
        --status-warning: #d97706;
        --status-warning-bg: #fffbeb;
        --status-warning-border: #fde68a;
        --status-danger: #dc2626;
        --status-danger-bg: #fef2f2;
        --status-danger-border: #fecaca;
        --status-neutral: #94a3b8;
        --status-neutral-bg: #f1f5f9;
        --status-neutral-border: #e2e8f0;

        --fs-xs: 0.68rem;
        --fs-sm: 0.75rem;
        --fs-base: 0.85rem;
        --fs-md: 0.95rem;
        --fs-lg: 1.1rem;
        --fs-xl: 1.35rem;
    }
    </style>

    <?php if (isset($additionalCSS)): ?>
        <?php foreach ($additionalCSS as $css): ?>
            <link rel="stylesheet" href="<?= htmlspecialchars($css) ?>">
        <?php endforeach; ?>
    <?php endif; ?>
</head>

<body>
    <div class="wrapper d-flex">
        <?php $hideSidebar = (isset($activePage) && in_array($activePage, ['dashboard', 'analisa_sisa'], true)) && empty($_SESSION['is_admin']); ?>
        <?php if (!$hideSidebar): ?>
            <!-- Sidebar -->
            <aside id="sidebar" class="sidebar">
                <div class="sidebar-header">
                    <h4 class="mb-0">
                        <span class="sidebar-brand-seal"><img src="<?= base_url('images/logo_jatim.png') ?>" alt="Logo Jawa Timur"></span>
                        <span class="ms-2" style="font-size:1.1rem; line-height: 1.2;">CDK Wilayah Bojonegoro<br><small
                                style="font-size:0.7rem; opacity:0.65; font-weight:500; letter-spacing:0.04em;">DISHUT PROV. JATIM · MONITORING ANGGARAN</small></span>
                    </h4>
                    <button class="btn btn-link d-md-none text-white p-0" id="sidebarClose" type="button"
                        aria-label="Tutup menu" style="font-size:1.25rem;opacity:0.7;">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <nav class="sidebar-nav">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link <?= (isset($activePage) && $activePage === 'dashboard') ? 'active' : '' ?>"
                                href="<?= base_url() ?>">
                                <i class="bi bi-speedometer2"></i>
                                <span>Dashboard</span>
                            </a>
                        </li>
                        <?php if (isset($_SESSION['is_admin']) && $_SESSION['is_admin']): ?>
                            <?php
                                // Get pending count for badge (cached per request)
                                $sidebarPendingCount = 0;
                                try {
                                    if (isset($pendingCount)) {
                                        $sidebarPendingCount = $pendingCount;
                                    } else {
                                        $db = \Database::getConnection();
                                        $stmt = $db->query("SELECT COUNT(*) FROM transaksi WHERE status = 'diajukan'");
                                        $sidebarPendingCount = (int) $stmt->fetchColumn();
                                    }
                                } catch (\Exception $e) {}
                            ?>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'transaksi') ? 'active' : '' ?>"
                                    href="<?= base_url('transaksi') ?>">
                                    <i class="bi bi-receipt"></i>
                                    <span>Transaksi</span>
                                    <?php if ($sidebarPendingCount > 0): ?>
                                        <span class="badge badge-pulse ms-auto"
                                              title="<?= (int) $sidebarPendingCount ?> transaksi menunggu verifikasi"
                                              aria-label="<?= (int) $sidebarPendingCount ?> transaksi menunggu verifikasi">
                                            <?= $sidebarPendingCount ?>
                                        </span>
                                    <?php endif; ?>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link"
                                    href="<?= base_url('seksi/transaksi') ?>">
                                    <i class="bi bi-pencil-square"></i>
                                    <span>Input Transaksi</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'kas_bank') ? 'active' : '' ?>"
                                    href="<?= base_url('kas-bank') ?>">
                                    <i class="bi bi-bank"></i>
                                    <span>Kas & Bank (UP/GU)</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'pelimpahan_bp') ? 'active' : '' ?>"
                                    href="<?= base_url('pelimpahan-bp') ?>">
                                    <i class="bi bi-arrow-up-right-circle"></i>
                                    <span>Pelimpahan Dana ke BP</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <?php
                                    $sidebarTuPending = 0;
                                    try {
                                        $db = \Database::getConnection();
                                        $s = $db->query("SELECT COUNT(*) FROM pengajuan_tu WHERE status = 'diajukan'");
                                        $sidebarTuPending = (int) $s->fetchColumn();
                                    } catch (\Exception $e) {}
                                ?>
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'pengajuan_tu') ? 'active' : '' ?>"
                                    href="<?= base_url('pengajuan-tu') ?>">
                                    <i class="bi bi-plus-circle-dotted"></i>
                                    <span>Tambah Uang (TU)</span>
                                    <?php if ($sidebarTuPending > 0): ?>
                                        <span class="badge badge-pulse ms-auto"
                                              title="<?= (int) $sidebarTuPending ?> pengajuan TU menunggu persetujuan"
                                              aria-label="<?= (int) $sidebarTuPending ?> pengajuan TU menunggu persetujuan">
                                            <?= $sidebarTuPending ?>
                                        </span>
                                    <?php endif; ?>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'pengajuan_gu') ? 'active' : '' ?>"
                                    href="<?= base_url('pengajuan-gu') ?>">
                                    <i class="bi bi-send-check"></i>
                                    <span>Pengajuan GU (SPJ)</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'transfer_perjadin') ? 'active' : '' ?>"
                                    href="<?= base_url('transfer-perjadin') ?>">
                                    <i class="bi bi-arrow-left-right"></i>
                                    <span>Transfer Perjalanan Dinas</span>
                                </a>
                            </li>

                            <li class="nav-divider"></li>
                            <li class="nav-group-label">Master Data</li>

                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'seksi') ? 'active' : '' ?>"
                                    href="<?= base_url('seksi') ?>">
                                    <i class="bi bi-building"></i>
                                    <span>Seksi</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'program') ? 'active' : '' ?>"
                                    href="<?= base_url('program') ?>">
                                    <i class="bi bi-folder"></i>
                                    <span>Program</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'kegiatan') ? 'active' : '' ?>"
                                    href="<?= base_url('kegiatan') ?>">
                                    <i class="bi bi-list-task"></i>
                                    <span>Kegiatan</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'sub_kegiatan') ? 'active' : '' ?>"
                                    href="<?= base_url('sub-kegiatan') ?>">
                                    <i class="bi bi-list-nested"></i>
                                    <span>Sub Kegiatan</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'rekening') ? 'active' : '' ?>"
                                    href="<?= base_url('rekening') ?>">
                                    <i class="bi bi-wallet2"></i>
                                    <span>Rekening</span>
                                </a>
                            </li>

                            <li class="nav-divider"></li>
                            <li class="nav-group-label">Anggaran</li>

                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'pagu') ? 'active' : '' ?>"
                                    href="<?= base_url('pagu') ?>">
                                    <i class="bi bi-cash-stack"></i>
                                    <span>Pagu</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'analisa_sisa') ? 'active' : '' ?>"
                                    href="<?= base_url('analisa-sisa-anggaran') ?>">
                                    <i class="bi bi-graph-up-arrow"></i>
                                    <span>Analisa Sisa Anggaran</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'rencana_penyerapan') ? 'active' : '' ?>"
                                    href="<?= base_url('rencana-penyerapan') ?>">
                                    <i class="bi bi-calendar3-range"></i>
                                    <span>Rencana Penyerapan</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'rak') ? 'active' : '' ?>"
                                    href="<?= base_url('rak') ?>">
                                    <i class="bi bi-calendar-month"></i>
                                    <span>RAK</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'rekap_rak') ? 'active' : '' ?>"
                                    href="<?= base_url('rak/rekap') ?>">
                                    <i class="bi bi-calendar2-check"></i>
                                    <span>Rekap RAK</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'kalibrasi_kuitansi') ? 'active' : '' ?>"
                                    href="<?= base_url('kuitansi/kalibrasi') ?>">
                                    <i class="bi bi-printer"></i>
                                    <span>Kalibrasi Kuitansi</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= (isset($activePage) && $activePage === 'kalibrasi_sppd2') ? 'active' : '' ?>"
                                    href="<?= base_url('spj/sppd2/kalibrasi') ?>">
                                    <i class="bi bi-sliders"></i>
                                    <span>Kalibrasi Lembar 2 SPPD</span>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
            </aside>
        <?php endif; ?>

        <!-- Main Content -->
        <div class="main-content flex-grow-1" <?= $hideSidebar ? 'style="margin-left: 0; width: 100%;"' : '' ?>>
            <!-- Header -->
            <header class="header">
                <div class="header-content d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center">
                        <?php if (!$hideSidebar): ?>
                            <button class="btn btn-link d-md-none" id="sidebarToggle" type="button" aria-label="Buka menu">
                                <i class="bi bi-list"></i>
                            </button>
                        <?php endif; ?>
                        <?php if ($hideSidebar): ?>
                            <img src="<?= base_url('images/logo_jatim.png') ?>" alt="Logo Jatim"
                                style="height:35px; width:auto; margin-right:12px;">
                        <?php endif; ?>
                        <?php
                            // Top bar Dashboard Admin: tampilkan breadcrumb ringan + tanggal hari ini
                            // (menghindari duplikasi teks "Dashboard Admin" dengan judul utama halaman).
                            $isAdminDashHeader = (isset($activePage) && $activePage === 'dashboard') && !empty($_SESSION['is_admin']);
                            if ($isAdminDashHeader) {
                                $hariMapId  = ['Sun' => 'Minggu', 'Mon' => 'Senin', 'Tue' => 'Selasa', 'Wed' => 'Rabu', 'Thu' => 'Kamis', 'Fri' => 'Jumat', 'Sat' => 'Sabtu'];
                                $bulanMapId = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
                                $tanggalId  = ($hariMapId[date('D')] ?? '') . ', ' . (int) date('j') . ' ' . ($bulanMapId[(int) date('n')] ?? '') . ' ' . date('Y');
                            }
                        ?>
                        <?php if ($isAdminDashHeader): ?>
                            <div style="line-height:1.25;min-width:0;">
                                <nav class="d-flex align-items-center gap-1" aria-label="breadcrumb" style="font-size:var(--fs-sm);color:var(--gray-400);">
                                    <i class="bi bi-house-door"></i>
                                    <span>Beranda</span>
                                    <span style="opacity:0.6;">/</span>
                                    <span class="fw-semibold" style="color:#1e293b;">Dashboard Admin</span>
                                </nav>
                                <div class="d-none d-sm-flex align-items-center gap-1 mt-1" style="font-size:var(--fs-xs);color:var(--gray-400);">
                                    <i class="bi bi-calendar3"></i>
                                    <span><?= htmlspecialchars($tanggalId) ?></span>
                                </div>
                            </div>
                        <?php elseif (!empty($pageBreadcrumb)): ?>
                            <div style="line-height:1.25;min-width:0;">
                                <nav class="d-flex align-items-center gap-1 flex-wrap" aria-label="breadcrumb"
                                    style="font-size:var(--fs-sm);color:var(--gray-500);">
                                    <i class="bi bi-house-door"></i>
                                    <?php foreach ($pageBreadcrumb as $crumbIndex => $crumb): ?>
                                        <?php if ($crumbIndex > 0): ?>
                                            <span style="opacity:0.6;">/</span>
                                        <?php endif; ?>
                                        <?php if (!empty($crumb['url'])): ?>
                                            <a href="<?= htmlspecialchars($crumb['url']) ?>"
                                                style="color:var(--gray-500);text-decoration:none;"><?= htmlspecialchars($crumb['label']) ?></a>
                                        <?php else: ?>
                                            <span class="fw-semibold" style="color:#1e293b;"><?= htmlspecialchars($crumb['label']) ?></span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </nav>
                            </div>
                        <?php else: ?>
                            <h5 class="mb-0 fw-bold" style="color:#1e293b;">
                                <?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h5>
                        <?php endif; ?>
                    </div>
                    <div class="header-actions">
                        <?php
                        // Dropdown profil terpadu (nama + peran + logout); mode tamu = tombol login.
                        $pdName = $_SESSION['username'] ?? '';
                        $pdRole = !empty($_SESSION['is_admin']) ? 'Admin' : ucfirst((string) ($_SESSION['role'] ?? ''));
                        $pdSub = '';
                        if (!empty($_SESSION['seksi_id'])) {
                            try {
                                $dbPd = \Database::getConnection();
                                $stPd = $dbPd->prepare('SELECT nama_seksi FROM seksi WHERE id = ?');
                                $stPd->execute([$_SESSION['seksi_id']]);
                                $pdSub = (string) ($stPd->fetchColumn() ?: '');
                            } catch (\Exception $e) { $pdSub = ''; }
                        }
                        $pdVariant = 'light';
                        include __DIR__ . '/shared/_profile_dropdown.php';
                        ?>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <main class="content">
                <?php if (isset($content)): ?>
                    <?= $content ?>
                <?php else: ?>
                    <div class="container-fluid py-4">
                        <?php if (isset($viewFile)): ?>
                            <?php include $viewFile; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"></script>

    <!-- Base URL for JavaScript -->
    <script>
        const BASE_URL = '<?= rtrim(base_url(), '/') ?>/';
    </script>

    <!-- Custom JS with cache busting -->
    <script src="<?= base_url('js/app.js') ?>?v=<?= file_exists(__DIR__ . '/../public/js/app.js') ? filemtime(__DIR__ . '/../public/js/app.js') : time() ?>"></script>

    <?php if (isset($additionalJS)): ?>
        <?php foreach ($additionalJS as $js): ?>
            <script src="<?= htmlspecialchars($js) ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
</body>

</html>