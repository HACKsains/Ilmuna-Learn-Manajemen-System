<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — MODUL AJAR KURIKULUM MERDEKA (TERINTEGRASI PROTA/PROSEM/KALDIK/JADWAL)
 * ==============================================================================
 * Pemisahan Peran Tegas:
 *   - ADMIN : Tambah/Kelola CP & Elemen (Multi-Pilih Kelas/Rombel), Monitoring Modul Ajar,
 *             Buka Kunci Final (Kembalikan ke Guru), Unduh PDF Modul Ajar & Laporan.
 *             (Admin TIDAK memiliki menu TP dan TIDAK membuat Modul Ajar.)
 *   - GURU  : Hanya melihat Mapel & Kelas yang diampu, memilih CP dari Admin (read-only),
 *             membuat/mengelola TP, ATP & ITP, menyusun Modul Ajar dengan alur:
 *             CP (1 Dropdown) -> TP (1 Dropdown) -> ATP/ITP -> Pertemuan dari PROTA/PROSEM/Kaldik/Jadwal,
 *             Multi-Lampiran + QR Code otomatis di PDF (`includes/modul-ajar-pdf.php`).
 * ==============================================================================
 */

date_default_timezone_set('Asia/Jakarta');

$isApiReq = (isset($_GET['api']) && $_GET['api'] == '1');
if ($isApiReq) {
    @ini_set('display_errors', '0');
    if (ob_get_level() === 0) {
        ob_start();
    }
}

if (
    ($isApiReq
        || (isset($_GET['action']) && in_array($_GET['action'], ['print_modul', 'download_modul_pdf', 'print_laporan', 'download_laporan_pdf', 'print_bab', 'download_bab_pdf', 'print_atp', 'download_atp_pdf'], true)))
    && !defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')
) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../database.php';
require_once __DIR__ . '/../../includes/mapel-sync-helper.php';
require_once __DIR__ . '/../../includes/pedagogical-catalog-seeder.php';
require_once __DIR__ . '/../../includes/pedagogy-merger.php';
require_once __DIR__ . '/../../includes/academic-sync-engine.php';

if ($isApiReq && (!isLoggedIn() || (!hasRole('guru') && !hasRole('admin')))) {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(401);
    echo json_encode([
        'status'  => 'error',
        'code'    => 'session_expired',
        'message' => 'Sesi login Anda telah berakhir atau belum terautentikasi. Silakan muat ulang halaman dan login kembali.',
        'data'    => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

requireRole(['guru', 'admin']);

$sessionRole = $_SESSION['active_role'] ?? '';
if ($sessionRole === 'admin' && hasRole('admin')) {
    $activeRole = 'admin';
} elseif ($sessionRole === 'guru' && hasRole('guru')) {
    $activeRole = 'guru';
} else {
    $activeRole = hasRole('guru') ? 'guru' : 'admin';
}
$GLOBALS['activeRole'] = $activeRole;

$pdo = getDBConnection();
$pdo->exec("SET time_zone = '+07:00'");
$currentUser = getCurrentUser();
$isAdmin = hasRole('admin');

// Matriks Hak Akses Tegas
$canManageCp    = ($activeRole === 'admin' && $isAdmin); // Admin tambah/kelola CP & Elemen
$canManageTp    = ($activeRole === 'guru');              // Guru buat/kelola TP, ATP & ITP
$canManageModul = ($activeRole === 'guru');              // Guru buat/isi/edit/publish/finalisasi Modul Ajar
$canUnlockFinal = ($activeRole === 'admin' && $isAdmin); // Admin buka kunci Final -> kembalikan ke Guru

$idUserLogged = (int)($currentUser['id'] ?? 0);

// Lepaskan PHP session file lock pada panggilan AJAX (?api=1) agar request paralel
// (bootstrap, list_cp, list_tp, list_modul, dll.) tidak saling mengunci hingga timeout
if (isset($_GET['api']) && $_GET['api'] == '1' && session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

// Identifikasi profil guru pengampu (Smart Resolver anti-orphan id_user)
$resolvedGuru   = ilmuna_resolve_logged_guru($pdo, $currentUser);
$currentGuru    = $resolvedGuru['guru'];
$idGuruLogged   = (int)$resolvedGuru['id_guru'];
$guruIdsLogged  = $resolvedGuru['guru_ids'];
$namaGuruLogged = ($currentGuru && !empty($currentGuru['nama_guru'])) ? $currentGuru['nama_guru'] : ($currentUser['full_name'] ?: 'Dewan Guru');

// Identitas sekolah & tahun/semester aktif
$identitasSekolah = [];
try {
    $stmtSekolah = $pdo->query("SELECT * FROM identitas_sekolah LIMIT 1");
    $identitasSekolah = $stmtSekolah->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {}

$defaultTahunAktif = !empty($identitasSekolah['tahun_pelajaran_aktif']) ? $identitasSekolah['tahun_pelajaran_aktif'] : '2026/2027';
$defaultSemAktif   = !empty($identitasSekolah['semester_aktif']) ? $identitasSekolah['semester_aktif'] : 'Ganjil';

/* ==============================================================================
 * HELPER: AUTO-MIGRASI KOLOM EKSTENSI MODUL AJAR (IDEMPOTENT & AMAN PHP 7.4)
 * ============================================================================== */
function ensureModulAjarSchema($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;

    // Hindari DDL (SHOW COLUMNS / CREATE TABLE / UPDATE) berulang di setiap request AJAX
    $flagFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'ilmuna_ma_schema_v7_' . md5(__FILE__ . (defined('DB_NAME') ? DB_NAME : '')) . '.flag';
    if (is_file($flagFile) && (time() - (int)@filemtime($flagFile)) < 86400) {
        return;
    }

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM modul_ajar")->fetchAll(PDO::FETCH_COLUMN);
        $additions = [
            'id_jadwal_pelajaran'    => "INT UNSIGNED DEFAULT NULL",
            'id_prosem_detail'       => "INT UNSIGNED DEFAULT NULL",
            'tahun_pelajaran'        => "VARCHAR(30) DEFAULT '2026/2027'",
            'semester'               => "VARCHAR(20) DEFAULT 'Ganjil'",
            'tanggal'                => "DATE DEFAULT NULL",
            'jam_mulai'              => "VARCHAR(10) DEFAULT NULL",
            'jam_selesai'            => "VARCHAR(10) DEFAULT NULL",
            'alokasi_per_jp'         => "INT DEFAULT 45",
            'jumlah_jp'              => "INT DEFAULT 2",
            'durasi_pembukaan'       => "INT DEFAULT 15",
            'durasi_inti'            => "INT DEFAULT 60",
            'durasi_penutup'         => "INT DEFAULT 15",
            'persiapan_pembelajaran' => "TEXT DEFAULT NULL",
            'refleksi_guru'          => "TEXT DEFAULT NULL",
            'refleksi_siswa'         => "TEXT DEFAULT NULL",
            'cp_ids_json'            => "TEXT DEFAULT NULL",
            'tp_ids_json'            => "TEXT DEFAULT NULL",
            'tp_custom'              => "TEXT DEFAULT NULL",
            'itp_custom'             => "TEXT DEFAULT NULL",
            'atp_custom'             => "TEXT DEFAULT NULL",
            'model_ids_json'         => "TEXT DEFAULT NULL",
            'metode_ids_json'        => "TEXT DEFAULT NULL",
            'media_pembelajaran'     => "TEXT DEFAULT NULL",
            'sumber_belajar'         => "TEXT DEFAULT NULL",
            'status_pembukaan'       => "VARCHAR(20) DEFAULT 'belum'",
            'status_inti'            => "VARCHAR(20) DEFAULT 'belum'",
            'status_penutup'         => "VARCHAR(20) DEFAULT 'belum'",
            'catatan_pembukaan'      => "TEXT DEFAULT NULL",
            'catatan_inti'           => "TEXT DEFAULT NULL",
            'catatan_penutup'        => "TEXT DEFAULT NULL",
            'meeting_status'         => "VARCHAR(20) DEFAULT 'berjalan'",
            'lampiran_json'          => "LONGTEXT DEFAULT NULL",
            'nama_bab'               => "VARCHAR(180) DEFAULT NULL",
            'jumlah_pertemuan'       => "INT UNSIGNED DEFAULT 1",
        ];
        foreach ($additions as $colName => $colDef) {
            if (!in_array($colName, $cols, true)) {
                try {
                    $pdo->exec("ALTER TABLE `modul_ajar` ADD COLUMN `{$colName}` {$colDef}");
                } catch (Exception $eCol) {}
            }
        }
        if (!in_array('id_bab', $cols, true)) {
            try {
                $pdo->exec("ALTER TABLE `modul_ajar` ADD COLUMN `id_bab` INT UNSIGNED DEFAULT NULL AFTER `id_kelas_mata_pelajaran`");
                $pdo->exec("ALTER TABLE `modul_ajar` ADD INDEX `idx_ma_bab` (`id_bab`)");
            } catch (Exception $eCol) {}
        }

        // Tabel master Bab / Lingkup Materi (1 Bab -> Banyak TP -> Banyak Pertemuan Modul Ajar)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `bab_materi` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `id_kelas_mata_pelajaran` INT UNSIGNED NOT NULL,
                `id_cp` INT UNSIGNED DEFAULT NULL,
                `nomor_bab` INT UNSIGNED DEFAULT 1,
                `nama_bab` VARCHAR(180) NOT NULL,
                `atp_semester` VARCHAR(20) DEFAULT 'Ganjil',
                `atp_pekan` INT UNSIGNED DEFAULT NULL,
                `atp_kata_kunci` VARCHAR(220) DEFAULT NULL,
                `atp_alur_cp` TEXT DEFAULT NULL,
                `atp_profil_pancasila` TEXT DEFAULT NULL,
                `atp_glosarium` TEXT DEFAULT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_bab_kmp` (`id_kelas_mata_pelajaran`),
                KEY `idx_bab_cp` (`id_cp`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Pastikan kolom pengaturan ATP khusus pada bab_materi tersedia (terpisah dari modul_ajar)
        $babCols = $pdo->query("SHOW COLUMNS FROM bab_materi")->fetchAll(PDO::FETCH_COLUMN);
        $babAdditions = [
            'atp_semester'         => "VARCHAR(20) DEFAULT 'Ganjil'",
            'atp_pekan'            => "INT UNSIGNED DEFAULT NULL",
            'atp_kata_kunci'       => "VARCHAR(220) DEFAULT NULL",
            'atp_alur_cp'          => "TEXT DEFAULT NULL",
            'atp_profil_pancasila' => "TEXT DEFAULT NULL",
            'atp_glosarium'        => "TEXT DEFAULT NULL",
        ];
        foreach ($babAdditions as $bCol => $bDef) {
            if (!in_array($bCol, $babCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE `bab_materi` ADD COLUMN `{$bCol}` {$bDef}");
                } catch (Exception $eBCol) {}
            }
        }

        // Tabel Pengaturan Dokumen ATP per Kelas & Mata Pelajaran (terpisah dari Modul Ajar)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `atp_settings` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `id_kelas_mata_pelajaran` INT UNSIGNED NOT NULL,
                `tahun_penyusunan` VARCHAR(40) DEFAULT NULL,
                `jenjang_sekolah` VARCHAR(60) DEFAULT NULL,
                `nomor_cp` VARCHAR(120) DEFAULT 'Nomor : 32 Tahun 2024',
                `cp_umum_fase` TEXT DEFAULT NULL,
                `jp_per_pekan` INT UNSIGNED DEFAULT 3,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_atp_set_kmp` (`id_kelas_mata_pelajaran`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Tabel Pertemuan dalam 1 Modul Ajar (1 Modul Ajar -> Banyak Pertemuan; 1 Pertemuan -> Banyak TP Checklist)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `modul_ajar_pertemuan` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `id_modul_ajar` INT UNSIGNED NOT NULL,
                `urutan` INT UNSIGNED DEFAULT 1,
                `pertemuan_ke` INT UNSIGNED DEFAULT 1,
                `id_jadwal_pelajaran` INT UNSIGNED DEFAULT NULL,
                `id_prosem_detail` INT UNSIGNED DEFAULT NULL,
                `tanggal` DATE DEFAULT NULL,
                `jam_mulai` VARCHAR(10) DEFAULT NULL,
                `jam_selesai` VARCHAR(10) DEFAULT NULL,
                `alokasi_per_jp` INT DEFAULT 45,
                `jumlah_jp` INT DEFAULT 2,
                `durasi_pembukaan` INT DEFAULT 15,
                `durasi_inti` INT DEFAULT 60,
                `durasi_penutup` INT DEFAULT 15,
                `tp_ids_json` TEXT DEFAULT NULL,
                `tp_custom` TEXT DEFAULT NULL,
                `atp_custom` TEXT DEFAULT NULL,
                `itp_custom` TEXT DEFAULT NULL,
                `model_ids_json` TEXT DEFAULT NULL,
                `metode_ids_json` TEXT DEFAULT NULL,
                `kegiatan_pendahuluan` LONGTEXT DEFAULT NULL,
                `kegiatan_inti` LONGTEXT DEFAULT NULL,
                `kegiatan_penutup` LONGTEXT DEFAULT NULL,
                `status_pembukaan` VARCHAR(20) DEFAULT 'belum',
                `status_inti` VARCHAR(20) DEFAULT 'belum',
                `status_penutup` VARCHAR(20) DEFAULT 'belum',
                `catatan_pembukaan` TEXT DEFAULT NULL,
                `catatan_inti` TEXT DEFAULT NULL,
                `catatan_penutup` TEXT DEFAULT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_map_modul` (`id_modul_ajar`),
                KEY `idx_map_pert` (`id_modul_ajar`, `pertemuan_ke`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Tambahkan kolom id_bab pada tabel tp agar 1 Bab / Lingkup Materi bisa menaungi banyak TP
        $tpCols = $pdo->query("SHOW COLUMNS FROM tp")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('id_bab', $tpCols, true)) {
            try {
                $pdo->exec("ALTER TABLE `tp` ADD COLUMN `id_bab` INT UNSIGNED DEFAULT NULL AFTER `id_cp`");
                $pdo->exec("ALTER TABLE `tp` ADD INDEX `idx_tp_bab` (`id_bab`)");
            } catch (Exception $eTpCol) {}
        }

        // Auto-backfill id_bab untuk TP lama yang sudah punya materi_pokok
        $orphanTps = $pdo->query("
            SELECT t.id, t.id_cp, t.materi_pokok, c.id_kelas_mata_pelajaran
            FROM tp t
            JOIN cp c ON t.id_cp = c.id
            WHERE (t.id_bab IS NULL OR t.id_bab = 0)
              AND t.materi_pokok IS NOT NULL
              AND TRIM(t.materi_pokok) != ''
            LIMIT 300
        ")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($orphanTps as $ot) {
            $babRes = resolveOrCreateBab($pdo, (int)$ot['id_kelas_mata_pelajaran'], (int)$ot['id_cp'], (string)$ot['materi_pokok']);
            if ($babRes['id'] > 0) {
                $pdo->prepare("UPDATE tp SET id_bab = ? WHERE id = ?")->execute([$babRes['id'], (int)$ot['id']]);
            }
        }

        // Auto-backfill id_bab & nama_bab pada modul_ajar lama dari TP terkait
        try {
            $pdo->exec("
                UPDATE modul_ajar ma
                JOIN tp t ON ma.id_tp = t.id
                LEFT JOIN bab_materi b ON t.id_bab = b.id
                SET ma.id_bab = COALESCE(ma.id_bab, t.id_bab),
                    ma.nama_bab = CASE
                        WHEN ma.nama_bab IS NULL OR TRIM(ma.nama_bab) = ''
                        THEN COALESCE(NULLIF(TRIM(b.nama_bab), ''), NULLIF(TRIM(t.materi_pokok), ''), ma.nama_bab)
                        ELSE ma.nama_bab
                    END
                WHERE (ma.id_bab IS NULL OR ma.id_bab = 0 OR ma.nama_bab IS NULL OR TRIM(ma.nama_bab) = '')
                  AND (t.id_bab IS NOT NULL OR (t.materi_pokok IS NOT NULL AND TRIM(t.materi_pokok) != ''))
            ");
        } catch (Exception $eSyncMa) {}
        @file_put_contents($flagFile, date('c'));
    } catch (Exception $e) {}
}

/**
 * Helper: Cari atau buat entri Bab / Lingkup Materi pada tabel bab_materi
 * agar 1 Bab menaungi banyak TP secara terstruktur di DB.
 */
function resolveOrCreateBab($pdo, $idKmp, $idCp, $namaBabRaw) {
    $namaBab = trim(preg_replace('/\s+/', ' ', (string)$namaBabRaw));
    $idKmp = (int)$idKmp;
    $idCp = (int)$idCp ?: null;
    if ($idKmp <= 0 || $namaBab === '') {
        return ['id' => 0, 'nama_bab' => $namaBab];
    }

    try {
        $chk = $pdo->prepare("SELECT id, nama_bab FROM bab_materi WHERE id_kelas_mata_pelajaran = ? AND LOWER(TRIM(nama_bab)) = LOWER(?) LIMIT 1");
        $chk->execute([$idKmp, $namaBab]);
        $found = $chk->fetch(PDO::FETCH_ASSOC);
        if ($found) {
            return ['id' => (int)$found['id'], 'nama_bab' => (string)$found['nama_bab']];
        }

        $numStmt = $pdo->prepare("SELECT COALESCE(MAX(nomor_bab), 0) + 1 FROM bab_materi WHERE id_kelas_mata_pelajaran = ?");
        $numStmt->execute([$idKmp]);
        $nextNo = max(1, (int)$numStmt->fetchColumn());

        $ins = $pdo->prepare("INSERT INTO bab_materi (id_kelas_mata_pelajaran, id_cp, nomor_bab, nama_bab) VALUES (?, ?, ?, ?)");
        $ins->execute([$idKmp, $idCp, $nextNo, $namaBab]);
        return ['id' => (int)$pdo->lastInsertId(), 'nama_bab' => $namaBab];
    } catch (Exception $e) {
        return ['id' => 0, 'nama_bab' => $namaBab];
    }
}

// Jalankan pengecekan skema saat halaman dimuat atau saat aksi terkait Bab/TP/ATP/Modul dijalankan
if (!isset($_GET['api']) || $_GET['api'] != '1' || in_array(($_GET['action'] ?? $_POST['action'] ?? ''), ['create_modul', 'update_modul', 'save_modul', 'save_modul_draft', 'bootstrap', 'list_modul', 'get_bab_detail', 'list_tp', 'save_tp', 'get_atp_settings', 'save_atp_settings'], true)) {
    ensureModulAjarSchema($pdo);
}

/* ==============================================================================
 * HELPERS: FASE, GRADE, AUTO TITLE, JSON, MULTI-UPLOAD, SCOPE, PLANNING SLOTS
 * ============================================================================== */
function detectFaseFromKelas($namaKelas) {
    return ilmuna_detect_fase((string)$namaKelas, 'Fase E');
}

function detectGradeLabel($namaKelas) {
    $info = ilmuna_detect_fase_info((string)$namaKelas);
    return $info['grade'] ?? 'Lainnya';
}

function maSafeTruncate($str, $maxLen) {
    $s = (string)$str;
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($s, 'UTF-8') > $maxLen ? (mb_substr($s, 0, max(1, $maxLen - 3), 'UTF-8') . '...') : $s;
    }
    return strlen($s) > $maxLen ? (substr($s, 0, max(1, $maxLen - 3)) . '...') : $s;
}

function formatPertemuanRangeLabel(array $nums) {
    $clean = array_values(array_unique(array_filter(array_map('intval', $nums), function ($n) { return $n > 0; })));
    if (empty($clean)) return 'Pertemuan ke-1';
    sort($clean);
    if (count($clean) === 1) return 'Pertemuan ke-' . $clean[0];
    $isContiguous = true;
    for ($i = 1; $i < count($clean); $i++) {
        if ($clean[$i] !== $clean[$i - 1] + 1) {
            $isContiguous = false;
            break;
        }
    }
    if ($isContiguous) {
        return 'Pertemuan ' . $clean[0] . '–' . $clean[count($clean) - 1];
    }
    return 'Pertemuan ' . implode(', ', $clean);
}

function generateAutoModulTitle($pdo, $pertemuanKe, $cpIds = [], $tpIds = [], $tpCustom = '', $pertemuanNumbers = []) {
    $pertKe = max(1, (int)$pertemuanKe);
    $cpLabels = [];
    $cleanCpIds = array_values(array_unique(array_filter(array_map('intval', (array)$cpIds))));
    if (!empty($cleanCpIds)) {
        $in = implode(',', array_fill(0, count($cleanCpIds), '?'));
        $s = $pdo->prepare("SELECT c.id, c.cp, e.nama_elemen FROM cp c LEFT JOIN elemen e ON c.id_elemen = e.id WHERE c.id IN ($in) ORDER BY c.id ASC");
        $s->execute($cleanCpIds);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $lbl = trim((string)($r['nama_elemen'] ?? ''));
            if ($lbl === '') {
                $rawCp = preg_replace('/\s+/', ' ', trim((string)($r['cp'] ?? '')));
                $lbl = maSafeTruncate($rawCp, 45);
            }
            if ($lbl !== '' && !in_array($lbl, $cpLabels, true)) {
                $cpLabels[] = $lbl;
            }
        }
    }

    $tpLabels = [];
    $cleanTpIds = array_values(array_unique(array_filter(array_map('intval', (array)$tpIds))));
    if (!empty($cleanTpIds)) {
        $in = implode(',', array_fill(0, count($cleanTpIds), '?'));
        $s = $pdo->prepare("SELECT id, kode_tp, materi_pokok, tp FROM tp WHERE id IN ($in) ORDER BY id ASC");
        $s->execute($cleanTpIds);
        $tpRows = $s->fetchAll(PDO::FETCH_ASSOC);
        if (count($tpRows) === 1) {
            $r = $tpRows[0];
            $kode = trim((string)($r['kode_tp'] ?? ''));
            $materi = trim((string)($r['materi_pokok'] ?? ''));
            if ($kode !== '' && $materi !== '') $lbl = 'TP ' . $kode . ' (' . $materi . ')';
            elseif ($materi !== '') $lbl = $materi;
            elseif ($kode !== '') $lbl = 'TP ' . $kode;
            else $lbl = maSafeTruncate(preg_replace('/\s+/', ' ', trim((string)($r['tp'] ?? ''))), 55);
            if ($lbl !== '') $tpLabels[] = $lbl;
        } else {
            $kodes = [];
            $materis = [];
            foreach ($tpRows as $r) {
                $k = trim((string)($r['kode_tp'] ?? ''));
                $mat = trim((string)($r['materi_pokok'] ?? ''));
                if ($k !== '' && !in_array($k, $kodes, true)) $kodes[] = $k;
                if ($mat !== '' && !in_array($mat, $materis, true)) $materis[] = $mat;
            }
            $kStr = !empty($kodes) ? ('TP ' . implode(', ', array_slice($kodes, 0, 4)) . (count($kodes) > 4 ? ' +' . (count($kodes) - 4) : '')) : (count($tpRows) . ' TP');
            $mStr = !empty($materis) ? (' (' . maSafeTruncate($materis[0], 45) . ')') : '';
            $tpLabels[] = $kStr . $mStr;
        }
    } elseif (trim((string)$tpCustom) !== '') {
        $firstLine = trim(strtok((string)$tpCustom, "\r\n"));
        $firstLine = preg_replace('/\s+/', ' ', $firstLine);
        if ($firstLine !== '') {
            $tpLabels[] = maSafeTruncate($firstLine, 60);
        }
    }

    $cleanNums = array_values(array_unique(array_filter(array_map('intval', (array)$pertemuanNumbers))));
    if (count($cleanNums) > 1) {
        $pertPrefix = 'Modul ' . formatPertemuanRangeLabel($cleanNums);
    } else {
        $pertPrefix = 'Modul Pertemuan ' . ($cleanNums[0] ?? $pertKe);
    }

    $parts = [$pertPrefix];
    if (!empty($cpLabels)) $parts[] = implode(', ', $cpLabels);
    if (!empty($tpLabels)) $parts[] = implode(', ', $tpLabels);
    $title = implode(' - ', $parts);
    return maSafeTruncate($title, 245);
}

function parseJsonIdArray($raw, $fallbackSingleId = null) {
    $out = [];
    if (is_array($raw)) {
        $arr = $raw;
    } elseif (is_string($raw) && trim($raw) !== '') {
        $dec = json_decode($raw, true);
        $arr = is_array($dec) ? $dec : explode(',', $raw);
    } else {
        $arr = [];
    }
    foreach ($arr as $v) {
        $iv = (int)$v;
        if ($iv > 0 && !in_array($iv, $out, true)) $out[] = $iv;
    }
    if (empty($out) && $fallbackSingleId && (int)$fallbackSingleId > 0) {
        $out[] = (int)$fallbackSingleId;
    }
    return $out;
}

function resolveAttachmentFullUrl($item) {
    if (!empty($item['url']) && preg_match('#^https?://#i', (string)$item['url'])) {
        return trim((string)$item['url']);
    }
    $fp = trim((string)($item['file_path'] ?? ''));
    if ($fp === '') return '';
    if (preg_match('#^https?://#i', $fp)) return $fp;
    return rtrim(BASE_URL, '/') . '/' . ltrim($fp, '/');
}

function parseLampiranList($row) {
    $items = [];
    if (!empty($row['lampiran_json'])) {
        $dec = json_decode($row['lampiran_json'], true);
        if (is_array($dec)) {
            foreach ($dec as $f) {
                if (!empty($f['file_path']) || !empty($f['url'])) {
                    $f['url'] = resolveAttachmentFullUrl($f);
                    $items[] = $f;
                }
            }
        }
    }
    if (empty($items) && !empty($row['file_lampiran'])) {
        $fp = (string)$row['file_lampiran'];
        $item = [
            'id'          => 'legacy_' . md5($fp),
            'file_name'   => basename($fp),
            'file_path'   => $fp,
            'file_size'   => 0,
            'uploaded_at' => $row['created_at'] ?? date('Y-m-d H:i:s'),
        ];
        $item['url'] = resolveAttachmentFullUrl($item);
        $items[] = $item;
    }
    return $items;
}

/**
 * Scope KMP Ketat + Smart Auto-Heal:
 * - GURU  : Mata pelajaran & rombel yang ia ampu via:
 *           (1) `kmp.id_guru_mata_pelajaran -> gmp.id_guru`,
 *           (2) `kmp.id_guru_mata_pelajaran IS NULL` pada mapel yang ia ampu di `guru_mata_pelajaran`,
 *           (3) `jadwal_mingguan.id_guru`, atau (4) `modul_ajar.id_guru`.
 *           Mendukung multi-profil `$guruIdsLogged` & otomatis backfill KMP guru tunggal.
 * - ADMIN : Seluruh mata pelajaran & rombel untuk monitoring & pengelolaan CP.
 */
function getAccessibleKmpRows($pdo, $activeRole, $idGuruLogged, $guruIdsLogged = [], $idUserLogged = 0, $namaGuruLogged = '') {
    $baseSql = "
        SELECT kmp.id AS id_kmp,
               kmp.id_kelas,
               kmp.id_mata_pelajaran,
               kmp.id_guru_mata_pelajaran,
               kmp.kode_kelas_mapel,
               k.nama_kelas,
               k.kode_kelas,
               k.tahun_pelajaran AS kelas_tahun,
               mp.nama_mata_pelajaran,
               mp.kode_mapel,
               mp.kktp,
               mp.tahun_pelajaran AS mapel_tahun,
               mp.semester AS mapel_semester,
               COALESCE(g.id, 0) AS id_guru,
               COALESCE(g.nama_guru, 'Belum Ditentukan') AS nama_guru,
               COALESCE(g.nip, '') AS nip_guru
        FROM kelas_mata_pelajaran kmp
        JOIN kelas k ON kmp.id_kelas = k.id
        JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
        LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
        LEFT JOIN guru g ON gmp.id_guru = g.id
    ";

    $rows = [];
    if ($activeRole === 'guru') {
        $effectiveGuruIds = !empty($guruIdsLogged)
            ? array_values(array_unique(array_filter(array_map('intval', (array)$guruIdsLogged))))
            : ($idGuruLogged > 0 ? [(int)$idGuruLogged] : []);
        $accessibleIds = ilmuna_get_guru_accessible_kmp_ids($pdo, $effectiveGuruIds, (int)$idUserLogged);
        if (empty($accessibleIds)) {
            return [];
        }
        $in = implode(',', array_fill(0, count($accessibleIds), '?'));
        $stmt = $pdo->prepare($baseSql . " WHERE kmp.id IN ($in) ORDER BY mp.nama_mata_pelajaran ASC, k.nama_kelas ASC");
        $stmt->execute($accessibleIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        if (!function_exists('ilmuna_sync_kmp_guru_assignments')) {
            $syncPath = __DIR__ . '/../../includes/mapel-sync-helper.php';
            if (file_exists($syncPath)) require_once $syncPath;
        }
        if (function_exists('ilmuna_sync_mapel_to_mata_pelajaran')) {
            try { ilmuna_sync_mapel_to_mata_pelajaran($pdo); } catch (Throwable $ignore) {}
        }
        if (function_exists('ilmuna_sync_kmp_guru_assignments')) {
            try { ilmuna_sync_kmp_guru_assignments($pdo); } catch (Throwable $ignore) {}
        }
        $rows = $pdo->query($baseSql . " ORDER BY mp.nama_mata_pelajaran ASC, k.nama_kelas ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    foreach ($rows as &$r) {
        $r['id_kmp'] = (int)$r['id_kmp'];
        $r['id_kelas'] = (int)$r['id_kelas'];
        $r['id_mata_pelajaran'] = (int)$r['id_mata_pelajaran'];
        $r['id_guru'] = (int)$r['id_guru'];
        if ($activeRole === 'guru' && $r['id_guru'] <= 0 && $idGuruLogged > 0) {
            $r['id_guru'] = (int)$idGuruLogged;
            if ($namaGuruLogged !== '' && ($r['nama_guru'] === '' || $r['nama_guru'] === 'Belum Ditentukan')) {
                $r['nama_guru'] = $namaGuruLogged;
            }
        }
        $r['fase'] = detectFaseFromKelas($r['nama_kelas']);
        $r['grade_label'] = detectGradeLabel($r['nama_kelas']);
        $r['tahun_pelajaran'] = $r['kelas_tahun'] ?: ($r['mapel_tahun'] ?: '2026/2027');
    }
    unset($r);
    return $rows;
}

function getAllowedKmpIdSet($pdo, $activeRole, $idGuruLogged, $guruIdsLogged = [], $idUserLogged = 0) {
    $rows = getAccessibleKmpRows($pdo, $activeRole, $idGuruLogged, $guruIdsLogged, $idUserLogged);
    $ids = [];
    foreach ($rows as $r) $ids[] = (int)$r['id_kmp'];
    return $ids;
}

/**
 * Multi-File Upload Handler (Mendukung 1 atau Banyak Lampiran Sekaligus)
 */
function handleModulMultiFileUpload($fileBag) {
    if (empty($fileBag) || !isset($fileBag['name'])) return [];

    $normalized = [];
    if (is_array($fileBag['name'])) {
        $count = count($fileBag['name']);
        for ($i = 0; $i < $count; $i++) {
            $normalized[] = [
                'name'     => $fileBag['name'][$i] ?? '',
                'tmp_name' => $fileBag['tmp_name'][$i] ?? '',
                'error'    => $fileBag['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $fileBag['size'][$i] ?? 0,
            ];
        }
    } else {
        $normalized[] = $fileBag;
    }

    $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp', 'zip', 'rar'];
    $maxBytes = 15 * 1024 * 1024;
    $uploadDir = BASE_PATH . '/uploads/modul_ajar';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    $saved = [];
    foreach ($normalized as $fileInfo) {
        if (!isset($fileInfo['error']) || $fileInfo['error'] === UPLOAD_ERR_NO_FILE) continue;
        if ($fileInfo['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Gagal mengunggah berkas "' . basename((string)$fileInfo['name']) . '" (kode error: ' . $fileInfo['error'] . ').');
        }
        if ((int)$fileInfo['size'] > $maxBytes) {
            throw new Exception('Ukuran berkas "' . basename((string)$fileInfo['name']) . '" melebihi batas maksimal 15 MB.');
        }
        $origName = basename((string)$fileInfo['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            throw new Exception('Format berkas .' . $ext . ' pada "' . $origName . '" tidak didukung.');
        }
        $safeBase = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
        $safeBase = substr($safeBase, 0, 55) ?: 'lampiran';
        $newFilename = date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '_' . $safeBase . '.' . $ext;
        $destPath = $uploadDir . '/' . $newFilename;

        if (!move_uploaded_file($fileInfo['tmp_name'], $destPath)) {
            throw new Exception('Gagal menyimpan berkas "' . $origName . '" ke server.');
        }
        $relPath = 'uploads/modul_ajar/' . $newFilename;
        $saved[] = [
            'id'          => 'att_' . bin2hex(random_bytes(5)),
            'file_name'   => $origName,
            'file_path'   => $relPath,
            'url'         => rtrim(BASE_URL, '/') . '/' . $relPath,
            'file_size'   => (int)$fileInfo['size'],
            'uploaded_at' => date('Y-m-d H:i:s'),
        ];
    }
    return $saved;
}

function normalizeModulRow($pdo, $row) {
    $cpIds = parseJsonIdArray($row['cp_ids_json'] ?? null, $row['id_cp'] ?? null);
    $tpIds = parseJsonIdArray($row['tp_ids_json'] ?? null, $row['id_tp'] ?? null);
    $modelIds = parseJsonIdArray($row['model_ids_json'] ?? null, $row['id_model_pembelajaran'] ?? null);
    $metodeIds = parseJsonIdArray($row['metode_ids_json'] ?? null, $row['id_metode_pembelajaran'] ?? null);

    $alokasiPerJp = (int)($row['alokasi_per_jp'] ?? 0);
    $jumlahJp = (int)($row['jumlah_jp'] ?? 0);
    if ($alokasiPerJp <= 0 || $jumlahJp <= 0) {
        if (!empty($row['alokasi_waktu']) && preg_match('/(\d+)\s*[xX×]\s*(\d+)/', $row['alokasi_waktu'], $m)) {
            $jumlahJp = (int)$m[1];
            $alokasiPerJp = (int)$m[2];
        } else {
            $jumlahJp = $jumlahJp > 0 ? $jumlahJp : 2;
            $alokasiPerJp = $alokasiPerJp > 0 ? $alokasiPerJp : 45;
        }
    }
    $totalMenit = $alokasiPerJp * $jumlahJp;
    $durPembukaan = isset($row['durasi_pembukaan']) && (int)$row['durasi_pembukaan'] > 0 ? (int)$row['durasi_pembukaan'] : (int)round($totalMenit * 0.15);
    $durInti = isset($row['durasi_inti']) && (int)$row['durasi_inti'] > 0 ? (int)$row['durasi_inti'] : (int)round($totalMenit * 0.70);
    $durPenutup = isset($row['durasi_penutup']) && (int)$row['durasi_penutup'] > 0 ? (int)$row['durasi_penutup'] : max(5, $totalMenit - $durPembukaan - $durInti);

    $refleksiGuru = trim((string)($row['refleksi_guru'] ?? ''));
    $refleksiSiswa = trim((string)($row['refleksi_siswa'] ?? ''));
    if ($refleksiGuru === '' && $refleksiSiswa === '' && !empty($row['refleksi_guru_siswa'])) {
        $refleksiGuru = (string)$row['refleksi_guru_siswa'];
    }

    $mediaStr = trim((string)($row['media_pembelajaran'] ?? ''));
    if ($mediaStr === '' && !empty($row['sarana_prasarana'])) $mediaStr = (string)$row['sarana_prasarana'];
    $sumberStr = trim((string)($row['sumber_belajar'] ?? ''));
    if ($sumberStr === '' && !empty($row['daftar_pustaka'])) $sumberStr = (string)$row['daftar_pustaka'];

    $row['id'] = (int)$row['id'];
    $row['id_kelas_mata_pelajaran'] = (int)$row['id_kelas_mata_pelajaran'];
    $row['pertemuan_ke'] = (int)$row['pertemuan_ke'];
    $row['cp_ids'] = $cpIds;
    $row['tp_ids'] = $tpIds;
    $row['model_ids'] = $modelIds;
    $row['metode_ids'] = $metodeIds;
    $row['alokasi_per_jp'] = $alokasiPerJp;
    $row['jumlah_jp'] = $jumlahJp;
    $row['total_menit'] = $totalMenit;
    $row['durasi_pembukaan'] = $durPembukaan;
    $row['durasi_inti'] = $durInti;
    $row['durasi_penutup'] = $durPenutup;
    $row['refleksi_guru'] = $refleksiGuru;
    $row['refleksi_siswa'] = $refleksiSiswa;
    $row['media_pembelajaran'] = $mediaStr;
    $row['sumber_belajar'] = $sumberStr;
    $row['status_pembukaan'] = $row['status_pembukaan'] ?: 'belum';
    $row['status_inti'] = $row['status_inti'] ?: 'belum';
    $row['status_penutup'] = $row['status_penutup'] ?: 'belum';
    $row['meeting_status'] = $row['meeting_status'] ?: 'berjalan';
    $row['tahun_pelajaran'] = $row['tahun_pelajaran'] ?: '2026/2027';
    $row['semester'] = $row['semester'] ?: 'Ganjil';
    $row['nama_bab'] = trim((string)($row['nama_bab'] ?? ''));
    $row['lampiran'] = parseLampiranList($row);
    return $row;
}

/**
 * Helper: Parsing & normalisasi array pertemuan dalam 1 Modul Ajar.
 * Mendukung 1 modul ajar berisi >= 1 pertemuan, dan tiap pertemuan >= 1 TP (checklist).
 */
function parsePertemuanListInput($rawPertList, array $fallbackSingle = []) {
    $arr = [];
    if (is_array($rawPertList)) {
        $arr = $rawPertList;
    } elseif (is_string($rawPertList) && trim($rawPertList) !== '') {
        $dec = json_decode($rawPertList, true);
        if (is_array($dec)) $arr = $dec;
    }
    if (empty($arr) && !empty($fallbackSingle)) {
        $arr = [$fallbackSingle];
    }

    $validExec = ['belum', 'terlaksana', 'sebagian'];
    $out = [];
    foreach ($arr as $idx => $item) {
        if (!is_array($item)) continue;
        $pKe = max(1, (int)($item['pertemuan_ke'] ?? ($idx + 1)));
        $perJp = max(10, (int)($item['alokasi_per_jp'] ?? ($fallbackSingle['alokasi_per_jp'] ?? 45)));
        $jmlJp = max(1, (int)($item['jumlah_jp'] ?? ($fallbackSingle['jumlah_jp'] ?? 2)));
        $totMnt = $perJp * $jmlJp;
        $dBuka = isset($item['durasi_pembukaan']) ? max(0, (int)$item['durasi_pembukaan']) : (int)round($totMnt * 0.15);
        $dInti = isset($item['durasi_inti']) ? max(0, (int)$item['durasi_inti']) : (int)round($totMnt * 0.70);
        $dTutup = isset($item['durasi_penutup']) ? max(0, (int)$item['durasi_penutup']) : max(5, $totMnt - $dBuka - $dInti);

        $tpIds = parseJsonIdArray($item['tp_ids'] ?? ($item['tp_ids_json'] ?? []), $item['id_tp'] ?? null);
        $modelIds = parseJsonIdArray($item['model_ids'] ?? ($item['model_ids_json'] ?? []), $item['id_model_pembelajaran'] ?? null);
        $metodeIds = parseJsonIdArray($item['metode_ids'] ?? ($item['metode_ids_json'] ?? []), $item['id_metode_pembelajaran'] ?? null);

        $rawStBuka  = strtolower(trim((string)($item['status_pembukaan'] ?? 'belum')));
        $rawStInti  = strtolower(trim((string)($item['status_inti'] ?? 'belum')));
        $rawStTutup = strtolower(trim((string)($item['status_penutup'] ?? 'belum')));
        $stBuka  = in_array($rawStBuka, $validExec, true) ? $rawStBuka : 'belum';
        $stInti  = in_array($rawStInti, $validExec, true) ? $rawStInti : 'belum';
        $stTutup = in_array($rawStTutup, $validExec, true) ? $rawStTutup : 'belum';

        $out[] = [
            'id'                   => (int)($item['id'] ?? 0),
            'urutan'               => count($out) + 1,
            'pertemuan_ke'         => $pKe,
            'id_jadwal_pelajaran'  => ((int)($item['id_jadwal_pelajaran'] ?? 0)) ?: null,
            'id_prosem_detail'     => ((int)($item['id_prosem_detail'] ?? 0)) ?: null,
            'tanggal'              => trim((string)($item['tanggal'] ?? '')) ?: null,
            'jam_mulai'            => trim((string)($item['jam_mulai'] ?? '')) ?: null,
            'jam_selesai'          => trim((string)($item['jam_selesai'] ?? '')) ?: null,
            'alokasi_per_jp'       => $perJp,
            'jumlah_jp'            => $jmlJp,
            'total_menit'          => $totMnt,
            'durasi_pembukaan'     => $dBuka,
            'durasi_inti'          => $dInti,
            'durasi_penutup'       => $dTutup,
            'tp_ids'               => $tpIds,
            'tp_custom'            => trim((string)($item['tp_custom'] ?? '')),
            'atp_custom'           => trim((string)($item['atp_custom'] ?? '')),
            'itp_custom'           => trim((string)($item['itp_custom'] ?? '')),
            'model_ids'            => $modelIds,
            'metode_ids'           => $metodeIds,
            'kegiatan_pendahuluan' => trim((string)($item['kegiatan_pendahuluan'] ?? '')),
            'kegiatan_inti'        => trim((string)($item['kegiatan_inti'] ?? '')),
            'kegiatan_penutup'     => trim((string)($item['kegiatan_penutup'] ?? '')),
            'status_pembukaan'     => $stBuka,
            'status_inti'          => $stInti,
            'status_penutup'       => $stTutup,
            'catatan_pembukaan'    => trim((string)($item['catatan_pembukaan'] ?? '')),
            'catatan_inti'         => trim((string)($item['catatan_inti'] ?? '')),
            'catatan_penutup'      => trim((string)($item['catatan_penutup'] ?? '')),
        ];
    }
    return $out;
}

/**
 * Helper: Simpan seluruh daftar pertemuan ke tabel modul_ajar_pertemuan dan sinkron jadwal_pelajaran.
 */
function saveModulPertemuanRows($pdo, $idModul, array $pertList) {
    $idModul = (int)$idModul;
    if ($idModul <= 0) return;

    try {
        $pdo->prepare("DELETE FROM modul_ajar_pertemuan WHERE id_modul_ajar = ?")->execute([$idModul]);
        $ins = $pdo->prepare("
            INSERT INTO modul_ajar_pertemuan (
                id_modul_ajar, urutan, pertemuan_ke, id_jadwal_pelajaran, id_prosem_detail,
                tanggal, jam_mulai, jam_selesai,
                alokasi_per_jp, jumlah_jp, durasi_pembukaan, durasi_inti, durasi_penutup,
                tp_ids_json, tp_custom, atp_custom, itp_custom,
                model_ids_json, metode_ids_json,
                kegiatan_pendahuluan, kegiatan_inti, kegiatan_penutup,
                status_pembukaan, status_inti, status_penutup,
                catatan_pembukaan, catatan_inti, catatan_penutup
            ) VALUES (
                ?, ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?
            )
        ");
        foreach ($pertList as $idx => $pt) {
            $ins->execute([
                $idModul,
                $idx + 1,
                max(1, (int)$pt['pertemuan_ke']),
                !empty($pt['id_jadwal_pelajaran']) ? (int)$pt['id_jadwal_pelajaran'] : null,
                !empty($pt['id_prosem_detail']) ? (int)$pt['id_prosem_detail'] : null,
                $pt['tanggal'] ?: null,
                $pt['jam_mulai'] ?: null,
                $pt['jam_selesai'] ?: null,
                (int)$pt['alokasi_per_jp'],
                (int)$pt['jumlah_jp'],
                (int)$pt['durasi_pembukaan'],
                (int)$pt['durasi_inti'],
                (int)$pt['durasi_penutup'],
                json_encode(array_values($pt['tp_ids'] ?? [])),
                (string)($pt['tp_custom'] ?? ''),
                (string)($pt['atp_custom'] ?? ''),
                (string)($pt['itp_custom'] ?? ''),
                json_encode(array_values($pt['model_ids'] ?? [])),
                json_encode(array_values($pt['metode_ids'] ?? [])),
                (string)($pt['kegiatan_pendahuluan'] ?? ''),
                (string)($pt['kegiatan_inti'] ?? ''),
                (string)($pt['kegiatan_penutup'] ?? ''),
                (string)($pt['status_pembukaan'] ?? 'belum'),
                (string)($pt['status_inti'] ?? 'belum'),
                (string)($pt['status_penutup'] ?? 'belum'),
                (string)($pt['catatan_pembukaan'] ?? ''),
                (string)($pt['catatan_inti'] ?? ''),
                (string)($pt['catatan_penutup'] ?? ''),
            ]);
            if (!empty($pt['id_jadwal_pelajaran'])) {
                $pdo->prepare("UPDATE jadwal_pelajaran SET id_modul_ajar = ? WHERE id = ?")->execute([$idModul, (int)$pt['id_jadwal_pelajaran']]);
            }
            if (!empty($pt['id_prosem_detail'])) {
                $pdo->prepare("UPDATE prosem_detail SET id_modul_ajar = COALESCE(id_modul_ajar, ?) WHERE id = ?")->execute([$idModul, (int)$pt['id_prosem_detail']]);
            }
        }
    } catch (Exception $eSavePt) {}
}

/**
 * Helper: Lampirkan pertemuan_list ke tiap modul ajar (otomatis backward-compatible untuk data lama).
 */
function attachPertemuanListToModuls($pdo, array &$modulList) {
    if (empty($modulList)) return;

    $ids = [];
    foreach ($modulList as $m) {
        if (!empty($m['id'])) $ids[] = (int)$m['id'];
    }
    $byModul = [];
    if (!empty($ids)) {
        $in = implode(',', array_unique($ids));
        try {
            $rows = $pdo->query("
                SELECT * FROM modul_ajar_pertemuan
                WHERE id_modul_ajar IN ($in)
                ORDER BY id_modul_ajar ASC, urutan ASC, pertemuan_ke ASC, id ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $mid = (int)$r['id_modul_ajar'];
                $perJp = max(10, (int)($r['alokasi_per_jp'] ?: 45));
                $jmlJp = max(1, (int)($r['jumlah_jp'] ?: 2));
                $totMnt = $perJp * $jmlJp;
                $byModul[$mid][] = [
                    'id'                   => (int)$r['id'],
                    'urutan'               => (int)($r['urutan'] ?: 1),
                    'pertemuan_ke'         => max(1, (int)($r['pertemuan_ke'] ?: 1)),
                    'id_jadwal_pelajaran'  => !empty($r['id_jadwal_pelajaran']) ? (int)$r['id_jadwal_pelajaran'] : null,
                    'id_prosem_detail'     => !empty($r['id_prosem_detail']) ? (int)$r['id_prosem_detail'] : null,
                    'tanggal'              => $r['tanggal'] ?: null,
                    'jam_mulai'            => $r['jam_mulai'] ?: null,
                    'jam_selesai'          => $r['jam_selesai'] ?: null,
                    'alokasi_per_jp'       => $perJp,
                    'jumlah_jp'            => $jmlJp,
                    'total_menit'          => $totMnt,
                    'durasi_pembukaan'     => (int)($r['durasi_pembukaan'] ?? round($totMnt * 0.15)),
                    'durasi_inti'          => (int)($r['durasi_inti'] ?? round($totMnt * 0.70)),
                    'durasi_penutup'       => (int)($r['durasi_penutup'] ?? max(5, $totMnt - round($totMnt * 0.15) - round($totMnt * 0.70))),
                    'tp_ids'               => parseJsonIdArray($r['tp_ids_json'] ?? null),
                    'tp_custom'            => trim((string)($r['tp_custom'] ?? '')),
                    'atp_custom'           => trim((string)($r['atp_custom'] ?? '')),
                    'itp_custom'           => trim((string)($r['itp_custom'] ?? '')),
                    'model_ids'            => parseJsonIdArray($r['model_ids_json'] ?? null),
                    'metode_ids'           => parseJsonIdArray($r['metode_ids_json'] ?? null),
                    'kegiatan_pendahuluan' => (string)($r['kegiatan_pendahuluan'] ?? ''),
                    'kegiatan_inti'        => (string)($r['kegiatan_inti'] ?? ''),
                    'kegiatan_penutup'     => (string)($r['kegiatan_penutup'] ?? ''),
                    'status_pembukaan'     => $r['status_pembukaan'] ?: 'belum',
                    'status_inti'          => $r['status_inti'] ?: 'belum',
                    'status_penutup'       => $r['status_penutup'] ?: 'belum',
                    'catatan_pembukaan'    => (string)($r['catatan_pembukaan'] ?? ''),
                    'catatan_inti'         => (string)($r['catatan_inti'] ?? ''),
                    'catatan_penutup'      => (string)($r['catatan_penutup'] ?? ''),
                ];
            }
        } catch (Exception $eLoadPt) {}
    }

    foreach ($modulList as &$m) {
        $mid = (int)$m['id'];
        if (!empty($byModul[$mid])) {
            $pList = $byModul[$mid];
        } else {
            // Sintesis otomatis 1 pertemuan dari kolom modul_ajar lama (100% kompatibel!)
            $pList = [[
                'id'                   => 0,
                'urutan'               => 1,
                'pertemuan_ke'         => max(1, (int)($m['pertemuan_ke'] ?? 1)),
                'id_jadwal_pelajaran'  => !empty($m['id_jadwal_pelajaran']) ? (int)$m['id_jadwal_pelajaran'] : null,
                'id_prosem_detail'     => !empty($m['id_prosem_detail']) ? (int)$m['id_prosem_detail'] : null,
                'tanggal'              => $m['tanggal'] ?? null,
                'jam_mulai'            => $m['jam_mulai'] ?? null,
                'jam_selesai'          => $m['jam_selesai'] ?? null,
                'alokasi_per_jp'       => (int)($m['alokasi_per_jp'] ?? 45),
                'jumlah_jp'            => (int)($m['jumlah_jp'] ?? 2),
                'total_menit'          => (int)($m['total_menit'] ?? 90),
                'durasi_pembukaan'     => (int)($m['durasi_pembukaan'] ?? 15),
                'durasi_inti'          => (int)($m['durasi_inti'] ?? 60),
                'durasi_penutup'       => (int)($m['durasi_penutup'] ?? 15),
                'tp_ids'               => $m['tp_ids'] ?? [],
                'tp_custom'            => (string)($m['tp_custom'] ?? ''),
                'atp_custom'           => (string)($m['atp_custom'] ?? ''),
                'itp_custom'           => (string)($m['itp_custom'] ?? ''),
                'model_ids'            => $m['model_ids'] ?? [],
                'metode_ids'           => $m['metode_ids'] ?? [],
                'kegiatan_pendahuluan' => (string)($m['kegiatan_pendahuluan'] ?? ''),
                'kegiatan_inti'        => (string)($m['kegiatan_inti'] ?? ''),
                'kegiatan_penutup'     => (string)($m['kegiatan_penutup'] ?? ''),
                'status_pembukaan'     => $m['status_pembukaan'] ?? 'belum',
                'status_inti'          => $m['status_inti'] ?? 'belum',
                'status_penutup'       => $m['status_penutup'] ?? 'belum',
                'catatan_pembukaan'    => (string)($m['catatan_pembukaan'] ?? ''),
                'catatan_inti'         => (string)($m['catatan_inti'] ?? ''),
                'catatan_penutup'      => (string)($m['catatan_penutup'] ?? ''),
            ]];
        }

        $pNums = [];
        $unionTp = [];
        $unionModel = [];
        $unionMetode = [];
        $sumJp = 0;
        $sumMnt = 0;
        foreach ($pList as $pt) {
            $pNums[] = (int)$pt['pertemuan_ke'];
            $sumJp += (int)$pt['jumlah_jp'];
            $sumMnt += (int)$pt['total_menit'];
            foreach (($pt['tp_ids'] ?? []) as $tid) { if ($tid > 0 && !in_array($tid, $unionTp, true)) $unionTp[] = (int)$tid; }
            foreach (($pt['model_ids'] ?? []) as $mdid) { if ($mdid > 0 && !in_array($mdid, $unionModel, true)) $unionModel[] = (int)$mdid; }
            foreach (($pt['metode_ids'] ?? []) as $mtid) { if ($mtid > 0 && !in_array($mtid, $unionMetode, true)) $unionMetode[] = (int)$mtid; }
        }

        $m['pertemuan_list'] = $pList;
        $m['jumlah_pertemuan'] = count($pList);
        $m['pertemuan_numbers'] = $pNums;
        $m['pertemuan_label'] = formatPertemuanRangeLabel($pNums);
        $m['total_jp_all'] = $sumJp;
        $m['total_menit_all'] = $sumMnt;
        if (!empty($unionTp)) $m['tp_ids'] = $unionTp;
        if (!empty($unionModel)) $m['model_ids'] = $unionModel;
        if (!empty($unionMetode)) $m['metode_ids'] = $unionMetode;
    }
    unset($m);
}

/**
 * Helper: Uraikan modul ajar multi-pertemuan menjadi daftar pertemuan datar (untuk tampilan & PDF Per Bab).
 */
function flattenModulsToMeetings(array $modulList) {
    $flat = [];
    foreach ($modulList as $fm) {
        $pList = (!empty($fm['pertemuan_list']) && is_array($fm['pertemuan_list'])) ? $fm['pertemuan_list'] : [null];
        foreach ($pList as $pIdx => $pt) {
            if (!$pt) {
                $flat[] = $fm;
                continue;
            }
            $entry = $fm;
            $entry['pertemuan_ke'] = (int)$pt['pertemuan_ke'];
            $entry['tanggal'] = $pt['tanggal'] ?? ($fm['tanggal'] ?? null);
            $entry['jam_mulai'] = $pt['jam_mulai'] ?? ($fm['jam_mulai'] ?? null);
            $entry['jam_selesai'] = $pt['jam_selesai'] ?? ($fm['jam_selesai'] ?? null);
            $entry['alokasi_per_jp'] = (int)$pt['alokasi_per_jp'];
            $entry['jumlah_jp'] = (int)$pt['jumlah_jp'];
            $entry['total_menit'] = (int)$pt['total_menit'];
            $entry['durasi_pembukaan'] = (int)$pt['durasi_pembukaan'];
            $entry['durasi_inti'] = (int)$pt['durasi_inti'];
            $entry['durasi_penutup'] = (int)$pt['durasi_penutup'];
            $entry['tp_ids'] = $pt['tp_ids'] ?? ($fm['tp_ids'] ?? []);
            $entry['tp_rows_resolved'] = !empty($pt['tp_rows_resolved']) ? $pt['tp_rows_resolved'] : ($fm['tp_rows_resolved'] ?? []);
            $entry['tp_custom'] = $pt['tp_custom'] ?: ($fm['tp_custom'] ?? '');
            $entry['atp_custom'] = $pt['atp_custom'] ?: ($fm['atp_custom'] ?? '');
            $entry['itp_custom'] = $pt['itp_custom'] ?: ($fm['itp_custom'] ?? '');
            $entry['model_ids'] = $pt['model_ids'] ?? ($fm['model_ids'] ?? []);
            $entry['metode_ids'] = $pt['metode_ids'] ?? ($fm['metode_ids'] ?? []);
            $entry['model_names'] = !empty($pt['model_names']) ? $pt['model_names'] : ($fm['model_names'] ?? []);
            $entry['metode_names'] = !empty($pt['metode_names']) ? $pt['metode_names'] : ($fm['metode_names'] ?? []);
            $entry['sintaks_list'] = !empty($pt['sintaks_list']) ? $pt['sintaks_list'] : ($fm['sintaks_list'] ?? []);
            $entry['kegiatan_pendahuluan'] = $pt['kegiatan_pendahuluan'] ?: ($fm['kegiatan_pendahuluan'] ?? '');
            $entry['kegiatan_inti'] = $pt['kegiatan_inti'] ?: ($fm['kegiatan_inti'] ?? '');
            $entry['kegiatan_penutup'] = $pt['kegiatan_penutup'] ?: ($fm['kegiatan_penutup'] ?? '');
            $entry['status_pembukaan'] = $pt['status_pembukaan'] ?? ($fm['status_pembukaan'] ?? 'belum');
            $entry['status_inti'] = $pt['status_inti'] ?? ($fm['status_inti'] ?? 'belum');
            $entry['status_penutup'] = $pt['status_penutup'] ?? ($fm['status_penutup'] ?? 'belum');
            $entry['_sub_index'] = $pIdx;
            $flat[] = $entry;
        }
    }
    usort($flat, function ($a, $b) {
        $d = (int)($a['pertemuan_ke'] ?? 0) - (int)($b['pertemuan_ke'] ?? 0);
        return $d !== 0 ? $d : ((int)($a['id'] ?? 0) - (int)($b['id'] ?? 0));
    });
    return $flat;
}

/**
 * Helper: Perkaya daftar modul ajar dengan Bab otomatis (nama_bab / CP / Materi Pokok),
 * nama Model, nama Metode, serta langkah Sintaks Model Pembelajaran per pertemuan.
 */
function enrichModulRowsWithBabAndPedagogy($pdo, array &$modulList) {
    if (empty($modulList)) return;

    attachPertemuanListToModuls($pdo, $modulList);

    $allCpIds = [];
    $allTpIds = [];
    $allModelIds = [];
    $allMetodeIds = [];
    foreach ($modulList as $m) {
        foreach (($m['cp_ids'] ?? []) as $cid) $allCpIds[(int)$cid] = true;
        foreach (($m['tp_ids'] ?? []) as $tid) $allTpIds[(int)$tid] = true;
        foreach (($m['model_ids'] ?? []) as $mid) $allModelIds[(int)$mid] = true;
        foreach (($m['metode_ids'] ?? []) as $mtid) $allMetodeIds[(int)$mtid] = true;
        foreach (($m['pertemuan_list'] ?? []) as $pt) {
            foreach (($pt['tp_ids'] ?? []) as $tid) $allTpIds[(int)$tid] = true;
            foreach (($pt['model_ids'] ?? []) as $mid) $allModelIds[(int)$mid] = true;
            foreach (($pt['metode_ids'] ?? []) as $mtid) $allMetodeIds[(int)$mtid] = true;
        }
    }

    $cpMap = [];
    if (!empty($allCpIds)) {
        $in = implode(',', array_keys($allCpIds));
        foreach ($pdo->query("SELECT c.id, c.cp, e.nama_elemen, e.fase FROM cp c LEFT JOIN elemen e ON c.id_elemen = e.id WHERE c.id IN ($in)")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cpMap[(int)$r['id']] = $r;
        }
    }
    $tpMap = [];
    if (!empty($allTpIds)) {
        $in = implode(',', array_keys($allTpIds));
        foreach ($pdo->query("
            SELECT t.id, t.id_bab, t.kode_tp, t.tp, t.materi_pokok, t.alokasi_jam, b.nama_bab AS bab_nama
            FROM tp t
            LEFT JOIN bab_materi b ON t.id_bab = b.id
            WHERE t.id IN ($in)
        ")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $tpMap[(int)$r['id']] = $r;
        }
    }
    $babById = [];
    $allBabIds = [];
    foreach ($modulList as $m) {
        if (!empty($m['id_bab'])) $allBabIds[(int)$m['id_bab']] = true;
    }
    if (!empty($allBabIds)) {
        $inB = implode(',', array_keys($allBabIds));
        try {
            foreach ($pdo->query("SELECT id, nomor_bab, nama_bab FROM bab_materi WHERE id IN ($inB)")->fetchAll(PDO::FETCH_ASSOC) as $br) {
                $babById[(int)$br['id']] = $br;
            }
        } catch (Exception $eBabQ) {}
    }
    $modelMap = [];
    $modelRowMap = [];
    $sintaksByModel = [];
    if (!empty($allModelIds)) {
        $in = implode(',', array_keys($allModelIds));
        foreach ($pdo->query("SELECT id, nama_model, sintaks FROM model_pembelajaran WHERE id IN ($in)")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $mid = (int)$r['id'];
            $modelMap[$mid] = $r['nama_model'];
            $modelRowMap[$mid] = $r;
        }
        $seenSt = [];
        foreach ($pdo->query("SELECT id_model_pembelajaran, tahap_ke, nama_fase, aktivitas_guru, aktivitas_siswa FROM sintaks_model_pembelajaran WHERE id_model_pembelajaran IN ($in) ORDER BY id_model_pembelajaran ASC, tahap_ke ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $mk = (int)$sr['id_model_pembelajaran'];
            $dk = $mk . ':' . (int)$sr['tahap_ke'];
            if (isset($seenSt[$dk])) continue;
            $seenSt[$dk] = true;
            $sintaksByModel[$mk][] = $sr;
        }
    }
    $metodeMap = [];
    $metodeRowMap = [];
    if (!empty($allMetodeIds)) {
        $in = implode(',', array_keys($allMetodeIds));
        foreach ($pdo->query("SELECT id, nama_metode, deskripsi, langkah_langkah, rekomendasi_penerapan FROM metode_pembelajaran WHERE id IN ($in)")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $mtid = (int)$r['id'];
            $metodeMap[$mtid] = $r['nama_metode'];
            $metodeRowMap[$mtid] = $r;
        }
    }

    foreach ($modulList as &$m) {
        $mNames = [];
        $modelsPayload = [];
        foreach (($m['model_ids'] ?? []) as $mid) {
            $mid = (int)$mid;
            if (isset($modelMap[$mid])) {
                $mNames[] = $modelMap[$mid];
                $modelsPayload[] = [
                    'id'            => $mid,
                    'nama_model'    => $modelMap[$mid],
                    'sintaks'       => $modelRowMap[$mid]['sintaks'] ?? '',
                    'sintaks_steps' => $sintaksByModel[$mid] ?? [],
                ];
            }
        }
        $mtNames = [];
        $metodesPayload = [];
        foreach (($m['metode_ids'] ?? []) as $mtid) {
            $mtid = (int)$mtid;
            if (isset($metodeMap[$mtid])) {
                $mtNames[] = $metodeMap[$mtid];
                $metodesPayload[] = $metodeRowMap[$mtid];
            }
        }
        // Otomatis melebur (merge) seluruh Model & Metode terpilih menjadi 1 sintaks terpadu via includes/pedagogy-merger.php
        $mergedPed = function_exists('ilmuna_merge_pedagogy_sintaks')
            ? ilmuna_merge_pedagogy_sintaks($modelsPayload, $metodesPayload)
            : ['sintaks_steps' => [], 'merged_title' => ''];
        $sSteps = $mergedPed['sintaks_steps'] ?? [];
        $m['merged_pedagogy_title'] = $mergedPed['merged_title'] ?? '';

        $pCpId = !empty($m['cp_ids']) ? (int)$m['cp_ids'][0] : 0;
        $pTpId = !empty($m['tp_ids']) ? (int)$m['tp_ids'][0] : 0;
        $resolvedBabId = (int)($m['id_bab'] ?? 0);
        if ($resolvedBabId <= 0 && $pTpId > 0 && !empty($tpMap[$pTpId]['id_bab'])) {
            $resolvedBabId = (int)$tpMap[$pTpId]['id_bab'];
        }

        $babLabel = '';
        if ($pTpId > 0 && !empty($tpMap[$pTpId]['bab_nama'])) {
            $babLabel = trim((string)$tpMap[$pTpId]['bab_nama']);
        } elseif ($pTpId > 0 && !empty($tpMap[$pTpId]['materi_pokok'])) {
            $babLabel = trim((string)$tpMap[$pTpId]['materi_pokok']);
        } elseif ($resolvedBabId > 0 && !empty($babById[$resolvedBabId]['nama_bab'])) {
            $babLabel = trim((string)$babById[$resolvedBabId]['nama_bab']);
        } elseif (!empty($m['nama_bab'])) {
            $babLabel = trim((string)$m['nama_bab']);
        }

        $babKey = '';
        if ($resolvedBabId > 0 && $babLabel !== '') {
            $babKey = 'bab_id:' . $resolvedBabId;
        } elseif ($babLabel !== '') {
            $babKey = 'bab:' . strtolower(preg_replace('/\s+/', ' ', $babLabel));
        } else {
            if ($pCpId > 0 && !empty($cpMap[$pCpId]['nama_elemen'])) {
                $babLabel = 'Bab — ' . trim((string)$cpMap[$pCpId]['nama_elemen']);
                $babKey = 'cp:' . $pCpId;
            } elseif ($pCpId > 0) {
                $babLabel = 'Bab — ' . maSafeTruncate(trim((string)($cpMap[$pCpId]['cp'] ?? 'Umum')), 55);
                $babKey = 'cp:' . $pCpId;
            } else {
                $babLabel = 'Bab 1 — Umum';
                $babKey = 'bab:umum';
            }
        }

        $m['id_bab'] = $resolvedBabId > 0 ? $resolvedBabId : null;
        $m['bab_label'] = $babLabel;
        $m['bab_key'] = $babKey;
        $m['model_names'] = $mNames;
        $m['metode_names'] = $mtNames;
        $m['sintaks_list'] = $sSteps;
        $m['cp_rows_resolved'] = [];
        foreach (($m['cp_ids'] ?? []) as $cid) {
            if (isset($cpMap[(int)$cid])) $m['cp_rows_resolved'][] = $cpMap[(int)$cid];
        }
        $m['tp_rows_resolved'] = [];
        foreach (($m['tp_ids'] ?? []) as $tid) {
            if (isset($tpMap[(int)$tid])) $m['tp_rows_resolved'][] = $tpMap[(int)$tid];
        }

        // Perkaya masing-masing pertemuan dalam modul ajar (TP checklist, Model, Metode, Sintaks terpadu sendiri-sendiri!)
        if (!empty($m['pertemuan_list']) && is_array($m['pertemuan_list'])) {
            foreach ($m['pertemuan_list'] as &$pt) {
                $ptTpRows = [];
                foreach (($pt['tp_ids'] ?? []) as $tid) {
                    if (isset($tpMap[(int)$tid])) $ptTpRows[] = $tpMap[(int)$tid];
                }
                $pt['tp_rows_resolved'] = $ptTpRows;

                $ptModelNames = [];
                $ptModelsPayload = [];
                foreach (($pt['model_ids'] ?? []) as $mid) {
                    $mid = (int)$mid;
                    if (isset($modelMap[$mid])) {
                        $ptModelNames[] = $modelMap[$mid];
                        $ptModelsPayload[] = [
                            'id'            => $mid,
                            'nama_model'    => $modelMap[$mid],
                            'sintaks'       => $modelRowMap[$mid]['sintaks'] ?? '',
                            'sintaks_steps' => $sintaksByModel[$mid] ?? [],
                        ];
                    }
                }
                $ptMetodeNames = [];
                $ptMetodesPayload = [];
                foreach (($pt['metode_ids'] ?? []) as $mtid) {
                    $mtid = (int)$mtid;
                    if (isset($metodeMap[$mtid])) {
                        $ptMetodeNames[] = $metodeMap[$mtid];
                        $ptMetodesPayload[] = $metodeRowMap[$mtid];
                    }
                }
                $ptMerged = function_exists('ilmuna_merge_pedagogy_sintaks')
                    ? ilmuna_merge_pedagogy_sintaks($ptModelsPayload, $ptMetodesPayload)
                    : ['sintaks_steps' => [], 'merged_title' => ''];
                $pt['model_names'] = $ptModelNames;
                $pt['metode_names'] = $ptMetodeNames;
                $pt['sintaks_list'] = $ptMerged['sintaks_steps'] ?? [];
                $pt['merged_pedagogy_title'] = $ptMerged['merged_title'] ?? '';
            }
            unset($pt);
        }
    }
    unset($m);
}

/**
 * Helper: Konversi Nama Bulan Indonesia -> Nomor Bulan (1..12)
 */
function bulanIndoToNum($bulanNama) {
    $map = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
        'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
        'september' => 9, 'oktober' => 10, 'november' => 11, 'nopember' => 11, 'desember' => 12
    ];
    return $map[strtolower(trim((string)$bulanNama))] ?? 0;
}

function getIndoDayFromDate($ymd) {
    $days = [
        'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'
    ];
    $ts = strtotime((string)$ymd);
    return $ts ? ($days[date('l', $ts)] ?? 'Senin') : 'Senin';
}

/* ==============================================================================
 * DIRECT PDF DOWNLOAD & PRINT ROUTES (TERPUSAT DI includes/modul-ajar-pdf.php)
 * ============================================================================== */
if (isset($_GET['action']) && in_array($_GET['action'], ['print_modul', 'download_modul_pdf', 'print_laporan', 'download_laporan_pdf', 'print_bab', 'download_bab_pdf', 'print_atp', 'download_atp_pdf'], true) && empty($_GET['api'])) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    require_once BASE_PATH . '/includes/modul-ajar-pdf.php';

    if (in_array($_GET['action'], ['print_atp', 'download_atp_pdf'], true)) {
        $idKmp = (int)($_GET['id_kmp'] ?? 0);
        $allowedIds = getAllowedKmpIdSet($pdo, $activeRole, $idGuruLogged, $guruIdsLogged, $idUserLogged);
        if ($idKmp <= 0 && !empty($allowedIds)) {
            $idKmp = (int)$allowedIds[0];
        }
        if ($idKmp <= 0 || ($activeRole === 'guru' && !in_array($idKmp, $allowedIds, true))) {
            die("Anda tidak memiliki akses untuk mengunduh dokumen ATP ini.");
        }

        $stKmp = $pdo->prepare("
            SELECT kmp.id AS id_kmp, kmp.id_mata_pelajaran, k.nama_kelas, mp.nama_mata_pelajaran, mp.kode_mapel,
                   COALESCE(k.tahun_pelajaran, '2026/2027') AS tahun_pelajaran,
                   COALESCE(mp.semester, 'Ganjil') AS semester,
                   COALESCE(g.nama_guru, 'Dewan Guru') AS nama_guru_pengampu,
                   COALESCE(g.nip, '') AS nip_guru_pengampu
            FROM kelas_mata_pelajaran kmp
            JOIN kelas k ON kmp.id_kelas = k.id
            JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
            LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
            LEFT JOIN guru g ON gmp.id_guru = g.id
            WHERE kmp.id = ? LIMIT 1
        ");
        $stKmp->execute([$idKmp]);
        $kmpRow = $stKmp->fetch(PDO::FETCH_ASSOC);
        if (!$kmpRow) die("Data kelas & mata pelajaran tidak ditemukan.");
        $kmpRow['fase'] = detectFaseFromKelas($kmpRow['nama_kelas']);
        $idMapelKmp = (int)$kmpRow['id_mata_pelajaran'];

        // 1. Ambil CP per Elemen untuk KMP (atau fallback satu mapel jika CP ditautkan di rombel se-mapel)
        $cpStmt = $pdo->prepare("
            SELECT c.id, c.cp, e.nama_elemen, e.fase
            FROM cp c
            LEFT JOIN elemen e ON c.id_elemen = e.id
            JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id
            WHERE c.id_kelas_mata_pelajaran = ? OR kmp.id_mata_pelajaran = ?
            ORDER BY (c.id_kelas_mata_pelajaran = ?) DESC, e.id ASC, c.id ASC
        ");
        $cpStmt->execute([$idKmp, $idMapelKmp, $idKmp]);
        $cpRowsRaw = $cpStmt->fetchAll(PDO::FETCH_ASSOC);
        $cpRows = [];
        $seenCpElem = [];
        foreach ($cpRowsRaw as $cr) {
            $ek = strtolower(trim((string)($cr['nama_elemen'] ?: ('cp_' . $cr['id']))));
            if (isset($seenCpElem[$ek])) continue;
            $seenCpElem[$ek] = true;
            $cpRows[] = $cr;
        }

        // 2. Ambil pengaturan khusus ATP untuk KMP ini (terpisah dari Modul Ajar)
        $atpCfg = [
            'tahun_penyusunan' => $kmpRow['tahun_pelajaran'] ?: $defaultTahunAktif,
            'jenjang_sekolah'  => '',
            'nomor_cp'         => 'Nomor : 32 Tahun 2024',
            'cp_umum_fase'     => '',
            'jp_per_pekan'     => 3,
        ];
        try {
            $stCfg = $pdo->prepare("SELECT * FROM atp_settings WHERE id_kelas_mata_pelajaran = ? LIMIT 1");
            $stCfg->execute([$idKmp]);
            $cfgRow = $stCfg->fetch(PDO::FETCH_ASSOC);
            if ($cfgRow) {
                if (!empty($cfgRow['tahun_penyusunan'])) $atpCfg['tahun_penyusunan'] = (string)$cfgRow['tahun_penyusunan'];
                if (!empty($cfgRow['jenjang_sekolah'])) $atpCfg['jenjang_sekolah'] = (string)$cfgRow['jenjang_sekolah'];
                if (!empty($cfgRow['nomor_cp'])) $atpCfg['nomor_cp'] = (string)$cfgRow['nomor_cp'];
                if (!empty($cfgRow['cp_umum_fase'])) $atpCfg['cp_umum_fase'] = (string)$cfgRow['cp_umum_fase'];
                if ((int)($cfgRow['jp_per_pekan'] ?? 0) > 0) $atpCfg['jp_per_pekan'] = (int)$cfgRow['jp_per_pekan'];
            } else {
                $stJp = $pdo->prepare("SELECT SUM(jp_per_minggu) FROM alokasi_hari_mengajar WHERE id_kelas_mata_pelajaran = ?");
                $stJp->execute([$idKmp]);
                $jSum = (int)$stJp->fetchColumn();
                if ($jSum > 0) $atpCfg['jp_per_pekan'] = $jSum;
            }
        } catch (Exception $eCfg) {}

        // 3. Ambil semua TP + Pengaturan ATP per Bab + CP + ATP untuk KMP/mapel
        $tpStmt = $pdo->prepare("
            SELECT t.*, b.nama_bab AS bab_nama, b.nomor_bab,
                   b.atp_semester, b.atp_pekan, b.atp_kata_kunci, b.atp_alur_cp, b.atp_profil_pancasila, b.atp_glosarium,
                   c.cp AS cp_text, e.nama_elemen
            FROM tp t
            LEFT JOIN bab_materi b ON t.id_bab = b.id
            JOIN cp c ON t.id_cp = c.id
            LEFT JOIN elemen e ON c.id_elemen = e.id
            JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id
            WHERE c.id_kelas_mata_pelajaran = ? OR kmp.id_mata_pelajaran = ?
            ORDER BY COALESCE(b.nomor_bab, 999) ASC, t.id ASC
        ");
        $tpStmt->execute([$idKmp, $idMapelKmp]);
        $tpRows = $tpStmt->fetchAll(PDO::FETCH_ASSOC);

        $atpByTp = [];
        if (!empty($tpRows)) {
            $tpIds = array_map(function ($r) { return (int)$r['id']; }, $tpRows);
            $inTp = implode(',', $tpIds);
            foreach ($pdo->query("SELECT * FROM atp WHERE id_tp IN ($inTp) ORDER BY urutan ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) as $a) {
                $atpByTp[(int)$a['id_tp']][] = $a;
            }
        }

        $jpPerPekan = max(1, (int)$atpCfg['jp_per_pekan']);

        // Kelompokkan TP per Semester -> per Bab berdasarkan Pengaturan ATP (terpisah dari Modul Ajar)
        $semBuckets = [
            'Semester 1 (Ganjil)' => [],
            'Semester 2 (Genap)'  => [],
        ];
        foreach ($tpRows as $t) {
            $tid = (int)$t['id'];
            $t['atp_list'] = $atpByTp[$tid] ?? [];
            $semRaw = strtolower(trim((string)($t['atp_semester'] ?? 'Ganjil')));
            $semKey = (strpos($semRaw, 'genap') !== false || $semRaw === '2' || $semRaw === 'ii')
                ? 'Semester 2 (Genap)'
                : 'Semester 1 (Ganjil)';

            $babNama = trim((string)($t['bab_nama'] ?: ($t['materi_pokok'] ?? '')));
            $bKey = !empty($t['id_bab']) ? ('bab_id:' . (int)$t['id_bab']) : ($babNama !== '' ? ('bab:' . strtolower($babNama)) : ('cp:' . (int)$t['id_cp']));
            if (!isset($semBuckets[$semKey][$bKey])) {
                $alurCpVal = trim((string)($t['atp_alur_cp'] ?? ''));
                if ($alurCpVal === '') $alurCpVal = trim((string)($t['cp_text'] ?? '-'));
                $kataKunciVal = trim((string)($t['atp_kata_kunci'] ?? ''));
                if ($kataKunciVal === '') $kataKunciVal = ($babNama !== '' ? $babNama : trim((string)($t['nama_elemen'] ?? 'Bab')));

                $semBuckets[$semKey][$bKey] = [
                    'elemen'         => trim((string)($t['nama_elemen'] ?? '-')),
                    'alur_cp'        => $alurCpVal,
                    'bab_nama'       => $kataKunciVal,
                    'pekan_override' => !empty($t['atp_pekan']) ? (int)$t['atp_pekan'] : 0,
                    'total_jp'       => 0,
                    'tp_items'       => [],
                    'p5_text'        => trim((string)($t['atp_profil_pancasila'] ?? '')),
                    'glosarium_text' => trim((string)($t['atp_glosarium'] ?? '')),
                ];
            }
            $semBuckets[$semKey][$bKey]['total_jp'] += max(1, (int)($t['alokasi_jam'] ?: 2));
            $semBuckets[$semKey][$bKey]['tp_items'][] = $t;
        }

        $semGroupsOut = [];
        foreach ($semBuckets as $sLabel => $bMap) {
            if (empty($bMap)) continue;
            $semGroupsOut[$sLabel] = array_values($bMap);
        }

        $guruNama = ($kmpRow['nama_guru_pengampu'] && $kmpRow['nama_guru_pengampu'] !== 'Dewan Guru')
            ? $kmpRow['nama_guru_pengampu'] : $namaGuruLogged;
        $guruNip = !empty($kmpRow['nip_guru_pengampu']) ? $kmpRow['nip_guru_pengampu'] : ($currentGuru['nip'] ?? '');

        $atpPdfData = [
            'kmp_info'        => $kmpRow,
            'cp_rows'         => $cpRows,
            'semester_groups' => $semGroupsOut,
            'tahun_pelajaran' => $atpCfg['tahun_penyusunan'],
            'jenjang_sekolah' => $atpCfg['jenjang_sekolah'],
            'nomor_cp'        => $atpCfg['nomor_cp'],
            'cp_umum_fase'    => $atpCfg['cp_umum_fase'],
            'jp_per_pekan'    => $jpPerPekan,
            'sekolah'         => $identitasSekolah,
            'guru_nama'       => $guruNama,
            'guru_nip'        => $guruNip,
        ];

        $forceHtml = !empty($_GET['preview']);
        $blobMode  = (($_GET['format'] ?? '') === 'blob');
        ilmuna_output_modul_ajar_pdf($atpPdfData, 'atp', $forceHtml, $blobMode);
        exit;
    }

    if (in_array($_GET['action'], ['print_bab', 'download_bab_pdf'], true)) {
        $idKmp = (int)($_GET['id_kmp'] ?? 0);
        $babKeyReq = trim((string)($_GET['bab_key'] ?? ''));
        $allowedIds = getAllowedKmpIdSet($pdo, $activeRole, $idGuruLogged, $guruIdsLogged, $idUserLogged);
        if ($idKmp <= 0 || ($activeRole === 'guru' && !in_array($idKmp, $allowedIds, true))) {
            die("Anda tidak memiliki akses untuk mengunduh modul ajar per bab ini.");
        }

        $stKmp = $pdo->prepare("
            SELECT kmp.id AS id_kmp, k.nama_kelas, mp.nama_mata_pelajaran, mp.kode_mapel,
                   COALESCE(k.tahun_pelajaran, '2026/2027') AS tahun_pelajaran,
                   COALESCE(mp.semester, 'Ganjil') AS semester,
                   COALESCE(g.nama_guru, 'Dewan Guru') AS nama_guru_pengampu,
                   COALESCE(g.nip, '') AS nip_guru_pengampu
            FROM kelas_mata_pelajaran kmp
            JOIN kelas k ON kmp.id_kelas = k.id
            JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
            LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
            LEFT JOIN guru g ON gmp.id_guru = g.id
            WHERE kmp.id = ? LIMIT 1
        ");
        $stKmp->execute([$idKmp]);
        $kmpRow = $stKmp->fetch(PDO::FETCH_ASSOC);
        if (!$kmpRow) die("Data kelas & mata pelajaran tidak ditemukan.");
        $kmpRow['fase'] = detectFaseFromKelas($kmpRow['nama_kelas']);

        $stAll = $pdo->prepare("SELECT * FROM modul_ajar WHERE id_kelas_mata_pelajaran = ? AND COALESCE(status, 'Draft') != 'Archived' ORDER BY pertemuan_ke ASC, id ASC");
        $stAll->execute([$idKmp]);
        $rawList = $stAll->fetchAll(PDO::FETCH_ASSOC);
        $normList = [];
        foreach ($rawList as $r) $normList[] = normalizeModulRow($pdo, $r);
        enrichModulRowsWithBabAndPedagogy($pdo, $normList);

        $filtered = [];
        $babTitle = 'Modul Ajar Per Bab';
        foreach ($normList as $nm) {
            if ($babKeyReq === '' || $babKeyReq === '__all__' || $nm['bab_key'] === $babKeyReq) {
                $filtered[] = $nm;
                if ($babTitle === 'Modul Ajar Per Bab' && !empty($nm['bab_label'])) {
                    $babTitle = $nm['bab_label'];
                }
            }
        }
        if (empty($filtered)) die("Tidak ada pertemuan modul ajar pada Bab ini.");

        $allCpById = [];
        $flatFiltered = flattenModulsToMeetings($filtered);
        $meetingsPayload = [];
        foreach ($flatFiltered as $fm) {
            foreach (($fm['cp_rows_resolved'] ?? []) as $cpr) {
                $allCpById[(int)$cpr['id']] = $cpr;
            }
            $meetingsPayload[] = [
                'modul'        => $fm,
                'tp_rows'      => $fm['tp_rows_resolved'] ?? [],
                'model_names'  => $fm['model_names'] ?? [],
                'metode_names' => $fm['metode_names'] ?? [],
                'sintaks_list' => $fm['sintaks_list'] ?? [],
            ];
        }

        $guruNama = ($kmpRow['nama_guru_pengampu'] && $kmpRow['nama_guru_pengampu'] !== 'Dewan Guru')
            ? $kmpRow['nama_guru_pengampu'] : $namaGuruLogged;
        $guruNip = !empty($kmpRow['nip_guru_pengampu']) ? $kmpRow['nip_guru_pengampu'] : ($currentGuru['nip'] ?? '');

        $babPdfData = [
            'bab_title'   => $babTitle,
            'kmp_info'    => $kmpRow,
            'all_cp_rows' => array_values($allCpById),
            'meetings'    => $meetingsPayload,
            'sekolah'     => $identitasSekolah,
            'guru_nama'   => $guruNama,
            'guru_nip'    => $guruNip,
        ];

        $forceHtml = !empty($_GET['preview']);
        $blobMode  = (($_GET['format'] ?? '') === 'blob');
        ilmuna_output_modul_ajar_pdf($babPdfData, 'bab', $forceHtml, $blobMode);
        exit;
    }

    $mode = (strpos($_GET['action'], 'laporan') !== false) ? 'laporan' : 'modul';
    $modulId = (int)($_GET['id'] ?? 0);

    $stmt = $pdo->prepare("
        SELECT ma.*, k.nama_kelas, mp.nama_mata_pelajaran, mp.kode_mapel,
               COALESCE(g.nama_guru, 'Dewan Guru') AS nama_guru_pengampu,
               COALESCE(g.nip, '') AS nip_guru_pengampu
        FROM modul_ajar ma
        JOIN kelas_mata_pelajaran kmp ON ma.id_kelas_mata_pelajaran = kmp.id
        JOIN kelas k ON kmp.id_kelas = k.id
        JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
        LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
        LEFT JOIN guru g ON gmp.id_guru = g.id
        WHERE ma.id = ?
        LIMIT 1
    ");
    $stmt->execute([$modulId]);
    $rawModul = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$rawModul) {
        die("Dokumen Modul Ajar tidak ditemukan.");
    }

    $allowedIds = getAllowedKmpIdSet($pdo, $activeRole, $idGuruLogged, $guruIdsLogged, $idUserLogged);
    if ($activeRole === 'guru' && !in_array((int)$rawModul['id_kelas_mata_pelajaran'], $allowedIds, true)) {
        die("Anda tidak memiliki akses untuk mengunduh modul ajar mata pelajaran ini.");
    }
    if ($activeRole === 'guru' && ($rawModul['status'] ?? '') === 'Archived') {
        die("Modul ajar ini telah diarsipkan oleh Administrator.");
    }

    $modul = normalizeModulRow($pdo, $rawModul);
    $singleArr = [$modul];
    enrichModulRowsWithBabAndPedagogy($pdo, $singleArr);
    $modul = $singleArr[0];

    $cpRows = $modul['cp_rows_resolved'] ?? [];
    $tpRows = $modul['tp_rows_resolved'] ?? [];
    $modelNames = $modul['model_names'] ?? [];
    $sintaksList = $modul['sintaks_list'] ?? [];
    $metodeNames = $modul['metode_names'] ?? [];

    $guruNama = ($rawModul['nama_guru_pengampu'] && $rawModul['nama_guru_pengampu'] !== 'Dewan Guru')
        ? $rawModul['nama_guru_pengampu'] : $namaGuruLogged;
    $guruNip = !empty($rawModul['nip_guru_pengampu']) ? $rawModul['nip_guru_pengampu'] : ($currentGuru['nip'] ?? '');

    $pdfData = [
        'modul'        => $modul,
        'cp_rows'      => $cpRows,
        'tp_rows'      => $tpRows,
        'model_names'  => $modelNames,
        'metode_names' => $metodeNames,
        'sintaks_list' => $sintaksList,
        'sekolah'      => $identitasSekolah,
        'guru_nama'    => $guruNama,
        'guru_nip'     => $guruNip,
    ];

    $forceHtml = !empty($_GET['preview']);
    $blobMode  = (($_GET['format'] ?? '') === 'blob');
    ilmuna_output_modul_ajar_pdf($pdfData, $mode, $forceHtml, $blobMode);
    exit;
}

/* ==============================================================================
 * REST / AJAX JSON API ENDPOINT (?api=1&action=...)
 * ============================================================================== */
if (isset($_GET['api']) && $_GET['api'] == '1') {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';

    // Endpoint QR Code SVG untuk Lampiran di UI (offline via includes/qrcode_engine.php)
    if ($action === 'qr_svg') {
        require_once BASE_PATH . '/includes/modul-ajar-pdf.php';
        $url = trim((string)($_GET['url'] ?? ''));
        $svg = ilmuna_ma_generate_qr_svg($url ?: BASE_URL, 140);
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        echo $svg ?: '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"></svg>';
        exit;
    }

    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $rawBody = file_get_contents('php://input');
    $jsonBody = [];
    if ($rawBody !== '' && isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false) {
        $dec = json_decode($rawBody, true);
        if (is_array($dec)) $jsonBody = $dec;
    }
    $in = array_merge($_GET, $_POST, $jsonBody);
    if (!$action && !empty($in['action'])) $action = $in['action'];

    $sendJson = function ($status, $message, $data = null, $httpCode = 200) {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        http_response_code($httpCode);
        echo json_encode([
            'status'  => $status,
            'message' => $message,
            'data'    => $data,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    };

    try {
        $kmpRows = getAccessibleKmpRows($pdo, $activeRole, $idGuruLogged, $guruIdsLogged, $idUserLogged, $namaGuruLogged);
        $allowedKmpIds = [];
        $allowedMapelIds = [];
        $kmpById = [];
        foreach ($kmpRows as $kr) {
            $allowedKmpIds[] = (int)$kr['id_kmp'];
            $allowedMapelIds[(int)$kr['id_mata_pelajaran']] = (int)$kr['id_mata_pelajaran'];
            $kmpById[(int)$kr['id_kmp']] = $kr;
        }
        $allowedMapelIds = array_values($allowedMapelIds);

        $assertKmpAccess = function ($idKmp) use ($activeRole, $allowedKmpIds, $sendJson) {
            $idKmp = (int)$idKmp;
            if ($idKmp <= 0) $sendJson('error', 'Kelas & Mata Pelajaran wajib dipilih.', null, 400);
            if ($activeRole === 'guru' && !in_array($idKmp, $allowedKmpIds, true)) {
                $sendJson('error', 'Akses ditolak. Anda hanya dapat mengelola mata pelajaran yang Anda ampu.', null, 403);
            }
            return $idKmp;
        };

        $assertAdminCp = function () use ($canManageCp, $sendJson) {
            if (!$canManageCp) {
                $sendJson('error', 'Aksi ini khusus untuk Administrator Kurikulum.', null, 403);
            }
        };

        $assertCanManageTp = function () use ($canManageTp, $sendJson) {
            if (!$canManageTp) {
                $sendJson('error', 'Tujuan Pembelajaran (TP), ATP, dan ITP hanya dikelola oleh Guru Mata Pelajaran.', null, 403);
            }
        };

        $assertCanManageModul = function () use ($canManageModul, $sendJson) {
            if (!$canManageModul) {
                $sendJson('error', 'Administrator hanya memantau, membuka kunci Final, dan mengunduh PDF. Pembuatan & pengisian Modul Ajar dilakukan oleh Guru.', null, 403);
            }
        };

        $assertCpReadable = function ($idCp) use ($pdo, $activeRole, $allowedKmpIds, $allowedMapelIds, $sendJson) {
            $s = $pdo->prepare("
                SELECT c.id, c.id_kelas_mata_pelajaran, kmp.id_mata_pelajaran
                FROM cp c
                JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id
                WHERE c.id = ?
                LIMIT 1
            ");
            $s->execute([(int)$idCp]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'CP yang dipilih tidak ditemukan.', null, 404);
            if ($activeRole === 'guru'
                && !in_array((int)$row['id_kelas_mata_pelajaran'], $allowedKmpIds, true)
                && !in_array((int)$row['id_mata_pelajaran'], $allowedMapelIds, true)
            ) {
                $sendJson('error', 'Anda tidak mengampu mata pelajaran untuk CP ini.', null, 403);
            }
            return $row;
        };

        // Helper: Ambil CP & TP untuk KMP (fallback ke CP se-mapel buatan Admin bila rombel belum punya salinan CP)
        $fetchCurriculumForKmp = function ($idKmp) use ($pdo, $kmpById) {
            $cps = $pdo->prepare("
                SELECT c.id, c.id_kelas_mata_pelajaran, c.id_elemen, c.cp, e.nama_elemen, e.fase, k.nama_kelas
                FROM cp c
                LEFT JOIN elemen e ON c.id_elemen = e.id
                JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id
                JOIN kelas k ON kmp.id_kelas = k.id
                WHERE c.id_kelas_mata_pelajaran = ?
                ORDER BY c.id ASC
            ");
            $cps->execute([$idKmp]);
            $cpList = $cps->fetchAll(PDO::FETCH_ASSOC);

            $usedFallback = false;
            if (empty($cpList) && isset($kmpById[$idKmp])) {
                $idMapel = (int)$kmpById[$idKmp]['id_mata_pelajaran'];
                $cpsFb = $pdo->prepare("
                    SELECT c.id, c.id_kelas_mata_pelajaran, c.id_elemen, c.cp, e.nama_elemen, e.fase, k.nama_kelas
                    FROM cp c
                    LEFT JOIN elemen e ON c.id_elemen = e.id
                    JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id
                    JOIN kelas k ON kmp.id_kelas = k.id
                    WHERE kmp.id_mata_pelajaran = ?
                    ORDER BY c.id ASC
                ");
                $cpsFb->execute([$idMapel]);
                $cpList = $cpsFb->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($cpList)) $usedFallback = true;
            }

            $tpList = [];
            if (!empty($cpList)) {
                $cpIdsIn = implode(',', array_map(function ($r) { return (int)$r['id']; }, $cpList));
                $tpList = $pdo->query("
                    SELECT t.id, t.id_cp, t.kode_tp, t.tp, t.materi_pokok, t.alokasi_jam
                    FROM tp t
                    WHERE t.id_cp IN ($cpIdsIn)
                    ORDER BY t.id ASC
                ")->fetchAll(PDO::FETCH_ASSOC);
            }

            $atpByTp = [];
            $itpByTp = [];
            if (!empty($tpList)) {
                $tpIdsIn = implode(',', array_map(function ($r) { return (int)$r['id']; }, $tpList));
                foreach ($pdo->query("SELECT * FROM atp WHERE id_tp IN ($tpIdsIn) ORDER BY urutan ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) as $a) {
                    $atpByTp[(int)$a['id_tp']][] = $a;
                }
                foreach ($pdo->query("SELECT * FROM itp WHERE id_tp IN ($tpIdsIn) ORDER BY urutan ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) as $i) {
                    $itpByTp[(int)$i['id_tp']][] = $i;
                }
            }
            foreach ($tpList as &$t) {
                $t['id'] = (int)$t['id'];
                $t['id_cp'] = (int)$t['id_cp'];
                $t['alokasi_jam'] = (int)($t['alokasi_jam'] ?: 2);
                $t['atp_list'] = $atpByTp[$t['id']] ?? [];
                $t['itp_list'] = $itpByTp[$t['id']] ?? [];
            }
            unset($t);

            return [
                'cp_list'        => $cpList,
                'tp_list'        => $tpList,
                'mapel_fallback' => $usedFallback,
            ];
        };

        /* ----------------------------------------------------------------------
         * 1. BOOTSTRAP
         * ---------------------------------------------------------------------- */
        if ($action === 'bootstrap') {
            $inKmpSql = !empty($allowedKmpIds) ? implode(',', array_map('intval', $allowedKmpIds)) : '0';
            $inMapelSql = !empty($allowedMapelIds) ? implode(',', array_map('intval', $allowedMapelIds)) : '0';

            $cpPerKmp = [];
            $cpPerMapel = [];
            $tpPerKmp = [];
            $tpPerMapel = [];
            $maPerKmp = [];
            if (!empty($allowedKmpIds)) {
                foreach ($pdo->query("SELECT id_kelas_mata_pelajaran, COUNT(*) AS cnt FROM cp WHERE id_kelas_mata_pelajaran IN ($inKmpSql) GROUP BY id_kelas_mata_pelajaran")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $cpPerKmp[(int)$r['id_kelas_mata_pelajaran']] = (int)$r['cnt'];
                }
                foreach ($pdo->query("SELECT kmp.id_mata_pelajaran, COUNT(c.id) AS cnt FROM cp c JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id WHERE kmp.id_mata_pelajaran IN ($inMapelSql) GROUP BY kmp.id_mata_pelajaran")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $cpPerMapel[(int)$r['id_mata_pelajaran']] = (int)$r['cnt'];
                }
                foreach ($pdo->query("SELECT c.id_kelas_mata_pelajaran, COUNT(t.id) AS cnt FROM tp t JOIN cp c ON t.id_cp = c.id WHERE c.id_kelas_mata_pelajaran IN ($inKmpSql) GROUP BY c.id_kelas_mata_pelajaran")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $tpPerKmp[(int)$r['id_kelas_mata_pelajaran']] = (int)$r['cnt'];
                }
                foreach ($pdo->query("SELECT kmp.id_mata_pelajaran, COUNT(t.id) AS cnt FROM tp t JOIN cp c ON t.id_cp = c.id JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id WHERE kmp.id_mata_pelajaran IN ($inMapelSql) GROUP BY kmp.id_mata_pelajaran")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $tpPerMapel[(int)$r['id_mata_pelajaran']] = (int)$r['cnt'];
                }
                $maStatsSql = "
                    SELECT id_kelas_mata_pelajaran,
                           COUNT(*) AS total,
                           SUM(CASE WHEN status = 'Draft' THEN 1 ELSE 0 END) AS draft_cnt,
                           SUM(CASE WHEN status = 'Published' AND COALESCE(meeting_status,'berjalan') != 'final' THEN 1 ELSE 0 END) AS pub_cnt,
                           SUM(CASE WHEN COALESCE(meeting_status,'berjalan') = 'final' THEN 1 ELSE 0 END) AS final_cnt
                    FROM modul_ajar
                    WHERE id_kelas_mata_pelajaran IN ($inKmpSql)
                      AND COALESCE(status, 'Draft') != 'Archived'
                    GROUP BY id_kelas_mata_pelajaran
                ";
                foreach ($pdo->query($maStatsSql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $maPerKmp[(int)$r['id_kelas_mata_pelajaran']] = [
                        'total'     => (int)$r['total'],
                        'draft'     => (int)$r['draft_cnt'],
                        'published' => (int)$r['pub_cnt'],
                        'final'     => (int)$r['final_cnt'],
                    ];
                }
            }

            $groupedMap = [];
            $totalModul = 0;
            $tahunSet = [$defaultTahunAktif => true];
            $gradeSet = [];

            foreach ($kmpRows as $kr) {
                $kid = (int)$kr['id_kmp'];
                $mid = (int)$kr['id_mata_pelajaran'];
                $cCntDirect = $cpPerKmp[$kid] ?? 0;
                $cCnt = $cCntDirect > 0 ? $cCntDirect : ($cpPerMapel[$mid] ?? 0);
                $tCntDirect = $tpPerKmp[$kid] ?? 0;
                $tCnt = $tCntDirect > 0 ? $tCntDirect : ($cCntDirect === 0 ? ($tpPerMapel[$mid] ?? 0) : 0);
                $mStat = $maPerKmp[$kid] ?? ['total' => 0, 'draft' => 0, 'published' => 0, 'final' => 0];

                $totalModul += $mStat['total'];
                if (!empty($kr['tahun_pelajaran'])) $tahunSet[$kr['tahun_pelajaran']] = true;
                if (!empty($kr['grade_label'])) $gradeSet[$kr['grade_label']] = true;

                if (!isset($groupedMap[$mid])) {
                    $groupedMap[$mid] = [
                        'id_mata_pelajaran'   => $mid,
                        'nama_mata_pelajaran' => $kr['nama_mata_pelajaran'],
                        'kode_mapel'          => $kr['kode_mapel'] ?: ('MP-' . $mid),
                        'kktp'                => $kr['kktp'] !== null ? (float)$kr['kktp'] : 75,
                        'total_cp'            => 0,
                        'total_tp'            => 0,
                        'total_modul'         => 0,
                        'classes'             => [],
                    ];
                }
                $readyDone = $mStat['published'] + $mStat['final'];
                $progressPct = $mStat['total'] > 0
                    ? (int)min(100, round(($readyDone / max($mStat['total'], 1)) * 100))
                    : 0;

                $groupedMap[$mid]['total_cp'] += $cCnt;
                $groupedMap[$mid]['total_tp'] += $tCnt;
                $groupedMap[$mid]['total_modul'] += $mStat['total'];
                $groupedMap[$mid]['classes'][] = [
                    'id_kmp'          => $kid,
                    'id_kelas'        => (int)$kr['id_kelas'],
                    'nama_kelas'      => $kr['nama_kelas'],
                    'kode_kelas'      => $kr['kode_kelas'],
                    'grade_label'     => $kr['grade_label'],
                    'fase'            => $kr['fase'],
                    'tahun_pelajaran' => $kr['tahun_pelajaran'],
                    'semester'        => $kr['mapel_semester'] ?: $defaultSemAktif,
                    'nama_guru'       => $kr['nama_guru'],
                    'cp_count'        => $cCnt,
                    'tp_count'        => $tCnt,
                    'modul_total'     => $mStat['total'],
                    'modul_draft'     => $mStat['draft'],
                    'modul_published' => $mStat['published'],
                    'modul_final'     => $mStat['final'],
                    'progress_pct'    => $progressPct,
                ];
            }

            // Pastikan katalog pedagogis lengkap (30 Model + Sintaks terdeduplikasi + 36 Metode)
            if (function_exists('ilmuna_ensure_pedagogical_catalog')) {
                try { ilmuna_ensure_pedagogical_catalog($pdo); } catch (Throwable $ignore) {}
            }

            // Master Model Pembelajaran + Sintaks (anti-duplikat per tahap_ke)
            $models = $pdo->query("SELECT id, nama_model, slug, kategori, deskripsi, sintaks FROM model_pembelajaran ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $sintaksRows = $pdo->query("SELECT id, id_model_pembelajaran, tahap_ke, nama_fase, aktivitas_guru, aktivitas_siswa FROM sintaks_model_pembelajaran ORDER BY id_model_pembelajaran ASC, tahap_ke ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $sintaksByModel = [];
            $seenTahap = [];
            foreach ($sintaksRows as $sr) {
                $midKey = (int)$sr['id_model_pembelajaran'];
                $tKey   = (int)$sr['tahap_ke'];
                if (isset($seenTahap[$midKey][$tKey])) continue;
                $seenTahap[$midKey][$tKey] = true;
                $sintaksByModel[$midKey][] = $sr;
            }
            foreach ($models as &$m) {
                $m['id'] = (int)$m['id'];
                $m['sintaks_steps'] = $sintaksByModel[$m['id']] ?? [];
            }
            unset($m);

            // Master Metode Pembelajaran
            $metodes = $pdo->query("SELECT id, nama_metode, slug, deskripsi, langkah_langkah, rekomendasi_penerapan FROM metode_pembelajaran ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($metodes as &$mt) $mt['id'] = (int)$mt['id'];
            unset($mt);

            // Daftar Nama Elemen unik untuk pilihan cepat Admin saat Tambah CP
            $elemenNames = $pdo->query("SELECT DISTINCT nama_elemen FROM elemen WHERE nama_elemen IS NOT NULL AND nama_elemen != '' ORDER BY nama_elemen ASC")->fetchAll(PDO::FETCH_COLUMN);

            // Bank Materi
            $materiList = [];
            try {
                $materiList = $pdo->query("SELECT id, id_kelas_mata_pelajaran, judul_materi, tipe_materi FROM materi ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $eM) {}

            // Tahun dari prota/prosem/jadwal juga disertakan
            try {
                foreach ($pdo->query("SELECT DISTINCT tahun_pelajaran FROM prosem UNION SELECT DISTINCT tahun_pelajaran FROM jadwal_pelajaran")->fetchAll(PDO::FETCH_COLUMN) as $ty) {
                    if (trim((string)$ty) !== '') $tahunSet[$ty] = true;
                }
            } catch (Exception $eT) {}

            $tahunList = array_keys($tahunSet);
            rsort($tahunList);

            $gradeOrder = ['X', 'XI', 'XII', 'XIII', 'VII', 'VIII', 'IX', 'I', 'II', 'III', 'IV', 'V', 'VI', 'Lainnya'];
            $uniqueGrades = [];
            foreach ($gradeOrder as $g) {
                if (isset($gradeSet[$g])) $uniqueGrades[] = $g;
            }

            $totalCp = 0;
            foreach ($cpPerMapel as $v) $totalCp += (int)$v;
            $totalTp = 0;
            foreach ($tpPerMapel as $v) $totalTp += (int)$v;

            $emptyReason = '';
            if ($activeRole === 'guru' && empty($kmpRows)) {
                $effIds = !empty($guruIdsLogged)
                    ? array_values(array_unique(array_filter(array_map('intval', (array)$guruIdsLogged))))
                    : ($idGuruLogged > 0 ? [$idGuruLogged] : []);
                if (empty($effIds)) {
                    $emptyReason = 'Akun login Anda belum terhubung dengan profil Guru pada menu Data Guru. Minta Admin menautkan akun login / email / NIP Anda ke data Guru.';
                } else {
                    $inG = implode(',', array_fill(0, count($effIds), '?'));
                    $stGm = $pdo->prepare("
                        SELECT DISTINCT mp.nama_mata_pelajaran
                        FROM guru_mata_pelajaran gmp
                        JOIN mata_pelajaran mp ON gmp.id_mata_pelajaran = mp.id
                        WHERE gmp.id_guru IN ($inG)
                        ORDER BY mp.nama_mata_pelajaran ASC
                    ");
                    $stGm->execute($effIds);
                    $assignedNames = $stGm->fetchAll(PDO::FETCH_COLUMN) ?: [];
                    if (empty($assignedNames)) {
                        $emptyReason = 'Akun Guru Anda (' . $namaGuruLogged . ') belum memiliki penugasan Mata Pelajaran. Minta Admin mengatur menu Data Guru → Mapel.';
                    } else {
                        $emptyReason = 'Mata Pelajaran yang Anda ampu (' . implode(', ', $assignedNames) . ') belum dihubungkan ke Rombel Kelas. Minta Admin mengatur menu Data Guru → Penugasan Rombel atau Data Kelas → Mapel.';
                    }
                }
            }

            $totalArchived = 0;
            if ($canUnlockFinal) {
                try {
                    $totalArchived = (int)$pdo->query("SELECT COUNT(*) FROM modul_ajar WHERE status = 'Archived'")->fetchColumn();
                } catch (Exception $eArc) {}
            }

            $sendJson('success', 'Data modul ajar berhasil dimuat.', [
                'kmp_list'      => $kmpRows,
                'subjects'      => array_values($groupedMap),
                'models'        => $models,
                'metodes'       => $metodes,
                'elemen_names'  => $elemenNames,
                'materi_list'   => $materiList,
                'tahun_list'    => $tahunList,
                'default_tahun' => $defaultTahunAktif,
                'default_sem'   => $defaultSemAktif,
                'unique_grades' => $uniqueGrades,
                'counts'        => [
                    'cp'    => $totalCp,
                    'tp'    => $totalTp,
                    'modul' => $totalModul,
                    'arsip' => $totalArchived,
                ],
                'active_role'   => $activeRole,
                'is_admin'      => $isAdmin,
                'nama_guru'     => $namaGuruLogged,
                'empty_reason'  => $emptyReason,
            ]);
        }

        /* ----------------------------------------------------------------------
         * 2. PROTA + PROSEM + KALDIK + JADWAL PLANNING SLOTS & QUOTA ENGINE
         * ---------------------------------------------------------------------- */
        if ($action === 'get_planning_slots') {
            $idKmp = $assertKmpAccess($in['id_kmp'] ?? 0);
            $idCp  = (int)($in['id_cp'] ?? 0);
            $tpIdsReq = parseJsonIdArray($in['tp_ids'] ?? null, $in['id_tp'] ?? 0);
            $idTp  = !empty($tpIdsReq) ? (int)$tpIdsReq[0] : (int)($in['id_tp'] ?? 0);

            // Pastikan jadwal pertemuan KMP sudah sinkron dengan Jadwal Mingguan Admin & Kaldik
            if (function_exists('ilmuna_auto_ensure_kmp_synced')) {
                try {
                    ilmuna_auto_ensure_kmp_synced($pdo, $idKmp);
                } catch (Exception $eSyncMa) {}
            }

            $kmpInfo = $kmpById[$idKmp] ?? null;
            $cur = $fetchCurriculumForKmp($idKmp);

            // 1. Cari default jam mulai/selesai, hari mengajar, & JP per pertemuan untuk KMP ini
            $defaultHari = 'Senin';
            $defaultJamMulai = '07:30';
            $defaultJamSelesai = '09:00';
            $defaultJpPerPertemuan = 2;
            $defaultRuangan = '';

            $jpSample = $pdo->prepare("
                SELECT hari, jam_mulai, jam_selesai, alokasi_jp, ruangan, tahun_pelajaran, semester
                FROM jadwal_pelajaran
                WHERE id_kelas_mata_pelajaran = ?
                ORDER BY tahun_pelajaran DESC, tanggal ASC
                LIMIT 1
            ");
            $jpSample->execute([$idKmp]);
            $jDef = $jpSample->fetch(PDO::FETCH_ASSOC);
            if ($jDef) {
                $defaultHari = $jDef['hari'] ?: $defaultHari;
                $defaultJamMulai = substr((string)$jDef['jam_mulai'], 0, 5) ?: $defaultJamMulai;
                $defaultJamSelesai = substr((string)$jDef['jam_selesai'], 0, 5) ?: $defaultJamSelesai;
                $defaultJpPerPertemuan = max(1, (int)($jDef['alokasi_jp'] ?: 2));
                $defaultRuangan = (string)($jDef['ruangan'] ?? '');
            } else {
                $ahmDef = $pdo->prepare("SELECT hari, jp_per_minggu, semester FROM alokasi_hari_mengajar WHERE id_kelas_mata_pelajaran = ? ORDER BY id ASC LIMIT 1");
                $ahmDef->execute([$idKmp]);
                $aRow = $ahmDef->fetch(PDO::FETCH_ASSOC);
                if ($aRow) {
                    $defaultHari = $aRow['hari'] ?: $defaultHari;
                    $defaultJpPerPertemuan = max(1, (int)($aRow['jp_per_minggu'] ?: 2));
                }
            }

            // 2. Modul Ajar yang sudah dibuat pada KMP ini (untuk hitung terpakai & tandai slot terpakai)
            $exModStmt = $pdo->prepare("
                SELECT id, id_cp, id_tp, cp_ids_json, tp_ids_json, pertemuan_ke, tanggal, id_jadwal_pelajaran, judul_modul, status, meeting_status
                FROM modul_ajar
                WHERE id_kelas_mata_pelajaran = ?
                  AND COALESCE(status, 'Draft') != 'Archived'
                ORDER BY pertemuan_ke ASC
            ");
            $exModStmt->execute([$idKmp]);
            $existingModuls = $exModStmt->fetchAll(PDO::FETCH_ASSOC);

            $usedByPertemuan = [];
            $usedByJadwalId = [];
            $cpUsedCount = 0;
            $tpUsedCount = 0;
            $maxPertemuanUsed = 0;

            foreach ($existingModuls as $em) {
                $pKe = (int)$em['pertemuan_ke'];
                if ($pKe > $maxPertemuanUsed) $maxPertemuanUsed = $pKe;
                $usedByPertemuan[$pKe] = (int)$em['id'];
                if (!empty($em['id_jadwal_pelajaran'])) {
                    $usedByJadwalId[(int)$em['id_jadwal_pelajaran']] = (int)$em['id'];
                }
                $mCpIds = parseJsonIdArray($em['cp_ids_json'] ?? null, $em['id_cp'] ?? null);
                $mTpIds = parseJsonIdArray($em['tp_ids_json'] ?? null, $em['id_tp'] ?? null);
                if ($idCp > 0 && in_array($idCp, $mCpIds, true)) $cpUsedCount++;
                if (!empty($tpIdsReq)) {
                    foreach ($tpIdsReq as $reqTid) {
                        if (in_array((int)$reqTid, $mTpIds, true)) { $tpUsedCount++; break; }
                    }
                } elseif ($idTp > 0 && in_array($idTp, $mTpIds, true)) {
                    $tpUsedCount++;
                }
            }
            // Juga hitung slot pertemuan dari tabel anak modul_ajar_pertemuan
            if (!empty($existingModuls)) {
                $emIds = array_map(function ($x) { return (int)$x['id']; }, $existingModuls);
                $inEm = implode(',', $emIds);
                try {
                    foreach ($pdo->query("SELECT id_modul_ajar, pertemuan_ke, id_jadwal_pelajaran FROM modul_ajar_pertemuan WHERE id_modul_ajar IN ($inEm)")->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                        $pk2 = (int)$pr['pertemuan_ke'];
                        if ($pk2 > $maxPertemuanUsed) $maxPertemuanUsed = $pk2;
                        $usedByPertemuan[$pk2] = (int)$pr['id_modul_ajar'];
                        if (!empty($pr['id_jadwal_pelajaran'])) {
                            $usedByJadwalId[(int)$pr['id_jadwal_pelajaran']] = (int)$pr['id_modul_ajar'];
                        }
                    }
                } catch (Exception $ePtSlot) {}
            }

            // 3. Hitung Kuota CP (akumulasi JP & pertemuan seluruh TP milik CP ini dari Prosem / Prota / TP)
            $cpTotalJp = 0;
            $cpKuotaPertemuan = 0;
            if ($idCp > 0) {
                $cpTps = array_filter($cur['tp_list'], function ($t) use ($idCp) {
                    return (int)$t['id_cp'] === $idCp;
                });
                foreach ($cpTps as $ct) {
                    $tid = (int)$ct['id'];
                    // Cek alokasi di prosem_detail / prota_detail untuk KMP ini
                    $qPs = $pdo->prepare("SELECT pd.alokasi_waktu FROM prosem_detail pd JOIN prosem ps ON pd.id_prosem = ps.id WHERE ps.id_kelas_mata_pelajaran = ? AND pd.id_tp = ? ORDER BY ps.tahun_pelajaran DESC, pd.id DESC LIMIT 1");
                    $qPs->execute([$idKmp, $tid]);
                    $jpVal = (int)$qPs->fetchColumn();
                    if ($jpVal <= 0) {
                        $qPt = $pdo->prepare("SELECT pd.alokasi_waktu FROM prota_detail pd JOIN prota pt ON pd.id_prota = pt.id WHERE pt.id_kelas_mata_pelajaran = ? AND pd.id_tp = ? ORDER BY pt.tahun_pelajaran DESC, pd.id DESC LIMIT 1");
                        $qPt->execute([$idKmp, $tid]);
                        $jpVal = (int)$qPt->fetchColumn();
                    }
                    if ($jpVal <= 0) $jpVal = max(2, (int)($ct['alokasi_jam'] ?: 2));
                    $cpTotalJp += $jpVal;
                    $cpKuotaPertemuan += max(1, (int)ceil($jpVal / $defaultJpPerPertemuan));
                }
            }

            // 4. Hitung Kuota TP + Kumpulkan Slot Pertemuan dari JADWAL -> PROSEM -> KALDIK
            $tpTotalJp = 0;
            $tpKuotaPertemuan = 0;
            $planTahun = $defaultTahunAktif;
            $planSem = $defaultSemAktif;
            $atpList = [];
            $itpList = [];
            $slots = [];
            $planSource = 'kaldik';

            if (!empty($tpIdsReq)) {
                // Ambil TP info, ATP, ITP (gabungkan jika memilih >1 TP dalam 1 pertemuan)
                $tpIdSet = array_flip($tpIdsReq);
                $sumTpJp = 0;
                foreach ($cur['tp_list'] as $tRow) {
                    $tidCur = (int)$tRow['id'];
                    if (isset($tpIdSet[$tidCur])) {
                        foreach (($tRow['atp_list'] ?? []) as $aItem) {
                            $atpList[] = $aItem;
                        }
                        foreach (($tRow['itp_list'] ?? []) as $iItem) {
                            $itpList[] = $iItem;
                        }
                        $sumTpJp += max(2, (int)($tRow['alokasi_jam'] ?: 2));
                    }
                }
                $tpTotalJp = max(2, $sumTpJp);

                // Cek PROSEM & PROTA untuk TP utama (atau total JP TP terpilih) pada KMP ini
                $psRow = null;
                $qPsDet = $pdo->prepare("
                    SELECT pd.id AS prosem_detail_id, pd.alokasi_waktu, ps.tahun_pelajaran, ps.semester, ps.id AS prosem_id
                    FROM prosem_detail pd
                    JOIN prosem ps ON pd.id_prosem = ps.id
                    WHERE ps.id_kelas_mata_pelajaran = ? AND pd.id_tp = ?
                    ORDER BY (ps.tahun_pelajaran = ?) DESC, ps.tahun_pelajaran DESC, pd.id DESC
                    LIMIT 1
                ");
                $qPsDet->execute([$idKmp, $idTp, $defaultTahunAktif]);
                $psRow = $qPsDet->fetch(PDO::FETCH_ASSOC);

                if (count($tpIdsReq) === 1) {
                    if ($psRow) {
                        $tpTotalJp = max(1, (int)$psRow['alokasi_waktu']);
                        $planTahun = $psRow['tahun_pelajaran'] ?: $planTahun;
                        $planSem   = $psRow['semester'] ?: $planSem;
                    } else {
                        $qPtDet = $pdo->prepare("
                            SELECT pd.alokasi_waktu, pd.semester, pt.tahun_pelajaran
                            FROM prota_detail pd
                            JOIN prota pt ON pd.id_prota = pt.id
                            WHERE pt.id_kelas_mata_pelajaran = ? AND pd.id_tp = ?
                            ORDER BY (pt.tahun_pelajaran = ?) DESC, pt.tahun_pelajaran DESC, pd.id DESC
                            LIMIT 1
                        ");
                        $qPtDet->execute([$idKmp, $idTp, $defaultTahunAktif]);
                        $ptRow = $qPtDet->fetch(PDO::FETCH_ASSOC);
                        if ($ptRow) {
                            $tpTotalJp = max(1, (int)$ptRow['alokasi_waktu']);
                            $planTahun = $ptRow['tahun_pelajaran'] ?: $planTahun;
                            $planSem   = $ptRow['semester'] ?: $planSem;
                        }
                    }
                } elseif ($psRow) {
                    $planTahun = $psRow['tahun_pelajaran'] ?: $planTahun;
                    $planSem   = $psRow['semester'] ?: $planSem;
                }

                // PRIORITAS 1: Slot nyata di `jadwal_pelajaran` untuk (id_kmp, id_tp)
                $jStmt = $pdo->prepare("
                    SELECT id, pertemuan_ke, tahun_pelajaran, semester, hari, tanggal,
                           jam_mulai, jam_selesai, alokasi_jp, ruangan, materi_pembahasan, id_modul_ajar
                    FROM jadwal_pelajaran
                    WHERE id_kelas_mata_pelajaran = ? AND id_tp = ?
                    ORDER BY (tahun_pelajaran = ?) DESC, tanggal ASC, pertemuan_ke ASC
                ");
                $jStmt->execute([$idKmp, $idTp, $defaultTahunAktif]);
                $jRows = $jStmt->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($jRows)) {
                    $planSource = 'jadwal_pelajaran';
                    $planTahun = $jRows[0]['tahun_pelajaran'] ?: $planTahun;
                    $planSem   = $jRows[0]['semester'] ?: $planSem;
                    foreach ($jRows as $jr) {
                        $pKe = (int)$jr['pertemuan_ke'];
                        $jid = (int)$jr['id'];
                        $existingId = $usedByJadwalId[$jid] ?? ($usedByPertemuan[$pKe] ?? (!empty($jr['id_modul_ajar']) ? (int)$jr['id_modul_ajar'] : 0));
                        $slots[] = [
                            'slot_key'          => 'jadwal_' . $jid,
                            'source'            => 'Jadwal Pelajaran',
                            'jadwal_id'         => $jid,
                            'prosem_detail_id'  => $psRow ? (int)$psRow['prosem_detail_id'] : 0,
                            'pertemuan_ke'      => $pKe,
                            'tahun_pelajaran'   => $jr['tahun_pelajaran'] ?: $planTahun,
                            'semester'          => $jr['semester'] ?: $planSem,
                            'hari'              => $jr['hari'] ?: getIndoDayFromDate($jr['tanggal']),
                            'tanggal'           => $jr['tanggal'],
                            'jam_mulai'         => substr((string)$jr['jam_mulai'], 0, 5),
                            'jam_selesai'       => substr((string)$jr['jam_selesai'], 0, 5),
                            'alokasi_jp'        => max(1, (int)($jr['alokasi_jp'] ?: $defaultJpPerPertemuan)),
                            'ruangan'           => (string)($jr['ruangan'] ?? $defaultRuangan),
                            'keterangan'        => (string)($jr['materi_pembahasan'] ?? ''),
                            'is_used'           => $existingId > 0,
                            'existing_modul_id' => $existingId,
                        ];
                    }
                    $tpKuotaPertemuan = max(count($slots), (int)ceil($tpTotalJp / $defaultJpPerPertemuan));
                }

                // PRIORITAS 2: Jika tidak ada di jadwal_pelajaran, ambil dari `prosem_jadwal_mingguan` + Kaldik (`hari_efektif` / `kalender_pendidikan`)
                if (empty($slots) && $psRow) {
                    $pmStmt = $pdo->prepare("
                        SELECT id, bulan, urutan_bulan, pekan_ke, jam_tatap_muka, keterangan
                        FROM prosem_jadwal_mingguan
                        WHERE id_prosem_detail = ?
                        ORDER BY urutan_bulan ASC, pekan_ke ASC, id ASC
                    ");
                    $pmStmt->execute([(int)$psRow['prosem_detail_id']]);
                    $pmRows = $pmStmt->fetchAll(PDO::FETCH_ASSOC);

                    if (!empty($pmRows)) {
                        $planSource = 'prosem_kaldik';
                        // Hitung urutan pertemuan awal di prosem (sebelum prosem_detail ini)
                        $prevCntStmt = $pdo->prepare("
                            SELECT COUNT(pjm.id)
                            FROM prosem_jadwal_mingguan pjm
                            JOIN prosem_detail pd ON pjm.id_prosem_detail = pd.id
                            WHERE pd.id_prosem = ? AND pd.kategori = 'Materi KBM' AND pd.nomor_urut < (
                                SELECT nomor_urut FROM prosem_detail WHERE id = ? LIMIT 1
                            )
                        ");
                        $prevCntStmt->execute([(int)$psRow['prosem_id'], (int)$psRow['prosem_detail_id']]);
                        $offsetPert = (int)$prevCntStmt->fetchColumn();

                        // Ambil hari mengajar untuk semester ini dari alokasi_hari_mengajar
                        $ahmSem = $pdo->prepare("SELECT hari, jp_per_minggu FROM alokasi_hari_mengajar WHERE id_kelas_mata_pelajaran = ? AND semester = ? ORDER BY id ASC LIMIT 1");
                        $ahmSem->execute([$idKmp, $planSem]);
                        $aSemRow = $ahmSem->fetch(PDO::FETCH_ASSOC);
                        $teachDay = ($aSemRow && !empty($aSemRow['hari'])) ? $aSemRow['hari'] : $defaultHari;

                        foreach ($pmRows as $idx => $pm) {
                            $pKe = $offsetPert + $idx + 1;
                            if (!empty($pm['keterangan']) && preg_match('/Pertemuan\s*(\d+)/i', $pm['keterangan'], $mp)) {
                                $pKe = (int)$mp[1];
                            }
                            $mNum = bulanIndoToNum($pm['bulan']);
                            $pekanKe = max(1, (int)$pm['pekan_ke']);
                            $resolvedDate = '';

                            if ($mNum > 0) {
                                // Cari tanggal efektif pada bulan & hari mengajar dari hari_efektif lalu fallback kalender_pendidikan
                                $qHe = $pdo->prepare("
                                    SELECT tanggal FROM hari_efektif
                                    WHERE id_kelas_mata_pelajaran = ? AND tahun_pelajaran = ? AND semester = ?
                                      AND MONTH(tanggal) = ? AND hari = ? AND status_hari = 'Efektif KBM'
                                    ORDER BY tanggal ASC
                                ");
                                $qHe->execute([$idKmp, $planTahun, $planSem, $mNum, $teachDay]);
                                $dates = $qHe->fetchAll(PDO::FETCH_COLUMN);

                                if (empty($dates)) {
                                    $qKp = $pdo->prepare("
                                        SELECT tanggal FROM kalender_pendidikan
                                        WHERE tahun_pelajaran = ? AND semester = ?
                                          AND MONTH(tanggal) = ? AND hari = ? AND status_hari = 'Efektif KBM'
                                        ORDER BY tanggal ASC
                                    ");
                                    $qKp->execute([$planTahun, $planSem, $mNum, $teachDay]);
                                    $dates = $qKp->fetchAll(PDO::FETCH_COLUMN);
                                }
                                if (!empty($dates)) {
                                    $pickIdx = min(count($dates) - 1, max(0, $pekanKe - 1));
                                    $resolvedDate = $dates[$pickIdx];
                                }
                            }

                            $existingId = $usedByPertemuan[$pKe] ?? 0;
                            $slots[] = [
                                'slot_key'          => 'prosem_' . $pm['id'],
                                'source'            => 'PROSEM & Kaldik (' . $pm['bulan'] . ' P' . $pekanKe . ')',
                                'jadwal_id'         => 0,
                                'prosem_detail_id'  => (int)$psRow['prosem_detail_id'],
                                'pertemuan_ke'      => $pKe,
                                'tahun_pelajaran'   => $planTahun,
                                'semester'          => $planSem,
                                'hari'              => $resolvedDate ? getIndoDayFromDate($resolvedDate) : $teachDay,
                                'tanggal'           => $resolvedDate,
                                'jam_mulai'         => $defaultJamMulai,
                                'jam_selesai'       => $defaultJamSelesai,
                                'alokasi_jp'        => max(1, (int)($pm['jam_tatap_muka'] ?: $defaultJpPerPertemuan)),
                                'ruangan'           => $defaultRuangan,
                                'keterangan'        => (string)($pm['keterangan'] ?: ($pm['bulan'] . ' Pekan ' . $pekanKe)),
                                'is_used'           => $existingId > 0,
                                'existing_modul_id' => $existingId,
                            ];
                        }
                        $tpKuotaPertemuan = count($slots);
                    }
                }

                // PRIORITAS 3: Fallback ke Kaldik / Hari Efektif + Kuota JP TP (agar selalu ada slot tanggal valid!)
                if (empty($slots)) {
                    $tpKuotaPertemuan = max(1, (int)ceil($tpTotalJp / $defaultJpPerPertemuan));
                    // Ambil daftar tanggal Efektif KBM dari hari_efektif atau kalender_pendidikan pada hari mengajar
                    $qCal = $pdo->prepare("
                        SELECT tanggal, hari FROM hari_efektif
                        WHERE id_kelas_mata_pelajaran = ? AND tahun_pelajaran = ? AND semester = ?
                          AND hari = ? AND status_hari = 'Efektif KBM'
                        ORDER BY tanggal ASC
                        LIMIT 40
                    ");
                    $qCal->execute([$idKmp, $planTahun, $planSem, $defaultHari]);
                    $calDates = $qCal->fetchAll(PDO::FETCH_ASSOC);

                    if (empty($calDates)) {
                        $qCal2 = $pdo->prepare("
                            SELECT tanggal, hari FROM kalender_pendidikan
                            WHERE tahun_pelajaran = ? AND semester = ?
                              AND hari = ? AND status_hari = 'Efektif KBM'
                            ORDER BY tanggal ASC
                            LIMIT 40
                        ");
                        $qCal2->execute([$planTahun, $planSem, $defaultHari]);
                        $calDates = $qCal2->fetchAll(PDO::FETCH_ASSOC);
                    }

                    // Hitung offset pertemuan berdasarkan urutan TP pada CP/mapel ini
                    $startPert = $maxPertemuanUsed + 1;
                    // Juga cek jika ada pertemuan yang sudah dibuat untuk TP ini agar tetap terlihat
                    $tpExistingPerts = [];
                    foreach ($existingModuls as $em) {
                        $mTpIds = parseJsonIdArray($em['tp_ids_json'] ?? null, $em['id_tp'] ?? null);
                        if (in_array($idTp, $mTpIds, true)) {
                            $tpExistingPerts[] = $em;
                        }
                    }
                    foreach ($tpExistingPerts as $em) {
                        $pKe = (int)$em['pertemuan_ke'];
                        $slots[] = [
                            'slot_key'          => 'existing_' . $em['id'],
                            'source'            => 'Modul Sudah Dibuat',
                            'jadwal_id'         => (int)($em['id_jadwal_pelajaran'] ?? 0),
                            'prosem_detail_id'  => $psRow ? (int)$psRow['prosem_detail_id'] : 0,
                            'pertemuan_ke'      => $pKe,
                            'tahun_pelajaran'   => $planTahun,
                            'semester'          => $planSem,
                            'hari'              => $em['tanggal'] ? getIndoDayFromDate($em['tanggal']) : $defaultHari,
                            'tanggal'           => $em['tanggal'] ?: '',
                            'jam_mulai'         => $defaultJamMulai,
                            'jam_selesai'       => $defaultJamSelesai,
                            'alokasi_jp'        => $defaultJpPerPertemuan,
                            'ruangan'           => $defaultRuangan,
                            'keterangan'        => 'Pertemuan ke-' . $pKe,
                            'is_used'           => true,
                            'existing_modul_id' => (int)$em['id'],
                        ];
                    }

                    $needMore = max(1, $tpKuotaPertemuan - count($tpExistingPerts));
                    for ($k = 0; $k < $needMore; $k++) {
                        $pKe = $startPert + $k;
                        $calIdx = min(max(0, count($calDates) - 1), $pKe - 1);
                        $dt = !empty($calDates[$calIdx]['tanggal']) ? $calDates[$calIdx]['tanggal'] : date('Y-m-d', strtotime('+' . ($k * 7) . ' days'));
                        $hr = !empty($calDates[$calIdx]['hari']) ? $calDates[$calIdx]['hari'] : getIndoDayFromDate($dt);
                        $existingId = $usedByPertemuan[$pKe] ?? 0;
                        $slots[] = [
                            'slot_key'          => 'kaldik_' . $pKe,
                            'source'            => !empty($calDates) ? 'Kaldik & Alokasi TP' : 'Estimasi Alokasi TP',
                            'jadwal_id'         => 0,
                            'prosem_detail_id'  => $psRow ? (int)$psRow['prosem_detail_id'] : 0,
                            'pertemuan_ke'      => $pKe,
                            'tahun_pelajaran'   => $planTahun,
                            'semester'          => $planSem,
                            'hari'              => $hr,
                            'tanggal'           => $dt,
                            'jam_mulai'         => $defaultJamMulai,
                            'jam_selesai'       => $defaultJamSelesai,
                            'alokasi_jp'        => $defaultJpPerPertemuan,
                            'ruangan'           => $defaultRuangan,
                            'keterangan'        => 'Kuota Pertemuan TP (' . ($k + 1) . '/' . $tpKuotaPertemuan . ')',
                            'is_used'           => $existingId > 0,
                            'existing_modul_id' => $existingId,
                        ];
                    }
                }
            }

            $sendJson('success', 'Slot pertemuan & kuota PROTA/PROSEM/Kaldik berhasil dikalkulasi.', [
                'source'   => $planSource,
                'cp_quota' => [
                    'total_jp'        => $cpTotalJp,
                    'kuota_pertemuan' => $cpKuotaPertemuan,
                    'terpakai'        => $cpUsedCount,
                    'sisa'            => max(0, $cpKuotaPertemuan - $cpUsedCount),
                ],
                'tp_quota' => [
                    'total_jp'         => $tpTotalJp,
                    'jp_per_pertemuan' => $defaultJpPerPertemuan,
                    'kuota_pertemuan'  => $tpKuotaPertemuan,
                    'terpakai'         => $tpUsedCount,
                    'sisa'             => max(0, $tpKuotaPertemuan - $tpUsedCount),
                    'tahun_pelajaran'  => $planTahun,
                    'semester'         => $planSem,
                ],
                'atp_list' => $atpList,
                'itp_list' => $itpList,
                'slots'    => $slots,
                'defaults' => [
                    'tahun_pelajaran' => $planTahun,
                    'semester'        => $planSem,
                    'hari'            => $defaultHari,
                    'jam_mulai'       => $defaultJamMulai,
                    'jam_selesai'     => $defaultJamSelesai,
                    'alokasi_jp'      => $defaultJpPerPertemuan,
                    'next_pertemuan'  => $maxPertemuanUsed + 1,
                ],
            ]);
        }

        /* ----------------------------------------------------------------------
         * 3. LIST CP & ELEMEN
         * ---------------------------------------------------------------------- */
        if ($action === 'list_cp') {
            $filterKmp = (int)($in['id_kmp'] ?? 0);
            $filterMapel = (int)($in['id_mapel'] ?? 0);
            $q = trim((string)($in['q'] ?? ''));

            if (empty($allowedKmpIds)) {
                $sendJson('success', 'OK', ['elemen_list' => [], 'cp_list' => []]);
            }
            $inKmpSql = implode(',', array_map('intval', $allowedKmpIds));
            $inMapelSql = !empty($allowedMapelIds) ? implode(',', array_map('intval', $allowedMapelIds)) : '0';

            $elWhere = ["(e.id_kelas_mata_pelajaran IN ($inKmpSql) OR kmp.id_mata_pelajaran IN ($inMapelSql))"];
            $elParams = [];
            if ($filterKmp > 0 && isset($kmpById[$filterKmp])) {
                $elWhere[] = "(e.id_kelas_mata_pelajaran = ? OR kmp.id_mata_pelajaran = ?)";
                $elParams[] = $filterKmp;
                $elParams[] = (int)$kmpById[$filterKmp]['id_mata_pelajaran'];
            } elseif ($filterMapel > 0) {
                $elWhere[] = "kmp.id_mata_pelajaran = ?";
                $elParams[] = $filterMapel;
            }
            $elStmt = $pdo->prepare("
                SELECT e.*, k.nama_kelas, mp.nama_mata_pelajaran, kmp.id_mata_pelajaran,
                       (SELECT COUNT(*) FROM cp WHERE cp.id_elemen = e.id) AS cp_count
                FROM elemen e
                JOIN kelas_mata_pelajaran kmp ON e.id_kelas_mata_pelajaran = kmp.id
                JOIN kelas k ON kmp.id_kelas = k.id
                JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
                WHERE " . implode(' AND ', $elWhere) . "
                ORDER BY mp.nama_mata_pelajaran ASC, k.nama_kelas ASC, e.id ASC
            ");
            $elStmt->execute($elParams);
            $elemenList = $elStmt->fetchAll(PDO::FETCH_ASSOC);

            $cpWhere = ["(c.id_kelas_mata_pelajaran IN ($inKmpSql) OR kmp.id_mata_pelajaran IN ($inMapelSql))"];
            $cpParams = [];
            if ($filterKmp > 0 && isset($kmpById[$filterKmp])) {
                $cpWhere[] = "(c.id_kelas_mata_pelajaran = ? OR kmp.id_mata_pelajaran = ?)";
                $cpParams[] = $filterKmp;
                $cpParams[] = (int)$kmpById[$filterKmp]['id_mata_pelajaran'];
            } elseif ($filterMapel > 0) {
                $cpWhere[] = "kmp.id_mata_pelajaran = ?";
                $cpParams[] = $filterMapel;
            }
            if ($q !== '') {
                $cpWhere[] = "(c.cp LIKE ? OR e.nama_elemen LIKE ? OR mp.nama_mata_pelajaran LIKE ? OR k.nama_kelas LIKE ?)";
                $like = '%' . $q . '%';
                array_push($cpParams, $like, $like, $like, $like);
            }
            $cpStmt = $pdo->prepare("
                SELECT c.*, e.nama_elemen, e.fase, k.nama_kelas, mp.nama_mata_pelajaran, kmp.id_mata_pelajaran,
                       (SELECT COUNT(*) FROM tp WHERE tp.id_cp = c.id) AS tp_count
                FROM cp c
                LEFT JOIN elemen e ON c.id_elemen = e.id
                JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id
                JOIN kelas k ON kmp.id_kelas = k.id
                JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
                WHERE " . implode(' AND ', $cpWhere) . "
                ORDER BY mp.nama_mata_pelajaran ASC, k.nama_kelas ASC, c.id ASC
            ");
            $cpStmt->execute($cpParams);
            $cpList = $cpStmt->fetchAll(PDO::FETCH_ASSOC);

            $sendJson('success', 'Daftar CP berhasil dimuat.', [
                'elemen_list' => $elemenList,
                'cp_list'     => $cpList,
            ]);
        }

        /* ----------------------------------------------------------------------
         * 4. CRUD CP & ELEMEN (KHUSUS ADMIN — SUPPORT MULTI-KELAS CHECKBOX!)
         * ---------------------------------------------------------------------- */
        if ($action === 'save_elemen') {
            $assertAdminCp();
            $id = (int)($in['id'] ?? 0);
            $idKmp = $assertKmpAccess($in['id_kelas_mata_pelajaran'] ?? 0);
            $nama = trim((string)($in['nama_elemen'] ?? ''));
            $fase = trim((string)($in['fase'] ?? '')) ?: ($kmpById[$idKmp]['fase'] ?? 'Fase E');
            $desc = trim((string)($in['deskripsi'] ?? ''));
            if ($nama === '') $sendJson('error', 'Nama elemen wajib diisi.', null, 400);

            if ($id > 0) {
                $pdo->prepare("UPDATE elemen SET id_kelas_mata_pelajaran = ?, nama_elemen = ?, fase = ?, deskripsi = ? WHERE id = ?")
                    ->execute([$idKmp, $nama, $fase, $desc, $id]);
                $sendJson('success', 'Elemen berhasil diperbarui.', ['id' => $id]);
            } else {
                $pdo->prepare("INSERT INTO elemen (id_kelas_mata_pelajaran, nama_elemen, fase, deskripsi) VALUES (?, ?, ?, ?)")
                    ->execute([$idKmp, $nama, $fase, $desc]);
                $sendJson('success', 'Elemen baru berhasil ditambahkan.', ['id' => (int)$pdo->lastInsertId()]);
            }
        }

        if ($action === 'delete_elemen') {
            $assertAdminCp();
            $id = (int)($in['id'] ?? 0);
            $cnt = $pdo->prepare("SELECT COUNT(*) FROM cp WHERE id_elemen = ?");
            $cnt->execute([$id]);
            if ((int)$cnt->fetchColumn() > 0) {
                $sendJson('error', 'Elemen masih memiliki CP terkait.', null, 400);
            }
            $pdo->prepare("DELETE FROM elemen WHERE id = ?")->execute([$id]);
            $sendJson('success', 'Elemen berhasil dihapus.');
        }

        if ($action === 'save_cp') {
            $assertAdminCp();
            $id = (int)($in['id'] ?? 0);
            $cpText = trim((string)($in['cp'] ?? ''));
            if ($cpText === '') {
                $sendJson('error', 'Deskripsi Capaian Pembelajaran (CP) wajib diisi.', null, 400);
            }

            $elemenNamaPilih = trim((string)($in['elemen_nama'] ?? ''));
            $newElemenNama   = trim((string)($in['new_elemen_nama'] ?? ''));
            $finalElemenNama = $newElemenNama !== '' ? $newElemenNama : $elemenNamaPilih;
            $faseInput       = trim((string)($in['fase'] ?? 'AUTO'));

            // Mode Edit 1 CP
            if ($id > 0) {
                $idKmp = $assertKmpAccess($in['id_kelas_mata_pelajaran'] ?? 0);
                $idElemen = (int)($in['id_elemen'] ?? 0);
                $faseRow = ($faseInput === '' || $faseInput === 'AUTO') ? ($kmpById[$idKmp]['fase'] ?? 'Fase E') : $faseInput;

                if ($finalElemenNama !== '') {
                    $cekEl = $pdo->prepare("SELECT id FROM elemen WHERE id_kelas_mata_pelajaran = ? AND nama_elemen = ? LIMIT 1");
                    $cekEl->execute([$idKmp, $finalElemenNama]);
                    $exEl = $cekEl->fetchColumn();
                    if ($exEl) {
                        $idElemen = (int)$exEl;
                    } else {
                        $pdo->prepare("INSERT INTO elemen (id_kelas_mata_pelajaran, nama_elemen, fase, deskripsi) VALUES (?, ?, ?, ?)")
                            ->execute([$idKmp, $finalElemenNama, $faseRow, '']);
                        $idElemen = (int)$pdo->lastInsertId();
                    }
                }

                $pdo->prepare("UPDATE cp SET id_kelas_mata_pelajaran = ?, id_elemen = ?, cp = ? WHERE id = ?")
                    ->execute([$idKmp, $idElemen > 0 ? $idElemen : null, $cpText, $id]);
                $sendJson('success', 'Capaian Pembelajaran (CP) berhasil diperbarui.', ['id' => $id]);
            }

            // Mode Tambah CP: MULTIPLE CHOICE KELAS/ROMBEL!
            $kmpIds = parseJsonIdArray($in['kmp_ids'] ?? ($in['id_kelas_mata_pelajaran'] ?? []));
            if (empty($kmpIds)) {
                $sendJson('error', 'Centang minimal 1 Kelas / Rombel untuk menambahkan CP.', null, 400);
            }
            foreach ($kmpIds as $kid) $assertKmpAccess($kid);

            $inserted = 0;
            $skipped = 0;
            $createdIds = [];

            $pdo->beginTransaction();
            try {
                foreach ($kmpIds as $kid) {
                    $faseRow = ($faseInput === '' || $faseInput === 'AUTO') ? ($kmpById[$kid]['fase'] ?? 'Fase E') : $faseInput;
                    $elIdForKmp = null;

                    if ($finalElemenNama !== '') {
                        $cekEl = $pdo->prepare("SELECT id FROM elemen WHERE id_kelas_mata_pelajaran = ? AND nama_elemen = ? LIMIT 1");
                        $cekEl->execute([$kid, $finalElemenNama]);
                        $exEl = $cekEl->fetchColumn();
                        if ($exEl) {
                            $elIdForKmp = (int)$exEl;
                        } else {
                            $pdo->prepare("INSERT INTO elemen (id_kelas_mata_pelajaran, nama_elemen, fase, deskripsi) VALUES (?, ?, ?, ?)")
                                ->execute([$kid, $finalElemenNama, $faseRow, '']);
                            $elIdForKmp = (int)$pdo->lastInsertId();
                        }
                    }

                    // Cegah duplikasi identik pada rombel yang sama
                    $cekCp = $pdo->prepare("SELECT id FROM cp WHERE id_kelas_mata_pelajaran = ? AND cp = ? LIMIT 1");
                    $cekCp->execute([$kid, $cpText]);
                    if ($cekCp->fetchColumn()) {
                        $skipped++;
                        continue;
                    }

                    $pdo->prepare("INSERT INTO cp (id_kelas_mata_pelajaran, id_elemen, cp) VALUES (?, ?, ?)")
                        ->execute([$kid, $elIdForKmp, $cpText]);
                    $createdIds[] = (int)$pdo->lastInsertId();
                    $inserted++;
                }
                $pdo->commit();
            } catch (Exception $eTx) {
                $pdo->rollBack();
                throw $eTx;
            }

            $msg = "Berhasil menambahkan CP ke {$inserted} kelas/rombel." . ($skipped > 0 ? " ({$skipped} kelas sudah memiliki CP yang sama.)" : '');
            $sendJson('success', $msg, [
                'inserted' => $inserted,
                'skipped'  => $skipped,
                'ids'      => $createdIds,
            ]);
        }

        if ($action === 'delete_cp') {
            $assertAdminCp();
            $id = (int)($in['id'] ?? 0);
            $cnt = $pdo->prepare("SELECT COUNT(*) FROM tp WHERE id_cp = ?");
            $cnt->execute([$id]);
            if ((int)$cnt->fetchColumn() > 0) {
                $sendJson('error', 'CP ini masih digunakan oleh Tujuan Pembelajaran (TP) Guru.', null, 400);
            }
            $pdo->prepare("DELETE FROM cp WHERE id = ?")->execute([$id]);
            $sendJson('success', 'Capaian Pembelajaran (CP) berhasil dihapus.');
        }

        if ($action === 'sync_cp_mapel') {
            $assertAdminCp();
            $sourceKmp = $assertKmpAccess($in['source_kmp'] ?? 0);
            $targetKmps = parseJsonIdArray($in['target_kmps'] ?? ($in['target_kmp'] ?? []));
            if (empty($targetKmps)) $sendJson('error', 'Pilih minimal 1 kelas tujuan.', null, 400);

            $srcCps = $pdo->prepare("
                SELECT c.*, e.nama_elemen, e.fase, e.deskripsi AS elemen_desc
                FROM cp c
                LEFT JOIN elemen e ON c.id_elemen = e.id
                WHERE c.id_kelas_mata_pelajaran = ?
                ORDER BY c.id ASC
            ");
            $srcCps->execute([$sourceKmp]);
            $rows = $srcCps->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) $sendJson('error', 'Kelas sumber belum memiliki data CP untuk disalin.', null, 400);

            $copiedCp = 0;
            $pdo->beginTransaction();
            try {
                foreach ($targetKmps as $targetKmp) {
                    if ($targetKmp === $sourceKmp) continue;
                    $targetFase = $kmpById[$targetKmp]['fase'] ?? 'Fase E';
                    foreach ($rows as $rc) {
                        $newElId = null;
                        if (!empty($rc['nama_elemen'])) {
                            $findEl = $pdo->prepare("SELECT id FROM elemen WHERE id_kelas_mata_pelajaran = ? AND nama_elemen = ? LIMIT 1");
                            $findEl->execute([$targetKmp, $rc['nama_elemen']]);
                            $exEl = $findEl->fetchColumn();
                            if ($exEl) {
                                $newElId = (int)$exEl;
                            } else {
                                $pdo->prepare("INSERT INTO elemen (id_kelas_mata_pelajaran, nama_elemen, fase, deskripsi) VALUES (?, ?, ?, ?)")
                                    ->execute([$targetKmp, $rc['nama_elemen'], $targetFase, $rc['elemen_desc'] ?? '']);
                                $newElId = (int)$pdo->lastInsertId();
                            }
                        }
                        $findCp = $pdo->prepare("SELECT id FROM cp WHERE id_kelas_mata_pelajaran = ? AND cp = ? LIMIT 1");
                        $findCp->execute([$targetKmp, $rc['cp']]);
                        if (!$findCp->fetchColumn()) {
                            $pdo->prepare("INSERT INTO cp (id_kelas_mata_pelajaran, id_elemen, cp) VALUES (?, ?, ?)")
                                ->execute([$targetKmp, $newElId, $rc['cp']]);
                            $copiedCp++;
                        }
                    }
                }
                $pdo->commit();
            } catch (Exception $eTx) {
                $pdo->rollBack();
                throw $eTx;
            }
            $sendJson('success', "Sinkronisasi selesai: {$copiedCp} CP berhasil disalin ke kelas tujuan.", ['copied_cp' => $copiedCp]);
        }

        /* ----------------------------------------------------------------------
         * 5. LIST & CRUD TP, ATP, ITP (KHUSUS GURU — TIDAK ADA DI ADMIN)
         * ---------------------------------------------------------------------- */
        if ($action === 'list_tp') {
            $assertCanManageTp();
            $filterKmp = (int)($in['id_kmp'] ?? 0);
            $filterCp = (int)($in['id_cp'] ?? 0);
            $q = trim((string)($in['q'] ?? ''));

            if (empty($allowedKmpIds)) {
                $sendJson('success', 'OK', ['tp_list' => [], 'cp_options' => []]);
            }
            $inKmpSql = implode(',', array_map('intval', $allowedKmpIds));
            $inMapelSql = !empty($allowedMapelIds) ? implode(',', array_map('intval', $allowedMapelIds)) : '0';

            // Selalu kembalikan SEMUA CP yang dapat diakses guru (tanpa terpotong filter rombel)
            // agar saat membuat/mengedit TP, seluruh CP Induk tampil lengkap.
            $cpOptStmt = $pdo->prepare("
                SELECT c.id, c.id_kelas_mata_pelajaran, c.cp, e.nama_elemen, e.fase, k.nama_kelas, mp.nama_mata_pelajaran
                FROM cp c
                LEFT JOIN elemen e ON c.id_elemen = e.id
                JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id
                JOIN kelas k ON kmp.id_kelas = k.id
                JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
                WHERE (c.id_kelas_mata_pelajaran IN ($inKmpSql) OR kmp.id_mata_pelajaran IN ($inMapelSql))
                ORDER BY mp.nama_mata_pelajaran ASC, k.nama_kelas ASC, c.id ASC
            ");
            $cpOptStmt->execute();
            $cpOptions = $cpOptStmt->fetchAll(PDO::FETCH_ASSOC);

            $tpWhere = ["(c.id_kelas_mata_pelajaran IN ($inKmpSql) OR kmp.id_mata_pelajaran IN ($inMapelSql))"];
            $tpParams = [];
            if ($filterKmp > 0 && isset($kmpById[$filterKmp])) {
                $tpWhere[] = "(c.id_kelas_mata_pelajaran = ? OR kmp.id_mata_pelajaran = ?)";
                $tpParams[] = $filterKmp;
                $tpParams[] = (int)$kmpById[$filterKmp]['id_mata_pelajaran'];
            }
            if ($filterCp > 0) {
                $tpWhere[] = "t.id_cp = ?";
                $tpParams[] = $filterCp;
            }
            if ($q !== '') {
                $tpWhere[] = "(t.tp LIKE ? OR t.kode_tp LIKE ? OR t.materi_pokok LIKE ? OR c.cp LIKE ? OR e.nama_elemen LIKE ?)";
                $like = '%' . $q . '%';
                array_push($tpParams, $like, $like, $like, $like, $like);
            }

            $tpStmt = $pdo->prepare("
                SELECT t.*, b.nama_bab AS bab_nama, b.nomor_bab,
                       c.id_kelas_mata_pelajaran, c.cp AS cp_text, e.nama_elemen, e.fase,
                       k.nama_kelas, mp.nama_mata_pelajaran, kmp.id_mata_pelajaran
                FROM tp t
                LEFT JOIN bab_materi b ON t.id_bab = b.id
                JOIN cp c ON t.id_cp = c.id
                LEFT JOIN elemen e ON c.id_elemen = e.id
                JOIN kelas_mata_pelajaran kmp ON c.id_kelas_mata_pelajaran = kmp.id
                JOIN kelas k ON kmp.id_kelas = k.id
                JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
                WHERE " . implode(' AND ', $tpWhere) . "
                ORDER BY mp.nama_mata_pelajaran ASC, k.nama_kelas ASC, COALESCE(b.nomor_bab, 999) ASC, t.id ASC
            ");
            $tpStmt->execute($tpParams);
            $tpList = $tpStmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($tpList)) {
                $tpIds = array_map(function ($r) { return (int)$r['id']; }, $tpList);
                $inTp = implode(',', $tpIds);
                $atpByTp = [];
                foreach ($pdo->query("SELECT * FROM atp WHERE id_tp IN ($inTp) ORDER BY urutan ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) as $a) {
                    $atpByTp[(int)$a['id_tp']][] = $a;
                }
                $itpByTp = [];
                foreach ($pdo->query("SELECT * FROM itp WHERE id_tp IN ($inTp) ORDER BY urutan ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) as $i) {
                    $itpByTp[(int)$i['id_tp']][] = $i;
                }
                foreach ($tpList as &$t) {
                    $tid = (int)$t['id'];
                    $t['id'] = $tid;
                    $t['id_cp'] = (int)$t['id_cp'];
                    $t['id_bab'] = !empty($t['id_bab']) ? (int)$t['id_bab'] : 0;
                    $t['bab_nama'] = trim((string)($t['bab_nama'] ?: ($t['materi_pokok'] ?? '')));
                    $t['id_kelas_mata_pelajaran'] = (int)$t['id_kelas_mata_pelajaran'];
                    $t['alokasi_jam'] = (int)($t['alokasi_jam'] ?: 2);
                    $t['atp_list'] = $atpByTp[$tid] ?? [];
                    $t['itp_list'] = $itpByTp[$tid] ?? [];
                }
                unset($t);
            }

            // Daftar Bab / Lingkup Materi unik yang sudah ada untuk dropdown & pill cepat pada Modal TP
            $babList = [];
            try {
                $babStmt = $pdo->query("
                    SELECT b.id, b.id_kelas_mata_pelajaran, b.id_cp, b.nomor_bab, b.nama_bab,
                           kmp.id_mata_pelajaran,
                           (SELECT COUNT(*) FROM tp t2 WHERE t2.id_bab = b.id) AS tp_count
                    FROM bab_materi b
                    JOIN kelas_mata_pelajaran kmp ON b.id_kelas_mata_pelajaran = kmp.id
                    WHERE b.id_kelas_mata_pelajaran IN ($inKmpSql) OR kmp.id_mata_pelajaran IN ($inMapelSql)
                    ORDER BY b.nomor_bab ASC, b.id ASC
                ");
                $babList = $babStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Exception $eBabL) {}

            $sendJson('success', 'Daftar TP berhasil dimuat.', [
                'tp_list'    => $tpList,
                'cp_options' => $cpOptions,
                'bab_list'   => $babList,
            ]);
        }

        if ($action === 'save_tp') {
            $assertCanManageTp();
            $id = (int)($in['id'] ?? 0);
            $idCp = (int)($in['id_cp'] ?? 0);
            $kodeTp = trim((string)($in['kode_tp'] ?? ''));
            $materiPokok = trim((string)($in['materi_pokok'] ?? ''));
            $tpText = trim((string)($in['tp'] ?? ''));
            $alokasiJam = max(1, (int)($in['alokasi_jam'] ?? 2));

            if ($idCp <= 0 || $tpText === '') {
                $sendJson('error', 'CP induk dan deskripsi Tujuan Pembelajaran (TP) wajib diisi.', null, 400);
            }
            $cpRow = $assertCpReadable($idCp);
            $idKmpTp = (int)$cpRow['id_kelas_mata_pelajaran'];

            // Otomatis tautkan/buat Bab (Lingkup Materi) di tabel bab_materi agar 1 Bab menaungi banyak TP
            $idBab = null;
            if ($materiPokok !== '') {
                $babRes = resolveOrCreateBab($pdo, $idKmpTp, $idCp, $materiPokok);
                if ($babRes['id'] > 0) {
                    $idBab = $babRes['id'];
                    $materiPokok = $babRes['nama_bab'];
                }
            }

            if ($kodeTp === '') {
                $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM tp WHERE id_cp = ?");
                $cntStmt->execute([$idCp]);
                $kodeTp = 'TP.' . ((int)$cntStmt->fetchColumn() + 1);
            }

            if ($id > 0) {
                $pdo->prepare("UPDATE tp SET id_cp = ?, id_bab = ?, kode_tp = ?, tp = ?, materi_pokok = ?, alokasi_jam = ? WHERE id = ?")
                    ->execute([$idCp, $idBab, $kodeTp, $tpText, $materiPokok, $alokasiJam, $id]);
                $savedId = $id;
                $msg = 'Tujuan Pembelajaran (TP) berhasil diperbarui.';
                // Sinkronkan Bab pada modul_ajar yang memakai TP ini
                if ($idBab || $materiPokok !== '') {
                    try {
                        $pdo->prepare("UPDATE modul_ajar SET id_bab = ?, nama_bab = ? WHERE id_tp = ?")
                            ->execute([$idBab, $materiPokok ?: null, $savedId]);
                    } catch (Exception $eSyncMb) {}
                }
            } else {
                $pdo->prepare("INSERT INTO tp (id_cp, id_bab, kode_tp, tp, materi_pokok, alokasi_jam) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$idCp, $idBab, $kodeTp, $tpText, $materiPokok, $alokasiJam]);
                $savedId = (int)$pdo->lastInsertId();
                $msg = 'Tujuan Pembelajaran (TP) baru berhasil disimpan.';
            }

            $initAtp = trim((string)($in['initial_atp'] ?? ''));
            if ($initAtp !== '' && $id === 0) {
                $pdo->prepare("INSERT INTO atp (id_tp, atp, urutan) VALUES (?, ?, 1)")->execute([$savedId, $initAtp]);
            }
            $initItp = trim((string)($in['initial_itp'] ?? ''));
            if ($initItp !== '' && $id === 0) {
                $pdo->prepare("INSERT INTO itp (id_tp, kode_itp, itp, urutan) VALUES (?, ?, ?, 1)")->execute([$savedId, $kodeTp . '.1', $initItp]);
            }

            $sendJson('success', $msg, [
                'id'                      => $savedId,
                'id_cp'                   => $idCp,
                'id_bab'                  => $idBab ?: 0,
                'id_kelas_mata_pelajaran' => $idKmpTp,
                'kode_tp'                 => $kodeTp,
                'tp'                      => $tpText,
                'materi_pokok'            => $materiPokok,
                'bab_nama'                => $materiPokok,
                'alokasi_jam'             => $alokasiJam,
            ]);
        }

        if ($action === 'delete_tp') {
            $assertCanManageTp();
            $id = (int)($in['id'] ?? 0);
            $s = $pdo->prepare("SELECT id, id_cp FROM tp WHERE id = ?");
            $s->execute([$id]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'TP tidak ditemukan.', null, 404);
            $assertCpReadable($row['id_cp']);

            $pdo->beginTransaction();
            try {
                $pdo->prepare("DELETE FROM itp WHERE id_tp = ?")->execute([$id]);
                $pdo->prepare("DELETE FROM atp WHERE id_tp = ?")->execute([$id]);
                $pdo->prepare("DELETE FROM tp WHERE id = ?")->execute([$id]);
                $pdo->commit();
            } catch (Exception $eTx) {
                $pdo->rollBack();
                throw $eTx;
            }
            $sendJson('success', 'Tujuan Pembelajaran (TP) beserta ATP & ITP terkait berhasil dihapus.');
        }

        if ($action === 'save_atp') {
            $assertCanManageTp();
            $id = (int)($in['id'] ?? 0);
            $idTp = (int)($in['id_tp'] ?? 0);
            $atpText = trim((string)($in['atp'] ?? ''));
            $urutan = max(1, (int)($in['urutan'] ?? 1));
            if ($idTp <= 0 || $atpText === '') $sendJson('error', 'TP dan uraian ATP wajib diisi.', null, 400);

            $chk = $pdo->prepare("SELECT id_cp FROM tp WHERE id = ?");
            $chk->execute([$idTp]);
            $idCpFound = (int)$chk->fetchColumn();
            if ($idCpFound <= 0) $sendJson('error', 'TP tidak ditemukan.', null, 404);
            $assertCpReadable($idCpFound);

            if ($id > 0) {
                $pdo->prepare("UPDATE atp SET atp = ?, urutan = ? WHERE id = ?")->execute([$atpText, $urutan, $id]);
                $sendJson('success', 'ATP berhasil diperbarui.', ['id' => $id]);
            } else {
                $pdo->prepare("INSERT INTO atp (id_tp, atp, urutan) VALUES (?, ?, ?)")->execute([$idTp, $atpText, $urutan]);
                $sendJson('success', 'ATP baru berhasil ditambahkan.', ['id' => (int)$pdo->lastInsertId()]);
            }
        }

        if ($action === 'delete_atp') {
            $assertCanManageTp();
            $id = (int)($in['id'] ?? 0);
            $chk = $pdo->prepare("SELECT t.id_cp FROM atp a JOIN tp t ON a.id_tp = t.id WHERE a.id = ?");
            $chk->execute([$id]);
            $idCpFound = (int)$chk->fetchColumn();
            if ($idCpFound <= 0) $sendJson('error', 'ATP tidak ditemukan.', null, 404);
            $assertCpReadable($idCpFound);
            $pdo->prepare("DELETE FROM atp WHERE id = ?")->execute([$id]);
            $sendJson('success', 'ATP berhasil dihapus.');
        }

        if ($action === 'save_itp') {
            $assertCanManageTp();
            $id = (int)($in['id'] ?? 0);
            $idTp = (int)($in['id_tp'] ?? 0);
            $kodeItp = trim((string)($in['kode_itp'] ?? ''));
            $itpText = trim((string)($in['itp'] ?? ''));
            $descKet = trim((string)($in['deskripsi_ketercapaian'] ?? ''));
            $urutan = max(1, (int)($in['urutan'] ?? 1));
            if ($idTp <= 0 || $itpText === '') $sendJson('error', 'TP dan uraian Indikator (ITP) wajib diisi.', null, 400);

            $chk = $pdo->prepare("SELECT id_cp FROM tp WHERE id = ?");
            $chk->execute([$idTp]);
            $idCpFound = (int)$chk->fetchColumn();
            if ($idCpFound <= 0) $sendJson('error', 'TP tidak ditemukan.', null, 404);
            $assertCpReadable($idCpFound);

            if ($id > 0) {
                $pdo->prepare("UPDATE itp SET kode_itp = ?, itp = ?, deskripsi_ketercapaian = ?, urutan = ? WHERE id = ?")
                    ->execute([$kodeItp, $itpText, $descKet, $urutan, $id]);
                $sendJson('success', 'Indikator Ketercapaian (ITP) berhasil diperbarui.', ['id' => $id]);
            } else {
                $pdo->prepare("INSERT INTO itp (id_tp, kode_itp, itp, deskripsi_ketercapaian, urutan) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$idTp, $kodeItp, $itpText, $descKet, $urutan]);
                $sendJson('success', 'Indikator Ketercapaian (ITP) baru berhasil ditambahkan.', ['id' => (int)$pdo->lastInsertId()]);
            }
        }

        if ($action === 'delete_itp') {
            $assertCanManageTp();
            $id = (int)($in['id'] ?? 0);
            $chk = $pdo->prepare("SELECT t.id_cp FROM itp i JOIN tp t ON i.id_tp = t.id WHERE i.id = ?");
            $chk->execute([$id]);
            $idCpFound = (int)$chk->fetchColumn();
            if ($idCpFound <= 0) $sendJson('error', 'ITP tidak ditemukan.', null, 404);
            $assertCpReadable($idCpFound);
            $pdo->prepare("DELETE FROM itp WHERE id = ?")->execute([$id]);
            $sendJson('success', 'Indikator Ketercapaian (ITP) berhasil dihapus.');
        }

        /* ----------------------------------------------------------------------
         * 5B. PENGATURAN KHUSUS DOKUMEN ATP (TERPISAH DARI MODUL AJAR)
         * ---------------------------------------------------------------------- */
        if ($action === 'get_atp_settings') {
            $idKmp = $assertKmpAccess($in['id_kmp'] ?? 0);
            $kmpInfo = $kmpById[$idKmp] ?? null;
            if (!$kmpInfo) $sendJson('error', 'Data kelas & mata pelajaran tidak ditemukan.', null, 404);
            $idMapelKmp = (int)$kmpInfo['id_mata_pelajaran'];

            $settings = [
                'id_kelas_mata_pelajaran' => $idKmp,
                'tahun_penyusunan'        => $kmpInfo['tahun_pelajaran'] ?: $defaultTahunAktif,
                'jenjang_sekolah'         => '',
                'nomor_cp'                => 'Nomor : 32 Tahun 2024',
                'cp_umum_fase'            => '',
                'jp_per_pekan'            => 3,
            ];
            $stS = $pdo->prepare("SELECT * FROM atp_settings WHERE id_kelas_mata_pelajaran = ? LIMIT 1");
            $stS->execute([$idKmp]);
            $sRow = $stS->fetch(PDO::FETCH_ASSOC);
            if ($sRow) {
                $settings['tahun_penyusunan'] = $sRow['tahun_penyusunan'] ?: $settings['tahun_penyusunan'];
                $settings['jenjang_sekolah']  = (string)($sRow['jenjang_sekolah'] ?? '');
                $settings['nomor_cp']         = $sRow['nomor_cp'] ?: $settings['nomor_cp'];
                $settings['cp_umum_fase']     = (string)($sRow['cp_umum_fase'] ?? '');
                $settings['jp_per_pekan']     = max(1, (int)($sRow['jp_per_pekan'] ?: 3));
            } else {
                try {
                    $stJp = $pdo->prepare("SELECT SUM(jp_per_minggu) FROM alokasi_hari_mengajar WHERE id_kelas_mata_pelajaran = ?");
                    $stJp->execute([$idKmp]);
                    $jSum = (int)$stJp->fetchColumn();
                    if ($jSum > 0) $settings['jp_per_pekan'] = $jSum;
                } catch (Exception $eJp) {}
            }

            // Ambil semua Bab yang digunakan pada TP di KMP/mapel ini
            $babStmt = $pdo->prepare("
                SELECT b.id, b.id_kelas_mata_pelajaran, b.nomor_bab, b.nama_bab, b.atp_semester, b.atp_pekan, b.atp_kata_kunci,
                       b.atp_alur_cp, b.atp_profil_pancasila, b.atp_glosarium,
                       e.nama_elemen, c.cp AS cp_default,
                       COUNT(t.id) AS tp_count,
                       COALESCE(SUM(t.alokasi_jam), 0) AS total_jp
                FROM bab_materi b
                JOIN kelas_mata_pelajaran kmp ON b.id_kelas_mata_pelajaran = kmp.id
                LEFT JOIN cp c ON b.id_cp = c.id
                LEFT JOIN elemen e ON c.id_elemen = e.id
                LEFT JOIN tp t ON t.id_bab = b.id
                WHERE b.id_kelas_mata_pelajaran = ? OR kmp.id_mata_pelajaran = ?
                GROUP BY b.id
                HAVING tp_count > 0 OR b.id_kelas_mata_pelajaran = ?
                ORDER BY COALESCE(b.nomor_bab, 999) ASC, b.id ASC
            ");
            $babStmt->execute([$idKmp, $idMapelKmp, $idKmp]);
            $babRows = $babStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $sendJson('success', 'Pengaturan ATP berhasil dimuat.', [
                'kmp_info' => $kmpInfo,
                'settings' => $settings,
                'babs'     => $babRows,
            ]);
        }

        if ($action === 'save_atp_settings') {
            $assertCanManageTp();
            $idKmp = $assertKmpAccess($in['id_kelas_mata_pelajaran'] ?? ($in['id_kmp'] ?? 0));
            $tahunPen = trim((string)($in['tahun_penyusunan'] ?? '')) ?: $defaultTahunAktif;
            $jenjang  = trim((string)($in['jenjang_sekolah'] ?? ''));
            $nomorCp  = trim((string)($in['nomor_cp'] ?? '')) ?: 'Nomor : 32 Tahun 2024';
            $cpUmum   = trim((string)($in['cp_umum_fase'] ?? ''));
            $jpPekan  = max(1, min(20, (int)($in['jp_per_pekan'] ?? 3)));

            $pdo->beginTransaction();
            try {
                $pdo->prepare("
                    INSERT INTO atp_settings (id_kelas_mata_pelajaran, tahun_penyusunan, jenjang_sekolah, nomor_cp, cp_umum_fase, jp_per_pekan)
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        tahun_penyusunan = VALUES(tahun_penyusunan),
                        jenjang_sekolah = VALUES(jenjang_sekolah),
                        nomor_cp = VALUES(nomor_cp),
                        cp_umum_fase = VALUES(cp_umum_fase),
                        jp_per_pekan = VALUES(jp_per_pekan)
                ")->execute([$idKmp, $tahunPen, $jenjang, $nomorCp, $cpUmum, $jpPekan]);

                $babsIn = $in['babs'] ?? [];
                if (is_array($babsIn)) {
                    $updBab = $pdo->prepare("
                        UPDATE bab_materi
                        SET nomor_bab = ?, atp_semester = ?, atp_pekan = ?, atp_kata_kunci = ?,
                            atp_alur_cp = ?, atp_profil_pancasila = ?, atp_glosarium = ?
                        WHERE id = ?
                    ");
                    foreach ($babsIn as $b) {
                        $bid = (int)($b['id'] ?? 0);
                        if ($bid <= 0) continue;
                        $noBab = max(1, (int)($b['nomor_bab'] ?? 1));
                        $sem = (strtolower(trim((string)($b['atp_semester'] ?? 'Ganjil'))) === 'genap') ? 'Genap' : 'Ganjil';
                        $pekan = (int)($b['atp_pekan'] ?? 0);
                        $pekanVal = $pekan > 0 ? $pekan : null;
                        $kataKunci = trim((string)($b['atp_kata_kunci'] ?? '')) ?: null;
                        $alurCp = trim((string)($b['atp_alur_cp'] ?? '')) ?: null;
                        $p5 = trim((string)($b['atp_profil_pancasila'] ?? '')) ?: null;
                        $glos = trim((string)($b['atp_glosarium'] ?? '')) ?: null;
                        $updBab->execute([$noBab, $sem, $pekanVal, $kataKunci, $alurCp, $p5, $glos, $bid]);
                    }
                }
                $pdo->commit();
            } catch (Exception $eTx) {
                $pdo->rollBack();
                throw $eTx;
            }
            $sendJson('success', 'Pengaturan khusus ATP berhasil disimpan (terpisah dari Modul Ajar).');
        }

        /* ----------------------------------------------------------------------
         * 5C. AUTO-MERGE MODEL + METODE PEMBELAJARAN VIA includes/pedagogy-merger.php
         * ---------------------------------------------------------------------- */
        if ($action === 'merge_pedagogy') {
            $modelIds = parseJsonIdArray($in['model_ids'] ?? []);
            $metodeIds = parseJsonIdArray($in['metode_ids'] ?? []);

            $modelsPayload = [];
            if (!empty($modelIds)) {
                $inM = implode(',', array_map('intval', $modelIds));
                $mRows = [];
                foreach ($pdo->query("SELECT id, nama_model, sintaks FROM model_pembelajaran WHERE id IN ($inM)")->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                    $mRows[(int)$mr['id']] = $mr;
                }
                $stByM = [];
                $seenSt = [];
                foreach ($pdo->query("SELECT id_model_pembelajaran, tahap_ke, nama_fase, aktivitas_guru, aktivitas_siswa FROM sintaks_model_pembelajaran WHERE id_model_pembelajaran IN ($inM) ORDER BY id_model_pembelajaran ASC, tahap_ke ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                    $mk = (int)$sr['id_model_pembelajaran'];
                    $dk = $mk . ':' . (int)$sr['tahap_ke'];
                    if (isset($seenSt[$dk])) continue;
                    $seenSt[$dk] = true;
                    $stByM[$mk][] = $sr;
                }
                foreach ($modelIds as $mid) {
                    if (isset($mRows[$mid])) {
                        $modelsPayload[] = [
                            'id'            => $mid,
                            'nama_model'    => $mRows[$mid]['nama_model'],
                            'sintaks'       => $mRows[$mid]['sintaks'] ?? '',
                            'sintaks_steps' => $stByM[$mid] ?? [],
                        ];
                    }
                }
            }

            $metodesPayload = [];
            if (!empty($metodeIds)) {
                $inMt = implode(',', array_map('intval', $metodeIds));
                $mtRows = [];
                foreach ($pdo->query("SELECT id, nama_metode, deskripsi, langkah_langkah, rekomendasi_penerapan FROM metode_pembelajaran WHERE id IN ($inMt)")->fetchAll(PDO::FETCH_ASSOC) as $mtr) {
                    $mtRows[(int)$mtr['id']] = $mtr;
                }
                foreach ($metodeIds as $mtid) {
                    if (isset($mtRows[$mtid])) $metodesPayload[] = $mtRows[$mtid];
                }
            }

            $merged = ilmuna_merge_pedagogy_sintaks($modelsPayload, $metodesPayload);
            $sendJson('success', 'Sintaks model & metode berhasil dilebur menjadi 1 alur terpadu.', $merged);
        }

        /* ----------------------------------------------------------------------
         * 6. LIST MODUL AJAR PER KMP & KURIKULUM KMP & DETAIL MODUL
         * ---------------------------------------------------------------------- */
        if ($action === 'list_modul') {
            $idKmp = $assertKmpAccess($in['id_kmp'] ?? 0);
            $statusFilter = trim((string)($in['status'] ?? ''));
            $tahunFilter = trim((string)($in['tahun'] ?? ''));
            $q = trim((string)($in['q'] ?? ''));

            $kmpInfo = $kmpById[$idKmp] ?? null;
            if (!$kmpInfo) $sendJson('error', 'Data kelas & mata pelajaran tidak ditemukan.', null, 404);

            $curReady = $fetchCurriculumForKmp($idKmp);
            $cpCount = count($curReady['cp_list']);
            $tpCount = count($curReady['tp_list']);

            $maxPStmt = $pdo->prepare("SELECT COALESCE(MAX(pertemuan_ke), 0) FROM modul_ajar WHERE id_kelas_mata_pelajaran = ? AND COALESCE(status, 'Draft') != 'Archived'");
            $maxPStmt->execute([$idKmp]);
            $nextPertemuan = (int)$maxPStmt->fetchColumn() + 1;

            $where = ["ma.id_kelas_mata_pelajaran = ?", "COALESCE(ma.status, 'Draft') != 'Archived'"];
            $params = [$idKmp];
            if ($statusFilter === 'Final') {
                $where[] = "COALESCE(ma.meeting_status, 'berjalan') = 'final'";
            } elseif (in_array($statusFilter, ['Draft', 'Published'], true)) {
                $where[] = "ma.status = ?";
                $params[] = $statusFilter;
                if ($statusFilter === 'Published') {
                    $where[] = "COALESCE(ma.meeting_status, 'berjalan') != 'final'";
                }
            }
            if ($tahunFilter !== '') {
                $where[] = "COALESCE(ma.tahun_pelajaran, '2026/2027') = ?";
                $params[] = $tahunFilter;
            }
            if ($q !== '') {
                $where[] = "(ma.judul_modul LIKE ? OR CAST(ma.pertemuan_ke AS CHAR) LIKE ? OR ma.tp_custom LIKE ?)";
                $like = '%' . $q . '%';
                array_push($params, $like, $like, $like);
            }

            $stmt = $pdo->prepare("
                SELECT ma.*,
                       mp_mod.nama_model AS primary_model_name,
                       mt_mod.nama_metode AS primary_metode_name,
                       tp_rel.kode_tp AS primary_kode_tp
                FROM modul_ajar ma
                LEFT JOIN model_pembelajaran mp_mod ON ma.id_model_pembelajaran = mp_mod.id
                LEFT JOIN metode_pembelajaran mt_mod ON ma.id_metode_pembelajaran = mt_mod.id
                LEFT JOIN tp tp_rel ON ma.id_tp = tp_rel.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY ma.pertemuan_ke ASC, ma.id DESC
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $modulList = [];
            foreach ($rows as $r) $modulList[] = normalizeModulRow($pdo, $r);
            enrichModulRowsWithBabAndPedagogy($pdo, $modulList);

            $babSuggestions = [];
            foreach ($modulList as $ml) {
                if (!empty($ml['bab_label'])) $babSuggestions[$ml['bab_label']] = true;
            }

            $siblings = [];
            foreach ($kmpRows as $kr) {
                if ((int)$kr['id_mata_pelajaran'] === (int)$kmpInfo['id_mata_pelajaran']) {
                    $siblings[] = [
                        'id_kmp'     => (int)$kr['id_kmp'],
                        'nama_kelas' => $kr['nama_kelas'],
                        'fase'       => $kr['fase'],
                    ];
                }
            }

            $sendJson('success', 'Daftar pertemuan modul ajar dimuat.', [
                'kmp_info'        => $kmpInfo,
                'siblings'        => $siblings,
                'cp_count'        => $cpCount,
                'tp_count'        => $tpCount,
                'next_pertemuan'  => $nextPertemuan,
                'modul_list'      => $modulList,
                'bab_suggestions' => array_keys($babSuggestions),
            ]);
        }

        if ($action === 'get_bab_detail') {
            $idKmp = $assertKmpAccess($in['id_kmp'] ?? 0);
            $babKeyReq = trim((string)($in['bab_key'] ?? ''));
            $kmpInfo = $kmpById[$idKmp] ?? null;
            if (!$kmpInfo) $sendJson('error', 'Data kelas & mata pelajaran tidak ditemukan.', null, 404);

            $stAll = $pdo->prepare("SELECT * FROM modul_ajar WHERE id_kelas_mata_pelajaran = ? AND COALESCE(status, 'Draft') != 'Archived' ORDER BY pertemuan_ke ASC, id ASC");
            $stAll->execute([$idKmp]);
            $normList = [];
            foreach ($stAll->fetchAll(PDO::FETCH_ASSOC) as $r) $normList[] = normalizeModulRow($pdo, $r);
            enrichModulRowsWithBabAndPedagogy($pdo, $normList);

            $filtered = [];
            $babTitle = 'Bab 1';
            foreach ($normList as $nm) {
                if ($babKeyReq === '' || $babKeyReq === '__all__' || $nm['bab_key'] === $babKeyReq) {
                    $filtered[] = $nm;
                    if ($babTitle === 'Bab 1' && !empty($nm['bab_label'])) $babTitle = $nm['bab_label'];
                }
            }
            if (empty($filtered)) $sendJson('error', 'Belum ada pertemuan modul ajar pada Bab ini.', null, 404);

            $allCpById = [];
            $flatFiltered = flattenModulsToMeetings($filtered);
            foreach ($flatFiltered as $fm) {
                foreach (($fm['cp_rows_resolved'] ?? []) as $cpr) {
                    $allCpById[(int)$cpr['id']] = $cpr;
                }
            }

            $sendJson('success', 'Detail Modul Ajar Per Bab dimuat.', [
                'bab_key'     => $babKeyReq ?: $filtered[0]['bab_key'],
                'bab_title'   => $babTitle,
                'kmp_info'    => $kmpInfo,
                'sekolah'     => [
                    'nama_sekolah' => $identitasSekolah['nama_sekolah'] ?? 'Satuan Pendidikan',
                ],
                'all_cp_rows' => array_values($allCpById),
                'meetings'    => $flatFiltered,
            ]);
        }

        if ($action === 'get_kmp_curriculum') {
            $idKmp = $assertKmpAccess($in['id_kmp'] ?? 0);
            $cur = $fetchCurriculumForKmp($idKmp);
            $maxPStmt = $pdo->prepare("SELECT COALESCE(MAX(pertemuan_ke), 0) FROM modul_ajar WHERE id_kelas_mata_pelajaran = ? AND COALESCE(status, 'Draft') != 'Archived'");
            $maxPStmt->execute([$idKmp]);
            $maxP1 = (int)$maxPStmt->fetchColumn();
            $maxP2 = 0;
            try {
                $maxP2Stmt = $pdo->prepare("SELECT COALESCE(MAX(mp.pertemuan_ke), 0) FROM modul_ajar_pertemuan mp JOIN modul_ajar ma ON mp.id_modul_ajar = ma.id WHERE ma.id_kelas_mata_pelajaran = ? AND COALESCE(ma.status, 'Draft') != 'Archived'");
                $maxP2Stmt->execute([$idKmp]);
                $maxP2 = (int)$maxP2Stmt->fetchColumn();
            } catch (Exception $eMaxP2) {}
            $nextP = max($maxP1, $maxP2) + 1;

            $sendJson('success', 'Kurikulum KMP dimuat.', [
                'cp_list'        => $cur['cp_list'],
                'tp_list'        => $cur['tp_list'],
                'mapel_fallback' => $cur['mapel_fallback'],
                'next_pertemuan' => $nextP,
                'fase'           => $kmpById[$idKmp]['fase'] ?? 'Fase E',
            ]);
        }

        if ($action === 'list_archived_modul') {
            $assertAdminCp();
            $idKmpFilter = (int)($in['id_kmp'] ?? 0);
            $tahunFilter = trim((string)($in['tahun'] ?? ''));
            $q = trim((string)($in['q'] ?? ''));

            $where = ["ma.status = 'Archived'"];
            $params = [];
            if ($idKmpFilter > 0) {
                $where[] = "ma.id_kelas_mata_pelajaran = ?";
                $params[] = $idKmpFilter;
            }
            if ($tahunFilter !== '') {
                $where[] = "COALESCE(ma.tahun_pelajaran, '2026/2027') = ?";
                $params[] = $tahunFilter;
            }
            if ($q !== '') {
                $where[] = "(ma.judul_modul LIKE ? OR CAST(ma.pertemuan_ke AS CHAR) LIKE ? OR mp.nama_mata_pelajaran LIKE ? OR k.nama_kelas LIKE ? OR COALESCE(g.nama_guru, '') LIKE ?)";
                $like = '%' . $q . '%';
                array_push($params, $like, $like, $like, $like, $like);
            }

            $stmt = $pdo->prepare("
                SELECT ma.*,
                       k.nama_kelas,
                       mp.nama_mata_pelajaran,
                       mp.kode_mapel,
                       COALESCE(g.nama_guru, 'Dewan Guru') AS nama_guru,
                       mp_mod.nama_model AS primary_model_name,
                       mt_mod.nama_metode AS primary_metode_name,
                       tp_rel.kode_tp AS primary_kode_tp
                FROM modul_ajar ma
                JOIN kelas_mata_pelajaran kmp ON ma.id_kelas_mata_pelajaran = kmp.id
                JOIN kelas k ON kmp.id_kelas = k.id
                JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
                LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
                LEFT JOIN guru g ON gmp.id_guru = g.id
                LEFT JOIN model_pembelajaran mp_mod ON ma.id_model_pembelajaran = mp_mod.id
                LEFT JOIN metode_pembelajaran mt_mod ON ma.id_metode_pembelajaran = mt_mod.id
                LEFT JOIN tp tp_rel ON ma.id_tp = tp_rel.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY ma.updated_at DESC, ma.id DESC
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $modulList = [];
            foreach ($rows as $r) $modulList[] = normalizeModulRow($pdo, $r);
            enrichModulRowsWithBabAndPedagogy($pdo, $modulList);

            $sendJson('success', 'Daftar arsip modul ajar dimuat.', [
                'modul_list' => $modulList,
                'total'      => count($modulList),
            ]);
        }

        if ($action === 'get_modul_detail') {
            $id = (int)($in['id'] ?? 0);
            $stmt = $pdo->prepare("
                SELECT ma.*, kmp.id_kelas, k.nama_kelas, mp.nama_mata_pelajaran, mp.kode_mapel, kmp.id_mata_pelajaran,
                       COALESCE(g.nama_guru, 'Dewan Guru') AS nama_guru
                FROM modul_ajar ma
                JOIN kelas_mata_pelajaran kmp ON ma.id_kelas_mata_pelajaran = kmp.id
                JOIN kelas k ON kmp.id_kelas = k.id
                JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
                LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
                LEFT JOIN guru g ON gmp.id_guru = g.id
                WHERE ma.id = ?
                LIMIT 1
            ");
            $stmt->execute([$id]);
            $raw = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$raw) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            if ($activeRole === 'guru' && ($raw['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini telah diarsipkan oleh Administrator.', null, 404);
            }

            $idKmp = $assertKmpAccess($raw['id_kelas_mata_pelajaran']);
            $modul = normalizeModulRow($pdo, $raw);
            $singleArr = [$modul];
            enrichModulRowsWithBabAndPedagogy($pdo, $singleArr);
            $modul = $singleArr[0];
            $cur = $fetchCurriculumForKmp($idKmp);

            // Ambil Tugas & Proyek yang tertaut dengan Modul Ajar ini
            $tugasList = [];
            try {
                $tStmt = $pdo->prepare("SELECT id, judul_tugas, jenis_tugas, tanggal_deadline, status_tugas FROM tugas WHERE id_modul_ajar = ? ORDER BY tanggal_deadline ASC, id DESC");
                $tStmt->execute([$id]);
                $tugasList = $tStmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $eT) {}

            $proyekList = [];
            try {
                $pStmt = $pdo->prepare("SELECT id, nama_proyek, tema_proyek, jenis_proyek, jadwal_mulai, jadwal_selesai, status_proyek FROM proyek WHERE id_modul_ajar = ? ORDER BY jadwal_mulai ASC, id DESC");
                $pStmt->execute([$id]);
                $proyekList = $pStmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $eP) {}

            $sendJson('success', 'Detail modul ajar berhasil dimuat.', [
                'modul'       => $modul,
                'cp_list'     => $cur['cp_list'],
                'tp_list'     => $cur['tp_list'],
                'tugas_list'  => $tugasList,
                'proyek_list' => $proyekList,
            ]);
        }

        /* ----------------------------------------------------------------------
         * 7. CREATE, UPDATE, PUBLISH, KETERLAKSANAAN, FINALIZE, DUPLICATE, DELETE (GURU ONLY)
         * ---------------------------------------------------------------------- */
        if ($action === 'create_modul') {
            $assertCanManageModul();
            $idKmp = $assertKmpAccess($in['id_kelas_mata_pelajaran'] ?? 0);

            $cpIds = parseJsonIdArray($in['cp_ids'] ?? ($in['id_cp'] ?? []));
            $tpIdsTop = parseJsonIdArray($in['tp_ids'] ?? ($in['id_tp'] ?? []));
            if (empty($cpIds)) $sendJson('error', 'Pilih Capaian Pembelajaran (CP) terlebih dahulu.', null, 400);

            $fallbackSingle = [
                'pertemuan_ke'         => max(1, (int)($in['pertemuan_ke'] ?? 1)),
                'id_jadwal_pelajaran'  => (int)($in['id_jadwal_pelajaran'] ?? 0) ?: null,
                'id_prosem_detail'     => (int)($in['id_prosem_detail'] ?? 0) ?: null,
                'tanggal'              => trim((string)($in['tanggal'] ?? '')) ?: null,
                'jam_mulai'            => trim((string)($in['jam_mulai'] ?? '')) ?: null,
                'jam_selesai'          => trim((string)($in['jam_selesai'] ?? '')) ?: null,
                'alokasi_per_jp'       => max(10, (int)($in['alokasi_per_jp'] ?? 45)),
                'jumlah_jp'            => max(1, (int)($in['jumlah_jp'] ?? 2)),
                'durasi_pembukaan'     => isset($in['durasi_pembukaan']) ? max(0, (int)$in['durasi_pembukaan']) : null,
                'durasi_inti'          => isset($in['durasi_inti']) ? max(0, (int)$in['durasi_inti']) : null,
                'durasi_penutup'       => isset($in['durasi_penutup']) ? max(0, (int)$in['durasi_penutup']) : null,
                'tp_ids'               => $tpIdsTop,
                'tp_custom'            => trim((string)($in['tp_custom'] ?? '')),
                'atp_custom'           => trim((string)($in['atp_custom'] ?? '')),
                'itp_custom'           => trim((string)($in['itp_custom'] ?? '')),
                'model_ids'            => parseJsonIdArray($in['model_ids'] ?? []),
                'metode_ids'           => parseJsonIdArray($in['metode_ids'] ?? []),
                'kegiatan_pendahuluan' => trim((string)($in['kegiatan_pendahuluan'] ?? '')),
                'kegiatan_inti'        => trim((string)($in['kegiatan_inti'] ?? '')),
                'kegiatan_penutup'     => trim((string)($in['kegiatan_penutup'] ?? '')),
            ];
            $pertList = parsePertemuanListInput($in['pertemuan_list'] ?? null, $fallbackSingle);
            if (empty($pertList)) $sendJson('error', 'Tambahkan minimal 1 pertemuan pada Modul Ajar.', null, 400);

            // Kumpulkan union TP, Model, Metode & total JP dari seluruh pertemuan
            $tpIds = [];
            $modelIds = [];
            $metodeIds = [];
            $pertNums = [];
            $sumJpAll = 0;
            foreach ($pertList as $ptIdx => &$ptItem) {
                if (empty($ptItem['tp_ids']) && !empty($tpIdsTop)) {
                    $ptItem['tp_ids'] = $tpIdsTop;
                }
                if (empty($ptItem['tp_ids'])) {
                    $sendJson('error', 'Centang minimal 1 Tujuan Pembelajaran (TP) pada Pertemuan ke-' . (int)$ptItem['pertemuan_ke'] . '.', null, 400);
                }
                $pertNums[] = (int)$ptItem['pertemuan_ke'];
                $sumJpAll += (int)$ptItem['jumlah_jp'];
                foreach ($ptItem['tp_ids'] as $tid) { if ($tid > 0 && !in_array($tid, $tpIds, true)) $tpIds[] = (int)$tid; }
                foreach ($ptItem['model_ids'] as $mdid) { if ($mdid > 0 && !in_array($mdid, $modelIds, true)) $modelIds[] = (int)$mdid; }
                foreach ($ptItem['metode_ids'] as $mtid) { if ($mtid > 0 && !in_array($mtid, $metodeIds, true)) $metodeIds[] = (int)$mtid; }
            }
            unset($ptItem);
            if (empty($tpIds)) $sendJson('error', 'Pilih minimal 1 Tujuan Pembelajaran (TP) terlebih dahulu.', null, 400);

            $firstPt = $pertList[0];
            $pertKe = (int)$firstPt['pertemuan_ke'];
            $jumlahPertemuan = count($pertList);
            $namaBab = trim((string)($in['nama_bab'] ?? '')) ?: null;
            $idJadwal = $firstPt['id_jadwal_pelajaran'] ?: null;
            $idProsemDetail = $firstPt['id_prosem_detail'] ?: null;

            $tahun = trim((string)($in['tahun_pelajaran'] ?? $defaultTahunAktif)) ?: $defaultTahunAktif;
            $semester = trim((string)($in['semester'] ?? $defaultSemAktif)) ?: $defaultSemAktif;
            $tanggal = $firstPt['tanggal'] ?: null;
            $jamMulai = $firstPt['jam_mulai'] ?: null;
            $jamSelesai = $firstPt['jam_selesai'] ?: null;
            $faseRow = trim((string)($in['fase'] ?? '')) ?: ($kmpById[$idKmp]['fase'] ?? 'Fase E');

            $alokasiPerJp = (int)$firstPt['alokasi_per_jp'];
            $jumlahJp = max(1, $sumJpAll);
            $alokasiStr = $jumlahJp . ' x ' . $alokasiPerJp . ' Menit' . ($jumlahPertemuan > 1 ? ' (' . $jumlahPertemuan . ' Pertemuan)' : '');

            $durPembukaan = (int)$firstPt['durasi_pembukaan'];
            $durInti = (int)$firstPt['durasi_inti'];
            $durPenutup = (int)$firstPt['durasi_penutup'];

            $idMateri = (int)($in['id_materi'] ?? 0) ?: null;

            $tpCustom = $firstPt['tp_custom'] ?: trim((string)($in['tp_custom'] ?? ''));
            $itpCustom = $firstPt['itp_custom'] ?: trim((string)($in['itp_custom'] ?? ''));
            $atpCustom = $firstPt['atp_custom'] ?: trim((string)($in['atp_custom'] ?? ''));
            $mediaStr = trim((string)($in['media_pembelajaran'] ?? ''));
            $sumberStr = trim((string)($in['sumber_belajar'] ?? ''));
            $p5Str = trim((string)($in['profil_pelajar_pancasila'] ?? ''));
            $targetDidik = trim((string)($in['target_peserta_didik'] ?? '')) ?: 'Peserta Didik Reguler / Tipikal';
            $pemahaman = trim((string)($in['pemahaman_bermakna'] ?? ''));
            $pemantik = trim((string)($in['pertanyaan_pemantik'] ?? ''));
            $persiapan = trim((string)($in['persiapan_pembelajaran'] ?? ''));
            $kegPendahuluan = $firstPt['kegiatan_pendahuluan'];
            $kegInti = $firstPt['kegiatan_inti'];
            $kegPenutup = $firstPt['kegiatan_penutup'];
            $asDiag = trim((string)($in['asesmen_diagnostik'] ?? ''));
            $asForm = trim((string)($in['asesmen_formatif'] ?? ''));
            $asSum = trim((string)($in['asesmen_sumatif'] ?? ''));
            $pengRem = trim((string)($in['pengayaan_remedial'] ?? ''));
            $refGuru = trim((string)($in['refleksi_guru'] ?? ''));
            $refSiswa = trim((string)($in['refleksi_siswa'] ?? ''));
            $refGabung = trim(($refGuru ? "Refleksi Guru:\n" . $refGuru : '') . ($refGuru && $refSiswa ? "\n\n" : '') . ($refSiswa ? "Refleksi Siswa:\n" . $refSiswa : ''));
            $lkpd = trim((string)($in['lkpd'] ?? ''));
            $bahanBacaan = trim((string)($in['bahan_bacaan'] ?? ''));
            $glosarium = trim((string)($in['glosarium'] ?? ''));
            $statusInit = in_array(($in['status'] ?? 'Draft'), ['Draft', 'Published'], true) ? $in['status'] : 'Draft';

            // Multi-file upload + optional external links
            $lampiranArr = [];
            if (!empty($_FILES['file_lampiran'])) {
                $lampiranArr = handleModulMultiFileUpload($_FILES['file_lampiran']);
            }
            if (!empty($in['lampiran_links'])) {
                $decLinks = is_array($in['lampiran_links']) ? $in['lampiran_links'] : json_decode((string)$in['lampiran_links'], true);
                if (is_array($decLinks)) {
                    foreach ($decLinks as $lk) {
                        $lUrl = trim((string)($lk['url'] ?? ''));
                        $lName = trim((string)($lk['name'] ?? '')) ?: $lUrl;
                        if ($lUrl !== '' && preg_match('#^https?://#i', $lUrl)) {
                            $lampiranArr[] = [
                                'id'          => 'lnk_' . bin2hex(random_bytes(5)),
                                'file_name'   => $lName,
                                'file_path'   => $lUrl,
                                'url'         => $lUrl,
                                'file_size'   => 0,
                                'uploaded_at' => date('Y-m-d H:i:s'),
                            ];
                        }
                    }
                }
            }
            $primaryLampiranPath = !empty($lampiranArr) ? $lampiranArr[0]['file_path'] : null;
            $lampiranJson = !empty($lampiranArr) ? json_encode($lampiranArr, JSON_UNESCAPED_UNICODE) : null;

            $primaryCp = $cpIds[0];
            $primaryTp = $tpIds[0];
            $primaryModel = !empty($modelIds) ? $modelIds[0] : null;
            $primaryMetode = !empty($metodeIds) ? $metodeIds[0] : null;
            $primaryAtp = (int)($in['id_atp'] ?? 0) ?: null;
            $primaryItp = (int)($in['id_itp'] ?? 0) ?: null;

            // Otomatis ambil id_bab & nama_bab dari TP terpilih (Materi Pokok / Lingkup Materi = Bab)
            $resolvedBabId = null;
            if ($primaryTp) {
                $sBabTp = $pdo->prepare("SELECT t.id_bab, t.materi_pokok, b.nama_bab FROM tp t LEFT JOIN bab_materi b ON t.id_bab = b.id WHERE t.id = ? LIMIT 1");
                $sBabTp->execute([$primaryTp]);
                $tpBabRow = $sBabTp->fetch(PDO::FETCH_ASSOC);
                if ($tpBabRow) {
                    if (!empty($tpBabRow['id_bab'])) $resolvedBabId = (int)$tpBabRow['id_bab'];
                    $tpBabNama = trim((string)($tpBabRow['nama_bab'] ?: ($tpBabRow['materi_pokok'] ?? '')));
                    if ($tpBabNama !== '' && empty($namaBab)) {
                        $namaBab = $tpBabNama;
                    }
                    if (!$resolvedBabId && !empty($namaBab)) {
                        $br = resolveOrCreateBab($pdo, $idKmp, $primaryCp, $namaBab);
                        if ($br['id'] > 0) $resolvedBabId = $br['id'];
                    }
                }
            }
            if (!$resolvedBabId && !empty($namaBab)) {
                $br = resolveOrCreateBab($pdo, $idKmp, $primaryCp, $namaBab);
                if ($br['id'] > 0) {
                    $resolvedBabId = $br['id'];
                    $namaBab = $br['nama_bab'];
                }
            }

            if (!$primaryAtp) {
                $sA = $pdo->prepare("SELECT id FROM atp WHERE id_tp = ? ORDER BY urutan ASC, id ASC LIMIT 1");
                $sA->execute([$primaryTp]);
                $primaryAtp = $sA->fetchColumn() ?: null;
            }
            if (!$primaryItp) {
                $sI = $pdo->prepare("SELECT id FROM itp WHERE id_tp = ? ORDER BY urutan ASC, id ASC LIMIT 1");
                $sI->execute([$primaryTp]);
                $primaryItp = $sI->fetchColumn() ?: null;
            }

            $autoJudul = generateAutoModulTitle($pdo, $pertKe, $cpIds, $tpIds, $tpCustom, $pertNums);

            $pdo->beginTransaction();
            try {
                $insSql = "
                    INSERT INTO modul_ajar (
                        id_kelas_mata_pelajaran, id_bab, id_jadwal_pelajaran, id_prosem_detail,
                        id_cp, id_tp, id_atp, id_itp,
                        id_model_pembelajaran, id_metode_pembelajaran, id_materi, id_guru,
                        pertemuan_ke, jumlah_pertemuan, judul_modul, fase, alokasi_waktu,
                        tahun_pelajaran, semester, tanggal, jam_mulai, jam_selesai,
                        alokasi_per_jp, jumlah_jp, durasi_pembukaan, durasi_inti, durasi_penutup,
                        profil_pelajar_pancasila, sarana_prasarana, target_peserta_didik,
                        pemahaman_bermakna, pertanyaan_pemantik, persiapan_pembelajaran,
                        kegiatan_pendahuluan, kegiatan_inti, kegiatan_penutup,
                        asesmen_diagnostik, asesmen_formatif, asesmen_sumatif, pengayaan_remedial,
                        refleksi_guru_siswa, refleksi_guru, refleksi_siswa,
                        lkpd, bahan_bacaan, glosarium, daftar_pustaka,
                        cp_ids_json, tp_ids_json, tp_custom, itp_custom, atp_custom,
                        model_ids_json, metode_ids_json, media_pembelajaran, sumber_belajar,
                        status_pembukaan, status_inti, status_penutup, meeting_status,
                        file_lampiran, lampiran_json, nama_bab, status
                    ) VALUES (
                        ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        'belum', 'belum', 'belum', 'berjalan',
                        ?, ?, ?, ?
                    )
                ";
                $pdo->prepare($insSql)->execute([
                    $idKmp, $resolvedBabId, $idJadwal, $idProsemDetail,
                    $primaryCp, $primaryTp, $primaryAtp, $primaryItp,
                    $primaryModel, $primaryMetode, $idMateri, $idUserLogged,
                    $pertKe, $jumlahPertemuan, $autoJudul, $faseRow, $alokasiStr,
                    $tahun, $semester, $tanggal, $jamMulai, $jamSelesai,
                    $alokasiPerJp, $jumlahJp, $durPembukaan, $durInti, $durPenutup,
                    $p5Str, $mediaStr, $targetDidik,
                    $pemahaman, $pemantik, $persiapan,
                    $kegPendahuluan, $kegInti, $kegPenutup,
                    $asDiag, $asForm, $asSum, $pengRem,
                    $refGabung, $refGuru, $refSiswa,
                    $lkpd, $bahanBacaan, $glosarium, $sumberStr,
                    json_encode($cpIds), json_encode($tpIds), $tpCustom, $itpCustom, $atpCustom,
                    json_encode($modelIds), json_encode($metodeIds), $mediaStr, $sumberStr,
                    $primaryLampiranPath, $lampiranJson, $namaBab, $statusInit
                ]);
                $newId = (int)$pdo->lastInsertId();

                // Simpan seluruh daftar pertemuan (1..N) ke modul_ajar_pertemuan & sinkron jadwal
                saveModulPertemuanRows($pdo, $newId, $pertList);
                $pdo->commit();
            } catch (Exception $eTx) {
                $pdo->rollBack();
                throw $eTx;
            }

            $sendJson('success', 'Modul Ajar (' . $jumlahPertemuan . ' Pertemuan) berhasil disimpan.', [
                'primary_id'       => $newId,
                'primary_kmp'      => $idKmp,
                'judul_modul'      => $autoJudul,
                'jumlah_pertemuan' => $jumlahPertemuan,
            ]);
        }

        if ($action === 'update_modul') {
            $assertCanManageModul();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT * FROM modul_ajar WHERE id = ? LIMIT 1");
            $cur->execute([$id]);
            $existing = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$existing) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            $assertKmpAccess($existing['id_kelas_mata_pelajaran']);

            if (($existing['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini telah diarsipkan oleh Administrator.', null, 403);
            }
            if (($existing['meeting_status'] ?? 'berjalan') === 'final') {
                $sendJson('error', 'Modul ajar sudah difinalisasi dan terkunci. Hubungi Admin Kurikulum jika perlu dikembalikan.', null, 400);
            }
            if ($existing['status'] !== 'Draft') {
                $sendJson('error', 'Modul ajar yang sudah diterbitkan tidak dapat diedit langsung oleh Guru. Hubungi Admin Kurikulum untuk mengembalikan ke Draft.', null, 400);
            }

            $cpIds = parseJsonIdArray($in['cp_ids'] ?? ($in['id_cp'] ?? []));
            $tpIdsTop = parseJsonIdArray($in['tp_ids'] ?? ($in['id_tp'] ?? []));

            $fallbackSingleUpd = [
                'pertemuan_ke'         => max(1, (int)($in['pertemuan_ke'] ?? $existing['pertemuan_ke'])),
                'id_jadwal_pelajaran'  => !empty($existing['id_jadwal_pelajaran']) ? (int)$existing['id_jadwal_pelajaran'] : null,
                'id_prosem_detail'     => !empty($existing['id_prosem_detail']) ? (int)$existing['id_prosem_detail'] : null,
                'tanggal'              => trim((string)($in['tanggal'] ?? '')) ?: null,
                'jam_mulai'            => trim((string)($in['jam_mulai'] ?? '')) ?: null,
                'jam_selesai'          => trim((string)($in['jam_selesai'] ?? '')) ?: null,
                'alokasi_per_jp'       => max(10, (int)($in['alokasi_per_jp'] ?? 45)),
                'jumlah_jp'            => max(1, (int)($in['jumlah_jp'] ?? 2)),
                'durasi_pembukaan'     => max(0, (int)($in['durasi_pembukaan'] ?? 15)),
                'durasi_inti'          => max(0, (int)($in['durasi_inti'] ?? 60)),
                'durasi_penutup'       => max(0, (int)($in['durasi_penutup'] ?? 15)),
                'tp_ids'               => $tpIdsTop,
                'tp_custom'            => trim((string)($in['tp_custom'] ?? '')),
                'atp_custom'           => trim((string)($in['atp_custom'] ?? '')),
                'itp_custom'           => trim((string)($in['itp_custom'] ?? '')),
                'model_ids'            => parseJsonIdArray($in['model_ids'] ?? []),
                'metode_ids'           => parseJsonIdArray($in['metode_ids'] ?? []),
                'kegiatan_pendahuluan' => trim((string)($in['kegiatan_pendahuluan'] ?? '')),
                'kegiatan_inti'        => trim((string)($in['kegiatan_inti'] ?? '')),
                'kegiatan_penutup'     => trim((string)($in['kegiatan_penutup'] ?? '')),
                'status_pembukaan'     => $existing['status_pembukaan'] ?? 'belum',
                'status_inti'          => $existing['status_inti'] ?? 'belum',
                'status_penutup'       => $existing['status_penutup'] ?? 'belum',
                'catatan_pembukaan'    => (string)($existing['catatan_pembukaan'] ?? ''),
                'catatan_inti'         => (string)($existing['catatan_inti'] ?? ''),
                'catatan_penutup'      => (string)($existing['catatan_penutup'] ?? ''),
            ];
            $pertListUpd = parsePertemuanListInput($in['pertemuan_list'] ?? null, $fallbackSingleUpd);
            if (empty($pertListUpd)) $sendJson('error', 'Modul ajar minimal harus memiliki 1 pertemuan.', null, 400);

            $tpIds = [];
            $modelIds = [];
            $metodeIds = [];
            $pertNums = [];
            $sumJpAll = 0;
            foreach ($pertListUpd as &$ptU) {
                if (empty($ptU['tp_ids']) && !empty($tpIdsTop)) {
                    $ptU['tp_ids'] = $tpIdsTop;
                }
                $pertNums[] = (int)$ptU['pertemuan_ke'];
                $sumJpAll += (int)$ptU['jumlah_jp'];
                foreach ($ptU['tp_ids'] as $tid) { if ($tid > 0 && !in_array($tid, $tpIds, true)) $tpIds[] = (int)$tid; }
                foreach ($ptU['model_ids'] as $mdid) { if ($mdid > 0 && !in_array($mdid, $modelIds, true)) $modelIds[] = (int)$mdid; }
                foreach ($ptU['metode_ids'] as $mtid) { if ($mtid > 0 && !in_array($mtid, $metodeIds, true)) $metodeIds[] = (int)$mtid; }
            }
            unset($ptU);

            $firstPtU = $pertListUpd[0];
            $pertKe = (int)$firstPtU['pertemuan_ke'];
            $jumlahPertemuanUpd = count($pertListUpd);
            $namaBabUpd = trim((string)($in['nama_bab'] ?? ($existing['nama_bab'] ?? ''))) ?: null;
            $fase = trim((string)($in['fase'] ?? $existing['fase'])) ?: 'Fase E';
            $tahun = trim((string)($in['tahun_pelajaran'] ?? $existing['tahun_pelajaran'])) ?: $defaultTahunAktif;
            $semester = trim((string)($in['semester'] ?? $existing['semester'])) ?: $defaultSemAktif;
            $tanggal = $firstPtU['tanggal'] ?: null;
            $jamMulai = $firstPtU['jam_mulai'] ?: null;
            $jamSelesai = $firstPtU['jam_selesai'] ?: null;

            $alokasiPerJp = (int)$firstPtU['alokasi_per_jp'];
            $jumlahJp = max(1, $sumJpAll);
            $alokasiStr = $jumlahJp . ' x ' . $alokasiPerJp . ' Menit' . ($jumlahPertemuanUpd > 1 ? ' (' . $jumlahPertemuanUpd . ' Pertemuan)' : '');
            $durPembukaan = (int)$firstPtU['durasi_pembukaan'];
            $durInti = (int)$firstPtU['durasi_inti'];
            $durPenutup = (int)$firstPtU['durasi_penutup'];

            $tpCustomVal = $firstPtU['tp_custom'] ?: trim((string)($in['tp_custom'] ?? ''));
            $judul = generateAutoModulTitle($pdo, $pertKe, $cpIds, $tpIds, $tpCustomVal, $pertNums);
            $idMateri = (int)($in['id_materi'] ?? 0) ?: null;

            $primaryCp = !empty($cpIds) ? $cpIds[0] : null;
            $primaryTp = !empty($tpIds) ? $tpIds[0] : null;
            $primaryModel = !empty($modelIds) ? $modelIds[0] : null;
            $primaryMetode = !empty($metodeIds) ? $metodeIds[0] : null;
            $primaryAtp = null;
            $primaryItp = null;
            $resolvedBabIdUpd = !empty($existing['id_bab']) ? (int)$existing['id_bab'] : null;
            if ($primaryTp) {
                $sA = $pdo->prepare("SELECT id FROM atp WHERE id_tp = ? ORDER BY urutan ASC, id ASC LIMIT 1");
                $sA->execute([$primaryTp]);
                $primaryAtp = $sA->fetchColumn() ?: null;
                $sI = $pdo->prepare("SELECT id FROM itp WHERE id_tp = ? ORDER BY urutan ASC, id ASC LIMIT 1");
                $sI->execute([$primaryTp]);
                $primaryItp = $sI->fetchColumn() ?: null;

                $sBabTp = $pdo->prepare("SELECT t.id_bab, t.materi_pokok, b.nama_bab FROM tp t LEFT JOIN bab_materi b ON t.id_bab = b.id WHERE t.id = ? LIMIT 1");
                $sBabTp->execute([$primaryTp]);
                $tpBabRow = $sBabTp->fetch(PDO::FETCH_ASSOC);
                if ($tpBabRow) {
                    $tpBabNama = trim((string)($tpBabRow['nama_bab'] ?: ($tpBabRow['materi_pokok'] ?? '')));
                    if ($tpBabNama !== '' && empty($namaBabUpd)) {
                        $namaBabUpd = $tpBabNama;
                    }
                    if (!empty($tpBabRow['id_bab'])) {
                        $resolvedBabIdUpd = (int)$tpBabRow['id_bab'];
                    }
                }
            }
            if (!$resolvedBabIdUpd && !empty($namaBabUpd)) {
                $br = resolveOrCreateBab($pdo, (int)$existing['id_kelas_mata_pelajaran'], $primaryCp, $namaBabUpd);
                if ($br['id'] > 0) {
                    $resolvedBabIdUpd = $br['id'];
                    $namaBabUpd = $br['nama_bab'];
                }
            }

            $mediaStr = trim((string)($in['media_pembelajaran'] ?? ''));
            $sumberStr = trim((string)($in['sumber_belajar'] ?? ''));
            $refGuru = trim((string)($in['refleksi_guru'] ?? ''));
            $refSiswa = trim((string)($in['refleksi_siswa'] ?? ''));
            $refGabung = trim(($refGuru ? "Refleksi Guru:\n" . $refGuru : '') . ($refGuru && $refSiswa ? "\n\n" : '') . ($refSiswa ? "Refleksi Siswa:\n" . $refSiswa : ''));

            $pdo->beginTransaction();
            try {
                $updSql = "
                    UPDATE modul_ajar SET
                        id_bab = ?, id_cp = ?, id_tp = ?, id_atp = ?, id_itp = ?, id_model_pembelajaran = ?, id_metode_pembelajaran = ?, id_materi = ?,
                        pertemuan_ke = ?, jumlah_pertemuan = ?, judul_modul = ?, fase = ?, alokasi_waktu = ?,
                        tahun_pelajaran = ?, semester = ?, tanggal = ?, jam_mulai = ?, jam_selesai = ?,
                        alokasi_per_jp = ?, jumlah_jp = ?, durasi_pembukaan = ?, durasi_inti = ?, durasi_penutup = ?,
                        profil_pelajar_pancasila = ?, sarana_prasarana = ?, target_peserta_didik = ?,
                        pemahaman_bermakna = ?, pertanyaan_pemantik = ?, persiapan_pembelajaran = ?,
                        kegiatan_pendahuluan = ?, kegiatan_inti = ?, kegiatan_penutup = ?,
                        asesmen_diagnostik = ?, asesmen_formatif = ?, asesmen_sumatif = ?, pengayaan_remedial = ?,
                        refleksi_guru_siswa = ?, refleksi_guru = ?, refleksi_siswa = ?,
                        lkpd = ?, bahan_bacaan = ?, glosarium = ?, daftar_pustaka = ?,
                        cp_ids_json = ?, tp_ids_json = ?, tp_custom = ?, itp_custom = ?, atp_custom = ?,
                        model_ids_json = ?, metode_ids_json = ?, media_pembelajaran = ?, sumber_belajar = ?, nama_bab = ?
                    WHERE id = ?
                ";
                $pdo->prepare($updSql)->execute([
                    $resolvedBabIdUpd, $primaryCp, $primaryTp, $primaryAtp, $primaryItp, $primaryModel, $primaryMetode, $idMateri,
                    $pertKe, $jumlahPertemuanUpd, $judul, $fase, $alokasiStr,
                    $tahun, $semester, $tanggal, $jamMulai, $jamSelesai,
                    $alokasiPerJp, $jumlahJp, $durPembukaan, $durInti, $durPenutup,
                    trim((string)($in['profil_pelajar_pancasila'] ?? '')), $mediaStr, trim((string)($in['target_peserta_didik'] ?? '')) ?: 'Peserta Didik Reguler / Tipikal',
                    trim((string)($in['pemahaman_bermakna'] ?? '')), trim((string)($in['pertanyaan_pemantik'] ?? '')), trim((string)($in['persiapan_pembelajaran'] ?? '')),
                    $firstPtU['kegiatan_pendahuluan'], $firstPtU['kegiatan_inti'], $firstPtU['kegiatan_penutup'],
                    trim((string)($in['asesmen_diagnostik'] ?? '')), trim((string)($in['asesmen_formatif'] ?? '')), trim((string)($in['asesmen_sumatif'] ?? '')), trim((string)($in['pengayaan_remedial'] ?? '')),
                    $refGabung, $refGuru, $refSiswa,
                    trim((string)($in['lkpd'] ?? '')), trim((string)($in['bahan_bacaan'] ?? '')), trim((string)($in['glosarium'] ?? '')), $sumberStr,
                    json_encode($cpIds), json_encode($tpIds), $tpCustomVal, $firstPtU['itp_custom'] ?: trim((string)($in['itp_custom'] ?? '')), $firstPtU['atp_custom'] ?: trim((string)($in['atp_custom'] ?? '')),
                    json_encode($modelIds), json_encode($metodeIds), $mediaStr, $sumberStr, $namaBabUpd,
                    $id
                ]);
                $pdo->prepare("UPDATE jadwal_pelajaran SET id_modul_ajar = NULL WHERE id_modul_ajar = ?")->execute([$id]);
                saveModulPertemuanRows($pdo, $id, $pertListUpd);
                $pdo->commit();
            } catch (Exception $eUpdTx) {
                $pdo->rollBack();
                throw $eUpdTx;
            }

            $sendJson('success', 'Perubahan modul ajar (' . $jumlahPertemuanUpd . ' Pertemuan) berhasil disimpan.', ['id' => $id, 'judul_modul' => $judul]);
        }

        if ($action === 'toggle_publish') {
            $assertCanManageModul();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT id, id_kelas_mata_pelajaran, status, meeting_status FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            $assertKmpAccess($row['id_kelas_mata_pelajaran']);

            if (($row['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini telah diarsipkan oleh Administrator.', null, 403);
            }
            if (($row['meeting_status'] ?? 'berjalan') === 'final') {
                $sendJson('error', 'Modul yang sudah difinalisasi terkunci. Hanya Admin Kurikulum yang dapat mengembalikannya.', null, 400);
            }
            if (($row['status'] ?? '') === 'Published') {
                $sendJson('error', 'Modul ajar yang sudah diterbitkan tidak dapat dikembalikan ke Draft oleh Guru. Hubungi Admin Kurikulum untuk membukanya kembali ke Draft.', null, 403);
            }
            $pdo->prepare("UPDATE modul_ajar SET status = 'Published', meeting_status = 'berjalan' WHERE id = ?")->execute([$id]);
            $sendJson('success', 'Modul ajar berhasil diterbitkan! Anda kini dapat mengisi status keterlaksanaan kegiatan lalu melakukan Finalisasi.', ['status' => 'Published']);
        }

        if ($action === 'save_keterlaksanaan') {
            $assertCanManageModul();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT id, id_kelas_mata_pelajaran, status, meeting_status FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            $assertKmpAccess($row['id_kelas_mata_pelajaran']);

            if (($row['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini telah diarsipkan oleh Administrator.', null, 403);
            }
            if (($row['meeting_status'] ?? 'berjalan') === 'final') {
                $sendJson('error', 'Modul sudah difinalisasi dan terkunci.', null, 400);
            }
            if ($row['status'] !== 'Published') {
                $sendJson('error', 'Terbitkan (Publish) modul ajar terlebih dahulu sebelum mengisi keterlaksanaan.', null, 400);
            }

            $validSt = ['belum', 'terlaksana', 'sebagian'];
            $pertKet = $in['pertemuan_keterlaksanaan'] ?? null;
            if (is_string($pertKet)) $pertKet = json_decode($pertKet, true);

            if (is_array($pertKet) && !empty($pertKet)) {
                $allB = []; $allI = []; $allT = [];
                $firstNotes = ['b' => '', 'i' => '', 't' => ''];
                foreach ($pertKet as $kIdx => $pkItem) {
                    if (!is_array($pkItem)) continue;
                    $sp = in_array(($pkItem['status_pembukaan'] ?? 'belum'), $validSt, true) ? $pkItem['status_pembukaan'] : 'belum';
                    $si = in_array(($pkItem['status_inti'] ?? 'belum'), $validSt, true) ? $pkItem['status_inti'] : 'belum';
                    $sn = in_array(($pkItem['status_penutup'] ?? 'belum'), $validSt, true) ? $pkItem['status_penutup'] : 'belum';
                    $cb = trim((string)($pkItem['catatan_pembukaan'] ?? ''));
                    $ci = trim((string)($pkItem['catatan_inti'] ?? ''));
                    $cn = trim((string)($pkItem['catatan_penutup'] ?? ''));
                    $allB[] = $sp; $allI[] = $si; $allT[] = $sn;
                    if ($kIdx === 0) $firstNotes = ['b' => $cb, 'i' => $ci, 't' => $cn];
                    $ptRowId = (int)($pkItem['id'] ?? 0);
                    if ($ptRowId > 0) {
                        $pdo->prepare("
                            UPDATE modul_ajar_pertemuan
                            SET status_pembukaan = ?, status_inti = ?, status_penutup = ?,
                                catatan_pembukaan = ?, catatan_inti = ?, catatan_penutup = ?
                            WHERE id = ? AND id_modul_ajar = ?
                        ")->execute([$sp, $si, $sn, $cb, $ci, $cn, $ptRowId, $id]);
                    }
                }
                $agg = function ($arr) {
                    if (empty($arr)) return 'belum';
                    $u = array_unique($arr);
                    if (count($u) === 1) return $u[0];
                    return 'sebagian';
                };
                $pdo->prepare("
                    UPDATE modul_ajar
                    SET status_pembukaan = ?, status_inti = ?, status_penutup = ?,
                        catatan_pembukaan = ?, catatan_inti = ?, catatan_penutup = ?
                    WHERE id = ?
                ")->execute([$agg($allB), $agg($allI), $agg($allT), $firstNotes['b'], $firstNotes['i'], $firstNotes['t'], $id]);
            } else {
                $sp = in_array(($in['status_pembukaan'] ?? 'belum'), $validSt, true) ? $in['status_pembukaan'] : 'belum';
                $si = in_array(($in['status_inti'] ?? 'belum'), $validSt, true) ? $in['status_inti'] : 'belum';
                $sn = in_array(($in['status_penutup'] ?? 'belum'), $validSt, true) ? $in['status_penutup'] : 'belum';
                $cb = trim((string)($in['catatan_pembukaan'] ?? ''));
                $ci = trim((string)($in['catatan_inti'] ?? ''));
                $cn = trim((string)($in['catatan_penutup'] ?? ''));

                $pdo->prepare("
                    UPDATE modul_ajar
                    SET status_pembukaan = ?, status_inti = ?, status_penutup = ?,
                        catatan_pembukaan = ?, catatan_inti = ?, catatan_penutup = ?
                    WHERE id = ?
                ")->execute([$sp, $si, $sn, $cb, $ci, $cn, $id]);
                try {
                    $pdo->prepare("
                        UPDATE modul_ajar_pertemuan
                        SET status_pembukaan = ?, status_inti = ?, status_penutup = ?,
                            catatan_pembukaan = ?, catatan_inti = ?, catatan_penutup = ?
                        WHERE id_modul_ajar = ?
                    ")->execute([$sp, $si, $sn, $cb, $ci, $cn, $id]);
                } catch (Exception $eKetPt) {}
            }
            $sendJson('success', 'Status keterlaksanaan kegiatan berhasil disimpan.');
        }

        if ($action === 'finalize_modul') {
            $assertCanManageModul();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT id, id_kelas_mata_pelajaran, status, meeting_status FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            $assertKmpAccess($row['id_kelas_mata_pelajaran']);

            if (($row['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini telah diarsipkan oleh Administrator.', null, 403);
            }
            if ($row['status'] !== 'Published') {
                $sendJson('error', 'Modul ajar harus berstatus Published terlebih dahulu sebelum difinalisasi.', null, 400);
            }
            $pdo->prepare("UPDATE modul_ajar SET meeting_status = 'final' WHERE id = ?")->execute([$id]);
            $sendJson('success', 'Pertemuan modul ajar berhasil difinalisasi dan dikunci. (Hanya Admin yang dapat membuka kunci Final.)', ['meeting_status' => 'final']);
        }

        /* ----------------------------------------------------------------------
         * 8. AKSI SIKLUS STATUS KHUSUS ADMIN:
         *    - reopen_to_draft : Published -> Draft (agar Guru dapat menyunting ulang)
         *    - unlock_final    : Final -> Published / Terbitkan (Kembalikan ke Guru)
         *    - archive_modul   : Final -> Archived (Masuk Tab Arsip Admin & Hide di Guru)
         *    - unarchive_modul : Archived -> Published / Draft (Keluarkan dari Arsip)
         * ---------------------------------------------------------------------- */
        if ($action === 'reopen_to_draft') {
            $assertAdminCp();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT id, status, meeting_status FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            if (($row['status'] ?? '') === 'Draft') {
                $sendJson('error', 'Modul ajar ini sudah berada dalam status Draft.', null, 400);
            }
            if (($row['status'] ?? '') === 'Published' && ($row['meeting_status'] ?? 'berjalan') === 'final') {
                $sendJson('error', 'Modul ajar berstatus Final. Gunakan tombol "Kembalikan ke Guru" terlebih dahulu untuk membuka kunci Final.', null, 400);
            }
            $pdo->prepare("UPDATE modul_ajar SET status = 'Draft', meeting_status = 'berjalan' WHERE id = ?")->execute([$id]);
            $sendJson('success', 'Modul ajar berhasil dikembalikan ke status Draft sehingga Guru dapat menyuntingnya kembali.', [
                'status'         => 'Draft',
                'meeting_status' => 'berjalan',
            ]);
        }

        if ($action === 'unlock_final') {
            $assertAdminCp();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT id, status, meeting_status FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            if (($row['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar berada di Arsip. Keluarkan dari Arsip melalui Tab Arsip Modul Ajar.', null, 400);
            }
            if (($row['meeting_status'] ?? 'berjalan') !== 'final') {
                $sendJson('error', 'Modul ajar ini tidak sedang dalam status Final (Terkunci).', null, 400);
            }
            // Buka kunci Final & kembalikan ke Guru dengan status Terbitkan (Published)
            $pdo->prepare("UPDATE modul_ajar SET meeting_status = 'berjalan', status = 'Published' WHERE id = ?")->execute([$id]);
            $sendJson('success', 'Kunci Final berhasil dibuka. Modul ajar dikembalikan ke Guru dengan status Terbitkan (Published).', [
                'status'         => 'Published',
                'meeting_status' => 'berjalan',
            ]);
        }

        if ($action === 'archive_modul') {
            $assertAdminCp();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT id, status, meeting_status FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            if (($row['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini sudah berada di Arsip.', null, 400);
            }
            if (($row['meeting_status'] ?? 'berjalan') !== 'final') {
                $sendJson('error', 'Hanya modul ajar yang sudah difinalisasi oleh Guru yang dapat diarsipkan.', null, 400);
            }
            $pdo->prepare("UPDATE modul_ajar SET status = 'Archived' WHERE id = ?")->execute([$id]);
            $sendJson('success', 'Modul ajar berhasil diarsipkan! Modul kini pindah ke Tab Arsip Modul Ajar dan disembunyikan dari tampilan Guru.', [
                'status'         => 'Archived',
                'meeting_status' => 'final',
            ]);
        }

        if ($action === 'unarchive_modul') {
            $assertAdminCp();
            $id = (int)($in['id'] ?? 0);
            $target = trim((string)($in['target'] ?? 'published'));
            $cur = $pdo->prepare("SELECT id, status, meeting_status FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            if (($row['status'] ?? '') !== 'Archived') {
                $sendJson('error', 'Modul ajar ini tidak sedang berada di Arsip.', null, 400);
            }
            if ($target === 'draft') {
                $pdo->prepare("UPDATE modul_ajar SET status = 'Draft', meeting_status = 'berjalan' WHERE id = ?")->execute([$id]);
                $sendJson('success', 'Modul ajar dikeluarkan dari Arsip dan dikembalikan ke Draft.', ['status' => 'Draft', 'meeting_status' => 'berjalan']);
            } elseif ($target === 'final') {
                $pdo->prepare("UPDATE modul_ajar SET status = 'Published', meeting_status = 'final' WHERE id = ?")->execute([$id]);
                $sendJson('success', 'Modul ajar dipulihkan dari Arsip ke status Final.', ['status' => 'Published', 'meeting_status' => 'final']);
            } else {
                $pdo->prepare("UPDATE modul_ajar SET status = 'Published', meeting_status = 'berjalan' WHERE id = ?")->execute([$id]);
                $sendJson('success', 'Modul ajar dikeluarkan dari Arsip dan dikembalikan ke Guru (status Terbitkan).', ['status' => 'Published', 'meeting_status' => 'berjalan']);
            }
        }

        if ($action === 'duplicate_modul') {
            $assertCanManageModul();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT * FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $src = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$src) $sendJson('error', 'Modul ajar sumber tidak ditemukan.', null, 404);
            if (($src['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini telah diarsipkan oleh Administrator.', null, 403);
            }
            $idKmp = $assertKmpAccess($src['id_kelas_mata_pelajaran']);

            $mx = $pdo->prepare("SELECT COALESCE(MAX(pertemuan_ke), 0) FROM modul_ajar WHERE id_kelas_mata_pelajaran = ?");
            $mx->execute([$idKmp]);
            $nextP = (int)$mx->fetchColumn() + 1;

            unset($src['id'], $src['created_at'], $src['updated_at']);
            $src['pertemuan_ke'] = $nextP;
            $src['id_jadwal_pelajaran'] = null;
            $dupCpIds = parseJsonIdArray($src['cp_ids_json'] ?? null, $src['id_cp'] ?? null);
            $dupTpIds = parseJsonIdArray($src['tp_ids_json'] ?? null, $src['id_tp'] ?? null);
            $src['judul_modul'] = generateAutoModulTitle($pdo, $nextP, $dupCpIds, $dupTpIds, (string)($src['tp_custom'] ?? ''));
            $src['status'] = 'Draft';
            $src['meeting_status'] = 'berjalan';
            $src['status_pembukaan'] = 'belum';
            $src['status_inti'] = 'belum';
            $src['status_penutup'] = 'belum';
            $src['catatan_pembukaan'] = null;
            $src['catatan_inti'] = null;
            $src['catatan_penutup'] = null;
            $src['id_guru'] = $idUserLogged;

            $cols = array_keys($src);
            $colList = '`' . implode('`,`', $cols) . '`';
            $placeholders = implode(',', array_fill(0, count($cols), '?'));
            $pdo->prepare("INSERT INTO modul_ajar ($colList) VALUES ($placeholders)")->execute(array_values($src));
            $dupNewId = (int)$pdo->lastInsertId();
            try {
                $srcPts = $pdo->prepare("SELECT * FROM modul_ajar_pertemuan WHERE id_modul_ajar = ? ORDER BY urutan ASC, id ASC");
                $srcPts->execute([$id]);
                $dupPts = [];
                foreach ($srcPts->fetchAll(PDO::FETCH_ASSOC) as $dIdx => $dp) {
                    $dupPts[] = [
                        'pertemuan_ke'         => $nextP + $dIdx,
                        'id_jadwal_pelajaran'  => null,
                        'id_prosem_detail'     => $dp['id_prosem_detail'] ?? null,
                        'tanggal'              => null,
                        'jam_mulai'            => $dp['jam_mulai'] ?? null,
                        'jam_selesai'          => $dp['jam_selesai'] ?? null,
                        'alokasi_per_jp'       => (int)($dp['alokasi_per_jp'] ?: 45),
                        'jumlah_jp'            => (int)($dp['jumlah_jp'] ?: 2),
                        'durasi_pembukaan'     => (int)($dp['durasi_pembukaan'] ?: 15),
                        'durasi_inti'          => (int)($dp['durasi_inti'] ?: 60),
                        'durasi_penutup'       => (int)($dp['durasi_penutup'] ?: 15),
                        'tp_ids'               => parseJsonIdArray($dp['tp_ids_json'] ?? null),
                        'tp_custom'            => (string)($dp['tp_custom'] ?? ''),
                        'atp_custom'           => (string)($dp['atp_custom'] ?? ''),
                        'itp_custom'           => (string)($dp['itp_custom'] ?? ''),
                        'model_ids'            => parseJsonIdArray($dp['model_ids_json'] ?? null),
                        'metode_ids'           => parseJsonIdArray($dp['metode_ids_json'] ?? null),
                        'kegiatan_pendahuluan' => (string)($dp['kegiatan_pendahuluan'] ?? ''),
                        'kegiatan_inti'        => (string)($dp['kegiatan_inti'] ?? ''),
                        'kegiatan_penutup'     => (string)($dp['kegiatan_penutup'] ?? ''),
                        'status_pembukaan'     => 'belum',
                        'status_inti'          => 'belum',
                        'status_penutup'       => 'belum',
                        'catatan_pembukaan'    => '',
                        'catatan_inti'         => '',
                        'catatan_penutup'      => '',
                    ];
                }
                if (!empty($dupPts)) {
                    saveModulPertemuanRows($pdo, $dupNewId, $dupPts);
                }
            } catch (Exception $eDupPt) {}
            $sendJson('success', "Modul berhasil diduplikasi sebagai Draft Pertemuan ke-{$nextP}.", ['id' => $dupNewId]);
        }

        if ($action === 'delete_modul') {
            $assertCanManageModul();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT id, id_kelas_mata_pelajaran, status, meeting_status, file_lampiran, lampiran_json FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            $assertKmpAccess($row['id_kelas_mata_pelajaran']);

            if (($row['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar yang sudah diarsipkan tidak dapat dihapus.', null, 403);
            }
            if (($row['meeting_status'] ?? 'berjalan') === 'final') {
                $sendJson('error', 'Modul ajar yang sudah difinalisasi tidak dapat dihapus.', null, 400);
            }
            if (($row['status'] ?? '') !== 'Draft') {
                $sendJson('error', 'Modul ajar yang sudah diterbitkan tidak dapat dihapus oleh Guru. Hubungi Admin Kurikulum untuk mengembalikannya ke Draft terlebih dahulu.', null, 403);
            }

            $files = parseLampiranList($row);
            $pdo->prepare("UPDATE jadwal_pelajaran SET id_modul_ajar = NULL WHERE id_modul_ajar = ?")->execute([$id]);
            $pdo->prepare("UPDATE prosem_detail SET id_modul_ajar = NULL WHERE id_modul_ajar = ?")->execute([$id]);
            try { $pdo->prepare("DELETE FROM modul_ajar_pertemuan WHERE id_modul_ajar = ?")->execute([$id]); } catch (Exception $eDelPt) {}
            $pdo->prepare("DELETE FROM modul_ajar WHERE id = ?")->execute([$id]);

            foreach ($files as $f) {
                $fp = BASE_PATH . '/' . ltrim((string)($f['file_path'] ?? ''), '/');
                if (strpos($fp, BASE_PATH . '/uploads/modul_ajar/') === 0 && is_file($fp)) {
                    @unlink($fp);
                }
            }
            $sendJson('success', 'Modul ajar berhasil dihapus.');
        }

        /* ----------------------------------------------------------------------
         * 9. MULTI-LAMPIRAN UPLOAD, LINK EKSTERNAL & DELETE (GURU ONLY)
         * ---------------------------------------------------------------------- */
        if ($action === 'upload_lampiran') {
            $assertCanManageModul();
            $id = (int)($in['id'] ?? 0);
            $cur = $pdo->prepare("SELECT id, id_kelas_mata_pelajaran, status, meeting_status, file_lampiran, lampiran_json FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            $assertKmpAccess($row['id_kelas_mata_pelajaran']);
            if (($row['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini telah diarsipkan oleh Administrator.', null, 403);
            }
            if (($row['meeting_status'] ?? 'berjalan') === 'final') {
                $sendJson('error', 'Modul yang sudah final tidak dapat menambah lampiran.', null, 400);
            }

            $uploadedList = handleModulMultiFileUpload($_FILES['file_lampiran'] ?? null);
            if (empty($uploadedList)) $sendJson('error', 'Pilih minimal 1 berkas lampiran.', null, 400);

            $list = parseLampiranList($row);
            foreach ($uploadedList as $u) $list[] = $u;
            $firstPath = $list[0]['file_path'] ?? null;

            $pdo->prepare("UPDATE modul_ajar SET file_lampiran = ?, lampiran_json = ? WHERE id = ?")
                ->execute([$firstPath, json_encode($list, JSON_UNESCAPED_UNICODE), $id]);
            $sendJson('success', count($uploadedList) . ' berkas lampiran berhasil diunggah dan QR Code telah dibuat.', ['lampiran' => $list]);
        }

        if ($action === 'add_lampiran_link') {
            $assertCanManageModul();
            $id = (int)($in['id'] ?? 0);
            $linkName = trim((string)($in['link_name'] ?? ''));
            $linkUrl  = trim((string)($in['link_url'] ?? ''));
            if ($linkUrl === '' || !preg_match('#^https?://#i', $linkUrl)) {
                $sendJson('error', 'URL tautan lampiran harus diawali http:// atau https://', null, 400);
            }
            if ($linkName === '') $linkName = $linkUrl;

            $cur = $pdo->prepare("SELECT id, id_kelas_mata_pelajaran, status, meeting_status, file_lampiran, lampiran_json FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            $assertKmpAccess($row['id_kelas_mata_pelajaran']);
            if (($row['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini telah diarsipkan oleh Administrator.', null, 403);
            }
            if (($row['meeting_status'] ?? 'berjalan') === 'final') {
                $sendJson('error', 'Modul yang sudah final tidak dapat menambah lampiran.', null, 400);
            }

            $list = parseLampiranList($row);
            $list[] = [
                'id'          => 'lnk_' . bin2hex(random_bytes(5)),
                'file_name'   => $linkName,
                'file_path'   => $linkUrl,
                'url'         => $linkUrl,
                'file_size'   => 0,
                'uploaded_at' => date('Y-m-d H:i:s'),
            ];
            $firstPath = $list[0]['file_path'] ?? null;
            $pdo->prepare("UPDATE modul_ajar SET file_lampiran = ?, lampiran_json = ? WHERE id = ?")
                ->execute([$firstPath, json_encode($list, JSON_UNESCAPED_UNICODE), $id]);
            $sendJson('success', 'Tautan lampiran berhasil ditambahkan beserta QR Code.', ['lampiran' => $list]);
        }

        if ($action === 'delete_lampiran') {
            $assertCanManageModul();
            $id = (int)($in['id'] ?? 0);
            $attId = trim((string)($in['attachment_id'] ?? ''));
            $cur = $pdo->prepare("SELECT id, id_kelas_mata_pelajaran, status, meeting_status, file_lampiran, lampiran_json FROM modul_ajar WHERE id = ?");
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) $sendJson('error', 'Modul ajar tidak ditemukan.', null, 404);
            $assertKmpAccess($row['id_kelas_mata_pelajaran']);
            if (($row['status'] ?? '') === 'Archived') {
                $sendJson('error', 'Modul ajar ini telah diarsipkan oleh Administrator.', null, 403);
            }
            if (($row['meeting_status'] ?? 'berjalan') === 'final') {
                $sendJson('error', 'Lampiran pada modul final tidak dapat dihapus.', null, 400);
            }

            $list = parseLampiranList($row);
            $newList = [];
            foreach ($list as $f) {
                if (($f['id'] ?? '') === $attId) {
                    $fp = BASE_PATH . '/' . ltrim((string)($f['file_path'] ?? ''), '/');
                    if (strpos($fp, BASE_PATH . '/uploads/modul_ajar/') === 0 && is_file($fp)) @unlink($fp);
                    continue;
                }
                $newList[] = $f;
            }
            $firstPath = !empty($newList) ? $newList[0]['file_path'] : null;
            $pdo->prepare("UPDATE modul_ajar SET file_lampiran = ?, lampiran_json = ? WHERE id = ?")
                ->execute([$firstPath, !empty($newList) ? json_encode($newList, JSON_UNESCAPED_UNICODE) : null, $id]);
            $sendJson('success', 'Lampiran berhasil dihapus.', ['lampiran' => $newList]);
        }

        $sendJson('error', 'Action API tidak dikenali: ' . $action, null, 400);
    } catch (Exception $e) {
        $sendJson('error', $e->getMessage(), null, 500);
    }
}

/* ==============================================================================
 * RENDER HALAMAN UTAMA (DATA-FIRST ZERO TITLE — STANDAR README.MD)
 * ============================================================================== */
$pageTitle = $canManageCp ? 'Modul Ajar & Capaian Pembelajaran (CP)' : 'Modul Ajar (CP & TP)';
$pageIcon  = 'solar:book-bookmark-bold';

$accessCssVer = file_exists(BASE_PATH . '/assets/css/admin-assessment-access.css') ? filemtime(BASE_PATH . '/assets/css/admin-assessment-access.css') : '1.0';
$maCssVer     = file_exists(BASE_PATH . '/assets/css/guru-modul-ajar.css') ? filemtime(BASE_PATH . '/assets/css/guru-modul-ajar.css') : '1.0';
$maJsVer      = file_exists(BASE_PATH . '/assets/js/guru-modul-ajar.js') ? filemtime(BASE_PATH . '/assets/js/guru-modul-ajar.js') : '1.0';

$extraHead = '<link rel="stylesheet" href="' . BASE_URL . '/assets/css/admin-assessment-access.css?v=' . $accessCssVer . '">'
           . '<link rel="stylesheet" href="' . BASE_URL . '/assets/css/guru-modul-ajar.css?v=' . $maCssVer . '">';

include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>

<main class="ilmuna-main">
    <div class="ilmuna-ma-app" id="modulAjarApp" data-api-url="<?= htmlspecialchars(BASE_URL . '/dashboard/guru/modul-ajar') ?>">

        <!-- ==================================================================
             MAIN SEGMENTED TABS (IDENTIK CURRICULUM.PHP — DATA-FIRST ZERO TITLE)
             ADMIN : 1. Capaian Pembelajaran (CP) | 2. Monitoring Modul Ajar
             GURU  : 1. CP (Pilih) | 2. TP & ATP/ITP | 3. Modul Ajar
             ================================================================== -->
        <div class="curriculum-main-tabs" id="maMainTabs" role="tablist">
            <?php if ($canManageCp): ?>
            <button type="button" class="curriculum-tab-btn is-active" data-tab="cp" role="tab" aria-selected="true">
                <span class="curriculum-tab-step">1</span>
                <iconify-icon icon="solar:diploma-verified-bold"></iconify-icon>
                <span class="curriculum-tab-label">Capaian Pembelajaran (CP)</span>
                <span class="curriculum-tab-counter" id="cntTabCp">0</span>
            </button>
            <button type="button" class="curriculum-tab-btn" data-tab="modul" role="tab" aria-selected="false">
                <span class="curriculum-tab-step">2</span>
                <iconify-icon icon="solar:book-bookmark-bold"></iconify-icon>
                <span class="curriculum-tab-label">Monitoring Modul Ajar</span>
                <span class="curriculum-tab-counter" id="cntTabModul">0</span>
            </button>
            <button type="button" class="curriculum-tab-btn" data-tab="arsip" role="tab" aria-selected="false">
                <span class="curriculum-tab-step">3</span>
                <iconify-icon icon="solar:archive-bold"></iconify-icon>
                <span class="curriculum-tab-label">Arsip Modul Ajar</span>
                <span class="curriculum-tab-counter" id="cntTabArsip">0</span>
            </button>
            <?php else: ?>
            <button type="button" class="curriculum-tab-btn is-active" data-tab="modul" role="tab" aria-selected="true">
                <span class="curriculum-tab-step">3</span>
                <iconify-icon icon="solar:book-bookmark-bold"></iconify-icon>
                <span class="curriculum-tab-label">Modul Ajar</span>
                <span class="curriculum-tab-counter" id="cntTabModul">0</span>
            </button>
            <button type="button" class="curriculum-tab-btn" data-tab="cp" role="tab" aria-selected="false">
                <span class="curriculum-tab-step">1</span>
                <iconify-icon icon="solar:diploma-verified-bold"></iconify-icon>
                <span class="curriculum-tab-label">Capaian Pembelajaran (CP)</span>
                <span class="curriculum-tab-counter" id="cntTabCp">0</span>
            </button>
            <button type="button" class="curriculum-tab-btn" data-tab="tp" role="tab" aria-selected="false">
                <span class="curriculum-tab-step">2</span>
                <iconify-icon icon="solar:target-bold"></iconify-icon>
                <span class="curriculum-tab-label">Tujuan Pembelajaran (TP &amp; ATP/ITP)</span>
                <span class="curriculum-tab-counter" id="cntTabTp">0</span>
            </button>
            <?php endif; ?>
        </div>

        <!-- ALUR KERJA RINGKAS INTERAKTIF -->
        <div class="ma-flow-ribbon">
            <?php if ($canManageCp): ?>
            <div class="ma-flow-steps">
                <button type="button" class="ma-flow-pill is-current" id="flowStep1" onclick="MA.switchTab('cp')">
                    <iconify-icon icon="solar:diploma-verified-bold"></iconify-icon>
                    <span>1. Tambah &amp; Kelola CP (Multi-Kelas)</span>
                </button>
                <iconify-icon icon="solar:arrow-right-linear" class="ma-flow-arrow"></iconify-icon>
                <button type="button" class="ma-flow-pill" id="flowStep3" onclick="MA.switchTab('modul')">
                    <iconify-icon icon="solar:eye-bold"></iconify-icon>
                    <span>2. Monitoring, Unduh PDF &amp; Kontrol Status</span>
                </button>
                <iconify-icon icon="solar:arrow-right-linear" class="ma-flow-arrow"></iconify-icon>
                <button type="button" class="ma-flow-pill" id="flowStep4" onclick="MA.switchTab('arsip')">
                    <iconify-icon icon="solar:archive-bold"></iconify-icon>
                    <span>3. Arsip Modul Ajar</span>
                </button>
            </div>
            <button type="button" class="ilmuna-btn ilmuna-btn--gold ilmuna-btn--sm" onclick="MA.openCpModal()">
                <iconify-icon icon="solar:add-circle-bold"></iconify-icon>
                <span>Tambah CP (Multi-Kelas)</span>
            </button>
            <?php else: ?>
            <div class="ma-flow-steps">
                <button type="button" class="ma-flow-pill" id="flowStep1" onclick="MA.switchTab('cp')">
                    <iconify-icon icon="solar:check-circle-bold"></iconify-icon>
                    <span>1. Pilih CP (Admin)</span>
                </button>
                <iconify-icon icon="solar:arrow-right-linear" class="ma-flow-arrow"></iconify-icon>
                <button type="button" class="ma-flow-pill" id="flowStep2" onclick="MA.switchTab('tp')">
                    <iconify-icon icon="solar:target-bold"></iconify-icon>
                    <span>2. Susun TP, ATP &amp; ITP</span>
                </button>
                <iconify-icon icon="solar:arrow-right-linear" class="ma-flow-arrow"></iconify-icon>
                <button type="button" class="ma-flow-pill is-current" id="flowStep3" onclick="MA.switchTab('modul')">
                    <iconify-icon icon="solar:book-bookmark-bold"></iconify-icon>
                    <span>3. Susun Modul Ajar (PROTA/PROSEM/Jadwal)</span>
                </button>
            </div>
            <button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.openCreateWizard()">
                <iconify-icon icon="solar:add-circle-bold"></iconify-icon>
                <span>Buat Modul Ajar Baru</span>
            </button>
            <?php endif; ?>
        </div>

        <!-- ==================================================================
             TAB MODUL AJAR (3 SPA SUB-VIEWS)
             ================================================================== -->
        <section class="ma-tab-pane<?= !$canManageCp ? ' is-active' : '' ?>" id="paneModul">

            <!-- SUB-VIEW A: SUBJECT & CLASS GRID -->
            <div id="maViewSubjects">
                <div class="ilmuna-filter-box">
                    <div class="ilmuna-filter-row">
                        <div class="ilmuna-search-wrap">
                            <iconify-icon icon="solar:magnifer-bold"></iconify-icon>
                            <input type="text" class="ilmuna-search-input" id="subjSearchInput" placeholder="Cari mata pelajaran, kode mapel, atau kelas...">
                        </div>
                        <div class="ilmuna-filter-selects">
                            <select class="ilmuna-select" id="subjGradeFilter">
                                <option value="">Semua Tingkat Kelas</option>
                            </select>
                            <select class="ilmuna-select" id="subjTahunFilter">
                                <option value="">Semua Tahun Pelajaran</option>
                            </select>
                            <?php if ($canManageModul): ?>
                            <button type="button" class="ilmuna-btn ilmuna-btn--gold" onclick="MA.openCreateWizard()">
                                <iconify-icon icon="solar:document-add-bold"></iconify-icon>
                                <span>Tambah Modul Ajar</span>
                            </button>
                            <?php else: ?>
                            <span class="ma-tag ma-tag--navy" style="padding:7px 12px;font-size:12px;">
                                <iconify-icon icon="solar:eye-bold"></iconify-icon>
                                <span>Mode Monitoring Admin (Unduh PDF &amp; Buka Kunci Final)</span>
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div id="maSubjectsContainer">
                    <div class="ma-skeleton-grid">
                        <div class="ma-skeleton-card"></div>
                        <div class="ma-skeleton-card"></div>
                        <div class="ma-skeleton-card"></div>
                    </div>
                </div>
            </div>

            <!-- SUB-VIEW B: PERTEMUAN LIST PER KELAS-MAPEL -->
            <div id="maViewMeetings" style="display:none;">
                <div class="ma-subhead-bar">
                    <div class="ma-subhead-left">
                        <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.backToSubjects()">
                            <iconify-icon icon="solar:arrow-left-bold"></iconify-icon>
                            <span>Semua Mapel</span>
                        </button>
                        <div class="ma-subhead-info">
                            <h2 class="ma-subhead-title" id="meetHeadTitle">Mata Pelajaran</h2>
                            <div class="ma-subhead-meta" id="meetHeadMeta"></div>
                        </div>
                    </div>
                    <div class="ma-subhead-actions">
                        <select class="ilmuna-select" id="meetSiblingSwitch" title="Ganti Rombel Kelas"></select>
                        <?php if ($canManageTp): ?>
                        <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.openAtpSettingsModal(MA.state.activeKmpId)" title="Atur Format, Semester, Kata Kunci, P5 &amp; Glosarium Khusus ATP (Terpisah dari Modul Ajar)">
                            <iconify-icon icon="solar:settings-bold"></iconify-icon>
                            <span>Pengaturan ATP</span>
                        </button>
                        <?php endif; ?>
                        <button type="button" class="ilmuna-btn ilmuna-btn--sky ilmuna-btn--sm" onclick="MA.downloadAtpPdfBlob(MA.state.activeKmpId, this)" title="Unduh Dokumen Alur &amp; Tujuan Pembelajaran (ATP) PDF">
                            <iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon>
                            <span>Unduh ATP PDF</span>
                        </button>
                        <?php if ($canManageModul): ?>
                        <button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.openCreateWizard(MA.state.activeKmpId)">
                            <iconify-icon icon="solar:add-circle-bold"></iconify-icon>
                            <span>Tambah Pertemuan</span>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div id="meetReadinessBanners"></div>

                <div class="ilmuna-filter-box">
                    <div class="ilmuna-filter-row">
                        <div class="ilmuna-search-wrap">
                            <iconify-icon icon="solar:magnifer-bold"></iconify-icon>
                            <input type="text" class="ilmuna-search-input" id="meetSearchInput" placeholder="Cari judul modul atau nomor pertemuan...">
                        </div>
                        <div class="ilmuna-filter-selects">
                            <select class="ilmuna-select" id="meetStatusFilter">
                                <option value="">Semua Status</option>
                                <option value="Draft">Draft</option>
                                <option value="Published">Terbitkan (Published)</option>
                                <option value="Final">Final (Terkunci)</option>
                            </select>
                            <select class="ilmuna-select" id="meetTahunFilter">
                                <option value="">Semua Tahun</option>
                            </select>
                            <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.jumpToTabWithKmp('cp', MA.state.activeKmpId)">
                                <iconify-icon icon="solar:diploma-verified-bold"></iconify-icon>
                                <span><?= $canManageCp ? 'Kelola CP' : 'Lihat CP' ?></span>
                            </button>
                            <?php if ($canManageTp): ?>
                            <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.jumpToTabWithKmp('tp', MA.state.activeKmpId)">
                                <iconify-icon icon="solar:target-bold"></iconify-icon>
                                <span>Kelola TP &amp; ATP</span>
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div id="maMeetingsContainer"></div>
            </div>

            <!-- SUB-VIEW C: DETAIL & EDITOR MODUL AJAR -->
            <div id="maViewDetail" style="display:none;">
                <div class="ma-subhead-bar" id="detailActionBar">
                    <div class="ma-subhead-left">
                        <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.backToMeetings()">
                            <iconify-icon icon="solar:arrow-left-bold"></iconify-icon>
                            <span>Daftar Pertemuan</span>
                        </button>
                        <div class="ma-subhead-info">
                            <h2 class="ma-subhead-title" id="detTitle">Detail Modul Ajar</h2>
                            <div class="ma-subhead-meta" id="detSubMeta"></div>
                        </div>
                    </div>
                    <div class="ma-subhead-actions" id="detTopActions"></div>
                </div>

                <div id="maDetailContainer" class="ma-detail-layout"></div>
            </div>

            <!-- SUB-VIEW D: PRATINJAU MODUL AJAR DEEP LEARNING PER BAB (GABUNGAN SEMUA PERTEMUAN) -->
            <div id="maViewBabDetail" style="display:none;">
                <div class="ma-subhead-bar">
                    <div class="ma-subhead-left">
                        <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.backToMeetings()">
                            <iconify-icon icon="solar:arrow-left-bold"></iconify-icon>
                            <span>Kembali ke Daftar Bab</span>
                        </button>
                        <div class="ma-subhead-info">
                            <h2 class="ma-subhead-title" id="babDetTitle">Modul Ajar Deep Learning Per Bab</h2>
                            <div class="ma-subhead-meta" id="babDetSubMeta"></div>
                        </div>
                    </div>
                    <div class="ma-subhead-actions" id="babDetTopActions"></div>
                </div>

                <div id="maBabDetailContainer" class="ma-detail-layout"></div>
            </div>

        </section>

        <!-- ==================================================================
             TAB CAPAIAN PEMBELAJARAN (CP) & ELEMEN
             ================================================================== -->
        <section class="ma-tab-pane<?= $canManageCp ? ' is-active' : '' ?>" id="paneCp">
            <div class="ilmuna-filter-box">
                <div class="ilmuna-filter-row">
                    <div class="ilmuna-search-wrap">
                        <iconify-icon icon="solar:magnifer-bold"></iconify-icon>
                        <input type="text" class="ilmuna-search-input" id="cpSearchInput" placeholder="Cari deskripsi CP, elemen, atau mapel...">
                    </div>
                    <div class="ilmuna-filter-selects">
                        <select class="ilmuna-select" id="cpKmpFilter">
                            <option value="">Semua Kelas &amp; Mata Pelajaran</option>
                        </select>
                        <?php if ($canManageCp): ?>
                        <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.openSyncCpModal()">
                            <iconify-icon icon="solar:copy-bold"></iconify-icon>
                            <span>Sinkron CP antar Kelas</span>
                        </button>
                        <button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.openCpModal()">
                            <iconify-icon icon="solar:add-circle-bold"></iconify-icon>
                            <span>Tambah CP (Multi-Kelas)</span>
                        </button>
                        <?php else: ?>
                        <span class="ma-tag ma-tag--navy" style="padding:7px 12px;font-size:12px;">
                            <iconify-icon icon="solar:shield-check-bold"></iconify-icon>
                            <span>CP &amp; Elemen ditetapkan Admin (Guru hanya memilih)</span>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div id="maCpContainer"></div>
        </section>

        <!-- ==================================================================
             TAB ARSIP MODUL AJAR (KHUSUS ADMIN — DI-HIDE DARI GURU)
             ================================================================== -->
        <?php if ($canManageCp): ?>
        <section class="ma-tab-pane" id="paneArsip">
            <div class="ilmuna-filter-box">
                <div class="ilmuna-filter-row">
                    <div class="ilmuna-search-wrap">
                        <iconify-icon icon="solar:magnifer-bold"></iconify-icon>
                        <input type="text" class="ilmuna-search-input" id="arsipSearchInput" placeholder="Cari judul modul ajar, mata pelajaran, kelas, atau nama guru...">
                    </div>
                    <div class="ilmuna-filter-selects">
                        <select class="ilmuna-select" id="arsipKmpFilter">
                            <option value="">Semua Kelas &amp; Mata Pelajaran</option>
                        </select>
                        <select class="ilmuna-select" id="arsipTahunFilter">
                            <option value="">Semua Tahun Pelajaran</option>
                        </select>
                        <span class="ma-tag ma-tag--navy" style="padding:7px 12px;font-size:12px;">
                            <iconify-icon icon="solar:archive-bold"></iconify-icon>
                            <span>Khusus Admin (Tersembunyi di Guru)</span>
                        </span>
                    </div>
                </div>
            </div>

            <div id="maArsipContainer"></div>
        </section>
        <?php endif; ?>

        <!-- ==================================================================
             TAB TUJUAN PEMBELAJARAN (TP), ATP & ITP (KHUSUS GURU)
             ================================================================== -->
        <?php if ($canManageTp): ?>
        <section class="ma-tab-pane" id="paneTp">
            <div class="ilmuna-filter-box">
                <div class="ilmuna-filter-row">
                    <div class="ilmuna-search-wrap">
                        <iconify-icon icon="solar:magnifer-bold"></iconify-icon>
                        <input type="text" class="ilmuna-search-input" id="tpSearchInput" placeholder="Cari kode TP, materi pokok, atau deskripsi TP...">
                    </div>
                    <div class="ilmuna-filter-selects">
                        <select class="ilmuna-select" id="tpKmpFilter">
                            <option value="">Semua Kelas &amp; Mata Pelajaran</option>
                        </select>
                        <select class="ilmuna-select" id="tpCpFilter">
                            <option value="">Semua CP</option>
                        </select>
                        <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.openAtpSettingsModal(null)" title="Pengaturan Khusus Dokumen ATP (Terpisah dari Modul Ajar)">
                            <iconify-icon icon="solar:settings-bold"></iconify-icon>
                            <span>Pengaturan ATP</span>
                        </button>
                        <button type="button" class="ilmuna-btn ilmuna-btn--sky ilmuna-btn--sm" onclick="MA.downloadAtpPdfBlob(null, this)" title="Unduh Dokumen Alur dan Tujuan Pembelajaran (ATP) Format Resmi PDF">
                            <iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon>
                            <span>Unduh ATP PDF</span>
                        </button>
                        <button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.openTpModal()">
                            <iconify-icon icon="solar:add-circle-bold"></iconify-icon>
                            <span>Buat TP &amp; ATP Baru</span>
                        </button>
                    </div>
                </div>
            </div>

            <div id="maTpContainer"></div>
        </section>
        <?php endif; ?>

    </div>
</main>

<!-- ==========================================================================
     MODAL 1: 6-STEP WIZARD BUAT MODUL AJAR (KHUSUS GURU — URUTAN CP -> TP -> ATP/ITP -> PERTEMUAN)
     ========================================================================== -->
<?php if ($canManageModul): ?>
<div class="ilm-modal-backdrop" id="modalCreateModulAjar" aria-hidden="true">
    <div class="ilm-modal-dialog ma-wizard-dialog">
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:book-bookmark-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title">Buat Modul Ajar Baru</h3>
                    <p class="ilm-modal-header__subtitle" id="wizSubtitle">Langkah 1 dari 6 &bull; Pilih CP, TP, ATP/ITP &amp; Pertemuan PROTA/PROSEM</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-close" onclick="closeIlmunaModal('modalCreateModulAjar')" aria-label="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>

        <div class="ma-stepper" id="wizStepper">
            <button type="button" class="ma-step-pill is-active" data-step="1" onclick="MA.wizGoStep(1)"><span class="step-num">1</span>CP, TP &amp; Jadwal</button>
            <button type="button" class="ma-step-pill" data-step="2" onclick="MA.wizGoStep(2)"><span class="step-num">2</span>Model &amp; Media</button>
            <button type="button" class="ma-step-pill" data-step="3" onclick="MA.wizGoStep(3)"><span class="step-num">3</span>Pemantik</button>
            <button type="button" class="ma-step-pill" data-step="4" onclick="MA.wizGoStep(4)"><span class="step-num">4</span>Kegiatan &amp; JP</button>
            <button type="button" class="ma-step-pill" data-step="5" onclick="MA.wizGoStep(5)"><span class="step-num">5</span>Asesmen &amp; Profil Lulusan</button>
            <button type="button" class="ma-step-pill" data-step="6" onclick="MA.wizGoStep(6)"><span class="step-num">6</span>Multi-Lampiran</button>
        </div>

        <form id="formCreateModul" onsubmit="return false;">
            <div class="ilm-modal-body" id="wizBodyScroll">

                <!-- STEP 1: MAPEL & KELAS -> CP -> MULTI-PERTEMUAN (MASING-MASING MULTI-TP CHECKLIST + ATP/ITP + JADWAL) -->
                <div class="ma-wizard-step is-active" data-step="1">
                    <input type="hidden" id="wizJadwalId" value="0">
                    <input type="hidden" id="wizProsemDetailId" value="0">

                    <div class="ma-form-grid">
                        <div class="ma-field">
                            <label class="ma-label">Mata Pelajaran (Diampu) <span class="req">*</span></label>
                            <select class="ma-select" id="wizMapel" onchange="MA.onWizMapelChange()"></select>
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Kelas / Rombel <span class="req">*</span></label>
                            <select class="ma-select" id="wizKmp" onchange="MA.onWizKmpChange()"></select>
                        </div>

                        <!-- 1. PILIH CP (SINGLE DROPDOWN) -->
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">1. Pilih Capaian Pembelajaran (CP) — Ditetapkan Admin <span class="req">*</span></label>
                                <span class="ma-tag ma-tag--navy">Pilih 1 CP</span>
                            </div>
                            <select class="ma-select" id="wizCpSelect" onchange="MA.onWizCpSelectChange()">
                                <option value="">-- Pilih Capaian Pembelajaran (CP) --</option>
                            </select>
                            <div id="wizCpPreviewBox" style="display:none;margin-top:4px;font-size:12px;color:#334155;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:9px;padding:8px 11px;line-height:1.5;"></div>
                        </div>

                        <!-- IDENTITAS UMUM MODUL -->
                        <div class="ma-field">
                            <div class="ma-label-row">
                                <label class="ma-label">Bab / Lingkup Materi (Otomatis dari TP)</label>
                                <span class="ma-tag ma-tag--teal">1 Modul Bisa &gt;1 Pertemuan</span>
                            </div>
                            <input type="text" class="ma-input" id="wizNamaBab" list="wizBabSuggestions" placeholder="Otomatis terisi dari Materi Pokok / Lingkup Materi TP terpilih">
                            <datalist id="wizBabSuggestions"></datalist>
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Fase Kurikulum Merdeka</label>
                            <input type="text" class="ma-input" id="wizFase" value="Fase E" readonly>
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Tahun Pelajaran</label>
                            <select class="ma-select" id="wizTahun"></select>
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Semester</label>
                            <select class="ma-select" id="wizSemester">
                                <option value="Ganjil">Ganjil</option>
                                <option value="Genap">Genap</option>
                            </select>
                        </div>

                        <!-- NAMA MODUL OTOMATIS -->
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Nama Modul Ajar (Otomatis)</label>
                                <span class="ma-tag ma-tag--teal"><iconify-icon icon="solar:magic-stick-3-bold"></iconify-icon> Modul Pertemuan - CP - TP</span>
                            </div>
                            <input type="text" class="ma-input" id="wizJudul" readonly placeholder="Otomatis terisi setelah memilih CP, TP & Pertemuan">
                        </div>

                        <!-- BAR TAB MULTI-PERTEMUAN (1 MODUL AJAR BISA > 1 PERTEMUAN) -->
                        <div class="ma-field ma-field--full">
                            <div class="ma-pert-panel">
                                <div class="ma-pert-panel__head">
                                    <div>
                                        <div class="ma-pert-panel__title">
                                            <iconify-icon icon="solar:layers-minimalistic-bold"></iconify-icon>
                                            <span>Daftar Pertemuan dalam Modul Ajar Ini</span>
                                        </div>
                                        <div class="ma-pert-panel__sub">1 Modul Ajar dapat memuat 1 atau lebih pertemuan, dan setiap pertemuan dapat memilih lebih dari 1 TP (checklist), jadwal, model, metode &amp; kegiatan tersendiri.</div>
                                    </div>
                                    <span class="ma-tag ma-tag--navy" id="wizPertSummaryPill">1 Pertemuan • 2 JP</span>
                                </div>
                                <div class="ma-pert-tabs" id="wizPertemuanTabs"></div>
                            </div>
                        </div>

                        <!-- 2. PILIH TP (MULTI-TP CHECKLIST PER PERTEMUAN) -->
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">2. Pilih Tujuan Pembelajaran (TP) untuk <span id="wizActivePertBadge1" class="ma-tag ma-tag--teal" style="margin:0 4px;">Pertemuan ke-1</span> <span class="req">*</span> <span class="ma-tag ma-tag--navy" id="wizTpCount" style="margin-left:4px;">0 TP dipilih</span></label>
                                <button type="button" class="ma-expand-btn" onclick="MA.openQuickTpFromWizard()">
                                    <iconify-icon icon="solar:add-circle-bold"></iconify-icon> Buat TP &amp; ATP Baru
                                </button>
                            </div>
                            <div class="ma-tp-checklist-toolbar">
                                <input type="text" class="ma-input" id="wizTpSearch" placeholder="Cari kode TP, materi pokok / bab, atau deskripsi TP..." oninput="MA.renderWizTpChecklist()">
                                <button type="button" class="ma-expand-btn" onclick="MA.selectAllWizTp()">
                                    <iconify-icon icon="solar:checklist-bold"></iconify-icon> Pilih Semua
                                </button>
                                <button type="button" class="ma-expand-btn" onclick="MA.clearAllWizTp()">
                                    <iconify-icon icon="solar:restart-bold"></iconify-icon> Reset
                                </button>
                            </div>
                            <div class="ma-check-grid ma-check-grid--scroll" id="wizTpChecklist" style="max-height:230px;">
                                <div style="grid-column:1/-1;font-size:12.5px;color:#64748B;padding:12px;text-align:center;">-- Pilih Capaian Pembelajaran (CP) terlebih dahulu untuk memuat daftar TP --</div>
                            </div>
                        </div>

                        <!-- INFO KUOTA PERTEMUAN CP & TP DARI PROTA/PROSEM -->
                        <div class="ma-field ma-field--full" id="wizQuotaWrap" style="display:none;">
                            <div class="ma-quota-grid" id="wizQuotaCards"></div>
                        </div>

                        <!-- 3. ATP & ITP (OTOMATIS DIGABUNG DARI SEMUA TP TERCENTANG PADA PERTEMUAN INI) -->
                        <div class="ma-field">
                            <div class="ma-label-row">
                                <label class="ma-label">3. Alur Tujuan Pembelajaran (ATP — Pertemuan Ini)</label>
                                <button type="button" class="ma-expand-btn" onclick="MA.openTextPopup('Alur Tujuan Pembelajaran (ATP)', 'wizAtpCustom')">
                                    <iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar
                                </button>
                            </div>
                            <textarea class="ma-textarea" id="wizAtpCustom" placeholder="Otomatis terisi & digabungkan dari ATP milik seluruh TP yang dicentang pada pertemuan ini..."></textarea>
                        </div>
                        <div class="ma-field">
                            <div class="ma-label-row">
                                <label class="ma-label">4. Indikator Ketercapaian (ITP / IKTP — Pertemuan Ini)</label>
                                <button type="button" class="ma-expand-btn" onclick="MA.openTextPopup('Indikator Ketercapaian (ITP)', 'wizItpCustom')">
                                    <iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar
                                </button>
                            </div>
                            <textarea class="ma-textarea" id="wizItpCustom" placeholder="Otomatis terisi & digabungkan dari ITP milik seluruh TP yang dicentang pada pertemuan ini..."></textarea>
                        </div>

                        <!-- 4. PILIH SLOT PERTEMUAN DARI PROTA / PROSEM / KALDIK / JADWAL -->
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">5. Pilih Slot Pertemuan (Dari PROTA, PROSEM, Kaldik &amp; Jadwal Mengajar)</label>
                                <span class="ma-tag ma-tag--teal" id="wizSlotSourceBadge">Tersinkron Otomatis</span>
                            </div>
                            <select class="ma-select" id="wizSlotSelect" onchange="MA.onWizSlotSelectChange()">
                                <option value="">-- Centang minimal 1 TP untuk memuat slot pertemuan --</option>
                            </select>
                        </div>

                        <!-- DETAIL JADWAL PERTEMUAN AKTIF -->
                        <div class="ma-field">
                            <label class="ma-label">Pertemuan Ke- <span class="req">*</span></label>
                            <input type="number" class="ma-input" id="wizPertemuanKe" min="1" value="1" oninput="MA.onWizPertemuanKeInput()">
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Tanggal Pelaksanaan (Kaldik / Jadwal)</label>
                            <input type="text" class="ma-input" id="wizTanggal" data-ilm-calendar="date" placeholder="Pilih tanggal..." readonly>
                        </div>
                        <div class="ma-field ma-field--full">
                            <div class="ma-form-grid">
                                <div class="ma-field">
                                    <label class="ma-label">Jam Mulai</label>
                                    <input type="time" class="ma-input" id="wizJamMulai" value="07:30">
                                </div>
                                <div class="ma-field">
                                    <label class="ma-label">Jam Selesai</label>
                                    <input type="time" class="ma-input" id="wizJamSelesai" value="09:00">
                                </div>
                            </div>
                        </div>
                        <textarea id="wizTpCustom" style="display:none;"></textarea>
                    </div>
                </div>

                <!-- STEP 2: MODEL, METODE (PER PERTEMUAN), MEDIA, SUMBER BELAJAR & BANK MATERI -->
                <div class="ma-wizard-step" data-step="2">
                    <div class="ma-pert-panel" style="margin-bottom:14px;">
                        <div class="ma-pert-panel__head">
                            <div>
                                <div class="ma-pert-panel__title">
                                    <iconify-icon icon="solar:widget-4-bold"></iconify-icon>
                                    <span>Atur Model &amp; Metode per Pertemuan</span>
                                </div>
                                <div class="ma-pert-panel__sub">Setiap pertemuan bisa memakai kombinasi Model &amp; Metode berbeda (sintaks otomatis dilebur).</div>
                            </div>
                            <button type="button" class="ma-expand-btn" onclick="MA.copyWizPedagogyToAll()" title="Salin Model & Metode pertemuan aktif ke seluruh pertemuan lain di modul ini">
                                <iconify-icon icon="solar:copy-bold"></iconify-icon> Salin ke Semua Pertemuan
                            </button>
                        </div>
                        <div class="ma-pert-tabs" id="wizPertemuanTabsStep2"></div>
                    </div>
                    <div class="ma-form-grid">
                        <div class="ma-field ma-field--full">
                            <label class="ma-label">Tautkan Bank Materi (Berlaku untuk Modul Ini — Opsional)</label>
                            <select class="ma-select" id="wizMateriId">
                                <option value="">-- Tidak ditautkan --</option>
                            </select>
                        </div>
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Model Pembelajaran <span id="wizActivePertBadge2" class="ma-tag ma-tag--teal" style="margin:0 4px;">Pertemuan ke-1</span> (Otomatis Memuat Sintaks ke Kegiatan Inti) <span class="ma-tag ma-tag--teal" id="wizModelCount" style="margin-left:6px;">0 Model</span></label>
                                <button type="button" class="ma-expand-btn" onclick="MA.applySintaksToWizard()">
                                    <iconify-icon icon="solar:magic-stick-3-bold"></iconify-icon> Terapkan Sintaks ke Pertemuan Ini
                                </button>
                            </div>
                            <div class="ma-ped-toolbar">
                                <input type="text" class="ma-input" id="wizModelSearch" placeholder="Cari model pembelajaran atau tahap sintaks (mis. Deep Learning, TPS, 5E, PAI)..." oninput="MA.renderWizardModelGrid()">
                                <select class="ma-select" id="wizModelCatFilter" onchange="MA.renderWizardModelGrid()" style="max-width:220px;">
                                    <option value="">Semua Kategori Model</option>
                                </select>
                            </div>
                            <div class="ma-check-grid ma-check-grid--scroll" id="wizModelGrid"></div>
                            <div class="ma-sintaks-preview" id="wizSintaksPreview" style="display:none;"></div>
                        </div>
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Metode Pembelajaran <span class="ma-tag ma-tag--navy" id="wizMetodeCount" style="margin-left:6px;">0 Metode</span></label>
                            </div>
                            <div class="ma-ped-toolbar">
                                <input type="text" class="ma-input" id="wizMetodeSearch" placeholder="Cari metode pembelajaran (mis. Talaqqi, Gallery Walk, Snowball, Studi Kasus, Debat)..." oninput="MA.renderWizardMetodeGrid()">
                            </div>
                            <div class="ma-check-grid ma-check-grid--scroll" id="wizMetodeGrid"></div>
                            <div class="ma-sintaks-preview" id="wizMetodePreview" style="display:none;"></div>
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Media &amp; Sarana Pembelajaran (Umum Modul)</label>
                            <div class="ma-chip-group" id="wizMediaChips" style="margin-bottom:6px;"></div>
                            <input type="text" class="ma-input" id="wizMedia" placeholder="Contoh: LCD Proyektor, PPT Interaktif, Al-Qur'an, LKPD Digital">
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Sumber Belajar / Daftar Pustaka (Umum Modul)</label>
                            <div class="ma-chip-group" id="wizSumberChips" style="margin-bottom:6px;"></div>
                            <input type="text" class="ma-input" id="wizSumber" placeholder="Contoh: Buku Paket PAI Kemendikbud, Tafsir Al-Misbah">
                        </div>
                    </div>
                </div>

                <!-- STEP 3: PEMAHAMAN BERMAKNA & PERTANYAAN PEMANTIK -->
                <div class="ma-wizard-step" data-step="3">
                    <div class="ma-form-grid">
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Pemahaman Bermakna</label>
                                <button type="button" class="ma-expand-btn" onclick="MA.openTextPopup('Pemahaman Bermakna', 'wizPemahaman')">
                                    <iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar
                                </button>
                            </div>
                            <textarea class="ma-textarea ma-textarea--lg" id="wizPemahaman" placeholder="Manfaat kontekstual dan makna mendalam yang akan diperoleh peserta didik..."></textarea>
                        </div>
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Pertanyaan Pemantik</label>
                                <button type="button" class="ma-expand-btn" onclick="MA.openTextPopup('Pertanyaan Pemantik', 'wizPemantik')">
                                    <iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar
                                </button>
                            </div>
                            <textarea class="ma-textarea ma-textarea--lg" id="wizPemantik" placeholder="2-4 pertanyaan terbuka untuk menumbuhkan rasa ingin tahu dan nalar kritis siswa..."></textarea>
                        </div>
                    </div>
                </div>

                <!-- STEP 4: KEGIATAN PEMBELAJARAN & ALOKASI WAKTU (PER PERTEMUAN) -->
                <div class="ma-wizard-step" data-step="4">
                    <div class="ma-pert-panel" style="margin-bottom:14px;">
                        <div class="ma-pert-panel__head">
                            <div>
                                <div class="ma-pert-panel__title">
                                    <iconify-icon icon="solar:clock-circle-bold"></iconify-icon>
                                    <span>Alokasi Waktu &amp; Skenario Kegiatan per Pertemuan</span>
                                </div>
                                <div class="ma-pert-panel__sub">Pilih tab pertemuan untuk mengisi JP, durasi Pembukaan/Inti/Penutup, dan langkah kegiatannya.</div>
                            </div>
                            <span class="ma-tag ma-tag--teal" id="wizActivePertBadge4">Pertemuan ke-1</span>
                        </div>
                        <div class="ma-pert-tabs" id="wizPertemuanTabsStep4"></div>
                    </div>

                    <div class="ma-form-grid ma-form-grid--4" style="margin-bottom:14px;">
                        <div class="ma-field">
                            <label class="ma-label">Menit per JP (Pertemuan Ini)</label>
                            <input type="number" class="ma-input" id="wizAlokasiPerJp" value="45" min="15" max="120" oninput="MA.recalcWizDuration(true)">
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Jumlah JP (Pertemuan Ini)</label>
                            <input type="number" class="ma-input" id="wizJumlahJp" value="2" min="1" max="12" oninput="MA.recalcWizDuration(true)">
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Target Peserta Didik (Umum)</label>
                            <input type="text" class="ma-input" id="wizTargetDidik" value="Peserta Didik Reguler / Tipikal">
                        </div>
                        <div class="ma-field">
                            <label class="ma-label">Distribusi Otomatis</label>
                            <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" style="height:41px;justify-content:center;" onclick="MA.recalcWizDuration(true)">
                                <iconify-icon icon="solar:clock-circle-bold"></iconify-icon> 15/70/15%
                            </button>
                        </div>
                    </div>

                    <div class="ma-duration-box" id="wizDurationSummary" style="margin-bottom:14px;"></div>

                    <div class="ma-form-grid ma-form-grid--3" style="margin-bottom:14px;">
                        <div class="ma-field"><label class="ma-label">Durasi Pembukaan (Menit)</label><input type="number" class="ma-input" id="wizDurPembukaan" value="14" min="0" oninput="MA.recalcWizDuration(false)"></div>
                        <div class="ma-field"><label class="ma-label">Durasi Kegiatan Inti (Menit)</label><input type="number" class="ma-input" id="wizDurInti" value="63" min="0" oninput="MA.recalcWizDuration(false)"></div>
                        <div class="ma-field"><label class="ma-label">Durasi Penutup (Menit)</label><input type="number" class="ma-input" id="wizDurPenutup" value="13" min="0" oninput="MA.recalcWizDuration(false)"></div>
                    </div>

                    <div class="ma-form-grid">
                        <div class="ma-field ma-field--full">
                            <label class="ma-label">Persiapan Pembelajaran (Umum Modul)</label>
                            <textarea class="ma-textarea" id="wizPersiapan" placeholder="Menyiapkan ruangan, proyektor, LKPD, daftar presensi..."></textarea>
                        </div>
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Kegiatan Pendahuluan / Pembukaan (Pertemuan Ini)</label>
                                <button type="button" class="ma-expand-btn" onclick="MA.openTextPopup('Kegiatan Pendahuluan', 'wizKegPendahuluan')"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button>
                            </div>
                            <textarea class="ma-textarea" id="wizKegPendahuluan"></textarea>
                        </div>
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Kegiatan Inti — Sintaks Gabungan (Pertemuan Ini)</label>
                                <div style="display:flex;gap:6px;">
                                    <button type="button" class="ma-expand-btn" onclick="MA.applySintaksToWizard()"><iconify-icon icon="solar:magic-stick-3-bold"></iconify-icon> Muat Sintaks</button>
                                    <button type="button" class="ma-expand-btn" onclick="MA.openTextPopup('Kegiatan Inti', 'wizKegInti')"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button>
                                </div>
                            </div>
                            <textarea class="ma-textarea ma-textarea--lg" id="wizKegInti"></textarea>
                        </div>
                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Kegiatan Penutup (Pertemuan Ini)</label>
                                <button type="button" class="ma-expand-btn" onclick="MA.openTextPopup('Kegiatan Penutup', 'wizKegPenutup')"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button>
                            </div>
                            <textarea class="ma-textarea" id="wizKegPenutup"></textarea>
                        </div>
                    </div>
                </div>

                <!-- STEP 5: ASESMEN, DIMENSI PROFIL LULUSAN & REFLEKSI -->
                <div class="ma-wizard-step" data-step="5">
                    <div class="ma-form-grid">
                        <div class="ma-field ma-field--full">
                            <label class="ma-label">Dimensi Profil Lulusan</label>
                            <div class="ma-chip-group" id="wizP5Chips" style="margin-bottom:8px;"></div>
                            <textarea class="ma-textarea" id="wizP5" placeholder="Pilih dimensi di atas atau tuliskan Dimensi Profil Lulusan yang dikembangkan..."></textarea>
                        </div>
                        <div class="ma-field"><label class="ma-label">Asesmen Diagnostik</label><textarea class="ma-textarea" id="wizAsDiag"></textarea></div>
                        <div class="ma-field"><label class="ma-label">Asesmen Formatif</label><textarea class="ma-textarea" id="wizAsForm"></textarea></div>
                        <div class="ma-field"><label class="ma-label">Asesmen Sumatif</label><textarea class="ma-textarea" id="wizAsSum"></textarea></div>
                        <div class="ma-field"><label class="ma-label">Pengayaan &amp; Remedial</label><textarea class="ma-textarea" id="wizPengRem"></textarea></div>
                        <div class="ma-field"><label class="ma-label">Refleksi Guru</label><textarea class="ma-textarea" id="wizRefGuru"></textarea></div>
                        <div class="ma-field"><label class="ma-label">Refleksi Peserta Didik</label><textarea class="ma-textarea" id="wizRefSiswa"></textarea></div>
                    </div>
                </div>

                <!-- STEP 6: GLOSARIUM, LKPD & MULTI-LAMPIRAN (OTOMATIS QR CODE DI PDF) -->
                <div class="ma-wizard-step" data-step="6">
                    <div class="ma-form-grid">
                        <div class="ma-field"><label class="ma-label">Panduan LKPD (Opsional)</label><textarea class="ma-textarea" id="wizLkpd"></textarea></div>
                        <div class="ma-field"><label class="ma-label">Bahan Bacaan (Opsional)</label><textarea class="ma-textarea" id="wizBahanBacaan"></textarea></div>
                        <div class="ma-field ma-field--full"><label class="ma-label">Glosarium</label><textarea class="ma-textarea" id="wizGlosarium"></textarea></div>

                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Upload Berkas Lampiran (Bisa Pilih Lebih Dari 1 File — Otomatis Menjadi QR Code di PDF)</label>
                                <span class="ma-tag ma-tag--teal"><iconify-icon icon="solar:qr-code-bold"></iconify-icon> Auto QR Code</span>
                            </div>
                            <input type="file" class="ma-input" id="wizFileLampiran" multiple accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.zip" onchange="MA.previewWizFiles()">
                            <div id="wizSelectedFilesInfo" style="font-size:12px;color:#0D7A87;font-weight:600;margin-top:4px;"></div>
                        </div>

                        <div class="ma-field ma-field--full">
                            <div class="ma-label-row">
                                <label class="ma-label">Atau Tambahkan Tautan Lampiran Eksternal (Google Drive / Video / LKPD Online)</label>
                                <button type="button" class="ma-expand-btn" onclick="MA.addWizLinkRow()">+ Tambah Tautan</button>
                            </div>
                            <div id="wizLinksList" style="display:flex;flex-direction:column;gap:8px;"></div>
                        </div>

                        <div class="ma-field ma-field--full">
                            <label class="ma-label">Status Awal Penyimpanan</label>
                            <select class="ma-select" id="wizStatusInit">
                                <option value="Draft">Draft (Masih Bisa Diedit)</option>
                                <option value="Published">Langsung Terbitkan (Published)</option>
                            </select>
                        </div>
                    </div>

                    <div class="ma-alert-banner ma-alert-banner--teal" id="wizFinalSummary" style="margin-top:14px;margin-bottom:0;"></div>
                </div>

            </div>

            <div class="ilm-modal-footer" style="justify-content:space-between;">
                <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" id="wizBtnPrev" onclick="MA.wizPrev()">
                    <iconify-icon icon="solar:arrow-left-bold"></iconify-icon>
                    <span>Sebelumnya</span>
                </button>
                <div style="display:flex;gap:8px;align-items:center;">
                    <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" onclick="closeIlmunaModal('modalCreateModulAjar')">Batal</button>
                    <button type="button" class="ilmuna-btn ilmuna-btn--teal" id="wizBtnNext" onclick="MA.wizNext()">
                        <span>Lanjut</span>
                        <iconify-icon icon="solar:arrow-right-bold"></iconify-icon>
                    </button>
                    <button type="button" class="ilmuna-btn ilmuna-btn--gold" id="wizBtnSave" style="display:none;" onclick="MA.submitCreateModul()">
                        <iconify-icon icon="solar:diskette-bold"></iconify-icon>
                        <span>Simpan Modul Ajar</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ==========================================================================
     MODAL 2 & 3: TAMBAH / EDIT / SINKRON CP (KHUSUS ADMIN — MULTIPLE CHOICE KELAS!)
     ========================================================================== -->
<?php if ($canManageCp): ?>
<div class="ilm-modal-backdrop" id="modalCpForm" aria-hidden="true">
    <div class="ilm-modal-dialog" style="max-width:760px;">
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:diploma-verified-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title" id="cpModalTitle">Tambah Capaian Pembelajaran (CP)</h3>
                    <p class="ilm-modal-header__subtitle">Centang banyak kelas/rombel sekaligus agar CP otomatis tersimpan ke seluruh kelas terpilih</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-close" onclick="closeIlmunaModal('modalCpForm')" aria-label="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>
        <form id="formCp" onsubmit="MA.submitCp(event)">
            <div class="ilm-modal-body">
                <input type="hidden" id="cpFormId" value="0">
                <input type="hidden" id="cpFormSingleKmp" value="0">
                <input type="hidden" id="cpFormEditElemenId" value="0">
                <div class="ma-form-grid">

                    <!-- Mode Tambah: Filter Mapel + Multiple Choice Kelas -->
                    <div class="ma-field ma-field--full" id="cpMultiClassSection">
                        <div class="ma-label-row" style="margin-bottom:4px;">
                            <label class="ma-label">Filter Mata Pelajaran &amp; Centang Kelas / Rombel (Multiple Choice) <span class="req">*</span></label>
                            <button type="button" class="ma-expand-btn" onclick="MA.toggleAllCpClasses()">
                                <iconify-icon icon="solar:checklist-bold"></iconify-icon> Pilih Semua Kelas Tampil
                            </button>
                        </div>
                        <select class="ma-select" id="cpFormMapelFilter" onchange="MA.renderCpMultiClassGrid()" style="margin-bottom:8px;">
                            <option value="">Semua Mata Pelajaran</option>
                        </select>
                        <div class="ma-check-grid" id="cpFormKmpGrid" style="max-height:200px;overflow-y:auto;padding:2px;"></div>
                    </div>

                    <!-- Mode Edit: Info Kelas -->
                    <div class="ma-field ma-field--full" id="cpEditClassBadge" style="display:none;">
                        <label class="ma-label">Kelas &amp; Mata Pelajaran</label>
                        <input type="text" class="ma-input" id="cpEditClassLabel" readonly>
                    </div>

                    <div class="ma-field">
                        <label class="ma-label">Pilih Nama Elemen yang Sudah Ada</label>
                        <select class="ma-select" id="cpFormElemenNama">
                            <option value="">-- Atau ketik Elemen baru di samping --</option>
                        </select>
                    </div>
                    <div class="ma-field">
                        <label class="ma-label">Atau Nama Elemen Baru</label>
                        <input type="text" class="ma-input" id="cpFormNewElemen" placeholder="Contoh: Al-Qur'an Hadis / Akidah / Fikih">
                    </div>
                    <div class="ma-field ma-field--full">
                        <label class="ma-label">Fase Kurikulum Merdeka</label>
                        <select class="ma-select" id="cpFormFase">
                            <option value="AUTO">Otomatis Sesuai Jenjang Masing-masing Kelas (Disarankan)</option>
                            <option value="Fase E">Fase E — Kelas 10 (SMA/MA/SMK/MAK/Paket C)</option>
                            <option value="Fase F">Fase F — Kelas 11–12 SMA/MA/SMK/MAK/Paket C (s.d. Kelas 13 SMK 4 Tahun)</option>
                            <option value="Fase D">Fase D — Kelas 7–9 (SMP/MTs/Paket B)</option>
                            <option value="Fase C">Fase C — Kelas 5–6 (SD/MI/Paket A)</option>
                            <option value="Fase B">Fase B — Kelas 3–4 (SD/MI/Paket A)</option>
                            <option value="Fase A">Fase A — Kelas 1–2 (SD/MI/Paket A)</option>
                        </select>
                    </div>
                    <div class="ma-field ma-field--full">
                        <label class="ma-label">Deskripsi Capaian Pembelajaran (CP) <span class="req">*</span></label>
                        <textarea class="ma-textarea ma-textarea--lg" id="cpFormText" required placeholder="Tuliskan rumusan lengkap Capaian Pembelajaran (CP)..."></textarea>
                    </div>
                </div>
            </div>
            <div class="ilm-modal-footer">
                <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" onclick="closeIlmunaModal('modalCpForm')">Batal</button>
                <button type="submit" class="ilmuna-btn ilmuna-btn--teal" id="cpBtnSubmit">
                    <iconify-icon icon="solar:diskette-bold"></iconify-icon>
                    <span>Simpan CP</span>
                </button>
            </div>
        </form>
    </div>
</div>

<div class="ilm-modal-backdrop" id="modalSyncCp" aria-hidden="true">
    <div class="ilm-modal-dialog" style="max-width:640px;">
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:copy-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title">Sinkronisasi CP antar Rombel</h3>
                    <p class="ilm-modal-header__subtitle">Salin Elemen &amp; CP dari 1 kelas sumber ke banyak kelas tujuan sekaligus</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-close" onclick="closeIlmunaModal('modalSyncCp')" aria-label="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>
        <form onsubmit="MA.submitSyncCp(event)">
            <div class="ilm-modal-body">
                <div class="ma-form-grid">
                    <div class="ma-field ma-field--full">
                        <label class="ma-label">Kelas Sumber (Yang Sudah Punya CP) <span class="req">*</span></label>
                        <select class="ma-select" id="syncSourceKmp" required></select>
                    </div>
                    <div class="ma-field ma-field--full">
                        <label class="ma-label">Centang Kelas Tujuan (Bisa Lebih Dari 1) <span class="req">*</span></label>
                        <div class="ma-check-grid" id="syncTargetKmpGrid" style="max-height:220px;overflow-y:auto;"></div>
                    </div>
                </div>
            </div>
            <div class="ilm-modal-footer">
                <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" onclick="closeIlmunaModal('modalSyncCp')">Batal</button>
                <button type="submit" class="ilmuna-btn ilmuna-btn--teal" id="btnSyncSubmit">
                    <iconify-icon icon="solar:refresh-bold"></iconify-icon>
                    <span>Mulai Sinkronisasi</span>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ==========================================================================
     MODAL 4 & 5: TP, ATP & ITP (KHUSUS GURU — TIDAK ADA DI PANEL ADMIN)
     ========================================================================== -->
<?php if ($canManageTp): ?>
<div class="ilm-modal-backdrop" id="modalTpForm" aria-hidden="true">
    <div class="ilm-modal-dialog" style="max-width:780px;">
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:target-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title" id="tpModalTitle">Buat Tujuan Pembelajaran (TP)</h3>
                    <p class="ilm-modal-header__subtitle">Diturunkan dari CP yang ditetapkan Admin Kurikulum</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-close" onclick="closeIlmunaModal('modalTpForm')" aria-label="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>
        <form id="formTp" onsubmit="MA.submitTp(event)">
            <div class="ilm-modal-body">
                <input type="hidden" id="tpFormId" value="0">
                <div class="ma-form-grid">
                    <div class="ma-field ma-field--full">
                        <div class="ma-cp-picker-head">
                            <label class="ma-label" style="margin:0;">Pilih Capaian Pembelajaran (CP) Induk <span class="req">*</span></label>
                            <span class="ma-tag ma-tag--teal" id="tpFormCpCount">0 CP</span>
                        </div>
                        <input type="hidden" id="tpFormCp" value="" required>
                        <input type="text" class="ma-input" id="tpFormCpSearch" placeholder="Cari teks CP, elemen, mapel, atau rombel kelas..." oninput="MA.renderTpCpPicker(this.value)" style="margin-bottom:8px;">
                        <div class="ma-cp-picker-list" id="tpFormCpPicker"></div>
                    </div>
                    <div class="ma-field">
                        <label class="ma-label">Kode TP (Otomatis jika kosong)</label>
                        <input type="text" class="ma-input" id="tpFormKode" placeholder="Contoh: 1.1 atau TP.1">
                    </div>
                    <div class="ma-field">
                        <label class="ma-label">Alokasi Waktu (JP)</label>
                        <input type="number" class="ma-input" id="tpFormJp" value="4" min="1" max="40">
                    </div>
                    <div class="ma-field ma-field--full">
                        <div class="ma-label-row">
                            <label class="ma-label">Bab / Materi Pokok / Lingkup Materi <span class="req">*</span></label>
                            <span class="ma-tag ma-tag--teal">1 Bab bisa memuat banyak TP (otomatis jadi Modul Per Bab)</span>
                        </div>
                        <input type="text" class="ma-input" id="tpFormMateri" list="tpBabSuggestions" required placeholder="Ketik Bab baru atau pilih Bab yang sudah ada (mis: Bab 1 Sabar dalam Musibah dan Ujian)">
                        <datalist id="tpBabSuggestions"></datalist>
                        <div id="tpBabQuickPills" class="ma-chip-row" style="margin-top:6px;"></div>
                    </div>
                    <div class="ma-field ma-field--full">
                        <label class="ma-label">Uraian Tujuan Pembelajaran (TP) <span class="req">*</span></label>
                        <textarea class="ma-textarea ma-textarea--lg" id="tpFormText" required placeholder="Peserta didik mampu..."></textarea>
                    </div>
                    <div class="ma-field" id="tpInitAtpWrap">
                        <label class="ma-label">Alur Tujuan Pembelajaran Awal (ATP - Opsional)</label>
                        <textarea class="ma-textarea" id="tpFormInitAtp"></textarea>
                    </div>
                    <div class="ma-field" id="tpInitItpWrap">
                        <label class="ma-label">Indikator Ketercapaian Awal (ITP - Opsional)</label>
                        <textarea class="ma-textarea" id="tpFormInitItp"></textarea>
                    </div>
                </div>
            </div>
            <div class="ilm-modal-footer">
                <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" onclick="closeIlmunaModal('modalTpForm')">Batal</button>
                <button type="submit" class="ilmuna-btn ilmuna-btn--teal" id="tpBtnSubmit">
                    <iconify-icon icon="solar:diskette-bold"></iconify-icon>
                    <span>Simpan TP</span>
                </button>
            </div>
        </form>
    </div>
</div>

<div class="ilm-modal-backdrop" id="modalSubTpForm" aria-hidden="true">
    <div class="ilm-modal-dialog" style="max-width:580px;">
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:checklist-minimalistic-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title" id="subTpModalTitle">Tambah ATP / ITP</h3>
                    <p class="ilm-modal-header__subtitle" id="subTpModalSub">Lengkapi rincian alur dan indikator ketercapaian</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-close" onclick="closeIlmunaModal('modalSubTpForm')" aria-label="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>
        <form onsubmit="MA.submitSubTp(event)">
            <div class="ilm-modal-body">
                <input type="hidden" id="subTpMode" value="atp">
                <input type="hidden" id="subTpId" value="0">
                <input type="hidden" id="subTpParentId" value="0">
                <div class="ma-form-grid">
                    <div class="ma-field" id="subTpKodeWrap" style="display:none;">
                        <label class="ma-label">Kode Indikator (ITP)</label>
                        <input type="text" class="ma-input" id="subTpKode" placeholder="Contoh: 1.1.1">
                    </div>
                    <div class="ma-field">
                        <label class="ma-label">Urutan</label>
                        <input type="number" class="ma-input" id="subTpUrutan" value="1" min="1">
                    </div>
                    <div class="ma-field ma-field--full">
                        <label class="ma-label" id="subTpTextLabel">Uraian <span class="req">*</span></label>
                        <textarea class="ma-textarea ma-textarea--lg" id="subTpText" required></textarea>
                    </div>
                    <div class="ma-field ma-field--full" id="subTpDescWrap" style="display:none;">
                        <label class="ma-label">Kriteria / Deskripsi Ketercapaian (Opsional)</label>
                        <textarea class="ma-textarea" id="subTpDesc"></textarea>
                    </div>
                </div>
            </div>
            <div class="ilm-modal-footer">
                <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" onclick="closeIlmunaModal('modalSubTpForm')">Batal</button>
                <button type="submit" class="ilmuna-btn ilmuna-btn--teal">
                    <iconify-icon icon="solar:diskette-bold"></iconify-icon>
                    <span>Simpan</span>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ==========================================================================
     MODAL 5B: PENGATURAN KHUSUS DOKUMEN ATP (TERPISAH DARI MODUL AJAR)
     ========================================================================== -->
<?php if ($canManageTp): ?>
<div class="ilm-modal-backdrop" id="modalAtpSettings" aria-hidden="true">
    <div class="ilm-modal-dialog" style="max-width:920px;">
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:settings-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title">Pengaturan Khusus Alur &amp; Tujuan Pembelajaran (ATP)</h3>
                    <p class="ilm-modal-header__subtitle" id="atpSetSubtitle">Pengaturan ini khusus untuk dokumen ATP dan terpisah sepenuhnya dari Modul Ajar</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-close" onclick="closeIlmunaModal('modalAtpSettings')" aria-label="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>
        <form id="formAtpSettings" onsubmit="MA.submitAtpSettings(event, false)">
            <div class="ilm-modal-body" style="max-height:74vh;overflow-y:auto;">
                <input type="hidden" id="atpSetKmpId" value="0">
                <div class="ma-section-card" style="margin-bottom:14px;">
                    <div class="ma-section-card__head">
                        <h4 class="ma-section-card__title" style="font-size:14px;"><span class="ma-section-icon"><iconify-icon icon="solar:document-text-bold"></iconify-icon></span> A. Identitas &amp; Pengaturan Umum Dokumen ATP</h4>
                    </div>
                    <div class="ma-section-card__body">
                        <div class="ma-form-grid">
                            <div class="ma-field">
                                <label class="ma-label">Pilih Kelas &amp; Mata Pelajaran</label>
                                <select class="ma-select" id="atpSetKmpSelect" onchange="MA.loadAtpSettingsForKmp(this.value)"></select>
                            </div>
                            <div class="ma-field">
                                <label class="ma-label">Tahun Penyusunan ATP</label>
                                <input type="text" class="ma-input" id="atpSetTahun" placeholder="2026/2027">
                            </div>
                            <div class="ma-field">
                                <label class="ma-label">Jenjang Sekolah</label>
                                <input type="text" class="ma-input" id="atpSetJenjang" placeholder="SMA / MA / SMK">
                            </div>
                            <div class="ma-field">
                                <label class="ma-label">Nomor SK Capaian Pembelajaran</label>
                                <input type="text" class="ma-input" id="atpSetNomorCp" placeholder="Nomor : 32 Tahun 2024">
                            </div>
                            <div class="ma-field">
                                <label class="ma-label">Beban Belajar (JP per Pekan)</label>
                                <input type="number" class="ma-input" id="atpSetJpPekan" min="1" max="20" value="3">
                            </div>
                            <div class="ma-field ma-field--full">
                                <label class="ma-label">Ringkasan Capaian Pembelajaran Fase (Paragraf Pengantar ATP)</label>
                                <textarea class="ma-textarea" id="atpSetCpUmum" placeholder="Contoh: Pada akhir Fase F, peserta didik mampu memahami beberapa ayat Al-Qur'an dan hadis..."></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="ma-section-card" style="margin-bottom:0;">
                    <div class="ma-section-card__head">
                        <h4 class="ma-section-card__title" style="font-size:14px;"><span class="ma-section-icon"><iconify-icon icon="solar:layers-minimalistic-bold"></iconify-icon></span> B. Pengaturan ATP Per Bab (Semester, Pekan, Kata Kunci, Alur CP, P5 &amp; Glosarium)</h4>
                    </div>
                    <div class="ma-section-card__body" id="atpSetBabsContainer">
                        <div class="ma-selected-empty">Memuat daftar Bab / Lingkup Materi...</div>
                    </div>
                </div>
            </div>
            <div class="ilm-modal-footer">
                <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" onclick="closeIlmunaModal('modalAtpSettings')">Batal</button>
                <button type="button" class="ilmuna-btn ilmuna-btn--sky" id="btnAtpSetSaveDownload" onclick="MA.submitAtpSettings(null, true)">
                    <iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon>
                    <span>Simpan &amp; Unduh ATP PDF</span>
                </button>
                <button type="submit" class="ilmuna-btn ilmuna-btn--teal" id="btnAtpSetSave">
                    <iconify-icon icon="solar:diskette-bold"></iconify-icon>
                    <span>Simpan Pengaturan ATP</span>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ==========================================================================
     MODAL 6: TEXT POPUP EDITOR LAYAR LEBAR
     ========================================================================== -->
<div class="ilm-modal-backdrop" id="modalTextPopup" aria-hidden="true">
    <div class="ilm-modal-dialog" style="max-width:820px;">
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:document-text-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title" id="textPopupTitle">Editor Teks</h3>
                    <p class="ilm-modal-header__subtitle">Mode penyuntingan luas &amp; nyaman</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-close" onclick="closeIlmunaModal('modalTextPopup')" aria-label="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>
        <div class="ilm-modal-body">
            <textarea class="ma-textarea" id="textPopupArea" style="min-height:360px;font-size:14px;line-height:1.65;"></textarea>
        </div>
        <div class="ilm-modal-footer">
            <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" onclick="closeIlmunaModal('modalTextPopup')">Tutup</button>
            <button type="button" class="ilmuna-btn ilmuna-btn--teal" id="textPopupSaveBtn" onclick="MA.saveTextPopup()">
                <iconify-icon icon="solar:check-circle-bold"></iconify-icon>
                <span>Terapkan Teks</span>
            </button>
        </div>
    </div>
</div>

<script>
    window.ILMUNA_MODUL_AJAR_CFG = {
        baseUrl: <?= json_encode(BASE_URL) ?>,
        endpoint: <?= json_encode(BASE_URL . '/dashboard/guru/modul-ajar') ?>,
        html2pdfUrl: <?= json_encode(BASE_URL . '/assets/js/html2pdf.bundle.min.js?v=' . (file_exists(BASE_PATH . '/assets/js/html2pdf.bundle.min.js') ? filemtime(BASE_PATH . '/assets/js/html2pdf.bundle.min.js') : '1')) ?>,
        activeRole: <?= json_encode($activeRole) ?>,
        isAdmin: <?= $isAdmin ? 'true' : 'false' ?>,
        canManageCp: <?= $canManageCp ? 'true' : 'false' ?>,
        canManageTp: <?= $canManageTp ? 'true' : 'false' ?>,
        canManageModul: <?= $canManageModul ? 'true' : 'false' ?>,
        canUnlockFinal: <?= $canUnlockFinal ? 'true' : 'false' ?>
    };
</script>
<script src="<?= BASE_URL ?>/assets/js/guru-modul-ajar.js?v=<?= $maJsVer ?>" defer></script>

<?php include BASE_PATH . '/includes/footer.php'; ?>
