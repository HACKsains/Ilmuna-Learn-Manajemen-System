<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — UNIFIED EXAM BROWSER BACKGROUND NOTIFICATIONS API
 * ==============================================================================
 * Dipanggil secara berkala di latar belakang oleh Android Exam Browser
 * (BackgroundUpdateReceiver + BackgroundSyncJobService) meski APK ditutup penuh.
 *
 * Mengembalikan:
 *   1. `update`        : Metadata versi APK terbaru (dari assets/apk/changelog.json)
 *   2. `notifications` : Daftar pesan/pengumuman terbaru untuk ditampilkan sebagai
 *                        notifikasi gaya pesan masuk WhatsApp (ikon Gunungan).
 * ==============================================================================
 */

if (!defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

date_default_timezone_set('Asia/Jakarta');

if (php_sapi_name() !== 'cli' && !headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    exit(0);
}

$rootDir = dirname(__DIR__);
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'learn.ilmuna.my.id';
$scriptDir = (php_sapi_name() === 'cli')
    ? ''
    : str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/exam-notifications.php')));
$basePath = rtrim($scriptDir, '/');
if ($basePath === '.' || $basePath === '' || $basePath[0] !== '/') {
    $basePath = '';
}
$baseUrl = "{$protocol}://{$host}{$basePath}";

// 1. Metadata Pembaruan APK Terbaru
$changelogFile = $rootDir . '/assets/apk/changelog.json';
$apkMeta = [
    'versionCode' => 0,
    'versionName' => '',
    'fileName'    => 'ilmuna-exam-browser-release.apk',
    'downloadUrl' => "{$baseUrl}/assets/apk/ilmuna-exam-browser-release.apk",
    'changelog'   => '',
    'fileSize'    => '',
    'sha256'      => '',
    'hasApkFile'  => false,
    'updatedAt'   => '',
];

if (is_file($changelogFile)) {
    $j = json_decode((string)@file_get_contents($changelogFile), true);
    if (is_array($j)) {
        $fileName = trim((string)($j['fileName'] ?? 'ilmuna-exam-browser-release.apk'));
        $apkPath  = $rootDir . '/assets/apk/' . basename($fileName);
        $hasApk   = is_file($apkPath) && filesize($apkPath) > 100000;
        $realSize = $hasApk ? sprintf('%.2f MB', filesize($apkPath) / 1048576) : (string)($j['fileSize'] ?? '');
        $realSha  = $hasApk ? strtoupper((string)@hash_file('sha256', $apkPath)) : (string)($j['sha256'] ?? '');
        $apkMeta = [
            'versionCode' => (int)($j['versionCode'] ?? 0),
            'versionName' => (string)($j['versionName'] ?? ''),
            'fileName'    => $fileName,
            'downloadUrl' => "{$baseUrl}/assets/apk/" . rawurlencode(basename($fileName)),
            'changelog'   => (string)($j['changelog'] ?? ''),
            'fileSize'    => $realSize,
            'sha256'      => $realSha,
            'hasApkFile'  => $hasApk,
            'updatedAt'   => (string)($j['updatedAt'] ?? ''),
        ];
    }
}

// 2. Daftar Notifikasi / Pengumuman Umum Terbaru dari Database (Opsional & Aman)
$notifications = [];
try {
    require_once $rootDir . '/config.php';
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo instanceof PDO && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            // Cek broadcast khusus di app_settings (key: apk_broadcast_notifications berupa JSON array)
            try {
                $st = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'apk_broadcast_notifications' LIMIT 1");
                $st->execute();
                $rawBc = $st->fetchColumn();
                if ($rawBc) {
                    $decoded = json_decode((string)$rawBc, true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $item) {
                            if (!is_array($item)) continue;
                            $id = trim((string)($item['id'] ?? ''));
                            $msg = trim((string)($item['message'] ?? $item['body'] ?? ''));
                            if ($id === '' || $msg === '') continue;
                            if (!empty($item['expires_at']) && strtotime((string)$item['expires_at']) < time()) continue;
                            $notifications[] = [
                                'id'        => 'bc_' . $id,
                                'sender'    => trim((string)($item['sender'] ?? 'Ilmuna Learn')) ?: 'Ilmuna Learn',
                                'title'     => trim((string)($item['title'] ?? 'Pengumuman Ilmuna')),
                                'message'   => $msg,
                                'timestamp' => !empty($item['timestamp']) ? (int)$item['timestamp'] : time() * 1000,
                            ];
                        }
                    }
                }
            } catch (Throwable $ignore) {}
        }
    }
} catch (Throwable $ignore) {}

echo json_encode([
    'success'       => true,
    'serverTime'    => date('Y-m-d H:i:s'),
    'update'        => $apkMeta,
    'notifications' => array_slice($notifications, 0, 10),
], JSON_UNESCAPED_UNICODE);
