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
                       q.id_kuesioner_pretest,
                       (SELECT COUNT(*) FROM kuesioner_item ki WHERE ki.id_kuesioner = q.id) AS total_item,
                       (SELECT COUNT(*) FROM kuesioner_respon kr WHERE kr.id_kuesioner = q.id AND kr.status_respon = 'Selesai') AS total_selesai
                FROM kuesioner q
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

        // 2.9 LIST AKSES EXAM PER KELAS
        if ($act === 'list_access') {
            $kuesionerId = (int)($_REQUEST['kuesioner_id'] ?? 0);
            $kelasId     = (int)($_REQUEST['kelas_id'] ?? 0);
            $status      = trim((string)($_REQUEST['status'] ?? 'all'));
            $search      = trim((string)($_REQUEST['search'] ?? ''));

            if ($kuesionerId <= 0) kueJson(true, ['rows' => [], 'kuesioner' => null], 'Pilih instrumen kuesioner.');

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

            $where = ['ak.id_kuesioner = ?'];
            $params = [$kuesionerId];
            if ($kelasId > 0) {
                $where[] = 'ak.id_kelas = ?';
                $params[] = $kelasId;
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 'ak.status_akses = ?';
                $params[] = $status;
            }
            if ($search !== '') {
                $where[] = '(s.nama_lengkap LIKE ? OR s.nis LIKE ? OR ak.nomor_peserta LIKE ? OR ak.username_ujian LIKE ?)';
                $like = "%{$search}%";
                $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
            }

            $sql = "
                SELECT ak.*, s.nama_lengkap, s.nis, s.nisn, k.nama_kelas,
                       cs.is_frozen, cs.is_locked_admin, cs.alasan_freeze, cs.total_pelanggaran,
                       kr.skor_persen, kr.kategori_interpretasi, kr.total_terjawab, kr.total_item
                FROM akses_kuesioner ak
                JOIN siswa s ON ak.id_siswa = s.id
                JOIN kelas k ON ak.id_kelas = k.id
                LEFT JOIN cbt_sesi_ujian cs ON (cs.tipe_asesmen = 'kuesioner' AND cs.id_asesmen = ak.id_kuesioner AND cs.id_siswa = ak.id_siswa)
                LEFT JOIN kuesioner_respon kr ON (kr.id_kuesioner = ak.id_kuesioner AND kr.id_siswa = ak.id_siswa)
                WHERE " . implode(' AND ', $where) . "
                ORDER BY k.nama_kelas ASC, s.nama_lengkap ASC
            ";
            $st = $pdo->prepare($sql);
            $st->execute($params);
            kueJson(true, ['kuesioner' => $kue, 'rows' => $st->fetchAll(PDO::FETCH_ASSOC)], 'Data akses dimuat.');
        }

        // 2.10 GENERATE AKSES EXAM OTOMATIS PER KELAS
        if ($act === 'generate_access' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $kuesionerId = (int)($_POST['kuesioner_id'] ?? 0);
            $kelasId     = (int)($_POST['kelas_id'] ?? 0);
            if ($kuesionerId <= 0) kueJson(false, [], 'Pilih instrumen kuesioner terlebih dahulu.');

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
            if (!$kue) kueJson(false, [], 'Instrumen tidak ditemukan.');

            $tokenSesi = $kue['token_sesi'] ?: kueGenToken(6);
            if (empty($kue['token_sesi'])) {
                $pdo->prepare("UPDATE kuesioner SET token_sesi = ? WHERE id = ?")->execute([$tokenSesi, $kuesionerId]);
            }

            $sqlSw = "SELECT s.id, s.id_kelas, s.nis, s.nisn, s.nama_lengkap FROM siswa s WHERE ";
            $pSw = [];
            if ($kelasId > 0) {
                $sqlSw .= "s.id_kelas = ?";
                $pSw[] = $kelasId;
            } else {
                $sqlSw .= "s.id_kelas IN (SELECT id_kelas FROM kuesioner_kelas WHERE id_kuesioner = ?)";
                $pSw[] = $kuesionerId;
            }
            $sqlSw .= " ORDER BY s.id_kelas ASC, s.nama_lengkap ASC";
            $stSw = $pdo->prepare($sqlSw);
            $stSw->execute($pSw);
            $students = $stSw->fetchAll(PDO::FETCH_ASSOC);

            if (empty($students)) {
                kueJson(false, [], 'Tidak ada siswa ditemukan pada rombel kelas yang dipilih.');
            }

            $durasiDetik = max(600, ((int)$kue['durasi_menit'] ?: 30) * 60);
            $created = 0;
            $skipped = 0;

            $stChk = $pdo->prepare("SELECT id FROM akses_kuesioner WHERE id_kuesioner = ? AND id_siswa = ? LIMIT 1");
            $stIns = $pdo->prepare("
                INSERT INTO akses_kuesioner
                (id_kuesioner, id_siswa, id_kelas, nomor_peserta, username_ujian, password_ujian, token_sesi, status_akses, sisa_waktu_detik)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Belum Mulai', ?)
            ");

            $seq = 1;
            foreach ($students as $sw) {
                $stChk->execute([$kuesionerId, $sw['id']]);
                if ($stChk->fetchColumn()) {
                    $skipped++;
                    $seq++;
                    continue;
                }
                $noPeserta = sprintf('KUE-%d-K%d-%03d', $kuesionerId, (int)$sw['id_kelas'], $seq);
                $nisClean = preg_replace('/[^0-9A-Za-z]/', '', (string)($sw['nis'] ?: $sw['nisn'] ?: $sw['id']));
                $username = 'kue' . $kuesionerId . '_' . ($nisClean ?: $sw['id']);
                $pin = (string)random_int(100000, 999999);

                $stIns->execute([
                    $kuesionerId, (int)$sw['id'], (int)$sw['id_kelas'],
                    $noPeserta, $username, $pin,
                    $tokenSesi,
                    $durasiDetik
                ]);
                $created++;
                $seq++;
            }

            kueJson(true, ['created' => $created, 'skipped' => $skipped, 'token' => $tokenSesi], "Berhasil membuat {$created} tiket akses Exam Browser ({$skipped} sudah terdaftar).");
        }

        // 2.11 UPDATE TOKEN MASSAL
        if ($act === 'update_access_token' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $kuesionerId = (int)($_POST['kuesioner_id'] ?? 0);
            $kelasId     = (int)($_POST['kelas_id'] ?? 0);
            $newToken    = strtoupper(trim((string)($_POST['token_sesi'] ?? ''))) ?: kueGenToken(6);

            $pdo->prepare("UPDATE kuesioner SET token_sesi = ?, wajib_token = 1 WHERE id = ?")->execute([$newToken, $kuesionerId]);
            if ($kelasId > 0) {
                $pdo->prepare("UPDATE akses_kuesioner SET token_sesi = ? WHERE id_kuesioner = ? AND id_kelas = ?")->execute([$newToken, $kuesionerId, $kelasId]);
            } else {
                $pdo->prepare("UPDATE akses_kuesioner SET token_sesi = ? WHERE id_kuesioner = ?")->execute([$newToken, $kuesionerId]);
            }
            kueJson(true, ['token' => $newToken], "Token sesi berhasil diperbarui menjadi: {$newToken}");
        }

        // 2.12 UNFREEZE / BUKA KUNCI SESI EXAM BROWSER
        if ($act === 'unfreeze_access' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $idAkses = (int)($_POST['id_akses'] ?? 0);
            $st = $pdo->prepare("SELECT id_kuesioner, id_siswa FROM akses_kuesioner WHERE id = ? LIMIT 1");
            $st->execute([$idAkses]);
            $ak = $st->fetch(PDO::FETCH_ASSOC);
            if (!$ak) kueJson(false, [], 'Data akses tidak ditemukan.');

            $pdo->prepare("UPDATE akses_kuesioner SET status_akses = 'Sedang Mengerjakan', updated_at = NOW() WHERE id = ?")->execute([$idAkses]);
            $pdo->prepare("
                UPDATE cbt_sesi_ujian SET
                    status_sesi = 'Sedang Mengerjakan', is_frozen = 0, is_locked_admin = 0,
                    dibuka_oleh = ?, waktu_buka_kunci = NOW(), updated_at = NOW()
                WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?
            ")->execute([$currentUser['id'] ?? null, (int)$ak['id_kuesioner'], (int)$ak['id_siswa']]);

            kueJson(true, ['id_akses' => $idAkses], 'Kunci sesi Exam Browser siswa berhasil dibuka.');
        }

        // 2.13 RESET / BUKA ULANG PENGISIAN SISWA
        if ($act === 'reset_access' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $idAkses = (int)($_POST['id_akses'] ?? 0);
            $st = $pdo->prepare("SELECT ak.id_kuesioner, ak.id_siswa, k.durasi_menit FROM akses_kuesioner ak JOIN kuesioner k ON ak.id_kuesioner = k.id WHERE ak.id = ? LIMIT 1");
            $st->execute([$idAkses]);
            $ak = $st->fetch(PDO::FETCH_ASSOC);
            if (!$ak) kueJson(false, [], 'Data akses tidak ditemukan.');

            $durSec = max(600, ((int)$ak['durasi_menit'] ?: 30) * 60);
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM kuesioner_jawaban WHERE id_kuesioner = ? AND id_siswa = ?")->execute([$ak['id_kuesioner'], $ak['id_siswa']]);
            $pdo->prepare("DELETE FROM kuesioner_respon WHERE id_kuesioner = ? AND id_siswa = ?")->execute([$ak['id_kuesioner'], $ak['id_siswa']]);
            $pdo->prepare("DELETE FROM cbt_jawaban_siswa WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$ak['id_kuesioner'], $ak['id_siswa']]);
            $pdo->prepare("UPDATE cbt_sesi_ujian SET status_sesi = 'Dibuka Ulang', is_frozen = 0, is_locked_admin = 0, sisa_waktu_detik = ? WHERE tipe_asesmen = 'kuesioner' AND id_asesmen = ? AND id_siswa = ?")->execute([$durSec, $ak['id_kuesioner'], $ak['id_siswa']]);
            $pdo->prepare("UPDATE akses_kuesioner SET status_akses = 'Belum Mulai', sisa_waktu_detik = ?, waktu_mulai = NULL, waktu_selesai = NULL WHERE id = ?")->execute([$durSec, $idAkses]);
            $pdo->commit();

            kueJson(true, ['id_akses' => $idAkses], 'Sesi pengisian siswa berhasil direset dan dibuka ulang.');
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
         ====================================================================== -->
    <section class="kue-tab-pane" id="pane-access">
        <div class="ilmuna-filter-box">
            <div class="ilmuna-filter-topline">
                <div class="ilmuna-pill-group" id="accessStatusPills">
                    <button type="button" class="ilmuna-pill-btn is-active" data-status="all">Semua</button>
                    <button type="button" class="ilmuna-pill-btn" data-status="Belum Mulai">Belum</button>
                    <button type="button" class="ilmuna-pill-btn" data-status="Sedang Mengerjakan" style="color:#D97706;">Mengisi</button>
                    <button type="button" class="ilmuna-pill-btn" data-status="Selesai" style="color:#059669;">Selesai</button>
                    <button type="button" class="ilmuna-pill-btn" data-status="Terkunci" style="color:#DC2626;">Terkunci</button>
                </div>

                <div class="ilmuna-search-wrap">
                    <iconify-icon icon="solar:magnifer-bold"></iconify-icon>
                    <input type="text" id="accessSearch" class="ilmuna-search-input" placeholder="Cari siswa, NIS, nomor peserta..." autocomplete="off">
                </div>

                <div class="ilmuna-filter-actions">
                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnGenerateAccess">
                        <iconify-icon icon="solar:magic-stick-3-bold" width="16"></iconify-icon>
                        <span>Generate Akses Per Kelas</span>
                    </button>
                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--gold" id="btnUpdateToken">
                        <iconify-icon icon="solar:shield-keyhole-bold" width="16"></iconify-icon>
                        <span>Update Token</span>
                    </button>
                    <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--ghost" id="btnPrintCards">
                        <iconify-icon icon="solar:printer-bold" width="16"></iconify-icon>
                        <span>Cetak Kartu</span>
                    </button>
                </div>
            </div>

            <div class="ilmuna-filter-bottomline">
                <select id="accessFilterKelas" class="ilmuna-select">
                    <option value="0">-- Semua Rombel Kelas --</option>
                    <?php foreach ($kelasList as $kl): ?>
                        <option value="<?= (int)$kl['id'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="accessSelectKuesioner" class="ilmuna-select" style="flex: 1 1 280px;">
                    <option value="0">-- Pilih Instrumen Kuesioner / Angket / Survei --</option>
                </select>
                <span class="kue-badge kue-badge--gold" id="accessTokenBadge" style="display:none;">Token: -</span>
            </div>
        </div>

        <div class="kue-card">
            <div class="kue-table-wrap">
                <table class="kue-table">
                    <thead>
                        <tr>
                            <th width="42">No</th>
                            <th>Peserta Didik &amp; Kelas</th>
                            <th>Kredensial Exam Browser</th>
                            <th>Token Sesi</th>
                            <th>Status &amp; Progres</th>
                            <th width="130">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="accessTableBody">
                        <tr><td colspan="6" class="kue-empty">Pilih instrumen dan kelas lalu klik "Generate Akses Per Kelas" untuk membuat kredensial Exam Browser.</td></tr>
                    </tbody>
                </table>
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

<script>
window.ILMUNA_KUESIONER_SCALES = <?= json_encode($scaleCatalog, JSON_UNESCAPED_UNICODE) ?>;
window.ILMUNA_KUESIONER_CLASSES = <?= json_encode($kelasList, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= BASE_URL ?>/assets/js/admin-kuesioner.js?v=<?= @filemtime(BASE_PATH . '/assets/js/admin-kuesioner.js') ?: 1 ?>" defer></script>

<?php require_once BASE_PATH . '/includes/footer.php'; ?>
