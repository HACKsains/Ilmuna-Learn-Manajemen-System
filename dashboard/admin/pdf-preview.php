<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — PUSAT PRATINJAU & TAUTAN RESMI DOKUMEN PDF
 * ==============================================================================
 * Halaman terpusat untuk melihat (inline preview) dan mengunduh seluruh
 * template PDF resmi Ilmuna Learn (Kartu Peserta 4-in-1, Kartu Ujian A5,
 * Daftar Token CBT, Modul Ajar, Laporan Keterlaksanaan, PROTA, PROSEM,
 * Kalender Pendidikan & RPE, Lembar Penilaian Afektif/Psikomotorik,
 * serta Laporan Daftar Nilai Siswa).
 *
 * Route:
 *   - Halaman Hub : /dashboard/admin/pdf-preview
 *   - Inline PDF  : /dashboard/admin/pdf-preview?type=<kode>&mode=inline
 *   - Unduh PDF   : /dashboard/admin/pdf-preview?type=<kode>&mode=download
 * ==============================================================================
 */

date_default_timezone_set('Asia/Jakarta');

if (!empty($_GET['type']) && !defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../database.php';

if (file_exists(BASE_PATH . '/includes/headless-pdf-helper.php')) {
    require_once BASE_PATH . '/includes/headless-pdf-helper.php';
}

if (php_sapi_name() !== 'cli') {
    requireRole(['admin', 'guru']);
}

$pdo = getDBConnection();
try {
    $pdo->exec("SET time_zone = '+07:00'");
} catch (Throwable $e) {}

/* ==============================================================================
 * HELPER DATA LIVE DATABASE + FALLBACK SAMPEL REALISTIS
 * ============================================================================== */

function ilmuna_pdf_hub_get_sekolah(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT * FROM identitas_sekolah WHERE is_active = 1 LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $stmt = $pdo->query("SELECT * FROM identitas_sekolah ORDER BY id DESC LIMIT 1");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        return is_array($row) ? $row : [];
    } catch (Throwable $e) {
        return [];
    }
}

function ilmuna_pdf_hub_get_first_kmp(PDO $pdo): array {
    try {
        $sql = "
            SELECT kmp.*, k.nama_kelas, k.tahun_pelajaran AS kelas_tahun,
                   mp.nama_mata_pelajaran, mp.kode_mapel,
                   COALESCE(g.nama_guru, 'Dewan Guru') AS nama_guru,
                   COALESCE(g.nip, '-') AS nip_guru,
                   (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = k.id) AS total_siswa
            FROM kelas_mata_pelajaran kmp
            JOIN kelas k ON kmp.id_kelas = k.id
            JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
            LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
            LEFT JOIN guru g ON gmp.id_guru = g.id
            ORDER BY total_siswa DESC, kmp.id DESC
            LIMIT 1
        ";
        $row = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : [];
    } catch (Throwable $e) {
        return [];
    }
}

function ilmuna_pdf_hub_stream_pdf(string $pdfPath, string $filename, bool $inline = true, bool $unlinkAfter = true): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $disposition = $inline ? 'inline' : 'attachment';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
    header('Access-Control-Expose-Headers: Content-Disposition');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($pdfPath));
    readfile($pdfPath);
    if ($unlinkAfter) {
        @unlink($pdfPath);
    }
    exit;
}

function ilmuna_pdf_hub_build_kartu_sumatif_data(PDO $pdo, array $sekolah): array {
    $tahun = !empty($sekolah['tahun_pelajaran_aktif']) ? $sekolah['tahun_pelajaran_aktif'] : '2026/2027';
    $sem   = !empty($sekolah['semester_aktif']) ? $sekolah['semester_aktif'] : 'Ganjil';

    $jadwalList = [];
    try {
        $stmtJ = $pdo->query("
            SELECT asm.id, asm.judul_asesmen, asm.tanggal_pelaksanaan, asm.jam_mulai, asm.jam_selesai,
                   asm.durasi_menit, COALESCE(mp.nama_mata_pelajaran, 'Pendidikan Agama Islam') AS nama_mata_pelajaran
            FROM asesmen_sumatif asm
            LEFT JOIN kelas_mata_pelajaran kmp ON asm.id_kelas_mata_pelajaran = kmp.id
            LEFT JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
            ORDER BY asm.tanggal_pelaksanaan ASC, asm.jam_mulai ASC
            LIMIT 6
        ");
        $rowsJ = $stmtJ->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rowsJ as $j) {
            $jadwalList[] = [
                'id'                  => (int)($j['id'] ?? 0),
                'tanggal_pelaksanaan' => !empty($j['tanggal_pelaksanaan']) ? $j['tanggal_pelaksanaan'] : date('Y-m-d'),
                'jam_mulai'           => !empty($j['jam_mulai']) ? substr((string)$j['jam_mulai'], 0, 5) : '07:30',
                'jam_selesai'         => !empty($j['jam_selesai']) ? substr((string)$j['jam_selesai'], 0, 5) : '09:00',
                'durasi_menit'        => (int)($j['durasi_menit'] ?? 90),
                'nama_mata_pelajaran' => $j['nama_mata_pelajaran'] ?: 'Pendidikan Agama Islam',
                'judul_asesmen'       => $j['judul_asesmen'] ?: 'Asesmen Sumatif Akhir Semester',
            ];
        }
    } catch (Throwable $e) {}

    if (empty($jadwalList)) {
        $baseDay = strtotime('next monday');
        $jadwalList = [
            [
                'id'                  => 101,
                'tanggal_pelaksanaan' => date('Y-m-d', $baseDay),
                'jam_mulai'           => '07:30',
                'jam_selesai'         => '09:00',
                'durasi_menit'        => 90,
                'nama_mata_pelajaran' => 'Pendidikan Agama Islam & Budi Pekerti',
                'judul_asesmen'       => 'Sumatif Akhir Semester (SAS)',
            ],
            [
                'id'                  => 102,
                'tanggal_pelaksanaan' => date('Y-m-d', $baseDay),
                'jam_mulai'           => '09:30',
                'jam_selesai'         => '11:00',
                'durasi_menit'        => 90,
                'nama_mata_pelajaran' => 'Bahasa Indonesia',
                'judul_asesmen'       => 'Sumatif Akhir Semester (SAS)',
            ],
            [
                'id'                  => 103,
                'tanggal_pelaksanaan' => date('Y-m-d', strtotime('+1 day', $baseDay)),
                'jam_mulai'           => '07:30',
                'jam_selesai'         => '09:00',
                'durasi_menit'        => 90,
                'nama_mata_pelajaran' => 'Matematika',
                'judul_asesmen'       => 'Sumatif Akhir Semester (SAS)',
            ],
            [
                'id'                  => 104,
                'tanggal_pelaksanaan' => date('Y-m-d', strtotime('+2 days', $baseDay)),
                'jam_mulai'           => '07:30',
                'jam_selesai'         => '09:00',
                'durasi_menit'        => 90,
                'nama_mata_pelajaran' => 'Bahasa Inggris',
                'judul_asesmen'       => 'Sumatif Akhir Semester (SAS)',
            ],
        ];
    }

    $cards = [];
    try {
        $stmtS = $pdo->query("
            SELECT s.id, s.nama_lengkap, s.nis, s.nisn, s.foto, COALESCE(k.nama_kelas, 'X-A') AS nama_kelas
            FROM siswa s
            LEFT JOIN kelas k ON s.id_kelas = k.id
            ORDER BY s.id ASC
            LIMIT 4
        ");
        $students = $stmtS->fetchAll(PDO::FETCH_ASSOC);
        foreach ($students as $idx => $s) {
            $nisSafe = !empty($s['nis']) ? (string)$s['nis'] : ('2400' . ($idx + 1));
            $cards[] = [
                'id_siswa'            => (int)$s['id'],
                'nomor_peserta'       => 'SMT-' . date('Y') . '-' . str_pad((string)($idx + 1), 3, '0', STR_PAD_LEFT),
                'nama_siswa'          => $s['nama_lengkap'] ?: ('Peserta Didik ' . ($idx + 1)),
                'nis'                 => $nisSafe,
                'nisn'                => !empty($s['nisn']) ? (string)$s['nisn'] : ('008123400' . ($idx + 1)),
                'foto'                => $s['foto'] ?? '',
                'nama_kelas'          => $s['nama_kelas'] ?: 'X-A',
                'nama_mata_pelajaran' => $jadwalList[0]['nama_mata_pelajaran'],
                'judul_asesmen'       => $jadwalList[0]['judul_asesmen'],
                'tahun_pelajaran'     => $tahun,
                'semester'            => $sem,
                'username_ujian'      => 'smt_' . preg_replace('/[^a-zA-Z0-9]/', '', $nisSafe),
                'password_ujian'      => str_pad((string)(418290 + ($idx * 1371)), 6, '0', STR_PAD_LEFT),
                'jadwal'              => $jadwalList,
            ];
        }
    } catch (Throwable $e) {}

    $samples = [
        ['nama' => 'Ahmad Fauzan Al-Farisi', 'nis' => '2026001', 'nisn' => '0089412001', 'kelas' => 'X-A'],
        ['nama' => 'Aisyah Nur Ramadhani',   'nis' => '2026002', 'nisn' => '0089412002', 'kelas' => 'X-A'],
        ['nama' => 'Muhammad Rayhan Pratama', 'nis' => '2026003', 'nisn' => '0089412003', 'kelas' => 'X-A'],
        ['nama' => 'Siti Fatimah Az-Zahra',   'nis' => '2026004', 'nisn' => '0089412004', 'kelas' => 'X-A'],
    ];
    while (count($cards) < 4) {
        $i = count($cards);
        $sp = $samples[$i];
        $cards[] = [
            'id_siswa'            => 9000 + $i,
            'nomor_peserta'       => 'SMT-' . date('Y') . '-' . str_pad((string)($i + 1), 3, '0', STR_PAD_LEFT),
            'nama_siswa'          => $sp['nama'],
            'nis'                 => $sp['nis'],
            'nisn'                => $sp['nisn'],
            'foto'                => '',
            'nama_kelas'          => $sp['kelas'],
            'nama_mata_pelajaran' => $jadwalList[0]['nama_mata_pelajaran'],
            'judul_asesmen'       => $jadwalList[0]['judul_asesmen'],
            'tahun_pelajaran'     => $tahun,
            'semester'            => $sem,
            'username_ujian'      => 'smt_' . $sp['nis'],
            'password_ujian'      => str_pad((string)(529104 + ($i * 2137)), 6, '0', STR_PAD_LEFT),
            'jadwal'              => $jadwalList,
        ];
    }

    return $cards;
}

function ilmuna_pdf_hub_build_kartu_a5_data(PDO $pdo, array $sekolah, string $sub = 'formatif'): array {
    $tahun = !empty($sekolah['tahun_pelajaran_aktif']) ? $sekolah['tahun_pelajaran_aktif'] : '2026/2027';
    $sem   = !empty($sekolah['semester_aktif']) ? $sekolah['semester_aktif'] : 'Ganjil';
    $allowedSubs = ['diagnostik', 'formatif', 'remedial', 'kuesioner'];
    if (!in_array($sub, $allowedSubs, true)) {
        $sub = 'formatif';
    }

    $student = [];
    try {
        $student = $pdo->query("
            SELECT s.nama_lengkap, s.nis, s.nisn, s.foto, COALESCE(k.nama_kelas, 'X-A') AS nama_kelas
            FROM siswa s
            LEFT JOIN kelas k ON s.id_kelas = k.id
            ORDER BY s.id ASC
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}

    $kmp = ilmuna_pdf_hub_get_first_kmp($pdo);
    $judulMap = [
        'diagnostik' => 'Asesmen Diagnostik Awal — Kesiapan Belajar PAI',
        'formatif'   => 'Asesmen Formatif — Meraih Kesuksesan dengan Kompetisi dalam Kebaikan',
        'remedial'   => 'Asesmen Remedial — Ketuntasan KKTP Lingkup Materi 1',
        'kuesioner'  => 'Survei Kepuasan & Efektivitas Pembelajaran PAI',
    ];

    $nis = !empty($student['nis']) ? (string)$student['nis'] : '2026001';
    return [
        'nama_siswa'          => $student['nama_lengkap'] ?? 'Aisyah Nur Ramadhani',
        'nomor_peserta'       => strtoupper(substr($sub, 0, 3)) . '-' . date('Y') . '-001',
        'nis'                 => $nis,
        'nisn'                => !empty($student['nisn']) ? (string)$student['nisn'] : '0089412001',
        'foto'                => $student['foto'] ?? '',
        'nama_kelas'          => $student['nama_kelas'] ?? ($kmp['nama_kelas'] ?? 'X-A'),
        'nama_mata_pelajaran' => $kmp['nama_mata_pelajaran'] ?? 'Pendidikan Agama Islam & Budi Pekerti',
        'judul_asesmen'       => $judulMap[$sub],
        'tipe_kategori'       => $sub,
        'jenis_remedial'      => $sub === 'remedial' ? 'sumatif' : '',
        'pertemuan_ke'        => 1,
        'tahun_pelajaran'     => $tahun,
        'semester'            => $sem,
        'username_ujian'      => substr($sub, 0, 3) . '1_' . preg_replace('/[^a-zA-Z0-9]/', '', $nis),
        'password_ujian'      => '847291',
        'durasi_menit'        => $sub === 'kuesioner' ? 30 : 60,
        'tanggal_pelaksanaan' => date('Y-m-d'),
        'jam_mulai'           => '07:30',
        'jam_selesai'         => '08:30',
    ];
}

function ilmuna_pdf_hub_build_daftar_token_data(PDO $pdo, array $sekolah): array {
    $tahun = !empty($sekolah['tahun_pelajaran_aktif']) ? $sekolah['tahun_pelajaran_aktif'] : '2026/2027';
    $sem   = !empty($sekolah['semester_aktif']) ? $sekolah['semester_aktif'] : 'Ganjil';

    $tokens = [];
    try {
        $stmt = $pdo->query("
            SELECT asm.id AS id_asesmen, asm.judul_asesmen, asm.tanggal_pelaksanaan, asm.jam_mulai, asm.jam_selesai,
                   asm.durasi_menit, asm.token_ujian AS token_sesi, asm.jenis_sumatif,
                   COALESCE(mp.nama_mata_pelajaran, 'Pendidikan Agama Islam') AS nama_mata_pelajaran,
                   COALESCE(k.nama_kelas, 'Semua Kelas') AS nama_kelas,
                   (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = k.id) AS total_peserta
            FROM asesmen_sumatif asm
            LEFT JOIN kelas_mata_pelajaran kmp ON asm.id_kelas_mata_pelajaran = kmp.id
            LEFT JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
            LEFT JOIN kelas k ON kmp.id_kelas = k.id
            ORDER BY asm.id DESC
            LIMIT 8
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $tokens[] = [
                'id_asesmen'          => (int)$r['id_asesmen'],
                'judul_asesmen'       => $r['judul_asesmen'] ?: 'Asesmen Sumatif CBT',
                'nama_mata_pelajaran' => $r['nama_mata_pelajaran'] ?: 'Umum',
                'nama_kelas'          => $r['nama_kelas'] ?: 'Semua Kelas',
                'tanggal_pelaksanaan' => $r['tanggal_pelaksanaan'] ?: date('Y-m-d'),
                'jam_mulai'           => $r['jam_mulai'] ?: '07:30:00',
                'jam_selesai'         => $r['jam_selesai'] ?: '09:00:00',
                'durasi_menit'        => (int)($r['durasi_menit'] ?: 90),
                'total_peserta'       => (int)($r['total_peserta'] ?: 32),
                'token_sesi'          => !empty($r['token_sesi']) ? $r['token_sesi'] : 'ILM26A',
                'jenis_sumatif'       => $r['jenis_sumatif'] ?? 'Sumatif',
            ];
        }
    } catch (Throwable $e) {}

    if (empty($tokens)) {
        $baseDay = strtotime('next monday');
        $tokens = [
            [
                'id_asesmen'          => 1,
                'judul_asesmen'       => 'Sumatif Akhir Semester — PAI & Budi Pekerti',
                'nama_mata_pelajaran' => 'Pendidikan Agama Islam & Budi Pekerti',
                'nama_kelas'          => 'X-A, X-B',
                'tanggal_pelaksanaan' => date('Y-m-d', $baseDay),
                'jam_mulai'           => '07:30:00',
                'jam_selesai'         => '09:00:00',
                'durasi_menit'        => 90,
                'total_peserta'       => 36,
                'token_sesi'          => 'PAI94K',
                'jenis_sumatif'       => 'SAS',
            ],
            [
                'id_asesmen'          => 2,
                'judul_asesmen'       => 'Sumatif Lingkup Materi 1 — Fastabiqul Khairat',
                'nama_mata_pelajaran' => 'Pendidikan Agama Islam & Budi Pekerti',
                'nama_kelas'          => 'X-A',
                'tanggal_pelaksanaan' => date('Y-m-d', strtotime('+1 day', $baseDay)),
                'jam_mulai'           => '09:30:00',
                'jam_selesai'         => '10:30:00',
                'durasi_menit'        => 60,
                'total_peserta'       => 34,
                'token_sesi'          => 'LM17XQ',
                'jenis_sumatif'       => 'SLM',
            ],
            [
                'id_asesmen'          => 3,
                'judul_asesmen'       => 'Sumatif Tengah Semester — Al-Qur\'an & Hadis',
                'nama_mata_pelajaran' => 'Pendidikan Agama Islam & Budi Pekerti',
                'nama_kelas'          => 'XI-A',
                'tanggal_pelaksanaan' => date('Y-m-d', strtotime('+2 days', $baseDay)),
                'jam_mulai'           => '07:30:00',
                'jam_selesai'         => '09:00:00',
                'durasi_menit'        => 90,
                'total_peserta'       => 32,
                'token_sesi'          => 'STS58M',
                'jenis_sumatif'       => 'STS',
            ],
        ];
    }

    $meta = [
        'tipe'            => 'sumatif',
        'kategori_label'  => 'ASESMEN SUMATIF (CBT)',
        'tahun_pelajaran' => $tahun,
        'semester'        => $sem,
        'nama_kelas'      => 'Semua Rombel',
    ];

    return [$tokens, $meta];
}

function ilmuna_pdf_hub_build_modul_ajar_data(PDO $pdo, array $sekolah): array {
    $tahun = !empty($sekolah['tahun_pelajaran_aktif']) ? $sekolah['tahun_pelajaran_aktif'] : '2026/2027';
    $sem   = !empty($sekolah['semester_aktif']) ? $sekolah['semester_aktif'] : 'Ganjil';

    try {
        $raw = $pdo->query("
            SELECT ma.*, k.nama_kelas, mp.nama_mata_pelajaran, mp.kode_mapel,
                   COALESCE(g.nama_guru, 'Dewan Guru') AS nama_guru_pengampu,
                   COALESCE(g.nip, '') AS nip_guru_pengampu
            FROM modul_ajar ma
            JOIN kelas_mata_pelajaran kmp ON ma.id_kelas_mata_pelajaran = kmp.id
            JOIN kelas k ON kmp.id_kelas = k.id
            JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
            LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
            LEFT JOIN guru g ON gmp.id_guru = g.id
            ORDER BY ma.updated_at DESC, ma.id DESC
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);

        if ($raw) {
            $parseIds = static function ($jsonVal, $singleVal): array {
                $ids = [];
                if (!empty($jsonVal)) {
                    $dec = json_decode((string)$jsonVal, true);
                    if (is_array($dec)) {
                        foreach ($dec as $v) {
                            if ((int)$v > 0) $ids[] = (int)$v;
                        }
                    }
                }
                if (empty($ids) && !empty($singleVal) && (int)$singleVal > 0) {
                    $ids[] = (int)$singleVal;
                }
                return array_values(array_unique($ids));
            };

            $cpIds     = $parseIds($raw['cp_ids_json'] ?? null, $raw['id_cp'] ?? null);
            $tpIds     = $parseIds($raw['tp_ids_json'] ?? null, $raw['id_tp'] ?? null);
            $modelIds  = $parseIds($raw['model_ids_json'] ?? null, $raw['id_model_pembelajaran'] ?? null);
            $metodeIds = $parseIds($raw['metode_ids_json'] ?? null, $raw['id_metode_pembelajaran'] ?? null);

            $cpRows = [];
            if (!empty($cpIds)) {
                $in = implode(',', array_fill(0, count($cpIds), '?'));
                $s = $pdo->prepare("SELECT c.id, c.cp, e.nama_elemen, e.fase FROM cp c LEFT JOIN elemen e ON c.id_elemen = e.id WHERE c.id IN ($in)");
                $s->execute($cpIds);
                $cpRows = $s->fetchAll(PDO::FETCH_ASSOC);
            }
            $tpRows = [];
            if (!empty($tpIds)) {
                $in = implode(',', array_fill(0, count($tpIds), '?'));
                $s = $pdo->prepare("SELECT id, kode_tp, tp, materi_pokok, alokasi_jam FROM tp WHERE id IN ($in)");
                $s->execute($tpIds);
                $tpRows = $s->fetchAll(PDO::FETCH_ASSOC);
            }
            $modelNames = [];
            if (!empty($modelIds)) {
                $in = implode(',', array_fill(0, count($modelIds), '?'));
                $s = $pdo->prepare("SELECT nama_model FROM model_pembelajaran WHERE id IN ($in)");
                $s->execute($modelIds);
                $modelNames = $s->fetchAll(PDO::FETCH_COLUMN);
            }
            $metodeNames = [];
            if (!empty($metodeIds)) {
                $in = implode(',', array_fill(0, count($metodeIds), '?'));
                $s = $pdo->prepare("SELECT nama_metode FROM metode_pembelajaran WHERE id IN ($in)");
                $s->execute($metodeIds);
                $metodeNames = $s->fetchAll(PDO::FETCH_COLUMN);
            }

            $lampiranList = [];
            if (!empty($raw['lampiran_json'])) {
                $decL = json_decode((string)$raw['lampiran_json'], true);
                if (is_array($decL)) $lampiranList = $decL;
            }
            $raw['lampiran_list'] = $lampiranList;

            $alokasiPerJp = (int)($raw['alokasi_per_jp'] ?? 45) ?: 45;
            $jumlahJp     = (int)($raw['jumlah_jp'] ?? 2) ?: 2;
            $raw['total_menit']      = $alokasiPerJp * $jumlahJp;
            $raw['durasi_pembukaan'] = (int)($raw['durasi_pembukaan'] ?? 15) ?: 15;
            $raw['durasi_inti']      = (int)($raw['durasi_inti'] ?? 60) ?: 60;
            $raw['durasi_penutup']   = (int)($raw['durasi_penutup'] ?? 15) ?: 15;
            $raw['refleksi_guru']    = (string)($raw['refleksi_guru'] ?? ($raw['refleksi_guru_siswa'] ?? ''));
            $raw['refleksi_siswa']   = (string)($raw['refleksi_siswa'] ?? '');
            $raw['media_pembelajaran'] = (string)($raw['media_pembelajaran'] ?? ($raw['sarana_prasarana'] ?? ''));
            $raw['sumber_belajar']   = (string)($raw['sumber_belajar'] ?? ($raw['daftar_pustaka'] ?? ''));
            $raw['tahun_pelajaran']  = !empty($raw['tahun_pelajaran']) ? $raw['tahun_pelajaran'] : $tahun;
            $raw['semester']         = !empty($raw['semester']) ? $raw['semester'] : $sem;

            return [
                'modul'        => $raw,
                'cp_rows'      => $cpRows,
                'tp_rows'      => $tpRows,
                'model_names'  => $modelNames,
                'metode_names' => $metodeNames,
                'sekolah'      => $sekolah,
                'guru_nama'    => $raw['nama_guru_pengampu'] ?: 'Dewan Guru',
                'guru_nip'     => $raw['nip_guru_pengampu'] ?: '',
            ];
        }
    } catch (Throwable $e) {}

    return [
        'modul' => [
            'judul_modul'                 => 'Meraih Kesuksesan dengan Kompetisi dalam Kebaikan (Q.S. Al-Maidah/5: 48)',
            'nama_mata_pelajaran'         => 'Pendidikan Agama Islam & Budi Pekerti',
            'nama_kelas'                  => 'X-A',
            'fase'                        => 'Fase E',
            'tahun_pelajaran'             => $tahun,
            'semester'                    => $sem,
            'pertemuan_ke'                => 1,
            'tanggal'                     => date('Y-m-d'),
            'jam_mulai'                   => '07:30',
            'jam_selesai'                 => '09:00',
            'jumlah_jp'                   => 2,
            'alokasi_per_jp'              => 45,
            'total_menit'                 => 90,
            'alokasi_waktu'               => '2 JP x 45 Menit (90 Menit)',
            'target_peserta_didik'        => 'Peserta Didik Reguler / Tipikal',
            'profil_pelajar_pancasila'    => 'Beriman & Bertakwa, Bernalar Kritis, Mandiri, Gotong Royong',
            'status_modul'                => 'Final',
            'itp_custom'                  => "1.1.1 Melafalkan Q.S. Al-Maidah/5: 48 sesuai makharijul huruf dan tajwid.\n1.1.2 Mengidentifikasi hukum bacaan mad dan ghunnah pada ayat.\n1.1.3 Menerapkan sikap fastabiqul khairat (فَاسْتَبِقُوا الْخَيْرَاتِ) di lingkungan sekolah.",
            'atp_custom'                  => 'Talaqqi bacaan bersama guru → Praktik membaca berpasangan (peer coaching) → Analisis makna & asbabun nuzul → Refleksi aksi kebaikan.',
            'pemahaman_bermakna'          => 'Berlomba-lomba dalam kebaikan (fastabiqul khairat / فَاسْتَبِقُوا الْخَيْرَاتِ) adalah dorongan berkompetisi secara sehat untuk saling memotivasi dalam amal saleh.',
            'pertanyaan_pemantik'         => "1. Pernahkah kalian berkompetisi dalam kebaikan di sekolah?\n2. Mengapa Islam menganjurkan berlomba dalam amal saleh, bukan sekadar menang?",
            'persiapan_pembelajaran'      => 'Menyiapkan Mushaf Al-Qur\'an, LKPD tajwid, rubrik observasi tilawah, dan slide tafsir ringkas Q.S. Al-Maidah/5: 48.',
            'durasi_pembukaan'            => 15,
            'durasi_inti'                 => 60,
            'durasi_penutup'              => 15,
            'kegiatan_pembukaan'          => "1. Salam, doa bersama, dan tadarus pembuka.\n2. Apersepsi tentang semangat fastabiqul khairat.\n3. Menyampaikan tujuan dan alur asesmen pertemuan.",
            'kegiatan_inti'               => "1. Guru mencontohkan bacaan tartil Q.S. Al-Maidah/5: 48 (talaqqi).\n2. Peserta didik membaca bersama dan berpasangan sambil menandai hukum tajwid.\n3. Diskusi kelompok menganalisis hikmah kompetisi dalam kebaikan.\n4. Presentasi hasil diskusi dan penguatan guru.",
            'kegiatan_penutup'            => "1. Kesimpulan bersama dan asesmen formatif singkat.\n2. Refleksi pribadi dan tindak lanjut pembiasaan kebaikan harian.\n3. Doa kafaratul majelis dan salam penutup.",
            'asesmen_diagnostik'          => 'Tes baca singkat awal untuk memetakan kefasihan tajwid siswa.',
            'asesmen_formatif'            => 'Observasi tilawah berpasangan & keaktifan diskusi kelompok (rubrik skala 1-4).',
            'asesmen_sumatif'             => 'Penilaian praktik membaca tartil dan analisis isi kandungan ayat.',
            'pengayaan_remedial'          => 'Pengayaan: menghafal ayat beserta terjemah; Remedial: bimbingan talaqqi terbimbing per ayat.',
            'media_pembelajaran'          => 'Al-Qur\'an Digital, Slide Presentasi Interaktif, Papan Tulis, LKPD Cetak',
            'sumber_belajar'              => 'Buku Paket Kemendikbudristek PAI Kelas X, Al-Qur\'an & Terjemah Kemenag RI, Modul Ajar Guru',
            'refleksi_guru'               => 'Sebagian besar peserta didik antusias berdiskusi; alokasi waktu praktik talaqqi berjalan tepat waktu.',
            'refleksi_siswa'              => 'Saya menjadi lebih paham cara membaca Q.S. Al-Maidah/5: 48 dengan benar dan termotivasi berbuat baik.',
            'lkpd_ringkasan'              => 'LKPD Identifikasi 5 hukum tajwid pada Q.S. Al-Maidah/5: 48 dan rencana aksi kebaikan 7 hari.',
            'glosarium'                   => 'Fastabiqul Khairat: berlomba-lomba dalam kebaikan; Talaqqi: belajar membaca Al-Qur\'an secara langsung dari guru.',
            'status_keterlaksanaan'       => 'Terlaksana Penuh',
            'tanggal_realisasi'           => date('Y-m-d'),
            'jam_realisasi'               => '07:30 - 09:00 WIB',
            'jumlah_siswa_hadir'          => 34,
            'jumlah_siswa_tidak_hadir'    => 2,
            'catatan_keterlaksanaan'      => 'Seluruh sintaks pembelajaran terlaksana sesuai rencana dengan partisipasi aktif peserta didik.',
            'kendala_pembelajaran'        => '2 siswa membutuhkan bimbingan tambahan pada pelafalan makhraj huruf halqiyah.',
            'tindak_lanjut_pembelajaran'  => 'Pendampingan talaqqi 10 menit sebelum pertemuan berikutnya bagi siswa yang membutuhkan.',
            'lampiran_list'               => [],
        ],
        'cp_rows' => [[
            'nama_elemen' => 'Al-Qur\'an dan Hadis',
            'fase'        => 'Fase E',
            'cp'          => 'Peserta didik mampu membaca, menghafal, menulis, dan menganalisis ayat Al-Qur\'an dan hadis tentang perintah untuk berkompetisi dalam kebaikan serta etos kerja.',
        ]],
        'tp_rows' => [[
            'kode_tp' => 'TP 1.1',
            'tp'      => 'Peserta didik mampu membaca Q.S. Al-Maidah/5: 48 dengan tartil sesuai kaidah tajwid serta meneladani semangat fastabiqul khairat.',
        ]],
        'model_names'  => ['Model Pembelajaran PAI Integratif (Tadabbur, Tafaqquh & Tazkiyah)'],
        'metode_names' => ['Talaqqi', 'Diskusi Kelompok', 'Peer Coaching'],
        'sekolah'      => $sekolah,
        'guru_nama'    => 'Guru Pendidikan Agama Islam',
        'guru_nip'     => '-',
    ];
}

function ilmuna_pdf_hub_build_prota_data(PDO $pdo, array $sekolah): array {
    $tahun = !empty($sekolah['tahun_pelajaran_aktif']) ? $sekolah['tahun_pelajaran_aktif'] : '2026/2027';
    $kmp   = ilmuna_pdf_hub_get_first_kmp($pdo);

    try {
        $prota = $pdo->query("SELECT * FROM prota ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($prota) {
            $kmpStmt = $pdo->prepare("
                SELECT kmp.*, k.nama_kelas, mp.nama_mata_pelajaran, mp.kode_mapel,
                       COALESCE(g.nama_guru, 'Dewan Guru') AS nama_guru,
                       COALESCE(g.nip, '-') AS nip_guru
                FROM kelas_mata_pelajaran kmp
                JOIN kelas k ON kmp.id_kelas = k.id
                JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
                LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
                LEFT JOIN guru g ON gmp.id_guru = g.id
                WHERE kmp.id = ?
            ");
            $kmpStmt->execute([$prota['id_kelas_mata_pelajaran']]);
            $kmpRow = $kmpStmt->fetch(PDO::FETCH_ASSOC);

            $pdStmt = $pdo->prepare("
                SELECT pd.*, e.nama_elemen, tp.kode_tp, tp.tp AS uraian_tp, tp.materi_pokok
                FROM prota_detail pd
                LEFT JOIN elemen e ON pd.id_elemen = e.id
                LEFT JOIN tp ON pd.id_tp = tp.id
                WHERE pd.id_prota = ?
                ORDER BY pd.semester ASC, pd.nomor_urut ASC, pd.id ASC
            ");
            $pdStmt->execute([$prota['id']]);
            $details = $pdStmt->fetchAll(PDO::FETCH_ASSOC);

            if ($kmpRow && !empty($details)) {
                return [
                    'kmp'             => $kmpRow,
                    'prota'           => $prota,
                    'details'         => $details,
                    'sekolah'         => $sekolah,
                    'guru'            => ['nama_guru' => $kmpRow['nama_guru'], 'nip' => $kmpRow['nip_guru']],
                    'tahun_pelajaran' => $prota['tahun_pelajaran'] ?: $tahun,
                ];
            }
        }
    } catch (Throwable $e) {}

    $kmpFallback = $kmp ?: [
        'nama_kelas'          => 'X-A',
        'nama_mata_pelajaran' => 'Pendidikan Agama Islam & Budi Pekerti',
        'nama_guru'           => 'Guru Mata Pelajaran',
        'nip_guru'            => '-',
    ];

    return [
        'kmp'     => $kmpFallback,
        'prota'   => ['fase' => 'Fase E', 'total_jtm_tahunan' => 72],
        'details' => [
            ['semester' => 'Ganjil', 'nama_elemen' => 'Al-Qur\'an & Hadis', 'kode_tp' => 'TP 1.1', 'materi_pokok' => 'Kompetisi dalam Kebaikan & Etos Kerja', 'uraian_tp' => 'Membaca, menganalisis, dan menerapkan Q.S. Al-Maidah/5: 48 dan At-Taubah/9: 105.', 'alokasi_waktu' => 12],
            ['semester' => 'Ganjil', 'nama_elemen' => 'Akidah',            'kode_tp' => 'TP 1.2', 'materi_pokok' => 'Memahami Hakikat & Mewujudkan Ketauhidan dengan Syu\'abul Iman', 'uraian_tp' => 'Menganalisis cabang-cabang iman dan implementasinya dalam kehidupan sehari-hari.', 'alokasi_waktu' => 12],
            ['semester' => 'Ganjil', 'nama_elemen' => 'Akhlak',            'kode_tp' => 'TP 1.3', 'materi_pokok' => 'Menjalani Hidup Penuh Manfaat dengan Menghindari Berfoya-foya, Riya\', Sum\'ah, Takabur, dan Hasad', 'uraian_tp' => 'Menghindari akhlak mazmumah dan membiasakan sikap qana\'ah serta tawadhu.', 'alokasi_waktu' => 12],
            ['semester' => 'Genap',  'nama_elemen' => 'Fikih',             'kode_tp' => 'TP 2.1', 'materi_pokok' => 'Asuransi, Bank, dan Koperasi Syariah untuk Perekonomian Umat', 'uraian_tp' => 'Menerapkan prinsip muamalah syariah dalam transaksi keuangan modern.', 'alokasi_waktu' => 12],
            ['semester' => 'Genap',  'nama_elemen' => 'SPI',               'kode_tp' => 'TP 2.2', 'materi_pokok' => 'Meneladani Peran Ulama Penyebar Ajaran Islam di Indonesia', 'uraian_tp' => 'Menganalisis sejarah dan keteladanan dakwah damai Wali Songo.', 'alokasi_waktu' => 12],
            ['semester' => 'Genap',  'nama_elemen' => 'Al-Qur\'an & Hadis', 'kode_tp' => 'TP 2.3', 'materi_pokok' => 'Menghindari Pergaulan Bebas dan Perbuatan Zina', 'uraian_tp' => 'Menganalisis Q.S. Al-Isra\'/17: 32 dan menjaga kehormatan diri.', 'alokasi_waktu' => 12],
        ],
        'sekolah'         => $sekolah,
        'guru'            => ['nama_guru' => $kmpFallback['nama_guru'] ?? 'Dewan Guru', 'nip' => $kmpFallback['nip_guru'] ?? '-'],
        'tahun_pelajaran' => $tahun,
    ];
}

function ilmuna_pdf_hub_build_prosem_data(PDO $pdo, array $sekolah): array {
    $tahun = !empty($sekolah['tahun_pelajaran_aktif']) ? $sekolah['tahun_pelajaran_aktif'] : '2026/2027';
    $sem   = !empty($sekolah['semester_aktif']) ? $sekolah['semester_aktif'] : 'Ganjil';
    $kmp   = ilmuna_pdf_hub_get_first_kmp($pdo);

    try {
        $prosem = $pdo->query("SELECT * FROM prosem ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($prosem) {
            $kmpStmt = $pdo->prepare("
                SELECT kmp.*, k.nama_kelas, mp.nama_mata_pelajaran, mp.kode_mapel,
                       COALESCE(g.nama_guru, 'Dewan Guru') AS nama_guru,
                       COALESCE(g.nip, '-') AS nip_guru
                FROM kelas_mata_pelajaran kmp
                JOIN kelas k ON kmp.id_kelas = k.id
                JOIN mata_pelajaran mp ON kmp.id_mata_pelajaran = mp.id
                LEFT JOIN guru_mata_pelajaran gmp ON kmp.id_guru_mata_pelajaran = gmp.id
                LEFT JOIN guru g ON gmp.id_guru = g.id
                WHERE kmp.id = ?
            ");
            $kmpStmt->execute([$prosem['id_kelas_mata_pelajaran']]);
            $kmpRow = $kmpStmt->fetch(PDO::FETCH_ASSOC);

            $psdStmt = $pdo->prepare("
                SELECT psd.*, tp.kode_tp, tp.tp AS uraian_tp, tp.materi_pokok
                FROM prosem_detail psd
                LEFT JOIN tp ON psd.id_tp = tp.id
                WHERE psd.id_prosem = ?
                ORDER BY psd.nomor_urut ASC, psd.id ASC
            ");
            $psdStmt->execute([$prosem['id']]);
            $details = $psdStmt->fetchAll(PDO::FETCH_ASSOC);

            if ($kmpRow && !empty($details)) {
                $mingguan = [];
                $dIds = array_column($details, 'id');
                $in = implode(',', array_fill(0, count($dIds), '?'));
                $pjmStmt = $pdo->prepare("SELECT * FROM prosem_jadwal_mingguan WHERE id_prosem_detail IN ($in)");
                $pjmStmt->execute($dIds);
                foreach ($pjmStmt->fetchAll(PDO::FETCH_ASSOC) as $jm) {
                    $mingguan[(int)$jm['id_prosem_detail']][$jm['bulan']][(int)$jm['pekan_ke']] = (int)$jm['jam_tatap_muka'];
                }

                return [
                    'kmp'             => $kmpRow,
                    'prosem'          => $prosem,
                    'details'         => $details,
                    'mingguan'        => $mingguan,
                    'sekolah'         => $sekolah,
                    'guru'            => ['nama_guru' => $kmpRow['nama_guru'], 'nip' => $kmpRow['nip_guru']],
                    'tahun_pelajaran' => $prosem['tahun_pelajaran'] ?: $tahun,
                    'semester'        => $prosem['semester'] ?: $sem,
                ];
            }
        }
    } catch (Throwable $e) {}

    $kmpFallback = $kmp ?: [
        'nama_kelas'          => 'X-A',
        'nama_mata_pelajaran' => 'Pendidikan Agama Islam & Budi Pekerti',
        'nama_guru'           => 'Guru Mata Pelajaran',
        'nip_guru'            => '-',
    ];

    $isGanjil = ($sem === 'Ganjil');
    $b = $isGanjil
        ? ['Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']
        : ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni'];

    return [
        'kmp'     => $kmpFallback,
        'prosem'  => ['fase' => 'Fase E', 'semester' => $sem],
        'details' => [
            ['id' => 1, 'kode_tp' => 'TP 1.1', 'materi_pokok' => 'Kompetisi dalam Kebaikan & Etos Kerja', 'uraian_tp' => 'Q.S. Al-Maidah/5: 48 & At-Taubah/9: 105', 'alokasi_waktu' => 12],
            ['id' => 2, 'kode_tp' => 'TP 1.2', 'materi_pokok' => 'Hakikat Ketauhidan & Syu\'abul Iman', 'uraian_tp' => 'Cabang-cabang iman dalam kehidupan', 'alokasi_waktu' => 12],
            ['id' => 3, 'kode_tp' => 'TP 1.3', 'materi_pokok' => 'Menghindari Akhlak Mazmumah', 'uraian_tp' => 'Menghindari riya\', sum\'ah, takabur, dan hasad', 'alokasi_waktu' => 12],
        ],
        'mingguan' => [
            1 => [$b[0] => [3 => 3, 4 => 3], $b[1] => [1 => 3, 2 => 3]],
            2 => [$b[1] => [3 => 3, 4 => 3], $b[2] => [1 => 3, 2 => 3]],
            3 => [$b[3] => [1 => 3, 2 => 3, 3 => 3], $b[4] => [1 => 3]],
        ],
        'sekolah'         => $sekolah,
        'guru'            => ['nama_guru' => $kmpFallback['nama_guru'] ?? 'Dewan Guru', 'nip' => $kmpFallback['nip_guru'] ?? '-'],
        'tahun_pelajaran' => $tahun,
        'semester'        => $sem,
    ];
}

function ilmuna_pdf_hub_build_penilaian_data(PDO $pdo, array $sekolah, string $tipe = 'afektif'): array {
    $tipe = ($tipe === 'psikomotorik') ? 'psikomotorik' : 'afektif';
    $kmp  = ilmuna_pdf_hub_get_first_kmp($pdo);

    $students = [];
    try {
        $idKelas = (int)($kmp['id_kelas'] ?? 0);
        if ($idKelas > 0) {
            $st = $pdo->prepare("SELECT nis, nama_lengkap FROM siswa WHERE id_kelas = ? ORDER BY nama_lengkap ASC LIMIT 12");
            $st->execute([$idKelas]);
            $rowsS = $st->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rowsS = $pdo->query("SELECT nis, nama_lengkap FROM siswa ORDER BY nama_lengkap ASC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
        }
        $sampleScores = [92.5, 87.5, 82.0, 95.0, 78.5, 85.0, 90.0, 80.0];
        $sampleNotesAfektif = [
            'Sangat disiplin, aktif memimpin doa, dan santun dalam berdiskusi.',
            'Menunjukkan sikap kerja sama yang baik dan peduli terhadap teman.',
            'Bertanggung jawab menyelesaikan tugas kelompok tepat waktu.',
            'Menjadi teladan dalam adab berbicara dan menjaga kebersihan kelas.',
        ];
        $sampleNotesPsiko = [
            'Makhraj huruf dan hukum mad tepat, bacaan tartil dan lancar.',
            'Urutan praktik jelas, percaya diri saat mempresentasikan hasil.',
            'Ketepatan tajwid baik, perlu peningkatan intonasi waqaf.',
            'Kinerja praktik sangat terampil dan sistematis sesuai rubrik.',
        ];
        foreach ($rowsS as $idx => $s) {
            $val = $sampleScores[$idx % count($sampleScores)];
            $pred = $val >= 90 ? 'SB' : ($val >= 80 ? 'B' : ($val >= 75 ? 'C' : 'K'));
            $notes = $tipe === 'afektif' ? $sampleNotesAfektif : $sampleNotesPsiko;
            $students[] = [
                'nis'             => $s['nis'] ?: ('20260' . ($idx + 1)),
                'nama_lengkap'    => $s['nama_lengkap'],
                'nilai_angka'     => $val,
                'skor_rata_skala' => round($val / 25, 1),
                'predikat'        => $pred,
                'status_tuntas'   => $val >= 75 ? 'Tuntas' : 'Belum Tuntas',
                'catatan'         => $notes[$idx % count($notes)],
            ];
        }
    } catch (Throwable $e) {}

    if (empty($students)) {
        $students = [
            ['nis' => '2026001', 'nama_lengkap' => 'Ahmad Fauzan Al-Farisi',   'nilai_angka' => 92.5, 'skor_rata_skala' => 3.7, 'predikat' => 'SB', 'status_tuntas' => 'Tuntas', 'catatan' => 'Sangat konsisten dan menjadi teladan di kelas.'],
            ['nis' => '2026002', 'nama_lengkap' => 'Aisyah Nur Ramadhani',     'nilai_angka' => 95.0, 'skor_rata_skala' => 3.8, 'predikat' => 'SB', 'status_tuntas' => 'Tuntas', 'catatan' => 'Penguasaan sangat baik dan sistematis.'],
            ['nis' => '2026003', 'nama_lengkap' => 'Muhammad Rayhan Pratama',  'nilai_angka' => 85.0, 'skor_rata_skala' => 3.4, 'predikat' => 'B',  'status_tuntas' => 'Tuntas', 'catatan' => 'Aktif berpartisipasi dan bekerja sama dengan baik.'],
            ['nis' => '2026004', 'nama_lengkap' => 'Siti Fatimah Az-Zahra',    'nilai_angka' => 87.5, 'skor_rata_skala' => 3.5, 'predikat' => 'B',  'status_tuntas' => 'Tuntas', 'catatan' => 'Tertib, disiplin, dan bertanggung jawab.'],
            ['nis' => '2026005', 'nama_lengkap' => 'Rizky Hidayatullah',       'nilai_angka' => 77.5, 'skor_rata_skala' => 3.1, 'predikat' => 'C',  'status_tuntas' => 'Tuntas', 'catatan' => 'Mencapai KKTP, terus tingkatkan konsistensi.'],
        ];
    }

    $items = ($tipe === 'afektif')
        ? [
            ['aspek_sikap' => 'Religius & Berdoa'],
            ['aspek_sikap' => 'Disiplin Waktu'],
            ['aspek_sikap' => 'Gotong Royong'],
            ['aspek_sikap' => 'Santun & Jujur'],
        ]
        : [
            ['tahap_keterampilan' => 'Makharijul Huruf'],
            ['tahap_keterampilan' => 'Kaidah Tajwid'],
            ['tahap_keterampilan' => 'Kelancaran Tartil'],
            ['tahap_keterampilan' => 'Adab Tilawah'],
        ];

    return [
        'tipe'    => $tipe,
        'sekolah' => $sekolah,
        'asesmen' => [
            'judul_asesmen'       => $tipe === 'afektif'
                ? 'Observasi Sikap & Karakter Profil Pelajar Pancasila (Pertemuan 1)'
                : 'Penilaian Praktik Membaca Tartil Q.S. Al-Maidah/5: 48',
            'nama_kelas'          => $kmp['nama_kelas'] ?? 'X-A',
            'nama_mata_pelajaran' => $kmp['nama_mata_pelajaran'] ?? 'Pendidikan Agama Islam & Budi Pekerti',
            'nama_guru'           => $kmp['nama_guru'] ?? 'Guru Mata Pelajaran',
            'nip_guru'            => $kmp['nip_guru'] ?? '-',
            'pertemuan_ke'        => 1,
            'teknik_asesmen'      => $tipe === 'afektif' ? 'Observasi Langsung' : 'Unjuk Kerja / Praktik',
            'kktp'                => (float)($kmp['kktp'] ?? 75),
            'tanggal_pelaksanaan' => date('Y-m-d'),
        ],
        'items'    => $items,
        'students' => $students,
    ];
}

/* ==============================================================================
 * STREAMING ROUTE (?type=...)
 * ============================================================================== */
$sekolah    = ilmuna_pdf_hub_get_sekolah($pdo);
$tahunAktif = !empty($sekolah['tahun_pelajaran_aktif']) ? $sekolah['tahun_pelajaran_aktif'] : '2026/2027';
$firstKmp   = ilmuna_pdf_hub_get_first_kmp($pdo);

if (!empty($_GET['type'])) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    @set_time_limit(180);

    $type   = strtolower(trim((string)$_GET['type']));
    $mode   = strtolower(trim((string)($_GET['mode'] ?? 'inline')));
    $inline = ($mode !== 'download');
    $sub    = strtolower(trim((string)($_GET['sub'] ?? 'formatif')));

    // Redirect langsung untuk route PDF mandiri yang sudah ada
    if ($type === 'kaldik') {
        $url = BASE_URL . '/dashboard/admin/kaldik-pdf?tahun=' . urlencode($tahunAktif) . ($inline ? '&inline=1' : '');
        header('Location: ' . $url);
        exit;
    }

    if ($type === 'daftar_nilai') {
        if (!empty($firstKmp['id_kelas']) && !empty($firstKmp['id'])) {
            $url = BASE_URL . '/dashboard/admin/reports-pdf?id_kelas=' . (int)$firstKmp['id_kelas']
                . '&id_kmp=' . (int)$firstKmp['id'] . ($inline ? '&inline=1' : '');
            header('Location: ' . $url);
            exit;
        }
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Belum ada pemetaan Kelas & Mata Pelajaran di database untuk pratinjau Daftar Nilai.';
        exit;
    }

    $pdfPath  = '';
    $filename = 'Dokumen_Ilmuna.pdf';
    $errMsg   = '';

    try {
        switch ($type) {
            case 'kartu_sumatif':
                require_once BASE_PATH . '/includes/kartu-ujian-sumatif-pdf.php';
                $cards = ilmuna_pdf_hub_build_kartu_sumatif_data($pdo, $sekolah);
                $res = ilmuna_generate_kartu_ujian_sumatif_pdf($cards);
                if (!empty($res['ok']) && !empty($res['path']) && file_exists($res['path'])) {
                    $pdfPath  = $res['path'];
                    $filename = 'Pratinjau_Kartu_Peserta_Sumatif_4in1.pdf';
                } else {
                    $errMsg = (string)($res['error'] ?? 'Gagal merender Kartu Peserta Sumatif.');
                }
                break;

            case 'kartu_a5':
                require_once BASE_PATH . '/includes/email-kartu-ujian-template.php';
                $cardData = ilmuna_pdf_hub_build_kartu_a5_data($pdo, $sekolah, $sub);
                $out = ilmuna_generate_kartu_ujian_pdf($cardData);
                if (is_string($out) && $out !== '' && file_exists($out)) {
                    $pdfPath  = $out;
                    $filename = 'Pratinjau_Kartu_Peserta_A5_' . strtoupper($sub) . '.pdf';
                } else {
                    $errMsg = 'Gagal merender Kartu Peserta Ujian A5 (pastikan Headless Chrome/Edge tersedia).';
                }
                break;

            case 'daftar_token':
                require_once BASE_PATH . '/includes/daftar-token-asesmen-pdf.php';
                [$tokensData, $metaInfo] = ilmuna_pdf_hub_build_daftar_token_data($pdo, $sekolah);
                $res = ilmuna_generate_daftar_token_pdf($tokensData, $metaInfo);
                if (!empty($res['ok']) && !empty($res['path']) && file_exists($res['path'])) {
                    $pdfPath  = $res['path'];
                    $filename = 'Pratinjau_Daftar_Token_Asesmen_CBT.pdf';
                } else {
                    $errMsg = (string)($res['error'] ?? 'Gagal merender Daftar Token Asesmen.');
                }
                break;

            case 'modul_ajar':
            case 'laporan_modul':
                require_once BASE_PATH . '/includes/modul-ajar-pdf.php';
                $modulData = ilmuna_pdf_hub_build_modul_ajar_data($pdo, $sekolah);
                $maMode    = ($type === 'laporan_modul') ? 'laporan' : 'modul';
                $res = ilmuna_generate_modul_ajar_pdf($modulData, $maMode);
                if (!empty($res['ok']) && !empty($res['path']) && file_exists($res['path'])) {
                    $pdfPath  = $res['path'];
                    $filename = ($maMode === 'laporan')
                        ? 'Pratinjau_Laporan_Keterlaksanaan_Modul_Ajar.pdf'
                        : 'Pratinjau_Modul_Ajar_Kurikulum_Merdeka.pdf';
                } else {
                    $errMsg = (string)($res['error'] ?? 'Gagal merender Modul Ajar.');
                }
                break;

            case 'prota':
                require_once BASE_PATH . '/includes/prota-prosem-pdf.php';
                $protaData = ilmuna_pdf_hub_build_prota_data($pdo, $sekolah);
                $res = ilmuna_generate_prota_pdf($protaData);
                if (!empty($res['ok']) && !empty($res['path']) && file_exists($res['path'])) {
                    $pdfPath  = $res['path'];
                    $filename = 'Pratinjau_Program_Tahunan_PROTA.pdf';
                } else {
                    $errMsg = (string)($res['error'] ?? 'Gagal merender PROTA.');
                }
                break;

            case 'prosem':
                require_once BASE_PATH . '/includes/prota-prosem-pdf.php';
                $prosemData = ilmuna_pdf_hub_build_prosem_data($pdo, $sekolah);
                $res = ilmuna_generate_prosem_pdf($prosemData);
                if (!empty($res['ok']) && !empty($res['path']) && file_exists($res['path'])) {
                    $pdfPath  = $res['path'];
                    $filename = 'Pratinjau_Program_Semester_PROSEM.pdf';
                } else {
                    $errMsg = (string)($res['error'] ?? 'Gagal merender PROSEM.');
                }
                break;

            case 'penilaian_afektif':
            case 'penilaian_psikomotorik':
                require_once BASE_PATH . '/includes/penilaian-asesmen-pdf.php';
                $ranah = ($type === 'penilaian_psikomotorik') ? 'psikomotorik' : 'afektif';
                $penData = ilmuna_pdf_hub_build_penilaian_data($pdo, $sekolah, $ranah);
                $res = ilmuna_generate_penilaian_asesmen_pdf($penData);
                if (!empty($res['ok']) && !empty($res['path']) && file_exists($res['path'])) {
                    $pdfPath  = $res['path'];
                    $filename = 'Pratinjau_Lembar_Penilaian_' . strtoupper($ranah) . '.pdf';
                } else {
                    $errMsg = (string)($res['error'] ?? 'Gagal merender Lembar Penilaian.');
                }
                break;

            default:
                http_response_code(400);
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Jenis PDF tidak dikenali: ' . htmlspecialchars($type, ENT_QUOTES, 'UTF-8');
                exit;
        }
    } catch (Throwable $e) {
        $errMsg = $e->getMessage();
    }

    if ($pdfPath !== '' && file_exists($pdfPath) && filesize($pdfPath) > 0) {
        ilmuna_pdf_hub_stream_pdf($pdfPath, $filename, $inline, true);
    }

    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Gagal menghasilkan dokumen PDF: ' . ($errMsg ?: 'Kesalahan tidak diketahui.');
    exit;
}

/* ==============================================================================
 * HALAMAN HUB PRATINJAU PDF RESMI (LUMINA GOLD UI)
 * ============================================================================== */

$headlessBin = function_exists('ilmuna_resolve_headless_browser_bin') ? ilmuna_resolve_headless_browser_bin() : null;
$fontFiles   = [
    'PlusJakartaSans-Regular.ttf',
    'PlusJakartaSans-Bold.ttf',
    'PlusJakartaSans-Italic.ttf',
    'NotoNaskhArabic-Regular.ttf',
    'NotoNaskhArabic-Bold.ttf',
];
$fontsReady = 0;
foreach ($fontFiles as $ff) {
    if (file_exists(BASE_PATH . '/assets/fonts/pdf/' . $ff)) {
        $fontsReady++;
    }
}

$countCheck = static function (PDO $pdo, string $table): int {
    try {
        return (int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
};

$hasSiswa   = $countCheck($pdo, 'siswa') > 0;
$hasSumatif = $countCheck($pdo, 'asesmen_sumatif') > 0;
$hasModul   = $countCheck($pdo, 'modul_ajar') > 0;
$hasProta   = $countCheck($pdo, 'prota_detail') > 0;
$hasProsem  = $countCheck($pdo, 'prosem_detail') > 0;
$hasKmp     = !empty($firstKmp['id_kelas']) && !empty($firstKmp['id']);

$basePreview = rtrim(BASE_URL, '/') . '/dashboard/admin/pdf-preview';
$kaldikInlineUrl = rtrim(BASE_URL, '/') . '/dashboard/admin/kaldik-pdf?tahun=' . urlencode($tahunAktif) . '&inline=1';
$kaldikDlUrl     = rtrim(BASE_URL, '/') . '/dashboard/admin/kaldik-pdf?tahun=' . urlencode($tahunAktif);
$nilaiInlineUrl  = $hasKmp
    ? (rtrim(BASE_URL, '/') . '/dashboard/admin/reports-pdf?id_kelas=' . (int)$firstKmp['id_kelas'] . '&id_kmp=' . (int)$firstKmp['id'] . '&inline=1')
    : '';
$nilaiDlUrl      = $hasKmp
    ? (rtrim(BASE_URL, '/') . '/dashboard/admin/reports-pdf?id_kelas=' . (int)$firstKmp['id_kelas'] . '&id_kmp=' . (int)$firstKmp['id'])
    : '';

$pdfGroups = [
    [
        'group_title' => 'Asesmen, Kartu Peserta & CBT',
        'group_icon'  => 'solar:card-2-bold-duotone',
        'accent'      => '#0D7A87',
        'items'       => [
            [
                'key'         => 'kartu_sumatif',
                'title'       => 'Kartu Peserta & Jadwal Sumatif (4-in-1)',
                'desc'        => '4 kartu peserta presisi dalam 1 lembar A4 lengkap dengan pas foto, kredensial CBT, tabel jadwal, garis potong, dan QR Code gradien.',
                'format'      => 'A4 Portrait • 4-in-1',
                'icon'        => 'solar:user-id-bold-duotone',
                'source_live' => $hasSiswa,
                'inline_url'  => $basePreview . '?type=kartu_sumatif&mode=inline',
                'dl_url'      => $basePreview . '?type=kartu_sumatif&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/admin/assessment-access',
                'origin_name' => 'Akses Asesmen',
            ],
            [
                'key'         => 'kartu_a5',
                'title'       => 'Kartu Peserta Ujian A5 (Formatif / Diagnostik)',
                'desc'        => 'Kartu peserta individual ukuran A5 untuk asesmen diagnostik, formatif, remedial, maupun lampiran pengiriman email otomatis.',
                'format'      => 'A5 Portrait',
                'icon'        => 'solar:ticket-bold-duotone',
                'source_live' => $hasSiswa,
                'inline_url'  => $basePreview . '?type=kartu_a5&sub=formatif&mode=inline',
                'dl_url'      => $basePreview . '?type=kartu_a5&sub=formatif&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/admin/assessment-access',
                'origin_name' => 'Akses Asesmen',
            ],
            [
                'key'         => 'kartu_kuesioner',
                'title'       => 'Kartu Akses Kuesioner / Survei A5',
                'desc'        => 'Varian kartu peserta A5 khusus instrumen survei & kuesioner siswa lengkap dengan akun akses APK dan jadwal pelaksanaan.',
                'format'      => 'A5 Portrait',
                'icon'        => 'solar:clipboard-check-bold-duotone',
                'source_live' => $hasSiswa,
                'inline_url'  => $basePreview . '?type=kartu_a5&sub=kuesioner&mode=inline',
                'dl_url'      => $basePreview . '?type=kartu_a5&sub=kuesioner&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/admin/kuesioner',
                'origin_name' => 'Akses Kuesioner',
            ],
            [
                'key'         => 'daftar_token',
                'title'       => 'Daftar Token Sesi Asesmen CBT',
                'desc'        => 'Dokumen rahasia proktor & pengawas ruang berisi daftar paket ujian, jadwal sesi, jumlah peserta, kode token CBT, dan kolom paraf pengawas.',
                'format'      => 'A4 Portrait',
                'icon'        => 'solar:key-square-2-bold-duotone',
                'source_live' => $hasSumatif,
                'inline_url'  => $basePreview . '?type=daftar_token&mode=inline',
                'dl_url'      => $basePreview . '?type=daftar_token&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/admin/assessment-access',
                'origin_name' => 'Akses Asesmen',
            ],
        ],
    ],
    [
        'group_title' => 'Perangkat Ajar & Kurikulum Merdeka',
        'group_icon'  => 'solar:book-2-bold-duotone',
        'accent'      => '#1D3B5E',
        'items'       => [
            [
                'key'         => 'modul_ajar',
                'title'       => 'Modul Ajar Kurikulum Merdeka (Lumina Gold)',
                'desc'        => 'Dokumen Modul Ajar berwarna penuh dengan kop resmi sekolah, banner gradien Navy-Teal-Gold, CP/TP/ATP/ITP, skenario kegiatan, QR lampiran, dan pengesahan.',
                'format'      => 'A4 Portrait',
                'icon'        => 'solar:document-text-bold-duotone',
                'source_live' => $hasModul,
                'inline_url'  => $basePreview . '?type=modul_ajar&mode=inline',
                'dl_url'      => $basePreview . '?type=modul_ajar&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/guru/modul-ajar',
                'origin_name' => 'Modul Ajar',
            ],
            [
                'key'         => 'laporan_modul',
                'title'       => 'Laporan Keterlaksanaan Pembelajaran',
                'desc'        => 'Rekap realisasi pertemuan, kehadiran peserta didik, kendala lapangan, refleksi, dan rencana tindak lanjut terhubung dengan Modul Ajar.',
                'format'      => 'A4 Portrait',
                'icon'        => 'solar:checklist-minimalistic-bold-duotone',
                'source_live' => $hasModul,
                'inline_url'  => $basePreview . '?type=laporan_modul&mode=inline',
                'dl_url'      => $basePreview . '?type=laporan_modul&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/guru/modul-ajar',
                'origin_name' => 'Modul Ajar',
            ],
            [
                'key'         => 'prota',
                'title'       => 'Program Tahunan (PROTA)',
                'desc'        => 'Distribusi alokasi Jam Tatap Muka (JTM) seluruh Tujuan Pembelajaran semester Ganjil & Genap selama 1 tahun pelajaran.',
                'format'      => 'A4 Portrait',
                'icon'        => 'solar:calendar-date-bold-duotone',
                'source_live' => $hasProta,
                'inline_url'  => $basePreview . '?type=prota&mode=inline',
                'dl_url'      => $basePreview . '?type=prota&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/guru/prota-prosem',
                'origin_name' => 'PROTA & PROSEM',
            ],
            [
                'key'         => 'prosem',
                'title'       => 'Program Semester (PROSEM)',
                'desc'        => 'Matriks distribusi pekan efektif per bulan (pekan 1-5) untuk seluruh lingkup materi dan Tujuan Pembelajaran dalam satu semester.',
                'format'      => 'A4 Landscape',
                'icon'        => 'solar:calendar-bold-duotone',
                'source_live' => $hasProsem,
                'inline_url'  => $basePreview . '?type=prosem&mode=inline',
                'dl_url'      => $basePreview . '?type=prosem&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/guru/prota-prosem',
                'origin_name' => 'PROTA & PROSEM',
            ],
            [
                'key'         => 'kaldik',
                'title'       => 'Kalender Pendidikan & RPE (1 Tahun)',
                'desc'        => 'Matriks kalender 12 bulan penuh lengkap dengan tanggal Hijriyah, status hari efektif/libur, dan tabel Rincian Pekan Efektif (RPE).',
                'format'      => 'A4 Landscape',
                'icon'        => 'solar:calendar-mark-bold-duotone',
                'source_live' => true,
                'inline_url'  => $kaldikInlineUrl,
                'dl_url'      => $kaldikDlUrl,
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/admin/curriculum',
                'origin_name' => 'Kalender Pendidikan',
            ],
        ],
    ],
    [
        'group_title' => 'Penilaian & Laporan Hasil Belajar',
        'group_icon'  => 'solar:chart-square-bold-duotone',
        'accent'      => '#D97706',
        'items'       => [
            [
                'key'         => 'penilaian_afektif',
                'title'       => 'Lembar Observasi Sikap (Afektif)',
                'desc'        => 'Rekapitulasi skor indikator sikap & karakter peserta didik skala 1–4 lengkap dengan nilai akhir, predikat (SB/B/C/K), dan catatan perkembangan.',
                'format'      => 'A4 Landscape',
                'icon'        => 'solar:heart-angle-bold-duotone',
                'source_live' => $hasSiswa,
                'inline_url'  => $basePreview . '?type=penilaian_afektif&mode=inline',
                'dl_url'      => $basePreview . '?type=penilaian_afektif&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/guru/penilaian',
                'origin_name' => 'Penilaian Guru',
            ],
            [
                'key'         => 'penilaian_psikomotorik',
                'title'       => 'Lembar Penilaian Praktik (Psikomotorik)',
                'desc'        => 'Lembar rubrik unjuk kerja dan keterampilan praktik peserta didik lengkap dengan KKTP, status ketuntasan, dan legalitas tanda tangan.',
                'format'      => 'A4 Landscape',
                'icon'        => 'solar:medal-ribbons-star-bold-duotone',
                'source_live' => $hasSiswa,
                'inline_url'  => $basePreview . '?type=penilaian_psikomotorik&mode=inline',
                'dl_url'      => $basePreview . '?type=penilaian_psikomotorik&mode=download',
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/guru/penilaian',
                'origin_name' => 'Penilaian Guru',
            ],
            [
                'key'         => 'daftar_nilai',
                'title'       => 'Laporan & Daftar Nilai Siswa (Leger Mapel)',
                'desc'        => $hasKmp
                    ? ('Rekap nilai Tugas, Formatif, Sumatif, Remedial, dan ketuntasan KKTP untuk ' . ($firstKmp['nama_kelas'] ?? '') . ' — ' . ($firstKmp['nama_mata_pelajaran'] ?? '') . '.')
                    : 'Rekap nilai Tugas, Formatif, Sumatif, Remedial, dan ketuntasan KKTP (memerlukan minimal 1 pemetaan Kelas & Mapel).',
                'format'      => 'A4 Landscape',
                'icon'        => 'solar:diploma-verified-bold-duotone',
                'source_live' => $hasKmp,
                'inline_url'  => $nilaiInlineUrl,
                'dl_url'      => $nilaiDlUrl,
                'origin_url'  => rtrim(BASE_URL, '/') . '/dashboard/admin/reports',
                'origin_name' => 'Laporan Nilai',
                'disabled'    => !$hasKmp,
            ],
        ],
    ],
];

$pageTitle = 'Pusat Pratinjau PDF Resmi';
$pageIcon  = 'solar:printer-minimalistic-bold-duotone';

$extraHead = '
<style>
.pdfhub-wrap {
    max-width: 1320px;
    margin: 0 auto;
    padding: 4px 2px 32px;
}
.pdfhub-hero {
    background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 72%, #1395A4 100%);
    border-radius: 18px;
    padding: 24px 26px;
    color: #FFFFFF;
    position: relative;
    overflow: hidden;
    box-shadow: 0 12px 28px rgba(29, 59, 94, 0.16);
    border-bottom: 4px solid #F59E0B;
    margin-bottom: 22px;
}
.pdfhub-hero__top {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
.pdfhub-hero__title {
    margin: 0 0 6px;
    font-size: 21px;
    font-weight: 800;
    letter-spacing: -0.2px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #FFFFFF;
}
.pdfhub-hero__sub {
    margin: 0;
    font-size: 13.5px;
    color: #E0F2FE;
    max-width: 680px;
    line-height: 1.5;
}
.pdfhub-status-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 16px;
}
.pdfhub-pill {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 12px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.24);
    color: #FFFFFF;
}
.pdfhub-pill--ok {
    background: rgba(16, 185, 129, 0.22);
    border-color: rgba(110, 231, 183, 0.45);
}
.pdfhub-pill--warn {
    background: rgba(245, 158, 11, 0.24);
    border-color: rgba(253, 224, 71, 0.55);
}
.pdfhub-section {
    margin-bottom: 26px;
}
.pdfhub-section__head {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 14px;
    padding-bottom: 8px;
    border-bottom: 2px solid #E2E8F0;
}
.pdfhub-section__icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #FFFFFF;
    flex-shrink: 0;
}
.pdfhub-section__title {
    margin: 0;
    font-size: 16px;
    font-weight: 800;
    color: #1D3B5E;
}
.pdfhub-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 16px;
}
.pdfhub-card {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 16px;
    padding: 18px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 14px;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
    transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
}
.pdfhub-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 24px rgba(29, 59, 94, 0.09);
    border-color: #BAE6FD;
}
.pdfhub-card__head {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}
.pdfhub-card__icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: linear-gradient(135deg, #F0FDFA, #E0F2FE);
    border: 1px solid #BAE6FD;
    color: #0D7A87;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.pdfhub-card__badges {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 6px;
}
.pdfhub-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 10.5px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 999px;
}
.pdfhub-badge--fmt {
    background: #F1F5F9;
    color: #334155;
    border: 1px solid #E2E8F0;
}
.pdfhub-badge--live {
    background: #ECFDF5;
    color: #047857;
    border: 1px solid #A7F3D0;
}
.pdfhub-badge--sample {
    background: #FFFBEB;
    color: #B45309;
    border: 1px solid #FDE68A;
}
.pdfhub-card__title {
    margin: 0 0 5px;
    font-size: 14.5px;
    font-weight: 800;
    color: #0F172A;
    line-height: 1.35;
}
.pdfhub-card__desc {
    margin: 0;
    font-size: 12.5px;
    color: #64748B;
    line-height: 1.5;
}
.pdfhub-card__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding-top: 12px;
    border-top: 1px dashed #E2E8F0;
}
.pdfhub-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px 12px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    border: 1px solid transparent;
    transition: all 0.15s ease;
}
.pdfhub-btn--primary {
    background: linear-gradient(135deg, #0D7A87, #0F766E);
    color: #FFFFFF;
    flex: 1 1 auto;
}
.pdfhub-btn--primary:hover {
    filter: brightness(1.06);
    color: #FFFFFF;
}
.pdfhub-btn--navy {
    background: #1D3B5E;
    color: #FFFFFF;
}
.pdfhub-btn--navy:hover {
    background: #152C47;
    color: #FFFFFF;
}
.pdfhub-btn--ghost {
    background: #F8FAFC;
    color: #334155;
    border-color: #CBD5E1;
}
.pdfhub-btn--ghost:hover {
    background: #F1F5F9;
    color: #0F172A;
}
.pdfhub-btn--disabled {
    opacity: 0.5;
    pointer-events: none;
}

/* Modal Pratinjau PDF Inline */
.pdfhub-modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.72);
    backdrop-filter: blur(4px);
    z-index: 99990;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.pdfhub-modal-backdrop.is-open {
    display: flex;
}
.pdfhub-modal {
    width: 100%;
    max-width: 1120px;
    height: 88vh;
    background: #FFFFFF;
    border-radius: 18px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
}
.pdfhub-modal__head {
    background: linear-gradient(135deg, #1D3B5E, #0D7A87);
    color: #FFFFFF;
    padding: 14px 18px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.pdfhub-modal__title {
    margin: 0;
    font-size: 15px;
    font-weight: 800;
    display: flex;
    align-items: center;
    gap: 8px;
    color: #FFFFFF;
}
.pdfhub-modal__tools {
    display: flex;
    align-items: center;
    gap: 8px;
}
.pdfhub-modal__body {
    flex: 1;
    position: relative;
    background: #334155;
}
.pdfhub-modal__loading {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    color: #FFFFFF;
    background: rgba(15, 23, 42, 0.75);
    font-size: 13px;
    font-weight: 600;
    z-index: 2;
}
.pdfhub-modal__frame {
    width: 100%;
    height: 100%;
    border: none;
    background: #FFFFFF;
}
</style>
';

require_once BASE_PATH . '/includes/header.php';
?>

<div class="pdfhub-wrap">
    <div class="pdfhub-hero">
        <div class="pdfhub-hero__top">
            <div>
                <h1 class="pdfhub-hero__title">
                    <iconify-icon icon="solar:printer-minimalistic-bold-duotone" width="28" style="color:#FCD34D;"></iconify-icon>
                    Pusat Pratinjau &amp; Tautan PDF Resmi
                </h1>
                <p class="pdfhub-hero__sub">
                    Klik <strong>Lihat PDF</strong> untuk membuka pratinjau langsung di tab baru, <strong>Pratinjau Cepat</strong> untuk menampilkan di dalam layar, atau <strong>Salin Link</strong> untuk membagikan tautan dokumen PDF resmi Ilmuna Learn.
                </p>
            </div>
        </div>
        <div class="pdfhub-status-row">
            <span class="pdfhub-pill <?= $headlessBin ? 'pdfhub-pill--ok' : 'pdfhub-pill--warn' ?>">
                <iconify-icon icon="<?= $headlessBin ? 'solar:check-circle-bold' : 'solar:danger-triangle-bold' ?>" width="16"></iconify-icon>
                Engine PDF: <?= $headlessBin ? htmlspecialchars(basename($headlessBin), ENT_QUOTES, 'UTF-8') : 'Headless Chrome/Edge belum terdeteksi' ?>
            </span>
            <span class="pdfhub-pill <?= $fontsReady === 5 ? 'pdfhub-pill--ok' : 'pdfhub-pill--warn' ?>">
                <iconify-icon icon="solar:text-bold-duotone" width="16"></iconify-icon>
                Font Offline PDF: <?= $fontsReady ?>/5 TTF (Plus Jakarta Sans &amp; Noto Naskh Arabic)
            </span>
            <span class="pdfhub-pill">
                <iconify-icon icon="solar:buildings-2-bold-duotone" width="16"></iconify-icon>
                <?= htmlspecialchars($sekolah['nama_sekolah'] ?? 'Identitas Sekolah Aktif', ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars($tahunAktif, ENT_QUOTES, 'UTF-8') ?>
            </span>
        </div>
    </div>

    <?php foreach ($pdfGroups as $group): ?>
    <section class="pdfhub-section">
        <div class="pdfhub-section__head">
            <span class="pdfhub-section__icon" style="background: <?= $group['accent'] ?>;">
                <iconify-icon icon="<?= $group['group_icon'] ?>" width="20"></iconify-icon>
            </span>
            <h2 class="pdfhub-section__title"><?= htmlspecialchars($group['group_title'], ENT_QUOTES, 'UTF-8') ?></h2>
        </div>

        <div class="pdfhub-grid">
            <?php foreach ($group['items'] as $item):
                $isDisabled = !empty($item['disabled']);
            ?>
            <article class="pdfhub-card">
                <div>
                    <div class="pdfhub-card__head">
                        <div class="pdfhub-card__icon">
                            <iconify-icon icon="<?= $item['icon'] ?>" width="24"></iconify-icon>
                        </div>
                        <div style="min-width: 0; flex: 1;">
                            <div class="pdfhub-card__badges">
                                <span class="pdfhub-badge pdfhub-badge--fmt"><?= htmlspecialchars($item['format'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php if (!empty($item['source_live'])): ?>
                                    <span class="pdfhub-badge pdfhub-badge--live">Data Live DB</span>
                                <?php else: ?>
                                    <span class="pdfhub-badge pdfhub-badge--sample">Contoh Otomatis</span>
                                <?php endif; ?>
                            </div>
                            <h3 class="pdfhub-card__title"><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                        </div>
                    </div>
                    <p class="pdfhub-card__desc" style="margin-top: 10px;"><?= htmlspecialchars($item['desc'], ENT_QUOTES, 'UTF-8') ?></p>
                </div>

                <div class="pdfhub-card__actions">
                    <a href="<?= htmlspecialchars($item['inline_url'] ?: '#', ENT_QUOTES, 'UTF-8') ?>"
                       target="_blank" rel="noopener"
                       class="pdfhub-btn pdfhub-btn--primary <?= $isDisabled ? 'pdfhub-btn--disabled' : '' ?>">
                        <iconify-icon icon="solar:eye-bold" width="16"></iconify-icon>
                        Lihat PDF
                    </a>
                    <button type="button"
                            class="pdfhub-btn pdfhub-btn--navy js-pdf-modal-btn <?= $isDisabled ? 'pdfhub-btn--disabled' : '' ?>"
                            data-title="<?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>"
                            data-inline-url="<?= htmlspecialchars($item['inline_url'], ENT_QUOTES, 'UTF-8') ?>"
                            data-dl-url="<?= htmlspecialchars($item['dl_url'], ENT_QUOTES, 'UTF-8') ?>"
                            title="Buka pratinjau di layar ini">
                        <iconify-icon icon="solar:maximize-square-bold" width="15"></iconify-icon>
                    </button>
                    <a href="<?= htmlspecialchars($item['dl_url'] ?: '#', ENT_QUOTES, 'UTF-8') ?>"
                       class="pdfhub-btn pdfhub-btn--ghost <?= $isDisabled ? 'pdfhub-btn--disabled' : '' ?>"
                       title="Unduh berkas PDF">
                        <iconify-icon icon="solar:download-minimalistic-bold" width="15"></iconify-icon>
                    </a>
                    <button type="button"
                            class="pdfhub-btn pdfhub-btn--ghost js-pdf-copy-btn <?= $isDisabled ? 'pdfhub-btn--disabled' : '' ?>"
                            data-url="<?= htmlspecialchars($item['inline_url'], ENT_QUOTES, 'UTF-8') ?>"
                            title="Salin tautan PDF">
                        <iconify-icon icon="solar:copy-bold" width="15"></iconify-icon>
                    </button>
                    <a href="<?= htmlspecialchars($item['origin_url'], ENT_QUOTES, 'UTF-8') ?>"
                       class="pdfhub-btn pdfhub-btn--ghost"
                       title="Buka menu asli <?= htmlspecialchars($item['origin_name'], ENT_QUOTES, 'UTF-8') ?>">
                        <iconify-icon icon="solar:square-top-down-bold" width="15"></iconify-icon>
                    </a>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>
</div>

<!-- Modal Pratinjau PDF Cepat -->
<div class="pdfhub-modal-backdrop" id="pdfhubModal" aria-hidden="true">
    <div class="pdfhub-modal" role="dialog" aria-modal="true" aria-labelledby="pdfhubModalTitle">
        <div class="pdfhub-modal__head">
            <h3 class="pdfhub-modal__title" id="pdfhubModalTitle">
                <iconify-icon icon="solar:document-bold-duotone" width="20" style="color:#FCD34D;"></iconify-icon>
                <span>Pratinjau Dokumen PDF</span>
            </h3>
            <div class="pdfhub-modal__tools">
                <a href="#" target="_blank" rel="noopener" id="pdfhubModalTab" class="pdfhub-btn pdfhub-btn--ghost" style="padding:6px 10px;">
                    <iconify-icon icon="solar:square-top-down-bold" width="15"></iconify-icon>
                    Tab Baru
                </a>
                <a href="#" id="pdfhubModalDl" class="pdfhub-btn pdfhub-btn--primary" style="padding:6px 10px;">
                    <iconify-icon icon="solar:download-minimalistic-bold" width="15"></iconify-icon>
                    Unduh
                </a>
                <button type="button" id="pdfhubModalClose" class="pdfhub-btn pdfhub-btn--ghost" style="padding:6px 10px;">
                    <iconify-icon icon="solar:close-circle-bold" width="16"></iconify-icon>
                    Tutup
                </button>
            </div>
        </div>
        <div class="pdfhub-modal__body">
            <div class="pdfhub-modal__loading" id="pdfhubModalLoading">
                <iconify-icon icon="svg-spinners:ring-resize" width="32" style="color:#FCD34D;"></iconify-icon>
                <span>Merender dokumen PDF dari server...</span>
            </div>
            <iframe class="pdfhub-modal__frame" id="pdfhubModalFrame" title="Pratinjau PDF"></iframe>
        </div>
    </div>
</div>

<script>
(function() {
    var modal = document.getElementById('pdfhubModal');
    var frame = document.getElementById('pdfhubModalFrame');
    var loading = document.getElementById('pdfhubModalLoading');
    var titleEl = document.getElementById('pdfhubModalTitle').querySelector('span');
    var tabBtn = document.getElementById('pdfhubModalTab');
    var dlBtn = document.getElementById('pdfhubModalDl');
    var closeBtn = document.getElementById('pdfhubModalClose');

    function openPreviewModal(title, inlineUrl, dlUrl) {
        if (!inlineUrl) return;
        titleEl.textContent = title || 'Pratinjau Dokumen PDF';
        tabBtn.href = inlineUrl;
        dlBtn.href = dlUrl || inlineUrl;
        loading.style.display = 'flex';
        frame.src = inlineUrl;
        modal.classList.add('is-open');
        modal.removeAttribute('aria-hidden');
        document.body.style.overflow = 'hidden';
    }

    function closePreviewModal() {
        if (document.activeElement && modal.contains(document.activeElement)) {
            document.activeElement.blur();
        }
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        frame.src = 'about:blank';
        document.body.style.overflow = '';
    }

    frame.addEventListener('load', function() {
        loading.style.display = 'none';
    });

    closeBtn.addEventListener('click', closePreviewModal);
    modal.addEventListener('click', function(e) {
        if (e.target === modal) closePreviewModal();
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && modal.classList.contains('is-open')) {
            closePreviewModal();
        }
    });

    document.querySelectorAll('.js-pdf-modal-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            openPreviewModal(
                btn.getAttribute('data-title'),
                btn.getAttribute('data-inline-url'),
                btn.getAttribute('data-dl-url')
            );
        });
    });

    document.querySelectorAll('.js-pdf-copy-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var url = btn.getAttribute('data-url');
            if (!url) return;
            var notify = function(ok) {
                if (window.Ilmuna && typeof window.Ilmuna.toast === 'function') {
                    window.Ilmuna.toast(ok ? 'success' : 'error', ok ? 'Tautan Disalin' : 'Gagal Menyalin', ok ? url : 'Salin tautan secara manual.');
                }
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(function() { notify(true); }).catch(function() { notify(false); });
            } else {
                var ta = document.createElement('textarea');
                ta.value = url;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try {
                    document.execCommand('copy');
                    notify(true);
                } catch (err) {
                    notify(false);
                }
                document.body.removeChild(ta);
            }
        });
    });
})();
</script>

<?php require_once BASE_PATH . '/includes/footer.php'; ?>
