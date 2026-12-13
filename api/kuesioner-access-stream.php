<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — REAL-TIME SSE DELTA STREAM AKSES KUESIONER
 *                (/api/kuesioner-access-stream.php)
 * ==============================================================================
 * Event-driven Server-Sent Events (SSE) push untuk Tab Akses Kuesioner Admin:
 * - Zero polling (tanpa setInterval / tanpa refresh berkala di sisi browser).
 * - Zero page reload & zero full table re-render: hanya mengirim baris delta
 *   (`upsert` / `removed_ids`) + KPI terbaru seketika saat siswa mulai,
 *   menjawab, terkunci (freeze), atau menyelesaikan kuesioner di APK Exam Browser.
 * - Kompatibel Shared Hosting / cPanel (rotasi bersih 36 detik, tanpa CLI)
 *   dan melepas session lock (`session_write_close()`) agar AJAX lain tetap instan.
 * ==============================================================================
 */

if (!defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

date_default_timezone_set('Asia/Jakarta');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/database.php';
require_once dirname(__DIR__) . '/includes/kuesioner-schema.php';
require_once dirname(__DIR__) . '/includes/kuesioner-access-helper.php';

@ini_set('zlib.output_compression', '0');
@ini_set('implicit_flush', '1');
@set_time_limit(50);

while (ob_get_level() > 0) {
    @ob_end_clean();
}
@ob_implicit_flush(true);

if (php_sapi_name() !== 'cli') {
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('X-Accel-Buffering: no');
}

function kueSseEmit($eventName, array $payload, $id = null) {
    if ($id !== null) {
        echo 'id: ' . $id . "\n";
    }
    echo 'event: ' . $eventName . "\n";
    echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
    @flush();
}

// Validasi autentikasi khusus Admin lalu SEGERA lepas kunci sesi PHP agar AJAX lain tidak pernah terblokir
if (php_sapi_name() !== 'cli') {
    $sessActiveRole = $_SESSION['active_role'] ?? '';
    $isStrictAdmin  = isLoggedIn() && hasRole('admin') && ($sessActiveRole === '' || $sessActiveRole === 'admin');
    if (!$isStrictAdmin) {
        http_response_code(403);
        kueSseEmit('stream_error', ['code' => 'UNAUTHORIZED', 'message' => 'Akses ditolak. Layanan ini khusus Administrator.']);
        exit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
}

try {
    $pdo = getDBConnection();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        kueSseEmit('stream_error', ['code' => 'DB_UNAVAILABLE', 'message' => 'MySQL tidak aktif.']);
        exit;
    }
    $pdo->exec("SET time_zone = '+07:00'");
    ensureKuesionerSchema($pdo);

    $filters = [
        'kuesioner_id' => (int)($_GET['kuesioner_id'] ?? 0),
        'kelas_id'     => (int)($_GET['kelas_id'] ?? 0),
        'jenis'        => trim((string)($_GET['jenis'] ?? 'all')),
        'status'       => trim((string)($_GET['status'] ?? 'all')),
        'search'       => trim((string)($_GET['search'] ?? '')),
    ];
    $limit    = max(20, min(200, (int)($_GET['limit'] ?? 50)));
    $clientWm = trim((string)($_GET['wm'] ?? ''));
    $cliOnce  = (php_sapi_name() === 'cli' && !empty($_GET['cli_once']));

    $loadSnapshot = function() use ($pdo, $filters, $limit) {
        list($whereSql, $params) = kueAccessBuildWhere($filters);

        $stCnt = $pdo->prepare("
            SELECT COUNT(*)
            FROM akses_kuesioner ak
            JOIN siswa s ON ak.id_siswa = s.id
            JOIN kelas k ON ak.id_kelas = k.id
            JOIN kuesioner q ON ak.id_kuesioner = q.id
            LEFT JOIN mata_pelajaran mp ON q.id_mata_pelajaran = mp.id
            LEFT JOIN cbt_sesi_ujian csu ON (csu.tipe_asesmen = 'kuesioner' AND csu.id_asesmen = ak.id_kuesioner AND csu.id_siswa = ak.id_siswa)
            WHERE {$whereSql}
        ");
        $stCnt->execute($params);
        $totalFiltered = (int)$stCnt->fetchColumn();

        $stRows = $pdo->prepare(kueAccessSelectBase() . " WHERE {$whereSql} ORDER BY ak.id DESC LIMIT {$limit}");
        $stRows->execute($params);
        $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);

        kueReconcileExpiredAccessRows($pdo, $rows);
        $stats = kueComputeAccessStats($pdo);

        $sigMap = [];
        $rowById = [];
        $hasRunning = false;
        foreach ($rows as $r) {
            $rid = (int)$r['id'];
            $sigMap[$rid] = kueAccessRowSig($r);
            $rowById[$rid] = $r;
            if (in_array($r['status_akses'] ?? '', ['Sedang Mengerjakan', 'Terkunci'], true) && (int)($r['sisa_waktu_detik'] ?? 0) > 0) {
                $hasRunning = true;
            }
        }

        return [
            'rows'           => $rows,
            'row_by_id'      => $rowById,
            'sig_map'        => $sigMap,
            'total_filtered' => $totalFiltered,
            'stats'          => $stats,
            'has_running'    => $hasRunning,
        ];
    };

    $prevWm   = kueAccessLiveWatermark($pdo);
    $prevSnap = $loadSnapshot();

    kueSseEmit('connected', [
        'ok'             => true,
        'wm'             => $prevWm,
        'stats'          => $prevSnap['stats'],
        'total_filtered' => $prevSnap['total_filtered'],
        'server_time'    => date('c'),
    ]);

    // Jika watermark klien berbeda dari kondisi DB terbaru (ada perubahan saat jeda koneksi/rotasi),
    // dorong delta sinkronisasi awal seketika agar tidak ada status yang tertinggal.
    if ($clientWm !== '' && $clientWm !== $prevWm) {
        kueSseEmit('access_delta', [
            'wm'             => $prevWm,
            'upsert'         => $prevSnap['rows'],
            'removed_ids'    => [],
            'stats'          => $prevSnap['stats'],
            'total_filtered' => $prevSnap['total_filtered'],
            'ts'             => time(),
        ]);
    }

    if ($cliOnce) {
        kueSseEmit('rotate', ['wm' => $prevWm]);
        exit;
    }

    $startedAt       = time();
    $lastPing        = $startedAt;
    $lastExpiryCheck = $startedAt;
    $maxSecs         = 36; // Rotasi bersih sebelum batas timeout PHP Shared Hosting

    while ((time() - $startedAt) < $maxSecs) {
        if (connection_aborted()) {
            break;
        }

        $now   = time();
        $curWm = kueAccessLiveWatermark($pdo);
        $shouldInspect = ($curWm !== $prevWm);

        // Bila ada sesi aktif yang waktunya mendekati habis, cek rekonsiliasi kedaluwarsa tiap 5 detik
        if (!$shouldInspect && !empty($prevSnap['has_running']) && ($now - $lastExpiryCheck) >= 5) {
            $lastExpiryCheck = $now;
            $shouldInspect = true;
        }

        if ($shouldInspect) {
            $curSnap = $loadSnapshot();
            $upsert = [];
            $removedIds = [];

            foreach ($curSnap['sig_map'] as $rid => $sig) {
                if (!isset($prevSnap['sig_map'][$rid]) || $prevSnap['sig_map'][$rid] !== $sig) {
                    $upsert[] = $curSnap['row_by_id'][$rid];
                }
            }
            foreach ($prevSnap['sig_map'] as $rid => $oldSig) {
                if (!isset($curSnap['sig_map'][$rid])) {
                    $removedIds[] = (int)$rid;
                }
            }

            $statsChanged = ($curSnap['stats'] !== $prevSnap['stats']) || ($curSnap['total_filtered'] !== $prevSnap['total_filtered']);
            if (!empty($upsert) || !empty($removedIds) || $statsChanged) {
                kueSseEmit('access_delta', [
                    'wm'             => $curWm,
                    'upsert'         => $upsert,
                    'removed_ids'    => $removedIds,
                    'stats'          => $curSnap['stats'],
                    'total_filtered' => $curSnap['total_filtered'],
                    'ts'             => $now,
                ]);
            }

            $prevWm   = $curWm;
            $prevSnap = $curSnap;
        }

        if (($now - $lastPing) >= 12) {
            echo ": keepalive {$now}\n\n";
            @flush();
            $lastPing = $now;
        }

        usleep(850000); // 0.85 detik — respons sub-detik, beban CPU & MySQL sangat ringan
    }

    kueSseEmit('rotate', ['wm' => $prevWm]);
} catch (Throwable $e) {
    kueSseEmit('stream_error', ['code' => 'SERVER_ERROR', 'message' => 'Stream terhenti sementara.']);
}
