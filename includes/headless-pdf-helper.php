<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — CENTRALIZED HEADLESS CHROME / EDGE PDF ENGINE HELPER
 * ==============================================================================
 * Menyatukan deteksi & eksekusi headless browser untuk seluruh generator PDF:
 *   - Modul Ajar & Laporan Keterlaksanaan (`includes/modul-ajar-pdf.php`)
 *   - PROTA & PROSEM (`includes/prota-prosem-pdf.php`)
 *   - Kalender Pendidikan & RPE (`dashboard/admin/kaldik-pdf.php`)
 *   - Daftar Nilai Siswa (`dashboard/admin/reports-pdf.php`)
 *   - Kartu Peserta & Jadwal Sumatif (`includes/kartu-ujian-sumatif-pdf.php`)
 *   - Daftar Token Asesmen (`includes/daftar-token-asesmen-pdf.php`)
 *   - Lembar Penilaian Afektif/Psikomotorik (`includes/penilaian-asesmen-pdf.php`)
 *   - Lampiran Email Kartu Ujian (`includes/email-kartu-ujian-template.php`)
 *
 * Mendukung penuh:
 *   1. Portable Chrome Headless Shell di cPanel Shared Hosting tanpa root
 *      (mis. /home/uofruaju/bin/chrome/chrome-headless-shell-linux64/chrome-headless-shell)
 *   2. Google Chrome / Chromium sistem di VPS Linux (/usr/bin/google-chrome, /usr/bin/chromium)
 *   3. Microsoft Edge / Google Chrome lokal di Windows (Laragon)
 *   4. Isolasi HOME, XDG_CONFIG_HOME, XDG_CACHE_HOME & --user-data-dir agar stabil di PHP-FPM/LiteSpeed
 * ==============================================================================
 */

if (!function_exists('ilmuna_is_exec_available')) {
    function ilmuna_is_exec_available(): bool {
        if (!function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        return !in_array('exec', $disabled, true);
    }
}

if (!function_exists('ilmuna_resolve_headless_browser_bin')) {
    function ilmuna_resolve_headless_browser_bin(): ?string {
        static $resolved = false;
        static $cachedBin = null;
        if ($resolved) {
            return $cachedBin;
        }
        $resolved = true;

        $candidates = [];

        // 1. Override eksplisit via konstanta / env
        if (defined('ILMUNA_HEADLESS_CHROME_BIN') && ILMUNA_HEADLESS_CHROME_BIN) {
            $candidates[] = (string)ILMUNA_HEADLESS_CHROME_BIN;
        }
        $envBin = getenv('ILMUNA_HEADLESS_CHROME_BIN');
        if ($envBin) {
            $candidates[] = (string)$envBin;
        }

        // 2. Kumpulkan kemungkinan home directory user (bekerja baik di CLI maupun PHP-FPM/LiteSpeed)
        $homeDirs = [];
        $envHome = getenv('HOME');
        if ($envHome && is_dir($envHome)) {
            $homeDirs[] = rtrim($envHome, '/\\');
        }
        if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
            $pw = @posix_getpwuid(@posix_geteuid());
            if (!empty($pw['dir']) && is_dir($pw['dir'])) {
                $homeDirs[] = rtrim((string)$pw['dir'], '/\\');
            }
        }
        $projectParent = dirname(defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__));
        if ($projectParent && $projectParent !== '/' && is_dir($projectParent)) {
            $homeDirs[] = rtrim($projectParent, '/\\');
        }
        $homeDirs[] = '/home/uofruaju';
        $homeDirs = array_values(array_unique(array_filter($homeDirs)));

        foreach ($homeDirs as $hd) {
            $candidates[] = $hd . '/bin/chrome/chrome-headless-shell-linux64/chrome-headless-shell';
            $candidates[] = $hd . '/bin/chrome-headless-shell-linux64/chrome-headless-shell';
            $candidates[] = $hd . '/bin/chrome-headless-shell';
            $candidates[] = $hd . '/bin/chrome/chrome-linux64/chrome';
            $candidates[] = $hd . '/bin/chromium';
            $candidates[] = $hd . '/bin/google-chrome';
            $candidates[] = $hd . '/.local/bin/chrome-headless-shell';
            $candidates[] = $hd . '/.local/bin/chromium';
        }

        // 3. Windows (Laragon / Local Dev)
        if (DIRECTORY_SEPARATOR === '\\') {
            $localApp = getenv('LOCALAPPDATA') ?: '';
            $candidates[] = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe';
            $candidates[] = 'C:\Program Files\Microsoft\Edge\Application\msedge.exe';
            $candidates[] = 'C:\Program Files\Google\Chrome\Application\chrome.exe';
            $candidates[] = 'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe';
            if ($localApp !== '') {
                $candidates[] = $localApp . '\Microsoft\Edge\Application\msedge.exe';
                $candidates[] = $localApp . '\Google\Chrome\Application\chrome.exe';
            }
        }

        // 4. Standard Linux system paths
        $candidates = array_merge($candidates, [
            '/usr/bin/google-chrome',
            '/usr/bin/google-chrome-stable',
            '/usr/bin/chromium',
            '/usr/bin/chromium-browser',
            '/usr/local/bin/chrome-headless-shell',
            '/usr/local/bin/google-chrome',
            '/usr/local/bin/chromium',
            '/snap/bin/chromium',
            '/opt/google/chrome/chrome',
        ]);

        foreach ($candidates as $bin) {
            if (!$bin) continue;
            if (@file_exists($bin) && @is_file($bin)) {
                if (DIRECTORY_SEPARATOR === '\\' || @is_executable($bin)) {
                    $cachedBin = $bin;
                    return $cachedBin;
                }
            }
        }

        // 5. Fallback via `which` pada Linux jika exec aktif
        if (DIRECTORY_SEPARATOR !== '\\' && ilmuna_is_exec_available()) {
            foreach (['chrome-headless-shell', 'google-chrome-stable', 'google-chrome', 'chromium', 'chromium-browser', 'msedge'] as $cmdName) {
                $whichOut = trim((string)@exec('which ' . escapeshellarg($cmdName) . ' 2>/dev/null'));
                if ($whichOut !== '' && @file_exists($whichOut) && @is_executable($whichOut)) {
                    $cachedBin = $whichOut;
                    return $cachedBin;
                }
            }
        }

        return null;
    }
}

if (!function_exists('ilmuna_get_headless_browser_bin')) {
    function ilmuna_get_headless_browser_bin() {
        return ilmuna_resolve_headless_browser_bin();
    }
}

if (!function_exists('ilmuna_ma_get_headless_browser')) {
    function ilmuna_ma_get_headless_browser() {
        return ilmuna_resolve_headless_browser_bin();
    }
}

if (!function_exists('ilmuna_remove_dir_recursive')) {
    function ilmuna_remove_dir_recursive(string $dir): void {
        if (!is_dir($dir)) return;
        $items = @scandir($dir);
        if (!is_array($items)) return;
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                ilmuna_remove_dir_recursive($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}

if (!function_exists('ilmuna_pdf_build_local_font_css')) {
    /**
     * Membangun CSS @font-face lokal berbasis Data URI (data:font/ttf;base64,...) dari
     * assets/fonts/pdf/*.ttf (Plus Jakarta Sans + Noto Naskh Arabic).
     * Data URI 100% bebas blokir CORS file:// di Chromium/chrome-headless-shell dan
     * menjamin tidak pernah ada karakter kotak-kotak (tofu / missing glyph) di cPanel Linux.
     */
    function ilmuna_pdf_build_local_font_css(bool $includeArabic = false): string {
        static $b64Cache = [];
        $baseDir = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__);
        $fontDir = rtrim(str_replace('\\', '/', $baseDir), '/') . '/assets/fonts/pdf';

        $toDataUri = function (string $file) use ($fontDir, &$b64Cache): string {
            if (isset($b64Cache[$file])) return $b64Cache[$file];
            $full = $fontDir . '/' . $file;
            if (!@file_exists($full) || !@is_readable($full)) {
                return $b64Cache[$file] = '';
            }
            $raw = @file_get_contents($full);
            if ($raw === false || $raw === '') {
                return $b64Cache[$file] = '';
            }
            return $b64Cache[$file] = 'data:font/ttf;base64,' . base64_encode($raw);
        };

        $regUri  = $toDataUri('PlusJakartaSans-Regular.ttf');
        $boldUri = $toDataUri('PlusJakartaSans-Bold.ttf');
        $italUri = $toDataUri('PlusJakartaSans-Italic.ttf');

        if ($regUri === '') {
            return '';
        }
        if ($boldUri === '') $boldUri = $regUri;
        if ($italUri === '') $italUri = $regUri;

        // Alias semua nama font yang umum dipakai di 8 template PDF Ilmuna Learn ke TTF bundled
        $latinFamilies = [
            'IlmunaPDF',
            'Plus Jakarta Sans',
            'Outfit',
            'Inter',
            'Segoe UI',
            'Tahoma',
            'Arial',
            'Helvetica',
            'Helvetica Neue',
            'Calibri',
            'Consolas',
            'Courier New',
        ];

        $css = "\n/* ILMUNA OFFLINE BUNDLED PDF FONTS (ANTI-TOFU LINUX CPANEL) */\n";
        foreach ($latinFamilies as $fam) {
            $qFam = "'" . $fam . "'";
            $css .= "@font-face{font-family:{$qFam};src:url('{$regUri}') format('truetype');font-weight:100 599;font-style:normal;}\n";
            $css .= "@font-face{font-family:{$qFam};src:url('{$boldUri}') format('truetype');font-weight:600 900;font-style:normal;}\n";
            $css .= "@font-face{font-family:{$qFam};src:url('{$italUri}') format('truetype');font-weight:100 900;font-style:italic;}\n";
        }

        if ($includeArabic) {
            $arabReg  = $toDataUri('NotoNaskhArabic-Regular.ttf');
            $arabBold = $toDataUri('NotoNaskhArabic-Bold.ttf');
            if ($arabReg !== '') {
                $arRange = 'U+0600-06FF, U+0750-077F, U+08A0-08FF, U+FB50-FDFF, U+FE70-FEFF';
                $css .= "@font-face{font-family:'IlmunaPDFArabic';src:url('{$arabReg}') format('truetype');font-weight:100 599;font-style:normal;unicode-range:{$arRange};}\n";
                $css .= "@font-face{font-family:'IlmunaPDFArabic';src:url('" . ($arabBold ?: $arabReg) . "') format('truetype');font-weight:600 900;font-style:normal;unicode-range:{$arRange};}\n";
            }
        }

        $stack = $includeArabic
            ? "'IlmunaPDF','IlmunaPDFArabic','Plus Jakarta Sans',sans-serif"
            : "'IlmunaPDF','Plus Jakarta Sans',sans-serif";
        $css .= "html,body,table,th,td,p,div,span,li,h1,h2,h3,h4,h5,h6{font-family:{$stack} !important;}\n";
        return $css;
    }
}

if (!function_exists('ilmuna_render_html_file_to_pdf')) {
    /**
     * Render berkas HTML lokal menjadi PDF binary presisi tinggi menggunakan Headless Chrome/Edge.
     * Otomatis menyuntikkan font TTF bundled Data URI (anti kotak-kotak di cPanel Linux),
     * menyesuaikan flag untuk `chrome-headless-shell` vs Chrome/Edge penuh,
     * serta menyiapkan env HOME/XDG/FONTCONFIG sementara agar 100% stabil di cPanel PHP-FPM/LiteSpeed.
     */
    function ilmuna_render_html_file_to_pdf(string $htmlPath, string $pdfPath, int $timeoutSec = 180): array {
        $bin = ilmuna_resolve_headless_browser_bin();
        if (!$bin) {
            return [
                'ok'               => false,
                'headless_missing' => true,
                'error'            => 'Headless browser (Chrome/Edge) tidak ditemukan di server.',
            ];
        }
        if (!ilmuna_is_exec_available()) {
            return [
                'ok'               => false,
                'headless_missing' => true,
                'error'            => 'Fungsi PHP exec() dinonaktifkan di konfigurasi server.',
            ];
        }

        // Suntikkan font lokal bundled (@font-face Data URI) ke HTML sementara sebelum dirender Chrome
        if (@is_readable($htmlPath) && @is_writable($htmlPath)) {
            $rawHtml = @file_get_contents($htmlPath);
            if ($rawHtml !== false && strpos($rawHtml, 'ILMUNA OFFLINE BUNDLED PDF FONTS') === false) {
                $hasArabic = (bool)preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $rawHtml);
                $fontCss = ilmuna_pdf_build_local_font_css($hasArabic);
                if ($fontCss !== '') {
                    $styleTag = '<style>' . $fontCss . '</style>';
                    if (stripos($rawHtml, '</head>') !== false) {
                        $rawHtml = preg_replace('/<\/head>/i', $styleTag . "\n</head>", $rawHtml, 1);
                    } else {
                        $rawHtml = $styleTag . $rawHtml;
                    }
                    @file_put_contents($htmlPath, $rawHtml);
                }
            }
        }

        $isWindows = (DIRECTORY_SEPARATOR === '\\');
        $isHeadlessShell = (stripos(basename($bin), 'headless-shell') !== false);

        $normHtml = str_replace('\\', '/', $htmlPath);
        $fileUri = 'file://' . (substr($normHtml, 0, 1) === '/' ? '' : '/') . $normHtml;

        $userDataDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'ilmuna_pdf_' . uniqid('', true);
        @mkdir($userDataDir, 0777, true);

        $flags = [];
        if (!$isHeadlessShell) {
            $flags[] = '--headless=new';
        }
        $flags[] = '--no-sandbox';
        $flags[] = '--disable-gpu';
        $flags[] = '--disable-dev-shm-usage';
        $flags[] = '--disable-software-rasterizer';
        $flags[] = '--disable-extensions';
        $flags[] = '--disable-crash-reporter';
        $flags[] = '--allow-file-access-from-files';
        $flags[] = '--no-first-run';
        $flags[] = '--no-pdf-header-footer';
        $flags[] = '--user-data-dir=' . ($isWindows ? '"' . $userDataDir . '"' : escapeshellarg($userDataDir));
        $flags[] = '--print-to-pdf=' . ($isWindows ? '"' . $pdfPath . '"' : escapeshellarg($pdfPath));

        if ($isWindows) {
            $cmd = '"' . $bin . '" ' . implode(' ', $flags) . ' "' . $fileUri . '" 2>&1';
        } else {
            // Siapkan fontconfig lokal ke assets/fonts/pdf sebagai lapis cadangan OS Linux
            $baseDir = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__);
            $fontDir = rtrim(str_replace('\\', '/', $baseDir), '/') . '/assets/fonts/pdf';
            $fcFile  = $userDataDir . '/fonts.conf';
            $fcXml   = '<?xml version="1.0"?>' . "\n"
                     . '<!DOCTYPE fontconfig SYSTEM "fonts.dtd">' . "\n"
                     . "<fontconfig>\n"
                     . '  <dir>' . htmlspecialchars($fontDir, ENT_XML1, 'UTF-8') . "</dir>\n"
                     . "  <dir>/usr/share/fonts</dir>\n"
                     . "  <dir>/usr/local/share/fonts</dir>\n"
                     . '  <cachedir>' . htmlspecialchars($userDataDir . '/fc-cache', ENT_XML1, 'UTF-8') . "</cachedir>\n"
                     . "  <alias><family>sans-serif</family><prefer><family>Plus Jakarta Sans</family><family>Noto Naskh Arabic</family></prefer></alias>\n"
                     . "  <alias><family>serif</family><prefer><family>Plus Jakarta Sans</family><family>Noto Naskh Arabic</family></prefer></alias>\n"
                     . "  <alias><family>monospace</family><prefer><family>Plus Jakarta Sans</family></prefer></alias>\n"
                     . "</fontconfig>\n";
            @file_put_contents($fcFile, $fcXml);

            $envPrefix = 'HOME=' . escapeshellarg($userDataDir)
                       . ' XDG_CONFIG_HOME=' . escapeshellarg($userDataDir)
                       . ' XDG_CACHE_HOME=' . escapeshellarg($userDataDir)
                       . ' FONTCONFIG_FILE=' . escapeshellarg($fcFile) . ' ';
            $cmd = $envPrefix . escapeshellarg($bin) . ' ' . implode(' ', $flags) . ' ' . escapeshellarg($fileUri) . ' 2>&1';
        }

        @set_time_limit($timeoutSec);
        $out = [];
        $ret = 0;
        @exec($cmd, $out, $ret);

        ilmuna_remove_dir_recursive($userDataDir);

        if (file_exists($pdfPath) && filesize($pdfPath) > 0) {
            return ['ok' => true, 'path' => $pdfPath, 'bin' => $bin];
        }

        $outStr = implode(' | ', array_slice($out, -5));
        return [
            'ok'    => false,
            'error' => 'Headless browser gagal mengenerate PDF. Exit code: ' . $ret . '. Log: ' . substr($outStr, 0, 300),
        ];
    }
}
