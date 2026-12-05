<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — ZERO-DEPENDENCY PURE PHP WEB PUSH ENGINE (RFC 8291 & RFC 8292)
 * ==============================================================================
 * Mengirim notifikasi Push nyata ke PWA (Android Chrome, Desktop Chrome/Edge/Firefox)
 * bahkan ketika aplikasi PWA maupun browser sedang ditutup penuh.
 *
 * Fitur:
 * - Auto-generate & simpan pasangan kunci VAPID (EC prime256v1) di `app_settings`
 * - Enkripsi payload standar RFC 8291 (`aes128gcm`) murni menggunakan OpenSSL PHP
 * - Penandatanganan JWT VAPID (ES256) standar RFC 8292
 * - Manajemen tabel `pwa_push_subscriptions` untuk notifikasi Shalat (per daerah)
 *   dan notifikasi Pembaruan APK/Sistem.
 * ==============================================================================
 */

if (!function_exists('ilmunaB64UrlEncode')) {
    function ilmunaB64UrlEncode(string $bin): string {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}

if (!function_exists('ilmunaB64UrlDecode')) {
    function ilmunaB64UrlDecode(string $str): string {
        $pad = strlen($str) % 4;
        if ($pad) $str .= str_repeat('=', 4 - $pad);
        return (string)base64_decode(strtr($str, '-_', '+/'));
    }
}

if (!function_exists('ensurePwaPushSchema')) {
    function ensurePwaPushSchema(PDO $pdo): void {
        static $done = false;
        if ($done) return;
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            $done = true;
            return;
        }
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `pwa_push_subscriptions` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `endpoint_hash` CHAR(64) NOT NULL,
                `endpoint` TEXT NOT NULL,
                `p256dh` VARCHAR(255) NOT NULL,
                `auth_token` VARCHAR(255) NOT NULL,
                `user_id` INT(11) DEFAULT NULL,
                `user_role` VARCHAR(40) DEFAULT NULL,
                `latitude` DECIMAL(10,6) DEFAULT NULL,
                `longitude` DECIMAL(10,6) DEFAULT NULL,
                `kota_id` VARCHAR(20) DEFAULT NULL,
                `city_label` VARCHAR(120) DEFAULT NULL,
                `notify_prayer` TINYINT(1) NOT NULL DEFAULT 1,
                `notify_update` TINYINT(1) NOT NULL DEFAULT 1,
                `last_notified_update_code` INT(11) NOT NULL DEFAULT 0,
                `last_prayer_sent_key` VARCHAR(40) DEFAULT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `user_agent` VARCHAR(255) DEFAULT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_pwa_endpoint_hash` (`endpoint_hash`),
                KEY `idx_pwa_active` (`is_active`),
                KEY `idx_pwa_user` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $done = true;
    }
}

if (!function_exists('ilmunaOpenSslEcOptions')) {
    /**
     * Resolusi opsi OpenSSL EC prime256v1 lintas OS (Linux cPanel + Windows Laragon/XAMPP).
     * Di Windows, openssl_pkey_new/export memerlukan path `config` openssl.cnf yang valid.
     */
    function ilmunaOpenSslEcOptions(): array {
        $opts = [
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];
        if (DIRECTORY_SEPARATOR === '\\') {
            $candidates = array_filter([
                getenv('OPENSSL_CONF') ?: null,
                dirname(PHP_BINARY) . '\\extras\\ssl\\openssl.cnf',
                dirname(PHP_BINARY) . '\\openssl.cnf',
                'C:\\laragon\\bin\\php\\openssl.cnf',
            ]);
            $found = null;
            foreach ($candidates as $cand) {
                if (is_file($cand)) {
                    $found = $cand;
                    break;
                }
            }
            if ($found === null) {
                $fallbackCnf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ilmuna_minimal_openssl.cnf';
                if (!is_file($fallbackCnf)) {
                    @file_put_contents($fallbackCnf, "openssl_conf = openssl_init\n[openssl_init]\n[req]\ndistinguished_name = req_dn\n[req_dn]\n");
                }
                if (is_file($fallbackCnf)) {
                    $found = $fallbackCnf;
                }
            }
            if ($found !== null) {
                $opts['config'] = $found;
            }
        }
        return $opts;
    }
}

if (!function_exists('ilmunaGetOrCreateVapidKeys')) {
    /**
     * Menghasilkan / mengambil pasangan kunci VAPID EC prime256v1 (uncompressed 65-byte public key + PEM private key).
     */
    function ilmunaGetOrCreateVapidKeys(PDO $pdo): array {
        $cachePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ilmuna_vapid_keys.json';

        // 1. Cek dari app_settings terlebih dahulu
        try {
            $st = $pdo->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('pwa_vapid_public_key', 'pwa_vapid_private_pem')");
            $st->execute();
            $kv = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $kv[$r['setting_key']] = $r['setting_value'];
            }
            if (!empty($kv['pwa_vapid_public_key']) && !empty($kv['pwa_vapid_private_pem'])) {
                return [
                    'public_key'  => $kv['pwa_vapid_public_key'],
                    'private_pem' => $kv['pwa_vapid_private_pem'],
                ];
            }
        } catch (Throwable $ignore) {}

        // 2. Cek file fallback
        if (is_file($cachePath)) {
            $dec = json_decode((string)@file_get_contents($cachePath), true);
            if (!empty($dec['public_key']) && !empty($dec['private_pem'])) {
                return $dec;
            }
        }

        // 3. Generate pasangan kunci EC prime256v1 baru
        $ecOpts = ilmunaOpenSslEcOptions();
        $res = openssl_pkey_new($ecOpts);
        if (!$res) {
            throw new RuntimeException('OpenSSL gagal membuat kunci EC prime256v1 untuk VAPID Web Push.');
        }
        $privatePem = '';
        if (!openssl_pkey_export($res, $privatePem, null, $ecOpts) || $privatePem === '') {
            throw new RuntimeException('OpenSSL gagal mengekspor kunci privat VAPID Web Push.');
        }
        $det = openssl_pkey_get_details($res);
        $x = str_pad((string)$det['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad((string)$det['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $pubUncompressed = "\x04" . $x . $y;
        $publicKeyB64 = ilmunaB64UrlEncode($pubUncompressed);

        $keys = [
            'public_key'  => $publicKeyB64,
            'private_pem' => $privatePem,
        ];

        // Simpan ke app_settings (toleran variasi skema kolom)
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM app_settings")->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('setting_key', $cols, true) && in_array('setting_value', $cols, true)) {
                $ins = $pdo->prepare("
                    INSERT INTO app_settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                $ins->execute(['pwa_vapid_public_key', $publicKeyB64]);
                $ins->execute(['pwa_vapid_private_pem', $privatePem]);
            }
        } catch (Throwable $ignore) {}

        @file_put_contents($cachePath, json_encode($keys), LOCK_EX);
        return $keys;
    }
}

if (!function_exists('ilmunaDerSigToRawEs256')) {
    /**
     * Konversi tanda tangan ASN.1 DER OpenSSL ECDSA menjadi format mentah 64-byte (R || S) untuk JWT ES256.
     */
    function ilmunaDerSigToRawEs256(string $der): string {
        $pos = 0;
        if (ord($der[$pos++]) !== 0x30) throw new RuntimeException('Invalid DER signature');
        $len = ord($der[$pos++]);
        if ($len & 0x80) $pos += ($len & 0x7F);

        if (ord($der[$pos++]) !== 0x02) throw new RuntimeException('Invalid DER R');
        $rLen = ord($der[$pos++]);
        $r = substr($der, $pos, $rLen);
        $pos += $rLen;

        if (ord($der[$pos++]) !== 0x02) throw new RuntimeException('Invalid DER S');
        $sLen = ord($der[$pos++]);
        $s = substr($der, $pos, $sLen);

        $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
        return substr($r, -32) . substr($s, -32);
    }
}

if (!function_exists('ilmunaEcPublicPointToPem')) {
    /**
     * Bungkus uncompressed 65-byte P-256 public key menjadi SPKI PEM agar bisa dipakai openssl_pkey_derive().
     */
    function ilmunaEcPublicPointToPem(string $uncompressed65): string {
        // DER SubjectPublicKeyInfo header untuk EC prime256v1 uncompressed key (26 byte)
        $derPrefix = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
        $der = $derPrefix . $uncompressed65;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }
}

if (!function_exists('ilmunaHkdfSha256')) {
    function ilmunaHkdfSha256(string $salt, string $ikm, string $info, int $length): string {
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $okm = '';
        $t = '';
        $counter = 1;
        while (strlen($okm) < $length) {
            $t = hash_hmac('sha256', $t . $info . chr($counter), $prk, true);
            $okm .= $t;
            $counter++;
        }
        return substr($okm, 0, $length);
    }
}

if (!function_exists('ilmunaEncryptWebPushPayload')) {
    /**
     * Enkripsi payload JSON sesuai RFC 8291 (Content-Encoding: aes128gcm).
     */
    function ilmunaEncryptWebPushPayload(string $payload, string $clientPubB64, string $clientAuthB64): string {
        $userPubRaw  = ilmunaB64UrlDecode($clientPubB64);
        $userAuthRaw = ilmunaB64UrlDecode($clientAuthB64);
        if (strlen($userPubRaw) !== 65 || strlen($userAuthRaw) !== 16) {
            throw new RuntimeException('Kunci langganan Push (p256dh/auth) tidak valid.');
        }

        // Ephemeral server EC P-256 keypair
        $localKey = openssl_pkey_new(ilmunaOpenSslEcOptions());
        if (!$localKey) {
            throw new RuntimeException('Gagal membuat ephemeral EC keypair untuk Web Push.');
        }
        $localDet = openssl_pkey_get_details($localKey);
        $lx = str_pad((string)$localDet['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $ly = str_pad((string)$localDet['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $serverPubRaw = "\x04" . $lx . $ly;

        $peerPubKey = openssl_pkey_get_public(ilmunaEcPublicPointToPem($userPubRaw));
        if (!$peerPubKey) {
            throw new RuntimeException('Gagal memuat public key pelanggan Push.');
        }

        $sharedSecret = openssl_pkey_derive($peerPubKey, $localKey, 32);
        if ($sharedSecret === false) {
            throw new RuntimeException('ECDH key derivation gagal.');
        }

        $salt = random_bytes(16);

        // RFC 8291 §3.3
        $keyInfo = "WebPush: info\x00" . $userPubRaw . $serverPubRaw;
        $ikm     = ilmunaHkdfSha256($userAuthRaw, $sharedSecret, $keyInfo, 32);
        $cek     = ilmunaHkdfSha256($salt, $ikm, "Content-Encoding: aes128gcm\x00", 16);
        $nonce   = ilmunaHkdfSha256($salt, $ikm, "Content-Encoding: nonce\x00", 12);

        $padded = $payload . "\x02"; // delimiter akhir record
        $tag = '';
        $ciphertext = openssl_encrypt($padded, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ciphertext === false) {
            throw new RuntimeException('Enkripsi AES-128-GCM gagal.');
        }

        // Header aes128gcm: salt(16) || rs(4, big-endian uint32 = 4096) || idlen(1 = 65) || keyid(65)
        $header = $salt . pack('N', 4096) . chr(65) . $serverPubRaw;
        return $header . $ciphertext . $tag;
    }
}

if (!function_exists('ilmunaSendWebPush')) {
    /**
     * Kirim satu pesan Web Push (VAPID + aes128gcm) ke endpoint browser.
     * Return: ['ok' => bool, 'status' => int, 'expired' => bool, 'error' => string]
     */
    function ilmunaSendWebPush(array $sub, array $payloadArr, array $vapidKeys, string $subject = 'mailto:noreply@ilmuna.my.id'): array {
        $endpoint = trim((string)($sub['endpoint'] ?? ''));
        if ($endpoint === '') {
            return ['ok' => false, 'status' => 0, 'expired' => true, 'error' => 'Endpoint kosong'];
        }
        $parts = parse_url($endpoint);
        $aud = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . (!empty($parts['port']) ? ':' . $parts['port'] : '');

        // Buat VAPID JWT (ES256)
        $jwtHeader  = ilmunaB64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $jwtPayload = ilmunaB64UrlEncode(json_encode([
            'aud' => $aud,
            'exp' => time() + 43200,
            'sub' => $subject,
        ]));
        $unsigned = $jwtHeader . '.' . $jwtPayload;

        $privKey = openssl_pkey_get_private($vapidKeys['private_pem']);
        if (!$privKey || !openssl_sign($unsigned, $derSig, $privKey, OPENSSL_ALGO_SHA256)) {
            return ['ok' => false, 'status' => 0, 'expired' => false, 'error' => 'Gagal menandatangani VAPID JWT'];
        }
        $jwt = $unsigned . '.' . ilmunaB64UrlEncode(ilmunaDerSigToRawEs256($derSig));

        try {
            $body = ilmunaEncryptWebPushPayload(
                json_encode($payloadArr, JSON_UNESCAPED_UNICODE),
                (string)$sub['p256dh'],
                (string)$sub['auth_token']
            );
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 0, 'expired' => false, 'error' => $e->getMessage()];
        }

        $headers = [
            'Content-Type: application/octet-stream',
            'Content-Encoding: aes128gcm',
            'TTL: 3600',
            'Urgency: high',
            'Authorization: vapid t=' . $jwt . ', k=' . $vapidKeys['public_key'],
            'Content-Length: ' . strlen($body),
        ];

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $respBody = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        $ok = ($httpCode >= 200 && $httpCode < 300);
        $expired = in_array($httpCode, [404, 410], true);
        return [
            'ok'      => $ok,
            'status'  => $httpCode,
            'expired' => $expired,
            'error'   => $ok ? '' : ($curlErr ?: "HTTP {$httpCode}: " . substr((string)$respBody, 0, 120)),
        ];
    }
}
