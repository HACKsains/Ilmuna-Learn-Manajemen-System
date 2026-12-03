<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — SIGNED HMAC-SHA256 API EXPORT UNTUK ILMUNA SIAKAD
 * ==============================================================================
 * Endpoint : /api/siakad-sync.php
 * Keamanan : Zero-Trust HMAC-SHA256(METHOD\nPATH\nTIMESTAMP\nNONCE\nSHA256(BODY))
 *            + Timestamp skew +/- 300 detik + Nonce anti-replay + Constant-time hash_equals
 * Data     : identitas_sekolah, kelas, guru, siswa, orang_tua, orang_tua_siswa,
 *            users (beserta roles), dan rekap_nilai_siswa_mapel
 * ==============================================================================
 */

if (!defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Kunci sinkronisasi bersama Learn <-> SIAKAD (dapat dioverride di config.local.php)
if (!defined('SIAKAD_SYNC_PUBLIC_KEY')) {
    define('SIAKAD_SYNC_PUBLIC_KEY', 'pk_siakad_sync_9a4f2c8e1b6d3f7a0e5c8b2d4f6a1e3c');
}
if (!defined('SIAKAD_SYNC_PRIVATE_KEY')) {
    define('SIAKAD_SYNC_PRIVATE_KEY', 'sk_siakad_sync_7e2a9c4f1d8b5e3a6f0c9d2e4b7a1f8c3e6d9a2b5c8f1e4a7d0b3c6f9e2a5d8b');
}

function learn_siakad_json(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function learn_siakad_headers(): array {
    $h = [];
    if (function_exists('getallheaders')) {
        foreach ((array)@getallheaders() as $k => $v) {
            $h[strtolower(trim((string)$k))] = trim((string)$v);
        }
    }
    foreach ($_SERVER as $k => $v) {
        if (strpos($k, 'HTTP_') === 0) {
            $name = strtolower(str_replace('_', '-', substr($k, 5)));
            if (!isset($h[$name])) $h[$name] = trim((string)$v);
        }
    }
    return $h;
}

// 1. Verifikasi Zero-Trust HMAC-SHA256
$headers = learn_siakad_headers();
$pubKey  = $headers['x-siakad-public-key'] ?? '';
$ts      = $headers['x-siakad-timestamp']  ?? '';
$nonce   = $headers['x-siakad-nonce']      ?? '';
$sig     = strtolower($headers['x-siakad-signature'] ?? '');

if ($pubKey === '' || $ts === '' || $nonce === '' || $sig === '') {
    learn_siakad_json(['success' => false, 'code' => 'MISSING_HEADERS', 'message' => 'Header autentikasi HMAC tidak lengkap.'], 401);
}
if (!hash_equals(SIAKAD_SYNC_PUBLIC_KEY, $pubKey)) {
    learn_siakad_json(['success' => false, 'code' => 'INVALID_PUBLIC_KEY', 'message' => 'Public key SIAKAD tidak valid.'], 401);
}
if (!ctype_digit($ts) || abs(time() - (int)$ts) > 300) {
    learn_siakad_json(['success' => false, 'code' => 'TIMESTAMP_EXPIRED', 'message' => 'Timestamp di luar jendela 300 detik.'], 401);
}
if (!preg_match('/^[a-zA-Z0-9_\-]{16,128}$/', $nonce)) {
    learn_siakad_json(['success' => false, 'code' => 'INVALID_NONCE', 'message' => 'Format nonce tidak valid.'], 401);
}

$method  = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$rawBody = (string)file_get_contents('php://input');
$path    = '/api/siakad-sync';
$canonical = implode("\n", [$method, $path, $ts, $nonce, hash('sha256', $rawBody)]);
$expectedSig = hash_hmac('sha256', $canonical, SIAKAD_SYNC_PRIVATE_KEY);

if (!hash_equals($expectedSig, $sig)) {
    learn_siakad_json(['success' => false, 'code' => 'INVALID_SIGNATURE', 'message' => 'Signature HMAC-SHA256 tidak cocok.'], 401);
}

// 2. Anti-replay nonce check (file-based lightweight cache in temp dir)
$nonceDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ilmuna_siakad_nonces';
if (!is_dir($nonceDir)) {
    @mkdir($nonceDir, 0775, true);
}
$nonceFile = $nonceDir . DIRECTORY_SEPARATOR . hash('sha256', $nonce) . '.lock';
if (file_exists($nonceFile) && (time() - (int)@filemtime($nonceFile)) < 360) {
    learn_siakad_json(['success' => false, 'code' => 'REPLAY_DETECTED', 'message' => 'Nonce sudah digunakan (replay ditolak).'], 401);
}
@file_put_contents($nonceFile, (string)time(), LOCK_EX);

// 3. Ekspor & Mutasi Terautentikasi Data Master, Nilai, Kaldik Libur, dan Perizinan dari DB Ilmuna Learn
try {
    $pdo = getDBConnection();

    // 3A. Handle POST Actions (Approval Perizinan & Upsert Perizinan dari SIAKAD)
    if ($method === 'POST') {
        $req        = json_decode($rawBody, true);
        if (!is_array($req)) $req = $_POST;
        $postAction = trim((string)($req['post_action'] ?? ''));

        // A1. Proses Approval / Penolakan Izin Siswa dari SIAKAD
        if ($postAction === 'proses_approval_izin') {
            $idIzin    = (int)($req['id_izin'] ?? 0);
            $keputusan = strtolower(trim((string)($req['keputusan'] ?? '')));
            $catatan   = trim((string)($req['catatan_guru'] ?? ''));

            if ($idIzin <= 0 || !in_array($keputusan, ['approve', 'reject'], true)) {
                learn_siakad_json(['success' => false, 'message' => 'Parameter perizinan tidak lengkap.'], 400);
            }

            $stIz = $pdo->prepare("
                SELECT pz.*, s.nis, s.nisn, s.nama_lengkap
                FROM perizinan pz
                JOIN siswa s ON s.id = pz.id_siswa
                WHERE pz.id = :id
                LIMIT 1
            ");
            $stIz->execute(['id' => $idIzin]);
            $izin = $stIz->fetch(PDO::FETCH_ASSOC);
            if (!$izin) {
                learn_siakad_json(['success' => false, 'message' => 'Data perizinan tidak ditemukan di Ilmuna Learn.'], 404);
            }

            $pdo->beginTransaction();
            if ($keputusan === 'approve') {
                $statusAbs = ($izin['jenis_izin'] === 'Sakit') ? 'S' : 'I';
                $ketAbs    = '[' . $izin['jenis_izin'] . ' Disetujui via SIAKAD] ' . $izin['alasan'];

                $stCekAbs = $pdo->prepare("
                    SELECT id FROM absensi
                    WHERE id_siswa = :s AND id_kelas_mata_pelajaran = :kmp AND pertemuan_ke = :p
                    LIMIT 1
                ");
                $stCekAbs->execute([
                    's'   => (int)$izin['id_siswa'],
                    'kmp' => (int)$izin['id_kelas_mata_pelajaran'],
                    'p'   => (int)$izin['pertemuan_ke'],
                ]);
                $idAbs = (int)$stCekAbs->fetchColumn();

                if ($idAbs > 0) {
                    $stUpAbs = $pdo->prepare("
                        UPDATE absensi
                        SET status = :st, id_perizinan = :idz, metode_absen = 'Sistem Perizinan',
                            keterangan = :ket, waktu_absen = NOW()
                        WHERE id = :id
                    ");
                    $stUpAbs->execute([
                        'st'  => $statusAbs,
                        'idz' => $idIzin,
                        'ket' => $ketAbs,
                        'id'  => $idAbs,
                    ]);
                } else {
                    $stInAbs = $pdo->prepare("
                        INSERT INTO absensi
                        (id_siswa, id_kelas_mata_pelajaran, id_jadwal, id_modul_ajar, pertemuan_ke, status,
                         latitude, longitude, waktu_absen, id_perizinan, metode_absen, keterangan)
                        VALUES (:s, :kmp, :j, :m, :p, :st, :lat, :lng, NOW(), :idz, 'Sistem Perizinan', :ket)
                    ");
                    $stInAbs->execute([
                        's'   => (int)$izin['id_siswa'],
                        'kmp' => (int)$izin['id_kelas_mata_pelajaran'],
                        'j'   => $izin['id_jadwal'] ?: null,
                        'm'   => $izin['id_modul_ajar'] ?: null,
                        'p'   => (int)$izin['pertemuan_ke'],
                        'st'  => $statusAbs,
                        'lat' => $izin['latitude'] ?: null,
                        'lng' => $izin['longitude'] ?: null,
                        'idz' => $idIzin,
                        'ket' => $ketAbs,
                    ]);
                    $idAbs = (int)$pdo->lastInsertId();
                }

                $stUpIz = $pdo->prepare("
                    UPDATE perizinan
                    SET approval_ketua_kelas = CASE WHEN approval_ketua_kelas = 'Pending' THEN 'Approved' ELSE approval_ketua_kelas END,
                        approval_guru = 'Approved',
                        waktu_approval_guru = NOW(),
                        catatan_guru = :cat,
                        status_perizinan = 'Disetujui',
                        is_sync_to_absensi = 1,
                        id_absensi = :ida
                    WHERE id = :id
                ");
                $stUpIz->execute([
                    'cat' => $catatan !== '' ? $catatan : 'Disetujui melalui SIAKAD.',
                    'ida' => $idAbs,
                    'id'  => $idIzin,
                ]);
            } else {
                $stUpIz = $pdo->prepare("
                    UPDATE perizinan
                    SET approval_guru = 'Rejected',
                        waktu_approval_guru = NOW(),
                        catatan_guru = :cat,
                        status_perizinan = 'Ditolak',
                        is_sync_to_absensi = 0
                    WHERE id = :id
                ");
                $stUpIz->execute([
                    'cat' => $catatan !== '' ? $catatan : 'Ditolak melalui SIAKAD.',
                    'id'  => $idIzin,
                ]);
            }
            $pdo->commit();

            learn_siakad_json([
                'success' => true,
                'message' => $keputusan === 'approve' ? 'Perizinan disetujui & disinkronkan ke LMS Ilmuna Learn.' : 'Perizinan ditolak di LMS Ilmuna Learn.',
                'data'    => [
                    'id_izin'      => $idIzin,
                    'id_siswa'     => (int)$izin['id_siswa'],
                    'nis'          => (string)$izin['nis'],
                    'nisn'         => (string)$izin['nisn'],
                    'tanggal_izin' => (string)$izin['tanggal_izin'],
                    'jenis_izin'   => (string)$izin['jenis_izin'],
                    'alasan'       => (string)$izin['alasan'],
                    'keputusan'    => $keputusan,
                ],
            ]);
        }

        // A2. Upsert Perizinan Baru / Update dari SIAKAD ke Tabel perizinan Ilmuna Learn
        if ($postAction === 'upsert_perizinan_from_siakad') {
            $learnSiswaId = (int)($req['learn_siswa_id'] ?? 0);
            $nis          = trim((string)($req['nis'] ?? ''));
            $nisn         = trim((string)($req['nisn'] ?? ''));
            $tanggalIzin  = trim((string)($req['tanggal_izin'] ?? date('Y-m-d')));
            $jenisIzin    = in_array($req['jenis_izin'] ?? '', ['Izin', 'Sakit'], true) ? $req['jenis_izin'] : 'Izin';
            $alasan       = trim((string)($req['alasan'] ?? ($jenisIzin . ' dicatat melalui SIAKAD')));
            if ($alasan === '') $alasan = $jenisIzin . ' dicatat melalui SIAKAD';

            $sw = null;
            if ($learnSiswaId > 0) {
                $stS = $pdo->prepare("SELECT id, id_kelas, nis, nisn, nama_lengkap FROM siswa WHERE id = :id LIMIT 1");
                $stS->execute(['id' => $learnSiswaId]);
                $sw = $stS->fetch(PDO::FETCH_ASSOC);
            }
            if (!$sw && ($nis !== '' || $nisn !== '')) {
                $stS = $pdo->prepare("SELECT id, id_kelas, nis, nisn, nama_lengkap FROM siswa WHERE nis = :nis OR nisn = :nisn LIMIT 1");
                $stS->execute(['nis' => $nis, 'nisn' => $nisn]);
                $sw = $stS->fetch(PDO::FETCH_ASSOC);
            }
            if (!$sw) {
                learn_siakad_json(['success' => false, 'message' => 'Siswa tidak ditemukan di database Ilmuna Learn.'], 404);
            }

            $idSiswaLearn = (int)$sw['id'];
            $idKelasLearn = (int)($sw['id_kelas'] ?? 0);

            // Cari id_kelas_mata_pelajaran dan id_jadwal untuk kelas siswa
            $stKmp = $pdo->prepare("SELECT id FROM kelas_mata_pelajaran WHERE id_kelas = :ik ORDER BY id ASC LIMIT 1");
            $stKmp->execute(['ik' => $idKelasLearn]);
            $idKmp = (int)$stKmp->fetchColumn();
            if ($idKmp <= 0) {
                $idKmp = (int)$pdo->query("SELECT id FROM kelas_mata_pelajaran ORDER BY id ASC LIMIT 1")->fetchColumn();
            }
            if ($idKmp <= 0) {
                learn_siakad_json(['success' => false, 'message' => 'Tidak ada kelas_mata_pelajaran di Ilmuna Learn.'], 400);
            }

            $stJad = $pdo->prepare("SELECT id FROM jadwal_pelajaran WHERE id_kelas_mata_pelajaran = :kmp ORDER BY id ASC LIMIT 1");
            $stJad->execute(['kmp' => $idKmp]);
            $idJadwal = (int)$stJad->fetchColumn() ?: null;

            $pdo->beginTransaction();

            $stEx = $pdo->prepare("
                SELECT id, id_kelas_mata_pelajaran, pertemuan_ke
                FROM perizinan
                WHERE id_siswa = :sid AND tanggal_izin = :tgl
                ORDER BY id DESC LIMIT 1
            ");
            $stEx->execute(['sid' => $idSiswaLearn, 'tgl' => $tanggalIzin]);
            $exIzin = $stEx->fetch(PDO::FETCH_ASSOC);

            if ($exIzin) {
                $idIzin = (int)$exIzin['id'];
                $idKmp  = (int)$exIzin['id_kelas_mata_pelajaran'] ?: $idKmp;
                $pertKe = (int)$exIzin['pertemuan_ke'] ?: 1;
                $stUp = $pdo->prepare("
                    UPDATE perizinan
                    SET jenis_izin = :jns,
                        alasan = :als,
                        approval_ketua_kelas = 'Approved',
                        approval_guru = 'Approved',
                        waktu_approval_guru = NOW(),
                        catatan_guru = 'Sinkron Otomatis dari Presensi Harian SIAKAD',
                        status_perizinan = 'Disetujui',
                        is_sync_to_absensi = 1
                    WHERE id = :id
                ");
                $stUp->execute(['jns' => $jenisIzin, 'als' => $alasan, 'id' => $idIzin]);
            } else {
                $pertKe = 1;
                $stIn = $pdo->prepare("
                    INSERT INTO perizinan
                    (id_siswa, id_kelas_mata_pelajaran, id_jadwal, pertemuan_ke, tanggal_izin, jenis_izin,
                     alasan, bukti_perizinan, approval_ketua_kelas, waktu_approval_ketua, catatan_ketua_kelas,
                     approval_guru, waktu_approval_guru, catatan_guru, status_perizinan, is_sync_to_absensi)
                    VALUES (:sid, :kmp, :jad, :prt, :tgl, :jns, :als, '', 'Approved', NOW(),
                            'Disetujui via SIAKAD', 'Approved', NOW(), 'Disetujui & Sinkron dari SIAKAD', 'Disetujui', 1)
                ");
                $stIn->execute([
                    'sid' => $idSiswaLearn,
                    'kmp' => $idKmp,
                    'jad' => $idJadwal,
                    'prt' => $pertKe,
                    'tgl' => $tanggalIzin,
                    'jns' => $jenisIzin,
                    'als' => $alasan,
                ]);
                $idIzin = (int)$pdo->lastInsertId();
            }

            $statusAbs = ($jenisIzin === 'Sakit') ? 'S' : 'I';
            $ketAbs    = '[' . $jenisIzin . ' Sinkron SIAKAD] ' . $alasan;
            $stCekAbs  = $pdo->prepare("
                SELECT id FROM absensi
                WHERE id_siswa = :s AND id_kelas_mata_pelajaran = :kmp AND pertemuan_ke = :p
                LIMIT 1
            ");
            $stCekAbs->execute(['s' => $idSiswaLearn, 'kmp' => $idKmp, 'p' => $pertKe]);
            $idAbs = (int)$stCekAbs->fetchColumn();

            if ($idAbs > 0) {
                $pdo->prepare("
                    UPDATE absensi
                    SET status = :st, id_perizinan = :idz, metode_absen = 'Sistem Perizinan',
                        keterangan = :ket, waktu_absen = NOW()
                    WHERE id = :id
                ")->execute(['st' => $statusAbs, 'idz' => $idIzin, 'ket' => $ketAbs, 'id' => $idAbs]);
            } else {
                $pdo->prepare("
                    INSERT INTO absensi
                    (id_siswa, id_kelas_mata_pelajaran, id_jadwal, pertemuan_ke, status, waktu_absen, id_perizinan, metode_absen, keterangan)
                    VALUES (:s, :kmp, :j, :p, :st, NOW(), :idz, 'Sistem Perizinan', :ket)
                ")->execute([
                    's' => $idSiswaLearn, 'kmp' => $idKmp, 'j' => $idJadwal, 'p' => $pertKe,
                    'st' => $statusAbs, 'idz' => $idIzin, 'ket' => $ketAbs,
                ]);
                $idAbs = (int)$pdo->lastInsertId();
            }

            $pdo->prepare("UPDATE perizinan SET id_absensi = :ida WHERE id = :id")->execute(['ida' => $idAbs, 'id' => $idIzin]);
            $pdo->commit();

            learn_siakad_json([
                'success' => true,
                'message' => 'Data perizinan (' . $jenisIzin . ') berhasil disinkronkan ke LMS Ilmuna Learn.',
                'data'    => ['id_izin' => $idIzin, 'id_absensi' => $idAbs, 'id_siswa' => $idSiswaLearn],
            ]);
        }

        learn_siakad_json(['success' => false, 'message' => 'post_action tidak dikenali.'], 400);
    }

    $scope = strtolower(trim((string)($_GET['scope'] ?? 'all')));
    $tp    = trim((string)($_GET['tahun_pelajaran'] ?? ''));
    $sem   = trim((string)($_GET['semester'] ?? ''));

    $payload = [
        'success'     => true,
        'source'      => 'ilmuna-learn',
        'exported_at' => date('Y-m-d H:i:s'),
        'data'        => [],
    ];

    // Identitas Sekolah
    if (in_array($scope, ['all', 'master', 'sekolah'], true)) {
        $sek = $pdo->query("SELECT * FROM identitas_sekolah ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($sek) {
            $alamatParts = array_filter([
                trim((string)($sek['alamat_jalan'] ?? '')),
                !empty($sek['desa_kelurahan']) ? ('Kel. ' . $sek['desa_kelurahan']) : '',
                !empty($sek['kecamatan']) ? ('Kec. ' . $sek['kecamatan']) : '',
                trim((string)($sek['kabupaten_kota'] ?? '')),
                trim((string)($sek['provinsi'] ?? '')),
            ]);
            $payload['data']['identitas_sekolah'] = [
                'id'                    => (int)$sek['id'],
                'nama_sekolah'          => (string)($sek['nama_sekolah'] ?? 'Ilmuna Academy'),
                'npsn'                  => (string)($sek['npsn'] ?? ''),
                'alamat'                => implode(', ', $alamatParts),
                'logo_sekolah'          => $sek['logo_sekolah'] ?? null,
                'nama_kepala_sekolah'   => trim((string)($sek['nama_kepala_sekolah'] ?? '') . (!empty($sek['gelar_kepala_sekolah']) ? ', ' . $sek['gelar_kepala_sekolah'] : '')),
                'nip_kepala_sekolah'    => $sek['nip_kepala_sekolah'] ?? null,
                'tahun_pelajaran_aktif' => (string)($sek['tahun_pelajaran_aktif'] ?? '2026/2027'),
                'semester_aktif'        => (string)($sek['semester_aktif'] ?? 'Ganjil'),
            ];
        }
    }

    // Users + Roles
    if (in_array($scope, ['all', 'master', 'users'], true)) {
        $users = $pdo->query("
            SELECT u.id, u.username, COALESCE(NULLIF(TRIM(u.email_google),''), u.email) AS email,
                   u.full_name, u.password_hash, u.foto_profil AS avatar, u.is_active,
                   GROUP_CONCAT(DISTINCT r.code ORDER BY ur.is_primary DESC, r.id ASC SEPARATOR ',') AS roles_csv
            FROM users u
            LEFT JOIN user_roles ur ON ur.user_id = u.id
            LEFT JOIN roles r ON r.id = ur.role_id
            GROUP BY u.id
            ORDER BY u.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
        $payload['data']['users'] = $users;
    }

    // Kelas
    if (in_array($scope, ['all', 'master', 'kelas'], true)) {
        $payload['data']['kelas'] = $pdo->query("
            SELECT id, nama_kelas, kode_kelas, tahun_pelajaran
            FROM kelas
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Guru
    if (in_array($scope, ['all', 'master', 'guru'], true)) {
        $payload['data']['guru'] = $pdo->query("
            SELECT id, id_user, nama_guru, nip, nuptk, jenis_kelamin, no_hp, email, status_kepegawaian
            FROM guru
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Helper resolve pas foto resmi siswa dari tabel siswa (BUKAN dari users.foto_profil)
    $learnBaseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
    $learnRootDir = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__);
    $resolveLearnStudentPhoto = function (?string $raw) use ($learnBaseUrl, $learnRootDir): array {
        $s = trim((string)$raw);
        if ($s === '') return ['rel' => null, 'url' => null];
        if (strpos($s, 'data:image/') === 0) return ['rel' => $s, 'url' => $s];
        // Tolak path avatar akun users (uploads/profiles/) agar pas foto siswa murni dari tabel siswa
        if (stripos($s, 'uploads/profiles/') !== false) {
            return ['rel' => null, 'url' => null];
        }
        if (preg_match('#^https?://#i', $s)) {
            if (preg_match('#/(uploads/[A-Za-z0-9_./\-]+)$#i', $s, $m)) {
                $rel = ltrim($m[1], '/');
                if (is_file($learnRootDir . '/' . $rel)) {
                    return ['rel' => $rel, 'url' => $learnBaseUrl . '/' . $rel];
                }
            }
            return ['rel' => $s, 'url' => $s];
        }
        $relClean = ltrim(str_replace('\\', '/', $s), '/');
        if (strpos($relClean, '/') === false) {
            foreach (['uploads/students/', 'uploads/siswa/'] as $sub) {
                if (is_file($learnRootDir . '/' . $sub . $relClean)) {
                    return ['rel' => $sub . $relClean, 'url' => $learnBaseUrl . '/' . $sub . $relClean];
                }
            }
            return ['rel' => null, 'url' => null];
        }
        if (is_file($learnRootDir . '/' . $relClean)) {
            return ['rel' => $relClean, 'url' => $learnBaseUrl . '/' . $relClean];
        }
        return ['rel' => null, 'url' => null];
    };

    // Siswa (foto murni diambil dari kolom siswa.foto di tabel siswa Ilmuna Learn)
    if (in_array($scope, ['all', 'master', 'siswa'], true)) {
        $siswaRows = $pdo->query("
            SELECT id, id_kelas, nisn, nis, nama_lengkap, tempat_lahir, tanggal_lahir,
                   alamat, no_hp, gmail, foto
            FROM siswa
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($siswaRows as &$swRow) {
            $pick = $resolveLearnStudentPhoto($swRow['foto'] ?? null);
            $swRow['foto']     = $pick['rel'];
            $swRow['foto_url'] = $pick['url'];
        }
        unset($swRow);
        $payload['data']['siswa'] = $siswaRows;
    }

    // Orang Tua & Relasi Multi-Anak
    if (in_array($scope, ['all', 'master', 'orang_tua'], true)) {
        $payload['data']['orang_tua'] = $pdo->query("
            SELECT id, id_user, nama_ayah, no_hp_ayah, pekerjaan_ayah,
                   nama_ibu, no_hp_ibu, pekerjaan_ibu, nama_wali, no_hp_wali,
                   email_gmail, alamat
            FROM orang_tua
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $payload['data']['orang_tua_siswa'] = $pdo->query("
            SELECT id, id_orang_tua, id_siswa, hubungan, is_primary
            FROM orang_tua_siswa
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Rekap Nilai Akhir Mapel (E-Rapor — 100% Murni dari Seluruh Tabel Penilaian Ilmuna Learn)
    if (in_array($scope, ['all', 'nilai'], true)) {
        // 1. Jalankan kalkulasi otomatis ilmuna_generate_rekap_nilai_akhir untuk seluruh kelas & mapel
        //    agar nilai_tugas, nilai_proyek, nilai_lkpd, nilai_asesmen_diagnostik, nilai_asesmen_formatif,
        //    nilai_asesmen_sumatif (LM, STS, SAS), nilai_asesmen_afektif, dan nilai_asesmen_psikomotorik
        //    selalu termutakhirkan di rekap_nilai_siswa_mapel sebelum dikirim ke SIAKAD!
        $calcPath = __DIR__ . '/../includes/rekap-nilai-calculator.php';
        if (is_file($calcPath)) {
            require_once $calcPath;
            if (function_exists('ilmuna_generate_rekap_nilai_akhir')) {
                $targetSem = ($sem !== '' && in_array($sem, ['Ganjil', 'Genap'], true)) ? $sem : 'Ganjil';
                $allKmps   = $pdo->query("
                    SELECT kmp.id AS id_kmp, kmp.id_kelas, k.tahun_pelajaran
                    FROM kelas_mata_pelajaran kmp
                    JOIN kelas k ON k.id = kmp.id_kelas
                    ORDER BY kmp.id ASC
                ")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($allKmps as $kmRow) {
                    $targetTp = $tp !== '' ? $tp : ($kmRow['tahun_pelajaran'] ?: '2026/2027');
                    try {
                        ilmuna_generate_rekap_nilai_akhir(
                            $pdo,
                            (int)$kmRow['id_kelas'],
                            (int)$kmRow['id_kmp'],
                            $targetSem,
                            $targetTp,
                            null,
                            true
                        );
                    } catch (Throwable $eCalc) {}
                }
            }
        }

        $where  = [];
        $params = [];
        if ($tp !== '') {
            $where[] = 'rn.tahun_pelajaran = :tp_f';
            $params['tp_f'] = $tp;
        }
        if ($sem !== '' && in_array($sem, ['Ganjil', 'Genap'], true)) {
            $where[] = 'rn.semester = :sem_f';
            $params['sem_f'] = $sem;
        }
        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stNilai = $pdo->prepare("
            SELECT rn.id_siswa, kmp.id AS learn_kmp_id, kmp.id_kelas,
                   mp.id AS learn_mapel_id, mp.nama_mata_pelajaran AS nama_mapel,
                   COALESCE(mp.kktp, 75.00) AS kktp,
                   rn.tahun_pelajaran, rn.semester,
                   rn.rata_tugas,
                   rn.nilai_proyek,
                   rn.rata_lkpd,
                   rn.rata_diagnostik,
                   rn.rata_formatif,
                   rn.rata_sumatif_materi,
                   rn.nilai_sts,
                   rn.nilai_asas,
                   ROUND(
                       (
                           COALESCE(rn.rata_tugas, 0) +
                           COALESCE(rn.nilai_proyek, 0) +
                           COALESCE(rn.rata_lkpd, 0) +
                           COALESCE(rn.rata_formatif, 0) +
                           COALESCE(rn.rata_sumatif_materi, 0) +
                           COALESCE(rn.nilai_sts, 0) +
                           COALESCE(rn.nilai_asas, 0)
                       ) /
                       NULLIF(
                           (CASE WHEN rn.rata_tugas IS NOT NULL THEN 1 ELSE 0 END) +
                           (CASE WHEN rn.nilai_proyek IS NOT NULL THEN 1 ELSE 0 END) +
                           (CASE WHEN rn.rata_lkpd IS NOT NULL THEN 1 ELSE 0 END) +
                           (CASE WHEN rn.rata_formatif IS NOT NULL THEN 1 ELSE 0 END) +
                           (CASE WHEN rn.rata_sumatif_materi IS NOT NULL THEN 1 ELSE 0 END) +
                           (CASE WHEN rn.nilai_sts IS NOT NULL THEN 1 ELSE 0 END) +
                           (CASE WHEN rn.nilai_asas IS NOT NULL THEN 1 ELSE 0 END),
                           0
                       ), 2
                   ) AS rata_kognitif,
                   rn.rata_afektif,
                   rn.predikat_afektif,
                   rn.deskripsi_afektif,
                   rn.rata_psikomotorik,
                   rn.predikat_psikomotorik,
                   rn.deskripsi_psikomotorik,
                   rn.nilai_akhir_semester AS nilai_akhir,
                   rn.nilai_toleransi,
                   rn.predikat_akhir AS predikat,
                   rn.status_kelulusan_kktp AS status_kktp,
                   rn.deskripsi_capaian_tertinggi,
                   rn.deskripsi_capaian_perlu_bimbingan
            FROM rekap_nilai_siswa_mapel rn
            JOIN kelas_mata_pelajaran kmp ON kmp.id = rn.id_kelas_mata_pelajaran
            JOIN mata_pelajaran mp ON mp.id = kmp.id_mata_pelajaran
            {$whereSql}
            ORDER BY rn.id_siswa ASC, mp.id ASC
        ");
        $stNilai->execute($params);
        $payload['data']['rekap_nilai'] = $stNilai->fetchAll(PDO::FETCH_ASSOC);
    }

    // Kalender Pendidikan (Hari Libur / Tanggal Merah)
    if (in_array($scope, ['all', 'kaldik', 'kaldik_perizinan'], true)) {
        $payload['data']['kalender_libur'] = $pdo->query("
            SELECT id, tahun_pelajaran, semester, tanggal, hari, status_hari, keterangan, warna_label
            FROM kalender_pendidikan
            WHERE status_hari IN ('Libur Nasional', 'Libur Khusus Keagamaan', 'Libur Semester')
            ORDER BY tanggal ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Perizinan Siswa (Izin & Sakit)
    if (in_array($scope, ['all', 'perizinan', 'kaldik_perizinan'], true)) {
        $izinRows = $pdo->query("
            SELECT pz.*,
                   s.nis, s.nisn, s.nama_lengkap AS nama_siswa, s.foto AS foto_siswa, s.id_kelas AS learn_kelas_id,
                   k.nama_kelas,
                   mp.nama_mata_pelajaran,
                   jp.hari AS jadwal_hari, jp.jam_ke, jp.jam_mulai AS waktu_mulai, jp.jam_selesai AS waktu_selesai
            FROM perizinan pz
            JOIN siswa s ON s.id = pz.id_siswa
            LEFT JOIN kelas k ON k.id = s.id_kelas
            LEFT JOIN kelas_mata_pelajaran kmp ON kmp.id = pz.id_kelas_mata_pelajaran
            LEFT JOIN mata_pelajaran mp ON mp.id = kmp.id_mata_pelajaran
            LEFT JOIN jadwal_pelajaran jp ON jp.id = pz.id_jadwal
            ORDER BY
                CASE WHEN pz.approval_guru = 'Pending' THEN 0 ELSE 1 END ASC,
                pz.tanggal_izin DESC, pz.created_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($izinRows as &$iz) {
            $buktiRaw = trim((string)($iz['bukti_perizinan'] ?? ''));
            if ($buktiRaw !== '' && !preg_match('#^https?://#i', $buktiRaw)) {
                $iz['bukti_url'] = $learnBaseUrl . '/' . ltrim($buktiRaw, '/');
            } else {
                $iz['bukti_url'] = $buktiRaw;
            }
        }
        unset($iz);
        $payload['data']['perizinan'] = $izinRows;
    }

    learn_siakad_json($payload, 200);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    learn_siakad_json(['success' => false, 'code' => 'SERVER_ERROR', 'message' => $e->getMessage()], 500);
}
