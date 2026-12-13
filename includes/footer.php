<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — ROYAL LUMINA × NUSANTARA PORTAL FOOTER & FLUID MOBILE DOCK
 * ==============================================================================
 * 1. Royal Architectural Portal Footer (.ilmuna-portal-footer):
 *    - Kanvas Velvet Midnight-Navy -> Imperial Teal (#0C1D33 -> #153354 -> #0B5E6A)
 *      dengan pendaran cahaya Aurora Emas & Cyan lembut, pola Batik Kawung emas tipis,
 *      siluet Gunungan Wayang berparalaks halus, dan garis mahkota emas berkilau.
 *    - Kapsul navigasi cepat dengan Magnetic Sliding Hover Spotlight.
 *    - Tombol Scroll-to-Top Orb dengan cincin progres scroll SVG 24K Gold live.
 *    - Telemetri real-time: Indikator Sistem Online berdenyut, Peran Aktif, Jam WIB
 *      digital detik-nyata, dan lencana keamanan Guardian Dome.
 * 2. Fluid Spring-Physics Mobile Floating Dock (#ilmunaBottomNav):
 *    - Floating Glass Island dengan fisika pegas nyata (velocity + stiffness + damping)
 *      serta mahkota cahaya emas di atas tab aktif & ikon Bento Menu morphing.
 * 3. Nusantara Crystal Bottom Sheet (#ilmunaSheet):
 *    - Pencarian menu instan, swipe-down gesture elastis (rubber-band + velocity dismiss),
 *      highlight rute aktif otomatis, animasi bertingkat & indikator kapsul halaman.
 * ==============================================================================
 */

if (!defined('BASE_PATH')) {
    exit;
}

$activeRole    = $GLOBALS['activeRole'] ?? $activeRole ?? getActiveRole();
$currentScript = basename($_SERVER['PHP_SELF']);
$requestUri    = $_SERVER['REQUEST_URI'] ?? '';
$baseUrlFooter = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';

// -------- Ambil Identitas Sekolah dengan Cache Sesi Ringan (TTL 180 detik) --------
$_footerSchool = [
    'nama_sekolah'    => defined('APP_NAME') ? APP_NAME : 'Ilmuna Learn',
    'kurikulum_utama' => 'Kurikulum Merdeka',
    'tahun_ajaran'    => '',
    'semester'        => '',
    'kota'            => '',
    'akreditasi'      => '',
    'motto'           => 'Ekosistem Pembelajaran Digital & Akademik Terpadu',
];

try {
    $nowTs = time();
    $cacheValid = isset($_SESSION['_ilmuna_footer_school_v1'])
        && is_array($_SESSION['_ilmuna_footer_school_v1'])
        && (($nowTs - (int)($_SESSION['_ilmuna_footer_school_v1']['_ts'] ?? 0)) < 180)
        && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST';

    if ($cacheValid) {
        $_footerSchool = array_merge($_footerSchool, $_SESSION['_ilmuna_footer_school_v1']);
    } elseif (function_exists('getDBConnection')) {
        $dbFt = getDBConnection();
        $stFt = $dbFt->query("SELECT nama_sekolah, kurikulum_utama, tahun_pelajaran_aktif, semester_aktif, kabupaten_kota, akreditasi, semboyan_motto FROM identitas_sekolah ORDER BY is_active DESC, id ASC LIMIT 1");
        $rowFt = $stFt ? $stFt->fetch(PDO::FETCH_ASSOC) : null;
        if ($rowFt) {
            if (!empty(trim((string)($rowFt['nama_sekolah'] ?? '')))) {
                $_footerSchool['nama_sekolah'] = trim((string)$rowFt['nama_sekolah']);
            }
            if (!empty(trim((string)($rowFt['kurikulum_utama'] ?? '')))) {
                $_footerSchool['kurikulum_utama'] = trim((string)$rowFt['kurikulum_utama']);
            }
            if (!empty(trim((string)($rowFt['tahun_pelajaran_aktif'] ?? '')))) {
                $_footerSchool['tahun_ajaran'] = trim((string)$rowFt['tahun_pelajaran_aktif']);
            }
            if (!empty(trim((string)($rowFt['semester_aktif'] ?? '')))) {
                $_footerSchool['semester'] = trim((string)$rowFt['semester_aktif']);
            }
            if (!empty(trim((string)($rowFt['kabupaten_kota'] ?? '')))) {
                $_footerSchool['kota'] = trim((string)$rowFt['kabupaten_kota']);
            }
            if (!empty(trim((string)($rowFt['akreditasi'] ?? '')))) {
                $_footerSchool['akreditasi'] = trim((string)$rowFt['akreditasi']);
            }
            if (!empty(trim((string)($rowFt['semboyan_motto'] ?? '')))) {
                $_footerSchool['motto'] = trim((string)$rowFt['semboyan_motto']);
            }
        }
        $_SESSION['_ilmuna_footer_school_v1'] = array_merge($_footerSchool, ['_ts' => $nowTs]);
    }
} catch (Throwable $_eFt) {
    // Fallback aman tanpa mengganggu render halaman
}

$_roleDisplayMap = [
    'admin'     => ['label' => 'Administrator',    'icon' => 'solar:shield-user-bold-duotone'],
    'guru'      => ['label' => 'Guru Pengampu',    'icon' => 'solar:user-speak-bold-duotone'],
    'siswa'     => ['label' => 'Peserta Didik',    'icon' => 'solar:square-academic-cap-bold-duotone'],
    'orang_tua' => ['label' => 'Orang Tua / Wali', 'icon' => 'solar:users-group-two-rounded-bold-duotone'],
    'ortu'      => ['label' => 'Orang Tua / Wali', 'icon' => 'solar:users-group-two-rounded-bold-duotone'],
];
$_roleBadge = $_roleDisplayMap[strtolower((string)$activeRole)] ?? [
    'label' => ucfirst(str_replace('_', ' ', (string)$activeRole)),
    'icon'  => 'solar:user-check-rounded-bold-duotone',
];
if (!empty($currentRoleMeta['name'])) {
    $_roleBadge['label'] = (string)$currentRoleMeta['name'];
}

// Ornamen Nusantara SVG (versi terang untuk Sheet/Modal & versi Emas-Putih untuk Royal Dark Footer)
$_ftKawungLightSvg = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'%3E%3Cg fill='none' stroke='%231D3B5E' stroke-width='0.6' opacity='0.045'%3E%3Cellipse cx='10' cy='10' rx='6' ry='6'/%3E%3Cellipse cx='30' cy='10' rx='6' ry='6'/%3E%3Cellipse cx='10' cy='30' rx='6' ry='6'/%3E%3Cellipse cx='30' cy='30' rx='6' ry='6'/%3E%3C/g%3E%3C/svg%3E";
$_ftKawungGoldSvg  = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 44 44'%3E%3Cg fill='none' stroke='%23FDE68A' stroke-width='0.65' opacity='0.07'%3E%3Cellipse cx='11' cy='11' rx='6.5' ry='6.5'/%3E%3Cellipse cx='33' cy='11' rx='6.5' ry='6.5'/%3E%3Cellipse cx='11' cy='33' rx='6.5' ry='6.5'/%3E%3Cellipse cx='33' cy='33' rx='6.5' ry='6.5'/%3E%3Ccircle cx='22' cy='22' r='1.3' fill='%23F59E0B' stroke='none'/%3E%3C/g%3E%3C/svg%3E";
$_ftCornerGoldSvg  = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 180 180'%3E%3Cg fill='none' stroke='%23FDE68A' stroke-width='1.2' stroke-linecap='round' opacity='0.18'%3E%3Cpath d='M0,54 Q54,54 54,0'/%3E%3Cpath d='M0,86 Q86,86 86,0'/%3E%3Cpath d='M0,118 Q118,118 118,0'/%3E%3Cpath d='M0,150 Q150,150 150,0'/%3E%3Ccircle cx='28' cy='28' r='2.2' fill='%23F59E0B' stroke='none'/%3E%3Ccircle cx='58' cy='58' r='1.8' fill='%2352B2DC' stroke='none'/%3E%3Ccircle cx='88' cy='88' r='1.8' fill='%23F59E0B' stroke='none'/%3E%3C/g%3E%3C/svg%3E";
$_ftGununganUrl    = $baseUrlFooter . '/assets/img/gunungan.png';
$_ftLogoUrl        = $baseUrlFooter . '/assets/images/logo-learn.png';

// -------- Load daftar menu dari file konfigurasi terpusat (menu.php) --------
require_once __DIR__ . '/menu.php';

$_mobileNav    = $mobileNavMenus[$activeRole] ?? ['primary' => [], 'sheet' => []];
$_sidebarItems = [];
if (!empty($sidebarMenus[$activeRole]) && is_array($sidebarMenus[$activeRole])) {
    foreach ($sidebarMenus[$activeRole] as $_mItem) {
        if (($_mItem['type'] ?? '') === 'item') {
            $_sidebarItems[] = $_mItem;
        }
    }
}

$roleNavPrimary = !empty($_mobileNav['primary']) ? $_mobileNav['primary'] : [];
if (empty($roleNavPrimary) && !empty($_sidebarItems)) {
    foreach (array_slice($_sidebarItems, 0, 4) as $_sItem) {
        $roleNavPrimary[] = [
            'label' => $_sItem['label'] ?? 'Menu',
            'icon'  => $_sItem['icon']  ?? 'solar:widget-5-bold',
            'href'  => $_sItem['href']  ?? '#',
            'match' => $_sItem['route'] ?? '',
        ];
    }
}

$_primaryHrefs = [];
foreach ($roleNavPrimary as $_pItem) {
    if (!empty($_pItem['href'])) {
        $_primaryHrefs[rtrim((string)$_pItem['href'], '/')] = true;
    }
}

$uriPathLower   = strtolower((string)parse_url($requestUri, PHP_URL_PATH));
$scriptLowerNow = strtolower($currentScript);

$roleNavSheet = [];
$_hasLogout   = false;
foreach ($_sidebarItems as $_sItem) {
    $_href = (string)($_sItem['href'] ?? '');
    if ($_href !== '' && isset($_primaryHrefs[rtrim($_href, '/')])) {
        continue;
    }
    $_isCurrentSheetItem = false;
    if ($_href !== '') {
        $_hPath = strtolower((string)parse_url($_href, PHP_URL_PATH));
        $_hBase = basename($_hPath);
        if (($_hBase !== '' && ($_hBase === $scriptLowerNow || $_hBase . '.php' === $scriptLowerNow))
            || ($uriPathLower !== '' && $_hPath !== '' && substr($uriPathLower, -strlen($_hPath)) === $_hPath)) {
            $_isCurrentSheetItem = true;
        }
    }
    $_entry = [
        'label'  => $_sItem['label'] ?? 'Menu',
        'icon'   => $_sItem['icon']  ?? 'solar:widget-5-bold',
        'active' => $_isCurrentSheetItem,
    ];
    if ($_href !== '') {
        $_entry['href'] = $_href;
    }
    if (!empty($_sItem['onclick'])) {
        $_entry['onclick'] = $_sItem['onclick'];
        if (strpos((string)$_sItem['onclick'], 'ilmunaShowLogout') !== false) {
            $_hasLogout = true;
        }
    }
    if (!empty($_sItem['class']) && strpos((string)$_sItem['class'], 'logout') !== false) {
        $_entry['danger'] = true;
        $_hasLogout = true;
    }
    $roleNavSheet[] = $_entry;
}
if (!$_hasLogout) {
    $roleNavSheet[] = [
        'label'   => 'Keluar',
        'icon'    => 'solar:logout-2-bold',
        'danger'  => true,
        'active'  => false,
        'onclick' => 'ilmunaShowLogout()',
    ];
}

$sheetPages = array_chunk($roleNavSheet, 12);

if (!function_exists('ilmunaResolveActiveNavIndex')) {
    function ilmunaResolveActiveNavIndex(array $items, string $currentScript, string $requestUri): int {
        $scriptLower = strtolower($currentScript);
        $uriPath     = strtolower((string) parse_url($requestUri, PHP_URL_PATH));

        foreach ($items as $idx => $item) {
            if (!empty($item['match'])) {
                if (is_array($item['match'])) {
                    foreach ($item['match'] as $m) {
                        if (strtolower((string) $m) === $scriptLower) {
                            return $idx;
                        }
                    }
                } else {
                    $matchStr = strtolower((string) $item['match']);
                    if ($matchStr === $scriptLower || $matchStr . '.php' === $scriptLower) {
                        return $idx;
                    }
                }
            }

            if (!empty($item['href'])) {
                $hrefPath = strtolower((string) parse_url($item['href'], PHP_URL_PATH));
                $hrefBase = basename($hrefPath);
                if ($hrefBase !== '' && ($hrefBase === $scriptLower || $hrefBase . '.php' === $scriptLower)) {
                    return $idx;
                }
                if ($uriPath !== '' && $hrefPath !== '' && substr($uriPath, -strlen($hrefPath)) === $hrefPath) {
                    return $idx;
                }
            }
        }

        if (in_array($scriptLower, ['dashboard.php', 'index.php', 'home.php'], true) || strpos($uriPath, 'dashboard') !== false) {
            foreach ($items as $idx => $item) {
                $labelLower = strtolower($item['label'] ?? '');
                if (strpos($labelLower, 'dashboard') !== false || strpos($labelLower, 'beranda') !== false || strpos($labelLower, 'home') !== false) {
                    return $idx;
                }
            }
            return 0;
        }

        return 0;
    }
}

$activeNavIndex    = ilmunaResolveActiveNavIndex($roleNavPrimary, $currentScript, $requestUri);
$_hasActiveInSheet = false;
foreach ($roleNavSheet as $_rns) {
    if (!empty($_rns['active'])) {
        $_hasActiveInSheet = true;
        break;
    }
}
?>
    </main><!-- Close .ilmuna-content-area -->

    <!-- ======================================================================
     * ROYAL LUMINA × NUSANTARA ARCHITECTURAL PORTAL FOOTER
     * ====================================================================== -->
    <footer class="ilmuna-portal-footer ilmuna-footer-nav" id="ilmunaPortalFooter" role="contentinfo">
        <div class="ilm-ft-royal">
            <!-- Lapisan Cahaya Aurora, Crest Emas, Batik & Gunungan Wayang -->
            <div class="ilm-ft-crest" aria-hidden="true"></div>
            <div class="ilm-ft-aurora ilm-ft-aurora--gold" aria-hidden="true"></div>
            <div class="ilm-ft-aurora ilm-ft-aurora--cyan" aria-hidden="true"></div>
            <div class="ilm-ft-ornament-tl" aria-hidden="true"></div>
            <div class="ilm-ft-gunungan" aria-hidden="true"></div>

            <!-- Baris Utama: Identitas Lembaga & Kapsul Navigasi Magnetik -->
            <div class="ilm-ft-main">
                <div class="ilm-ft-identity">
                    <a href="<?= htmlspecialchars($baseUrlFooter ?: '/') ?>" class="ilm-ft-emblem" title="Beranda <?= htmlspecialchars(defined('APP_NAME') ? APP_NAME : 'Ilmuna Learn') ?>">
                        <img src="<?= htmlspecialchars($_ftLogoUrl) ?>" alt="Ilmuna Learn" class="ilm-ft-emblem-img" loading="lazy">
                    </a>
                    <div class="ilm-ft-identity-text">
                        <div class="ilm-ft-school-row">
                            <span class="ilm-ft-school-name"><?= htmlspecialchars($_footerSchool['nama_sekolah']) ?></span>
                            <?php if ($_footerSchool['akreditasi'] !== ''): ?>
                                <span class="ilm-ft-chip ilm-ft-chip--gold">
                                    <iconify-icon icon="solar:medal-ribbons-star-bold" width="12"></iconify-icon>
                                    Akreditasi <?= htmlspecialchars($_footerSchool['akreditasi']) ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($_footerSchool['tahun_ajaran'] !== ''): ?>
                                <span class="ilm-ft-chip ilm-ft-chip--glass">
                                    <iconify-icon icon="solar:calendar-mark-bold" width="12"></iconify-icon>
                                    TA <?= htmlspecialchars($_footerSchool['tahun_ajaran']) ?><?= $_footerSchool['semester'] !== '' ? ' · ' . htmlspecialchars($_footerSchool['semester']) : '' ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <p class="ilm-ft-tagline">
                            <span><?= htmlspecialchars($_footerSchool['motto']) ?></span>
                            <?php if ($_footerSchool['kota'] !== ''): ?>
                                <span class="ilm-ft-sep">•</span>
                                <span><?= htmlspecialchars($_footerSchool['kota']) ?></span>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div class="ilm-ft-controls">
                    <nav class="ilm-ft-nav-dock" id="ilmunaFtLinks" aria-label="Navigasi Informasi Portal">
                        <span class="ilm-ft-nav-spot" id="ilmunaFtLinkSpot" aria-hidden="true"></span>
                        <a href="<?= htmlspecialchars($baseUrlFooter) ?>/about" class="ilm-ft-nav-link">
                            <iconify-icon icon="solar:compass-big-bold-duotone" width="15"></iconify-icon>
                            <span>Tentang</span>
                        </a>
                        <a href="<?= htmlspecialchars($baseUrlFooter) ?>/download-exam" class="ilm-ft-nav-link">
                            <iconify-icon icon="solar:smartphone-2-bold-duotone" width="15"></iconify-icon>
                            <span>Exam APK</span>
                        </a>
                        <a href="<?= htmlspecialchars($baseUrlFooter) ?>/privacy" class="ilm-ft-nav-link">
                            <iconify-icon icon="solar:shield-check-bold-duotone" width="15"></iconify-icon>
                            <span>Privasi</span>
                        </a>
                        <a href="<?= htmlspecialchars($baseUrlFooter) ?>/terms" class="ilm-ft-nav-link">
                            <iconify-icon icon="solar:document-text-bold-duotone" width="15"></iconify-icon>
                            <span>Ketentuan</span>
                        </a>
                    </nav>

                    <button type="button" class="ilm-ft-orb-top" id="ilmunaScrollTopBtn" onclick="ilmunaScrollToTop()" title="Kembali ke Atas Halaman" aria-label="Kembali ke Atas Halaman">
                        <svg class="ilm-ft-orb-ring" viewBox="0 0 40 40" aria-hidden="true">
                            <circle class="ilm-ft-orb-track" cx="20" cy="20" r="17.5"></circle>
                            <circle class="ilm-ft-orb-prog" id="ilmunaScrollRingCircle" cx="20" cy="20" r="17.5"></circle>
                        </svg>
                        <iconify-icon icon="solar:alt-arrow-up-bold" width="17" class="ilm-ft-orb-arrow"></iconify-icon>
                    </button>
                </div>
            </div>

            <!-- Ornamen Pembatas Ketupat Emas Nusantara -->
            <div class="ilm-ft-ketupat-rule" aria-hidden="true">
                <span class="ilm-ft-ketupat-line"></span>
                <span class="ilm-ft-ketupat-dot"></span>
                <span class="ilm-ft-ketupat-gem"></span>
                <span class="ilm-ft-ketupat-dot"></span>
                <span class="ilm-ft-ketupat-line"></span>
            </div>

            <!-- Baris Bawah: Hak Cipta & Telemetri Live -->
            <div class="ilm-ft-meta-bar">
                <div class="ilm-ft-copyright">
                    <span>&copy; <?= date('Y') ?> <strong><?= htmlspecialchars(defined('APP_NAME') ? APP_NAME : 'Ilmuna Learn') ?></strong></span>
                    <span class="ilm-ft-sep">•</span>
                    <span><?= htmlspecialchars($_footerSchool['kurikulum_utama']) ?> &amp; Evaluasi CBT Terpadu</span>
                </div>

                <div class="ilm-ft-telemetry" aria-label="Telemetri Sistem">
                    <span class="ilm-ft-tele-item ilm-ft-tele-item--live" title="Koneksi Portal &amp; Basis Data Aktif">
                        <span class="ilm-ft-live-beacon" aria-hidden="true"></span>
                        <span>Online</span>
                    </span>
                    <span class="ilm-ft-tele-item">
                        <iconify-icon icon="<?= htmlspecialchars($_roleBadge['icon']) ?>" width="13"></iconify-icon>
                        <span><?= htmlspecialchars($_roleBadge['label']) ?></span>
                    </span>
                    <span class="ilm-ft-tele-item ilm-ft-tele-item--clock" title="Waktu Indonesia Barat">
                        <iconify-icon icon="solar:clock-circle-bold-duotone" width="13"></iconify-icon>
                        <span id="ilmunaFooterClock"><?= date('H:i:s') ?> WIB</span>
                    </span>
                    <span class="ilm-ft-tele-item ilm-ft-tele-item--shield" title="Dilindungi Sistem Pertahanan Siber Guardian Dome">
                        <iconify-icon icon="solar:shield-keyhole-bold-duotone" width="13"></iconify-icon>
                        <span>Guardian Dome</span>
                    </span>
                </div>
            </div>
        </div>
    </footer>

    <!-- ======================================================================
     * STYLES: ROYAL PORTAL FOOTER, SPRING MOBILE DOCK & NUSANTARA SHEET
     * ====================================================================== -->
    <style id="ilmuna-footer-react-styles">
    /* Pastikan area konten utama mendorong footer ke dasar layar secara mulus */
    html body .ilmuna-mhs > .ilmuna-content-area {
        min-height: auto !important;
        flex: 1 0 auto !important;
    }

    /* ---------- 1. ROYAL ARCHITECTURAL PORTAL FOOTER ---------- */
    .ilmuna-portal-footer {
        margin-left: 265px;
        padding: 6px 30px 28px;
        flex-shrink: 0;
        position: relative;
        z-index: 10;
        transition: margin-left 0.3s ease;
    }

    .ilm-ft-royal {
        position: relative;
        overflow: hidden;
        border-radius: 24px;
        background-color: #0E223B;
        background-image:
            url("<?= $_ftKawungGoldSvg ?>"),
            linear-gradient(135deg, #0B1B30 0%, #143252 46%, #0B5C67 100%);
        background-size: 42px 42px, 100% 100%;
        background-repeat: repeat, no-repeat;
        border: 1px solid rgba(255, 255, 255, 0.12);
        box-shadow:
            0 22px 48px -14px rgba(11, 27, 48, 0.42),
            0 4px 16px rgba(13, 122, 135, 0.16),
            inset 0 1px 0 rgba(255, 255, 255, 0.16);
        padding: 22px 28px 17px;
        color: #F8FAFC;
        transition: transform 0.4s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.4s ease, border-color 0.4s ease;
    }

    .ilm-ft-royal:hover {
        border-color: rgba(245, 158, 11, 0.28);
        box-shadow:
            0 26px 56px -14px rgba(11, 27, 48, 0.5),
            0 8px 24px rgba(13, 122, 135, 0.22),
            inset 0 1px 0 rgba(255, 255, 255, 0.22);
    }

    /* Garis Mahkota Cahaya Emas & Cyan Mengalir Halus */
    .ilm-ft-crest {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: linear-gradient(90deg, rgba(82, 178, 220, 0.2) 0%, #52B2DC 22%, #FDE68A 48%, #F59E0B 60%, #14B8A6 82%, rgba(82, 178, 220, 0.2) 100%);
        background-size: 240% 100%;
        animation: ilmRoyalCrestGlide 8s ease-in-out infinite;
        z-index: 3;
    }

    @keyframes ilmRoyalCrestGlide {
        0%, 100% { background-position: 0% 50%; }
        50%      { background-position: 100% 50%; }
    }

    /* Pendaran Cahaya Aurora Bernapas Halus */
    .ilm-ft-aurora {
        position: absolute;
        border-radius: 50%;
        filter: blur(48px);
        pointer-events: none;
        z-index: 0;
        will-change: transform, opacity;
    }

    .ilm-ft-aurora--gold {
        width: 240px;
        height: 150px;
        top: -55px;
        left: -40px;
        background: radial-gradient(circle, rgba(245, 158, 11, 0.22) 0%, rgba(245, 158, 11, 0) 72%);
        animation: ilmAuroraBreathe 9s ease-in-out infinite;
    }

    .ilm-ft-aurora--cyan {
        width: 280px;
        height: 180px;
        bottom: -70px;
        right: 8%;
        background: radial-gradient(circle, rgba(82, 178, 220, 0.22) 0%, rgba(20, 184, 166, 0) 72%);
        animation: ilmAuroraBreathe 11s ease-in-out infinite reverse;
    }

    @keyframes ilmAuroraBreathe {
        0%, 100% { transform: translate3d(0, 0, 0) scale(1); opacity: 0.78; }
        50%      { transform: translate3d(14px, 6px, 0) scale(1.12); opacity: 1; }
    }

    .ilm-ft-ornament-tl {
        position: absolute;
        top: 3px;
        left: 0;
        width: 145px;
        height: 145px;
        background-image: url("<?= $_ftCornerGoldSvg ?>");
        background-size: contain;
        background-repeat: no-repeat;
        pointer-events: none;
        z-index: 0;
    }

    .ilm-ft-gunungan {
        position: absolute;
        right: -10px;
        bottom: -16px;
        width: 165px;
        height: 200px;
        background-image: url("<?= htmlspecialchars($_ftGununganUrl) ?>");
        background-size: contain;
        background-position: right bottom;
        background-repeat: no-repeat;
        opacity: 0.14;
        filter: brightness(1.85) contrast(0.95);
        pointer-events: none;
        z-index: 0;
        transition: transform 0.65s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.45s ease;
    }

    .ilm-ft-royal:hover .ilm-ft-gunungan {
        transform: translate3d(-5px, -5px, 0) scale(1.04);
        opacity: 0.22;
    }

    .ilm-ft-main {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 22px;
        flex-wrap: wrap;
    }

    .ilm-ft-identity {
        display: flex;
        align-items: center;
        gap: 16px;
        min-width: 0;
        flex: 1 1 320px;
    }

    .ilm-ft-emblem {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 8px 14px;
        border-radius: 15px;
        background: linear-gradient(145deg, #FFFFFF 0%, #F1F5F9 100%);
        border: 1px solid rgba(255, 255, 255, 0.85);
        box-shadow:
            0 8px 20px -4px rgba(5, 14, 28, 0.42),
            0 0 0 3px rgba(255, 255, 255, 0.08);
        text-decoration: none;
        flex-shrink: 0;
        transition: transform 0.32s cubic-bezier(0.34, 1.56, 0.64, 1), box-shadow 0.3s ease;
    }

    .ilm-ft-emblem:hover {
        transform: translateY(-2px) scale(1.03);
        box-shadow:
            0 12px 26px -4px rgba(5, 14, 28, 0.52),
            0 0 0 3px rgba(245, 158, 11, 0.38);
    }

    .ilm-ft-emblem-img {
        height: 32px;
        width: auto;
        max-width: 136px;
        object-fit: contain;
        display: block;
    }

    .ilm-ft-identity-text {
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 5px;
    }

    .ilm-ft-school-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .ilm-ft-school-name {
        font-family: 'Outfit', sans-serif;
        font-size: 16px;
        font-weight: 800;
        color: #FFFFFF;
        letter-spacing: -0.01em;
        line-height: 1.25;
        text-shadow: 0 1px 2px rgba(0, 0, 0, 0.22);
    }

    .ilm-ft-chip {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 2.5px 9.5px;
        border-radius: 999px;
        font-size: 10.5px;
        font-weight: 800;
        letter-spacing: 0.02em;
        white-space: nowrap;
    }

    .ilm-ft-chip--gold {
        background: linear-gradient(135deg, rgba(245, 158, 11, 0.24), rgba(217, 119, 6, 0.34));
        color: #FDE68A;
        border: 1px solid rgba(251, 191, 36, 0.42);
    }

    .ilm-ft-chip--glass {
        background: rgba(255, 255, 255, 0.1);
        color: #E0F2FE;
        border: 1px solid rgba(125, 211, 252, 0.28);
        backdrop-filter: blur(6px);
        -webkit-backdrop-filter: blur(6px);
    }

    .ilm-ft-tagline {
        margin: 0;
        font-size: 12px;
        font-weight: 500;
        color: rgba(226, 232, 240, 0.78);
        line-height: 1.45;
    }

    .ilm-ft-sep {
        color: rgba(251, 191, 36, 0.65);
        margin: 0 6px;
        font-weight: 800;
    }

    /* Kapsul Navigasi Cepat dengan Magnetic Hover Spotlight */
    .ilm-ft-controls {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }

    .ilm-ft-nav-dock {
        position: relative;
        display: inline-flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 2px;
        padding: 4px;
        border-radius: 15px;
        background: rgba(8, 20, 38, 0.42);
        border: 1px solid rgba(255, 255, 255, 0.13);
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
    }

    .ilm-ft-nav-spot {
        position: absolute;
        top: 4px;
        bottom: 4px;
        left: 0;
        width: 0;
        opacity: 0;
        border-radius: 11px;
        background: linear-gradient(135deg, rgba(255, 255, 255, 0.16) 0%, rgba(245, 158, 11, 0.2) 100%);
        border: 1px solid rgba(253, 230, 138, 0.34);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        pointer-events: none;
        transition:
            transform 0.28s cubic-bezier(0.22, 1, 0.36, 1),
            width 0.28s cubic-bezier(0.22, 1, 0.36, 1),
            opacity 0.2s ease;
        z-index: 0;
    }

    .ilm-ft-nav-link {
        position: relative;
        z-index: 1;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        border-radius: 11px;
        font-size: 12px;
        font-weight: 700;
        color: rgba(241, 245, 249, 0.84);
        text-decoration: none !important;
        transition: color 0.22s ease, transform 0.22s cubic-bezier(0.34, 1.56, 0.64, 1);
    }

    .ilm-ft-nav-link iconify-icon {
        color: #7DD3FC;
        transition: transform 0.26s cubic-bezier(0.34, 1.56, 0.64, 1), color 0.22s ease;
    }

    .ilm-ft-nav-link:hover {
        color: #FFFFFF;
    }

    .ilm-ft-nav-link:hover iconify-icon {
        color: #FDE68A;
        transform: translateY(-1px) scale(1.14);
    }

    /* Tombol Scroll-to-Top Orb dengan Cincin Progres Scroll SVG Emas */
    .ilm-ft-orb-top {
        position: relative;
        width: 40px;
        height: 40px;
        padding: 0;
        border-radius: 50%;
        border: none;
        background: rgba(255, 255, 255, 0.1);
        color: #FFFFFF;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        box-shadow: 0 6px 16px rgba(5, 15, 30, 0.3);
        transition: transform 0.32s cubic-bezier(0.34, 1.56, 0.64, 1), background 0.25s ease, box-shadow 0.25s ease;
    }

    .ilm-ft-orb-ring {
        position: absolute;
        inset: 0;
        width: 40px;
        height: 40px;
        transform: rotate(-90deg);
        pointer-events: none;
    }

    .ilm-ft-orb-track {
        fill: none;
        stroke: rgba(255, 255, 255, 0.16);
        stroke-width: 2;
    }

    .ilm-ft-orb-prog {
        fill: none;
        stroke: #F59E0B;
        stroke-width: 2.2;
        stroke-linecap: round;
        stroke-dasharray: 110;
        stroke-dashoffset: 110;
        transition: stroke-dashoffset 0.15s linear;
    }

    .ilm-ft-orb-arrow {
        transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1), color 0.25s ease;
    }

    .ilm-ft-orb-top:hover {
        transform: translateY(-3px) scale(1.06);
        background: rgba(245, 158, 11, 0.22);
        box-shadow: 0 10px 22px rgba(245, 158, 11, 0.28);
    }

    .ilm-ft-orb-top:hover .ilm-ft-orb-arrow {
        color: #FDE68A;
        transform: translateY(-2px);
    }

    .ilm-ft-orb-top:active {
        transform: scale(0.93);
    }

    /* Garis Pemisah Ketupat Emas Nusantara */
    .ilm-ft-ketupat-rule {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 16px 0 13px;
    }

    .ilm-ft-ketupat-line {
        flex: 1;
        height: 1px;
        background: linear-gradient(90deg, rgba(255, 255, 255, 0.03), rgba(255, 255, 255, 0.18), rgba(253, 230, 138, 0.35), rgba(255, 255, 255, 0.18), rgba(255, 255, 255, 0.03));
    }

    .ilm-ft-ketupat-dot {
        width: 3.5px;
        height: 3.5px;
        border-radius: 50%;
        background: rgba(253, 230, 138, 0.65);
        flex-shrink: 0;
    }

    .ilm-ft-ketupat-gem {
        width: 8px;
        height: 8px;
        transform: rotate(45deg);
        border: 1.5px solid #F59E0B;
        background: rgba(245, 158, 11, 0.28);
        border-radius: 2px;
        box-shadow: 0 0 10px rgba(245, 158, 11, 0.55);
        flex-shrink: 0;
    }

    /* Baris Bawah: Hak Cipta & Telemetri */
    .ilm-ft-meta-bar {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        font-size: 11.5px;
        color: rgba(226, 232, 240, 0.75);
    }

    .ilm-ft-copyright strong {
        color: #FFFFFF;
        font-weight: 800;
    }

    .ilm-ft-telemetry {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
    }

    .ilm-ft-tele-item {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3.5px 10px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.075);
        border: 1px solid rgba(255, 255, 255, 0.12);
        color: rgba(241, 245, 249, 0.9);
        font-size: 10.8px;
        font-weight: 700;
        white-space: nowrap;
    }

    .ilm-ft-tele-item iconify-icon {
        color: #7DD3FC;
    }

    .ilm-ft-tele-item--live {
        background: rgba(16, 185, 129, 0.14);
        border-color: rgba(52, 211, 153, 0.34);
        color: #A7F3D0;
    }

    .ilm-ft-live-beacon {
        position: relative;
        width: 6.5px;
        height: 6.5px;
        border-radius: 50%;
        background: #34D399;
        flex-shrink: 0;
    }

    .ilm-ft-live-beacon::after {
        content: "";
        position: absolute;
        inset: -3px;
        border-radius: 50%;
        border: 1.5px solid #34D399;
        animation: ilmBeaconPulse 2.1s cubic-bezier(0.22, 1, 0.36, 1) infinite;
    }

    @keyframes ilmBeaconPulse {
        0%   { transform: scale(0.65); opacity: 0.95; }
        80%  { transform: scale(1.85); opacity: 0; }
        100% { transform: scale(1.85); opacity: 0; }
    }

    .ilm-ft-tele-item--clock {
        font-variant-numeric: tabular-nums;
    }

    .ilm-ft-tele-item--clock iconify-icon {
        color: #FDE68A;
    }

    .ilm-ft-tele-item--shield {
        background: rgba(245, 158, 11, 0.14);
        border-color: rgba(251, 191, 36, 0.32);
        color: #FDE68A;
    }

    .ilm-ft-tele-item--shield iconify-icon {
        color: #FBBF24;
    }

    /* ---------- 2. FLUID SPRING MOBILE FLOATING DOCK (#ilmunaBottomNav) ---------- */
    html body .ilmuna-mhs .ilmuna-bottomnav,
    html body .ilmuna-bottomnav {
        --pill-x: 10px;
        --pill-w: 64px;
        --pill-sx: 1;
        position: fixed !important;
        left: 12px !important;
        right: 12px !important;
        bottom: calc(10px + env(safe-area-inset-bottom, 0px)) !important;
        max-width: 500px !important;
        margin: 0 auto !important;
        height: 70px !important;
        padding: 6px 8px !important;
        background-color: rgba(12, 29, 51, 0.95) !important;
        background-image:
            url("<?= $_ftKawungGoldSvg ?>"),
            linear-gradient(135deg, rgba(12, 29, 51, 0.96) 0%, rgba(18, 56, 84, 0.95) 52%, rgba(11, 108, 120, 0.95) 100%) !important;
        background-size: 38px 38px, 100% 100% !important;
        backdrop-filter: blur(26px) saturate(190%) !important;
        -webkit-backdrop-filter: blur(26px) saturate(190%) !important;
        border: 1px solid rgba(255, 255, 255, 0.18) !important;
        border-radius: 26px !important;
        box-shadow:
            0 20px 44px -8px rgba(8, 20, 38, 0.55),
            0 4px 16px rgba(13, 122, 135, 0.28),
            inset 0 1px 0 rgba(255, 255, 255, 0.24) !important;
        overflow: hidden !important;
        filter: none !important;
        z-index: 1200 !important;
        box-sizing: border-box !important;
    }

    html body .ilmuna-mhs .ilmuna-bottomnav::before,
    html body .ilmuna-bottomnav::before {
        content: "" !important;
        position: absolute !important;
        top: 0 !important;
        left: 14% !important;
        right: 14% !important;
        height: 2px !important;
        background: linear-gradient(90deg, transparent, rgba(82, 178, 220, 0.6), rgba(251, 191, 36, 0.85), rgba(82, 178, 220, 0.6), transparent) !important;
        -webkit-mask-image: none !important;
        mask-image: none !important;
        border-radius: 999px !important;
        pointer-events: none !important;
        z-index: 2 !important;
    }

    /* Kapsul Aktif Berfisika Pegas Nyata */
    .ilmuna-bnb-pill {
        position: absolute !important;
        top: 6px !important;
        bottom: 6px !important;
        left: 0 !important;
        width: var(--pill-w, 64px) !important;
        transform: translate3d(var(--pill-x, 8px), 0, 0) scaleX(var(--pill-sx, 1)) !important;
        transform-origin: center center !important;
        border-radius: 20px !important;
        background:
            radial-gradient(circle at 50% 0%, rgba(251, 191, 36, 0.22) 0%, rgba(251, 191, 36, 0) 68%),
            linear-gradient(180deg, rgba(255, 255, 255, 0.2) 0%, rgba(82, 178, 220, 0.1) 100%) !important;
        border: 1px solid rgba(255, 255, 255, 0.24) !important;
        box-shadow:
            0 8px 20px rgba(5, 14, 28, 0.32),
            inset 0 1px 0 rgba(255, 255, 255, 0.28) !important;
        pointer-events: none !important;
        z-index: 1 !important;
        will-change: transform, width !important;
    }

    .ilmuna-bnb-pill::after {
        content: "" !important;
        position: absolute !important;
        top: -1px !important;
        left: 50% !important;
        transform: translateX(-50%) !important;
        width: 26px !important;
        height: 3px !important;
        border-radius: 0 0 6px 6px !important;
        background: linear-gradient(90deg, #FDE68A 0%, #F59E0B 50%, #FDE68A 100%) !important;
        box-shadow: 0 2px 12px rgba(245, 158, 11, 0.95) !important;
    }

    html body .ilmuna-mhs .ilmuna-dock,
    html body .ilmuna-dock {
        position: relative !important;
        z-index: 2 !important;
        display: flex !important;
        flex-direction: row !important;
        justify-content: space-between !important;
        align-items: stretch !important;
        width: 100% !important;
        max-width: 100% !important;
        height: 100% !important;
        padding: 0 !important;
        gap: 4px !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-item,
    html body .ilmuna-nav-item {
        flex: 1 1 0% !important;
        position: relative !important;
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        justify-content: center !important;
        height: 100% !important;
        padding: 4px 4px !important;
        gap: 3px !important;
        margin: 0 !important;
        color: rgba(226, 232, 240, 0.68) !important;
        background: transparent !important;
        box-shadow: none !important;
        border: none !important;
        border-radius: 20px !important;
        cursor: pointer !important;
        text-decoration: none !important;
        font-family: inherit !important;
        -webkit-tap-highlight-color: transparent !important;
        transition: color 0.25s ease, transform 0.2s cubic-bezier(0.34, 1.56, 0.64, 1) !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-item:hover,
    html body .ilmuna-nav-item:hover {
        color: rgba(255, 255, 255, 0.96) !important;
        background: transparent !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-item:active,
    html body .ilmuna-nav-item:active {
        transform: scale(0.91) !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-item.active,
    html body .ilmuna-nav-item.active {
        color: #FFFFFF !important;
        background: transparent !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-icon-wrap,
    html body .ilmuna-nav-icon-wrap {
        width: 24px !important;
        height: 24px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        background: transparent !important;
        box-shadow: none !important;
        border: none !important;
        border-radius: 0 !important;
        transition: transform 0.34s cubic-bezier(0.34, 1.56, 0.64, 1), filter 0.28s ease !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-item.active .ilmuna-nav-icon-wrap,
    html body .ilmuna-nav-item.active .ilmuna-nav-icon-wrap {
        transform: translateY(-2px) scale(1.12) !important;
        filter: drop-shadow(0 3px 9px rgba(251, 191, 36, 0.45)) !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-item.is-popping .ilmuna-nav-icon-wrap,
    html body .ilmuna-nav-item.is-popping .ilmuna-nav-icon-wrap {
        animation: ilmDockIconPop 0.42s cubic-bezier(0.34, 1.56, 0.64, 1);
    }

    @keyframes ilmDockIconPop {
        0%   { transform: translateY(0) scale(0.86); }
        55%  { transform: translateY(-4px) scale(1.2); }
        100% { transform: translateY(-2px) scale(1.12); }
    }

    html body .ilmuna-mhs .ilmuna-nav-item > span,
    html body .ilmuna-nav-item > span {
        font-size: 10.8px !important;
        line-height: 13px !important;
        font-weight: 600 !important;
        letter-spacing: 0.01em !important;
        text-align: center !important;
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        max-width: 100% !important;
        color: inherit !important;
        transition: font-weight 0.2s ease, color 0.2s ease !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-item.active > span,
    html body .ilmuna-nav-item.active > span {
        font-weight: 800 !important;
        color: #FFFFFF !important;
    }

    /* Ikon Bento Menu 2x2 Morphing */
    .ilmuna-bento-grid {
        display: grid !important;
        grid-template-columns: repeat(2, 7.5px) !important;
        grid-template-rows: repeat(2, 7.5px) !important;
        gap: 3px !important;
        transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1) !important;
    }

    .ilmuna-bento-grid > span {
        width: 7.5px !important;
        height: 7.5px !important;
        border-radius: 2.5px !important;
        border: 1.6px solid currentColor !important;
        background: transparent !important;
        box-sizing: border-box !important;
        transition: all 0.28s cubic-bezier(0.34, 1.56, 0.64, 1) !important;
    }

    .ilmuna-bento-grid > span:nth-child(2) {
        border-radius: 50% !important;
        background: #F59E0B !important;
        border-color: #F59E0B !important;
    }

    .ilmuna-bento-grid.active {
        transform: rotate(45deg) scale(1.08) !important;
    }

    .ilmuna-bento-grid.active > span {
        background: #FFFFFF !important;
        border-color: #FFFFFF !important;
    }

    .ilmuna-bento-grid.active > span:nth-child(2) {
        background: #F59E0B !important;
        border-color: #FDE68A !important;
    }

    .ilmuna-menu-active-dot {
        position: absolute;
        top: 6px;
        right: calc(50% - 16px);
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #F59E0B;
        box-shadow: 0 0 0 2px rgba(12, 29, 51, 0.96);
    }

    /* ---------- 3. NUSANTARA CRYSTAL BOTTOM SHEET (#ilmunaSheet) ---------- */
    html body .ilmuna-mhs .ilmuna-sheet,
    html body .ilmuna-sheet {
        position: fixed !important;
        bottom: calc(90px + env(safe-area-inset-bottom, 0px)) !important;
        left: 12px !important;
        right: 12px !important;
        max-width: 500px !important;
        margin: 0 auto !important;
        background-color: rgba(255, 255, 255, 0.97) !important;
        background-image: url("<?= $_ftKawungLightSvg ?>") !important;
        background-size: 36px 36px !important;
        backdrop-filter: blur(28px) saturate(185%) !important;
        -webkit-backdrop-filter: blur(28px) saturate(185%) !important;
        border: 1px solid rgba(226, 232, 240, 0.92) !important;
        border-radius: 30px !important;
        padding: 12px 16px 18px !important;
        max-height: 74vh !important;
        overflow-x: hidden !important;
        overflow-y: auto !important;
        box-shadow:
            0 30px 64px -12px rgba(11, 27, 48, 0.38),
            0 0 0 1px rgba(255, 255, 255, 0.75) inset !important;
        opacity: 0 !important;
        pointer-events: none !important;
        transform: translateY(calc(100% + 110px)) scale(0.95) !important;
        transition:
            transform 0.4s cubic-bezier(0.22, 1, 0.36, 1),
            opacity 0.25s ease !important;
        z-index: 1250 !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet.active,
    html body .ilmuna-sheet.active {
        opacity: 1 !important;
        pointer-events: auto !important;
        transform: translateY(0) scale(1) !important;
    }

    .ilmuna-sheet::before {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: linear-gradient(90deg, #1D3B5E, #0D7A87, #F59E0B, #0D7A87, #1D3B5E);
        opacity: 0.92;
    }

    .ilmuna-sheet-gunungan {
        position: absolute;
        right: -14px;
        bottom: -14px;
        width: 155px;
        height: 190px;
        background-image: url("<?= htmlspecialchars($_ftGununganUrl) ?>");
        background-size: contain;
        background-position: right bottom;
        background-repeat: no-repeat;
        opacity: 0.085;
        pointer-events: none;
        z-index: 0;
    }

    .ilmuna-sheet-handle-zone {
        padding: 4px 0 10px;
        cursor: grab;
        touch-action: none;
    }

    .ilmuna-sheet-handle {
        width: 46px;
        height: 5px;
        background: #CBD5E1;
        border-radius: 999px;
        margin: 0 auto;
        transition: background 0.2s ease, width 0.2s ease;
    }

    .ilmuna-sheet-handle-zone:hover .ilmuna-sheet-handle {
        background: #94A3B8;
        width: 56px;
    }

    .ilmuna-sheet-header {
        position: relative;
        z-index: 1;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 0 2px 12px;
        margin-bottom: 12px;
        border-bottom: 1px solid rgba(226, 232, 240, 0.85);
    }

    .ilmuna-sheet-title-wrap {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .ilmuna-sheet-badge-icon {
        width: 36px;
        height: 36px;
        border-radius: 12px;
        background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 100%);
        color: #FFFFFF;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 10px rgba(13, 122, 135, 0.24);
        flex-shrink: 0;
    }

    .ilmuna-sheet-heading {
        font-family: 'Outfit', sans-serif;
        font-size: 14.5px;
        font-weight: 800;
        color: #1D3B5E;
        line-height: 1.2;
        margin: 0;
    }

    .ilmuna-sheet-subheading {
        font-size: 11px;
        font-weight: 600;
        color: #64748B;
        margin: 1px 0 0;
    }

    .ilmuna-sheet-close-btn {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        border: 1px solid #E2E8F0;
        background: #F8FAFC;
        color: #64748B;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: all 0.22s ease;
    }

    .ilmuna-sheet-close-btn:hover {
        background: #FEE2E2;
        border-color: #FCA5A5;
        color: #DC2626;
        transform: rotate(90deg);
    }

    .ilmuna-sheet-search-wrap {
        position: relative;
        z-index: 1;
        margin-bottom: 14px;
    }

    .ilmuna-sheet-search-icon {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #94A3B8;
        pointer-events: none;
        display: flex;
    }

    .ilmuna-sheet-search-input {
        width: 100%;
        box-sizing: border-box;
        height: 38px;
        padding: 0 12px 0 36px;
        border-radius: 12px;
        border: 1.5px solid #E2E8F0;
        background: rgba(248, 250, 252, 0.92);
        font-family: inherit;
        font-size: 12.5px;
        font-weight: 600;
        color: #1E293B;
        outline: none;
        transition: all 0.2s ease;
    }

    .ilmuna-sheet-search-input:focus {
        background: #FFFFFF;
        border-color: #0D7A87;
        box-shadow: 0 0 0 3px rgba(13, 122, 135, 0.14);
    }

    .ilmuna-sheet-grid-wrap {
        position: relative;
        z-index: 1;
        display: flex;
        gap: 14px;
        overflow-x: auto;
        overflow-y: hidden;
        scroll-snap-type: x mandatory;
        scrollbar-width: none;
        padding-bottom: 4px;
    }
    .ilmuna-sheet-grid-wrap::-webkit-scrollbar { display: none; }

    .ilmuna-sheet-page {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        grid-auto-rows: auto;
        gap: 12px 6px;
        min-width: 100%;
        scroll-snap-align: center;
    }

    .ilmuna-sheet-search-results {
        position: relative;
        z-index: 1;
        display: none;
        grid-template-columns: repeat(4, 1fr);
        gap: 12px 6px;
    }

    .ilmuna-sheet-empty {
        grid-column: 1 / -1;
        text-align: center;
        padding: 18px 10px;
        font-size: 12px;
        font-weight: 600;
        color: #94A3B8;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item,
    html body .ilmuna-sheet-item {
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        gap: 6px !important;
        background: transparent !important;
        box-shadow: none !important;
        border: none !important;
        text-decoration: none !important;
        font-size: 10.5px !important;
        font-weight: 700 !important;
        color: #334155 !important;
        text-align: center !important;
        padding: 4px 2px !important;
        cursor: pointer !important;
        font-family: inherit !important;
        transition: transform 0.22s cubic-bezier(0.34, 1.56, 0.64, 1), color 0.2s ease !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet.active .ilmuna-sheet-item,
    html body .ilmuna-sheet.active .ilmuna-sheet-item {
        animation: ilmSheetTileIn 0.36s cubic-bezier(0.22, 1, 0.36, 1) both;
    }

    @keyframes ilmSheetTileIn {
        from { opacity: 0; transform: translateY(12px) scale(0.92); }
        to   { opacity: 1; transform: translateY(0) scale(1); }
    }

    html body .ilmuna-mhs .ilmuna-sheet-icon,
    html body .ilmuna-sheet-icon {
        position: relative !important;
        width: 48px !important;
        height: 48px !important;
        border-radius: 16px !important;
        background: linear-gradient(145deg, #FFFFFF 0%, #F1F5F9 100%) !important;
        border: 1px solid #E2E8F0 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        color: #1D3B5E !important;
        box-shadow: 0 3px 8px rgba(29, 59, 94, 0.06) !important;
        transition: all 0.24s cubic-bezier(0.34, 1.56, 0.64, 1) !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item:hover,
    html body .ilmuna-sheet-item:hover {
        color: #0D7A87 !important;
        transform: translateY(-3px) !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item:hover .ilmuna-sheet-icon,
    html body .ilmuna-sheet-item:hover .ilmuna-sheet-icon {
        background: linear-gradient(145deg, #F0FDFA 0%, #CCFBF1 100%) !important;
        color: #0D7A87 !important;
        border-color: rgba(13, 122, 135, 0.32) !important;
        box-shadow: 0 8px 18px -4px rgba(13, 122, 135, 0.22) !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item.is-current,
    html body .ilmuna-sheet-item.is-current {
        color: #0D7A87 !important;
        font-weight: 800 !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item.is-current .ilmuna-sheet-icon,
    html body .ilmuna-sheet-item.is-current .ilmuna-sheet-icon {
        background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 100%) !important;
        color: #FFFFFF !important;
        border-color: rgba(82, 178, 220, 0.45) !important;
        box-shadow: 0 8px 18px -4px rgba(13, 122, 135, 0.4) !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item.is-current .ilmuna-sheet-icon::after,
    html body .ilmuna-sheet-item.is-current .ilmuna-sheet-icon::after {
        content: "";
        position: absolute;
        top: -2px;
        right: -2px;
        width: 9px;
        height: 9px;
        border-radius: 50%;
        background: #F59E0B;
        border: 2px solid #FFFFFF;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item.is-current .ilmuna-sheet-icon iconify-icon,
    html body .ilmuna-sheet-item.is-current .ilmuna-sheet-icon iconify-icon {
        color: #FFFFFF !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item:active,
    html body .ilmuna-sheet-item:active {
        transform: scale(0.92) !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item.danger,
    html body .ilmuna-sheet-item.danger {
        color: #DC2626 !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item.danger .ilmuna-sheet-icon,
    html body .ilmuna-sheet-item.danger .ilmuna-sheet-icon {
        background: linear-gradient(145deg, #FEF2F2 0%, #FEE2E2 100%) !important;
        color: #DC2626 !important;
        border-color: #FECACA !important;
    }

    html body .ilmuna-mhs .ilmuna-sheet-item.danger:hover .ilmuna-sheet-icon,
    html body .ilmuna-sheet-item.danger:hover .ilmuna-sheet-icon {
        background: #FEE2E2 !important;
        border-color: #FCA5A5 !important;
        box-shadow: 0 8px 16px -4px rgba(220, 38, 38, 0.22) !important;
    }

    .ilmuna-sheet-item > span {
        line-height: 1.25;
        padding: 0 2px;
        color: inherit;
        white-space: normal !important;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        word-break: break-word;
        max-width: 100%;
    }

    .ilmuna-sheet-dots {
        position: relative;
        z-index: 1;
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 6px;
        margin-top: 14px;
    }

    .ilmuna-sheet-dot {
        width: 7px;
        height: 7px;
        border-radius: 999px;
        background: #CBD5E1;
        border: none;
        padding: 0;
        cursor: pointer;
        transition: all 0.28s cubic-bezier(0.34, 1.56, 0.64, 1);
    }

    .ilmuna-sheet-dot.active {
        width: 24px;
        background: linear-gradient(90deg, #1D3B5E, #0D7A87);
    }

    /* ---------- 4. NUSANTARA UPGRADED LOGOUT & CONFIRM POPUPS ---------- */
    .ilmuna-overlay {
        z-index: 1240 !important;
    }
    .ilmuna-modal {
        z-index: 13000 !important;
    }
    .ilmuna-modal .ilmuna-popup {
        position: relative;
        overflow: hidden;
        border-radius: 28px !important;
        background-color: #FFFFFF !important;
        background-image: url("<?= $_ftKawungLightSvg ?>") !important;
        background-size: 36px 36px !important;
        border: 1px solid rgba(226, 232, 240, 0.95) !important;
        box-shadow: 0 25px 65px -12px rgba(29, 59, 94, 0.3) !important;
    }
    .ilmuna-modal .ilmuna-popup::before {
        content: "";
        position: absolute;
        right: -18px;
        bottom: -14px;
        width: 165px;
        height: 205px;
        background-image: url("<?= htmlspecialchars($_ftGununganUrl) ?>");
        background-size: contain;
        background-position: right bottom;
        background-repeat: no-repeat;
        opacity: 0.11;
        pointer-events: none;
    }

    /* ---------- RESPONSIVE & PRINT ---------- */
    @media (max-width: 1024px) {
        .ilmuna-portal-footer {
            padding: 6px 20px 24px;
        }
        .ilm-ft-main {
            flex-direction: column;
            align-items: flex-start;
        }
        .ilm-ft-controls {
            width: 100%;
            justify-content: space-between;
        }
    }

    @media (max-width: 768px) {
        .ilmuna-portal-footer {
            margin-left: 0 !important;
            padding: 4px 12px calc(96px + env(safe-area-inset-bottom, 0px)) !important;
        }
        html body .ilmuna-mhs > .ilmuna-content-area {
            padding-bottom: 16px !important;
        }
        .ilm-ft-royal {
            padding: 18px 16px 15px;
            border-radius: 20px;
        }
        .ilm-ft-identity {
            align-items: flex-start;
            flex: 1 1 100%;
        }
        .ilm-ft-emblem {
            padding: 6px 11px;
            border-radius: 12px;
        }
        .ilm-ft-emblem-img {
            height: 26px;
            max-width: 112px;
        }
        .ilm-ft-school-name {
            font-size: 14.5px;
        }
        .ilm-ft-nav-dock {
            flex: 1 1 auto;
            justify-content: space-between;
        }
        .ilm-ft-nav-link {
            padding: 6px 8px;
            font-size: 11px;
            gap: 4px;
        }
        .ilm-ft-meta-bar {
            flex-direction: column;
            align-items: flex-start;
            gap: 9px;
        }
    }

    @media (max-width: 390px) {
        .ilm-ft-nav-link iconify-icon {
            display: none;
        }
        html body .ilmuna-mhs .ilmuna-bottomnav,
        html body .ilmuna-bottomnav {
            left: 8px !important;
            right: 8px !important;
            padding: 6px 6px !important;
        }
        html body .ilmuna-mhs .ilmuna-nav-item > span,
        html body .ilmuna-nav-item > span {
            font-size: 10px !important;
        }
    }

    @media (min-width: 769px) {
        html body .ilmuna-mhs .ilmuna-bottomnav,
        html body .ilmuna-bottomnav,
        html body .ilmuna-mhs .ilmuna-sheet,
        html body .ilmuna-sheet {
            display: none !important;
        }
    }

    @media print {
        .ilmuna-portal-footer,
        .ilmuna-bottomnav,
        .ilmuna-sheet,
        .ilmuna-overlay {
            display: none !important;
        }
    }
    </style>

    <!-- ======================================================================
     * MOBILE FLOATING GLASS DOCK
     * ====================================================================== -->
    <div class="ilmuna-bottomnav" id="ilmunaBottomNav">
        <div class="ilmuna-bnb-pill" id="ilmunaBnbPill" aria-hidden="true"></div>

        <nav class="ilmuna-dock" id="ilmunaDock" aria-label="Navigasi Utama Mobile">
            <?php foreach ($roleNavPrimary as $idx => $item):
                $isActive = (!$_hasActiveInSheet && $idx === $activeNavIndex);
            ?>
                <a class="ilmuna-nav-item <?= $isActive ? 'active' : '' ?>" href="<?= htmlspecialchars($item['href']) ?>">
                    <div class="ilmuna-nav-icon-wrap">
                        <iconify-icon icon="<?= htmlspecialchars($item['icon']) ?>" width="22"></iconify-icon>
                    </div>
                    <span><?= htmlspecialchars($item['label']) ?></span>
                </a>
            <?php endforeach; ?>

            <button class="ilmuna-nav-item <?= $_hasActiveInSheet ? 'active' : '' ?>" id="ilmunaMenuBtn" onclick="ilmunaToggleSheet()" type="button" aria-expanded="false" aria-controls="ilmunaSheet">
                <?php if ($_hasActiveInSheet): ?>
                    <span class="ilmuna-menu-active-dot" aria-hidden="true"></span>
                <?php endif; ?>
                <div class="ilmuna-nav-icon-wrap">
                    <div class="ilmuna-bento-grid" id="ilmunaMenuDots" aria-hidden="true">
                        <span></span>
                        <span></span>
                        <span></span>
                        <span></span>
                    </div>
                </div>
                <span>Menu</span>
            </button>
        </nav>
    </div>

    <!-- ======================================================================
     * MOBILE NUSANTARA CRYSTAL BOTTOM SHEET & OVERLAY
     * ====================================================================== -->
    <div class="ilmuna-overlay" id="ilmunaOverlay" onclick="ilmunaCloseSheet()"></div>

    <div class="ilmuna-sheet" id="ilmunaSheet" role="dialog" aria-modal="true" aria-label="Menu Navigasi Lengkap">
        <div class="ilmuna-sheet-gunungan" aria-hidden="true"></div>

        <div class="ilmuna-sheet-handle-zone" id="ilmunaSheetHandleZone">
            <div class="ilmuna-sheet-handle"></div>
        </div>

        <div class="ilmuna-sheet-header">
            <div class="ilmuna-sheet-title-wrap">
                <div class="ilmuna-sheet-badge-icon">
                    <iconify-icon icon="<?= htmlspecialchars($_roleBadge['icon']) ?>" width="18"></iconify-icon>
                </div>
                <div>
                    <h4 class="ilmuna-sheet-heading">Menu Navigasi Portal</h4>
                    <p class="ilmuna-sheet-subheading"><?= htmlspecialchars($_roleBadge['label']) ?> · <?= count($roleNavSheet) ?> Pintasan</p>
                </div>
            </div>
            <button type="button" class="ilmuna-sheet-close-btn" onclick="ilmunaCloseSheet()" aria-label="Tutup Menu">
                <iconify-icon icon="solar:close-circle-bold" width="18"></iconify-icon>
            </button>
        </div>

        <?php if (count($roleNavSheet) > 6): ?>
            <div class="ilmuna-sheet-search-wrap">
                <span class="ilmuna-sheet-search-icon">
                    <iconify-icon icon="solar:magnifer-linear" width="16"></iconify-icon>
                </span>
                <input type="search" id="ilmunaSheetSearch" class="ilmuna-sheet-search-input" placeholder="Cari menu cepat..." autocomplete="off">
            </div>
        <?php endif; ?>

        <div class="ilmuna-sheet-grid-wrap" id="ilmunaSheetScroller">
            <?php foreach ($sheetPages as $pIdx => $pageItems): ?>
                <div class="ilmuna-sheet-page" data-sheet-page="<?= (int)$pIdx ?>">
                    <?php foreach ($pageItems as $tIdx => $sItem):
                        $isDanger  = !empty($sItem['danger']);
                        $isCurrent = !empty($sItem['active']);
                        $class     = 'ilmuna-sheet-item' . ($isDanger ? ' danger' : '') . ($isCurrent ? ' is-current' : '');
                        $delayMs   = min(260, $tIdx * 22);
                        $iconHtml  = '<div class="ilmuna-sheet-icon"><iconify-icon icon="' . htmlspecialchars($sItem['icon']) . '" width="21"></iconify-icon></div>';
                        $labelHtml = '<span>' . htmlspecialchars($sItem['label']) . '</span>';
                    ?>
                        <?php if (!empty($sItem['onclick'])): ?>
                            <button type="button" class="<?= $class ?>" style="animation-delay: <?= $delayMs ?>ms;" data-sheet-label="<?= htmlspecialchars(mb_strtolower($sItem['label'])) ?>" onclick="<?= htmlspecialchars($sItem['onclick']) ?>">
                                <?= $iconHtml ?><?= $labelHtml ?>
                            </button>
                        <?php else: ?>
                            <a class="<?= $class ?>" style="animation-delay: <?= $delayMs ?>ms;" data-sheet-label="<?= htmlspecialchars(mb_strtolower($sItem['label'])) ?>" href="<?= htmlspecialchars($sItem['href']) ?>">
                                <?= $iconHtml ?><?= $labelHtml ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="ilmuna-sheet-search-results" id="ilmunaSheetSearchResults"></div>

        <?php if (count($sheetPages) > 1): ?>
            <div class="ilmuna-sheet-dots" id="ilmunaSheetDots">
                <?php for ($i = 0; $i < count($sheetPages); $i++): ?>
                    <button type="button" class="ilmuna-sheet-dot <?= $i === 0 ? 'active' : '' ?>" data-dot-idx="<?= $i ?>" aria-label="Halaman Menu <?= $i + 1 ?>"></button>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ======================================================================
     * LOGOUT CONFIRMATION POPUP MODAL
     * ====================================================================== -->
    <div class="ilmuna-modal" id="ilmunaModalLogout">
        <div class="ilmuna-popup">
            <div class="ilmuna-popup-icon">
                <iconify-icon icon="solar:logout-2-bold" width="28"></iconify-icon>
            </div>
            <h3>Konfirmasi Logout</h3>
            <p>Apakah Anda yakin ingin keluar dari sesi akun Ilmuna Learn ini?</p>
            <div class="ilmuna-popup-btns">
                <button type="button" class="ilmuna-btn-cancel" onclick="ilmunaCloseLogout()">Batal</button>
                <a href="<?= BASE_URL ?>/logout.php" class="ilmuna-btn-confirm">Keluar (Logout)</a>
            </div>
        </div>
    </div>

    <!-- ======================================================================
     * UNIVERSAL ACTION CONFIRMATION MODAL
     * ====================================================================== -->
    <div class="ilmuna-modal" id="ilmunaModalConfirm">
        <div class="ilmuna-popup">
            <div class="ilmuna-popup-icon" id="ilmunaConfirmIcon">
                <iconify-icon icon="solar:trash-bin-trash-bold" width="28"></iconify-icon>
            </div>
            <h3 id="ilmunaConfirmTitle">Konfirmasi Tindakan</h3>
            <p id="ilmunaConfirmMessage">Apakah Anda yakin ingin melanjutkan tindakan ini?</p>
            <div class="ilmuna-popup-btns">
                <button type="button" class="ilmuna-btn-cancel" id="ilmunaConfirmCancelBtn" onclick="ilmunaCloseConfirm()">Batal</button>
                <button type="button" class="ilmuna-btn-confirm" id="ilmunaConfirmOkBtn">Ya, Lanjutkan</button>
            </div>
        </div>
    </div>

</div><!-- Close .ilmuna-mhs -->

<script src="<?= BASE_URL ?>/assets/js/lumina-lms.js"></script>
<script src="<?= BASE_URL ?>/assets/js/alert.js"></script>
<?php require_once BASE_PATH . '/includes/alert.php'; ilmuna_render_alerts(); ?>

<!-- Core Interactive Client Script (Underdamped Spring Dock + Magnetic Spotlight + Scroll Ring + Swipe Sheet) -->
<script>
// Top Loader Bar Simulation
(function() {
    var bar = document.getElementById('ilmunaLoaderBar');
    if (!bar) return;
    bar.style.width = '30%';
    setTimeout(function() { bar.style.width = '70%'; }, 150);
    window.addEventListener('load', function() {
        bar.style.width = '100%';
        setTimeout(function() {
            bar.style.opacity = '0';
            setTimeout(function() { bar.style.width = '0%'; }, 300);
        }, 200);
    });
})();

// Luxury Loader Dismiss
window.addEventListener('load', function() {
    var overlay = document.getElementById('ilmunaLoaderOverlay');
    if (overlay) overlay.classList.remove('active');
});

// Smooth Scroll to Top + Live Gold SVG Scroll-Progress Ring
function ilmunaScrollToTop() {
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

(function() {
    var ring = document.getElementById('ilmunaScrollRingCircle');
    if (!ring) return;
    var circumference = 110;
    var ticking = false;

    function updateRing() {
        ticking = false;
        var docEl = document.documentElement;
        var maxScroll = Math.max(1, (docEl.scrollHeight || document.body.scrollHeight) - window.innerHeight);
        var ratio = Math.min(1, Math.max(0, window.scrollY / maxScroll));
        ring.style.strokeDashoffset = (circumference * (1 - ratio)).toFixed(2);
    }

    window.addEventListener('scroll', function() {
        if (!ticking) {
            ticking = true;
            requestAnimationFrame(updateRing);
        }
    }, { passive: true });
    window.addEventListener('resize', updateRing, { passive: true });
    updateRing();
})();

// Magnetic Sliding Hover Spotlight on Footer Navigation Dock
(function() {
    var dock = document.getElementById('ilmunaFtLinks');
    var spot = document.getElementById('ilmunaFtLinkSpot');
    if (!dock || !spot) return;

    var links = dock.querySelectorAll('.ilm-ft-nav-link');
    links.forEach(function(link) {
        link.addEventListener('mouseenter', function() {
            var dRect = dock.getBoundingClientRect();
            var lRect = link.getBoundingClientRect();
            var x = lRect.left - dRect.left;
            spot.style.width = lRect.width.toFixed(1) + 'px';
            spot.style.transform = 'translate3d(' + x.toFixed(1) + 'px, 0, 0)';
            spot.style.opacity = '1';
        });
    });

    dock.addEventListener('mouseleave', function() {
        spot.style.opacity = '0';
    });
})();

// Live WIB Digital Clock in Portal Footer
(function() {
    var clockEl = document.getElementById('ilmunaFooterClock');
    if (!clockEl) return;
    function tickWib() {
        try {
            var fmt = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false
            }).format(new Date()).replace(/\./g, ':');
            clockEl.textContent = fmt + ' WIB';
        } catch (e) {
            var d = new Date();
            var hh = String(d.getHours()).padStart(2, '0');
            var mm = String(d.getMinutes()).padStart(2, '0');
            var ss = String(d.getSeconds()).padStart(2, '0');
            clockEl.textContent = hh + ':' + mm + ':' + ss + ' WIB';
        }
    }
    tickWib();
    setInterval(tickWib, 1000);
})();

// ---- Real Underdamped Spring-Physics Capsule Animator for Mobile Floating Dock ----
var _ilmSpring = {
    x: null,
    w: null,
    vx: 0,
    vw: 0,
    tx: 8,
    tw: 64,
    lastTs: 0,
    raf: null
};

function ilmunaMeasureDockItem(itemEl) {
    var nav = document.getElementById('ilmunaBottomNav');
    if (!nav || !itemEl) return { x: 8, w: 64 };
    var navRect  = nav.getBoundingClientRect();
    var itemRect = itemEl.getBoundingClientRect();
    var padInset = 2;
    return {
        x: Math.max(6, (itemRect.left - navRect.left) + padInset),
        w: Math.max(44, itemRect.width - (padInset * 2))
    };
}

function ilmunaMoveNotchToItem(itemEl, animate) {
    var nav = document.getElementById('ilmunaBottomNav');
    if (!nav || !itemEl) return;

    var m = ilmunaMeasureDockItem(itemEl);
    if (m.w <= 0 || nav.offsetParent === null) return;

    if (!animate || _ilmSpring.x === null) {
        if (_ilmSpring.raf) {
            cancelAnimationFrame(_ilmSpring.raf);
            _ilmSpring.raf = null;
        }
        _ilmSpring.x  = m.x;
        _ilmSpring.w  = m.w;
        _ilmSpring.tx = m.x;
        _ilmSpring.tw = m.w;
        _ilmSpring.vx = 0;
        _ilmSpring.vw = 0;
        nav.style.setProperty('--pill-x', m.x.toFixed(2) + 'px');
        nav.style.setProperty('--pill-w', m.w.toFixed(2) + 'px');
        nav.style.setProperty('--pill-sx', '1');
        return;
    }

    itemEl.classList.remove('is-popping');
    void itemEl.offsetWidth;
    itemEl.classList.add('is-popping');

    _ilmSpring.tx = m.x;
    _ilmSpring.tw = m.w;

    if (_ilmSpring.raf) return;
    _ilmSpring.lastTs = performance.now();

    function springStep(now) {
        var dt = Math.min(0.032, Math.max(0.001, (now - _ilmSpring.lastTs) / 1000));
        _ilmSpring.lastTs = now;

        var stiffness = 310;
        var damping   = 25;

        var ax = (stiffness * (_ilmSpring.tx - _ilmSpring.x)) - (damping * _ilmSpring.vx);
        var aw = (stiffness * (_ilmSpring.tw - _ilmSpring.w)) - (damping * _ilmSpring.vw);

        _ilmSpring.vx += ax * dt;
        _ilmSpring.vw += aw * dt;
        _ilmSpring.x  += _ilmSpring.vx * dt;
        _ilmSpring.w  += _ilmSpring.vw * dt;

        var speedStretch = 1 + Math.min(0.12, Math.abs(_ilmSpring.vx) / 2200);

        nav.style.setProperty('--pill-x', _ilmSpring.x.toFixed(2) + 'px');
        nav.style.setProperty('--pill-w', _ilmSpring.w.toFixed(2) + 'px');
        nav.style.setProperty('--pill-sx', speedStretch.toFixed(3));

        var doneX = Math.abs(_ilmSpring.tx - _ilmSpring.x) < 0.35 && Math.abs(_ilmSpring.vx) < 3;
        var doneW = Math.abs(_ilmSpring.tw - _ilmSpring.w) < 0.35 && Math.abs(_ilmSpring.vw) < 3;

        if (!doneX || !doneW) {
            _ilmSpring.raf = requestAnimationFrame(springStep);
        } else {
            _ilmSpring.x   = _ilmSpring.tx;
            _ilmSpring.w   = _ilmSpring.tw;
            _ilmSpring.vx  = 0;
            _ilmSpring.vw  = 0;
            _ilmSpring.raf = null;
            nav.style.setProperty('--pill-x', _ilmSpring.tx.toFixed(2) + 'px');
            nav.style.setProperty('--pill-w', _ilmSpring.tw.toFixed(2) + 'px');
            nav.style.setProperty('--pill-sx', '1');
        }
    }

    _ilmSpring.raf = requestAnimationFrame(springStep);
}

function ilmunaInitBnb25Nav() {
    var nav = document.getElementById('ilmunaBottomNav');
    if (!nav) return;

    var allItems    = nav.querySelectorAll('.ilmuna-nav-item');
    var links       = nav.querySelectorAll('a.ilmuna-nav-item');
    var activeItem  = nav.querySelector('.ilmuna-nav-item.active');
    var currentPath = window.location.pathname.toLowerCase();

    if (!activeItem && links.length) {
        links.forEach(function(link) {
            try {
                var linkPath = new URL(link.href, window.location.origin).pathname.toLowerCase();
                if (linkPath === currentPath || (currentPath.endsWith('/') && linkPath.endsWith('index.php'))) {
                    activeItem = link;
                }
            } catch (e) {}
        });
        if (!activeItem) activeItem = links[0];
        activeItem.classList.add('active');
    }

    if (activeItem) {
        ilmunaMoveNotchToItem(activeItem, false);
    }

    links.forEach(function(link) {
        if (link.hasAttribute('data-bnb-bound')) return;
        link.setAttribute('data-bnb-bound', '1');
        link.addEventListener('click', function() {
            allItems.forEach(function(el) { el.classList.remove('active'); });
            link.classList.add('active');
            ilmunaMoveNotchToItem(link, true);
        });
    });
}

// ---- Posisikan Kontainer Utama Badge Guardian di Atas Bottom Nav ----
function ilmunaPositionGuardianBadge() {
    var isMobile = window.innerWidth <= 768;
    var sheet    = document.getElementById('ilmunaSheet');
    var modal1   = document.getElementById('ilmunaModalLogout');
    var modal2   = document.getElementById('ilmunaModalConfirm');
    var uiOpen   = (sheet && sheet.classList.contains('active')) ||
                   (modal1 && modal1.classList.contains('active')) ||
                   (modal2 && modal2.classList.contains('active'));

    var excludedIds = {
        ilmunaBottomNav: true,
        ilmunaPortalFooter: true,
        ilmunaSheet: true,
        ilmunaOverlay: true,
        ilmunaModalLogout: true,
        ilmunaModalConfirm: true,
        ilmunaLoaderOverlay: true,
        ilmunaLoaderBar: true,
        ilmunaCalendarBackdrop: true,
        ilmunaCalendarPicker: true
    };

    var candidates = document.body.children;
    for (var i = 0; i < candidates.length; i++) {
        var el = candidates[i];
        if (!el || excludedIds[el.id] || el.tagName === 'SCRIPT' || el.tagName === 'STYLE') continue;

        var style = window.getComputedStyle(el);
        if (style.position === 'fixed') {
            var rect = el.getBoundingClientRect();
            var isBottomRightBadge = (window.innerHeight - rect.bottom <= 95) &&
                                     (window.innerWidth - rect.right <= 95) &&
                                     rect.width > 16 && rect.width < 260 &&
                                     rect.height > 16 && rect.height < 120;

            if (isBottomRightBadge || el.hasAttribute('data-ilmuna-badge')) {
                el.setAttribute('data-ilmuna-badge', '1');
                if (isMobile) {
                    el.style.setProperty('bottom', 'calc(92px + env(safe-area-inset-bottom, 0px))', 'important');
                    el.style.setProperty('right', '14px', 'important');
                    el.style.setProperty('z-index', '1190', 'important');
                    el.style.setProperty('transition', 'bottom 0.25s ease, opacity 0.2s ease', 'important');
                    if (uiOpen) {
                        el.style.setProperty('opacity', '0', 'important');
                        el.style.setProperty('pointer-events', 'none', 'important');
                    } else {
                        el.style.setProperty('opacity', '1', 'important');
                        el.style.setProperty('pointer-events', 'auto', 'important');
                    }
                } else {
                    el.style.removeProperty('bottom');
                    el.style.removeProperty('right');
                    el.style.setProperty('opacity', '1', 'important');
                    el.style.setProperty('pointer-events', 'auto', 'important');
                }
            }
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    ilmunaInitBnb25Nav();
    ilmunaPositionGuardianBadge();
});

window.addEventListener('load', function() {
    ilmunaInitBnb25Nav();
    ilmunaPositionGuardianBadge();
    setTimeout(function() {
        ilmunaInitBnb25Nav();
        ilmunaPositionGuardianBadge();
    }, 250);
});

window.addEventListener('resize', function() {
    var activeItem = document.querySelector('#ilmunaBottomNav .ilmuna-nav-item.active');
    if (activeItem) ilmunaMoveNotchToItem(activeItem, false);
    ilmunaPositionGuardianBadge();
});

if (window.MutationObserver) {
    var _badgeObs = new MutationObserver(function() {
        ilmunaPositionGuardianBadge();
    });
    _badgeObs.observe(document.body, { childList: true, subtree: false });
}

// ---- Bottom Sheet Handlers ----
var _ilmunaPrevDockActive = null;

function ilmunaToggleSheet() {
    var sheet = document.getElementById('ilmunaSheet');
    if (!sheet) return;
    if (sheet.classList.contains('active')) {
        ilmunaCloseSheet();
    } else {
        ilmunaOpenSheet();
    }
}

function ilmunaOpenSheet() {
    var sheet   = document.getElementById('ilmunaSheet');
    var overlay = document.getElementById('ilmunaOverlay');
    var dots    = document.getElementById('ilmunaMenuDots');
    var btn     = document.getElementById('ilmunaMenuBtn');
    var nav     = document.getElementById('ilmunaBottomNav');
    if (!sheet || !overlay) return;

    if (nav) {
        var cur = nav.querySelector('.ilmuna-nav-item.active');
        if (cur && cur !== btn) _ilmunaPrevDockActive = cur;
        nav.querySelectorAll('.ilmuna-nav-item').forEach(function(el) { el.classList.remove('active'); });
    }

    sheet.style.transform = '';
    sheet.classList.add('active');
    overlay.classList.add('active');
    if (dots) dots.classList.add('active');
    if (btn) {
        btn.classList.add('active');
        btn.setAttribute('aria-expanded', 'true');
        ilmunaMoveNotchToItem(btn, true);
    }
    ilmunaPositionGuardianBadge();
}

function ilmunaCloseSheet() {
    var sheet   = document.getElementById('ilmunaSheet');
    var overlay = document.getElementById('ilmunaOverlay');
    var dots    = document.getElementById('ilmunaMenuDots');
    var btn     = document.getElementById('ilmunaMenuBtn');
    if (sheet) {
        sheet.style.transform = '';
        sheet.classList.remove('active');
    }
    if (overlay) overlay.classList.remove('active');
    if (dots) dots.classList.remove('active');
    if (btn) {
        btn.setAttribute('aria-expanded', 'false');
        if (_ilmunaPrevDockActive) {
            btn.classList.remove('active');
            _ilmunaPrevDockActive.classList.add('active');
            ilmunaMoveNotchToItem(_ilmunaPrevDockActive, true);
            _ilmunaPrevDockActive = null;
        }
    }
    var searchInp = document.getElementById('ilmunaSheetSearch');
    if (searchInp && searchInp.value !== '') {
        searchInp.value = '';
        searchInp.dispatchEvent(new Event('input'));
    }
    ilmunaPositionGuardianBadge();
}

// ---- Sheet Pagination Dots & Click-to-Scroll ----
(function() {
    var scroller = document.getElementById('ilmunaSheetScroller');
    var dotsWrap = document.getElementById('ilmunaSheetDots');
    if (!scroller || !dotsWrap) return;
    var dots = dotsWrap.querySelectorAll('.ilmuna-sheet-dot');
    if (!dots.length) return;

    scroller.addEventListener('scroll', function() {
        if (!scroller.clientWidth) return;
        var idx = Math.round(scroller.scrollLeft / scroller.clientWidth);
        dots.forEach(function(d, i) {
            d.classList.toggle('active', i === idx);
        });
    });

    dots.forEach(function(dot) {
        dot.addEventListener('click', function() {
            var idx = parseInt(dot.getAttribute('data-dot-idx') || '0', 10);
            scroller.scrollTo({ left: idx * scroller.clientWidth, behavior: 'smooth' });
        });
    });
})();

// ---- Instant Menu Search Inside Bottom Sheet ----
(function() {
    var inp      = document.getElementById('ilmunaSheetSearch');
    var scroller = document.getElementById('ilmunaSheetScroller');
    var results  = document.getElementById('ilmunaSheetSearchResults');
    var dotsWrap = document.getElementById('ilmunaSheetDots');
    if (!inp || !scroller || !results) return;

    var allTiles = Array.prototype.slice.call(scroller.querySelectorAll('.ilmuna-sheet-item'));

    inp.addEventListener('input', function() {
        var q = inp.value.trim().toLowerCase();
        if (q === '') {
            results.style.display = 'none';
            results.innerHTML = '';
            scroller.style.display = 'flex';
            if (dotsWrap) dotsWrap.style.display = 'flex';
            return;
        }

        scroller.style.display = 'none';
        if (dotsWrap) dotsWrap.style.display = 'none';
        results.style.display = 'grid';
        results.innerHTML = '';

        var matches = allTiles.filter(function(tile) {
            var lbl = (tile.getAttribute('data-sheet-label') || tile.textContent || '').toLowerCase();
            return lbl.indexOf(q) !== -1;
        });

        if (!matches.length) {
            results.innerHTML = '<div class="ilmuna-sheet-empty">Menu "' + q.replace(/[<>&"]/g, '') + '" tidak ditemukan.</div>';
            return;
        }

        matches.forEach(function(tile) {
            var clone = tile.cloneNode(true);
            clone.style.animationDelay = '0ms';
            results.appendChild(clone);
        });
    });
})();

// ---- Elastic Rubber-Band & Velocity Swipe-Down Gesture on Sheet Handle ----
(function() {
    var zone  = document.getElementById('ilmunaSheetHandleZone');
    var sheet = document.getElementById('ilmunaSheet');
    if (!zone || !sheet) return;

    var startY  = null;
    var startTs = 0;
    var deltaY  = 0;

    zone.addEventListener('touchstart', function(e) {
        if (!sheet.classList.contains('active') || !e.touches.length) return;
        startY  = e.touches[0].clientY;
        startTs = performance.now();
        deltaY  = 0;
        sheet.style.transition = 'none';
    }, { passive: true });

    zone.addEventListener('touchmove', function(e) {
        if (startY === null || !e.touches.length) return;
        var raw = e.touches[0].clientY - startY;
        // Rubber-band resistance saat ditarik ke atas, gerakan mulus saat ditarik ke bawah
        deltaY = raw < 0 ? (raw * 0.18) : raw;
        sheet.style.transform = 'translateY(' + deltaY.toFixed(1) + 'px)';
    }, { passive: true });

    zone.addEventListener('touchend', function() {
        if (startY === null) return;
        var elapsed  = Math.max(16, performance.now() - startTs);
        var velocity = deltaY / elapsed; // px/ms
        sheet.style.transition = '';
        if (deltaY > 75 || (deltaY > 28 && velocity > 0.55)) {
            ilmunaCloseSheet();
        } else {
            sheet.style.transform = '';
        }
        startY = null;
        deltaY = 0;
    });
})();

// ---- Logout Modal Handlers ----
function ilmunaShowLogout() {
    var modal = document.getElementById('ilmunaModalLogout');
    if (modal) {
        ilmunaCloseSheet();
        modal.classList.add('active');
        ilmunaPositionGuardianBadge();
    }
}

function ilmunaCloseLogout() {
    var modal = document.getElementById('ilmunaModalLogout');
    if (modal) modal.classList.remove('active');
    ilmunaPositionGuardianBadge();
}

// ---- Universal Confirmation Modal Close ----
function ilmunaCloseConfirm() {
    var modal = document.getElementById('ilmunaModalConfirm');
    if (modal) modal.classList.remove('active');
    ilmunaPositionGuardianBadge();
    if (window._currentConfirmResolver) {
        window._currentConfirmResolver(false);
        window._currentConfirmResolver = null;
    }
}

// Close modal / sheet on Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        ilmunaCloseLogout();
        ilmunaCloseSheet();
        ilmunaCloseConfirm();
    }
});

// Backdrop click closes modals
document.addEventListener('click', function(e) {
    if (e.target && e.target.classList && e.target.classList.contains('ilmuna-modal')) {
        e.target.classList.remove('active');
        ilmunaPositionGuardianBadge();
        if (e.target.id === 'ilmunaModalConfirm' && window._currentConfirmResolver) {
            window._currentConfirmResolver(false);
            window._currentConfirmResolver = null;
        }
    }
});
</script>
</body>
</html>
