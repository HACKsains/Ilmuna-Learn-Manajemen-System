<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — UNIFIED PRAYER TIMES API (KEMENAG RI: ALADHAN METHOD 20 & MYQURAN V2)
 * ==============================================================================
 * Digunakan oleh:
 *   1. Aplikasi Native Android Ilmuna Exam Browser (pengingat shalat latar belakang)
 *   2. PWA Ilmuna Learn (Service Worker & Web Push notifikasi waktu shalat)
 *
 * Endpoints:
 *   GET ?action=cities&q=bojonegoro              -> Daftar & pencarian Kab/Kota (MyQuran Kemenag RI)
 *   GET ?lat=-7.15&lon=111.88[&tomorrow=1]       -> Jadwal shalat berdasarkan GPS/koordinat (Aladhan Method 20)
 *   GET ?kota_id=1604[&tomorrow=1]               -> Jadwal shalat berdasarkan ID Kota Kemenag (MyQuran v2)
 *   GET ?[tomorrow=1]                            -> Fallback lokasi default dari tabel identitas_sekolah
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
    header('Cache-Control: public, max-age=300');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    exit(0);
}

require_once __DIR__ . '/../config.php';

function ilmunaPrayerCacheDir(): string {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ilmuna_prayer_cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function ilmunaPrayerHttpGet(string $url, int $timeout = 8): ?string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'IlmunaLearn/1.3 (+https://learn.ilmuna.my.id)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($res !== false && $code >= 200 && $code < 300) {
            return (string)$res;
        }
    }
    $ctx = stream_context_create([
        'http' => [
            'timeout' => $timeout,
            'header'  => "User-Agent: IlmunaLearn/1.3\r\nAccept: application/json\r\n",
        ],
        'ssl' => [
            'verify_peer'      => false,
            'verify_peer_name' => false,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    return ($raw !== false) ? (string)$raw : null;
}

function ilmunaPrayerGetCache(string $key, int $ttlSeconds) {
    $file = ilmunaPrayerCacheDir() . DIRECTORY_SEPARATOR . preg_replace('/[^A-Za-z0-9._-]/', '_', $key) . '.json';
    if (is_file($file) && (time() - filemtime($file)) < $ttlSeconds) {
        $raw = @file_get_contents($file);
        if ($raw !== false) {
            $dec = json_decode($raw, true);
            if (is_array($dec)) return $dec;
        }
    }
    return null;
}

function ilmunaPrayerPutCache(string $key, array $data): void {
    $file = ilmunaPrayerCacheDir() . DIRECTORY_SEPARATOR . preg_replace('/[^A-Za-z0-9._-]/', '_', $key) . '.json';
    @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function ilmunaCleanTimeStr(?string $raw): string {
    if (!$raw) return '';
    if (preg_match('/(\d{1,2}:\d{2})/', $raw, $m)) {
        $parts = explode(':', $m[1]);
        return str_pad($parts[0], 2, '0', STR_PAD_LEFT) . ':' . $parts[1];
    }
    return trim($raw);
}

function ilmunaReverseGeocodeCity(float $lat, float $lon): array {
    $gridKey = 'revgeo_' . number_format($lat, 2, '.', '') . '_' . number_format($lon, 2, '.', '');
    $cached = ilmunaPrayerGetCache($gridKey, 86400 * 7);
    if ($cached) return $cached;

    $city = '';
    $region = '';

    // Primary: BigDataCloud Free Reverse Geocode (no API key, Indonesian labels)
    $bdcUrl = sprintf(
        'https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=%s&longitude=%s&localityLanguage=id',
        rawurlencode((string)$lat),
        rawurlencode((string)$lon)
    );
    $raw = ilmunaPrayerHttpGet($bdcUrl, 6);
    if ($raw) {
        $j = json_decode($raw, true);
        if (is_array($j)) {
            $city = trim((string)($j['city'] ?? $j['locality'] ?? ''));
            $region = trim((string)($j['principalSubdivision'] ?? ''));
            if ($city === '' && !empty($j['localityInfo']['administrative'])) {
                foreach ($j['localityInfo']['administrative'] as $adm) {
                    if ((int)($adm['adminLevel'] ?? 0) === 5 || (int)($adm['adminLevel'] ?? 0) === 6) {
                        $city = trim((string)($adm['name'] ?? ''));
                        if ($city !== '') break;
                    }
                }
            }
        }
    }

    if ($city === '') {
        $city = 'Wilayah Anda';
    }
    $out = ['city' => $city, 'region' => $region];
    ilmunaPrayerPutCache($gridKey, $out);
    return $out;
}

function ilmunaFetchMyQuranCities(): array {
    $cached = ilmunaPrayerGetCache('myquran_cities_v2', 86400 * 7);
    if ($cached) return $cached;

    $raw = ilmunaPrayerHttpGet('https://api.myquran.com/v2/sholat/kota/semua', 10);
    if ($raw) {
        $j = json_decode($raw, true);
        if (!empty($j['status']) && !empty($j['data']) && is_array($j['data'])) {
            $list = [];
            foreach ($j['data'] as $c) {
                $id = trim((string)($c['id'] ?? ''));
                $lokasi = trim((string)($c['lokasi'] ?? ''));
                if ($id !== '' && $lokasi !== '') {
                    $list[] = ['id' => $id, 'lokasi' => $lokasi];
                }
            }
            if (!empty($list)) {
                ilmunaPrayerPutCache('myquran_cities_v2', $list);
                return $list;
            }
        }
    }

    // Tidak ada hardcode daftar kota; kembalikan array kosong bila jaringan terbatas
    return [];
}

function ilmunaFetchPrayerByKotaId(string $kotaId, string $dateYmd): ?array {
    $kotaId = preg_replace('/[^0-9]/', '', $kotaId);
    if ($kotaId === '') return null;

    $cacheKey = "myquran_{$kotaId}_{$dateYmd}";
    $cached = ilmunaPrayerGetCache($cacheKey, 86400);
    if ($cached) return $cached;

    $url = "https://api.myquran.com/v2/sholat/jadwal/{$kotaId}/{$dateYmd}";
    $raw = ilmunaPrayerHttpGet($url, 8);
    if (!$raw) return null;

    $j = json_decode($raw, true);
    if (empty($j['status']) || empty($j['data']['jadwal'])) return null;

    $jd = $j['data']['jadwal'];
    $result = [
        'source'   => 'Kemenag RI (MyQuran API v2)',
        'date'     => $dateYmd,
        'location' => [
            'city'      => ucwords(strtolower(trim((string)($j['data']['lokasi'] ?? 'Indonesia')))),
            'region'    => ucwords(strtolower(trim((string)($j['data']['daerah'] ?? '')))),
            'kota_id'   => $kotaId,
            'latitude'  => null,
            'longitude' => null,
        ],
        'timings' => [
            'Imsak'   => ilmunaCleanTimeStr($jd['imsak'] ?? ''),
            'Subuh'   => ilmunaCleanTimeStr($jd['subuh'] ?? ''),
            'Terbit'  => ilmunaCleanTimeStr($jd['terbit'] ?? ''),
            'Dhuha'   => ilmunaCleanTimeStr($jd['dhuha'] ?? ''),
            'Dzuhur'  => ilmunaCleanTimeStr($jd['dzuhur'] ?? ''),
            'Ashar'   => ilmunaCleanTimeStr($jd['ashar'] ?? ''),
            'Maghrib' => ilmunaCleanTimeStr($jd['maghrib'] ?? ''),
            'Isya'    => ilmunaCleanTimeStr($jd['isya'] ?? ''),
        ],
    ];
    ilmunaPrayerPutCache($cacheKey, $result);
    return $result;
}

function ilmunaFetchPrayerByCoords(float $lat, float $lon, string $dateYmd, string $cityOverride = '', string $regionOverride = ''): ?array {
    $latKey = number_format($lat, 2, '.', '');
    $lonKey = number_format($lon, 2, '.', '');
    $cacheKey = "aladhan20_{$latKey}_{$lonKey}_{$dateYmd}";
    $cached = ilmunaPrayerGetCache($cacheKey, 86400);
    if ($cached) {
        if ($cityOverride !== '') $cached['location']['city'] = $cityOverride;
        if ($regionOverride !== '') $cached['location']['region'] = $regionOverride;
        return $cached;
    }

    $dmy = date('d-m-Y', strtotime($dateYmd));
    $url = sprintf(
        'https://api.aladhan.com/v1/timings/%s?latitude=%s&longitude=%s&method=20&school=0',
        $dmy,
        rawurlencode((string)$lat),
        rawurlencode((string)$lon)
    );
    $raw = ilmunaPrayerHttpGet($url, 8);
    if (!$raw) return null;

    $j = json_decode($raw, true);
    if ((int)($j['code'] ?? 0) !== 200 || empty($j['data']['timings'])) return null;

    $t = $j['data']['timings'];
    $tz = trim((string)($j['data']['meta']['timezone'] ?? 'Asia/Jakarta'));

    $city = $cityOverride;
    $region = $regionOverride;
    if ($city === '') {
        $geo = ilmunaReverseGeocodeCity($lat, $lon);
        $city = $geo['city'];
        $region = $geo['region'];
    }

    // Estimasi Dhuha = Terbit + 28 menit (standar Kemenag)
    $terbitStr = ilmunaCleanTimeStr($t['Sunrise'] ?? '');
    $dhuhaStr = '';
    if ($terbitStr !== '') {
        $ts = strtotime($dateYmd . ' ' . $terbitStr);
        if ($ts) $dhuhaStr = date('H:i', $ts + 28 * 60);
    }

    $result = [
        'source'   => 'Kemenag RI (Aladhan Method 20)',
        'date'     => $dateYmd,
        'timezone' => $tz,
        'location' => [
            'city'      => $city,
            'region'    => $region,
            'kota_id'   => null,
            'latitude'  => round($lat, 5),
            'longitude' => round($lon, 5),
        ],
        'timings' => [
            'Imsak'   => ilmunaCleanTimeStr($t['Imsak'] ?? ''),
            'Subuh'   => ilmunaCleanTimeStr($t['Fajr'] ?? ''),
            'Terbit'  => $terbitStr,
            'Dhuha'   => $dhuhaStr,
            'Dzuhur'  => ilmunaCleanTimeStr($t['Dhuhr'] ?? ''),
            'Ashar'   => ilmunaCleanTimeStr($t['Asr'] ?? ''),
            'Maghrib' => ilmunaCleanTimeStr($t['Maghrib'] ?? ''),
            'Isya'    => ilmunaCleanTimeStr($t['Isha'] ?? ''),
        ],
    ];
    ilmunaPrayerPutCache($cacheKey, $result);
    return $result;
}

/**
 * Resolusi jadwal shalat murni berdasarkan koordinat GPS aktual pengguna (tanpa hardcode daerah).
 */
function ilmunaResolvePrayerSchedule(?float $lat, ?float $lon, ?string $kotaId, string $dateYmd, string $cityOverride = ''): ?array {
    if ($lat !== null && $lon !== null && ($lat != 0.0 || $lon != 0.0)) {
        $res = ilmunaFetchPrayerByCoords($lat, $lon, $dateYmd, $cityOverride);
        if ($res) return $res;
    }
    if ($kotaId !== null && trim($kotaId) !== '') {
        $res = ilmunaFetchPrayerByKotaId($kotaId, $dateYmd);
        if ($res) return $res;
    }
    return null;
}

// Hanya jalankan HTTP router jika dipanggil langsung sebagai endpoint
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $action = trim((string)($_GET['action'] ?? 'schedule'));

    if ($action === 'cities') {
        $q = strtolower(trim((string)($_GET['q'] ?? '')));
        $cities = ilmunaFetchMyQuranCities();
        if ($q !== '') {
            $cities = array_values(array_filter($cities, function($c) use ($q) {
                return strpos(strtolower($c['lokasi']), $q) !== false || $c['id'] === $q;
            }));
        }
        echo json_encode([
            'success' => true,
            'count'   => count($cities),
            'cities'  => array_slice($cities, 0, 100),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $dateYmd = trim((string)($_GET['date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd)) {
        $dateYmd = date('Y-m-d');
    }
    $lat    = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
    $lon    = isset($_GET['lon']) && is_numeric($_GET['lon']) ? (float)$_GET['lon'] : null;
    $kotaId = isset($_GET['kota_id']) && trim((string)$_GET['kota_id']) !== '' ? trim((string)$_GET['kota_id']) : null;
    $cityIn = trim((string)($_GET['city'] ?? ''));
    $withTomorrow = ((int)($_GET['tomorrow'] ?? 0) === 1);

    if (($lat === null || $lon === null) && $kotaId === null) {
        echo json_encode([
            'success'   => false,
            'needs_gps' => true,
            'message'   => 'Lokasi GPS pengguna diperlukan untuk menentukan jadwal shalat sesuai posisi Anda.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $todayData = ilmunaResolvePrayerSchedule($lat, $lon, $kotaId, $dateYmd, $cityIn);
    if (!$todayData) {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'message' => 'Gagal mengambil jadwal shalat dari API Kemenag RI / Aladhan. Periksa koneksi internet server.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $resp = [
        'success'  => true,
        'source'   => $todayData['source'],
        'date'     => $todayData['date'],
        'timezone' => $todayData['timezone'] ?? 'Asia/Jakarta',
        'location' => $todayData['location'],
        'timings'  => $todayData['timings'],
    ];

    if ($withTomorrow) {
        $tomDate = date('Y-m-d', strtotime($dateYmd . ' +1 day'));
        $tomData = ilmunaResolvePrayerSchedule($lat, $lon, $kotaId, $tomDate, $todayData['location']['city'] ?? '');
        if ($tomData) {
            $resp['tomorrow'] = [
                'date'    => $tomData['date'],
                'timings' => $tomData['timings'],
            ];
        }
    }

    echo json_encode($resp, JSON_UNESCAPED_UNICODE);
    exit;
}
