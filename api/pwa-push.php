<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — PWA WEB PUSH SUBSCRIPTION & DISPATCH API
 * ==============================================================================
 * Mengelola langganan Push Notification PWA agar pengguna tetap menerima
 * notifikasi Waktu Shalat (sesuai daerah) & notifikasi Pembaruan APK/Sistem
 * bergaya WhatsApp walaupun aplikasi PWA/browser sedang ditutup.
 * ==============================================================================
 */

if (!defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

date_default_timezone_set('Asia/Jakarta');

if (php_sapi_name() !== 'cli' && !headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/webpush-helper.php';
require_once __DIR__ . '/prayer-times.php';

function pwaPushJson(bool $ok, array $data = [], string $msg = '', int $code = 200): void {
    while (ob_get_level()) ob_end_clean();
    if ($code !== 200 && !headers_sent()) http_response_code($code);
    echo json_encode(['success' => $ok, 'message' => $msg, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function ilmunaReadLatestApkMeta(): array {
    $path = dirname(__DIR__) . '/assets/apk/changelog.json';
    $out = ['versionCode' => 11, 'versionName' => '1.3.4', 'changelog' => '', 'fileSize' => ''];
    if (is_file($path)) {
        $j = json_decode((string)@file_get_contents($path), true);
        if (is_array($j)) {
            $out['versionCode'] = (int)($j['versionCode'] ?? 11);
            $out['versionName'] = (string)($j['versionName'] ?? '1.3.4');
            $out['changelog']   = (string)($j['changelog'] ?? '');
            $out['fileSize']    = (string)($j['fileSize'] ?? '');
        }
    }
    return $out;
}

/**
 * Menjalankan pengiriman notifikasi jatuh tempo (Waktu Shalat sesuai daerah & Pembaruan APK)
 * ke seluruh perangkat PWA yang berlangganan. Dapat dipanggil via CLI Cron maupun endpoint.
 */
function ilmunaDispatchDuePwaPushes(PDO $pdo): array {
    ensurePwaPushSchema($pdo);
    $vapid = ilmunaGetOrCreateVapidKeys($pdo);
    $apkMeta = ilmunaReadLatestApkMeta();
    $todayYmd = date('Y-m-d');
    $nowMin = ((int)date('H') * 60) + (int)date('i');

    $subs = $pdo->query("SELECT * FROM pwa_push_subscriptions WHERE is_active = 1")->fetchAll(PDO::FETCH_ASSOC);
    $sentPrayer = 0;
    $sentUpdate = 0;
    $expiredCnt = 0;
    $prayerOrder = ['Subuh', 'Dzuhur', 'Ashar', 'Maghrib', 'Isya'];

    foreach ($subs as $sub) {
        $subId = (int)$sub['id'];

        // 1. Cek notifikasi Pembaruan APK/Sistem
        if ((int)$sub['notify_update'] === 1 && $apkMeta['versionCode'] > (int)$sub['last_notified_update_code']) {
            $firstLine = trim(strtok($apkMeta['changelog'], "\n") ?: 'Pembaruan terbaru Ilmuna Exam Browser telah tersedia.');
            $firstLine = ltrim($firstLine, "-• ");
            $payload = [
                'type'    => 'apk_update',
                'title'   => "Pembaruan Ilmuna Exam v{$apkMeta['versionName']} Tersedia!",
                'body'    => $firstLine . ($apkMeta['fileSize'] ? " ({$apkMeta['fileSize']})" : ''),
                'tag'     => "ilmuna-update-v{$apkMeta['versionCode']}",
                'url'     => 'download-exam.php',
                'icon'    => 'assets/pwa/icon-192.png',
                'badge'   => 'assets/pwa/badge-gunungan-96.png',
                'vibrate' => [180, 100, 180],
            ];
            $res = ilmunaSendWebPush($sub, $payload, $vapid);
            if ($res['ok']) {
                $sentUpdate++;
                $pdo->prepare("UPDATE pwa_push_subscriptions SET last_notified_update_code = ?, updated_at = NOW() WHERE id = ?")
                    ->execute([$apkMeta['versionCode'], $subId]);
            } elseif ($res['expired']) {
                $expiredCnt++;
                $pdo->prepare("UPDATE pwa_push_subscriptions SET is_active = 0 WHERE id = ?")->execute([$subId]);
                continue;
            }
        }

        // 2. Cek notifikasi Waktu Shalat murni sesuai lokasi GPS pengguna & zona waktu lokalnya
        if ((int)$sub['notify_prayer'] === 1) {
            $lat = $sub['latitude'] !== null ? (float)$sub['latitude'] : null;
            $lon = $sub['longitude'] !== null ? (float)$sub['longitude'] : null;
            $kotaId = !empty($sub['kota_id']) ? (string)$sub['kota_id'] : null;
            $cityLbl = trim((string)($sub['city_label'] ?? ''));

            // Wajib memiliki lokasi GPS aktual pengguna (tanpa hardcode)
            if (($lat === null || $lon === null) && $kotaId === null) continue;

            $sched = ilmunaResolvePrayerSchedule($lat, $lon, $kotaId, $todayYmd, $cityLbl);
            if (!$sched || empty($sched['timings'])) continue;

            // Hitung jam & tanggal lokal berdasarkan zona waktu GPS pengguna (WIB / WITA / WIT / Global)
            $tzName = trim((string)($sched['timezone'] ?? 'Asia/Jakarta'));
            try {
                $userNow = new DateTimeImmutable('now', new DateTimeZone($tzName));
            } catch (Throwable $tzErr) {
                $userNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
            }
            $userDateYmd = $userNow->format('Y-m-d');
            if ($userDateYmd !== $todayYmd) {
                $sched = ilmunaResolvePrayerSchedule($lat, $lon, $kotaId, $userDateYmd, $cityLbl);
                if (!$sched || empty($sched['timings'])) continue;
            }
            $userNowMin = ((int)$userNow->format('H') * 60) + (int)$userNow->format('i');

            $locName = trim((string)($sched['location']['city'] ?? ($cityLbl ?: 'Lokasi GPS Anda')));
            foreach ($prayerOrder as $pName) {
                $tStr = $sched['timings'][$pName] ?? '';
                if (!preg_match('/^(\d{2}):(\d{2})$/', $tStr, $m)) continue;
                $targetMin = ((int)$m[1] * 60) + (int)$m[2];
                $diff = $userNowMin - $targetMin;

                // Kirim saat masuk waktu shalat (window 0..3 menit) dan belum dikirim hari ini
                $sentKey = "{$userDateYmd}:{$pName}";
                if ($diff >= 0 && $diff <= 3 && (string)$sub['last_prayer_sent_key'] !== $sentKey) {
                    $adzanUrl = '?play_adzan=1&prayer=' . rawurlencode($pName)
                        . '&time=' . rawurlencode($tStr)
                        . '&city=' . rawurlencode($locName);
                    $payload = [
                        'type'       => 'prayer',
                        'play_adzan' => true,
                        'prayer'     => $pName,
                        'time'       => $tStr,
                        'city'       => $locName,
                        'sound'      => 'assets/audio/adzan-jiharkah.m4a',
                        'title'      => "🕌 Adzan {$pName} • {$locName}",
                        'body'       => "Telah masuk waktu Shalat {$pName} pukul {$tStr} ({$locName}). Ketuk untuk mendengarkan Adzan Jiharkah sampai selesai.",
                        'tag'        => "ilmuna-prayer-{$userDateYmd}-{$pName}",
                        'url'        => $adzanUrl,
                        'icon'       => 'assets/pwa/icon-192.png',
                        'badge'      => 'assets/pwa/badge-gunungan-96.png',
                        'vibrate'    => [220, 120, 220, 120, 260],
                    ];
                    $res = ilmunaSendWebPush($sub, $payload, $vapid);
                    if ($res['ok']) {
                        $sentPrayer++;
                        $pdo->prepare("UPDATE pwa_push_subscriptions SET last_prayer_sent_key = ?, updated_at = NOW() WHERE id = ?")
                            ->execute([$sentKey, $subId]);
                    } elseif ($res['expired']) {
                        $expiredCnt++;
                        $pdo->prepare("UPDATE pwa_push_subscriptions SET is_active = 0 WHERE id = ?")->execute([$subId]);
                    }
                    break;
                }
            }
        }
    }

    return [
        'total_active' => count($subs),
        'sent_prayer'  => $sentPrayer,
        'sent_update'  => $sentUpdate,
        'expired'      => $expiredCnt,
        'checked_at'   => date('Y-m-d H:i:s'),
    ];
}

// Jalankan HTTP Router bila dipanggil langsung
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    try {
        $pdo = getDBConnection();
        ensurePwaPushSchema($pdo);
        $action = trim((string)($_REQUEST['action'] ?? 'vapid_public_key'));

        if ($action === 'vapid_public_key') {
            $keys = ilmunaGetOrCreateVapidKeys($pdo);
            $apkMeta = ilmunaReadLatestApkMeta();
            pwaPushJson(true, [
                'public_key'  => $keys['public_key'],
                'apk_version' => $apkMeta,
            ], 'VAPID public key siap.');
        }

        if ($action === 'subscribe' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $rawBody = file_get_contents('php://input');
            $input = json_decode($rawBody ?: '{}', true);
            if (!is_array($input) || (empty($input['endpoint']) && empty($input['subscription']))) {
                $input = $_POST;
            }
            $subObj   = (isset($input['subscription']) && is_array($input['subscription'])) ? $input['subscription'] : $input;
            $endpoint = trim((string)($subObj['endpoint'] ?? ($input['endpoint'] ?? '')));
            $p256dh   = trim((string)($subObj['p256dh'] ?? ($subObj['keys']['p256dh'] ?? ($input['p256dh'] ?? ($input['keys']['p256dh'] ?? '')))));
            $auth     = trim((string)($subObj['auth'] ?? ($subObj['keys']['auth'] ?? ($input['auth'] ?? ($input['keys']['auth'] ?? '')))));

            if ($endpoint === '' || $p256dh === '' || $auth === '') {
                pwaPushJson(false, [], 'Data PushSubscription (endpoint, p256dh, auth) tidak lengkap.', 400);
            }

            $hash     = hash('sha256', $endpoint);
            $locMode  = trim((string)($input['location_mode'] ?? 'auto'));
            $lat      = isset($input['latitude']) && is_numeric($input['latitude']) ? (float)$input['latitude'] : null;
            $lon      = isset($input['longitude']) && is_numeric($input['longitude']) ? (float)$input['longitude'] : null;
            $kotaId   = !empty($input['kota_id']) ? trim((string)$input['kota_id']) : null;
            if ($locMode === 'auto') {
                $kotaId = null;
            }
            $cityLbl  = trim((string)($input['city_label'] ?? '')) ?: null;
            $nPrayer  = isset($input['notify_prayer']) ? ((int)$input['notify_prayer'] ? 1 : 0) : 1;
            $nUpdate  = isset($input['notify_update']) ? ((int)$input['notify_update'] ? 1 : 0) : 1;
            $apkMeta  = ilmunaReadLatestApkMeta();
            $userId   = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $userRole = !empty($_SESSION['active_role']) ? (string)$_SESSION['active_role'] : null;

            $pdo->prepare("
                INSERT INTO pwa_push_subscriptions
                (endpoint_hash, endpoint, p256dh, auth_token, user_id, user_role, latitude, longitude, kota_id, city_label, notify_prayer, notify_update, last_notified_update_code, is_active, user_agent)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
                ON DUPLICATE KEY UPDATE
                    endpoint      = VALUES(endpoint),
                    p256dh        = VALUES(p256dh),
                    auth_token    = VALUES(auth_token),
                    user_id       = COALESCE(VALUES(user_id), user_id),
                    user_role     = COALESCE(VALUES(user_role), user_role),
                    latitude      = VALUES(latitude),
                    longitude     = VALUES(longitude),
                    kota_id       = VALUES(kota_id),
                    city_label    = COALESCE(VALUES(city_label), city_label),
                    notify_prayer = VALUES(notify_prayer),
                    notify_update = VALUES(notify_update),
                    is_active     = 1,
                    user_agent    = VALUES(user_agent),
                    updated_at    = NOW()
            ")->execute([
                $hash, $endpoint, $p256dh, $auth, $userId, $userRole,
                $lat, $lon, $kotaId, $cityLbl, $nPrayer, $nUpdate,
                $apkMeta['versionCode'],
                substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250)
            ]);

            pwaPushJson(true, ['subscribed' => true, 'city' => $cityLbl], 'Notifikasi latar belakang (Shalat & Pembaruan) berhasil diaktifkan!');
        }

        if ($action === 'unsubscribe' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $rawBody = file_get_contents('php://input');
            $input = json_decode($rawBody ?: '{}', true) ?: $_POST;
            $endpoint = trim((string)($input['endpoint'] ?? ''));
            if ($endpoint !== '') {
                $pdo->prepare("UPDATE pwa_push_subscriptions SET is_active = 0 WHERE endpoint_hash = ?")
                    ->execute([hash('sha256', $endpoint)]);
            }
            pwaPushJson(true, ['unsubscribed' => true], 'Langganan notifikasi push dinonaktifkan.');
        }

        if ($action === 'dispatch_due') {
            $key = trim((string)($_REQUEST['cron_key'] ?? ''));
            $expected = defined('ILMUNA_GOOGLE_RELAY_TOKEN') ? ILMUNA_GOOGLE_RELAY_TOKEN : '1LmuN@28';
            if (php_sapi_name() !== 'cli' && $key !== $expected) {
                pwaPushJson(false, [], 'Unauthorized cron key.', 403);
            }
            $summary = ilmunaDispatchDuePwaPushes($pdo);
            pwaPushJson(true, $summary, 'Dispatch selesai.');
        }

        pwaPushJson(false, [], 'Action tidak dikenali.', 400);
    } catch (Throwable $e) {
        pwaPushJson(false, [], 'Galat: ' . $e->getMessage(), 500);
    }
}
