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

        // Hitung frekuensi prefix kode (mis. "PAI" dari "PAI-411658") di `mapel` aktif
        // agar migrasi/matching aman HANYA bila prefix tersebut unik (1 mapel saja di `mapel`)
        $activePrefixCount = [];
        foreach ($mapelRows as $mr) {
            $k = strtoupper(trim((string)($mr['kode_mapel'] ?? '')));
            $pref = strpos($k, '-') !== false ? substr($k, 0, strpos($k, '-')) : $k;
            if ($pref !== '') {
                $activePrefixCount[$pref] = ($activePrefixCount[$pref] ?? 0) + 1;
            }
        }

        $claimedIds = [];
        $claimedSet = [];
        $claimedByPrefix = [];

        foreach ($mapelRows as $m) {
            $kode = strtoupper(trim((string)($m['kode_mapel'] ?? '')));
            $nama = trim((string)($m['nama_mapel'] ?? ''));
            $kkm  = (float)($m['kkm'] ?: 75);
            if ($nama === '') continue;
            $pref = strpos($kode, '-') !== false ? substr($kode, 0, strpos($kode, '-')) : $kode;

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
                if ($pref !== '' && ($activePrefixCount[$pref] ?? 0) === 1) {
                    $claimedByPrefix[$pref] = $matchedId;
                }
            } else {
                try {
                    $stInsert->execute([$nama, $kode, $kkm, $tahunAktif, $semAktif]);
                    $newId = (int)$pdo->lastInsertId();
                    if ($newId > 0) {
                        $claimedIds[] = $newId;
                        $claimedSet[$newId] = true;
                        if ($pref !== '' && ($activePrefixCount[$pref] ?? 0) === 1) {
                            $claimedByPrefix[$pref] = $newId;
                        }
                    }
                } catch (Throwable $ignore) {}
            }
        }

        // Re-tautkan relasi yatim (guru_mata_pelajaran / kelas_mata_pelajaran) dari baris lama yang
        // prefix kode-nya unik (mis. PAI-961963 -> PAI-411658 saat hanya ada 1 mapel PAI aktif)
        foreach ($mpRows as $mp) {
            $mpId = (int)$mp['id'];
            if (isset($claimedSet[$mpId])) continue;
            $oldK = strtoupper(trim((string)($mp['kode_mapel'] ?? '')));
            $oldPref = strpos($oldK, '-') !== false ? substr($oldK, 0, strpos($oldK, '-')) : $oldK;
            if ($oldPref === '' || !isset($claimedByPrefix[$oldPref])) continue;
            $targetId = (int)$claimedByPrefix[$oldPref];
            if ($targetId <= 0 || $targetId === $mpId) continue;

            // Pindahkan guru_mata_pelajaran & kelas_mata_pelajaran dengan aman (anti-duplikat)
            try {
                $gRows = $pdo->prepare("SELECT id, id_guru FROM `guru_mata_pelajaran` WHERE `id_mata_pelajaran` = ?");
                $gRows->execute([$mpId]);
                foreach ($gRows->fetchAll(PDO::FETCH_ASSOC) as $gr) {
                    $chk = $pdo->prepare("SELECT id FROM `guru_mata_pelajaran` WHERE `id_guru` = ? AND `id_mata_pelajaran` = ? LIMIT 1");
                    $chk->execute([(int)$gr['id_guru'], $targetId]);
                    $existingTargetGmp = (int)$chk->fetchColumn();
                    if ($existingTargetGmp > 0) {
                        $pdo->prepare("UPDATE `kelas_mata_pelajaran` SET `id_guru_mata_pelajaran` = ? WHERE `id_guru_mata_pelajaran` = ?")->execute([$existingTargetGmp, (int)$gr['id']]);
                        $pdo->prepare("DELETE FROM `guru_mata_pelajaran` WHERE `id` = ?")->execute([(int)$gr['id']]);
                    } else {
                        $pdo->prepare("UPDATE `guru_mata_pelajaran` SET `id_mata_pelajaran` = ? WHERE `id` = ?")->execute([$targetId, (int)$gr['id']]);
                    }
                }
            } catch (Throwable $ignore) {}

            try {
                $kRows = $pdo->prepare("SELECT id, id_kelas, id_guru_mata_pelajaran FROM `kelas_mata_pelajaran` WHERE `id_mata_pelajaran` = ?");
                $kRows->execute([$mpId]);
                foreach ($kRows->fetchAll(PDO::FETCH_ASSOC) as $kr) {
                    $chkK = $pdo->prepare("SELECT id, id_guru_mata_pelajaran FROM `kelas_mata_pelajaran` WHERE `id_kelas` = ? AND `id_mata_pelajaran` = ? LIMIT 1");
                    $chkK->execute([(int)$kr['id_kelas'], $targetId]);
                    $existingTargetKmp = $chkK->fetch(PDO::FETCH_ASSOC);
                    if ($existingTargetKmp) {
                        if (empty($existingTargetKmp['id_guru_mata_pelajaran']) && !empty($kr['id_guru_mata_pelajaran'])) {
                            $pdo->prepare("UPDATE `kelas_mata_pelajaran` SET `id_guru_mata_pelajaran` = ? WHERE `id` = ?")
                                ->execute([(int)$kr['id_guru_mata_pelajaran'], (int)$existingTargetKmp['id']]);
                        }
                    } else {
                        $pdo->prepare("UPDATE `kelas_mata_pelajaran` SET `id_mata_pelajaran` = ? WHERE `id` = ?")
                            ->execute([$targetId, (int)$kr['id']]);
                    }
                }
            } catch (Throwable $ignore) {}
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

if (!function_exists('ilmuna_sync_kmp_guru_assignments')) {
    /**
     * Auto-heal relasi `kelas_mata_pelajaran.id_guru_mata_pelajaran`:
     * 1. Bersihkan pointer `id_guru_mata_pelajaran` yang sudah yatim (gmp tidak ada lagi) -> NULL.
     * 2. Jika suatu `id_mata_pelajaran` memiliki TEPAT 1 guru pengampu di `guru_mata_pelajaran`,
     *    otomatis isi `kelas_mata_pelajaran.id_guru_mata_pelajaran` yang masih NULL agar guru
     *    langsung muncul di Modul Ajar, Prota/Prosem, Absensi, Jadwal, dan Total Mengajar.
     */
    function ilmuna_sync_kmp_guru_assignments(PDO $pdo, array $mapelIds = []): int {
        $updated = 0;

        // 1. Bersihkan pointer gmp yang tidak valid
        try {
            $pdo->exec("
                UPDATE `kelas_mata_pelajaran`
                SET `id_guru_mata_pelajaran` = NULL
                WHERE `id_guru_mata_pelajaran` IS NOT NULL
                  AND `id_guru_mata_pelajaran` NOT IN (SELECT `id` FROM `guru_mata_pelajaran`)
            ");
        } catch (Throwable $ignore) {}

        // 2. Cari id_mata_pelajaran yang masih memiliki KMP dengan id_guru_mata_pelajaran IS NULL
        $targetMapelIds = array_values(array_unique(array_filter(array_map('intval', $mapelIds))));
        try {
            if (empty($targetMapelIds)) {
                $targetMapelIds = array_map('intval', $pdo->query("
                    SELECT DISTINCT `id_mata_pelajaran`
                    FROM `kelas_mata_pelajaran`
                    WHERE `id_guru_mata_pelajaran` IS NULL
                ")->fetchAll(PDO::FETCH_COLUMN) ?: []);
            }
        } catch (Throwable $ignore) {
            return 0;
        }

        if (empty($targetMapelIds)) {
            return 0;
        }

        try {
            $stGmp = $pdo->prepare("SELECT `id` FROM `guru_mata_pelajaran` WHERE `id_mata_pelajaran` = ? ORDER BY `id` ASC");
            $stUpd = $pdo->prepare("UPDATE `kelas_mata_pelajaran` SET `id_guru_mata_pelajaran` = ? WHERE `id_mata_pelajaran` = ? AND `id_guru_mata_pelajaran` IS NULL");
            foreach ($targetMapelIds as $mid) {
                if ($mid <= 0) continue;
                $stGmp->execute([$mid]);
                $gmpIds = $stGmp->fetchAll(PDO::FETCH_COLUMN) ?: [];
                // Isi otomatis hanya jika guru pengampu mapel ini tunggal (tidak ambigu)
                if (count($gmpIds) === 1) {
                    $stUpd->execute([(int)$gmpIds[0], $mid]);
                    $updated += $stUpd->rowCount();
                }
            }
        } catch (Throwable $ignore) {}

        return $updated;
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

if (!function_exists('ilmuna_detect_fase_info')) {
    /**
     * Deteksi Terpusat Jenjang, Tingkat Kelas, & Fase Kurikulum Merdeka (Kemendikdasmen):
     * - Fase A : Kelas 1–2  SD/MI/Paket A (I, II)
     * - Fase B : Kelas 3–4  SD/MI/Paket A (III, IV)
     * - Fase C : Kelas 5–6  SD/MI/Paket A (V, VI)
     * - Fase D : Kelas 7–9  SMP/MTs/Paket B (VII, VIII, IX)
     * - Fase E : Kelas 10   SMA/MA/SMK/MAK/Paket C (X)
     * - Fase F : Kelas 11–12 SMA/MA/SMK/MAK/Paket C, sampai Kelas 13 SMK program 4 tahun (XI, XII, XIII)
     *
     * Aman terhadap angka rombel (mis. "X-11", "X-12", "10-11" tetap Fase E; "XI-10" tetap Fase F;
     * "IX-A" tetap Fase D; "13 TKR 1" / "XIII RPL" adalah Fase F).
     */
    function ilmuna_detect_fase_info(string $namaKelas): array {
        $raw = strtoupper(trim($namaKelas));
        $norm = preg_replace('/\s+/', ' ', $raw);

        // Hapus prefiks umum di awal nama kelas agar token tingkat berada tepat di awal
        $stripped = $norm;
        $prefixPattern = '/^(?:KELAS|KLS|ROMBEL|TINGKAT|TKT|PAKET\s+[ABC]|SMA|SMK|MA|MAK|SMP|MTS|SD|MI)[\s.:\-\/]+/i';
        for ($i = 0; $i < 4; $i++) {
            $next = preg_replace($prefixPattern, '', $stripped);
            if ($next === $stripped) break;
            $stripped = trim($next);
        }

        $gradeNum = 0;
        $romanToNum = [
            'XIII' => 13, 'XII' => 12, 'XI' => 11, 'X' => 10,
            'IX'   => 9,  'VIII' => 8, 'VII' => 7,
            'VI'   => 6,  'V' => 5,    'IV' => 4,  'III' => 3, 'II' => 2, 'I' => 1,
        ];
        $numToRoman = array_flip($romanToNum);

        // 1. Cek angka tingkat di AWAL string (13, 12, 11, 10, 1..9 — hindari angka 3 digit seperti 101)
        if (preg_match('/^(13|12|11|10|[1-9])(?!\d)/', $stripped, $m)) {
            $gradeNum = (int)$m[1];
        }

        // 2. Cek angka Romawi di AWAL string (terpanjang dulu: XIII..I)
        if ($gradeNum === 0) {
            if (preg_match('/^(XIII|XII|XI|IX|VIII|VII|VI|IV|III|II|X|V|I)(?=$|[\s\-\/._0-9])/', $stripped, $m)) {
                $gradeNum = $romanToNum[$m[1]] ?? 0;
            } elseif (preg_match('/^(XIII|XII|XI|X)(?=(?:IPA|IPS|MIPA|TKJ|RPL|TKR|AKL|OTKP|BDP|MM|DKV|TBSM|TSM|MPLB|TJKT|PPLG|ATPH|FKK|KEAGAMAAN|BAHASA|AGAMA|UMUM))/', $stripped, $m)) {
                $gradeNum = $romanToNum[$m[1]] ?? 0;
            }
        }

        // 3. Fallback: cari token tingkat berdiri sendiri di tengah string (mis. "Paket C Kelas 10", "TKJ XIII")
        if ($gradeNum === 0) {
            if (preg_match('/\b(?:KELAS|KLS|TINGKAT|TKT)\s*(13|12|11|10|[1-9])\b/', $norm, $m)) {
                $gradeNum = (int)$m[1];
            } elseif (preg_match('/\b(XIII|XII|XI|IX|VIII|VII|VI|IV|III|II|X)\b/', $norm, $m)) {
                $gradeNum = $romanToNum[$m[1]] ?? 0;
            } elseif (preg_match('/\b(13|12|11|10)\b/', $norm, $m)) {
                $gradeNum = (int)$m[1];
            }
        }

        if ($gradeNum >= 11 && $gradeNum <= 13) {
            $rom = $numToRoman[$gradeNum];
            $badge = ($gradeNum === 11) ? 'teal' : 'navy';
            return [
                'fase'      => 'Fase F',
                'grade'     => $rom,
                'grade_num' => $gradeNum,
                'tingkat'   => 'Kelas ' . $rom,
                'label'     => 'Kelas ' . $rom . ' (Fase F)',
                'badge'     => $badge,
            ];
        }
        if ($gradeNum === 10) {
            return [
                'fase'      => 'Fase E',
                'grade'     => 'X',
                'grade_num' => 10,
                'tingkat'   => 'Kelas X',
                'label'     => 'Kelas X (Fase E)',
                'badge'     => 'sky',
            ];
        }
        if ($gradeNum >= 7 && $gradeNum <= 9) {
            $rom = $numToRoman[$gradeNum];
            return [
                'fase'      => 'Fase D',
                'grade'     => $rom,
                'grade_num' => $gradeNum,
                'tingkat'   => 'Kelas ' . $rom,
                'label'     => 'Kelas ' . $rom . ' (Fase D)',
                'badge'     => 'emerald',
            ];
        }
        if ($gradeNum >= 5 && $gradeNum <= 6) {
            $rom = $numToRoman[$gradeNum];
            return [
                'fase'      => 'Fase C',
                'grade'     => $rom,
                'grade_num' => $gradeNum,
                'tingkat'   => 'Kelas ' . $rom,
                'label'     => 'Kelas ' . $rom . ' (Fase C)',
                'badge'     => 'gold',
            ];
        }
        if ($gradeNum >= 3 && $gradeNum <= 4) {
            $rom = $numToRoman[$gradeNum];
            return [
                'fase'      => 'Fase B',
                'grade'     => $rom,
                'grade_num' => $gradeNum,
                'tingkat'   => 'Kelas ' . $rom,
                'label'     => 'Kelas ' . $rom . ' (Fase B)',
                'badge'     => 'gold',
            ];
        }
        if ($gradeNum >= 1 && $gradeNum <= 2) {
            $rom = $numToRoman[$gradeNum];
            return [
                'fase'      => 'Fase A',
                'grade'     => $rom,
                'grade_num' => $gradeNum,
                'tingkat'   => 'Kelas ' . $rom,
                'label'     => 'Kelas ' . $rom . ' (Fase A)',
                'badge'     => 'gold',
            ];
        }

        return [
            'fase'      => 'Umum',
            'grade'     => 'Lainnya',
            'grade_num' => 0,
            'tingkat'   => 'Rombel',
            'label'     => 'Rombel Umum',
            'badge'     => 'gold',
        ];
    }
}

if (!function_exists('ilmuna_detect_fase')) {
    function ilmuna_detect_fase(string $namaKelas, string $default = 'Fase E'): string {
        $info = ilmuna_detect_fase_info($namaKelas);
        return ($info['fase'] !== 'Umum') ? $info['fase'] : $default;
    }
}
