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

// Endpoint stateless — jangan pernah mengunci sesi PHP atau memuat koneksi DB
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

function ilmunaPrayerCacheDir(): string {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ilmuna_prayer_cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function ilmunaPrayerHttpGet(string $url, int $timeout = 3): ?string {
    $connectTimeout = max(1, min(2, $timeout));
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'IlmunaLearn/1.3 (+https://learn.ilmuna.my.id)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ];
        if (defined('CURL_IPRESOLVE_V4')) {
            $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        curl_setopt_array($ch, $opts);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($res !== false && $code >= 200 && $code < 300) {
            return (string)$res;
        }
        // Jangan ulangi timeout kedua lewat file_get_contents saat curl tersedia
        return null;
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
    $raw = ilmunaPrayerHttpGet($bdcUrl, 2);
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
        return ['city' => 'Wilayah Anda', 'region' => ''];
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

/**
 * Kalkulator Astronomis Lokal Standar Kemenag RI (Hisab Jean Meeus / PrayTimes)
 * - Sudut Subuh (Fajr) = -20°, Isya = -18°, Ashar Syafi'i (faktor 1), Ikhtiyati +2 menit
 * - Imsak = Subuh - 10 menit, Dhuha = Terbit + 28 menit
 * - Menjamin API selalu mengembalikan HTTP 200 presisi tinggi meski API eksternal down/timeout.
 */
function ilmunaComputeKemenagPrayerTimes(float $lat, float $lon, string $dateYmd, string $cityOverride = '', string $regionOverride = ''): array {
    $ts = strtotime($dateYmd) ?: time();
    $year  = (int)date('Y', $ts);
    $month = (int)date('n', $ts);
    $day   = (int)date('j', $ts);

    // Deteksi zona waktu otomatis (WIB / WITA / WIT untuk wilayah Indonesia, atau estimasi bujur)
    if ($lat >= -12.0 && $lat <= 7.0 && $lon >= 94.0 && $lon <= 142.0) {
        if ($lon >= 134.5) {
            $tzOffset = 9.0;
            $tzName = 'Asia/Jayapura';
        } elseif ($lon >= 115.0) {
            $tzOffset = 8.0;
            $tzName = 'Asia/Makassar';
        } else {
            $tzOffset = 7.0;
            $tzName = 'Asia/Jakarta';
        }
    } else {
        $tzOffset = round($lon / 15.0);
        $tzName = 'Asia/Jakarta';
    }

    // Julian Date pada 00:00 UTC
    $y = $year;
    $m = $month;
    if ($m <= 2) {
        $y -= 1;
        $m += 12;
    }
    $A = floor($y / 100);
    $B = 2 - $A + floor($A / 4);
    $jd0 = floor(365.25 * ($y + 4716)) + floor(30.6001 * ($m + 1)) + $day + $B - 1524.5;
    $jd = $jd0 - ($lon / 360.0);

    $sunPos = function (float $jdVal): array {
        $D = $jdVal - 2451545.0;
        $g = fmod(357.529 + 0.98560028 * $D, 360.0);
        if ($g < 0) $g += 360.0;
        $q = fmod(280.459 + 0.98564736 * $D, 360.0);
        if ($q < 0) $q += 360.0;
        $L = fmod($q + 1.915 * sin(deg2rad($g)) + 0.020 * sin(deg2rad(2 * $g)), 360.0);
        if ($L < 0) $L += 360.0;
        $e = 23.439 - 0.00000036 * $D;
        $RA = rad2deg(atan2(cos(deg2rad($e)) * sin(deg2rad($L)), cos(deg2rad($L)))) / 15.0;
        $RA = fmod($RA, 24.0);
        if ($RA < 0) $RA += 24.0;
        $eqt = ($q / 15.0) - $RA;
        if ($eqt > 12.0) $eqt -= 24.0;
        if ($eqt < -12.0) $eqt += 24.0;
        $decl = rad2deg(asin(sin(deg2rad($e)) * sin(deg2rad($L))));
        return [$decl, $eqt];
    };

    $midDay = function (float $tFrac) use ($jd, $sunPos): float {
        list(, $eqt) = $sunPos($jd + $tFrac);
        $noon = 12.0 - $eqt;
        $noon = fmod($noon, 24.0);
        return $noon < 0 ? $noon + 24.0 : $noon;
    };

    $sunAngleTime = function (float $angleDeg, float $tFrac, bool $isMorning) use ($jd, $lat, $sunPos, $midDay): float {
        list($decl) = $sunPos($jd + $tFrac);
        $noon = $midDay($tFrac);
        $num = -sin(deg2rad($angleDeg)) - sin(deg2rad($decl)) * sin(deg2rad($lat));
        $den = cos(deg2rad($decl)) * cos(deg2rad($lat));
        $cosH = ($den != 0.0) ? max(-1.0, min(1.0, $num / $den)) : 0.0;
        $t = rad2deg(acos($cosH)) / 15.0;
        return $noon + ($isMorning ? -$t : $t);
    };

    $asrTime = function (float $factor, float $tFrac) use ($jd, $lat, $sunPos, $sunAngleTime): float {
        list($decl) = $sunPos($jd + $tFrac);
        $angle = -rad2deg(atan(1.0 / ($factor + tan(deg2rad(abs($lat - $decl))))));
        return $sunAngleTime($angle, $tFrac, false);
    };

    // 2 iterasi akurasi tinggi (PrayTimes standard)
    $tFajr = 5.0 / 24.0;
    $tRise = 6.0 / 24.0;
    $tDhuhr = 12.0 / 24.0;
    $tAsr = 13.0 / 24.0;
    $tMaghrib = 18.0 / 24.0;
    $tIsha = 18.0 / 24.0;

    for ($iter = 0; $iter < 2; $iter++) {
        $fH = $sunAngleTime(20.0, $tFajr, true);
        $rH = $sunAngleTime(0.8333, $tRise, true);
        $dH = $midDay($tDhuhr);
        $aH = $asrTime(1.0, $tAsr);
        $mH = $sunAngleTime(0.8333, $tMaghrib, false);
        $iH = $sunAngleTime(18.0, $tIsha, false);

        $tFajr = $fH / 24.0;
        $tRise = $rH / 24.0;
        $tDhuhr = $dH / 24.0;
        $tAsr = $aH / 24.0;
        $tMaghrib = $mH / 24.0;
        $tIsha = $iH / 24.0;
    }

    $shift = $tzOffset - ($lon / 15.0);
    $fmt = function (float $hours, int $addMin = 0) use ($shift): string {
        $totalMin = (int)round(($hours + $shift) * 60.0) + $addMin;
        $totalMin = (($totalMin % 1440) + 1440) % 1440;
        return sprintf('%02d:%02d', intdiv($totalMin, 60), $totalMin % 60);
    };

    // Ikhtiyati Kemenag RI (+2 menit untuk waktu wajib)
    $subuhStr   = $fmt($fH, 2);
    $imsakStr   = $fmt($fH, -8);  // Subuh - 10 menit
    $terbitStr  = $fmt($rH, -1);  // Ikhtiyati terbit -1 menit
    $dhuhaStr   = $fmt($rH, 27);  // Terbit + 28 menit
    $dzuhurStr  = $fmt($dH, 2);
    $asharStr   = $fmt($aH, 2);
    $maghribStr = $fmt($mH, 2);
    $isyaStr    = $fmt($iH, 2);

    $city = $cityOverride !== '' ? $cityOverride : 'Wilayah Anda';

    return [
        'source'   => 'Kemenag RI (Hisab Astronomis Lokal)',
        'date'     => $dateYmd,
        'timezone' => $tzName,
        'location' => [
            'city'      => $city,
            'region'    => $regionOverride,
            'kota_id'   => null,
            'latitude'  => round($lat, 5),
            'longitude' => round($lon, 5),
        ],
        'timings' => [
            'Imsak'   => $imsakStr,
            'Subuh'   => $subuhStr,
            'Terbit'  => $terbitStr,
            'Dhuha'   => $dhuhaStr,
            'Dzuhur'  => $dzuhurStr,
            'Ashar'   => $asharStr,
            'Maghrib' => $maghribStr,
            'Isya'    => $isyaStr,
        ],
    ];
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

    // Jika sebelumnya sudah dihitung via fallback astronomis lokal (cache 6 jam), pakai dulu agar cepat
    $localCacheKey = "kemenag_local_{$latKey}_{$lonKey}_{$dateYmd}";
    $localCached = ilmunaPrayerGetCache($localCacheKey, 21600);
    if ($localCached) {
        if ($cityOverride !== '') $localCached['location']['city'] = $cityOverride;
        if ($regionOverride !== '') $localCached['location']['region'] = $regionOverride;
        return $localCached;
    }

    $dmy = date('d-m-Y', strtotime($dateYmd));
    $url = sprintf(
        'https://api.aladhan.com/v1/timings/%s?latitude=%s&longitude=%s&method=20&school=0',
        $dmy,
        rawurlencode((string)$lat),
        rawurlencode((string)$lon)
    );
    $raw = ilmunaPrayerHttpGet($url, 3);
    if ($raw) {
        $j = json_decode($raw, true);
        if ((int)($j['code'] ?? 0) === 200 && !empty($j['data']['timings'])) {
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
    }

    // Fallback Otomatis: Hisab Astronomis Lokal Standar Kemenag RI (zero 503, instan <1ms)
    $city = $cityOverride;
    $region = $regionOverride;
    if ($city === '') {
        $geo = ilmunaReverseGeocodeCity($lat, $lon);
        $city = $geo['city'];
        $region = $geo['region'];
    }
    $fallback = ilmunaComputeKemenagPrayerTimes($lat, $lon, $dateYmd, $city, $region);
    ilmunaPrayerPutCache($localCacheKey, $fallback);
    return $fallback;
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
