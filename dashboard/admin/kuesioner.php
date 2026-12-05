<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — MANAJEMEN KUESIONER, ANGKET & SURVEI MULTI-SKALA PER KELAS
 * ==============================================================================
 * Menu Mandiri Terpisah dari Asesmen (CBT & Bank Asesmen).
 * Mendukung 19 Skala Lengkap (Likert 4/5/7, Frekuensi, Kepuasan CSAT, Kepentingan,
 * Guttman, Semantic Differential 5/7, Rating 1-10, NPS 0-10, Stapel -5/+5,
 * Thurstone 1-11, Bogardus 1-7, Nominal, Multi-Pilih, Ranking Borda, Terbuka),
 * Reverse Scoring Otomatis, Template DOCX/XLSX + Importer, Akses Exam Browser CBT
 * & Portal Siswa Per Kelas, Analisis Psikometrik (Cronbach Alpha, NPS, Dimensi),
 * dan Panduan Skor Lengkap.
 *
 * Standar UI: Data-First (Zero Title/Hero), Segmented Tabs (curriculum.php),
 *             Toolbar (assessment-access.php), Zero Page Reload, window.Ilmuna.
 * ==============================================================================
 */

$isAjaxReq = isset($_REQUEST['action']) && $_REQUEST['action'] !== 'print_access_cards';
if ($isAjaxReq) {
    if (ob_get_level() === 0) ob_start();
    @ini_set('display_errors', '0');
}

require_once __DIR__ . '/../../config.php';

if (!$isAjaxReq && isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'kuesioner.php') !== false) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !isset($_GET['action'])) {
        $cleanUrl = str_replace('kuesioner.php', 'kuesioner', $_SERVER['REQUEST_URI']);
        header('Location: ' . $cleanUrl, true, 301);
        exit;
    }
}

require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../database.php';
require_once __DIR__ . '/../../includes/kuesioner-schema.php';

function kueJson($success, $data = [], $message = '', $httpCode = 200) {
    while (ob_get_level()) ob_end_clean();
    if ($httpCode !== 200 && !headers_sent()) {
        http_response_code($httpCode);
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo json_encode([
        'success' => (bool)$success,
        'message' => (string)$message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (php_sapi_name() !== 'cli') {
    if ($isAjaxReq) {
        if (!isLoggedIn()) {
            kueJson(false, ['session_expired' => true], 'Sesi login telah berakhir. Silakan muat ulang halaman dan login kembali.', 401);
        }
        if (!hasRole('admin') && !hasRole('guru')) {
            kueJson(false, [], 'Akses ditolak. Halaman ini khusus Admin & Guru.', 403);
        }
    } else {
        requireRole(['admin', 'guru']);
    }
}

try {
    $pdo = getDBConnection();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        throw new RuntimeException('Layanan MySQL belum aktif. Pastikan MySQL Laragon / server database sedang berjalan.');
    }
    ensureKuesionerSchema($pdo);
} catch (Throwable $dbErr) {
    if ($isAjaxReq) {
        kueJson(false, ['db_error' => true], 'Koneksi database gagal: ' . $dbErr->getMessage(), 503);
    }
    throw $dbErr;
}
$currentUser = getCurrentUser();

function kueGenToken($len = 6) {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

function kueAccessSelectBase() {
    return "
        SELECT
            'kuesioner' AS tipe_kategori,
            ak.id,
            ak.id_kuesioner,
            ak.id_kuesioner AS id_asesmen,
            ak.nomor_peserta,
            ak.username_ujian,
            ak.password_ujian,
            ak.token_sesi,
            CASE
                WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 'Selesai'
                WHEN COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1 OR COALESCE(csu.status_sesi, '') = 'Terkunci / Freeze' OR ak.status_akses = 'Terkunci' THEN 'Terkunci'
                WHEN COALESCE(csu.status_sesi, '') = 'Sedang Mengerjakan' OR ak.status_akses = 'Sedang Mengerjakan' THEN 'Sedang Mengerjakan'
                ELSE ak.status_akses
            END AS status_akses,
            COALESCE(csu.status_sesi, ak.status_akses) AS status_sesi,
            ak.waktu_mulai,
            COALESCE(ak.waktu_selesai, csu.waktu_selesai) AS waktu_selesai,
            CASE
                WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 0
                WHEN (ak.status_akses IN ('Sedang Mengerjakan', 'Terkunci') OR COALESCE(csu.status_sesi, '') IN ('Sedang Mengerjakan', 'Terkunci / Freeze') OR COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1)
                     AND COALESCE(csu.sisa_waktu_detik, ak.sisa_waktu_detik) > 0
                     AND COALESCE(csu.updated_at, csu.waktu_freeze, ak.updated_at, csu.waktu_mulai, ak.waktu_mulai) IS NOT NULL THEN
                    GREATEST(0, CAST(COALESCE(csu.sisa_waktu_detik, ak.sisa_waktu_detik) AS SIGNED) - TIMESTAMPDIFF(SECOND, COALESCE(csu.updated_at, csu.waktu_freeze, ak.updated_at, csu.waktu_mulai, ak.waktu_mulai), NOW()))
                ELSE
                    COALESCE(csu.sisa_waktu_detik, ak.sisa_waktu_detik)
            END AS sisa_waktu_detik,
            ak.ip_address,
            s.id AS id_siswa,
            s.nama_lengkap AS nama_siswa,
            s.nama_lengkap,
            s.nis,
            s.nisn,
            s.gmail,
            s.foto,
            ak.id_kelas,
            k.nama_kelas,
            COALESCE(q.tahun_pelajaran, k.tahun_pelajaran, '2026/2027') AS tahun_pelajaran,
            COALESCE(q.semester, 'Ganjil') AS semester,
            q.kode_kuesioner,
            q.jenis_instrumen,
            q.judul AS judul_kuesioner,
            q.judul AS judul_asesmen,
            q.durasi_menit,
            q.skala_default,
            q.tanggal_mulai,
            q.jam_mulai,
            q.jam_selesai,
            COALESCE(mp.nama_mata_pelajaran, 'Umum') AS nama_mata_pelajaran,
            csu.id AS id_cbt_sesi,
            COALESCE(csu.is_frozen, 0) AS is_frozen,
            COALESCE(csu.is_locked_admin, 0) AS is_locked_admin,
            COALESCE(csu.total_pelanggaran, 0) AS total_pelanggaran,
            csu.alasan_freeze,
            csu.waktu_freeze,
            csu.device_model,
            kr.total_terjawab,
            kr.total_item
        FROM akses_kuesioner ak
        JOIN siswa s ON ak.id_siswa = s.id
        JOIN kelas k ON ak.id_kelas = k.id
        JOIN kuesioner q ON ak.id_kuesioner = q.id
        LEFT JOIN mata_pelajaran mp ON q.id_mata_pelajaran = mp.id
        LEFT JOIN cbt_sesi_ujian csu ON (csu.tipe_asesmen = 'kuesioner' AND csu.id_asesmen = ak.id_kuesioner AND csu.id_siswa = ak.id_siswa)
        LEFT JOIN kuesioner_respon kr ON (kr.id_kuesioner = ak.id_kuesioner AND kr.id_siswa = ak.id_siswa)
    ";
}

function kueReconcileExpiredAccessRows(PDO $pdo, array &$rows) {
    foreach ($rows as &$rItem) {
        $stAkses = $rItem['status_akses'] ?? '';
        $sisaSec = isset($rItem['sisa_waktu_detik']) && $rItem['sisa_waktu_detik'] !== null ? (int)$rItem['sisa_waktu_detik'] : null;
        if (in_array($stAkses, ['Sedang Mengerjakan', 'Terkunci'], true) && $sisaSec !== null && $sisaSec <= 0 && !empty($rItem['waktu_mulai'])) {
            $idKue = (int)($rItem['id_kuesioner'] ?? 0);
            $idSw  = (int)($rItem['id_siswa'] ?? 0);
            if ($idKue > 0 && $idSw > 0) {
                $pdo->prepare("UPDATE `cbt_sesi_ujian` SET `status_sesi` = 'Selesai', `is_frozen` = 0, `is_locked_admin` = 0, `sisa_waktu_detik` = 0, `waktu_selesai` = COALESCE(`waktu_selesai`, NOW()), `updated_at` = NOW() WHERE `tipe_asesmen` = 'kuesioner' AND `id_asesmen` = ? AND `id_siswa` = ?")->execute([$idKue, $idSw]);
                $pdo->prepare("UPDATE `akses_kuesioner` SET `status_akses` = 'Selesai', `sisa_waktu_detik` = 0, `waktu_selesai` = COALESCE(`waktu_selesai`, NOW()), `updated_at` = NOW() WHERE `id_kuesioner` = ? AND `id_siswa` = ?")->execute([$idKue, $idSw]);
                $rItem['status_akses']    = 'Selesai';
                $rItem['status_sesi']     = 'Selesai';
                $rItem['is_frozen']       = 0;
                $rItem['is_locked_admin'] = 0;
                $rItem['sisa_waktu_detik']= 0;
            }
        }
    }
    unset($rItem);
}

function kueComputeAccessStats(PDO $pdo) {
    $row = $pdo->query("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(
                CASE
                    WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 0
                    WHEN COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1 OR COALESCE(csu.status_sesi, '') = 'Terkunci / Freeze' OR ak.status_akses = 'Terkunci' THEN 0
                    WHEN COALESCE(csu.status_sesi, '') = 'Sedang Mengerjakan' OR ak.status_akses = 'Sedang Mengerjakan' THEN 1
                    ELSE 0
                END
            ), 0) AS active_now,
            COALESCE(SUM(
                CASE
                    WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 0
                    WHEN COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1 OR COALESCE(csu.status_sesi, '') = 'Terkunci / Freeze' OR ak.status_akses = 'Terkunci' THEN 1
                    ELSE 0
                END
            ), 0) AS locked,
            COALESCE(SUM(
                CASE
                    WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 1
                    ELSE 0
                END
            ), 0) AS completed
        FROM akses_kuesioner ak
        LEFT JOIN cbt_sesi_ujian csu ON (csu.tipe_asesmen = 'kuesioner' AND csu.id_asesmen = ak.id_kuesioner AND csu.id_siswa = ak.id_siswa)
    ")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_now' => 0, 'locked' => 0, 'completed' => 0];

    $total     = (int)($row['total'] ?? 0);
    $active    = (int)($row['active_now'] ?? 0);
    $locked    = (int)($row['locked'] ?? 0);
    $completed = (int)($row['completed'] ?? 0);
    return [
        'total'       => $total,
        'active_now'  => $active,
        'locked'      => $locked,
        'completed'   => $completed,
        'not_started' => max(0, $total - $active - $locked - $completed),
    ];
}

function kueFetchAccessRowById(PDO $pdo, $idAkses) {
    $st = $pdo->prepare(kueAccessSelectBase() . " WHERE ak.id = ? LIMIT 1");
    $st->execute([(int)$idAkses]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    $tmp = [$row];
    kueReconcileExpiredAccessRows($pdo, $tmp);
    return $tmp[0];
}

function kueGetCardDataForTicket(PDO $pdo, $idAkses) {
    $st = $pdo->prepare("
        SELECT
            ak.id, ak.nomor_peserta, ak.username_ujian, ak.password_ujian,
            s.id AS id_siswa, s.nama_lengkap AS nama_siswa, s.nis, s.nisn, s.gmail, s.foto,
            k.nama_kelas,
            COALESCE(q.tahun_pelajaran, k.tahun_pelajaran, '2026/2027') AS tahun_pelajaran,
            COALESCE(q.semester, 'Ganjil') AS semester,
            COALESCE(mp.nama_mata_pelajaran, 'Umum') AS nama_mata_pelajaran,
            q.id AS id_kuesioner,
            q.judul AS judul_asesmen,
            q.jenis_instrumen,
            q.kode_kuesioner,
            q.durasi_menit,
            q.tanggal_mulai AS tanggal_pelaksanaan,
            q.jam_mulai,
            q.jam_selesai
        FROM akses_kuesioner ak
        JOIN siswa s ON ak.id_siswa = s.id
        JOIN kelas k ON ak.id_kelas = k.id
        JOIN kuesioner q ON ak.id_kuesioner = q.id
        LEFT JOIN mata_pelajaran mp ON q.id_mata_pelajaran = mp.id
        WHERE ak.id = ?
        LIMIT 1
    ");
    $st->execute([(int)$idAkses]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    $row['tipe_kategori']  = 'kuesioner';
    $row['jenis_remedial'] = $row['jenis_instrumen'] ?? 'Kuesioner';
    $row['pertemuan_ke']   = 0;
    return $row;
}

/* ==============================================================================
 * 1. PRINT VIEW KARTU AKSES EXAM KUESIONER PER KELAS (A4 4-UP)
 * ============================================================================== */
if (isset($_GET['action']) && $_GET['action'] === 'print_access_cards') {
    $kuesionerId = (int)($_GET['kuesioner_id'] ?? 0);
    $kelasId     = (int)($_GET['kelas_id'] ?? 0);

    $stK = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
    $stK->execute([$kuesionerId]);
    $kue = $stK->fetch(PDO::FETCH_ASSOC);
    if (!$kue) {
        echo 'Instrumen kuesioner tidak ditemukan.';
        exit;
    }

    $sql = "
        SELECT ak.*, s.nama_lengkap, s.nis, s.nisn, k.nama_kelas
        FROM akses_kuesioner ak
        JOIN siswa s ON ak.id_siswa = s.id
        JOIN kelas k ON ak.id_kelas = k.id
        WHERE ak.id_kuesioner = ?
    ";
    $params = [$kuesionerId];
    if ($kelasId > 0) {
        $sql .= " AND ak.id_kelas = ?";
        $params[] = $kelasId;
    }
    $sql .= " ORDER BY k.nama_kelas ASC, s.nama_lengkap ASC";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $cards = $st->fetchAll(PDO::FETCH_ASSOC);

    $scaleDef = getKuesionerScaleByKey($kue['skala_default']);
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <title>Kartu Akses <?= htmlspecialchars($kue['jenis_instrumen']) ?> — <?= htmlspecialchars($kue['judul']) ?></title>
        <style>
            @page { size: A4; margin: 10mm; }
            body { font-family: 'Segoe UI', Arial, sans-serif; color: #1E293B; margin: 0; background: #F1F5F9; }
            .no-print { padding: 12px 20px; background: #1D3B5E; color: #FFF; display: flex; justify-content: space-between; align-items: center; }
            .no-print button { background: #F59E0B; color: #FFF; border: none; padding: 9px 18px; border-radius: 8px; font-weight: 700; cursor: pointer; }
            .grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10mm; padding: 10mm; max-width: 210mm; margin: 0 auto; background: #FFF; }
            .card { border: 1.5px solid #0D7A87; border-radius: 10px; overflow: hidden; page-break-inside: avoid; }
            .card-head { background: linear-gradient(135deg, #1D3B5E, #0D7A87); color: #FFF; padding: 9px 12px; }
            .card-head h3 { margin: 0; font-size: 12.5px; letter-spacing: 0.02em; }
            .card-head p { margin: 2px 0 0; font-size: 10px; opacity: 0.9; }
            .card-body { padding: 10px 12px; font-size: 11.5px; }
            .card-body table { width: 100%; border-collapse: collapse; }
            .card-body td { padding: 3px 4px; vertical-align: top; }
            .lbl { width: 38%; color: #64748B; font-weight: 600; }
            .cred { font-family: Consolas, monospace; font-weight: 800; color: #1D3B5E; background: #F1F5F9; padding: 2px 6px; border-radius: 4px; }
            .card-foot { border-top: 1px dashed #CBD5E1; padding: 6px 12px; font-size: 9.5px; color: #475569; background: #F8FAFC; }
            @media print { .no-print { display: none; } body { background: #FFF; } .grid { padding: 0; } }
        </style>
    </head>
    <body>
        <div class="no-print">
            <div><strong>Kartu Akses <?= htmlspecialchars($kue['jenis_instrumen']) ?> (<?= count($cards) ?> Peserta)</strong> — <?= htmlspecialchars($kue['judul']) ?></div>
            <button onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
        <div class="grid">
            <?php foreach ($cards as $c): ?>
            <div class="card">
                <div class="card-head">
                    <h3>KARTU AKSES <?= strtoupper(htmlspecialchars($kue['jenis_instrumen'])) ?> — ILMUNA EXAM</h3>
                    <p><?= htmlspecialchars($kue['judul']) ?></p>
                </div>
                <div class="card-body">
                    <?php $scaleNames = array_map(function($k){ return getKuesionerScaleByKey($k)['short_name']; }, parseKuesionerScales($kue)); ?>
                    <table>
                        <tr><td class="lbl">Nama Peserta</td><td><strong><?= htmlspecialchars($c['nama_lengkap']) ?></strong></td></tr>
                        <tr><td class="lbl">Rombel Kelas</td><td><?= htmlspecialchars($c['nama_kelas']) ?> (NIS: <?= htmlspecialchars($c['nis'] ?: $c['nisn']) ?>)</td></tr>
                        <tr><td class="lbl">No. Peserta</td><td><span class="cred"><?= htmlspecialchars($c['nomor_peserta']) ?></span></td></tr>
                        <tr><td class="lbl">Username Exam</td><td><span class="cred"><?= htmlspecialchars($c['username_ujian']) ?></span></td></tr>
                        <tr><td class="lbl">PIN / Password</td><td><span class="cred"><?= htmlspecialchars($c['password_ujian']) ?></span></td></tr>
                        <tr><td class="lbl">Skala Instrumen</td><td><?= htmlspecialchars(implode(', ', $scaleNames)) ?></td></tr>
                    </table>
                </div>
                <div class="card-foot">
                    <strong>WAJIB login melalui Aplikasi Ilmuna Exam Browser (APK)</strong> dengan <strong>Token Sesi</strong> dari Pengawas/Guru. Pengisian bersifat anonim &amp; urutan pernyataan diacak otomatis.
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </body>
    </html>
    <?php
    exit;
}

/* ==============================================================================
 * 2. BACKEND AJAX API HANDLERS
 * ============================================================================== */
if (isset($_REQUEST['action'])) {
    $act = trim((string)$_REQUEST['action']);

    // Delegasikan unduhan Excel/Word & Impor langsung in-process pada endpoint terverifikasi ini
    // agar unduhan berjalan via AJAX POST Blob tanpa navigasi GET/reload atau tersela Guardian Dome.
    if (in_array($act, ['export_results_xlsx', 'export_ngain_xlsx', 'download_template_docx', 'download_template_xlsx', 'download_panduan_docx', 'import_file'], true)) {
        if (!defined('KUESIONER_TEMPLATES_EMBEDDED')) {
            define('KUESIONER_TEMPLATES_EMBEDDED', true);
        }
        require __DIR__ . '/kuesioner-templates.php';
        exit;
    }

    try {
        // 2.1 LIST MASTER KUESIONER
        if ($act === 'list_kuesioner') {
            $kelasId     = (int)($_REQUEST['kelas_id'] ?? 0);
            $kuesionerId = (int)($_REQUEST['kuesioner_id'] ?? 0);
            $jenis       = trim((string)($_REQUEST['jenis'] ?? 'all'));
            $status      = trim((string)($_REQUEST['status'] ?? 'all'));
            $search      = trim((string)($_REQUEST['search'] ?? ''));

            $where = ['1=1'];
            $params = [];
            if ($kelasId > 0) {
                $where[] = "(q.id_kelas = ? OR EXISTS (SELECT 1 FROM kuesioner_kelas kk WHERE kk.id_kuesioner = q.id AND kk.id_kelas = ?))";
                $params[] = $kelasId;
                $params[] = $kelasId;
            }
            if ($kuesionerId > 0) {
                $where[] = "q.id = ?";
                $params[] = $kuesionerId;
            }
            if ($jenis !== '' && $jenis !== 'all') {
                $where[] = "q.jenis_instrumen = ?";
                $params[] = $jenis;
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = "q.status = ?";
                $params[] = $status;
            }
            if ($search !== '') {
                $where[] = "(q.judul LIKE ? OR q.kode_kuesioner LIKE ? OR q.deskripsi LIKE ?)";
                $like = "%{$search}%";
                $params[] = $like; $params[] = $like; $params[] = $like;
            }

            $sql = "
                SELECT q.*,
                       (SELECT COUNT(*) FROM kuesioner_item ki WHERE ki.id_kuesioner = q.id) AS total_item,
                       (SELECT COUNT(*) FROM akses_kuesioner ak WHERE ak.id_kuesioner = q.id" . ($kelasId > 0 ? " AND ak.id_kelas = " . (int)$kelasId : "") . ") AS total_akses,
                       (SELECT COUNT(*) FROM kuesioner_respon kr WHERE kr.id_kuesioner = q.id AND kr.status_respon = 'Selesai'" . ($kelasId > 0 ? " AND kr.id_kelas = " . (int)$kelasId : "") . ") AS total_selesai
                FROM kuesioner q
                WHERE " . implode(' AND ', $where) . "
                ORDER BY q.id DESC
            ";
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);

            // Ambil kelas target untuk masing-masing kuesioner
            $clsMap = [];
            $stAllCls = $pdo->query("
                SELECT kk.id_kuesioner, k.id AS id_kelas, k.nama_kelas,
                       (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = k.id) AS jml_siswa
                FROM kuesioner_kelas kk
                JOIN kelas k ON kk.id_kelas = k.id
                ORDER BY k.nama_kelas ASC
            ");
            foreach ($stAllCls->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $clsMap[(int)$c['id_kuesioner']][] = [
                    'id_kelas'   => (int)$c['id_kelas'],
                    'nama_kelas' => $c['nama_kelas'],
                    'jml_siswa'  => (int)$c['jml_siswa'],
                ];
            }

            $catalog = getKuesionerScaleCatalog();
            foreach ($rows as &$r) {
                $qid = (int)$r['id'];
                $r['classes'] = $clsMap[$qid] ?? [];
                $r['total_target_siswa'] = array_sum(array_column($r['classes'], 'jml_siswa'));
                if ($kelasId > 0) {
                    foreach ($r['classes'] as $cl) {
                        if ($cl['id_kelas'] === $kelasId) {
                            $r['total_target_siswa'] = $cl['jml_siswa'];
                            break;
                        }
                    }
                }
                $scaleKeys = parseKuesionerScales($r);
                $r['skala_keys'] = $scaleKeys;
                $r['scales'] = array_map(function($skKey) use ($catalog) {
                    $scObj = $catalog[$skKey] ?? $catalog['likert_5'];
                    return [
                        'key'        => $scObj['key'],
                        'name'       => $scObj['short_name'],
                        'short_name' => $scObj['short_name'],
                        'color'      => $scObj['badge_color'],
                    ];
                }, $scaleKeys);
                $scFirst = $catalog[$scaleKeys[0]] ?? $catalog['likert_5'];
                $r['skala_nama']  = $scFirst['short_name'];
                $r['skala_color'] = $scFirst['badge_color'];
                $r['skor_maks_efektif'] = resolveKuesionerMaxScoreForNGain($pdo, $r);
            }
            unset($r);

            // Daftar ringkas seluruh instrumen (untuk dropdown filter Instrumen & selector lintas tab)
            $allInstrumentRows = $pdo->query("
                SELECT q.id, q.kode_kuesioner, q.jenis_instrumen, q.judul, q.skala_default,
                       q.skala_pengukuran_json, q.skor_maksimal_ngain, q.tahap_pengukuran,
                       q.id_kuesioner_pretest, q.token_sesi, q.durasi_menit, q.status,
                       q.tahun_pelajaran, q.semester,
                       COALESCE(mp.nama_mata_pelajaran, 'Umum') AS nama_mata_pelajaran,
                       (SELECT COUNT(*) FROM kuesioner_item ki WHERE ki.id_kuesioner = q.id) AS total_item,
                       (SELECT COUNT(*) FROM kuesioner_respon kr WHERE kr.id_kuesioner = q.id AND kr.status_respon = 'Selesai') AS total_selesai
                FROM kuesioner q
                LEFT JOIN mata_pelajaran mp ON q.id_mata_pelajaran = mp.id
                ORDER BY q.id DESC
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($allInstrumentRows as &$ai) {
                $aiId = (int)$ai['id'];
                $ai['classes'] = $clsMap[$aiId] ?? [];
                $aiKeys = parseKuesionerScales($ai);
                $ai['skala_keys'] = $aiKeys;
                $ai['scales'] = array_map(function($skKey) use ($catalog) {
                    $scObj = $catalog[$skKey] ?? $catalog['likert_5'];
                    return [
                        'key'        => $scObj['key'],
                        'name'       => $scObj['short_name'],
                        'short_name' => $scObj['short_name'],
                        'color'      => $scObj['badge_color'],
                    ];
                }, $aiKeys);
                $scF = $catalog[$aiKeys[0]] ?? $catalog['likert_5'];
                $ai['skala_nama'] = $scF['short_name'];
                $ai['skor_maks_efektif'] = resolveKuesionerMaxScoreForNGain($pdo, $ai);
            }
            unset($ai);

            // Hitung tab counters global
            $counters = [
                'total_kuesioner' => (int)$pdo->query("SELECT COUNT(*) FROM kuesioner")->fetchColumn(),
                'total_items'     => (int)$pdo->query("SELECT COUNT(*) FROM kuesioner_item")->fetchColumn(),
                'total_akses'     => (int)$pdo->query("SELECT COUNT(*) FROM akses_kuesioner")->fetchColumn(),
                'total_respon'    => (int)$pdo->query("SELECT COUNT(*) FROM kuesioner_respon WHERE status_respon = 'Selesai'")->fetchColumn(),
                'total_scales'    => count($catalog),
            ];

            kueJson(true, ['rows' => $rows, 'all_instruments' => $allInstrumentRows, 'counters' => $counters], 'Data kuesioner berhasil dimuat.');
        }

        // 2.2 GET DETAIL SATU KUESIONER
        if ($act === 'get_kuesioner') {
            $id = (int)($_REQUEST['id'] ?? 0);
            $st = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) kueJson(false, [], 'Instrumen tidak ditemukan.');

            $stC = $pdo->prepare("SELECT id_kelas FROM kuesioner_kelas WHERE id_kuesioner = ?");
            $stC->execute([$id]);
            $row['kelas_ids'] = array_map('intval', $stC->fetchAll(PDO::FETCH_COLUMN));
            if (empty($row['kelas_ids']) && !empty($row['id_kelas'])) {
                $row['kelas_ids'] = [(int)$row['id_kelas']];
            }
            $row['skala_keys'] = parseKuesionerScales($row);
            $row['skor_maks_efektif'] = resolveKuesionerMaxScoreForNGain($pdo, $row);
            $row['panduan_skor'] = !empty($row['panduan_skor_json'])
                ? (json_decode($row['panduan_skor_json'], true) ?: getDefaultInterpretationBands('5_level'))
                : getDefaultInterpretationBands('5_level');

            kueJson(true, $row, 'Detail instrumen dimuat.');
        }

        // 2.3 SAVE (CREATE / UPDATE) MASTER KUESIONER
        if ($act === 'save_kuesioner' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = (int)($_POST['id'] ?? 0);
            $jenis = in_array($_POST['jenis_instrumen'] ?? '', ['Kuesioner', 'Angket', 'Survey'], true) ? $_POST['jenis_instrumen'] : 'Kuesioner';
            $judul = trim((string)($_POST['judul'] ?? ''));
            if ($judul === '') kueJson(false, [], 'Judul kuesioner/angket/survei wajib diisi.');

            $kelasIdsRaw = $_POST['kelas_ids'] ?? [];
            if (is_string($kelasIdsRaw)) {
                $kelasIdsRaw = json_decode($kelasIdsRaw, true) ?: explode(',', $kelasIdsRaw);
            }
            $kelasIds = array_values(array_unique(array_filter(array_map('intval', (array)$kelasIdsRaw))));
            if (empty($kelasIds)) {
                kueJson(false, [], 'Pilih minimal 1 Rombel Kelas target untuk instrumen ini.');
            }

            // Multi-Skala Pengukuran (>= 1 skala)
            $skalaRaw = $_POST['skala_pengukuran'] ?? [];
            if (is_string($skalaRaw)) {
                $skalaRaw = json_decode($skalaRaw, true) ?: explode(',', $skalaRaw);
            }
            $skalaList = [];
            foreach ((array)$skalaRaw as $skItem) {
                $norm = normalizeKuesionerScaleKey($skItem);
                if (!in_array($norm, $skalaList, true)) $skalaList[] = $norm;
            }
            if (empty($skalaList) && !empty($_POST['skala_default'])) {
                $skalaList[] = normalizeKuesionerScaleKey($_POST['skala_default']);
            }
            if (empty($skalaList)) {
                kueJson(false, [], 'Pilih minimal 1 Skala Pengukuran untuk instrumen ini.');
            }
            $skalaDefault = $skalaList[0];
            $skalaJson    = json_encode($skalaList, JSON_UNESCAPED_UNICODE);

            // Skor Maksimal untuk Perhitungan N-Gain Score & Tahap Pengukuran
            $skorMaksNGain = (isset($_POST['skor_maksimal_ngain']) && trim((string)$_POST['skor_maksimal_ngain']) !== '' && (float)$_POST['skor_maksimal_ngain'] > 0)
                ? round((float)$_POST['skor_maksimal_ngain'], 2)
                : null;
            $tahapPengukuran = in_array($_POST['tahap_pengukuran'] ?? '', ['Umum / Tunggal', 'Pre-Test / Awal', 'Post-Test / Akhir'], true)
                ? $_POST['tahap_pengukuran']
                : 'Umum / Tunggal';
            $idPretest = ($tahapPengukuran === 'Post-Test / Akhir' && !empty($_POST['id_kuesioner_pretest']))
                ? (int)$_POST['id_kuesioner_pretest']
                : null;
            if ($idPretest && $idPretest === $id) $idPretest = null;

            $deskripsi    = trim((string)($_POST['deskripsi'] ?? ''));
            $tujuan       = trim((string)($_POST['tujuan_instrumen'] ?? ''));
            $idMapel      = !empty($_POST['id_mata_pelajaran']) ? (int)$_POST['id_mata_pelajaran'] : null;
            $tahun        = trim((string)($_POST['tahun_pelajaran'] ?? '2026/2027')) ?: '2026/2027';
            $semester     = in_array($_POST['semester'] ?? '', ['Ganjil', 'Genap'], true) ? $_POST['semester'] : 'Ganjil';

            // KEBIJAKAN PATEN (NON-NEGOTIABLE — BERLAKU OTOMATIS UNTUK SEMUA INSTRUMEN):
            // 1. Wajib APK Exam Browser CBT
            // 2. Wajib Token Sesi = IYA (1)
            // 3. Mode Anonim = IYA (1)
            // 4. Acak Urutan Pertanyaan = IYA (1)
            // 5. Tampilkan Skor ke Siswa = TIDAK (0)
            $modeAkses    = 'Exam Browser CBT';
            $wajibToken   = 1;
            $modeAnonim   = 1;
            $acakItem     = 1;
            $wajibSemua   = 1;
            $tampilHasil  = 0;

            $tokenSesi = strtoupper(trim((string)($_POST['token_sesi'] ?? '')));
            if ($tokenSesi === '') {
                $tokenSesi = kueGenToken(6);
            }

            $durasi       = max(0, (int)($_POST['durasi_menit'] ?? 30));
            $tglMulai     = !empty($_POST['tanggal_mulai']) ? trim((string)$_POST['tanggal_mulai']) : null;
            $tglSelesai   = !empty($_POST['tanggal_selesai']) ? trim((string)$_POST['tanggal_selesai']) : null;
            $jamMulai     = !empty($_POST['jam_mulai']) ? trim((string)$_POST['jam_mulai']) : null;
            $jamSelesai   = !empty($_POST['jam_selesai']) ? trim((string)$_POST['jam_selesai']) : null;
            $petunjuk     = trim((string)($_POST['petunjuk_pengisian'] ?? ''));
            $status       = in_array($_POST['status'] ?? '', ['Draft', 'Aktif', 'Ditutup', 'Arsip'], true) ? $_POST['status'] : 'Aktif';

            $panduanJson = trim((string)($_POST['panduan_skor_json'] ?? ''));
            if ($panduanJson !== '') {
                $decP = json_decode($panduanJson, true);
                if (!is_array($decP) || empty($decP)) {
                    $panduanJson = json_encode(getDefaultInterpretationBands('5_level'), JSON_UNESCAPED_UNICODE);
                }
            } else {
                $presetBand = ($skalaDefault === 'likert_kepuasan_5') ? 'kepuasan' : (($skalaDefault === 'likert_4' || $skalaDefault === 'likert_frekuensi_4') ? '4_level' : '5_level');
                $panduanJson = json_encode(getDefaultInterpretationBands($presetBand), JSON_UNESCAPED_UNICODE);
            }

            $idKelasUtama = $kelasIds[0];
            $idGuru = !empty($currentUser['id']) ? (int)$currentUser['id'] : null;

            $pdo->beginTransaction();
            if ($id > 0) {
                $stUpd = $pdo->prepare("
                    UPDATE kuesioner SET
                        jenis_instrumen = ?, judul = ?, deskripsi = ?, tujuan_instrumen = ?,
                        skala_default = ?, skala_pengukuran_json = ?, skor_maksimal_ngain = ?,
                        tahap_pengukuran = ?, id_kuesioner_pretest = ?,
                        id_kelas = ?, id_mata_pelajaran = ?, tahun_pelajaran = ?,
                        semester = ?, mode_akses = 'Exam Browser CBT', wajib_token = 1, token_sesi = ?,
                        mode_anonim = 1, acak_pernyataan = 1, wajib_isi_semua = 1, tampilkan_hasil_siswa = 0,
                        durasi_menit = ?, tanggal_mulai = ?, tanggal_selesai = ?, jam_mulai = ?, jam_selesai = ?,
                        petunjuk_pengisian = ?, panduan_skor_json = ?, status = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $stUpd->execute([
                    $jenis, $judul, $deskripsi ?: null, $tujuan ?: null,
                    $skalaDefault, $skalaJson, $skorMaksNGain,
                    $tahapPengukuran, $idPretest,
                    $idKelasUtama, $idMapel, $tahun,
                    $semester, $tokenSesi,
                    $durasi, $tglMulai, $tglSelesai, $jamMulai, $jamSelesai,
                    $petunjuk ?: null, $panduanJson, $status, $id
                ]);
                // Sinkronkan token ke seluruh tiket akses agar selalu wajib token
                $pdo->prepare("UPDATE akses_kuesioner SET token_sesi = ? WHERE id_kuesioner = ?")->execute([$tokenSesi, $id]);
                $pdo->prepare("DELETE FROM kuesioner_kelas WHERE id_kuesioner = ?")->execute([$id]);
            } else {
                $kode = generateKuesionerCode($pdo, $jenis);
                $stIns = $pdo->prepare("
                    INSERT INTO kuesioner
                    (kode_kuesioner, jenis_instrumen, judul, deskripsi, tujuan_instrumen,
                     skala_default, skala_pengukuran_json, skor_maksimal_ngain, tahap_pengukuran, id_kuesioner_pretest,
                     id_kelas, id_mata_pelajaran, id_guru, tahun_pelajaran, semester,
                     mode_akses, wajib_token, token_sesi, mode_anonim, acak_pernyataan, wajib_isi_semua, tampilkan_hasil_siswa,
                     durasi_menit, tanggal_mulai, tanggal_selesai, jam_mulai, jam_selesai, petunjuk_pengisian, panduan_skor_json, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Exam Browser CBT', 1, ?, 1, 1, 1, 0, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stIns->execute([
                    $kode, $jenis, $judul, $deskripsi ?: null, $tujuan ?: null,
                    $skalaDefault, $skalaJson, $skorMaksNGain, $tahapPengukuran, $idPretest,
                    $idKelasUtama, $idMapel, $idGuru, $tahun, $semester,
                    $tokenSesi,
                    $durasi, $tglMulai, $tglSelesai, $jamMulai, $jamSelesai, $petunjuk ?: null, $panduanJson, $status
                ]);
                $id = (int)$pdo->lastInsertId();
            }

            $stKK = $pdo->prepare("INSERT IGNORE INTO kuesioner_kelas (id_kuesioner, id_kelas) VALUES (?, ?)");
            foreach ($kelasIds as $kid) {
                $stKK->execute([$id, $kid]);
            }
            $pdo->commit();

            kueJson(true, ['id' => $id, 'token_sesi' => $tokenSesi], 'Instrumen ' . $jenis . ' (' . count($skalaList) . ' skala) berhasil disimpan untuk ' . count($kelasIds) . ' rombel kelas.');
        }

        // 2.4 HAPUS KUESIONER
        if ($act === 'delete_kuesioner' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) kueJson(false, [], 'ID tidak valid.');
            $pdo->prepare("DELETE FROM kuesioner WHERE id = ?")->execute([$id]);
            kueJson(true, ['id' => $id], 'Instrumen kuesioner berhasil dihapus.');
        }

        // 2.5 BUAT DARI PAKET PRESET SIAP PAKAI (1-KLIK)
        if ($act === 'create_from_preset' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $presetKey = trim((string)($_POST['preset_key'] ?? ''));
            $presets = getKuesionerPresetBlueprints();
            if (!isset($presets[$presetKey])) {
                kueJson(false, [], 'Paket preset tidak ditemukan.');
            }
            $kelasIdsRaw = $_POST['kelas_ids'] ?? [];
            if (is_string($kelasIdsRaw)) {
                $kelasIdsRaw = json_decode($kelasIdsRaw, true) ?: explode(',', $kelasIdsRaw);
            }
            $kelasIds = array_values(array_unique(array_filter(array_map('intval', (array)$kelasIdsRaw))));
            if (empty($kelasIds)) {
                $allK = $pdo->query("SELECT id FROM kelas ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
                $kelasIds = array_map('intval', $allK);
            }
            if (empty($kelasIds)) kueJson(false, [], 'Belum ada data rombel kelas di database.');

            $bp = $presets[$presetKey];
            $kode = generateKuesionerCode($pdo, $bp['jenis_instrumen']);
            $idGuru = !empty($currentUser['id']) ? (int)$currentUser['id'] : null;
            $bandType = ($bp['skala_default'] === 'likert_kepuasan_5') ? 'kepuasan' : (($bp['skala_default'] === 'likert_4' || $bp['skala_default'] === 'likert_frekuensi_4') ? '4_level' : '5_level');

            // Kumpulkan seluruh skala unik dari item preset & hitung skor maksimal ideal N-Gain
            $presetScales = [];
            $sumMaxPreset = 0.0;
            foreach ($bp['items'] as $isp) {
                $skKey = normalizeKuesionerScaleKey($isp['skala'] ?? $bp['skala_default']);
                if (!in_array($skKey, $presetScales, true)) $presetScales[] = $skKey;
                $scObj = getKuesionerScaleByKey($skKey);
                if (!empty($scObj['scorable'])) {
                    $sumMaxPreset += (float)$scObj['max_score'];
                }
            }

            $pdo->beginTransaction();
            $stIns = $pdo->prepare("
                INSERT INTO kuesioner
                (kode_kuesioner, jenis_instrumen, judul, deskripsi, tujuan_instrumen,
                 skala_default, skala_pengukuran_json, skor_maksimal_ngain, tahap_pengukuran,
                 id_kelas, id_guru, tahun_pelajaran, semester,
                 mode_akses, wajib_token, token_sesi, mode_anonim, acak_pernyataan,
                 wajib_isi_semua, tampilkan_hasil_siswa, durasi_menit, petunjuk_pengisian, panduan_skor_json, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Umum / Tunggal', ?, ?, '2026/2027', 'Ganjil', 'Exam Browser CBT', 1, ?, 1, 1, 1, 0, 30, ?, ?, 'Aktif')
            ");
            $stIns->execute([
                $kode, $bp['jenis_instrumen'], $bp['judul'], $bp['tujuan'], $bp['tujuan'],
                $bp['skala_default'], json_encode($presetScales, JSON_UNESCAPED_UNICODE),
                $sumMaxPreset > 0 ? round($sumMaxPreset, 2) : 100.00,
                $kelasIds[0], $idGuru, kueGenToken(6),
                $bp['petunjuk'], json_encode(getDefaultInterpretationBands($bandType), JSON_UNESCAPED_UNICODE)
            ]);
            $newKueId = (int)$pdo->lastInsertId();

            $stKK = $pdo->prepare("INSERT IGNORE INTO kuesioner_kelas (id_kuesioner, id_kelas) VALUES (?, ?)");
            foreach ($kelasIds as $kid) $stKK->execute([$newKueId, $kid]);

            $no = 1;
            foreach ($bp['items'] as $itemSpec) {
                insertKuesionerItemWithOptions($pdo, $newKueId, [
                    'nomor_urut'      => $no++,
                    'aspek_dimensi'   => $itemSpec['aspek'] ?? 'Umum',
                    'kode_indikator'  => $itemSpec['kode'] ?? null,
                    'tipe_skala'      => $itemSpec['skala'] ?? $bp['skala_default'],
                    'arah_pernyataan' => $itemSpec['arah'] ?? 'Favorable',
                    'teks_pernyataan' => $itemSpec['teks'] ?? '',
                    'label_kiri'      => $itemSpec['kiri'] ?? '',
                    'label_kanan'     => $itemSpec['kanan'] ?? '',
                    'bobot_item'      => $itemSpec['bobot'] ?? 1.0,
                    'opsi'            => $itemSpec['opsi'] ?? [],
                ]);
            }
            $pdo->commit();

            kueJson(true, ['id' => $newKueId, 'total_items' => count($bp['items'])], "Paket \"{$bp['judul']}\" beserta " . count($bp['items']) . " butir pernyataan berhasil dibuat!");
        }

        // 2.6 LIST BUTIR PERNYATAAN
        if ($act === 'list_items') {
            $kuesionerId = (int)($_REQUEST['kuesioner_id'] ?? 0);
            if ($kuesionerId <= 0) kueJson(true, ['items' => [], 'kuesioner' => null], 'Pilih instrumen kuesioner.');

            $stK = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
            $stK->execute([$kuesionerId]);
            $kue = $stK->fetch(PDO::FETCH_ASSOC);
            if ($kue) {
                $catAll = getKuesionerScaleCatalog();
                $kKeys = parseKuesionerScales($kue);
                $kue['skala_keys'] = $kKeys;
                $kue['scales'] = array_map(function($sk) use ($catAll) {
                    $scObj = $catAll[$sk] ?? $catAll['likert_5'];
                    return [
                        'key'        => $scObj['key'],
                        'name'       => $scObj['short_name'],
                        'short_name' => $scObj['short_name'],
                        'color'      => $scObj['badge_color'],
                    ];
                }, $kKeys);
            }

            $stIt = $pdo->prepare("SELECT * FROM kuesioner_item WHERE id_kuesioner = ? ORDER BY nomor_urut ASC, id ASC");
            $stIt->execute([$kuesionerId]);
            $items = $stIt->fetchAll(PDO::FETCH_ASSOC);

            $stO = $pdo->prepare("
                SELECT o.* FROM kuesioner_item_opsi o
                JOIN kuesioner_item i ON o.id_item = i.id
                WHERE i.id_kuesioner = ?
                ORDER BY o.urutan ASC, o.id ASC
            ");
            $stO->execute([$kuesionerId]);
            $optMap = [];
            foreach ($stO->fetchAll(PDO::FETCH_ASSOC) as $o) {
                $optMap[(int)$o['id_item']][] = $o;
            }

            $catalog = getKuesionerScaleCatalog();
            foreach ($items as &$it) {
                $sc = $catalog[$it['tipe_skala']] ?? $catalog['likert_5'];
                $it['nama_skala']  = $sc['short_name'];
                $it['skala_color'] = $sc['badge_color'];
                $it['input_mode']  = $sc['input_mode'];
                $it['opsi']        = $optMap[(int)$it['id']] ?? [];
            }
            unset($it);

            kueJson(true, ['kuesioner' => $kue, 'items' => $items], 'Daftar butir pernyataan dimuat.');
        }

        // 2.7 SAVE (CREATE / UPDATE) BUTIR PERNYATAAN
        if ($act === 'save_item' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $itemId      = (int)($_POST['id'] ?? 0);
            $kuesionerId = (int)($_POST['id_kuesioner'] ?? 0);
            $teks        = trim((string)($_POST['teks_pernyataan'] ?? ''));

            if ($kuesionerId <= 0 || $teks === '') {
                kueJson(false, [], 'Instrumen dan teks pernyataan wajib diisi.');
            }

            $customOptsRaw = $_POST['opsi_json'] ?? '';
            $customOpts = [];
            if ($customOptsRaw !== '') {
                $dec = is_string($customOptsRaw) ? json_decode($customOptsRaw, true) : $customOptsRaw;
                if (is_array($dec)) $customOpts = $dec;
            }

            $scaleKey = normalizeKuesionerScaleKey($_POST['tipe_skala'] ?? 'likert_5');
            $scaleDef = getKuesionerScaleByKey($scaleKey);
            $arah     = in_array($_POST['arah_pernyataan'] ?? '', ['Favorable', 'Unfavorable', 'Netral'], true) ? $_POST['arah_pernyataan'] : ($scaleDef['scorable'] ? 'Favorable' : 'Netral');
            $bobot    = is_numeric($_POST['bobot_item'] ?? '') ? (float)$_POST['bobot_item'] : 1.0;

            $pdo->beginTransaction();
            if ($itemId > 0) {
                $builtOpts = buildOptionsForKuesionerItem($scaleKey, $arah, $bobot, $customOpts);
                $skorMin = (float)$scaleDef['min_score'];
                $skorMax = (float)$scaleDef['max_score'];
                if (!empty($builtOpts) && ($scaleDef['scorable'] || $scaleKey === 'pilihan_ganda_tunggal')) {
                    $vals = array_map(function($o) { return (float)$o['nilai_skor']; }, $builtOpts);
                    $skorMin = min($vals);
                    $skorMax = max($vals);
                }

                $pdo->prepare("
                    UPDATE kuesioner_item SET
                        aspek_dimensi = ?, kode_indikator = ?, tipe_skala = ?, arah_pernyataan = ?,
                        teks_pernyataan = ?, label_kiri = ?, label_kanan = ?, bobot_item = ?,
                        wajib_diisi = ?, link_video = ?, skor_min = ?, skor_max = ?, updated_at = NOW()
                    WHERE id = ? AND id_kuesioner = ?
                ")->execute([
                    trim((string)($_POST['aspek_dimensi'] ?? 'Umum')) ?: 'Umum',
                    trim((string)($_POST['kode_indikator'] ?? '')) ?: null,
                    $scaleKey,
                    $arah,
                    $teks,
                    trim((string)($_POST['label_kiri'] ?? '')) ?: ($scaleDef['has_bipolar'] ? $scaleDef['default_left'] : null),
                    trim((string)($_POST['label_kanan'] ?? '')) ?: ($scaleDef['has_bipolar'] ? $scaleDef['default_right'] : null),
                    $bobot,
                    (int)($_POST['wajib_diisi'] ?? 1) === 1 ? 1 : 0,
                    trim((string)($_POST['link_video'] ?? '')) ?: null,
                    $skorMin,
                    $skorMax,
                    $itemId,
                    $kuesionerId
                ]);

                $pdo->prepare("DELETE FROM kuesioner_item_opsi WHERE id_item = ?")->execute([$itemId]);
                if (!empty($builtOpts)) {
                    $stO = $pdo->prepare("INSERT INTO kuesioner_item_opsi (id_item, urutan, kode_opsi, label_opsi, nilai_skor, keterangan) VALUES (?, ?, ?, ?, ?, ?)");
                    foreach ($builtOpts as $op) {
                        $stO->execute([$itemId, (int)$op['urutan'], $op['kode_opsi'], $op['label_opsi'], (float)$op['nilai_skor'], $op['keterangan'] ?? null]);
                    }
                }
            } else {
                $itemId = insertKuesionerItemWithOptions($pdo, $kuesionerId, [
                    'aspek_dimensi'   => $_POST['aspek_dimensi'] ?? 'Umum',
                    'kode_indikator'  => $_POST['kode_indikator'] ?? null,
                    'tipe_skala'      => $scaleKey,
                    'arah_pernyataan' => $arah,
                    'teks_pernyataan' => $teks,
                    'label_kiri'      => $_POST['label_kiri'] ?? '',
                    'label_kanan'     => $_POST['label_kanan'] ?? '',
                    'bobot_item'      => $bobot,
                    'wajib_diisi'     => (int)($_POST['wajib_diisi'] ?? 1),
                    'link_video'      => $_POST['link_video'] ?? null,
                    'opsi'            => $customOpts,
                ]);
            }
            syncKuesionerScaleSelection($pdo, $kuesionerId, $scaleKey);
            $pdo->commit();

            kueJson(true, ['id' => $itemId], 'Butir pernyataan & opsi skala berhasil disimpan.');
        }

        // 2.8 DELETE BUTIR PERNYATAAN
        if ($act === 'delete_item' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM kuesioner_item WHERE id = ?")->execute([$id]);
            kueJson(true, ['id' => $id], 'Butir pernyataan dihapus.');
        }

        // 2.9 LIST AKSES EXAM PER KELAS (PARITY PENUH ASSESSMENT-ACCESS.PHP + LAZY LOAD)
        if ($act === 'list_access') {
            $kuesionerId = (int)($_REQUEST['kuesioner_id'] ?? 0);
            $kelasId     = (int)($_REQUEST['kelas_id'] ?? 0);
            $jenis       = trim((string)($_REQUEST['jenis'] ?? 'all'));
            $status      = trim((string)($_REQUEST['status'] ?? 'all'));
            $search      = trim((string)($_REQUEST['search'] ?? ''));
            $page        = max(1, (int)($_REQUEST['page'] ?? 1));
            $perPage     = max(10, min(100, (int)($_REQUEST['per_page'] ?? 20)));
            $offset      = ($page - 1) * $perPage;
            $clientHash  = trim((string)($_REQUEST['last_hash'] ?? ''));

            $where  = ['1=1'];
            $params = [];
            if ($kuesionerId > 0) {
                $where[]  = 'ak.id_kuesioner = ?';
                $params[] = $kuesionerId;
            }
            if ($kelasId > 0) {
                $where[]  = 'ak.id_kelas = ?';
                $params[] = $kelasId;
            }
            if ($jenis !== '' && $jenis !== 'all') {
                $where[]  = 'q.jenis_instrumen = ?';
                $params[] = $jenis;
            }
            if ($status !== '' && $status !== 'all') {
                if ($status === 'Terkunci') {
                    $where[] = "(ak.status_akses = 'Terkunci' OR COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1 OR COALESCE(csu.status_sesi, '') = 'Terkunci / Freeze') AND ak.status_akses != 'Selesai' AND COALESCE(csu.status_sesi, '') != 'Selesai'";
                } elseif ($status === 'Selesai') {
                    $where[] = "(ak.status_akses = 'Selesai' OR COALESCE(csu.status_sesi, '') = 'Selesai')";
                } elseif ($status === 'Sedang Mengerjakan') {
                    $where[] = "(ak.status_akses = 'Sedang Mengerjakan' OR COALESCE(csu.status_sesi, '') = 'Sedang Mengerjakan') AND COALESCE(csu.is_frozen, 0) = 0 AND COALESCE(csu.is_locked_admin, 0) = 0 AND ak.status_akses != 'Terkunci' AND ak.status_akses != 'Selesai' AND COALESCE(csu.status_sesi, '') != 'Selesai'";
                } elseif ($status === 'Belum Mulai') {
                    $where[] = "ak.status_akses = 'Belum Mulai' AND (csu.status_sesi IS NULL OR csu.status_sesi = '' OR csu.status_sesi = 'Belum Mulai') AND COALESCE(csu.is_frozen, 0) = 0 AND COALESCE(csu.is_locked_admin, 0) = 0";
                } else {
                    $where[]  = '(ak.status_akses = ? OR csu.status_sesi = ?)';
                    $params[] = $status;
                    $params[] = $status;
                }
            }
            if ($search !== '') {
                $like = "%{$search}%";
                $where[] = '(s.nama_lengkap LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ? OR ak.nomor_peserta LIKE ? OR ak.username_ujian LIKE ? OR q.judul LIKE ? OR q.kode_kuesioner LIKE ? OR k.nama_kelas LIKE ? OR mp.nama_mata_pelajaran LIKE ?)';
                $params  = array_merge($params, [$like, $like, $like, $like, $like, $like, $like, $like, $like]);
            }

            $whereSql = implode(' AND ', $where);

            $cStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM akses_kuesioner ak
                JOIN siswa s ON ak.id_siswa = s.id
                JOIN kelas k ON ak.id_kelas = k.id
                JOIN kuesioner q ON ak.id_kuesioner = q.id
                LEFT JOIN mata_pelajaran mp ON q.id_mata_pelajaran = mp.id
                LEFT JOIN cbt_sesi_ujian csu ON (csu.tipe_asesmen = 'kuesioner' AND csu.id_asesmen = ak.id_kuesioner AND csu.id_siswa = ak.id_siswa)
                WHERE {$whereSql}
            ");
            $cStmt->execute($params);
            $total = (int)$cStmt->fetchColumn();
            $pages = max(1, (int)ceil($total / $perPage));

            $sql = kueAccessSelectBase() . " WHERE {$whereSql} ORDER BY ak.id DESC LIMIT {$perPage} OFFSET {$offset}";
            $st  = $pdo->prepare($sql);
            $st->execute($params);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);

            kueReconcileExpiredAccessRows($pdo, $rows);
            $statsPayload = kueComputeAccessStats($pdo);

            $hashData = [
                't' => $total,
                'p' => $page,
                's' => $statsPayload,
                'r' => array_map(function($r) {
                    $quantizedSec = (int)(((int)($r['sisa_waktu_detik'] ?? 0)) / 5);
                    return 'kuesioner_' . $r['id'] . ':' . $r['status_akses'] . ':' . $r['is_frozen'] . ':' . $r['total_pelanggaran'] . ':' . $quantizedSec . ':' . $r['token_sesi'];
                }, $rows),
            ];
            $currentHash = md5(json_encode($hashData));

            if ($clientHash !== '' && $clientHash === $currentHash) {
                kueJson(true, [
                    'unchanged' => true,
                    'hash'      => $currentHash,
                    'stats'     => $statsPayload,
                ], 'Tidak ada perubahan.');
            }

            $kue = null;
            if ($kuesionerId > 0) {
                $stK = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
                $stK->execute([$kuesionerId]);
                $kue = $stK->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            kueJson(true, [
                'unchanged' => false,
                'hash'      => $currentHash,
                'kuesioner' => $kue,
                'rows'      => $rows,
                'total'     => $total,
                'page'      => $page,
                'per_page'  => $perPage,
                'pages'     => $pages,
                'has_more'  => ($page < $pages),
                'stats'     => $statsPayload,
            ], 'Data akses dimuat.');
        }

        // 2.10 GENERATE AKSES MASSAL EXAM PER ROMBEL (PARITY PENUH ASSESSMENT-ACCESS.PHP)
        if ($act === 'generate_access' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            @set_time_limit(0);
            $rawIds     = $_POST['ids_kuesioner'] ?? $_POST['kuesioner_id'] ?? '';
            $kelasId    = (int)($_POST['kelas_id'] ?? 0);
            $userOption = in_array($_POST['user_option'] ?? '', ['nis', 'custom', 'nisn'], true) ? $_POST['user_option'] : 'nis';
            $passOption = in_array($_POST['pass_option'] ?? '', ['pin6', 'prefix_nisn', 'nis'], true) ? $_POST['pass_option'] : 'pin6';
            $prefixPass = preg_replace('/[^a-zA-Z0-9]/', '', (string)($_POST['prefix_pass'] ?? 'kue')) ?: 'kue';
            $tokenInput = strtoupper(trim((string)($_POST['token_sesi'] ?? '')));
            if ($tokenInput === '[OTOMATIS DI-MAPPING SISTEM BERBEDA TIAP INSTRUMEN]') {
                $tokenInput = '';
            }

            if ($rawIds === 'all') {
                $kueIdList = array_map('intval', $pdo->query("SELECT id FROM kuesioner WHERE status IN ('Aktif','Draft') ORDER BY id DESC")->fetchAll(PDO::FETCH_COLUMN));
            } elseif (is_array($rawIds)) {
                $kueIdList = array_values(array_unique(array_filter(array_map('intval', $rawIds))));
            } else {
                $kueIdList = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$rawIds)))));
            }

            if (empty($kueIdList)) {
                kueJson(false, [], 'Silakan pilih minimal 1 instrumen kuesioner/angket/survei terlebih dahulu.');
            }

            $totalCreated = 0;
            $totalUpdated = 0;
            $summary      = [];
            $usedTokens   = [];

            $stKue = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
            $stChk = $pdo->prepare("SELECT id FROM akses_kuesioner WHERE id_kuesioner = ? AND id_siswa = ? LIMIT 1");
            $stUpd = $pdo->prepare("UPDATE akses_kuesioner SET token_sesi = ?, updated_at = NOW() WHERE id = ?");
            $stIns = $pdo->prepare("
                INSERT INTO akses_kuesioner
                (id_kuesioner, id_siswa, id_kelas, nomor_peserta, username_ujian, password_ujian, token_sesi, status_akses, sisa_waktu_detik)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Belum Mulai', ?)
            ");

            foreach ($kueIdList as $qid) {
                $stKue->execute([$qid]);
                $kue = $stKue->fetch(PDO::FETCH_ASSOC);
                if (!$kue) continue;

                // Tentukan token sesi unik per instrumen (wajib token per kebijakan paten)
                if (count($kueIdList) === 1 && $tokenInput !== '') {
                    $thisToken = $tokenInput;
                } elseif (!empty($kue['token_sesi'])) {
                    $thisToken = strtoupper(trim((string)$kue['token_sesi']));
                } else {
                    do { $thisToken = kueGenToken(6); } while (in_array($thisToken, $usedTokens, true));
                }
                $usedTokens[] = $thisToken;

                $pdo->prepare("UPDATE kuesioner SET token_sesi = ?, wajib_token = 1 WHERE id = ?")->execute([$thisToken, $qid]);

                // Kumpulkan siswa sasaran (berdasarkan kelas spesifik jika dipilih, atau seluruh rombel pada kuesioner_kelas)
                $sqlSw = "SELECT s.id, s.id_kelas, s.nis, s.nisn, s.nama_lengkap FROM siswa s WHERE ";
                $pSw   = [];
                if ($kelasId > 0) {
                    $sqlSw .= "s.id_kelas = ?";
                    $pSw[]  = $kelasId;
                } else {
                    $sqlSw .= "(s.id_kelas IN (SELECT id_kelas FROM kuesioner_kelas WHERE id_kuesioner = ?) OR s.id_kelas = ?)";
                    $pSw[]  = $qid;
                    $pSw[]  = (int)($kue['id_kelas'] ?? 0);
                }
                $sqlSw .= " ORDER BY s.id_kelas ASC, s.nama_lengkap ASC";
                $stSw = $pdo->prepare($sqlSw);
                $stSw->execute($pSw);
                $students = $stSw->fetchAll(PDO::FETCH_ASSOC);
                if (empty($students)) continue;

                $durasiDetik = max(600, ((int)$kue['durasi_menit'] ?: 30) * 60);
                $prefixCode  = ($kue['jenis_instrumen'] === 'Angket') ? 'ANG' : (($kue['jenis_instrumen'] === 'Survey') ? 'SRV' : 'KUE');
                $tahunClean  = substr(explode('/', (string)($kue['tahun_pelajaran'] ?: date('Y')))[0], -4);

                $createdThis = 0;
                $updatedThis = 0;
                $seqPerKelas = [];

                foreach ($students as $sw) {
                    $cId = (int)$sw['id_kelas'];
                    $seqPerKelas[$cId] = ($seqPerKelas[$cId] ?? 0) + 1;
                    $seqNum = $seqPerKelas[$cId];

                    $stChk->execute([$qid, (int)$sw['id']]);
                    $existingId = (int)$stChk->fetchColumn();
                    if ($existingId > 0) {
                        $stUpd->execute([$thisToken, $existingId]);
                        $updatedThis++;
                        continue;
                    }

                    $noPeserta = sprintf('%s%d-%s-K%d-%03d', $prefixCode, $qid, $tahunClean, $cId, $seqNum);

                    if ($userOption === 'nisn' && !empty($sw['nisn'])) {
                        $baseUser = preg_replace('/[^0-9A-Za-z]/', '', (string)$sw['nisn']);
                    } elseif ($userOption === 'nis' && !empty($sw['nis'])) {
                        $baseUser = preg_replace('/[^0-9A-Za-z]/', '', (string)$sw['nis']);
                    } else {
                        $cleanName = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', explode(' ', (string)$sw['nama_lengkap'])[0]));
                        $suffix    = !empty($sw['nis']) ? substr((string)$sw['nis'], -3) : substr((string)($sw['nisn'] ?? random_int(100, 999)), -3);
                        $baseUser  = strtolower($prefixCode) . '_' . ($cleanName ?: 'siswa') . $suffix;
                    }
                    $username = ($userOption === 'custom')
                        ? ($baseUser . '_' . $qid)
                        : ('kue' . $qid . '_' . ($baseUser ?: $sw['id']));

                    if ($passOption === 'pin6') {
                        $password = (string)random_int(100000, 999999);
                    } elseif ($passOption === 'prefix_nisn') {
                        $last4 = !empty($sw['nisn']) ? substr((string)$sw['nisn'], -4) : substr((string)($sw['nis'] ?: '1234'), -4);
                        $password = $prefixPass . $last4;
                    } else {
                        $password = !empty($sw['nis']) ? trim((string)$sw['nis']) : (string)random_int(100000, 999999);
                    }

                    $stIns->execute([
                        $qid, (int)$sw['id'], $cId,
                        $noPeserta, $username, $password,
                        $thisToken,
                        $durasiDetik,
                    ]);
                    $createdThis++;
                }

                $totalCreated += $createdThis;
                $totalUpdated += $updatedThis;
                $summary[] = [
                    'id_kuesioner' => $qid,
                    'judul'        => $kue['judul'],
                    'token'        => $thisToken,
                    'created'      => $createdThis,
                    'updated'      => $updatedThis,
                ];
            }

            if (empty($summary)) {
                kueJson(false, [], 'Tidak ada siswa ditemukan pada rombel kelas sasaran instrumen yang dipilih.');
            }

            if (function_exists('recordCbtEvent')) {
                recordCbtEvent();
            }

            $statsPayload = kueComputeAccessStats($pdo);
            $cntInstr = count($summary);
            if ($cntInstr === 1) {
                $first = $summary[0];
                $msg = "Berhasil membuat {$first['created']} tiket baru ({$first['updated']} diperbarui token) untuk \"{$first['judul']}\". Token Sesi: {$first['token']}";
            } else {
                $msg = "Berhasil men-generate {$totalCreated} tiket baru ({$totalUpdated} diperbarui) untuk {$cntInstr} instrumen sekaligus!";
            }

            kueJson(true, [
                'created'         => $totalCreated,
                'skipped'         => $totalUpdated,
                'count_instrumen' => $cntInstr,
                'summary'         => $summary,
                'token'           => ($cntInstr === 1) ? $summary[0]['token'] : null,
                'stats'           => $statsPayload,
            ], $msg);
        }

        // 2.11 UPDATE TOKEN MASSAL
        if ($act === 'update_access_token' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $kuesionerId = (int)($_POST['kuesioner_id'] ?? 0);
            $kelasId     = (int)($_POST['kelas_id'] ?? 0);
            $tokenRaw    = trim((string)($_POST['token_baru'] ?? $_POST['token_sesi'] ?? ''));
            $newToken    = strtoupper($tokenRaw) ?: kueGenToken(6);

            if ($kuesionerId <= 0) {
                kueJson(false, [], 'Pilih instrumen kuesioner sasaran terlebih dahulu.');
            }

            $pdo->prepare("UPDATE kuesioner SET token_sesi = ?, wajib_token = 1 WHERE id = ?")->execute([$newToken, $kuesionerId]);
            if ($kelasId > 0) {
                $stUpd = $pdo->prepare("UPDATE akses_kuesioner SET token_sesi = ?, updated_at = NOW() WHERE id_kuesioner = ? AND id_kelas = ?");
                $stUpd->execute([$newToken, $kuesionerId, $kelasId]);
            } else {
                $stUpd = $pdo->prepare("UPDATE akses_kuesioner SET token_sesi = ?, updated_at = NOW() WHERE id_kuesioner = ?");
                $stUpd->execute([$newToken, $kuesionerId]);
            }
            $affected = $stUpd->rowCount();
            if (function_exists('recordCbtEvent')) {
                recordCbtEvent();
            }

            kueJson(true, [
                'token'        => $newToken,
                'kuesioner_id' => $kuesionerId,
                'affected'     => $affected,
                'stats'        => kueComputeAccessStats($pdo),
            ], "Token sesi berhasil diperbarui menjadi '{$newToken}' ({$affected} tiket peserta terupdate)!");
        }

        // 2.12 UNFREEZE / BUKA KUNCI SESI EXAM BROWSER (DEDUCT ELAPSED FREEZE TIME + RETURN ROW)
        if ($act === 'unfreeze_access' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $idAkses = (int)($_POST['id_akses'] ?? 0);
            $adminId = (int)($currentUser['id'] ?? 1);
            if ($idAkses <= 0) kueJson(false, [], 'ID akses tidak valid.');

            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT id_kuesioner, id_siswa FROM akses_kuesioner WHERE id = ? LIMIT 1");
            $st->execute([$idAkses]);
            $ak = $st->fetch(PDO::FETCH_ASSOC);
            if (!$ak) {
                $pdo->rollBack();
                kueJson(false, [], 'Data akses tidak ditemukan.');
            }

            $idKue   = (int)$ak['id_kuesioner'];
            $idSiswa = (int)$ak['id_siswa'];

            $pdo->prepare("
                UPDATE `cbt_sesi_ujian`
                SET `sisa_waktu_detik` = CASE
                        WHEN `sisa_waktu_detik` > 0 AND COALESCE(`updated_at`, `waktu_freeze`, `waktu_mulai`) IS NOT NULL THEN
                            GREATEST(0, CAST(`sisa_waktu_detik` AS SIGNED) - TIMESTAMPDIFF(SECOND, COALESCE(`updated_at`, `waktu_freeze`, `waktu_mulai`), NOW()))
                        ELSE `sisa_waktu_detik`
                    END,
                    `status_sesi` = 'Sedang Mengerjakan',
                    `is_frozen` = 0,
                    `is_locked_admin` = 0,
                    `dibuka_oleh` = ?,
                    `waktu_buka_kunci` = NOW(),
                    `updated_at` = NOW(),
                    `catatan_proktor` = 'Dibuka kunci manual oleh Administrator/Pengawas'
                WHERE `tipe_asesmen` = 'kuesioner' AND `id_asesmen` = ? AND `id_siswa` = ?
            ")->execute([$adminId, $idKue, $idSiswa]);

            $stNewSec = $pdo->prepare("SELECT sisa_waktu_detik FROM `cbt_sesi_ujian` WHERE `tipe_asesmen` = 'kuesioner' AND `id_asesmen` = ? AND `id_siswa` = ? LIMIT 1");
            $stNewSec->execute([$idKue, $idSiswa]);
            $newSec = $stNewSec->fetchColumn();
            if ($newSec !== false) {
                $pdo->prepare("UPDATE `akses_kuesioner` SET `status_akses` = 'Sedang Mengerjakan', `sisa_waktu_detik` = ?, `updated_at` = NOW() WHERE id = ?")->execute([(int)$newSec, $idAkses]);
            } else {
                $pdo->prepare("UPDATE `akses_kuesioner` SET `status_akses` = 'Sedang Mengerjakan', `updated_at` = NOW() WHERE id = ?")->execute([$idAkses]);
            }

            if (function_exists('recordCbtEvent')) {
                recordCbtEvent();
            }
            $pdo->commit();

            kueJson(true, [
                'id_akses' => $idAkses,
                'row'      => kueFetchAccessRowById($pdo, $idAkses),
                'stats'    => kueComputeAccessStats($pdo),
            ], 'Sesi ujian kuesioner siswa berhasil dibuka kunci (Unfreeze).');
        }

        // 2.13 RESET STATUS / BUKA ULANG PENGISIAN SISWA (PARITY ASSESSMENT-ACCESS.PHP)
        if ($act === 'reset_access' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $idAkses   = (int)($_POST['id_akses'] ?? 0);
            $newStatus = trim((string)($_POST['status_baru'] ?? 'Belum Mulai'));
            if (!in_array($newStatus, ['Belum Mulai', 'Sedang Mengerjakan', 'Selesai', 'Terkunci'], true)) {
                $newStatus = 'Belum Mulai';
            }
            if ($idAkses <= 0) kueJson(false, [], 'ID akses tidak valid.');

            $st = $pdo->prepare("SELECT ak.id_kuesioner, ak.id_siswa, q.durasi_menit FROM akses_kuesioner ak JOIN kuesioner q ON ak.id_kuesioner = q.id WHERE ak.id = ? LIMIT 1");
            $st->execute([$idAkses]);
            $ak = $st->fetch(PDO::FETCH_ASSOC);
            if (!$ak) kueJson(false, [], 'Data akses tidak ditemukan.');

            $idKue   = (int)$ak['id_kuesioner'];
            $idSiswa = (int)$ak['id_siswa'];

            $pdo->beginTransaction();
            if ($newStatus === 'Belum Mulai') {
                $pdo->prepare("DELETE FROM kuesioner_jawaban WHERE id_kuesioner = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                $pdo->prepare("DELETE FROM kuesioner_respon WHERE id_kuesioner = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                $pdo->prepare("DELETE FROM cbt_jawaban_siswa WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                $pdo->prepare("DELETE FROM cbt_log_pelanggaran_exambro WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                $pdo->prepare("DELETE FROM cbt_sesi_ujian WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                $pdo->prepare("UPDATE akses_kuesioner SET status_akses = 'Belum Mulai', sisa_waktu_detik = NULL, waktu_mulai = NULL, waktu_selesai = NULL, ip_address = NULL, user_agent = NULL, updated_at = NOW() WHERE id = ?")->execute([$idAkses]);
            } else {
                $pdo->prepare("UPDATE akses_kuesioner SET status_akses = ?, updated_at = NOW() WHERE id = ?")->execute([$newStatus, $idAkses]);
                if ($newStatus === 'Selesai') {
                    $pdo->prepare("UPDATE cbt_sesi_ujian SET status_sesi = 'Selesai', is_frozen = 0, is_locked_admin = 0, sisa_waktu_detik = 0, waktu_selesai = NOW(), updated_at = NOW() WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                } elseif ($newStatus === 'Sedang Mengerjakan') {
                    $pdo->prepare("UPDATE cbt_sesi_ujian SET status_sesi = 'Sedang Mengerjakan', is_frozen = 0, is_locked_admin = 0, updated_at = NOW() WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                } elseif ($newStatus === 'Terkunci') {
                    $pdo->prepare("UPDATE cbt_sesi_ujian SET status_sesi = 'Terkunci / Freeze', is_frozen = 1, is_locked_admin = 1, updated_at = NOW() WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                }
            }
            if (function_exists('recordCbtEvent')) {
                recordCbtEvent();
            }
            $pdo->commit();

            kueJson(true, [
                'id_akses' => $idAkses,
                'row'      => kueFetchAccessRowById($pdo, $idAkses),
                'stats'    => kueComputeAccessStats($pdo),
            ], "Status akses & data sesi CBT siswa berhasil di-reset menjadi '{$newStatus}'.");
        }

        // 2.13B HAPUS TIKET AKSES TUNGGAL
        if ($act === 'delete_access' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $idAkses = (int)($_POST['id_akses'] ?? 0);
            if ($idAkses <= 0) kueJson(false, [], 'ID tiket tidak valid.');

            $pdo->beginTransaction();
            $stInfo = $pdo->prepare("SELECT id_siswa, id_kuesioner FROM akses_kuesioner WHERE id = ? LIMIT 1");
            $stInfo->execute([$idAkses]);
            $rowInfo = $stInfo->fetch(PDO::FETCH_ASSOC);

            $pdo->prepare("DELETE FROM akses_kuesioner WHERE id = ?")->execute([$idAkses]);
            if ($rowInfo) {
                $idSiswa = (int)$rowInfo['id_siswa'];
                $idKue   = (int)$rowInfo['id_kuesioner'];
                $pdo->prepare("DELETE FROM cbt_jawaban_siswa WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                $pdo->prepare("DELETE FROM cbt_log_pelanggaran_exambro WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                $pdo->prepare("DELETE FROM cbt_sesi_ujian WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
            }
            if (function_exists('recordCbtEvent')) {
                recordCbtEvent();
            }
            $pdo->commit();

            kueJson(true, [
                'id_akses' => $idAkses,
                'stats'    => kueComputeAccessStats($pdo),
            ], 'Tiket akses & sesi CBT berhasil dihapus.');
        }

        // 2.13C AKSI MASSAL (UNFREEZE / RESET_STATUS / DELETE)
        if ($act === 'bulk_access_action' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $bulkAct   = trim((string)($_POST['bulk_action_type'] ?? ''));
            $rawIds    = json_decode((string)($_POST['selected_ids'] ?? '[]'), true);
            $targetIds = [];
            if (is_array($rawIds)) {
                foreach ($rawIds as $item) {
                    $s = (string)$item;
                    if (strpos($s, 'kuesioner_') === 0) $s = substr($s, 10);
                    $n = (int)$s;
                    if ($n > 0) $targetIds[] = $n;
                }
            }
            $targetIds = array_values(array_unique($targetIds));
            if (empty($targetIds)) kueJson(false, [], 'Tidak ada tiket terpilih.');

            $adminId      = (int)($currentUser['id'] ?? 1);
            $countUpdated = 0;
            $patchedRows  = [];
            $deletedIds   = [];

            $stRowInfo = $pdo->prepare("SELECT id_siswa, id_kuesioner FROM akses_kuesioner WHERE id = ? LIMIT 1");
            $pdo->beginTransaction();

            if ($bulkAct === 'unfreeze') {
                foreach ($targetIds as $uId) {
                    $stRowInfo->execute([$uId]);
                    $row = $stRowInfo->fetch(PDO::FETCH_ASSOC);
                    if (!$row) continue;
                    $idKue   = (int)$row['id_kuesioner'];
                    $idSiswa = (int)$row['id_siswa'];
                    $pdo->prepare("
                        UPDATE `cbt_sesi_ujian`
                        SET `sisa_waktu_detik` = CASE
                                WHEN `sisa_waktu_detik` > 0 AND COALESCE(`updated_at`, `waktu_freeze`, `waktu_mulai`) IS NOT NULL THEN
                                    GREATEST(0, CAST(`sisa_waktu_detik` AS SIGNED) - TIMESTAMPDIFF(SECOND, COALESCE(`updated_at`, `waktu_freeze`, `waktu_mulai`), NOW()))
                                ELSE `sisa_waktu_detik`
                            END,
                            `status_sesi` = 'Sedang Mengerjakan',
                            `is_frozen` = 0,
                            `is_locked_admin` = 0,
                            `dibuka_oleh` = ?,
                            `waktu_buka_kunci` = NOW(),
                            `updated_at` = NOW()
                        WHERE `tipe_asesmen` = 'kuesioner' AND `id_asesmen` = ? AND `id_siswa` = ?
                    ")->execute([$adminId, $idKue, $idSiswa]);
                    $stSec = $pdo->prepare("SELECT sisa_waktu_detik FROM `cbt_sesi_ujian` WHERE `tipe_asesmen` = 'kuesioner' AND `id_asesmen` = ? AND `id_siswa` = ? LIMIT 1");
                    $stSec->execute([$idKue, $idSiswa]);
                    $newSec = $stSec->fetchColumn();
                    if ($newSec !== false) {
                        $pdo->prepare("UPDATE `akses_kuesioner` SET `status_akses` = 'Sedang Mengerjakan', `sisa_waktu_detik` = ?, `updated_at` = NOW() WHERE id = ?")->execute([(int)$newSec, $uId]);
                    } else {
                        $pdo->prepare("UPDATE `akses_kuesioner` SET `status_akses` = 'Sedang Mengerjakan', `updated_at` = NOW() WHERE id = ?")->execute([$uId]);
                    }
                    $countUpdated++;
                }
                if (function_exists('recordCbtEvent')) recordCbtEvent();
                $pdo->commit();
                foreach ($targetIds as $uId) {
                    $pr = kueFetchAccessRowById($pdo, $uId);
                    if ($pr) $patchedRows[] = $pr;
                }
                kueJson(true, ['updated' => $countUpdated, 'rows' => $patchedRows, 'stats' => kueComputeAccessStats($pdo)], "{$countUpdated} siswa berhasil dibuka kuncinya (Unfreeze).");
            } elseif ($bulkAct === 'reset_status') {
                $statusVal = trim((string)($_POST['status_baru'] ?? 'Belum Mulai'));
                if (!in_array($statusVal, ['Belum Mulai', 'Sedang Mengerjakan', 'Selesai', 'Terkunci'], true)) {
                    $statusVal = 'Belum Mulai';
                }
                foreach ($targetIds as $uId) {
                    $stRowInfo->execute([$uId]);
                    $row = $stRowInfo->fetch(PDO::FETCH_ASSOC);
                    if (!$row) continue;
                    $idKue   = (int)$row['id_kuesioner'];
                    $idSiswa = (int)$row['id_siswa'];
                    if ($statusVal === 'Belum Mulai') {
                        $pdo->prepare("DELETE FROM kuesioner_jawaban WHERE id_kuesioner = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                        $pdo->prepare("DELETE FROM kuesioner_respon WHERE id_kuesioner = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                        $pdo->prepare("DELETE FROM cbt_jawaban_siswa WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                        $pdo->prepare("DELETE FROM cbt_log_pelanggaran_exambro WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                        $pdo->prepare("DELETE FROM cbt_sesi_ujian WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                        $pdo->prepare("UPDATE akses_kuesioner SET status_akses = 'Belum Mulai', sisa_waktu_detik = NULL, waktu_mulai = NULL, waktu_selesai = NULL, ip_address = NULL, user_agent = NULL, updated_at = NOW() WHERE id = ?")->execute([$uId]);
                    } else {
                        $pdo->prepare("UPDATE akses_kuesioner SET status_akses = ?, updated_at = NOW() WHERE id = ?")->execute([$statusVal, $uId]);
                    }
                    $countUpdated++;
                }
                if (function_exists('recordCbtEvent')) recordCbtEvent();
                $pdo->commit();
                foreach ($targetIds as $uId) {
                    $pr = kueFetchAccessRowById($pdo, $uId);
                    if ($pr) $patchedRows[] = $pr;
                }
                kueJson(true, ['updated' => $countUpdated, 'rows' => $patchedRows, 'stats' => kueComputeAccessStats($pdo)], "{$countUpdated} tiket berhasil direset ke '{$statusVal}'.");
            } elseif ($bulkAct === 'delete') {
                foreach ($targetIds as $uId) {
                    $stRowInfo->execute([$uId]);
                    $row = $stRowInfo->fetch(PDO::FETCH_ASSOC);
                    $pdo->prepare("DELETE FROM akses_kuesioner WHERE id = ?")->execute([$uId]);
                    if ($row) {
                        $idKue   = (int)$row['id_kuesioner'];
                        $idSiswa = (int)$row['id_siswa'];
                        $pdo->prepare("DELETE FROM cbt_jawaban_siswa WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                        $pdo->prepare("DELETE FROM cbt_log_pelanggaran_exambro WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                        $pdo->prepare("DELETE FROM cbt_sesi_ujian WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$idKue, $idSiswa]);
                    }
                    $deletedIds[] = $uId;
                    $countUpdated++;
                }
                if (function_exists('recordCbtEvent')) recordCbtEvent();
                $pdo->commit();
                kueJson(true, ['updated' => $countUpdated, 'deleted_ids' => $deletedIds, 'stats' => kueComputeAccessStats($pdo)], "{$countUpdated} tiket berhasil dihapus permanen.");
            }

            $pdo->rollBack();
            kueJson(false, [], 'Aksi massal tidak dikenali.');
        }

        // 2.13D RIWAYAT AUDIT PELANGGARAN EXAM BROWSER
        if ($act === 'get_access_violations') {
            $idSiswa = (int)($_REQUEST['id_siswa'] ?? 0);
            $idKue   = (int)($_REQUEST['id_kuesioner'] ?? $_REQUEST['id_asesmen'] ?? 0);
            $st = $pdo->prepare("
                SELECT clp.*, s.nama_lengkap, s.nis
                FROM cbt_log_pelanggaran_exambro clp
                JOIN siswa s ON clp.id_siswa = s.id
                WHERE clp.id_siswa = ? AND clp.id_asesmen = ? AND clp.tipe_asesmen = 'kuesioner'
                ORDER BY clp.waktu_kejadian DESC
            ");
            $st->execute([$idSiswa, $idKue]);
            $logs = $st->fetchAll(PDO::FETCH_ASSOC);
            kueJson(true, ['logs' => $logs, 'total' => count($logs)], 'Log pelanggaran dimuat.');
        }

        // 2.13E PENGATURAN KEAMANAN EXAM BROWSER
        if ($act === 'get_exambro_settings') {
            $row = $pdo->query("SELECT * FROM cbt_pengaturan_exambro WHERE kode_pengaturan = 'default_kiosk' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $row = [
                    'wajib_exambro' => 1, 'blokir_screenshot' => 1, 'blokir_copy_paste' => 1,
                    'auto_freeze_on_leave' => 1, 'auto_logout_on_leave' => 1,
                    'butuh_buka_manual_admin' => 1, 'maks_toleransi_pelanggaran' => 3,
                    'pin_pengawas_kiosk' => '123456',
                ];
            }
            kueJson(true, $row, 'Pengaturan Exam Browser dimuat.');
        }

        if ($act === 'save_exambro_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $wajibExambro     = !empty($_POST['wajib_exambro']) ? 1 : 0;
            $blokirScreenshot = !empty($_POST['blokir_screenshot']) ? 1 : 0;
            $blokirCopyPaste  = !empty($_POST['blokir_copy_paste']) ? 1 : 0;
            $autoFreeze       = !empty($_POST['auto_freeze_on_leave']) ? 1 : 0;
            $autoLogout       = !empty($_POST['auto_logout_on_leave']) ? 1 : 0;
            $butuhBukaManual  = !empty($_POST['butuh_buka_manual_admin']) ? 1 : 0;
            $toleransi        = max(0, (int)($_POST['maks_toleransi_pelanggaran'] ?? 3));
            $pinPengawas      = trim((string)($_POST['pin_pengawas_kiosk'] ?? '123456')) ?: '123456';

            $pdo->prepare("
                INSERT INTO `cbt_pengaturan_exambro`
                (`kode_pengaturan`, `nama_pengaturan`, `wajib_exambro`, `blokir_screenshot`, `blokir_copy_paste`, `auto_freeze_on_leave`, `auto_logout_on_leave`, `butuh_buka_manual_admin`, `maks_toleransi_pelanggaran`, `pin_pengawas_kiosk`)
                VALUES ('default_kiosk', 'Standar Keamanan Ilmuna Exam Browser', ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    `wajib_exambro` = VALUES(`wajib_exambro`),
                    `blokir_screenshot` = VALUES(`blokir_screenshot`),
                    `blokir_copy_paste` = VALUES(`blokir_copy_paste`),
                    `auto_freeze_on_leave` = VALUES(`auto_freeze_on_leave`),
                    `auto_logout_on_leave` = VALUES(`auto_logout_on_leave`),
                    `butuh_buka_manual_admin` = VALUES(`butuh_buka_manual_admin`),
                    `maks_toleransi_pelanggaran` = VALUES(`maks_toleransi_pelanggaran`),
                    `pin_pengawas_kiosk` = VALUES(`pin_pengawas_kiosk`),
                    `updated_at` = NOW()
            ")->execute([$wajibExambro, $blokirScreenshot, $blokirCopyPaste, $autoFreeze, $autoLogout, $butuhBukaManual, $toleransi, $pinPengawas]);

            if (function_exists('recordCbtEvent')) recordCbtEvent();
            kueJson(true, [], 'Konfigurasi keamanan Exam Browser berhasil disimpan!');
        }

        // 2.13F KIRIM KARTU PESERTA KE GMAIL (SINGLE)
        if ($act === 'send_access_kartu_email' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            @set_time_limit(60);
            require_once __DIR__ . '/../../includes/email-kartu-ujian-template.php';

            $idAkses = (int)($_POST['id_akses'] ?? 0);
            if ($idAkses <= 0) kueJson(false, [], 'ID akses tidak valid.');

            $cardData = kueGetCardDataForTicket($pdo, $idAkses);
            if (!$cardData) kueJson(false, [], 'Data tiket kartu peserta tidak ditemukan.');

            $gmail = trim((string)($cardData['gmail'] ?? ''));
            if ($gmail === '' || !filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
                kueJson(false, [], 'Siswa ini belum memiliki alamat Gmail yang valid di data profil siswa.');
            }

            $res = ilmuna_send_kartu_ujian_email($gmail, $cardData);
            if (!empty($res['success'])) {
                kueJson(true, [
                    'pdf_attached'  => !empty($res['pdf_attached']),
                    'pdf_warning'   => !empty($res['pdf_warning']),
                    'sent_via'      => $res['sent_via'] ?? 'GoogleRelay',
                    'relay_version' => $res['relay_version'] ?? null,
                ], $res['message'] ?? 'Kartu peserta PDF A5 berhasil dikirimkan ke Gmail siswa!');
            }
            kueJson(false, [], $res['message'] ?? 'Gagal mengirimkan email kartu peserta.');
        }

        // 2.13G PREVIEW TARGET KIRIM MASSAL KARTU PESERTA KE GMAIL
        if ($act === 'preview_bulk_send_access_kartu') {
            $reqJenis    = trim((string)($_POST['jenis'] ?? 'all'));
            $reqKelas    = (int)($_POST['id_kelas'] ?? 0);
            $reqKue      = (int)($_POST['id_kuesioner'] ?? 0);
            $selectedRaw = $_POST['selected_ids'] ?? '';
            $selectedIds = !empty($selectedRaw) ? json_decode((string)$selectedRaw, true) : null;

            $targets        = [];
            $missingSamples = [];
            $missingCount   = 0;
            $totalTickets   = 0;
            $countsByJenis  = ['Kuesioner' => 0, 'Angket' => 0, 'Survey' => 0];

            if (is_array($selectedIds) && count($selectedIds) > 0) {
                foreach ($selectedIds as $rawKey) {
                    $sKey = (string)$rawKey;
                    if (strpos($sKey, 'kuesioner_') === 0) $sKey = substr($sKey, 10);
                    $idAkses = (int)$sKey;
                    if ($idAkses <= 0) continue;
                    $card = kueGetCardDataForTicket($pdo, $idAkses);
                    if (!$card) continue;

                    $totalTickets++;
                    $gmail = trim((string)($card['gmail'] ?? ''));
                    $jLbl  = $card['jenis_instrumen'] ?? 'Kuesioner';
                    if ($gmail !== '' && filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
                        $countsByJenis[$jLbl] = ($countsByJenis[$jLbl] ?? 0) + 1;
                        $targets[] = [
                            'id_akses'      => (int)$card['id'],
                            'nama_siswa'    => $card['nama_siswa'],
                            'nis'           => $card['nis'] ?? '-',
                            'nama_kelas'    => $card['nama_kelas'] ?? '-',
                            'nama_mapel'    => $card['nama_mata_pelajaran'] ?? 'Umum',
                            'judul_asesmen' => $card['judul_asesmen'] ?? 'Kuesioner',
                            'nomor_peserta' => $card['nomor_peserta'] ?? '-',
                            'gmail'         => $gmail,
                            'jenis_label'   => $jLbl,
                        ];
                    } else {
                        $missingCount++;
                        if (count($missingSamples) < 10) {
                            $missingSamples[] = $card['nama_siswa'] . ' (' . ($card['nama_kelas'] ?? '-') . ')';
                        }
                    }
                }
            } else {
                $conds  = ['1=1'];
                $params = [];
                if ($reqJenis !== '' && $reqJenis !== 'all') {
                    $conds[]  = 'q.jenis_instrumen = ?';
                    $params[] = $reqJenis;
                }
                if ($reqKelas > 0) {
                    $conds[]  = 'ak.id_kelas = ?';
                    $params[] = $reqKelas;
                }
                if ($reqKue > 0) {
                    $conds[]  = 'ak.id_kuesioner = ?';
                    $params[] = $reqKue;
                }
                $st = $pdo->prepare("
                    SELECT ak.id, ak.nomor_peserta,
                           s.nama_lengkap AS nama_siswa, s.nis, s.gmail,
                           k.nama_kelas,
                           COALESCE(mp.nama_mata_pelajaran, 'Umum') AS nama_mapel,
                           q.judul AS judul_asesmen, q.jenis_instrumen
                    FROM akses_kuesioner ak
                    JOIN siswa s ON ak.id_siswa = s.id
                    JOIN kelas k ON ak.id_kelas = k.id
                    JOIN kuesioner q ON ak.id_kuesioner = q.id
                    LEFT JOIN mata_pelajaran mp ON q.id_mata_pelajaran = mp.id
                    WHERE " . implode(' AND ', $conds) . "
                    ORDER BY k.nama_kelas ASC, s.nama_lengkap ASC
                ");
                $st->execute($params);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $totalTickets++;
                    $gmail = trim((string)($r['gmail'] ?? ''));
                    $jLbl  = $r['jenis_instrumen'] ?? 'Kuesioner';
                    if ($gmail !== '' && filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
                        $countsByJenis[$jLbl] = ($countsByJenis[$jLbl] ?? 0) + 1;
                        $targets[] = [
                            'id_akses'      => (int)$r['id'],
                            'nama_siswa'    => $r['nama_siswa'],
                            'nis'           => $r['nis'] ?? '-',
                            'nama_kelas'    => $r['nama_kelas'] ?? '-',
                            'nama_mapel'    => $r['nama_mapel'] ?? 'Umum',
                            'judul_asesmen' => $r['judul_asesmen'] ?? 'Kuesioner',
                            'nomor_peserta' => $r['nomor_peserta'] ?? '-',
                            'gmail'         => $gmail,
                            'jenis_label'   => $jLbl,
                        ];
                    } else {
                        $missingCount++;
                        if (count($missingSamples) < 10) {
                            $missingSamples[] = $r['nama_siswa'] . ' (' . ($r['nama_kelas'] ?? '-') . ')';
                        }
                    }
                }
            }

            kueJson(true, [
                'total_tickets'       => $totalTickets,
                'valid_email_count'   => count($targets),
                'missing_email_count' => $missingCount,
                'missing_samples'     => $missingSamples,
                'counts_by_jenis'     => $countsByJenis,
                'targets'             => $targets,
            ], 'Preview target pengiriman dimuat.');
        }

        // 2.13H DOWNLOAD DAFTAR TOKEN KUESIONER PDF (DIRECT BLOB DOWNLOAD + HTML PRINT FALLBACK)
        if ($act === 'download_access_token_pdf') {
            @set_time_limit(0);
            @ignore_user_abort(true);
            while (ob_get_level()) ob_end_clean();

            require_once __DIR__ . '/../../includes/daftar-token-asesmen-pdf.php';
            if (file_exists(__DIR__ . '/../../includes/kartu-ujian-sumatif-pdf.php')) {
                require_once __DIR__ . '/../../includes/kartu-ujian-sumatif-pdf.php';
            }

            $kuesionerId = (int)($_POST['kuesioner_id'] ?? 0);
            $kelasId     = (int)($_POST['kelas_id'] ?? 0);
            $jenis       = trim((string)($_POST['jenis'] ?? 'all'));

            $conds  = ['1=1'];
            $params = [];
            if ($kuesionerId > 0) {
                $conds[]  = 'q.id = ?';
                $params[] = $kuesionerId;
            }
            if ($kelasId > 0) {
                $conds[]  = '(q.id_kelas = ? OR EXISTS (SELECT 1 FROM kuesioner_kelas kk WHERE kk.id_kuesioner = q.id AND kk.id_kelas = ?))';
                $params[] = $kelasId;
                $params[] = $kelasId;
            }
            if ($jenis !== '' && $jenis !== 'all') {
                $conds[]  = 'q.jenis_instrumen = ?';
                $params[] = $jenis;
            }

            $stTok = $pdo->prepare("
                SELECT
                    'kuesioner' AS tipe_kategori,
                    q.id AS id_asesmen,
                    q.judul AS judul_asesmen,
                    q.jenis_instrumen AS jenis_sumatif,
                    q.durasi_menit,
                    0 AS pertemuan_ke,
                    q.tanggal_mulai AS tanggal_pelaksanaan,
                    q.jam_mulai,
                    q.jam_selesai,
                    COALESCE(q.semester, 'Ganjil') AS semester,
                    COALESCE(q.tahun_pelajaran, '2026/2027') AS tahun_pelajaran,
                    COALESCE(NULLIF(q.token_sesi, ''), (SELECT ak2.token_sesi FROM akses_kuesioner ak2 WHERE ak2.id_kuesioner = q.id AND ak2.token_sesi IS NOT NULL AND ak2.token_sesi != '' LIMIT 1), '-') AS token_sesi,
                    COALESCE((SELECT COUNT(*) FROM akses_kuesioner ak WHERE ak.id_kuesioner = q.id" . ($kelasId > 0 ? " AND ak.id_kelas = " . (int)$kelasId : "") . "), 0) AS total_peserta,
                    COALESCE((SELECT GROUP_CONCAT(DISTINCT k2.nama_kelas ORDER BY k2.nama_kelas SEPARATOR ', ') FROM kuesioner_kelas kk2 JOIN kelas k2 ON kk2.id_kelas = k2.id WHERE kk2.id_kuesioner = q.id), k.nama_kelas, 'Semua Kelas') AS nama_kelas,
                    COALESCE(mp.nama_mata_pelajaran, 'Umum') AS nama_mata_pelajaran
                FROM kuesioner q
                LEFT JOIN kelas k ON q.id_kelas = k.id
                LEFT JOIN mata_pelajaran mp ON q.id_mata_pelajaran = mp.id
                WHERE " . implode(' AND ', $conds) . "
                ORDER BY q.id DESC
            ");
            $stTok->execute($params);
            $tokensData = $stTok->fetchAll(PDO::FETCH_ASSOC);

            if (empty($tokensData)) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Tidak ada data instrumen/token yang sesuai dengan filter yang dipilih.']);
                exit;
            }

            $namaKelasTxt = 'Semua Rombel';
            if ($kelasId > 0) {
                $stKl = $pdo->prepare("SELECT nama_kelas FROM kelas WHERE id = ? LIMIT 1");
                $stKl->execute([$kelasId]);
                $namaKelasTxt = $stKl->fetchColumn() ?: ('Kelas #' . $kelasId);
            }

            $metaInfo = [
                'tipe'            => 'kuesioner',
                'tahun_pelajaran' => $tokensData[0]['tahun_pelajaran'] ?? '2026/2027',
                'semester'        => $tokensData[0]['semester'] ?? 'Ganjil',
                'jenis_sumatif'   => ($jenis !== '' && $jenis !== 'all') ? $jenis : 'Kuesioner / Angket / Survei',
                'nama_kelas'      => $namaKelasTxt,
            ];

            $pdfResult = ilmuna_generate_daftar_token_pdf($tokensData, $metaInfo);
            if (!is_array($pdfResult) || empty($pdfResult['ok']) || empty($pdfResult['path']) || !file_exists($pdfResult['path'])) {
                $htmlContent = ilmuna_render_daftar_token_pdf_html($tokensData, $metaInfo);
                if (function_exists('ilmuna_inject_print_toolbar')) {
                    $htmlContent = ilmuna_inject_print_toolbar($htmlContent, 'Daftar Token Sesi Kuesioner (CBT)');
                }
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success'  => true,
                    'fallback' => 'html_print',
                    'html'     => $htmlContent,
                    'filename' => 'Daftar_Token_KUESIONER_' . date('Ymd_His'),
                    'message'  => 'Membuka pratinjau cetak / simpan PDF daftar token...',
                ]);
                exit;
            }

            $pdfPath  = $pdfResult['path'];
            $filename = 'Daftar_Token_KUESIONER_' . date('Ymd_His') . '.pdf';
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($pdfPath));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            readfile($pdfPath);
            @unlink($pdfPath);
            exit;
        }

        // 2.14 ANALISIS & REKAP SKOR PER KELAS
        if ($act === 'get_analytics') {
            $kuesionerId = (int)($_REQUEST['kuesioner_id'] ?? 0);
            $kelasId     = (int)($_REQUEST['kelas_id'] ?? 0);
            if ($kuesionerId <= 0) kueJson(true, null, 'Pilih instrumen kuesioner untuk melihat analisis.');

            $analytics = computeKuesionerClassAnalytics($pdo, $kuesionerId, $kelasId);
            kueJson(true, $analytics, 'Analisis psikometrik & rekap kelas dimuat.');
        }

        // 2.14B PERHITUNGAN N-GAIN SCORE (PRE-TEST VS POST-TEST) PER KELAS
        if ($act === 'get_ngain') {
            $preId    = (int)($_REQUEST['pre_kuesioner_id'] ?? 0);
            $postId   = (int)($_REQUEST['post_kuesioner_id'] ?? 0);
            $kelasId  = (int)($_REQUEST['kelas_id'] ?? 0);
            $skorMaks = (float)($_REQUEST['skor_maks'] ?? 0);
            $basis    = trim((string)($_REQUEST['basis'] ?? 'skor'));

            if ($preId <= 0 || $postId <= 0) {
                kueJson(false, [], 'Pilih instrumen Pre-Test (Awal) dan Post-Test (Akhir) untuk menghitung N-Gain Score.');
            }
            if ($preId === $postId) {
                kueJson(false, [], 'Instrumen Pre-Test dan Post-Test harus berbeda.');
            }
            $ngain = computeKuesionerNGainAnalytics($pdo, $preId, $postId, $kelasId, $skorMaks, $basis);
            if (!$ngain) kueJson(false, [], 'Salah satu instrumen tidak ditemukan.');
            kueJson(true, $ngain, 'Perhitungan N-Gain Score selesai.');
        }

        // 2.15 DETAIL JAWABAN SATU RESPONDEN
        if ($act === 'get_respondent_detail') {
            $kuesionerId = (int)($_REQUEST['kuesioner_id'] ?? 0);
            $idSiswa     = (int)($_REQUEST['id_siswa'] ?? 0);

            $stR = $pdo->prepare("
                SELECT kr.*, s.nama_lengkap, s.nis, k.nama_kelas, q.mode_anonim, q.judul
                FROM kuesioner_respon kr
                JOIN siswa s ON kr.id_siswa = s.id
                JOIN kelas k ON kr.id_kelas = k.id
                JOIN kuesioner q ON kr.id_kuesioner = q.id
                WHERE kr.id_kuesioner = ? AND kr.id_siswa = ? LIMIT 1
            ");
            $stR->execute([$kuesionerId, $idSiswa]);
            $resp = $stR->fetch(PDO::FETCH_ASSOC);
            if (!$resp) kueJson(false, [], 'Data responden tidak ditemukan.');

            // Kebijakan Paten: Mode Anonim SELALU aktif
            $resp['nama_lengkap'] = 'Responden Anonim #' . $idSiswa;
            $resp['nis'] = 'ANONIM';

            $stD = $pdo->prepare("
                SELECT ki.nomor_urut, ki.aspek_dimensi, ki.tipe_skala, ki.arah_pernyataan, ki.teks_pernyataan, ki.skor_max,
                       kj.kode_opsi, kj.nilai_skor, kj.jawaban_teks, kj.jawaban_json
                FROM kuesioner_item ki
                LEFT JOIN kuesioner_jawaban kj ON (kj.id_item = ki.id AND kj.id_siswa = ?)
                WHERE ki.id_kuesioner = ?
                ORDER BY ki.nomor_urut ASC, ki.id ASC
            ");
            $stD->execute([$idSiswa, $kuesionerId]);
            $details = $stD->fetchAll(PDO::FETCH_ASSOC);
            $catalog = getKuesionerScaleCatalog();
            foreach ($details as &$d) {
                $d['nama_skala'] = ($catalog[$d['tipe_skala']]['short_name'] ?? $d['tipe_skala']);
            }
            unset($d);

            $resp['detail_dimensi'] = json_decode((string)($resp['detail_dimensi_json'] ?? '[]'), true) ?: [];
            kueJson(true, ['respon' => $resp, 'details' => $details], 'Detail responden dimuat.');
        }

        kueJson(false, [], 'Action tidak dikenal: ' . $act);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        kueJson(false, [], 'Kesalahan server: ' . $e->getMessage());
    }
}

/* ==============================================================================
 * 3. DATA REFERENSI AWAL UNTUK RENDER HALAMAN (LIGHTWEIGHT)
 * ============================================================================== */
$kelasList = $pdo->query("SELECT id, nama_kelas, tahun_pelajaran FROM kelas ORDER BY nama_kelas ASC")->fetchAll(PDO::FETCH_ASSOC);
$mapelList = $pdo->query("SELECT id, nama_mata_pelajaran FROM mata_pelajaran ORDER BY nama_mata_pelajaran ASC")->fetchAll(PDO::FETCH_ASSOC);
$scaleCatalog = getKuesionerScaleCatalog();
$presets = getKuesionerPresetBlueprints();
$initialTab = trim((string)($_GET['tab'] ?? 'master'));

$pageTitle = 'Kuesioner, Angket & Survei';
$pageIcon  = 'solar:clipboard-check-bold';

require_once BASE_PATH . '/includes/header.php';
loadCentralTemplates(['modal', 'calendar', 'table']);
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-assessment-access.css?v=<?= @filemtime(BASE_PATH . '/assets/css/admin-assessment-access.css') ?: 1 ?>">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-kuesioner.css?v=<?= @filemtime(BASE_PATH . '/assets/css/admin-kuesioner.css') ?: 1 ?>">

<!-- ==========================================================================
     DATA-FIRST ZERO-TITLE APP CONTAINER (STANDAR README.MD)
     ========================================================================== -->
<div class="kue-app"
     id="kuesionerApp"
     data-api="<?= BASE_URL ?>/dashboard/admin/kuesioner"
     data-tpl="<?= BASE_URL ?>/dashboard/admin/kuesioner-templates"
     data-base="<?= BASE_URL ?>"
     data-initial-tab="<?= htmlspecialchars($initialTab) ?>">

    <!-- 1. SEGMENTED TABS (STANDAR CURRICULUM.PHP) -->
    <div class="curriculum-main-tabs" id="kueMainTabs" role="tablist">
        <button type="button" class="curriculum-tab-btn is-active" data-tab="master">
            <iconify-icon icon="solar:clipboard-check-bold" width="17"></iconify-icon>
            <span class="curriculum-tab-label">Master Kuesioner &amp; Survei</span>
            <span class="curriculum-tab-counter" id="cntMaster">0</span>
        </button>
        <button type="button" class="curriculum-tab-btn" data-tab="items">
            <iconify-icon icon="solar:list-check-bold" width="17"></iconify-icon>
            <span class="curriculum-tab-label">Butir Soal &amp; Template</span>
            <span class="curriculum-tab-counter" id="cntItems">0</span>
        </button>
        <button type="button" class="curriculum-tab-btn" data-tab="access">
            <iconify-icon icon="solar:key-bold" width="17"></iconify-icon>
            <span class="curriculum-tab-label">Akses Exam Per Kelas</span>
            <span class="curriculum-tab-counter" id="cntAccess">0</span>
        </button>
        <button type="button" class="curriculum-tab-btn" data-tab="analytics">
            <iconify-icon icon="solar:chart-square-bold" width="17"></iconify-icon>
            <span class="curriculum-tab-label">Rekap &amp; Analisis Skor</span>
            <span class="curriculum-tab-counter" id="cntRespon">0</span>
        </button>
        <button type="button" class="curriculum-tab-btn" data-tab="panduan">
            <iconify-icon icon="solar:book-bookmark-bold" width="17"></iconify-icon>
            <span class="curriculum-tab-label">Panduan 19 Skala &amp; Skor</span>
            <span class="curriculum-tab-counter" id="cntScales"><?= count($scaleCatalog) ?></span>
        </button>
    </div>

    <!-- ======================================================================
         TAB 1: MASTER KUESIONER, ANGKET & SURVEI PER KELAS
         ====================================================================== -->
    <section class="kue-tab-pane is-active" id="pane-master">
        <div class="ilmuna-filter-box">
            <div class="ilmuna-filter-topline">
                <div class="ilmuna-pill-group" id="masterJenisPills">
                    <button type="button" class="ilmuna-pill-btn is-active" data-jenis="all">Semua</button>
                    <button type="button" class="ilmuna-pill-btn" data-jenis="Kuesioner">Kuesioner</button>
                    <button type="button" class="ilmuna-pill-btn" data-jenis="Angket">Angket</button>
                    <button type="button" class="ilmuna-pill-btn" data-jenis="Survey">Survey</button>
                </div>

                <div class="ilmuna-search-wrap">
                    <iconify-icon icon="solar:magnifer-bold"></iconify-icon>
                    <input type="text" id="masterSearch" class="ilmuna-search-input" placeholder="Cari judul, kode instrumen, deskripsi..." autocomplete="off">
                </div>

                <div class="ilmuna-filter-actions">
                    <div class="ilmuna-nav-stat-inline">
                        <iconify-icon icon="solar:clipboard-text-bold" width="14"></iconify-icon>
                        <strong id="masterStatCount">0</strong>
                        <span>Instrumen</span>
                    </div>

                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnAddKuesioner">
                        <iconify-icon icon="solar:add-circle-bold" width="16"></iconify-icon>
                        <span>Buat Instrumen</span>
                    </button>

                    <div class="ilmuna-nav-menu-wrap">
                        <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--gold" id="btnPresetMenu">
                            <iconify-icon icon="solar:magic-stick-3-bold" width="16"></iconify-icon>
                            <span>Paket Preset</span>
                            <iconify-icon icon="solar:alt-arrow-down-bold" width="12"></iconify-icon>
                        </button>
                        <div class="ilmuna-nav-dropdown" id="presetDropdown">
                            <?php foreach ($presets as $pk => $pv): ?>
                            <button type="button" class="ilmuna-nav-drop-item btn-create-preset" data-preset="<?= htmlspecialchars($pk) ?>">
                                <iconify-icon icon="solar:stars-bold" width="17" style="color: #D97706;"></iconify-icon>
                                <span><?= htmlspecialchars($pv['judul']) ?></span>
                            </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="ilmuna-nav-menu-wrap">
                        <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--ghost" id="btnMasterTplMenu">
                            <iconify-icon icon="solar:download-square-bold" width="16"></iconify-icon>
                            <span>Template</span>
                            <iconify-icon icon="solar:alt-arrow-down-bold" width="12"></iconify-icon>
                        </button>
                        <div class="ilmuna-nav-dropdown" id="masterTplDropdown">
                            <a class="ilmuna-nav-drop-item" href="<?= BASE_URL ?>/dashboard/admin/kuesioner-templates?action=download_template_docx&scale=all">
                                <iconify-icon icon="solar:document-text-bold" width="18" style="color: #2563EB;"></iconify-icon>
                                <span>Template Word Semua Skala (.docx)</span>
                            </a>
                            <a class="ilmuna-nav-drop-item" href="<?= BASE_URL ?>/dashboard/admin/kuesioner-templates?action=download_template_xlsx&scale=all">
                                <iconify-icon icon="solar:file-download-bold" width="18" style="color: #059669;"></iconify-icon>
                                <span>Template Excel 19 Skala (.xlsx)</span>
                            </a>
                            <a class="ilmuna-nav-drop-item" href="<?= BASE_URL ?>/dashboard/admin/kuesioner-templates?action=download_panduan_docx">
                                <iconify-icon icon="solar:book-bookmark-bold" width="18" style="color: #D97706;"></iconify-icon>
                                <span>Buku Panduan Skala &amp; Skor (.docx)</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="ilmuna-filter-bottomline">
                <select id="masterFilterKelas" class="ilmuna-select">
                    <option value="0">-- Semua Rombel Kelas --</option>
                    <?php foreach ($kelasList as $kl): ?>
                        <option value="<?= (int)$kl['id'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?> (<?= htmlspecialchars($kl['tahun_pelajaran']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <select id="masterFilterInstrumen" class="ilmuna-select" style="flex: 1 1 260px;">
                    <option value="0">-- Semua Instrumen --</option>
                </select>
                <select id="masterFilterStatus" class="ilmuna-select">
                    <option value="all">-- Semua Status --</option>
                    <option value="Aktif">Aktif</option>
                    <option value="Draft">Draft</option>
                    <option value="Ditutup">Ditutup</option>
                    <option value="Arsip">Arsip</option>
                </select>
            </div>
        </div>

        <div class="kue-card">
            <div class="kue-table-wrap">
                <table class="kue-table">
                    <thead>
                        <tr>
                            <th width="42">No</th>
                            <th>Kode &amp; Instrumen</th>
                            <th>Rombel Kelas Target</th>
                            <th>Skala Pengukuran &amp; S_maks (N-Gain)</th>
                            <th>Butir &amp; Partisipasi</th>
                            <th>Status</th>
                            <th width="210">Aksi Cepat</th>
                        </tr>
                    </thead>
                    <tbody id="masterTableBody">
                        <tr><td colspan="7" class="kue-empty">Memuat data instrumen...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         TAB 2: BUTIR PERNYATAAN & TEMPLATE SOAL (DOCX / XLSX IMPORT)
         ====================================================================== -->
    <section class="kue-tab-pane" id="pane-items">
        <div class="ilmuna-filter-box">
            <div class="ilmuna-filter-topline">
                <select id="itemsFilterKelas" class="ilmuna-select">
                    <option value="0">-- Filter Rombel Kelas --</option>
                    <?php foreach ($kelasList as $kl): ?>
                        <option value="<?= (int)$kl['id'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="itemsSelectKuesioner" class="ilmuna-select" style="flex: 1 1 280px;">
                    <option value="0">-- Pilih Instrumen Kuesioner / Angket / Survei --</option>
                </select>

                <div class="ilmuna-filter-actions">
                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnAddItem">
                        <iconify-icon icon="solar:add-circle-bold" width="16"></iconify-icon>
                        <span>Tambah Butir</span>
                    </button>
                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--gold" id="btnOpenImportModal">
                        <iconify-icon icon="solar:cloud-upload-bold" width="16"></iconify-icon>
                        <span>Import DOCX / XLSX</span>
                    </button>
                    <div class="ilmuna-nav-menu-wrap">
                        <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--ghost" id="btnItemTplMenu">
                            <iconify-icon icon="solar:download-square-bold" width="16"></iconify-icon>
                            <span>Unduh Template</span>
                            <iconify-icon icon="solar:alt-arrow-down-bold" width="12"></iconify-icon>
                        </button>
                        <div class="ilmuna-nav-dropdown" id="itemTplDropdown">
                            <button type="button" class="ilmuna-nav-drop-item" id="btnDlDocxActive">
                                <iconify-icon icon="solar:document-text-bold" width="18" style="color: #2563EB;"></iconify-icon>
                                <span>Template Word Instrumen Ini (.docx)</span>
                            </button>
                            <button type="button" class="ilmuna-nav-drop-item" id="btnDlDocxAll">
                                <iconify-icon icon="solar:documents-bold" width="18" style="color: #7C3AED;"></iconify-icon>
                                <span>Template Word Semua Skala (.docx)</span>
                            </button>
                            <button type="button" class="ilmuna-nav-drop-item" id="btnDlXlsxActive">
                                <iconify-icon icon="solar:file-download-bold" width="18" style="color: #059669;"></iconify-icon>
                                <span>Template Excel Instrumen Ini (.xlsx)</span>
                            </button>
                            <button type="button" class="ilmuna-nav-drop-item" id="btnDlXlsxAll">
                                <iconify-icon icon="solar:documents-bold" width="18" style="color: #0D7A87;"></iconify-icon>
                                <span>Template Excel Semua 19 Skala (.xlsx)</span>
                            </button>
                            <button type="button" class="ilmuna-nav-drop-item" id="btnDlPanduanDocx">
                                <iconify-icon icon="solar:book-bookmark-bold" width="18" style="color: #D97706;"></iconify-icon>
                                <span>Panduan Skala &amp; Skor (.docx)</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="kue-card">
            <div class="kue-card-head">
                <div class="kue-card-title">
                    <iconify-icon icon="solar:list-check-bold" width="18" style="color:#0D7A87;"></iconify-icon>
                    <span id="itemsHeaderTitle">Daftar Butir Pernyataan</span>
                </div>
                <span class="kue-badge kue-badge--teal" id="itemsCountBadge">0 Butir</span>
            </div>
            <div class="kue-items-scales-bar" id="itemsActiveScalesBar" style="display:none;"></div>
            <div class="kue-item-list" id="itemsListContainer">
                <div class="kue-empty">
                    <iconify-icon icon="solar:clipboard-list-bold-duotone" width="44"></iconify-icon>
                    <div>Pilih instrumen kuesioner di atas untuk mengelola butir pernyataan &amp; opsi skala.</div>
                </div>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         TAB 3: AKSES EXAM BROWSER CBT & TIKET SISWA PER KELAS
         (IDENTIK 100% DENGAN ASSESSMENT-ACCESS.PHP — REALTIME LAZY LOAD TANPA REFRESH BERKALA)
         ====================================================================== -->
    <section class="kue-tab-pane" id="pane-access">
        <!-- FILTER & SEARCH TOOLBAR + ACTION BUTTONS INLINE -->
        <div class="ilmuna-filter-box">
            <div class="ilmuna-filter-topline">
                <div class="ilmuna-pill-group" id="accessStatusPills">
                    <button type="button" class="ilmuna-pill-btn is-active" data-status="all">
                        <iconify-icon icon="solar:layers-minimalistic-bold" width="13"></iconify-icon> Semua
                    </button>
                    <button type="button" class="ilmuna-pill-btn" data-status="Sedang Mengerjakan" style="color: #D97706;">
                        <iconify-icon icon="solar:clock-circle-bold" width="13"></iconify-icon> Mengerjakan
                    </button>
                    <button type="button" class="ilmuna-pill-btn" data-status="Terkunci" style="color: #EF4444;">
                        <iconify-icon icon="solar:lock-bold" width="13"></iconify-icon> Terkunci
                    </button>
                    <button type="button" class="ilmuna-pill-btn" data-status="Selesai" style="color: #10B981;">
                        <iconify-icon icon="solar:check-circle-bold" width="13"></iconify-icon> Selesai
                    </button>
                    <button type="button" class="ilmuna-pill-btn" data-status="Belum Mulai">
                        <iconify-icon icon="solar:play-circle-bold" width="13"></iconify-icon> Belum
                    </button>
                </div>

                <div class="ilmuna-search-wrap">
                    <iconify-icon icon="solar:magnifer-bold"></iconify-icon>
                    <input type="text" id="accessSearch" class="ilmuna-search-input" placeholder="Cari siswa, NIS, username..." autocomplete="off">
                </div>

                <div class="ilmuna-filter-actions">
                    <div class="ilmuna-nav-stat-inline" id="accessNavStatInline" title="Status pengerjaan kuesioner saat ini">
                        <iconify-icon icon="solar:user-clock-bold" width="14"></iconify-icon>
                        <strong id="accessKpiActiveNow">0</strong>
                        <span>Mengerjakan</span>
                    </div>

                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnOpenKueGenModal" title="Generate Otomatis Tiket &amp; Akun Kuesioner Per Rombel Kelas">
                        <iconify-icon icon="solar:magic-stick-3-bold" width="16"></iconify-icon>
                        <span>Generate Akses</span>
                    </button>

                    <div class="ilmuna-nav-menu-wrap">
                        <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--ghost" id="btnToggleAccessMenu" title="Menu Navigasi &amp; Pengaturan">
                            <iconify-icon icon="solar:widget-5-bold" width="15"></iconify-icon>
                            <span>Menu</span>
                            <iconify-icon icon="solar:alt-arrow-down-bold" width="12"></iconify-icon>
                        </button>
                        <div class="ilmuna-nav-dropdown" id="accessQuickDropdown">
                            <button type="button" class="ilmuna-nav-drop-item" id="btnOpenKueUpdateToken">
                                <iconify-icon icon="solar:shield-keyhole-bold" width="18" style="color: #0D7A87;"></iconify-icon>
                                <span>Update Token Sesi</span>
                            </button>
                            <button type="button" class="ilmuna-nav-drop-item" id="btnOpenKueBulkSendKartu">
                                <iconify-icon icon="solar:letter-bold" width="18" style="color: #0D7A87;"></iconify-icon>
                                <span>Kirim Massal Kartu (Gmail)</span>
                            </button>
                            <button type="button" class="ilmuna-nav-drop-item" id="btnKueTriggerPrintAll">
                                <iconify-icon icon="solar:printer-bold" width="18" style="color: #0284C7;"></iconify-icon>
                                <span>Cetak Kartu Peserta</span>
                            </button>
                            <button type="button" class="ilmuna-nav-drop-item" id="btnKueDownloadTokenPdf">
                                <iconify-icon icon="solar:key-square-bold" width="18" style="color: #10B981;"></iconify-icon>
                                <span>Download Daftar Token (PDF)</span>
                            </button>
                            <button type="button" class="ilmuna-nav-drop-item" id="btnOpenKueExambroSettings">
                                <iconify-icon icon="solar:shield-warning-bold" width="18" style="color: #D97706;"></iconify-icon>
                                <span>Keamanan Exam Browser</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="ilmuna-filter-bottomline">
                <select id="accessFilterJenis" class="ilmuna-select" title="Filter Jenis Instrumen">
                    <option value="all">Semua Jenis</option>
                    <option value="Kuesioner">Kuesioner</option>
                    <option value="Angket">Angket</option>
                    <option value="Survey">Survey</option>
                </select>

                <select id="accessFilterKelas" class="ilmuna-select" title="Filter Rombel Kelas">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($kelasList as $kl): ?>
                        <option value="<?= (int)$kl['id'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?> (<?= htmlspecialchars($kl['tahun_pelajaran']) ?>)</option>
                    <?php endforeach; ?>
                </select>

                <select id="accessSelectKuesioner" class="ilmuna-select" title="Filter Instrumen Kuesioner">
                    <option value="0">Semua Instrumen</option>
                </select>

                <select id="accessFilterPerPage" class="ilmuna-select" title="Jumlah baris per batch lazy load">
                    <option value="20" selected>20/Batch</option>
                    <option value="50">50/Batch</option>
                    <option value="100">100/Batch</option>
                </select>

                <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" id="btnAccessResetFilter" title="Reset Semua Filter">
                    <iconify-icon icon="solar:restart-bold"></iconify-icon>
                </button>
            </div>
        </div>

        <!-- MAIN DATA TABLE CARD (PERSIS ASSESSMENT-ACCESS.PHP) -->
        <div class="ilmuna-table-card">
            <div class="ilmuna-top-progress" id="accessTopProgress"><div class="ilmuna-top-progress__bar"></div></div>
            <div class="ilmuna-table-wrap">
                <table class="ilmuna-table" id="tableKueAccess">
                    <thead>
                        <tr>
                            <th style="width: 44px; text-align: center;">
                                <input type="checkbox" id="checkAllKueAccessRows" style="cursor: pointer; width: 16px; height: 16px;">
                            </th>
                            <th style="width: 50px; text-align: center;">No</th>
                            <th style="width: 150px;">No. Peserta</th>
                            <th style="min-width: 180px;">Siswa &amp; Rombel</th>
                            <th style="min-width: 250px;">Instrumen, Jenis &amp; Mapel</th>
                            <th style="width: 140px;">Username Login</th>
                            <th style="width: 130px;">Password / PIN</th>
                            <th style="width: 130px; text-align: center;">Token Sesi</th>
                            <th style="width: 130px; text-align: center;">Status Akses</th>
                            <th style="width: 150px; text-align: center;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="accessTableBody">
                        <?php for ($sk = 0; $sk < 5; $sk++): ?>
                        <tr class="ilmuna-skeleton-row">
                            <td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 16px; height: 16px;"></div></td>
                            <td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 22px;"></div></td>
                            <td><div class="ilmuna-skeleton-box" style="width: 110px;"></div></td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div class="ilmuna-skeleton-circle"></div>
                                    <div>
                                        <div class="ilmuna-skeleton-box" style="width: 140px; margin-bottom: 4px;"></div><br>
                                        <div class="ilmuna-skeleton-box" style="width: 90px; height: 10px;"></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="ilmuna-skeleton-box" style="width: 120px; margin-bottom: 4px;"></div><br>
                                <div class="ilmuna-skeleton-box" style="width: 80px; height: 10px;"></div>
                            </td>
                            <td><div class="ilmuna-skeleton-box" style="width: 85px;"></div></td>
                            <td><div class="ilmuna-skeleton-box" style="width: 75px;"></div></td>
                            <td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 65px;"></div></td>
                            <td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 90px;"></div></td>
                            <td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 95px;"></div></td>
                        </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>

            <!-- REAL-TIME LAZY LOAD FOOTER (APPEND INCREMENTAL TANPA RENDER ULANG) -->
            <div class="ilmuna-pagination-bar" id="accessLazyFooter">
                <div class="ilmuna-pagination-info" id="accessPaginationInfo">Memuat data tiket akses...</div>
                <div class="ilmuna-pagination-btns" id="accessLazyControls">
                    <span id="accessLazyStatus" style="font-size: 12px; color: #64748B; font-weight: 600;"></span>
                    <button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" id="btnAccessLoadMore" style="display: none;">
                        <iconify-icon icon="solar:double-alt-arrow-down-bold" width="15"></iconify-icon>
                        <span>Muat Lebih Banyak</span>
                    </button>
                </div>
            </div>
            <div id="accessLazySentinel" style="height: 2px; width: 100%;" aria-hidden="true"></div>
        </div>

        <!-- FLOATING BULK ACTIONS BAR (PERSIS ASSESSMENT-ACCESS.PHP) -->
        <div class="ilmuna-bulk-bar" id="kueBulkActionBar">
            <div class="ilmuna-bulk-bar__count">
                <span id="kueBulkSelectedCount">0</span> Tiket Terpilih
            </div>
            <div class="ilmuna-bulk-bar__actions">
                <button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" id="btnKueBulkSendEmail" style="background:#0D7A87; color:#FFFFFF;">
                    <iconify-icon icon="solar:letter-bold" width="16"></iconify-icon> Kirim Kartu ke Gmail
                </button>
                <button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" id="btnKueBulkUnfreeze">
                    <iconify-icon icon="solar:lock-unlocked-bold" width="16"></iconify-icon> Buka Kunci Terpilih
                </button>
                <button type="button" class="ilmuna-btn ilmuna-btn--sky ilmuna-btn--sm" id="btnKueBulkPrint">
                    <iconify-icon icon="solar:printer-bold" width="16"></iconify-icon> Cetak Kartu Terpilih
                </button>
                <button type="button" class="ilmuna-btn ilmuna-btn--danger ilmuna-btn--sm" id="btnKueBulkDelete">
                    <iconify-icon icon="solar:trash-bin-trash-bold" width="16"></iconify-icon> Hapus Terpilih
                </button>
                <button type="button" class="ilmuna-btn ilmuna-btn--outline ilmuna-btn--sm" id="btnKueBulkCancel">
                    Batal
                </button>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         TAB 4: REKAP HASIL, SKOR, PSIKOMETRIK & KALKULATOR N-GAIN SCORE
         ====================================================================== -->
    <section class="kue-tab-pane" id="pane-analytics">
        <div class="ilmuna-filter-box">
            <div class="ilmuna-filter-topline">
                <div class="ilmuna-pill-group" id="anaSubViewPills">
                    <button type="button" class="ilmuna-pill-btn is-active" data-sub="single">
                        <iconify-icon icon="solar:chart-square-bold" width="15"></iconify-icon>
                        <span>Analisis Instrumen</span>
                    </button>
                    <button type="button" class="ilmuna-pill-btn" data-sub="ngain">
                        <iconify-icon icon="solar:graph-up-bold" width="15"></iconify-icon>
                        <span>Kalkulator N-Gain Score (Pre vs Post)</span>
                    </button>
                </div>

                <div class="ilmuna-filter-actions" id="anaSingleActions">
                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnRefreshAnalytics">
                        <iconify-icon icon="solar:refresh-bold" width="16"></iconify-icon>
                        <span>Muat Analisis</span>
                    </button>
                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--gold" id="btnExportResultsXlsx">
                        <iconify-icon icon="solar:file-download-bold" width="16"></iconify-icon>
                        <span>Ekspor Excel (5 Sheet + SPSS)</span>
                    </button>
                </div>

                <div class="ilmuna-filter-actions" id="anaNgainActions" style="display:none;">
                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnCalcNGain">
                        <iconify-icon icon="solar:calculator-bold" width="16"></iconify-icon>
                        <span>Hitung N-Gain Score</span>
                    </button>
                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--gold" id="btnExportNGainXlsx">
                        <iconify-icon icon="solar:file-download-bold" width="16"></iconify-icon>
                        <span>Ekspor Excel N-Gain (.xlsx)</span>
                    </button>
                </div>
            </div>

            <div class="ilmuna-filter-bottomline" id="anaSingleFilters">
                <select id="anaFilterKelas" class="ilmuna-select">
                    <option value="0">-- Semua Kelas Target (Gabungan) --</option>
                    <?php foreach ($kelasList as $kl): ?>
                        <option value="<?= (int)$kl['id'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="anaSelectKuesioner" class="ilmuna-select" style="flex: 1 1 300px;">
                    <option value="0">-- Pilih Instrumen Kuesioner / Angket / Survei --</option>
                </select>
            </div>

            <div class="ilmuna-filter-bottomline" id="anaNgainFilters" style="display:none;">
                <div class="kue-ngain-grid" style="width:100%;">
                    <div class="kue-ngain-field">
                        <label for="ngainFilterKelas">Filter Rombel Kelas</label>
                        <select id="ngainFilterKelas" class="ilmuna-select">
                            <option value="0">-- Semua Kelas --</option>
                            <?php foreach ($kelasList as $kl): ?>
                                <option value="<?= (int)$kl['id'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="kue-ngain-field">
                        <label for="ngainSelectPre">Instrumen Pre-Test / Awal *</label>
                        <select id="ngainSelectPre" class="ilmuna-select">
                            <option value="0">-- Pilih Instrumen Pre-Test --</option>
                        </select>
                    </div>
                    <div class="kue-ngain-field">
                        <label for="ngainSelectPost">Instrumen Post-Test / Akhir *</label>
                        <select id="ngainSelectPost" class="ilmuna-select">
                            <option value="0">-- Pilih Instrumen Post-Test --</option>
                        </select>
                    </div>
                    <div class="kue-ngain-field">
                        <label for="ngainSkorMaks">Skor Maksimal Ideal (S_maks)</label>
                        <input type="number" id="ngainSkorMaks" class="kue-input" style="height:42px;" step="0.01" min="0" placeholder="Otomatis dari instrumen">
                    </div>
                    <div class="kue-ngain-field">
                        <label for="ngainBasis">Basis Perhitungan</label>
                        <select id="ngainBasis" class="ilmuna-select">
                            <option value="skor">Skor Mentah (Poin / S_maks)</option>
                            <option value="persen">Indeks Persentase (0 – 100%)</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div id="analyticsContainer">
            <div class="kue-card">
                <div class="kue-empty">
                    <iconify-icon icon="solar:chart-square-bold-duotone" width="48"></iconify-icon>
                    <div>Pilih instrumen kuesioner dan rombel kelas untuk menampilkan rekap skor anonim, indeks dimensi, Cronbach's Alpha, NPS, dan distribusi per butir.</div>
                </div>
            </div>
        </div>

        <div id="ngainContainer" style="display:none;">
            <div class="kue-card">
                <div class="kue-empty">
                    <iconify-icon icon="solar:graph-up-bold-duotone" width="48"></iconify-icon>
                    <div style="font-weight:700; color:#1D3B5E; margin-bottom:4px;">Kalkulator N-Gain Score (Hake, 1999)</div>
                    <div style="font-size:12.5px;">Pilih instrumen <strong>Pre-Test</strong> dan <strong>Post-Test</strong> di atas, tentukan <strong>Skor Maksimal Ideal (S_maks)</strong>, lalu klik <strong>Hitung N-Gain Score</strong>.</div>
                </div>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         TAB 5: PANDUAN LENGKAP 19 SKALA, REVERSE SCORING & PEDOMAN SKOR
         ====================================================================== -->
    <section class="kue-tab-pane" id="pane-panduan">
        <div class="ilmuna-filter-box">
            <div class="ilmuna-filter-topline">
                <div class="ilmuna-search-wrap">
                    <iconify-icon icon="solar:magnifer-bold"></iconify-icon>
                    <input type="text" id="guideSearch" class="ilmuna-search-input" placeholder="Cari skala (Likert, Guttman, Semantic, NPS, Stapel, Thurstone, Bogardus, Ranking...)" autocomplete="off">
                </div>
                <div class="ilmuna-filter-actions">
                    <a class="ilmuna-nav-btn ilmuna-nav-btn--primary" href="<?= BASE_URL ?>/dashboard/admin/kuesioner-templates?action=download_panduan_docx">
                        <iconify-icon icon="solar:book-bookmark-bold" width="16"></iconify-icon>
                        <span>Unduh Buku Panduan Skor (.docx)</span>
                    </a>
                    <a class="ilmuna-nav-btn ilmuna-nav-btn--gold" href="<?= BASE_URL ?>/dashboard/admin/kuesioner-templates?action=download_template_docx&scale=all">
                        <iconify-icon icon="solar:document-text-bold" width="16"></iconify-icon>
                        <span>Template Word 19 Skala (.docx)</span>
                    </a>
                    <a class="ilmuna-nav-btn ilmuna-nav-btn--ghost" href="<?= BASE_URL ?>/dashboard/admin/kuesioner-templates?action=download_template_xlsx&scale=all">
                        <iconify-icon icon="solar:file-download-bold" width="16"></iconify-icon>
                        <span>Template Excel (.xlsx)</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Tabel Kriteria Interpretasi Skor Standar & Rumus Kunci -->
        <div class="kue-card">
            <div class="kue-card-head">
                <div class="kue-card-title">
                    <iconify-icon icon="solar:diploma-verified-bold" width="18" style="color:#0D7A87;"></iconify-icon>
                    <span>Pedoman Interpretasi Skor (Indeks 0–100%), Reverse Scoring, NPS &amp; Cronbach's Alpha</span>
                </div>
                <span class="kue-badge kue-badge--gold">Standar Sugiyono / Arikunto / Osgood / Likert</span>
            </div>
            <div class="kue-table-wrap">
                <table class="kue-table">
                    <thead>
                        <tr>
                            <th>Rentang Indeks (%)</th>
                            <th>Kategori 5 Tingkat (Default)</th>
                            <th>Kategori 4 Tingkat (Alternatif)</th>
                            <th>Rekomendasi &amp; Tindak Lanjut</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $b5 = getDefaultInterpretationBands('5_level');
                        $b4 = getDefaultInterpretationBands('4_level');
                        foreach ($b5 as $i => $b):
                            $alt = $b4[$i] ?? null;
                        ?>
                        <tr>
                            <td><span class="kue-mono"><?= htmlspecialchars("{$b['min']}% – {$b['max']}%") ?></span></td>
                            <td><span class="kue-badge" style="background: <?= htmlspecialchars($b['warna']) ?>1A; color: <?= htmlspecialchars($b['warna']) ?>;"><?= htmlspecialchars($b['label']) ?></span></td>
                            <td><?= $alt ? htmlspecialchars("{$alt['min']}-{$alt['max']}%: {$alt['label']}") : '-' ?></td>
                            <td style="color:#475569;"><?= htmlspecialchars($b['deskripsi']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="kue-summary-strip">
                <div class="kue-metric-tile">
                    <div class="kue-metric-label">Reverse Scoring (Unfavorable)</div>
                    <div class="kue-metric-val" style="font-size:15px;">Skor = (Maks + Min) − Asli</div>
                    <div class="kue-metric-sub">Otomatis membalik skor item negatif (mis. Likert 5: SS=1, S=2, N=3, TS=4, STS=5).</div>
                </div>
                <div class="kue-metric-tile">
                    <div class="kue-metric-label">Indeks Persentase (%)</div>
                    <div class="kue-metric-val" style="font-size:15px;">(Σ Skor / Skor Maks) × 100%</div>
                    <div class="kue-metric-sub">Skala Stapel (-5..+5) otomatis dinormalisasi: ((Skor + 5) / 10) × 100%.</div>
                </div>
                <div class="kue-metric-tile">
                    <div class="kue-metric-label">Net Promoter Score (NPS)</div>
                    <div class="kue-metric-val" style="font-size:15px;">%Promoters − %Detractors</div>
                    <div class="kue-metric-sub">Promoters (9–10), Passives (7–8), Detractors (0–6). Rentang -100 s.d. +100.</div>
                </div>
                <div class="kue-metric-tile">
                    <div class="kue-metric-label">Cronbach's Alpha (α)</div>
                    <div class="kue-metric-val" style="font-size:15px;">≥ 0.70 Reliabel</div>
                    <div class="kue-metric-sub">≥0.90 Sangat Reliabel | ≥0.80 Tinggi | ≥0.70 Diterima | &lt;0.60 Revisi Butir.</div>
                </div>
            </div>
        </div>

        <!-- Pedoman Perhitungan N-Gain Score (Hake, 1999) -->
        <div class="kue-card">
            <div class="kue-card-head">
                <div class="kue-card-title">
                    <iconify-icon icon="solar:graph-up-bold" width="18" style="color:#0D7A87;"></iconify-icon>
                    <span>Pedoman Perhitungan Normalized Gain (N-Gain Score — Hake, 1999)</span>
                </div>
                <span class="kue-badge kue-badge--teal">Pre-Test vs Post-Test</span>
            </div>
            <div class="kue-ngain-formula-box">
                <div>
                    <strong>Rumus N-Gain:</strong>
                    <span class="kue-mono" style="margin-left:6px;">g = (S_post − S_pre) / (S_maks − S_pre)</span>
                    <span class="kue-mono" style="margin-left:6px;">N-Gain (%) = g × 100%</span>
                </div>
                <div style="font-size:12px; color:#475569;">
                    <strong>S_maks</strong> = Skor Maksimal Ideal yang ditentukan pada master instrumen (otomatis Σ skor maks butir jika kosong).
                </div>
            </div>
            <div class="kue-table-wrap">
                <table class="kue-table">
                    <thead>
                        <tr>
                            <th>Rentang Nilai g (Hake)</th>
                            <th>Kategori N-Gain</th>
                            <th>Rentang N-Gain (%)</th>
                            <th>Tafsiran Efektivitas (Hake)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><span class="kue-mono">g ≥ 0,70</span></td>
                            <td><span class="kue-badge kue-badge--emerald">Tinggi</span></td>
                            <td><span class="kue-mono">&gt; 76%</span></td>
                            <td><span class="kue-badge kue-badge--emerald">Efektif</span></td>
                        </tr>
                        <tr>
                            <td><span class="kue-mono">0,30 ≤ g &lt; 0,70</span></td>
                            <td><span class="kue-badge kue-badge--gold">Sedang</span></td>
                            <td><span class="kue-mono">56% – 75%</span></td>
                            <td><span class="kue-badge kue-badge--teal">Cukup Efektif</span></td>
                        </tr>
                        <tr>
                            <td><span class="kue-mono">g &lt; 0,30</span></td>
                            <td><span class="kue-badge kue-badge--rose">Rendah</span></td>
                            <td><span class="kue-mono">40% – 55%</span></td>
                            <td><span class="kue-badge kue-badge--gold">Kurang Efektif</span></td>
                        </tr>
                        <tr>
                            <td><span class="kue-mono">g &lt; 0</span></td>
                            <td><span class="kue-badge kue-badge--rose">Penurunan</span></td>
                            <td><span class="kue-mono">&lt; 40%</span></td>
                            <td><span class="kue-badge kue-badge--rose">Tidak Efektif</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Grid 19 Skala Lengkap -->
        <div class="kue-scale-grid" id="guideScaleGrid">
            <?php foreach ($scaleCatalog as $sk => $sc): ?>
            <div class="kue-scale-card" data-search="<?= htmlspecialchars(strtolower($sc['key'] . ' ' . $sc['name'] . ' ' . $sc['category'] . ' ' . $sc['description'] . ' ' . $sc['use_case'])) ?>">
                <div class="kue-scale-card-head">
                    <div>
                        <div class="kue-scale-title"><?= htmlspecialchars($sc['name']) ?></div>
                        <div style="margin-top:4px; display:flex; gap:6px; flex-wrap:wrap;">
                            <span class="kue-mono"><?= htmlspecialchars($sc['key']) ?></span>
                            <span class="kue-badge" style="background: <?= htmlspecialchars($sc['badge_color']) ?>1A; color: <?= htmlspecialchars($sc['badge_color']) ?>;"><?= htmlspecialchars($sc['category']) ?></span>
                            <?php if (!empty($sc['supports_reverse'])): ?>
                                <span class="kue-badge kue-badge--rose">Reverse Auto</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <a class="kue-icon-btn" title="Unduh Template Word Skala Ini" href="<?= BASE_URL ?>/dashboard/admin/kuesioner-templates?action=download_template_docx&scale=<?= urlencode($sk) ?>">
                        <iconify-icon icon="solar:download-minimalistic-bold" width="16"></iconify-icon>
                    </a>
                </div>
                <div class="kue-scale-desc"><?= htmlspecialchars($sc['description']) ?></div>
                <?php if (!empty($sc['options'])): ?>
                <div class="kue-opt-strip">
                    <?php foreach ($sc['options'] as $op): ?>
                        <span class="kue-opt-pill">
                            <strong><?= htmlspecialchars($op['kode']) ?></strong>
                            <span><?= htmlspecialchars($op['label']) ?></span>
                            <?php if ($sc['scorable']): ?>
                                <span class="kue-opt-score" title="Positif (+) / Negatif (-)"><?= htmlspecialchars($op['skor_pos']) ?><?= $sc['supports_reverse'] ? '/' . $op['skor_neg'] : '' ?></span>
                            <?php endif; ?>
                        </span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <div class="kue-scale-formula">
                    <strong>Rumus &amp; Skor:</strong> <?= htmlspecialchars($sc['formula']) ?>
                </div>
                <div style="font-size:11.5px; color:#64748B;">
                    <strong>Cocok untuk:</strong> <?= htmlspecialchars($sc['use_case']) ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

</div>

<!-- ==========================================================================
     MODAL 1: TAMBAH / EDIT MASTER KUESIONER, ANGKET & SURVEI
     ========================================================================== -->
<div class="ilm-modal-backdrop" id="modalKuesioner">
    <div class="ilm-modal-dialog" style="max-width: 780px;">
        <div class="ilm-modal-ornament-tl"></div>
        <div class="ilm-modal-ornament-tr"></div>
        <div class="ilm-modal-gunungan"></div>
        <form id="formKuesioner">
            <input type="hidden" name="id" id="kueId" value="0">
            <div class="ilm-modal-header">
                <div class="ilm-modal-header__brand">
                    <div class="ilm-modal-header__icon"><iconify-icon icon="solar:clipboard-check-bold"></iconify-icon></div>
                    <div>
                        <h3 class="ilm-modal-header__title" id="modalKueTitle">Buat Instrumen Kuesioner / Angket / Survei</h3>
                        <p class="ilm-modal-header__subtitle">Atur jenis instrumen, multi-skala pengukuran, target kelas, skor maksimal (N-Gain), &amp; jadwal.</p>
                    </div>
                </div>
                <button type="button" class="ilm-modal-header__close" data-close-modal="modalKuesioner"><iconify-icon icon="solar:close-circle-bold"></iconify-icon></button>
            </div>
            <div class="ilm-modal-body">
                <div class="kue-form-grid">
                    <div class="kue-form-group">
                        <label class="kue-form-label">Jenis Instrumen *</label>
                        <select name="jenis_instrumen" id="kueJenis" class="kue-input" required>
                            <option value="Kuesioner">Kuesioner (Instrumen Skala Terstruktur)</option>
                            <option value="Angket">Angket (Minat, Motivasi, Profil Siswa)</option>
                            <option value="Survey">Survey (Kepuasan, NPS, Evaluasi Layanan)</option>
                        </select>
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Status Publikasi</label>
                        <select name="status" id="kueStatus" class="kue-input">
                            <option value="Aktif">Aktif (Terbuka untuk Diisi via APK Exam)</option>
                            <option value="Draft">Draft (Disembunyikan)</option>
                            <option value="Ditutup">Ditutup</option>
                            <option value="Arsip">Arsip</option>
                        </select>
                    </div>
                    <div class="kue-form-group full">
                        <label class="kue-form-label">Judul Kuesioner / Angket / Survei *</label>
                        <input type="text" name="judul" id="kueJudul" class="kue-input" placeholder="Contoh: Survei Kepuasan Pembelajaran PAI Semester Ganjil" required>
                    </div>
                    <div class="kue-form-group full">
                        <div class="kue-scale-picker-head">
                            <label class="kue-form-label" style="margin:0;">Skala Pengukuran — 1 Instrumen Bisa Lebih dari 1 Skala (Centang Semua yang Dipakai) *</label>
                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                <span class="kue-badge kue-badge--teal" id="kueSkalaCountBadge">1 Skala Dipilih</span>
                                <input type="text" id="kueSkalaSearch" class="kue-scale-search-mini" placeholder="Cari skala..." autocomplete="off">
                            </div>
                        </div>
                        <div class="kue-selected-scales-strip" id="kueSelectedScalesStrip"></div>
                        <div class="kue-scale-checklist" id="kueSkalaChecklist">
                            <?php foreach ($scaleCatalog as $sk => $sv): ?>
                            <label class="kue-scale-check-item" data-scale-search="<?= htmlspecialchars(strtolower($sk . ' ' . $sv['name'] . ' ' . $sv['category'])) ?>">
                                <input type="checkbox" name="skala_pengukuran[]" value="<?= htmlspecialchars($sk) ?>" <?= $sk === 'likert_5' ? 'checked' : '' ?>>
                                <span class="kue-scale-check-meta">
                                    <span class="kue-scale-check-name"><?= htmlspecialchars($sv['name']) ?></span>
                                    <span class="kue-scale-check-cat"><?= htmlspecialchars($sv['category']) ?></span>
                                </span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="kue-form-group full">
                        <label class="kue-form-label">Target Rombel Kelas (Pilih 1 atau Lebih Kelas) *</label>
                        <div class="kue-kelas-checklist" id="kueKelasChecklist">
                            <?php foreach ($kelasList as $kl): ?>
                            <label class="kue-check-pill">
                                <input type="checkbox" name="kelas_ids[]" value="<?= (int)$kl['id'] ?>">
                                <span><?= htmlspecialchars($kl['nama_kelas']) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Skor Maksimal Ideal (S_maks untuk N-Gain Score)</label>
                        <input type="number" step="0.01" min="0" name="skor_maksimal_ngain" id="kueSkorMaksNGain" class="kue-input" placeholder="Kosong = otomatis Σ skor maks butir (mis. 100)">
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Tahap Pengukuran (Pre / Post N-Gain)</label>
                        <select name="tahap_pengukuran" id="kueTahap" class="kue-input">
                            <option value="Umum / Tunggal">Umum / Tunggal</option>
                            <option value="Pre-Test / Awal">Pre-Test / Awal (Pengukuran Awal)</option>
                            <option value="Post-Test / Akhir">Post-Test / Akhir (Pengukuran Akhir)</option>
                        </select>
                    </div>
                    <div class="kue-form-group full" id="wrapKuePretest" style="display:none;">
                        <label class="kue-form-label">Pasangan Instrumen Pre-Test (Untuk Perhitungan N-Gain Otomatis)</label>
                        <select name="id_kuesioner_pretest" id="kuePretestSelect" class="kue-input">
                            <option value="0">-- Pilih Instrumen Pre-Test Pasangan (Opsional) --</option>
                        </select>
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Mata Pelajaran Terkait (Opsional)</label>
                        <select name="id_mata_pelajaran" id="kueMapel" class="kue-input">
                            <option value="">-- Umum / Lintas Mata Pelajaran --</option>
                            <?php foreach ($mapelList as $mp): ?>
                                <option value="<?= (int)$mp['id'] ?>"><?= htmlspecialchars($mp['nama_mata_pelajaran']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Durasi Pengisian (Menit, 0 = Fleksibel)</label>
                        <input type="number" name="durasi_menit" id="kueDurasi" class="kue-input" value="30" min="0" max="600">
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Tanggal Mulai (Opsional)</label>
                        <input type="date" name="tanggal_mulai" id="kueTglMulai" class="kue-input">
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Tanggal Selesai (Opsional)</label>
                        <input type="date" name="tanggal_selesai" id="kueTglSelesai" class="kue-input">
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Token Sesi Wajib (APK Exam Browser)</label>
                        <input type="text" name="token_sesi" id="kueToken" class="kue-input" placeholder="Otomatis 6 karakter acak jika kosong" maxlength="20" style="text-transform:uppercase;">
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Tahun Pelajaran &amp; Semester</label>
                        <div style="display:flex; gap:8px;">
                            <input type="text" name="tahun_pelajaran" id="kueTahun" class="kue-input" value="2026/2027">
                            <select name="semester" id="kueSemester" class="kue-input">
                                <option value="Ganjil">Ganjil</option>
                                <option value="Genap">Genap</option>
                            </select>
                        </div>
                    </div>
                    <div class="kue-form-group full">
                        <label class="kue-form-label">Tujuan &amp; Deskripsi Instrumen</label>
                        <textarea name="tujuan_instrumen" id="kueTujuan" class="kue-textarea" placeholder="Jelaskan tujuan kuesioner/angket/survei ini..."></textarea>
                    </div>
                    <div class="kue-form-group full">
                        <label class="kue-form-label">Petunjuk Pengisian bagi Siswa</label>
                        <textarea name="petunjuk_pengisian" id="kuePetunjuk" class="kue-textarea" placeholder="Jawablah setiap pernyataan dengan jujur sesuai pengalaman Anda. Tidak ada jawaban benar atau salah."></textarea>
                    </div>
                </div>
            </div>
            <div class="ilm-modal-footer">
                <button type="button" class="ilm-modal-btn ilm-modal-btn--secondary" data-close-modal="modalKuesioner">Batal</button>
                <button type="submit" class="ilm-modal-btn ilm-modal-btn--primary" id="btnSubmitKuesioner">
                    <iconify-icon icon="solar:disk-bold" width="18"></iconify-icon>
                    <span>Simpan Instrumen</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL 2: TAMBAH / EDIT BUTIR PERNYATAAN & SKALA
     ========================================================================== -->
<div class="ilm-modal-backdrop" id="modalItem">
    <div class="ilm-modal-dialog" style="max-width: 740px;">
        <div class="ilm-modal-ornament-tl"></div>
        <div class="ilm-modal-ornament-tr"></div>
        <div class="ilm-modal-gunungan"></div>
        <form id="formItem">
            <input type="hidden" name="id" id="itemId" value="0">
            <input type="hidden" name="id_kuesioner" id="itemKuesionerId" value="0">
            <div class="ilm-modal-header">
                <div class="ilm-modal-header__brand">
                    <div class="ilm-modal-header__icon"><iconify-icon icon="solar:list-check-bold"></iconify-icon></div>
                    <div>
                        <h3 class="ilm-modal-header__title" id="modalItemTitle">Tambah Butir Pernyataan</h3>
                        <p class="ilm-modal-header__subtitle">Pilih skala dari 19 jenis pengukuran &amp; arah pernyataan (Reverse Scoring otomatis).</p>
                    </div>
                </div>
                <button type="button" class="ilm-modal-header__close" data-close-modal="modalItem"><iconify-icon icon="solar:close-circle-bold"></iconify-icon></button>
            </div>
            <div class="ilm-modal-body">
                <div class="kue-form-grid">
                    <div class="kue-form-group">
                        <label class="kue-form-label">Aspek / Dimensi Variabel *</label>
                        <input type="text" name="aspek_dimensi" id="itemAspek" class="kue-input" placeholder="Mis. Motivasi Intrinsik / Kualitas Media" value="Umum" required>
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Kode Indikator (Opsional)</label>
                        <input type="text" name="kode_indikator" id="itemKode" class="kue-input" placeholder="Mis. D1-01">
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Tipe Skala Butir Ini *</label>
                        <select name="tipe_skala" id="itemSkala" class="kue-input" required>
                            <?php foreach ($scaleCatalog as $sk => $sv): ?>
                                <option value="<?= htmlspecialchars($sk) ?>"><?= htmlspecialchars($sv['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Arah Pernyataan (Scoring Polarity)</label>
                        <select name="arah_pernyataan" id="itemArah" class="kue-input">
                            <option value="Favorable">Favorable / Positif (+) — Skor Normal</option>
                            <option value="Unfavorable">Unfavorable / Negatif (-) — Reverse Scoring Otomatis</option>
                            <option value="Netral">Netral — Non-Skoring (Demografi / Kualitatif)</option>
                        </select>
                    </div>
                    <div class="kue-form-group full">
                        <label class="kue-form-label">Teks Pernyataan / Pertanyaan *</label>
                        <textarea name="teks_pernyataan" id="itemTeks" class="kue-textarea" placeholder="Tuliskan pernyataan atau pertanyaan secara jelas..." required></textarea>
                    </div>
                    <div class="kue-form-group" id="wrapLabelKiri" style="display:none;">
                        <label class="kue-form-label">Label Kutub Kiri (Skor Rendah)</label>
                        <input type="text" name="label_kiri" id="itemLabelKiri" class="kue-input" placeholder="Contoh: Membosankan / Sulit">
                    </div>
                    <div class="kue-form-group" id="wrapLabelKanan" style="display:none;">
                        <label class="kue-form-label">Label Kutub Kanan (Skor Tinggi)</label>
                        <input type="text" name="label_kanan" id="itemLabelKanan" class="kue-input" placeholder="Contoh: Menyenangkan / Sangat Mudah">
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label" id="lblItemBobot">Bobot / Nilai Skala Ahli (Thurstone 1–11)</label>
                        <input type="number" step="0.1" name="bobot_item" id="itemBobot" class="kue-input" value="1">
                    </div>
                    <div class="kue-form-group">
                        <label class="kue-form-label">Link Video Stimulus YouTube (Opsional)</label>
                        <input type="url" name="link_video" id="itemVideo" class="kue-input" placeholder="https://www.youtube.com/watch?v=...">
                    </div>
                    <div class="kue-form-group full" id="wrapCustomOptions" style="display:none;">
                        <label class="kue-form-label">Daftar Opsi Pilihan Kustom (Satu baris = satu opsi; atau format <code>Label=Skor</code>)</label>
                        <textarea id="itemCustomOptionsText" class="kue-textarea" style="min-height:105px;" placeholder="Pilihan 1&#10;Pilihan 2&#10;Pilihan 3&#10;Pilihan 4"></textarea>
                    </div>
                    <div class="kue-form-group full">
                        <label class="kue-form-label">Preview Opsi &amp; Bobot Skor Otomatis</label>
                        <div id="itemScalePreview" class="kue-opt-strip" style="padding:10px; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:11px;"></div>
                    </div>
                </div>
            </div>
            <div class="ilm-modal-footer">
                <button type="button" class="ilm-modal-btn ilm-modal-btn--secondary" data-close-modal="modalItem">Batal</button>
                <button type="submit" class="ilm-modal-btn ilm-modal-btn--primary">
                    <iconify-icon icon="solar:disk-bold" width="18"></iconify-icon>
                    <span>Simpan Butir</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL 3: IMPORT TEMPLATE SOAL (.DOCX / .XLSX)
     ========================================================================== -->
<div class="ilm-modal-backdrop" id="modalImport">
    <div class="ilm-modal-dialog" style="max-width: 580px;">
        <div class="ilm-modal-ornament-tl"></div>
        <div class="ilm-modal-ornament-tr"></div>
        <div class="ilm-modal-gunungan"></div>
        <form id="formImport" enctype="multipart/form-data">
            <div class="ilm-modal-header">
                <div class="ilm-modal-header__brand">
                    <div class="ilm-modal-header__icon"><iconify-icon icon="solar:cloud-upload-bold"></iconify-icon></div>
                    <div>
                        <h3 class="ilm-modal-header__title">Import Butir Kuesioner (DOCX / XLSX)</h3>
                        <p class="ilm-modal-header__subtitle">Unggah berkas template resmi Word (.docx) atau Excel (.xlsx) untuk impor massal.</p>
                    </div>
                </div>
                <button type="button" class="ilm-modal-header__close" data-close-modal="modalImport"><iconify-icon icon="solar:close-circle-bold"></iconify-icon></button>
            </div>
            <div class="ilm-modal-body">
                <div class="kue-form-group">
                    <label class="kue-form-label">Pilih Berkas Template (.docx atau .xlsx) *</label>
                    <input type="file" name="file_import" id="fileImportInput" accept=".docx,.xlsx" class="kue-input" required>
                </div>
                <label class="kue-check-pill" style="margin-bottom:12px;">
                    <input type="checkbox" name="replace_existing" id="importReplaceChk" value="1">
                    <span>Timpa (hapus) seluruh butir pernyataan lama pada instrumen ini sebelum import</span>
                </label>
                <div id="importResultLog" style="display:none; max-height:180px; overflow:auto; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:10px; padding:10px; font-size:12px;"></div>
            </div>
            <div class="ilm-modal-footer">
                <button type="button" class="ilm-modal-btn ilm-modal-btn--secondary" data-close-modal="modalImport">Tutup</button>
                <button type="submit" class="ilm-modal-btn ilm-modal-btn--primary" id="btnSubmitImport">
                    <iconify-icon icon="solar:cloud-upload-bold" width="18"></iconify-icon>
                    <span>Mulai Import</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL 4: DETAIL JAWABAN & SKOR PER RESPONDEN
     ========================================================================== -->
<div class="ilm-modal-backdrop" id="modalRespondenDetail">
    <div class="ilm-modal-dialog" style="max-width: 820px;">
        <div class="ilm-modal-ornament-tl"></div>
        <div class="ilm-modal-ornament-tr"></div>
        <div class="ilm-modal-gunungan"></div>
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon"><iconify-icon icon="solar:user-check-rounded-bold"></iconify-icon></div>
                <div>
                    <h3 class="ilm-modal-header__title" id="detRespTitle">Detail Jawaban Responden</h3>
                    <p class="ilm-modal-header__subtitle" id="detRespSubtitle">-</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-header__close" data-close-modal="modalRespondenDetail"><iconify-icon icon="solar:close-circle-bold"></iconify-icon></button>
        </div>
        <div class="ilm-modal-body" id="detRespBody">Memuat...</div>
        <div class="ilm-modal-footer">
            <button type="button" class="ilm-modal-btn ilm-modal-btn--secondary" data-close-modal="modalRespondenDetail">Tutup</button>
        </div>
    </div>
</div>

<!-- ==========================================================================
     MODAL 5: GENERATE AKSES MASSAL KUESIONER (PERSIS ASSESSMENT-ACCESS.PHP)
     ========================================================================== -->
<div class="ilmuna-assess-modal" id="modalKueGenerateMassal">
    <div class="ilmuna-assess-modal__backdrop" data-close-access-modal="modalKueGenerateMassal"></div>
    <div class="ilmuna-assess-modal__dialog" style="max-width: 580px;">
        <div class="ilmuna-assess-modal__head" style="background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 100%);">
            <h3>
                <iconify-icon icon="solar:magic-stick-3-bold" width="22" style="color: #F59E0B;"></iconify-icon>
                <span>Generate Tiket &amp; Akses Kuesioner Rombel</span>
            </h3>
            <button type="button" class="ilmuna-assess-modal__close" data-close-access-modal="modalKueGenerateMassal">
                <iconify-icon icon="solar:close-square-bold" width="20"></iconify-icon>
            </button>
        </div>
        <form id="formKueGenerateMassal" onsubmit="return false;" style="display: flex; flex-direction: column; flex: 1; min-height: 0;">
            <div class="ilmuna-assess-modal__body">
                <p style="margin: 0 0 14px; font-size: 13px; color: #64748B; line-height: 1.5;">
                    Sistem akan membuatkan Nomor Peserta, Username, dan Password/PIN unik bagi seluruh siswa di rombel sasaran instrumen kuesioner/angket/survei.
                </p>

                <div class="ilmuna-form-field">
                    <label>Pilih Instrumen Kuesioner / Angket / Survei <span class="req">*</span></label>
                    <select id="kueGenIdSelect" class="ilmuna-input">
                        <option value="">Memuat daftar instrumen...</option>
                    </select>
                </div>

                <div class="ilmuna-form-field">
                    <label>Filter Rombel / Kelas Sasaran</label>
                    <select id="kueGenKelasSelect" class="ilmuna-input">
                        <option value="0">Otomatis Seluruh Rombel Terdaftar pada Instrumen</option>
                        <?php foreach ($kelasList as $kl): ?>
                            <option value="<?= (int)$kl['id'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?> (<?= htmlspecialchars($kl['tahun_pelajaran']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <div id="kueGenAutoKelasBox" style="margin-top: 8px; background: #F8FAFC; border: 1px solid #CBD5E1; border-radius: 8px; padding: 9px 12px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                        <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                            <iconify-icon icon="solar:users-group-two-rounded-bold" width="18" style="color: #0D7A87; flex-shrink: 0;"></iconify-icon>
                            <span id="kueGenDisplayKelas" style="font-size: 12.5px; font-weight: 700; color: #1E293B; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">Pilih instrumen di atas</span>
                        </div>
                        <span class="ilmuna-badge ilmuna-badge--teal" style="font-size: 10.5px; flex-shrink: 0;">
                            <iconify-icon icon="solar:check-circle-bold" width="12"></iconify-icon> Wajib APK Exam
                        </span>
                    </div>
                </div>

                <div class="ilmuna-form-row">
                    <div class="ilmuna-form-field">
                        <label>Formula Username</label>
                        <select id="kueGenUserOption" class="ilmuna-input">
                            <option value="nis" selected>Nomor Induk Siswa (NIS)</option>
                            <option value="custom">Format [kue/ang/srv]_[nama]_[3digit]</option>
                            <option value="nisn">Nomor Induk Siswa Nasional (NISN)</option>
                        </select>
                    </div>
                    <div class="ilmuna-form-field">
                        <label>Formula Password / PIN</label>
                        <select id="kueGenPassOption" class="ilmuna-input">
                            <option value="pin6" selected>PIN 6 Angka Acak Unik (CBT Resmi)</option>
                            <option value="prefix_nisn">Prefix + 4 Digit Akhir NISN</option>
                            <option value="nis">Sama dengan NIS Siswa</option>
                        </select>
                    </div>
                </div>

                <div class="ilmuna-form-field" style="margin-bottom: 0;">
                    <label id="kueLabelGenToken">Token Sesi Kuesioner (Wajib)</label>
                    <div style="display: flex; gap: 8px;">
                        <input type="text" id="kueGenTokenSesi" class="ilmuna-input" placeholder="Otomatis ditentukan sistem" style="text-transform: uppercase; font-family: monospace; font-weight: 700;">
                        <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" id="btnKueGenRandomToken" title="Generate Token Acak 6 Karakter">
                            <iconify-icon icon="solar:refresh-bold"></iconify-icon> Acak
                        </button>
                    </div>
                    <small style="color: #94A3B8; font-size: 11px; margin-top: 4px; display: block;">Token sesi tidak dicetak pada kartu peserta fisik maupun email demi keamanan APK Exam Browser.</small>
                </div>
            </div>
            <div class="ilmuna-assess-modal__foot">
                <button type="button" class="ilmuna-btn ilmuna-btn--ghost" data-close-access-modal="modalKueGenerateMassal">Batal</button>
                <button type="button" class="ilmuna-btn ilmuna-btn--gold" id="btnKueSubmitGenerate">
                    <iconify-icon icon="solar:check-circle-bold" width="16"></iconify-icon>
                    Generate Akses Sekarang
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL 6: UPDATE TOKEN SESI MASSAL (PERSIS ASSESSMENT-ACCESS.PHP)
     ========================================================================== -->
<div class="ilmuna-assess-modal" id="modalKueUpdateToken">
    <div class="ilmuna-assess-modal__backdrop" data-close-access-modal="modalKueUpdateToken"></div>
    <div class="ilmuna-assess-modal__dialog" style="max-width: 520px;">
        <div class="ilmuna-assess-modal__head" style="background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 100%);">
            <h3>
                <iconify-icon icon="solar:shield-keyhole-bold" width="22" style="color: #52B2DC;"></iconify-icon>
                <span>Perbarui Token Sesi Massal</span>
            </h3>
            <button type="button" class="ilmuna-assess-modal__close" data-close-access-modal="modalKueUpdateToken">
                <iconify-icon icon="solar:close-square-bold" width="20"></iconify-icon>
            </button>
        </div>
        <form onsubmit="return false;" style="display: flex; flex-direction: column; flex: 1; min-height: 0;">
            <div class="ilmuna-assess-modal__body">
                <p style="margin: 0 0 14px; font-size: 13px; color: #64748B;">
                    Ganti atau pasang token sesi dinamis baru untuk seluruh siswa peserta instrumen kuesioner secara serentak.
                </p>

                <div class="ilmuna-form-field">
                    <label>Pilih Instrumen Target <span class="req">*</span></label>
                    <select id="kueTokenTargetSelect" class="ilmuna-input">
                        <option value="">Memuat daftar instrumen...</option>
                    </select>
                </div>

                <div class="ilmuna-form-field" style="margin-bottom: 14px;">
                    <div style="font-size: 12px; color: #0D7A87; background: #F0FDFA; padding: 10px 12px; border-radius: 8px; border: 1px solid #99F6E4; line-height: 1.5;">
                        <strong>Aturan Token Kuesioner:</strong> Token sesi wajib aktif pada setiap instrumen dan diterapkan serentak ke seluruh rombel peserta instrumen ini.
                    </div>
                </div>

                <div class="ilmuna-form-field" style="margin-bottom: 0;">
                    <label>Token Sesi Baru</label>
                    <div style="display: flex; gap: 8px;">
                        <input type="text" id="kueTokenInputBaru" class="ilmuna-input" placeholder="Ketik token atau klik acak" style="text-transform: uppercase; font-family: monospace; font-weight: 700;">
                        <button type="button" class="ilmuna-btn ilmuna-btn--light-outline" id="btnKueAcakTokenMassal">
                            <iconify-icon icon="solar:refresh-bold"></iconify-icon> Acak
                        </button>
                    </div>
                </div>
            </div>
            <div class="ilmuna-assess-modal__foot" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                <button type="button" class="ilmuna-btn ilmuna-btn--ghost" id="btnKueDownloadTokenFromModal" style="color: #0D7A87; border-color: #99F6E4; background: #F0FDFA;">
                    <iconify-icon icon="solar:download-square-bold" width="16"></iconify-icon>
                    <span>Download PDF Token</span>
                </button>
                <div style="display: flex; gap: 8px;">
                    <button type="button" class="ilmuna-btn ilmuna-btn--ghost" data-close-access-modal="modalKueUpdateToken">Batal</button>
                    <button type="button" class="ilmuna-btn ilmuna-btn--teal" id="btnKueSaveUpdateToken">
                        <iconify-icon icon="solar:check-circle-bold" width="16"></iconify-icon>
                        Simpan &amp; Terapkan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL 7: PRATINJAU & CETAK KARTU PESERTA (PERSIS ASSESSMENT-ACCESS.PHP)
     ========================================================================== -->
<div class="ilmuna-assess-modal" id="modalKuePrintCards">
    <div class="ilmuna-assess-modal__backdrop" data-close-access-modal="modalKuePrintCards"></div>
    <div class="ilmuna-assess-modal__dialog ilmuna-assess-modal__dialog--lg">
        <div class="ilmuna-assess-modal__head" style="background: linear-gradient(135deg, #0284C7 0%, #0369A1 100%);">
            <h3>
                <iconify-icon icon="solar:printer-bold" width="22"></iconify-icon>
                <span>Pratinjau Kartu Peserta Kuesioner Siswa</span>
            </h3>
            <button type="button" class="ilmuna-assess-modal__close" data-close-access-modal="modalKuePrintCards">
                <iconify-icon icon="solar:close-square-bold" width="20"></iconify-icon>
            </button>
        </div>
        <div class="ilmuna-assess-modal__body" style="background: #F8FAFC; max-height: 70vh;">
            <div style="background: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 12px; padding: 12px 16px; margin-bottom: 16px; font-size: 12.5px; color: #1E40AF; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                <div>
                    <strong>Petunjuk Cetak:</strong> Kartu ditata 2 kolom per halaman A4. Token Sesi tidak dicantumkan pada kartu demi keamanan APK Exam Browser.
                </div>
                <button type="button" class="ilmuna-btn ilmuna-btn--sky" id="btnKueExecPrint" style="flex-shrink: 0;">
                    <iconify-icon icon="solar:printer-bold" width="16"></iconify-icon> Cetak Sekarang (Print / PDF)
                </button>
            </div>
            <div id="kuePrintPreviewWrap" class="ilmuna-cards-grid"></div>
        </div>
        <div class="ilmuna-assess-modal__foot">
            <button type="button" class="ilmuna-btn ilmuna-btn--ghost" data-close-access-modal="modalKuePrintCards">Tutup</button>
            <button type="button" class="ilmuna-btn ilmuna-btn--sky" id="btnKueExecPrintFoot">
                <iconify-icon icon="solar:printer-bold" width="16"></iconify-icon> Cetak Sekarang
            </button>
        </div>
    </div>
</div>

<!-- ==========================================================================
     MODAL 8: PENGATURAN KEAMANAN EXAM BROWSER (PERSIS ASSESSMENT-ACCESS.PHP)
     ========================================================================== -->
<div class="ilmuna-assess-modal" id="modalKueExambroSettings">
    <div class="ilmuna-assess-modal__backdrop" data-close-access-modal="modalKueExambroSettings"></div>
    <div class="ilmuna-assess-modal__dialog" style="max-width: 660px;">
        <div class="ilmuna-assess-modal__head" style="background: linear-gradient(135deg, #0284C7 0%, #0369A1 100%);">
            <h3>
                <iconify-icon icon="solar:shield-warning-bold" width="22"></iconify-icon>
                <span>Kebijakan Keamanan Ilmuna Exam Browser</span>
            </h3>
            <button type="button" class="ilmuna-assess-modal__close" data-close-access-modal="modalKueExambroSettings">
                <iconify-icon icon="solar:close-square-bold" width="20"></iconify-icon>
            </button>
        </div>
        <form id="formKueExambroSettings" onsubmit="return false;" style="display: flex; flex-direction: column; flex: 1; min-height: 0;">
            <div class="ilmuna-assess-modal__body">
                <p style="margin: 0 0 14px; font-size: 13px; color: #64748B; line-height: 1.5;">
                    Konfigurasikan aturan ketat pengawasan Kiosk untuk aplikasi Android <strong>Ilmuna Exam Browser</strong>.
                </p>

                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <label style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer; padding: 12px; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px;">
                        <input type="checkbox" id="kueSetWajibExambro" value="1" style="width: 18px; height: 18px; margin-top: 2px;">
                        <div>
                            <strong style="color: #1D3B5E; font-size: 13.5px;">Wajib Menggunakan Exam Browser Resmi</strong>
                            <div style="font-size: 12px; color: #64748B;">Hanya izinkan pengerjaan dari aplikasi Android resmi Ilmuna Exam Browser.</div>
                        </div>
                    </label>

                    <label style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer; padding: 12px; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px;">
                        <input type="checkbox" id="kueSetBlokirScreenshot" value="1" style="width: 18px; height: 18px; margin-top: 2px;">
                        <div>
                            <strong style="color: #1D3B5E; font-size: 13.5px;">Anti-Screenshot &amp; Screen Recording (FLAG_SECURE)</strong>
                            <div style="font-size: 12px; color: #64748B;">Blokir tangkapan layar dan perekam video layar.</div>
                        </div>
                    </label>

                    <label style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer; padding: 12px; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px;">
                        <input type="checkbox" id="kueSetBlokirCopyPaste" value="1" style="width: 18px; height: 18px; margin-top: 2px;">
                        <div>
                            <strong style="color: #1D3B5E; font-size: 13.5px;">Anti Copy-Paste &amp; Seleksi Teks</strong>
                            <div style="font-size: 12px; color: #64748B;">Matikan menu seleksi teks Android dan blokir klik kanan.</div>
                        </div>
                    </label>

                    <label style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer; padding: 12px; background: #FEF3C7; border: 1px solid #FDE68A; border-radius: 10px;">
                        <input type="checkbox" id="kueSetAutoFreeze" value="1" style="width: 18px; height: 18px; margin-top: 2px;">
                        <div>
                            <strong style="color: #92400E; font-size: 13.5px;">Bekukan Waktu (Auto Freeze) Saat Siswa Keluar Aplikasi</strong>
                            <div style="font-size: 12px; color: #B45309;">Sisa waktu detik dibekukan &amp; jawaban tersimpan aman.</div>
                        </div>
                    </label>

                    <label style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer; padding: 12px; background: #FEE2E2; border: 1px solid #FECACA; border-radius: 10px;">
                        <input type="checkbox" id="kueSetAutoLogout" value="1" style="width: 18px; height: 18px; margin-top: 2px;">
                        <div>
                            <strong style="color: #991B1B; font-size: 13.5px;">Otomatis Logout Akun Saat Keluar</strong>
                            <div style="font-size: 12px; color: #B91C1C;">Sesi cookies di HP dihapus otomatis.</div>
                        </div>
                    </label>

                    <label style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer; padding: 12px; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px;">
                        <input type="checkbox" id="kueSetButuhBukaManual" value="1" style="width: 18px; height: 18px; margin-top: 2px;">
                        <div>
                            <strong style="color: #1D3B5E; font-size: 13.5px;">Wajib Dibuka Manual oleh Admin/Proktor</strong>
                            <div style="font-size: 12px; color: #64748B;">Siswa ter-freeze tidak bisa login sebelum proktor unfreeze.</div>
                        </div>
                    </label>

                    <div class="ilmuna-form-row">
                        <div class="ilmuna-form-field">
                            <label>Batas Toleransi Pelanggaran</label>
                            <input type="number" id="kueSetMaksToleransi" class="ilmuna-input" min="0" max="10" placeholder="Contoh: 3">
                            <small style="color:#64748B;">0 = Tanpa toleransi, langsung terkunci.</small>
                        </div>
                        <div class="ilmuna-form-field">
                            <label>PIN Pengawas Kiosk</label>
                            <input type="password" id="kueSetPinPengawas" class="ilmuna-input" maxlength="10" placeholder="Default: 123456">
                            <small style="color:#64748B;">Untuk menutup mode Kiosk di HP siswa.</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="ilmuna-assess-modal__foot">
                <button type="button" class="ilmuna-btn ilmuna-btn--ghost" data-close-access-modal="modalKueExambroSettings">Batal</button>
                <button type="button" class="ilmuna-btn ilmuna-btn--sky" id="btnKueSaveExambroSettings">
                    <iconify-icon icon="solar:check-circle-bold" width="16"></iconify-icon> Simpan Kebijakan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL 9: AUDIT TRAIL LOG PELANGGARAN (PERSIS ASSESSMENT-ACCESS.PHP)
     ========================================================================== -->
<div class="ilmuna-assess-modal" id="modalKueViolationLogs">
    <div class="ilmuna-assess-modal__backdrop" data-close-access-modal="modalKueViolationLogs"></div>
    <div class="ilmuna-assess-modal__dialog ilmuna-assess-modal__dialog--lg">
        <div class="ilmuna-assess-modal__head" style="background: linear-gradient(135deg, #EF4444 0%, #B91C1C 100%);">
            <h3>
                <iconify-icon icon="solar:history-bold" width="22"></iconify-icon>
                <span>Riwayat Audit Pelanggaran Exam Browser</span>
            </h3>
            <button type="button" class="ilmuna-assess-modal__close" data-close-access-modal="modalKueViolationLogs">
                <iconify-icon icon="solar:close-square-bold" width="20"></iconify-icon>
            </button>
        </div>
        <div class="ilmuna-assess-modal__body">
            <div style="background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 12px; padding: 14px 18px; margin-bottom: 14px;">
                <div style="font-size: 15px; font-weight: 800; color: #1D3B5E;" id="kueViolStudentName">-</div>
                <div style="font-size: 12px; color: #64748B; margin-top: 2px;" id="kueViolStudentSub">-</div>
            </div>

            <div class="ilmuna-table-wrap" style="max-height: 50vh; overflow-y: auto; border: 1px solid #E2E8F0; border-radius: 12px;">
                <table class="ilmuna-table" style="font-size: 12.5px; min-width: 640px;">
                    <thead>
                        <tr>
                            <th style="width: 40px; text-align: center;">Ke</th>
                            <th style="width: 140px;">Waktu</th>
                            <th>Jenis Pelanggaran</th>
                            <th>Keterangan</th>
                            <th style="width: 110px; text-align: center;">Sisa Waktu</th>
                            <th style="width: 120px;">IP / Info</th>
                        </tr>
                    </thead>
                    <tbody id="kueViolationLogsBody">
                        <tr><td colspan="6" style="text-align: center; padding: 24px; color: #64748B;">Memuat riwayat...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="ilmuna-assess-modal__foot">
            <button type="button" class="ilmuna-btn ilmuna-btn--ghost" data-close-access-modal="modalKueViolationLogs">Tutup</button>
            <button type="button" class="ilmuna-btn ilmuna-btn--gold" id="btnKueViolUnfreezeNow">
                <iconify-icon icon="solar:lock-unlocked-bold" width="16"></iconify-icon> Buka Kunci Siswa Ini Sekarang
            </button>
        </div>
    </div>
</div>

<!-- ==========================================================================
     MODAL 10: KIRIM MASSAL KARTU PESERTA KE GMAIL (PERSIS ASSESSMENT-ACCESS.PHP)
     ========================================================================== -->
<div class="ilmuna-assess-modal" id="modalKueBulkSendKartu">
    <div class="ilmuna-assess-modal__backdrop" data-close-access-modal="modalKueBulkSendKartu"></div>
    <div class="ilmuna-assess-modal__dialog" style="max-width: 620px;">
        <div class="ilmuna-assess-modal__head" style="background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 100%);">
            <h3>
                <iconify-icon icon="solar:letter-bold" width="22" style="color: #52B2DC;"></iconify-icon>
                <span>Kirim Massal Kartu Peserta (Gmail)</span>
            </h3>
            <button type="button" class="ilmuna-assess-modal__close" data-close-access-modal="modalKueBulkSendKartu">
                <iconify-icon icon="solar:close-square-bold" width="20"></iconify-icon>
            </button>
        </div>
        <form onsubmit="return false;" style="display: flex; flex-direction: column; flex: 1; min-height: 0;">
            <div class="ilmuna-assess-modal__body">
                <div style="background: #F0FDFA; border: 1px solid #99F6E4; border-radius: 10px; padding: 11px 14px; margin-bottom: 14px; font-size: 12.5px; color: #0F766E; line-height: 1.55; display: flex; gap: 10px; align-items: flex-start;">
                    <iconify-icon icon="solar:document-text-bold" width="20" style="flex-shrink: 0; margin-top: 1px; color: #0D7A87;"></iconify-icon>
                    <div>
                        Mengirimkan lampiran resmi <strong>Kartu Peserta Kuesioner PDF A5</strong> ke alamat Gmail masing-masing siswa. Token Sesi tidak dicantumkan demi keamanan APK Exam Browser.
                    </div>
                </div>

                <div id="kueBulkSendSelectionBanner" style="display: none; background: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 10px; padding: 10px 14px; margin-bottom: 14px; font-size: 12.5px; color: #1E40AF; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <iconify-icon icon="solar:check-read-bold" width="18"></iconify-icon>
                        <span id="kueBulkSendSelectionText">Mode tiket terpilih dari tabel</span>
                    </div>
                    <button type="button" class="ilmuna-btn ilmuna-btn--ghost" id="btnKueBulkSwitchToFilter" style="padding: 4px 10px; font-size: 11.5px; height: auto;">
                        Gunakan Filter Kategori
                    </button>
                </div>

                <div id="kueBulkSendFilterControls">
                    <div class="ilmuna-form-row">
                        <div class="ilmuna-form-field">
                            <label>Jenis Instrumen</label>
                            <select id="kueBulkSendJenis" class="ilmuna-input">
                                <option value="all">Semua (Kuesioner, Angket &amp; Survey)</option>
                                <option value="Kuesioner">Kuesioner</option>
                                <option value="Angket">Angket</option>
                                <option value="Survey">Survey</option>
                            </select>
                        </div>
                        <div class="ilmuna-form-field">
                            <label>Filter Rombel / Kelas</label>
                            <select id="kueBulkSendKelas" class="ilmuna-input">
                                <option value="0">Semua Kelas</option>
                                <?php foreach ($kelasList as $kl): ?>
                                    <option value="<?= (int)$kl['id'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="ilmuna-form-field">
                        <label>Filter Judul Instrumen Spesifik</label>
                        <select id="kueBulkSendInstrumen" class="ilmuna-input">
                            <option value="0">Semua Instrumen pada Filter Terpilih</option>
                        </select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 12px;">
                    <div style="background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px; padding: 10px 12px; text-align: center;">
                        <div style="font-size: 11px; color: #64748B; font-weight: 600;">Total Tiket</div>
                        <div id="kueBulkStatTotal" style="font-size: 20px; font-weight: 800; color: #1D3B5E; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: #ECFDF5; border: 1px solid #A7F3D0; border-radius: 10px; padding: 10px 12px; text-align: center;">
                        <div style="font-size: 11px; color: #047857; font-weight: 600;">Siap Kirim (Gmail)</div>
                        <div id="kueBulkStatValid" style="font-size: 20px; font-weight: 800; color: #059669; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: #FEF3C7; border: 1px solid #FDE68A; border-radius: 10px; padding: 10px 12px; text-align: center;">
                        <div style="font-size: 11px; color: #B45309; font-weight: 600;">Belum Ada Gmail</div>
                        <div id="kueBulkStatMissing" style="font-size: 20px; font-weight: 800; color: #D97706; margin-top: 2px;">0</div>
                    </div>
                </div>

                <div id="kueBulkSendTypeBreakdown" style="display: none; font-size: 11.5px; color: #475569; margin-bottom: 10px; padding: 7px 10px; background: #F8FAFC; border-radius: 8px; border: 1px solid #E2E8F0; text-align: center;"></div>
                <div id="kueBulkSendMissingBox" style="display: none; background: #FFFBEB; border: 1px solid #FCD34D; border-radius: 10px; padding: 10px 12px; margin-bottom: 12px; font-size: 12px; color: #92400E; line-height: 1.5;"></div>
                <div id="kueBulkSendRelayWarnBox" style="display: none; background: #FEF2F2; border: 1px solid #FECACA; border-radius: 10px; padding: 10px 12px; margin-bottom: 12px; font-size: 12px; color: #991B1B; line-height: 1.5;"></div>

                <div id="kueBulkSendProgressWrap" style="display: none; background: #F8FAFC; border: 1px solid #CBD5E1; border-radius: 12px; padding: 14px; margin-top: 6px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; flex-wrap: wrap;">
                        <strong id="kueBulkSendProgressLabel" style="font-size: 12.5px; color: #1D3B5E;">Memproses pengiriman...</strong>
                        <span id="kueBulkSendProgressPct" style="font-size: 12.5px; font-weight: 800; color: #0D7A87;">0%</span>
                    </div>
                    <div style="width: 100%; height: 9px; background: #E2E8F0; border-radius: 999px; overflow: hidden; margin-bottom: 10px;">
                        <div id="kueBulkSendProgressBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #0D7A87 0%, #52B2DC 100%); border-radius: 999px; transition: width 0.25s ease;"></div>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; justify-content: space-between; font-size: 11.5px; margin-bottom: 10px;">
                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <span style="color: #059669; font-weight: 700;">Berhasil: <span id="kueBulkSentOk">0</span></span>
                            <span style="color: #DC2626; font-weight: 700;">Gagal: <span id="kueBulkSentFail">0</span></span>
                            <span style="color: #64748B; font-weight: 600;">Sisa: <span id="kueBulkSentLeft">0</span></span>
                        </div>
                        <span id="kueBulkQuotaBadge" style="display: none; background: #E0F2FE; color: #0369A1; font-weight: 700; padding: 2px 8px; border-radius: 999px; font-size: 11px;"></span>
                    </div>
                    <div id="kueBulkSendLogList" style="max-height: 185px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; padding-right: 4px;"></div>
                </div>
            </div>
            <div class="ilmuna-assess-modal__foot" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                <button type="button" class="ilmuna-btn ilmuna-btn--ghost" id="btnCloseKueBulkSendKartu" data-close-access-modal="modalKueBulkSendKartu">Tutup</button>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="ilmuna-btn ilmuna-btn--danger" id="btnStopKueBulkSendKartu" style="display: none;">
                        <iconify-icon icon="solar:stop-circle-bold" width="16"></iconify-icon>
                        <span>Hentikan</span>
                    </button>
                    <button type="button" class="ilmuna-btn ilmuna-btn--teal" id="btnStartKueBulkSendKartu" disabled>
                        <iconify-icon icon="solar:plain-2-bold" width="16"></iconify-icon>
                        <span id="btnStartKueBulkSendText">Mulai Kirim ke Gmail</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- PRINTABLE CONTAINER FOR A4 2-COLUMN EXAM CARDS -->
<div class="ilmuna-print-container" id="kuePrintContainer">
    <div class="ilmuna-cards-grid" id="kuePrintCardsList"></div>
</div>

<script>
window.ILMUNA_KUESIONER_SCALES = <?= json_encode($scaleCatalog, JSON_UNESCAPED_UNICODE) ?>;
window.ILMUNA_KUESIONER_CLASSES = <?= json_encode($kelasList, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= BASE_URL ?>/assets/js/admin-kuesioner.js?v=<?= @filemtime(BASE_PATH . '/assets/js/admin-kuesioner.js') ?: 1 ?>" defer></script>

<?php require_once BASE_PATH . '/includes/footer.php'; ?>
