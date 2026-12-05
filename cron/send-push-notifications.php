<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — CRON DISPATCHER NOTIFIKASI SHALAT & PEMBARUAN APK (PWA PUSH)
 * ==============================================================================
 * Jalankan setiap 1 menit di cPanel Cron Jobs:
 *   * * * * * /usr/local/bin/php /home/uofruaju/public_html/cron/send-push-notifications.php >/dev/null 2>&1
 * ==============================================================================
 */

date_default_timezone_set('Asia/Jakarta');

if (!defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/api/pwa-push.php';

try {
    $pdo = getDBConnection();
    $res = ilmunaDispatchDuePwaPushes($pdo);
    echo json_encode(['success' => true, 'summary' => $res], JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Cron Push Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
