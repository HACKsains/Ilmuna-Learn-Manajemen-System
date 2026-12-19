<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — GENERATOR RESMI DOKUMEN PDF MODUL AJAR & LAPORAN KETERLAKSANAAN
 * ==============================================================================
 * File         : includes/modul-ajar-pdf.php
 * Format       : A4 Portrait (Kurikulum Merdeka)
 * Fitur Utama  :
 *   1. Pengaturan Cetak & Ekspor PDF Resmi Tersentralisasi di includes/
 *   2. Kop Sekolah Dinamis (`identitas_sekolah`), Logo, Stempel & TTD Digital
 *   3. QR Code SVG Presisi Tinggi (includes/qrcode_engine.php) untuk setiap
 *      berkas/tautan Lampiran Modul Ajar (mendukung banyak lampiran sekaligus)
 *   4. Dual-Engine Output:
 *      - Direct PDF Binary Download via Headless Browser (Edge / Chrome) jika tersedia
 *      - Print-Ready HTML A4 Fallback otomatis pada hosting tanpa browser headless
 * ==============================================================================
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

if (file_exists(BASE_PATH . '/includes/qrcode_engine.php')) {
    require_once BASE_PATH . '/includes/qrcode_engine.php';
}
if (file_exists(BASE_PATH . '/includes/headless-pdf-helper.php')) {
    require_once BASE_PATH . '/includes/headless-pdf-helper.php';
}

/**
 * 1. Deteksi Headless Browser (Microsoft Edge / Google Chrome / Chromium)
 */
if (!function_exists('ilmuna_ma_get_headless_browser')) {
    function ilmuna_ma_get_headless_browser() {
        $candidates = [
            'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
            'C:\Program Files\Microsoft\Edge\Application\msedge.exe',
            'C:\Program Files\Google\Chrome\Application\chrome.exe',
            'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
            getenv('LOCALAPPDATA') ? getenv('LOCALAPPDATA') . '\Microsoft\Edge\Application\msedge.exe' : null,
            getenv('LOCALAPPDATA') ? getenv('LOCALAPPDATA') . '\Google\Chrome\Application\chrome.exe' : null,
            '/usr/bin/google-chrome',
            '/usr/bin/google-chrome-stable',
            '/usr/bin/chromium',
            '/usr/bin/chromium-browser',
            '/usr/local/bin/chromium',
            '/snap/bin/chromium'
        ];
        foreach ($candidates as $bin) {
            if ($bin && @file_exists($bin) && @is_executable($bin)) {
                return $bin;
            }
        }
        if (function_exists('exec')) {
            $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
            if (!in_array('exec', $disabled, true)) {
                foreach (['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser', 'msedge'] as $cmdName) {
                    $whichOut = @exec('which ' . escapeshellarg($cmdName) . ' 2>/dev/null');
                    if ($whichOut && @file_exists($whichOut) && @is_executable($whichOut)) {
                        return $whichOut;
                    }
                }
            }
        }
        return null;
    }
}

/**
 * 2. Helper Format Tanggal Indonesia & Hari
 */
if (!function_exists('ilmuna_ma_indo_date')) {
    function ilmuna_ma_indo_date($dateStr = null, $withDay = false) {
        if (!$dateStr || $dateStr === '-' || $dateStr === '0000-00-00') {
            return '-';
        }
        $ts = strtotime($dateStr);
        if (!$ts) return (string)$dateStr;
        $days = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'
        ];
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        $formatted = (int)date('d', $ts) . ' ' . ($months[(int)date('n', $ts)] ?? '') . ' ' . date('Y', $ts);
        if ($withDay) {
            return ($days[date('l', $ts)] ?? '') . ', ' . $formatted;
        }
        return $formatted;
    }
}

/**
 * 3. Helper Konversi Berkas Gambar Lokal ke Base64 Data URI
 */
if (!function_exists('ilmuna_ma_file_to_b64')) {
    function ilmuna_ma_file_to_b64($relPath) {
        if (empty($relPath)) return '';
        if (strpos($relPath, '<svg') !== false) {
            return 'data:image/svg+xml;base64,' . base64_encode(trim($relPath));
        }
        if (strpos($relPath, 'data:image') === 0) return $relPath;
        $candidates = [
            BASE_PATH . '/' . ltrim($relPath, '/\\'),
            BASE_PATH . '/uploads/' . ltrim($relPath, '/\\'),
            BASE_PATH . '/uploads/school/' . ltrim($relPath, '/\\'),
            $relPath
        ];
        foreach ($candidates as $cand) {
            if ($cand && @file_exists($cand) && @is_file($cand)) {
                $ext = strtolower(pathinfo($cand, PATHINFO_EXTENSION));
                $mime = 'image/png';
                if (in_array($ext, ['jpg', 'jpeg'], true)) $mime = 'image/jpeg';
                elseif ($ext === 'svg') $mime = 'image/svg+xml';
                elseif ($ext === 'webp') $mime = 'image/webp';
                return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($cand));
            }
        }
        return '';
    }
}

/**
 * 4. Generate QR Code SVG Offline (Pure Vector, Tanpa GD, Tanpa API Eksternal)
 *    Menggunakan includes/qrcode_engine.php dengan warna Lumina Navy/Teal.
 */
if (!function_exists('ilmuna_ma_generate_qr_svg')) {
    function ilmuna_ma_generate_qr_svg($urlText, $sizePx = 108) {
        $text = trim((string)$urlText);
        if ($text === '') return '';
        if (!class_exists('QRCode')) return '';

        try {
            $qr = new QRCode($text, ['s' => 'qrm']);
            $ref = new ReflectionClass($qr);
            $method = $ref->getMethod('dispatch_encode');
            $method->setAccessible(true);
            $code = $method->invoke($qr, $text, ['s' => 'qrm']);
            if (empty($code['b']) || !is_array($code['b'])) return '';

            $matrix = $code['b'];
            $matrixSize = count($matrix);
            $margin = 2;
            $totalSize = $matrixSize + ($margin * 2);

            $path = '';
            for ($r = 0; $r < $matrixSize; $r++) {
                for ($c = 0; $c < $matrixSize; $c++) {
                    if (!empty($matrix[$r][$c])) {
                        $x = $c + $margin;
                        $y = $r + $margin;
                        $path .= "M{$x} {$y}h1v1h-1z";
                    }
                }
            }

            $w = (int)$sizePx;
            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalSize . ' ' . $totalSize . '" width="' . $w . '" height="' . $w . '" shape-rendering="crispEdges">'
                 . '<rect width="' . $totalSize . '" height="' . $totalSize . '" fill="#FFFFFF"/>'
                 . '<path d="' . $path . '" fill="#1D3B5E"/>'
                 . '</svg>';
        } catch (Throwable $e) {
            return '';
        }
    }
}

/**
 * 5. Resolusi URL Publik Penuh untuk Lampiran (File Lokal maupun Tautan Eksternal)
 */
if (!function_exists('ilmuna_ma_attachment_url')) {
    function ilmuna_ma_attachment_url(array $att) {
        if (!empty($att['url']) && preg_match('#^https?://#i', (string)$att['url'])) {
            return trim((string)$att['url']);
        }
        $fp = trim((string)($att['file_path'] ?? ''));
        if ($fp === '') return '';
        if (preg_match('#^https?://#i', $fp)) {
            return $fp;
        }
        $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        return $base . '/' . ltrim($fp, '/');
    }
}

/**
 * 6. Helper Format Ukuran File
 */
if (!function_exists('ilmuna_ma_format_bytes')) {
    function ilmuna_ma_format_bytes($bytes) {
        $b = (int)$bytes;
        if ($b <= 0) return 'Tautan Digital';
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = (int)floor(log($b, 1024));
        if (!isset($units[$i])) $i = count($units) - 1;
        return round($b / pow(1024, $i), 1) . ' ' . $units[$i];
    }
}

/**
 * 7. Helper Bagian Header Kop Sekolah & Blok Tanda Tangan
 */
function ilmuna_ma_extract_school_meta(array $data) {
    $sekolah = $data['sekolah'] ?? [];
    $modul   = $data['modul'] ?? [];

    $namaSekolah = htmlspecialchars($sekolah['nama_sekolah'] ?? 'ILMUNA LEARN ACADEMY', ENT_QUOTES, 'UTF-8');
    $alamatParts = array_filter([
        $sekolah['alamat_jalan'] ?? '',
        $sekolah['desa_kelurahan'] ?? '',
        $sekolah['kecamatan'] ?? '',
        $sekolah['kabupaten_kota'] ?? '',
        $sekolah['provinsi'] ?? ''
    ]);
    $alamatSekolah = !empty($alamatParts)
        ? htmlspecialchars(implode(', ', $alamatParts), ENT_QUOTES, 'UTF-8')
        : htmlspecialchars($sekolah['alamat'] ?? '', ENT_QUOTES, 'UTF-8');
    $kontakParts = array_filter([
        !empty($sekolah['npsn']) ? 'NPSN: ' . $sekolah['npsn'] : '',
        !empty($sekolah['telepon']) ? 'Telp. ' . $sekolah['telepon'] : '',
        !empty($sekolah['email']) ? 'Email: ' . $sekolah['email'] : '',
        !empty($sekolah['website']) ? $sekolah['website'] : '',
    ]);
    $kontakSekolah = htmlspecialchars(implode(' | ', $kontakParts), ENT_QUOTES, 'UTF-8');

    $logoB64 = !empty($sekolah['logo_sekolah']) ? ilmuna_ma_file_to_b64($sekolah['logo_sekolah']) : '';
    if ($logoB64 === '' && file_exists(BASE_PATH . '/assets/images/logo.png')) {
        $logoB64 = 'data:image/png;base64,' . base64_encode(file_get_contents(BASE_PATH . '/assets/images/logo.png'));
    }

    $ttdKepsekB64 = !empty($sekolah['ttd_kepala_sekolah']) ? ilmuna_ma_file_to_b64($sekolah['ttd_kepala_sekolah']) : '';
    $stempelB64   = !empty($sekolah['cap_stempel_path']) ? ilmuna_ma_file_to_b64($sekolah['cap_stempel_path']) : '';
    $titimangsa   = htmlspecialchars(!empty($sekolah['titimangsa_tempat']) ? $sekolah['titimangsa_tempat'] : 'Bojonegoro', ENT_QUOTES, 'UTF-8');
    $namaKepsek   = htmlspecialchars(trim(($sekolah['nama_kepala_sekolah'] ?? 'Kepala Sekolah') . ' ' . ($sekolah['gelar_kepala_sekolah'] ?? '')), ENT_QUOTES, 'UTF-8');
    $nipKepsek    = !empty($sekolah['nip_kepala_sekolah']) ? 'NIP. ' . htmlspecialchars($sekolah['nip_kepala_sekolah'], ENT_QUOTES, 'UTF-8') : 'NIP. -';

    $guruNamaRaw = !empty($data['guru_nama']) ? $data['guru_nama'] : ($modul['nama_guru_pengampu'] ?? 'Dewan Guru');
    $guruNipRaw  = !empty($data['guru_nip']) ? $data['guru_nip'] : ($modul['nip_guru_pengampu'] ?? '');
    $namaGuru    = htmlspecialchars($guruNamaRaw, ENT_QUOTES, 'UTF-8');
    $nipGuru     = ($guruNipRaw !== '' && $guruNipRaw !== '-') ? 'NIP. ' . htmlspecialchars($guruNipRaw, ENT_QUOTES, 'UTF-8') : 'NIP. -';

    return [
        'nama_sekolah'   => $namaSekolah,
        'alamat_sekolah' => $alamatSekolah,
        'kontak_sekolah' => $kontakSekolah,
        'logo_b64'       => $logoB64,
        'ttd_kepsek_b64' => $ttdKepsekB64,
        'stempel_b64'    => $stempelB64,
        'titimangsa'     => $titimangsa,
        'nama_kepsek'    => $namaKepsek,
        'nip_kepsek'     => $nipKepsek,
        'nama_guru'      => $namaGuru,
        'nip_guru'       => $nipGuru,
    ];
}

/**
 * 8. Render Grid QR Code Lampiran untuk PDF
 */
if (!function_exists('ilmuna_ma_truncate')) {
    function ilmuna_ma_truncate($str, $maxLen = 58) {
        $s = (string)$str;
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            return mb_strlen($s, 'UTF-8') > $maxLen ? (mb_substr($s, 0, max(1, $maxLen - 3), 'UTF-8') . '...') : $s;
        }
        return strlen($s) > $maxLen ? (substr($s, 0, max(1, $maxLen - 3)) . '...') : $s;
    }
}

if (!function_exists('ilmuna_ma_val')) {
    function ilmuna_ma_val(array $arr, $key, $fallback = '-') {
        if (!isset($arr[$key])) return $fallback;
        $v = trim((string)$arr[$key]);
        return $v !== '' ? (string)$arr[$key] : $fallback;
    }
}

function ilmuna_ma_render_qr_attachments_html(array $lampiranList) {
    if (empty($lampiranList)) {
        return '<div style="font-size:10.5px;color:#64748B;">Tidak ada lampiran digital terunggah.</div>';
    }
    $html = '<div class="qr-grid">';
    foreach ($lampiranList as $idx => $att) {
        $url = ilmuna_ma_attachment_url($att);
        $name = htmlspecialchars($att['file_name'] ?? ('Lampiran ' . ($idx + 1)), ENT_QUOTES, 'UTF-8');
        $sizeLabel = htmlspecialchars(ilmuna_ma_format_bytes($att['file_size'] ?? 0), ENT_QUOTES, 'UTF-8');
        $qrSvg = ilmuna_ma_generate_qr_svg($url, 96);
        $qrImgHtml = $qrSvg
            ? '<img src="data:image/svg+xml;base64,' . base64_encode($qrSvg) . '" width="92" height="92" alt="QR Code" style="display:block;width:92px;height:92px;">'
            : '<div style="font-size:9px;color:#94A3B8;padding:12px;">QR</div>';
        $shortUrl = htmlspecialchars(ilmuna_ma_truncate($url, 58), ENT_QUOTES, 'UTF-8');

        $html .= '<div class="qr-card">'
            . '<div class="qr-box">' . $qrImgHtml . '</div>'
            . '<div class="qr-info">'
                . '<div class="qr-idx">Lampiran #' . ($idx + 1) . ' &bull; ' . $sizeLabel . '</div>'
                . '<div class="qr-name">' . $name . '</div>'
                . '<div class="qr-hint">Pindai QR Code untuk membuka / mengunduh berkas lampiran:</div>'
                . '<div class="qr-url">' . $shortUrl . '</div>'
            . '</div>'
        . '</div>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * 9. Shared Base CSS untuk PDF A4 Modul Ajar & Laporan
 */
function ilmuna_ma_pdf_base_css() {
    return '
        @page { size: A4 portrait; margin: 13mm 14mm 14mm 14mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        html, body { margin: 0; padding: 0; background: #FFFFFF; color: #0F172A; font-family: "Plus Jakarta Sans", "Segoe UI", Arial, sans-serif; font-size: 9.6pt; line-height: 1.52; }
        .sheet { width: 100%; max-width: 100%; margin: 0; padding: 0; background: #FFFFFF; color: #0F172A; }

        /* Pita Aksen Atas Lumina Gold */
        .top-ribbon { height: 4px; width: 100%; border-radius: 3px; background: linear-gradient(90deg, #1D3B5E 0%, #0D7A87 52%, #52B2DC 80%, #F59E0B 100%); margin-bottom: 10px; }

        /* Kop Sekolah Resmi */
        .header-kop { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding-bottom: 8px; border-bottom: 2.5px solid #1D3B5E; position: relative; }
        .header-kop-subrule { height: 2px; background: linear-gradient(90deg, #0D7A87 0%, #F59E0B 60%, #52B2DC 100%); margin-top: 2px; margin-bottom: 11px; }
        .kop-logo { width: 58px; height: 58px; object-fit: contain; flex-shrink: 0; }
        .kop-spacer { width: 58px; flex-shrink: 0; }
        .kop-text { text-align: center; flex: 1; min-width: 0; padding: 0 4px; }
        .kop-text h2 { margin: 0 0 2px; font-size: 13.2pt; font-weight: 800; color: #1D3B5E; text-transform: uppercase; letter-spacing: 0.35px; line-height: 1.25; }
        .kop-text p { margin: 1px 0 0; font-size: 8.5pt; color: #475569; line-height: 1.35; }

        /* Hero Banner Judul Dokumen Lumina Gold */
        .doc-title-box { background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 74%, #158E9B 100%); color: #FFFFFF; text-align: center; padding: 11px 14px 10px; border-radius: 8px; border-bottom: 3.5px solid #F59E0B; margin: 0 0 13px 0; }
        .doc-kicker { display: inline-block; background: rgba(245, 158, 11, 0.22); border: 1px solid rgba(253, 230, 138, 0.65); color: #FEF3C7; font-size: 7.4pt; font-weight: 700; letter-spacing: 0.9px; text-transform: uppercase; padding: 2px 9px; border-radius: 99px; margin-bottom: 5px; }
        .doc-title { margin: 0; font-size: 13pt; font-weight: 800; color: #FFFFFF; text-transform: uppercase; letter-spacing: 0.55px; line-height: 1.25; }
        .doc-meta-pills { margin-top: 6px; display: flex; flex-wrap: wrap; justify-content: center; gap: 5px; }
        .doc-pill { display: inline-block; background: rgba(255, 255, 255, 0.16); border: 1px solid rgba(255, 255, 255, 0.28); color: #F8FAFC; font-size: 8.1pt; font-weight: 600; padding: 2px 9px; border-radius: 99px; }
        .doc-pill--gold { background: #F59E0B; border-color: #F59E0B; color: #1E293B; font-weight: 800; }

        /* Heading Bagian Romawi (I, II, III, IV, V) */
        .sec-head { display: flex; align-items: center; gap: 8px; background: linear-gradient(90deg, #1D3B5E 0%, #0D7A87 82%, #1994A1 100%); color: #FFFFFF; font-size: 9.6pt; font-weight: 800; text-transform: uppercase; letter-spacing: 0.35px; padding: 5px 10px 5px 6px; border-radius: 6px; margin: 14px 0 8px; break-after: avoid; page-break-after: avoid; }
        .sec-num { display: inline-block; min-width: 22px; text-align: center; background: #F59E0B; color: #1E293B; font-size: 8.6pt; font-weight: 800; padding: 1.5px 6px; border-radius: 4px; }

        /* Kartu Identitas Bersih Berwarna Lembut */
        .info-card { border: 1px solid #CBD5E1; border-radius: 7px; overflow: hidden; margin-bottom: 10px; }
        table.info-list { width: 100%; table-layout: fixed; border-collapse: collapse; margin: 0; font-size: 9.2pt; }
        table.info-list tr { break-inside: avoid; page-break-inside: avoid; }
        table.info-list tr:nth-child(even) td.v { background: #FAFCFF; }
        table.info-list tr:last-child td { border-bottom: none; }
        table.info-list td { border: none; border-bottom: 1px solid #E2E8F0; padding: 5px 7px; vertical-align: top; line-height: 1.46; overflow-wrap: break-word; word-wrap: break-word; }
        table.info-list td.k { width: 27%; font-weight: 700; color: #1D3B5E; background: #EFF6FF; padding-left: 10px; }
        table.info-list td.c { width: 3%; text-align: center; font-weight: 800; color: #0D7A87; background: #EFF6FF; padding-left: 0; padding-right: 0; }
        table.info-list td.v { width: 70%; color: #0F172A; background: #FFFFFF; padding-left: 9px; }

        /* Badge Inline Berwarna */
        .pill { display: inline-block; padding: 1.5px 8px; border-radius: 99px; font-size: 8.3pt; font-weight: 700; line-height: 1.35; }
        .pill--navy { background: #DBEAFE; color: #1E3A8A; border: 1px solid #BFDBFE; }
        .pill--teal { background: #CCFBF1; color: #0F766E; border: 1px solid #99F6E4; }
        .pill--gold { background: #FEF3C7; color: #B45309; border: 1px solid #FDE68A; }
        .pill--sky  { background: #E0F2FE; color: #0369A1; border: 1px solid #BAE6FD; }
        .pill--green { background: #DCFCE7; color: #15803D; border: 1px solid #BBF7D0; }
        .pill--slate { background: #F1F5F9; color: #475569; border: 1px solid #CBD5E1; }

        /* Panel Sub-Bab Full-Width dengan Garis Aksen Kiri Berwarna */
        .sub-sec { margin: 0 0 8px 0; padding: 7px 11px; border-radius: 6px; border: 1px solid #E2E8F0; border-left: 3.5px solid #0D7A87; background: #F8FAFC; }
        .sub-sec--navy { border-left-color: #1D3B5E; background: #F8FAFC; border-color: #DBEAFE; border-left-width: 3.5px; }
        .sub-sec--teal { border-left-color: #0D7A87; background: #F0FDFA; border-color: #CCFBF1; border-left-width: 3.5px; }
        .sub-sec--gold { border-left-color: #F59E0B; background: #FFFBEB; border-color: #FDE68A; border-left-width: 3.5px; }
        .sub-sec--sky  { border-left-color: #0284C7; background: #F0F9FF; border-color: #BAE6FD; border-left-width: 3.5px; }
        .sub-title { display: flex; align-items: center; gap: 6px; font-size: 9.3pt; font-weight: 800; color: #1D3B5E; margin: 0 0 4px 0; break-after: avoid; page-break-after: avoid; }
        .sub-let { display: inline-block; min-width: 19px; text-align: center; background: #0D7A87; color: #FFFFFF; font-size: 7.8pt; font-weight: 800; padding: 1px 5px; border-radius: 4px; }
        .sub-sec--navy .sub-let { background: #1D3B5E; }
        .sub-sec--gold .sub-let { background: #D97706; }
        .sub-sec--sky  .sub-let { background: #0284C7; }
        .sub-body { padding-left: 25px; font-size: 9.2pt; color: #1E293B; line-height: 1.54; white-space: pre-line; text-align: justify; overflow-wrap: break-word; word-wrap: break-word; }
        .cp-item, .tp-item { margin-bottom: 5px; text-align: justify; }
        .cp-item:last-child, .tp-item:last-child { margin-bottom: 0; }
        .tag-inline { display: inline-block; background: #1D3B5E; color: #FFFFFF; font-size: 7.8pt; font-weight: 700; padding: 1px 6px; border-radius: 4px; margin-right: 4px; }
        .tag-inline--teal { background: #0D7A87; }

        /* Tabel Skenario Kegiatan & Keterlaksanaan Berwarna Elegan */
        table.grid { width: 100%; table-layout: fixed; border-collapse: collapse; margin: 4px 0 10px 0; font-size: 9.1pt; border: 1px solid #CBD5E1; }
        table.grid thead { display: table-header-group; }
        table.grid th { background: #1D3B5E; color: #FFFFFF; font-weight: 700; text-align: left; padding: 6.5px 8px; border: 1px solid #1D3B5E; border-bottom: 2.5px solid #F59E0B; }
        table.grid td { border: 1px solid #CBD5E1; padding: 6.5px 8px; vertical-align: top; overflow-wrap: break-word; word-wrap: break-word; line-height: 1.5; background: #FFFFFF; }
        table.grid tbody tr:nth-child(even) td { background: #FAFCFF; }
        table.grid tfoot td { background: #F0FDFA; color: #0F766E; font-weight: 800; border-top: 2px solid #0D7A87; }
        .stage-chip { display: inline-block; padding: 2.5px 7px; border-radius: 5px; font-size: 8.3pt; font-weight: 800; line-height: 1.3; }
        .stage-chip--buka { background: #E0F2FE; color: #0369A1; border: 1px solid #BAE6FD; }
        .stage-chip--inti { background: #CCFBF1; color: #0F766E; border: 1px solid #99F6E4; }
        .stage-chip--tutup { background: #FEF3C7; color: #B45309; border: 1px solid #FDE68A; }
        .text-block { white-space: pre-line; text-align: left; overflow-wrap: break-word; word-wrap: break-word; }
        .text-justify { white-space: pre-line; text-align: justify; overflow-wrap: break-word; word-wrap: break-word; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 99px; font-size: 8.2pt; font-weight: 700; }

        /* QR Code Lampiran */
        .qr-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; margin-top: 6px; padding-left: 25px; }
        .qr-card { display: flex; align-items: center; gap: 9px; border: 1px solid #BAE6FD; border-top: 3px solid #0D7A87; border-radius: 7px; padding: 7px; background: #FFFFFF; break-inside: avoid; page-break-inside: avoid; }
        .qr-box { width: 82px; height: 82px; flex-shrink: 0; background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 5px; padding: 2px; display: flex; align-items: center; justify-content: center; }
        .qr-box img { width: 76px !important; height: 76px !important; display: block; }
        .qr-info { flex: 1; min-width: 0; }
        .qr-idx { font-size: 7.6pt; font-weight: 800; color: #0D7A87; text-transform: uppercase; margin-bottom: 2px; }
        .qr-name { font-size: 8.8pt; font-weight: 800; color: #1D3B5E; overflow-wrap: break-word; margin-bottom: 2px; }
        .qr-hint { font-size: 7.6pt; color: #475569; margin-bottom: 2px; }
        .qr-url { font-size: 7.1pt; color: #0284C7; word-break: break-all; }

        /* Tanda Tangan Resmi & Footer */
        .sig-wrap { break-inside: avoid; page-break-inside: avoid; margin-top: 20px; padding-top: 12px; border-top: 1.5px dashed #94A3B8; }
        table.sig { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 9.2pt; }
        table.sig td { width: 50%; text-align: center; vertical-align: top; padding: 4px 12px; border: none; color: #1E293B; }
        .sig-role { font-weight: 700; color: #0D7A87; }
        .sig-space { height: 58px; position: relative; }
        .sig-name { display: inline-block; font-weight: 800; color: #1D3B5E; border-bottom: 1.5px solid #1D3B5E; padding-bottom: 1px; margin-bottom: 2px; }
        .sig-nip { font-size: 8.4pt; color: #475569; }
        .stempel-img { position: absolute; left: 22%; top: -6px; width: 72px; opacity: 0.82; pointer-events: none; }
        .ttd-img { position: absolute; left: 36%; top: 2px; height: 50px; pointer-events: none; }
        .doc-footer-note { margin-top: 14px; padding-top: 6px; border-top: 1px solid #E2E8F0; display: flex; justify-content: space-between; font-size: 7.5pt; color: #64748B; }

        /* Tambahan khusus Modul Ajar Per Bab (Desain Lumina tetap sama) */
        .bab-meet-head {
            margin: 13px 0 6px; padding: 7px 11px; border-radius: 6px;
            background: linear-gradient(90deg, #1D3B5E 0%, #0D7A87 100%);
            color: #FFFFFF; page-break-after: avoid;
        }
        .bab-meet-head-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .bab-meet-head-title { font-size: 9.8pt; font-weight: 800; letter-spacing: 0.2px; }
        .bab-meet-head-alok { font-size: 8pt; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: rgba(255,255,255,0.18); border: 1px solid rgba(255,255,255,0.3); white-space: nowrap; }
        .bab-meet-head-sub { font-size: 8pt; color: #E0F2FE; margin-top: 2px; }
        .bab-pedag-box {
            margin: 0 0 7px; padding: 7px 10px; border-radius: 6px;
            background: #F8FAFC; border: 1px solid #CBD5E1; border-left: 3.5px solid #0D7A87;
            font-size: 8.5pt; line-height: 1.48;
        }
        .bab-pedag-row { margin-bottom: 3px; }
        .bab-pedag-row:last-child { margin-bottom: 0; }
        .bab-pedag-k { font-weight: 700; color: #1D3B5E; }
        .bab-sintaks-list { margin: 4px 0 0 0; padding-left: 16px; }
        .bab-sintaks-list li { margin-bottom: 2px; }
        .bab-tp-group { margin-bottom: 7px; padding-bottom: 6px; border-bottom: 1px dashed #E2E8F0; }
        .bab-tp-group:last-child { margin-bottom: 0; padding-bottom: 0; border-bottom: none; }
        .bab-tp-head { font-weight: 800; color: #1D3B5E; font-size: 8.8pt; margin-bottom: 3px; }
        .bab-bullet-list { margin: 2px 0 0 0; padding-left: 16px; }
        .bab-bullet-list li { margin-bottom: 2px; }
    ';
}

/**
 * 10. RENDER HTML DOKUMEN MODUL AJAR (A4 PORTRAIT + QR CODE LAMPIRAN)
 */
function ilmuna_render_modul_ajar_pdf_html(array $data) {
    $modul       = $data['modul'] ?? [];
    $cpRows      = $data['cp_rows'] ?? [];
    $tpRows      = $data['tp_rows'] ?? [];
    $modelNames  = $data['model_names'] ?? [];
    $metodeNames = $data['metode_names'] ?? [];
    $sintaksList = $data['sintaks_list'] ?? [];
    $meta        = ilmuna_ma_extract_school_meta($data);

    $pertList    = (!empty($modul['pertemuan_list']) && is_array($modul['pertemuan_list'])) ? $modul['pertemuan_list'] : [];
    $isMultiPert = count($pertList) > 1;
    $pertLabel   = !empty($modul['pertemuan_label']) ? (string)$modul['pertemuan_label'] : ('Pertemuan ke-' . (int)($modul['pertemuan_ke'] ?? 1));
    $totalJpShow = (int)($modul['total_jp_all'] ?? ($modul['jumlah_jp'] ?? 2));
    $totalMntShow = (int)($modul['total_menit_all'] ?? ($modul['total_menit'] ?? 90));

    $jamMulaiClean   = trim((string)($modul['jam_mulai'] ?? ''));
    $jamSelesaiClean = trim((string)($modul['jam_selesai'] ?? ''));
    $jamStr = '';
    if ($jamMulaiClean !== '' && $jamSelesaiClean !== '') {
        $jamStr = ' (' . htmlspecialchars($jamMulaiClean . ' - ' . $jamSelesaiClean, ENT_QUOTES, 'UTF-8') . ' WIB)';
    } elseif ($jamMulaiClean !== '') {
        $jamStr = ' (' . htmlspecialchars($jamMulaiClean, ENT_QUOTES, 'UTF-8') . ' WIB)';
    }
    $tglDisplay = ilmuna_ma_indo_date($modul['tanggal'] ?? null, true);
    $tglJamDisplay = ($tglDisplay !== '-' ? $tglDisplay : '') . $jamStr;
    if (trim($tglJamDisplay) === '') $tglJamDisplay = '-';
    $lampiranHtml = ilmuna_ma_render_qr_attachments_html($modul['lampiran'] ?? []);

    $statusRaw = (string)($modul['status'] ?? 'Draft');
    $isFinalSt = (($modul['meeting_status'] ?? '') === 'final');
    $statusPillClass = $isFinalSt ? 'pill--gold' : ($statusRaw === 'Published' ? 'pill--green' : 'pill--slate');
    $statusLabel = $statusRaw . ($isFinalSt ? ' (Final / Terkunci)' : '');

    ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Modul Ajar - <?= htmlspecialchars($modul['judul_modul'] ?? 'Modul Ajar', ENT_QUOTES, 'UTF-8') ?></title>
    <style><?= ilmuna_ma_pdf_base_css() ?></style>
</head>
<body>
<div class="sheet">
    <div class="top-ribbon"></div>
    <div class="header-kop">
        <?php if ($meta['logo_b64'] !== ''): ?>
            <img src="<?= $meta['logo_b64'] ?>" class="kop-logo" alt="Logo">
        <?php else: ?>
            <div class="kop-spacer"></div>
        <?php endif; ?>
        <div class="kop-text">
            <h2><?= $meta['nama_sekolah'] ?></h2>
            <?php if ($meta['alamat_sekolah'] !== ''): ?><p><?= $meta['alamat_sekolah'] ?></p><?php endif; ?>
            <?php if ($meta['kontak_sekolah'] !== ''): ?><p><?= $meta['kontak_sekolah'] ?></p><?php endif; ?>
        </div>
        <div class="kop-spacer"></div>
    </div>
    <div class="header-kop-subrule"></div>

    <div class="doc-title-box">
        <div class="doc-kicker">Kurikulum Merdeka &bull; Perangkat Ajar Resmi</div>
        <div class="doc-title">MODUL AJAR PEMBELAJARAN</div>
        <div class="doc-meta-pills">
            <span class="doc-pill"><?= htmlspecialchars($modul['nama_mata_pelajaran'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span>
            <span class="doc-pill">Kelas <?= htmlspecialchars($modul['nama_kelas'] ?? '-', ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($modul['fase'] ?? 'Fase E', ENT_QUOTES, 'UTF-8') ?>)</span>
            <span class="doc-pill doc-pill--gold"><?= htmlspecialchars($pertLabel, ENT_QUOTES, 'UTF-8') ?><?= $isMultiPert ? ' (' . count($pertList) . ' Pertemuan)' : '' ?></span>
            <span class="doc-pill"><?= htmlspecialchars($modul['tahun_pelajaran'] ?? '2026/2027', ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars($modul['semester'] ?? 'Ganjil', ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </div>

    <div class="sec-head"><span class="sec-num">I</span><span>Informasi Umum &amp; Identitas Modul</span></div>
    <div class="info-card">
        <table class="info-list">
            <colgroup>
                <col style="width:27%;">
                <col style="width:3%;">
                <col style="width:70%;">
            </colgroup>
            <tr><td class="k">Satuan Pendidikan</td><td class="c">:</td><td class="v"><strong><?= $meta['nama_sekolah'] ?></strong></td></tr>
            <tr><td class="k">Mata Pelajaran</td><td class="c">:</td><td class="v"><?= htmlspecialchars($modul['nama_mata_pelajaran'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr><td class="k">Kelas / Fase</td><td class="c">:</td><td class="v"><span class="pill pill--navy"><?= htmlspecialchars($modul['nama_kelas'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span> <span class="pill pill--teal"><?= htmlspecialchars($modul['fase'] ?? 'Fase E', ENT_QUOTES, 'UTF-8') ?></span></td></tr>
            <tr><td class="k">Tahun Pelajaran / Semester</td><td class="c">:</td><td class="v"><?= htmlspecialchars($modul['tahun_pelajaran'] ?? '2026/2027', ENT_QUOTES, 'UTF-8') ?> &bull; Semester <?= htmlspecialchars($modul['semester'] ?? 'Ganjil', ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr><td class="k">Guru Penyusun</td><td class="c">:</td><td class="v"><?= $meta['nama_guru'] ?></td></tr>
            <tr><td class="k">Nama Modul Ajar</td><td class="c">:</td><td class="v"><strong style="color:#1D3B5E;"><?= htmlspecialchars($modul['judul_modul'] ?? '-', ENT_QUOTES, 'UTF-8') ?></strong></td></tr>
            <?php if ($isMultiPert): ?>
            <tr><td class="k">Rangkaian Pertemuan</td><td class="c">:</td><td class="v"><span class="pill pill--teal"><?= count($pertList) ?> Pertemuan</span> &bull; <?= htmlspecialchars($pertLabel, ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr>
                <td class="k">Jadwal Per Pertemuan</td>
                <td class="c">:</td>
                <td class="v">
                    <?php foreach ($pertList as $pt):
                        $pTgl = ilmuna_ma_indo_date($pt['tanggal'] ?? null, true);
                        $pJam = (!empty($pt['jam_mulai']) ? ($pt['jam_mulai'] . (!empty($pt['jam_selesai']) ? '-' . $pt['jam_selesai'] : '') . ' WIB') : '');
                        $pJp  = (int)($pt['jumlah_jp'] ?? 2);
                        $pMnt = (int)($pt['total_menit'] ?? ($pJp * (int)($pt['alokasi_per_jp'] ?? 45)));
                    ?>
                        <div style="margin-bottom:2px;"><strong>Pertemuan <?= (int)$pt['pertemuan_ke'] ?>:</strong> <?= htmlspecialchars($pTgl, ENT_QUOTES, 'UTF-8') ?><?= $pJam !== '' ? ' (' . htmlspecialchars($pJam, ENT_QUOTES, 'UTF-8') . ')' : '' ?> &bull; <?= $pJp ?> JP (<?= $pMnt ?> mnt)</div>
                    <?php endforeach; ?>
                </td>
            </tr>
            <tr><td class="k">Total Alokasi Waktu</td><td class="c">:</td><td class="v"><span class="pill pill--gold"><?= $totalJpShow ?> JP (<?= $totalMntShow ?> Menit Total)</span></td></tr>
            <?php else: ?>
            <tr><td class="k">Tanggal &amp; Jam Pelaksanaan</td><td class="c">:</td><td class="v"><?= $tglJamDisplay ?></td></tr>
            <tr><td class="k">Alokasi Waktu</td><td class="c">:</td><td class="v"><span class="pill pill--gold"><?= (int)($modul['jumlah_jp'] ?? 2) ?> JP &times; <?= (int)($modul['alokasi_per_jp'] ?? 45) ?> Menit (<?= (int)($modul['total_menit'] ?? 90) ?> Menit)</span></td></tr>
            <?php endif; ?>
            <tr><td class="k">Target Peserta Didik</td><td class="c">:</td><td class="v"><?= htmlspecialchars(ilmuna_ma_val($modul, 'target_peserta_didik', 'Peserta Didik Reguler / Tipikal'), ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr><td class="k">Model Pembelajaran</td><td class="c">:</td><td class="v"><strong style="color:#0D7A87;"><?= htmlspecialchars(!empty($modelNames) ? implode(', ', $modelNames) : '-', ENT_QUOTES, 'UTF-8') ?></strong></td></tr>
            <tr><td class="k">Metode Pembelajaran</td><td class="c">:</td><td class="v"><?= htmlspecialchars(!empty($metodeNames) ? implode(', ', $metodeNames) : '-', ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr><td class="k">Profil Pelajar Pancasila</td><td class="c">:</td><td class="v text-block"><?= htmlspecialchars(ilmuna_ma_val($modul, 'profil_pelajar_pancasila'), ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr><td class="k">Media &amp; Sarana</td><td class="c">:</td><td class="v text-block"><?= htmlspecialchars(ilmuna_ma_val($modul, 'media_pembelajaran'), ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr><td class="k">Sumber Belajar</td><td class="c">:</td><td class="v text-block"><?= htmlspecialchars(ilmuna_ma_val($modul, 'sumber_belajar'), ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr><td class="k">Status Modul</td><td class="c">:</td><td class="v"><span class="pill <?= $statusPillClass ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span></td></tr>
        </table>
    </div>

    <div class="sec-head"><span class="sec-num">II</span><span>Kompetensi Inti (CP, TP, ATP &amp; ITP)</span></div>
    <div class="sub-sec sub-sec--navy">
        <div class="sub-title"><span class="sub-let">A</span><span>Capaian Pembelajaran (CP)</span></div>
        <div class="sub-body">
            <?php if (!empty($cpRows)): ?>
                <?php foreach ($cpRows as $c): ?>
                    <div class="cp-item">
                        <?php if (!empty($c['nama_elemen'])): ?><span class="tag-inline"><?= htmlspecialchars($c['nama_elemen'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                        <?= nl2br(htmlspecialchars((string)($c['cp'] ?? ''), ENT_QUOTES, 'UTF-8')) ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>-<?php endif; ?>
        </div>
    </div>
    <?php if ($isMultiPert): ?>
    <div class="sub-sec sub-sec--teal">
        <div class="sub-title"><span class="sub-let">B</span><span>Tujuan Pembelajaran (TP), ATP &amp; ITP Per Pertemuan</span></div>
        <div class="sub-body">
            <?php foreach ($pertList as $pIdx => $pt):
                $pNo  = (int)($pt['pertemuan_ke'] ?? ($pIdx + 1));
                $pJp  = (int)($pt['jumlah_jp'] ?? 2);
                $pPer = (int)($pt['alokasi_per_jp'] ?? 45);
                $pTps = $pt['tp_rows_resolved'] ?? [];
            ?>
            <div class="bab-tp-group">
                <div class="bab-tp-head">Pertemuan ke-<?= $pNo ?> (<?= $pJp ?> JP &times; <?= $pPer ?> Menit &bull; <?= count($pTps) ?> TP)</div>
                <?php if (!empty($pTps)): ?>
                    <ul class="bab-bullet-list">
                        <?php foreach ($pTps as $t): ?>
                            <li>
                                <?php if (!empty($t['kode_tp'])): ?><span class="tag-inline tag-inline--teal">TP <?= htmlspecialchars((string)$t['kode_tp'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                                <?= nl2br(htmlspecialchars((string)($t['tp'] ?? ''), ENT_QUOTES, 'UTF-8')) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php elseif (!empty($pt['tp_custom'])): ?>
                    <div><?= nl2br(htmlspecialchars((string)$pt['tp_custom'], ENT_QUOTES, 'UTF-8')) ?></div>
                <?php else: ?>
                    <div>-</div>
                <?php endif; ?>
                <?php if (!empty($pt['atp_custom'])): ?>
                    <div style="margin-top:3px;"><strong>ATP:</strong> <?= nl2br(htmlspecialchars((string)$pt['atp_custom'], ENT_QUOTES, 'UTF-8')) ?></div>
                <?php endif; ?>
                <?php if (!empty($pt['itp_custom'])): ?>
                    <div style="margin-top:3px;"><strong>ITP:</strong> <?= nl2br(htmlspecialchars((string)$pt['itp_custom'], ENT_QUOTES, 'UTF-8')) ?></div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php $iiNextLet = 'C'; ?>
    <?php else: ?>
    <div class="sub-sec sub-sec--teal">
        <div class="sub-title"><span class="sub-let">B</span><span>Tujuan Pembelajaran (TP)</span></div>
        <div class="sub-body">
            <?php if (!empty($tpRows)): ?>
                <?php foreach ($tpRows as $t): ?>
                    <div class="tp-item">
                        <?php if (!empty($t['kode_tp'])): ?><span class="tag-inline tag-inline--teal">TP <?= htmlspecialchars($t['kode_tp'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                        <?= nl2br(htmlspecialchars((string)($t['tp'] ?? ''), ENT_QUOTES, 'UTF-8')) ?>
                    </div>
                <?php endforeach; ?>
            <?php elseif (!empty($modul['tp_custom'])): ?>
                <?= htmlspecialchars((string)$modul['tp_custom'], ENT_QUOTES, 'UTF-8') ?>
            <?php else: ?>-<?php endif; ?>
        </div>
    </div>
    <div class="sub-sec sub-sec--teal">
        <div class="sub-title"><span class="sub-let">C</span><span>Alur Tujuan Pembelajaran (ATP)</span></div>
        <div class="sub-body"><?= htmlspecialchars(ilmuna_ma_val($modul, 'atp_custom'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="sub-sec sub-sec--teal">
        <div class="sub-title"><span class="sub-let">D</span><span>Indikator Ketercapaian Tujuan Pembelajaran (ITP)</span></div>
        <div class="sub-body"><?= htmlspecialchars(ilmuna_ma_val($modul, 'itp_custom'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <?php $iiNextLet = 'E'; ?>
    <?php endif; ?>
    <div class="sub-sec sub-sec--gold">
        <div class="sub-title"><span class="sub-let"><?= $iiNextLet++ ?></span><span>Pemahaman Bermakna</span></div>
        <div class="sub-body"><?= htmlspecialchars(ilmuna_ma_val($modul, 'pemahaman_bermakna'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="sub-sec sub-sec--gold">
        <div class="sub-title"><span class="sub-let"><?= $iiNextLet++ ?></span><span>Pertanyaan Pemantik</span></div>
        <div class="sub-body"><?= htmlspecialchars(ilmuna_ma_val($modul, 'pertanyaan_pemantik'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <?php if (!empty($modul['persiapan_pembelajaran'])): ?>
    <div class="sub-sec sub-sec--sky">
        <div class="sub-title"><span class="sub-let"><?= $iiNextLet++ ?></span><span>Persiapan Pembelajaran</span></div>
        <div class="sub-body"><?= htmlspecialchars((string)$modul['persiapan_pembelajaran'], ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <?php endif; ?>

    <div class="sec-head"><span class="sec-num">III</span><span>Skenario Kegiatan Pembelajaran<?= $isMultiPert ? ' (' . count($pertList) . ' Pertemuan)' : '' ?></span></div>
    <?php if ($isMultiPert): ?>
    <table class="grid" style="margin-bottom:10px;">
        <colgroup><col style="width:16%;"><col style="width:26%;"><col style="width:22%;"><col style="width:36%;"></colgroup>
        <thead>
            <tr>
                <th>Pertemuan</th>
                <th>Model Pembelajaran</th>
                <th>Metode Pembelajaran</th>
                <th>Sintaks Terpadu</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($pertList as $pIdx => $pt):
                $pNo = (int)($pt['pertemuan_ke'] ?? ($pIdx + 1));
                $pMNames = $pt['model_names'] ?? [];
                $pMtNames = $pt['metode_names'] ?? [];
                $pSx = $pt['sintaks_list'] ?? [];
                $sxSummary = [];
                foreach ($pSx as $st) {
                    $sxSummary[] = (int)($st['tahap_ke'] ?? (count($sxSummary) + 1)) . '. ' . (string)($st['nama_fase'] ?? '');
                }
            ?>
            <tr>
                <td><strong>Pertemuan <?= $pNo ?></strong><br><span style="font-size:7.6pt;color:#64748B;"><?= (int)($pt['jumlah_jp'] ?? 2) ?> JP (<?= (int)($pt['total_menit'] ?? 90) ?> mnt)</span></td>
                <td><strong style="color:#1D3B5E;"><?= htmlspecialchars(!empty($pMNames) ? implode(', ', $pMNames) : '-', ENT_QUOTES, 'UTF-8') ?></strong></td>
                <td><?= htmlspecialchars(!empty($pMtNames) ? implode(', ', $pMtNames) : '-', ENT_QUOTES, 'UTF-8') ?></td>
                <td style="font-size:8pt;"><?= !empty($sxSummary) ? htmlspecialchars(implode(' → ', $sxSummary), ENT_QUOTES, 'UTF-8') : '-' ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php foreach ($pertList as $pIdx => $pt):
        $pNo   = (int)($pt['pertemuan_ke'] ?? ($pIdx + 1));
        $pJp   = (int)($pt['jumlah_jp'] ?? 2);
        $pPer  = (int)($pt['alokasi_per_jp'] ?? 45);
        $pTot  = (int)($pt['total_menit'] ?? ($pJp * $pPer));
        $pTgl  = ilmuna_ma_indo_date($pt['tanggal'] ?? null, true);
        $pJam  = (!empty($pt['jam_mulai']) ? (' (' . $pt['jam_mulai'] . (!empty($pt['jam_selesai']) ? ' - ' . $pt['jam_selesai'] : '') . ' WIB)') : '');
        $pMNames  = $pt['model_names'] ?? [];
        $pMtNames = $pt['metode_names'] ?? [];
        $pSx      = $pt['sintaks_list'] ?? [];
    ?>
    <div class="bab-meet-head">
        <div class="bab-meet-head-top">
            <div class="bab-meet-head-title">Pertemuan ke-<?= $pNo ?></div>
            <div class="bab-meet-head-alok"><?= $pJp ?> JP &times; <?= $pPer ?> Menit (<?= $pTot ?> mnt)</div>
        </div>
        <?php if ($pTgl !== '-'): ?>
        <div class="bab-meet-head-sub">Jadwal: <?= htmlspecialchars($pTgl . $pJam, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
    </div>
    <?php if (!empty($pMNames) || !empty($pMtNames) || !empty($pSx)): ?>
    <div class="bab-pedag-box">
        <div class="bab-pedag-row"><span class="bab-pedag-k">Model Pembelajaran:</span> <?= htmlspecialchars(!empty($pMNames) ? implode(', ', $pMNames) : '-', ENT_QUOTES, 'UTF-8') ?> &nbsp;|&nbsp; <span class="bab-pedag-k">Metode Pembelajaran:</span> <?= htmlspecialchars(!empty($pMtNames) ? implode(', ', $pMtNames) : '-', ENT_QUOTES, 'UTF-8') ?></div>
        <?php if (!empty($pSx)): ?>
        <div class="bab-pedag-row"><span class="bab-pedag-k"><?= htmlspecialchars((string)($pt['merged_pedagogy_title'] ?? 'Sintaks Terpadu'), ENT_QUOTES, 'UTF-8') ?>:</span></div>
        <ol class="bab-sintaks-list">
            <?php foreach ($pSx as $st): ?>
                <li><strong><?= htmlspecialchars((string)($st['nama_fase'] ?? 'Tahap'), ENT_QUOTES, 'UTF-8') ?></strong><?php if (!empty($st['aktivitas_guru'])): ?>: <?= htmlspecialchars((string)$st['aktivitas_guru'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?></li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <table class="grid">
        <colgroup><col style="width:20%;"><col style="width:66%;"><col style="width:14%;"></colgroup>
        <thead>
            <tr>
                <th>Tahap Kegiatan</th>
                <th>Uraian Aktivitas Pembelajaran (Pertemuan <?= $pNo ?>)</th>
                <th style="text-align:center;">Alokasi</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><span class="stage-chip stage-chip--buka">1. Pendahuluan</span></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($pt, 'kegiatan_pendahuluan'), ENT_QUOTES, 'UTF-8') ?></td>
                <td style="text-align:center;"><span class="pill pill--sky"><?= (int)($pt['durasi_pembukaan'] ?? 15) ?> Menit</span></td>
            </tr>
            <tr>
                <td><span class="stage-chip stage-chip--inti">2. Kegiatan Inti</span></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($pt, 'kegiatan_inti'), ENT_QUOTES, 'UTF-8') ?></td>
                <td style="text-align:center;"><span class="pill pill--teal"><?= (int)($pt['durasi_inti'] ?? 60) ?> Menit</span></td>
            </tr>
            <tr>
                <td><span class="stage-chip stage-chip--tutup">3. Penutup</span></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($pt, 'kegiatan_penutup'), ENT_QUOTES, 'UTF-8') ?></td>
                <td style="text-align:center;"><span class="pill pill--gold"><?= (int)($pt['durasi_penutup'] ?? 15) ?> Menit</span></td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" style="text-align:right;">Subtotal Pertemuan ke-<?= $pNo ?> (<?= $pJp ?> JP &times; <?= $pPer ?> Menit)</td>
                <td style="text-align:center;"><?= $pTot ?> Menit</td>
            </tr>
        </tfoot>
    </table>
    <?php endforeach; ?>
    <div style="background:#F0FDFA;border:1.5px solid #0D7A87;border-radius:6px;padding:6px 10px;font-size:9pt;font-weight:800;color:#0F766E;text-align:right;margin-bottom:10px;">
        Total Keseluruhan Modul: <?= count($pertList) ?> Pertemuan &bull; <?= $totalJpShow ?> JP (<?= $totalMntShow ?> Menit)
    </div>
    <?php else: ?>
    <?php if (!empty($sintaksList)): ?>
    <div class="bab-pedag-box">
        <div class="bab-pedag-row"><span class="bab-pedag-k">Model &amp; Metode:</span> <?= htmlspecialchars(!empty($modelNames) ? implode(', ', $modelNames) : '-', ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars(!empty($metodeNames) ? implode(', ', $metodeNames) : '-', ENT_QUOTES, 'UTF-8') ?></div>
        <div class="bab-pedag-row"><span class="bab-pedag-k">Sintaks Model Pembelajaran:</span></div>
        <ol class="bab-sintaks-list">
            <?php foreach ($sintaksList as $st): ?>
                <li><strong><?= htmlspecialchars((string)($st['nama_fase'] ?? 'Tahap'), ENT_QUOTES, 'UTF-8') ?></strong><?php if (!empty($st['aktivitas_guru'])): ?>: <?= htmlspecialchars((string)$st['aktivitas_guru'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?></li>
            <?php endforeach; ?>
        </ol>
    </div>
    <?php endif; ?>
    <table class="grid">
        <colgroup>
            <col style="width:20%;">
            <col style="width:66%;">
            <col style="width:14%;">
        </colgroup>
        <thead>
            <tr>
                <th>Tahap Kegiatan</th>
                <th>Uraian Aktivitas Pembelajaran</th>
                <th style="text-align:center;">Alokasi</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><span class="stage-chip stage-chip--buka">1. Pendahuluan</span></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($modul, 'kegiatan_pendahuluan'), ENT_QUOTES, 'UTF-8') ?></td>
                <td style="text-align:center;"><span class="pill pill--sky"><?= (int)($modul['durasi_pembukaan'] ?? 15) ?> Menit</span></td>
            </tr>
            <tr>
                <td><span class="stage-chip stage-chip--inti">2. Kegiatan Inti</span></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($modul, 'kegiatan_inti'), ENT_QUOTES, 'UTF-8') ?></td>
                <td style="text-align:center;"><span class="pill pill--teal"><?= (int)($modul['durasi_inti'] ?? 60) ?> Menit</span></td>
            </tr>
            <tr>
                <td><span class="stage-chip stage-chip--tutup">3. Penutup</span></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($modul, 'kegiatan_penutup'), ENT_QUOTES, 'UTF-8') ?></td>
                <td style="text-align:center;"><span class="pill pill--gold"><?= (int)($modul['durasi_penutup'] ?? 15) ?> Menit</span></td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" style="text-align:right;">Total Alokasi Waktu Pertemuan ke-<?= (int)($modul['pertemuan_ke'] ?? 1) ?> (<?= (int)($modul['jumlah_jp'] ?? 2) ?> JP &times; <?= (int)($modul['alokasi_per_jp'] ?? 45) ?> Menit)</td>
                <td style="text-align:center;"><?= (int)($modul['total_menit'] ?? 90) ?> Menit</td>
            </tr>
        </tfoot>
    </table>
    <?php endif; ?>

    <div class="sec-head"><span class="sec-num">IV</span><span>Asesmen, Pengayaan &amp; Refleksi</span></div>
    <?php $ivNo = 'A'; ?>
    <?php if (!empty($modul['asesmen_diagnostik'])): ?>
    <div class="sub-sec sub-sec--navy"><div class="sub-title"><span class="sub-let"><?= $ivNo++ ?></span><span>Asesmen Diagnostik</span></div><div class="sub-body"><?= htmlspecialchars((string)$modul['asesmen_diagnostik'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <?php endif; ?>
    <?php if (!empty($modul['asesmen_formatif'])): ?>
    <div class="sub-sec sub-sec--teal"><div class="sub-title"><span class="sub-let"><?= $ivNo++ ?></span><span>Asesmen Formatif</span></div><div class="sub-body"><?= htmlspecialchars((string)$modul['asesmen_formatif'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <?php endif; ?>
    <?php if (!empty($modul['asesmen_sumatif'])): ?>
    <div class="sub-sec sub-sec--navy"><div class="sub-title"><span class="sub-let"><?= $ivNo++ ?></span><span>Asesmen Sumatif</span></div><div class="sub-body"><?= htmlspecialchars((string)$modul['asesmen_sumatif'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <?php endif; ?>
    <?php if (!empty($modul['pengayaan_remedial'])): ?>
    <div class="sub-sec sub-sec--gold"><div class="sub-title"><span class="sub-let"><?= $ivNo++ ?></span><span>Pengayaan &amp; Remedial</span></div><div class="sub-body"><?= htmlspecialchars((string)$modul['pengayaan_remedial'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <?php endif; ?>
    <div class="sub-sec sub-sec--sky"><div class="sub-title"><span class="sub-let"><?= $ivNo++ ?></span><span>Refleksi Guru</span></div><div class="sub-body"><?= htmlspecialchars(ilmuna_ma_val($modul, 'refleksi_guru'), ENT_QUOTES, 'UTF-8') ?></div></div>
    <div class="sub-sec sub-sec--sky"><div class="sub-title"><span class="sub-let"><?= $ivNo++ ?></span><span>Refleksi Peserta Didik</span></div><div class="sub-body"><?= htmlspecialchars(ilmuna_ma_val($modul, 'refleksi_siswa'), ENT_QUOTES, 'UTF-8') ?></div></div>

    <div class="sec-head"><span class="sec-num">V</span><span>LKPD, Bahan Bacaan, Glosarium &amp; Lampiran Digital</span></div>
    <?php $vNo = 'A'; ?>
    <?php if (!empty($modul['lkpd'])): ?>
    <div class="sub-sec sub-sec--teal"><div class="sub-title"><span class="sub-let"><?= $vNo++ ?></span><span>Panduan LKPD</span></div><div class="sub-body"><?= htmlspecialchars((string)$modul['lkpd'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <?php endif; ?>
    <?php if (!empty($modul['bahan_bacaan'])): ?>
    <div class="sub-sec sub-sec--navy"><div class="sub-title"><span class="sub-let"><?= $vNo++ ?></span><span>Bahan Bacaan</span></div><div class="sub-body"><?= htmlspecialchars((string)$modul['bahan_bacaan'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <?php endif; ?>
    <div class="sub-sec sub-sec--gold"><div class="sub-title"><span class="sub-let"><?= $vNo++ ?></span><span>Glosarium</span></div><div class="sub-body"><?= htmlspecialchars(ilmuna_ma_val($modul, 'glosarium'), ENT_QUOTES, 'UTF-8') ?></div></div>
    <div class="sub-sec sub-sec--sky">
        <div class="sub-title"><span class="sub-let"><?= $vNo++ ?></span><span>Lampiran Digital (Pindai QR Code untuk Mengakses File / Tautan)</span></div>
        <?= $lampiranHtml ?>
    </div>

    <div class="sig-wrap">
        <table class="sig">
            <tr>
                <td>
                    Mengetahui,<br><span class="sig-role">Kepala Sekolah</span>
                    <div class="sig-space">
                        <?php if ($meta['stempel_b64'] !== ''): ?><img src="<?= $meta['stempel_b64'] ?>" class="stempel-img" alt="Stempel"><?php endif; ?>
                        <?php if ($meta['ttd_kepsek_b64'] !== ''): ?><img src="<?= $meta['ttd_kepsek_b64'] ?>" class="ttd-img" alt="TTD"><?php endif; ?>
                    </div>
                    <div class="sig-name"><?= $meta['nama_kepsek'] ?></div><br>
                    <span class="sig-nip"><?= $meta['nip_kepsek'] ?></span>
                </td>
                <td>
                    <?= $meta['titimangsa'] ?>, <?= ilmuna_ma_indo_date(date('Y-m-d')) ?><br>
                    <span class="sig-role">Guru Mata Pelajaran</span>
                    <div class="sig-space"></div>
                    <div class="sig-name"><?= $meta['nama_guru'] ?></div><br>
                    <span class="sig-nip"><?= $meta['nip_guru'] ?></span>
                </td>
            </tr>
        </table>
        <div class="doc-footer-note">
            <span>Ilmuna Learn &bull; Dokumen Perangkat Ajar Kurikulum Merdeka</span>
            <span>Dicetak pada <?= ilmuna_ma_indo_date(date('Y-m-d')) ?></span>
        </div>
    </div>
</div>
</body>
</html>
<?php
    return ob_get_clean();
}

/**
 * 11. RENDER HTML LAPORAN KETERLAKSANAAN PEMBELAJARAN (A4 PORTRAIT)
 */
function ilmuna_render_laporan_modul_pdf_html(array $data) {
    $modul = $data['modul'] ?? [];
    $meta  = ilmuna_ma_extract_school_meta($data);

    $statusMap = [
        'terlaksana' => ['label' => 'Terlaksana Penuh', 'bg' => '#DCFCE7', 'color' => '#15803D', 'score' => 100],
        'sebagian'   => ['label' => 'Terlaksana Sebagian', 'bg' => '#FEF3C7', 'color' => '#B45309', 'score' => 50],
        'belum'      => ['label' => 'Belum Terlaksana', 'bg' => '#F1F5F9', 'color' => '#475569', 'score' => 0],
    ];
    $pertList    = (!empty($modul['pertemuan_list']) && is_array($modul['pertemuan_list'])) ? $modul['pertemuan_list'] : [];
    $isMultiPert = count($pertList) > 1;
    $pertLabel   = !empty($modul['pertemuan_label']) ? (string)$modul['pertemuan_label'] : ('Pertemuan ke-' . (int)($modul['pertemuan_ke'] ?? 1));

    if ($isMultiPert) {
        $sumScore = 0;
        $cntSlots = 0;
        foreach ($pertList as $pt) {
            $sB = $statusMap[strtolower((string)($pt['status_pembukaan'] ?? 'belum'))] ?? $statusMap['belum'];
            $sI = $statusMap[strtolower((string)($pt['status_inti'] ?? 'belum'))] ?? $statusMap['belum'];
            $sT = $statusMap[strtolower((string)($pt['status_penutup'] ?? 'belum'))] ?? $statusMap['belum'];
            $sumScore += $sB['score'] + $sI['score'] + $sT['score'];
            $cntSlots += 3;
        }
        $avgPct = $cntSlots > 0 ? (int)round($sumScore / $cntSlots) : 0;
    } else {
        $stP = $statusMap[strtolower((string)($modul['status_pembukaan'] ?? 'belum'))] ?? $statusMap['belum'];
        $stI = $statusMap[strtolower((string)($modul['status_inti'] ?? 'belum'))] ?? $statusMap['belum'];
        $stN = $statusMap[strtolower((string)($modul['status_penutup'] ?? 'belum'))] ?? $statusMap['belum'];
        $avgPct = (int)round(($stP['score'] + $stI['score'] + $stN['score']) / 3);
    }
    $lampiranHtml = ilmuna_ma_render_qr_attachments_html($modul['lampiran'] ?? []);

    ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Keterlaksanaan - <?= htmlspecialchars($modul['judul_modul'] ?? 'Modul Ajar', ENT_QUOTES, 'UTF-8') ?></title>
    <style><?= ilmuna_ma_pdf_base_css() ?></style>
</head>
<body>
<div class="sheet">
    <div class="top-ribbon"></div>
    <div class="header-kop">
        <?php if ($meta['logo_b64'] !== ''): ?>
            <img src="<?= $meta['logo_b64'] ?>" class="kop-logo" alt="Logo">
        <?php else: ?>
            <div class="kop-spacer"></div>
        <?php endif; ?>
        <div class="kop-text">
            <h2><?= $meta['nama_sekolah'] ?></h2>
            <?php if ($meta['alamat_sekolah'] !== ''): ?><p><?= $meta['alamat_sekolah'] ?></p><?php endif; ?>
            <?php if ($meta['kontak_sekolah'] !== ''): ?><p><?= $meta['kontak_sekolah'] ?></p><?php endif; ?>
        </div>
        <div class="kop-spacer"></div>
    </div>
    <div class="header-kop-subrule"></div>

    <div class="doc-title-box">
        <div class="doc-kicker">Monitoring &amp; Evaluasi KBM &bull; Kurikulum Merdeka</div>
        <div class="doc-title">LAPORAN KETERLAKSANAAN PEMBELAJARAN</div>
        <div class="doc-meta-pills">
            <span class="doc-pill"><?= htmlspecialchars($modul['nama_mata_pelajaran'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span>
            <span class="doc-pill">Kelas <?= htmlspecialchars($modul['nama_kelas'] ?? '-', ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($modul['fase'] ?? 'Fase E', ENT_QUOTES, 'UTF-8') ?>)</span>
            <span class="doc-pill"><?= htmlspecialchars($pertLabel, ENT_QUOTES, 'UTF-8') ?><?= $isMultiPert ? ' (' . count($pertList) . ' Pertemuan)' : '' ?></span>
            <span class="doc-pill doc-pill--gold">Capaian <?= $avgPct ?>%</span>
        </div>
    </div>

    <div class="sec-head"><span class="sec-num">I</span><span>Identitas Pelaksanaan KBM</span></div>
    <div class="info-card">
        <table class="info-list">
            <colgroup>
                <col style="width:27%;">
                <col style="width:3%;">
                <col style="width:70%;">
            </colgroup>
            <tr><td class="k">Mata Pelajaran</td><td class="c">:</td><td class="v"><?= htmlspecialchars($modul['nama_mata_pelajaran'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr><td class="k">Kelas / Fase</td><td class="c">:</td><td class="v"><span class="pill pill--navy"><?= htmlspecialchars($modul['nama_kelas'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span> <span class="pill pill--teal"><?= htmlspecialchars($modul['fase'] ?? 'Fase E', ENT_QUOTES, 'UTF-8') ?></span></td></tr>
            <tr><td class="k">Tahun Pelajaran / Semester</td><td class="c">:</td><td class="v"><?= htmlspecialchars($modul['tahun_pelajaran'] ?? '2026/2027', ENT_QUOTES, 'UTF-8') ?> &bull; Semester <?= htmlspecialchars($modul['semester'] ?? 'Ganjil', ENT_QUOTES, 'UTF-8') ?></td></tr>
            <tr><td class="k">Rangkaian Pertemuan</td><td class="c">:</td><td class="v"><?= htmlspecialchars($pertLabel, ENT_QUOTES, 'UTF-8') ?><?= $isMultiPert ? ' (' . count($pertList) . ' Pertemuan)' : '' ?></td></tr>
            <?php if (!$isMultiPert): ?>
            <tr><td class="k">Tanggal Pelaksanaan</td><td class="c">:</td><td class="v"><?= ilmuna_ma_indo_date($modul['tanggal'] ?? null, true) ?></td></tr>
            <?php endif; ?>
            <tr><td class="k">Nama Modul Ajar</td><td class="c">:</td><td class="v"><strong style="color:#1D3B5E;"><?= htmlspecialchars($modul['judul_modul'] ?? '-', ENT_QUOTES, 'UTF-8') ?></strong></td></tr>
            <tr><td class="k">Status Pertemuan</td><td class="c">:</td><td class="v"><span class="pill <?= (($modul['meeting_status'] ?? '') === 'final') ? 'pill--gold' : 'pill--teal' ?>"><?= (($modul['meeting_status'] ?? '') === 'final') ? 'FINAL (TERKUNCI)' : 'BERJALAN' ?></span></td></tr>
            <tr><td class="k">Capaian Keterlaksanaan</td><td class="c">:</td><td class="v"><span class="pill pill--green"><?= $avgPct ?>%</span></td></tr>
        </table>
    </div>

    <div class="sec-head"><span class="sec-num">II</span><span>Rincian Keterlaksanaan Tahapan Kegiatan</span></div>
    <?php if ($isMultiPert): ?>
        <?php foreach ($pertList as $pIdx => $pt):
            $pNo = (int)($pt['pertemuan_ke'] ?? ($pIdx + 1));
            $pTgl = ilmuna_ma_indo_date($pt['tanggal'] ?? null, true);
            $sB = $statusMap[strtolower((string)($pt['status_pembukaan'] ?? 'belum'))] ?? $statusMap['belum'];
            $sI = $statusMap[strtolower((string)($pt['status_inti'] ?? 'belum'))] ?? $statusMap['belum'];
            $sT = $statusMap[strtolower((string)($pt['status_penutup'] ?? 'belum'))] ?? $statusMap['belum'];
            $pPct = (int)round(($sB['score'] + $sI['score'] + $sT['score']) / 3);
        ?>
        <div class="bab-meet-head">
            <div class="bab-meet-head-top">
                <div class="bab-meet-head-title">Pertemuan ke-<?= $pNo ?><?= $pTgl !== '-' ? ' &bull; ' . htmlspecialchars($pTgl, ENT_QUOTES, 'UTF-8') : '' ?></div>
                <div class="bab-meet-head-alok">Capaian <?= $pPct ?>%</div>
            </div>
        </div>
        <table class="grid">
            <colgroup><col style="width:22%;"><col style="width:12%;"><col style="width:21%;"><col style="width:45%;"></colgroup>
            <thead>
                <tr>
                    <th>Tahapan Kegiatan</th>
                    <th style="text-align:center;">Durasi</th>
                    <th style="text-align:center;">Status</th>
                    <th>Catatan Evaluasi / Kendala Guru</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><span class="stage-chip stage-chip--buka">1. Pembukaan</span></td>
                    <td style="text-align:center;"><span class="pill pill--sky"><?= (int)($pt['durasi_pembukaan'] ?? 15) ?> Mnt</span></td>
                    <td style="text-align:center;"><span class="badge" style="background:<?= $sB['bg'] ?>;color:<?= $sB['color'] ?>;"><?= $sB['label'] ?></span></td>
                    <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($pt, 'catatan_pembukaan'), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
                <tr>
                    <td><span class="stage-chip stage-chip--inti">2. Kegiatan Inti</span></td>
                    <td style="text-align:center;"><span class="pill pill--teal"><?= (int)($pt['durasi_inti'] ?? 60) ?> Mnt</span></td>
                    <td style="text-align:center;"><span class="badge" style="background:<?= $sI['bg'] ?>;color:<?= $sI['color'] ?>;"><?= $sI['label'] ?></span></td>
                    <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($pt, 'catatan_inti'), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
                <tr>
                    <td><span class="stage-chip stage-chip--tutup">3. Penutup</span></td>
                    <td style="text-align:center;"><span class="pill pill--gold"><?= (int)($pt['durasi_penutup'] ?? 15) ?> Mnt</span></td>
                    <td style="text-align:center;"><span class="badge" style="background:<?= $sT['bg'] ?>;color:<?= $sT['color'] ?>;"><?= $sT['label'] ?></span></td>
                    <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($pt, 'catatan_penutup'), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            </tbody>
        </table>
        <?php endforeach; ?>
    <?php else: ?>
    <table class="grid">
        <colgroup>
            <col style="width:22%;">
            <col style="width:12%;">
            <col style="width:21%;">
            <col style="width:45%;">
        </colgroup>
        <thead>
            <tr>
                <th>Tahapan Kegiatan</th>
                <th style="text-align:center;">Durasi</th>
                <th style="text-align:center;">Status</th>
                <th>Catatan Evaluasi / Kendala Guru</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><span class="stage-chip stage-chip--buka">1. Pembukaan</span></td>
                <td style="text-align:center;"><span class="pill pill--sky"><?= (int)($modul['durasi_pembukaan'] ?? 15) ?> Mnt</span></td>
                <td style="text-align:center;"><span class="badge" style="background:<?= $stP['bg'] ?>;color:<?= $stP['color'] ?>;"><?= $stP['label'] ?></span></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($modul, 'catatan_pembukaan'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td><span class="stage-chip stage-chip--inti">2. Kegiatan Inti</span></td>
                <td style="text-align:center;"><span class="pill pill--teal"><?= (int)($modul['durasi_inti'] ?? 60) ?> Mnt</span></td>
                <td style="text-align:center;"><span class="badge" style="background:<?= $stI['bg'] ?>;color:<?= $stI['color'] ?>;"><?= $stI['label'] ?></span></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($modul, 'catatan_inti'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td><span class="stage-chip stage-chip--tutup">3. Penutup</span></td>
                <td style="text-align:center;"><span class="pill pill--gold"><?= (int)($modul['durasi_penutup'] ?? 15) ?> Mnt</span></td>
                <td style="text-align:center;"><span class="badge" style="background:<?= $stN['bg'] ?>;color:<?= $stN['color'] ?>;"><?= $stN['label'] ?></span></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($modul, 'catatan_penutup'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        </tbody>
    </table>
    <?php endif; ?>

    <div class="sec-head"><span class="sec-num">III</span><span>Refleksi Pembelajaran</span></div>
    <div class="sub-sec sub-sec--sky"><div class="sub-title"><span class="sub-let">A</span><span>Refleksi Guru</span></div><div class="sub-body"><?= htmlspecialchars(ilmuna_ma_val($modul, 'refleksi_guru'), ENT_QUOTES, 'UTF-8') ?></div></div>
    <div class="sub-sec sub-sec--sky"><div class="sub-title"><span class="sub-let">B</span><span>Refleksi Peserta Didik</span></div><div class="sub-body"><?= htmlspecialchars(ilmuna_ma_val($modul, 'refleksi_siswa'), ENT_QUOTES, 'UTF-8') ?></div></div>

    <?php if (!empty($modul['lampiran'])): ?>
    <div class="sec-head"><span class="sec-num">IV</span><span>Bukti &amp; Lampiran Digital (QR Code)</span></div>
    <div class="sub-sec sub-sec--teal">
        <?= $lampiranHtml ?>
    </div>
    <?php endif; ?>

    <div class="sig-wrap">
        <table class="sig">
            <tr>
                <td>
                    Mengetahui,<br><span class="sig-role">Kepala Sekolah</span>
                    <div class="sig-space">
                        <?php if ($meta['stempel_b64'] !== ''): ?><img src="<?= $meta['stempel_b64'] ?>" class="stempel-img" alt="Stempel"><?php endif; ?>
                        <?php if ($meta['ttd_kepsek_b64'] !== ''): ?><img src="<?= $meta['ttd_kepsek_b64'] ?>" class="ttd-img" alt="TTD"><?php endif; ?>
                    </div>
                    <div class="sig-name"><?= $meta['nama_kepsek'] ?></div><br>
                    <span class="sig-nip"><?= $meta['nip_kepsek'] ?></span>
                </td>
                <td>
                    <?= $meta['titimangsa'] ?>, <?= ilmuna_ma_indo_date(date('Y-m-d')) ?><br>
                    <span class="sig-role">Guru Mata Pelajaran</span>
                    <div class="sig-space"></div>
                    <div class="sig-name"><?= $meta['nama_guru'] ?></div><br>
                    <span class="sig-nip"><?= $meta['nip_guru'] ?></span>
                </td>
            </tr>
        </table>
        <div class="doc-footer-note">
            <span>Ilmuna Learn &bull; Laporan Keterlaksanaan Kurikulum Merdeka</span>
            <span>Dicetak pada <?= ilmuna_ma_indo_date(date('Y-m-d')) ?></span>
        </div>
    </div>
</div>
</body>
</html>
<?php
    return ob_get_clean();
}

/**
 * 11B. RENDER HTML DOKUMEN MODUL AJAR DEEP LEARNING PER BAB (GABUNGAN SEMUA PERTEMUAN DALAM 1 BAB)
 *      Format mengikuti struktur Modul Ajar Deep Learning per Bab (A-D Identitas/Kesiapan/Karakteristik/Dimensi,
 *      Desain Pembelajaran CP/TP per Pertemuan/Topik/Kerangka, Langkah Pembelajaran per Pertemuan beserta Model,
 *      Metode & Sintaks masing-masing, Asesmen Diagnostik/Formatif/Sumatif, LKPD & Lampiran QR)
 *      dengan tetap mempertahankan desain visual Lumina resmi.
 */
function ilmuna_render_modul_ajar_bab_pdf_html(array $data) {
    $babTitle   = trim((string)($data['bab_title'] ?? 'Bab 1'));
    $kmpInfo    = $data['kmp_info'] ?? [];
    $meetings   = $data['meetings'] ?? [];
    $allCpRows  = $data['all_cp_rows'] ?? [];
    $meta       = ilmuna_ma_extract_school_meta($data);

    $totalPertemuan = count($meetings);
    $totalJp = 0;
    $totalMenit = 0;
    $alokasiPerJp = 45;
    $tahunPelajaran = $kmpInfo['tahun_pelajaran'] ?? '2026/2027';
    $semester = $kmpInfo['semester'] ?? 'Ganjil';
    $fase = $kmpInfo['fase'] ?? 'Fase E';

    $uniqueModels = [];
    $uniqueMetodes = [];
    $uniqueP5 = [];
    $uniqueTarget = [];
    $uniquePersiapan = [];
    $uniquePemahaman = [];
    $uniquePemantik = [];
    $uniqueMedia = [];
    $uniqueSumber = [];
    $allLampiran = [];
    $seenLampiran = [];

    foreach ($meetings as $idx => $mt) {
        $m = $mt['modul'] ?? [];
        $jp = (int)($m['jumlah_jp'] ?? 2);
        $perJp = (int)($m['alokasi_per_jp'] ?? 45);
        $mnt = (int)($m['total_menit'] ?? ($jp * $perJp));
        $totalJp += $jp;
        $totalMenit += $mnt;
        if ($idx === 0) {
            $alokasiPerJp = $perJp;
            if (!empty($m['tahun_pelajaran'])) $tahunPelajaran = (string)$m['tahun_pelajaran'];
            if (!empty($m['semester'])) $semester = (string)$m['semester'];
            if (!empty($m['fase'])) $fase = (string)$m['fase'];
        }
        foreach (($mt['model_names'] ?? []) as $mn) {
            $mn = trim((string)$mn);
            if ($mn !== '') $uniqueModels[$mn] = true;
        }
        foreach (($mt['metode_names'] ?? []) as $mtn) {
            $mtn = trim((string)$mtn);
            if ($mtn !== '') $uniqueMetodes[$mtn] = true;
        }
        $p5 = trim((string)($m['profil_pelajar_pancasila'] ?? ''));
        if ($p5 !== '') $uniqueP5[$p5] = true;
        $tgt = trim((string)($m['target_peserta_didik'] ?? ''));
        if ($tgt !== '') $uniqueTarget[$tgt] = true;
        $prs = trim((string)($m['persiapan_pembelajaran'] ?? ''));
        if ($prs !== '') $uniquePersiapan[] = ['pert' => (int)($m['pertemuan_ke'] ?? ($idx + 1)), 'text' => $prs];
        $pmh = trim((string)($m['pemahaman_bermakna'] ?? ''));
        if ($pmh !== '') $uniquePemahaman[$pmh] = true;
        $pmk = trim((string)($m['pertanyaan_pemantik'] ?? ''));
        if ($pmk !== '') $uniquePemantik[] = ['pert' => (int)($m['pertemuan_ke'] ?? ($idx + 1)), 'text' => $pmk];
        $med = trim((string)($m['media_pembelajaran'] ?? ''));
        if ($med !== '') $uniqueMedia[$med] = true;
        $sbr = trim((string)($m['sumber_belajar'] ?? ''));
        if ($sbr !== '') $uniqueSumber[$sbr] = true;

        foreach (($m['lampiran'] ?? []) as $lf) {
            $key = (string)($lf['url'] ?? ($lf['file_path'] ?? ($lf['file_name'] ?? '')));
            if ($key !== '' && !isset($seenLampiran[$key])) {
                $seenLampiran[$key] = true;
                $allLampiran[] = $lf;
            }
        }
    }

    $lampiranHtml = ilmuna_ma_render_qr_attachments_html($allLampiran);
    $mapelName = (string)($kmpInfo['nama_mata_pelajaran'] ?? '-');
    $kelasName = (string)($kmpInfo['nama_kelas'] ?? '-');

    ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Modul Ajar Deep Learning - <?= htmlspecialchars($babTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <style><?= ilmuna_ma_pdf_base_css() ?></style>
</head>
<body>
<div class="sheet">
    <div class="top-ribbon"></div>
    <div class="header-kop">
        <?php if ($meta['logo_b64'] !== ''): ?>
            <img src="<?= $meta['logo_b64'] ?>" class="kop-logo" alt="Logo">
        <?php else: ?>
            <div class="kop-spacer"></div>
        <?php endif; ?>
        <div class="kop-text">
            <h2><?= $meta['nama_sekolah'] ?></h2>
            <?php if ($meta['alamat_sekolah'] !== ''): ?><p><?= $meta['alamat_sekolah'] ?></p><?php endif; ?>
            <?php if ($meta['kontak_sekolah'] !== ''): ?><p><?= $meta['kontak_sekolah'] ?></p><?php endif; ?>
        </div>
        <div class="kop-spacer"></div>
    </div>
    <div class="header-kop-subrule"></div>

    <div class="doc-title-box">
        <div class="doc-kicker">Kurikulum Merdeka &bull; Perangkat Ajar Per Bab</div>
        <div class="doc-title">MODUL AJAR DEEP LEARNING</div>
        <div style="font-size:10.5pt;font-weight:800;color:#0D7A87;margin-top:3px;"><?= htmlspecialchars($babTitle, ENT_QUOTES, 'UTF-8') ?></div>
        <div class="doc-meta-pills">
            <span class="doc-pill"><?= htmlspecialchars($mapelName, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="doc-pill">Kelas <?= htmlspecialchars($kelasName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($fase, ENT_QUOTES, 'UTF-8') ?>)</span>
            <span class="doc-pill doc-pill--gold"><?= $totalPertemuan ?> Pertemuan (<?= $totalJp ?> JP &times; <?= $alokasiPerJp ?> Menit)</span>
            <span class="doc-pill"><?= htmlspecialchars($tahunPelajaran, ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars($semester, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </div>

    <!-- BAGIAN I: IDENTITAS & INFORMASI UMUM -->
    <div class="sec-head"><span class="sec-num">I</span><span>Identitas &amp; Informasi Umum Modul</span></div>

    <div class="sub-sec sub-sec--navy">
        <div class="sub-title"><span class="sub-let">A</span><span>Identitas Modul</span></div>
        <div class="info-card" style="margin:6px 0 0;border:none;padding:0;background:transparent;">
            <table class="info-list">
                <colgroup><col style="width:27%;"><col style="width:3%;"><col style="width:70%;"></colgroup>
                <tr><td class="k">Nama Sekolah</td><td class="c">:</td><td class="v"><strong><?= $meta['nama_sekolah'] ?></strong></td></tr>
                <tr><td class="k">Nama Penyusun</td><td class="c">:</td><td class="v"><?= $meta['nama_guru'] ?></td></tr>
                <tr><td class="k">Mata Pelajaran</td><td class="c">:</td><td class="v"><?= htmlspecialchars($mapelName, ENT_QUOTES, 'UTF-8') ?></td></tr>
                <tr><td class="k">Bab / Topik Utama</td><td class="c">:</td><td class="v"><strong style="color:#1D3B5E;"><?= htmlspecialchars($babTitle, ENT_QUOTES, 'UTF-8') ?></strong></td></tr>
                <tr><td class="k">Fase / Kelas / Semester</td><td class="c">:</td><td class="v"><span class="pill pill--teal"><?= htmlspecialchars($fase, ENT_QUOTES, 'UTF-8') ?></span> <span class="pill pill--navy">Kelas <?= htmlspecialchars($kelasName, ENT_QUOTES, 'UTF-8') ?></span> &bull; Semester <?= htmlspecialchars($semester, ENT_QUOTES, 'UTF-8') ?></td></tr>
                <tr><td class="k">Alokasi Waktu</td><td class="c">:</td><td class="v"><span class="pill pill--gold"><?= $totalJp ?> JP &times; <?= $alokasiPerJp ?> Menit = <?= $totalMenit ?> Menit (<?= $totalPertemuan ?> Pertemuan)</span></td></tr>
                <tr><td class="k">Tahun Pelajaran</td><td class="c">:</td><td class="v"><?= htmlspecialchars($tahunPelajaran, ENT_QUOTES, 'UTF-8') ?></td></tr>
            </table>
        </div>
    </div>

    <div class="sub-sec sub-sec--teal">
        <div class="sub-title"><span class="sub-let">B</span><span>Identifikasi Kesiapan Peserta Didik</span></div>
        <div class="sub-body">
            <div><strong>Target Peserta Didik:</strong> <?= htmlspecialchars(!empty($uniqueTarget) ? implode('; ', array_keys($uniqueTarget)) : 'Peserta Didik Reguler / Tipikal', ENT_QUOTES, 'UTF-8') ?></div>
            <?php if (!empty($uniquePersiapan)): ?>
                <div style="margin-top:4px;"><strong>Kesiapan &amp; Persiapan Pembelajaran:</strong></div>
                <ul class="bab-bullet-list">
                    <?php foreach ($uniquePersiapan as $up): ?>
                        <li><strong>Pertemuan <?= (int)$up['pert'] ?>:</strong> <?= nl2br(htmlspecialchars($up['text'], ENT_QUOTES, 'UTF-8')) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="sub-sec sub-sec--teal">
        <div class="sub-title"><span class="sub-let">C</span><span>Karakteristik Materi Pelajaran</span></div>
        <div class="sub-body">
            <?php if (!empty($uniquePemahaman)): ?>
                <?php foreach (array_keys($uniquePemahaman) as $pm): ?>
                    <div style="margin-bottom:4px;"><?= nl2br(htmlspecialchars($pm, ENT_QUOTES, 'UTF-8')) ?></div>
                <?php endforeach; ?>
            <?php else: ?>
                Materi pembelajaran disusun secara bertahap dan kontekstual dalam <?= $totalPertemuan ?> pertemuan pada <?= htmlspecialchars($babTitle, ENT_QUOTES, 'UTF-8') ?>.
            <?php endif; ?>
        </div>
    </div>

    <div class="sub-sec sub-sec--gold">
        <div class="sub-title"><span class="sub-let">D</span><span>Dimensi Profil Lulusan / Profil Pelajar Pancasila</span></div>
        <div class="sub-body"><?= !empty($uniqueP5) ? nl2br(htmlspecialchars(implode("\n", array_keys($uniqueP5)), ENT_QUOTES, 'UTF-8')) : '-' ?></div>
    </div>

    <!-- BAGIAN II: DESAIN PEMBELAJARAN -->
    <div class="sec-head"><span class="sec-num">II</span><span>Desain Pembelajaran</span></div>

    <div class="sub-sec sub-sec--navy">
        <div class="sub-title"><span class="sub-let">A</span><span>Capaian Pembelajaran (CP)</span></div>
        <?php if (!empty($allCpRows)): ?>
        <table class="grid" style="margin-top:6px;">
            <colgroup><col style="width:26%;"><col style="width:74%;"></colgroup>
            <thead>
                <tr><th>Elemen</th><th>Capaian Pembelajaran</th></tr>
            </thead>
            <tbody>
                <?php foreach ($allCpRows as $cp): ?>
                <tr>
                    <td><strong><?= htmlspecialchars((string)($cp['nama_elemen'] ?: 'Umum'), ENT_QUOTES, 'UTF-8') ?></strong></td>
                    <td class="text-justify"><?= nl2br(htmlspecialchars((string)($cp['cp'] ?? ''), ENT_QUOTES, 'UTF-8')) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <div class="sub-body">-</div>
        <?php endif; ?>
    </div>

    <div class="sub-sec sub-sec--teal">
        <div class="sub-title"><span class="sub-let">B</span><span>Tujuan Pembelajaran (TP), ATP &amp; ITP Per Pertemuan</span></div>
        <div class="sub-body">
            <?php foreach ($meetings as $idx => $mt):
                $m = $mt['modul'] ?? [];
                $pNo = (int)($m['pertemuan_ke'] ?? ($idx + 1));
                $jpM = (int)($m['jumlah_jp'] ?? 2);
                $perJpM = (int)($m['alokasi_per_jp'] ?? 45);
                $tpListM = $mt['tp_rows'] ?? [];
            ?>
            <div class="bab-tp-group">
                <div class="bab-tp-head">Pertemuan <?= $pNo ?> (<?= $jpM ?> &times; <?= $perJpM ?> menit): <?= htmlspecialchars((string)($m['judul_modul'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                <?php if (!empty($tpListM)): ?>
                    <ul class="bab-bullet-list">
                        <?php foreach ($tpListM as $t): ?>
                            <li>
                                <?php if (!empty($t['kode_tp'])): ?><span class="tag-inline tag-inline--teal">TP <?= htmlspecialchars((string)$t['kode_tp'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                                <?= nl2br(htmlspecialchars((string)($t['tp'] ?? ''), ENT_QUOTES, 'UTF-8')) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php elseif (!empty($m['tp_custom'])): ?>
                    <div><?= nl2br(htmlspecialchars((string)$m['tp_custom'], ENT_QUOTES, 'UTF-8')) ?></div>
                <?php endif; ?>
                <?php if (!empty($m['atp_custom'])): ?>
                    <div style="margin-top:3px;"><strong>ATP:</strong> <?= nl2br(htmlspecialchars((string)$m['atp_custom'], ENT_QUOTES, 'UTF-8')) ?></div>
                <?php endif; ?>
                <?php if (!empty($m['itp_custom'])): ?>
                    <div style="margin-top:3px;"><strong>ITP:</strong> <?= nl2br(htmlspecialchars((string)$m['itp_custom'], ENT_QUOTES, 'UTF-8')) ?></div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!empty($uniquePemantik)): ?>
    <div class="sub-sec sub-sec--gold">
        <div class="sub-title"><span class="sub-let">C</span><span>Topik Pembelajaran Kontekstual &amp; Pertanyaan Pemantik</span></div>
        <div class="sub-body">
            <ul class="bab-bullet-list">
                <?php foreach ($uniquePemantik as $upk): ?>
                    <li><strong>Pertemuan <?= (int)$upk['pert'] ?>:</strong> <?= nl2br(htmlspecialchars($upk['text'], ENT_QUOTES, 'UTF-8')) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <div class="sub-sec sub-sec--sky">
        <div class="sub-title"><span class="sub-let"><?= !empty($uniquePemantik) ? 'D' : 'C' ?></span><span>Kerangka Pembelajaran (Pemetaan Model, Metode, Media &amp; Sumber Belajar)</span></div>
        <div class="sub-body">
            <div style="margin-bottom:5px;"><strong>Ringkasan Praktik Pedagogik Bab:</strong></div>
            <div>&bull; <strong>Model Pembelajaran:</strong> <?= htmlspecialchars(!empty($uniqueModels) ? implode(', ', array_keys($uniqueModels)) : '-', ENT_QUOTES, 'UTF-8') ?></div>
            <div>&bull; <strong>Metode Pembelajaran:</strong> <?= htmlspecialchars(!empty($uniqueMetodes) ? implode(', ', array_keys($uniqueMetodes)) : '-', ENT_QUOTES, 'UTF-8') ?></div>
            <div>&bull; <strong>Media &amp; Lingkungan Belajar:</strong> <?= htmlspecialchars(!empty($uniqueMedia) ? implode('; ', array_keys($uniqueMedia)) : '-', ENT_QUOTES, 'UTF-8') ?></div>
            <div>&bull; <strong>Pemanfaatan Digital &amp; Sumber Belajar:</strong> <?= htmlspecialchars(!empty($uniqueSumber) ? implode('; ', array_keys($uniqueSumber)) : '-', ENT_QUOTES, 'UTF-8') ?></div>

            <table class="grid" style="margin-top:7px;">
                <colgroup><col style="width:16%;"><col style="width:28%;"><col style="width:24%;"><col style="width:32%;"></colgroup>
                <thead>
                    <tr>
                        <th>Pertemuan</th>
                        <th>Model Pembelajaran</th>
                        <th>Metode Pembelajaran</th>
                        <th>Sintaks Utama</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($meetings as $idx => $mt):
                        $m = $mt['modul'] ?? [];
                        $pNo = (int)($m['pertemuan_ke'] ?? ($idx + 1));
                        $mNames = $mt['model_names'] ?? [];
                        $mtNames = $mt['metode_names'] ?? [];
                        $sSteps = $mt['sintaks_list'] ?? [];
                        $sSummary = [];
                        foreach ($sSteps as $st) {
                            $sSummary[] = (int)($st['tahap_ke'] ?? (count($sSummary) + 1)) . '. ' . (string)($st['nama_fase'] ?? '');
                        }
                    ?>
                    <tr>
                        <td><strong>Pertemuan <?= $pNo ?></strong><br><span style="font-size:7.5pt;color:#64748B;"><?= (int)($m['jumlah_jp'] ?? 2) ?> JP (<?= (int)($m['total_menit'] ?? 90) ?> mnt)</span></td>
                        <td><strong style="color:#1D3B5E;"><?= htmlspecialchars(!empty($mNames) ? implode(', ', $mNames) : '-', ENT_QUOTES, 'UTF-8') ?></strong></td>
                        <td><?= htmlspecialchars(!empty($mtNames) ? implode(', ', $mtNames) : '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td style="font-size:8pt;"><?= !empty($sSummary) ? htmlspecialchars(implode(' → ', $sSummary), ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- BAGIAN III: LANGKAH-LANGKAH PEMBELAJARAN BERDIFERENSIASI (OTOMATIS PER PERTEMUAN) -->
    <div class="sec-head"><span class="sec-num">III</span><span>Langkah-Langkah Pembelajaran Berdiferensiasi (Per Pertemuan)</span></div>

    <?php foreach ($meetings as $idx => $mt):
        $m = $mt['modul'] ?? [];
        $pNo = (int)($m['pertemuan_ke'] ?? ($idx + 1));
        $jpM = (int)($m['jumlah_jp'] ?? 2);
        $perJpM = (int)($m['alokasi_per_jp'] ?? 45);
        $totMnt = (int)($m['total_menit'] ?? ($jpM * $perJpM));
        $mNames = $mt['model_names'] ?? [];
        $mtNames = $mt['metode_names'] ?? [];
        $sSteps = $mt['sintaks_list'] ?? [];
        $tglM = ilmuna_ma_indo_date($m['tanggal'] ?? null, true);
        $jamM = (!empty($m['jam_mulai']) ? (' (' . $m['jam_mulai'] . (!empty($m['jam_selesai']) ? ' - ' . $m['jam_selesai'] : '') . ' WIB)') : '');
    ?>
    <div class="bab-meet-head">
        <div class="bab-meet-head-top">
            <div class="bab-meet-head-title">Pertemuan <?= $pNo ?>: <?= htmlspecialchars((string)($m['judul_modul'] ?? ('Pertemuan ke-' . $pNo)), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="bab-meet-head-alok"><?= $jpM ?> &times; <?= $perJpM ?> menit (<?= $totMnt ?> mnt)</div>
        </div>
        <?php if ($tglM !== '-'): ?>
        <div class="bab-meet-head-sub">Jadwal: <?= htmlspecialchars($tglM . $jamM, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
    </div>

    <div class="bab-pedag-box">
        <div class="bab-pedag-row"><span class="bab-pedag-k">Model Pembelajaran:</span> <?= htmlspecialchars(!empty($mNames) ? implode(', ', $mNames) : '-', ENT_QUOTES, 'UTF-8') ?> &nbsp;|&nbsp; <span class="bab-pedag-k">Metode Pembelajaran:</span> <?= htmlspecialchars(!empty($mtNames) ? implode(', ', $mtNames) : '-', ENT_QUOTES, 'UTF-8') ?></div>
        <?php if (!empty($sSteps)): ?>
        <div class="bab-pedag-row"><span class="bab-pedag-k">Sintaks Model Pembelajaran (Pertemuan <?= $pNo ?>):</span></div>
        <ol class="bab-sintaks-list">
            <?php foreach ($sSteps as $st): ?>
                <li><strong><?= htmlspecialchars((string)($st['nama_fase'] ?? 'Tahap'), ENT_QUOTES, 'UTF-8') ?></strong><?php if (!empty($st['aktivitas_guru'])): ?>: <?= htmlspecialchars((string)$st['aktivitas_guru'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?><?php if (!empty($st['aktivitas_siswa'])): ?> <em>(Siswa: <?= htmlspecialchars((string)$st['aktivitas_siswa'], ENT_QUOTES, 'UTF-8') ?>)</em><?php endif; ?></li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>

    <table class="grid">
        <colgroup><col style="width:22%;"><col style="width:64%;"><col style="width:14%;"></colgroup>
        <thead>
            <tr>
                <th>Tahap Kegiatan</th>
                <th>Uraian Aktivitas Pembelajaran (Deep Learning &amp; Sintaks)</th>
                <th style="text-align:center;">Alokasi</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><span class="stage-chip stage-chip--buka">1. Pendahuluan</span><div style="font-size:7.3pt;color:#64748B;margin-top:3px;">Berkesadaran, Bermakna, Menggembirakan</div></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($m, 'kegiatan_pendahuluan'), ENT_QUOTES, 'UTF-8') ?></td>
                <td style="text-align:center;"><span class="pill pill--sky"><?= (int)($m['durasi_pembukaan'] ?? 15) ?> Menit</span></td>
            </tr>
            <tr>
                <td><span class="stage-chip stage-chip--inti">2. Kegiatan Inti</span><div style="font-size:7.3pt;color:#64748B;margin-top:3px;">Memahami, Mengaplikasi, Merefleksi</div></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($m, 'kegiatan_inti'), ENT_QUOTES, 'UTF-8') ?></td>
                <td style="text-align:center;"><span class="pill pill--teal"><?= (int)($m['durasi_inti'] ?? 60) ?> Menit</span></td>
            </tr>
            <tr>
                <td><span class="stage-chip stage-chip--tutup">3. Penutup</span><div style="font-size:7.3pt;color:#64748B;margin-top:3px;">Umpan Balik, Simpulan, Tindak Lanjut</div></td>
                <td class="text-justify"><?= htmlspecialchars(ilmuna_ma_val($m, 'kegiatan_penutup'), ENT_QUOTES, 'UTF-8') ?></td>
                <td style="text-align:center;"><span class="pill pill--gold"><?= (int)($m['durasi_penutup'] ?? 15) ?> Menit</span></td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" style="text-align:right;">Total Alokasi Waktu Pertemuan <?= $pNo ?> (<?= $jpM ?> JP &times; <?= $perJpM ?> Menit)</td>
                <td style="text-align:center;"><?= $totMnt ?> Menit</td>
            </tr>
        </tfoot>
    </table>
    <?php endforeach; ?>

    <!-- BAGIAN IV: ASESMEN PEMBELAJARAN & REFLEKSI -->
    <div class="sec-head"><span class="sec-num">IV</span><span>Asesmen Pembelajaran &amp; Refleksi</span></div>
    <?php
    $renderAggSec = function ($letter, $title, $colorCls, $fieldKey) use ($meetings) {
        $items = [];
        foreach ($meetings as $idx => $mt) {
            $m = $mt['modul'] ?? [];
            $val = trim((string)($m[$fieldKey] ?? ''));
            if ($val !== '') {
                $items[] = ['pert' => (int)($m['pertemuan_ke'] ?? ($idx + 1)), 'text' => $val];
            }
        }
        if (empty($items)) return;
        echo '<div class="sub-sec ' . $colorCls . '"><div class="sub-title"><span class="sub-let">' . $letter . '</span><span>' . $title . '</span></div><div class="sub-body">';
        if (count($items) === 1) {
            echo nl2br(htmlspecialchars($items[0]['text'], ENT_QUOTES, 'UTF-8'));
        } else {
            echo '<ul class="bab-bullet-list">';
            foreach ($items as $it) {
                echo '<li><strong>Pertemuan ' . (int)$it['pert'] . ':</strong> ' . nl2br(htmlspecialchars($it['text'], ENT_QUOTES, 'UTF-8')) . '</li>';
            }
            echo '</ul>';
        }
        echo '</div></div>';
    };
    $renderAggSec('A', 'Asesmen Awal Pembelajaran (Diagnostik)', 'sub-sec--navy', 'asesmen_diagnostik');
    $renderAggSec('B', 'Asesmen Proses Pembelajaran (Formatif)', 'sub-sec--teal', 'asesmen_formatif');
    $renderAggSec('C', 'Asesmen Akhir Pembelajaran (Sumatif)', 'sub-sec--navy', 'asesmen_sumatif');
    $renderAggSec('D', 'Pengayaan &amp; Remedial', 'sub-sec--gold', 'pengayaan_remedial');
    $renderAggSec('E', 'Refleksi Guru', 'sub-sec--sky', 'refleksi_guru');
    $renderAggSec('F', 'Refleksi Peserta Didik', 'sub-sec--sky', 'refleksi_siswa');
    ?>

    <!-- BAGIAN V: LKPD, BAHAN BACAAN, GLOSARIUM & LAMPIRAN DIGITAL -->
    <div class="sec-head"><span class="sec-num">V</span><span>LKPD, Bahan Bacaan, Glosarium &amp; Lampiran Digital</span></div>
    <?php
    $renderAggSec('A', 'Panduan LKPD', 'sub-sec--teal', 'lkpd');
    $renderAggSec('B', 'Bahan Bacaan', 'sub-sec--navy', 'bahan_bacaan');
    $renderAggSec('C', 'Glosarium', 'sub-sec--gold', 'glosarium');
    ?>
    <div class="sub-sec sub-sec--sky">
        <div class="sub-title"><span class="sub-let">D</span><span>Lampiran Digital Seluruh Pertemuan (Pindai QR Code)</span></div>
        <?= $lampiranHtml ?>
    </div>

    <div class="sig-wrap">
        <table class="sig">
            <tr>
                <td>
                    Mengetahui,<br><span class="sig-role">Kepala Sekolah</span>
                    <div class="sig-space">
                        <?php if ($meta['stempel_b64'] !== ''): ?><img src="<?= $meta['stempel_b64'] ?>" class="stempel-img" alt="Stempel"><?php endif; ?>
                        <?php if ($meta['ttd_kepsek_b64'] !== ''): ?><img src="<?= $meta['ttd_kepsek_b64'] ?>" class="ttd-img" alt="TTD"><?php endif; ?>
                    </div>
                    <div class="sig-name"><?= $meta['nama_kepsek'] ?></div><br>
                    <span class="sig-nip"><?= $meta['nip_kepsek'] ?></span>
                </td>
                <td>
                    <?= $meta['titimangsa'] ?>, <?= ilmuna_ma_indo_date(date('Y-m-d')) ?><br>
                    <span class="sig-role">Guru Mata Pelajaran</span>
                    <div class="sig-space"></div>
                    <div class="sig-name"><?= $meta['nama_guru'] ?></div><br>
                    <span class="sig-nip"><?= $meta['nip_guru'] ?></span>
                </td>
            </tr>
        </table>
        <div class="doc-footer-note">
            <span>Ilmuna Learn &bull; Modul Ajar Deep Learning Per Bab (<?= $totalPertemuan ?> Pertemuan)</span>
            <span>Dicetak pada <?= ilmuna_ma_indo_date(date('Y-m-d')) ?></span>
        </div>
    </div>
</div>
</body>
</html>
<?php
    return ob_get_clean();
}

/**
 * 11C. RENDER HTML DOKUMEN ALUR DAN TUJUAN PEMBELAJARAN (ATP) — FORMAT KURIKULUM MERDEKA (A4 LANDSCAPE)
 */
function ilmuna_render_atp_pdf_html(array $data) {
    $kmpInfo    = $data['kmp_info'] ?? [];
    $cpRows     = $data['cp_rows'] ?? [];
    $semGroups  = $data['semester_groups'] ?? [];
    $tahun      = trim((string)($data['tahun_pelajaran'] ?? '2026/2027'));
    $nomorCp    = trim((string)($data['nomor_cp'] ?? 'Nomor : 32 Tahun 2024'));
    $cpUmumFase = trim((string)($data['cp_umum_fase'] ?? ''));
    $jpPerPekan = max(1, (int)($data['jp_per_pekan'] ?? 3));
    $meta       = ilmuna_ma_extract_school_meta($data);

    $mapelName = (string)($kmpInfo['nama_mata_pelajaran'] ?? '-');
    $kelasName = (string)($kmpInfo['nama_kelas'] ?? '-');
    $faseName  = (string)($kmpInfo['fase'] ?? 'Fase F');
    $jenjang   = trim((string)($data['jenjang_sekolah'] ?? ($data['sekolah']['jenjang'] ?? '')));
    if ($jenjang === '') {
        if (stripos($meta['nama_sekolah'], 'SMK') !== false) $jenjang = 'SMK';
        elseif (stripos($meta['nama_sekolah'], 'SMA') !== false) $jenjang = 'SMA';
        elseif (stripos($meta['nama_sekolah'], 'MA ') !== false || stripos($meta['nama_sekolah'], 'MAN ') !== false) $jenjang = 'MA';
        else $jenjang = 'SMA / MA / SMK';
    }
    $escNl = function ($txt) {
        return nl2br(htmlspecialchars((string)$txt, ENT_QUOTES, 'UTF-8'));
    };

    ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>ATP - <?= htmlspecialchars($mapelName . ' ' . $kelasName, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        <?= ilmuna_ma_pdf_base_css() ?>
        @page { size: A4 landscape; margin: 11mm 12mm 12mm 12mm; }
        body { font-size: 8.8pt; line-height: 1.44; }
        .atp-ident-table { width: 100%; border-collapse: collapse; margin: 6px 0 10px; font-size: 8.8pt; }
        .atp-ident-table th { width: 17%; background: #F1F5F9; color: #1D3B5E; font-weight: 700; text-align: left; padding: 5px 8px; border: 1px solid #CBD5E1; }
        .atp-ident-table td { width: 33%; padding: 5px 8px; border: 1px solid #CBD5E1; color: #0F172A; }
        .atp-cp-intro { background: #F8FAFC; border: 1px solid #CBD5E1; border-left: 3.5px solid #0D7A87; border-radius: 6px; padding: 7px 10px; margin: 6px 0 8px; font-size: 8.6pt; color: #1E293B; }
        .atp-cp-table { width: 100%; border-collapse: collapse; margin: 6px 0 12px; font-size: 8.6pt; }
        .atp-cp-table th { background: #1D3B5E; color: #FFFFFF; font-weight: 700; text-align: left; padding: 6px 9px; border: 1px solid #1D3B5E; }
        .atp-cp-table td { padding: 6px 9px; border: 1px solid #CBD5E1; vertical-align: top; }
        .atp-main-table { width: 100%; border-collapse: collapse; margin: 6px 0 12px; font-size: 8.2pt; table-layout: fixed; }
        .atp-main-table thead th { background: #1D3B5E; color: #FFFFFF; font-weight: 700; text-align: center; padding: 6px 5px; border: 1px solid #0F2540; vertical-align: middle; line-height: 1.3; }
        .atp-main-table td { padding: 6px 6px; border: 1px solid #CBD5E1; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word; }
        .atp-sem-row td { background: #0D7A87; color: #FFFFFF; font-weight: 800; font-size: 9pt; letter-spacing: 0.35px; padding: 6px 9px; text-transform: uppercase; border-color: #0D7A87; }
        .atp-tp-ol { margin: 0; padding-left: 15px; }
        .atp-tp-ol li { margin-bottom: 4px; }
        .atp-tp-ol li:last-child { margin-bottom: 0; }
        .atp-tp-sub { font-size: 7.7pt; color: #475569; margin-top: 2px; }
        .atp-badge-jp { display: inline-block; background: #F0FDFA; border: 1px solid #99F6E4; color: #0F766E; font-weight: 800; padding: 2px 6px; border-radius: 5px; font-size: 7.9pt; }
        .atp-key-pill { display: inline-block; background: #EFF6FF; border: 1px solid #BFDBFE; color: #1D3B5E; font-weight: 700; padding: 2px 6px; border-radius: 5px; font-size: 7.9pt; }
    </style>
</head>
<body>
<div class="sheet">
    <div class="top-ribbon"></div>
    <div class="header-kop">
        <?php if ($meta['logo_b64'] !== ''): ?>
            <img src="<?= $meta['logo_b64'] ?>" class="kop-logo" alt="Logo">
        <?php else: ?>
            <div class="kop-spacer"></div>
        <?php endif; ?>
        <div class="kop-text">
            <h2><?= $meta['nama_sekolah'] ?></h2>
            <?php if ($meta['alamat_sekolah'] !== ''): ?><p><?= $meta['alamat_sekolah'] ?></p><?php endif; ?>
            <?php if ($meta['kontak_sekolah'] !== ''): ?><p><?= $meta['kontak_sekolah'] ?></p><?php endif; ?>
        </div>
        <div class="kop-spacer"></div>
    </div>
    <div class="header-kop-subrule"></div>

    <div class="doc-title-box" style="padding:8px 12px;margin-bottom:9px;">
        <div class="doc-kicker">Kurikulum Merdeka &bull; Perangkat Pembelajaran</div>
        <div class="doc-title" style="font-size:12.5pt;">ALUR DAN TUJUAN PEMBELAJARAN (ATP)</div>
        <div style="font-size:9.5pt;font-weight:800;color:#0D7A87;margin-top:2px;">MATA PELAJARAN <?= htmlspecialchars(strtoupper($mapelName), ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars(strtoupper($faseName), ENT_QUOTES, 'UTF-8') ?> (KELAS <?= htmlspecialchars(strtoupper($kelasName), ENT_QUOTES, 'UTF-8') ?>)</div>
    </div>

    <table class="atp-ident-table">
        <tbody>
            <tr>
                <th>Nama Penyusun</th>
                <td><?= $meta['nama_guru'] ?></td>
                <th>Mata Pelajaran</th>
                <td><strong><?= htmlspecialchars($mapelName, ENT_QUOTES, 'UTF-8') ?></strong></td>
            </tr>
            <tr>
                <th>Instansi</th>
                <td><?= $meta['nama_sekolah'] ?></td>
                <th>Fase / Kelas</th>
                <td><?= htmlspecialchars($faseName . ' / Kelas ' . $kelasName, ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <th>Tahun Penyusunan</th>
                <td>Tahun Pelajaran <?= htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') ?></td>
                <th>Semester</th>
                <td>Semester I (Ganjil) &amp; Semester II (Genap)</td>
            </tr>
            <tr>
                <th>Jenjang Sekolah</th>
                <td><?= htmlspecialchars($jenjang, ENT_QUOTES, 'UTF-8') ?></td>
                <th>Beban Belajar</th>
                <td><?= (int)$jpPerPekan ?> JP / Pekan</td>
            </tr>
        </tbody>
    </table>

    <div class="sec-head"><span class="sec-num">A</span><span>Capaian Pembelajaran <?= htmlspecialchars($faseName, ENT_QUOTES, 'UTF-8') ?><?= $nomorCp !== '' ? ' (' . htmlspecialchars($nomorCp, ENT_QUOTES, 'UTF-8') . ')' : '' ?></span></div>
    <?php if ($cpUmumFase !== ''): ?>
    <div class="atp-cp-intro"><?= $escNl($cpUmumFase) ?></div>
    <?php endif; ?>
    <table class="atp-cp-table">
        <thead>
            <tr>
                <th style="width:22%;">Elemen</th>
                <th>Capaian Pembelajaran</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($cpRows)): foreach ($cpRows as $c): ?>
            <tr>
                <td><strong><?= htmlspecialchars((string)($c['nama_elemen'] ?: 'Elemen'), ENT_QUOTES, 'UTF-8') ?></strong></td>
                <td><?= $escNl($c['cp'] ?? '-') ?></td>
            </tr>
            <?php endforeach; else: ?>
            <tr>
                <td colspan="2" style="text-align:center;color:#64748B;">Belum ada Capaian Pembelajaran (CP) yang ditetapkan untuk kelas/mapel ini.</td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="sec-head"><span class="sec-num">B</span><span>Alur Capaian Pembelajaran &amp; Tujuan Pembelajaran (ATP) — <?= htmlspecialchars($mapelName, ENT_QUOTES, 'UTF-8') ?></span></div>
    <table class="atp-main-table">
        <thead>
            <tr>
                <th style="width:4%;">No</th>
                <th style="width:11%;">Domain / Elemen</th>
                <th style="width:18%;">Alur Capaian Pembelajaran Per Tahun</th>
                <th style="width:27%;">Tujuan Pembelajaran (TP &amp; Alur)</th>
                <th style="width:8%;">Pekan / JP</th>
                <th style="width:10%;">Kata / Frase Kunci (Bab)</th>
                <th style="width:10%;">Profil Pelajar Pancasila</th>
                <th style="width:12%;">Glosarium</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $globalNo = 0;
            $hasAnyRow = false;
            foreach ($semGroups as $semLabel => $babRows):
                if (empty($babRows)) continue;
                $hasAnyRow = true;
            ?>
            <tr class="atp-sem-row">
                <td colspan="8"><?= htmlspecialchars($semLabel, ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <?php foreach ($babRows as $br):
                $globalNo++;
                $totalJp = max(1, (int)($br['total_jp'] ?? 2));
                $pekan = !empty($br['pekan_override']) ? (int)$br['pekan_override'] : max(1, (int)ceil($totalJp / $jpPerPekan));
                $tps = $br['tp_items'] ?? [];
                $p5Text = trim((string)($br['p5_text'] ?? ''));
                if ($p5Text === '') {
                    $p5Text = 'Religius, Kebhinekaan Global, Bergotong Royong, Mandiri, Bernalar Kritis, Kreatif';
                }
                $glosText = trim((string)($br['glosarium_text'] ?? ''));
            ?>
            <tr>
                <td style="text-align:center;font-weight:800;color:#1D3B5E;"><?= $globalNo ?>.</td>
                <td><strong><?= htmlspecialchars((string)($br['elemen'] ?: '-'), ENT_QUOTES, 'UTF-8') ?></strong></td>
                <td><?= $escNl($br['alur_cp'] ?: '-') ?></td>
                <td>
                    <?php if (!empty($tps)): ?>
                    <ol class="atp-tp-ol">
                        <?php foreach ($tps as $tItem): ?>
                        <li>
                            <?php if (!empty($tItem['kode_tp'])): ?><strong>[<?= htmlspecialchars((string)$tItem['kode_tp'], ENT_QUOTES, 'UTF-8') ?>]</strong> <?php endif; ?>
                            <?= htmlspecialchars((string)($tItem['tp'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            <?php if (!empty($tItem['atp_list'])): ?>
                                <div class="atp-tp-sub">
                                    <em>Alur:</em>
                                    <?php
                                    $atpStrs = array_map(function ($a) { return (string)($a['atp'] ?? ''); }, $tItem['atp_list']);
                                    echo htmlspecialchars(implode(' → ', array_filter($atpStrs)), ENT_QUOTES, 'UTF-8');
                                    ?>
                                </div>
                            <?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                    </ol>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
                <td style="text-align:center;">
                    <span class="atp-badge-jp"><?= $pekan ?> Pekan<br><?= $totalJp ?> JP</span>
                </td>
                <td><span class="atp-key-pill"><?= htmlspecialchars((string)($br['bab_nama'] ?: '-'), ENT_QUOTES, 'UTF-8') ?></span></td>
                <td><?= $escNl($p5Text) ?></td>
                <td><?= $glosText !== '' ? $escNl($glosText) : '<span style="color:#94A3B8;">-</span>' ?></td>
            </tr>
            <?php endforeach; endforeach; ?>
            <?php if (!$hasAnyRow): ?>
            <tr>
                <td colspan="8" style="text-align:center;color:#64748B;padding:14px;">Belum ada Tujuan Pembelajaran (TP &amp; ATP) yang tersusun untuk kelas/mata pelajaran ini.</td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="keep-together">
        <table class="sig">
            <tr>
                <td>
                    Mengetahui,<br><span class="sig-role">Kepala Sekolah</span>
                    <div class="sig-space">
                        <?php if ($meta['stempel_b64'] !== ''): ?><img src="<?= $meta['stempel_b64'] ?>" class="stempel-img" alt="Stempel"><?php endif; ?>
                        <?php if ($meta['ttd_kepsek_b64'] !== ''): ?><img src="<?= $meta['ttd_kepsek_b64'] ?>" class="ttd-img" alt="TTD"><?php endif; ?>
                    </div>
                    <div class="sig-name"><?= $meta['nama_kepsek'] ?></div><br>
                    <span class="sig-nip"><?= $meta['nip_kepsek'] ?></span>
                </td>
                <td>
                    <?= $meta['titimangsa'] ?>, <?= ilmuna_ma_indo_date(date('Y-m-d')) ?><br>
                    <span class="sig-role">Guru Mata Pelajaran</span>
                    <div class="sig-space"></div>
                    <div class="sig-name"><?= $meta['nama_guru'] ?></div><br>
                    <span class="sig-nip"><?= $meta['nip_guru'] ?></span>
                </td>
            </tr>
        </table>
        <div class="doc-footer-note">
            <span>Ilmuna Learn &bull; Alur dan Tujuan Pembelajaran (ATP) Kurikulum Merdeka</span>
            <span>Dicetak pada <?= ilmuna_ma_indo_date(date('Y-m-d')) ?></span>
        </div>
    </div>
</div>
</body>
</html>
<?php
    return ob_get_clean();
}

/**
 * 12. Generate PDF Binary via Headless Browser (Edge / Chrome)
 */
function ilmuna_generate_modul_ajar_pdf(array $data, $mode = 'modul') {
    $bin = ilmuna_ma_get_headless_browser();
    if (!$bin) {
        return ['ok' => false, 'headless_missing' => true, 'error' => 'Headless browser tidak tersedia di server.'];
    }

    $uploadDir = BASE_PATH . '/uploads/modul_ajar_pdf';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }
    if (!is_writable($uploadDir)) {
        return ['ok' => false, 'error' => 'Direktori PDF tidak dapat ditulis.'];
    }

    $prefix = ($mode === 'laporan') ? 'Laporan_Keterlaksanaan' : (($mode === 'bab') ? 'Modul_Ajar_Bab' : (($mode === 'atp') ? 'ATP' : 'Modul_Ajar'));
    $uniqueTmp = 'tmp_' . $mode . '_' . bin2hex(random_bytes(5));
    $htmlTmp = $uploadDir . '/' . $uniqueTmp . '.html';
    $pdfPath = $uploadDir . '/' . $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.pdf';

    if ($mode === 'laporan') {
        $htmlContent = ilmuna_render_laporan_modul_pdf_html($data);
    } elseif ($mode === 'bab') {
        $htmlContent = ilmuna_render_modul_ajar_bab_pdf_html($data);
    } elseif ($mode === 'atp') {
        $htmlContent = ilmuna_render_atp_pdf_html($data);
    } else {
        $htmlContent = ilmuna_render_modul_ajar_pdf_html($data);
    }

    if (!@file_put_contents($htmlTmp, $htmlContent)) {
        return ['ok' => false, 'error' => 'Gagal menulis HTML sementara.'];
    }

    $resRender = ilmuna_render_html_file_to_pdf($htmlTmp, $pdfPath, 180);
    @unlink($htmlTmp);
    return $resRender;
}

/**
 * 13. Output Langsung (Direct PDF Blob via Headless Browser, atau Client-Side Blob PDF JSON tanpa window.print)
 */
function ilmuna_output_modul_ajar_pdf(array $data, $mode = 'modul', $forceHtmlPrint = false, $blobMode = false) {
    $modul = $data['modul'] ?? [];
    if ($mode === 'bab') {
        $rawTitle = 'Modul_Ajar_' . (string)($data['bab_title'] ?? 'Per_Bab');
    } elseif ($mode === 'atp') {
        $kmp = $data['kmp_info'] ?? [];
        $rawTitle = 'ATP_' . (string)($kmp['fase'] ?? 'Fase') . '_' . (string)($kmp['nama_mata_pelajaran'] ?? 'Mapel') . '_' . (string)($kmp['nama_kelas'] ?? '');
    } else {
        $rawTitle = (string)($modul['judul_modul'] ?? 'Modul_Ajar');
    }
    $cleanTitle = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $rawTitle);
    $cleanTitle = trim(preg_replace('/_+/', '_', $cleanTitle), '_');
    $cleanTitle = substr($cleanTitle, 0, 80) ?: 'Modul_Ajar';
    $filename = (($mode === 'laporan') ? 'Laporan_Keterlaksanaan_' : '') . $cleanTitle . '.pdf';

    $genErr = '';
    if (!$forceHtmlPrint) {
        $gen = ilmuna_generate_modul_ajar_pdf($data, $mode);
        if (!empty($gen['ok']) && !empty($gen['path']) && file_exists($gen['path'])) {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Access-Control-Expose-Headers: Content-Disposition, X-Ilmuna-Pdf-Engine');
            header('X-Ilmuna-Pdf-Engine: headless');
            header('Content-Length: ' . filesize($gen['path']));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            readfile($gen['path']);
            @unlink($gen['path']);
            exit;
        }
        $genErr = (string)($gen['error'] ?? '');
    }

    if ($mode === 'laporan') {
        $html = ilmuna_render_laporan_modul_pdf_html($data);
    } elseif ($mode === 'bab') {
        $html = ilmuna_render_modul_ajar_bab_pdf_html($data);
    } elseif ($mode === 'atp') {
        $html = ilmuna_render_atp_pdf_html($data);
    } else {
        $html = ilmuna_render_modul_ajar_pdf_html($data);
    }

    // Mode Direct Blob (Client-Side PDF Generator via html2pdf.js) — TANPA dialog window.print()!
    if ($blobMode) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        header('X-Ilmuna-Pdf-Engine: client_fallback');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        echo json_encode([
            'status'         => 'client_pdf',
            'filename'       => $filename,
            'orientation'    => ($mode === 'atp') ? 'landscape' : 'portrait',
            'html'           => $html,
            'headless_error' => $genErr,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Fallback Print-to-PDF HTML A4 hanya jika URL dibuka langsung di tab browser tanpa mode blob
    $toolbar = '
    <style>
        .ilmuna-no-print-bar { max-width: 820px; margin: 14px auto; padding: 10px 14px; background: #F8FAFC; border: 1px solid #CBD5E1; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; gap: 10px; font-family: "Segoe UI", Arial, sans-serif; font-size: 12.5px; }
        .ilmuna-no-print-bar button { padding: 7px 14px; border-radius: 7px; font-weight: 700; cursor: pointer; font-size: 12px; }
        .ilmuna-btn-p { background: #0D7A87; color: #fff; border: 1px solid #0D7A87; }
        .ilmuna-btn-c { background: #fff; color: #334155; border: 1px solid #CBD5E1; }
        @media screen { body { padding: 0 18px 28px; background: #F1F5F9; } .sheet { max-width: 820px; margin: 0 auto; background: #fff; padding: 26px 28px; border-radius: 10px; box-shadow: 0 8px 24px rgba(15,23,42,0.08); } }
        @media print { .ilmuna-no-print-bar { display: none !important; } body { padding: 0; background: #fff; } .sheet { max-width: 100%; padding: 0; box-shadow: none; } }
    </style>
    <div class="ilmuna-no-print-bar">
        <div><strong>Dokumen Siap Cetak / Simpan PDF</strong> &bull; Pilih <em>Save as PDF</em> pada dialog cetak.</div>
        <div style="display:flex;gap:8px;">
            <button type="button" class="ilmuna-btn-p" onclick="window.print()">Cetak / Unduh PDF</button>
            <button type="button" class="ilmuna-btn-c" onclick="window.close()">Tutup</button>
        </div>
    </div>
    <script>window.addEventListener("load", function(){ setTimeout(function(){ try { window.print(); } catch(e){} }, 350); });</script>';

    $html = str_ireplace('<body>', '<body>' . $toolbar, $html);
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    exit;
}
