<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — KATALOG LENGKAP SKALA PENGUKURAN KUESIONER, ANGKET & SURVEI
 * ==============================================================================
 * Single Source of Truth untuk seluruh skala psikometrik, survei, penelitian,
 * dan evaluasi pendidikan (19 Skala Lengkap):
 * - Skala Likert (5 poin, 4 poin forced-choice, 7 poin presisi tinggi)
 * - Skala Likert Frekuensi (5 poin & 4 poin), Kepuasan (CSAT), Kepentingan (IPA)
 * - Skala Guttman (Dikotomis Tegas Ya/Tidak)
 * - Skala Semantic Differential (Osgood Bipolar 7 poin & 5 poin)
 * - Skala Rating Numerik (1–10) & Net Promoter Score / NPS (0–10)
 * - Skala Stapel (-5 s.d. +5 Tanpa Nol)
 * - Skala Thurstone (Interval Bobot Ahli 1–11)
 * - Skala Jarak Sosial Bogardus (Kumulatif 1–7)
 * - Skala Nominal Pilihan Tunggal, Multi-Pilih (Checkbox), Ranking Prioritas,
 *   serta Pertanyaan Terbuka / Kualitatif.
 *
 * Mendukung Reverse Scoring Otomatis (Favorable + vs Unfavorable -),
 * Panduan Skor, Rumus Perhitungan, Interpretasi Otomatis, & Cronbach's Alpha.
 * ==============================================================================
 */

if (!function_exists('getKuesionerScaleCatalog')) {
    /**
     * Mengembalikan seluruh definisi 19 skala pengukuran lengkap beserta opsi default,
     * bobot favorable/unfavorable, rumus skor, dan panduan interpretasi.
     */
    function getKuesionerScaleCatalog() {
        return [
            'likert_5' => [
                'key'             => 'likert_5',
                'name'            => 'Skala Likert 5 Poin (Persetujuan / Sikap)',
                'short_name'      => 'Likert 5 Poin',
                'category'        => 'Ordinal / Interval',
                'badge_color'     => '#0D7A87',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => false,
                'min_score'       => 1,
                'max_score'       => 5,
                'default_left'    => 'Sangat Tidak Setuju',
                'default_right'   => 'Sangat Setuju',
                'description'     => 'Skala standar paling luas untuk mengukur sikap, pendapat, dan persepsi responden terhadap pernyataan positif (favorable) maupun negatif (unfavorable) dengan titik tengah netral.',
                'formula'         => 'Indeks (%) = (Total Skor Diperoleh / (Jumlah Butir × 5)) × 100%. Item Unfavorable dibalik otomatis (SS=1, S=2, N=3, TS=4, STS=5).',
                'use_case'        => 'Angket sikap belajar PAI, persepsi kurikulum, motivasi belajar, evaluasi pembelajaran.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'SS',  'label' => 'Sangat Setuju',       'skor_pos' => 5, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => 'S',   'label' => 'Setuju',              'skor_pos' => 4, 'skor_neg' => 2],
                    ['urutan' => 3, 'kode' => 'N',   'label' => 'Netral / Ragu-ragu',  'skor_pos' => 3, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => 'TS',  'label' => 'Tidak Setuju',        'skor_pos' => 2, 'skor_neg' => 4],
                    ['urutan' => 5, 'kode' => 'STS', 'label' => 'Sangat Tidak Setuju', 'skor_pos' => 1, 'skor_neg' => 5],
                ],
            ],

            'likert_4' => [
                'key'             => 'likert_4',
                'name'            => 'Skala Likert 4 Poin (Forced Choice / Tanpa Netral)',
                'short_name'      => 'Likert 4 Poin',
                'category'        => 'Ordinal / Interval',
                'badge_color'     => '#0284C7',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => false,
                'min_score'       => 1,
                'max_score'       => 4,
                'default_left'    => 'Sangat Tidak Setuju',
                'default_right'   => 'Sangat Setuju',
                'description'     => 'Skala Likert modifikasi 4 poin tanpa pilihan netral (forced-choice) untuk menghindari kecenderungan jawaban tengah (central tendency bias) sehingga responden menentukan sikap tegas.',
                'formula'         => 'Indeks (%) = (Total Skor Diperoleh / (Jumlah Butir × 4)) × 100%. Item Unfavorable dibalik (SS=1, S=2, TS=3, STS=4).',
                'use_case'        => 'Angket karakter siswa, evaluasi kinerja guru, instrumen penelitian pendidikan Indonesia (Sugiyono / Arikunto).',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'SS',  'label' => 'Sangat Setuju',       'skor_pos' => 4, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => 'S',   'label' => 'Setuju',              'skor_pos' => 3, 'skor_neg' => 2],
                    ['urutan' => 3, 'kode' => 'TS',  'label' => 'Tidak Setuju',        'skor_pos' => 2, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => 'STS', 'label' => 'Sangat Tidak Setuju', 'skor_pos' => 1, 'skor_neg' => 4],
                ],
            ],

            'likert_7' => [
                'key'             => 'likert_7',
                'name'            => 'Skala Likert 7 Poin (Presisi Tinggi)',
                'short_name'      => 'Likert 7 Poin',
                'category'        => 'Interval',
                'badge_color'     => '#2563EB',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => false,
                'min_score'       => 1,
                'max_score'       => 7,
                'default_left'    => 'Sangat Tidak Setuju Sekali',
                'default_right'   => 'Sangat Setuju Sekali',
                'description'     => 'Skala Likert 7 tingkat dengan sensitivitas varians yang lebih tinggi, sangat akurat untuk riset psikometri, SEM-PLS, dan uji validitas-reliabilitas lanjutan.',
                'formula'         => 'Indeks (%) = (Total Skor / (Jumlah Butir × 7)) × 100%. Reverse scoring otomatis: 8 - skor.',
                'use_case'        => 'Riset akademik mendalam, evaluasi penerimaan teknologi (TAM), psikometri minat & bakat.',
                'options'         => [
                    ['urutan' => 1, 'kode' => '7', 'label' => 'Sangat Setuju Sekali',       'skor_pos' => 7, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => '6', 'label' => 'Setuju',                     'skor_pos' => 6, 'skor_neg' => 2],
                    ['urutan' => 3, 'kode' => '5', 'label' => 'Agak Setuju',                'skor_pos' => 5, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => '4', 'label' => 'Netral',                     'skor_pos' => 4, 'skor_neg' => 4],
                    ['urutan' => 5, 'kode' => '3', 'label' => 'Agak Tidak Setuju',          'skor_pos' => 3, 'skor_neg' => 5],
                    ['urutan' => 6, 'kode' => '2', 'label' => 'Tidak Setuju',               'skor_pos' => 2, 'skor_neg' => 6],
                    ['urutan' => 7, 'kode' => '1', 'label' => 'Sangat Tidak Setuju Sekali', 'skor_pos' => 1, 'skor_neg' => 7],
                ],
            ],

            'likert_frekuensi_5' => [
                'key'             => 'likert_frekuensi_5',
                'name'            => 'Skala Frekuensi 5 Poin (Intensitas / Kebiasaan)',
                'short_name'      => 'Frekuensi 5 Poin',
                'category'        => 'Ordinal / Interval',
                'badge_color'     => '#059669',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => false,
                'min_score'       => 1,
                'max_score'       => 5,
                'default_left'    => 'Tidak Pernah',
                'default_right'   => 'Selalu',
                'description'     => 'Mengukur seberapa sering suatu perilaku, kebiasaan ibadah, atau aktivitas belajar dilakukan oleh siswa dalam kurun waktu tertentu.',
                'formula'         => 'Indeks (%) = (Total Skor / (Jumlah Butir × 5)) × 100%. Item negatif (kebiasaan buruk) dibalik otomatis.',
                'use_case'        => 'Angket kebiasaan ibadah / mutaba\'ah, kedisiplinan belajar, interaksi positif di kelas.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'SL', 'label' => 'Selalu',        'skor_pos' => 5, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => 'SR', 'label' => 'Sering',        'skor_pos' => 4, 'skor_neg' => 2],
                    ['urutan' => 3, 'kode' => 'KD', 'label' => 'Kadang-kadang', 'skor_pos' => 3, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => 'JR', 'label' => 'Jarang',        'skor_pos' => 2, 'skor_neg' => 4],
                    ['urutan' => 5, 'kode' => 'TP', 'label' => 'Tidak Pernah',  'skor_pos' => 1, 'skor_neg' => 5],
                ],
            ],

            'likert_frekuensi_4' => [
                'key'             => 'likert_frekuensi_4',
                'name'            => 'Skala Frekuensi 4 Poin (Observasi Perilaku)',
                'short_name'      => 'Frekuensi 4 Poin',
                'category'        => 'Ordinal / Interval',
                'badge_color'     => '#10B981',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => false,
                'min_score'       => 1,
                'max_score'       => 4,
                'default_left'    => 'Tidak Pernah',
                'default_right'   => 'Selalu',
                'description'     => 'Versi 4 tingkatan frekuensi perilaku (Selalu, Sering, Kadang-kadang, Tidak Pernah) yang ringkas untuk asesmen diri & observasi Dimensi Profil Lulusan.',
                'formula'         => 'Indeks (%) = (Total Skor / (Jumlah Butir × 4)) × 100%. Reverse scoring: SL=1, SR=2, KD=3, TP=4.',
                'use_case'        => 'Penilaian diri (self-assessment) Kurikulum Merdeka, lembar observasi profil pelajar.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'SL', 'label' => 'Selalu',        'skor_pos' => 4, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => 'SR', 'label' => 'Sering',        'skor_pos' => 3, 'skor_neg' => 2],
                    ['urutan' => 3, 'kode' => 'KD', 'label' => 'Kadang-kadang', 'skor_pos' => 2, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => 'TP', 'label' => 'Tidak Pernah',  'skor_pos' => 1, 'skor_neg' => 4],
                ],
            ],

            'likert_kepuasan_5' => [
                'key'             => 'likert_kepuasan_5',
                'name'            => 'Skala Kepuasan 5 Poin (CSAT / Layanan Sekolah)',
                'short_name'      => 'Kepuasan (CSAT)',
                'category'        => 'Ordinal / Interval',
                'badge_color'     => '#D97706',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => false,
                'min_score'       => 1,
                'max_score'       => 5,
                'default_left'    => 'Sangat Tidak Puas',
                'default_right'   => 'Sangat Puas',
                'description'     => 'Mengukur tingkat kepuasan siswa/responden terhadap kualitas pengajaran, sarana prasarana, LMS digital, dan pelayanan sekolah (Customer/Student Satisfaction).',
                'formula'         => 'Indeks Kepuasan (%) = (Total Skor / (Jumlah Butir × 5)) × 100%. CSAT Top-2 Box = % responden memilih Puas & Sangat Puas.',
                'use_case'        => 'Survei kepuasan pembelajaran akhir semester, evaluasi fasilitas lab/perpus/LMS.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'SP',  'label' => 'Sangat Puas',       'skor_pos' => 5, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => 'P',   'label' => 'Puas',              'skor_pos' => 4, 'skor_neg' => 2],
                    ['urutan' => 3, 'kode' => 'CP',  'label' => 'Cukup Puas',        'skor_pos' => 3, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => 'TP',  'label' => 'Tidak Puas',        'skor_pos' => 2, 'skor_neg' => 4],
                    ['urutan' => 5, 'kode' => 'STP', 'label' => 'Sangat Tidak Puas', 'skor_pos' => 1, 'skor_neg' => 5],
                ],
            ],

            'likert_kepentingan_5' => [
                'key'             => 'likert_kepentingan_5',
                'name'            => 'Skala Tingkat Kepentingan 5 Poin (Importance / IPA)',
                'short_name'      => 'Kepentingan (IPA)',
                'category'        => 'Ordinal / Interval',
                'badge_color'     => '#B45309',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => false,
                'min_score'       => 1,
                'max_score'       => 5,
                'default_left'    => 'Tidak Penting',
                'default_right'   => 'Sangat Penting',
                'description'     => 'Mengukur tingkat urgensi atau kepentingan suatu program/fitur/materi bagi peserta didik (sering dipadukan dengan Kepuasan untuk analisis IPA).',
                'formula'         => 'Indeks Kepentingan (%) = (Total Skor / (Jumlah Butir × 5)) × 100%.',
                'use_case'        => 'Analisis kebutuhan belajar (needs assessment), prioritas program ekstrakurikuler.',
                'options'         => [
                    ['urutan' => 1, 'kode' => '5', 'label' => 'Sangat Penting', 'skor_pos' => 5, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => '4', 'label' => 'Penting',        'skor_pos' => 4, 'skor_neg' => 2],
                    ['urutan' => 3, 'kode' => '3', 'label' => 'Cukup Penting',  'skor_pos' => 3, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => '2', 'label' => 'Kurang Penting', 'skor_pos' => 2, 'skor_neg' => 4],
                    ['urutan' => 5, 'kode' => '1', 'label' => 'Tidak Penting',  'skor_pos' => 1, 'skor_neg' => 5],
                ],
            ],

            'guttman' => [
                'key'             => 'guttman',
                'name'            => 'Skala Guttman (Dikotomis Tegas 2 Poin)',
                'short_name'      => 'Guttman (Ya/Tidak)',
                'category'        => 'Ordinal / Kumulatif',
                'badge_color'     => '#7C3AED',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => false,
                'min_score'       => 0,
                'max_score'       => 1,
                'default_left'    => 'Tidak',
                'default_right'   => 'Ya',
                'description'     => 'Skala jawaban tegas bersifat dikotomis (Ya/Tidak, Pernah/Tidak Pernah, Setuju/Tidak Setuju) dengan skor biner 1 dan 0 untuk ketegasan kumulatif tanpa keraguan.',
                'formula'         => 'Skor = 1 untuk jawaban sesuai (Ya pada item Favorable, Tidak pada item Unfavorable), 0 jika sebaliknya. Persentase = (Total Skor / Jumlah Butir) × 100%.',
                'use_case'        => 'Survei kepatuhan tata tertib, cek kesiapan fasilitas, skrining literasi digital & keagamaan.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'YA',  'label' => 'Ya / Setuju / Pernah',            'skor_pos' => 1, 'skor_neg' => 0],
                    ['urutan' => 2, 'kode' => 'TDK', 'label' => 'Tidak / Tidak Setuju / Belum',    'skor_pos' => 0, 'skor_neg' => 1],
                ],
            ],

            'semantic_differential_7' => [
                'key'             => 'semantic_differential_7',
                'name'            => 'Skala Semantic Differential 7 Poin (Osgood Bipolar)',
                'short_name'      => 'Semantic Diff 7',
                'category'        => 'Interval (Bipolar)',
                'badge_color'     => '#0891B2',
                'input_mode'      => 'bipolar_scale',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => true,
                'min_score'       => 1,
                'max_score'       => 7,
                'default_left'    => 'Sangat Negatif / Sulit / Membosankan',
                'default_right'   => 'Sangat Positif / Mudah / Menyenangkan',
                'description'     => 'Skala bipolar Charles Osgood dengan dua kata sifat berlawanan di kutub kiri (skor 1) dan kutub kanan (skor 7) dalam satu garis kontinum 7 titik.',
                'formula'         => 'Skor kontinum 1 s.d. 7 (atau dibalik 7 s.d. 1 jika item Unfavorable). Indeks (%) = (Total Skor / (Jumlah Butir × 7)) × 100%.',
                'use_case'        => 'Evaluasi citra/persepsi metode pembelajaran, kesan terhadap media belajar, suasana kelas.',
                'options'         => [
                    ['urutan' => 1, 'kode' => '1', 'label' => '1 (Sangat condong kutub kiri)',  'skor_pos' => 1, 'skor_neg' => 7],
                    ['urutan' => 2, 'kode' => '2', 'label' => '2 (Condong kutub kiri)',         'skor_pos' => 2, 'skor_neg' => 6],
                    ['urutan' => 3, 'kode' => '3', 'label' => '3 (Agak condong kutub kiri)',    'skor_pos' => 3, 'skor_neg' => 5],
                    ['urutan' => 4, 'kode' => '4', 'label' => '4 (Netral / Tengah)',            'skor_pos' => 4, 'skor_neg' => 4],
                    ['urutan' => 5, 'kode' => '5', 'label' => '5 (Agak condong kutub kanan)',   'skor_pos' => 5, 'skor_neg' => 3],
                    ['urutan' => 6, 'kode' => '6', 'label' => '6 (Condong kutub kanan)',        'skor_pos' => 6, 'skor_neg' => 2],
                    ['urutan' => 7, 'kode' => '7', 'label' => '7 (Sangat condong kutub kanan)', 'skor_pos' => 7, 'skor_neg' => 1],
                ],
            ],

            'semantic_differential_5' => [
                'key'             => 'semantic_differential_5',
                'name'            => 'Skala Semantic Differential 5 Poin (Bipolar Ringkas)',
                'short_name'      => 'Semantic Diff 5',
                'category'        => 'Interval (Bipolar)',
                'badge_color'     => '#06B6D4',
                'input_mode'      => 'bipolar_scale',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => true,
                'min_score'       => 1,
                'max_score'       => 5,
                'default_left'    => 'Kurang Baik / Pasif',
                'default_right'   => 'Sangat Baik / Aktif',
                'description'     => 'Versi ringkas 5 titik dari Skala Semantic Differential (kutub kiri = 1 hingga kutub kanan = 5), sangat nyaman di layar smartphone.',
                'formula'         => 'Indeks (%) = (Total Skor / (Jumlah Butir × 5)) × 100%.',
                'use_case'        => 'Survei cepat suasana kelas, refleksi pasca-KBM, evaluasi presentasi kelompok.',
                'options'         => [
                    ['urutan' => 1, 'kode' => '1', 'label' => '1 (Sangat condong kiri)',  'skor_pos' => 1, 'skor_neg' => 5],
                    ['urutan' => 2, 'kode' => '2', 'label' => '2 (Condong kiri)',         'skor_pos' => 2, 'skor_neg' => 4],
                    ['urutan' => 3, 'kode' => '3', 'label' => '3 (Netral / Tengah)',      'skor_pos' => 3, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => '4', 'label' => '4 (Condong kanan)',        'skor_pos' => 4, 'skor_neg' => 2],
                    ['urutan' => 5, 'kode' => '5', 'label' => '5 (Sangat condong kanan)', 'skor_pos' => 5, 'skor_neg' => 1],
                ],
            ],

            'rating_scale_10' => [
                'key'             => 'rating_scale_10',
                'name'            => 'Skala Rating Numerik 1–10 (Rating Scale)',
                'short_name'      => 'Rating 1–10',
                'category'        => 'Interval / Kuantitatif',
                'badge_color'     => '#E11D48',
                'input_mode'      => 'numeric_scale',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => true,
                'min_score'       => 1,
                'max_score'       => 10,
                'default_left'    => '1 — Sangat Rendah / Buruk',
                'default_right'   => '10 — Sangat Tinggi / Sempurna',
                'description'     => 'Skala kuantitatif langsung (Sugiyono) di mana responden memberi angka penilaian 1 s.d. 10 secara eksplisit lalu ditafsirkan menjadi kategori kualitatif.',
                'formula'         => 'Indeks (%) = (Total Skor / (Jumlah Butir × 10)) × 100%. Rata-rata Rating = Total Skor / Jumlah Butir.',
                'use_case'        => 'Penilaian kualitas materi/video ajar, skor kenyamanan ruang kelas, evaluasi acara sekolah.',
                'options'         => array_map(function($n) {
                    return ['urutan' => $n, 'kode' => (string)$n, 'label' => "Skor {$n}", 'skor_pos' => $n, 'skor_neg' => (11 - $n)];
                }, range(1, 10)),
            ],

            'nps_0_10' => [
                'key'             => 'nps_0_10',
                'name'            => 'Net Promoter Score / NPS (Skala 0–10)',
                'short_name'      => 'NPS (0–10)',
                'category'        => 'Rasio / Survei Loyalitas',
                'badge_color'     => '#F59E0B',
                'input_mode'      => 'numeric_scale',
                'scorable'        => true,
                'supports_reverse'=> false,
                'has_bipolar'     => true,
                'min_score'       => 0,
                'max_score'       => 10,
                'default_left'    => '0 — Sangat Tidak Merekomendasikan',
                'default_right'   => '10 — Sangat Merekomendasikan',
                'description'     => 'Standar survei loyalitas dan rekomendasi global: 0–6 (Detractors), 7–8 (Passives), 9–10 (Promoters). Sistem otomatis menghitung skor NPS (-100 s.d. +100).',
                'formula'         => 'NPS = %Promoters (9–10) − %Detractors (0–6), rentang -100 s.d. +100. Indeks Individual (%) = (Skor / 10) × 100%.',
                'use_case'        => 'Survei rekomendasi program unggulan sekolah, evaluasi platform LMS Ilmuna Learn.',
                'options'         => array_map(function($n) {
                    $zona = $n >= 9 ? 'Promoter' : ($n >= 7 ? 'Passive' : 'Detractor');
                    return ['urutan' => $n + 1, 'kode' => (string)$n, 'label' => "{$n} ({$zona})", 'skor_pos' => $n, 'skor_neg' => (10 - $n)];
                }, range(0, 10)),
            ],

            'stapel' => [
                'key'             => 'stapel',
                'name'            => 'Skala Stapel (-5 s.d. +5 Tanpa Nol)',
                'short_name'      => 'Stapel (-5/+5)',
                'category'        => 'Interval (Unipolar)',
                'badge_color'     => '#9333EA',
                'input_mode'      => 'bipolar_scale',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => true,
                'min_score'       => -5,
                'max_score'       => 5,
                'default_left'    => '-5 (Sangat Tidak Menggambarkan)',
                'default_right'   => '+5 (Sangat Menggambarkan)',
                'description'     => 'Skala unipolar 10 titik (+5 s.d. -5 tanpa titik nol) untuk mengukur arah (positif/negatif) sekaligus intensitas penilaian terhadap satu kata sifat/atribut.',
                'formula'         => 'Skor Mentah berkisar -5 s.d. +5. Konversi Indeks (%) = ((Skor - (-5)) / 10) × 100% agar proporsional 0–100%.',
                'use_case'        => 'Evaluasi atribut layanan sekolah, kualitas modul ajar, gaya komunikasi guru.',
                'options'         => [
                    ['urutan' => 1,  'kode' => '-5', 'label' => '-5 (Sangat Negatif)', 'skor_pos' => -5, 'skor_neg' => 5],
                    ['urutan' => 2,  'kode' => '-4', 'label' => '-4',                  'skor_pos' => -4, 'skor_neg' => 4],
                    ['urutan' => 3,  'kode' => '-3', 'label' => '-3',                  'skor_pos' => -3, 'skor_neg' => 3],
                    ['urutan' => 4,  'kode' => '-2', 'label' => '-2',                  'skor_pos' => -2, 'skor_neg' => 2],
                    ['urutan' => 5,  'kode' => '-1', 'label' => '-1 (Agak Negatif)',   'skor_pos' => -1, 'skor_neg' => 1],
                    ['urutan' => 6,  'kode' => '+1', 'label' => '+1 (Agak Positif)',   'skor_pos' => 1,  'skor_neg' => -1],
                    ['urutan' => 7,  'kode' => '+2', 'label' => '+2',                  'skor_pos' => 2,  'skor_neg' => -2],
                    ['urutan' => 8,  'kode' => '+3', 'label' => '+3',                  'skor_pos' => 3,  'skor_neg' => -3],
                    ['urutan' => 9,  'kode' => '+4', 'label' => '+4',                  'skor_pos' => 4,  'skor_neg' => -4],
                    ['urutan' => 10, 'kode' => '+5', 'label' => '+5 (Sangat Positif)', 'skor_pos' => 5,  'skor_neg' => -5],
                ],
            ],

            'thurstone' => [
                'key'             => 'thurstone',
                'name'            => 'Skala Thurstone (Equal-Appearing Intervals 1–11)',
                'short_name'      => 'Thurstone (1–11)',
                'category'        => 'Interval (Bobot Ahli)',
                'badge_color'     => '#4F46E5',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> false,
                'has_bipolar'     => false,
                'min_score'       => 0,
                'max_score'       => 11,
                'default_left'    => 'Tidak Setuju (0)',
                'default_right'   => 'Setuju (Nilai Skala Ahli)',
                'description'     => 'Setiap pernyataan memiliki bobot nilai skala ahli (1.0–11.0 pada kolom Bobot Item). Responden memilih Setuju atau Tidak Setuju; skor responden adalah rata-rata/median nilai skala item yang disetujui.',
                'formula'         => 'Skor Thurstone = Rata-rata Nilai Skala (bobot_item 1–11) dari pernyataan yang dipilih "Setuju". Indeks (%) = (Rata-rata Skala / 11) × 100%.',
                'use_case'        => 'Pengukuran sikap sosial/keagamaan, moderasi beragama, penelitian sikap berbasis panel pakar.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'SETUJU', 'label' => 'Setuju dengan pernyataan ini',       'skor_pos' => 1, 'skor_neg' => 0],
                    ['urutan' => 2, 'kode' => 'TDK',    'label' => 'Tidak Setuju dengan pernyataan ini', 'skor_pos' => 0, 'skor_neg' => 1],
                ],
            ],

            'bogardus' => [
                'key'             => 'bogardus',
                'name'            => 'Skala Jarak Sosial Bogardus (Kumulatif 1–7)',
                'short_name'      => 'Bogardus (1–7)',
                'category'        => 'Ordinal Kumulatif',
                'badge_color'     => '#0F766E',
                'input_mode'      => 'single_choice',
                'scorable'        => true,
                'supports_reverse'=> true,
                'has_bipolar'     => false,
                'min_score'       => 1,
                'max_score'       => 7,
                'default_left'    => 'Jarak Sosial Jauh (1)',
                'default_right'   => 'Penerimaan Sangat Dekat (7)',
                'description'     => 'Mengukur tingkat penerimaan sosial, toleransi, dan kedekatan interaksi antar individu/kelompok dalam 7 level kumulatif (dapat dikustomisasi untuk konteks sekolah & moderasi beragama).',
                'formula'         => 'Skor 7 (Penerimaan Tertinggi/Sangat Dekat) hingga 1 (Menolak/Sangat Jauh). Indeks Penerimaan (%) = (Total Skor / (Jumlah Butir × 7)) × 100%.',
                'use_case'        => 'Survei iklim inklusivitas kelas, toleransi antar siswa, program anti-perundungan & moderasi beragama.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'B7', 'label' => '7 — Sangat dekat / sahabat karib & kerja kelompok inti',     'skor_pos' => 7, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => 'B6', 'label' => '6 — Teman dekat dalam kegiatan belajar & organisasi',         'skor_pos' => 6, 'skor_neg' => 2],
                    ['urutan' => 3, 'kode' => 'B5', 'label' => '5 — Rekan satu kelas / satu proyek belajar bersama',          'skor_pos' => 5, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => 'B4', 'label' => '4 — Rekan satu sekolah yang saling menyapa dengan ramah',     'skor_pos' => 4, 'skor_neg' => 4],
                    ['urutan' => 5, 'kode' => 'B3', 'label' => '3 — Cukup mengenal sekadarnya tanpa interaksi rutin',         'skor_pos' => 3, 'skor_neg' => 5],
                    ['urutan' => 6, 'kode' => 'B2', 'label' => '2 — Kurang nyaman berinteraksi langsung',                     'skor_pos' => 2, 'skor_neg' => 6],
                    ['urutan' => 7, 'kode' => 'B1', 'label' => '1 — Menolak / menghindari interaksi sama sekali',             'skor_pos' => 1, 'skor_neg' => 7],
                ],
            ],

            'pilihan_ganda_tunggal' => [
                'key'             => 'pilihan_ganda_tunggal',
                'name'            => 'Skala Nominal / Pilihan Tunggal (Kategorikal)',
                'short_name'      => 'Pilihan Tunggal',
                'category'        => 'Nominal',
                'badge_color'     => '#475569',
                'input_mode'      => 'single_choice',
                'scorable'        => false,
                'supports_reverse'=> false,
                'has_bipolar'     => false,
                'min_score'       => 0,
                'max_score'       => 0,
                'default_left'    => '',
                'default_right'   => '',
                'description'     => 'Pertanyaan kategorikal memilih satu jawaban (gaya belajar Visual/Auditori/Kinestetik, perangkat belajar, minat ekskul, demografi). Dianalisis sebagai distribusi frekuensi & persentase.',
                'formula'         => 'Analisis Distribusi Frekuensi: % Opsi = (Jumlah Pemilih Opsi / Total Responden) × 100%. (Jika opsi diberi nilai skor > 0, otomatis ikut terhitung).',
                'use_case'        => 'Pemetaan gaya belajar (VAK), profil perangkat siswa, preferensi jadwal/metode belajar.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'A', 'label' => 'Pilihan A (Silakan ubah sesuai kebutuhan)', 'skor_pos' => 0, 'skor_neg' => 0],
                    ['urutan' => 2, 'kode' => 'B', 'label' => 'Pilihan B (Silakan ubah sesuai kebutuhan)', 'skor_pos' => 0, 'skor_neg' => 0],
                    ['urutan' => 3, 'kode' => 'C', 'label' => 'Pilihan C (Silakan ubah sesuai kebutuhan)', 'skor_pos' => 0, 'skor_neg' => 0],
                    ['urutan' => 4, 'kode' => 'D', 'label' => 'Pilihan D (Silakan ubah sesuai kebutuhan)', 'skor_pos' => 0, 'skor_neg' => 0],
                ],
            ],

            'checkbox_multi' => [
                'key'             => 'checkbox_multi',
                'name'            => 'Skala Multi-Pilih / Checklist (Multiple Response)',
                'short_name'      => 'Multi-Pilih',
                'category'        => 'Nominal (Multi)',
                'badge_color'     => '#0369A1',
                'input_mode'      => 'multi_select',
                'scorable'        => false,
                'supports_reverse'=> false,
                'has_bipolar'     => false,
                'min_score'       => 0,
                'max_score'       => 0,
                'default_left'    => '',
                'default_right'   => '',
                'description'     => 'Responden dapat mencentang lebih dari satu pilihan jawaban yang relevan (mis. kendala belajar, media yang disukai, sumber belajar yang digunakan).',
                'formula'         => 'Analisis Multiple Response: Persentase per opsi dihitung terhadap total responden (% of Cases) dan total pilihan (% of Responses).',
                'use_case'        => 'Identifikasi hambatan belajar, daftar topik yang ingin diperdalam, fitur LMS favorit.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'A', 'label' => 'Opsi 1 (Dapat dipilih lebih dari satu)', 'skor_pos' => 1, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => 'B', 'label' => 'Opsi 2 (Dapat dipilih lebih dari satu)', 'skor_pos' => 1, 'skor_neg' => 1],
                    ['urutan' => 3, 'kode' => 'C', 'label' => 'Opsi 3 (Dapat dipilih lebih dari satu)', 'skor_pos' => 1, 'skor_neg' => 1],
                    ['urutan' => 4, 'kode' => 'D', 'label' => 'Opsi 4 (Dapat dipilih lebih dari satu)', 'skor_pos' => 1, 'skor_neg' => 1],
                ],
            ],

            'ranking_prioritas' => [
                'key'             => 'ranking_prioritas',
                'name'            => 'Skala Ordinal Ranking / Urutan Prioritas (Borda)',
                'short_name'      => 'Ranking Prioritas',
                'category'        => 'Ordinal (Ranking)',
                'badge_color'     => '#C2410C',
                'input_mode'      => 'ranking',
                'scorable'        => false,
                'supports_reverse'=> false,
                'has_bipolar'     => false,
                'min_score'       => 1,
                'max_score'       => 5,
                'default_left'    => 'Prioritas 1 (Tertinggi)',
                'default_right'   => 'Prioritas Terakhir',
                'description'     => 'Responden mengurutkan item dari prioritas #1 (paling utama) hingga terakhir. Sistem otomatis menghitung Skor Borda dan Rata-rata Peringkat per kelas.',
                'formula'         => 'Skor Borda per opsi = Σ (N - Peringkat + 1). Opsi dengan Skor Borda tertinggi & Rata-rata Peringkat terkecil adalah prioritas utama kelas.',
                'use_case'        => 'Penentuan urutan metode belajar favorit, prioritas program kegiatan OSIS/Rohis, urutan kesulitan materi.',
                'options'         => [
                    ['urutan' => 1, 'kode' => 'R1', 'label' => 'Item Prioritas A', 'skor_pos' => 4, 'skor_neg' => 1],
                    ['urutan' => 2, 'kode' => 'R2', 'label' => 'Item Prioritas B', 'skor_pos' => 3, 'skor_neg' => 2],
                    ['urutan' => 3, 'kode' => 'R3', 'label' => 'Item Prioritas C', 'skor_pos' => 2, 'skor_neg' => 3],
                    ['urutan' => 4, 'kode' => 'R4', 'label' => 'Item Prioritas D', 'skor_pos' => 1, 'skor_neg' => 4],
                ],
            ],

            'isian_terbuka' => [
                'key'             => 'isian_terbuka',
                'name'            => 'Pertanyaan Terbuka / Kualitatif (Saran & Refleksi)',
                'short_name'      => 'Isian Terbuka',
                'category'        => 'Kualitatif / Teks',
                'badge_color'     => '#64748B',
                'input_mode'      => 'text',
                'scorable'        => false,
                'supports_reverse'=> false,
                'has_bipolar'     => false,
                'min_score'       => 0,
                'max_score'       => 0,
                'default_left'    => '',
                'default_right'   => '',
                'description'     => 'Kolom teks bebas untuk menampung kritik, saran, harapan, atau refleksi mendalam dari peserta didik secara kualitatif (tidak memengaruhi pembagi skor numerik).',
                'formula'         => 'Analisis Kualitatif / Tematik: Seluruh tanggapan teks dikumpulkan per kelas dan diekspor pada lembar khusus Excel.',
                'use_case'        => 'Saran perbaikan KBM, aspirasi siswa, refleksi pembelajaran harian/semester.',
                'options'         => [],
            ],
        ];
    }
}

if (!function_exists('getKuesionerScaleByKey')) {
    function getKuesionerScaleByKey($key) {
        $catalog = getKuesionerScaleCatalog();
        $k = normalizeKuesionerScaleKey($key);
        return $catalog[$k] ?? $catalog['likert_5'];
    }
}

if (!function_exists('normalizeKuesionerScaleKey')) {
    /**
     * Normalisasi fleksibel nama/alias skala (baik dari UI, DOCX, maupun Excel)
     * menjadi key skala standar dari katalog 19 skala.
     */
    function normalizeKuesionerScaleKey($raw) {
        $catalog = getKuesionerScaleCatalog();
        $clean = strtolower(trim((string)$raw));
        if (isset($catalog[$clean])) {
            return $clean;
        }
        $norm = preg_replace('/[^a-z0-9]+/', '_', $clean);
        $norm = trim($norm, '_');
        if (isset($catalog[$norm])) {
            return $norm;
        }

        // Alias cerdas (Indonesia & Inggris)
        if (strpos($clean, 'likert') !== false && strpos($clean, '7') !== false) return 'likert_7';
        if (strpos($clean, 'likert') !== false && strpos($clean, '4') !== false && strpos($clean, 'frek') !== false) return 'likert_frekuensi_4';
        if (strpos($clean, 'frek') !== false && strpos($clean, '4') !== false) return 'likert_frekuensi_4';
        if (strpos($clean, 'frek') !== false || strpos($clean, 'intensitas') !== false || strpos($clean, 'kebiasaan') !== false) return 'likert_frekuensi_5';
        if (strpos($clean, 'puas') !== false || strpos($clean, 'csat') !== false) return 'likert_kepuasan_5';
        if (strpos($clean, 'penting') !== false || strpos($clean, 'importance') !== false || strpos($clean, 'ipa') !== false) return 'likert_kepentingan_5';
        if (strpos($clean, 'likert') !== false && strpos($clean, '4') !== false) return 'likert_4';
        if (strpos($clean, 'forced') !== false) return 'likert_4';
        if (strpos($clean, 'likert') !== false) return 'likert_5';
        if (strpos($clean, 'guttman') !== false || strpos($clean, 'dikotomi') !== false || strpos($clean, 'ya/tidak') !== false || strpos($clean, 'ya tidak') !== false) return 'guttman';
        if ((strpos($clean, 'semantic') !== false || strpos($clean, 'semantik') !== false || strpos($clean, 'osgood') !== false || strpos($clean, 'bipolar') !== false) && strpos($clean, '5') !== false) return 'semantic_differential_5';
        if (strpos($clean, 'semantic') !== false || strpos($clean, 'semantik') !== false || strpos($clean, 'osgood') !== false || strpos($clean, 'bipolar') !== false) return 'semantic_differential_7';
        if (strpos($clean, 'nps') !== false || strpos($clean, 'promoter') !== false) return 'nps_0_10';
        if (strpos($clean, 'rating') !== false || strpos($clean, 'numerik') !== false || strpos($clean, '1-10') !== false || strpos($clean, '1–10') !== false) return 'rating_scale_10';
        if (strpos($clean, 'stapel') !== false) return 'stapel';
        if (strpos($clean, 'thurstone') !== false) return 'thurstone';
        if (strpos($clean, 'bogardus') !== false || strpos($clean, 'jarak sosial') !== false) return 'bogardus';
        if (strpos($clean, 'checkbox') !== false || strpos($clean, 'multi') !== false || strpos($clean, 'checklist') !== false) return 'checkbox_multi';
        if (strpos($clean, 'rank') !== false || strpos($clean, 'urut') !== false || strpos($clean, 'prioritas') !== false || strpos($clean, 'borda') !== false) return 'ranking_prioritas';
        if (strpos($clean, 'nominal') !== false || strpos($clean, 'pilihan') !== false || strpos($clean, 'kategori') !== false) return 'pilihan_ganda_tunggal';
        if (strpos($clean, 'terbuka') !== false || strpos($clean, 'isian') !== false || strpos($clean, 'esai') !== false || strpos($clean, 'essay') !== false || strpos($clean, 'kualitatif') !== false || strpos($clean, 'saran') !== false) return 'isian_terbuka';

        return 'likert_5';
    }
}

if (!function_exists('getDefaultInterpretationBands')) {
    /**
     * Pedoman Rentang Interpretasi Skor Standar (Indeks 0–100%)
     * Mengacu pada standar klasifikasi Sugiyono / Arikunto / Riduwan (5 tingkat & 4 tingkat).
     */
    function getDefaultInterpretationBands($preset = '5_level') {
        if ($preset === '4_level') {
            return [
                ['min' => 76, 'max' => 100, 'label' => 'Sangat Baik / Sangat Tinggi', 'warna' => '#059669', 'deskripsi' => 'Capaian sangat optimal, pertahankan dan jadikan praktik baik (best practice).'],
                ['min' => 51, 'max' => 75.99, 'label' => 'Baik / Tinggi', 'warna' => '#0D7A87', 'deskripsi' => 'Capaian sudah baik dan memenuhi harapan, masih dapat ditingkatkan pada beberapa aspek.'],
                ['min' => 26, 'max' => 50.99, 'label' => 'Kurang Baik / Rendah', 'warna' => '#D97706', 'deskripsi' => 'Perlu evaluasi dan perbaikan terarah pada indikator yang memperoleh skor rendah.'],
                ['min' => 0,  'max' => 25.99, 'label' => 'Sangat Kurang / Sangat Rendah', 'warna' => '#DC2626', 'deskripsi' => 'Memerlukan intervensi segera, pendampingan khusus, dan tindak lanjut menyeluruh.'],
            ];
        }
        if ($preset === 'kepuasan') {
            return [
                ['min' => 81, 'max' => 100, 'label' => 'Sangat Puas (Istimewa)', 'warna' => '#059669', 'deskripsi' => 'Tingkat kepuasan responden sangat tinggi terhadap layanan/pembelajaran.'],
                ['min' => 61, 'max' => 80.99, 'label' => 'Puas (Baik)', 'warna' => '#0D7A87', 'deskripsi' => 'Responden merasa puas; optimalkan detail kualitas untuk mencapai kategori Sangat Puas.'],
                ['min' => 41, 'max' => 60.99, 'label' => 'Cukup Puas', 'warna' => '#D97706', 'deskripsi' => 'Kepuasan berada pada level moderat; identifikasi faktor penghambat utama.'],
                ['min' => 21, 'max' => 40.99, 'label' => 'Tidak Puas', 'warna' => '#EA580C', 'deskripsi' => 'Mayoritas indikator belum memenuhi ekspektasi siswa, perlu perbaikan prioritas.'],
                ['min' => 0,  'max' => 20.99, 'label' => 'Sangat Tidak Puas', 'warna' => '#DC2626', 'deskripsi' => 'Tingkat ketidakpuasan kritis; wajib dilakukan evaluasi menyeluruh dan aksi korektif.'],
            ];
        }
        // Default: 5 Kategori Standar (Riduwan / Arikunto / Sugiyono)
        return [
            ['min' => 81, 'max' => 100, 'label' => 'Sangat Baik / Sangat Tinggi', 'warna' => '#059669', 'deskripsi' => 'Skor berada pada kategori sangat tinggi / sangat positif. Pertahankan konsistensi program.'],
            ['min' => 61, 'max' => 80.99, 'label' => 'Baik / Tinggi', 'warna' => '#0D7A87', 'deskripsi' => 'Skor berada pada kategori baik / positif. Lakukan penguatan pada aspek yang masih di bawah rata-rata.'],
            ['min' => 41, 'max' => 60.99, 'label' => 'Cukup / Sedang', 'warna' => '#D97706', 'deskripsi' => 'Skor berada pada kategori cukup / moderat. Diperlukan perbaikan strategi dan pendampingan.'],
            ['min' => 21, 'max' => 40.99, 'label' => 'Kurang / Rendah', 'warna' => '#EA580C', 'deskripsi' => 'Skor berada pada kategori rendah. Perlu evaluasi mendalam dan rencana tindak lanjut segera.'],
            ['min' => 0,  'max' => 20.99, 'label' => 'Sangat Kurang / Sangat Rendah', 'warna' => '#DC2626', 'deskripsi' => 'Skor berada pada kategori sangat rendah. Membutuhkan intervensi prioritas dari guru/sekolah.'],
        ];
    }
}

if (!function_exists('resolveKuesionerInterpretation')) {
    /**
     * Menentukan kategori interpretasi berdasarkan persentase skor (0–100)
     * dan panduan skor kustom (jika ada) atau default 5 tingkat.
     */
    function resolveKuesionerInterpretation($percent, $customBandsJson = null) {
        $p = max(0.0, min(100.0, (float)$percent));
        $bands = null;
        if (!empty($customBandsJson)) {
            $decoded = is_array($customBandsJson) ? $customBandsJson : json_decode((string)$customBandsJson, true);
            if (is_array($decoded) && count($decoded) > 0) {
                $bands = $decoded;
            }
        }
        if (!$bands) {
            $bands = getDefaultInterpretationBands('5_level');
        }

        // Urutkan dari batas min tertinggi agar matching presisi
        usort($bands, function($a, $b) {
            return (float)($b['min'] ?? 0) <=> (float)($a['min'] ?? 0);
        });

        foreach ($bands as $b) {
            $min = (float)($b['min'] ?? 0);
            $max = (float)($b['max'] ?? 100);
            if ($p >= $min && $p <= ($max + 0.01)) {
                return [
                    'label'     => (string)($b['label'] ?? 'Cukup'),
                    'warna'     => (string)($b['warna'] ?? '#0D7A87'),
                    'deskripsi' => (string)($b['deskripsi'] ?? ''),
                ];
            }
        }

        $last = end($bands);
        return [
            'label'     => (string)($last['label'] ?? 'Cukup'),
            'warna'     => (string)($last['warna'] ?? '#64748B'),
            'deskripsi' => (string)($last['deskripsi'] ?? ''),
        ];
    }
}

if (!function_exists('buildOptionsForKuesionerItem')) {
    /**
     * Menghasilkan array opsi standar siap simpan untuk sebuah item kuesioner
     * berdasarkan tipe skala, arah pernyataan (Favorable/Unfavorable), dan bobot (Thurstone).
     */
    function buildOptionsForKuesionerItem($scaleKey, $arah = 'Favorable', $bobotItem = 1.0, array $customOptions = []) {
        $scale = getKuesionerScaleByKey($scaleKey);
        $isUnfavorable = (strtolower(trim((string)$arah)) === 'unfavorable' || strtolower(trim((string)$arah)) === 'negatif');

        // Jika pengguna menyediakan opsi kustom eksplisit
        if (!empty($customOptions)) {
            $built = [];
            $idx = 1;
            foreach ($customOptions as $co) {
                if (is_string($co)) {
                    $label = trim($co);
                    if ($label === '') continue;
                    $kode = chr(64 + min(26, $idx));
                    $skor = ($scale['scorable'] ?? false) ? $idx : 0;
                    $built[] = [
                        'urutan'     => $idx,
                        'kode_opsi'  => $kode,
                        'label_opsi' => $label,
                        'nilai_skor' => (float)$skor,
                        'keterangan' => null,
                    ];
                } elseif (is_array($co)) {
                    $label = trim((string)($co['label_opsi'] ?? $co['label'] ?? ''));
                    if ($label === '') continue;
                    $kode = trim((string)($co['kode_opsi'] ?? $co['kode'] ?? chr(64 + min(26, $idx))));
                    $skor = isset($co['nilai_skor']) ? (float)$co['nilai_skor'] : (float)($co['skor'] ?? 0);
                    $built[] = [
                        'urutan'     => (int)($co['urutan'] ?? $idx),
                        'kode_opsi'  => substr($kode, 0, 20),
                        'label_opsi' => $label,
                        'nilai_skor' => $skor,
                        'keterangan' => $co['keterangan'] ?? null,
                    ];
                }
                $idx++;
            }
            if (!empty($built)) {
                return $built;
            }
        }

        // Opsi bawaan skala
        $built = [];
        foreach ($scale['options'] as $opt) {
            $skor = ($isUnfavorable && !empty($scale['supports_reverse'])) ? (float)$opt['skor_neg'] : (float)$opt['skor_pos'];

            // Khusus Skala Thurstone: "Setuju" bernilai bobot skala ahli (1.0 - 11.0), "Tidak Setuju" = 0
            if ($scale['key'] === 'thurstone') {
                $valAhli = max(1.0, min(11.0, (float)$bobotItem));
                $skor = ($opt['kode'] === 'SETUJU') ? $valAhli : 0.0;
            }

            $built[] = [
                'urutan'     => (int)$opt['urutan'],
                'kode_opsi'  => (string)$opt['kode'],
                'label_opsi' => (string)$opt['label'],
                'nilai_skor' => $skor,
                'keterangan' => null,
            ];
        }
        return $built;
    }
}

if (!function_exists('getKuesionerPresetBlueprints')) {
    /**
     * Daftar 4 Paket Template Instrumen Siap Pakai (1-Klik Buat Kuesioner Lengkap Per Kelas)
     * agar guru/admin bisa langsung mencoba atau mengadaptasi kuesioner & survei sekolah.
     */
    function getKuesionerPresetBlueprints() {
        return [
            'kepuasan_pembelajaran_pai' => [
                'key'             => 'kepuasan_pembelajaran_pai',
                'jenis_instrumen' => 'Survey',
                'judul'           => 'Survei Kepuasan & Efektivitas Pembelajaran PAI',
                'skala_default'   => 'likert_kepuasan_5',
                'tujuan'          => 'Mengukur tingkat kepuasan peserta didik terhadap kualitas pengajaran, media digital, interaksi kelas, dan rekomendasi pembelajaran (gabungan CSAT, Likert, Semantic Differential, NPS, & Saran).',
                'petunjuk'        => 'Jawablah setiap pernyataan dengan jujur sesuai pengalaman belajar Anda di kelas. Tidak ada jawaban benar atau salah; tanggapan Anda digunakan untuk meningkatkan mutu pembelajaran.',
                'items'           => [
                    ['aspek' => 'Kualitas Pengajaran', 'kode' => 'KP-01', 'skala' => 'likert_kepuasan_5', 'arah' => 'Favorable', 'teks' => 'Kejelasan guru dalam menjelaskan materi Pendidikan Agama Islam dan mengaitkannya dengan kehidupan sehari-hari.'],
                    ['aspek' => 'Kualitas Pengajaran', 'kode' => 'KP-02', 'skala' => 'likert_kepuasan_5', 'arah' => 'Favorable', 'teks' => 'Ketepatan waktu guru dalam memulai, mengelola diskusi, dan menutup kegiatan pembelajaran di kelas.'],
                    ['aspek' => 'Media & Platform LMS', 'kode' => 'ML-01', 'skala' => 'likert_5', 'arah' => 'Favorable', 'teks' => 'Modul digital, video pembelajaran, dan fitur LMS Ilmuna Learn memudahkan saya memahami materi pelajaran.'],
                    ['aspek' => 'Media & Platform LMS', 'kode' => 'ML-02', 'skala' => 'likert_5', 'arah' => 'Unfavorable', 'teks' => 'Saya sering merasa kebingungan saat mengakses materi atau mengumpulkan tugas pada sistem pembelajaran digital.'],
                    ['aspek' => 'Suasana Kelas', 'kode' => 'SK-01', 'skala' => 'semantic_differential_7', 'arah' => 'Favorable', 'teks' => 'Bagaimana kesan umum Anda terhadap suasana pembelajaran di kelas selama semester ini?', 'kiri' => 'Membosankan & Kaku', 'kanan' => 'Menyenangkan & Interaktif'],
                    ['aspek' => 'Penilaian Keseluruhan', 'kode' => 'PK-01', 'skala' => 'rating_scale_10', 'arah' => 'Favorable', 'teks' => 'Berikan penilaian angka 1 sampai 10 untuk kualitas pembelajaran di kelas secara keseluruhan.', 'kiri' => '1 — Sangat Kurang', 'kanan' => '10 — Sangat Istimewa'],
                    ['aspek' => 'Rekomendasi (NPS)', 'kode' => 'NPS-01', 'skala' => 'nps_0_10', 'arah' => 'Favorable', 'teks' => 'Seberapa besar kemungkinan Anda merekomendasikan metode pembelajaran digital kelas ini kepada teman atau kelas lain?', 'kiri' => '0 — Tidak Merekomendasikan', 'kanan' => '10 — Sangat Merekomendasikan'],
                    ['aspek' => 'Masukan Kualitatif', 'kode' => 'SR-01', 'skala' => 'isian_terbuka', 'arah' => 'Netral', 'teks' => 'Tuliskan saran, harapan, atau ide kegiatan belajar yang paling Anda inginkan pada pertemuan berikutnya:'],
                ],
            ],

            'angket_motivasi_belajar' => [
                'key'             => 'angket_motivasi_belajar',
                'jenis_instrumen' => 'Angket',
                'judul'           => 'Angket Motivasi & Kemandirian Belajar Siswa',
                'skala_default'   => 'likert_4',
                'tujuan'          => 'Memetakan motivasi intrinsik, ekstrinsik, dan kebiasaan belajar mandiri siswa per kelas menggunakan Skala Likert 4 Poin (Forced-Choice) dengan item Favorable & Unfavorable seimbang.',
                'petunjuk'        => 'Pilihlah salah satu dari 4 pilihan (Sangat Setuju, Setuju, Tidak Setuju, Sangat Tidak Setuju) yang paling menggambarkan diri Anda saat ini.',
                'items'           => [
                    ['aspek' => 'Motivasi Intrinsik', 'kode' => 'MI-01', 'skala' => 'likert_4', 'arah' => 'Favorable', 'teks' => 'Saya merasa tertantang dan bersemangat saat mempelajari topik baru meskipun materinya cukup kompleks.'],
                    ['aspek' => 'Motivasi Intrinsik', 'kode' => 'MI-02', 'skala' => 'likert_4', 'arah' => 'Unfavorable', 'teks' => 'Saya hanya belajar apabila ada ulangan atau paksaan dari guru dan orang tua.'],
                    ['aspek' => 'Kemandirian Belajar', 'kode' => 'KB-01', 'skala' => 'likert_4', 'arah' => 'Favorable', 'teks' => 'Saya mencari referensi tambahan dari buku atau sumber digital ketika menemui kesulitan memahami pelajaran.'],
                    ['aspek' => 'Kemandirian Belajar', 'kode' => 'KB-02', 'skala' => 'likert_4', 'arah' => 'Unfavorable', 'teks' => 'Saya mudah menyerah ketika menemukan soal latihan yang tidak langsung saya ketahui jawabannya.'],
                    ['aspek' => 'Kebiasaan Belajar', 'kode' => 'HB-01', 'skala' => 'likert_frekuensi_5', 'arah' => 'Favorable', 'teks' => 'Seberapa sering Anda mengulang kembali catatan materi pelajaran di rumah sebelum tidur atau sebelum jam pelajaran berikutnya?'],
                    ['aspek' => 'Gaya Belajar', 'kode' => 'GB-01', 'skala' => 'pilihan_ganda_tunggal', 'arah' => 'Netral', 'teks' => 'Metode penyampaian materi mana yang paling cepat membantu Anda memahami pelajaran?', 'opsi' => ['Visual (Infografis, Slide, Video, Diagram)', 'Auditori (Penjelasan Lisan, Diskusi, Podcast/Audio)', 'Kinestetik (Praktik Langsung, Proyek, Simulasi)', 'Membaca & Menulis (Ringkasan Teks, Modul Bacaan)']],
                    ['aspek' => 'Kendala Belajar', 'kode' => 'KN-01', 'skala' => 'checkbox_multi', 'arah' => 'Netral', 'teks' => 'Kendala apa saja yang pernah Anda alami saat belajar mandiri? (Boleh pilih lebih dari satu)', 'opsi' => ['Sulit mengatur waktu belajar di rumah', 'Koneksi internet / perangkat terbatas', 'Terganggu notifikasi media sosial / game', 'Materi terasa terlalu cepat dibahas', 'Kurang percaya diri bertanya di kelas']],
                ],
            ],

            'kuesioner_karakter_moderasi' => [
                'key'             => 'kuesioner_karakter_moderasi',
                'jenis_instrumen' => 'Kuesioner',
                'judul'           => 'Kuesioner Karakter Ibadah, Toleransi & Iklim Kelas (Profil Lulusan)',
                'skala_default'   => 'likert_frekuensi_4',
                'tujuan'          => 'Evaluasi komprehensif pembiasaan karakter, kedisiplinan ibadah, penerimaan sosial (Bogardus), dan sikap moderasi (Guttman & Stapel) per kelas.',
                'petunjuk'        => 'Isilah kuesioner ini dengan jujur sebagai bahan refleksi bersama untuk membangun budaya kelas yang inklusif, santun, dan berakhlak mulia.',
                'items'           => [
                    ['aspek' => 'Pembiasaan Ibadah', 'kode' => 'IB-01', 'skala' => 'likert_frekuensi_4', 'arah' => 'Favorable', 'teks' => 'Saya melaksanakan salat fardu lima waktu tepat pada waktunya baik di sekolah maupun di rumah.'],
                    ['aspek' => 'Pembiasaan Ibadah', 'kode' => 'IB-02', 'skala' => 'likert_frekuensi_4', 'arah' => 'Favorable', 'teks' => 'Saya membaca Al-Qur\'an (tadarus) dan berdoa sebelum memulai aktivitas belajar.'],
                    ['aspek' => 'Kepatuhan & Kejujuran', 'kode' => 'KJ-01', 'skala' => 'guttman', 'arah' => 'Favorable', 'teks' => 'Apakah Anda mengerjakan setiap tugas dan asesmen secara jujur tanpa menyontek pekerjaan teman?'],
                    ['aspek' => 'Kepatuhan & Kejujuran', 'kode' => 'KJ-02', 'skala' => 'guttman', 'arah' => 'Unfavorable', 'teks' => 'Pernahkah Anda menyaksikan atau terlibat dalam perilaku mengejek/merundung teman di kelas selama bulan ini?'],
                    ['aspek' => 'Penerimaan Sosial (Bogardus)', 'kode' => 'BG-01', 'skala' => 'bogardus', 'arah' => 'Favorable', 'teks' => 'Sejauh mana tingkat kedekatan interaksi sosial yang nyaman bagi Anda dengan teman sekelas yang berbeda latar belakang daerah/kebiasaan?'],
                    ['aspek' => 'Atribut Iklim Kelas (Stapel)', 'kode' => 'ST-01', 'skala' => 'stapel', 'arah' => 'Favorable', 'teks' => 'Seberapa tepat kata sifat "SALING MENGHARGAI & RAMAH" menggambarkan suasana pergaulan di kelas Anda saat ini?', 'kiri' => '-5 (Sangat Tidak Menggambarkan)', 'kanan' => '+5 (Sangat Menggambarkan)'],
                    ['aspek' => 'Prioritas Kegiatan Kelas', 'kode' => 'RK-01', 'skala' => 'ranking_prioritas', 'arah' => 'Netral', 'teks' => 'Urutkan kegiatan pembinaan karakter kelas berikut dari yang paling Anda prioritaskan (#1) hingga terakhir:', 'opsi' => ['Tadarus & Kajian Pagi Bersama', 'Bakti Sosial & Peduli Lingkungan', 'Diskusi Kelompok & Peer-Tutoring', 'Kompetisi Karya Kreatif Islami']],
                ],
            ],

            'demo_semua_skala_lengkap' => [
                'key'             => 'demo_semua_skala_lengkap',
                'jenis_instrumen' => 'Kuesioner',
                'judul'           => 'Instrumen Uji Lengkap Seluruh Jenis Skala (Master Multi-Skala)',
                'skala_default'   => 'likert_5',
                'tujuan'          => 'Instrumen demonstrasi & acuan yang mencakup contoh butir dari seluruh kelompok skala psikometrik dan survei modern.',
                'petunjuk'        => 'Instrumen ini menampilkan beragam format skala pengukuran (Likert 4/5/7, Frekuensi, Kepuasan, Kepentingan, Guttman, Semantic Differential, Rating 1–10, NPS, Stapel, Thurstone, Bogardus, Nominal, Checkbox, Ranking, dan Isian Terbuka).',
                'items'           => [
                    ['aspek' => '1. Skala Likert 5', 'kode' => 'S-01', 'skala' => 'likert_5', 'arah' => 'Favorable', 'teks' => 'Pembelajaran berbasis digital membuat saya lebih aktif berpartisipasi selama jam pelajaran.'],
                    ['aspek' => '2. Likert 4 (Forced)', 'kode' => 'S-02', 'skala' => 'likert_4', 'arah' => 'Unfavorable', 'teks' => 'Penggunaan perangkat teknologi di kelas justru memecah konsentrasi belajar saya.'],
                    ['aspek' => '3. Likert 7 Presisi', 'kode' => 'S-03', 'skala' => 'likert_7', 'arah' => 'Favorable', 'teks' => 'Umpan balik yang diberikan guru membantu saya mengetahui kelemahan dan kekuatan belajar saya secara spesifik.'],
                    ['aspek' => '4. Frekuensi', 'kode' => 'S-04', 'skala' => 'likert_frekuensi_5', 'arah' => 'Favorable', 'teks' => 'Seberapa sering Anda berdiskusi dengan teman sekelas untuk memecahkan soal atau proyek kelompok?'],
                    ['aspek' => '5. Kepuasan (CSAT)', 'kode' => 'S-05', 'skala' => 'likert_kepuasan_5', 'arah' => 'Favorable', 'teks' => 'Tingkat kepuasan Anda terhadap kemudahan penggunaan aplikasi Ilmuna Learn & Exam Browser.'],
                    ['aspek' => '6. Kepentingan (IPA)', 'kode' => 'S-06', 'skala' => 'likert_kepentingan_5', 'arah' => 'Favorable', 'teks' => 'Seberapa penting menurut Anda ketersediaan rangkuman materi dan video penjelasan sebelum ujian?'],
                    ['aspek' => '7. Guttman (Ya/Tidak)', 'kode' => 'S-07', 'skala' => 'guttman', 'arah' => 'Favorable', 'teks' => 'Apakah Anda memiliki akses perangkat (HP/Laptop) dan internet yang memadai untuk belajar digital?'],
                    ['aspek' => '8. Semantic Diff 7', 'kode' => 'S-08', 'skala' => 'semantic_differential_7', 'arah' => 'Favorable', 'teks' => 'Bagaimana penilaian Anda terhadap tampilan dan kejelasan antarmuka sistem ujian?', 'kiri' => 'Rumit & Membingungkan', 'kanan' => 'Sederhana & Sangat Jelas'],
                    ['aspek' => '9. Rating 1–10', 'kode' => 'S-09', 'skala' => 'rating_scale_10', 'arah' => 'Favorable', 'teks' => 'Berikan nilai 1 hingga 10 untuk kenyamanan fasilitas ruang kelas Anda saat ini.', 'kiri' => '1 — Sangat Tidak Nyaman', 'kanan' => '10 — Sangat Nyaman'],
                    ['aspek' => '10. NPS (0–10)', 'kode' => 'S-10', 'skala' => 'nps_0_10', 'arah' => 'Favorable', 'teks' => 'Seberapa besar kemungkinan Anda merekomendasikan sekolah dan sistem belajar ini kepada calon siswa baru?', 'kiri' => '0 — Sangat Tidak Mungkin', 'kanan' => '10 — Sangat Mungkin'],
                    ['aspek' => '11. Stapel (-5/+5)', 'kode' => 'S-11', 'skala' => 'stapel', 'arah' => 'Favorable', 'teks' => 'Seberapa akurat istilah "RESPONSIF & MEMBANTU" menggambarkan layanan bimbingan guru di kelas?', 'kiri' => '-5 (Sangat Tidak Tepat)', 'kanan' => '+5 (Sangat Tepat)'],
                    ['aspek' => '12. Thurstone (1–11)', 'kode' => 'S-12', 'skala' => 'thurstone', 'arah' => 'Favorable', 'bobot' => 9.5, 'teks' => 'Belajar kolaboratif lintas kemampuan mempercepat pemahaman seluruh anggota kelas. (Nilai Skala Ahli: 9.5)'],
                    ['aspek' => '13. Bogardus (1–7)', 'kode' => 'S-13', 'skala' => 'bogardus', 'arah' => 'Favorable', 'teks' => 'Tingkat kenyamanan Anda bekerja sama dengan seluruh teman kelas tanpa memandang perbedaan latar belakang.'],
                    ['aspek' => '14. Nominal Tunggal', 'kode' => 'S-14', 'skala' => 'pilihan_ganda_tunggal', 'arah' => 'Netral', 'teks' => 'Waktu belajar mandiri yang paling efektif bagi Anda adalah:', 'opsi' => ['Pagi Hari (Subuh / Sebelum Sekolah)', 'Siang Hari (Sepulang Sekolah)', 'Sore Hari', 'Malam Hari']],
                    ['aspek' => '15. Multi-Pilih', 'kode' => 'S-15', 'skala' => 'checkbox_multi', 'arah' => 'Netral', 'teks' => 'Media belajar apa saja yang paling sering Anda manfaatkan? (Pilih semua yang sesuai)', 'opsi' => ['Buku Paket / Modul PDF', 'Video Pembelajaran YouTube', 'Kuis Interaktif & CBT', 'Diskusi Tatap Muka / Kelompok']],
                    ['aspek' => '16. Ranking Prioritas', 'kode' => 'S-16', 'skala' => 'ranking_prioritas', 'arah' => 'Netral', 'teks' => 'Urutkan dukungan belajar berikut dari yang paling Anda butuhkan (#1) hingga terakhir:', 'opsi' => ['Contoh Soal & Pembahasan', 'Video Penjelasan Singkat', 'Sesi Konsultasi / Tanya Jawab', 'Proyek Praktik Lapangan']],
                    ['aspek' => '17. Isian Terbuka', 'kode' => 'S-17', 'skala' => 'isian_terbuka', 'arah' => 'Netral', 'teks' => 'Tuliskan masukan atau saran bebas Anda untuk peningkatan kualitas pembelajaran kelas:'],
                ],
            ],
        ];
    }
}
