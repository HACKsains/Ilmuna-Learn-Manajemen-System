<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — SCHEMA & SCORING ENGINE KUESIONER, ANGKET & SURVEI PER KELAS
 * ==============================================================================
 * 1. Auto-ensure 7 tabel dedicated Klaster 19 (terpisah penuh dari Asesmen):
 *    - kuesioner
 *    - kuesioner_kelas
 *    - kuesioner_item
 *    - kuesioner_item_opsi
 *    - akses_kuesioner
 *    - kuesioner_respon
 *    - kuesioner_jawaban
 * 2. Auto-extend ENUM `tipe_asesmen` pada `cbt_sesi_ujian`, `cbt_jawaban_siswa`,
 *    dan `cbt_log_pelanggaran_exambro` untuk menambahkan `'kuesioner'`.
 * 3. Engine Penyimpanan Jawaban, Reverse Scoring Otomatis, Perhitungan Skor
 *    Responden, Rekap Per Dimensi, NPS, Borda Ranking, & Cronbach's Alpha.
 * ==============================================================================
 */

require_once __DIR__ . '/kuesioner-scales.php';

if (!function_exists('ensureKuesionerSchema')) {
    function ensureKuesionerSchema(PDO $pdo, $force = false) {
        static $doneInRequest = false;
        if ($doneInRequest && !$force) {
            return true;
        }

        $flagFile = sys_get_temp_dir() . '/ilmuna_kuesioner_schema_v2.flag';
        if (!$force && is_file($flagFile)) {
            try {
                $chk = $pdo->query("SHOW COLUMNS FROM `kuesioner` LIKE 'skor_maksimal_ngain'")->fetchColumn();
                if ($chk) {
                    $doneInRequest = true;
                    return true;
                }
            } catch (Throwable $ignore) {}
        }

        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver !== 'mysql') {
            $doneInRequest = true;
            return true;
        }

        $ddls = [
            "CREATE TABLE IF NOT EXISTS `kuesioner` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `kode_kuesioner` VARCHAR(45) NOT NULL,
                `jenis_instrumen` ENUM('Kuesioner','Angket','Survey') NOT NULL DEFAULT 'Kuesioner',
                `judul` VARCHAR(255) NOT NULL,
                `deskripsi` TEXT DEFAULT NULL,
                `tujuan_instrumen` TEXT DEFAULT NULL,
                `skala_default` VARCHAR(50) NOT NULL DEFAULT 'likert_5',
                `skala_pengukuran_json` TEXT DEFAULT NULL COMMENT 'Daftar JSON multi-skala terpilih (>=1 skala)',
                `skor_maksimal_ngain` DECIMAL(10,2) DEFAULT NULL COMMENT 'Skor maksimal ideal (S_maks) untuk perhitungan N-Gain Score',
                `tahap_pengukuran` ENUM('Umum / Tunggal','Pre-Test / Awal','Post-Test / Akhir') NOT NULL DEFAULT 'Umum / Tunggal',
                `id_kuesioner_pretest` INT(11) UNSIGNED DEFAULT NULL COMMENT 'Opsional relasi ke instrumen Pre-Test pasangan N-Gain',
                `id_kelas` INT(11) UNSIGNED DEFAULT NULL COMMENT 'Kelas utama (juga disinkronkan ke kuesioner_kelas)',
                `id_mata_pelajaran` INT(11) UNSIGNED DEFAULT NULL COMMENT 'Opsional relasi ke mata_pelajaran(id)',
                `id_guru` INT(11) DEFAULT NULL COMMENT 'Relasi ke users(id)',
                `tahun_pelajaran` VARCHAR(30) NOT NULL DEFAULT '2026/2027',
                `semester` ENUM('Ganjil','Genap') NOT NULL DEFAULT 'Ganjil',
                `mode_akses` ENUM('Web & Exam Browser','Exam Browser CBT','Web Portal Siswa') NOT NULL DEFAULT 'Exam Browser CBT',
                `wajib_token` TINYINT(1) NOT NULL DEFAULT 1,
                `token_sesi` VARCHAR(25) DEFAULT NULL,
                `mode_anonim` TINYINT(1) NOT NULL DEFAULT 1,
                `acak_pernyataan` TINYINT(1) NOT NULL DEFAULT 1,
                `wajib_isi_semua` TINYINT(1) NOT NULL DEFAULT 1,
                `tampilkan_hasil_siswa` TINYINT(1) NOT NULL DEFAULT 0,
                `durasi_menit` INT(11) NOT NULL DEFAULT 30 COMMENT '0 = tanpa batas waktu ketat',
                `tanggal_mulai` DATE DEFAULT NULL,
                `tanggal_selesai` DATE DEFAULT NULL,
                `jam_mulai` TIME DEFAULT NULL,
                `jam_selesai` TIME DEFAULT NULL,
                `petunjuk_pengisian` TEXT DEFAULT NULL,
                `panduan_skor_json` LONGTEXT DEFAULT NULL,
                `status` ENUM('Draft','Aktif','Ditutup','Arsip') NOT NULL DEFAULT 'Aktif',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_kuesioner_kode` (`kode_kuesioner`),
                KEY `idx_kue_jenis` (`jenis_instrumen`),
                KEY `idx_kue_kelas` (`id_kelas`),
                KEY `idx_kue_status` (`status`),
                KEY `idx_kue_skala` (`skala_default`),
                CONSTRAINT `fk_kue_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `kuesioner_kelas` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_kuesioner` INT(11) UNSIGNED NOT NULL,
                `id_kelas` INT(11) UNSIGNED NOT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_kue_kelas` (`id_kuesioner`, `id_kelas`),
                KEY `idx_kk_kuesioner` (`id_kuesioner`),
                KEY `idx_kk_kelas` (`id_kelas`),
                CONSTRAINT `fk_kk_kuesioner` FOREIGN KEY (`id_kuesioner`) REFERENCES `kuesioner` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_kk_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `kuesioner_item` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_kuesioner` INT(11) UNSIGNED NOT NULL,
                `nomor_urut` INT(11) NOT NULL DEFAULT 1,
                `aspek_dimensi` VARCHAR(150) NOT NULL DEFAULT 'Umum',
                `kode_indikator` VARCHAR(40) DEFAULT NULL,
                `tipe_skala` VARCHAR(50) NOT NULL DEFAULT 'likert_5',
                `arah_pernyataan` ENUM('Favorable','Unfavorable','Netral') NOT NULL DEFAULT 'Favorable',
                `teks_pernyataan` TEXT NOT NULL,
                `label_kiri` VARCHAR(150) DEFAULT NULL,
                `label_kanan` VARCHAR(150) DEFAULT NULL,
                `bobot_item` DECIMAL(6,2) NOT NULL DEFAULT 1.00,
                `wajib_diisi` TINYINT(1) NOT NULL DEFAULT 1,
                `gambar_stimulus` VARCHAR(255) DEFAULT NULL,
                `link_video` VARCHAR(500) DEFAULT NULL,
                `skor_min` DECIMAL(6,2) NOT NULL DEFAULT 1.00,
                `skor_max` DECIMAL(6,2) NOT NULL DEFAULT 5.00,
                `config_json` TEXT DEFAULT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_ki_kuesioner` (`id_kuesioner`),
                KEY `idx_ki_urut` (`id_kuesioner`, `nomor_urut`),
                KEY `idx_ki_skala` (`tipe_skala`),
                CONSTRAINT `fk_ki_kuesioner` FOREIGN KEY (`id_kuesioner`) REFERENCES `kuesioner` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `kuesioner_item_opsi` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_item` INT(11) UNSIGNED NOT NULL,
                `urutan` INT(11) NOT NULL DEFAULT 1,
                `kode_opsi` VARCHAR(25) NOT NULL,
                `label_opsi` VARCHAR(255) NOT NULL,
                `nilai_skor` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                `keterangan` VARCHAR(255) DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_kio_item` (`id_item`, `urutan`),
                CONSTRAINT `fk_kio_item` FOREIGN KEY (`id_item`) REFERENCES `kuesioner_item` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `akses_kuesioner` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_kuesioner` INT(11) UNSIGNED NOT NULL,
                `id_siswa` INT(11) UNSIGNED NOT NULL,
                `id_kelas` INT(11) UNSIGNED NOT NULL,
                `nomor_peserta` VARCHAR(50) NOT NULL,
                `username_ujian` VARCHAR(80) NOT NULL,
                `password_ujian` VARCHAR(100) NOT NULL,
                `token_sesi` VARCHAR(25) DEFAULT NULL,
                `status_akses` ENUM('Belum Mulai','Sedang Mengerjakan','Selesai','Terkunci','Izin Keluar') NOT NULL DEFAULT 'Belum Mulai',
                `sumber_pengisian` ENUM('Exam Browser','Web Portal') NOT NULL DEFAULT 'Exam Browser',
                `waktu_mulai` DATETIME DEFAULT NULL,
                `waktu_selesai` DATETIME DEFAULT NULL,
                `sisa_waktu_detik` INT(11) DEFAULT NULL,
                `ip_address` VARCHAR(45) DEFAULT NULL,
                `user_agent` VARCHAR(255) DEFAULT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_ak_kue_siswa` (`id_kuesioner`, `id_siswa`),
                KEY `idx_ak_kue` (`id_kuesioner`),
                KEY `idx_ak_kelas` (`id_kelas`),
                KEY `idx_ak_username` (`username_ujian`),
                KEY `idx_ak_status` (`status_akses`),
                CONSTRAINT `fk_ak_kue` FOREIGN KEY (`id_kuesioner`) REFERENCES `kuesioner` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_ak_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_ak_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `kuesioner_respon` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_kuesioner` INT(11) UNSIGNED NOT NULL,
                `id_siswa` INT(11) UNSIGNED NOT NULL,
                `id_kelas` INT(11) UNSIGNED NOT NULL,
                `id_akses` INT(11) UNSIGNED DEFAULT NULL,
                `sumber_pengisian` ENUM('Exam Browser','Web Portal') NOT NULL DEFAULT 'Web Portal',
                `status_respon` ENUM('Sedang Mengisi','Selesai') NOT NULL DEFAULT 'Sedang Mengisi',
                `total_item` INT(11) NOT NULL DEFAULT 0,
                `total_terjawab` INT(11) NOT NULL DEFAULT 0,
                `skor_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `skor_maksimal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `skor_minimal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `skor_persen` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                `rata_rata_skor` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                `kategori_interpretasi` VARCHAR(120) DEFAULT NULL,
                `warna_kategori` VARCHAR(20) NOT NULL DEFAULT '#0D7A87',
                `detail_dimensi_json` LONGTEXT DEFAULT NULL,
                `catatan_kesimpulan` TEXT DEFAULT NULL,
                `waktu_mulai` DATETIME DEFAULT NULL,
                `waktu_selesai` DATETIME DEFAULT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_kr_kue_siswa` (`id_kuesioner`, `id_siswa`),
                KEY `idx_kr_kue` (`id_kuesioner`),
                KEY `idx_kr_kelas` (`id_kelas`),
                KEY `idx_kr_status` (`status_respon`),
                CONSTRAINT `fk_kr_kue` FOREIGN KEY (`id_kuesioner`) REFERENCES `kuesioner` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_kr_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_kr_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `kuesioner_jawaban` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_respon` INT(11) UNSIGNED NOT NULL,
                `id_kuesioner` INT(11) UNSIGNED NOT NULL,
                `id_item` INT(11) UNSIGNED NOT NULL,
                `id_siswa` INT(11) UNSIGNED NOT NULL,
                `id_opsi` INT(11) UNSIGNED DEFAULT NULL,
                `kode_opsi` VARCHAR(50) DEFAULT NULL,
                `nilai_skor` DECIMAL(8,2) DEFAULT NULL,
                `jawaban_json` TEXT DEFAULT NULL,
                `jawaban_teks` LONGTEXT DEFAULT NULL,
                `is_ragu` TINYINT(1) NOT NULL DEFAULT 0,
                `waktu_simpan` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_kj_item_siswa` (`id_kuesioner`, `id_item`, `id_siswa`),
                KEY `idx_kj_respon` (`id_respon`),
                KEY `idx_kj_item` (`id_item`),
                KEY `idx_kj_siswa` (`id_siswa`),
                CONSTRAINT `fk_kj_respon` FOREIGN KEY (`id_respon`) REFERENCES `kuesioner_respon` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_kj_kue` FOREIGN KEY (`id_kuesioner`) REFERENCES `kuesioner` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_kj_item` FOREIGN KEY (`id_item`) REFERENCES `kuesioner_item` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_kj_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];

        foreach ($ddls as $sql) {
            try {
                $pdo->exec($sql);
            } catch (Throwable $e) {
                error_log('[Ilmuna Kuesioner Schema] ' . $e->getMessage());
            }
        }

        // Migrasi kolom baru v2 (multi-skala & N-Gain Score) + penegakan kebijakan paten APK Exam
        try {
            $colsK = $pdo->query("SHOW COLUMNS FROM `kuesioner`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('skala_pengukuran_json', $colsK, true)) {
                $pdo->exec("ALTER TABLE `kuesioner` ADD COLUMN `skala_pengukuran_json` TEXT DEFAULT NULL COMMENT 'Daftar JSON multi-skala terpilih (>=1 skala)' AFTER `skala_default`");
            }
            if (!in_array('skor_maksimal_ngain', $colsK, true)) {
                $pdo->exec("ALTER TABLE `kuesioner` ADD COLUMN `skor_maksimal_ngain` DECIMAL(10,2) DEFAULT NULL COMMENT 'Skor maksimal ideal (S_maks) untuk perhitungan N-Gain Score' AFTER `skala_pengukuran_json`");
            }
            if (!in_array('tahap_pengukuran', $colsK, true)) {
                $pdo->exec("ALTER TABLE `kuesioner` ADD COLUMN `tahap_pengukuran` ENUM('Umum / Tunggal','Pre-Test / Awal','Post-Test / Akhir') NOT NULL DEFAULT 'Umum / Tunggal' AFTER `skor_maksimal_ngain`");
            }
            if (!in_array('id_kuesioner_pretest', $colsK, true)) {
                $pdo->exec("ALTER TABLE `kuesioner` ADD COLUMN `id_kuesioner_pretest` INT(11) UNSIGNED DEFAULT NULL COMMENT 'Opsional relasi ke instrumen Pre-Test pasangan N-Gain' AFTER `tahap_pengukuran`");
            }
            // Kebijakan Paten (Non-Negotiable): Wajib APK Exam Browser, Anonim=1, Acak=1, Wajib Token=1, Tampilkan Skor=0
            $pdo->exec("
                UPDATE `kuesioner`
                SET `mode_akses` = 'Exam Browser CBT',
                    `wajib_token` = 1,
                    `mode_anonim` = 1,
                    `acak_pernyataan` = 1,
                    `tampilkan_hasil_siswa` = 0,
                    `skala_pengukuran_json` = COALESCE(NULLIF(`skala_pengukuran_json`, ''), CONCAT('[\"', `skala_default`, '\"]')),
                    `token_sesi` = COALESCE(NULLIF(`token_sesi`, ''), UPPER(SUBSTRING(MD5(CONCAT(id, RAND())), 1, 6)))
            ");
        } catch (Throwable $eMig) {
            error_log('[Ilmuna Kuesioner Migration v2] ' . $eMig->getMessage());
        }

        // Extend ENUM CBT tables untuk mendukung tipe_asesmen = 'kuesioner'
        try {
            $colSesi = $pdo->query("SHOW COLUMNS FROM `cbt_sesi_ujian` LIKE 'tipe_asesmen'")->fetch(PDO::FETCH_ASSOC);
            if ($colSesi && strpos((string)($colSesi['Type'] ?? ''), 'kuesioner') === false) {
                $pdo->exec("ALTER TABLE `cbt_sesi_ujian` MODIFY COLUMN `tipe_asesmen` ENUM('diagnostik','formatif','sumatif','remedial','kuesioner') NOT NULL DEFAULT 'sumatif'");
            }
            $colJwb = $pdo->query("SHOW COLUMNS FROM `cbt_jawaban_siswa` LIKE 'tipe_asesmen'")->fetch(PDO::FETCH_ASSOC);
            if ($colJwb && strpos((string)($colJwb['Type'] ?? ''), 'kuesioner') === false) {
                $pdo->exec("ALTER TABLE `cbt_jawaban_siswa` MODIFY COLUMN `tipe_asesmen` ENUM('diagnostik','formatif','sumatif','remedial','kuesioner') NOT NULL DEFAULT 'sumatif'");
            }
            $colTipeSoal = $pdo->query("SHOW COLUMNS FROM `cbt_jawaban_siswa` LIKE 'tipe_soal'")->fetch(PDO::FETCH_ASSOC);
            if ($colTipeSoal && strpos((string)($colTipeSoal['Type'] ?? ''), 'Skala Kuesioner') === false) {
                $pdo->exec("ALTER TABLE `cbt_jawaban_siswa` MODIFY COLUMN `tipe_soal` ENUM('Pilihan Ganda','Pilihan Ganda Kompleks','Essay / Uraian','Benar Salah','Menjodohkan','Tugas Terbimbing','Studi Kasus Khusus','Skala Kuesioner','Checkbox Multi','Ranking Prioritas','Isian Terbuka') NOT NULL DEFAULT 'Pilihan Ganda'");
            }
            $colLog = $pdo->query("SHOW COLUMNS FROM `cbt_log_pelanggaran_exambro` LIKE 'tipe_asesmen'")->fetch(PDO::FETCH_ASSOC);
            if ($colLog && strpos((string)($colLog['Type'] ?? ''), 'kuesioner') === false) {
                $pdo->exec("ALTER TABLE `cbt_log_pelanggaran_exambro` MODIFY COLUMN `tipe_asesmen` ENUM('diagnostik','formatif','sumatif','remedial','kuesioner') NOT NULL DEFAULT 'sumatif'");
            }
        } catch (Throwable $ignoreEnum) {
            error_log('[Ilmuna Kuesioner CBT Enum] ' . $ignoreEnum->getMessage());
        }

        @file_put_contents($flagFile, date('c'));
        $doneInRequest = true;
        return true;
    }
}

if (!function_exists('generateKuesionerCode')) {
    function generateKuesionerCode(PDO $pdo, $jenis = 'Kuesioner') {
        $prefix = 'KUE';
        $jLow = strtolower(trim((string)$jenis));
        if ($jLow === 'angket') $prefix = 'ANG';
        elseif ($jLow === 'survey' || $jLow === 'survei') $prefix = 'SRV';

        $year = date('Y');
        $st = $pdo->prepare("SELECT COUNT(*) FROM kuesioner WHERE kode_kuesioner LIKE ?");
        $st->execute(["{$prefix}-{$year}-%"]);
        $seq = (int)$st->fetchColumn() + 1;

        for ($i = 0; $i < 25; $i++) {
            $code = sprintf('%s-%s-%03d', $prefix, $year, $seq + $i);
            $chk = $pdo->prepare("SELECT id FROM kuesioner WHERE kode_kuesioner = ? LIMIT 1");
            $chk->execute([$code]);
            if (!$chk->fetchColumn()) {
                return $code;
            }
        }
        return $prefix . '-' . $year . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }
}

if (!function_exists('insertKuesionerItemWithOptions')) {
    /**
     * Menyimpan satu butir pernyataan kuesioner beserta seluruh opsi skalanya secara transaksional aman.
     */
    function insertKuesionerItemWithOptions(PDO $pdo, $idKuesioner, array $itemData) {
        $scaleKey = normalizeKuesionerScaleKey($itemData['tipe_skala'] ?? 'likert_5');
        $scaleDef = getKuesionerScaleByKey($scaleKey);

        $arahRaw = ucfirst(strtolower(trim((string)($itemData['arah_pernyataan'] ?? 'Favorable'))));
        if (!in_array($arahRaw, ['Favorable', 'Unfavorable', 'Netral'], true)) {
            $arahRaw = ($scaleDef['scorable'] ?? true) ? 'Favorable' : 'Netral';
        }
        if (empty($scaleDef['scorable']) && $arahRaw !== 'Netral') {
            $arahRaw = 'Netral';
        }

        $bobot = isset($itemData['bobot_item']) && is_numeric($itemData['bobot_item']) ? (float)$itemData['bobot_item'] : 1.00;
        if ($scaleKey === 'thurstone') {
            $bobot = max(1.0, min(11.0, $bobot > 0 ? $bobot : 6.0));
        } elseif ($bobot <= 0) {
            $bobot = 1.00;
        }

        $customOpts = isset($itemData['opsi']) && is_array($itemData['opsi']) ? $itemData['opsi'] : [];
        $builtOpts = buildOptionsForKuesionerItem($scaleKey, $arahRaw, $bobot, $customOpts);

        // Hitung skor_min dan skor_max aktual dari opsi
        $skorMin = (float)$scaleDef['min_score'];
        $skorMax = (float)$scaleDef['max_score'];
        if (!empty($builtOpts) && !empty($scaleDef['scorable'])) {
            $vals = array_map(function($o) { return (float)$o['nilai_skor']; }, $builtOpts);
            $skorMin = min($vals);
            $skorMax = max($vals);
        } elseif (!empty($builtOpts) && $scaleKey === 'pilihan_ganda_tunggal') {
            $vals = array_map(function($o) { return (float)$o['nilai_skor']; }, $builtOpts);
            $skorMin = min($vals);
            $skorMax = max($vals);
        }

        $labelKiri  = isset($itemData['label_kiri']) && trim((string)$itemData['label_kiri']) !== ''
            ? trim((string)$itemData['label_kiri'])
            : ($scaleDef['has_bipolar'] ? $scaleDef['default_left'] : null);
        $labelKanan = isset($itemData['label_kanan']) && trim((string)$itemData['label_kanan']) !== ''
            ? trim((string)$itemData['label_kanan'])
            : ($scaleDef['has_bipolar'] ? $scaleDef['default_right'] : null);

        $nomorUrut = isset($itemData['nomor_urut']) && (int)$itemData['nomor_urut'] > 0
            ? (int)$itemData['nomor_urut']
            : ((int)$pdo->query("SELECT COALESCE(MAX(nomor_urut), 0) + 1 FROM kuesioner_item WHERE id_kuesioner = " . (int)$idKuesioner)->fetchColumn());

        $stmt = $pdo->prepare("
            INSERT INTO kuesioner_item
            (id_kuesioner, nomor_urut, aspek_dimensi, kode_indikator, tipe_skala, arah_pernyataan, teks_pernyataan, label_kiri, label_kanan, bobot_item, wajib_diisi, gambar_stimulus, link_video, skor_min, skor_max, config_json)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            (int)$idKuesioner,
            $nomorUrut,
            trim((string)($itemData['aspek_dimensi'] ?? 'Umum')) ?: 'Umum',
            !empty($itemData['kode_indikator']) ? trim((string)$itemData['kode_indikator']) : null,
            $scaleKey,
            $arahRaw,
            trim((string)($itemData['teks_pernyataan'] ?? '')),
            $labelKiri,
            $labelKanan,
            $bobot,
            isset($itemData['wajib_diisi']) ? (int)$itemData['wajib_diisi'] : 1,
            !empty($itemData['gambar_stimulus']) ? trim((string)$itemData['gambar_stimulus']) : null,
            !empty($itemData['link_video']) ? trim((string)$itemData['link_video']) : null,
            $skorMin,
            $skorMax,
            !empty($itemData['config_json']) ? (is_string($itemData['config_json']) ? $itemData['config_json'] : json_encode($itemData['config_json'], JSON_UNESCAPED_UNICODE)) : null,
        ]);
        $itemId = (int)$pdo->lastInsertId();

        if (!empty($builtOpts)) {
            $stOpt = $pdo->prepare("
                INSERT INTO kuesioner_item_opsi (id_item, urutan, kode_opsi, label_opsi, nilai_skor, keterangan)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            foreach ($builtOpts as $op) {
                $stOpt->execute([
                    $itemId,
                    (int)$op['urutan'],
                    (string)$op['kode_opsi'],
                    (string)$op['label_opsi'],
                    (float)$op['nilai_skor'],
                    $op['keterangan'] ?? null,
                ]);
            }
        }

        return $itemId;
    }
}

if (!function_exists('ensureKuesionerResponRow')) {
    function ensureKuesionerResponRow(PDO $pdo, $idKuesioner, $idSiswa, $idKelas = 0, $idAkses = null, $sumber = 'Web Portal') {
        $idKuesioner = (int)$idKuesioner;
        $idSiswa = (int)$idSiswa;
        if ($idKelas <= 0) {
            $stK = $pdo->prepare("SELECT id_kelas FROM siswa WHERE id = ? LIMIT 1");
            $stK->execute([$idSiswa]);
            $idKelas = (int)$stK->fetchColumn();
        }

        $st = $pdo->prepare("SELECT id FROM kuesioner_respon WHERE id_kuesioner = ? AND id_siswa = ? LIMIT 1");
        $st->execute([$idKuesioner, $idSiswa]);
        $existingId = (int)$st->fetchColumn();
        if ($existingId > 0) {
            return $existingId;
        }

        $totalItem = (int)$pdo->query("SELECT COUNT(*) FROM kuesioner_item WHERE id_kuesioner = {$idKuesioner}")->fetchColumn();
        $stIns = $pdo->prepare("
            INSERT INTO kuesioner_respon
            (id_kuesioner, id_siswa, id_kelas, id_akses, sumber_pengisian, status_respon, total_item, waktu_mulai)
            VALUES (?, ?, ?, ?, ?, 'Sedang Mengisi', ?, NOW())
        ");
        $stIns->execute([$idKuesioner, $idSiswa, $idKelas, $idAkses ?: null, $sumber, $totalItem]);
        return (int)$pdo->lastInsertId();
    }
}

if (!function_exists('saveKuesionerSingleAnswer')) {
    /**
     * Menyimpan satu jawaban butir kuesioner (berfungsi untuk Web Portal maupun API CBT Exam Browser).
     */
    function saveKuesionerSingleAnswer(PDO $pdo, array $payload) {
        $idKuesioner = (int)($payload['id_kuesioner'] ?? 0);
        $idItem      = (int)($payload['id_item'] ?? 0);
        $idSiswa     = (int)($payload['id_siswa'] ?? 0);
        $idKelas     = (int)($payload['id_kelas'] ?? 0);
        $idAkses     = !empty($payload['id_akses']) ? (int)$payload['id_akses'] : null;
        $sumber      = (($payload['sumber_pengisian'] ?? '') === 'Exam Browser') ? 'Exam Browser' : 'Web Portal';

        if (!$idKuesioner || !$idItem || !$idSiswa) {
            return false;
        }

        $stItem = $pdo->prepare("SELECT * FROM kuesioner_item WHERE id = ? AND id_kuesioner = ? LIMIT 1");
        $stItem->execute([$idItem, $idKuesioner]);
        $item = $stItem->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            return false;
        }

        $scaleDef = getKuesionerScaleByKey($item['tipe_skala']);
        $inputMode = $scaleDef['input_mode'];

        $idRespon = ensureKuesionerResponRow($pdo, $idKuesioner, $idSiswa, $idKelas, $idAkses, $sumber);

        $idOpsi      = isset($payload['id_opsi']) && $payload['id_opsi'] !== '' && $payload['id_opsi'] !== null ? (int)$payload['id_opsi'] : null;
        $kodeOpsi    = isset($payload['kode_opsi']) ? trim((string)$payload['kode_opsi']) : null;
        $jawabanTeks = isset($payload['jawaban_teks']) ? trim((string)$payload['jawaban_teks']) : null;
        $jawabanJson = isset($payload['jawaban_json']) ? $payload['jawaban_json'] : null;
        if (is_array($jawabanJson)) {
            $jawabanJson = json_encode($jawabanJson, JSON_UNESCAPED_UNICODE);
        } elseif ($jawabanJson !== null) {
            $jawabanJson = trim((string)$jawabanJson);
        }
        $isRagu      = (int)($payload['is_ragu'] ?? 0);
        $nilaiSkor   = null;

        if (in_array($inputMode, ['single_choice', 'bipolar_scale', 'numeric_scale'], true)) {
            $optRow = null;
            if ($idOpsi) {
                $stO = $pdo->prepare("SELECT id, kode_opsi, label_opsi, nilai_skor FROM kuesioner_item_opsi WHERE id = ? AND id_item = ? LIMIT 1");
                $stO->execute([$idOpsi, $idItem]);
                $optRow = $stO->fetch(PDO::FETCH_ASSOC);
            } elseif ($kodeOpsi !== null && $kodeOpsi !== '') {
                $stO = $pdo->prepare("SELECT id, kode_opsi, label_opsi, nilai_skor FROM kuesioner_item_opsi WHERE id_item = ? AND UPPER(kode_opsi) = UPPER(?) LIMIT 1");
                $stO->execute([$idItem, $kodeOpsi]);
                $optRow = $stO->fetch(PDO::FETCH_ASSOC);
            }
            if ($optRow) {
                $idOpsi = (int)$optRow['id'];
                $kodeOpsi = (string)$optRow['kode_opsi'];
                $nilaiSkor = (float)$optRow['nilai_skor'];
                if ($jawabanTeks === null || $jawabanTeks === '') {
                    $jawabanTeks = (string)$optRow['label_opsi'];
                }
            }
        } elseif ($inputMode === 'multi_select') {
            // Terima baik lewat jawaban_json maupun jawaban_teks (JSON array)
            $rawList = $jawabanJson ?: $jawabanTeks;
            $decoded = is_string($rawList) ? json_decode($rawList, true) : null;
            if (!is_array($decoded) && is_string($rawList) && $rawList !== '') {
                $decoded = array_values(array_filter(array_map('trim', explode(',', $rawList))));
            }
            if (is_array($decoded)) {
                $jawabanJson = json_encode(array_values($decoded), JSON_UNESCAPED_UNICODE);
                $kodeOpsi = substr(implode(',', array_map('strval', $decoded)), 0, 50);
                // Resolusi teks label untuk tampilan ringkas
                $stAllO = $pdo->prepare("SELECT id, kode_opsi, label_opsi, nilai_skor FROM kuesioner_item_opsi WHERE id_item = ? ORDER BY urutan ASC");
                $stAllO->execute([$idItem]);
                $optRows = $stAllO->fetchAll(PDO::FETCH_ASSOC);
                $labels = [];
                $sumSkor = 0.0;
                foreach ($optRows as $or) {
                    if (in_array((string)$or['kode_opsi'], array_map('strval', $decoded), true) || in_array((int)$or['id'], array_map('intval', $decoded), true)) {
                        $labels[] = $or['label_opsi'];
                        $sumSkor += (float)$or['nilai_skor'];
                    }
                }
                $jawabanTeks = implode('; ', $labels);
                $nilaiSkor = $sumSkor;
            }
        } elseif ($inputMode === 'ranking') {
            $rawRank = $jawabanJson ?: $jawabanTeks;
            $decoded = is_string($rawRank) ? json_decode($rawRank, true) : null;
            if (!is_array($decoded) && is_string($rawRank) && $rawRank !== '') {
                $decoded = array_values(array_filter(array_map('trim', explode(',', $rawRank))));
            }
            if (is_array($decoded)) {
                $jawabanJson = json_encode(array_values($decoded), JSON_UNESCAPED_UNICODE);
                $kodeOpsi = substr(implode('>', array_map('strval', $decoded)), 0, 50);
                $stAllO = $pdo->prepare("SELECT id, kode_opsi, label_opsi FROM kuesioner_item_opsi WHERE id_item = ?");
                $stAllO->execute([$idItem]);
                $mapO = [];
                foreach ($stAllO->fetchAll(PDO::FETCH_ASSOC) as $or) {
                    $mapO[(string)$or['kode_opsi']] = $or['label_opsi'];
                    $mapO[(string)$or['id']] = $or['label_opsi'];
                }
                $parts = [];
                foreach (array_values($decoded) as $pos => $val) {
                    $lbl = $mapO[(string)$val] ?? (string)$val;
                    $parts[] = '#' . ($pos + 1) . ' ' . $lbl;
                }
                $jawabanTeks = implode(' | ', $parts);
                $nilaiSkor = (float)count($decoded);
            }
        } else {
            // Isian terbuka / kualitatif
            $idOpsi = null;
            $kodeOpsi = null;
            $nilaiSkor = null;
        }

        $sql = "
            INSERT INTO kuesioner_jawaban
            (id_respon, id_kuesioner, id_item, id_siswa, id_opsi, kode_opsi, nilai_skor, jawaban_json, jawaban_teks, is_ragu, waktu_simpan)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                id_respon    = VALUES(id_respon),
                id_opsi      = VALUES(id_opsi),
                kode_opsi    = VALUES(kode_opsi),
                nilai_skor   = VALUES(nilai_skor),
                jawaban_json = VALUES(jawaban_json),
                jawaban_teks = VALUES(jawaban_teks),
                is_ragu      = VALUES(is_ragu),
                waktu_simpan = NOW()
        ";
        $pdo->prepare($sql)->execute([
            $idRespon, $idKuesioner, $idItem, $idSiswa,
            $idOpsi, ($kodeOpsi !== '' ? $kodeOpsi : null), $nilaiSkor,
            ($jawabanJson !== '' ? $jawabanJson : null),
            ($jawabanTeks !== '' ? $jawabanTeks : null),
            $isRagu
        ]);

        return $idRespon;
    }
}

if (!function_exists('recalculateKuesionerRespon')) {
    /**
     * Menghitung ulang seluruh metrik skor responden:
     * - Skor Total, Skor Maksimal, Skor Minimal, Persentase (0–100%), Rata-rata
     * - Normalisasi khusus untuk skala yang memiliki nilai negatif (Stapel -5/+5) & Thurstone
     * - Skor per Aspek/Dimensi
     * - Kategori Interpretasi & Rekomendasi otomatis
     */
    function recalculateKuesionerRespon(PDO $pdo, $idKuesioner, $idSiswa, $markFinished = false, $sumber = null) {
        $idKuesioner = (int)$idKuesioner;
        $idSiswa = (int)$idSiswa;

        $stK = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
        $stK->execute([$idKuesioner]);
        $kue = $stK->fetch(PDO::FETCH_ASSOC);
        if (!$kue) return false;

        $idRespon = ensureKuesionerResponRow($pdo, $idKuesioner, $idSiswa, 0, null, $sumber ?: 'Web Portal');

        $stItems = $pdo->prepare("SELECT * FROM kuesioner_item WHERE id_kuesioner = ? ORDER BY nomor_urut ASC, id ASC");
        $stItems->execute([$idKuesioner]);
        $items = $stItems->fetchAll(PDO::FETCH_ASSOC);

        $stJwb = $pdo->prepare("SELECT * FROM kuesioner_jawaban WHERE id_kuesioner = ? AND id_siswa = ?");
        $stJwb->execute([$idKuesioner, $idSiswa]);
        $jwbMap = [];
        foreach ($stJwb->fetchAll(PDO::FETCH_ASSOC) as $j) {
            $jwbMap[(int)$j['id_item']] = $j;
        }

        $totalItem = count($items);
        $totalTerjawab = 0;

        $skorTotal = 0.0;
        $skorMaxTotal = 0.0;
        $skorMinTotal = 0.0;
        $normSum = 0.0;
        $normCount = 0;
        $scorableAnsweredCount = 0;

        // Untuk perhitungan rata-rata Thurstone tersendiri jika seluruh/sebagian item Thurstone
        $thurstoneSelectedScores = [];
        $dimensiStats = [];
        $distinctScorableScales = [];

        foreach ($items as $it) {
            $itId = (int)$it['id'];
            $scaleDef = getKuesionerScaleByKey($it['tipe_skala']);
            $dim = trim((string)($it['aspek_dimensi'] ?: 'Umum'));
            if (!isset($dimensiStats[$dim])) {
                $dimensiStats[$dim] = [
                    'dimensi'         => $dim,
                    'total_item'      => 0,
                    'scorable_item'   => 0,
                    'terjawab'        => 0,
                    'skor_diperoleh'  => 0.0,
                    'skor_maks'       => 0.0,
                    'skor_min'        => 0.0,
                    'norm_sum'        => 0.0,
                    'norm_count'      => 0,
                ];
            }
            $dimensiStats[$dim]['total_item']++;

            $j = $jwbMap[$itId] ?? null;
            $hasAnswer = false;
            if ($j) {
                $hasAnswer = ($j['id_opsi'] !== null)
                    || ($j['kode_opsi'] !== null && trim((string)$j['kode_opsi']) !== '')
                    || ($j['jawaban_json'] !== null && trim((string)$j['jawaban_json']) !== '' && trim((string)$j['jawaban_json']) !== '[]')
                    || ($j['jawaban_teks'] !== null && trim((string)$j['jawaban_teks']) !== '');
            }
            if ($hasAnswer) {
                $totalTerjawab++;
                $dimensiStats[$dim]['terjawab']++;
            }

            $isScorable = !empty($scaleDef['scorable']) || ($it['tipe_skala'] === 'pilihan_ganda_tunggal' && (float)$it['skor_max'] > 0);
            if ($isScorable) {
                $distinctScorableScales[$it['tipe_skala']] = true;
                $sMin = (float)$it['skor_min'];
                $sMax = (float)$it['skor_max'];
                $dimensiStats[$dim]['scorable_item']++;

                if ($it['tipe_skala'] === 'thurstone') {
                    // Thurstone: hanya dihitung saat dijawab Setuju (skor > 0)
                    $skorMaxTotal += 11.0;
                    $dimensiStats[$dim]['skor_maks'] += 11.0;
                    if ($hasAnswer && $j && $j['nilai_skor'] !== null) {
                        $val = (float)$j['nilai_skor'];
                        if ($val > 0) {
                            $thurstoneSelectedScores[] = $val;
                            $skorTotal += $val;
                            $dimensiStats[$dim]['skor_diperoleh'] += $val;
                            $pctItem = ($val / 11.0) * 100.0;
                            $normSum += $pctItem;
                            $normCount++;
                            $dimensiStats[$dim]['norm_sum'] += $pctItem;
                            $dimensiStats[$dim]['norm_count']++;
                            $scorableAnsweredCount++;
                        }
                    }
                } else {
                    $skorMaxTotal += $sMax;
                    $skorMinTotal += $sMin;
                    $dimensiStats[$dim]['skor_maks'] += $sMax;
                    $dimensiStats[$dim]['skor_min']  += $sMin;

                    if ($hasAnswer && $j && $j['nilai_skor'] !== null) {
                        $val = (float)$j['nilai_skor'];
                        $skorTotal += $val;
                        $scorableAnsweredCount++;
                        $dimensiStats[$dim]['skor_diperoleh'] += $val;

                        // Normalisasi item ke persentase 0-100%:
                        // Untuk Stapel (-5..+5) gunakan (val - min) / (max - min) * 100
                        // Untuk Likert/Guttman/Rating/NPS/Semantic/Bogardus gunakan standar pendidikan: val / max * 100 (jika min >= 0)
                        if ($sMin < 0 && ($sMax - $sMin) > 0) {
                            $pctItem = (($val - $sMin) / ($sMax - $sMin)) * 100.0;
                        } elseif ($sMax > 0) {
                            $pctItem = max(0.0, min(100.0, ($val / $sMax) * 100.0));
                        } else {
                            $pctItem = 0.0;
                        }
                        $normSum += $pctItem;
                        $normCount++;
                        $dimensiStats[$dim]['norm_sum'] += $pctItem;
                        $dimensiStats[$dim]['norm_count']++;
                    }
                }
            }
        }

        // Hitung persentase komposit
        if ($normCount > 0) {
            // Jika seluruh skala identik dan min >= 0, (skorTotal / skorMaxTotal) * 100 akurat secara klasik;
            // Jika 1 instrumen mencampur > 1 skala berbeda (mis. Likert 5 + Guttman + Rating 1-10 + Stapel),
            // rata-rata persentase ternormalisasi tiap butir jauh lebih adil & proporsional!
            if (count($distinctScorableScales) > 1 || $skorMinTotal < 0 || $normCount !== $scorableAnsweredCount) {
                $skorPersen = round($normSum / $normCount, 2);
            } elseif ($skorMaxTotal > 0) {
                $skorPersen = round(($skorTotal / $skorMaxTotal) * 100.0, 2);
            } else {
                $skorPersen = round($normSum / $normCount, 2);
            }
        } else {
            $skorPersen = 0.00;
        }
        $skorPersen = max(0.0, min(100.0, $skorPersen));

        $rataRata = $scorableAnsweredCount > 0 ? round($skorTotal / $scorableAnsweredCount, 2) : 0.00;
        if (!empty($thurstoneSelectedScores) && count($thurstoneSelectedScores) === $scorableAnsweredCount) {
            $rataRata = round(array_sum($thurstoneSelectedScores) / count($thurstoneSelectedScores), 2);
            $skorPersen = round(($rataRata / 11.0) * 100.0, 2);
        }

        $interp = resolveKuesionerInterpretation($skorPersen, $kue['panduan_skor_json'] ?? null);
        if ($scorableAnsweredCount === 0 && $totalTerjawab > 0) {
            $interp = [
                'label'     => 'Tanggapan Kualitatif / Kategorikal Tercatat',
                'warna'     => '#0D7A87',
                'deskripsi' => 'Seluruh tanggapan non-numerik telah tersimpan untuk analisis distribusi frekuensi dan kualitatif.',
            ];
        }

        // Susun ringkasan per dimensi
        $detailDimensi = [];
        foreach ($dimensiStats as $ds) {
            $pctDim = $ds['norm_count'] > 0 ? round($ds['norm_sum'] / $ds['norm_count'], 2) : 0.0;
            $meanDim = $ds['norm_count'] > 0 ? round($ds['skor_diperoleh'] / $ds['norm_count'], 2) : 0.0;
            $intDim = $ds['norm_count'] > 0
                ? resolveKuesionerInterpretation($pctDim, $kue['panduan_skor_json'] ?? null)
                : ['label' => 'Non-Skor / Kualitatif', 'warna' => '#64748B', 'deskripsi' => ''];
            $detailDimensi[] = [
                'dimensi'        => $ds['dimensi'],
                'total_item'     => $ds['total_item'],
                'terjawab'       => $ds['terjawab'],
                'skor_diperoleh' => round($ds['skor_diperoleh'], 2),
                'skor_maks'      => round($ds['skor_maks'], 2),
                'rata_rata'      => $meanDim,
                'persen'         => $pctDim,
                'kategori'       => $intDim['label'],
                'warna'          => $intDim['warna'],
            ];
        }

        $statusSql = $markFinished ? ", status_respon = 'Selesai', waktu_selesai = NOW()" : "";
        $sumberSql = $sumber ? ", sumber_pengisian = ?" : "";

        $params = [
            $totalItem,
            $totalTerjawab,
            round($skorTotal, 2),
            round($skorMaxTotal, 2),
            round($skorMinTotal, 2),
            $skorPersen,
            $rataRata,
            $interp['label'],
            $interp['warna'],
            json_encode($detailDimensi, JSON_UNESCAPED_UNICODE),
            $interp['deskripsi'],
        ];
        if ($sumber) {
            $params[] = $sumber;
        }
        $params[] = $idRespon;

        $pdo->prepare("
            UPDATE kuesioner_respon SET
                total_item = ?,
                total_terjawab = ?,
                skor_total = ?,
                skor_maksimal = ?,
                skor_minimal = ?,
                skor_persen = ?,
                rata_rata_skor = ?,
                kategori_interpretasi = ?,
                warna_kategori = ?,
                detail_dimensi_json = ?,
                catatan_kesimpulan = ?
                {$sumberSql}
                {$statusSql},
                updated_at = NOW()
            WHERE id = ?
        ")->execute($params);

        if ($markFinished) {
            $pdo->prepare("
                UPDATE akses_kuesioner
                SET status_akses = 'Selesai',
                    sisa_waktu_detik = 0,
                    waktu_selesai = COALESCE(waktu_selesai, NOW()),
                    updated_at = NOW()
                WHERE id_kuesioner = ? AND id_siswa = ?
            ")->execute([$idKuesioner, $idSiswa]);
        }

        return [
            'id_respon'             => $idRespon,
            'total_item'            => $totalItem,
            'total_terjawab'        => $totalTerjawab,
            'skor_total'            => round($skorTotal, 2),
            'skor_maksimal'         => round($skorMaxTotal, 2),
            'skor_persen'           => $skorPersen,
            'rata_rata_skor'        => $rataRata,
            'kategori_interpretasi' => $interp['label'],
            'warna_kategori'        => $interp['warna'],
            'catatan_kesimpulan'    => $interp['deskripsi'],
            'detail_dimensi'        => $detailDimensi,
        ];
    }
}

if (!function_exists('computeKuesionerClassAnalytics')) {
    /**
     * Menghitung analitik lengkap per kelas (atau semua kelas target) untuk sebuah kuesioner:
     * - Ringkasan partisipasi & skor kelas
     * - Reliabilitas Cronbach's Alpha (α)
     * - Net Promoter Score (NPS) otomatis jika ada butir NPS
     * - Analisis per Dimensi/Aspek
     * - Distribusi frekuensi & persentase tiap opsi per butir (termasuk Ranking Borda & Isian Terbuka)
     */
    function computeKuesionerClassAnalytics(PDO $pdo, $idKuesioner, $idKelas = 0) {
        $idKuesioner = (int)$idKuesioner;
        $idKelas = (int)$idKelas;

        $stK = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
        $stK->execute([$idKuesioner]);
        $kue = $stK->fetch(PDO::FETCH_ASSOC);
        if (!$kue) return null;

        // Daftar kelas target
        $stCls = $pdo->prepare("
            SELECT k.id, k.nama_kelas, k.tahun_pelajaran,
                   (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = k.id) AS total_siswa
            FROM kuesioner_kelas kk
            JOIN kelas k ON kk.id_kelas = k.id
            WHERE kk.id_kuesioner = ?
            ORDER BY k.nama_kelas ASC
        ");
        $stCls->execute([$idKuesioner]);
        $targetClasses = $stCls->fetchAll(PDO::FETCH_ASSOC);

        // Total populasi siswa target
        $popParams = [$idKuesioner];
        $popWhere = "s.id_kelas IN (SELECT id_kelas FROM kuesioner_kelas WHERE id_kuesioner = ?)";
        if ($idKelas > 0) {
            $popWhere = "s.id_kelas = ?";
            $popParams = [$idKelas];
        }
        $stPop = $pdo->prepare("SELECT COUNT(*) FROM siswa s WHERE {$popWhere}");
        $stPop->execute($popParams);
        $totalSiswaTarget = (int)$stPop->fetchColumn();

        // Ambil responden
        $respSql = "
            SELECT kr.*, s.nama_lengkap, s.nis, s.nisn, k.nama_kelas
            FROM kuesioner_respon kr
            JOIN siswa s ON kr.id_siswa = s.id
            JOIN kelas k ON kr.id_kelas = k.id
            WHERE kr.id_kuesioner = ?
        ";
        $respParams = [$idKuesioner];
        if ($idKelas > 0) {
            $respSql .= " AND kr.id_kelas = ?";
            $respParams[] = $idKelas;
        }
        $respSql .= " ORDER BY kr.waktu_selesai DESC, kr.id DESC";
        $stResp = $pdo->prepare($respSql);
        $stResp->execute($respParams);
        $responden = $stResp->fetchAll(PDO::FETCH_ASSOC);

        $selesaiList = array_values(array_filter($responden, function($r) {
            return ($r['status_respon'] ?? '') === 'Selesai';
        }));
        $totalMengisi = count($responden);
        $totalSelesai = count($selesaiList);
        $partisipasiPct = $totalSiswaTarget > 0 ? round(($totalSelesai / $totalSiswaTarget) * 100, 1) : 0.0;

        // Ambil seluruh butir dan opsi
        $stIt = $pdo->prepare("SELECT * FROM kuesioner_item WHERE id_kuesioner = ? ORDER BY nomor_urut ASC, id ASC");
        $stIt->execute([$idKuesioner]);
        $items = $stIt->fetchAll(PDO::FETCH_ASSOC);

        $opsiByItem = [];
        $stO = $pdo->prepare("
            SELECT o.* FROM kuesioner_item_opsi o
            JOIN kuesioner_item i ON o.id_item = i.id
            WHERE i.id_kuesioner = ?
            ORDER BY o.urutan ASC, o.id ASC
        ");
        $stO->execute([$idKuesioner]);
        foreach ($stO->fetchAll(PDO::FETCH_ASSOC) as $op) {
            $opsiByItem[(int)$op['id_item']][] = $op;
        }

        // Ambil seluruh jawaban responden pada kelas ini
        $jwbSql = "
            SELECT kj.*, s.nama_lengkap, s.nis, k.nama_kelas
            FROM kuesioner_jawaban kj
            JOIN kuesioner_respon kr ON kj.id_respon = kr.id
            JOIN siswa s ON kj.id_siswa = s.id
            JOIN kelas k ON kr.id_kelas = k.id
            WHERE kj.id_kuesioner = ?
        ";
        $jwbParams = [$idKuesioner];
        if ($idKelas > 0) {
            $jwbSql .= " AND kr.id_kelas = ?";
            $jwbParams[] = $idKelas;
        }
        $stJ = $pdo->prepare($jwbSql);
        $stJ->execute($jwbParams);
        $allJawaban = $stJ->fetchAll(PDO::FETCH_ASSOC);

        $jwbByItem = [];
        $matrix = []; // [id_siswa][id_item] => nilai_skor
        foreach ($allJawaban as $jw) {
            $itId = (int)$jw['id_item'];
            $swId = (int)$jw['id_siswa'];
            $jwbByItem[$itId][] = $jw;
            if ($jw['nilai_skor'] !== null) {
                $matrix[$swId][$itId] = (float)$jw['nilai_skor'];
            }
        }

        // Hitung analisis per item & agregasi dimensi
        $itemAnalytics = [];
        $dimAgg = [];
        $scorableItemIds = [];
        $scorableItemMeta = [];
        $npsSummary = null;
        $npsPromoters = 0; $npsPassives = 0; $npsDetractors = 0; $npsTotal = 0;

        foreach ($items as $it) {
            $itId = (int)$it['id'];
            $scaleDef = getKuesionerScaleByKey($it['tipe_skala']);
            $opts = $opsiByItem[$itId] ?? [];
            $answers = $jwbByItem[$itId] ?? [];
            $dim = trim((string)($it['aspek_dimensi'] ?: 'Umum'));

            if (!isset($dimAgg[$dim])) {
                $dimAgg[$dim] = ['dimensi' => $dim, 'jumlah_butir' => 0, 'pct_sum' => 0.0, 'pct_cnt' => 0, 'mean_sum' => 0.0, 'mean_cnt' => 0];
            }
            $dimAgg[$dim]['jumlah_butir']++;

            $scores = [];
            $optionCounts = [];
            foreach ($opts as $o) {
                $optionCounts[(string)$o['kode_opsi']] = [
                    'id'          => (int)$o['id'],
                    'kode'        => (string)$o['kode_opsi'],
                    'label'       => (string)$o['label_opsi'],
                    'nilai_skor'  => (float)$o['nilai_skor'],
                    'count'       => 0,
                    'percent'     => 0.0,
                    'borda_score' => 0,
                    'rank_sum'    => 0,
                    'rank_cnt'    => 0,
                ];
            }
            $openResponses = [];

            foreach ($answers as $ans) {
                if ($scaleDef['input_mode'] === 'text') {
                    $txt = trim((string)($ans['jawaban_teks'] ?? ''));
                    if ($txt !== '') {
                        $openResponses[] = [
                            'siswa'      => 'Responden Anonim #' . $ans['id_siswa'],
                            'nama_kelas' => $ans['nama_kelas'],
                            'teks'       => $txt,
                            'waktu'      => $ans['waktu_simpan'],
                        ];
                    }
                } elseif ($scaleDef['input_mode'] === 'multi_select') {
                    $arr = json_decode((string)($ans['jawaban_json'] ?? '[]'), true);
                    if (is_array($arr)) {
                        foreach ($arr as $sel) {
                            $selStr = (string)$sel;
                            if (isset($optionCounts[$selStr])) {
                                $optionCounts[$selStr]['count']++;
                            } else {
                                foreach ($optionCounts as $kCode => &$oc) {
                                    if ((string)$oc['id'] === $selStr) {
                                        $oc['count']++;
                                        break;
                                    }
                                }
                                unset($oc);
                            }
                        }
                    }
                } elseif ($scaleDef['input_mode'] === 'ranking') {
                    $arr = json_decode((string)($ans['jawaban_json'] ?? '[]'), true);
                    if (is_array($arr)) {
                        $nOpt = max(count($opts), count($arr));
                        foreach (array_values($arr) as $pos => $sel) {
                            $rankNum = $pos + 1;
                            $bordaPt = max(1, $nOpt - $pos);
                            $selStr = (string)$sel;
                            foreach ($optionCounts as $kCode => &$oc) {
                                if ($kCode === $selStr || (string)$oc['id'] === $selStr) {
                                    $oc['borda_score'] += $bordaPt;
                                    $oc['rank_sum'] += $rankNum;
                                    $oc['rank_cnt']++;
                                    $oc['count']++;
                                    break;
                                }
                            }
                            unset($oc);
                        }
                    }
                } else {
                    if ($ans['nilai_skor'] !== null) {
                        $val = (float)$ans['nilai_skor'];
                        $scores[] = $val;
                        if ($it['tipe_skala'] === 'nps_0_10') {
                            $npsTotal++;
                            if ($val >= 9) $npsPromoters++;
                            elseif ($val >= 7) $npsPassives++;
                            else $npsDetractors++;
                        }
                    }
                    $kCode = (string)($ans['kode_opsi'] ?? '');
                    if (isset($optionCounts[$kCode])) {
                        $optionCounts[$kCode]['count']++;
                    } elseif ($ans['id_opsi']) {
                        foreach ($optionCounts as &$oc) {
                            if ($oc['id'] === (int)$ans['id_opsi']) {
                                $oc['count']++;
                                break;
                            }
                        }
                        unset($oc);
                    }
                }
            }

            $nAns = count($answers);
            foreach ($optionCounts as &$oc) {
                $oc['percent'] = $nAns > 0 ? round(($oc['count'] / $nAns) * 100, 1) : 0.0;
                if ($oc['rank_cnt'] > 0) {
                    $oc['avg_rank'] = round($oc['rank_sum'] / $oc['rank_cnt'], 2);
                }
            }
            unset($oc);

            $mean = count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : null;
            $sd = null;
            if (count($scores) > 1) {
                $m = array_sum($scores) / count($scores);
                $var = 0.0;
                foreach ($scores as $sc) $var += pow($sc - $m, 2);
                $sd = round(sqrt($var / (count($scores) - 1)), 2);
            }

            $itemPct = null;
            $isItemScorable = !empty($scaleDef['scorable']) || ($it['tipe_skala'] === 'pilihan_ganda_tunggal' && (float)$it['skor_max'] > 0);
            if ($isItemScorable) {
                $sMin = (float)$it['skor_min'];
                $sMax = (float)$it['skor_max'];
                if ($it['tipe_skala'] === 'thurstone' && $sMax <= 0) {
                    $sMax = 11.0;
                }
                $scorableItemIds[] = $itId;
                $scorableItemMeta[$itId] = [
                    'min'   => $sMin,
                    'max'   => $sMax,
                    'skala' => $it['tipe_skala'],
                ];
                if ($mean !== null) {
                    if ($sMin < 0 && ($sMax - $sMin) > 0) {
                        $itemPct = round((($mean - $sMin) / ($sMax - $sMin)) * 100.0, 2);
                    } elseif ($sMax > 0) {
                        $itemPct = round(max(0.0, min(100.0, ($mean / $sMax) * 100.0)), 2);
                    }
                    if ($itemPct !== null) {
                        $dimAgg[$dim]['pct_sum'] += $itemPct;
                        $dimAgg[$dim]['pct_cnt']++;
                        $dimAgg[$dim]['mean_sum'] += $mean;
                        $dimAgg[$dim]['mean_cnt']++;
                    }
                }
            }

            $itemInterp = $itemPct !== null ? resolveKuesionerInterpretation($itemPct, $kue['panduan_skor_json'] ?? null) : null;

            $itemAnalytics[] = [
                'id'              => $itId,
                'nomor_urut'      => (int)$it['nomor_urut'],
                'aspek_dimensi'   => $dim,
                'kode_indikator'  => $it['kode_indikator'],
                'tipe_skala'      => $it['tipe_skala'],
                'nama_skala'      => $scaleDef['short_name'],
                'input_mode'      => $scaleDef['input_mode'],
                'arah_pernyataan' => $it['arah_pernyataan'],
                'teks_pernyataan' => $it['teks_pernyataan'],
                'label_kiri'      => $it['label_kiri'],
                'label_kanan'     => $it['label_kanan'],
                'total_jawaban'   => $nAns,
                'mean'            => $mean,
                'sd'              => $sd,
                'persen'          => $itemPct,
                'kategori'        => $itemInterp ? $itemInterp['label'] : 'Kategorikal / Kualitatif',
                'warna'           => $itemInterp ? $itemInterp['warna'] : '#64748B',
                'distribusi'      => array_values($optionCounts),
                'isian_terbuka'   => $openResponses,
            ];
        }

        // Hitung NPS jika ada butir NPS
        if ($npsTotal > 0) {
            $pctPro = round(($npsPromoters / $npsTotal) * 100, 1);
            $pctPas = round(($npsPassives / $npsTotal) * 100, 1);
            $pctDet = round(($npsDetractors / $npsTotal) * 100, 1);
            $npsScore = round($pctPro - $pctDet, 1);
            $npsCat = $npsScore >= 50 ? 'Istimewa (World Class)' : ($npsScore >= 30 ? 'Sangat Baik' : ($npsScore >= 0 ? 'Baik' : 'Perlu Perbaikan'));
            $npsSummary = [
                'score'      => $npsScore,
                'promoters'  => $npsPromoters,
                'passives'   => $npsPassives,
                'detractors' => $npsDetractors,
                'pct_pro'    => $pctPro,
                'pct_pas'    => $pctPas,
                'pct_det'    => $pctDet,
                'kategori'   => $npsCat,
            ];
        }

        // Hitung Reliabilitas Cronbach's Alpha (α) — Tangguh untuk Multi-Skala & Data Parsial
        $cronbachAlpha = null;
        $cronbachLabel = 'Data belum mencukupi (min. 2 responden & 2 butir berskala)';
        $cronbachMeta  = ['n_responden' => 0, 'k_butir' => 0, 'is_normalized' => false];

        // Kumpulkan responden yang menjawab minimal 2 butir berskala
        $eligibleRespMatrix = [];
        foreach ($matrix as $swId => $rowScores) {
            $cntValid = 0;
            foreach ($scorableItemIds as $itId) {
                if (isset($rowScores[$itId])) $cntValid++;
            }
            if ($cntValid >= 2) {
                $eligibleRespMatrix[$swId] = $rowScores;
            }
        }

        if (count($scorableItemIds) >= 2 && count($eligibleRespMatrix) >= 2) {
            // Prioritas 1: gunakan seluruh butir berskala yang dijawab bersama oleh SEMUA responden eligible
            $sharedItems = [];
            foreach ($scorableItemIds as $itId) {
                $allHave = true;
                foreach ($eligibleRespMatrix as $rowScores) {
                    if (!isset($rowScores[$itId])) { $allHave = false; break; }
                }
                if ($allHave) $sharedItems[] = $itId;
            }

            // Prioritas 2: jika 1 responden sempat melewatkan butir berbeda sehingga irisan < 2,
            // gunakan semua butir yang dijawab minimal 2 responden dengan imputasi rata-rata butir
            $usedItems = $sharedItems;
            $useMeanImpute = false;
            if (count($usedItems) < 2) {
                $usedItems = [];
                foreach ($scorableItemIds as $itId) {
                    $ansCnt = 0;
                    foreach ($eligibleRespMatrix as $rowScores) {
                        if (isset($rowScores[$itId])) $ansCnt++;
                    }
                    if ($ansCnt >= 2) $usedItems[] = $itId;
                }
                $useMeanImpute = true;
            }

            $kCount = count($usedItems);
            $nRespComplete = count($eligibleRespMatrix);

            if ($kCount >= 2 && $nRespComplete >= 2) {
                // Cek apakah instrumen mencampur skala dengan rentang berbeda (mis. Likert 1-5 + Semantic 1-7 + Rating 1-10 + NPS 0-10)
                $distinctRanges = [];
                foreach ($usedItems as $itId) {
                    $m = $scorableItemMeta[$itId] ?? ['min' => 0.0, 'max' => 5.0];
                    $distinctRanges[$m['min'] . '_' . $m['max']] = true;
                }
                $isMultiRange = (count($distinctRanges) > 1);

                // Hitung rata-rata tiap butir untuk fallback imputasi jika diperlukan
                $itemMeansRaw = [];
                if ($useMeanImpute) {
                    foreach ($usedItems as $itId) {
                        $vals = [];
                        foreach ($eligibleRespMatrix as $rowScores) {
                            if (isset($rowScores[$itId])) $vals[] = (float)$rowScores[$itId];
                        }
                        $itemMeansRaw[$itId] = count($vals) > 0 ? (array_sum($vals) / count($vals)) : 0.0;
                    }
                }

                // Susun matriks nilai (normalisasi 0-100% otomatis bila multi-skala agar tidak didominasi skala 0-10)
                $completeRows = [];
                foreach ($eligibleRespMatrix as $rowScores) {
                    $vec = [];
                    foreach ($usedItems as $itId) {
                        $rawVal = isset($rowScores[$itId]) ? (float)$rowScores[$itId] : (float)($itemMeansRaw[$itId] ?? 0.0);
                        if ($isMultiRange) {
                            $m = $scorableItemMeta[$itId] ?? ['min' => 0.0, 'max' => 5.0];
                            $sMin = (float)$m['min'];
                            $sMax = (float)$m['max'];
                            if ($sMin < 0 && ($sMax - $sMin) > 0) {
                                $vec[] = (($rawVal - $sMin) / ($sMax - $sMin)) * 100.0;
                            } elseif ($sMax > 0) {
                                $vec[] = max(0.0, min(100.0, ($rawVal / $sMax) * 100.0));
                            } else {
                                $vec[] = $rawVal;
                            }
                        } else {
                            $vec[] = $rawVal;
                        }
                    }
                    $completeRows[] = $vec;
                }

                $cronbachMeta = [
                    'n_responden'   => $nRespComplete,
                    'k_butir'       => $kCount,
                    'is_normalized' => $isMultiRange,
                ];

                $sumItemVar = 0.0;
                for ($j = 0; $j < $kCount; $j++) {
                    $col = array_column($completeRows, $j);
                    $mCol = array_sum($col) / $nRespComplete;
                    $vCol = 0.0;
                    foreach ($col as $val) $vCol += pow($val - $mCol, 2);
                    $sumItemVar += $vCol / ($nRespComplete - 1);
                }

                $totals = array_map('array_sum', $completeRows);
                $mTot = array_sum($totals) / $nRespComplete;
                $varTot = 0.0;
                foreach ($totals as $t) $varTot += pow($t - $mTot, 2);
                $varTot = $varTot / ($nRespComplete - 1);

                $metaSuffix = " (n={$nRespComplete}, k={$kCount}" . ($isMultiRange ? ', Multi-Skala' : '') . ")";

                if ($varTot > 0.000001) {
                    $alpha = ($kCount / ($kCount - 1)) * (1.0 - ($sumItemVar / $varTot));
                    $cronbachAlpha = round($alpha, 3);
                    if ($cronbachAlpha >= 0.90) $cronbachLabel = 'Sangat Reliabel (Excellent)' . $metaSuffix;
                    elseif ($cronbachAlpha >= 0.80) $cronbachLabel = 'Reliabel Tinggi (Good)' . $metaSuffix;
                    elseif ($cronbachAlpha >= 0.70) $cronbachLabel = 'Reliabel / Diterima (Acceptable)' . $metaSuffix;
                    elseif ($cronbachAlpha >= 0.60) $cronbachLabel = 'Cukup Reliabel (Questionable)' . $metaSuffix;
                    elseif ($cronbachAlpha >= 0.0) $cronbachLabel = 'Reliabilitas Rendah (Perlu Revisi Butir)' . $metaSuffix;
                    else $cronbachLabel = 'Kovarians Negatif (Sampel Kecil / Butir Berlawanan • Ideal ≥ 5 Responden)' . $metaSuffix;
                } elseif ($sumItemVar <= 0.000001) {
                    $cronbachLabel = 'Jawaban seragam (varians = 0 • butuh variasi responden)' . $metaSuffix;
                } else {
                    $cronbachLabel = 'Total skor antar-responden identik (varians total = 0 • tambah responden)' . $metaSuffix;
                }
            }
        }

        // Ringkasan dimensi
        $dimensiSummary = [];
        foreach ($dimAgg as $da) {
            $pct = $da['pct_cnt'] > 0 ? round($da['pct_sum'] / $da['pct_cnt'], 2) : 0.0;
            $mean = $da['mean_cnt'] > 0 ? round($da['mean_sum'] / $da['mean_cnt'], 2) : 0.0;
            $int = $da['pct_cnt'] > 0
                ? resolveKuesionerInterpretation($pct, $kue['panduan_skor_json'] ?? null)
                : ['label' => 'Kategorikal / Kualitatif', 'warna' => '#64748B', 'deskripsi' => ''];
            $dimensiSummary[] = [
                'dimensi'      => $da['dimensi'],
                'jumlah_butir' => $da['jumlah_butir'],
                'rata_rata'    => $mean,
                'persen'       => $pct,
                'kategori'     => $int['label'],
                'warna'        => $int['warna'],
            ];
        }

        // Rata-rata keseluruhan responden selesai
        $avgPersen = 0.0;
        $avgSkor = 0.0;
        $avgSkorTotal = 0.0;
        if ($totalSelesai > 0) {
            $avgPersen = round(array_sum(array_column($selesaiList, 'skor_persen')) / $totalSelesai, 2);
            $avgSkor = round(array_sum(array_column($selesaiList, 'rata_rata_skor')) / $totalSelesai, 2);
            $avgSkorTotal = round(array_sum(array_column($selesaiList, 'skor_total')) / $totalSelesai, 2);
        }
        $kelasInterp = $totalSelesai > 0
            ? resolveKuesionerInterpretation($avgPersen, $kue['panduan_skor_json'] ?? null)
            : ['label' => 'Belum Ada Responden Selesai', 'warna' => '#94A3B8', 'deskripsi' => ''];

        // Kebijakan Paten: Mode Anonim SELALU aktif (tidak dapat ditawar)
        $respondenFormatted = [];
        foreach ($responden as $idx => $r) {
            $respondenFormatted[] = [
                'id'                    => (int)$r['id'],
                'id_siswa'              => (int)$r['id_siswa'],
                'id_kelas'              => (int)$r['id_kelas'],
                'nama_kelas'            => $r['nama_kelas'],
                'nama_lengkap'          => 'Responden Anonim #' . str_pad((string)($idx + 1), 3, '0', STR_PAD_LEFT),
                'nis'                   => 'ANONIM',
                'sumber_pengisian'      => $r['sumber_pengisian'],
                'status_respon'         => $r['status_respon'],
                'total_item'            => (int)$r['total_item'],
                'total_terjawab'        => (int)$r['total_terjawab'],
                'skor_total'            => (float)$r['skor_total'],
                'skor_maksimal'         => (float)$r['skor_maksimal'],
                'skor_persen'           => (float)$r['skor_persen'],
                'rata_rata_skor'        => (float)$r['rata_rata_skor'],
                'kategori_interpretasi' => $r['kategori_interpretasi'],
                'warna_kategori'        => $r['warna_kategori'],
                'detail_dimensi'        => json_decode((string)($r['detail_dimensi_json'] ?? '[]'), true) ?: [],
                'waktu_mulai'           => $r['waktu_mulai'],
                'waktu_selesai'         => $r['waktu_selesai'],
            ];
        }

        // Ringkasan per skala pengukuran (penting saat 1 instrumen memakai > 1 skala)
        $skalaAgg = [];
        foreach ($itemAnalytics as $ia) {
            $skKey = $ia['tipe_skala'];
            if (!isset($skalaAgg[$skKey])) {
                $scDef = getKuesionerScaleByKey($skKey);
                $skalaAgg[$skKey] = [
                    'kode_skala'   => $skKey,
                    'nama_skala'   => $scDef['short_name'],
                    'nama_lengkap' => $scDef['name'],
                    'badge_color'  => $scDef['badge_color'],
                    'scorable'     => !empty($scDef['scorable']),
                    'jumlah_butir' => 0,
                    'pct_sum'      => 0.0,
                    'pct_cnt'      => 0,
                    'mean_sum'     => 0.0,
                    'mean_cnt'     => 0,
                ];
            }
            $skalaAgg[$skKey]['jumlah_butir']++;
            if ($ia['persen'] !== null) {
                $skalaAgg[$skKey]['pct_sum'] += (float)$ia['persen'];
                $skalaAgg[$skKey]['pct_cnt']++;
            }
            if ($ia['mean'] !== null) {
                $skalaAgg[$skKey]['mean_sum'] += (float)$ia['mean'];
                $skalaAgg[$skKey]['mean_cnt']++;
            }
        }
        $perSkalaSummary = [];
        foreach ($skalaAgg as $sa) {
            $pct = $sa['pct_cnt'] > 0 ? round($sa['pct_sum'] / $sa['pct_cnt'], 2) : null;
            $mean = $sa['mean_cnt'] > 0 ? round($sa['mean_sum'] / $sa['mean_cnt'], 2) : null;
            $int = $pct !== null
                ? resolveKuesionerInterpretation($pct, $kue['panduan_skor_json'] ?? null)
                : ['label' => 'Kategorikal / Kualitatif', 'warna' => '#64748B', 'deskripsi' => ''];
            $perSkalaSummary[] = [
                'kode_skala'   => $sa['kode_skala'],
                'nama_skala'   => $sa['nama_skala'],
                'nama_lengkap' => $sa['nama_lengkap'],
                'badge_color'  => $sa['badge_color'],
                'scorable'     => $sa['scorable'],
                'jumlah_butir' => $sa['jumlah_butir'],
                'rata_rata'    => $mean,
                'persen'       => $pct,
                'kategori'     => $int['label'],
                'warna'        => $int['warna'],
            ];
        }

        // Lengkapi metadata multi-skala pada objek kuesioner
        $kueScaleKeys = parseKuesionerScales($kue);
        $kue['skala_keys'] = $kueScaleKeys;
        $kue['scales'] = array_map(function($skKey) {
            $scObj = getKuesionerScaleByKey($skKey);
            return [
                'key'        => $scObj['key'],
                'name'       => $scObj['short_name'],
                'short_name' => $scObj['short_name'],
                'color'      => $scObj['badge_color'],
            ];
        }, $kueScaleKeys);

        $skorMaksNGain = resolveKuesionerMaxScoreForNGain($pdo, $kue);
        $scorableScaleCount = count(array_filter($perSkalaSummary, function($ps) { return !empty($ps['scorable']); }));

        return [
            'kuesioner'       => $kue,
            'target_classes'  => $targetClasses,
            'summary'         => [
                'total_siswa_target'  => $totalSiswaTarget,
                'total_mengisi'       => $totalMengisi,
                'total_selesai'       => $totalSelesai,
                'belum_mengisi'       => max(0, $totalSiswaTarget - $totalSelesai),
                'partisipasi_pct'     => $partisipasiPct,
                'avg_persen'          => $avgPersen,
                'avg_skor'            => $avgSkor,
                'avg_skor_total'      => $avgSkorTotal,
                'is_multi_scale'      => ($scorableScaleCount > 1),
                'skor_maksimal_ngain' => $skorMaksNGain,
                'kategori_kelas'      => $kelasInterp['label'],
                'warna_kelas'         => $kelasInterp['warna'],
                'deskripsi_kelas'     => $kelasInterp['deskripsi'],
                'cronbach_alpha'      => $cronbachAlpha,
                'cronbach_label'      => $cronbachLabel,
                'cronbach_meta'       => $cronbachMeta,
                'nps'                 => $npsSummary,
            ],
            'dimensi'         => $dimensiSummary,
            'per_skala'       => $perSkalaSummary,
            'items'           => $itemAnalytics,
            'responden'       => $respondenFormatted,
        ];
    }
}

if (!function_exists('parseKuesionerScales')) {
    /**
     * Mengembalikan array kode skala valid (>= 1) untuk sebuah baris kuesioner.
     */
    function parseKuesionerScales(array $kueRow) {
        $list = [];
        if (!empty($kueRow['skala_pengukuran_json'])) {
            $dec = is_array($kueRow['skala_pengukuran_json'])
                ? $kueRow['skala_pengukuran_json']
                : json_decode((string)$kueRow['skala_pengukuran_json'], true);
            if (is_array($dec)) {
                foreach ($dec as $sk) {
                    $norm = normalizeKuesionerScaleKey($sk);
                    if (!in_array($norm, $list, true)) $list[] = $norm;
                }
            }
        }
        if (empty($list)) {
            $list[] = normalizeKuesionerScaleKey($kueRow['skala_default'] ?? 'likert_5');
        }
        return $list;
    }
}

if (!function_exists('syncKuesionerScaleSelection')) {
    /**
     * Otomatis menyinkronkan skala baru yang dipakai pada butir pernyataan/import
     * ke kolom `kuesioner.skala_pengukuran_json` agar 1 instrumen selalu mencerminkan
     * seluruh skala yang digunakan di dalamnya.
     */
    function syncKuesionerScaleSelection(PDO $pdo, $kuesionerId, $scaleKeysToAdd) {
        $kuesionerId = (int)$kuesionerId;
        if ($kuesionerId <= 0) return;
        $toAdd = is_array($scaleKeysToAdd) ? $scaleKeysToAdd : [$scaleKeysToAdd];
        if (empty($toAdd)) return;

        $st = $pdo->prepare("SELECT skala_default, skala_pengukuran_json FROM kuesioner WHERE id = ? LIMIT 1");
        $st->execute([$kuesionerId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return;

        $current = parseKuesionerScales($row);
        $changed = false;
        foreach ($toAdd as $sk) {
            $norm = normalizeKuesionerScaleKey($sk);
            if (!in_array($norm, $current, true)) {
                $current[] = $norm;
                $changed = true;
            }
        }
        if ($changed) {
            $pdo->prepare("UPDATE kuesioner SET skala_pengukuran_json = ? WHERE id = ?")
                ->execute([json_encode(array_values($current), JSON_UNESCAPED_UNICODE), $kuesionerId]);
        }
    }
}

if (!function_exists('resolveKuesionerMaxScoreForNGain')) {
    /**
     * Resolusi Skor Maksimal Ideal (S_maks) untuk perhitungan N-Gain Score.
     * Prioritas 1: Nilai `skor_maksimal_ngain` yang ditetapkan Admin pada instrumen.
     * Prioritas 2: Akumulasi otomatis `skor_max` seluruh butir berskala pada instrumen.
     * Fallback   : 100.00.
     */
    function resolveKuesionerMaxScoreForNGain(PDO $pdo, array $kueRow) {
        if (isset($kueRow['skor_maksimal_ngain']) && (float)$kueRow['skor_maksimal_ngain'] > 0) {
            return round((float)$kueRow['skor_maksimal_ngain'], 2);
        }
        $id = (int)($kueRow['id'] ?? 0);
        if ($id > 0) {
            $st = $pdo->prepare("SELECT SUM(CASE WHEN skor_max > 0 THEN skor_max ELSE 0 END) FROM kuesioner_item WHERE id_kuesioner = ?");
            $st->execute([$id]);
            $sumMax = (float)$st->fetchColumn();
            if ($sumMax > 0) {
                return round($sumMax, 2);
            }
        }
        return 100.00;
    }
}

if (!function_exists('classifyNGainScore')) {
    /**
     * Kategori Perolehan N-Gain Score (Hake, 1999):
     * g > 0.70 (atau >= 0.70) : Tinggi
     * 0.30 <= g < 0.70        : Sedang
     * g < 0.30                : Rendah
     */
    function classifyNGainScore($g) {
        $val = (float)$g;
        if ($val >= 0.70) return ['label' => 'Tinggi', 'warna' => '#059669'];
        if ($val >= 0.30) return ['label' => 'Sedang', 'warna' => '#D97706'];
        return ['label' => 'Rendah', 'warna' => '#DC2626'];
    }
}

if (!function_exists('classifyNGainEffectiveness')) {
    /**
     * Kategori Tafsiran Efektivitas N-Gain (%) (Hake, 1999 / Arikunto):
     * > 76%       : Efektif
     * 56% - 75%   : Cukup Efektif
     * 40% - 55%   : Kurang Efektif
     * < 40%       : Tidak Efektif
     */
    function classifyNGainEffectiveness($pct) {
        $p = (float)$pct;
        if ($p > 76.0) return ['label' => 'Efektif', 'warna' => '#059669'];
        if ($p >= 56.0) return ['label' => 'Cukup Efektif', 'warna' => '#0D7A87'];
        if ($p >= 40.0) return ['label' => 'Kurang Efektif', 'warna' => '#D97706'];
        return ['label' => 'Tidak Efektif', 'warna' => '#DC2626'];
    }
}

if (!function_exists('computeKuesionerNGainAnalytics')) {
    /**
     * Menghitung N-Gain Score (Normalized Gain — Hake, 1999) per kelas dari pasangan
     * instrumen Pre-Test (Awal) dan Post-Test (Akhir):
     *   g = (S_post - S_pre) / (S_maks - S_pre)
     *   N-Gain (%) = g × 100%
     * Identitas responden selalu ditampilkan secara Anonim sesuai kebijakan paten sistem.
     */
    function computeKuesionerNGainAnalytics(PDO $pdo, $preKueId, $postKueId, $kelasId = 0, $overrideSkorMaks = 0.0, $basis = 'skor') {
        $preKueId  = (int)$preKueId;
        $postKueId = (int)$postKueId;
        $kelasId   = (int)$kelasId;
        $basis     = ($basis === 'persen') ? 'persen' : 'skor';

        $stPreK = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
        $stPreK->execute([$preKueId]);
        $preKue = $stPreK->fetch(PDO::FETCH_ASSOC);

        $stPostK = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
        $stPostK->execute([$postKueId]);
        $postKue = $stPostK->fetch(PDO::FETCH_ASSOC);

        if (!$preKue || !$postKue) {
            return null;
        }

        if ($basis === 'persen') {
            $skorMaks = 100.00;
        } elseif ((float)$overrideSkorMaks > 0) {
            $skorMaks = round((float)$overrideSkorMaks, 2);
        } else {
            $mPost = resolveKuesionerMaxScoreForNGain($pdo, $postKue);
            $mPre  = resolveKuesionerMaxScoreForNGain($pdo, $preKue);
            $skorMaks = max($mPost, $mPre);
        }

        $sql = "
            SELECT
                r_pre.id_siswa,
                r_pre.id_kelas,
                k.nama_kelas,
                r_pre.skor_total   AS pre_skor,
                r_pre.skor_persen  AS pre_persen,
                r_pre.skor_maksimal AS pre_maks,
                r_post.skor_total  AS post_skor,
                r_post.skor_persen AS post_persen,
                r_post.skor_maksimal AS post_maks
            FROM kuesioner_respon r_pre
            JOIN kuesioner_respon r_post
              ON r_post.id_siswa = r_pre.id_siswa
             AND r_post.id_kuesioner = ?
             AND r_post.status_respon = 'Selesai'
            JOIN kelas k ON r_pre.id_kelas = k.id
            WHERE r_pre.id_kuesioner = ?
              AND r_pre.status_respon = 'Selesai'
        ";
        $params = [$postKueId, $preKueId];
        if ($kelasId > 0) {
            $sql .= " AND r_pre.id_kelas = ?";
            $params[] = $kelasId;
        }
        $sql .= " ORDER BY k.nama_kelas ASC, r_pre.id_siswa ASC";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $paired = $st->fetchAll(PDO::FETCH_ASSOC);

        $rows = [];
        $sumPre = 0.0; $sumPost = 0.0; $sumDiff = 0.0; $sumG = 0.0;
        $gValues = [];
        $cntTinggi = 0; $cntSedang = 0; $cntRendah = 0;

        foreach ($paired as $idx => $p) {
            $sPre  = ($basis === 'persen') ? (float)$p['pre_persen'] : (float)$p['pre_skor'];
            $sPost = ($basis === 'persen') ? (float)$p['post_persen'] : (float)$p['post_skor'];
            $diff  = round($sPost - $sPre, 2);
            $denom = round($skorMaks - $sPre, 2);

            if ($denom > 0.0001) {
                $g = round(($sPost - $sPre) / $denom, 4);
            } else {
                $g = ($sPost >= $skorMaks && $sPre >= $skorMaks) ? 1.0000 : 0.0000;
            }
            $gPct = round($g * 100.0, 2);

            $catG = classifyNGainScore($g);
            $catE = classifyNGainEffectiveness($gPct);

            if ($g >= 0.70) $cntTinggi++;
            elseif ($g >= 0.30) $cntSedang++;
            else $cntRendah++;

            $sumPre  += $sPre;
            $sumPost += $sPost;
            $sumDiff += $diff;
            $sumG    += $g;
            $gValues[] = $g;

            $rows[] = [
                'no'                   => $idx + 1,
                'responden_anonim'     => 'Responden Anonim #' . str_pad((string)($idx + 1), 3, '0', STR_PAD_LEFT),
                'nama_kelas'           => $p['nama_kelas'],
                'skor_pre'             => round($sPre, 2),
                'skor_post'            => round($sPost, 2),
                'skor_maks'            => $skorMaks,
                'selisih'              => $diff,
                'penyebut'             => $denom,
                'ngain'                => $g,
                'ngain_persen'         => $gPct,
                'kategori_gain'        => $catG['label'],
                'warna_gain'           => $catG['warna'],
                'kategori_efektivitas' => $catE['label'],
                'warna_efektivitas'    => $catE['warna'],
            ];
        }

        $n = count($rows);
        $meanPre  = $n > 0 ? round($sumPre / $n, 2) : 0.00;
        $meanPost = $n > 0 ? round($sumPost / $n, 2) : 0.00;
        $meanDiff = $n > 0 ? round($sumDiff / $n, 2) : 0.00;
        $meanG    = $n > 0 ? round($sumG / $n, 4) : 0.0000;
        $meanGPct = round($meanG * 100.0, 2);
        $minG     = $n > 0 ? min($gValues) : 0.0;
        $maxG     = $n > 0 ? max($gValues) : 0.0;

        $clsCatG = classifyNGainScore($meanG);
        $clsCatE = classifyNGainEffectiveness($meanGPct);

        return [
            'pre_kuesioner'  => [
                'id' => (int)$preKue['id'], 'kode' => $preKue['kode_kuesioner'], 'judul' => $preKue['judul'],
                'skor_maks_ideal' => resolveKuesionerMaxScoreForNGain($pdo, $preKue),
            ],
            'post_kuesioner' => [
                'id' => (int)$postKue['id'], 'kode' => $postKue['kode_kuesioner'], 'judul' => $postKue['judul'],
                'skor_maks_ideal' => resolveKuesionerMaxScoreForNGain($pdo, $postKue),
            ],
            'basis'          => $basis,
            'skor_maks'      => $skorMaks,
            'summary'        => [
                'total_berpasangan'   => $n,
                'mean_pre'            => $meanPre,
                'mean_post'           => $meanPost,
                'mean_selisih'        => $meanDiff,
                'mean_ngain'          => $meanG,
                'mean_ngain_persen'   => $meanGPct,
                'min_ngain'           => $minG,
                'max_ngain'           => $maxG,
                'dist_tinggi'         => $cntTinggi,
                'dist_sedang'         => $cntSedang,
                'dist_rendah'         => $cntRendah,
                'pct_tinggi'          => $n > 0 ? round(($cntTinggi / $n) * 100, 1) : 0.0,
                'pct_sedang'          => $n > 0 ? round(($cntSedang / $n) * 100, 1) : 0.0,
                'pct_rendah'          => $n > 0 ? round(($cntRendah / $n) * 100, 1) : 0.0,
                'kategori_gain'       => $clsCatG['label'],
                'warna_gain'          => $clsCatG['warna'],
                'kategori_efektivitas'=> $clsCatE['label'],
                'warna_efektivitas'   => $clsCatE['warna'],
            ],
            'rows'           => $rows,
        ];
    }
}
