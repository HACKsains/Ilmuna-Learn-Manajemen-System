<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — SHARED HELPER AKSES EXAM KUESIONER (LAZY LOAD + REAL-TIME SSE)
 * ==============================================================================
 * Single Source of Truth untuk query baris akses kuesioner, filter, rekonsiliasi
 * sesi kedaluwarsa, statistik KPI, dan watermark perubahan real-time SSE.
 * ==============================================================================
 */

if (!function_exists('kueAccessSelectBase')) {
    function kueAccessSelectBase() {
        return "
            SELECT
                'kuesioner' AS tipe_kategori,
                ak.id,
                ak.id_kuesioner,
                ak.id_kuesioner AS id_asesmen,
                ak.nomor_peserta,
                ak.username_ujian,
                ak.password_ujian,
                ak.token_sesi,
                CASE
                    WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 'Selesai'
                    WHEN COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1 OR COALESCE(csu.status_sesi, '') = 'Terkunci / Freeze' OR ak.status_akses = 'Terkunci' THEN 'Terkunci'
                    WHEN COALESCE(csu.status_sesi, '') = 'Sedang Mengerjakan' OR ak.status_akses = 'Sedang Mengerjakan' THEN 'Sedang Mengerjakan'
                    ELSE ak.status_akses
                END AS status_akses,
                COALESCE(csu.status_sesi, ak.status_akses) AS status_sesi,
                ak.waktu_mulai,
                COALESCE(ak.waktu_selesai, csu.waktu_selesai) AS waktu_selesai,
                CASE
                    WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 0
                    WHEN (ak.status_akses IN ('Sedang Mengerjakan', 'Terkunci') OR COALESCE(csu.status_sesi, '') IN ('Sedang Mengerjakan', 'Terkunci / Freeze') OR COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1)
                         AND COALESCE(csu.sisa_waktu_detik, ak.sisa_waktu_detik) > 0
                         AND COALESCE(csu.updated_at, csu.waktu_freeze, ak.updated_at, csu.waktu_mulai, ak.waktu_mulai) IS NOT NULL THEN
                        GREATEST(0, CAST(COALESCE(csu.sisa_waktu_detik, ak.sisa_waktu_detik) AS SIGNED) - TIMESTAMPDIFF(SECOND, COALESCE(csu.updated_at, csu.waktu_freeze, ak.updated_at, csu.waktu_mulai, ak.waktu_mulai), NOW()))
                    ELSE
                        COALESCE(csu.sisa_waktu_detik, ak.sisa_waktu_detik)
                END AS sisa_waktu_detik,
                ak.ip_address,
                s.id AS id_siswa,
                s.nama_lengkap AS nama_siswa,
                s.nama_lengkap,
                s.nis,
                s.nisn,
                s.gmail,
                s.foto,
                ak.id_kelas,
                k.nama_kelas,
                COALESCE(q.tahun_pelajaran, k.tahun_pelajaran, '2026/2027') AS tahun_pelajaran,
                COALESCE(q.semester, 'Ganjil') AS semester,
                q.kode_kuesioner,
                q.jenis_instrumen,
                q.judul AS judul_kuesioner,
                q.judul AS judul_asesmen,
                q.durasi_menit,
                q.skala_default,
                q.tanggal_mulai,
                q.jam_mulai,
                q.jam_selesai,
                COALESCE(mp.nama_mata_pelajaran, 'Umum') AS nama_mata_pelajaran,
                csu.id AS id_cbt_sesi,
                COALESCE(csu.is_frozen, 0) AS is_frozen,
                COALESCE(csu.is_locked_admin, 0) AS is_locked_admin,
                COALESCE(csu.total_pelanggaran, 0) AS total_pelanggaran,
                csu.alasan_freeze,
                csu.waktu_freeze,
                csu.device_model,
                GREATEST(
                    COALESCE(kr.total_terjawab, 0),
                    (SELECT COUNT(*) FROM kuesioner_jawaban kj WHERE kj.id_kuesioner = ak.id_kuesioner AND kj.id_siswa = ak.id_siswa)
                ) AS total_terjawab,
                COALESCE(
                    NULLIF(kr.total_item, 0),
                    (SELECT COUNT(*) FROM kuesioner_item ki WHERE ki.id_kuesioner = ak.id_kuesioner),
                    0
                ) AS total_item
            FROM akses_kuesioner ak
            JOIN siswa s ON ak.id_siswa = s.id
            JOIN kelas k ON ak.id_kelas = k.id
            JOIN kuesioner q ON ak.id_kuesioner = q.id
            LEFT JOIN mata_pelajaran mp ON q.id_mata_pelajaran = mp.id
            LEFT JOIN cbt_sesi_ujian csu ON (csu.tipe_asesmen = 'kuesioner' AND csu.id_asesmen = ak.id_kuesioner AND csu.id_siswa = ak.id_siswa)
            LEFT JOIN kuesioner_respon kr ON (kr.id_kuesioner = ak.id_kuesioner AND kr.id_siswa = ak.id_siswa)
        ";
    }
}

if (!function_exists('kueAccessBuildWhere')) {
    function kueAccessBuildWhere(array $filters) {
        $kuesionerId = (int)($filters['kuesioner_id'] ?? 0);
        $kelasId     = (int)($filters['kelas_id'] ?? 0);
        $jenis       = trim((string)($filters['jenis'] ?? 'all'));
        $status      = trim((string)($filters['status'] ?? 'all'));
        $search      = trim((string)($filters['search'] ?? ''));

        $where  = ['1=1'];
        $params = [];

        if ($kuesionerId > 0) {
            $where[]  = 'ak.id_kuesioner = ?';
            $params[] = $kuesionerId;
        }
        if ($kelasId > 0) {
            $where[]  = 'ak.id_kelas = ?';
            $params[] = $kelasId;
        }
        if ($jenis !== '' && $jenis !== 'all') {
            $where[]  = 'q.jenis_instrumen = ?';
            $params[] = $jenis;
        }
        if ($status !== '' && $status !== 'all') {
            if ($status === 'Terkunci') {
                $where[] = "(ak.status_akses = 'Terkunci' OR COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1 OR COALESCE(csu.status_sesi, '') = 'Terkunci / Freeze') AND ak.status_akses != 'Selesai' AND COALESCE(csu.status_sesi, '') != 'Selesai'";
            } elseif ($status === 'Selesai') {
                $where[] = "(ak.status_akses = 'Selesai' OR COALESCE(csu.status_sesi, '') = 'Selesai')";
            } elseif ($status === 'Sedang Mengerjakan') {
                $where[] = "(ak.status_akses = 'Sedang Mengerjakan' OR COALESCE(csu.status_sesi, '') = 'Sedang Mengerjakan') AND COALESCE(csu.is_frozen, 0) = 0 AND COALESCE(csu.is_locked_admin, 0) = 0 AND ak.status_akses != 'Terkunci' AND ak.status_akses != 'Selesai' AND COALESCE(csu.status_sesi, '') != 'Selesai'";
            } elseif ($status === 'Belum Mulai') {
                $where[] = "ak.status_akses = 'Belum Mulai' AND (csu.status_sesi IS NULL OR csu.status_sesi = '' OR csu.status_sesi = 'Belum Mulai') AND COALESCE(csu.is_frozen, 0) = 0 AND COALESCE(csu.is_locked_admin, 0) = 0";
            } else {
                $where[]  = '(ak.status_akses = ? OR csu.status_sesi = ?)';
                $params[] = $status;
                $params[] = $status;
            }
        }
        if ($search !== '') {
            $like = "%{$search}%";
            $where[] = '(s.nama_lengkap LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ? OR ak.nomor_peserta LIKE ? OR ak.username_ujian LIKE ? OR q.judul LIKE ? OR q.kode_kuesioner LIKE ? OR k.nama_kelas LIKE ? OR mp.nama_mata_pelajaran LIKE ?)';
            $params  = array_merge($params, [$like, $like, $like, $like, $like, $like, $like, $like, $like]);
        }

        return [implode(' AND ', $where), $params];
    }
}

if (!function_exists('kueReconcileExpiredAccessRows')) {
    function kueReconcileExpiredAccessRows(PDO $pdo, array &$rows) {
        $changed = false;
        foreach ($rows as &$rItem) {
            $stAkses = $rItem['status_akses'] ?? '';
            $sisaSec = isset($rItem['sisa_waktu_detik']) && $rItem['sisa_waktu_detik'] !== null ? (int)$rItem['sisa_waktu_detik'] : null;
            if (in_array($stAkses, ['Sedang Mengerjakan', 'Terkunci'], true) && $sisaSec !== null && $sisaSec <= 0 && !empty($rItem['waktu_mulai'])) {
                $idKue = (int)($rItem['id_kuesioner'] ?? 0);
                $idSw  = (int)($rItem['id_siswa'] ?? 0);
                if ($idKue > 0 && $idSw > 0) {
                    $pdo->prepare("UPDATE `cbt_sesi_ujian` SET `status_sesi` = 'Selesai', `is_frozen` = 0, `is_locked_admin` = 0, `sisa_waktu_detik` = 0, `waktu_selesai` = COALESCE(`waktu_selesai`, NOW()), `updated_at` = NOW() WHERE `tipe_asesmen` = 'kuesioner' AND `id_asesmen` = ? AND `id_siswa` = ?")->execute([$idKue, $idSw]);
                    $pdo->prepare("UPDATE `akses_kuesioner` SET `status_akses` = 'Selesai', `sisa_waktu_detik` = 0, `waktu_selesai` = COALESCE(`waktu_selesai`, NOW()), `updated_at` = NOW() WHERE `id_kuesioner` = ? AND `id_siswa` = ?")->execute([$idKue, $idSw]);
                    $rItem['status_akses']     = 'Selesai';
                    $rItem['status_sesi']      = 'Selesai';
                    $rItem['is_frozen']        = 0;
                    $rItem['is_locked_admin']  = 0;
                    $rItem['sisa_waktu_detik'] = 0;
                    $changed = true;
                }
            }
        }
        unset($rItem);
        return $changed;
    }
}

if (!function_exists('kueComputeAccessStats')) {
    function kueComputeAccessStats(PDO $pdo) {
        $row = $pdo->query("
            SELECT
                COUNT(*) AS total,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 0
                        WHEN COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1 OR COALESCE(csu.status_sesi, '') = 'Terkunci / Freeze' OR ak.status_akses = 'Terkunci' THEN 0
                        WHEN COALESCE(csu.status_sesi, '') = 'Sedang Mengerjakan' OR ak.status_akses = 'Sedang Mengerjakan' THEN 1
                        ELSE 0
                    END
                ), 0) AS active_now,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 0
                        WHEN COALESCE(csu.is_frozen, 0) = 1 OR COALESCE(csu.is_locked_admin, 0) = 1 OR COALESCE(csu.status_sesi, '') = 'Terkunci / Freeze' OR ak.status_akses = 'Terkunci' THEN 1
                        ELSE 0
                    END
                ), 0) AS locked,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(csu.status_sesi, '') = 'Selesai' OR ak.status_akses = 'Selesai' THEN 1
                        ELSE 0
                    END
                ), 0) AS completed
            FROM akses_kuesioner ak
            LEFT JOIN cbt_sesi_ujian csu ON (csu.tipe_asesmen = 'kuesioner' AND csu.id_asesmen = ak.id_kuesioner AND csu.id_siswa = ak.id_siswa)
        ")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_now' => 0, 'locked' => 0, 'completed' => 0];

        $total     = (int)($row['total'] ?? 0);
        $active    = (int)($row['active_now'] ?? 0);
        $locked    = (int)($row['locked'] ?? 0);
        $completed = (int)($row['completed'] ?? 0);
        return [
            'total'       => $total,
            'active_now'  => $active,
            'locked'      => $locked,
            'completed'   => $completed,
            'not_started' => max(0, $total - $active - $locked - $completed),
        ];
    }
}

if (!function_exists('kueFetchAccessRowById')) {
    function kueFetchAccessRowById(PDO $pdo, $idAkses) {
        $st = $pdo->prepare(kueAccessSelectBase() . " WHERE ak.id = ? LIMIT 1");
        $st->execute([(int)$idAkses]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $tmp = [$row];
        kueReconcileExpiredAccessRows($pdo, $tmp);
        return $tmp[0];
    }
}

if (!function_exists('kueAccessRowSig')) {
    function kueAccessRowSig(array $r) {
        return implode('|', [
            (string)($r['status_akses'] ?? ''),
            (string)($r['is_frozen'] ?? '0'),
            (string)($r['is_locked_admin'] ?? '0'),
            (string)($r['total_pelanggaran'] ?? '0'),
            (string)($r['token_sesi'] ?? ''),
            (string)($r['password_ujian'] ?? ''),
            (string)($r['username_ujian'] ?? ''),
            (string)($r['total_terjawab'] ?? '0'),
            (string)($r['total_item'] ?? '0'),
            (string)($r['judul_kuesioner'] ?? ''),
            (string)($r['nama_kelas'] ?? ''),
        ]);
    }
}

if (!function_exists('kueAccessLiveWatermark')) {
    /**
     * Watermark ringan sub-milidetik untuk mendeteksi setiap mutasi akses/sesi/jawaban/pelanggaran
     * kuesioner secara instan pada SSE stream tanpa membebani MySQL.
     */
    function kueAccessLiveWatermark(PDO $pdo) {
        $row = $pdo->query("
            SELECT
                (SELECT CONCAT_WS(':', COUNT(*), COALESCE(MAX(id), 0), COALESCE(MAX(UNIX_TIMESTAMP(updated_at)), 0),
                    COALESCE(SUM(CASE WHEN status_akses = 'Sedang Mengerjakan' THEN 1 ELSE 0 END), 0),
                    COALESCE(SUM(CASE WHEN status_akses = 'Terkunci' THEN 1 ELSE 0 END), 0),
                    COALESCE(SUM(CASE WHEN status_akses = 'Selesai' THEN 1 ELSE 0 END), 0))
                 FROM akses_kuesioner) AS ak_sig,
                (SELECT CONCAT_WS(':', COUNT(*), COALESCE(MAX(UNIX_TIMESTAMP(updated_at)), 0),
                    COALESCE(SUM(is_frozen), 0), COALESCE(SUM(is_locked_admin), 0), COALESCE(SUM(total_pelanggaran), 0))
                 FROM cbt_sesi_ujian WHERE tipe_asesmen = 'kuesioner') AS csu_sig,
                (SELECT CONCAT_WS(':', COUNT(*), COALESCE(MAX(UNIX_TIMESTAMP(waktu_simpan)), 0))
                 FROM kuesioner_jawaban) AS kj_sig,
                (SELECT CONCAT_WS(':', COUNT(*), COALESCE(MAX(UNIX_TIMESTAMP(updated_at)), 0))
                 FROM kuesioner_respon) AS kr_sig
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        $cbtFlag = function_exists('getCbtEventVersion') ? getCbtEventVersion() : '0';
        return md5(implode('#', [
            $cbtFlag,
            (string)($row['ak_sig'] ?? ''),
            (string)($row['csu_sig'] ?? ''),
            (string)($row['kj_sig'] ?? ''),
            (string)($row['kr_sig'] ?? ''),
        ]));
    }
}
