<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — KATALOG PEDAGOGIS TERPADU (MODEL, SINTAKS & METODE PEMBELAJARAN)
 * ==============================================================================
 * Menyediakan auto-seeder idempotent untuk:
 *   - 30 Model Pembelajaran lengkap (Kurikulum Merdeka, Deep Learning, Kooperatif,
 *     Konstruktivisme/STEM, Karakter/Sosial, dan PAI Integratif)
 *   - Sintaks operasional tahap demi tahap lengkap (aktivitas guru & siswa)
 *   - 36 Metode Pembelajaran lengkap (langkah operasional, kelebihan, kekurangan, rekomendasi)
 *   - Auto-deduplikasi baris `sintaks_model_pembelajaran` ganda dari dump lama
 * ==============================================================================
 */

if (!function_exists('ilmuna_get_master_models_catalog')) {
    function ilmuna_get_master_models_catalog(): array {
        return [
            [
                'nama_model' => 'Problem Based Learning (PBL)',
                'slug'       => 'problem-based-learning',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Model pembelajaran berbasis pemecahan masalah kontekstual autentik dunia nyata untuk melatih berpikir kritis (HOTS), kolaborasi, dan kemandirian ilmiah.',
                'steps'      => [
                    [1, 'Orientasi Peserta Didik pada Masalah', 'Menjelaskan tujuan pembelajaran, menyajikan fenomena/kasus kontekstual melalui video/studi kasus nyata, dan memantik pertanyaan pemecahan masalah.', 'Menyimak paparan masalah, mencermati fenomena, mengidentifikasi akar permasalahan, dan merumuskan fokus persoalan yang akan dipecahkan.'],
                    [2, 'Mengorganisasikan Peserta Didik untuk Belajar', 'Membagi siswa ke dalam kelompok heterogen, menetapkan batasan tugas, dan memastikan setiap anggota memahami peran belajarnya.', 'Membentuk kelompok, membagi peran dan tanggung jawab anggota tim, serta menyusun rencana investigasi bersama.'],
                    [3, 'Membimbing Penyelidikan Individu dan Kelompok', 'Mendorong peserta didik mengumpulkan data empiris, membimbing pencarian literatur/kajian dalil, dan memantau jalannya diskusi tim.', 'Mengeksplorasi sumber belajar, mengumpulkan informasi, berdiskusi, dan menguji berbagai alternatif solusi pemecahan masalah.'],
                    [4, 'Mengembangkan dan Menyajikan Hasil Karya', 'Membimbing pembuatan laporan, infografis, poster, atau slide presentasi pemecahan masalah, serta mengatur giliran presentasi.', 'Menyusun laporan atau artefak karya penyelesaian masalah secara terstruktur dan mempresentasikannya di depan kelas dengan percaya diri.'],
                    [5, 'Menganalisis dan Mengevaluasi Proses Pemecahan Masalah', 'Memfasilitasi sesi tanya jawab, mengoreksi miskonsepsi, memberikan penguatan konsep ilmiah, dan merefleksi proses pembelajaran.', 'Menerima tanggapan dari kelompok lain, melakukan refleksi atas tahapan pemecahan masalah yang telah dilalui, dan menarik kesimpulan umum.'],
                ],
            ],
            [
                'nama_model' => 'Project Based Learning (PjBL)',
                'slug'       => 'project-based-learning',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Model pembelajaran berbasis proyek autentik: murid merancang, menjadwalkan, membuat, menguji, dan memamerkan produk karya nyata.',
                'steps'      => [
                    [1, 'Penentuan Pertanyaan Mendasar (Start with Essential Question)', 'Mengajukan pertanyaan pemantik kontekstual yang menginspirasi penciptaan karya/produk untuk menjawab permasalahan nyata.', 'Merespons pertanyaan pemantik, mengajukan ide solusi kreatif, dan menyepakati produk yang akan dikembangkan dalam proyek.'],
                    [2, 'Mendesain Perencanaan Proyek (Design a Plan)', 'Memfasilitasi perancangan desain produk, pemilihan alat/bahan, penentuan kriteria kualitas produk, dan pembagian tugas tim.', 'Merancang skema desain produk, menentukan spesifikasi bahan, dan membagi peran kerja dalam kelompok.'],
                    [3, 'Menyusun Jadwal Pembuatan (Create a Schedule)', 'Membimbing penetapan jadwal milestone pengerjaan, batas akhir tahapan, dan mekanisme pelaporan progres.', 'Menyepakati jadwal kerja proyek, timeline pembuatan langkah demi langkah, dan target penyelesaian tepat waktu.'],
                    [4, 'Memonitor Perkembangan Proyek (Monitor the Progress)', 'Memantau perkembangan pembuatan karya, memberikan bimbingan teknis saat murid mengalami kendala, dan mencatat rubrik proses.', 'Mengerjakan proyek sesuai jadwal, mendokumentasikan progres dalam lembar kerja proyek, dan berkonsultasi mengenai kendala tim.'],
                    [5, 'Menguji Hasil / Asesmen Produk (Assess the Outcome)', 'Melakukan asesmen ketercapaian standar kompetensi produk, menguji fungsionalitas dan kemanfaatan produk yang dihasilkan.', 'Memamerkan produk proyek, mendemonstrasikan cara kerja atau manfaat produk, dan menjelaskan proses pembuatannya.'],
                    [6, 'Mengevaluasi Pengalaman (Evaluate the Experience)', 'Mengarahkan refleksi kolektif mengenai hambatan, keberhasilan tim, dan potensi pengembangan produk lebih lanjut.', 'Mengungkapkan pengalaman berharga selama mengerjakan proyek, menerima masukan evaluatif, dan menyimpulkan perbaikan masa depan.'],
                ],
            ],
            [
                'nama_model' => 'Discovery Learning',
                'slug'       => 'discovery-learning',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Model pembelajaran penemuan induktif di mana peserta didik mengorganisasikan sendiri konsep melalui eksplorasi fenomena, hipotesis, dan pembuktian.',
                'steps'      => [
                    [1, 'Pemberian Rangsangan (Stimulation)', 'Menampilkan fenomena menarik, gambar, teks kontradiktif, atau studi kasus untuk memicu rasa ingin tahu dan pertanyaan.', 'Mengamati fenomena yang disajikan dan mencatat hal menarik atau pertanyaan yang muncul.'],
                    [2, 'Pernyataan / Identifikasi Masalah (Problem Statement)', 'Memberi kesempatan kepada peserta didik untuk merumuskan pertanyaan pokok dan hipotesis sementara.', 'Memilih pertanyaan pokok yang relevan dan merumuskannya sebagai pernyataan hipotesis untuk diuji.'],
                    [3, 'Pengumpulan Data (Data Collection)', 'Menyediakan bahan ajar, modul rujukan, lembar observasi, serta memfasilitasi wawancara atau kajian literatur.', 'Membaca modul, menelaah referensi, melakukan pengamatan/uji coba, dan mencatat data temuan secara sistematis.'],
                    [4, 'Pengolahan Data (Data Processing)', 'Membimbing penafsiran data, klasifikasi konsep, dan pengecekan logika data yang diperoleh.', 'Mengolah data temuan, mengaitkan antarvariabel, dan menyusun sintesis informasi hasil penemuan.'],
                    [5, 'Pembuktian (Verification)', 'Membantu siswa memeriksa kesesuaian antara temuan data dengan rumusan hipotesis awal.', 'Mencocokkan temuan dengan hipotesis awal untuk membuktikan kebenaran konsep berdasarkan fakta.'],
                    [6, 'Menarik Kesimpulan / Generalisasi (Generalization)', 'Memberikan penegasan konsep esensial, memvalidasi kesimpulan siswa, dan mengaitkannya ke konteks luas.', 'Merumuskan kaidah atau prinsip umum dari hasil penemuan dan mempresentasikannya sebagai pengetahuan utuh.'],
                ],
            ],
            [
                'nama_model' => 'Inquiry Based Learning',
                'slug'       => 'inquiry-based-learning',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Model pembelajaran berbasis penyelidikan ilmiah terstruktur untuk menemukan kebenaran fakta dan konsep melalui investigasi dan pengujian bukti.',
                'steps'      => [
                    [1, 'Orientasi Masalah', 'Membina iklim penyelidikan yang kondusif serta memancing rasa ingin tahu melalui fenomena atau demonstrasi mini.', 'Menyimak orientasi guru dan memfokuskan perhatian pada persoalan ilmiah yang hendak diselidiki.'],
                    [2, 'Merumuskan Masalah', 'Mengarahkan ruang lingkup penyelidikan agar fokus, objektif, dan dapat diuji oleh peserta didik.', 'Menyusun rumusan masalah berbasis 5W1H yang spesifik dan terukur.'],
                    [3, 'Mengajukan Hipotesis', 'Mendorong siswa membuat dugaan sementara beralasan berdasarkan pengetahuan awal yang dimiliki.', 'Menuliskan hipotesis sementara disertai argumen logis awal.'],
                    [4, 'Mengumpulkan Data', 'Memandu teknis observasi, angket, kajian ayat/hadits/literatur, atau eksperimen terbimbing.', 'Melaksanakan pengumpulan data lapangan atau kajian pustaka secara cermat dan objektif.'],
                    [5, 'Menguji Hipotesis', 'Mendampingi analisis uji silang data dan membantu siswa menafsirkan bukti-bukti temuan.', 'Menganalisis data dan membandingkan fakta dengan dugaan awal untuk menguji keabsahan hipotesis.'],
                    [6, 'Merumuskan Kesimpulan', 'Mengonfirmasi temuan akhir dan mengarahkan penyimpulan sistematis sesuai tujuan belajar.', 'Menyusun laporan kesimpulan hasil penyelidikan ilmiah dan menyampaikannya di depan kelas.'],
                ],
            ],
            [
                'nama_model' => 'Cooperative Learning (Jigsaw / STAD)',
                'slug'       => 'cooperative-learning',
                'kategori'   => 'Kooperatif',
                'deskripsi'  => 'Model pembelajaran kooperatif dalam kelompok kecil heterogen yang saling melengkapi peran untuk menguasai kompetensi secara gotong royong.',
                'steps'      => [
                    [1, 'Menyampaikan Tujuan dan Memotivasi Siswa', 'Menjelaskan indikator kompetensi, pentingnya kerja sama tim, dan kriteria keberhasilan bersama.', 'Menyimak tujuan pembelajaran dan menyatukan komitmen kerja sama dengan anggota kelompok.'],
                    [2, 'Menyajikan Informasi Pokok', 'Memaparkan materi esensial secara ringkas melalui media visual atau teks pengantar.', 'Mencatat pokok pikiran materi pengantar dan mendiskusikan pemahaman awal.'],
                    [3, 'Mengorganisasikan Siswa ke Kelompok Belajar', 'Membentuk kelompok heterogen serta menjelaskan aturan pembagian tugas dan peran.', 'Bergabung dalam kelompok, membagi subtopik tugas, dan menyiapkan strategi belajar tim.'],
                    [4, 'Membimbing Kelompok Bekerja dan Belajar', 'Berkeliling mendampingi diskusi, mengklarifikasi kendala, dan memastikan seluruh anggota berpartisipasi.', 'Berdiskusi aktif, saling menjelaskan materi, dan menyelesaikan lembar kerja kelompok.'],
                    [5, 'Evaluasi Capaian Belajar', 'Memberikan kuis atau asesmen individual untuk mengukur penguasaan tiap peserta didik.', 'Mengerjakan asesmen secara mandiri dan jujur untuk mengukur daya serap pribadi.'],
                    [6, 'Memberikan Penghargaan Kelompok', 'Menghitung peningkatan skor tim dan memberikan apresiasi atas kolaborasi terbaik.', 'Menerima apresiasi dan merefleksikan kontribusi kerja sama setiap anggota tim.'],
                ],
            ],
            [
                'nama_model' => 'Contextual Teaching and Learning (CTL)',
                'slug'       => 'contextual-teaching-and-learning',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Model pembelajaran yang mengaitkan materi ajar dengan situasi dunia nyata siswa sehingga teori terhubung erat dengan praktik kehidupan.',
                'steps'      => [
                    [1, 'Konstruktivisme (Constructivism)', 'Menggali pengalaman awal murid dan mengaitkan topik dengan peristiwa nyata sehari-hari.', 'Mengingat pengalaman keseharian dan menghubungkan skema lama dengan konsep baru.'],
                    [2, 'Menemukan (Inquiry)', 'Mengarahkan pengamatan kontekstual di lingkungan sekolah/masyarakat untuk menemukan konsep.', 'Melakukan pengamatan nyata, mencatat fenomena sekitar, dan menemukan inti materi secara mandiri.'],
                    [3, 'Bertanya (Questioning)', 'Memancing pertanyaan reflektif tingkat tinggi mengenai relevansi ilmu terhadap tantangan masa kini.', 'Mengajukan pertanyaan kritis, mendiskusikan dilema nyata, dan mencari kejelasan konsep.'],
                    [4, 'Masyarakat Belajar (Learning Community)', 'Memfasilitasi diskusi kolaboratif lintas siswa maupun pelibatan narasumber relevan.', 'Berbagi perspektif dalam diskusi kelompok, saling melengkapi dan memperkaya pemahaman.'],
                    [5, 'Pemodelan (Modeling)', 'Mendemonstrasikan contoh nyata perilaku, keterampilan, atau praktik yang dapat ditiru.', 'Mengamati pemodelan dengan saksama lalu mempraktikkan keterampilan secara terbimbing.'],
                    [6, 'Refleksi (Reflection)', 'Menyediakan ruang perenungan makna, jurnal belajar, dan evaluasi kebermanfaatan ilmu.', 'Menuliskan refleksi pribadi tentang hikmah dan perubahan cara pandang setelah belajar.'],
                    [7, 'Penilaian Autentik (Authentic Assessment)', 'Menilai sikap, performa unjuk kerja, dan pemahaman konsep secara komprehensif.', 'Menunjukkan portofolio karya, praktik nyata, dan menyelesaikan asesmen autentik.'],
                ],
            ],
            [
                'nama_model' => 'Pembelajaran Berdiferensiasi (Differentiated Instruction)',
                'slug'       => 'differentiated-instruction',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Pendekatan inti Kurikulum Merdeka yang menyesuaikan konten, proses, dan produk dengan kesiapan belajar, minat, dan profil belajar murid.',
                'steps'      => [
                    [1, 'Asesmen Diagnostik Awal', 'Memetakan kesiapan belajar (readiness), minat, dan profil gaya belajar murid (visual/auditori/kinestetik).', 'Mengikuti asesmen diagnostik awal untuk mengenali gaya belajar dan kesiapan dirinya.'],
                    [2, 'Diferensiasi Konten, Proses & Produk', 'Menyediakan variasi sumber belajar (konten), jalur aktivitas berjenjang (proses), dan pilihan karya (produk).', 'Memilih sumber belajar dan format unjuk karya sesuai kekuatan serta minat masing-masing.'],
                    [3, 'Scaffolding & Pendampingan Berjenjang', 'Memberi bimbingan intensif pada kelompok butuh pendampingan dan tantangan pengayaan bagi kelompok mahir.', 'Belajar aktif sesuai level kesiapan dengan dukungan bertahap hingga mandiri.'],
                    [4, 'Asesmen Formatif & Pameran Unjuk Kerja', 'Melakukan asesmen berbasis rubrik fleksibel dan memberikan umpan balik personal yang membangun.', 'Menampilkan produk belajar beragam (video, esai, poster, praktik) dan saling mengapresiasi.'],
                ],
            ],
            [
                'nama_model' => 'Flipped Classroom (Blended Learning)',
                'slug'       => 'flipped-classroom',
                'kategori'   => 'Digital & Blended',
                'deskripsi'  => 'Model kelas terbalik: materi konseptual dipelajari mandiri sebelum tatap muka, sedangkan jam kelas difokuskan untuk diskusi HOTS, praktik, dan pemecahan kasus.',
                'steps'      => [
                    [1, 'Eksplorasi Mandiri Pra-Kelas (Pre-Class)', 'Mengunggah video pembelajaran, bahan bacaan ringkas, dan kuis diagnostik awal di LMS.', 'Menyimak materi digital sebelum kelas, mencatat poin sulit, dan menyelesaikan kuis pra-kelas.'],
                    [2, 'Klarifikasi Konsep & Pemanasan (In-Class Warm-up)', 'Mengulas hasil kuis pra-kelas, meluruskan miskonsepsi terbanyak, dan merangkum konsep kunci.', 'Menanyakan bagian yang belum dipahami dan berpartisipasi dalam cek pemahaman singkat.'],
                    [3, 'Kolaborasi & Pemecahan Kasus (In-Class Active)', 'Memberikan studi kasus kompleks, proyek mini, atau latihan terapan tingkat tinggi di kelas.', 'Bekerja sama dalam tim menganalisis kasus, berdiskusi kritis, dan menyusun solusi terapan.'],
                    [4, 'Refleksi & Pengayaan Lanjutan (Post-Class)', 'Memberikan umpan balik performa kelompok dan tugas refleksi/pengayaan lanjutan di LMS.', 'Menyimpulkan pembelajaran, mengunggah karya/refleksi, dan memperdalam materi lanjutan.'],
                ],
            ],
            [
                'nama_model' => 'Teaching at the Right Level (TaRL)',
                'slug'       => 'teaching-at-the-right-level',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Pendekatan Kurikulum Merdeka yang mengelompokkan pembelajaran berdasarkan tingkat capaian kompetensi riil murid (bukan semata jenjang kelas).',
                'steps'      => [
                    [1, 'Asesmen Diagnostik Kemampuan Dasar', 'Melaksanakan asesmen cepat untuk memetakan tingkat capaian riil literasi, numerasi, atau kompetensi dasar.', 'Mengerjakan asesmen awal secara nyaman tanpa tekanan peringkat.'],
                    [2, 'Pengelompokan Berbasis Level Capaian Riil', 'Mengelompokkan murid sesuai fase kemampuan aktual (perlu bimbingan, berkembang, cakap/mahir).', 'Bergabung dalam kelompok belajar sesuai kebutuhan riilnya secara inklusif.'],
                    [3, 'Intervensi Pembelajaran Terarah Sesuai Level', 'Menyajikan aktivitas spesifik tiap level (penguatan fondasi hingga perluasan analitis).', 'Berlatih terfokus pada materi yang tepat levelnya sehingga mengalami kemajuan nyata.'],
                    [4, 'Evaluasi Formatif & Mobilitas Kelompok', 'Memantau perkembangan berkala dan memindahkan murid yang telah tuntas ke level lebih tinggi.', 'Menunjukkan progres kompetensi dan berpindah ke tantangan tingkat lanjutan.'],
                ],
            ],
            [
                'nama_model' => 'Creative Problem Solving (CPS)',
                'slug'       => 'creative-problem-solving',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Model pemecahan masalah kreatif yang memadukan berpikir divergen (eksplorasi gagasan) dan konvergen (seleksi solusi terbaik).',
                'steps'      => [
                    [1, 'Klarifikasi Tantangan (Clarify)', 'Menyajikan tantangan nyata dan membimbing pemetaan fakta, data, serta sasaran ideal.', 'Mengidentifikasi fakta, hambatan, dan kondisi ideal yang ingin dicapai.'],
                    [2, 'Perumusan Tantangan (Problem-Finding)', 'Mengarahkan perumusan pertanyaan kunci "Bagaimana kita bisa..." (How Might We).', 'Merumuskan pertanyaan tantangan solutif yang membuka peluang ide kreatif.'],
                    [3, 'Penggalian Ide Kreatif (Idea-Finding)', 'Menciptakan iklim bebas kritik (defer judgment) untuk memunculkan sebanyak mungkin gagasan baru.', 'Melakukan curah gagasan (brainstorming) divergen secara aktif dan orisinal.'],
                    [4, 'Pengembangan Solusi (Solution-Finding)', 'Menyediakan kriteria seleksi (kelayakan, dampak, efektivitas) untuk menyaring ide terbaik.', 'Menyeleksi ide unggulan, menyempurnakan rancangan, dan membuat sketsa solusi.'],
                    [5, 'Perencanaan Tindakan Nyata (Acceptance-Finding)', 'Membimbing penyusunan rencana aksi implementasi dan mitigasi kendala.', 'Menyusun action plan terperinci dan mempresentasikan langkah eksekusi solusi.'],
                ],
            ],

            // =========================================================================
            // 20 MODEL PEMBELAJARAN TAMBAHAN LENGKAP BESERTA SINTAKS OPERASIONAL
            // =========================================================================
            [
                'nama_model' => 'Deep Learning (Pembelajaran Mendalam — Mindful, Meaningful, Joyful)',
                'slug'       => 'deep-learning-mendalam',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Kerangka Pembelajaran Mendalam Kemendikdasmen yang memadukan pengalaman belajar Memahami, Mengaplikasi, dan Merefleksi dalam suasana berkesadaran, bermakna, dan menggembirakan.',
                'steps'      => [
                    [1, 'Orientasi Berkesadaran (Mindful Engagement)', 'Menciptakan suasana belajar yang tenang, hadir utuh (mindful), menggugah rasa ingin tahu, dan mengaitkan tujuan belajar dengan makna hidup murid.', 'Memusatkan perhatian penuh, merefleksikan kesiapan diri, dan mengaitkan pengalaman pribadi dengan topik pembelajaran.'],
                    [2, 'Memahami (Konstruksi Pengetahuan Esensial)', 'Memfasilitasi eksplorasi konsep inti secara mendalam melalui pertanyaan esensial, lintas disiplin, dan dialog kritis (bukan sekadar hafalan).', 'Membangun pemahaman konseptual secara aktif melalui analisis bacaan/fenomena, bertanya kritis, dan mengaitkan antarkonsep.'],
                    [3, 'Mengaplikasi (Penerapan Kontekstual Bermakna)', 'Merancang tantangan autentik nyata agar murid mentransfer pemahaman konsep untuk memecahkan persoalan kontekstual secara menyenangkan (joyful).', 'Menerapkan konsep dalam proyek mini, studi kasus dunia nyata, atau simulasi kreatif secara kolaboratif.'],
                    [4, 'Merefleksi (Metakognisi & Internalisasi Nilai)', 'Memandu murid mengevaluasi proses berpikirnya (apa yang dipahami, bagaimana cara belajar efektif, dan nilai karakter apa yang tumbuh).', 'Menuliskan jurnal refleksi mendalam, mengidentifikasi perubahan cara pandang, dan mengevaluasi strategi belajarnya sendiri.'],
                    [5, 'Tindak Lanjut & Diseminasi Karya', 'Memberikan umpan balik konstruktif berbasis pertumbuhan (growth feedback) dan ruang berbagi dampak karya ke komunitas belajar.', 'Menyempurnakan hasil karya berdasarkan umpan balik dan menyebarluaskan manfaat pembelajarannya.'],
                ],
            ],
            [
                'nama_model' => 'Direct Instruction (Pembelajaran Langsung)',
                'slug'       => 'direct-instruction',
                'kategori'   => 'Penguasaan Keterampilan',
                'deskripsi'  => 'Model pembelajaran terstruktur berpusat pada pemodelan langkah demi langkah guru untuk menanamkan pengetahuan prosedural dan keterampilan motorik/ibadah secara presisi.',
                'steps'      => [
                    [1, 'Menyampaikan Tujuan & Mempersiapkan Siswa', 'Menjelaskan tujuan kompetensi, urgensi keterampilan yang dipelajari, serta menyiapkan alat/media dan perhatian siswa.', 'Menyimak tujuan pembelajaran, menyiapkan perlengkapan praktik, dan memfokuskan konsentrasi.'],
                    [2, 'Mendemonstrasikan Pengetahuan / Keterampilan', 'Menjelaskan konsep prosedural secara runtut dan memperagakan langkah keterampilan tahap demi tahap dengan standar baku.', 'Mengamati setiap detail demonstrasi guru dan mencatat langkah-langkah kunci beserta titik kritisnya.'],
                    [3, 'Membimbing Pelatihan Awal (Guided Practice)', 'Memberikan latihan terstruktur sambil mendampingi secara langsung dan mengoreksi kesalahan teknik sejak dini.', 'Mempraktikkan keterampilan secara terbimbing mengikuti urutan langkah yang dicontohkan guru.'],
                    [4, 'Mengecek Pemahaman & Memberi Umpan Balik', 'Mengamati unjuk kerja perwakilan/seluruh siswa dan memberikan umpan balik korektif yang spesifik dan suportif.', 'Menunjukkan hasil latihan, menerima koreksi teknis, dan segera memperbaiki langkah yang kurang tepat.'],
                    [5, 'Pelatihan Lanjutan & Penerapan Mandiri', 'Memberikan latihan mandiri di kelas maupun di rumah untuk mengokohkan kelancaran keterampilan dalam jangka panjang.', 'Melakukan latihan mandiri secara konsisten hingga terampil, fasih, dan percaya diri.'],
                ],
            ],
            [
                'nama_model' => 'Think-Pair-Share (TPS)',
                'slug'       => 'think-pair-share',
                'kategori'   => 'Kooperatif',
                'deskripsi'  => 'Model kooperatif sederhana namun efektif yang memberi waktu berpikir individual sebelum berdiskusi berpasangan dan berbagi ke seluruh kelas.',
                'steps'      => [
                    [1, 'Orientasi & Penyajian Pemicu Masalah', 'Menyampaikan tujuan pembelajaran dan melontarkan pertanyaan terbuka (HOTS) atau kasus singkat yang menantang.', 'Menyimak penjelasan awal dan memahami pertanyaan atau persoalan yang diajukan guru.'],
                    [2, 'Think (Berpikir Mandiri)', 'Memberikan waktu hening terukur (2–5 menit) agar setiap siswa merumuskan ide dan jawaban pribadinya tanpa interupsi.', 'Berpikir secara mandiri, mengolah pengetahuan awal, dan menuliskan gagasan pribadinya di buku catatan.'],
                    [3, 'Pair (Diskusi Berpasangan)', 'Mengarahkan siswa berpasangan dengan teman sebangku untuk membandingkan, mengkritisi, dan menyatukan gagasan terbaik.', 'Bertukar pendapat dengan pasangan, mendengarkan sudut pandang teman, dan menyepakati jawaban bersama yang lebih matang.'],
                    [4, 'Share (Berbagi di Forum Kelas)', 'Memilih beberapa pasangan secara bergiliran untuk memaparkan hasil diskusi dan memoderasi tanggapan kelas.', 'Mempresentasikan hasil sintesis pasangan di depan kelas serta menanggapi pandangan pasangan lain dengan santun.'],
                    [5, 'Klarifikasi, Penguatan & Refleksi', 'Meluruskan miskonsepsi, mengapresiasi keberagaman gagasan, dan menegaskan kesimpulan konsep inti.', 'Mencatat kesimpulan utuh dan merefleksikan perbedaan pemikiran sebelum dan sesudah berdiskusi.'],
                ],
            ],
            [
                'nama_model' => 'Numbered Heads Together (NHT)',
                'slug'       => 'numbered-heads-together',
                'kategori'   => 'Kooperatif',
                'deskripsi'  => 'Model kooperatif berbasis penomoran kepala anggota kelompok yang menjamin akuntabilitas individu karena setiap anggota berpeluang dipanggil mewakili tim.',
                'steps'      => [
                    [1, 'Penomoran (Numbering)', 'Membagi peserta didik ke dalam kelompok heterogen (4–5 orang) dan memberikan nomor kepala 1 sampai 5 kepada tiap anggota.', 'Bergabung ke dalam kelompok dan mengenakan/mengingat nomor identitas masing-masing.'],
                    [2, 'Pengajuan Pertanyaan / Tugas (Questioning)', 'Mengajukan pertanyaan analitis atau membagikan lembar studi kasus yang menuntut kesepakatan jawaban tim.', 'Mencermati pertanyaan atau tugas yang diberikan guru dengan penuh perhatian.'],
                    [3, 'Berpikir Bersama (Heads Together)', 'Memberi waktu diskusi kelompok agar seluruh anggota menyatukan kepala dan memastikan SEMUA anggota mampu menjawab.', 'Berdiskusi intensif dalam tim, saling menjelaskan, dan memastikan setiap nomor memahami jawaban kelompok.'],
                    [4, 'Pemanggilan Nomor Acak (Answering)', 'Memanggil satu nomor secara acak (misal: Nomor 3) sehingga siswa bernomor tersebut dari tiap kelompok menyampaikan jawaban.', 'Siswa dengan nomor yang dipanggil berdiri menyampaikan jawaban tim, sementara rekan lain menyimak dan memberi tambahan.'],
                    [5, 'Konfirmasi, Apresiasi & Simpulan', 'Memberikan klarifikasi atas jawaban tiap kelompok, memberi poin apresiasi, dan menarik simpulan bersama.', 'Mencatat poin penting dari berbagai kelompok dan merangkum kesimpulan pembelajaran.'],
                ],
            ],
            [
                'nama_model' => 'Student Teams-Achievement Divisions (STAD)',
                'slug'       => 'student-teams-achievement-divisions',
                'kategori'   => 'Kooperatif',
                'deskripsi'  => 'Model kooperatif Slavin yang menggabungkan pengajaran kelas, belajar tim heterogen, kuis individual, dan skor peningkatan individu (improvement points).',
                'steps'      => [
                    [1, 'Penyajian Kelas (Class Presentation)', 'Menyajikan materi pokok secara terstruktur melalui ceramah interaktif, demonstrasi, atau media visual.', 'Menyimak paparan guru secara fokus karena pemahaman awal menentukan performa tim saat latihan dan kuis.'],
                    [2, 'Belajar dalam Tim Heterogen (Teams)', 'Membagi kelompok 4–5 siswa dengan kemampuan beragam serta membagikan lembar kerja tim dan kunci verifikasi.', 'Bekerja sama mempelajari materi, saling menguji pemahaman, dan memastikan seluruh anggota tim siap menghadapi kuis.'],
                    [3, 'Kuis Individual (Quizzes)', 'Memberikan kuis singkat yang dikerjakan sendiri-sendiri tanpa saling membantu untuk mengukur akuntabilitas pribadi.', 'Mengerjakan kuis secara mandiri dengan jujur untuk menyumbang skor kemajuan bagi tim.'],
                    [4, 'Perhitungan Skor Kemajuan Individual', 'Menghitung selisih skor kuis terhadap skor dasar (base score) setiap siswa lalu merata-ratakan skor peningkatan tim.', 'Mengetahui capaian kemajuan pribadinya dibandingkan performa sebelumnya tanpa merasa dibandingkan secara tidak adil.'],
                    [5, 'Rekognisi / Penghargaan Tim (Team Recognition)', 'Memberikan predikat/sertifikat penghargaan (Tim Baik, Tim Hebat, Tim Super) dan merefleksikan keberhasilan kolaborasi.', 'Merayakan kemajuan bersama tim dan memotivasi diri untuk terus meningkatkan capaian pada pertemuan berikutnya.'],
                ],
            ],
            [
                'nama_model' => 'Jigsaw Cooperative Learning (Model Tim Ahli)',
                'slug'       => 'jigsaw-cooperative-learning',
                'kategori'   => 'Kooperatif',
                'deskripsi'  => 'Model pembelajaran tim ahli: setiap anggota kelompok asal mendalami satu segmen materi di kelompok ahli lalu kembali mengajarkannya kepada kelompok asal.',
                'steps'      => [
                    [1, 'Pembentukan Kelompok Asal & Pembagian Segmen', 'Membagi siswa ke dalam kelompok asal (4–6 orang) dan membagi materi utuh menjadi segmen yang setara dengan jumlah anggota.', 'Bergabung ke kelompok asal dan menerima satu subtopik segmen materi yang menjadi tanggung jawabnya.'],
                    [2, 'Eksplorasi Mandiri Segmen Materi', 'Memberikan bahan bacaan/modul terarah agar setiap siswa membaca dan memahami segmennya terlebih dahulu.', 'Membaca secara cermat segmen materinya dan mencatat hal-hal kunci serta pertanyaan yang perlu diperdalam.'],
                    [3, 'Diskusi Kelompok Ahli (Expert Group)', 'Mempertemukan siswa pemegang segmen sama ke dalam Kelompok Ahli dan membimbing pendalaman konsep serta strategi mengajar.', 'Berdiskusi mendalam bersama sesama ahli, menyamakan persepsi, dan menyusun ringkasan untuk diajarkan kembali.'],
                    [4, 'Mengajar Kembali di Kelompok Asal', 'Mengarahkan siswa kembali ke kelompok asal dan memantau proses saling mengajarkan antaranggota secara bergiliran.', 'Mempresentasikan keahlian segmennya kepada teman sekelompok asal dan mencatat penjelasan segmen rekan lainnya.'],
                    [5, 'Asesmen Menyeluruh (Kuis Semua Segmen)', 'Memberikan kuis atau evaluasi mencakup seluruh segmen materi untuk memastikan pemahaman utuh tiap siswa.', 'Menyelesaikan evaluasi komprehensif atas seluruh segmen materi secara mandiri.'],
                    [6, 'Refleksi & Penghargaan Kelompok', 'Memberikan penguatan konsep menyeluruh dan mengapresiasi kelompok asal yang kompak serta tuntas.', 'Merefleksikan pengalaman menjadi tutor bagi teman dan menyimpulkan keterkaitan antarsegmen materi.'],
                ],
            ],
            [
                'nama_model' => 'Make a Match (Mencari Pasangan Kartu)',
                'slug'       => 'make-a-match',
                'kategori'   => 'Kooperatif',
                'deskripsi'  => 'Model pembelajaran aktif-menyenangkan berbasis pencocokan kartu pertanyaan dan kartu jawaban dalam batas waktu terukur untuk melatih ketangkasan konsep.',
                'steps'      => [
                    [1, 'Penyiapan Kartu Soal & Kartu Jawaban', 'Menyiapkan set kartu berpasangan (kartu pertanyaan/konsep dan kartu jawaban/makna) sesuai indikator pembelajaran.', 'Menyimak penjelasan aturan permainan, batas waktu, dan kriteria ketepatan pasangan kartu.'],
                    [2, 'Pembagian Kartu & Telaah Cepat', 'Membagikan satu kartu secara acak kepada setiap siswa (sebagian memegang kartu soal, sebagian kartu jawaban).', 'Membaca isi kartu yang diterima dan memikirkan jawaban atau pertanyaan pasangannya.'],
                    [3, 'Pencarian Pasangan (Matching Round)', 'Memberi aba-aba mulai dengan batas waktu tertentu sambil memantau ketertiban dan antusiasme kelas.', 'Bergerak aktif mencari siswa lain yang memegang kartu pasangan yang cocok sebelum waktu habis.'],
                    [4, 'Verifikasi & Presentasi Pasangan', 'Meminta pasangan yang berhasil melapor untuk membacakan kartu soal dan jawabannya di depan kelas agar diverifikasi bersama.', 'Membacakan pasangan kartu di hadapan kelas dan mendengarkan konfirmasi kebenaran dari teman serta guru.'],
                    [5, 'Apresiasi, Rotasi & Simpulan', 'Memberikan poin apresiasi kepada pasangan tepat, melakukan rotasi ronde bila perlu, dan merangkum seluruh pasangan konsep.', 'Mencatat rangkuman konsep dari seluruh pasangan kartu dan merefleksikan keseruan belajar.'],
                ],
            ],
            [
                'nama_model' => 'Teams Games Tournament (TGT)',
                'slug'       => 'teams-games-tournament',
                'kategori'   => 'Kooperatif',
                'deskripsi'  => 'Model kooperatif yang memadukan belajar kelompok dengan turnamen akademik antar-meja setara untuk membangun semangat kompetisi sehat dan kolaborasi.',
                'steps'      => [
                    [1, 'Penyajian Kelas (Class Presentation)', 'Memaparkan materi pokok secara interaktif dan menjelaskan aturan jalannya turnamen akademik.', 'Menyimak penyajian materi dan memahami sistem perolehan skor turnamen.'],
                    [2, 'Belajar Kelompok (Team Study)', 'Membentuk tim heterogen dan menyediakan lembar latihan soal agar anggota saling menguatkan pemahaman.', 'Berdiskusi dan berlatih soal bersama dalam tim hingga semua anggota siap bertanding.'],
                    [3, 'Permainan Akademik (Games)', 'Menyiapkan meja turnamen beserta kartu soal bernomor, lembar jawaban, dan peran pembaca/penantang.', 'Memahami peran di meja turnamen (pembaca soal, penjawab, penantang) dan berlatih cepat tangkas.'],
                    [4, 'Turnamen Antar-Meja (Tournament)', 'Menempatkan wakil tiap tim yang berkemampuan setara di meja turnamen homogen serta mengawasi sportivitas permainan.', 'Menjawab kartu soal secara bergiliran, mengajukan tantangan jika jawaban keliru, dan mengumpulkan skor untuk tim asal.'],
                    [5, 'Penghargaan Tim & Refleksi', 'Menjumlahkan poin seluruh wakil tim, mengumumkan tim terbaik, dan meluruskan soal-soal yang paling sulit.', 'Menerima penghargaan tim secara sportif dan mencatat pembahasan soal-soal kunci.'],
                ],
            ],
            [
                'nama_model' => 'Group Investigation (GI)',
                'slug'       => 'group-investigation',
                'kategori'   => 'Kooperatif',
                'deskripsi'  => 'Model investigasi kelompok demokratis di mana siswa memilih subtopik riset, merencanakan investigasi, mengumpulkan data, dan menyajikan laporan analitis.',
                'steps'      => [
                    [1, 'Identifikasi Topik & Pengelompokan', 'Menyajikan tema besar beserta daftar subtopik dan membimbing siswa membentuk kelompok berdasarkan minat topik.', 'Memilih subtopik yang paling diminati dan membentuk kelompok investigasi (3–5 orang).'],
                    [2, 'Perencanaan Tugas Investigasi', 'Membimbing tiap kelompok merumuskan pertanyaan riset, pembagian tugas, sumber data, dan jadwal kerja.', 'Menyusun rencana investigasi tertulis: apa yang diteliti, siapa bertugas apa, dan sumber apa yang digunakan.'],
                    [3, 'Pelaksanaan Investigasi', 'Memfasilitasi akses literatur, bimbingan metodologi pengumpulan data, serta konsultasi temuan di lapangan/pustaka.', 'Mengumpulkan informasi dari berbagai sumber, menganalisis data, dan mendiskusikan sintesis temuan bersama kelompok.'],
                    [4, 'Penyiapan Laporan Akhir', 'Membimbing penataan struktur laporan, validitas argumen, dan pemilihan media presentasi yang komunikatif.', 'Menyusun laporan akhir, infografis, atau slide presentasi yang sistematis dan menarik.'],
                    [5, 'Presentasi Hasil Investigasi', 'Mengatur jadwal presentasi kelas, memoderasi sesi tanya jawab, dan mengaitkan temuan antarkelompok.', 'Mempresentasikan temuan investigasi di depan kelas dan menjawab pertanyaan audiens berbasis data.'],
                    [6, 'Evaluasi Proses & Produk', 'Menilai laporan, kualitas presentasi, dan kontribusi kolaboratif secara transparan bersama siswa.', 'Melakukan evaluasi diri, penilaian antarteman, dan menarik kesimpulan menyeluruh atas tema besar.'],
                ],
            ],
            [
                'nama_model' => 'Two Stay Two Stray (TSTS / Dua Tinggal Dua Tamu)',
                'slug'       => 'two-stay-two-stray',
                'kategori'   => 'Kooperatif',
                'deskripsi'  => 'Model kooperatif berbagi silang antar-kelompok: dua anggota tinggal menjelaskan karya timnya, sementara dua lainnya bertamu menggali informasi dari kelompok lain.',
                'steps'      => [
                    [1, 'Pembentukan Kelompok & Diskusi Awal', 'Membagi siswa menjadi kelompok beranggotakan 4 orang dan memberikan topik/masalah berbeda atau komplementer.', 'Berdiskusi bersama kelompok asal untuk menyelesaikan tugas dan menuangkannya pada lembar karya/poster.'],
                    [2, 'Pembagian Peran Tinggal & Bertamu', 'Menetapkan aturan rotasi: 2 anggota berperan sebagai tuan rumah (stay) dan 2 anggota sebagai tamu (stray).', 'Menyepakati siapa yang tetap tinggal memaparkan karya dan siapa yang bertamu ke kelompok lain.'],
                    [3, 'Kunjungan Silang (Stay & Stray)', 'Mengatur waktu kunjungan (misal 5–7 menit per pos) dan memastikan interaksi aktif di setiap meja kelompok.', 'Tamu berkunjung ke kelompok lain untuk menyimak dan mencatat informasi, sedangkan tuan rumah memaparkan karya timnya.'],
                    [4, 'Kembali ke Kelompok Asal & Sintesis', 'Meminta para tamu kembali ke kelompok asal untuk melaporkan seluruh temuan dari kunjungan.', 'Berbagi temuan dari kelompok lain, membandingkan hasil, dan menyempurnakan laporan kelompok asal.'],
                    [5, 'Presentasi Pleno & Refleksi', 'Memfasilitasi presentasi ringkas beberapa kelompok dan menyimpulkan gagasan utama seluruh kelas.', 'Menyampaikan hasil sintesis akhir dan merefleksikan manfaat bertukar gagasan lintas kelompok.'],
                ],
            ],
            [
                'nama_model' => 'Role Playing Model (Model Bermain Peran)',
                'slug'       => 'role-playing-model',
                'kategori'   => 'Sosial & Karakter',
                'deskripsi'  => 'Model pembelajaran sosial Shaftel untuk mengeksplorasi dilema hubungan antarmanusia, empati, dan pengambilan keputusan etis melalui pemeranan terstruktur.',
                'steps'      => [
                    [1, 'Pemanasan Suasana & Pengenalan Masalah', 'Memperkenalkan situasi dilema sosial/moral yang dekat dengan dunia siswa agar muncul kepedulian emosional.', 'Menyimak cerita/kasus dilema dan mengidentifikasi konflik nilai yang terjadi antar-tokoh.'],
                    [2, 'Pemilihan Pemeran (Selecting Participants)', 'Menjelaskan karakter tiap tokoh dan meminta relawan atau menunjuk pemeran sesuai kesiapan siswa.', 'Memilih peran yang akan dimainkan dan memahami sudut pandang tokoh tersebut.'],
                    [3, 'Penataan Panggung & Pengamat', 'Mengatur ruang tampil sederhana, menyepakati garis besar alur adegan, dan memberi panduan observasi bagi penonton.', 'Menyiapkan properti sederhana; siswa pengamat menyiapkan lembar catatan perilaku dan emosi tokoh.'],
                    [4, 'Pelaksanaan Bermain Peran (Enactment)', 'Mempersilakan adegan berlangsung alami dan menghentikan pada momen klimaks untuk bahan refleksi.', 'Memerankan tokoh secara menghayati, sementara pengamat mencermati respon dan dampak tindakan tokoh.'],
                    [5, 'Diskusi & Evaluasi Pemeranan', 'Memandu diskusi tentang alasan tindakan tokoh, dampak bagi pihak lain, dan alternatif solusi yang lebih bijak.', 'Memberikan tanggapan kritis tentang adegan dan mengusulkan cara penyelesaian konflik yang lebih etis.'],
                    [6, 'Berbagi Pengalaman & Generalisasi Nilai', 'Mengaitkan hasil pemeranan dengan nilai karakter/syariat serta merumuskan prinsip sikap dalam kehidupan nyata.', 'Menyimpulkan nilai moral yang dipetik dan berkomitmen menerapkannya dalam pergaulan sehari-hari.'],
                ],
            ],
            [
                'nama_model' => 'Value Clarification Technique (VCT — Klarifikasi Nilai)',
                'slug'       => 'value-clarification-technique',
                'kategori'   => 'Sosial & Karakter',
                'deskripsi'  => 'Model pendidikan nilai dan karakter yang membina murid menemukan, menimbang, menghargai, dan mengamalkan nilai moral/agama secara sadar (bukan indoktrinasi).',
                'steps'      => [
                    [1, 'Penyajian Stimulus Dilema Nilai', 'Menyajikan kisah nyata, berita, video, atau daftar skala sikap yang mengandung pilihan nilai moral/agama.', 'Mencermati stimulus dilema nilai dan merasakan keterlibatan batin atas situasi yang disajikan.'],
                    [2, 'Identifikasi & Pemilihan Sikap (Choosing)', 'Meminta siswa menelaah berbagai alternatif pilihan beserta konsekuensinya lalu menentukan sikap pribadi secara bebas.', 'Menganalisis konsekuensi tiap opsi dan menentukan pilihan sikap disertai alasan logis serta landasan nilai.'],
                    [3, 'Menghargai & Mengungkapkan Pilihan (Prizing)', 'Memfasilitasi dialog santun agar siswa berani menyatakan dan mempertanggungjawabkan nilai pilihannya di forum kelas.', 'Mengemukakan pilihan nilainya secara terbuka, jujur, dan menghargai perspektif rekan lain.'],
                    [4, 'Komitmen Tindakan Nyata (Acting)', 'Mengarahkan penyusunan rencana tindakan nyata dan pembiasaan perilaku yang mencerminkan nilai terpilih.', 'Merumuskan komitmen aksi konkret yang akan dipraktikkan berulang di sekolah, keluarga, dan media sosial.'],
                    [5, 'Refleksi & Penguatan Nilai Luhur', 'Memberikan penguatan berbasis nilai Pancasila/ajaran agama dan menutup dengan perenungan bermakna.', 'Menuliskan refleksi pribadi mengenai konsistensi antara nilai yang diyakini dan perbuatan sehari-hari.'],
                ],
            ],
            [
                'nama_model' => 'Jurisprudential Inquiry Model (Telaah Hukum & Isu Publik)',
                'slug'       => 'jurisprudential-inquiry',
                'kategori'   => 'Sosial & Karakter',
                'deskripsi'  => 'Model telaah kritis Oliver & Shaver untuk melatih siswa berpikir jernih atas isu publik, dilema hukum, dan persoalan fikih kontemporer berbasis dalil & bukti.',
                'steps'      => [
                    [1, 'Orientasi Kasus / Isu Kontemporer', 'Memaparkan kasus nyata yang memicu perbedaan pandangan (misal: etika AI, transaksi digital, atau kebijakan sosial).', 'Membaca kronologi kasus dan mengidentifikasi fakta-fakta utama yang terjadi.'],
                    [2, 'Identifikasi Masalah & Konflik Nilai', 'Membimbing pemilahan antara fakta, definisi istilah, dan dua nilai yang saling berbenturan dalam kasus.', 'Memetakan nilai-nilai yang berbenturan serta merumuskan pertanyaan inti kebijakan/hukum.'],
                    [3, 'Pengambilan Posisi Awal', 'Meminta setiap siswa atau kelompok menyatakan sikap awal terhadap kasus yang dibahas.', 'Menentukan posisi awal secara jelas disertai alasan dasar.'],
                    [4, 'Eksplorasi Dalil & Pola Argumentasi', 'Mengajukan pertanyaan penguji (probing) dan mendorong pencarian dalil naqli, regulasi, serta data empiris pendukung.', 'Menggali dalil, aturan hukum, dan data sosial untuk memperkuat atau menguji kembali argumentasi.'],
                    [5, 'Penyempurnaan & Kualifikasi Posisi', 'Memandu siswa memperhalus argumen, mengenali pengecualian/syarat, dan merumuskan sikap yang adil serta moderat.', 'Merevisi atau mempertajam posisi argumen dengan mempertimbangkan maslahat dan keadilan bagi semua pihak.'],
                    [6, 'Pengujian Asumsi Faktual & Simpulan', 'Membantu memverifikasi keabsahan fakta yang mendasari argumen dan menyimpulkan prinsip hukum/etika.', 'Merumuskan kesimpulan komprehensif berbasis dalil dan fakta yang dapat dipertanggungjawabkan.'],
                ],
            ],
            [
                'nama_model' => 'Learning Cycle 5E (Engage, Explore, Explain, Elaborate, Evaluate)',
                'slug'       => 'learning-cycle-5e',
                'kategori'   => 'Sains & Konstruktivisme',
                'deskripsi'  => 'Model siklus belajar konstruktivistik BSCS (5E) yang menuntun murid membangun konsep ilmiah secara bertahap dari pelibatan hingga evaluasi mendalam.',
                'steps'      => [
                    [1, 'Engage (Pelibatan / Membangkitkan Minat)', 'Menyajikan fenomena unik, demonstrasi singkat, atau pertanyaan mengejutkan untuk menggali konsepsi awal siswa.', 'Mengamati fenomena, menghubungkan dengan pengetahuan awal, dan mengajukan rasa ingin tahu.'],
                    [2, 'Explore (Eksplorasi Langsung)', 'Menyediakan aktivitas penyelidikan, observasi, atau eksperimen terbimbing dengan lembar kerja eksplorasi.', 'Melakukan pengamatan langsung, mencoba, mengumpulkan bukti, dan berdiskusi menemukan pola konsep.'],
                    [3, 'Explain (Penjelasan Konsep)', 'Meminta siswa memaparkan temuan dengan bahasa sendiri terlebih dahulu, lalu memberi penguatan istilah ilmiah formal.', 'Menjelaskan pola yang ditemukan berdasarkan bukti eksplorasi dan mencocokkannya dengan teori formal.'],
                    [4, 'Elaborate (Elaborasi / Penerapan Baru)', 'Memberikan persoalan atau situasi baru yang menantang agar siswa memperluas penerapan konsepnya.', 'Menerapkan konsep yang baru dipahami pada konteks lain yang lebih luas dan kompleks.'],
                    [5, 'Evaluate (Evaluasi & Refleksi)', 'Melakukan asesmen pemahaman konsep serta keterampilan proses melalui kuis, rubrik, atau refleksi diri.', 'Menunjukkan penguasaan konsep dan menilai kemajuan pemahaman dirinya sendiri.'],
                ],
            ],
            [
                'nama_model' => 'STEM / STEAM Project Learning',
                'slug'       => 'stem-steam-learning',
                'kategori'   => 'Sains & Konstruktivisme',
                'deskripsi'  => 'Model pembelajaran interdisipliner yang memadukan Science, Technology, Engineering, Arts, dan Mathematics untuk merancang solusi rekayasa nyata.',
                'steps'      => [
                    [1, 'Reflection (Identifikasi Masalah Nyata)', 'Menghadirkan tantangan rekayasa/lingkungan dunia nyata untuk menghubungkan apa yang diketahui dan perlu dipelajari.', 'Menganalisis permasalahan nyata, batasan kriteria, dan tujuan proyek lintas disiplin.'],
                    [2, 'Research (Riset Konsep & Sains)', 'Membimbing penyelidikan konsep sains, matematika, teknologi, serta nilai etika yang melandasi solusi.', 'Mengumpulkan informasi ilmiah, membaca literatur, dan menghitung kebutuhan teknis proyek.'],
                    [3, 'Discovery (Perancangan Desain & Solusi)', 'Memfasilitasi sketsa rancangan (blueprint), pemilihan bahan, dan pembagian tugas tim rekayasa.', 'Menghasilkan desain solusi terintegrasi (STEM/STEAM) yang mempertimbangkan estetika dan fungsi.'],
                    [4, 'Application (Pembuatan & Uji Prototipe)', 'Memantau perakitan model/prototipe, uji coba performa, serta iterasi perbaikan berbasis data uji.', 'Membangun prototipe, menguji keandalannya, mencatat kelemahan, dan melakukan penyempurnaan.'],
                    [5, 'Communication (Presentasi & Evaluasi)', 'Menyelenggarakan gelar karya/presentasi teknis dan menilai proses rekayasa serta produk akhir.', 'Memaparkan dasar ilmiah, cara kerja prototipe, dan menerima masukan evaluasi dari audiens.'],
                ],
            ],
            [
                'nama_model' => 'Design Thinking Learning',
                'slug'       => 'design-thinking-learning',
                'kategori'   => 'Inovasi & P5',
                'deskripsi'  => 'Model inovasi berpusat pada manusia (human-centered) yang melatih empati, perumusan masalah tajam, ideasi kreatif, pembuatan prototipe cepat, dan pengujian.',
                'steps'      => [
                    [1, 'Empathize (Berempati dengan Pengguna)', 'Membimbing siswa mengamati dan mewawancarai pihak yang mengalami masalah nyata di lingkungan sekolah/masyarakat.', 'Melakukan observasi dan wawancara empatik untuk memahami kebutuhan serta perasaan pengguna.'],
                    [2, 'Define (Merumuskan Akar Masalah)', 'Mengarahkan sintesis hasil empati menjadi pernyataan masalah (Point of View) yang jelas dan fokus.', 'Menyusun rumusan masalah spesifik berbasis kebutuhan nyata pengguna.'],
                    [3, 'Ideate (Curah Gagasan Solusi)', 'Memfasilitasi sesi brainstorming divergen tanpa menghakimi untuk melahirkan beragam gagasan solusi inovatif.', 'Menghasilkan banyak ide alternatif lalu memilih gagasan paling berdampak dan realistis.'],
                    [4, 'Prototype (Membuat Purwarupa Cepat)', 'Membimbing pembuatan versi awal solusi (sketsa, maket, storyboard, atau simulasi digital sederhana).', 'Mewujudkan ide terpilih menjadi purwarupa nyata yang dapat dilihat dan diuji coba.'],
                    [5, 'Test (Uji Coba & Iterasi Umpan Balik)', 'Memfasilitasi pengujian purwarupa kepada pengguna/teman kelas dan memandu penyempurnaan iteratif.', 'Menguji purwarupa, mendengarkan umpan balik dengan terbuka, dan menyempurnakan solusi.'],
                ],
            ],
            [
                'nama_model' => 'Culturally Responsive Teaching (CRT)',
                'slug'       => 'culturally-responsive-teaching',
                'kategori'   => 'Kurikulum Merdeka',
                'deskripsi'  => 'Pendekatan Kurikulum Merdeka yang mengintegrasikan latar belakang budaya, kearifan lokal, dan tradisi religius peserta didik agar belajar inklusif dan bermakna.',
                'steps'      => [
                    [1, 'Identitas Diri Peserta Didik', 'Mengajak murid mengenal dan menghargai identitas budaya, bahasa, serta latar belakang dirinya.', 'Menceritakan pengalaman budaya atau tradisi keluarga yang relevan dengan tema pelajaran.'],
                    [2, 'Pemahaman Budaya & Konteks Lokal', 'Menghubungkan materi pelajaran dengan kearifan lokal, tradisi daerah, dan nilai sosial masyarakat sekitar.', 'Mengkaji keterkaitan konsep pelajaran dengan praktik budaya di lingkungan sekitarnya.'],
                    [3, 'Kolaborasi Lintas Perspektif', 'Membentuk kelompok beragam untuk berdiskusi dan saling menghormati keunikan latar belakang antarteman.', 'Bekerja sama dalam tim sambil mempraktikkan sikap toleransi dan saling menghargai.'],
                    [4, 'Berpikir Kritis untuk Refleksi', 'Memantik analisis kritis tentang nilai positif kearifan lokal dan bagaimana merawat keberagaman secara bijak.', 'Merefleksikan makna keberagaman dan membedakan tradisi yang selaras dengan nilai universal.'],
                    [5, 'Konstruksi Transformatif Karya Kontekstual', 'Membimbing penciptaan karya yang memadukan penguasaan materi dengan ekspresi budaya lokal positif.', 'Menyajikan proyek/karya kontekstual yang merepresentasikan ilmu sekaligus kearifan lokal.'],
                ],
            ],
            [
                'nama_model' => 'Service Learning (Pembelajaran Berbasis Pengabdian)',
                'slug'       => 'service-learning',
                'kategori'   => 'Inovasi & P5',
                'deskripsi'  => 'Model pembelajaran eksperiensial yang mengintegrasikan capaian kurikulum dengan aksi pengabdian nyata untuk memberi manfaat langsung bagi masyarakat.',
                'steps'      => [
                    [1, 'Investigasi Kebutuhan Masyarakat', 'Membimbing siswa memetakan kebutuhan sosial, lingkungan, atau keagamaan nyata di sekitar sekolah.', 'Mengamati lingkungan sekitar dan mengidentifikasi kebutuhan nyata yang dapat dibantu.'],
                    [2, 'Perencanaan & Persiapan Aksi', 'Menghubungkan rencana pengabdian dengan kompetensi mapel, keamanan, logistik, dan pembagian peran.', 'Merancang proposal aksi pengabdian, jadwal, perlengkapan, dan target manfaat secara kolaboratif.'],
                    [3, 'Pelaksanaan Aksi Nyata (Service Action)', 'Mendampingi pelaksanaan kegiatan pengabdian langsung (bakti sosial, kampanye lingkungan, literasi, dll.).', 'Melaksanakan aksi pengabdian secara bertanggung jawab, santun, dan mendokumentasikan kegiatan.'],
                    [4, 'Refleksi Bermakna', 'Memfasilitasi refleksi mendalam tentang hubungan antara teori kelas, empati sosial, dan pengalaman lapangan.', 'Menuliskan dan membagikan refleksi dampak kegiatan terhadap masyarakat maupun pertumbuhan karakter dirinya.'],
                    [5, 'Demonstrasi & Apresiasi Dampak', 'Menyelenggarakan forum berbagi cerita dampak dan menilai capaian kompetensi serta karakter.', 'Mempresentasikan dokumentasi dampak aksi pengabdian kepada warga sekolah/masyarakat.'],
                ],
            ],
            [
                'nama_model' => 'Gamification / Game-Based Learning (GBL)',
                'slug'       => 'game-based-learning',
                'kategori'   => 'Digital & Blended',
                'deskripsi'  => 'Model pembelajaran yang memanfaatkan mekanika permainan (misi, level, poin, tantangan, umpan balik instan) untuk meningkatkan motivasi dan keterlibatan aktif murid.',
                'steps'      => [
                    [1, 'Penetapan Misi & Aturan Permainan (Briefing)', 'Menjelaskan tujuan belajar dalam bentuk narasi misi (quest), aturan main, kriteria skor, dan etika sportivitas.', 'Memahami tujuan misi belajar, aturan permainan, dan strategi pencapaian target.'],
                    [2, 'Eksplorasi Tantangan Bertingkat (Leveling)', 'Menyajikan rangkaian tantangan/soal dari level dasar hingga menantang (baik berbasis papan maupun platform digital).', 'Menyelesaikan tantangan per level secara antusias sembari menerapkan konsep materi ajar.'],
                    [3, 'Kolaborasi & Penyelesaian Misi Utama', 'Memantau dinamika tim/individu, memberi petunjuk (hint) seperlunya, dan menjaga tempo permainan.', 'Berkolaborasi memecahkan tantangan puncak (boss challenge) dan mengelola strategi waktu.'],
                    [4, 'Debriefing & Penguatan Konsep Materi', 'Menghubungkan pengalaman bermain kembali ke konsep esensial kurikulum dan meluruskan miskonsepsi.', 'Menjelaskan konsep pelajaran yang digunakan untuk menuntaskan tantangan permainan.'],
                    [5, 'Apresiasi Lencana & Refleksi', 'Memberikan pengakuan capaian (lencana/poin usaha & ketepatan) dan memimpin refleksi belajar.', 'Merayakan kemajuan belajar secara sportif dan merangkum inti materi yang dikuasai.'],
                ],
            ],
            [
                'nama_model' => 'Model Pembelajaran PAI Integratif (Tadabbur, Tafaqquh & Tazkiyah)',
                'slug'       => 'pai-integratif-tadabbur-tafaqquh-tazkiyah',
                'kategori'   => 'Pendidikan Islam (PAI)',
                'deskripsi'  => 'Model pembelajaran khas Pendidikan Agama Islam yang memadukan tadabbur dalil Al-Qur\'an/Hadits, tafaqquh (pendalaman pemahaman), keteladanan, amaliyah, dan muhasabah.',
                'steps'      => [
                    [1, 'Tilawah & Tadabbur Dalil Naqli', 'Membimbing pembacaan ayat Al-Qur\'an/Hadits terkait tema dengan tartil serta menggugah perenungan maknanya.', 'Membaca dalil naqli dengan khusyuk, mencermati terjemahan, dan merenungi pesan utamanya.'],
                    [2, 'Tafaqquh (Analisis Makna, Dalil & Hikmah)', 'Memfasilitasi kajian tafsir/syarah, diskusi hukum syariat, serta relevansi nilai Islam dengan persoalan kekinian.', 'Menganalisis kandungan dalil, mengidentifikasi hikmah syariat, dan mendiskusikan penerapannya dalam kehidupan modern.'],
                    [3, 'Uswah & Pemodelan Akhlak / Ibadah', 'Menampilkan kisah keteladanan Rasulullah/ulama atau memperagakan tata cara ibadah dan adab secara nyata.', 'Meneladani contoh sikap mulia dan mempraktikkan tata cara ibadah/adab secara terbimbing.'],
                    [4, 'Amaliyah & Pembiasaan Kontekstual', 'Merancang praktik nyata ibadah/akhlak di kelas maupun rumah (lembar mutaba\'ah) agar ilmu berubah menjadi amal.', 'Melaksanakan praktik amaliyah dan berkomitmen membiasakan perilaku terpuji dalam keseharian.'],
                    [5, 'Muhasabah, Tazkiyah & Doa Penutup', 'Memandu refleksi spiritual (muhasabah diri), menguatkan niat kebaikan, dan menutup pembelajaran dengan doa.', 'Melakukan introspeksi diri, mencatat target perbaikan ibadah/akhlak, dan berdoa bersama.'],
                ],
            ],
        ];
    }
}

if (!function_exists('ilmuna_get_master_methods_catalog')) {
    function ilmuna_get_master_methods_catalog(): array {
        return [
            [
                'nama_metode'           => 'Ceramah Interaktif (Interactive Lecturing)',
                'slug'                  => 'ceramah-interaktif',
                'deskripsi'             => 'Penyampaian materi lisan yang dipadukan dengan media visual, analogi kontekstual, pertanyaan berkala, dan respons dua arah siswa.',
                'langkah_langkah'       => "1. Apersepsi singkat dan stimulus pemantik (5 menit)\n2. Pemaparan konsep inti per segmen 10–15 menit dengan slide visual\n3. Jeda interaktif (tanya jawab kilat / polling kelas)\n4. Penguatan dengan diagram atau klip video edukatif\n5. Rangkuman bersama siswa dan cek pemahaman",
                'kelebihan'             => 'Efisien menyampaikan konsep baru secara serentak dan terstruktur.',
                'kekurangan'            => 'Berisiko pasif jika jeda interaksi tidak dijaga.',
                'rekomendasi_penerapan' => 'Pengantar konsep baru, Sejarah Peradaban Islam (SKI), kaidah dasar materi.',
            ],
            [
                'nama_metode'           => 'Diskusi Kelompok (Group Discussion)',
                'slug'                  => 'diskusi-kelompok',
                'deskripsi'             => 'Metode bertukar pikiran, gagasan, dan argumen dalam kelompok kecil heterogen untuk membedah masalah secara demokratis.',
                'langkah_langkah'       => "1. Guru menyajikan rumusan masalah atau studi kasus\n2. Siswa dibagi ke kelompok kecil 4–5 orang secara heterogen\n3. Penunjukan ketua diskusi dan notulis\n4. Diskusi dan eksplorasi solusi bersama\n5. Presentasi hasil dan tanggapan antarkelompok\n6. Klarifikasi dan simpulan bersama guru",
                'kelebihan'             => 'Melatih berpikir kritis, kolaborasi, toleransi, dan komunikasi publik.',
                'kekurangan'            => 'Bisa didominasi siswa vokal jika peran tidak dibagi jelas.',
                'rekomendasi_penerapan' => 'Kajian isu sosial moral, perbandingan dalil, etika pergaulan.',
            ],
            [
                'nama_metode'           => 'Tanya Jawab Kritis (Socratic Questioning / Q&A)',
                'slug'                  => 'tanya-jawab-kritis',
                'deskripsi'             => 'Dialog dua arah melalui rangkaian pertanyaan bertingkat (HOTS) untuk merangsang nalar analitis dan mengungkap miskonsepsi.',
                'langkah_langkah'       => "1. Guru melontarkan pertanyaan pemantik HOTS\n2. Memberi jeda waktu berpikir (wait time 3–5 detik)\n3. Meminta siswa menyampaikan argumen\n4. Memantulkan jawaban ke siswa lain untuk konfirmasi/tanggapan santun\n5. Menyimpulkan temuan dialog bersama",
                'kelebihan'             => 'Mengaktifkan konsentrasi kelas dan mendeteksi miskonsepsi seketika.',
                'kekurangan'            => 'Siswa pemalu bisa canggung bila suasana belum suportif.',
                'rekomendasi_penerapan' => 'Apersepsi, pendalaman makna konsep, hikmah syariat dan akhlak.',
            ],
            [
                'nama_metode'           => 'Demonstrasi & Pemodelan (Demonstration & Modeling)',
                'slug'                  => 'demonstrasi-pemodelan',
                'deskripsi'             => 'Memperagakan secara nyata suatu proses, gerakan ibadah, atau keterampilan teknis yang disaksikan langsung seluruh siswa.',
                'langkah_langkah'       => "1. Menjelaskan tujuan dan indikator keterampilan\n2. Mempraktikkan langkah demi langkah secara jelas\n3. Menunjukkan titik kritis dan kesalahan umum\n4. Perwakilan siswa mengulang peragaan (peer modeling)\n5. Seluruh siswa mempraktikkan terbimbing",
                'kelebihan'             => 'Mengurangi kesalahpahaman verbal abstrak dan mudah ditiru.',
                'kekurangan'            => 'Membutuhkan alat peraga dan pengaturan ruang yang baik.',
                'rekomendasi_penerapan' => 'Praktik wudhu, tayamum, sholat jenazah, manasik haji, praktikum teknik.',
            ],
            [
                'nama_metode'           => 'Simulasi & Bermain Peran (Role Playing)',
                'slug'                  => 'simulasi-bermain-peran',
                'deskripsi'             => 'Penghayatan peran sosial di mana siswa memerankan tokoh atau skenario nyata untuk mengasah empati dan pemecahan konflik.',
                'langkah_langkah'       => "1. Menentukan topik dan skenario peran kontekstual\n2. Penetapan pemeran dan pengamat aktif\n3. Pelaksanaan simulasi peran di depan kelas\n4. Evaluasi pada titik klimaks masalah\n5. Refleksi perasaan dan penarikan nilai karakter",
                'kelebihan'             => 'Membangun empati, kecerdasan emosional, dan pemahaman aplikatif.',
                'kekurangan'            => 'Memerlukan waktu lebih panjang dan kontrol suasana kelas.',
                'rekomendasi_penerapan' => 'Akad jual beli syariah, musyawarah, mediasi konflik, adab sosial.',
            ],
            [
                'nama_metode'           => 'Talaqqi & Musyafahah (Sorogan / Bandongan)',
                'slug'                  => 'talaqqi-musyafahah',
                'deskripsi'             => 'Metode khas pendidikan Al-Qur\'an dan pesantren: murid menyimak lalu membaca langsung di hadapan guru dengan koreksi makhraj & tajwid seketika.',
                'langkah_langkah'       => "1. Guru melafalkan ayat/bacaan dengan makhraj dan tajwid fasih (Talaqqi)\n2. Murid mencermati gerakan bibir dan bunyi bacaan (Musyafahah)\n3. Murid menirukan berulang secara klasikal dan individu\n4. Murid menyetorkan bacaan/hafalan bergantian (Sorogan)\n5. Guru memberi koreksi dan pengesahan kelancaran",
                'kelebihan'             => 'Menjamin ketepatan makharijul huruf, tajwid, dan sanad bacaan.',
                'kekurangan'            => 'Membutuhkan alokasi waktu intensif per siswa.',
                'rekomendasi_penerapan' => 'Tahsin Al-Qur\'an, hafalan juz 30, hadits pilihan, pembacaan dalil naqli.',
            ],
            [
                'nama_metode'           => 'Tutor Sebaya (Peer Teaching)',
                'slug'                  => 'tutor-sebaya',
                'deskripsi'             => 'Peserta didik yang sudah mahir mendampingi dan membantu rekan sebayanya yang masih membutuhkan bimbingan tambahan.',
                'langkah_langkah'       => "1. Identifikasi siswa mahir sebagai tutor sebaya\n2. Pembekalan singkat etika dan cara membimbing\n3. Pembagian kelompok kecil (1 tutor : 2–3 rekan)\n4. Sesi belajar bersama dan latihan terbimbing\n5. Guru berkeliling memvalidasi pemahaman",
                'kelebihan'             => 'Suasana lebih santai, melatih empati tutor dan kepercayaan diri teman.',
                'kekurangan'            => 'Perlu validasi guru agar penjelasan tutor tetap akurat.',
                'rekomendasi_penerapan' => 'Latihan tajwid, perhitungan zakat/waris, latihan soal bertingkat.',
            ],
            [
                'nama_metode'           => 'Resitasi & Penugasan Portofolio (Recitation & Assignment)',
                'slug'                  => 'resitasi-portofolio',
                'deskripsi'             => 'Pemberian tugas mandiri atau kelompok terukur yang hasilnya dipertanggungjawabkan dalam bentuk resume, esai, atau portofolio karya.',
                'langkah_langkah'       => "1. Pemberian panduan tugas dan rubrik penilaian transparan\n2. Eksplorasi referensi buku atau sumber digital terpercaya\n3. Penyusunan resume, esai, atau karya portofolio\n4. Pengumpulan dan pertanggungjawaban singkat di kelas\n5. Umpan balik korektif dan apresiasi guru",
                'kelebihan'             => 'Menumbuhkan kemandirian belajar, disiplin, dan literasi.',
                'kekurangan'            => 'Rentan salin-tempel jika tugas tidak kontekstual personal.',
                'rekomendasi_penerapan' => 'Biografi tokoh ulama, ringkasan tema fiqih, jurnal ibadah.',
            ],
            [
                'nama_metode'           => 'Karya Wisata / Outing Class (Field Trip)',
                'slug'                  => 'karya-wisata',
                'deskripsi'             => 'Pembelajaran langsung di luar kelas untuk mengamati objek studi autentik di lapangan secara nyata.',
                'langkah_langkah'       => "1. Perencanaan lokasi, tujuan belajar, dan keselamatan\n2. Pembekalan lembar observasi siswa\n3. Kunjungan lapangan dan wawancara narasumber\n4. Pencatatan data dan dokumentasi visual\n5. Penyusunan laporan dan refleksi makna",
                'kelebihan'             => 'Memberikan pengalaman nyata yang sangat berkesan dan menghilangkan jenuh.',
                'kekurangan'            => 'Memerlukan perizinan, biaya, dan manajemen keamanan ekstra.',
                'rekomendasi_penerapan' => 'Masjid bersejarah, museum, BAZNAS, panti asuhan, industri/UMKM.',
            ],
            [
                'nama_metode'           => 'Drill & Practice (Latihan & Pembiasaan)',
                'slug'                  => 'drill-and-practice',
                'deskripsi'             => 'Latihan terstruktur berulang untuk menanamkan hafalan, ketangkasan prosedural, dan kebiasaan akhlak yang melekat kuat.',
                'langkah_langkah'       => "1. Penjelasan target ketepatan dan kelancaran\n2. Contoh standar baku dari guru\n3. Latihan pengulangan berkala terstruktur\n4. Koreksi langsung atas kesalahan berulang\n5. Evaluasi kecepatan dan ketepatan unjuk kerja",
                'kelebihan'             => 'Mengokohkan memori jangka panjang dan refleks keterampilan.',
                'kekurangan'            => 'Dapat terasa monoton jika tanpa variasi permainan/apresiasi.',
                'rekomendasi_penerapan' => 'Hafalan doa & surat pendek, kaligrafi Arab, latihan rumus/soal.',
            ],
            [
                'nama_metode'           => 'Mind Mapping & Pemetaan Konsep Visual',
                'slug'                  => 'mind-mapping',
                'deskripsi'             => 'Pengorganisasian materi secara visual menggunakan ide pokok di tengah, cabang subtopik, kata kunci, simbol, dan warna.',
                'langkah_langkah'       => "1. Menuliskan tema utama di pusat kertas/kanvas digital\n2. Menarik cabang utama untuk subtopik esensial\n3. Menambahkan ranting kata kunci dan ikon visual\n4. Membedakan kategori cabang dengan warna\n5. Mempresentasikan alur peta konsep",
                'kelebihan'             => 'Memudahkan pemahaman struktur materi padat dan daya ingat visual.',
                'kekurangan'            => 'Membutuhkan adaptasi awal bagi siswa yang terbiasa mencatat linear.',
                'rekomendasi_penerapan' => 'Cabang iman (Syu\'abul Iman), struktur hukum waris, silsilah sejarah.',
            ],
            [
                'nama_metode'           => 'Debat Aktif (Active Debate)',
                'slug'                  => 'debat-aktif',
                'deskripsi'             => 'Adu argumentasi terstruktur antara tim pro dan kontra mengenai isu aktual berbasis dalil, data empiris, dan etika berikhtilaf.',
                'langkah_langkah'       => "1. Penetapan mosi aktual dan relevan\n2. Pembagian tim pro, kontra, moderator, dan perumus\n3. Riset cepat dalil dan data pendukung (15 menit)\n4. Babak argumen pokok, sanggahan santun, dan penutup\n5. Klarifikasi konsep serta kesimpulan bijak dari guru",
                'kelebihan'             => 'Melatih public speaking, nalar kritis, riset bukti, dan adab berbeda pendapat.',
                'kekurangan'            => 'Perlu moderasi tegas agar tetap objektif dan santun.',
                'rekomendasi_penerapan' => 'Fiqih muamalah kontemporer, etika digital, isu sosial remaja.',
            ],
            [
                'nama_metode'           => 'Eksperimen / Praktikum Ilmiah (Scientific Experiment)',
                'slug'                  => 'eksperimen-ilmiah',
                'deskripsi'             => 'Pengujian langsung variabel untuk mengamati reaksi/fenomena nyata dan membuktikan prinsip ilmiah secara empiris.',
                'langkah_langkah'       => "1. Penjelasan hipotesis dan prosedur keselamatan (K3)\n2. Pembagian alat, bahan, dan Lembar Kerja Praktikum\n3. Pelaksanaan pengujian dan pencatatan data riil\n4. Analisis perbandingan data dengan teori\n5. Penyusunan laporan praktikum dan kesimpulan",
                'kelebihan'             => 'Menanamkan sikap ilmiah objektif dan pembuktian nyata.',
                'kekurangan'            => 'Memerlukan sarana lab, bahan uji, dan manajemen waktu ketat.',
                'rekomendasi_penerapan' => 'Uji kehalalan pangan, praktikum sains/IPA, proyek rekayasa.',
            ],
            [
                'nama_metode'           => 'Brainstorming (Curah Pendapat Bebas)',
                'slug'                  => 'brainstorming',
                'deskripsi'             => 'Pembangkitan gagasan kreatif secara bebas tanpa kritik di awal untuk menjaring sebanyak mungkin alternatif solusi.',
                'langkah_langkah'       => "1. Pemaparan persoalan yang membutuhkan ide kreatif\n2. Kesepakatan aturan emas: dilarang mengkritik ide saat fase curah\n3. Pengumpulan ide bebas secara lisan/sticky notes\n4. Pencatatan seluruh gagasan di papan/kanvas\n5. Pengelompokan dan seleksi ide terbaik bersama",
                'kelebihan'             => 'Mendorong partisipasi 100% siswa dan kreativitas tanpa takut salah.',
                'kekurangan'            => 'Bisa melebar ke luar topik jika fasilitator tidak mengarahkan.',
                'rekomendasi_penerapan' => 'Perencanaan kegiatan PHBI, ide dakwah digital, proyek P5.',
            ],
            [
                'nama_metode'           => 'Studi Kasus (Case Study Analysis)',
                'slug'                  => 'studi-kasus',
                'deskripsi'             => 'Penelaahan mendalam terhadap peristiwa nyata atau simulasi untuk mengidentifikasi akar masalah, dampak, dan solusi tepat.',
                'langkah_langkah'       => "1. Pembagian teks berita, narasi, atau video kasus nyata\n2. Pembacaan kronologi dan pemetaan pihak terlibat\n3. Analisis 5W1H dengan landasan teori/dalil dan etika\n4. Perumusan rekomendasi solusi dan pencegahan\n5. Presentasi telaah kasus dan komitmen bersama",
                'kelebihan'             => 'Melatih analisis HOTS, kepekaan sosial, dan penalaran kontekstual.',
                'kekurangan'            => 'Menuntut kemampuan literasi bacaan yang cukup baik.',
                'rekomendasi_penerapan' => 'Anti-perundungan (bullying), hoaks media sosial, etika profesi.',
            ],

            // =========================================================================
            // 21 METODE PEMBELAJARAN TAMBAHAN LENGKAP
            // =========================================================================
            [
                'nama_metode'           => 'Snowball Throwing (Bola Salju Pertanyaan)',
                'slug'                  => 'snowball-throwing',
                'deskripsi'             => 'Metode belajar aktif-kolaboratif di mana siswa menuliskan pertanyaan di kertas, meremasnya seperti bola salju, lalu melemparkannya untuk dijawab teman lain.',
                'langkah_langkah'       => "1. Guru memaparkan materi pokok secara ringkas\n2. Pembentukan kelompok dan pemanggilan ketua kelompok untuk menerima penjelasan khusus\n3. Ketua kembali ke kelompok dan menjelaskan materi kepada anggota\n4. Tiap siswa menuliskan 1 pertanyaan di kertas lalu membentuknya menjadi bola salju\n5. Bola dilempar bergiliran; siswa yang mendapat bola menjawab pertanyaan di dalamnya\n6. Evaluasi, klarifikasi, dan penutup bersama guru",
                'kelebihan'             => 'Mencairkan suasana kelas, melatih keberanian bertanya & menjawab secara spontan.',
                'kekurangan'            => 'Perlu pengaturan kelas agar lemparan kertas tetap tertib dan fokus.',
                'rekomendasi_penerapan' => 'Reviu materi akhir bab, pendalaman sejarah Islam, latihan pemahaman konsep.',
            ],
            [
                'nama_metode'           => 'Gallery Walk (Pameran Berjalan / Kunjung Karya)',
                'slug'                  => 'gallery-walk',
                'deskripsi'             => 'Metode presentasi aktif di mana tiap kelompok memajang hasil karyanya di dinding kelas lalu seluruh kelompok berkeliling mengamati dan memberi umpan balik.',
                'langkah_langkah'       => "1. Tiap kelompok membuat karya visual (poster, peta konsep, infografis) atas subtopiknya\n2. Hasil karya ditempel di area dinding kelas sebagai stasiun pameran\n3. Satu anggota berjaga sebagai pemandu pos, lainnya berkeliling mengunjungi pos kelompok lain\n4. Pengunjung mencatat poin penting dan menempelkan sticky notes umpan balik/pertanyaan\n5. Semua kembali ke kelompok asal untuk membaca masukan dan menyimpulkan pembelajaran",
                'kelebihan'             => 'Melatih apresiasi karya, mobilitas aktif (kinestetik), dan kolaborasi merata.',
                'kekurangan'            => 'Membutuhkan ruang gerak kelas dan alat tempel/kertas plano.',
                'rekomendasi_penerapan' => 'Pameran proyek P5, kajian tokoh ulama Nusantara, perbandingan mazhab/konsep.',
            ],
            [
                'nama_metode'           => 'Talking Stick (Tongkat Bicara)',
                'slug'                  => 'talking-stick',
                'deskripsi'             => 'Metode permainan edukatif menggunakan tongkat yang digilir sambil diiringi musik/shalawat; siswa pemegang tongkat saat musik berhenti menjawab pertanyaan.',
                'langkah_langkah'       => "1. Guru menjelaskan materi inti dan memberi kesempatan siswa membaca ulang ringkasan\n2. Guru menyiapkan tongkat ringan dan daftar pertanyaan esensial\n3. Tongkat digulirkan dari satu siswa ke siswa lain sambil diiringi musik/nasyid singkat\n4. Saat musik berhenti, pemegang tongkat menjawab pertanyaan guru (boleh dibantu 1 clue teman)\n5. Guru memberi apresiasi, meluruskan jawaban, dan melanjutkan putaran hingga merata",
                'kelebihan'             => 'Menjaga kesiapsiagaan seluruh siswa dan menciptakan suasana belajar yang gembira (joyful).',
                'kekurangan'            => 'Siswa yang gugup perlu pendampingan agar tidak merasa dipermalukan.',
                'rekomendasi_penerapan' => 'Evaluasi formatif ringan, cek hafalan istilah, apersepsi & penutup pertemuan.',
            ],
            [
                'nama_metode'           => 'Card Sort (Pilah & Sortir Kartu Konsep)',
                'slug'                  => 'card-sort',
                'deskripsi'             => 'Metode aktif memilah dan mengelompokkan kartu berisi contoh, hukum, atau konsep ke dalam kategori induk yang tepat secara kolaboratif.',
                'langkah_langkah'       => "1. Guru menyiapkan kartu induk (kategori) dan puluhan kartu rincian konsep secara acak\n2. Tiap siswa atau kelompok menerima kartu acak untuk dianalisis\n3. Siswa bergerak mencari kategori yang tepat dan mengelompokkan kartu secara kolaboratif\n4. Tiap kelompok kategori mempresentasikan alasan pengelompokan kartunya\n5. Guru memverifikasi ketepatan klasifikasi dan merangkum kaidah pembedanya",
                'kelebihan'             => 'Sangat efektif memperkuat kemampuan klasifikasi dan pembedaan konsep yang mirip.',
                'kekurangan'            => 'Membutuhkan persiapan cetak/pembuatan kartu sebelum pelajaran.',
                'rekomendasi_penerapan' => 'Hukum bacaan tajwid, klasifikasi najis/hadas, pembagian hukum taklifi, taksonomi.',
            ],
            [
                'nama_metode'           => 'Fishbowl Discussion (Diskusi Akuarium)',
                'slug'                  => 'fishbowl-discussion',
                'deskripsi'             => 'Metode diskusi dua lingkaran: lingkaran dalam berdiskusi intensif membahas isu, sementara lingkaran luar mengamati lalu bertukar peran.',
                'langkah_langkah'       => "1. Menyusun kursi menjadi dua lingkaran konsentris (lingkaran dalam 5–6 siswa, lingkaran luar pengamat)\n2. Lingkaran dalam mendiskusikan topik/dilema secara mendalam selama 10–15 menit\n3. Lingkaran luar mencatat kualitas argumen, dalil, dan etika komunikasi peserta dalam\n4. Pertukaran posisi (atau mekanisme kursi kosong bagi pengamat yang ingin masuk berargumen)\n5. Refleksi kelas bersama guru mengenai isi diskusi dan keterampilan berdialog",
                'kelebihan'             => 'Mencegah keriuhan pada kelas besar dan melatih keterampilan menyimak aktif.',
                'kekurangan'            => 'Membutuhkan pengaturan tempat duduk melingkar.',
                'rekomendasi_penerapan' => 'Diskusi isu etika remaja, toleransi beragama, analisis wacana kritis.',
            ],
            [
                'nama_metode'           => 'Membaca Terbimbing (Guided Reading / SQ3R)',
                'slug'                  => 'guided-reading-sq3r',
                'deskripsi'             => 'Metode penguatan literasi membaca melalui tahapan Survey, Question, Read, Recite, dan Review agar siswa memahami bacaan mendalam.',
                'langkah_langkah'       => "1. Survey: Siswa memindai judul, subjudul, gambar, dan kata kunci teks bacaan\n2. Question: Siswa mengubah subjudul menjadi pertanyaan panduan membaca\n3. Read: Membaca aktif teks untuk menemukan jawaban dari pertanyaan yang dibuat\n4. Recite: Menuliskan kembali atau menjelaskan inti bacaan dengan bahasa sendiri\n5. Review: Meninjau ulang keseluruhan catatan bersama guru untuk memastikan ketepatan",
                'kelebihan'             => 'Meningkatkan daya serap literasi dan kemandirian memahami buku teks panjang.',
                'kekurangan'            => 'Memerlukan latihan bertahap bagi siswa yang kebiasaan membacanya rendah.',
                'rekomendasi_penerapan' => 'Tafsir tematik, sejarah peradaban Islam, analisis artikel ilmiah dan modul bacaan.',
            ],
            [
                'nama_metode'           => 'Storytelling / Kisah Inspiratif (Qishah & Hikayah)',
                'slug'                  => 'storytelling-qishah',
                'deskripsi'             => 'Metode bertutur kisah nyata, sirah nabawiyah, kisah sahabat, atau narasi inspiratif untuk menyentuh hati (afektif) dan menanamkan ibrah.',
                'langkah_langkah'       => "1. Memilih kisah autentik yang selaras dengan tujuan pembelajaran dan usia siswa\n2. Menyampaikan narasi secara ekspresif dengan intonasi, jeda dramatis, atau ilustrasi\n3. Mengajak siswa menebak sikap tokoh pada momen kritis cerita\n4. Menggali ibrah (pelajaran hikmah) bersama melalui pertanyaan reflektif\n5. Mengaitkan pesan kisah dengan perilaku nyata siswa masa kini",
                'kelebihan'             => 'Sangat kuat menyentuh sisi emosional-spiritual dan mudah diingat sepanjang hayat.',
                'kekurangan'            => 'Menuntut keterampilan bertutur guru agar tidak terasa seperti ceramah biasa.',
                'rekomendasi_penerapan' => 'Sirah Nabawiyah, keteladanan sahabat & ulama, pembinaan akhlak karimah.',
            ],
            [
                'nama_metode'           => 'Uswah Hasanah / Keteladanan (Exemplary Modeling)',
                'slug'                  => 'uswah-hasanah-keteladanan',
                'deskripsi'             => 'Metode pendidikan karakter paling efektif melalui contoh sikap, ucapan, kedisiplinan, dan akhlak nyata pendidik serta figur teladan.',
                'langkah_langkah'       => "1. Guru menampilkan perilaku teladan secara konsisten (salam, santun, tepat waktu, jujur)\n2. Menghadirkan profil tokoh inspiratif nyata dari lingkungan atau sejarah\n3. Mengajak siswa mengamati ciri perilaku terpuji dan dampak positifnya\n4. Memberi ruang siswa mempraktikkan sikap teladan dalam interaksi kelas\n5. Memberikan penguatan positif atas perilaku baik yang ditunjukkan siswa",
                'kelebihan'             => 'Membangun karakter autentik jauh lebih efektif daripada sekadar nasihat verbal.',
                'kekurangan'            => 'Menuntut konsistensi keteladanan penuh dari pendidik dan lingkungan sekolah.',
                'rekomendasi_penerapan' => 'Pembentukan Dimensi Profil Lulusan, karakter mulia, dan adab terhadap guru & orang tua.',
            ],
            [
                'nama_metode'           => 'Pembiasaan & Mutaba\'ah (Habituation & Tracking)',
                'slug'                  => 'pembiasaan-mutabaah',
                'deskripsi'             => 'Metode pembentukan karakter melalui praktik perilaku positif terprogram secara rutin yang dipantau lewat lembar mutaba\'ah harian/mingguan.',
                'langkah_langkah'       => "1. Menyepakati target pembiasaan konkret yang realistis (misal: tilawah harian, sholat dhuha, 5S)\n2. Menjelaskan makna dan keutamaan amalan agar tumbuh kesadaran (bukan keterpaksaan)\n3. Mencatat pelaksanaan harian secara jujur pada buku/aplikasi Mutaba'ah\n4. Evaluasi berkala mingguan dan berbagi tantangan bersama guru\n5. Apresiasi konsistensi serta motivasi untuk menjaga istiqamah",
                'kelebihan'             => 'Mengubah pengetahuan teoretis menjadi kebiasaan akhlak dan ibadah yang permanen.',
                'kekurangan'            => 'Membutuhkan pendampingan berkelanjutan dan sinergi dengan orang tua.',
                'rekomendasi_penerapan' => 'Sholat berjamaah, tadarus Al-Qur\'an, sedekah Jumat, disiplin & kebersihan.',
            ],
            [
                'nama_metode'           => 'Mau\'izhah Hasanah & Refleksi Makna (Reflective Advising)',
                'slug'                  => 'mauizhah-hasanah',
                'deskripsi'             => 'Penyampaian nasihat penuh kasih sayang, hikmah, dan sentuhan kalbu untuk menguatkan kesadaran moral dan spiritual peserta didik.',
                'langkah_langkah'       => "1. Membangun suasana kelas yang hangat, tenang, dan penuh penghargaan\n2. Menyampaikan pesan hikmah dengan bahasa santun, empatik, dan menyentuh realitas siswa\n3. Menguatkan dengan ayat, hadits, atau perumpamaan yang mudah dicerna\n4. Memberikan jeda hening untuk muhasabah pribadi\n5. Mengajak siswa merumuskan niat perbaikan diri yang sederhana dan nyata",
                'kelebihan'             => 'Menyentuh kesadaran batin tanpa menggurui dan mempererat ikatan guru-murid.',
                'kekurangan'            => 'Kurang efektif bila terlalu panjang atau disampaikan dengan nada menghakimi.',
                'rekomendasi_penerapan' => 'Penutup pembelajaran PAI, pembinaan akhlak, bimbingan karakter dan konseling.',
            ],
            [
                'nama_metode'           => 'Wawancara Narasumber (Interview / Guest Speaker)',
                'slug'                  => 'wawancara-narasumber',
                'deskripsi'             => 'Metode belajar dengan menggali informasi langsung dari praktisi, tokoh masyarakat, ulama, atau ahli profesi melalui tanya jawab terstruktur.',
                'langkah_langkah'       => "1. Penentuan narasumber relevan (hadir di kelas, daring, atau kunjungan)\n2. Siswa menyusun daftar pertanyaan wawancara terstruktur bersama guru\n3. Pelaksanaan sesi paparan singkat narasumber dan wawancara aktif\n4. Pencatatan hasil wawancara dan dokumentasi pokok temuan\n5. Penyusunan ringkasan serta refleksi relevansi materi dengan dunia nyata",
                'kelebihan'             => 'Menghadirkan wawasan praktis terkini dan meningkatkan kepercayaan diri komunikasi.',
                'kekurangan'            => 'Memerlukan koordinasi jadwal dan persiapan teknis narasumber.',
                'rekomendasi_penerapan' => 'Ekonomi syariah (praktisi bank syariah), zakat/wakaf, kewirausahaan, karier.',
            ],
            [
                'nama_metode'           => 'Observasi Langsung (Direct Observation)',
                'slug'                  => 'observasi-langsung',
                'deskripsi'             => 'Pengamatan terencana terhadap fenomena alam, sosial, atau praktik di lingkungan sekitar menggunakan instrumen lembar observasi.',
                'langkah_langkah'       => "1. Penentuan objek observasi dan indikator yang diamati\n2. Pembagian lembar observasi terstruktur (ceklist & catatan lapangan)\n3. Pelaksanaan pengamatan objektif di lingkungan sekolah/sekitar\n4. Pengolahan dan klasifikasi hasil catatan observasi\n5. Presentasi temuan dan penarikan simpulan berbasis fakta",
                'kelebihan'             => 'Melatih ketelitian, objektivitas ilmiah, dan kepekaan terhadap lingkungan.',
                'kekurangan'            => 'Memerlukan panduan indikator jelas agar pengamatan tidak bias.',
                'rekomendasi_penerapan' => 'Pengamatan perilaku sosial, ekologi/kebersihan, sarana ibadah, gejala sains.',
            ],
            [
                'nama_metode'           => 'Simposium & Panel Diskusi (Panel Discussion)',
                'slug'                  => 'simposium-panel-diskusi',
                'deskripsi'             => 'Forum penyajian beberapa sudut pandang oleh panelis siswa yang dipandu moderator, diikuti sesi dialog kritis dengan audiens kelas.',
                'langkah_langkah'       => "1. Menetapkan topik multidimensi dan membagi 3–4 peran panelis dengan sudut pandang berbeda\n2. Penunjukan moderator dan notulis forum\n3. Tiap panelis memaparkan ulasan singkat (3–5 menit) secara bergiliran\n4. Sesi tanya jawab terarah antara audiens kelas dan panelis\n5. Perumusan sintesis forum oleh notulis dan penguatan guru",
                'kelebihan'             => 'Menampilkan perspektif beragam secara terstruktur dan melatih kepemimpinan forum.',
                'kekurangan'            => 'Membutuhkan persiapan materi yang matang bagi para panelis.',
                'rekomendasi_penerapan' => 'Kajian moderasi beragama, isu global, perspektif lintas disiplin di SMA/MA/SMK.',
            ],
            [
                'nama_metode'           => 'Jurnal Reflektif (Reflective Journaling)',
                'slug'                  => 'jurnal-reflektif',
                'deskripsi'             => 'Metode penulisan catatan refleksi pribadi (model 3-2-1 atau 4F: Facts, Feelings, Findings, Future) untuk menguatkan metakognisi dan pemaknaan belajar.',
                'langkah_langkah'       => "1. Guru memberikan 3–4 pertanyaan pemandu refleksi (apa yang dipelajari, perasaan, tantangan, rencana aksi)\n2. Siswa menuliskan refleksi jujur selama 5–10 menit di akhir sesi\n3. Beberapa relawan berbagi refleksi singkat jika berkenan\n4. Guru membaca jurnal untuk memahami kesulitan dan perkembangan batin siswa\n5. Pemberian umpan balik personal yang hangat dan menumbuhkan",
                'kelebihan'             => 'Memperdalam pemaknaan personal (Deep Learning) dan memberi suara bagi siswa pendiam.',
                'kekurangan'            => 'Membutuhkan waktu guru untuk membaca dan menanggapi catatan siswa.',
                'rekomendasi_penerapan' => 'Penutup setiap modul ajar, proyek P5, kajian akhlak dan pengembangan diri.',
            ],
            [
                'nama_metode'           => 'Kuis Interaktif Digital / Gamifikasi (Interactive Quiz)',
                'slug'                  => 'kuis-interaktif-digital',
                'deskripsi'             => 'Evaluasi formatif menyenangkan menggunakan kuis cepat berbasis skor, waktu, atau perangkat digital (Ilmuna CBT/Quizizz/Kahoot) untuk umpan balik seketika.',
                'langkah_langkah'       => "1. Menyiapkan 5–10 butir soal formatif ringkas berjenjang\n2. Menjelaskan aturan main dan akses kuis\n3. Siswa mengerjakan kuis secara interaktif dengan umpan balik skor langsung\n4. Membahas 2–3 soal yang paling banyak dijawab keliru bersama kelas\n5. Memberikan apresiasi atas peningkatan skor dan partisipasi",
                'kelebihan'             => 'Meningkatkan antusiasme kelas dan memetakan miskonsepsi secara real-time.',
                'kekurangan'            => 'Bergantung pada ketersediaan perangkat/jaringan jika memakai mode daring.',
                'rekomendasi_penerapan' => 'Cek pemahaman akhir sesi, pemanasan apersepsi, reviu pra-asesmen sumatif.',
            ],
            [
                'nama_metode'           => 'Index Card Match (Mencocokkan Kartu Indeks)',
                'slug'                  => 'index-card-match',
                'deskripsi'             => 'Metode tinjau ulang materi dengan memasangkan kartu indeks berisi pertanyaan dan jawaban secara aktif lalu memverifikasinya di depan kelas.',
                'langkah_langkah'       => "1. Menyiapkan kartu indeks berjumlah genap (separuh pertanyaan, separuh jawaban)\n2. Mengocok dan membagikan satu kartu indeks kepada tiap siswa\n3. Siswa mencari pasangan kartu yang cocok dan duduk berdekatan\n4. Tiap pasangan membacakan pertanyaan agar dijawab kelompok lain sebelum membacakan jawabannya\n5. Klarifikasi dan rangkuman seluruh materi bersama guru",
                'kelebihan'             => 'Menghidupkan sesi reviu materi yang biasanya membosankan.',
                'kekurangan'            => 'Membutuhkan jumlah kartu yang tepat sesuai kehadiran siswa.',
                'rekomendasi_penerapan' => 'Pengulangan istilah fiqih/akidah, kosakata Bahasa Arab, pasangan dalil & arti.',
            ],
            [
                'nama_metode'           => 'Everyone Is a Teacher Here (Semua Adalah Guru)',
                'slug'                  => 'everyone-is-a-teacher-here',
                'deskripsi'             => 'Metode partisipasi merata di mana setiap siswa membuat satu pertanyaan penting lalu secara acak menjawab dan menjelaskan pertanyaan milik temannya.',
                'langkah_langkah'       => "1. Bagikan kartu kosong; tiap siswa menulis 1 pertanyaan tentang materi yang baru dipelajari\n2. Kumpulkan seluruh kartu, kocok, lalu bagikan kembali secara acak (pastikan tidak mendapat kartu sendiri)\n3. Beri waktu siswa membaca dan menyiapkan jawaban terbaik atas kartu yang diterimanya\n4. Minta beberapa siswa membacakan pertanyaan dan menjelaskannya layaknya seorang guru\n5. Siswa lain boleh menambahkan, lalu guru memberi penguatan akhir",
                'kelebihan'             => 'Melibatkan 100% siswa secara aktif dan menumbuhkan rasa percaya diri mengajar.',
                'kekurangan'            => 'Pertanyaan siswa terkadang terlalu mudah atau ambigu tanpa rambu-rambu.',
                'rekomendasi_penerapan' => 'Pendalaman materi konsep, reviu bab, diskusi pemecahan masalah.',
            ],
            [
                'nama_metode'           => 'Concept Attainment (Pencapaian Konsep Contoh vs Non-Contoh)',
                'slug'                  => 'concept-attainment',
                'deskripsi'             => 'Metode berpikir induktif dengan membandingkan daftar "Contoh (Ya)" dan "Bukan Contoh (Tidak)" agar siswa menemukan ciri esensial konsep secara mandiri.',
                'langkah_langkah'       => "1. Guru menyajikan tabel dua kolom: Contoh (Ya) dan Non-Contoh (Tidak) tanpa menyebut nama konsep dulu\n2. Siswa mengamati pola kesamaan atribut pada kolom Contoh\n3. Siswa mengajukan hipotesis definisi konsep dan mengujinya pada contoh baru\n4. Siswa membuat sendiri contoh tambahan untuk membuktikan pemahamannya\n5. Guru menegaskan nama konsep resmi dan menganalisis proses berpikir siswa",
                'kelebihan'             => 'Mengasah ketajaman analisis konsep dan mencegah miskonsepsi definisi.',
                'kekurangan'            => 'Memerlukan penyusunan contoh dan non-contoh yang benar-benar kontras dan tepat.',
                'rekomendasi_penerapan' => 'Membedakan halal vs haram, riba vs jual beli, hukum tajwid, klasifikasi bahasa/sains.',
            ],
            [
                'nama_metode'           => 'Problem Posing (Pengajuan Masalah oleh Siswa)',
                'slug'                  => 'problem-posing',
                'deskripsi'             => 'Metode melatih kreativitas dan nalar tingkat tinggi dengan meminta siswa merancang sendiri soal atau skenario masalah dari stimulus yang diberikan.',
                'langkah_langkah'       => "1. Guru menyajikan data, gambar, fenomena, atau kasus terbuka sebagai stimulus\n2. Siswa diminta merumuskan 1–2 pertanyaan/soal menantang berdasarkan stimulus tersebut\n3. Siswa bertukar soal dengan teman atau kelompok lain untuk dipecahkan\n4. Pembuat soal mengecek dan mendiskusikan langkah penyelesaian bersama penjawab\n5. Guru membahas soal-soal paling kreatif dan menguatkan konsep inti",
                'kelebihan'             => 'Mendorong kemampuan mencipta (C6 Bloom) dan pemahaman struktur masalah mendalam.',
                'kekurangan'            => 'Membutuhkan bimbingan awal agar soal yang dibuat siswa bermakna dan terukur.',
                'rekomendasi_penerapan' => 'Hitungan zakat & mawaris, soal cerita matematika/sains, analisis kasus syariah.',
            ],
            [
                'nama_metode'           => 'Studi Literatur & Telaah Kitab / Tafsir (Literature Review)',
                'slug'                  => 'studi-literatur-telaah-kitab',
                'deskripsi'             => 'Metode pengkajian sistematis sumber rujukan otoritatif (buku teks, kitab tafsir/hadits, jurnal ilmiah) untuk menyusun sintesis akademik yang valid.',
                'langkah_langkah'       => "1. Penetapan fokus topik kajian dan daftar sumber rujukan terpercaya\n2. Siswa menelusuri dan mencatat kutipan kunci serta sumber rujukannya\n3. Membandingkan pandangan dari minimal 2 sumber untuk melihat kelengkapan sudut pandang\n4. Menyusun ikhtisar kajian tertulis yang terstruktur beserta daftar rujukan\n5. Diskusi penguatan dan validasi ketepatan kutipan bersama guru",
                'kelebihan'             => 'Membudayakan literasi akademik, validitas referensi, dan anti-hoaks.',
                'kekurangan'            => 'Memerlukan akses perpustakaan atau bahan rujukan digital terkurasi.',
                'rekomendasi_penerapan' => 'Kajian tafsir Al-Qur\'an, syarah hadits, riset sejarah, karya tulis ilmiah.',
            ],
            [
                'nama_metode'           => 'Presentasi Multimedia & Infografis (Visual Presentation)',
                'slug'                  => 'presentasi-multimedia-infografis',
                'deskripsi'             => 'Metode komunikasi gagasan dengan mengubah materi kompleks menjadi slide visual, poster infografis, atau video pendek lalu dipresentasikan di kelas.',
                'langkah_langkah'       => "1. Siswa merangkum poin-poin inti materi dan menyusun alur cerita visual\n2. Merancang infografis, slide presentasi, atau video edukasi singkat\n3. Melatih pembagian peran penyaji dan manajemen durasi presentasi\n4. Menyajikan karya di hadapan kelas diikuti sesi tanya jawab audiens\n5. Umpan balik rubrik konten, desain visual, dan komunikasi publik dari guru",
                'kelebihan'             => 'Mengasah literasi digital, kreativitas visual, dan keterampilan komunikasi abad 21.',
                'kekurangan'            => 'Perlu rambu fokus konten agar siswa tidak hanya terpaku pada hiasan desain.',
                'rekomendasi_penerapan' => 'Kampanye dakwah kreatif, laporan proyek PjBL/P5, ringkasan materi tematik.',
            ],
        ];
    }
}

if (!function_exists('ilmuna_ensure_pedagogical_catalog')) {
    /**
     * Auto-seeder idempotent & auto-deduplikasi `model_pembelajaran`, `sintaks_model_pembelajaran`,
     * dan `metode_pembelajaran`. Aman dijalankan berkali-kali di server produksi maupun SQLite:
     * - Tidak pernah menghapus atau menimpa model/metode custom milik sekolah.
     * - Menambahkan seluruh model (30), sintaks langkah operasionalnya, dan metode (36) yang belum ada.
     * - Membersihkan duplikasi baris sintaks pada `(id_model_pembelajaran, tahap_ke)` yang sama.
     */
    function ilmuna_ensure_pedagogical_catalog(PDO $pdo): array {
        static $alreadyDone = false;
        if ($alreadyDone) {
            return ['skipped' => true];
        }
        $alreadyDone = true;

        $stats = ['models_added' => 0, 'sintaks_added' => 0, 'sintaks_deduped' => 0, 'methods_added' => 0];

        // 1. Deduplikasi baris ganda di `sintaks_model_pembelajaran` (mis. dump lama yang terduplikasi 5x)
        try {
            $allSmp = $pdo->query("SELECT id, id_model_pembelajaran, tahap_ke FROM `sintaks_model_pembelajaran` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $seenKeys = [];
            $dupIds = [];
            foreach ($allSmp as $sr) {
                $key = ((int)$sr['id_model_pembelajaran']) . ':' . ((int)$sr['tahap_ke']);
                if (isset($seenKeys[$key])) {
                    $dupIds[] = (int)$sr['id'];
                } else {
                    $seenKeys[$key] = (int)$sr['id'];
                }
            }
            if (!empty($dupIds)) {
                $chunks = array_chunk($dupIds, 100);
                foreach ($chunks as $chunk) {
                    $in = implode(',', array_map('intval', $chunk));
                    $pdo->exec("DELETE FROM `sintaks_model_pembelajaran` WHERE id IN ($in)");
                }
                $stats['sintaks_deduped'] = count($dupIds);
            }
        } catch (Throwable $ignore) {}

        // 2. Seed Model Pembelajaran + Sintaks (by slug, idempotent)
        try {
            $existingModels = [];
            foreach ($pdo->query("SELECT id, slug FROM `model_pembelajaran`")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $sl = strtolower(trim((string)($row['slug'] ?? '')));
                if ($sl !== '') $existingModels[$sl] = (int)$row['id'];
            }

            $existingSteps = [];
            foreach ($pdo->query("SELECT id_model_pembelajaran, tahap_ke FROM `sintaks_model_pembelajaran`")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $sr) {
                $existingSteps[((int)$sr['id_model_pembelajaran']) . ':' . ((int)$sr['tahap_ke'])] = true;
            }

            $stInsModel = $pdo->prepare("
                INSERT INTO `model_pembelajaran` (`nama_model`, `slug`, `kategori`, `deskripsi`, `sintaks`)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stInsStep = $pdo->prepare("
                INSERT INTO `sintaks_model_pembelajaran` (`id_model_pembelajaran`, `tahap_ke`, `nama_fase`, `aktivitas_guru`, `aktivitas_siswa`)
                VALUES (?, ?, ?, ?, ?)
            ");

            foreach (ilmuna_get_master_models_catalog() as $m) {
                $slug = strtolower(trim($m['slug']));
                $steps = $m['steps'] ?? [];
                $sintaksSummaryLines = [];
                foreach ($steps as $st) {
                    $sintaksSummaryLines[] = 'Tahap ' . (int)$st[0] . ': ' . $st[1];
                }
                $sintaksSummary = implode("\n", $sintaksSummaryLines);

                if (isset($existingModels[$slug])) {
                    $modelId = $existingModels[$slug];
                } else {
                    $stInsModel->execute([
                        $m['nama_model'],
                        $slug,
                        $m['kategori'],
                        $m['deskripsi'],
                        $sintaksSummary,
                    ]);
                    $modelId = (int)$pdo->lastInsertId();
                    $existingModels[$slug] = $modelId;
                    $stats['models_added']++;
                }

                if ($modelId > 0) {
                    foreach ($steps as $st) {
                        $tahap = (int)$st[0];
                        $sKey = $modelId . ':' . $tahap;
                        if (!isset($existingSteps[$sKey])) {
                            $stInsStep->execute([$modelId, $tahap, $st[1], $st[2], $st[3]]);
                            $existingSteps[$sKey] = true;
                            $stats['sintaks_added']++;
                        }
                    }
                }
            }
        } catch (Throwable $ignore) {}

        // 3. Seed Metode Pembelajaran (by slug, idempotent)
        try {
            $existingMethods = [];
            foreach ($pdo->query("SELECT id, slug FROM `metode_pembelajaran`")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $sl = strtolower(trim((string)($row['slug'] ?? '')));
                if ($sl !== '') $existingMethods[$sl] = (int)$row['id'];
            }

            $stInsMethod = $pdo->prepare("
                INSERT INTO `metode_pembelajaran` (`nama_metode`, `slug`, `deskripsi`, `langkah_langkah`, `kelebihan`, `kekurangan`, `rekomendasi_penerapan`)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            foreach (ilmuna_get_master_methods_catalog() as $mt) {
                $slug = strtolower(trim($mt['slug']));
                if (isset($existingMethods[$slug])) {
                    continue;
                }
                $stInsMethod->execute([
                    $mt['nama_metode'],
                    $slug,
                    $mt['deskripsi'],
                    $mt['langkah_langkah'],
                    $mt['kelebihan'],
                    $mt['kekurangan'],
                    $mt['rekomendasi_penerapan'],
                ]);
                $existingMethods[$slug] = (int)$pdo->lastInsertId();
                $stats['methods_added']++;
            }
        } catch (Throwable $ignore) {}

        return $stats;
    }
}
