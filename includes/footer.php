<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — BASE TEMPLATE FOOTER (FULL-WIDTH SPRING DOCK & NUSANTARA SHEET)
 * ==============================================================================
 * Palet Warna Resmi:
 *   - Biru Tua (Navy)       : #1D3B5E  rgb(29, 59, 94)
 *   - Teal / Hijau Toska    : #0D7A87  rgb(13, 122, 135)
 *   - Biru Muda (Sky Blue)  : #52B2DC  rgb(82, 178, 220)
 *
 * Fitur UI/UX & Animasi:
 *   - Full-Width Mobile Bottom Navigation Dock (#ilmunaBottomNav) menempel penuh
 *     di dasar layar (left: 0; right: 0; bottom: 0; width: 100%)
 *   - Kapsul aktif berfisika pegas nyata (Underdamped Spring Solver) dengan
 *     pendaran cahaya Sky Blue (#52B2DC) & pantulan ikon halus
 *   - Tombol Menu Bento 2x2 morphing yang membuka Nusantara Crystal Sheet
 *   - Pencarian menu instan, swipe-down elastis, highlight rute aktif otomatis,
 *     animasi masuk bertingkat & reposisi otomatis badge Guardian
 * ==============================================================================
 */

if (!defined('BASE_PATH')) {
    exit;
}

$activeRole    = $GLOBALS['activeRole'] ?? $activeRole ?? getActiveRole();
$currentScript = basename($_SERVER['PHP_SELF']);
$requestUri    = $_SERVER['REQUEST_URI'] ?? '';
$baseUrlFooter = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';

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

// Ornamen Nusantara SVG murni palet Navy (#1D3B5E) & Sky Blue (#52B2DC)
$_ftKawungLightSvg = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'%3E%3Cg fill='none' stroke='%231D3B5E' stroke-width='0.6' opacity='0.045'%3E%3Cellipse cx='10' cy='10' rx='6' ry='6'/%3E%3Cellipse cx='30' cy='10' rx='6' ry='6'/%3E%3Cellipse cx='10' cy='30' rx='6' ry='6'/%3E%3Cellipse cx='30' cy='30' rx='6' ry='6'/%3E%3C/g%3E%3C/svg%3E";
$_ftKawungSkySvg   = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 44 44'%3E%3Cg fill='none' stroke='%2352B2DC' stroke-width='0.65' opacity='0.075'%3E%3Cellipse cx='11' cy='11' rx='6.5' ry='6.5'/%3E%3Cellipse cx='33' cy='11' rx='6.5' ry='6.5'/%3E%3Cellipse cx='11' cy='33' rx='6.5' ry='6.5'/%3E%3Cellipse cx='33' cy='33' rx='6.5' ry='6.5'/%3E%3Ccircle cx='22' cy='22' r='1.2' fill='%2352B2DC' stroke='none'/%3E%3C/g%3E%3C/svg%3E";
$_ftGununganUrl    = $baseUrlFooter . '/assets/img/gunungan.png';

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

// Primary tabs (maks 4 di bottom bar): gunakan primary dari menu.php, fallback 4 item pertama dari $sidebarMenus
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

// Sheet menu: ambil SEMUA item secara otomatis dari $sidebarMenus[$activeRole]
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

/**
 * Deteksi index menu utama yang sedang aktif
 */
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
     * STYLES: FULL-WIDTH MOBILE DOCK & NUSANTARA CRYSTAL SHEET
     * Palet: Navy #1D3B5E (29,59,94) | Teal #0D7A87 (13,122,135) | Sky #52B2DC (82,178,220)
     * ====================================================================== -->
    <style id="ilmuna-footer-react-styles">
    /* ---------- 1. FULL-WIDTH FLUSH BOTTOM MOBILE DOCK (#ilmunaBottomNav) ---------- */
    html body .ilmuna-mhs .ilmuna-bottomnav,
    html body .ilmuna-bottomnav {
        --pill-x: 10px;
        --pill-w: 64px;
        --pill-sx: 1;
        position: fixed !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        height: calc(66px + env(safe-area-inset-bottom, 0px)) !important;
        padding: 6px 10px calc(4px + env(safe-area-inset-bottom, 0px)) 10px !important;
        background-color: #1D3B5E !important;
        background-image:
            url("<?= $_ftKawungSkySvg ?>"),
            linear-gradient(135deg, #1D3B5E 0%, #145773 52%, #0D7A87 100%) !important;
        background-size: 38px 38px, 100% 100% !important;
        backdrop-filter: blur(24px) saturate(180%) !important;
        -webkit-backdrop-filter: blur(24px) saturate(180%) !important;
        border: none !important;
        border-top: 1px solid rgba(82, 178, 220, 0.36) !important;
        border-radius: 18px 18px 0 0 !important;
        box-shadow:
            0 -10px 30px rgba(29, 59, 94, 0.32),
            inset 0 1px 0 rgba(255, 255, 255, 0.18) !important;
        overflow: hidden !important;
        filter: none !important;
        z-index: 1200 !important;
        box-sizing: border-box !important;
    }

    /* Garis Cahaya Horizon Sky Blue Mengalir Halus di Tepi Atas Bar */
    html body .ilmuna-mhs .ilmuna-bottomnav::before,
    html body .ilmuna-bottomnav::before {
        content: "" !important;
        position: absolute !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        height: 2px !important;
        background: linear-gradient(90deg, rgba(29, 59, 94, 0.3) 0%, #0D7A87 24%, #52B2DC 50%, #0D7A87 76%, rgba(29, 59, 94, 0.3) 100%) !important;
        background-size: 220% 100% !important;
        animation: ilmDockHorizonGlide 7s ease-in-out infinite !important;
        -webkit-mask-image: none !important;
        mask-image: none !important;
        border-radius: 0 !important;
        pointer-events: none !important;
        z-index: 2 !important;
    }

    @keyframes ilmDockHorizonGlide {
        0%, 100% { background-position: 0% 50%; }
        50%      { background-position: 100% 50%; }
    }

    /* Kapsul Aktif Berfisika Pegas (Sky Blue #52B2DC Luminous Capsule) */
    .ilmuna-bnb-pill {
        position: absolute !important;
        top: 6px !important;
        height: 54px !important;
        left: 0 !important;
        width: var(--pill-w, 64px) !important;
        transform: translate3d(var(--pill-x, 8px), 0, 0) scaleX(var(--pill-sx, 1)) !important;
        transform-origin: center center !important;
        border-radius: 15px !important;
        background:
            radial-gradient(circle at 50% 0%, rgba(82, 178, 220, 0.38) 0%, rgba(82, 178, 220, 0) 72%),
            linear-gradient(180deg, rgba(255, 255, 255, 0.18) 0%, rgba(82, 178, 220, 0.1) 100%) !important;
        border: 1px solid rgba(82, 178, 220, 0.46) !important;
        box-shadow:
            0 6px 18px rgba(13, 28, 48, 0.28),
            inset 0 1px 0 rgba(255, 255, 255, 0.26) !important;
        pointer-events: none !important;
        z-index: 1 !important;
        will-change: transform, width !important;
    }

    /* Mahkota Cahaya Sky Blue di Bibir Atas Tab Aktif */
    .ilmuna-bnb-pill::after {
        content: "" !important;
        position: absolute !important;
        top: -1px !important;
        left: 50% !important;
        transform: translateX(-50%) !important;
        width: 26px !important;
        height: 3px !important;
        border-radius: 0 0 6px 6px !important;
        background: linear-gradient(90deg, rgba(255, 255, 255, 0.75) 0%, #52B2DC 50%, rgba(255, 255, 255, 0.75) 100%) !important;
        box-shadow: 0 2px 12px rgba(82, 178, 220, 0.95) !important;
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
        height: 54px !important;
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
        height: 54px !important;
        padding: 4px 4px !important;
        gap: 3px !important;
        margin: 0 !important;
        color: rgba(226, 232, 240, 0.72) !important;
        background: transparent !important;
        box-shadow: none !important;
        border: none !important;
        border-radius: 15px !important;
        cursor: pointer !important;
        text-decoration: none !important;
        font-family: inherit !important;
        -webkit-tap-highlight-color: transparent !important;
        transition: color 0.25s ease, transform 0.2s cubic-bezier(0.34, 1.56, 0.64, 1) !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-item:hover,
    html body .ilmuna-nav-item:hover {
        color: #FFFFFF !important;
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
        transform: translateY(-1.5px) scale(1.11) !important;
        filter: drop-shadow(0 3px 9px rgba(82, 178, 220, 0.65)) !important;
    }

    html body .ilmuna-mhs .ilmuna-nav-item.is-popping .ilmuna-nav-icon-wrap,
    html body .ilmuna-nav-item.is-popping .ilmuna-nav-icon-wrap {
        animation: ilmDockIconPop 0.42s cubic-bezier(0.34, 1.56, 0.64, 1);
    }

    @keyframes ilmDockIconPop {
        0%   { transform: translateY(0) scale(0.86); }
        55%  { transform: translateY(-4px) scale(1.2); }
        100% { transform: translateY(-1.5px) scale(1.11); }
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

    /* Ikon Bento Menu 2x2 Morphing (Sky Blue #52B2DC Accent) */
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
        background: #52B2DC !important;
        border-color: #52B2DC !important;
    }

    .ilmuna-bento-grid.active {
        transform: rotate(45deg) scale(1.08) !important;
    }

    .ilmuna-bento-grid.active > span {
        background: #FFFFFF !important;
        border-color: #FFFFFF !important;
    }

    .ilmuna-bento-grid.active > span:nth-child(2) {
        background: #52B2DC !important;
        border-color: #FFFFFF !important;
    }

    .ilmuna-menu-active-dot {
        position: absolute;
        top: 6px;
        right: calc(50% - 16px);
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #52B2DC;
        box-shadow: 0 0 0 2px #1D3B5E;
    }

    /* ---------- 2. NUSANTARA CRYSTAL BOTTOM SHEET (#ilmunaSheet) ---------- */
    html body .ilmuna-mhs .ilmuna-sheet,
    html body .ilmuna-sheet {
        position: fixed !important;
        bottom: calc(74px + env(safe-area-inset-bottom, 0px)) !important;
        left: 10px !important;
        right: 10px !important;
        max-width: 520px !important;
        margin: 0 auto !important;
        background-color: rgba(255, 255, 255, 0.97) !important;
        background-image: url("<?= $_ftKawungLightSvg ?>") !important;
        background-size: 36px 36px !important;
        backdrop-filter: blur(28px) saturate(185%) !important;
        -webkit-backdrop-filter: blur(28px) saturate(185%) !important;
        border: 1px solid rgba(82, 178, 220, 0.3) !important;
        border-radius: 26px !important;
        padding: 12px 16px 18px !important;
        max-height: 74vh !important;
        overflow-x: hidden !important;
        overflow-y: auto !important;
        box-shadow:
            0 28px 60px -12px rgba(29, 59, 94, 0.36),
            0 0 0 1px rgba(255, 255, 255, 0.75) inset !important;
        opacity: 0 !important;
        pointer-events: none !important;
        transform: translateY(calc(100% + 100px)) scale(0.95) !important;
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
        background: linear-gradient(90deg, #1D3B5E, #0D7A87, #52B2DC, #0D7A87, #1D3B5E);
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
        background: #52B2DC;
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
        background: rgba(82, 178, 220, 0.14);
        border-color: #52B2DC;
        color: #1D3B5E;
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
        color: #0D7A87;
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
        color: #1D3B5E;
        outline: none;
        transition: all 0.2s ease;
    }

    .ilmuna-sheet-search-input:focus {
        background: #FFFFFF;
        border-color: #0D7A87;
        box-shadow: 0 0 0 3px rgba(82, 178, 220, 0.22);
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
        color: #64748B;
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
        color: #1D3B5E !important;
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
        background: linear-gradient(145deg, rgba(82, 178, 220, 0.12) 0%, rgba(13, 122, 135, 0.16) 100%) !important;
        color: #0D7A87 !important;
        border-color: rgba(82, 178, 220, 0.45) !important;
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
        border-color: #52B2DC !important;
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
        background: #52B2DC;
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
        background: linear-gradient(90deg, #1D3B5E, #0D7A87, #52B2DC);
    }

    /* ---------- 3. NUSANTARA LOGOUT & CONFIRM POPUPS ---------- */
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
    @media (max-width: 390px) {
        html body .ilmuna-mhs .ilmuna-bottomnav,
        html body .ilmuna-bottomnav {
            padding-left: 6px !important;
            padding-right: 6px !important;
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
        .ilmuna-bottomnav,
        .ilmuna-sheet,
        .ilmuna-overlay {
            display: none !important;
        }
    }
    </style>

    <!-- ======================================================================
     * FULL-WIDTH MOBILE BOTTOM NAVIGATION DOCK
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

<!-- Core Interactive Client Script (Spring Dock Animator + Swipe Sheet + Guardian Repositioner) -->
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

// ---- Real Underdamped Spring-Physics Capsule Animator for Mobile Bottom Dock ----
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
                    el.style.setProperty('bottom', 'calc(76px + env(safe-area-inset-bottom, 0px))', 'important');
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
        deltaY = raw < 0 ? (raw * 0.18) : raw;
        sheet.style.transform = 'translateY(' + deltaY.toFixed(1) + 'px)';
    }, { passive: true });

    zone.addEventListener('touchend', function() {
        if (startY === null) return;
        var elapsed  = Math.max(16, performance.now() - startTs);
        var velocity = deltaY / elapsed;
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
