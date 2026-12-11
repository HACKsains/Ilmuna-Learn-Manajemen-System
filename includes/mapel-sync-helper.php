<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — SINKRONISASI MASTER `mapel` -> `mata_pelajaran`
 * ==============================================================================
 * Menjamin Single Source of Truth antara menu Data Mata Pelajaran (`mapel`)
 * dengan tabel relasi (`mata_pelajaran`) yang digunakan oleh:
 *   - Template & Export/Import Kelas (`classes-excel.php`, `classes.php`)
 *   - Template & Export/Import Guru (`teachers-excel.php`, `teachers.php`)
 *   - Manajemen Mata Pelajaran (`subjects.php`, `subjects-excel.php`)
 *
 * Aturan Keamanan Data:
 * 1. Kode mapel resmi dari tabel `mapel` (mis. PAI-411658) dipertahankan utuh
 *    dan TIDAK pernah ditimpa ulang dengan kode acak.
 * 2. Baris yatim/hantu di `mata_pelajaran` yang sudah tidak ada di `mapel` akan
 *    dibersihkan otomatis HANYA jika 0 relasi FK aktif di seluruh tabel turunan.
 * 3. Jika baris lama masih punya riwayat relasi FK, data tetap aman di DB namun
 *    tidak ditampilkan pada katalog referensi template baru.
 * ==============================================================================
 */

if (!function_exists('ilmuna_count_mata_pelajaran_refs')) {
    function ilmuna_count_mata_pelajaran_refs(PDO $pdo, int $mpId): int {
        $checks = [
            ['kelas_mata_pelajaran', 'id_mata_pelajaran'],
            ['guru_mata_pelajaran', 'id_mata_pelajaran'],
            ['kuesioner', 'id_mata_pelajaran'],
            ['asesmen_sumatif', 'id_mata_pelajaran'],
            ['asesmen_formatif', 'id_mata_pelajaran'],
            ['asesmen_diagnostik', 'id_mata_pelajaran'],
            ['pengayaan_remedial', 'id_mata_pelajaran'],
            ['materi', 'id_mata_pelajaran'],
            ['jadwal_pelajaran', 'id_mata_pelajaran'],
            ['catatan_pelanggaran', 'id_mata_pelajaran'],
        ];
        $total = 0;
        foreach ($checks as $pair) {
            try {
                $st = $pdo->prepare("SELECT COUNT(*) FROM `{$pair[0]}` WHERE `{$pair[1]}` = ?");
                $st->execute([$mpId]);
                $total += (int)$st->fetchColumn();
                if ($total > 0) {
                    return $total;
                }
            } catch (Throwable $ignore) {
                // Tabel atau kolom tidak ada pada skema tertentu — lewati aman
            }
        }
        return $total;
    }
}

if (!function_exists('ilmuna_sync_mapel_to_mata_pelajaran')) {
    /**
     * Sinkronisasi satu arah terukur `mapel` (master UI) -> `mata_pelajaran` (tabel relasi).
     * Mengembalikan array ID `mata_pelajaran` yang aktif & cocok 1-ke-1 dengan `mapel`.
     */
    function ilmuna_sync_mapel_to_mata_pelajaran(PDO $pdo, array $opts = []): array {
        static $cachedIds = null;
        $force = !empty($opts['force']);
        if ($cachedIds !== null && !$force) {
            return $cachedIds;
        }

        try {
            $mapelRows = $pdo->query("SELECT id, kode_mapel, nama_mapel, kkm FROM `mapel` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            // Tabel `mapel` belum ada — fallback ke semua baris `mata_pelajaran`
            try {
                return array_map('intval', $pdo->query("SELECT id FROM `mata_pelajaran` ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN) ?: []);
            } catch (Throwable $e2) {
                return [];
            }
        }

        try {
            $mpRows = $pdo->query("SELECT id, kode_mapel, nama_mata_pelajaran, kktp, tahun_pelajaran, semester FROM `mata_pelajaran` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }

        // Jika `mapel` kosong, bersihkan orphan hanya jika dipicu eksplisit (misal setelah delete semua mapel)
        if (empty($mapelRows)) {
            if (!empty($opts['allow_empty_cleanup'])) {
                $delSt = $pdo->prepare("DELETE FROM `mata_pelajaran` WHERE id = ?");
                foreach ($mpRows as $mp) {
                    $mpId = (int)$mp['id'];
                    if (ilmuna_count_mata_pelajaran_refs($pdo, $mpId) === 0) {
                        try { $delSt->execute([$mpId]); } catch (Throwable $ignore) {}
                    }
                }
                $cachedIds = [];
                return [];
            }
            $cachedIds = array_map(function($r) { return (int)$r['id']; }, $mpRows);
            return $cachedIds;
        }

        // Ambil tahun pelajaran & semester aktif dari identitas_sekolah (fallback standar)
        $tahunAktif = '2026/2027';
        $semAktif   = 'Ganjil';
        try {
            $sch = $pdo->query("SELECT tahun_pelajaran_aktif, semester_aktif FROM `identitas_sekolah` ORDER BY is_active DESC, id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($sch) {
                if (!empty($sch['tahun_pelajaran_aktif'])) $tahunAktif = trim((string)$sch['tahun_pelajaran_aktif']);
                if (!empty($sch['semester_aktif']) && in_array($sch['semester_aktif'], ['Ganjil', 'Genap'], true)) {
                    $semAktif = $sch['semester_aktif'];
                }
            }
        } catch (Throwable $ignore) {}

        $oldKode = isset($opts['old_kode']) ? strtoupper(trim((string)$opts['old_kode'])) : '';
        $oldNama = isset($opts['old_nama']) ? strtolower(trim((string)$opts['old_nama'])) : '';
        $newKodeHint = isset($opts['new_kode']) ? strtoupper(trim((string)$opts['new_kode'])) : '';

        $mpById   = [];
        $mpByCode = [];
        $mpByName = [];
        foreach ($mpRows as $mp) {
            $id = (int)$mp['id'];
            $mpById[$id] = $mp;
            $c = strtoupper(trim((string)($mp['kode_mapel'] ?? '')));
            if ($c !== '' && !isset($mpByCode[$c])) {
                $mpByCode[$c] = $id;
            }
            $n = strtolower(trim((string)($mp['nama_mata_pelajaran'] ?? '')));
            if ($n !== '' && !isset($mpByName[$n])) {
                $mpByName[$n] = $id;
            }
        }

        $stUpdate = $pdo->prepare("UPDATE `mata_pelajaran` SET `kode_mapel` = ?, `nama_mata_pelajaran` = ?, `kktp` = ? WHERE `id` = ?");
        $stInsert = $pdo->prepare("INSERT INTO `mata_pelajaran` (`nama_mata_pelajaran`, `kode_mapel`, `kktp`, `tahun_pelajaran`, `semester`) VALUES (?, ?, ?, ?, ?)");

        $claimedIds = [];
        $claimedSet = [];

        foreach ($mapelRows as $m) {
            $kode = strtoupper(trim((string)($m['kode_mapel'] ?? '')));
            $nama = trim((string)($m['nama_mapel'] ?? ''));
            $kkm  = (float)($m['kkm'] ?: 75);
            if ($nama === '') continue;

            $matchedId = 0;

            // 1. Cocokkan kode_mapel persis
            if ($kode !== '' && isset($mpByCode[$kode]) && !isset($claimedSet[$mpByCode[$kode]])) {
                $matchedId = $mpByCode[$kode];
            }
            // 2. Bila sedang edit (rename kode/nama), cocokkan kode/nama lama agar relasi FK utuh
            if ($matchedId === 0 && $newKodeHint !== '' && $kode === $newKodeHint) {
                if ($oldKode !== '' && isset($mpByCode[$oldKode]) && !isset($claimedSet[$mpByCode[$oldKode]])) {
                    $matchedId = $mpByCode[$oldKode];
                } elseif ($oldNama !== '' && isset($mpByName[$oldNama]) && !isset($claimedSet[$mpByName[$oldNama]])) {
                    $matchedId = $mpByName[$oldNama];
                }
            }
            // 3. Cocokkan nama persis (case-insensitive)
            $namaLower = strtolower($nama);
            if ($matchedId === 0 && isset($mpByName[$namaLower]) && !isset($claimedSet[$mpByName[$namaLower]])) {
                $matchedId = $mpByName[$namaLower];
            }

            if ($matchedId > 0) {
                $cur = $mpById[$matchedId];
                $curKode = strtoupper(trim((string)($cur['kode_mapel'] ?? '')));
                $curNama = trim((string)($cur['nama_mata_pelajaran'] ?? ''));
                $curKktp = (float)($cur['kktp'] ?? 0);
                if ($curKode !== $kode || $curNama !== $nama || abs($curKktp - $kkm) > 0.001) {
                    try {
                        $stUpdate->execute([$kode, $nama, $kkm, $matchedId]);
                    } catch (Throwable $ignore) {}
                }
                $claimedIds[] = $matchedId;
                $claimedSet[$matchedId] = true;
            } else {
                try {
                    $stInsert->execute([$nama, $kode, $kkm, $tahunAktif, $semAktif]);
                    $newId = (int)$pdo->lastInsertId();
                    if ($newId > 0) {
                        $claimedIds[] = $newId;
                        $claimedSet[$newId] = true;
                    }
                } catch (Throwable $ignore) {}
            }
        }

        // Bersihkan baris yatim/hantu di `mata_pelajaran` yang tidak ada di `mapel` & 0 relasi aktif
        $stDel = $pdo->prepare("DELETE FROM `mata_pelajaran` WHERE `id` = ?");
        foreach ($mpRows as $mp) {
            $mpId = (int)$mp['id'];
            if (isset($claimedSet[$mpId])) continue;
            if (ilmuna_count_mata_pelajaran_refs($pdo, $mpId) === 0) {
                try {
                    $stDel->execute([$mpId]);
                } catch (Throwable $ignore) {}
            }
        }

        $cachedIds = $claimedIds;
        return $claimedIds;
    }
}

if (!function_exists('ilmuna_get_synced_mapel_catalog')) {
    /**
     * Mengembalikan katalog mata pelajaran aktif (100% sinkron dengan tabel `mapel`)
     * lengkap dengan info `guru_pengampu` dan `default_id_guru_mata_pelajaran`,
     * tanpa pernah menimpa `kode_mapel` resmi dengan kode acak.
     */
    function ilmuna_get_synced_mapel_catalog(PDO $pdo, bool $forceSync = false): array {
        $activeMpIds = ilmuna_sync_mapel_to_mata_pelajaran($pdo, ['force' => $forceSync]);
        if (empty($activeMpIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($activeMpIds), '?'));
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $guruConcat = ($driver === 'sqlite')
            ? "GROUP_CONCAT(DISTINCT g.nama_guru)"
            : "GROUP_CONCAT(DISTINCT g.nama_guru ORDER BY g.nama_guru SEPARATOR ', ')";
        $sql = "
            SELECT mp.id, mp.kode_mapel, mp.nama_mata_pelajaran, mp.kktp, mp.semester, mp.tahun_pelajaran,
                   {$guruConcat} AS guru_pengampu,
                   MIN(gmp.id) AS default_id_guru_mata_pelajaran
            FROM `mata_pelajaran` mp
            LEFT JOIN `guru_mata_pelajaran` gmp ON gmp.id_mata_pelajaran = mp.id
            LEFT JOIN `guru` g ON gmp.id_guru = g.id
            WHERE mp.id IN ({$placeholders})
            GROUP BY mp.id, mp.kode_mapel, mp.nama_mata_pelajaran, mp.kktp, mp.semester, mp.tahun_pelajaran
            ORDER BY mp.id ASC
        ";
        $st = $pdo->prepare($sql);
        $st->execute($activeMpIds);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Hanya isi kode jika benar-benar kosong — JANGAN PERNAH timpa kode resmi dari `mapel`!
        foreach ($rows as &$item) {
            $id = (int)$item['id'];
            $kode = trim((string)($item['kode_mapel'] ?? ''));
            if ($kode === '') {
                if (function_exists('ilmuna_generate_subject_code')) {
                    $kode = ilmuna_generate_subject_code($pdo, $item['nama_mata_pelajaran'], $id);
                } else {
                    $singkat = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $item['nama_mata_pelajaran']), 0, 3) ?: 'MPL');
                    $kode = $singkat . '-' . random_int(10, 99) . $id . random_int(100, 999);
                }
                try {
                    $pdo->prepare("UPDATE `mata_pelajaran` SET `kode_mapel` = ? WHERE `id` = ?")->execute([$kode, $id]);
                } catch (Throwable $ignore) {}
                $item['kode_mapel'] = $kode;
            }
        }
        unset($item);

        return $rows;
    }
}
