<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — PEDAGOGY MERGER ENGINE (AUTO-BLEND MODEL + METODE -> 1 SINTAKS)
 * ==============================================================================
 * File pengaturan khusus untuk melebur (merge) 1 atau lebih Model Pembelajaran
 * beserta 1 atau lebih Metode Pembelajaran menjadi SATU alur sintaks & skenario
 * kegiatan pembelajaran yang utuh dan tidak tumpang tindih.
 *
 * Cara mengubah aturan peleburan:
 *   Cukup sesuaikan array konfigurasi pada ilmuna_pedagogy_merge_config() di bawah.
 * ==============================================================================
 */

if (!function_exists('ilmuna_pedagogy_merge_config')) {
    function ilmuna_pedagogy_merge_config() {
        return [
            // 5 Fase Alur Terpadu (digunakan saat >1 model digabung atau saat menyisipkan metode)
            'canonical_buckets' => [
                1 => [
                    'label'    => 'Orientasi, Stimulasi & Pemahaman Awal',
                    'keywords' => ['orientasi', 'stimulasi', 'stimulus', 'apersepsi', 'engage', 'pendahuluan', 'pemahaman awal', 'pengenalan', 'tadabbur', 'motivasi', 'pertanyaan mendasar', 'identifikasi masalah awal', 'mindful', 'berkesadaran'],
                ],
                2 => [
                    'label'    => 'Pengorganisasian, Eksplorasi & Perumusan Masalah',
                    'keywords' => ['organisasi', 'mengorganisasi', 'eksplorasi', 'explore', 'identifikasi', 'rumusan', 'hipotesis', 'desain', 'perencanaan', 'jadwal', 'tafaqquh', 'pengumpulan data', 'kajian', 'literasi'],
                ],
                3 => [
                    'label'    => 'Penyelidikan, Kolaborasi & Pengolahan / Aplikasi',
                    'keywords' => ['penyelidikan', 'membimbing', 'investigasi', 'kolaborasi', 'diskusi', 'pengolahan', 'elaborate', 'aplikasi', 'mengaplikasi', 'praktik', 'monitor', 'eksperimen', 'simulasi', 'pembuktian', 'verifikasi', 'kerja kelompok'],
                ],
                4 => [
                    'label'    => 'Pengembangan Karya, Demonstrasi & Presentasi',
                    'keywords' => ['karya', 'menyajikan', 'presentasi', 'demonstrasi', 'explain', 'mengkomunikasikan', 'unjuk kerja', 'produk', 'pameran', 'gallery', 'berbagi', 'share', 'debat'],
                ],
                5 => [
                    'label'    => 'Analisis, Evaluasi, Refleksi & Penguatan',
                    'keywords' => ['analisis', 'evaluasi', 'refleksi', 'generalization', 'generalisasi', 'kesimpulan', 'menyimpulkan', 'umpan balik', 'tazkiyah', 'penguatan', 'penilaian', 'asesmen', 'penghargaan', 'tindak lanjut'],
                ],
            ],

            // Pemetaan otomatis Metode Pembelajaran ke Fase Alur Terpadu (1..5)
            'metode_bucket_rules' => [
                1 => ['ceramah', 'talaqqi', 'storytelling', 'bercerita', 'kisah', 'ice breaking', 'apersepsi', 'brainstorming', 'curah pendapat', 'pemantik', 'tanya jawab'],
                2 => ['literasi', 'membaca', 'kajian', 'studi kasus', 'case study', 'mind mapping', 'peta konsep', 'observasi', 'pengamatan', 'resitasi', 'penugasan', 'inquiry', 'wawancara'],
                3 => ['diskusi', 'kelompok', 'jigsaw', 'think pair', 'snowball', 'tutor sebaya', 'peer', 'latihan', 'drill', 'praktik', 'eksperimen', 'simulasi', 'role play', 'bermain peran', 'kooperatif', 'problem solving', 'kerja tim', 'hafalan', 'murojaah'],
                4 => ['presentasi', 'demonstrasi', 'gallery walk', 'debat', 'seminar', 'pameran', 'unjuk kerja', 'window shopping', 'market place', 'talkshow', 'karya'],
                5 => ['refleksi', 'kuis', 'quiz', 'evaluasi', 'review', 'umpan balik', 'feedback', 'kesimpulan', 'game', 'permainan', 'muhasabah'],
            ],

            // Template Pembukaan & Penutup default saat menerapkan ke Kegiatan Pembelajaran
            'pembukaan_template' => [
                '1. Guru membuka pembelajaran dengan salam, doa bersama, pengecekan kehadiran, dan membangun suasana belajar yang berkesadaran (mindful) serta menggembirakan.',
                '2. Apersepsi: mengaitkan pengalaman dan pengetahuan awal peserta didik dengan materi serta pertanyaan pemantik.',
                '3. Menyampaikan tujuan pembelajaran, alur sintaks terpadu (%MODEL_LABEL%), serta metode yang digunakan (%METODE_LABEL%).',
            ],
            'penutup_template' => [
                '1. Guru bersama peserta didik menyimpulkan inti materi dan merefleksikan pengalaman belajar yang diperoleh.',
                '2. Melaksanakan umpan balik singkat / asesmen formatif serta penguatan karakter (Profil Pelajar Pancasila).',
                '3. Menyampaikan rencana tindak lanjut untuk pertemuan berikutnya dan menutup pembelajaran dengan doa serta salam.',
            ],
        ];
    }
}

if (!function_exists('ilmuna_pedagogy_detect_bucket')) {
    /**
     * Tentukan nomor fase kanonik (1..5) untuk sebuah langkah sintaks model berdasarkan kata kunci & posisi relatif.
     */
    function ilmuna_pedagogy_detect_bucket($namaFase, $aktivitasText, $stepIndex, $totalSteps, array $cfg) {
        $hay = strtolower(trim((string)$namaFase . ' ' . (string)$aktivitasText));
        $buckets = $cfg['canonical_buckets'] ?? [];

        // Cek kecocokan kata kunci yang paling spesifik
        foreach ($buckets as $bNum => $bDef) {
            foreach (($bDef['keywords'] ?? []) as $kw) {
                if ($kw !== '' && strpos($hay, strtolower($kw)) !== false) {
                    return (int)$bNum;
                }
            }
        }

        // Fallback proporsional berdasarkan posisi tahap (stepIndex 0..totalSteps-1 -> 1..5)
        if ($totalSteps <= 1) return 3;
        $ratio = $stepIndex / max(1, $totalSteps - 1);
        $mapped = (int)round(1 + ($ratio * 4));
        return max(1, min(5, $mapped));
    }
}

if (!function_exists('ilmuna_pedagogy_detect_metode_buckets')) {
    /**
     * Tentukan fase mana saja (1..5) tempat sebuah Metode Pembelajaran paling alami melebur.
     */
    function ilmuna_pedagogy_detect_metode_buckets(array $metodeRow, array $cfg) {
        $hay = strtolower(trim(
            (string)($metodeRow['nama_metode'] ?? '') . ' ' .
            (string)($metodeRow['deskripsi'] ?? '') . ' ' .
            (string)($metodeRow['rekomendasi_penerapan'] ?? '')
        ));
        $rules = $cfg['metode_bucket_rules'] ?? [];
        $matched = [];
        foreach ($rules as $bNum => $kws) {
            foreach ($kws as $kw) {
                if ($kw !== '' && strpos($hay, strtolower($kw)) !== false) {
                    $matched[] = (int)$bNum;
                    break;
                }
            }
        }
        if (empty($matched)) {
            return [3]; // Default melebur di fase inti kolaborasi/aplikasi
        }
        // Ambil maksimal 1 fase paling utama agar tidak berulang di banyak tahap
        return [$matched[0]];
    }
}

if (!function_exists('ilmuna_pedagogy_clean_sentence')) {
    function ilmuna_pedagogy_clean_sentence($str) {
        $s = trim(preg_replace('/\s+/', ' ', (string)$str));
        $s = rtrim($s, " \t\n\r\0\x0B.;");
        return $s;
    }
}

if (!function_exists('ilmuna_pedagogy_summarize_metode_step')) {
    function ilmuna_pedagogy_summarize_metode_step(array $metodeRow) {
        $nama = trim((string)($metodeRow['nama_metode'] ?? ''));
        $langkah = trim((string)($metodeRow['langkah_langkah'] ?? ''));
        $desk = trim((string)($metodeRow['deskripsi'] ?? ''));
        $detail = '';
        if ($langkah !== '') {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $langkah))));
            $cleanLines = [];
            foreach (array_slice($lines, 0, 2) as $ln) {
                $ln = preg_replace('/^\s*(?:\d+[\.\)]\s*|[-•]\s*)/', '', $ln);
                $ln = ilmuna_pedagogy_clean_sentence($ln);
                if ($ln !== '') $cleanLines[] = $ln;
            }
            $detail = implode('; ', $cleanLines);
        } elseif ($desk !== '') {
            $detail = ilmuna_pedagogy_clean_sentence($desk);
            if (strlen($detail) > 140) $detail = substr($detail, 0, 137) . '...';
        }
        return [
            'nama'   => $nama,
            'detail' => $detail,
        ];
    }
}

if (!function_exists('ilmuna_merge_pedagogy_sintaks')) {
    /**
     * Melebur 1 atau lebih Model Pembelajaran + 1 atau lebih Metode Pembelajaran
     * menjadi 1 struktur sintaks & skenario kegiatan terpadu.
     *
     * @param array $models  Array model, tiap item: [id, nama_model, sintaks, sintaks_steps => [[tahap_ke, nama_fase, aktivitas_guru, aktivitas_siswa], ...]]
     * @param array $metodes Array metode, tiap item: [id, nama_metode, deskripsi, langkah_langkah, rekomendasi_penerapan]
     * @return array
     */
    function ilmuna_merge_pedagogy_sintaks(array $models, array $metodes = []) {
        $cfg = ilmuna_pedagogy_merge_config();
        $bucketsDef = $cfg['canonical_buckets'];

        $modelNames = [];
        foreach ($models as $m) {
            $nm = trim((string)($m['nama_model'] ?? ''));
            if ($nm !== '' && !in_array($nm, $modelNames, true)) $modelNames[] = $nm;
        }
        $metodeNames = [];
        foreach ($metodes as $mt) {
            $nm = trim((string)($mt['nama_metode'] ?? ''));
            if ($nm !== '' && !in_array($nm, $metodeNames, true)) $metodeNames[] = $nm;
        }

        // Petakan tiap metode ke fase kanonik (1..5)
        $metodesByBucket = [1 => [], 2 => [], 3 => [], 4 => [], 5 => []];
        foreach ($metodes as $mt) {
            $bList = ilmuna_pedagogy_detect_metode_buckets($mt, $cfg);
            $summary = ilmuna_pedagogy_summarize_metode_step($mt);
            foreach ($bList as $bNum) {
                $metodesByBucket[$bNum][] = $summary;
            }
        }

        $mergedSteps = [];
        $modelCount = count($models);

        if ($modelCount === 0 && !empty($metodes)) {
            // Hanya Metode tanpa Model -> susun 1 alur terpadu dari Metode
            $tahap = 1;
            foreach ($bucketsDef as $bNum => $bDef) {
                if (empty($metodesByBucket[$bNum])) continue;
                $mLabels = [];
                $guruParts = [];
                $siswaParts = [];
                foreach ($metodesByBucket[$bNum] as $ms) {
                    $mLabels[] = $ms['nama'];
                    $guruParts[] = 'Memfasilitasi metode ' . $ms['nama'] . ($ms['detail'] !== '' ? ' (' . $ms['detail'] . ')' : '');
                    $siswaParts[] = 'Aktif mengikuti kegiatan berbasis ' . $ms['nama'] . ' secara kolaboratif';
                }
                $mergedSteps[] = [
                    'tahap_ke'            => $tahap++,
                    'nama_fase'           => $bDef['label'] . ' (' . implode(' + ', $mLabels) . ')',
                    'aktivitas_guru'      => implode('. ', array_unique($guruParts)) . '.',
                    'aktivitas_siswa'     => implode('. ', array_unique($siswaParts)) . '.',
                    'sumber_model'        => [],
                    'metode_terintegrasi' => $mLabels,
                ];
            }
        } elseif ($modelCount === 1) {
            // 1 Model + (0..N) Metode -> pertahankan fase asli model, leburkan metode ke fase yang paling cocok
            $m = $models[0];
            $rawSteps = is_array($m['sintaks_steps'] ?? null) ? $m['sintaks_steps'] : [];
            $totalRaw = count($rawSteps);
            $usedMetodeBuckets = [];

            if ($totalRaw > 0) {
                foreach ($rawSteps as $idx => $st) {
                    $fase = trim((string)($st['nama_fase'] ?? ('Tahap ' . ($idx + 1))));
                    $guru = ilmuna_pedagogy_clean_sentence($st['aktivitas_guru'] ?? '');
                    $siswa = ilmuna_pedagogy_clean_sentence($st['aktivitas_siswa'] ?? '');
                    $bNum = ilmuna_pedagogy_detect_bucket($fase, $guru . ' ' . $siswa, $idx, $totalRaw, $cfg);

                    $wovenMetodes = [];
                    if (!empty($metodesByBucket[$bNum]) && !isset($usedMetodeBuckets[$bNum])) {
                        $usedMetodeBuckets[$bNum] = true;
                        foreach ($metodesByBucket[$bNum] as $ms) {
                            $wovenMetodes[] = $ms['nama'];
                            $addG = 'mengintegrasikan metode ' . $ms['nama'] . ($ms['detail'] !== '' ? ' (' . $ms['detail'] . ')' : '');
                            $guru = ($guru !== '' ? ($guru . '; ' . $addG) : ucfirst($addG));
                            $addS = 'melaksanakan aktivitas dengan metode ' . $ms['nama'];
                            $siswa = ($siswa !== '' ? ($siswa . ' serta ' . $addS) : ucfirst($addS));
                        }
                    }

                    $mergedSteps[] = [
                        'tahap_ke'            => $idx + 1,
                        'nama_fase'           => $fase . (!empty($wovenMetodes) ? ' [' . implode(' + ', $wovenMetodes) . ']' : ''),
                        'aktivitas_guru'      => $guru !== '' ? ($guru . '.') : '-',
                        'aktivitas_siswa'     => $siswa !== '' ? ($siswa . '.') : '-',
                        'sumber_model'        => [$m['nama_model'] ?? ''],
                        'metode_terintegrasi' => $wovenMetodes,
                    ];
                }

                // Pastikan metode yang belum terserap tetap melebur di tahap inti (tengah)
                $remainingMetodes = [];
                foreach ($metodesByBucket as $bNum => $arr) {
                    if (!isset($usedMetodeBuckets[$bNum]) && !empty($arr)) {
                        foreach ($arr as $ms) $remainingMetodes[] = $ms;
                    }
                }
                if (!empty($remainingMetodes) && !empty($mergedSteps)) {
                    $midIdx = (int)floor(count($mergedSteps) / 2);
                    $remNames = [];
                    foreach ($remainingMetodes as $ms) {
                        $remNames[] = $ms['nama'];
                        $mergedSteps[$midIdx]['aktivitas_guru'] = rtrim($mergedSteps[$midIdx]['aktivitas_guru'], '.') .
                            '; memadukan metode ' . $ms['nama'] . ($ms['detail'] !== '' ? ' (' . $ms['detail'] . ')' : '') . '.';
                        $mergedSteps[$midIdx]['aktivitas_siswa'] = rtrim($mergedSteps[$midIdx]['aktivitas_siswa'], '.') .
                            ' melalui metode ' . $ms['nama'] . '.';
                    }
                    $mergedSteps[$midIdx]['metode_terintegrasi'] = array_values(array_unique(array_merge($mergedSteps[$midIdx]['metode_terintegrasi'], $remNames)));
                    if (strpos($mergedSteps[$midIdx]['nama_fase'], '[') === false) {
                        $mergedSteps[$midIdx]['nama_fase'] .= ' [' . implode(' + ', $remNames) . ']';
                    }
                }
            }
        } else {
            // >1 Model (+ 0..N Metode) -> LEBURKAN seluruh fase model & metode ke dalam 1 alur kanonik terpadu (1..5)
            $bucketData = [];
            foreach ($bucketsDef as $bNum => $bDef) {
                $bucketData[$bNum] = [
                    'phase_titles' => [],
                    'guru_parts'   => [],
                    'siswa_parts'  => [],
                    'models'       => [],
                    'metodes'      => [],
                ];
            }

            foreach ($models as $m) {
                $mName = trim((string)($m['nama_model'] ?? ''));
                $rawSteps = is_array($m['sintaks_steps'] ?? null) ? $m['sintaks_steps'] : [];
                $totalRaw = count($rawSteps);
                foreach ($rawSteps as $idx => $st) {
                    $fase = trim((string)($st['nama_fase'] ?? ''));
                    $guru = ilmuna_pedagogy_clean_sentence($st['aktivitas_guru'] ?? '');
                    $siswa = ilmuna_pedagogy_clean_sentence($st['aktivitas_siswa'] ?? '');
                    $bNum = ilmuna_pedagogy_detect_bucket($fase, $guru . ' ' . $siswa, $idx, $totalRaw, $cfg);

                    if ($fase !== '' && !in_array($fase, $bucketData[$bNum]['phase_titles'], true)) {
                        $bucketData[$bNum]['phase_titles'][] = $fase;
                    }
                    if ($guru !== '' && !in_array($guru, $bucketData[$bNum]['guru_parts'], true)) {
                        $bucketData[$bNum]['guru_parts'][] = $guru;
                    }
                    if ($siswa !== '' && !in_array($siswa, $bucketData[$bNum]['siswa_parts'], true)) {
                        $bucketData[$bNum]['siswa_parts'][] = $siswa;
                    }
                    if ($mName !== '' && !in_array($mName, $bucketData[$bNum]['models'], true)) {
                        $bucketData[$bNum]['models'][] = $mName;
                    }
                }
            }

            // Leburkan metode ke fase yang sesuai
            foreach ($metodesByBucket as $bNum => $mArr) {
                foreach ($mArr as $ms) {
                    if ($ms['nama'] !== '' && !in_array($ms['nama'], $bucketData[$bNum]['metodes'], true)) {
                        $bucketData[$bNum]['metodes'][] = $ms['nama'];
                    }
                    $gLine = 'Mengintegrasikan metode ' . $ms['nama'] . ($ms['detail'] !== '' ? ' (' . $ms['detail'] . ')' : '');
                    $sLine = 'Berpartisipasi aktif melalui metode ' . $ms['nama'];
                    $bucketData[$bNum]['guru_parts'][] = $gLine;
                    $bucketData[$bNum]['siswa_parts'][] = $sLine;
                }
            }

            $tahap = 1;
            foreach ($bucketsDef as $bNum => $bDef) {
                $bd = $bucketData[$bNum];
                if (empty($bd['phase_titles']) && empty($bd['guru_parts']) && empty($bd['metodes'])) {
                    continue;
                }
                // Gabungkan judul fase dari model-model yang melebur (maks 2 judul fase agar tetap ringkas & rapi)
                $titleCore = !empty($bd['phase_titles'])
                    ? implode(' & ', array_slice($bd['phase_titles'], 0, 2))
                    : $bDef['label'];
                if (!empty($bd['metodes'])) {
                    $titleCore .= ' [' . implode(' + ', $bd['metodes']) . ']';
                }

                $guruMerged = !empty($bd['guru_parts']) ? (implode('; ', array_unique($bd['guru_parts'])) . '.') : '-';
                $siswaMerged = !empty($bd['siswa_parts']) ? (implode('; ', array_unique($bd['siswa_parts'])) . '.') : '-';

                $mergedSteps[] = [
                    'tahap_ke'            => $tahap++,
                    'nama_fase'           => $titleCore,
                    'aktivitas_guru'      => $guruMerged,
                    'aktivitas_siswa'     => $siswaMerged,
                    'sumber_model'        => $bd['models'],
                    'metode_terintegrasi' => $bd['metodes'],
                ];
            }
        }

        // Susun teks terpadu siap pakai untuk Kegiatan Pembelajaran (Pendahuluan, Inti, Penutup)
        $modelLabel = !empty($modelNames) ? implode(' + ', $modelNames) : 'Pembelajaran Aktif';
        $metodeLabel = !empty($metodeNames) ? implode(', ', $metodeNames) : 'Tanya Jawab & Diskusi';
        $mergedTitle = 'Sintaks Terpadu: ' . $modelLabel . (!empty($metodeNames) ? (' (Integrasi Metode: ' . $metodeLabel . ')') : '');

        $pembukaanLines = array_map(function ($ln) use ($modelLabel, $metodeLabel) {
            return str_replace(['%MODEL_LABEL%', '%METODE_LABEL%'], [$modelLabel, $metodeLabel], $ln);
        }, $cfg['pembukaan_template']);

        $intiLines = ['=== ' . $mergedTitle . ' ==='];
        foreach ($mergedSteps as $st) {
            $intiLines[] = 'Tahap ' . $st['tahap_ke'] . ' — ' . $st['nama_fase'] . ':';
            $intiLines[] = '  • Aktivitas Guru: ' . $st['aktivitas_guru'];
            $intiLines[] = '  • Aktivitas Siswa: ' . $st['aktivitas_siswa'];
        }

        return [
            'is_merged'     => ($modelCount > 1 || ($modelCount >= 1 && !empty($metodeNames))),
            'merged_title'  => $mergedTitle,
            'model_names'   => $modelNames,
            'metode_names'  => $metodeNames,
            'sintaks_steps' => $mergedSteps,
            'pembukaan'     => implode("\n", $pembukaanLines),
            'inti'          => implode("\n", $intiLines),
            'penutup'       => implode("\n", $cfg['penutup_template']),
        ];
    }
}
