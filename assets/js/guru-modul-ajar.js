/**
 * ==============================================================================
 * ILMUNA LEARN — MODUL AJAR SPA ENGINE (PROTA/PROSEM/KALDIK/JADWAL + QR LAMPIRAN)
 * ==============================================================================
 * Pure Vanilla ES6+ | Zero Page Reload | window.Ilmuna Only | Solar Icons Only
 * - ADMIN : Multi-Choice CP Creation, Monitoring Modul Ajar, Unlock Final, PDF Download
 * - GURU  : Strict Mapel Diampu, Pilih CP (1 Dropdown) -> Pilih TP (1 Dropdown) ->
 *           ATP/ITP -> Pilih Pertemuan PROTA/PROSEM/Kaldik/Jadwal, Multi-Lampiran QR Code
 * ==============================================================================
 */
(function () {
    'use strict';

    const CFG = window.ILMUNA_MODUL_AJAR_CFG || {
        baseUrl: '',
        endpoint: '/dashboard/guru/modul-ajar',
        activeRole: 'guru',
        isAdmin: false,
        canManageCp: false,
        canManageTp: true,
        canManageModul: true,
        canUnlockFinal: false
    };

    const P5_PRESETS = [
        'Beriman, Bertakwa kepada Tuhan YME & Berakhlak Mulia',
        'Berkebinekaan Global',
        'Bergotong Royong',
        'Mandiri',
        'Bernalar Kritis',
        'Kreatif',
        'Ta\'addub (Berkeadaban)',
        'Qudwah (Keteladanan)',
        'Tawassuth (Mengambil Jalan Tengah)',
        'Tasamuh (Toleransi)',
        'Syura (Musyawarah)'
    ];

    const MEDIA_PRESETS = [
        'LCD Proyektor', 'Slide PPT Interaktif', 'Papan Tulis & Spidol',
        'Al-Qur\'an / Mushaf', 'Video Pembelajaran', 'LKPD Digital',
        'Laptop / Smartphone', 'Kartu Studi Kasus', 'Mind Mapping'
    ];

    const SUMBER_PRESETS = [
        'Buku Paket Kemendikbudristek', 'Al-Qur\'an & Terjemah Kemenag',
        'Modul Ajar Guru', 'Tafsir & Hadis Rujukan', 'Artikel Ilmiah & Jurnal',
        'Video Edukasi Terkurasi', 'Lingkungan Sekitar'
    ];

    const WIZ_SUBTITLES = {
        1: 'Langkah 1 dari 6 • Pilih CP, TP, ATP/ITP & Slot Pertemuan PROTA/PROSEM/Jadwal',
        2: 'Langkah 2 dari 6 • Model Pembelajaran (Auto-Sintaks), Metode, Media & Sumber',
        3: 'Langkah 3 dari 6 • Pemahaman Bermakna & Pertanyaan Pemantik',
        4: 'Langkah 4 dari 6 • Alokasi Waktu JP & Skenario Kegiatan Pembelajaran',
        5: 'Langkah 5 dari 6 • Asesmen, Profil Pelajar Pancasila (P5-PPRA) & Refleksi',
        6: 'Langkah 6 dari 6 • Glosarium, LKPD & Multi-Lampiran (QR Code PDF)'
    };

    /* ==========================================================================
     * HELPERS
     * ========================================================================== */
    function esc(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function nl2brEsc(str) {
        return esc(str).replace(/\r?\n/g, '<br>');
    }

    function notify(type, message, title) {
        const ui = window.Ilmuna;
        const resolvedTitle = title || (type === 'error' ? 'Gagal' : type === 'warning' ? 'Perhatian' : type === 'info' ? 'Informasi' : 'Berhasil');
        if (ui && typeof ui.toast === 'function') {
            ui.toast(type, resolvedTitle, message || '', 4500);
            return;
        }
        console[type === 'error' ? 'error' : 'log']('[ModulAjar]', resolvedTitle, message);
    }

    async function confirmAction(opts) {
        const ui = window.Ilmuna;
        if (ui && typeof ui.confirm === 'function') {
            const type = opts && opts.danger ? 'error' : 'warning';
            return await ui.confirm(
                type,
                (opts && opts.title) || 'Konfirmasi',
                (opts && opts.message) || 'Yakin ingin melanjutkan?',
                (opts && opts.confirmText) || 'Ya, Lanjutkan'
            );
        }
        return true;
    }

    async function parseJsonSafe(res) {
        const txt = await res.text();
        const trimmed = (txt || '').trim();
        if (res.status === 401) {
            try {
                const j401 = JSON.parse(trimmed);
                throw new Error(j401.message || 'Sesi login berakhir. Silakan muat ulang halaman.');
            } catch (e401) {
                throw new Error('Sesi login berakhir. Silakan muat ulang halaman dan login kembali.');
            }
        }
        if (!trimmed || trimmed.charAt(0) === '<') {
            if (res.status === 502 || res.status === 503 || res.status === 504) {
                const e503 = new Error('Server sedang sibuk (HTTP ' + res.status + '). Mencoba ulang...');
                e503.retryable = true;
                throw e503;
            }
            const titleMatch = trimmed.match(/<title[^>]*>([^<]+)<\/title>/i);
            const htmlHint = titleMatch ? titleMatch[1].trim() : '';
            console.warn('[ModulAjar API] Non-JSON response:', res.status, res.url, htmlHint || trimmed.slice(0, 180));
            if (/guardian\s*dome|verifikasi|checking|challenge/i.test(trimmed)) {
                const eWaf = new Error('Permintaan terhadang verifikasi keamanan sementara. Silakan muat ulang halaman.');
                eWaf.retryable = true;
                throw eWaf;
            }
            const errHtml = new Error('Respons server bukan JSON (HTTP ' + res.status + (htmlHint ? ' — ' + htmlHint : '') + '). Silakan muat ulang halaman.');
            if (res.status >= 500) errHtml.retryable = true;
            throw errHtml;
        }
        try {
            return JSON.parse(trimmed);
        } catch (e) {
            throw new Error('Respons server tidak valid (JSON parse error).');
        }
    }

    async function apiGet(action, params, _retry) {
        const retry = _retry || 0;
        const qs = new URLSearchParams(Object.assign({ api: '1', action: action }, params || {}));
        try {
            const res = await fetch(CFG.endpoint + '?' + qs.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const json = await parseJsonSafe(res);
            if (!res.ok || json.status !== 'success') {
                throw new Error(json.message || 'Permintaan gagal diproses.');
            }
            return json;
        } catch (err) {
            // Auto-retry 1x khusus gangguan jaringan / timeout / 502-504 sementara
            const isNetErr = err && (err.retryable || err.name === 'TypeError' || /network|failed to fetch|timed? ?out|load failed|HTTP 50[234]/i.test(String(err.message || '')));
            if (isNetErr && retry < 1) {
                await new Promise(function (resolve) { setTimeout(resolve, 650); });
                return apiGet(action, params, retry + 1);
            }
            throw err;
        }
    }

    async function apiPost(action, payload, isFormData) {
        const fetchOpts = {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        };
        if (isFormData) {
            payload.append('action', action);
            fetchOpts.body = payload;
        } else {
            fetchOpts.headers['Content-Type'] = 'application/json';
            fetchOpts.body = JSON.stringify(Object.assign({ action: action }, payload || {}));
        }
        const res = await fetch(CFG.endpoint + '?api=1&action=' + encodeURIComponent(action), fetchOpts);
        const json = await parseJsonSafe(res);
        if (!res.ok || json.status !== 'success') {
            throw new Error(json.message || 'Permintaan gagal disimpan.');
        }
        return json;
    }

    function getSubjectIcon(name) {
        const n = (name || '').toLowerCase();
        if (n.indexOf('qur') !== -1 || n.indexOf('hadit') !== -1 || n.indexOf('tajwid') !== -1) return 'solar:book-2-bold';
        if (n.indexOf('akidah') !== -1 || n.indexOf('akhlak') !== -1) return 'solar:heart-angle-bold';
        if (n.indexOf('fiqih') !== -1 || n.indexOf('fikih') !== -1) return 'solar:scale-bold';
        if (n.indexOf('sejarah') !== -1 || n.indexOf('ski') !== -1) return 'solar:history-bold';
        if (n.indexOf('arab') !== -1 || n.indexOf('bahasa') !== -1) return 'solar:chat-round-line-bold';
        if (n.indexOf('pai') !== -1 || n.indexOf('agama') !== -1) return 'solar:star-shine-bold';
        if (n.indexOf('matematika') !== -1) return 'solar:calculator-bold';
        if (n.indexOf('ipa') !== -1 || n.indexOf('fisika') !== -1 || n.indexOf('kimia') !== -1) return 'solar:atom-bold';
        return 'solar:book-bookmark-bold';
    }

    function getProgressColor(pct) {
        if (pct >= 80) return '#10B981';
        if (pct >= 40) return '#0D7A87';
        if (pct > 0) return '#F59E0B';
        return '#CBD5E1';
    }

    function formatBytes(bytes) {
        const b = Number(bytes || 0);
        if (!b) return 'Tautan Digital';
        const sizes = ['B', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(b) / Math.log(1024));
        return (b / Math.pow(1024, i)).toFixed(1) + ' ' + sizes[i];
    }

    function formatDateIndo(ymd) {
        if (!ymd) return '-';
        const p = String(ymd).split('-');
        if (p.length !== 3) return ymd;
        const bln = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return parseInt(p[2], 10) + ' ' + (bln[parseInt(p[1], 10)] || p[1]) + ' ' + p[0];
    }

    function debounce(fn, delay) {
        let t = null;
        return function () {
            const args = arguments;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(null, args); }, delay);
        };
    }

    function formatPertemuanLabelJS(nums) {
        const clean = [];
        (nums || []).forEach(function (n) {
            const v = parseInt(n, 10);
            if (v > 0 && clean.indexOf(v) === -1) clean.push(v);
        });
        clean.sort(function (a, b) { return a - b; });
        if (!clean.length) return 'Pertemuan ke-1';
        if (clean.length === 1) return 'Pertemuan ke-' + clean[0];
        let isContig = true;
        for (let i = 1; i < clean.length; i++) {
            if (clean[i] !== clean[i - 1] + 1) { isContig = false; break; }
        }
        if (isContig) return 'Pertemuan ' + clean[0] + '–' + clean[clean.length - 1];
        return 'Pertemuan ' + clean.join(', ');
    }

    function createEmptyPertemuanObj(pertKe, defaults) {
        const d = defaults || {};
        const perJp = Math.max(10, parseInt(d.alokasi_per_jp, 10) || 45);
        const jmlJp = Math.max(1, parseInt(d.jumlah_jp, 10) || 2);
        const total = perJp * jmlJp;
        const b = Math.round(total * 0.15);
        const i = Math.round(total * 0.70);
        const t = Math.max(5, total - b - i);
        return {
            id: 0,
            pertemuan_ke: Math.max(1, parseInt(pertKe, 10) || 1),
            id_jadwal_pelajaran: 0,
            id_prosem_detail: 0,
            tanggal: d.tanggal || '',
            jam_mulai: d.jam_mulai || '07:30',
            jam_selesai: d.jam_selesai || '09:00',
            alokasi_per_jp: perJp,
            jumlah_jp: jmlJp,
            durasi_pembukaan: b,
            durasi_inti: i,
            durasi_penutup: t,
            tp_ids: [],
            tp_custom: '',
            atp_custom: '',
            itp_custom: '',
            model_ids: Array.isArray(d.model_ids) ? d.model_ids.slice() : [],
            metode_ids: Array.isArray(d.metode_ids) ? d.metode_ids.slice() : [],
            kegiatan_pendahuluan: '',
            kegiatan_inti: '',
            kegiatan_penutup: '',
            status_pembukaan: 'belum',
            status_inti: 'belum',
            status_penutup: 'belum',
            catatan_pembukaan: '',
            catatan_inti: '',
            catatan_penutup: ''
        };
    }

    function computeAutoModulTitle(pertemuanKe, cpIds, cpCatalog, tpIds, tpCatalog, tpCustom, pertemuanNumbers) {
        const pert = Math.max(1, parseInt(pertemuanKe, 10) || 1);
        const cpLabels = [];
        (cpIds || []).forEach(function (cid) {
            const c = (cpCatalog || []).find(function (x) { return Number(x.id) === Number(cid); });
            if (!c) return;
            let lbl = (c.nama_elemen || '').trim();
            if (!lbl) {
                const raw = String(c.cp || '').replace(/\s+/g, ' ').trim();
                lbl = raw.length > 45 ? (raw.slice(0, 42) + '...') : raw;
            }
            if (lbl && cpLabels.indexOf(lbl) === -1) cpLabels.push(lbl);
        });

        const tpLabels = [];
        const tpCodes = [];
        const tpBabs = [];
        (tpIds || []).forEach(function (tid) {
            const t = (tpCatalog || []).find(function (x) { return Number(x.id) === Number(tid); });
            if (!t) return;
            const kode = (t.kode_tp || '').trim();
            const materi = (t.bab_nama || t.materi_pokok || '').trim();
            if (kode && tpCodes.indexOf(kode) === -1) tpCodes.push(kode);
            if (materi && tpBabs.indexOf(materi) === -1) tpBabs.push(materi);
            let lbl = '';
            if (kode && materi) lbl = 'TP ' + kode + ' (' + materi + ')';
            else if (materi) lbl = materi;
            else if (kode) lbl = 'TP ' + kode;
            else {
                const raw = String(t.tp || '').replace(/\s+/g, ' ').trim();
                lbl = raw.length > 55 ? (raw.slice(0, 52) + '...') : raw;
            }
            if (lbl && tpLabels.indexOf(lbl) === -1) tpLabels.push(lbl);
        });

        let tpSummary = '';
        if (tpCodes.length > 1) {
            const shownCodes = tpCodes.slice(0, 4).join(', ') + (tpCodes.length > 4 ? ' +' + (tpCodes.length - 4) : '');
            tpSummary = 'TP ' + shownCodes + (tpBabs.length ? ' (' + tpBabs[0] + ')' : '');
        } else if (tpLabels.length) {
            tpSummary = tpLabels.join(', ');
        } else if (tpCustom && String(tpCustom).trim()) {
            const line = String(tpCustom).trim().split(/\r?\n/)[0].replace(/\s+/g, ' ').trim();
            if (line) tpSummary = line.length > 60 ? (line.slice(0, 57) + '...') : line;
        }

        let pertLabel = 'Modul Pertemuan ' + pert;
        if (Array.isArray(pertemuanNumbers) && pertemuanNumbers.length > 1) {
            pertLabel = 'Modul ' + formatPertemuanLabelJS(pertemuanNumbers);
        } else if (Array.isArray(pertemuanNumbers) && pertemuanNumbers.length === 1) {
            pertLabel = 'Modul Pertemuan ' + Math.max(1, parseInt(pertemuanNumbers[0], 10) || pert);
        }

        const parts = [pertLabel];
        if (cpLabels.length) parts.push(cpLabels.join(', '));
        if (tpSummary) parts.push(tpSummary);
        let title = parts.join(' - ');
        if (title.length > 245) title = title.slice(0, 242) + '...';
        return title;
    }

    function buildSintaksText(modelIds, modelsCatalog, metodeIds, metodesCatalog) {
        const selected = modelsCatalog.filter(function (m) { return modelIds.indexOf(Number(m.id)) !== -1; });
        if (!selected.length) return null;

        const pembukaan = '1. Guru membuka pembelajaran dengan salam, doa bersama, dan memeriksa kehadiran peserta didik.\n'
            + '2. Apersepsi: mengaitkan pengalaman peserta didik dengan materi pembelajaran.\n'
            + '3. Menyampaikan tujuan pembelajaran, pertanyaan pemantik, dan skenario kegiatan.';

        const intiLines = [];
        selected.forEach(function (m) {
            intiLines.push('=== Model: ' + m.nama_model + ' ===');
            if (Array.isArray(m.sintaks_steps) && m.sintaks_steps.length > 0) {
                m.sintaks_steps.forEach(function (st) {
                    intiLines.push('Tahap ' + st.tahap_ke + ' — ' + st.nama_fase + ':');
                    intiLines.push('  • Aktivitas Guru: ' + st.aktivitas_guru);
                    intiLines.push('  • Aktivitas Siswa: ' + st.aktivitas_siswa);
                });
            } else if (m.sintaks) {
                intiLines.push(m.sintaks);
            }
            intiLines.push('');
        });

        if (Array.isArray(metodeIds) && metodeIds.length && Array.isArray(metodesCatalog)) {
            const selMet = metodesCatalog.filter(function (mt) { return metodeIds.indexOf(Number(mt.id)) !== -1; });
            if (selMet.length) {
                intiLines.push('--- Integrasi Metode Pembelajaran ---');
                selMet.forEach(function (mt) {
                    intiLines.push('• ' + mt.nama_metode + ':');
                    if (mt.langkah_langkah) {
                        String(mt.langkah_langkah).split(/\r?\n/).forEach(function (ln) {
                            const t = ln.trim();
                            if (t) intiLines.push('  ' + t);
                        });
                    }
                });
                intiLines.push('');
            }
        }

        const penutup = '1. Guru bersama peserta didik merangkum kesimpulan pokok materi.\n'
            + '2. Melakukan refleksi singkat serta asesmen formatif / umpan balik.\n'
            + '3. Menyampaikan agenda pertemuan berikutnya dan menutup dengan doa.';

        return { pembukaan: pembukaan, inti: intiLines.join('\n').trim(), penutup: penutup };
    }

    /* ==========================================================================
     * MAIN APPLICATION STATE & CONTROLLER
     * ========================================================================== */
    const MA = {
        state: {
            activeTab: 'modul',
            activeSubView: 'subjects',
            kmpList: [],
            subjects: [],
            models: [],
            metodes: [],
            elemenNames: [],
            materiList: [],
            tahunList: [],
            defaultTahun: '2026/2027',
            defaultSem: 'Ganjil',
            uniqueGrades: [],
            counts: { cp: 0, tp: 0, modul: 0 },

            activeKmpId: 0,
            activeMeetingsData: null,
            activeModulId: 0,
            activeDetail: null,
            detailEditMode: false,

            cpElemenList: [],
            cpList: [],
            tpList: [],
            tpCpOptions: [],
            tpBabList: [],

            // Wizard state (1 Modul Ajar bisa >1 Pertemuan, tiap pertemuan Multi-TP Checklist)
            wizStep: 1,
            wizKmpId: 0,
            wizCpList: [],
            wizTpList: [],
            wizSlots: [],
            wizSelectedCpId: 0,
            wizSelectedTpId: 0,
            wizSelectedTpIds: [],
            wizSelectedModelIds: [],
            wizSelectedMetodeIds: [],
            wizPertemuanList: [],
            wizActivePertIdx: 0,
            wizNextPertDefault: 1,
            quickReturnToWizard: false,

            // Detail editor multi-pertemuan state
            detPertemuanList: [],
            detActivePertIdx: 0,

            popupTargetId: null,
            popupReadOnly: false
        },

        async init() {
            this.state.activeTab = CFG.canManageCp ? 'cp' : 'modul';
            this.bindEvents();
            await this.loadBootstrap(true);

            // Tangani Deep-Link URL dari Jadwal Mengajar / Presensi / Tugas / Proyek
            const qs = new URLSearchParams(window.location.search);
            const openModulId = parseInt(qs.get('open_modul') || '0', 10);
            const createKmpId = parseInt(qs.get('create_kmp') || '0', 10);
            const createPert = parseInt(qs.get('pertemuan') || '0', 10);

            if (openModulId > 0) {
                this.switchTab('modul');
                await this.openDetail(openModulId);
                return;
            }
            if (createKmpId > 0 && CFG.canManageModul) {
                this.switchTab('modul');
                await this.openKmpMeetings(createKmpId);
                await this.openCreateWizard(createKmpId);
                if (createPert > 0) {
                    const pEl = document.getElementById('wizPertemuanKe');
                    if (pEl) {
                        pEl.value = String(createPert);
                        this.onWizPertemuanKeInput();
                    }
                }
                return;
            }

            if (this.state.activeTab === 'cp') {
                await this.loadCpTab();
            }
        },

        bindEvents() {
            const self = this;

            document.querySelectorAll('#maMainTabs .curriculum-tab-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    self.switchTab(btn.getAttribute('data-tab'));
                });
            });

            const sSearch = document.getElementById('subjSearchInput');
            if (sSearch) sSearch.addEventListener('input', debounce(function () { self.renderSubjectsGrid(); }, 200));
            const sGrade = document.getElementById('subjGradeFilter');
            if (sGrade) sGrade.addEventListener('change', function () { self.renderSubjectsGrid(); });
            const sTahun = document.getElementById('subjTahunFilter');
            if (sTahun) sTahun.addEventListener('change', function () { self.renderSubjectsGrid(); });

            const mSearch = document.getElementById('meetSearchInput');
            if (mSearch) mSearch.addEventListener('input', debounce(function () { self.loadMeetings(self.state.activeKmpId); }, 250));
            const mStatus = document.getElementById('meetStatusFilter');
            if (mStatus) mStatus.addEventListener('change', function () { self.loadMeetings(self.state.activeKmpId); });
            const mTahun = document.getElementById('meetTahunFilter');
            if (mTahun) mTahun.addEventListener('change', function () { self.loadMeetings(self.state.activeKmpId); });
            const mSib = document.getElementById('meetSiblingSwitch');
            if (mSib) mSib.addEventListener('change', function () {
                const kid = parseInt(mSib.value, 10);
                if (kid > 0) self.openKmpMeetings(kid);
            });

            const cpS = document.getElementById('cpSearchInput');
            if (cpS) cpS.addEventListener('input', debounce(function () { self.loadCpTab(); }, 250));
            const cpK = document.getElementById('cpKmpFilter');
            if (cpK) cpK.addEventListener('change', function () { self.loadCpTab(); });

            const tpS = document.getElementById('tpSearchInput');
            if (tpS) tpS.addEventListener('input', debounce(function () { self.loadTpTab(); }, 250));
            const tpK = document.getElementById('tpKmpFilter');
            if (tpK) tpK.addEventListener('change', function () {
                const cpSel = document.getElementById('tpCpFilter');
                if (cpSel) cpSel.value = '';
                self.loadTpTab();
            });
            const tpC = document.getElementById('tpCpFilter');
            if (tpC) tpC.addEventListener('change', function () { self.loadTpTab(); });

            const arS = document.getElementById('arsipSearchInput');
            if (arS) arS.addEventListener('input', debounce(function () { self.loadArsipTab(); }, 250));
            const arK = document.getElementById('arsipKmpFilter');
            if (arK) arK.addEventListener('change', function () { self.loadArsipTab(); });
            const arT = document.getElementById('arsipTahunFilter');
            if (arT) arT.addEventListener('change', function () { self.loadArsipTab(); });
        },

        async loadBootstrap(initial) {
            try {
                const res = await apiGet('bootstrap');
                const d = res.data;
                this.state.kmpList = d.kmp_list || [];
                this.state.subjects = d.subjects || [];
                this.state.models = d.models || [];
                this.state.metodes = d.metodes || [];
                this.state.elemenNames = d.elemen_names || [];
                this.state.materiList = d.materi_list || [];
                this.state.tahunList = d.tahun_list || ['2026/2027'];
                this.state.defaultTahun = d.default_tahun || '2026/2027';
                this.state.defaultSem = d.default_sem || 'Ganjil';
                this.state.uniqueGrades = d.unique_grades || [];
                this.state.counts = d.counts || { cp: 0, tp: 0, modul: 0 };
                this.state.emptyReason = d.empty_reason || '';

                this.updateTabCounters();
                this.populateGlobalDropdowns();

                if (initial || this.state.activeSubView === 'subjects') {
                    this.renderSubjectsGrid();
                }
            } catch (err) {
                notify('error', err.message, 'Gagal Memuat Data');
                const c = document.getElementById('maSubjectsContainer');
                if (c) c.innerHTML = '<div class="ma-empty-state"><div class="ma-empty-icon"><iconify-icon icon="solar:danger-triangle-bold"></iconify-icon></div><h3>Gagal Memuat Data</h3><p>' + esc(err.message) + '</p></div>';
            }
        },

        updateTabCounters() {
            const c = this.state.counts;
            const elM = document.getElementById('cntTabModul');
            const elC = document.getElementById('cntTabCp');
            const elT = document.getElementById('cntTabTp');
            const elA = document.getElementById('cntTabArsip');
            if (elM) elM.textContent = c.modul || 0;
            if (elC) elC.textContent = c.cp || 0;
            if (elT) elT.textContent = c.tp || 0;
            if (elA) elA.textContent = c.arsip || 0;

            const f1 = document.getElementById('flowStep1');
            const f2 = document.getElementById('flowStep2');
            const f3 = document.getElementById('flowStep3');
            const f4 = document.getElementById('flowStep4');
            [f1, f2, f3, f4].forEach(function (el) { if (el) el.classList.remove('is-done', 'is-current'); });
            if (f1 && c.cp > 0) f1.classList.add('is-done');
            if (f2 && c.tp > 0) f2.classList.add('is-done');
            if (this.state.activeTab === 'cp' && f1) { f1.classList.remove('is-done'); f1.classList.add('is-current'); }
            else if (this.state.activeTab === 'tp' && f2) { f2.classList.remove('is-done'); f2.classList.add('is-current'); }
            else if (this.state.activeTab === 'arsip' && f4) { f4.classList.add('is-current'); }
            else if (f3) { f3.classList.add('is-current'); }
        },

        populateGlobalDropdowns() {
            const gf = document.getElementById('subjGradeFilter');
            if (gf) {
                const prev = gf.value;
                gf.innerHTML = '<option value="">Semua Tingkat Kelas</option>' +
                    this.state.uniqueGrades.map(function (g) { return '<option value="' + esc(g) + '">Kelas ' + esc(g) + '</option>'; }).join('');
                gf.value = prev;
            }

            const tahunOpts = '<option value="">Semua Tahun Pelajaran</option>' +
                this.state.tahunList.map(function (t) { return '<option value="' + esc(t) + '">' + esc(t) + '</option>'; }).join('');
            ['subjTahunFilter', 'meetTahunFilter', 'arsipTahunFilter'].forEach(function (id) {
                const el = document.getElementById(id);
                if (el) { const prev = el.value; el.innerHTML = tahunOpts; el.value = prev; }
            });

            const kmpOptsAll = '<option value="">Semua Kelas &amp; Mata Pelajaran</option>' +
                this.state.kmpList.map(function (k) {
                    return '<option value="' + k.id_kmp + '">' + esc(k.nama_mata_pelajaran) + ' — ' + esc(k.nama_kelas) + '</option>';
                }).join('');
            ['cpKmpFilter', 'tpKmpFilter', 'arsipKmpFilter'].forEach(function (id) {
                const el = document.getElementById(id);
                if (el) { const prev = el.value; el.innerHTML = kmpOptsAll; el.value = prev; }
            });

            // Admin CP Modal dropdowns
            const cpMapelF = document.getElementById('cpFormMapelFilter');
            if (cpMapelF) {
                cpMapelF.innerHTML = '<option value="">Semua Mata Pelajaran</option>' +
                    this.state.subjects.map(function (s) {
                        return '<option value="' + s.id_mata_pelajaran + '">' + esc(s.nama_mata_pelajaran) + ' (' + s.classes.length + ' Rombel)</option>';
                    }).join('');
            }
            const cpElNama = document.getElementById('cpFormElemenNama');
            if (cpElNama) {
                cpElNama.innerHTML = '<option value="">-- Atau ketik Elemen baru di samping --</option>' +
                    this.state.elemenNames.map(function (n) {
                        return '<option value="' + esc(n) + '">' + esc(n) + '</option>';
                    }).join('');
            }
            const syncSrc = document.getElementById('syncSourceKmp');
            if (syncSrc) {
                syncSrc.innerHTML = this.state.kmpList.map(function (k) {
                    return '<option value="' + k.id_kmp + '">' + esc(k.nama_mata_pelajaran) + ' — ' + esc(k.nama_kelas) + ' (' + esc(k.fase) + ')</option>';
                }).join('');
            }

            // Wizard Mapel, Tahun, Materi
            const wizMapel = document.getElementById('wizMapel');
            if (wizMapel) {
                wizMapel.innerHTML = this.state.subjects.map(function (s) {
                    return '<option value="' + s.id_mata_pelajaran + '">' + esc(s.nama_mata_pelajaran) + ' (' + esc(s.kode_mapel) + ')</option>';
                }).join('');
            }
            const wizTahun = document.getElementById('wizTahun');
            if (wizTahun) {
                wizTahun.innerHTML = this.state.tahunList.map(function (t) {
                    return '<option value="' + esc(t) + '">' + esc(t) + '</option>';
                }).join('');
                wizTahun.value = this.state.defaultTahun;
            }
            const wizMat = document.getElementById('wizMateriId');
            if (wizMat) {
                wizMat.innerHTML = '<option value="">-- Tidak ditautkan ke bank materi --</option>' +
                    this.state.materiList.map(function (m) {
                        return '<option value="' + m.id + '">' + esc(m.judul_materi) + ' (' + esc(m.tipe_materi || 'Teks') + ')</option>';
                    }).join('');
            }
        },

        switchTab(tab) {
            if (tab === 'tp' && !CFG.canManageTp) return;
            if (tab === 'arsip' && !CFG.canUnlockFinal) return;
            this.state.activeTab = tab;
            if (tab !== 'modul') this.state.detailFromArsip = false;
            document.querySelectorAll('#maMainTabs .curriculum-tab-btn').forEach(function (btn) {
                const isAct = btn.getAttribute('data-tab') === tab;
                btn.classList.toggle('is-active', isAct);
                btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
            });
            const pMod = document.getElementById('paneModul');
            const pCp = document.getElementById('paneCp');
            const pTp = document.getElementById('paneTp');
            const pAr = document.getElementById('paneArsip');
            if (pMod) pMod.classList.toggle('is-active', tab === 'modul');
            if (pCp) pCp.classList.toggle('is-active', tab === 'cp');
            if (pTp) pTp.classList.toggle('is-active', tab === 'tp');
            if (pAr) pAr.classList.toggle('is-active', tab === 'arsip');

            this.updateTabCounters();

            if (tab === 'cp') {
                this.loadCpTab();
            } else if (tab === 'tp') {
                this.loadTpTab();
            } else if (tab === 'arsip') {
                this.loadArsipTab();
            } else if (tab === 'modul') {
                if (this.state.activeSubView === 'subjects') this.loadBootstrap(false);
                else if (this.state.activeSubView === 'meetings' && this.state.activeKmpId) this.loadMeetings(this.state.activeKmpId);
            }
        },

        jumpToTabWithKmp(tab, idKmp) {
            if (tab === 'tp' && !CFG.canManageTp) return;
            if (tab === 'cp') {
                const f = document.getElementById('cpKmpFilter');
                if (f) f.value = idKmp ? String(idKmp) : '';
            } else if (tab === 'tp') {
                const f = document.getElementById('tpKmpFilter');
                if (f) f.value = idKmp ? String(idKmp) : '';
                const cf = document.getElementById('tpCpFilter');
                if (cf) cf.value = '';
            }
            this.switchTab(tab);
        },

        /* ======================================================================
         * SUB-VIEW A: SUBJECT CARDS GRID
         * ====================================================================== */
        renderSubjectsGrid() {
            const container = document.getElementById('maSubjectsContainer');
            if (!container) return;

            const q = (document.getElementById('subjSearchInput') ? document.getElementById('subjSearchInput').value : '').trim().toLowerCase();
            const grade = document.getElementById('subjGradeFilter') ? document.getElementById('subjGradeFilter').value : '';
            const tahun = document.getElementById('subjTahunFilter') ? document.getElementById('subjTahunFilter').value : '';

            const filtered = this.state.subjects.map(function (s) {
                const matchedClasses = s.classes.filter(function (c) {
                    if (grade && c.grade_label !== grade) return false;
                    if (tahun && c.tahun_pelajaran !== tahun) return false;
                    if (q) {
                        const hay = (s.nama_mata_pelajaran + ' ' + s.kode_mapel + ' ' + c.nama_kelas + ' ' + c.nama_guru).toLowerCase();
                        if (hay.indexOf(q) === -1) return false;
                    }
                    return true;
                });
                return Object.assign({}, s, { classes: matchedClasses });
            }).filter(function (s) { return s.classes.length > 0; });

            if (!filtered.length) {
                const emptyText = (!this.state.subjects.length && this.state.emptyReason)
                    ? esc(this.state.emptyReason)
                    : (CFG.activeRole === 'guru'
                        ? 'Belum ada Mata Pelajaran & Rombel yang dipetakan untuk akun Guru Anda. Hubungi Admin Kurikulum untuk penugasan mapel.'
                        : 'Belum ada data Mata Pelajaran & Rombel yang sesuai dengan filter.');
                container.innerHTML =
                    '<div class="ma-empty-state">' +
                    '<div class="ma-empty-icon"><iconify-icon icon="solar:book-bookmark-bold"></iconify-icon></div>' +
                    '<h3>Tidak Ada Mata Pelajaran Ditemukan</h3>' +
                    '<p>' + emptyText + '</p>' +
                    '</div>';
                return;
            }

            let html = '<div class="ma-subject-grid">';
            filtered.forEach(function (subj) {
                const icon = getSubjectIcon(subj.nama_mata_pelajaran);
                html += '<div class="ma-subject-card">';
                html += '<div class="ma-subject-card__head">' +
                    '<div class="ma-subject-icon"><iconify-icon icon="' + icon + '"></iconify-icon></div>' +
                    '<div class="ma-subject-meta">' +
                    '<span class="ma-subject-code">' + esc(subj.kode_mapel) + ' &bull; KKTP ' + esc(subj.kktp) + '</span>' +
                    '<h3 class="ma-subject-title">' + esc(subj.nama_mata_pelajaran) + '</h3>' +
                    '<div class="ma-subject-sub">' + subj.classes.length + ' Rombel &bull; ' + subj.total_modul + ' Modul Ajar</div>' +
                    '</div>' +
                    '</div>';

                html += '<div class="ma-subject-card__body">';
                subj.classes.forEach(function (cls) {
                    const pColor = getProgressColor(cls.progress_pct);
                    const cpPillClass = cls.cp_count > 0 ? 'ma-mini-pill--cp' : 'ma-mini-pill--empty';
                    const tpPillClass = cls.tp_count > 0 ? 'ma-mini-pill--tp' : 'ma-mini-pill--empty';

                    html += '<div class="ma-class-row" onclick="MA.openKmpMeetings(' + cls.id_kmp + ')">' +
                        '<div class="ma-class-row__top">' +
                        '<div class="ma-class-name">' +
                        '<iconify-icon icon="solar:buildings-2-bold" style="color:#0D7A87;flex-shrink:0;"></iconify-icon>' +
                        '<span>' + esc(cls.nama_kelas) + '</span>' +
                        '</div>' +
                        '<span class="ma-tag ma-tag--navy">' + esc(cls.fase) + '</span>' +
                        '</div>' +
                        '<div class="ma-class-guru">' +
                        '<iconify-icon icon="solar:user-speak-bold" style="color:#94A3B8;"></iconify-icon>' +
                        '<span>' + esc(cls.nama_guru) + '</span>' +
                        '</div>' +
                        '<div class="ma-class-stats">' +
                        '<span class="ma-mini-pill ' + cpPillClass + '"><iconify-icon icon="solar:diploma-verified-bold"></iconify-icon> ' + cls.cp_count + ' CP</span>' +
                        (CFG.canManageTp ? '<span class="ma-mini-pill ' + tpPillClass + '"><iconify-icon icon="solar:target-bold"></iconify-icon> ' + cls.tp_count + ' TP</span>' : '') +
                        '<span class="ma-mini-pill ma-mini-pill--ma"><iconify-icon icon="solar:book-bookmark-bold"></iconify-icon> ' + cls.modul_total + ' Modul' +
                        (cls.modul_final > 0 ? ' (' + cls.modul_final + ' Final)' : (cls.modul_published > 0 ? ' (' + cls.modul_published + ' Aktif)' : '')) +
                        '</span>' +
                        '</div>' +
                        '<div class="ma-progress-wrap" title="Persentase Modul Diterbitkan / Final">' +
                        '<div class="ma-progress-track"><div class="ma-progress-fill" style="width:' + cls.progress_pct + '%;background:' + pColor + ';"></div></div>' +
                        '<span class="ma-progress-pct">' + cls.progress_pct + '%</span>' +
                        '</div>' +
                        '</div>';
                });
                html += '</div></div>';
            });
            html += '</div>';
            container.innerHTML = html;
        },

        /* ======================================================================
         * SUB-VIEW B: PERTEMUAN LIST PER KMP
         * ====================================================================== */
        setSubView(view, skipScroll) {
            this.state.activeSubView = view;
            const vSubj = document.getElementById('maViewSubjects');
            const vMeet = document.getElementById('maViewMeetings');
            const vDet = document.getElementById('maViewDetail');
            const vBab = document.getElementById('maViewBabDetail');
            if (vSubj) vSubj.style.display = (view === 'subjects') ? 'block' : 'none';
            if (vMeet) vMeet.style.display = (view === 'meetings') ? 'block' : 'none';
            if (vDet) vDet.style.display = (view === 'detail') ? 'block' : 'none';
            if (vBab) vBab.style.display = (view === 'bab') ? 'block' : 'none';
            if (!skipScroll) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },

        backToSubjects() {
            this.setSubView('subjects');
            this.loadBootstrap(false);
        },

        backToMeetings() {
            if (this.state.detailFromArsip && CFG.canUnlockFinal) {
                this.state.detailFromArsip = false;
                this.setSubView('subjects');
                this.switchTab('arsip');
                return;
            }
            if (this.state.activeKmpId > 0) {
                this.setSubView('meetings');
                this.loadMeetings(this.state.activeKmpId);
            } else {
                this.backToSubjects();
            }
        },

        async openKmpMeetings(idKmp) {
            this.state.activeKmpId = Number(idKmp);
            this.setSubView('meetings');
            await this.loadMeetings(idKmp);
        },

        async loadMeetings(idKmp) {
            const container = document.getElementById('maMeetingsContainer');
            if (container) {
                container.innerHTML = '<div class="ma-skeleton-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));"><div class="ma-skeleton-card"></div><div class="ma-skeleton-card"></div></div>';
            }
            try {
                const q = document.getElementById('meetSearchInput') ? document.getElementById('meetSearchInput').value.trim() : '';
                const status = document.getElementById('meetStatusFilter') ? document.getElementById('meetStatusFilter').value : '';
                const tahun = document.getElementById('meetTahunFilter') ? document.getElementById('meetTahunFilter').value : '';

                const res = await apiGet('list_modul', { id_kmp: idKmp, q: q, status: status, tahun: tahun });
                const d = res.data;
                this.state.activeMeetingsData = d;

                const info = d.kmp_info;
                document.getElementById('meetHeadTitle').innerHTML =
                    esc(info.nama_mata_pelajaran) + ' <span class="ma-tag ma-tag--teal">' + esc(info.nama_kelas) + '</span> <span class="ma-tag ma-tag--navy">' + esc(info.fase) + '</span>';
                let totalPertKmp = 0;
                (d.modul_list || []).forEach(function (it) {
                    totalPertKmp += Math.max(1, Number(it.jumlah_pertemuan || (Array.isArray(it.pertemuan_list) ? it.pertemuan_list.length : 1)));
                });
                document.getElementById('meetHeadMeta').innerHTML =
                    '<span><iconify-icon icon="solar:user-speak-bold"></iconify-icon> ' + esc(info.nama_guru) + '</span>' +
                    '<span><iconify-icon icon="solar:diploma-verified-bold"></iconify-icon> ' + d.cp_count + ' CP</span>' +
                    (CFG.canManageTp ? '<span><iconify-icon icon="solar:target-bold"></iconify-icon> ' + d.tp_count + ' TP</span>' : '') +
                    '<span><iconify-icon icon="solar:book-bookmark-bold"></iconify-icon> ' + d.modul_list.length + ' Modul (' + totalPertKmp + ' Pertemuan)</span>';

                const sibSel = document.getElementById('meetSiblingSwitch');
                if (sibSel) {
                    sibSel.innerHTML = (d.siblings || []).map(function (sb) {
                        return '<option value="' + sb.id_kmp + '"' + (sb.id_kmp === info.id_kmp ? ' selected' : '') + '>' + esc(sb.nama_kelas) + '</option>';
                    }).join('');
                }

                let banners = '';
                if (d.cp_count === 0) {
                    if (CFG.canManageCp) {
                        banners += '<div class="ma-alert-banner ma-alert-banner--amber">' +
                            '<div class="ma-alert-banner__body">' +
                            '<iconify-icon icon="solar:info-circle-bold"></iconify-icon>' +
                            '<div>' +
                            '<p class="ma-alert-banner__title">Capaian Pembelajaran (CP) belum tersedia untuk ' + esc(info.nama_kelas) + '</p>' +
                            '<p class="ma-alert-banner__desc">Tambahkan CP (bisa langsung centang banyak kelas sekaligus) agar Guru dapat menyusun TP dan Modul Ajar.</p>' +
                            '</div>' +
                            '</div>' +
                            '<button type="button" class="ilmuna-btn ilmuna-btn--gold ilmuna-btn--sm" onclick="MA.openCpModal(null,' + info.id_kmp + ')">' +
                            '<iconify-icon icon="solar:add-circle-bold"></iconify-icon> Tambah CP' +
                            '</button>' +
                            '</div>';
                    } else {
                        banners += '<div class="ma-alert-banner ma-alert-banner--amber">' +
                            '<div class="ma-alert-banner__body">' +
                            '<iconify-icon icon="solar:shield-check-bold"></iconify-icon>' +
                            '<div>' +
                            '<p class="ma-alert-banner__title">Capaian Pembelajaran (CP) belum diinput oleh Admin Kurikulum</p>' +
                            '<p class="ma-alert-banner__desc">Hubungi Admin Kurikulum agar CP untuk ' + esc(info.nama_mata_pelajaran) + ' segera ditambahkan.</p>' +
                            '</div>' +
                            '</div>' +
                            '</div>';
                    }
                } else if (d.tp_count === 0 && CFG.canManageTp) {
                    banners += '<div class="ma-alert-banner ma-alert-banner--teal">' +
                        '<div class="ma-alert-banner__body">' +
                        '<iconify-icon icon="solar:target-bold"></iconify-icon>' +
                        '<div>' +
                        '<p class="ma-alert-banner__title">' + d.cp_count + ' CP sudah tersedia! Sekarang susun Tujuan Pembelajaran (TP &amp; ATP)</p>' +
                        '<p class="ma-alert-banner__desc">Buat TP &amp; ATP dari CP terlebih dahulu sebelum menyusun Modul Ajar.</p>' +
                        '</div>' +
                        '</div>' +
                        '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.jumpToTabWithKmp(\'tp\',' + info.id_kmp + ')">' +
                        '<iconify-icon icon="solar:add-circle-bold"></iconify-icon> Buat TP &amp; ATP Sekarang' +
                        '</button>' +
                        '</div>';
                }
                document.getElementById('meetReadinessBanners').innerHTML = banners;

                const dlBab = document.getElementById('wizBabSuggestions');
                if (dlBab) {
                    const babs = Array.isArray(d.bab_suggestions) ? d.bab_suggestions : [];
                    dlBab.innerHTML = babs.map(function (b) { return '<option value="' + esc(b) + '">'; }).join('');
                }

                this.renderMeetingsList(d.modul_list || []);
            } catch (err) {
                notify('error', err.message, 'Gagal Memuat Pertemuan');
            }
        },

        renderMeetingsList(list) {
            const container = document.getElementById('maMeetingsContainer');
            if (!container) return;

            if (!list.length) {
                const cta = CFG.canManageModul
                    ? '<button type="button" class="ilmuna-btn ilmuna-btn--teal" onclick="MA.openCreateWizard(MA.state.activeKmpId)"><iconify-icon icon="solar:add-circle-bold"></iconify-icon> Buat Modul Ajar Pertama</button>'
                    : '';
                const desc = CFG.canManageModul
                    ? 'Susun Modul Ajar Kurikulum Merdeka terintegrasi dengan CP, TP/ATP/ITP, PROTA, PROSEM, Kaldik, dan Jadwal Mengajar.'
                    : 'Guru pengampu belum membuat Modul Ajar untuk rombel ini.';
                container.innerHTML =
                    '<div class="ma-empty-state">' +
                    '<div class="ma-empty-icon"><iconify-icon icon="solar:document-add-bold"></iconify-icon></div>' +
                    '<h3>Belum Ada Modul Ajar Pertemuan</h3>' +
                    '<p>' + desc + '</p>' +
                    cta +
                    '</div>';
                return;
            }

            // Kelompokkan pertemuan secara otomatis per Bab
            const babOrder = [];
            const babMap = {};
            list.forEach(function (m) {
                const bKey = m.bab_key || 'bab_umum';
                const bLabel = m.bab_label || m.nama_bab || 'Bab 1';
                if (!babMap[bKey]) {
                    babMap[bKey] = { key: bKey, label: bLabel, items: [] };
                    babOrder.push(bKey);
                }
                babMap[bKey].items.push(m);
            });

            const execLabel = { terlaksana: 'Terlaksana', sebagian: 'Sebagian', belum: 'Belum' };
            let html = '<div class="ma-bab-groups">';

            babOrder.forEach(function (bKey, bIdx) {
                const grp = babMap[bKey];
                grp.items.sort(function (a, b) {
                    const pa = Number(a.pertemuan_ke || 0);
                    const pb = Number(b.pertemuan_ke || 0);
                    return pa !== pb ? (pa - pb) : (Number(a.id || 0) - Number(b.id || 0));
                });

                let totalJpBab = 0;
                let totalMntBab = 0;
                let totalPertBab = 0;
                grp.items.forEach(function (it) {
                    totalJpBab += Number(it.total_jp_all || it.jumlah_jp || 2);
                    totalMntBab += Number(it.total_menit_all || it.total_menit || 90);
                    totalPertBab += Math.max(1, Number(it.jumlah_pertemuan || (Array.isArray(it.pertemuan_list) ? it.pertemuan_list.length : 1)));
                });

                // Ringkasan otomatis per pertemuan (expand multi-pertemuan dalam 1 modul): Model, Metode, Sintaks, TP
                let summaryHtml = '<div class="ma-bab-summary-list">';
                grp.items.forEach(function (m) {
                    const subPerts = (Array.isArray(m.pertemuan_list) && m.pertemuan_list.length) ? m.pertemuan_list : [m];
                    subPerts.forEach(function (sp) {
                        const modelsArr = Array.isArray(sp.model_names) && sp.model_names.length
                            ? sp.model_names
                            : (Array.isArray(m.model_names) && m.model_names.length ? m.model_names : (m.primary_model_name ? [m.primary_model_name] : []));
                        const metodesArr = Array.isArray(sp.metode_names) && sp.metode_names.length
                            ? sp.metode_names
                            : (Array.isArray(m.metode_names) && m.metode_names.length ? m.metode_names : (m.primary_metode_name ? [m.primary_metode_name] : []));
                        const sintaksArr = Array.isArray(sp.sintaks_list) && sp.sintaks_list.length ? sp.sintaks_list : (Array.isArray(m.sintaks_list) ? m.sintaks_list : []);
                        const sintaksStr = sintaksArr.length
                            ? sintaksArr.map(function (st) { return (st.tahap_ke ? st.tahap_ke + '. ' : '') + st.nama_fase; }).join(' → ')
                            : 'Mengikuti skenario kegiatan pertemuan';
                        const tpCntSp = Array.isArray(sp.tp_ids) ? sp.tp_ids.length : (Array.isArray(m.tp_ids) ? m.tp_ids.length : 0);

                        summaryHtml += '<div class="ma-bab-summary-row" onclick="MA.openModulDetail(' + m.id + ')">' +
                            '<span class="ma-bab-summary-pert">Pertemuan ' + esc(sp.pertemuan_ke || m.pertemuan_ke) + (tpCntSp > 1 ? ' • ' + tpCntSp + ' TP' : '') + '</span>' +
                            '<div class="ma-bab-summary-info">' +
                            '<div class="ma-bab-summary-ped">' +
                            '<span class="ma-bab-ped-pill ma-bab-ped-pill--model"><iconify-icon icon="solar:layers-minimalistic-bold"></iconify-icon> <strong>Model:</strong> ' + esc(modelsArr.length ? modelsArr.join(', ') : '-') + '</span>' +
                            '<span class="ma-bab-ped-pill ma-bab-ped-pill--metode"><iconify-icon icon="solar:check-circle-bold"></iconify-icon> <strong>Metode:</strong> ' + esc(metodesArr.length ? metodesArr.join(', ') : '-') + '</span>' +
                            '</div>' +
                            '<div class="ma-bab-summary-sintaks"><iconify-icon icon="solar:routing-2-bold"></iconify-icon> <span><strong>Sintaks:</strong> ' + esc(sintaksStr) + '</span></div>' +
                            '</div>' +
                            '</div>';
                    });
                });
                summaryHtml += '</div>';

                const encodedBabKey = esc(grp.key).replace(/'/g, "\\'");
                html += '<div class="ma-bab-group">' +
                    '<div class="ma-bab-group__head">' +
                    '<div class="ma-bab-group__title-wrap">' +
                    '<div class="ma-bab-group__icon"><iconify-icon icon="solar:book-2-bold"></iconify-icon></div>' +
                    '<div>' +
                    '<div class="ma-bab-group__eyebrow">MODUL AJAR PER BAB &bull; BAB ' + (bIdx + 1) + '</div>' +
                    '<h3 class="ma-bab-group__title">' + esc(grp.label) + '</h3>' +
                    '<div class="ma-bab-group__meta">' +
                    '<span class="ma-tag ma-tag--navy"><iconify-icon icon="solar:calendar-mark-bold"></iconify-icon> ' + totalPertBab + ' Pertemuan</span>' +
                    '<span class="ma-tag ma-tag--teal"><iconify-icon icon="solar:clock-circle-bold"></iconify-icon> ' + totalJpBab + ' JP (' + totalMntBab + ' Menit)</span>' +
                    '</div>' +
                    '</div>' +
                    '</div>' +
                    '<div class="ma-bab-group__actions">' +
                    '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.openBabDetail(' + MA.state.activeKmpId + ',\'' + encodedBabKey + '\')">' +
                    '<iconify-icon icon="solar:book-bookmark-bold"></iconify-icon> Lihat Modul Per Bab' +
                    '</button>' +
                    '<button type="button" class="ilmuna-btn ilmuna-btn--sky ilmuna-btn--sm" onclick="MA.downloadBabPdfBlob(' + MA.state.activeKmpId + ',\'' + encodedBabKey + '\',this)" title="Unduh PDF Modul Ajar Gabungan Per Bab (Deep Learning)">' +
                    '<iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon> Unduh PDF Per Bab' +
                    '</button>' +
                    '</div>' +
                    '</div>' +
                    summaryHtml +
                    '<div class="ma-meeting-grid">';

                grp.items.forEach(function (m) {
                    const isArchived = m.status === 'Archived';
                    const isFinal = !isArchived && m.meeting_status === 'final';
                    const isPub = !isArchived && m.status === 'Published' && !isFinal;
                    const isDraft = !isArchived && m.status === 'Draft' && !isFinal;
                    let stBadge = '<span class="ma-status-pill ma-status-pill--draft"><iconify-icon icon="solar:pen-bold"></iconify-icon> Draft</span>';
                    if (isArchived) {
                        stBadge = '<span class="ma-status-pill ma-status-pill--archived"><iconify-icon icon="solar:archive-bold"></iconify-icon> Diarsipkan</span>';
                    } else if (isFinal) {
                        stBadge = '<span class="ma-status-pill ma-status-pill--final"><iconify-icon icon="solar:lock-bold"></iconify-icon> Final (Terkunci)</span>';
                    } else if (isPub) {
                        stBadge = '<span class="ma-status-pill ma-status-pill--published"><iconify-icon icon="solar:check-circle-bold"></iconify-icon> Terbitkan</span>';
                    }

                    let rightActions = '';
                    // Admin: saat Published -> HANYA Kembalikan ke Draft; saat Final -> Kembalikan ke Guru (Terbitkan) + Arsipkan
                    if (CFG.canUnlockFinal) {
                        if (isPub) {
                            rightActions += '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.reopenToDraftModul(' + m.id + ', false)" title="Buka & Kembalikan ke Draft agar Guru bisa menyunting kembali">' +
                                '<iconify-icon icon="solar:undo-left-bold"></iconify-icon> Kembalikan ke Draft' +
                                '</button>';
                        } else if (isFinal) {
                            rightActions += '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.unlockFinalModul(' + m.id + ', false)" title="Kembalikan ke Guru (Status Terbitkan / Published)">' +
                                '<iconify-icon icon="solar:lock-unlocked-bold"></iconify-icon> Kembalikan ke Guru' +
                                '</button>';
                            rightActions += '<button type="button" class="ilmuna-btn ilmuna-btn--navy ilmuna-btn--sm" onclick="MA.archiveModul(' + m.id + ', false)" title="Arsipkan Modul Ajar (Masuk Tab Arsip Admin &amp; Sembunyikan di Guru)">' +
                                '<iconify-icon icon="solar:archive-bold"></iconify-icon> Arsipkan' +
                                '</button>';
                        }
                    }
                    if (CFG.canManageModul) {
                        rightActions += '<button type="button" class="ilmuna-btn-icon" title="Duplikasi Modul" onclick="MA.duplicateModul(' + m.id + ')"><iconify-icon icon="solar:copy-bold"></iconify-icon></button>';
                        if (isDraft) {
                            rightActions += '<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--del" title="Hapus Modul Ajar" onclick="MA.deleteModul(' + m.id + ')"><iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon></button>';
                        }
                    }

                    const mModels = (Array.isArray(m.model_names) && m.model_names.length) ? m.model_names.join(', ') : (m.primary_model_name || '');
                    const mMetodes = (Array.isArray(m.metode_names) && m.metode_names.length) ? m.metode_names.join(', ') : (m.primary_metode_name || '');
                    const pertLabel = m.pertemuan_label || ('Pertemuan ke-' + m.pertemuan_ke);
                    const jmlPert = Math.max(1, Number(m.jumlah_pertemuan || (Array.isArray(m.pertemuan_list) ? m.pertemuan_list.length : 1)));
                    const jpShow = Number(m.total_jp_all || m.jumlah_jp || 2);
                    const mntShow = Number(m.total_menit_all || m.total_menit || 90);
                    const tpCnt = Array.isArray(m.tp_ids) ? m.tp_ids.length : 0;

                    html += '<div class="ma-meeting-card">' +
                        '<div class="ma-meeting-card__top">' +
                        '<span class="ma-pertemuan-badge"><iconify-icon icon="solar:calendar-mark-bold"></iconify-icon> ' + esc(pertLabel) + '</span>' +
                        stBadge +
                        '</div>' +
                        '<h3 class="ma-meeting-title" onclick="MA.openModulDetail(' + m.id + ')">' + esc(m.judul_modul) + '</h3>' +
                        '<div class="ma-meeting-meta-row">' +
                        '<span class="ma-meeting-meta-item"><iconify-icon icon="solar:calendar-bold"></iconify-icon> ' + formatDateIndo(m.tanggal) + (m.jam_mulai ? ' (' + esc(m.jam_mulai) + '-' + esc(m.jam_selesai || '') + ')' : '') + '</span>' +
                        '<span class="ma-meeting-meta-item"><iconify-icon icon="solar:clock-circle-bold"></iconify-icon> ' + jpShow + ' JP (' + mntShow + ' mnt)</span>' +
                        '<span class="ma-meeting-meta-item"><iconify-icon icon="solar:bookmark-bold"></iconify-icon> ' + esc(m.tahun_pelajaran) + ' &bull; ' + esc(m.semester) + '</span>' +
                        '</div>' +
                        '<div class="ma-meeting-tags">' +
                        (jmlPert > 1 ? '<span class="ma-tag ma-tag--teal"><iconify-icon icon="solar:layers-minimalistic-bold"></iconify-icon> ' + jmlPert + ' Pertemuan</span>' : '') +
                        (tpCnt > 0 ? '<span class="ma-tag"><iconify-icon icon="solar:target-bold"></iconify-icon> ' + tpCnt + ' TP</span>' : '') +
                        (mModels ? '<span class="ma-tag ma-tag--navy">' + esc(mModels) + '</span>' : '') +
                        (mMetodes ? '<span class="ma-tag ma-tag--teal">' + esc(mMetodes) + '</span>' : '') +
                        (m.lampiran && m.lampiran.length ? '<span class="ma-tag"><iconify-icon icon="solar:qr-code-bold"></iconify-icon> ' + m.lampiran.length + ' Lampiran QR</span>' : '') +
                        '</div>' +
                        '<div class="ma-exec-mini">' +
                        '<span>Keterlaksanaan:</span>' +
                        '<span class="ma-exec-dot ma-exec-dot--' + esc(m.status_pembukaan) + '">Buka: ' + (execLabel[m.status_pembukaan] || 'Belum') + '</span>' +
                        '<span class="ma-exec-dot ma-exec-dot--' + esc(m.status_inti) + '">Inti: ' + (execLabel[m.status_inti] || 'Belum') + '</span>' +
                        '<span class="ma-exec-dot ma-exec-dot--' + esc(m.status_penutup) + '">Tutup: ' + (execLabel[m.status_penutup] || 'Belum') + '</span>' +
                        '</div>' +
                        '<div class="ma-meeting-card__foot">' +
                        '<div class="ma-card-actions">' +
                        '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.openModulDetail(' + m.id + ')">' +
                        '<iconify-icon icon="solar:eye-bold"></iconify-icon> Detail' +
                        '</button>' +
                        '<button type="button" class="ilmuna-btn ilmuna-btn--sky ilmuna-btn--sm" onclick="MA.downloadPdfBlob(\'modul\',' + m.id + ',this)" title="Unduh PDF Modul Ajar Pertemuan Ini">' +
                        '<iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon> PDF Modul' +
                        '</button>' +
                        ((isPub || isFinal) ? '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.downloadPdfBlob(\'laporan\',' + m.id + ',this)" title="Unduh Laporan Keterlaksanaan PDF Langsung"><iconify-icon icon="solar:document-text-bold"></iconify-icon> Laporan PDF</button>' : '') +
                        '</div>' +
                        '<div class="ma-card-actions">' + rightActions + '</div>' +
                        '</div>' +
                        '</div>';
                });

                html += '</div></div>';
            });

            html += '</div>';
            container.innerHTML = html;
        },

        async openBabDetail(idKmp, babKey) {
            this.state.activeKmpId = Number(idKmp);
            this.setSubView('bab');
            const cont = document.getElementById('maBabDetailContainer');
            if (cont) cont.innerHTML = '<div class="ma-skeleton-card" style="height:260px;"></div>';
            try {
                const res = await apiGet('get_bab_detail', { id_kmp: idKmp, bab_key: babKey || '' });
                this.renderBabDetailView(res.data);
            } catch (err) {
                notify('error', err.message, 'Gagal Membuka Modul Per Bab');
                this.backToMeetings();
            }
        },

        renderBabDetailView(data) {
            if (!data || !Array.isArray(data.meetings) || !data.meetings.length) return;
            const kmp = data.kmp_info || {};
            const sek = data.sekolah || {};
            const meetings = data.meetings;
            const firstM = meetings[0];
            const babTitle = data.bab_title || firstM.bab_label || 'Bab 1';
            const babKey = data.bab_key || firstM.bab_key || '';

            let totalJp = 0;
            let totalMnt = 0;
            const p5Set = {};
            const mediaSet = {};
            const sumberSet = {};
            const pemahamanList = [];
            const pemantikList = [];
            const asDiag = [], asForm = [], asSum = [], pengRem = [], refGuru = [], refSiswa = [];
            const lkpdList = [], bahanList = [], glosList = [], allLampiran = [];
            const seenLamp = {};

            meetings.forEach(function (mt) {
                totalJp += Number(mt.jumlah_jp || 2);
                totalMnt += Number(mt.total_menit || 90);

                String(mt.profil_pelajar_pancasila || '').split(/[\r\n,;]+/).forEach(function (x) {
                    const t = x.trim(); if (t) p5Set[t] = true;
                });
                String(mt.media_pembelajaran || '').split(/[\r\n,;]+/).forEach(function (x) {
                    const t = x.trim(); if (t) mediaSet[t] = true;
                });
                String(mt.sumber_belajar || '').split(/[\r\n;]+/).forEach(function (x) {
                    const t = x.trim(); if (t) sumberSet[t] = true;
                });

                const pTag = 'Pertemuan ' + mt.pertemuan_ke;
                if (mt.pemahaman_bermakna && mt.pemahaman_bermakna.trim()) pemahamanList.push({ p: pTag, text: mt.pemahaman_bermakna.trim() });
                if (mt.pertanyaan_pemantik && mt.pertanyaan_pemantik.trim()) pemantikList.push({ p: pTag, text: mt.pertanyaan_pemantik.trim() });
                if (mt.asesmen_diagnostik && mt.asesmen_diagnostik.trim()) asDiag.push({ p: pTag, text: mt.asesmen_diagnostik.trim() });
                if (mt.asesmen_formatif && mt.asesmen_formatif.trim()) asForm.push({ p: pTag, text: mt.asesmen_formatif.trim() });
                if (mt.asesmen_sumatif && mt.asesmen_sumatif.trim()) asSum.push({ p: pTag, text: mt.asesmen_sumatif.trim() });
                if (mt.pengayaan_remedial && mt.pengayaan_remedial.trim()) pengRem.push({ p: pTag, text: mt.pengayaan_remedial.trim() });
                if (mt.refleksi_guru && mt.refleksi_guru.trim()) refGuru.push({ p: pTag, text: mt.refleksi_guru.trim() });
                if (mt.refleksi_siswa && mt.refleksi_siswa.trim()) refSiswa.push({ p: pTag, text: mt.refleksi_siswa.trim() });
                if (mt.lkpd && mt.lkpd.trim()) lkpdList.push({ p: pTag, text: mt.lkpd.trim() });
                if (mt.bahan_bacaan && mt.bahan_bacaan.trim()) bahanList.push({ p: pTag, text: mt.bahan_bacaan.trim() });
                if (mt.glosarium && mt.glosarium.trim()) glosList.push({ p: pTag, text: mt.glosarium.trim() });

                (mt.lampiran || []).forEach(function (lf) {
                    const k = lf.url || lf.file_path || lf.id;
                    if (k && !seenLamp[k]) {
                        seenLamp[k] = true;
                        allLampiran.push(Object.assign({}, lf, { _pert: mt.pertemuan_ke }));
                    }
                });
            });

            const encodedBabKey = esc(babKey).replace(/'/g, "\\'");
            document.getElementById('babDetTitle').innerHTML =
                '<span class="ma-tag ma-tag--teal" style="vertical-align:middle;margin-right:6px;">MODUL PER BAB</span> ' + esc(babTitle);
            document.getElementById('babDetSubMeta').innerHTML =
                '<span><iconify-icon icon="solar:book-2-bold"></iconify-icon> ' + esc(kmp.nama_mata_pelajaran || '-') + '</span>' +
                '<span><iconify-icon icon="solar:buildings-2-bold"></iconify-icon> ' + esc(kmp.nama_kelas || '-') + ' (' + esc(firstM.fase || kmp.fase || 'Fase E') + ')</span>' +
                '<span><iconify-icon icon="solar:calendar-mark-bold"></iconify-icon> ' + meetings.length + ' Pertemuan &bull; ' + totalJp + ' JP (' + totalMnt + ' Menit)</span>' +
                '<span><iconify-icon icon="solar:user-speak-bold"></iconify-icon> ' + esc(kmp.nama_guru || 'Dewan Guru') + '</span>';

            document.getElementById('babDetTopActions').innerHTML =
                '<button type="button" class="ilmuna-btn ilmuna-btn--sky ilmuna-btn--sm" onclick="MA.downloadBabPdfBlob(' + Number(kmp.id_kmp || this.state.activeKmpId) + ',\'' + encodedBabKey + '\',this)">' +
                '<iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon> Unduh PDF Modul Per Bab' +
                '</button>';

            const p5List = Object.keys(p5Set);
            const mediaList = Object.keys(mediaSet);
            const sumberList = Object.keys(sumberSet);
            const cpRows = Array.isArray(data.all_cp_rows) ? data.all_cp_rows : [];

            const renderJoinedBlocks = function (arr, emptyMsg) {
                if (!arr.length) return '<div class="ma-selected-empty">' + esc(emptyMsg || 'Belum diisi.') + '</div>';
                return arr.map(function (it) {
                    return '<div class="ma-bab-note-item"><span class="ma-tag ma-tag--navy" style="margin-bottom:5px;">' + esc(it.p) + '</span><div>' + nl2brEsc(it.text) + '</div></div>';
                }).join('');
            };

            // Section II.A: Tabel CP
            let cpTableHtml = '<div class="ma-selected-empty">Belum ada Capaian Pembelajaran (CP) tertaut.</div>';
            if (cpRows.length) {
                cpTableHtml = '<div class="ma-bab-table-wrap"><table class="ma-bab-table"><thead><tr><th style="width:24%;">Elemen</th><th>Capaian Pembelajaran (CP)</th></tr></thead><tbody>' +
                    cpRows.map(function (c) {
                        return '<tr><td><strong>' + esc(c.nama_elemen || 'Elemen') + '</strong></td><td>' + nl2brEsc(c.cp || '-') + '</td></tr>';
                    }).join('') +
                    '</tbody></table></div>';
            }

            // Section II.B: TP/ATP/ITP per Pertemuan
            const tpPerMeetHtml = meetings.map(function (mt) {
                const tps = Array.isArray(mt.tp_rows_resolved) ? mt.tp_rows_resolved : [];
                let tpLines = '';
                if (tps.length) {
                    tpLines = '<ul class="ma-bab-ul">' + tps.map(function (t) {
                        return '<li>' + (t.kode_tp ? '<strong>[' + esc(t.kode_tp) + ']</strong> ' : '') + esc(t.tp || '') + '</li>';
                    }).join('') + '</ul>';
                } else if (mt.tp_custom) {
                    tpLines = '<div>' + nl2brEsc(mt.tp_custom) + '</div>';
                } else {
                    tpLines = '<span style="color:#64748B;">-</span>';
                }
                return '<div class="ma-bab-tp-card">' +
                    '<div class="ma-bab-tp-card__head">' +
                    '<span class="ma-pertemuan-badge">Pertemuan ' + esc(mt.pertemuan_ke) + '</span>' +
                    '<span class="ma-tag">' + esc(mt.jumlah_jp) + ' JP (' + esc(mt.total_menit) + ' mnt)</span>' +
                    (mt.tanggal ? '<span class="ma-tag ma-tag--teal">' + formatDateIndo(mt.tanggal) + '</span>' : '') +
                    '</div>' +
                    '<div style="font-size:13px;color:#0F172A;margin-top:6px;">' + tpLines + '</div>' +
                    (mt.atp_custom ? '<div class="ma-bab-subtext"><strong>ATP:</strong> ' + nl2brEsc(mt.atp_custom) + '</div>' : '') +
                    (mt.itp_custom ? '<div class="ma-bab-subtext"><strong>Indikator (ITP):</strong> ' + nl2brEsc(mt.itp_custom) + '</div>' : '') +
                    '</div>';
            }).join('');

            // Section II.D: Kerangka Pembelajaran (Tabel Pemetaan Pertemuan -> Model -> Metode -> Sintaks)
            const kerangkaRowsHtml = meetings.map(function (mt) {
                const mArr = Array.isArray(mt.model_names) && mt.model_names.length ? mt.model_names : (mt.primary_model_name ? [mt.primary_model_name] : ['-']);
                const mtArr = Array.isArray(mt.metode_names) && mt.metode_names.length ? mt.metode_names : (mt.primary_metode_name ? [mt.primary_metode_name] : ['-']);
                const sxArr = Array.isArray(mt.sintaks_list) ? mt.sintaks_list : [];
                const sxText = sxArr.length
                    ? sxArr.map(function (s) { return (s.tahap_ke ? s.tahap_ke + '. ' : '') + s.nama_fase; }).join(' → ')
                    : '-';
                return '<tr>' +
                    '<td><strong>Pertemuan ' + esc(mt.pertemuan_ke) + '</strong><div style="font-size:11px;color:#64748B;">' + esc(mt.jumlah_jp) + ' JP (' + esc(mt.total_menit) + ' mnt)</div></td>' +
                    '<td>' + esc(mArr.join(', ')) + '</td>' +
                    '<td>' + esc(mtArr.join(', ')) + '</td>' +
                    '<td>' + esc(sxText) + '</td>' +
                    '</tr>';
            }).join('');

            // Section III: Langkah-Langkah Pembelajaran Per Pertemuan (Otomatis dari tiap pertemuan!)
            const langkahPerMeetHtml = meetings.map(function (mt) {
                const mArr = Array.isArray(mt.model_names) && mt.model_names.length ? mt.model_names : (mt.primary_model_name ? [mt.primary_model_name] : ['-']);
                const mtArr = Array.isArray(mt.metode_names) && mt.metode_names.length ? mt.metode_names : (mt.primary_metode_name ? [mt.primary_metode_name] : ['-']);
                const sxArr = Array.isArray(mt.sintaks_list) ? mt.sintaks_list : [];

                let sintaksHtml = '';
                if (sxArr.length) {
                    sintaksHtml = '<div class="ma-bab-sintaks-box">' +
                        '<div class="ma-bab-sintaks-box__title"><iconify-icon icon="solar:routing-2-bold"></iconify-icon> Sintaks Model Pembelajaran (' + esc(mArr.join(', ')) + ')</div>' +
                        '<ol class="ma-sintaks-ol">' +
                        sxArr.map(function (st) {
                            return '<li><strong>' + esc(st.nama_fase || ('Tahap ' + st.tahap_ke)) + '</strong>' +
                                (st.aktivitas_guru ? '<div class="ma-sintaks-sub"><span>Guru:</span> ' + esc(st.aktivitas_guru) + '</div>' : '') +
                                (st.aktivitas_siswa ? '<div class="ma-sintaks-sub"><span>Siswa:</span> ' + esc(st.aktivitas_siswa) + '</div>' : '') +
                                '</li>';
                        }).join('') +
                        '</ol>' +
                        '</div>';
                }

                return '<div class="ma-bab-meet-block">' +
                    '<div class="ma-bab-meet-banner">' +
                    '<div>' +
                    '<div class="ma-bab-meet-banner__title">Pertemuan ke-' + esc(mt.pertemuan_ke) + ' &mdash; ' + esc(mt.judul_modul) + '</div>' +
                    '<div class="ma-bab-meet-banner__meta">' +
                    (mt.tanggal ? formatDateIndo(mt.tanggal) + ' &bull; ' : '') +
                    esc(mt.jumlah_jp) + ' JP (' + esc(mt.total_menit) + ' Menit) &bull; Buka ' + esc(mt.durasi_pembukaan) + 'm / Inti ' + esc(mt.durasi_inti) + 'm / Tutup ' + esc(mt.durasi_penutup) + 'm' +
                    '</div>' +
                    '</div>' +
                    '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.openModulDetail(' + mt.id + ')">' +
                    '<iconify-icon icon="solar:pen-bold"></iconify-icon> Buka Detail Pertemuan' +
                    '</button>' +
                    '</div>' +
                    '<div class="ma-bab-pedag-panel">' +
                    '<div><span class="ma-bab-ped-lbl">Model Pembelajaran</span><div class="ma-bab-ped-val">' + esc(mArr.join(', ')) + '</div></div>' +
                    '<div><span class="ma-bab-ped-lbl">Metode Pembelajaran</span><div class="ma-bab-ped-val">' + esc(mtArr.join(', ')) + '</div></div>' +
                    '</div>' +
                    sintaksHtml +
                    '<div class="ma-bab-stages">' +
                    '<div class="ma-bab-stage">' +
                    '<div class="ma-bab-stage__head"><span>A. Kegiatan Pendahuluan (Berkesadaran, Bermakna, Menggembirakan)</span><span class="ma-tag">' + esc(mt.durasi_pembukaan) + ' Menit</span></div>' +
                    '<div class="ma-bab-stage__body">' + (mt.kegiatan_pendahuluan ? nl2brEsc(mt.kegiatan_pendahuluan) : '-') + '</div>' +
                    '</div>' +
                    '<div class="ma-bab-stage ma-bab-stage--inti">' +
                    '<div class="ma-bab-stage__head"><span>B. Kegiatan Inti (Memahami, Mengaplikasi, Merefleksi)</span><span class="ma-tag ma-tag--teal">' + esc(mt.durasi_inti) + ' Menit</span></div>' +
                    '<div class="ma-bab-stage__body">' + (mt.kegiatan_inti ? nl2brEsc(mt.kegiatan_inti) : '-') + '</div>' +
                    '</div>' +
                    '<div class="ma-bab-stage">' +
                    '<div class="ma-bab-stage__head"><span>C. Kegiatan Penutup (Umpan Balik, Simpulan &amp; Perencanaan Lanjutan)</span><span class="ma-tag">' + esc(mt.durasi_penutup) + ' Menit</span></div>' +
                    '<div class="ma-bab-stage__body">' + (mt.kegiatan_penutup ? nl2brEsc(mt.kegiatan_penutup) : '-') + '</div>' +
                    '</div>' +
                    '</div>' +
                    '</div>';
            }).join('');

            // Section V: QR Lampiran Gabungan
            const lampHtml = allLampiran.length
                ? '<div class="ma-qr-list">' + allLampiran.map(function (f, idx) {
                    const fullUrl = f.url || (CFG.baseUrl + '/' + String(f.file_path || '').replace(/^\/+/, ''));
                    const qrSrc = CFG.endpoint + '?api=1&action=qr_svg&url=' + encodeURIComponent(fullUrl);
                    return '<div class="ma-qr-item">' +
                        '<div class="ma-qr-thumb"><img src="' + esc(qrSrc) + '" alt="QR Lampiran #' + (idx + 1) + '"></div>' +
                        '<div class="ma-qr-meta">' +
                        '<div class="ma-qr-name">#' + (idx + 1) + ' ' + esc(f.file_name) + ' <span class="ma-tag">Pertemuan ' + esc(f._pert) + '</span></div>' +
                        '<div class="ma-qr-url">' + esc(fullUrl) + '</div>' +
                        '<div class="ma-qr-actions"><a href="' + esc(fullUrl) + '" target="_blank" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm"><iconify-icon icon="solar:external-link-bold"></iconify-icon> Buka / Unduh</a></div>' +
                        '</div>' +
                        '</div>';
                }).join('') + '</div>'
                : '<div class="ma-selected-empty">Belum ada lampiran digital pada Bab ini.</div>';

            document.getElementById('maBabDetailContainer').innerHTML =
                // SECTION I: IDENTITAS & INFORMASI UMUM
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head"><h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:document-text-bold"></iconify-icon></span> I. Identitas &amp; Informasi Umum Modul (Deep Learning)</h3></div>' +
                '<div class="ma-section-card__body">' +
                '<div class="ma-bab-table-wrap" style="margin-bottom:14px;">' +
                '<table class="ma-bab-table">' +
                '<tbody>' +
                '<tr><th style="width:22%;">Satuan Pendidikan</th><td style="width:28%;">' + esc(sek.nama_sekolah || 'Satuan Pendidikan') + '</td><th style="width:22%;">Tahun / Semester</th><td style="width:28%;">' + esc(firstM.tahun_pelajaran || '-') + ' / ' + esc(firstM.semester || '-') + '</td></tr>' +
                '<tr><th>Mata Pelajaran</th><td>' + esc(kmp.nama_mata_pelajaran || '-') + '</td><th>Kelas / Fase</th><td>' + esc(kmp.nama_kelas || '-') + ' / ' + esc(firstM.fase || kmp.fase || 'Fase E') + '</td></tr>' +
                '<tr><th>Bab / Topik Utama</th><td><strong>' + esc(babTitle) + '</strong></td><th>Total Alokasi</th><td>' + meetings.length + ' Pertemuan &bull; ' + totalJp + ' JP (' + totalMnt + ' Menit)</td></tr>' +
                '<tr><th>Guru Pengampu</th><td>' + esc(kmp.nama_guru || 'Dewan Guru') + '</td><th>Target Peserta Didik</th><td>' + esc(firstM.target_peserta_didik || 'Peserta Didik Reguler / Tipikal') + '</td></tr>' +
                '</tbody>' +
                '</table>' +
                '</div>' +
                '<div class="ma-form-grid">' +
                '<div class="ma-field"><label class="ma-label">Dimensi Profil Lulusan / P5-PPRA</label>' +
                (p5List.length ? '<div class="ma-chip-row">' + p5List.map(function (p) { return '<span class="ma-tag ma-tag--navy">' + esc(p) + '</span>'; }).join('') + '</div>' : '<div class="ma-selected-empty">Belum ditentukan.</div>') +
                '</div>' +
                '<div class="ma-field"><label class="ma-label">Media &amp; Sumber Belajar Bab</label>' +
                '<div style="font-size:12.5px;color:#334155;line-height:1.6;">' +
                '<strong>Media:</strong> ' + esc(mediaList.length ? mediaList.join(', ') : '-') + '<br>' +
                '<strong>Sumber:</strong> ' + esc(sumberList.length ? sumberList.join('; ') : '-') +
                '</div>' +
                '</div>' +
                '</div>' +
                '</div>' +
                '</div>' +

                // SECTION II: DESAIN PEMBELAJARAN
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head"><h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:target-bold"></iconify-icon></span> II. Desain Pembelajaran (CP, TP/ATP/ITP &amp; Kerangka Pembelajaran)</h3></div>' +
                '<div class="ma-section-card__body">' +
                '<div class="ma-field" style="margin-bottom:16px;"><label class="ma-label">A. Capaian Pembelajaran (CP)</label>' + cpTableHtml + '</div>' +
                '<div class="ma-field" style="margin-bottom:16px;"><label class="ma-label">B. Tujuan Pembelajaran (TP), ATP &amp; ITP Per Pertemuan</label><div class="ma-bab-tp-list">' + tpPerMeetHtml + '</div></div>' +
                '<div class="ma-form-grid" style="margin-bottom:16px;">' +
                '<div class="ma-field"><label class="ma-label">C1. Pemahaman Bermakna</label>' + renderJoinedBlocks(pemahamanList, 'Belum ada pemahaman bermakna.') + '</div>' +
                '<div class="ma-field"><label class="ma-label">C2. Pertanyaan Pemantik</label>' + renderJoinedBlocks(pemantikList, 'Belum ada pertanyaan pemantik.') + '</div>' +
                '</div>' +
                '<div class="ma-field">' +
                '<label class="ma-label">D. Kerangka Pembelajaran Otomatis (Model, Metode &amp; Sintaks Per Pertemuan)</label>' +
                '<div class="ma-bab-table-wrap"><table class="ma-bab-table"><thead><tr><th style="width:16%;">Pertemuan</th><th style="width:24%;">Model Pembelajaran</th><th style="width:22%;">Metode Pembelajaran</th><th>Sintaks Utama</th></tr></thead><tbody>' + kerangkaRowsHtml + '</tbody></table></div>' +
                '</div>' +
                '</div>' +
                '</div>' +

                // SECTION III: LANGKAH-LANGKAH PEMBELAJARAN BERDIFERENSIASI PER PERTEMUAN
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head"><h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:clipboard-list-bold"></iconify-icon></span> III. Langkah-Langkah Pembelajaran Berdiferensiasi (' + meetings.length + ' Pertemuan)</h3></div>' +
                '<div class="ma-section-card__body">' + langkahPerMeetHtml + '</div>' +
                '</div>' +

                // SECTION IV: ASESMEN & REFLEKSI
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head"><h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:checklist-minimalistic-bold"></iconify-icon></span> IV. Asesmen Pembelajaran &amp; Refleksi</h3></div>' +
                '<div class="ma-section-card__body">' +
                '<div class="ma-form-grid">' +
                '<div class="ma-field"><label class="ma-label">A. Asesmen Diagnostik (Awal)</label>' + renderJoinedBlocks(asDiag, 'Belum diisi.') + '</div>' +
                '<div class="ma-field"><label class="ma-label">B. Asesmen Formatif (Proses)</label>' + renderJoinedBlocks(asForm, 'Belum diisi.') + '</div>' +
                '<div class="ma-field"><label class="ma-label">C. Asesmen Sumatif (Akhir)</label>' + renderJoinedBlocks(asSum, 'Belum diisi.') + '</div>' +
                '<div class="ma-field"><label class="ma-label">D. Pengayaan &amp; Remedial</label>' + renderJoinedBlocks(pengRem, 'Belum diisi.') + '</div>' +
                '<div class="ma-field"><label class="ma-label">E1. Refleksi Guru</label>' + renderJoinedBlocks(refGuru, 'Belum diisi.') + '</div>' +
                '<div class="ma-field"><label class="ma-label">E2. Refleksi Peserta Didik</label>' + renderJoinedBlocks(refSiswa, 'Belum diisi.') + '</div>' +
                '</div>' +
                '</div>' +
                '</div>' +

                // SECTION V: LKPD, BAHAN BACAAN, GLOSARIUM & LAMPIRAN QR
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head"><h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:qr-code-bold"></iconify-icon></span> V. LKPD, Bahan Bacaan, Glosarium &amp; Lampiran QR Code</h3></div>' +
                '<div class="ma-section-card__body">' +
                '<div class="ma-form-grid" style="margin-bottom:14px;">' +
                '<div class="ma-field"><label class="ma-label">LKPD (Lembar Kerja Peserta Didik)</label>' + renderJoinedBlocks(lkpdList, 'Belum diisi.') + '</div>' +
                '<div class="ma-field"><label class="ma-label">Bahan Bacaan Guru &amp; Siswa</label>' + renderJoinedBlocks(bahanList, 'Belum diisi.') + '</div>' +
                '<div class="ma-field ma-field--full"><label class="ma-label">Glosarium</label>' + renderJoinedBlocks(glosList, 'Belum diisi.') + '</div>' +
                '</div>' +
                '<label class="ma-label" style="margin-bottom:8px;">Lampiran Digital &amp; QR Code Gabungan Bab</label>' +
                lampHtml +
                '</div>' +
                '</div>';
        },

        async reopenToDraftModul(id, fromDetail) {
            const ok = await confirmAction({
                title: 'Kembalikan ke Draft',
                message: 'Kembalikan modul ajar yang sudah diterbitkan ini ke status Draft agar Guru dapat menyunting kembali isinya?',
                confirmText: 'Ya, Kembalikan ke Draft'
            });
            if (!ok) return;
            try {
                const res = await apiPost('reopen_to_draft', { id: id });
                notify('success', res.message);
                await this.loadBootstrap(false);
                if (fromDetail) {
                    await this.openModulDetail(id, false, true);
                } else if (this.state.activeTab === 'arsip') {
                    await this.loadArsipTab();
                } else {
                    await this.loadMeetings(this.state.activeKmpId);
                }
            } catch (err) {
                notify('error', err.message);
            }
        },

        async unlockFinalModul(id, fromDetail) {
            const ok = await confirmAction({
                title: 'Kembalikan ke Guru (Status Terbitkan)',
                message: 'Buka kunci Final modul ini dan kembalikan ke Guru dengan status Terbitkan (Published) agar Guru dapat memperbarui keterlaksanaan lalu memfinalisasi ulang?',
                confirmText: 'Ya, Kembalikan ke Guru'
            });
            if (!ok) return;
            try {
                const res = await apiPost('unlock_final', { id: id });
                notify('success', res.message);
                await this.loadBootstrap(false);
                if (fromDetail) {
                    await this.openModulDetail(id, false, true);
                } else {
                    await this.loadMeetings(this.state.activeKmpId);
                }
            } catch (err) {
                notify('error', err.message);
            }
        },

        async archiveModul(id, fromDetail) {
            const ok = await confirmAction({
                title: 'Arsipkan Modul Ajar',
                message: 'Modul ajar yang sudah difinalisasi ini akan dipindahkan ke Tab Arsip Modul Ajar (khusus Admin) dan disembunyikan dari tampilan Guru. Lanjutkan?',
                confirmText: 'Ya, Arsipkan'
            });
            if (!ok) return;
            try {
                const res = await apiPost('archive_modul', { id: id });
                notify('success', res.message);
                await this.loadBootstrap(false);
                if (fromDetail) {
                    this.state.detailFromArsip = true;
                    await this.openModulDetail(id, false, true);
                } else {
                    await this.loadMeetings(this.state.activeKmpId);
                }
            } catch (err) {
                notify('error', err.message);
            }
        },

        async unarchiveModul(id, target, fromDetail) {
            const labelMap = {
                draft: { title: 'Keluarkan dari Arsip ke Draft', msg: 'Keluarkan modul ini dari Arsip dan kembalikan ke Guru dengan status Draft?', btn: 'Ya, Kembalikan ke Draft' },
                published: { title: 'Keluarkan dari Arsip ke Guru', msg: 'Keluarkan modul ini dari Arsip dan kembalikan ke Guru dengan status Terbitkan (Published)?', btn: 'Ya, Kembalikan ke Guru' },
                final: { title: 'Pulihkan ke Status Final', msg: 'Keluarkan modul ini dari Arsip dan pulihkan ke daftar aktif dengan status Final?', btn: 'Ya, Pulihkan' }
            };
            const cfg = labelMap[target] || labelMap.published;
            const ok = await confirmAction({
                title: cfg.title,
                message: cfg.msg,
                confirmText: cfg.btn
            });
            if (!ok) return;
            try {
                const res = await apiPost('unarchive_modul', { id: id, target: target || 'published' });
                notify('success', res.message);
                await this.loadBootstrap(false);
                if (fromDetail) {
                    this.state.detailFromArsip = false;
                    await this.openModulDetail(id, false, true);
                } else {
                    await this.loadArsipTab();
                }
            } catch (err) {
                notify('error', err.message);
            }
        },

        async openArsipDetail(id) {
            this.state.detailFromArsip = true;
            this.state.activeTab = 'modul';
            const pMod = document.getElementById('paneModul');
            const pAr = document.getElementById('paneArsip');
            if (pAr) pAr.classList.remove('is-active');
            if (pMod) pMod.classList.add('is-active');
            await this.openModulDetail(id, false, false);
        },

        async loadArsipTab() {
            const container = document.getElementById('maArsipContainer');
            if (!container || !CFG.canUnlockFinal) return;
            container.innerHTML = '<div class="ma-skeleton-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));"><div class="ma-skeleton-card"></div><div class="ma-skeleton-card"></div></div>';
            try {
                const q = document.getElementById('arsipSearchInput') ? document.getElementById('arsipSearchInput').value.trim() : '';
                const idKmp = document.getElementById('arsipKmpFilter') ? document.getElementById('arsipKmpFilter').value : '';
                const tahun = document.getElementById('arsipTahunFilter') ? document.getElementById('arsipTahunFilter').value : '';
                const res = await apiGet('list_archived_modul', { q: q, id_kmp: idKmp, tahun: tahun });
                const list = (res.data && res.data.modul_list) ? res.data.modul_list : [];

                if (!list.length) {
                    container.innerHTML =
                        '<div class="ma-empty-state">' +
                        '<div class="ma-empty-icon"><iconify-icon icon="solar:archive-bold"></iconify-icon></div>' +
                        '<h3>Belum Ada Modul Ajar di Arsip</h3>' +
                        '<p>Modul ajar yang sudah difinalisasi oleh Guru dan Anda arsipkan akan tampil di sini serta disembunyikan dari tampilan Guru.</p>' +
                        '</div>';
                    return;
                }

                let html = '<div class="ma-meeting-grid">';
                list.forEach(function (m) {
                    const pLbl = m.pertemuan_label || ('Pertemuan ke-' + m.pertemuan_ke);
                    const jmlPert = Math.max(1, Number(m.jumlah_pertemuan || (Array.isArray(m.pertemuan_list) ? m.pertemuan_list.length : 1)));
                    const jpShow = Number(m.total_jp_all || m.jumlah_jp || 2);
                    const mntShow = Number(m.total_menit_all || m.total_menit || 90);
                    html += '<div class="ma-meeting-card">' +
                        '<div class="ma-meeting-card__top">' +
                        '<span class="ma-pertemuan-badge"><iconify-icon icon="solar:calendar-mark-bold"></iconify-icon> ' + esc(pLbl) + (jmlPert > 1 ? ' (' + jmlPert + ' Pert)' : '') + '</span>' +
                        '<span class="ma-status-pill ma-status-pill--archived"><iconify-icon icon="solar:archive-bold"></iconify-icon> Diarsipkan</span>' +
                        '</div>' +
                        '<h3 class="ma-meeting-title" onclick="MA.openArsipDetail(' + m.id + ')">' + esc(m.judul_modul) + '</h3>' +
                        '<div class="ma-meeting-meta-row">' +
                        '<span class="ma-meeting-meta-item"><iconify-icon icon="solar:book-2-bold"></iconify-icon> ' + esc(m.nama_mata_pelajaran || '-') + '</span>' +
                        '<span class="ma-meeting-meta-item"><iconify-icon icon="solar:buildings-2-bold"></iconify-icon> ' + esc(m.nama_kelas || '-') + ' (' + esc(m.fase || '') + ')</span>' +
                        '<span class="ma-meeting-meta-item"><iconify-icon icon="solar:user-speak-bold"></iconify-icon> ' + esc(m.nama_guru || 'Dewan Guru') + '</span>' +
                        '</div>' +
                        '<div class="ma-meeting-meta-row">' +
                        '<span class="ma-meeting-meta-item"><iconify-icon icon="solar:calendar-bold"></iconify-icon> ' + formatDateIndo(m.tanggal) + '</span>' +
                        '<span class="ma-meeting-meta-item"><iconify-icon icon="solar:clock-circle-bold"></iconify-icon> ' + jpShow + ' JP (' + mntShow + ' mnt)</span>' +
                        '<span class="ma-meeting-meta-item"><iconify-icon icon="solar:bookmark-bold"></iconify-icon> ' + esc(m.tahun_pelajaran) + ' &bull; ' + esc(m.semester) + '</span>' +
                        '</div>' +
                        '<div class="ma-meeting-card__foot">' +
                        '<div class="ma-card-actions">' +
                        '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.openArsipDetail(' + m.id + ')"><iconify-icon icon="solar:eye-bold"></iconify-icon> Detail</button>' +
                        '<button type="button" class="ilmuna-btn ilmuna-btn--sky ilmuna-btn--sm" onclick="MA.downloadPdfBlob(\'modul\',' + m.id + ',this)"><iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon> PDF Modul</button>' +
                        '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.downloadPdfBlob(\'laporan\',' + m.id + ',this)"><iconify-icon icon="solar:document-text-bold"></iconify-icon> Laporan PDF</button>' +
                        '</div>' +
                        '<div class="ma-card-actions">' +
                        '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.unarchiveModul(' + m.id + ',\'published\',false)" title="Keluarkan dari Arsip &amp; Kembalikan ke Guru (Status Terbitkan)"><iconify-icon icon="solar:restart-bold"></iconify-icon> Kembalikan ke Guru</button>' +
                        '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.unarchiveModul(' + m.id + ',\'draft\',false)" title="Keluarkan dari Arsip &amp; Kembalikan ke Draft"><iconify-icon icon="solar:undo-left-bold"></iconify-icon> Ke Draft</button>' +
                        '</div>' +
                        '</div>' +
                        '</div>';
                });
                html += '</div>';
                container.innerHTML = html;
            } catch (err) {
                notify('error', err.message, 'Gagal Memuat Arsip');
            }
        },

        async duplicateModul(id) {
            const ok = await confirmAction({
                title: 'Duplikasi Modul Ajar',
                message: 'Buat salinan Draft baru dari modul ajar ini untuk pertemuan berikutnya?',
                confirmText: 'Ya, Duplikasi'
            });
            if (!ok) return;
            try {
                const res = await apiPost('duplicate_modul', { id: id });
                notify('success', res.message);
                await this.loadBootstrap(false);
                await this.loadMeetings(this.state.activeKmpId);
            } catch (err) {
                notify('error', err.message);
            }
        },

        async deleteModul(id, fromDetail) {
            const ok = await confirmAction({
                title: 'Hapus Modul Ajar',
                message: 'Modul ajar beserta seluruh berkas lampirannya akan dihapus permanen. Lanjutkan?',
                confirmText: 'Ya, Hapus',
                danger: true
            });
            if (!ok) return;
            try {
                const res = await apiPost('delete_modul', { id: id });
                notify('success', res.message);
                await this.loadBootstrap(false);
                if (fromDetail) this.backToMeetings();
                else await this.loadMeetings(this.state.activeKmpId);
            } catch (err) {
                notify('error', err.message);
            }
        },

        /* ======================================================================
         * SUB-VIEW C: DETAIL & EDITOR MODUL AJAR (ADMIN READ-ONLY + UNLOCK + PDF | GURU FULL)
         * ====================================================================== */
        cloneModulPertemuanList(m) {
            const rawList = (m && Array.isArray(m.pertemuan_list) && m.pertemuan_list.length)
                ? m.pertemuan_list
                : [m || {}];
            return rawList.map(function (p, idx) {
                const perJp = Math.max(10, parseInt(p.alokasi_per_jp || (m && m.alokasi_per_jp) || 45, 10) || 45);
                const jmlJp = Math.max(1, parseInt(p.jumlah_jp || (m && m.jumlah_jp) || 2, 10) || 2);
                return {
                    id: Number(p.id || 0),
                    pertemuan_ke: Math.max(1, parseInt(p.pertemuan_ke || (idx + 1), 10) || (idx + 1)),
                    id_jadwal_pelajaran: Number(p.id_jadwal_pelajaran || 0),
                    id_prosem_detail: Number(p.id_prosem_detail || 0),
                    tanggal: p.tanggal || '',
                    jam_mulai: p.jam_mulai || '07:30',
                    jam_selesai: p.jam_selesai || '09:00',
                    alokasi_per_jp: perJp,
                    jumlah_jp: jmlJp,
                    durasi_pembukaan: parseInt(p.durasi_pembukaan, 10) || 0,
                    durasi_inti: parseInt(p.durasi_inti, 10) || 0,
                    durasi_penutup: parseInt(p.durasi_penutup, 10) || 0,
                    tp_ids: Array.isArray(p.tp_ids) ? p.tp_ids.map(Number).filter(Boolean) : [],
                    tp_custom: p.tp_custom || '',
                    atp_custom: p.atp_custom || '',
                    itp_custom: p.itp_custom || '',
                    model_ids: Array.isArray(p.model_ids) ? p.model_ids.map(Number).filter(Boolean) : [],
                    metode_ids: Array.isArray(p.metode_ids) ? p.metode_ids.map(Number).filter(Boolean) : [],
                    kegiatan_pendahuluan: p.kegiatan_pendahuluan || '',
                    kegiatan_inti: p.kegiatan_inti || '',
                    kegiatan_penutup: p.kegiatan_penutup || '',
                    status_pembukaan: p.status_pembukaan || 'belum',
                    status_inti: p.status_inti || 'belum',
                    status_penutup: p.status_penutup || 'belum',
                    catatan_pembukaan: p.catatan_pembukaan || '',
                    catatan_inti: p.catatan_inti || '',
                    catatan_penutup: p.catatan_penutup || ''
                };
            });
        },

        getActiveDetPert() {
            if (!Array.isArray(this.state.detPertemuanList) || !this.state.detPertemuanList.length) {
                const m = this.state.activeDetail && this.state.activeDetail.modul;
                this.state.detPertemuanList = this.cloneModulPertemuanList(m);
                this.state.detActivePertIdx = 0;
            }
            if (this.state.detActivePertIdx < 0 || this.state.detActivePertIdx >= this.state.detPertemuanList.length) {
                this.state.detActivePertIdx = 0;
            }
            return this.state.detPertemuanList[this.state.detActivePertIdx];
        },

        syncDomToActiveDetPert() {
            const p = this.getActiveDetPert();
            if (!p) return;
            const elVal = function (id, fb) {
                const el = document.getElementById(id);
                return el ? el.value : fb;
            };
            if (document.getElementById('detPertemuan')) p.pertemuan_ke = Math.max(1, parseInt(elVal('detPertemuan', String(p.pertemuan_ke)), 10) || 1);
            if (document.getElementById('detTanggal')) p.tanggal = String(elVal('detTanggal', '') || '').trim();
            if (document.getElementById('detJamMulai')) p.jam_mulai = String(elVal('detJamMulai', '07:30') || '').trim();
            if (document.getElementById('detJamSelesai')) p.jam_selesai = String(elVal('detJamSelesai', '09:00') || '').trim();
            if (document.getElementById('detPerJp')) p.alokasi_per_jp = Math.max(10, parseInt(elVal('detPerJp', '45'), 10) || 45);
            if (document.getElementById('detJmlJp')) p.jumlah_jp = Math.max(1, parseInt(elVal('detJmlJp', '2'), 10) || 2);
            if (document.getElementById('detDurBuka')) p.durasi_pembukaan = Math.max(0, parseInt(elVal('detDurBuka', '14'), 10) || 0);
            if (document.getElementById('detDurInti')) p.durasi_inti = Math.max(0, parseInt(elVal('detDurInti', '63'), 10) || 0);
            if (document.getElementById('detDurTutup')) p.durasi_penutup = Math.max(0, parseInt(elVal('detDurTutup', '13'), 10) || 0);
            if (document.getElementById('detTpCustom')) p.tp_custom = String(elVal('detTpCustom', '') || '').trim();
            if (document.getElementById('detAtpCustom')) p.atp_custom = String(elVal('detAtpCustom', '') || '').trim();
            if (document.getElementById('detItpCustom')) p.itp_custom = String(elVal('detItpCustom', '') || '').trim();
            if (document.getElementById('detKegBuka')) p.kegiatan_pendahuluan = String(elVal('detKegBuka', '') || '').trim();
            if (document.getElementById('detKegInti')) p.kegiatan_inti = String(elVal('detKegInti', '') || '').trim();
            if (document.getElementById('detKegTutup')) p.kegiatan_penutup = String(elVal('detKegTutup', '') || '').trim();
        },

        async openModulDetail(id, startEdit, preserveScroll) {
            const keepScroll = !!preserveScroll && this.state.activeSubView === 'detail';
            const prevY = keepScroll ? window.scrollY : 0;
            this.state.activeModulId = Number(id);
            this.state.detailEditMode = !!(startEdit && CFG.canManageModul);
            this.setSubView('detail', keepScroll);
            const cont = document.getElementById('maDetailContainer');
            if (cont && !keepScroll) cont.innerHTML = '<div class="ma-skeleton-card" style="height:260px;"></div>';

            try {
                const res = await apiGet('get_modul_detail', { id: id });
                this.state.activeDetail = res.data;
                this.state.activeKmpId = Number(res.data.modul.id_kelas_mata_pelajaran);
                this.state.detPertemuanList = this.cloneModulPertemuanList(res.data.modul);
                this.state.detActivePertIdx = 0;
                if (!CFG.canManageModul || res.data.modul.status !== 'Draft' || res.data.modul.meeting_status === 'final') {
                    this.state.detailEditMode = false;
                }
                this.renderDetailView();
                if (keepScroll) {
                    window.scrollTo({ top: prevY, behavior: 'auto' });
                }
            } catch (err) {
                notify('error', err.message, 'Gagal Membuka Detail');
                this.backToMeetings();
            }
        },

        buildLampiranHtml(m) {
            const isFinal = m.meeting_status === 'final';
            if (!m.lampiran || !m.lampiran.length) {
                return '<p style="font-size:12.5px;color:#64748B;margin:0;">Belum ada lampiran digital terunggah.</p>';
            }
            return '<div class="ma-qr-list">' + m.lampiran.map(function (f, idx) {
                const fullUrl = f.url || (CFG.baseUrl + '/' + String(f.file_path || '').replace(/^\/+/, ''));
                const qrSrc = CFG.endpoint + '?api=1&action=qr_svg&url=' + encodeURIComponent(fullUrl);
                return '<div class="ma-qr-item">' +
                    '<div class="ma-qr-thumb" title="Scan QR untuk membuka lampiran">' +
                    '<img src="' + esc(qrSrc) + '" alt="QR Lampiran #' + (idx + 1) + '">' +
                    '</div>' +
                    '<div class="ma-qr-meta">' +
                    '<div class="ma-qr-name" title="' + esc(f.file_name) + '">#' + (idx + 1) + ' ' + esc(f.file_name) + '</div>' +
                    '<div style="font-size:11px;color:#64748B;">' + formatBytes(f.file_size) + ' &bull; QR tercetak otomatis di PDF</div>' +
                    '<div class="ma-qr-url" title="' + esc(fullUrl) + '">' + esc(fullUrl) + '</div>' +
                    '<div class="ma-qr-actions">' +
                    '<a href="' + esc(fullUrl) + '" target="_blank" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm"><iconify-icon icon="solar:external-link-bold"></iconify-icon> Buka / Unduh</a>' +
                    ((CFG.canManageModul && !isFinal) ? '<button type="button" class="ilmuna-btn ilmuna-btn--danger ilmuna-btn--sm" onclick="MA.deleteLampiran(' + m.id + ',\'' + esc(f.id) + '\')"><iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon></button>' : '') +
                    '</div>' +
                    '</div>' +
                    '</div>';
            }).join('') + '</div>';
        },

        updateDetailLampiranInPlace(newLampiran) {
            if (!this.state.activeDetail || !this.state.activeDetail.modul) return;
            this.state.activeDetail.modul.lampiran = Array.isArray(newLampiran) ? newLampiran : [];
            const formEl = document.getElementById('detInlineLinkForm');
            if (formEl) formEl.remove();
            const listWrap = document.getElementById('detLampiranList');
            if (listWrap) {
                listWrap.innerHTML = this.buildLampiranHtml(this.state.activeDetail.modul);
            }
        },

        renderDetPertemuanTabs() {
            const list = this.state.detPertemuanList || [];
            const activeIdx = this.state.detActivePertIdx || 0;
            let totalJp = 0;
            list.forEach(function (it) { totalJp += Math.max(1, parseInt(it.jumlah_jp, 10) || 2); });
            const pill = document.getElementById('detPertSummaryPill');
            if (pill) pill.textContent = list.length + ' Pertemuan • Total ' + totalJp + ' JP';

            const cont = document.getElementById('detPertemuanTabs');
            if (!cont) return;
            cont.innerHTML = list.map(function (it, idx) {
                const isAct = idx === activeIdx;
                const tpCnt = Array.isArray(it.tp_ids) ? it.tp_ids.length : 0;
                const delBtn = list.length > 1
                    ? '<span class="ma-pert-tab__del" role="button" tabindex="0" title="Hapus Pertemuan" onclick="MA.removeDetPertemuan(' + idx + ', event)">&times;</span>'
                    : '';
                return '<button type="button" class="ma-pert-tab' + (isAct ? ' is-active' : '') + '" onclick="MA.switchDetPertemuan(' + idx + ')">' +
                    '<span>Pertemuan ' + esc(it.pertemuan_ke || (idx + 1)) + '</span>' +
                    '<span class="ma-pert-tab__badge' + (tpCnt === 0 ? ' is-warn' : '') + '">' + tpCnt + ' TP</span>' +
                    delBtn +
                    '</button>';
            }).join('') +
                '<button type="button" class="ma-pert-add-btn" onclick="MA.addDetPertemuan()">' +
                '<iconify-icon icon="solar:add-circle-bold"></iconify-icon> Tambah Pertemuan' +
                '</button>';
        },

        renderDetTpChecklist() {
            const grid = document.getElementById('detTpChecklist');
            const cntEl = document.getElementById('detTpCount');
            const d = this.state.activeDetail;
            if (!grid || !d) return;
            const p = this.getActiveDetPert();
            const cpId = document.getElementById('detCpSelect') ? Number(document.getElementById('detCpSelect').value) : ((d.modul.cp_ids && d.modul.cp_ids[0]) ? Number(d.modul.cp_ids[0]) : 0);
            const q = (document.getElementById('detTpSearch') ? document.getElementById('detTpSearch').value : '').trim().toLowerCase();
            const allTps = cpId
                ? (d.tp_list || []).filter(function (t) { return Number(t.id_cp) === cpId; })
                : (d.tp_list || []);
            const selIds = (p && Array.isArray(p.tp_ids)) ? p.tp_ids : [];
            if (cntEl) cntEl.textContent = selIds.length + ' TP dipilih / ' + allTps.length;
            if (!allTps.length) {
                grid.innerHTML = '<div style="grid-column:1/-1;font-size:12.5px;color:#64748B;padding:12px;text-align:center;">Belum ada TP untuk CP terpilih.</div>';
                return;
            }
            const filtered = allTps.filter(function (t) {
                if (!q) return true;
                const hay = ((t.kode_tp || '') + ' ' + (t.bab_nama || t.materi_pokok || '') + ' ' + (t.tp || '')).toLowerCase();
                return hay.indexOf(q) !== -1;
            });
            if (!filtered.length) {
                grid.innerHTML = '<div style="grid-column:1/-1;font-size:12.5px;color:#64748B;padding:12px;text-align:center;">Tidak ada TP yang cocok dengan pencarian "' + esc(q) + '".</div>';
                return;
            }
            grid.innerHTML = filtered.map(function (t) {
                const isChk = selIds.indexOf(Number(t.id)) !== -1;
                const babLbl = (t.bab_nama || t.materi_pokok || '').trim();
                return '<label class="ma-check-card' + (isChk ? ' is-checked' : '') + '">' +
                    '<input type="checkbox" class="det-tp-chk" value="' + t.id + '"' + (isChk ? ' checked' : '') + ' onchange="MA.onDetTpToggle(' + t.id + ', this)">' +
                    '<div class="ma-check-card__body">' +
                    '<div style="display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap;margin-bottom:2px;">' +
                    '<span class="ma-check-card__title" style="margin-bottom:0;">' + esc(t.kode_tp ? ('TP ' + t.kode_tp) : ('TP #' + t.id)) + (babLbl ? ' • ' + esc(babLbl) : '') + '</span>' +
                    '<span style="font-size:10.5px;font-weight:700;color:#0D7A87;background:rgba(13,122,135,0.09);padding:1px 7px;border-radius:999px;">' + (t.alokasi_jam || 2) + ' JP</span>' +
                    '</div>' +
                    '<span class="ma-check-card__desc">' + esc(t.tp || '') + '</span>' +
                    '</div>' +
                    '</label>';
            }).join('');
        },

        renderDetActivePertEditor() {
            const wrap = document.getElementById('detActivePertEditor');
            if (!wrap) return;
            const p = this.getActiveDetPert();
            if (!p) return;
            const totalMnt = (Number(p.alokasi_per_jp) || 45) * (Number(p.jumlah_jp) || 2);
            const sumDur = (Number(p.durasi_pembukaan) || 0) + (Number(p.durasi_inti) || 0) + (Number(p.durasi_penutup) || 0);
            const durExceeded = sumDur > totalMnt;

            const modelHtml = (this.state.models || []).map(function (mod) {
                const chk = (p.model_ids || []).indexOf(Number(mod.id)) !== -1;
                return '<label class="ma-check-card' + (chk ? ' is-checked' : '') + '">' +
                    '<input type="checkbox" class="det-model-chk" value="' + mod.id + '"' + (chk ? ' checked' : '') + ' onchange="MA.onDetModelToggle(' + mod.id + ', this)">' +
                    '<div class="ma-check-card__body"><span class="ma-check-card__title">' + esc(mod.nama_model) + '</span><span class="ma-check-card__desc">' + esc((mod.deskripsi || '').slice(0, 85)) + '</span></div>' +
                    '</label>';
            }).join('');

            const metodeHtml = (this.state.metodes || []).map(function (mt) {
                const chk = (p.metode_ids || []).indexOf(Number(mt.id)) !== -1;
                return '<label class="ma-check-card' + (chk ? ' is-checked' : '') + '">' +
                    '<input type="checkbox" class="det-metode-chk" value="' + mt.id + '"' + (chk ? ' checked' : '') + ' onchange="MA.onDetMetodeToggle(' + mt.id + ', this)">' +
                    '<div class="ma-check-card__body"><span class="ma-check-card__title">' + esc(mt.nama_metode) + '</span></div>' +
                    '</label>';
            }).join('');

            wrap.innerHTML =
                '<div class="ma-form-grid ma-form-grid--3" style="margin-bottom:14px;">' +
                '<div class="ma-field"><label class="ma-label">Pertemuan Ke- <span class="req">*</span></label><input type="number" class="ma-input" id="detPertemuan" value="' + esc(p.pertemuan_ke) + '" min="1" oninput="MA.onDetPertemuanKeInput()"></div>' +
                '<div class="ma-field"><label class="ma-label">Tanggal Pelaksanaan</label><input type="text" class="ma-input" id="detTanggal" data-ilm-calendar="date" value="' + esc(p.tanggal || '') + '"></div>' +
                '<div class="ma-field"><label class="ma-label">Jam Mulai &ndash; Selesai</label><div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;"><input type="time" class="ma-input" id="detJamMulai" value="' + esc(p.jam_mulai || '07:30') + '"><input type="time" class="ma-input" id="detJamSelesai" value="' + esc(p.jam_selesai || '09:00') + '"></div></div>' +
                '</div>' +

                // Multi-TP Checklist per Pertemuan
                '<div class="ma-field ma-field--full" style="margin-bottom:14px;">' +
                '<div class="ma-label-row">' +
                '<label class="ma-label">Tujuan Pembelajaran (TP) Pertemuan ke-' + esc(p.pertemuan_ke) + ' (Checklist — Bisa &gt;1 TP) <span class="req">*</span></label>' +
                '<span class="ma-tag ma-tag--navy" id="detTpCount">0 TP dipilih</span>' +
                '</div>' +
                '<div class="ma-tp-checklist-toolbar">' +
                '<input type="text" class="ma-input" id="detTpSearch" placeholder="Cari kode TP, materi pokok / bab, atau deskripsi TP..." oninput="MA.renderDetTpChecklist()">' +
                '<button type="button" class="ma-expand-btn" onclick="MA.selectAllDetTp()"><iconify-icon icon="solar:checklist-bold"></iconify-icon> Pilih Semua</button>' +
                '<button type="button" class="ma-expand-btn" onclick="MA.clearAllDetTp()"><iconify-icon icon="solar:restart-bold"></iconify-icon> Reset</button>' +
                '</div>' +
                '<div class="ma-check-grid ma-check-grid--scroll" id="detTpChecklist" style="max-height:220px;"></div>' +
                '</div>' +

                '<div class="ma-form-grid" style="margin-bottom:14px;">' +
                '<div class="ma-field"><div class="ma-label-row"><label class="ma-label">Alur Tujuan Pembelajaran (ATP — Pertemuan Ini)</label><button type="button" class="ma-expand-btn" onclick="MA.openTextPopup(\'Alur Tujuan Pembelajaran (ATP)\',\'detAtpCustom\',false)"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button></div><textarea class="ma-textarea" id="detAtpCustom">' + esc(p.atp_custom || '') + '</textarea></div>' +
                '<div class="ma-field"><div class="ma-label-row"><label class="ma-label">Indikator Ketercapaian (ITP — Pertemuan Ini)</label><button type="button" class="ma-expand-btn" onclick="MA.openTextPopup(\'Indikator Ketercapaian (ITP)\',\'detItpCustom\',false)"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button></div><textarea class="ma-textarea" id="detItpCustom">' + esc(p.itp_custom || '') + '</textarea></div>' +
                '<textarea id="detTpCustom" style="display:none;">' + esc(p.tp_custom || '') + '</textarea>' +
                '</div>' +

                // Model & Metode per Pertemuan
                '<div class="ma-field ma-field--full" style="margin-bottom:14px;">' +
                '<div class="ma-label-row" style="margin-bottom:6px;">' +
                '<label class="ma-label">Model Pembelajaran (Pertemuan ke-' + esc(p.pertemuan_ke) + ')</label>' +
                '<div style="display:flex;gap:6px;flex-wrap:wrap;">' +
                '<button type="button" class="ma-expand-btn" onclick="MA.copyDetPedagogyToAll()"><iconify-icon icon="solar:copy-bold"></iconify-icon> Salin ke Semua Pertemuan</button>' +
                '<button type="button" class="ma-expand-btn" onclick="MA.applySintaksToDetail()"><iconify-icon icon="solar:magic-stick-3-bold"></iconify-icon> Terapkan Sintaks ke Kegiatan</button>' +
                '</div>' +
                '</div>' +
                '<div class="ma-check-grid ma-check-grid--scroll" style="max-height:210px;">' + modelHtml + '</div>' +
                '</div>' +
                '<div class="ma-field ma-field--full" style="margin-bottom:14px;">' +
                '<label class="ma-label">Metode Pembelajaran (Pertemuan ke-' + esc(p.pertemuan_ke) + ')</label>' +
                '<div class="ma-check-grid ma-check-grid--scroll" style="max-height:190px;">' + metodeHtml + '</div>' +
                '</div>' +

                // Alokasi Waktu & Skenario Kegiatan per Pertemuan
                '<div class="ma-form-grid ma-form-grid--4" style="margin-bottom:12px;">' +
                '<div class="ma-field"><label class="ma-label">Menit / JP</label><input type="number" class="ma-input" id="detPerJp" value="' + esc(p.alokasi_per_jp) + '" oninput="MA.recalcDetDuration(true)"></div>' +
                '<div class="ma-field"><label class="ma-label">Jumlah JP</label><input type="number" class="ma-input" id="detJmlJp" value="' + esc(p.jumlah_jp) + '" oninput="MA.recalcDetDuration(true)"></div>' +
                '<div class="ma-field"><label class="ma-label">Pembukaan (mnt)</label><input type="number" class="ma-input" id="detDurBuka" value="' + esc(p.durasi_pembukaan) + '" oninput="MA.recalcDetDuration(false)"></div>' +
                '<div class="ma-field"><label class="ma-label">Inti / Penutup (mnt)</label><div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;"><input type="number" class="ma-input" id="detDurInti" value="' + esc(p.durasi_inti) + '" oninput="MA.recalcDetDuration(false)"><input type="number" class="ma-input" id="detDurTutup" value="' + esc(p.durasi_penutup) + '" oninput="MA.recalcDetDuration(false)"></div></div>' +
                '</div>' +
                '<div class="ma-duration-box' + (durExceeded ? ' is-exceeded' : '') + '" id="detDurationSummary" style="margin-bottom:14px;">' +
                '<span>Alokasi Pertemuan ke-' + esc(p.pertemuan_ke) + ': <strong>' + totalMnt + ' Menit</strong> (' + esc(p.jumlah_jp) + ' JP &times; ' + esc(p.alokasi_per_jp) + ' mnt)</span>' +
                '<span>Terpakai: <strong>' + sumDur + ' Menit</strong>' + (durExceeded ? ' — Melebihi Alokasi!' : '') + '</span>' +
                '</div>' +
                '<div class="ma-form-grid">' +
                '<div class="ma-field ma-field--full"><div class="ma-label-row"><label class="ma-label">Kegiatan Pendahuluan / Pembukaan (Pertemuan ke-' + esc(p.pertemuan_ke) + ')</label><button type="button" class="ma-expand-btn" onclick="MA.openTextPopup(\'Kegiatan Pendahuluan\',\'detKegBuka\',false)"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button></div><textarea class="ma-textarea" id="detKegBuka">' + esc(p.kegiatan_pendahuluan || '') + '</textarea></div>' +
                '<div class="ma-field ma-field--full"><div class="ma-label-row"><label class="ma-label">Kegiatan Inti (Pertemuan ke-' + esc(p.pertemuan_ke) + ')</label><button type="button" class="ma-expand-btn" onclick="MA.openTextPopup(\'Kegiatan Inti\',\'detKegInti\',false)"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button></div><textarea class="ma-textarea ma-textarea--lg" id="detKegInti">' + esc(p.kegiatan_inti || '') + '</textarea></div>' +
                '<div class="ma-field ma-field--full"><div class="ma-label-row"><label class="ma-label">Kegiatan Penutup (Pertemuan ke-' + esc(p.pertemuan_ke) + ')</label><button type="button" class="ma-expand-btn" onclick="MA.openTextPopup(\'Kegiatan Penutup\',\'detKegTutup\',false)"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button></div><textarea class="ma-textarea" id="detKegTutup">' + esc(p.kegiatan_penutup || '') + '</textarea></div>' +
                '</div>';

            this.renderDetTpChecklist();
            this.renderDetPertemuanTabs();
            if (window.IlmunaCalendar && typeof window.IlmunaCalendar.bind === 'function') {
                window.IlmunaCalendar.bind('#detTanggal', false, 'date');
                window.IlmunaCalendar.bind('#detJamMulai, #detJamSelesai', true, 'time');
            }
        },

        switchDetPertemuan(idx) {
            const list = this.state.detPertemuanList || [];
            if (idx < 0 || idx >= list.length || idx === this.state.detActivePertIdx) return;
            this.syncDomToActiveDetPert();
            this.state.detActivePertIdx = idx;
            this.renderDetActivePertEditor();
        },

        addDetPertemuan() {
            this.syncDomToActiveDetPert();
            const list = this.state.detPertemuanList || [];
            let maxP = 0;
            list.forEach(function (it) {
                const pk = parseInt(it.pertemuan_ke, 10) || 0;
                if (pk > maxP) maxP = pk;
            });
            const prev = list[this.state.detActivePertIdx] || list[list.length - 1] || {};
            const nextP = createEmptyPertemuanObj(maxP + 1, {
                jam_mulai: prev.jam_mulai || '07:30',
                jam_selesai: prev.jam_selesai || '09:00',
                alokasi_per_jp: prev.alokasi_per_jp || 45,
                jumlah_jp: prev.jumlah_jp || 2
            });
            list.push(nextP);
            this.state.detActivePertIdx = list.length - 1;
            this.renderDetActivePertEditor();
            this.updateDetailAutoTitle();
            notify('info', 'Pertemuan ke-' + nextP.pertemuan_ke + ' ditambahkan. Silakan centang minimal 1 TP dan isi kegiatannya.');
        },

        removeDetPertemuan(idx, ev) {
            if (ev) { ev.preventDefault(); ev.stopPropagation(); }
            const list = this.state.detPertemuanList || [];
            if (list.length <= 1) {
                notify('warning', 'Minimal harus ada 1 pertemuan dalam modul ajar.');
                return;
            }
            this.syncDomToActiveDetPert();
            list.splice(idx, 1);
            if (this.state.detActivePertIdx >= list.length) {
                this.state.detActivePertIdx = list.length - 1;
            }
            this.renderDetActivePertEditor();
            this.updateDetailAutoTitle();
        },

        async copyDetPedagogyToAll() {
            this.syncDomToActiveDetPert();
            const list = this.state.detPertemuanList || [];
            if (list.length <= 1) {
                notify('info', 'Saat ini baru ada 1 pertemuan di modul ajar ini.');
                return;
            }
            const cur = this.getActiveDetPert();
            if (!cur.model_ids.length && !cur.metode_ids.length) {
                notify('warning', 'Pilih minimal 1 Model atau Metode pada pertemuan aktif terlebih dahulu.');
                return;
            }
            let tpl = null;
            try {
                const res = await apiPost('merge_pedagogy', { model_ids: cur.model_ids, metode_ids: cur.metode_ids });
                tpl = res.data || null;
            } catch (e) {}
            list.forEach(function (it, i) {
                if (i === this.state.detActivePertIdx) return;
                it.model_ids = cur.model_ids.slice();
                it.metode_ids = cur.metode_ids.slice();
                if (tpl) {
                    if (!it.kegiatan_pendahuluan) it.kegiatan_pendahuluan = tpl.pembukaan || '';
                    if (!it.kegiatan_inti) it.kegiatan_inti = tpl.inti || '';
                    if (!it.kegiatan_penutup) it.kegiatan_penutup = tpl.penutup || '';
                }
            }, this);
            notify('success', 'Model & Metode pertemuan ini disalin ke seluruh ' + list.length + ' pertemuan.');
        },

        onDetPertemuanKeInput() {
            const p = this.getActiveDetPert();
            const val = Math.max(1, parseInt(document.getElementById('detPertemuan').value, 10) || 1);
            if (p) p.pertemuan_ke = val;
            this.renderDetPertemuanTabs();
            this.updateDetailAutoTitle();
        },

        syncDetTpTextFromChecked() {
            const d = this.state.activeDetail;
            const p = this.getActiveDetPert();
            if (!d || !p) return;
            const tpRows = [];
            (p.tp_ids || []).forEach(function (tid) {
                const f = (d.tp_list || []).find(function (t) { return Number(t.id) === Number(tid); });
                if (f) tpRows.push(f);
            });
            const tpLines = [], atpLines = [], itpLines = [];
            let firstBab = '';
            tpRows.forEach(function (t) {
                tpLines.push((t.kode_tp ? '[' + t.kode_tp + '] ' : '') + (t.tp || ''));
                if (!firstBab) firstBab = (t.bab_nama || t.materi_pokok || '').trim();
                const pref = tpRows.length > 1 && t.kode_tp ? ('[TP ' + t.kode_tp + '] ') : '';
                (t.atp_list || []).forEach(function (a) { atpLines.push('• ' + pref + a.atp); });
                (t.itp_list || []).forEach(function (i) { itpLines.push((i.kode_itp ? '[' + i.kode_itp + '] ' : '• ') + pref + i.itp); });
            });
            p.tp_custom = tpLines.join('\n');
            p.atp_custom = atpLines.join('\n');
            p.itp_custom = itpLines.join('\n');
            if (document.getElementById('detTpCustom')) document.getElementById('detTpCustom').value = p.tp_custom;
            if (document.getElementById('detAtpCustom')) document.getElementById('detAtpCustom').value = p.atp_custom;
            if (document.getElementById('detItpCustom')) document.getElementById('detItpCustom').value = p.itp_custom;
            const babInp = document.getElementById('detNamaBab');
            if (babInp && firstBab && !babInp.value.trim()) babInp.value = firstBab;
        },

        onDetTpToggle(tpId, chkEl) {
            const p = this.getActiveDetPert();
            if (!p) return;
            const id = Number(tpId);
            const list = (p.tp_ids || []).slice();
            const idx = list.indexOf(id);
            if (chkEl && chkEl.checked) {
                if (idx === -1) list.push(id);
            } else {
                if (idx !== -1) list.splice(idx, 1);
            }
            if (chkEl && chkEl.closest('.ma-check-card')) {
                chkEl.closest('.ma-check-card').classList.toggle('is-checked', !!chkEl.checked);
            }
            p.tp_ids = list;
            this.syncDetTpTextFromChecked();
            this.renderDetTpChecklist();
            this.renderDetPertemuanTabs();
            this.updateDetailAutoTitle();
        },

        selectAllDetTp() {
            const d = this.state.activeDetail;
            const p = this.getActiveDetPert();
            if (!d || !p) return;
            const cpId = document.getElementById('detCpSelect') ? Number(document.getElementById('detCpSelect').value) : 0;
            const allTps = cpId
                ? (d.tp_list || []).filter(function (t) { return Number(t.id_cp) === cpId; })
                : (d.tp_list || []);
            p.tp_ids = allTps.map(function (t) { return Number(t.id); });
            this.syncDetTpTextFromChecked();
            this.renderDetTpChecklist();
            this.renderDetPertemuanTabs();
            this.updateDetailAutoTitle();
        },

        clearAllDetTp() {
            const p = this.getActiveDetPert();
            if (!p) return;
            p.tp_ids = [];
            this.syncDetTpTextFromChecked();
            this.renderDetTpChecklist();
            this.renderDetPertemuanTabs();
            this.updateDetailAutoTitle();
        },

        onDetModelToggle(modelId, chkEl) {
            const p = this.getActiveDetPert();
            if (!p) return;
            const id = Number(modelId);
            const list = (p.model_ids || []).slice();
            const idx = list.indexOf(id);
            if (chkEl && chkEl.checked) {
                if (idx === -1) list.push(id);
            } else {
                if (idx !== -1) list.splice(idx, 1);
            }
            if (chkEl && chkEl.closest('.ma-check-card')) {
                chkEl.closest('.ma-check-card').classList.toggle('is-checked', !!chkEl.checked);
            }
            p.model_ids = list;
        },

        onDetMetodeToggle(metodeId, chkEl) {
            const p = this.getActiveDetPert();
            if (!p) return;
            const id = Number(metodeId);
            const list = (p.metode_ids || []).slice();
            const idx = list.indexOf(id);
            if (chkEl && chkEl.checked) {
                if (idx === -1) list.push(id);
            } else {
                if (idx !== -1) list.splice(idx, 1);
            }
            if (chkEl && chkEl.closest('.ma-check-card')) {
                chkEl.closest('.ma-check-card').classList.toggle('is-checked', !!chkEl.checked);
            }
            p.metode_ids = list;
        },

        renderDetailView() {
            const d = this.state.activeDetail;
            if (!d || !d.modul) return;
            const m = d.modul;
            const isArchived = m.status === 'Archived';
            const isFinal = !isArchived && m.meeting_status === 'final';
            const isDraft = !isArchived && m.status === 'Draft' && !isFinal;
            const isPub = !isArchived && m.status === 'Published' && !isFinal;
            const ed = CFG.canManageModul && this.state.detailEditMode && isDraft;
            const dis = ed ? '' : ' disabled';

            const pertList = (Array.isArray(m.pertemuan_list) && m.pertemuan_list.length) ? m.pertemuan_list : [m];
            const pertLabel = m.pertemuan_label || ('Pertemuan ke-' + m.pertemuan_ke);
            const totalJpAll = Number(m.total_jp_all || m.jumlah_jp || 2);
            const totalMntAll = Number(m.total_menit_all || m.total_menit || 90);

            let stBadge = '<span class="ma-status-pill ma-status-pill--draft"><iconify-icon icon="solar:pen-bold"></iconify-icon> Draft</span>';
            if (isArchived) stBadge = '<span class="ma-status-pill ma-status-pill--archived"><iconify-icon icon="solar:archive-bold"></iconify-icon> Diarsipkan</span>';
            else if (isFinal) stBadge = '<span class="ma-status-pill ma-status-pill--final"><iconify-icon icon="solar:lock-bold"></iconify-icon> Final (Terkunci)</span>';
            else if (isPub) stBadge = '<span class="ma-status-pill ma-status-pill--published"><iconify-icon icon="solar:check-circle-bold"></iconify-icon> Terbitkan</span>';

            document.getElementById('detTitle').innerHTML = esc(m.judul_modul) + ' ' + stBadge;
            document.getElementById('detSubMeta').innerHTML =
                '<span><iconify-icon icon="solar:book-2-bold"></iconify-icon> ' + esc(m.nama_mata_pelajaran) + '</span>' +
                '<span><iconify-icon icon="solar:buildings-2-bold"></iconify-icon> ' + esc(m.nama_kelas) + ' (' + esc(m.fase) + ')</span>' +
                '<span><iconify-icon icon="solar:user-speak-bold"></iconify-icon> ' + esc(m.nama_guru) + '</span>' +
                '<span><iconify-icon icon="solar:calendar-mark-bold"></iconify-icon> ' + esc(pertLabel) + (pertList.length > 1 ? ' (' + pertList.length + ' Pertemuan)' : '') + '</span>' +
                '<span><iconify-icon icon="solar:clock-circle-bold"></iconify-icon> ' + totalJpAll + ' JP (' + totalMntAll + ' Menit)</span>';

            let actHtml = '';
            if (CFG.canManageModul) {
                if (isDraft) {
                    if (ed) {
                        actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.saveDetailChanges()"><iconify-icon icon="solar:diskette-bold"></iconify-icon> Simpan Perubahan</button>';
                        actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.toggleDetailEdit(false)">Batal Edit</button>';
                    } else {
                        actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.toggleDetailEdit(true)"><iconify-icon icon="solar:pen-bold"></iconify-icon> Mode Edit</button>';
                        actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.togglePublishModul(' + m.id + ')"><iconify-icon icon="solar:rocket-2-bold"></iconify-icon> Terbitkan (Publish)</button>';
                    }
                } else if (isPub) {
                    actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--gold ilmuna-btn--sm" onclick="MA.finalizeModul(' + m.id + ')"><iconify-icon icon="solar:lock-keyhole-bold"></iconify-icon> Finalisasi</button>';
                }
            }

            if (CFG.canUnlockFinal) {
                if (isPub) {
                    actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.reopenToDraftModul(' + m.id + ', true)"><iconify-icon icon="solar:undo-left-bold"></iconify-icon> Kembalikan ke Draft</button>';
                } else if (isFinal) {
                    actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.unlockFinalModul(' + m.id + ', true)"><iconify-icon icon="solar:lock-unlocked-bold"></iconify-icon> Kembalikan ke Guru</button>';
                    actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--navy ilmuna-btn--sm" onclick="MA.archiveModul(' + m.id + ', true)"><iconify-icon icon="solar:archive-bold"></iconify-icon> Arsipkan</button>';
                } else if (isArchived) {
                    actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.unarchiveModul(' + m.id + ', \'published\', true)"><iconify-icon icon="solar:restart-bold"></iconify-icon> Kembalikan ke Guru</button>';
                    actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.unarchiveModul(' + m.id + ', \'draft\', true)"><iconify-icon icon="solar:undo-left-bold"></iconify-icon> Kembalikan ke Draft</button>';
                }
            }

            actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--sky ilmuna-btn--sm" onclick="MA.downloadPdfBlob(\'modul\',' + m.id + ',this)"><iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon> Unduh PDF Modul</button>';
            if (isPub || isFinal || isArchived) {
                actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.downloadPdfBlob(\'laporan\',' + m.id + ',this)"><iconify-icon icon="solar:document-text-bold"></iconify-icon> Unduh Laporan PDF</button>';
            }
            if (CFG.canManageModul && isDraft) {
                actHtml += '<button type="button" class="ilmuna-btn ilmuna-btn--danger ilmuna-btn--sm" onclick="MA.deleteModul(' + m.id + ', true)"><iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon> Hapus</button>';
            }
            document.getElementById('detTopActions').innerHTML = actHtml;

            let bannerHtml = '';
            if (isArchived) {
                bannerHtml = '<div class="ma-alert-banner ma-alert-banner--amber"><div class="ma-alert-banner__body"><iconify-icon icon="solar:archive-bold"></iconify-icon><div><p class="ma-alert-banner__title">Modul Ajar Berada di Arsip Admin</p><p class="ma-alert-banner__desc">Modul ini disembunyikan dari tampilan Guru. Anda dapat mengunduh PDF atau mengeluarkannya dari Arsip melalui tombol di atas.</p></div></div></div>';
            } else if (isFinal) {
                const unlockHint = CFG.canUnlockFinal
                    ? 'Sebagai Administrator, Anda dapat menekan <strong>"Kembalikan ke Guru"</strong> (kembali ke status Terbitkan) atau <strong>"Arsipkan"</strong> untuk memindahkannya ke Tab Arsip Modul Ajar.'
                    : 'Modul ajar terkunci setelah finalisasi dan tidak dapat dikembalikan ke status Terbitkan secara mandiri. Hubungi Admin Kurikulum jika perlu dikembalikan.';
                bannerHtml = '<div class="ma-alert-banner ma-alert-banner--teal"><div class="ma-alert-banner__body"><iconify-icon icon="solar:lock-bold"></iconify-icon><div><p class="ma-alert-banner__title">Pertemuan Sudah Difinalisasi (Terkunci)</p><p class="ma-alert-banner__desc">' + unlockHint + '</p></div></div></div>';
            } else if (!CFG.canManageModul) {
                const pubHint = isPub
                    ? 'Modul ini berstatus <strong>Terbitkan</strong>. Anda dapat meninjau dokumen, mengunduh PDF, atau menekan <strong>"Kembalikan ke Draft"</strong> jika Guru perlu merevisi isi modul.'
                    : 'Anda dapat meninjau kelengkapan modul ajar dan mengunduh dokumen PDF resmi beserta QR Code lampiran.';
                bannerHtml = '<div class="ma-alert-banner ma-alert-banner--teal"><div class="ma-alert-banner__body"><iconify-icon icon="solar:eye-bold"></iconify-icon><div><p class="ma-alert-banner__title">Mode Pemantauan Administrator</p><p class="ma-alert-banner__desc">' + pubHint + '</p></div></div></div>';
            } else if (isPub) {
                bannerHtml = '<div class="ma-alert-banner ma-alert-banner--teal"><div class="ma-alert-banner__body"><iconify-icon icon="solar:check-circle-bold"></iconify-icon><div><p class="ma-alert-banner__title">Modul Diterbitkan — Catat Status Keterlaksanaan di Bawah</p><p class="ma-alert-banner__desc">Modul yang sudah diterbitkan tidak dapat dikembalikan ke Draft secara mandiri (hanya Admin yang dapat membukanya kembali ke Draft). Simpan keterlaksanaan KBM lalu klik <strong>"Finalisasi"</strong> bila selesai.</p></div></div></div>';
            }

            const primaryCpId = (m.cp_ids && m.cp_ids[0]) ? Number(m.cp_ids[0]) : 0;
            const primaryCpObj = (d.cp_list || []).find(function (c) { return Number(c.id) === primaryCpId; });
            const cpOptsHtml = '<option value="0">-- Pilih CP --</option>' + (d.cp_list || []).map(function (c) {
                const lbl = (c.nama_elemen ? '[' + c.nama_elemen + '] ' : '') + String(c.cp || '').slice(0, 100);
                return '<option value="' + c.id + '"' + (Number(c.id) === primaryCpId ? ' selected' : '') + '>' + esc(lbl) + '</option>';
            }).join('');

            const materiOpts = '<option value="">-- Tidak ditautkan --</option>' + this.state.materiList.map(function (mt) {
                return '<option value="' + mt.id + '"' + (Number(m.id_materi) === Number(mt.id) ? ' selected' : '') + '>' + esc(mt.judul_materi) + '</option>';
            }).join('');

            const tahunOpts = this.state.tahunList.map(function (t) {
                return '<option value="' + esc(t) + '"' + (m.tahun_pelajaran === t ? ' selected' : '') + '>' + esc(t) + '</option>';
            }).join('');

            // SECTION 2: Keterlaksanaan per pertemuan
            const execDisabled = !(CFG.canManageModul && isPub);
            const buildExecCard = function (key, title, curStatus, curNote, dur) {
                const normSt = String(curStatus || 'belum').toLowerCase();
                const mkBtn = function (val, lbl) {
                    const cls = normSt === val ? (' is-' + val) : '';
                    return '<button type="button" class="ma-exec-opt' + cls + '" data-exec-key="' + key + '" data-exec-val="' + val + '"' +
                        (execDisabled ? ' disabled' : ' onclick="MA.selectExecStatus(\'' + key + '\',\'' + val + '\')"') + '>' + lbl + '</button>';
                };
                return '<div class="ma-exec-card">' +
                    '<div class="ma-exec-card__title"><span>' + title + '</span><span class="ma-tag">' + (dur || 0) + ' mnt</span></div>' +
                    '<input type="hidden" id="execStatus_' + key + '" value="' + esc(normSt) + '">' +
                    '<div class="ma-exec-radio-row">' + mkBtn('belum', 'Belum') + mkBtn('sebagian', 'Sebagian') + mkBtn('terlaksana', 'Terlaksana') + '</div>' +
                    '<textarea class="ma-textarea" id="execNote_' + key + '" style="min-height:74px;" placeholder="Catatan pelaksanaan / kendala..."' + (execDisabled ? ' disabled' : '') + '>' + esc(curNote || '') + '</textarea>' +
                    '</div>';
            };

            let execBodyHtml = '';
            if (pertList.length === 1) {
                const p0 = pertList[0];
                execBodyHtml = '<div class="ma-exec-grid">' +
                    buildExecCard('0_pembukaan', 'Pembukaan / Pendahuluan', p0.status_pembukaan || m.status_pembukaan, p0.catatan_pembukaan || m.catatan_pembukaan, p0.durasi_pembukaan || m.durasi_pembukaan) +
                    buildExecCard('0_inti', 'Kegiatan Inti', p0.status_inti || m.status_inti, p0.catatan_inti || m.catatan_inti, p0.durasi_inti || m.durasi_inti) +
                    buildExecCard('0_penutup', 'Penutup', p0.status_penutup || m.status_penutup, p0.catatan_penutup || m.catatan_penutup, p0.durasi_penutup || m.durasi_penutup) +
                    '</div>';
            } else {
                execBodyHtml = pertList.map(function (pt, idx) {
                    return '<div class="ma-exec-pert-group">' +
                        '<div class="ma-exec-pert-group__head">' +
                        '<span><iconify-icon icon="solar:calendar-mark-bold" style="color:#0D7A87;vertical-align:middle;"></iconify-icon> Pertemuan ke-' + esc(pt.pertemuan_ke) + (pt.tanggal ? ' &bull; ' + formatDateIndo(pt.tanggal) : '') + '</span>' +
                        '<span class="ma-tag ma-tag--teal">' + esc(pt.jumlah_jp || 2) + ' JP (' + esc(pt.total_menit || ((pt.jumlah_jp || 2) * (pt.alokasi_per_jp || 45))) + ' mnt)</span>' +
                        '</div>' +
                        '<div class="ma-exec-grid">' +
                        buildExecCard(idx + '_pembukaan', 'Pembukaan / Pendahuluan', pt.status_pembukaan, pt.catatan_pembukaan, pt.durasi_pembukaan) +
                        buildExecCard(idx + '_inti', 'Kegiatan Inti', pt.status_inti, pt.catatan_inti, pt.durasi_inti) +
                        buildExecCard(idx + '_penutup', 'Penutup', pt.status_penutup, pt.catatan_penutup, pt.durasi_penutup) +
                        '</div>' +
                        '</div>';
                }).join('');
            }

            // SECTION 3: CP + DAFTAR PERTEMUAN (EDIT MODE = TAB EDITOR | VIEW MODE = RINGKASAN + KARTU PER PERTEMUAN)
            const self = this;
            let section3BodyHtml = '';
            if (ed) {
                section3BodyHtml =
                    '<div class="ma-field ma-field--full" style="margin-bottom:14px;">' +
                    '<label class="ma-label">Capaian Pembelajaran (CP) — Berlaku untuk Modul Ini</label>' +
                    '<select class="ma-select" id="detCpSelect" onchange="MA.onDetailCpSelectChange()">' + cpOptsHtml + '</select>' +
                    '</div>' +
                    '<div class="ma-pert-panel" style="margin-bottom:16px;">' +
                    '<div class="ma-pert-panel__head">' +
                    '<div>' +
                    '<div class="ma-pert-panel__title"><iconify-icon icon="solar:layers-minimalistic-bold"></iconify-icon><span>Kelola Pertemuan dalam Modul Ajar Ini</span></div>' +
                    '<div class="ma-pert-panel__sub">Tambah atau pilih tab pertemuan untuk menyunting daftar TP (checklist &gt;1 TP), jadwal, Model, Metode &amp; Skenario Kegiatannya.</div>' +
                    '</div>' +
                    '<span class="ma-tag ma-tag--navy" id="detPertSummaryPill">' + this.state.detPertemuanList.length + ' Pertemuan</span>' +
                    '</div>' +
                    '<div class="ma-pert-tabs" id="detPertemuanTabs"></div>' +
                    '</div>' +
                    '<div id="detActivePertEditor"></div>';
            } else {
                const cpCardHtml = primaryCpObj
                    ? '<div style="background:#F8FAFC;border:1px solid #E2E8F0;border-left:4px solid #1D3B5E;border-radius:11px;padding:11px 14px;margin-bottom:14px;font-size:13px;line-height:1.55;color:#1E293B;">' +
                      '<div style="font-size:11.5px;font-weight:800;color:#1D3B5E;text-transform:uppercase;margin-bottom:4px;">Capaian Pembelajaran (CP)' + (primaryCpObj.nama_elemen ? ' &mdash; Elemen ' + esc(primaryCpObj.nama_elemen) : '') + '</div>' +
                      nl2brEsc(primaryCpObj.cp || '-') +
                      '</div>'
                    : '';

                let overviewTableHtml = '';
                if (pertList.length > 1) {
                    overviewTableHtml =
                        '<div class="ma-overview-table-wrap">' +
                        '<table class="ma-overview-table">' +
                        '<thead><tr><th style="width:14%;">Pertemuan</th><th style="width:24%;">TP Terkait</th><th style="width:20%;">Model</th><th style="width:18%;">Metode</th><th style="width:24%;">Sintaks Utama</th></tr></thead>' +
                        '<tbody>' +
                        pertList.map(function (pt) {
                            const tpRows = Array.isArray(pt.tp_rows_resolved) ? pt.tp_rows_resolved : [];
                            const tpLbl = tpRows.length
                                ? tpRows.map(function (t) { return t.kode_tp ? ('TP ' + t.kode_tp) : String(t.tp || '').slice(0, 35); }).join(', ')
                                : (pt.tp_custom ? String(pt.tp_custom).slice(0, 50) : '-');
                            const mNames = Array.isArray(pt.model_names) && pt.model_names.length ? pt.model_names.join(', ') : '-';
                            const mtNames = Array.isArray(pt.metode_names) && pt.metode_names.length ? pt.metode_names.join(', ') : '-';
                            const sxArr = Array.isArray(pt.sintaks_list) ? pt.sintaks_list : [];
                            const sxStr = sxArr.length ? sxArr.map(function (s) { return (s.tahap_ke ? s.tahap_ke + '. ' : '') + s.nama_fase; }).join(' → ') : '-';
                            return '<tr>' +
                                '<td><strong>Pertemuan ' + esc(pt.pertemuan_ke) + '</strong><div style="font-size:11px;color:#64748B;">' + esc(pt.jumlah_jp || 2) + ' JP (' + esc(pt.total_menit || 90) + ' mnt)</div></td>' +
                                '<td>' + esc(tpLbl) + '</td>' +
                                '<td>' + esc(mNames) + '</td>' +
                                '<td>' + esc(mtNames) + '</td>' +
                                '<td>' + esc(sxStr) + '</td>' +
                                '</tr>';
                        }).join('') +
                        '</tbody></table></div>';
                }

                const pertCardsHtml = pertList.map(function (pt) {
                    const tpRows = Array.isArray(pt.tp_rows_resolved) ? pt.tp_rows_resolved : [];
                    const pModelIds = Array.isArray(pt.model_ids) ? pt.model_ids.map(Number) : [];
                    const pMetodeIds = Array.isArray(pt.metode_ids) ? pt.metode_ids.map(Number) : [];
                    const selModels = (self.state.models || []).filter(function (mod) { return pModelIds.indexOf(Number(mod.id)) !== -1; });
                    const selMetodes = (self.state.metodes || []).filter(function (mt) { return pMetodeIds.indexOf(Number(mt.id)) !== -1; });
                    const sxArr = Array.isArray(pt.sintaks_list) ? pt.sintaks_list : [];

                    let tpBlockHtml = '';
                    if (tpRows.length) {
                        tpBlockHtml = '<div style="display:flex;flex-direction:column;gap:6px;">' +
                            tpRows.map(function (t) {
                                return '<div style="background:#F0FDFA;border:1px solid #CCFBF1;border-left:3px solid #0D7A87;border-radius:9px;padding:8px 11px;font-size:12.8px;color:#0F172A;line-height:1.5;">' +
                                    (t.kode_tp ? '<span class="ma-tag ma-tag--teal" style="margin-right:6px;">TP ' + esc(t.kode_tp) + '</span>' : '') +
                                    esc(t.tp || '') +
                                    '</div>';
                            }).join('') + '</div>';
                    } else if (pt.tp_custom) {
                        tpBlockHtml = '<div style="font-size:13px;color:#1E293B;line-height:1.55;">' + nl2brEsc(pt.tp_custom) + '</div>';
                    } else {
                        tpBlockHtml = '<div class="ma-selected-empty">Belum ada TP terpilih.</div>';
                    }

                    const selModelCards = selModels.length
                        ? '<div class="ma-selected-list">' + selModels.map(function (mod) {
                            return '<div class="ma-selected-card ma-selected-card--model">' +
                                '<div class="ma-selected-card__icon"><iconify-icon icon="solar:layers-minimalistic-bold"></iconify-icon></div>' +
                                '<div class="ma-selected-card__body"><div class="ma-selected-card__title">' + esc(mod.nama_model) + '</div>' +
                                (mod.deskripsi ? '<div class="ma-selected-card__desc">' + esc(mod.deskripsi) + '</div>' : '') +
                                '</div></div>';
                        }).join('') + '</div>'
                        : '<div class="ma-selected-empty">Belum ada model dipilih.</div>';

                    const selMetodeCards = selMetodes.length
                        ? '<div class="ma-selected-list">' + selMetodes.map(function (mt) {
                            return '<div class="ma-selected-card ma-selected-card--metode">' +
                                '<div class="ma-selected-card__icon"><iconify-icon icon="solar:check-circle-bold"></iconify-icon></div>' +
                                '<div class="ma-selected-card__body"><div class="ma-selected-card__title">' + esc(mt.nama_metode) + '</div>' +
                                (mt.deskripsi ? '<div class="ma-selected-card__desc">' + esc(mt.deskripsi) + '</div>' : '') +
                                '</div></div>';
                        }).join('') + '</div>'
                        : '<div class="ma-selected-empty">Belum ada metode dipilih.</div>';

                    const sintaksHtml = sxArr.length
                        ? '<div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:11px;padding:11px 13px;">' +
                          '<div style="font-size:11.5px;font-weight:800;color:#0D7A87;text-transform:uppercase;margin-bottom:6px;"><iconify-icon icon="solar:routing-2-bold" style="vertical-align:middle;"></iconify-icon> ' + esc(pt.merged_pedagogy_title || 'Sintaks Terpadu (Otomatis Dilebur)') + '</div>' +
                          '<ol class="ma-sintaks-ol">' + sxArr.map(function (st) {
                              return '<li><strong>' + esc(st.nama_fase || ('Tahap ' + st.tahap_ke)) + '</strong>' +
                                  (st.aktivitas_guru ? '<div class="ma-sintaks-sub"><span>Guru:</span> ' + esc(st.aktivitas_guru) + '</div>' : '') +
                                  (st.aktivitas_siswa ? '<div class="ma-sintaks-sub"><span>Siswa:</span> ' + esc(st.aktivitas_siswa) + '</div>' : '') +
                                  '</li>';
                          }).join('') + '</ol></div>'
                        : '';

                    const pTotalMnt = pt.total_menit || ((Number(pt.jumlah_jp) || 2) * (Number(pt.alokasi_per_jp) || 45));
                    return '<div class="ma-det-pert-card">' +
                        '<div class="ma-det-pert-card__head">' +
                        '<div>' +
                        '<div class="ma-det-pert-card__title">Pertemuan ke-' + esc(pt.pertemuan_ke) + '</div>' +
                        '<div class="ma-det-pert-card__meta">' +
                        (pt.tanggal ? formatDateIndo(pt.tanggal) + (pt.jam_mulai ? ' (' + esc(pt.jam_mulai) + '-' + esc(pt.jam_selesai || '') + ')' : '') + ' &bull; ' : '') +
                        esc(pt.jumlah_jp || 2) + ' JP &times; ' + esc(pt.alokasi_per_jp || 45) + ' mnt = ' + pTotalMnt + ' Menit' +
                        '</div>' +
                        '</div>' +
                        '<span class="ma-tag" style="background:rgba(255,255,255,0.18);color:#FFFFFF;border-color:rgba(255,255,255,0.28);">' + tpRows.length + ' TP &bull; Buka ' + esc(pt.durasi_pembukaan || 0) + 'm / Inti ' + esc(pt.durasi_inti || 0) + 'm / Tutup ' + esc(pt.durasi_penutup || 0) + 'm</span>' +
                        '</div>' +
                        '<div class="ma-det-pert-card__body">' +
                        '<div><label class="ma-label" style="margin-bottom:6px;display:block;">Tujuan Pembelajaran (TP) Pertemuan Ini (' + tpRows.length + ')</label>' + tpBlockHtml + '</div>' +
                        ((pt.atp_custom || pt.itp_custom)
                            ? '<div class="ma-form-grid">' +
                              '<div class="ma-field"><label class="ma-label">Alur Tujuan Pembelajaran (ATP)</label><div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;padding:10px 12px;font-size:12.8px;line-height:1.55;color:#1E293B;">' + (pt.atp_custom ? nl2brEsc(pt.atp_custom) : '-') + '</div></div>' +
                              '<div class="ma-field"><label class="ma-label">Indikator Ketercapaian (ITP)</label><div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;padding:10px 12px;font-size:12.8px;line-height:1.55;color:#1E293B;">' + (pt.itp_custom ? nl2brEsc(pt.itp_custom) : '-') + '</div></div>' +
                              '</div>'
                            : '') +
                        '<div class="ma-form-grid">' +
                        '<div class="ma-field"><div class="ma-label-row"><label class="ma-label">Model Pembelajaran Dipilih</label><span class="ma-tag ma-tag--navy">' + selModels.length + ' Dipilih</span></div>' + selModelCards + '</div>' +
                        '<div class="ma-field"><div class="ma-label-row"><label class="ma-label">Metode Pembelajaran Dipilih</label><span class="ma-tag ma-tag--teal">' + selMetodes.length + ' Dipilih</span></div>' + selMetodeCards + '</div>' +
                        '</div>' +
                        sintaksHtml +
                        '<div class="ma-bab-stages" style="padding:0;">' +
                        '<div class="ma-bab-stage"><div class="ma-bab-stage__head"><span>A. Kegiatan Pendahuluan / Pembukaan</span><span class="ma-tag">' + esc(pt.durasi_pembukaan || 0) + ' Menit</span></div><div class="ma-bab-stage__body">' + (pt.kegiatan_pendahuluan ? nl2brEsc(pt.kegiatan_pendahuluan) : '-') + '</div></div>' +
                        '<div class="ma-bab-stage ma-bab-stage--inti"><div class="ma-bab-stage__head"><span>B. Kegiatan Inti</span><span class="ma-tag ma-tag--teal">' + esc(pt.durasi_inti || 0) + ' Menit</span></div><div class="ma-bab-stage__body">' + (pt.kegiatan_inti ? nl2brEsc(pt.kegiatan_inti) : '-') + '</div></div>' +
                        '<div class="ma-bab-stage"><div class="ma-bab-stage__head"><span>C. Kegiatan Penutup</span><span class="ma-tag">' + esc(pt.durasi_penutup || 0) + ' Menit</span></div><div class="ma-bab-stage__body">' + (pt.kegiatan_penutup ? nl2brEsc(pt.kegiatan_penutup) : '-') + '</div></div>' +
                        '</div>' +
                        '</div>' +
                        '</div>';
                }).join('');

                section3BodyHtml = cpCardHtml + overviewTableHtml + pertCardsHtml;
            }

            const attHtml = this.buildLampiranHtml(m);
            const canUploadAtt = (CFG.canManageModul && !isFinal);
            const uploadToolsHtml = canUploadAtt
                ? '<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
                '<label class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" style="cursor:pointer;margin:0;"><iconify-icon icon="solar:upload-bold"></iconify-icon> Unggah File (Bisa >1)<input type="file" multiple style="display:none;" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.zip" onchange="MA.uploadLampiran(' + m.id + ', this)"></label>' +
                '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="MA.promptAddLampiranLink(' + m.id + ')"><iconify-icon icon="solar:link-bold"></iconify-icon> Tambah Link</button>' +
                '</div>'
                : '';

            document.getElementById('maDetailContainer').innerHTML = bannerHtml +
                // SECTION 1: INFORMASI DASAR MODUL
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head"><h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:calendar-mark-bold"></iconify-icon></span> 1. Informasi Umum &amp; Identitas Modul</h3><span class="ma-tag ma-tag--teal">' + pertList.length + ' Pertemuan &bull; ' + totalJpAll + ' JP (' + totalMntAll + ' mnt)</span></div>' +
                '<div class="ma-section-card__body">' +
                '<div class="ma-form-grid ma-form-grid--3">' +
                '<div class="ma-field ma-field--full"><div class="ma-label-row"><label class="ma-label">Nama Modul Ajar (Otomatis)</label><span class="ma-tag ma-tag--teal">Modul Pertemuan - CP - TP</span></div><input type="text" class="ma-input" id="detJudul" value="' + esc(m.judul_modul) + '" readonly></div>' +
                '<div class="ma-field ma-field--full"><div class="ma-label-row"><label class="ma-label">Nama Bab / Topik Utama (Pengelompokan Per Bab)</label><span class="ma-tag ma-tag--navy">Otomatis gabung dalam 1 Modul Per Bab</span></div><input type="text" class="ma-input" id="detNamaBab" list="wizBabSuggestions" placeholder="Contoh: Bab 1 — Sabar dalam Musibah dan Ujian" value="' + esc(m.nama_bab || '') + '"' + dis + '></div>' +
                '<div class="ma-field"><label class="ma-label">Fase</label><input type="text" class="ma-input" id="detFase" value="' + esc(m.fase) + '"' + dis + '></div>' +
                '<div class="ma-field"><label class="ma-label">Tahun Pelajaran</label><select class="ma-select" id="detTahun"' + dis + '>' + tahunOpts + '</select></div>' +
                '<div class="ma-field"><label class="ma-label">Semester</label><select class="ma-select" id="detSemester"' + dis + '><option value="Ganjil"' + (m.semester === 'Ganjil' ? ' selected' : '') + '>Ganjil</option><option value="Genap"' + (m.semester === 'Genap' ? ' selected' : '') + '>Genap</option></select></div>' +
                '<div class="ma-field"><label class="ma-label">Target Peserta Didik</label><input type="text" class="ma-input" id="detTargetDidik" value="' + esc(m.target_peserta_didik || '') + '"' + dis + '></div>' +
                '<div class="ma-field" style="grid-column:span 2;"><label class="ma-label">Tautan Bank Materi (Opsional)</label><select class="ma-select" id="detMateriId"' + dis + '>' + materiOpts + '</select></div>' +
                '</div>' +
                '</div>' +
                '</div>' +

                // SECTION 2: STATUS KETERLAKSANAAN PER PERTEMUAN
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head">' +
                '<h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:checklist-minimalistic-bold"></iconify-icon></span> 2. Status Keterlaksanaan Kegiatan KBM' + (pertList.length > 1 ? ' (' + pertList.length + ' Pertemuan)' : '') + '</h3>' +
                (!execDisabled ? '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.saveKeterlaksanaan(' + m.id + ')"><iconify-icon icon="solar:diskette-bold"></iconify-icon> Simpan Keterlaksanaan</button>' : '<span class="ma-tag">' + (isFinal ? 'Terkunci (Final)' : (!CFG.canManageModul ? 'Pantauan Admin' : 'Terbitkan (Publish) modul untuk mengisi')) + '</span>') +
                '</div>' +
                '<div class="ma-section-card__body">' + execBodyHtml + '</div>' +
                '</div>' +

                // SECTION 3: CP + RANGKAIAN PERTEMUAN (MULTI-TP CHECKLIST, MODEL, METODE, SINTAKS & KEGIATAN)
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head"><h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:target-bold"></iconify-icon></span> 3. Capaian Pembelajaran, Rangkaian Pertemuan, Multi-TP &amp; Skenario KBM</h3></div>' +
                '<div class="ma-section-card__body">' + section3BodyHtml + '</div>' +
                '</div>' +

                // SECTION 4: MEDIA, SUMBER BELAJAR, PEMAHAMAN BERMAKNA, PEMANTIK & PERSIAPAN (UMUM MODUL)
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head"><h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:clipboard-list-bold"></iconify-icon></span> 4. Media, Sumber Belajar, Pemantik &amp; Persiapan Pembelajaran</h3></div>' +
                '<div class="ma-section-card__body">' +
                '<div class="ma-form-grid">' +
                '<div class="ma-field"><label class="ma-label">Media &amp; Sarana Prasarana</label><textarea class="ma-textarea" id="detMedia"' + dis + '>' + esc(m.media_pembelajaran || '') + '</textarea></div>' +
                '<div class="ma-field"><label class="ma-label">Sumber Belajar / Daftar Pustaka</label><textarea class="ma-textarea" id="detSumber"' + dis + '>' + esc(m.sumber_belajar || '') + '</textarea></div>' +
                '<div class="ma-field"><div class="ma-label-row"><label class="ma-label">Pemahaman Bermakna</label><button type="button" class="ma-expand-btn" onclick="MA.openTextPopup(\'Pemahaman Bermakna\',\'detPemahaman\',' + (!ed) + ')"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button></div><textarea class="ma-textarea" id="detPemahaman"' + dis + '>' + esc(m.pemahaman_bermakna || '') + '</textarea></div>' +
                '<div class="ma-field"><div class="ma-label-row"><label class="ma-label">Pertanyaan Pemantik</label><button type="button" class="ma-expand-btn" onclick="MA.openTextPopup(\'Pertanyaan Pemantik\',\'detPemantik\',' + (!ed) + ')"><iconify-icon icon="solar:maximize-square-bold"></iconify-icon> Perbesar</button></div><textarea class="ma-textarea" id="detPemantik"' + dis + '>' + esc(m.pertanyaan_pemantik || '') + '</textarea></div>' +
                '<div class="ma-field ma-field--full"><label class="ma-label">Persiapan Pembelajaran</label><textarea class="ma-textarea" id="detPersiapan"' + dis + '>' + esc(m.persiapan_pembelajaran || '') + '</textarea></div>' +
                '</div>' +
                '</div>' +
                '</div>' +

                // SECTION 5: ASESMEN, P5-PPRA & REFLEKSI
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head"><h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:medal-star-circle-bold"></iconify-icon></span> 5. Asesmen, Profil Pelajar Pancasila &amp; Refleksi</h3></div>' +
                '<div class="ma-section-card__body">' +
                '<div class="ma-form-grid">' +
                '<div class="ma-field ma-field--full"><label class="ma-label">Profil Pelajar Pancasila &amp; Rahmatan Lil Alamin</label><textarea class="ma-textarea" id="detP5"' + dis + '>' + esc(m.profil_pelajar_pancasila || '') + '</textarea></div>' +
                '<div class="ma-field"><label class="ma-label">Asesmen Diagnostik</label><textarea class="ma-textarea" id="detAsDiag"' + dis + '>' + esc(m.asesmen_diagnostik || '') + '</textarea></div>' +
                '<div class="ma-field"><label class="ma-label">Asesmen Formatif</label><textarea class="ma-textarea" id="detAsForm"' + dis + '>' + esc(m.asesmen_formatif || '') + '</textarea></div>' +
                '<div class="ma-field"><label class="ma-label">Asesmen Sumatif</label><textarea class="ma-textarea" id="detAsSum"' + dis + '>' + esc(m.asesmen_sumatif || '') + '</textarea></div>' +
                '<div class="ma-field"><label class="ma-label">Pengayaan &amp; Remedial</label><textarea class="ma-textarea" id="detPengRem"' + dis + '>' + esc(m.pengayaan_remedial || '') + '</textarea></div>' +
                '<div class="ma-field"><label class="ma-label">Refleksi Guru</label><textarea class="ma-textarea" id="detRefGuru"' + dis + '>' + esc(m.refleksi_guru || '') + '</textarea></div>' +
                '<div class="ma-field"><label class="ma-label">Refleksi Peserta Didik</label><textarea class="ma-textarea" id="detRefSiswa"' + dis + '>' + esc(m.refleksi_siswa || '') + '</textarea></div>' +
                '</div>' +
                '</div>' +
                '</div>' +

                // SECTION 6: LKPD, GLOSARIUM & MULTI-LAMPIRAN + QR CODE
                '<div class="ma-section-card">' +
                '<div class="ma-section-card__head">' +
                '<h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:qr-code-bold"></iconify-icon></span> 6. LKPD, Glosarium &amp; Lampiran Digital (QR Code)</h3>' +
                uploadToolsHtml +
                '</div>' +
                '<div class="ma-section-card__body">' +
                '<div class="ma-form-grid" style="margin-bottom:14px;">' +
                '<div class="ma-field"><label class="ma-label">Panduan LKPD</label><textarea class="ma-textarea" id="detLkpd"' + dis + '>' + esc(m.lkpd || '') + '</textarea></div>' +
                '<div class="ma-field"><label class="ma-label">Bahan Bacaan</label><textarea class="ma-textarea" id="detBahan"' + dis + '>' + esc(m.bahan_bacaan || '') + '</textarea></div>' +
                '<div class="ma-field ma-field--full"><label class="ma-label">Glosarium</label><textarea class="ma-textarea" id="detGlosarium"' + dis + '>' + esc(m.glosarium || '') + '</textarea></div>' +
                '</div>' +
                '<label class="ma-label" style="margin-bottom:8px;">Lampiran Digital (Setiap Lampiran Memiliki QR Code yang Tercetak di PDF)</label>' +
                '<div id="detLampiranList">' + attHtml + '</div>' +
                '</div>' +
                '</div>' +

                // SECTION 7: EKOSISTEM KBM TERINTEGRASI (PRESENSI, TUGAS & PROYEK)
                (function () {
                    const tugasList = d.tugas_list || [];
                    const proyekList = d.proyek_list || [];
                    const qBase = '?id_kelas=' + encodeURIComponent(m.id_kelas || 0) + '&id_kmp=' + encodeURIComponent(m.id_kelas_mata_pelajaran || 0);
                    const urlTugas = CFG.baseUrl + '/dashboard/guru/tugas' + qBase + '&id_modul_ajar=' + encodeURIComponent(m.id);
                    const urlProyek = CFG.baseUrl + '/dashboard/guru/proyek' + qBase + '&id_modul_ajar=' + encodeURIComponent(m.id);

                    const absensiBtns = pertList.slice(0, 4).map(function (pt) {
                        const uAbs = CFG.baseUrl + '/dashboard/guru/absensi' + qBase + '&pertemuan=' + encodeURIComponent(pt.pertemuan_ke || 1);
                        return '<a class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" href="' + esc(uAbs) + '"><iconify-icon icon="solar:user-check-bold"></iconify-icon> Presensi P' + esc(pt.pertemuan_ke) + '</a>';
                    }).join('');

                    const tugasHtml = tugasList.length
                        ? tugasList.map(function (t) {
                            return '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;margin-bottom:6px;font-size:12.5px;">' +
                                '<div><strong>' + esc(t.judul_tugas) + '</strong> <span class="ma-tag" style="margin-left:4px;">' + esc(t.jenis_tugas || 'Tugas') + '</span></div>' +
                                '<span style="font-size:11.5px;color:#64748B;">' + esc(t.status_tugas || '-') + '</span>' +
                                '</div>';
                        }).join('')
                        : '<div style="font-size:12px;color:#64748B;padding:6px 0;">Belum ada tugas yang ditautkan ke modul ajar ini.</div>';

                    const proyekHtml = proyekList.length
                        ? proyekList.map(function (p) {
                            return '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;background:#F0FDFA;border:1px solid #CCFBF1;border-radius:10px;margin-bottom:6px;font-size:12.5px;">' +
                                '<div><strong>' + esc(p.nama_proyek) + '</strong> <span class="ma-tag" style="margin-left:4px;">' + esc(p.tema_proyek || 'P5') + '</span></div>' +
                                '<span style="font-size:11.5px;color:#0F766E;font-weight:700;">' + esc(p.status_proyek || '-') + '</span>' +
                                '</div>';
                        }).join('')
                        : '<div style="font-size:12px;color:#64748B;padding:6px 0;">Belum ada proyek/P5 yang ditautkan ke modul ajar ini.</div>';

                    return '<div class="ma-section-card">' +
                        '<div class="ma-section-card__head">' +
                        '<h3 class="ma-section-card__title"><span class="ma-section-icon"><iconify-icon icon="solar:link-circle-bold"></iconify-icon></span> 7. Integrasi KBM (Presensi, Tugas &amp; Proyek P5)</h3>' +
                        '<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
                        absensiBtns +
                        '<a class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" href="' + esc(urlTugas) + '"><iconify-icon icon="solar:clipboard-text-bold"></iconify-icon> Kelola Tugas</a>' +
                        '<a class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" href="' + esc(urlProyek) + '"><iconify-icon icon="solar:rocket-2-bold"></iconify-icon> Kelola Proyek &amp; P5</a>' +
                        '</div>' +
                        '</div>' +
                        '<div class="ma-section-card__body">' +
                        '<div class="ma-form-grid">' +
                        '<div class="ma-field"><label class="ma-label">Tugas Tertaut (' + tugasList.length + ')</label>' + tugasHtml + '</div>' +
                        '<div class="ma-field"><label class="ma-label">Proyek &amp; P5 Tertaut (' + proyekList.length + ')</label>' + proyekHtml + '</div>' +
                        '</div>' +
                        '</div>' +
                        '</div>';
                })();

            if (ed) {
                this.renderDetActivePertEditor();
            }
        },

        toggleDetailEdit(enable) {
            if (!CFG.canManageModul) return;
            const m = this.state.activeDetail && this.state.activeDetail.modul;
            this.state.detPertemuanList = this.cloneModulPertemuanList(m);
            this.state.detActivePertIdx = 0;
            this.state.detailEditMode = !!enable;
            this.renderDetailView();
        },

        onDetailCpSelectChange() {
            const d = this.state.activeDetail;
            if (!d) return;
            const cpId = Number(document.getElementById('detCpSelect').value) || 0;
            const validTps = cpId ? (d.tp_list || []).filter(function (t) { return Number(t.id_cp) === cpId; }) : (d.tp_list || []);
            const validSet = {};
            validTps.forEach(function (t) { validSet[Number(t.id)] = true; });
            (this.state.detPertemuanList || []).forEach(function (p) {
                p.tp_ids = (p.tp_ids || []).filter(function (tid) { return !!validSet[Number(tid)]; });
            });
            this.renderDetTpChecklist();
            this.renderDetPertemuanTabs();
            this.updateDetailAutoTitle();
        },

        updateDetailAutoTitle() {
            const d = this.state.activeDetail;
            if (!d) return;
            const cpId = document.getElementById('detCpSelect') ? Number(document.getElementById('detCpSelect').value) : ((d.modul.cp_ids && d.modul.cp_ids[0]) ? Number(d.modul.cp_ids[0]) : 0);
            const list = this.state.detPertemuanList || [];
            const pertNums = [];
            const unionTpIds = [];
            list.forEach(function (p, idx) {
                const pk = Math.max(1, parseInt(p.pertemuan_ke, 10) || (idx + 1));
                if (pertNums.indexOf(pk) === -1) pertNums.push(pk);
                (p.tp_ids || []).forEach(function (tid) {
                    const n = Number(tid);
                    if (n > 0 && unionTpIds.indexOf(n) === -1) unionTpIds.push(n);
                });
            });
            const tpCustom = document.getElementById('detTpCustom') ? document.getElementById('detTpCustom').value : '';
            const jEl = document.getElementById('detJudul');
            if (jEl) {
                jEl.value = computeAutoModulTitle(
                    pertNums[0] || (d.modul.pertemuan_ke || 1),
                    cpId ? [cpId] : [],
                    d.cp_list || [],
                    unionTpIds,
                    d.tp_list || [],
                    tpCustom,
                    pertNums
                );
            }
        },

        async applySintaksToDetail() {
            const p = this.getActiveDetPert();
            const ids = (p && Array.isArray(p.model_ids)) ? p.model_ids : Array.from(document.querySelectorAll('.det-model-chk:checked')).map(function (c) { return Number(c.value); });
            const metodeIds = (p && Array.isArray(p.metode_ids)) ? p.metode_ids : Array.from(document.querySelectorAll('.det-metode-chk:checked')).map(function (c) { return Number(c.value); });
            if (!ids.length && !metodeIds.length) {
                notify('warning', 'Centang minimal 1 Model atau Metode Pembelajaran terlebih dahulu.');
                return;
            }
            try {
                const res = await apiPost('merge_pedagogy', { model_ids: ids, metode_ids: metodeIds });
                const tpl = res.data || buildSintaksText(ids, this.state.models, metodeIds, this.state.metodes);
                if (!tpl) return;
                const bEl = document.getElementById('detKegBuka');
                const iEl = document.getElementById('detKegInti');
                const tEl = document.getElementById('detKegTutup');
                if (bEl && !bEl.value.trim()) bEl.value = tpl.pembukaan || '';
                if (iEl) iEl.value = tpl.inti || '';
                if (tEl && !tEl.value.trim()) tEl.value = tpl.penutup || '';
                this.syncDomToActiveDetPert();
                notify('success', 'Sintaks model & metode berhasil dilebur ke Pertemuan ke-' + (p ? p.pertemuan_ke : 1) + '.');
            } catch (err) {
                notify('error', err.message || 'Gagal melebur sintaks model & metode.');
            }
        },

        recalcDetDuration(autoSplit) {
            const perJp = Math.max(10, parseInt(document.getElementById('detPerJp').value, 10) || 45);
            const jmlJp = Math.max(1, parseInt(document.getElementById('detJmlJp').value, 10) || 2);
            const total = perJp * jmlJp;
            const eB = document.getElementById('detDurBuka');
            const eI = document.getElementById('detDurInti');
            const eT = document.getElementById('detDurTutup');
            if (autoSplit) {
                const b = Math.round(total * 0.15);
                const i = Math.round(total * 0.70);
                eB.value = b; eI.value = i; eT.value = Math.max(5, total - b - i);
            }
            const bVal = parseInt(eB.value, 10) || 0;
            const iVal = parseInt(eI.value, 10) || 0;
            const tVal = parseInt(eT.value, 10) || 0;
            const sum = bVal + iVal + tVal;
            const p = this.getActiveDetPert();
            if (p) {
                p.alokasi_per_jp = perJp;
                p.jumlah_jp = jmlJp;
                p.durasi_pembukaan = bVal;
                p.durasi_inti = iVal;
                p.durasi_penutup = tVal;
            }
            const box = document.getElementById('detDurationSummary');
            if (box) {
                box.classList.toggle('is-exceeded', sum > total);
                box.innerHTML = '<span>Alokasi Pertemuan ke-' + esc(p ? p.pertemuan_ke : 1) + ': <strong>' + total + ' Menit</strong> (' + jmlJp + ' JP &times; ' + perJp + ' mnt)</span>' +
                    '<span>Terpakai: <strong>' + sum + ' Menit</strong>' + (sum > total ? ' — Melebihi Alokasi!' : '') + '</span>';
            }
            this.renderDetPertemuanTabs();
        },

        async saveDetailChanges() {
            const m = this.state.activeDetail && this.state.activeDetail.modul;
            if (!m) return;
            this.syncDomToActiveDetPert();
            const list = this.state.detPertemuanList || [];
            if (!list.length) {
                notify('warning', 'Minimal harus ada 1 pertemuan.');
                return;
            }
            for (let i = 0; i < list.length; i++) {
                if (!Array.isArray(list[i].tp_ids) || !list[i].tp_ids.length) {
                    this.state.detActivePertIdx = i;
                    this.renderDetActivePertEditor();
                    notify('warning', 'Pertemuan ke-' + (list[i].pertemuan_ke || (i + 1)) + ' belum memiliki TP terpilih. Centang minimal 1 TP.');
                    return;
                }
            }
            const cpId = Number(document.getElementById('detCpSelect').value) || 0;
            const primaryP = list[0];
            const unionTpIds = [];
            const unionModelIds = [];
            const unionMetodeIds = [];
            list.forEach(function (p) {
                (p.tp_ids || []).forEach(function (v) { const n = Number(v); if (n > 0 && unionTpIds.indexOf(n) === -1) unionTpIds.push(n); });
                (p.model_ids || []).forEach(function (v) { const n = Number(v); if (n > 0 && unionModelIds.indexOf(n) === -1) unionModelIds.push(n); });
                (p.metode_ids || []).forEach(function (v) { const n = Number(v); if (n > 0 && unionMetodeIds.indexOf(n) === -1) unionMetodeIds.push(n); });
            });
            try {
                const payload = {
                    id: m.id,
                    nama_bab: document.getElementById('detNamaBab') ? document.getElementById('detNamaBab').value.trim() : '',
                    pertemuan_ke: primaryP.pertemuan_ke || 1,
                    fase: document.getElementById('detFase').value.trim(),
                    tahun_pelajaran: document.getElementById('detTahun').value,
                    semester: document.getElementById('detSemester').value,
                    tanggal: primaryP.tanggal || '',
                    jam_mulai: primaryP.jam_mulai || '07:30',
                    jam_selesai: primaryP.jam_selesai || '09:00',
                    target_peserta_didik: document.getElementById('detTargetDidik').value.trim(),
                    id_materi: document.getElementById('detMateriId').value || 0,
                    cp_ids: cpId ? [cpId] : [],
                    tp_ids: unionTpIds,
                    model_ids: unionModelIds,
                    metode_ids: unionMetodeIds,
                    pertemuan_list: list,
                    tp_custom: primaryP.tp_custom || '',
                    itp_custom: primaryP.itp_custom || '',
                    atp_custom: primaryP.atp_custom || '',
                    media_pembelajaran: document.getElementById('detMedia').value.trim(),
                    sumber_belajar: document.getElementById('detSumber').value.trim(),
                    pemahaman_bermakna: document.getElementById('detPemahaman').value.trim(),
                    pertanyaan_pemantik: document.getElementById('detPemantik').value.trim(),
                    alokasi_per_jp: primaryP.alokasi_per_jp || 45,
                    jumlah_jp: primaryP.jumlah_jp || 2,
                    durasi_pembukaan: primaryP.durasi_pembukaan || 14,
                    durasi_inti: primaryP.durasi_inti || 63,
                    durasi_penutup: primaryP.durasi_penutup || 13,
                    persiapan_pembelajaran: document.getElementById('detPersiapan').value.trim(),
                    kegiatan_pendahuluan: primaryP.kegiatan_pendahuluan || '',
                    kegiatan_inti: primaryP.kegiatan_inti || '',
                    kegiatan_penutup: primaryP.kegiatan_penutup || '',
                    profil_pelajar_pancasila: document.getElementById('detP5').value.trim(),
                    asesmen_diagnostik: document.getElementById('detAsDiag').value.trim(),
                    asesmen_formatif: document.getElementById('detAsForm').value.trim(),
                    asesmen_sumatif: document.getElementById('detAsSum').value.trim(),
                    pengayaan_remedial: document.getElementById('detPengRem').value.trim(),
                    refleksi_guru: document.getElementById('detRefGuru').value.trim(),
                    refleksi_siswa: document.getElementById('detRefSiswa').value.trim(),
                    lkpd: document.getElementById('detLkpd').value.trim(),
                    bahan_bacaan: document.getElementById('detBahan').value.trim(),
                    glosarium: document.getElementById('detGlosarium').value.trim()
                };
                const res = await apiPost('update_modul', payload);
                notify('success', res.message);
                await this.openModulDetail(m.id, false, true);
            } catch (err) {
                notify('error', err.message);
            }
        },

        selectExecStatus(key, val) {
            const inp = document.getElementById('execStatus_' + key);
            if (inp) inp.value = val;
            document.querySelectorAll('[data-exec-key="' + key + '"]').forEach(function (btn) {
                btn.classList.remove('is-belum', 'is-sebagian', 'is-terlaksana');
                if (btn.getAttribute('data-exec-val') === val) btn.classList.add('is-' + val);
            });
        },

        async saveKeterlaksanaan(id) {
            const m = this.state.activeDetail && this.state.activeDetail.modul;
            const pertList = (m && Array.isArray(m.pertemuan_list) && m.pertemuan_list.length) ? m.pertemuan_list : [m || {}];
            const perList = pertList.map(function (pt, idx) {
                const stB = document.getElementById('execStatus_' + idx + '_pembukaan');
                const stI = document.getElementById('execStatus_' + idx + '_inti');
                const stT = document.getElementById('execStatus_' + idx + '_penutup');
                const ntB = document.getElementById('execNote_' + idx + '_pembukaan');
                const ntI = document.getElementById('execNote_' + idx + '_inti');
                const ntT = document.getElementById('execNote_' + idx + '_penutup');
                return {
                    id: Number(pt.id || 0),
                    pertemuan_ke: Number(pt.pertemuan_ke || (idx + 1)),
                    status_pembukaan: stB ? stB.value : 'belum',
                    status_inti: stI ? stI.value : 'belum',
                    status_penutup: stT ? stT.value : 'belum',
                    catatan_pembukaan: ntB ? ntB.value.trim() : '',
                    catatan_inti: ntI ? ntI.value.trim() : '',
                    catatan_penutup: ntT ? ntT.value.trim() : ''
                };
            });
            const first = perList[0] || {};
            try {
                const res = await apiPost('save_keterlaksanaan', {
                    id: id,
                    pertemuan_keterlaksanaan: perList,
                    status_pembukaan: first.status_pembukaan || 'belum',
                    status_inti: first.status_inti || 'belum',
                    status_penutup: first.status_penutup || 'belum',
                    catatan_pembukaan: first.catatan_pembukaan || '',
                    catatan_inti: first.catatan_inti || '',
                    catatan_penutup: first.catatan_penutup || ''
                });
                notify('success', res.message);
                await this.openModulDetail(id, false, true);
            } catch (err) {
                notify('error', err.message);
            }
        },

        async togglePublishModul(id) {
                const m = this.state.activeDetail && this.state.activeDetail.modul;
                if (m && m.status === 'Published') {
                    notify('warning', 'Modul yang sudah diterbitkan tidak dapat dikembalikan ke Draft oleh Guru. Hubungi Admin Kurikulum jika perlu membukanya kembali ke Draft.');
                    return;
                }
                const ok = await confirmAction({
                    title: 'Terbitkan Modul Ajar',
                    message: 'Setelah diterbitkan (Published), modul tidak dapat dikembalikan ke Draft secara mandiri (kecuali dibukakan oleh Admin). Anda dapat langsung mengisi status keterlaksanaan kegiatan KBM. Lanjutkan?',
                    confirmText: 'Ya, Terbitkan'
                });
                if (!ok) return;
                try {
                    const res = await apiPost('toggle_publish', { id: id });
                    notify('success', res.message);
                    await this.loadBootstrap(false);
                    await this.openModulDetail(id, false, true);
                } catch (err) {
                    notify('error', err.message);
                }
            },

        async finalizeModul(id) {
                const ok = await confirmAction({
                    title: 'Finalisasi Pertemuan Modul Ajar',
                    message: 'Setelah difinalisasi, modul ajar dan keterlaksanaan akan terkunci. Hanya Admin Kurikulum yang dapat membuka kunci Final kembali. Yakin lanjutkan?',
                    confirmText: 'Ya, Finalisasi',
                    danger: true
                });
                if (!ok) return;
                try {
                    const res = await apiPost('finalize_modul', { id: id });
                    notify('success', res.message);
                    await this.loadBootstrap(false);
                    await this.openModulDetail(id, false, true);
                } catch (err) {
                    notify('error', err.message);
                }
            },

        async uploadLampiran(id, fileInput) {
                if (!fileInput.files || !fileInput.files.length) return;
                const fd = new FormData();
                fd.append('id', String(id));
                for (let i = 0; i < fileInput.files.length; i++) {
                    fd.append('file_lampiran[]', fileInput.files[i]);
                }
                try {
                    const res = await apiPost('upload_lampiran', fd, true);
                    notify('success', res.message);
                    fileInput.value = '';
                    this.updateDetailLampiranInPlace(res.data && res.data.lampiran ? res.data.lampiran : []);
                } catch (err) {
                    notify('error', err.message);
                    fileInput.value = '';
                }
            },

            promptAddLampiranLink(id) {
                // Gunakan input inline bersih pada modal text popup khusus link atau form ringan
                const listWrap = document.getElementById('detLampiranList');
                if (!listWrap) return;
                let formEl = document.getElementById('detInlineLinkForm');
                if (formEl) { formEl.remove(); return; }

                const div = document.createElement('div');
                div.id = 'detInlineLinkForm';
                div.style.cssText = 'background:#F0FDFA;border:1px solid #99F6E4;border-radius:12px;padding:12px;margin-bottom:12px;';
                div.innerHTML =
                    '<div class="ma-form-grid" style="margin-bottom:8px;">' +
                    '<div class="ma-field"><label class="ma-label">Nama Lampiran</label><input type="text" class="ma-input" id="detLinkName" placeholder="Contoh: Slide Materi Google Drive"></div>' +
                    '<div class="ma-field"><label class="ma-label">URL Tautan (https://...)</label><input type="url" class="ma-input" id="detLinkUrl" placeholder="https://drive.google.com/..."></div>' +
                    '</div>' +
                    '<div style="display:flex;gap:8px;justify-content:flex-end;">' +
                    '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline ilmuna-btn--sm" onclick="document.getElementById(\'detInlineLinkForm\').remove()">Batal</button>' +
                    '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.submitAddLampiranLink(' + id + ')"><iconify-icon icon="solar:qr-code-bold"></iconify-icon> Simpan &amp; Buat QR</button>' +
                    '</div>';
                listWrap.parentNode.insertBefore(div, listWrap);
            },

        async submitAddLampiranLink(id) {
                const name = document.getElementById('detLinkName').value.trim();
                const url = document.getElementById('detLinkUrl').value.trim();
                if (!url) { notify('warning', 'URL tautan lampiran wajib diisi.'); return; }
                try {
                    const res = await apiPost('add_lampiran_link', { id: id, link_name: name, link_url: url });
                    notify('success', res.message);
                    this.updateDetailLampiranInPlace(res.data && res.data.lampiran ? res.data.lampiran : []);
                } catch (err) {
                    notify('error', err.message);
                }
            },

        async deleteLampiran(id, attId) {
                const ok = await confirmAction({
                    title: 'Hapus Lampiran',
                    message: 'Hapus berkas/tautan lampiran ini dari modul ajar?',
                    confirmText: 'Ya, Hapus',
                    danger: true
                });
                if (!ok) return;
                try {
                    const res = await apiPost('delete_lampiran', { id: id, attachment_id: attId });
                    notify('success', res.message);
                    this.updateDetailLampiranInPlace(res.data && res.data.lampiran ? res.data.lampiran : []);
                } catch (err) {
                    notify('error', err.message);
                }
            },

        /* ======================================================================
         * 6-STEP WIZARD CREATE MODUL AJAR (KHUSUS GURU — MULTI-PERTEMUAN & MULTI-TP CHECKLIST)
         * ====================================================================== */
        getActiveWizPert() {
                if (!Array.isArray(this.state.wizPertemuanList) || !this.state.wizPertemuanList.length) {
                    this.state.wizPertemuanList = [createEmptyPertemuanObj(this.state.wizNextPertDefault || 1)];
                    this.state.wizActivePertIdx = 0;
                }
                if (this.state.wizActivePertIdx < 0 || this.state.wizActivePertIdx >= this.state.wizPertemuanList.length) {
                    this.state.wizActivePertIdx = 0;
                }
                return this.state.wizPertemuanList[this.state.wizActivePertIdx];
            },

            syncDomToActiveWizPert() {
                const p = this.getActiveWizPert();
                if (!p) return;
                const valOf = function (id, fallback) {
                    const el = document.getElementById(id);
                    return el ? el.value : fallback;
                };
                p.id_jadwal_pelajaran = parseInt(valOf('wizJadwalId', '0'), 10) || 0;
                p.id_prosem_detail = parseInt(valOf('wizProsemDetailId', '0'), 10) || 0;
                p.pertemuan_ke = Math.max(1, parseInt(valOf('wizPertemuanKe', String(p.pertemuan_ke || 1)), 10) || 1);
                p.tanggal = String(valOf('wizTanggal', '') || '').trim();
                p.jam_mulai = String(valOf('wizJamMulai', '07:30') || '07:30').trim();
                p.jam_selesai = String(valOf('wizJamSelesai', '09:00') || '09:00').trim();
                p.alokasi_per_jp = Math.max(10, parseInt(valOf('wizAlokasiPerJp', '45'), 10) || 45);
                p.jumlah_jp = Math.max(1, parseInt(valOf('wizJumlahJp', '2'), 10) || 2);
                p.durasi_pembukaan = Math.max(0, parseInt(valOf('wizDurPembukaan', '14'), 10) || 0);
                p.durasi_inti = Math.max(0, parseInt(valOf('wizDurInti', '63'), 10) || 0);
                p.durasi_penutup = Math.max(0, parseInt(valOf('wizDurPenutup', '13'), 10) || 0);
                p.tp_ids = (this.state.wizSelectedTpIds || []).slice();
                p.tp_custom = String(valOf('wizTpCustom', '') || '').trim();
                p.atp_custom = String(valOf('wizAtpCustom', '') || '').trim();
                p.itp_custom = String(valOf('wizItpCustom', '') || '').trim();
                p.model_ids = (this.state.wizSelectedModelIds || []).slice();
                p.metode_ids = (this.state.wizSelectedMetodeIds || []).slice();
                p.kegiatan_pendahuluan = String(valOf('wizKegPendahuluan', '') || '').trim();
                p.kegiatan_inti = String(valOf('wizKegInti', '') || '').trim();
                p.kegiatan_penutup = String(valOf('wizKegPenutup', '') || '').trim();
            },

            loadActiveWizPertToDom() {
                const p = this.getActiveWizPert();
                if (!p) return;
                const setVal = function (id, val) {
                    const el = document.getElementById(id);
                    if (el) el.value = (val === null || val === undefined) ? '' : String(val);
                };
                this.state.wizSelectedTpIds = Array.isArray(p.tp_ids) ? p.tp_ids.slice() : [];
                this.state.wizSelectedTpId = this.state.wizSelectedTpIds.length ? this.state.wizSelectedTpIds[0] : 0;
                this.state.wizSelectedModelIds = Array.isArray(p.model_ids) ? p.model_ids.slice() : [];
                this.state.wizSelectedMetodeIds = Array.isArray(p.metode_ids) ? p.metode_ids.slice() : [];

                setVal('wizJadwalId', p.id_jadwal_pelajaran || 0);
                setVal('wizProsemDetailId', p.id_prosem_detail || 0);
                setVal('wizPertemuanKe', p.pertemuan_ke || 1);
                setVal('wizTanggal', p.tanggal || '');
                setVal('wizJamMulai', p.jam_mulai || '07:30');
                setVal('wizJamSelesai', p.jam_selesai || '09:00');
                setVal('wizAlokasiPerJp', p.alokasi_per_jp || 45);
                setVal('wizJumlahJp', p.jumlah_jp || 2);
                setVal('wizDurPembukaan', p.durasi_pembukaan);
                setVal('wizDurInti', p.durasi_inti);
                setVal('wizDurPenutup', p.durasi_penutup);
                setVal('wizTpCustom', p.tp_custom || '');
                setVal('wizAtpCustom', p.atp_custom || '');
                setVal('wizItpCustom', p.itp_custom || '');
                setVal('wizKegPendahuluan', p.kegiatan_pendahuluan || '');
                setVal('wizKegInti', p.kegiatan_inti || '');
                setVal('wizKegPenutup', p.kegiatan_penutup || '');

                this.renderWizPertemuanTabs();
                this.renderWizTpChecklist();
                this.renderWizardModelGrid();
                this.renderWizardMetodeGrid();
                this.renderWizSintaksPreview();
                this.renderWizMetodePreview();
                this.recalcWizDuration(false);
                this.updateWizAutoTitle();
            },

            renderWizPertemuanTabs() {
                const list = this.state.wizPertemuanList || [];
                const activeIdx = this.state.wizActivePertIdx || 0;
                const activePert = list[activeIdx] || { pertemuan_ke: 1, tp_ids: [] };

                let totalJpAll = 0;
                list.forEach(function (item) { totalJpAll += Math.max(1, parseInt(item.jumlah_jp, 10) || 2); });

                const summaryPill = document.getElementById('wizPertSummaryPill');
                if (summaryPill) {
                    summaryPill.textContent = list.length + ' Pertemuan • Total ' + totalJpAll + ' JP';
                }
                const pertLbl = 'Pertemuan ke-' + (activePert.pertemuan_ke || (activeIdx + 1));
                ['wizActivePertBadge1', 'wizActivePertBadge2', 'wizActivePertBadge4'].forEach(function (bid) {
                    const bEl = document.getElementById(bid);
                    if (bEl) bEl.textContent = pertLbl;
                });

                const tabsHtml = list.map(function (item, idx) {
                    const isAct = idx === activeIdx;
                    const tpCnt = Array.isArray(item.tp_ids) ? item.tp_ids.length : 0;
                    const delBtn = list.length > 1
                        ? '<span class="ma-pert-tab__del" role="button" tabindex="0" title="Hapus Pertemuan ini" onclick="MA.removeWizPertemuan(' + idx + ', event)">&times;</span>'
                        : '';
                    return '<button type="button" class="ma-pert-tab' + (isAct ? ' is-active' : '') + '" onclick="MA.switchWizPertemuan(' + idx + ')">' +
                        '<span>Pertemuan ' + esc(item.pertemuan_ke || (idx + 1)) + '</span>' +
                        '<span class="ma-pert-tab__badge' + (tpCnt === 0 ? ' is-warn' : '') + '">' + tpCnt + ' TP</span>' +
                        delBtn +
                        '</button>';
                }).join('') +
                    '<button type="button" class="ma-pert-add-btn" onclick="MA.addWizPertemuan()">' +
                    '<iconify-icon icon="solar:add-circle-bold"></iconify-icon> Tambah Pertemuan' +
                    '</button>';

                ['wizPertemuanTabs', 'wizPertemuanTabsStep2', 'wizPertemuanTabsStep4'].forEach(function (cid) {
                    const cont = document.getElementById(cid);
                    if (cont) cont.innerHTML = tabsHtml;
                });
            },

        async switchWizPertemuan(idx) {
                const list = this.state.wizPertemuanList || [];
                if (idx < 0 || idx >= list.length || idx === this.state.wizActivePertIdx) return;
                this.syncDomToActiveWizPert();
                this.state.wizActivePertIdx = idx;
                this.loadActiveWizPertToDom();
                await this.loadWizardPlanningSlots(false);
            },

        async addWizPertemuan() {
                this.syncDomToActiveWizPert();
                const list = this.state.wizPertemuanList || [];
                let maxP = 0;
                list.forEach(function (it) {
                    const pk = parseInt(it.pertemuan_ke, 10) || 0;
                    if (pk > maxP) maxP = pk;
                });
                const prev = list[this.state.wizActivePertIdx] || list[list.length - 1] || {};
                const nextPert = createEmptyPertemuanObj(maxP + 1, {
                    jam_mulai: prev.jam_mulai || '07:30',
                    jam_selesai: prev.jam_selesai || '09:00',
                    alokasi_per_jp: prev.alokasi_per_jp || 45,
                    jumlah_jp: prev.jumlah_jp || 2
                });
                list.push(nextPert);
                this.state.wizActivePertIdx = list.length - 1;
                this.loadActiveWizPertToDom();
                notify('info', 'Pertemuan ke-' + nextPert.pertemuan_ke + ' ditambahkan. Silakan centang 1 atau lebih TP untuk pertemuan ini.');
            },

        async removeWizPertemuan(idx, ev) {
                if (ev) { ev.preventDefault(); ev.stopPropagation(); }
                const list = this.state.wizPertemuanList || [];
                if (list.length <= 1) {
                    notify('warning', 'Minimal harus ada 1 pertemuan dalam modul ajar.');
                    return;
                }
                this.syncDomToActiveWizPert();
                list.splice(idx, 1);
                if (this.state.wizActivePertIdx >= list.length) {
                    this.state.wizActivePertIdx = list.length - 1;
                }
                this.loadActiveWizPertToDom();
                await this.loadWizardPlanningSlots(false);
            },

            onWizPertemuanKeInput() {
                const p = this.getActiveWizPert();
                const val = Math.max(1, parseInt(document.getElementById('wizPertemuanKe').value, 10) || 1);
                if (p) p.pertemuan_ke = val;
                this.renderWizPertemuanTabs();
                this.updateWizAutoTitle();
            },

        async copyWizPedagogyToAll() {
                this.syncDomToActiveWizPert();
                const list = this.state.wizPertemuanList || [];
                if (list.length <= 1) {
                    notify('info', 'Saat ini baru ada 1 pertemuan di modul ajar ini.');
                    return;
                }
                const cur = this.getActiveWizPert();
                if (!cur.model_ids.length && !cur.metode_ids.length) {
                    notify('warning', 'Pilih minimal 1 Model atau Metode pada pertemuan aktif terlebih dahulu.');
                    return;
                }
                let mergedTpl = this.state.wizMergedPedagogy;
                if (!mergedTpl) {
                    try {
                        const res = await apiPost('merge_pedagogy', { model_ids: cur.model_ids, metode_ids: cur.metode_ids });
                        mergedTpl = res.data || null;
                    } catch (e) {}
                }
                list.forEach(function (it, i) {
                    if (i === this.state.wizActivePertIdx) return;
                    it.model_ids = cur.model_ids.slice();
                    it.metode_ids = cur.metode_ids.slice();
                    if (mergedTpl) {
                        if (!it.kegiatan_pendahuluan) it.kegiatan_pendahuluan = mergedTpl.pembukaan || '';
                        if (!it.kegiatan_inti) it.kegiatan_inti = mergedTpl.inti || '';
                        if (!it.kegiatan_penutup) it.kegiatan_penutup = mergedTpl.penutup || '';
                    }
                }, this);
                notify('success', 'Model & Metode pertemuan ini berhasil disalin ke seluruh ' + list.length + ' pertemuan.');
            },

        async openCreateWizard(preselectKmpId, prefillTp) {
                if (!CFG.canManageModul) {
                    notify('info', 'Administrator hanya memantau, membuka kunci Final, dan mengunduh PDF.');
                    return;
                }
                if (!this.state.subjects.length) {
                    notify('warning', this.state.emptyReason || 'Belum ada Mata Pelajaran & Rombel yang Anda ampu.');
                    return;
                }
                document.getElementById('formCreateModul').reset();
                this.state.wizCpList = [];
                this.state.wizTpList = [];
                this.state.wizSlots = [];
                this.state.wizSelectedCpId = 0;
                this.state.wizSelectedTpId = 0;
                this.state.wizSelectedTpIds = [];
                this.state.wizSelectedModelIds = [];
                this.state.wizSelectedMetodeIds = [];
                this.state.wizMergedPedagogy = null;
                this.state.wizNextPertDefault = 1;
                this.state.wizPertemuanList = [createEmptyPertemuanObj(1)];
                this.state.wizActivePertIdx = 0;

                document.getElementById('wizJadwalId').value = '0';
                document.getElementById('wizProsemDetailId').value = '0';
                document.getElementById('wizTahun').value = this.state.defaultTahun;
                document.getElementById('wizSemester').value = this.state.defaultSem;
                document.getElementById('wizAlokasiPerJp').value = 45;
                document.getElementById('wizJumlahJp').value = 2;
                document.getElementById('wizTargetDidik').value = 'Peserta Didik Reguler / Tipikal';
                document.getElementById('wizSelectedFilesInfo').textContent = '';
                document.getElementById('wizLinksList').innerHTML = '';
                document.getElementById('wizQuotaWrap').style.display = 'none';
                const tpSearchEl = document.getElementById('wizTpSearch');
                if (tpSearchEl) tpSearchEl.value = '';
                this.recalcWizDuration(true);

                this.renderWizPertemuanTabs();
                this.renderWizardChips();
                this.renderWizardModelsAndMetodes();

                let targetMapelId = this.state.subjects[0].id_mata_pelajaran;
                if (preselectKmpId) {
                    const foundKmp = this.state.kmpList.find(function (k) { return Number(k.id_kmp) === Number(preselectKmpId); });
                    if (foundKmp) targetMapelId = foundKmp.id_mata_pelajaran;
                }
                document.getElementById('wizMapel').value = String(targetMapelId);
                await this.onWizMapelChange(preselectKmpId || 0, prefillTp || null);

                this.wizGoStep(1);
                openIlmunaModal('modalCreateModulAjar');
                if (window.IlmunaCalendar && typeof window.IlmunaCalendar.bind === 'function') {
                    window.IlmunaCalendar.bind('#wizTanggal', false, 'date');
                    window.IlmunaCalendar.bind('#wizJamMulai, #wizJamSelesai', true, 'time');
                }
            },

            renderWizardChips() {
                const self = this;
                const buildChips = function (containerId, presets, inputId) {
                    const el = document.getElementById(containerId);
                    const inp = document.getElementById(inputId);
                    if (!el) return;
                    const sep = (inputId === 'wizP5') ? '; ' : ', ';
                    const splitRe = (inputId === 'wizP5') ? /\s*;\s*/ : /\s*,\s*/;
                    const currentItems = inp
                        ? String(inp.value || '').split(splitRe).map(function (s) { return s.trim(); }).filter(Boolean)
                        : [];

                    el.innerHTML = '';
                    presets.forEach(function (item) {
                        const isAct = currentItems.indexOf(item) !== -1;
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'ma-chip-btn' + (isAct ? ' is-active' : '');
                        btn.setAttribute('data-preset-input', inputId);
                        btn.setAttribute('data-preset-val', item);
                        btn.setAttribute('aria-pressed', isAct ? 'true' : 'false');
                        btn.textContent = item;
                        btn.addEventListener('click', function (ev) {
                            ev.preventDefault();
                            ev.stopPropagation();
                            self.togglePresetChip(btn, inputId, item);
                        });
                        el.appendChild(btn);
                    });

                    if (inp && !inp.__maChipSynced) {
                        inp.__maChipSynced = true;
                        inp.addEventListener('input', function () {
                            const vals = String(inp.value || '').split(splitRe).map(function (s) { return s.trim(); }).filter(Boolean);
                            el.querySelectorAll('.ma-chip-btn').forEach(function (b) {
                                const v = b.getAttribute('data-preset-val') || '';
                                const active = vals.indexOf(v) !== -1;
                                b.classList.toggle('is-active', active);
                                b.setAttribute('aria-pressed', active ? 'true' : 'false');
                            });
                        });
                    }
                };
                buildChips('wizMediaChips', MEDIA_PRESETS, 'wizMedia');
                buildChips('wizSumberChips', SUMBER_PRESETS, 'wizSumber');
                buildChips('wizP5Chips', P5_PRESETS, 'wizP5');
            },

            togglePresetChip(btn, inputId, textVal) {
                const inp = document.getElementById(inputId);
                if (!inp) return;
                const sep = (inputId === 'wizP5') ? '; ' : ', ';
                const splitRe = (inputId === 'wizP5') ? /\s*;\s*/ : /\s*,\s*/;
                const val = String(textVal || (btn && btn.getAttribute('data-preset-val')) || '').trim();
                if (!val) return;
                const items = String(inp.value || '').split(splitRe).map(function (s) { return s.trim(); }).filter(Boolean);
                const idx = items.indexOf(val);
                if (idx === -1) {
                    items.push(val);
                    if (btn) {
                        btn.classList.add('is-active');
                        btn.setAttribute('aria-pressed', 'true');
                    }
                } else {
                    items.splice(idx, 1);
                    if (btn) {
                        btn.classList.remove('is-active');
                        btn.setAttribute('aria-pressed', 'false');
                    }
                }
                inp.value = items.join(sep);
            },

            renderWizardModelsAndMetodes() {
                const catSel = document.getElementById('wizModelCatFilter');
                if (catSel) {
                    const cats = [];
                    (this.state.models || []).forEach(function (mod) {
                        const c = String(mod.kategori || 'Umum').trim();
                        if (c && cats.indexOf(c) === -1) cats.push(c);
                    });
                    const prevCat = catSel.value;
                    catSel.innerHTML = '<option value="">Semua Kategori (' + (this.state.models || []).length + ' Model)</option>' +
                        cats.map(function (c) { return '<option value="' + esc(c) + '">' + esc(c) + '</option>'; }).join('');
                    catSel.value = prevCat;
                }
                const mSearch = document.getElementById('wizModelSearch');
                if (mSearch) mSearch.value = '';
                const mtSearch = document.getElementById('wizMetodeSearch');
                if (mtSearch) mtSearch.value = '';
                this.renderWizardModelGrid();
                this.renderWizardMetodeGrid();
                this.renderWizSintaksPreview();
                this.renderWizMetodePreview();
            },

            renderWizardModelGrid() {
                const mGrid = document.getElementById('wizModelGrid');
                const cntEl = document.getElementById('wizModelCount');
                if (!mGrid) return;
                const q = (document.getElementById('wizModelSearch') ? document.getElementById('wizModelSearch').value : '').trim().toLowerCase();
                const cat = document.getElementById('wizModelCatFilter') ? document.getElementById('wizModelCatFilter').value : '';
                const selIds = this.state.wizSelectedModelIds || [];
                const all = this.state.models || [];
                const list = all.filter(function (mod) {
                    if (cat && String(mod.kategori || '') !== cat) return false;
                    if (!q) return true;
                    const hay = (
                        (mod.nama_model || '') + ' ' +
                        (mod.kategori || '') + ' ' +
                        (mod.deskripsi || '') + ' ' +
                        (mod.sintaks || '')
                    ).toLowerCase();
                    return hay.indexOf(q) !== -1;
                });
                if (cntEl) {
                    cntEl.textContent = (q || cat)
                        ? (list.length + ' / ' + all.length + ' Model')
                        : (all.length + ' Model' + (selIds.length ? ' • ' + selIds.length + ' Dipilih' : ''));
                }
                if (!list.length) {
                    mGrid.innerHTML = '<div class="ma-cp-picker-empty" style="grid-column:1/-1;">Tidak ada model pembelajaran yang cocok.</div>';
                    return;
                }
                mGrid.innerHTML = list.map(function (mod) {
                    const isChk = selIds.indexOf(Number(mod.id)) !== -1;
                    const stepCnt = Array.isArray(mod.sintaks_steps) ? mod.sintaks_steps.length : 0;
                    return '<label class="ma-check-card' + (isChk ? ' is-checked' : '') + '">' +
                        '<input type="checkbox" class="wiz-model-chk" value="' + mod.id + '"' + (isChk ? ' checked' : '') + ' onchange="MA.onWizModelToggle(' + mod.id + ', this)">' +
                        '<div class="ma-check-card__body">' +
                        '<div style="display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap;">' +
                        '<span class="ma-check-card__title">' + esc(mod.nama_model) + '</span>' +
                        '<span style="font-size:10.5px;font-weight:700;color:#0D7A87;background:rgba(13,122,135,0.09);padding:2px 7px;border-radius:999px;white-space:nowrap;">' + esc(mod.kategori || 'Umum') + (stepCnt ? ' • ' + stepCnt + ' Tahap' : '') + '</span>' +
                        '</div>' +
                        '<span class="ma-check-card__desc">' + esc((mod.deskripsi || '').slice(0, 110)) + ((mod.deskripsi || '').length > 110 ? '...' : '') + '</span>' +
                        '</div>' +
                        '</label>';
                }).join('');
            },

            renderWizardMetodeGrid() {
                const mtGrid = document.getElementById('wizMetodeGrid');
                const cntEl = document.getElementById('wizMetodeCount');
                if (!mtGrid) return;
                const q = (document.getElementById('wizMetodeSearch') ? document.getElementById('wizMetodeSearch').value : '').trim().toLowerCase();
                const selIds = this.state.wizSelectedMetodeIds || [];
                const all = this.state.metodes || [];
                const list = all.filter(function (mt) {
                    if (!q) return true;
                    const hay = (
                        (mt.nama_metode || '') + ' ' +
                        (mt.deskripsi || '') + ' ' +
                        (mt.rekomendasi_penerapan || '')
                    ).toLowerCase();
                    return hay.indexOf(q) !== -1;
                });
                if (cntEl) {
                    cntEl.textContent = q
                        ? (list.length + ' / ' + all.length + ' Metode')
                        : (all.length + ' Metode' + (selIds.length ? ' • ' + selIds.length + ' Dipilih' : ''));
                }
                if (!list.length) {
                    mtGrid.innerHTML = '<div class="ma-cp-picker-empty" style="grid-column:1/-1;">Tidak ada metode pembelajaran yang cocok.</div>';
                    return;
                }
                mtGrid.innerHTML = list.map(function (mt) {
                    const isChk = selIds.indexOf(Number(mt.id)) !== -1;
                    return '<label class="ma-check-card' + (isChk ? ' is-checked' : '') + '">' +
                        '<input type="checkbox" class="wiz-metode-chk" value="' + mt.id + '"' + (isChk ? ' checked' : '') + ' onchange="MA.onWizMetodeToggle(' + mt.id + ', this)">' +
                        '<div class="ma-check-card__body">' +
                        '<span class="ma-check-card__title">' + esc(mt.nama_metode) + '</span>' +
                        (mt.deskripsi ? '<span class="ma-check-card__desc">' + esc(mt.deskripsi.slice(0, 95)) + (mt.deskripsi.length > 95 ? '...' : '') + '</span>' : '') +
                        '</div>' +
                        '</label>';
                }).join('');
            },

        async renderWizSintaksPreview() {
            const box = document.getElementById('wizSintaksPreview');
            if (!box) return;
            const modelIds = this.state.wizSelectedModelIds || [];
            const metodeIds = this.state.wizSelectedMetodeIds || [];
            if (!modelIds.length && !metodeIds.length) {
                this.state.wizMergedPedagogy = null;
                box.style.display = 'none';
                box.innerHTML = '';
                return;
            }
            const reqSeq = (this._mergeReqSeq || 0) + 1;
            this._mergeReqSeq = reqSeq;
            box.style.display = 'block';
            box.innerHTML = '<div class="ma-sintaks-preview__head"><iconify-icon icon="solar:magic-stick-3-bold"></iconify-icon> Melebur Sintaks Model &amp; Metode Terpilih...</div>';

            try {
                const res = await apiPost('merge_pedagogy', { model_ids: modelIds, metode_ids: metodeIds });
                if (this._mergeReqSeq !== reqSeq) return;
                const merged = res.data || {};
                this.state.wizMergedPedagogy = merged;
                const steps = Array.isArray(merged.sintaks_steps) ? merged.sintaks_steps : [];
                const title = merged.merged_title || 'Sintaks Terpadu';
                const stepsHtml = steps.length
                    ? '<ol class="ma-sintaks-ol">' + steps.map(function (st) {
                        return '<li><strong>' + esc(st.nama_fase) + '</strong>' +
                            '<div class="ma-sintaks-sub"><span>Guru:</span> ' + esc(st.aktivitas_guru) + '</div>' +
                            '<div class="ma-sintaks-sub"><span>Siswa:</span> ' + esc(st.aktivitas_siswa) + '</div></li>';
                    }).join('') + '</ol>'
                    : '<div class="ma-sintaks-sub">Belum ada rincian sintaks.</div>';

                box.innerHTML = '<div class="ma-sintaks-preview__head"><iconify-icon icon="solar:magic-stick-3-bold"></iconify-icon> ' + esc(title) + ' (Otomatis Dilebur 1 Alur)</div>' +
                    '<div class="ma-sintaks-preview__item">' + stepsHtml + '</div>';
            } catch (err) {
                if (this._mergeReqSeq !== reqSeq) return;
                box.innerHTML = '<div class="ma-sintaks-sub" style="color:#DC2626;">Gagal memuat sintaks terpadu: ' + esc(err.message || '') + '</div>';
            }
        },

                    renderWizMetodePreview() {
                        const box = document.getElementById('wizMetodePreview');
                        if (!box) return;
                        const ids = this.state.wizSelectedMetodeIds || [];
                        const sel = (this.state.metodes || []).filter(function (mt) { return ids.indexOf(Number(mt.id)) !== -1; });
                        if (!sel.length) {
                            box.style.display = 'none';
                            box.innerHTML = '';
                            return;
                        }
                        box.style.display = 'block';
                        box.innerHTML = '<div class="ma-sintaks-preview__head"><iconify-icon icon="solar:routing-2-bold"></iconify-icon> Langkah Operasional Metode Terpilih (' + sel.length + ')</div>' +
                            sel.map(function (mt) {
                                return '<div class="ma-sintaks-preview__item"><div class="ma-sintaks-preview__title">' + esc(mt.nama_metode) + '</div>' +
                                    '<div class="ma-sintaks-sub">' + nl2brEsc(mt.langkah_langkah || mt.deskripsi || '-') + '</div>' +
                                    (mt.rekomendasi_penerapan ? '<div class="ma-sintaks-sub" style="margin-top:4px;color:#0D7A87;"><span>Cocok untuk:</span> ' + esc(mt.rekomendasi_penerapan) + '</div>' : '') +
                                    '</div>';
                            }).join('');
                    },

        async onWizMapelChange(forceKmpId, prefillTp) {
                        const mapelId = Number(document.getElementById('wizMapel').value);
                        const subj = this.state.subjects.find(function (s) { return Number(s.id_mata_pelajaran) === mapelId; });
                        const classes = subj ? subj.classes : [];
                        const kmpSel = document.getElementById('wizKmp');
                        kmpSel.innerHTML = classes.map(function (c) {
                            return '<option value="' + c.id_kmp + '">' + esc(c.nama_kelas) + ' (' + esc(c.fase) + ')</option>';
                        }).join('');
                        if (forceKmpId && classes.some(function (c) { return Number(c.id_kmp) === Number(forceKmpId); })) {
                            kmpSel.value = String(forceKmpId);
                        }
                        await this.onWizKmpChange(prefillTp || null);
                    },

        async onWizKmpChange(prefillTp) {
                        const kmpId = Number(document.getElementById('wizKmp').value) || 0;
                        this.state.wizKmpId = kmpId;
                        if (!kmpId) return;

                        try {
                            const res = await apiGet('get_kmp_curriculum', { id_kmp: kmpId });
                            this.state.wizCpList = res.data.cp_list || [];
                            this.state.wizTpList = res.data.tp_list || [];
                            this.state.wizNextPertDefault = Math.max(1, parseInt(res.data.next_pertemuan, 10) || 1);
                            document.getElementById('wizFase').value = res.data.fase || 'Fase E';

                            // Reset daftar pertemuan saat ganti KMP (kecuali quickReturnToWizard menambah TP)
                            if (!prefillTp || !this.state.wizPertemuanList.length) {
                                this.state.wizPertemuanList = [createEmptyPertemuanObj(this.state.wizNextPertDefault)];
                                this.state.wizActivePertIdx = 0;
                                document.getElementById('wizPertemuanKe').value = String(this.state.wizNextPertDefault);
                            }

                            // Isi datalist Bab / Lingkup Materi dari TP
                            const babDl = document.getElementById('wizBabSuggestions');
                            if (babDl) {
                                const seenBab = {};
                                const babOpts = [];
                                this.state.wizTpList.forEach(function (t) {
                                    const bn = String(t.bab_nama || t.materi_pokok || '').trim();
                                    if (bn && !seenBab[bn.toLowerCase()]) {
                                        seenBab[bn.toLowerCase()] = true;
                                        babOpts.push('<option value="' + esc(bn) + '">');
                                    }
                                });
                                babDl.innerHTML = babOpts.join('');
                            }

                            // Populate 1 Dropdown CP
                            const cpSel = document.getElementById('wizCpSelect');
                            if (!this.state.wizCpList.length) {
                                cpSel.innerHTML = '<option value="">-- Belum ada CP dari Admin Kurikulum untuk mapel ini --</option>';
                            } else {
                                cpSel.innerHTML = '<option value="">-- Pilih 1 Capaian Pembelajaran (CP) --</option>' +
                                    this.state.wizCpList.map(function (c) {
                                        const lbl = (c.nama_elemen ? '[' + c.nama_elemen + '] ' : '') + String(c.cp || '').slice(0, 100);
                                        return '<option value="' + c.id + '">' + esc(lbl) + '</option>';
                                    }).join('');
                            }

                            // Auto-select prefillTp or first CP
                            if (prefillTp && prefillTp.id_cp) {
                                cpSel.value = String(prefillTp.id_cp);
                                await this.onWizCpSelectChange(prefillTp.id || 0);
                            } else if (this.state.wizCpList.length) {
                                cpSel.value = String(this.state.wizCpList[0].id);
                                await this.onWizCpSelectChange(0);
                            } else {
                                await this.onWizCpSelectChange(0);
                            }
                        } catch (err) {
                            notify('error', err.message);
                        }
                    },

        async onWizCpSelectChange(forceTpId) {
                        const cpId = Number(document.getElementById('wizCpSelect').value) || 0;
                        const cpChanged = this.state.wizSelectedCpId && this.state.wizSelectedCpId !== cpId;
                        this.state.wizSelectedCpId = cpId;

                        const prevBox = document.getElementById('wizCpPreviewBox');
                        const cpObj = this.state.wizCpList.find(function (c) { return Number(c.id) === cpId; });
                        if (cpObj && prevBox) {
                            prevBox.style.display = 'block';
                            prevBox.innerHTML = '<strong>' + esc(cpObj.nama_elemen || 'CP') + (cpObj.fase ? ' (' + esc(cpObj.fase) + ')' : '') + ':</strong> ' + esc(cpObj.cp);
                        } else if (prevBox) {
                            prevBox.style.display = 'none';
                        }

                        const tpsForCp = cpId ? this.state.wizTpList.filter(function (t) { return Number(t.id_cp) === cpId; }) : [];
                        const validTpIdSet = {};
                        tpsForCp.forEach(function (t) { validTpIdSet[Number(t.id)] = true; });

                        // Bersihkan tp_ids di semua pertemuan yang bukan milik CP terpilih jika CP berubah
                        (this.state.wizPertemuanList || []).forEach(function (p) {
                            if (cpChanged) {
                                p.tp_ids = (p.tp_ids || []).filter(function (tid) { return !!validTpIdSet[Number(tid)]; });
                            }
                        });

                        const activePert = this.getActiveWizPert();
                        if (forceTpId && validTpIdSet[Number(forceTpId)]) {
                            if (activePert.tp_ids.indexOf(Number(forceTpId)) === -1) {
                                activePert.tp_ids.push(Number(forceTpId));
                            }
                        } else if (!activePert.tp_ids.length && tpsForCp.length) {
                            activePert.tp_ids = [Number(tpsForCp[0].id)];
                        }

                        this.state.wizSelectedTpIds = activePert.tp_ids.slice();
                        this.state.wizSelectedTpId = this.state.wizSelectedTpIds.length ? this.state.wizSelectedTpIds[0] : 0;

                        const tpSearch = document.getElementById('wizTpSearch');
                        if (tpSearch) tpSearch.value = '';

                        this.renderWizTpChecklist();
                        this.syncWizTpTextFromChecked();
                        this.renderWizPertemuanTabs();
                        await this.loadWizardPlanningSlots(true);
                        this.updateWizAutoTitle();
                    },

                    renderWizTpChecklist() {
                        const grid = document.getElementById('wizTpChecklist');
                        const cntEl = document.getElementById('wizTpCount');
                        if (!grid) return;
                        const cpId = this.state.wizSelectedCpId || 0;
                        const q = (document.getElementById('wizTpSearch') ? document.getElementById('wizTpSearch').value : '').trim().toLowerCase();
                        const allForCp = cpId ? (this.state.wizTpList || []).filter(function (t) { return Number(t.id_cp) === cpId; }) : [];
                        const selIds = this.state.wizSelectedTpIds || [];

                        if (cntEl) {
                            cntEl.textContent = selIds.length + ' TP dipilih' + (allForCp.length ? ' / ' + allForCp.length : '');
                        }

                        if (!cpId) {
                            grid.innerHTML = '<div style="grid-column:1/-1;font-size:12.5px;color:#64748B;padding:12px;text-align:center;">-- Pilih Capaian Pembelajaran (CP) terlebih dahulu --</div>';
                            return;
                        }
                        if (!allForCp.length) {
                            grid.innerHTML = '<div style="grid-column:1/-1;font-size:12.5px;color:#64748B;padding:12px;text-align:center;">Belum ada TP untuk CP ini. Klik tombol <strong>"Buat TP &amp; ATP Baru"</strong> di atas.</div>';
                            return;
                        }
                        const filtered = allForCp.filter(function (t) {
                            if (!q) return true;
                            const hay = ((t.kode_tp || '') + ' ' + (t.bab_nama || t.materi_pokok || '') + ' ' + (t.tp || '')).toLowerCase();
                            return hay.indexOf(q) !== -1;
                        });
                        if (!filtered.length) {
                            grid.innerHTML = '<div style="grid-column:1/-1;font-size:12.5px;color:#64748B;padding:12px;text-align:center;">Tidak ada TP yang cocok dengan pencarian "' + esc(q) + '".</div>';
                            return;
                        }
                        grid.innerHTML = filtered.map(function (t) {
                            const isChk = selIds.indexOf(Number(t.id)) !== -1;
                            const babLbl = (t.bab_nama || t.materi_pokok || '').trim();
                            return '<label class="ma-check-card' + (isChk ? ' is-checked' : '') + '">' +
                                '<input type="checkbox" class="wiz-tp-chk" value="' + t.id + '"' + (isChk ? ' checked' : '') + ' onchange="MA.onWizTpToggle(' + t.id + ', this)">' +
                                '<div class="ma-check-card__body">' +
                                '<div style="display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap;margin-bottom:2px;">' +
                                '<span class="ma-check-card__title" style="margin-bottom:0;">' + esc(t.kode_tp ? ('TP ' + t.kode_tp) : ('TP #' + t.id)) + (babLbl ? ' • ' + esc(babLbl) : '') + '</span>' +
                                '<span style="font-size:10.5px;font-weight:700;color:#0D7A87;background:rgba(13,122,135,0.09);padding:1px 7px;border-radius:999px;white-space:nowrap;">' + (t.alokasi_jam || 2) + ' JP</span>' +
                                '</div>' +
                                '<span class="ma-check-card__desc">' + esc(t.tp || '') + '</span>' +
                                '</div>' +
                                '</label>';
                        }).join('');
                    },

                    syncWizTpTextFromChecked() {
                        const selIds = this.state.wizSelectedTpIds || [];
                        const selectedTps = [];
                        selIds.forEach(function (tid) {
                            const found = (this.state.wizTpList || []).find(function (t) { return Number(t.id) === Number(tid); });
                            if (found) selectedTps.push(found);
                        }, this);

                        const tpLines = [];
                        const atpLines = [];
                        const itpLines = [];
                        let firstBab = '';

                        selectedTps.forEach(function (tpObj) {
                            const kode = tpObj.kode_tp ? ('[' + tpObj.kode_tp + '] ') : '';
                            tpLines.push(kode + (tpObj.tp || ''));
                            if (!firstBab) firstBab = (tpObj.bab_nama || tpObj.materi_pokok || '').trim();
                            const pref = selectedTps.length > 1 && tpObj.kode_tp ? ('[TP ' + tpObj.kode_tp + '] ') : '';
                            (tpObj.atp_list || []).forEach(function (a) {
                                atpLines.push('• ' + pref + a.atp);
                            });
                            (tpObj.itp_list || []).forEach(function (i) {
                                itpLines.push((i.kode_itp ? '[' + i.kode_itp + '] ' : '• ') + pref + i.itp);
                            });
                        });

                        const tpCustomEl = document.getElementById('wizTpCustom');
                        const atpEl = document.getElementById('wizAtpCustom');
                        const itpEl = document.getElementById('wizItpCustom');
                        const babEl = document.getElementById('wizNamaBab');

                        if (tpCustomEl) tpCustomEl.value = tpLines.join('\n');
                        if (atpEl) atpEl.value = atpLines.join('\n');
                        if (itpEl) itpEl.value = itpLines.join('\n');
                        if (babEl && firstBab && (!babEl.value.trim() || babEl.getAttribute('data-auto-bab') === '1')) {
                            babEl.value = firstBab;
                            babEl.setAttribute('data-auto-bab', '1');
                        }

                        const p = this.getActiveWizPert();
                        if (p) {
                            p.tp_ids = selIds.slice();
                            p.tp_custom = tpLines.join('\n');
                            p.atp_custom = atpLines.join('\n');
                            p.itp_custom = itpLines.join('\n');
                        }
                    },

        async onWizTpToggle(tpId, chkEl) {
                        const id = Number(tpId);
                        const list = (this.state.wizSelectedTpIds || []).slice();
                        const idx = list.indexOf(id);
                        if (chkEl && chkEl.checked) {
                            if (idx === -1) list.push(id);
                        } else {
                            if (idx !== -1) list.splice(idx, 1);
                        }
                        if (chkEl && chkEl.closest('.ma-check-card')) {
                            chkEl.closest('.ma-check-card').classList.toggle('is-checked', !!chkEl.checked);
                        }
                        this.state.wizSelectedTpIds = list;
                        this.state.wizSelectedTpId = list.length ? list[0] : 0;
                        const p = this.getActiveWizPert();
                        if (p) p.tp_ids = list.slice();

                        const allForCp = (this.state.wizTpList || []).filter(function (t) { return Number(t.id_cp) === Number(this.state.wizSelectedCpId || 0); }, this);
                        const cntEl = document.getElementById('wizTpCount');
                        if (cntEl) cntEl.textContent = list.length + ' TP dipilih' + (allForCp.length ? ' / ' + allForCp.length : '');

                        this.syncWizTpTextFromChecked();
                        this.renderWizPertemuanTabs();
                        await this.loadWizardPlanningSlots(false);
                        this.updateWizAutoTitle();
                    },

        async selectAllWizTp() {
                        const cpId = this.state.wizSelectedCpId || 0;
                        const allForCp = cpId ? (this.state.wizTpList || []).filter(function (t) { return Number(t.id_cp) === cpId; }) : [];
                        const ids = allForCp.map(function (t) { return Number(t.id); });
                        this.state.wizSelectedTpIds = ids;
                        this.state.wizSelectedTpId = ids.length ? ids[0] : 0;
                        const p = this.getActiveWizPert();
                        if (p) p.tp_ids = ids.slice();
                        this.renderWizTpChecklist();
                        this.syncWizTpTextFromChecked();
                        this.renderWizPertemuanTabs();
                        await this.loadWizardPlanningSlots(false);
                        this.updateWizAutoTitle();
                    },

        async clearAllWizTp() {
                        this.state.wizSelectedTpIds = [];
                        this.state.wizSelectedTpId = 0;
                        const p = this.getActiveWizPert();
                        if (p) p.tp_ids = [];
                        this.renderWizTpChecklist();
                        this.syncWizTpTextFromChecked();
                        this.renderWizPertemuanTabs();
                        await this.loadWizardPlanningSlots(false);
                        this.updateWizAutoTitle();
                    },

        async loadWizardPlanningSlots(autoPickSlot) {
                        const kmpId = this.state.wizKmpId;
                        const cpId = this.state.wizSelectedCpId;
                        const tpIds = this.state.wizSelectedTpIds || [];
                        const tpId = tpIds.length ? tpIds[0] : 0;
                        const slotSel = document.getElementById('wizSlotSelect');
                        const quotaWrap = document.getElementById('wizQuotaWrap');
                        const quotaCards = document.getElementById('wizQuotaCards');
                        const srcBadge = document.getElementById('wizSlotSourceBadge');

                        if (!kmpId || !tpId) {
                            this.state.wizSlots = [];
                            if (quotaWrap) quotaWrap.style.display = 'none';
                            if (slotSel) slotSel.innerHTML = '<option value="">-- Centang minimal 1 TP untuk memuat pertemuan PROTA/PROSEM/Jadwal --</option>';
                            return;
                        }

                        try {
                            if (slotSel) slotSel.innerHTML = '<option value="">Memuat jadwal & kuota PROTA/PROSEM/Kaldik...</option>';
                            const res = await apiGet('get_planning_slots', {
                                id_kmp: kmpId,
                                id_cp: cpId,
                                id_tp: tpId,
                                tp_ids: tpIds.join(',')
                            });
                            const d = res.data;
                            this.state.wizSlots = d.slots || [];

                            // Tampilkan kartu Kuota CP & Kuota TP dari PROTA/PROSEM
                            const cq = d.cp_quota || {};
                            const tq = d.tp_quota || {};
                            if (quotaWrap && quotaCards) {
                                quotaWrap.style.display = 'block';
                                quotaCards.innerHTML =
                                    '<div class="ma-quota-card ma-quota-card--navy">' +
                                    '<div class="ma-quota-card__label"><iconify-icon icon="solar:diploma-verified-bold"></iconify-icon> Kuota Pertemuan CP (PROTA/PROSEM)</div>' +
                                    '<div class="ma-quota-card__val">' + (cq.kuota_pertemuan || 0) + ' Pertemuan (' + (cq.total_jp || 0) + ' JP)</div>' +
                                    '<div class="ma-quota-card__sub">Terpakai: <strong>' + (cq.terpakai || 0) + '</strong> &bull; Sisa Kuota: <strong>' + (cq.sisa || 0) + '</strong></div>' +
                                    '</div>' +
                                    '<div class="ma-quota-card ma-quota-card--teal">' +
                                    '<div class="ma-quota-card__label"><iconify-icon icon="solar:target-bold"></iconify-icon> Kuota ' + (tpIds.length > 1 ? (tpIds.length + ' TP Dipilih') : 'TP Terpilih') + ' (' + esc(tq.tahun_pelajaran || '') + ' &bull; ' + esc(tq.semester || '') + ')</div>' +
                                    '<div class="ma-quota-card__val">' + (tq.kuota_pertemuan || 0) + ' Pertemuan (' + (tq.total_jp || 0) + ' JP @ ' + (tq.jp_per_pertemuan || 2) + ' JP/pert)</div>' +
                                    '<div class="ma-quota-card__sub">Terpakai: <strong>' + (tq.terpakai || 0) + '</strong> &bull; Sisa Kuota: <strong>' + (tq.sisa || 0) + '</strong></div>' +
                                    '</div>';
                            }

                            if (srcBadge) {
                                const srcLabels = {
                                    jadwal_pelajaran: 'Sumber: Jadwal Pelajaran & PROSEM',
                                    prosem_kaldik: 'Sumber: PROSEM Mingguan & Kaldik',
                                    kaldik: 'Sumber: Kaldik Hari Efektif & Alokasi TP'
                                };
                                srcBadge.textContent = srcLabels[d.source] || 'Tersinkron PROTA/PROSEM';
                            }

                            // Populate Dropdown Slot Pertemuan
                            if (!this.state.wizSlots.length) {
                                slotSel.innerHTML = '<option value="">-- Tidak ada slot terjadwal, gunakan pengaturan manual di bawah --</option>';
                                if (autoPickSlot) {
                                    const defs = d.defaults || {};
                                    if (this.state.wizActivePertIdx === 0 && defs.next_pertemuan) {
                                        document.getElementById('wizPertemuanKe').value = defs.next_pertemuan;
                                    }
                                    if (defs.tahun_pelajaran) document.getElementById('wizTahun').value = defs.tahun_pelajaran;
                                    if (defs.semester) document.getElementById('wizSemester').value = defs.semester;
                                    if (defs.jam_mulai) document.getElementById('wizJamMulai').value = defs.jam_mulai;
                                    if (defs.jam_selesai) document.getElementById('wizJamSelesai').value = defs.jam_selesai;
                                    if (defs.alokasi_jp) {
                                        document.getElementById('wizJumlahJp').value = defs.alokasi_jp;
                                        this.recalcWizDuration(true);
                                    }
                                    this.syncDomToActiveWizPert();
                                    this.renderWizPertemuanTabs();
                                }
                                return;
                            }

                            slotSel.innerHTML = '<option value="">-- Pilih slot jadwal otomatis (opsional) --</option>' +
                                this.state.wizSlots.map(function (sl, idx) {
                                    const statusLbl = sl.is_used ? '[Sudah Ada Modul]' : '[Tersedia]';
                                    const tglStr = sl.tanggal ? (sl.hari + ', ' + formatDateIndo(sl.tanggal)) : 'Tanggal fleksibel';
                                    const jamStr = sl.jam_mulai ? (sl.jam_mulai + '-' + (sl.jam_selesai || '')) : '';
                                    return '<option value="' + idx + '">' +
                                        'Pertemuan ke-' + sl.pertemuan_ke + ' • ' + tglStr + (jamStr ? ' (' + jamStr + ')' : '') + ' • ' + sl.alokasi_jp + ' JP • ' + esc(sl.source) + ' ' + statusLbl +
                                        '</option>';
                                }).join('');

                            const activePert = this.getActiveWizPert();
                            if (autoPickSlot && !activePert.tanggal) {
                                const usedInOtherTabs = {};
                                (this.state.wizPertemuanList || []).forEach(function (it, i) {
                                    if (i !== this.state.wizActivePertIdx) usedInOtherTabs[Number(it.pertemuan_ke)] = true;
                                }, this);
                                let firstAvailIdx = this.state.wizSlots.findIndex(function (s) {
                                    return !s.is_used && !usedInOtherTabs[Number(s.pertemuan_ke)];
                                });
                                if (firstAvailIdx === -1) firstAvailIdx = this.state.wizSlots.findIndex(function (s) { return !s.is_used; });
                                if (firstAvailIdx === -1) firstAvailIdx = 0;
                                slotSel.value = String(firstAvailIdx);
                                this.onWizSlotSelectChange();
                            } else {
                                // Sinkronkan selection dropdown jika pertemuan_ke cocok
                                const matchIdx = this.state.wizSlots.findIndex(function (s) {
                                    return Number(s.pertemuan_ke) === Number(activePert.pertemuan_ke);
                                });
                                slotSel.value = matchIdx >= 0 ? String(matchIdx) : '';
                            }
                        } catch (err) {
                            notify('error', err.message);
                        }
                    },

                    onWizSlotSelectChange() {
                        const rawVal = document.getElementById('wizSlotSelect').value;
                        if (rawVal === '') return;
                        const idx = parseInt(rawVal, 10);
                        const sl = (!isNaN(idx) && this.state.wizSlots[idx]) ? this.state.wizSlots[idx] : null;
                        if (!sl) return;

                        document.getElementById('wizJadwalId').value = String(sl.jadwal_id || 0);
                        document.getElementById('wizProsemDetailId').value = String(sl.prosem_detail_id || 0);
                        document.getElementById('wizPertemuanKe').value = String(sl.pertemuan_ke || 1);

                        const tahunSel = document.getElementById('wizTahun');
                        if (sl.tahun_pelajaran) {
                            if (!Array.from(tahunSel.options).some(function (o) { return o.value === sl.tahun_pelajaran; })) {
                                const opt = document.createElement('option');
                                opt.value = sl.tahun_pelajaran;
                                opt.textContent = sl.tahun_pelajaran;
                                tahunSel.appendChild(opt);
                            }
                            tahunSel.value = sl.tahun_pelajaran;
                        }
                        if (sl.semester) document.getElementById('wizSemester').value = sl.semester;
                        if (sl.tanggal) document.getElementById('wizTanggal').value = sl.tanggal;
                        if (sl.jam_mulai) document.getElementById('wizJamMulai').value = sl.jam_mulai;
                        if (sl.jam_selesai) document.getElementById('wizJamSelesai').value = sl.jam_selesai;
                        if (sl.alokasi_jp) {
                            document.getElementById('wizJumlahJp').value = String(sl.alokasi_jp);
                            this.recalcWizDuration(true);
                        }
                        this.syncDomToActiveWizPert();
                        this.renderWizPertemuanTabs();
                        this.updateWizAutoTitle();
                    },

                    updateWizAutoTitle() {
                        const list = this.state.wizPertemuanList || [];
                        const activeP = this.getActiveWizPert();
                        const curPertVal = document.getElementById('wizPertemuanKe') ? parseInt(document.getElementById('wizPertemuanKe').value, 10) : 1;
                        if (activeP && curPertVal > 0) activeP.pertemuan_ke = curPertVal;

                        const pertNums = [];
                        const unionTpIds = [];
                        list.forEach(function (it, idx) {
                            const pk = Math.max(1, parseInt(it.pertemuan_ke, 10) || (idx + 1));
                            if (pertNums.indexOf(pk) === -1) pertNums.push(pk);
                            const tids = (idx === this.state.wizActivePertIdx) ? (this.state.wizSelectedTpIds || []) : (it.tp_ids || []);
                            tids.forEach(function (tid) {
                                const v = Number(tid);
                                if (v > 0 && unionTpIds.indexOf(v) === -1) unionTpIds.push(v);
                            });
                        }, this);

                        const tpCustom = document.getElementById('wizTpCustom') ? document.getElementById('wizTpCustom').value : '';
                        const autoTitle = computeAutoModulTitle(
                            pertNums[0] || curPertVal || 1,
                            this.state.wizSelectedCpId ? [this.state.wizSelectedCpId] : [],
                            this.state.wizCpList,
                            unionTpIds,
                            this.state.wizTpList,
                            tpCustom,
                            pertNums
                        );
                        const jEl = document.getElementById('wizJudul');
                        if (jEl) jEl.value = autoTitle;
                        return autoTitle;
                    },

                    onWizModelToggle(modelId, chkEl) {
                        const id = Number(modelId);
                        const list = (this.state.wizSelectedModelIds || []).slice();
                        const idx = list.indexOf(id);
                        if (chkEl && chkEl.checked) {
                            if (idx === -1) list.push(id);
                        } else {
                            if (idx !== -1) list.splice(idx, 1);
                        }
                        if (chkEl && chkEl.closest('.ma-check-card')) {
                            chkEl.closest('.ma-check-card').classList.toggle('is-checked', !!chkEl.checked);
                        }
                        this.state.wizSelectedModelIds = list;
                        const p = this.getActiveWizPert();
                        if (p) p.model_ids = list.slice();
                        const cntEl = document.getElementById('wizModelCount');
                        if (cntEl && !(document.getElementById('wizModelSearch') && document.getElementById('wizModelSearch').value.trim()) && !(document.getElementById('wizModelCatFilter') && document.getElementById('wizModelCatFilter').value)) {
                            cntEl.textContent = (this.state.models || []).length + ' Model' + (list.length ? ' • ' + list.length + ' Dipilih' : '');
                        }
                        this.renderWizSintaksPreview();
                        const intiEl = document.getElementById('wizKegInti');
                        if (list.length && intiEl && !intiEl.value.trim()) {
                            this.applySintaksToWizard(true);
                        }
                    },

                    onWizModelChange() {
                        const ids = [];
                        document.querySelectorAll('.wiz-model-chk').forEach(function (c) {
                            c.closest('.ma-check-card').classList.toggle('is-checked', c.checked);
                            if (c.checked) ids.push(Number(c.value));
                        });
                        this.state.wizSelectedModelIds = ids;
                        const p = this.getActiveWizPert();
                        if (p) p.model_ids = ids.slice();
                        this.renderWizSintaksPreview();
                        const intiEl = document.getElementById('wizKegInti');
                        if (ids.length && intiEl && !intiEl.value.trim()) {
                            this.applySintaksToWizard(true);
                        }
                    },

                    onWizMetodeToggle(metodeId, chkEl) {
                        const id = Number(metodeId);
                        const list = (this.state.wizSelectedMetodeIds || []).slice();
                        const idx = list.indexOf(id);
                        if (chkEl && chkEl.checked) {
                            if (idx === -1) list.push(id);
                        } else {
                            if (idx !== -1) list.splice(idx, 1);
                        }
                        if (chkEl && chkEl.closest('.ma-check-card')) {
                            chkEl.closest('.ma-check-card').classList.toggle('is-checked', !!chkEl.checked);
                        }
                        this.state.wizSelectedMetodeIds = list;
                        const p = this.getActiveWizPert();
                        if (p) p.metode_ids = list.slice();
                        const cntEl = document.getElementById('wizMetodeCount');
                        if (cntEl && !(document.getElementById('wizMetodeSearch') && document.getElementById('wizMetodeSearch').value.trim())) {
                            cntEl.textContent = (this.state.metodes || []).length + ' Metode' + (list.length ? ' • ' + list.length + ' Dipilih' : '');
                        }
                        this.renderWizMetodePreview();
                        this.renderWizSintaksPreview();
                    },

                    onWizMetodeChange() {
                        const ids = [];
                        document.querySelectorAll('.wiz-metode-chk').forEach(function (c) {
                            c.closest('.ma-check-card').classList.toggle('is-checked', c.checked);
                            if (c.checked) ids.push(Number(c.value));
                        });
                        this.state.wizSelectedMetodeIds = ids;
                        const p = this.getActiveWizPert();
                        if (p) p.metode_ids = ids.slice();
                        this.renderWizMetodePreview();
                        this.renderWizSintaksPreview();
                    },

        async applySintaksToWizard(silent) {
            const modelIds = this.state.wizSelectedModelIds || [];
            const metodeIds = this.state.wizSelectedMetodeIds || [];
            if (!modelIds.length && !metodeIds.length) {
                if (!silent) notify('warning', 'Pilih minimal 1 Model atau Metode Pembelajaran terlebih dahulu.');
                return;
            }
            try {
                const res = await apiPost('merge_pedagogy', { model_ids: modelIds, metode_ids: metodeIds });
                const tpl = res.data || buildSintaksText(modelIds, this.state.models, metodeIds, this.state.metodes);
                if (!tpl) return;
                this.state.wizMergedPedagogy = tpl;
                const buka = document.getElementById('wizKegPendahuluan');
                const inti = document.getElementById('wizKegInti');
                const tutup = document.getElementById('wizKegPenutup');
                if (buka && !buka.value.trim()) buka.value = tpl.pembukaan || '';
                if (inti) inti.value = tpl.inti || '';
                if (tutup && !tutup.value.trim()) tutup.value = tpl.penutup || '';
                this.syncDomToActiveWizPert();
                const activeP = this.getActiveWizPert();
                if (!silent) notify('success', 'Sintaks model & metode otomatis dilebur menjadi 1 alur terpadu ke Pertemuan ke-' + (activeP ? activeP.pertemuan_ke : 1) + '.');
            } catch (err) {
                if (!silent) notify('error', err.message || 'Gagal melebur sintaks model & metode.');
            }
        },

                            recalcWizDuration(autoSplit) {
                                const perJp = Math.max(10, parseInt(document.getElementById('wizAlokasiPerJp').value, 10) || 45);
                                const jmlJp = Math.max(1, parseInt(document.getElementById('wizJumlahJp').value, 10) || 2);
                                const total = perJp * jmlJp;
                                const eB = document.getElementById('wizDurPembukaan');
                                const eI = document.getElementById('wizDurInti');
                                const eT = document.getElementById('wizDurPenutup');
                                if (autoSplit) {
                                    const b = Math.round(total * 0.15);
                                    const i = Math.round(total * 0.70);
                                    eB.value = b; eI.value = i; eT.value = Math.max(5, total - b - i);
                                }
                                const bVal = parseInt(eB.value, 10) || 0;
                                const iVal = parseInt(eI.value, 10) || 0;
                                const tVal = parseInt(eT.value, 10) || 0;
                                const sum = bVal + iVal + tVal;
                                const box = document.getElementById('wizDurationSummary');
                                if (box) {
                                    box.classList.toggle('is-exceeded', sum > total);
                                    box.innerHTML = '<span>Alokasi Pertemuan Ini: <strong>' + total + ' Menit</strong> (' + jmlJp + ' JP &times; ' + perJp + ' Menit)</span>' +
                                        '<span>Terpakai: <strong>' + sum + ' Menit</strong> (Buka ' + bVal + 'm + Inti ' + iVal + 'm + Tutup ' + tVal + 'm)' + (sum > total ? ' — Melebihi Alokasi!' : '') + '</span>';
                                }
                                const p = this.getActiveWizPert();
                                if (p) {
                                    p.alokasi_per_jp = perJp;
                                    p.jumlah_jp = jmlJp;
                                    p.durasi_pembukaan = bVal;
                                    p.durasi_inti = iVal;
                                    p.durasi_penutup = tVal;
                                }
                                const pill = document.getElementById('wizPertSummaryPill');
                                if (pill) {
                                    let totJp = 0;
                                    (this.state.wizPertemuanList || []).forEach(function (it) { totJp += Math.max(1, parseInt(it.jumlah_jp, 10) || 2); });
                                    pill.textContent = (this.state.wizPertemuanList || []).length + ' Pertemuan • Total ' + totJp + ' JP';
                                }
                            },

                            previewWizFiles() {
                                const fInp = document.getElementById('wizFileLampiran');
                                const info = document.getElementById('wizSelectedFilesInfo');
                                if (!fInp || !info) return;
                                if (!fInp.files || !fInp.files.length) { info.textContent = ''; return; }
                                const names = Array.from(fInp.files).map(function (f) { return f.name + ' (' + formatBytes(f.size) + ')'; });
                                info.textContent = fInp.files.length + ' berkas dipilih: ' + names.join(', ');
                            },

                            addWizLinkRow() {
                                const wrap = document.getElementById('wizLinksList');
                                if (!wrap) return;
                                const row = document.createElement('div');
                                row.className = 'wiz-link-row';
                                row.style.cssText = 'display:grid;grid-template-columns:1fr 1.4fr auto;gap:8px;align-items:center;';
                                row.innerHTML =
                                    '<input type="text" class="ma-input wiz-link-name" placeholder="Nama lampiran (mis: Video / LKPD)">' +
                                    '<input type="url" class="ma-input wiz-link-url" placeholder="https://drive.google.com/..."> ' +
                                    '<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--del" onclick="this.closest(\'.wiz-link-row\').remove()"><iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon></button>';
                                wrap.appendChild(row);
                            },

                            wizGoStep(step) {
                                this.syncDomToActiveWizPert();
                                const target = Math.max(1, Math.min(6, Number(step)));
                                if (target > 1 && this.state.wizStep === 1) {
                                    if (!this.state.wizKmpId) { notify('warning', 'Pilih Kelas / Rombel terlebih dahulu.'); return; }
                                    if (!this.state.wizSelectedCpId) { notify('warning', 'Pilih Capaian Pembelajaran (CP) terlebih dahulu.'); return; }
                                    const list = this.state.wizPertemuanList || [];
                                    for (let i = 0; i < list.length; i++) {
                                        if (!Array.isArray(list[i].tp_ids) || !list[i].tp_ids.length) {
                                            this.state.wizActivePertIdx = i;
                                            this.loadActiveWizPertToDom();
                                            notify('warning', 'Pertemuan ke-' + (list[i].pertemuan_ke || (i + 1)) + ' belum memiliki TP terpilih. Centang minimal 1 TP.');
                                            return;
                                        }
                                    }
                                }
                                this.updateWizAutoTitle();
                                this.state.wizStep = target;
                                document.getElementById('wizSubtitle').textContent = WIZ_SUBTITLES[target] || '';

                                document.querySelectorAll('#wizStepper .ma-step-pill').forEach(function (pill) {
                                    const s = Number(pill.getAttribute('data-step'));
                                    pill.classList.toggle('is-active', s === target);
                                    pill.classList.toggle('is-done', s < target);
                                });
                                document.querySelectorAll('#formCreateModul .ma-wizard-step').forEach(function (pane) {
                                    pane.classList.toggle('is-active', Number(pane.getAttribute('data-step')) === target);
                                });

                                document.getElementById('wizBtnPrev').style.visibility = (target === 1) ? 'hidden' : 'visible';
                                document.getElementById('wizBtnNext').style.display = (target < 6) ? 'inline-flex' : 'none';
                                document.getElementById('wizBtnSave').style.display = (target === 6) ? 'inline-flex' : 'none';

                                if (target === 2 || target === 4) {
                                    this.renderWizPertemuanTabs();
                                    this.recalcWizDuration(false);
                                }
                                if (target === 6) this.renderWizardSummary();
                                const sc = document.getElementById('wizBodyScroll');
                                if (sc) sc.scrollTop = 0;
                            },

                            wizNext() { this.wizGoStep(this.state.wizStep + 1); },
                            wizPrev() { this.wizGoStep(this.state.wizStep - 1); },

                            renderWizardSummary() {
                                this.syncDomToActiveWizPert();
                                const el = document.getElementById('wizFinalSummary');
                                if (!el) return;
                                const judul = this.updateWizAutoTitle();
                                const list = this.state.wizPertemuanList || [];
                                let totalJp = 0;
                                let totalMenit = 0;
                                const uniqTps = {};
                                const perLines = list.map(function (p, i) {
                                    const jp = Math.max(1, parseInt(p.jumlah_jp, 10) || 2);
                                    const perJp = Math.max(10, parseInt(p.alokasi_per_jp, 10) || 45);
                                    totalJp += jp;
                                    totalMenit += (jp * perJp);
                                    (p.tp_ids || []).forEach(function (tid) { uniqTps[tid] = true; });
                                    const tglStr = p.tanggal ? formatDateIndo(p.tanggal) : 'Tanggal fleksibel';
                                    return 'Pertemuan ' + (p.pertemuan_ke || (i + 1)) + ' (' + (p.tp_ids || []).length + ' TP • ' + jp + ' JP • ' + tglStr + ')';
                                });
                                const fCnt = (document.getElementById('wizFileLampiran').files || []).length;
                                const lCnt = Array.from(document.querySelectorAll('.wiz-link-url')).filter(function (i) { return i.value.trim(); }).length;

                                el.innerHTML = '<div class="ma-alert-banner__body">' +
                                    '<iconify-icon icon="solar:check-circle-bold"></iconify-icon>' +
                                    '<div>' +
                                    '<p class="ma-alert-banner__title">Siap Disimpan: ' + esc(judul) + '</p>' +
                                    '<p class="ma-alert-banner__desc"><strong>' + list.length + ' Pertemuan</strong> &bull; <strong>' + Object.keys(uniqTps).length + ' TP Unik</strong> &bull; Total <strong>' + totalJp + ' JP (' + totalMenit + ' Menit)</strong> &bull; ' + (fCnt + lCnt) + ' Lampiran QR Code.</p>' +
                                    '<p class="ma-alert-banner__desc" style="margin-top:4px;font-size:11.5px;">' + esc(perLines.join(' | ')) + '</p>' +
                                    '</div>' +
                                    '</div>';
                            },

        async submitCreateModul() {
                                this.syncDomToActiveWizPert();
                                const list = this.state.wizPertemuanList || [];
                                if (!this.state.wizKmpId || !this.state.wizSelectedCpId || !list.length) {
                                    notify('warning', 'Lengkapi pilihan Kelas, CP, dan minimal 1 Pertemuan pada Langkah 1.');
                                    this.wizGoStep(1);
                                    return;
                                }
                                for (let i = 0; i < list.length; i++) {
                                    if (!Array.isArray(list[i].tp_ids) || !list[i].tp_ids.length) {
                                        this.state.wizActivePertIdx = i;
                                        this.loadActiveWizPertToDom();
                                        notify('warning', 'Pertemuan ke-' + (list[i].pertemuan_ke || (i + 1)) + ' belum memiliki TP terpilih. Centang minimal 1 TP.');
                                        this.wizGoStep(1);
                                        return;
                                    }
                                }

                                const primaryP = list[0];
                                const unionTpIds = [];
                                const unionModelIds = [];
                                const unionMetodeIds = [];
                                list.forEach(function (p) {
                                    (p.tp_ids || []).forEach(function (v) { const n = Number(v); if (n > 0 && unionTpIds.indexOf(n) === -1) unionTpIds.push(n); });
                                    (p.model_ids || []).forEach(function (v) { const n = Number(v); if (n > 0 && unionModelIds.indexOf(n) === -1) unionModelIds.push(n); });
                                    (p.metode_ids || []).forEach(function (v) { const n = Number(v); if (n > 0 && unionMetodeIds.indexOf(n) === -1) unionMetodeIds.push(n); });
                                });

                                const btn = document.getElementById('wizBtnSave');
                                btn.disabled = true;
                                try {
                                    const fd = new FormData();
                                    fd.append('id_kelas_mata_pelajaran', String(this.state.wizKmpId));
                                    fd.append('id_jadwal_pelajaran', String(primaryP.id_jadwal_pelajaran || 0));
                                    fd.append('id_prosem_detail', String(primaryP.id_prosem_detail || 0));
                                    fd.append('nama_bab', document.getElementById('wizNamaBab') ? document.getElementById('wizNamaBab').value.trim() : '');
                                    fd.append('pertemuan_ke', String(primaryP.pertemuan_ke || 1));
                                    fd.append('fase', document.getElementById('wizFase').value);
                                    fd.append('tahun_pelajaran', document.getElementById('wizTahun').value);
                                    fd.append('semester', document.getElementById('wizSemester').value);
                                    fd.append('tanggal', primaryP.tanggal || '');
                                    fd.append('jam_mulai', primaryP.jam_mulai || '07:30');
                                    fd.append('jam_selesai', primaryP.jam_selesai || '09:00');
                                    fd.append('id_materi', document.getElementById('wizMateriId').value || '0');
                                    fd.append('cp_ids', JSON.stringify([this.state.wizSelectedCpId]));
                                    fd.append('tp_ids', JSON.stringify(unionTpIds));
                                    fd.append('tp_custom', primaryP.tp_custom || '');
                                    fd.append('itp_custom', primaryP.itp_custom || '');
                                    fd.append('atp_custom', primaryP.atp_custom || '');
                                    fd.append('model_ids', JSON.stringify(unionModelIds));
                                    fd.append('metode_ids', JSON.stringify(unionMetodeIds));
                                    fd.append('pertemuan_list', JSON.stringify(list));
                                    fd.append('media_pembelajaran', document.getElementById('wizMedia').value.trim());
                                    fd.append('sumber_belajar', document.getElementById('wizSumber').value.trim());
                                    fd.append('pemahaman_bermakna', document.getElementById('wizPemahaman').value.trim());
                                    fd.append('pertanyaan_pemantik', document.getElementById('wizPemantik').value.trim());
                                    fd.append('alokasi_per_jp', String(primaryP.alokasi_per_jp || 45));
                                    fd.append('jumlah_jp', String(primaryP.jumlah_jp || 2));
                                    fd.append('durasi_pembukaan', String(primaryP.durasi_pembukaan || 14));
                                    fd.append('durasi_inti', String(primaryP.durasi_inti || 63));
                                    fd.append('durasi_penutup', String(primaryP.durasi_penutup || 13));
                                    fd.append('target_peserta_didik', document.getElementById('wizTargetDidik').value.trim());
                                    fd.append('persiapan_pembelajaran', document.getElementById('wizPersiapan').value.trim());
                                    fd.append('kegiatan_pendahuluan', primaryP.kegiatan_pendahuluan || '');
                                    fd.append('kegiatan_inti', primaryP.kegiatan_inti || '');
                                    fd.append('kegiatan_penutup', primaryP.kegiatan_penutup || '');
                                    fd.append('profil_pelajar_pancasila', document.getElementById('wizP5').value.trim());
                                    fd.append('asesmen_diagnostik', document.getElementById('wizAsDiag').value.trim());
                                    fd.append('asesmen_formatif', document.getElementById('wizAsForm').value.trim());
                                    fd.append('asesmen_sumatif', document.getElementById('wizAsSum').value.trim());
                                    fd.append('pengayaan_remedial', document.getElementById('wizPengRem').value.trim());
                                    fd.append('refleksi_guru', document.getElementById('wizRefGuru').value.trim());
                                    fd.append('refleksi_siswa', document.getElementById('wizRefSiswa').value.trim());
                                    fd.append('lkpd', document.getElementById('wizLkpd').value.trim());
                                    fd.append('bahan_bacaan', document.getElementById('wizBahanBacaan').value.trim());
                                    fd.append('glosarium', document.getElementById('wizGlosarium').value.trim());
                                    fd.append('status', document.getElementById('wizStatusInit').value);

                                    // Multi-file upload
                                    const fInp = document.getElementById('wizFileLampiran');
                                    if (fInp && fInp.files && fInp.files.length) {
                                        for (let i = 0; i < fInp.files.length; i++) {
                                            fd.append('file_lampiran[]', fInp.files[i]);
                                        }
                                    }
                                    // External links
                                    const links = [];
                                    document.querySelectorAll('.wiz-link-row').forEach(function (row) {
                                        const nm = row.querySelector('.wiz-link-name').value.trim();
                                        const ur = row.querySelector('.wiz-link-url').value.trim();
                                        if (ur) links.push({ name: nm || ur, url: ur });
                                    });
                                    if (links.length) fd.append('lampiran_links', JSON.stringify(links));

                                    const res = await apiPost('create_modul', fd, true);
                                    notify('success', res.message);
                                    closeIlmunaModal('modalCreateModulAjar');
                                    await this.loadBootstrap(false);
                                    this.switchTab('modul');
                                    if (res.data && res.data.primary_id) {
                                        await this.openModulDetail(res.data.primary_id, false);
                                    }
                                } catch (err) {
                                    notify('error', err.message, 'Gagal Menyimpan Modul');
                                } finally {
                                    btn.disabled = false;
                                }
                            },

        async openQuickTpFromWizard() {
                                if (!this.state.wizCpList.length) {
                                    notify('warning', 'Belum ada CP dari Admin Kurikulum untuk mata pelajaran ini.');
                                    return;
                                }
                                this.state.quickReturnToWizard = true;
                                const preCp = this.state.wizSelectedCpId || this.state.wizCpList[0].id;
                                const kmpMap = {};
                                (this.state.kmpList || []).forEach(function (k) { kmpMap[Number(k.id_kmp)] = k; });
                                try {
                                    const resAll = await apiGet('list_tp', { id_kmp: '', id_cp: '', q: '' });
                                    const allOpts = (resAll && resAll.data && resAll.data.cp_options) ? resAll.data.cp_options : [];
                                    if (allOpts.length) {
                                        this.state.tpCpOptions = allOpts;
                                    } else {
                                        this.state.tpCpOptions = this.state.wizCpList.map(function (c) {
                                            const km = kmpMap[Number(c.id_kelas_mata_pelajaran)] || {};
                                            return Object.assign({
                                                nama_kelas: c.nama_kelas || km.nama_kelas || '',
                                                nama_mata_pelajaran: c.nama_mata_pelajaran || km.nama_mata_pelajaran || ''
                                            }, c);
                                        });
                                    }
                                } catch (e) {
                                    this.state.tpCpOptions = this.state.wizCpList.map(function (c) {
                                        const km = kmpMap[Number(c.id_kelas_mata_pelajaran)] || {};
                                        return Object.assign({
                                            nama_kelas: c.nama_kelas || km.nama_kelas || '',
                                            nama_mata_pelajaran: c.nama_mata_pelajaran || km.nama_mata_pelajaran || ''
                                        }, c);
                                    });
                                }
                                await this.openTpModal(null, preCp);
                            },

        /* ======================================================================
         * TAB CP & ELEMEN (ADMIN: MULTI-CHOICE KELAS | GURU: READ-ONLY)
         * ====================================================================== */
        async loadCpTab() {
                                const cont = document.getElementById('maCpContainer');
                                if (cont) cont.innerHTML = '<div class="ma-skeleton-card" style="height:140px;"></div>';
                                try {
                                    const idKmp = document.getElementById('cpKmpFilter') ? document.getElementById('cpKmpFilter').value : '';
                                    const q = document.getElementById('cpSearchInput') ? document.getElementById('cpSearchInput').value.trim() : '';
                                    const res = await apiGet('list_cp', { id_kmp: idKmp, q: q });
                                    this.state.cpElemenList = res.data.elemen_list || [];
                                    this.state.cpList = res.data.cp_list || [];
                                    this.renderCpList();
                                } catch (err) {
                                    notify('error', err.message);
                                }
                            },

                            renderCpList() {
                                const cont = document.getElementById('maCpContainer');
                                if (!cont) return;
                                const list = this.state.cpList;

                                if (!list.length) {
                                    const adminBtns = CFG.canManageCp
                                        ? '<div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">' +
                                        '<button type="button" class="ilmuna-btn ilmuna-btn--teal" onclick="MA.openCpModal()"><iconify-icon icon="solar:add-circle-bold"></iconify-icon> Tambah CP (Multi-Kelas)</button>' +
                                        '<button type="button" class="ilmuna-btn ilmuna-btn--light-outline" onclick="MA.openSyncCpModal()"><iconify-icon icon="solar:copy-bold"></iconify-icon> Sinkron antar Kelas</button>' +
                                        '</div>'
                                        : '';
                                    const emptyDesc = CFG.canManageCp
                                        ? 'Tambahkan CP ke banyak kelas/rombel sekaligus dengan centang multi-pilih kelas.'
                                        : 'Capaian Pembelajaran (CP) dan Elemen ditetapkan oleh Admin Kurikulum.';
                                    cont.innerHTML =
                                        '<div class="ma-empty-state">' +
                                        '<div class="ma-empty-icon"><iconify-icon icon="solar:diploma-verified-bold"></iconify-icon></div>' +
                                        '<h3>Belum Ada Capaian Pembelajaran (CP)</h3>' +
                                        '<p>' + emptyDesc + '</p>' +
                                        adminBtns +
                                        '</div>';
                                    return;
                                }

                                let html = '<div class="ma-cp-list">';
                                list.forEach(function (c) {
                                    const guruTpBtn = CFG.canManageTp
                                        ? '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.createTpFromCp(' + c.id + ',' + c.id_kelas_mata_pelajaran + ')">' +
                                        '<iconify-icon icon="solar:target-bold"></iconify-icon> Buat TP &amp; ATP dari CP ini' +
                                        '</button>'
                                        : '';
                                    const adminRowBtns = CFG.canManageCp
                                        ? '<button type="button" class="ilmuna-btn-icon" title="Edit CP" onclick="MA.editCpById(' + c.id + ')"><iconify-icon icon="solar:pen-bold"></iconify-icon></button>' +
                                        '<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--del" title="Hapus CP" onclick="MA.deleteCp(' + c.id + ')"><iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon></button>'
                                        : '';
                                    html += '<div class="ma-cur-card">' +
                                        '<div class="ma-cur-card__head">' +
                                        '<div class="ma-cur-card__badges">' +
                                        '<span class="ma-tag ma-tag--navy">' + esc(c.nama_mata_pelajaran) + '</span>' +
                                        '<span class="ma-tag ma-tag--teal">' + esc(c.nama_kelas) + '</span>' +
                                        (c.nama_elemen ? '<span class="ma-tag ma-tag--gold">Elemen: ' + esc(c.nama_elemen) + '</span>' : '') +
                                        (c.fase ? '<span class="ma-tag">' + esc(c.fase) + '</span>' : '') +
                                        (CFG.canManageTp ? '<span class="ma-mini-pill ma-mini-pill--tp">' + (c.tp_count || 0) + ' TP Terkait</span>' : '') +
                                        '</div>' +
                                        '<div class="ma-card-actions">' + guruTpBtn + adminRowBtns + '</div>' +
                                        '</div>' +
                                        '<p class="ma-cur-card__text">' + nl2brEsc(c.cp) + '</p>' +
                                        '</div>';
                                });
                                html += '</div>';
                                cont.innerHTML = html;
                            },

                            openCpModal(editRow, forceKmpId) {
                                if (!CFG.canManageCp) return;
                                const isEdit = !!(editRow && editRow.id);
                                document.getElementById('cpFormId').value = isEdit ? String(editRow.id) : '0';
                                document.getElementById('cpFormSingleKmp').value = isEdit ? String(editRow.id_kelas_mata_pelajaran) : '0';
                                document.getElementById('cpFormEditElemenId').value = isEdit ? String(editRow.id_elemen || 0) : '0';
                                document.getElementById('cpModalTitle').textContent = isEdit ? 'Edit Capaian Pembelajaran (CP)' : 'Tambah CP (Multi-Pilih Kelas)';
                                document.getElementById('cpFormNewElemen').value = '';
                                document.getElementById('cpFormText').value = isEdit ? (editRow.cp || '') : '';

                                const elNamaSel = document.getElementById('cpFormElemenNama');
                                if (elNamaSel) {
                                    elNamaSel.value = (isEdit && editRow.nama_elemen) ? editRow.nama_elemen : '';
                                    if (isEdit && editRow.nama_elemen && elNamaSel.value !== editRow.nama_elemen) {
                                        document.getElementById('cpFormNewElemen').value = editRow.nama_elemen;
                                    }
                                }
                                const faseSel = document.getElementById('cpFormFase');
                                if (faseSel) faseSel.value = (isEdit && editRow.fase) ? editRow.fase : 'AUTO';

                                const multiSec = document.getElementById('cpMultiClassSection');
                                const editSec = document.getElementById('cpEditClassBadge');

                                if (isEdit) {
                                    multiSec.style.display = 'none';
                                    editSec.style.display = 'flex';
                                    document.getElementById('cpEditClassLabel').value = (editRow.nama_mata_pelajaran || '') + ' — ' + (editRow.nama_kelas || '');
                                } else {
                                    multiSec.style.display = 'flex';
                                    editSec.style.display = 'none';

                                    // Pre-filter mapel jika datang dari kelas tertentu
                                    const mapelF = document.getElementById('cpFormMapelFilter');
                                    let preCheckedKmp = forceKmpId ? Number(forceKmpId) : (Number(document.getElementById('cpKmpFilter') ? document.getElementById('cpKmpFilter').value : 0) || 0);
                                    if (preCheckedKmp && mapelF) {
                                        const found = this.state.kmpList.find(function (k) { return Number(k.id_kmp) === preCheckedKmp; });
                                        if (found) mapelF.value = String(found.id_mata_pelajaran);
                                    } else if (mapelF && this.state.subjects.length) {
                                        mapelF.value = String(this.state.subjects[0].id_mata_pelajaran);
                                    }
                                    this.renderCpMultiClassGrid(preCheckedKmp ? [preCheckedKmp] : null);
                                }

                                openIlmunaModal('modalCpForm');
                            },

                            renderCpMultiClassGrid(preCheckedIds) {
                                const grid = document.getElementById('cpFormKmpGrid');
                                if (!grid) return;
                                const filterMapel = Number(document.getElementById('cpFormMapelFilter').value) || 0;
                                const items = filterMapel
                                    ? this.state.kmpList.filter(function (k) { return Number(k.id_mata_pelajaran) === filterMapel; })
                                    : this.state.kmpList;

                                if (!items.length) {
                                    grid.innerHTML = '<p style="font-size:12.5px;color:#64748B;margin:4px 0;">Tidak ada rombel kelas pada mata pelajaran ini.</p>';
                                    return;
                                }

                                grid.innerHTML = items.map(function (k) {
                                    const isChk = Array.isArray(preCheckedIds) ? (preCheckedIds.indexOf(Number(k.id_kmp)) !== -1) : (filterMapel > 0);
                                    return '<label class="ma-check-card' + (isChk ? ' is-checked' : '') + '">' +
                                        '<input type="checkbox" class="cp-kmp-chk" value="' + k.id_kmp + '"' + (isChk ? ' checked' : '') + ' onchange="this.closest(\'.ma-check-card\').classList.toggle(\'is-checked\', this.checked)">' +
                                        '<div class="ma-check-card__body">' +
                                        '<span class="ma-check-card__title">' + esc(k.nama_kelas) + ' <span class="ma-tag ma-tag--navy" style="font-size:10px;padding:1px 6px;">' + esc(k.fase) + '</span></span>' +
                                        '<span class="ma-check-card__desc">' + esc(k.nama_mata_pelajaran) + ' &bull; ' + esc(k.nama_guru) + '</span>' +
                                        '</div>' +
                                        '</label>';
                                }).join('');
                            },

                            toggleAllCpClasses() {
                                const chks = Array.from(document.querySelectorAll('.cp-kmp-chk'));
                                const allChecked = chks.length > 0 && chks.every(function (c) { return c.checked; });
                                chks.forEach(function (c) {
                                    c.checked = !allChecked;
                                    c.closest('.ma-check-card').classList.toggle('is-checked', c.checked);
                                });
                            },

                            editCpById(id) {
                                const row = this.state.cpList.find(function (c) { return Number(c.id) === Number(id); });
                                if (row) this.openCpModal(row);
                            },

        async submitCp(ev) {
                                ev.preventDefault();
                                const id = parseInt(document.getElementById('cpFormId').value, 10) || 0;
                                const payload = {
                                    id: id,
                                    elemen_nama: document.getElementById('cpFormElemenNama').value.trim(),
                                    new_elemen_nama: document.getElementById('cpFormNewElemen').value.trim(),
                                    fase: document.getElementById('cpFormFase').value,
                                    cp: document.getElementById('cpFormText').value.trim()
                                };

                                if (id > 0) {
                                    payload.id_kelas_mata_pelajaran = parseInt(document.getElementById('cpFormSingleKmp').value, 10);
                                    payload.id_elemen = parseInt(document.getElementById('cpFormEditElemenId').value, 10) || 0;
                                } else {
                                    const checkedKmpIds = Array.from(document.querySelectorAll('.cp-kmp-chk:checked')).map(function (c) { return Number(c.value); });
                                    if (!checkedKmpIds.length) {
                                        notify('warning', 'Centang minimal 1 Kelas / Rombel terlebih dahulu.');
                                        return;
                                    }
                                    payload.kmp_ids = checkedKmpIds;
                                }

                                try {
                                    const res = await apiPost('save_cp', payload);
                                    notify('success', res.message);
                                    closeIlmunaModal('modalCpForm');
                                    await this.loadBootstrap(false);
                                    await this.loadCpTab();
                                } catch (err) {
                                    notify('error', err.message);
                                }
                            },

        async deleteCp(id) {
                                const ok = await confirmAction({
                                    title: 'Hapus Capaian Pembelajaran',
                                    message: 'Hapus CP ini dari database?',
                                    confirmText: 'Ya, Hapus',
                                    danger: true
                                });
                                if (!ok) return;
                                try {
                                    const res = await apiPost('delete_cp', { id: id });
                                    notify('success', res.message);
                                    await this.loadBootstrap(false);
                                    await this.loadCpTab();
                                } catch (err) {
                                    notify('error', err.message);
                                }
                            },

                            openSyncCpModal() {
                                let defaultSrc = '';
                                this.state.subjects.forEach(function (s) {
                                    s.classes.forEach(function (c) {
                                        if (!defaultSrc && c.cp_count > 0) defaultSrc = String(c.id_kmp);
                                    });
                                });
                                const srcEl = document.getElementById('syncSourceKmp');
                                if (srcEl && defaultSrc) srcEl.value = defaultSrc;

                                const grid = document.getElementById('syncTargetKmpGrid');
                                if (grid) {
                                    grid.innerHTML = this.state.kmpList.map(function (k) {
                                        return '<label class="ma-check-card">' +
                                            '<input type="checkbox" class="sync-target-chk" value="' + k.id_kmp + '" onchange="this.closest(\'.ma-check-card\').classList.toggle(\'is-checked\', this.checked)">' +
                                            '<div class="ma-check-card__body"><span class="ma-check-card__title">' + esc(k.nama_kelas) + ' (' + esc(k.fase) + ')</span><span class="ma-check-card__desc">' + esc(k.nama_mata_pelajaran) + '</span></div>' +
                                            '</label>';
                                    }).join('');
                                }
                                openIlmunaModal('modalSyncCp');
                            },

        async submitSyncCp(ev) {
                                ev.preventDefault();
                                const targets = Array.from(document.querySelectorAll('.sync-target-chk:checked')).map(function (c) { return Number(c.value); });
                                if (!targets.length) { notify('warning', 'Centang minimal 1 kelas tujuan.'); return; }
                                try {
                                    const res = await apiPost('sync_cp_mapel', {
                                        source_kmp: parseInt(document.getElementById('syncSourceKmp').value, 10),
                                        target_kmps: targets
                                    });
                                    notify('success', res.message);
                                    closeIlmunaModal('modalSyncCp');
                                    await this.loadBootstrap(false);
                                    await this.loadCpTab();
                                } catch (err) {
                                    notify('error', err.message);
                                }
                            },

        /* ======================================================================
         * TAB TP, ATP & ITP (KHUSUS GURU)
         * ====================================================================== */
        async createTpFromCp(idCp, idKmp) {
                                if (!CFG.canManageTp) return;
                                const kmpF = document.getElementById('tpKmpFilter');
                                if (kmpF) kmpF.value = String(idKmp);
                                this.switchTab('tp');
                                await this.loadTpTab();
                                this.openTpModal(null, idCp);
                            },

        async loadTpTab() {
                                if (!CFG.canManageTp) return;
                                const cont = document.getElementById('maTpContainer');
                                if (cont) cont.innerHTML = '<div class="ma-skeleton-card" style="height:160px;"></div>';
                                try {
                                    const idKmp = document.getElementById('tpKmpFilter') ? document.getElementById('tpKmpFilter').value : '';
                                    const idCp = document.getElementById('tpCpFilter') ? document.getElementById('tpCpFilter').value : '';
                                    const q = document.getElementById('tpSearchInput') ? document.getElementById('tpSearchInput').value.trim() : '';

                                    const res = await apiGet('list_tp', { id_kmp: idKmp, id_cp: idCp, q: q });
                                    this.state.tpList = res.data.tp_list || [];
                                    this.state.tpCpOptions = res.data.cp_options || [];
                                    this.state.tpBabList = res.data.bab_list || [];

                                    const cpF = document.getElementById('tpCpFilter');
                                    if (cpF) {
                                        const prev = cpF.value;
                                        cpF.innerHTML = '<option value="">Semua CP</option>' +
                                            this.state.tpCpOptions.map(function (c) {
                                                const shortTxt = (c.nama_elemen ? '[' + c.nama_elemen + '] ' : '') + (c.cp || '').slice(0, 65);
                                                return '<option value="' + c.id + '">' + esc(c.nama_kelas + ' — ' + shortTxt) + '...</option>';
                                            }).join('');
                                        cpF.value = prev;
                                    }
                                    this.renderTpList();
                                } catch (err) {
                                    notify('error', err.message);
                                }
                            },

                            renderTpList() {
                                const cont = document.getElementById('maTpContainer');
                                if (!cont) return;
                                const list = this.state.tpList;

                                if (!list.length) {
                                    cont.innerHTML =
                                        '<div class="ma-empty-state">' +
                                        '<div class="ma-empty-icon"><iconify-icon icon="solar:target-bold"></iconify-icon></div>' +
                                        '<h3>Belum Ada Tujuan Pembelajaran (TP &amp; ATP)</h3>' +
                                        '<p>Pilih Capaian Pembelajaran (CP) yang ditetapkan Admin lalu buat Tujuan Pembelajaran (TP), ATP &amp; ITP sebelum menyusun Modul Ajar.</p>' +
                                        '<button type="button" class="ilmuna-btn ilmuna-btn--teal" onclick="MA.openTpModal()">' +
                                        '<iconify-icon icon="solar:add-circle-bold"></iconify-icon> Buat TP &amp; ATP Baru' +
                                        '</button>' +
                                        '</div>';
                                    return;
                                }

                                // Kelompokkan TP berdasarkan Bab / Lingkup Materi (1 Bab -> Banyak TP)
                                const babOrder = [];
                                const babGroups = {};
                                list.forEach(function (t) {
                                    const babName = (t.bab_nama || t.materi_pokok || '').trim();
                                    const bKey = t.id_bab ? ('bab_id:' + t.id_bab) : (babName ? ('bab:' + babName.toLowerCase()) : ('cp:' + t.id_cp));
                                    const bLabel = babName || ('Bab — ' + (t.nama_elemen || 'Umum'));
                                    if (!babGroups[bKey]) {
                                        babGroups[bKey] = {
                                            key: bKey,
                                            label: bLabel,
                                            rawMateri: babName,
                                            id_cp: t.id_cp,
                                            nama_mapel: t.nama_mata_pelajaran,
                                            nama_kelas: t.nama_kelas,
                                            items: []
                                        };
                                        babOrder.push(bKey);
                                    }
                                    babGroups[bKey].items.push(t);
                                });

                                let html = '<div class="ma-bab-groups">';
                                babOrder.forEach(function (bKey, bIdx) {
                                    const grp = babGroups[bKey];
                                    let totalJpBab = 0;
                                    grp.items.forEach(function (it) { totalJpBab += Number(it.alokasi_jam || 2); });
                                    const escBabParam = esc(grp.rawMateri || grp.label).replace(/'/g, "\\'");

                                    html += '<div class="ma-bab-group">' +
                                        '<div class="ma-bab-group__head">' +
                                        '<div class="ma-bab-group__title-wrap">' +
                                        '<div class="ma-bab-group__icon"><iconify-icon icon="solar:book-2-bold"></iconify-icon></div>' +
                                        '<div>' +
                                        '<div class="ma-bab-group__eyebrow">BAB / LINGKUP MATERI &bull; BAB ' + (bIdx + 1) + '</div>' +
                                        '<h3 class="ma-bab-group__title">' + esc(grp.label) + '</h3>' +
                                        '<div class="ma-bab-group__meta">' +
                                        '<span class="ma-tag ma-tag--navy">' + esc(grp.nama_mapel || '') + '</span>' +
                                        '<span class="ma-tag ma-tag--teal">' + esc(grp.nama_kelas || '') + '</span>' +
                                        '<span class="ma-tag"><iconify-icon icon="solar:target-bold"></iconify-icon> ' + grp.items.length + ' TP</span>' +
                                        '<span class="ma-tag"><iconify-icon icon="solar:clock-circle-bold"></iconify-icon> Total ' + totalJpBab + ' JP</span>' +
                                        '</div>' +
                                        '</div>' +
                                        '</div>' +
                                        '<div class="ma-bab-group__actions">' +
                                        '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.openTpModal(null,' + Number(grp.id_cp) + ',\'' + escBabParam + '\')" title="Tambah TP baru dalam Bab / Lingkup Materi ini">' +
                                        '<iconify-icon icon="solar:add-circle-bold"></iconify-icon> Tambah TP di Bab Ini' +
                                        '</button>' +
                                        '</div>' +
                                        '</div>' +
                                        '<div class="ma-tp-list">';

                                    grp.items.forEach(function (t) {
                                        const atpRows = (t.atp_list || []).map(function (a) {
                                            return '<div class="ma-nested-item">' +
                                                '<div><strong>#' + (a.urutan || 1) + '</strong> ' + esc(a.atp) + '</div>' +
                                                '<div style="display:flex;gap:4px;flex-shrink:0;">' +
                                                '<button type="button" class="ilmuna-btn-icon" style="width:26px;height:26px;" onclick="MA.editSubTp(\'atp\',' + t.id + ',' + a.id + ')"><iconify-icon icon="solar:pen-bold"></iconify-icon></button>' +
                                                '<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--del" style="width:26px;height:26px;" onclick="MA.deleteSubTp(\'atp\',' + a.id + ')"><iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon></button>' +
                                                '</div>' +
                                                '</div>';
                                        }).join('') || '<div style="font-size:12px;color:#94A3B8;">Belum ada ATP.</div>';

                                        const itpRows = (t.itp_list || []).map(function (i) {
                                            return '<div class="ma-nested-item">' +
                                                '<div>' + (i.kode_itp ? '<strong>[' + esc(i.kode_itp) + ']</strong> ' : '') + esc(i.itp) +
                                                (i.deskripsi_ketercapaian ? '<div style="font-size:11.5px;color:#64748B;margin-top:2px;">Kriteria: ' + esc(i.deskripsi_ketercapaian) + '</div>' : '') +
                                                '</div>' +
                                                '<div style="display:flex;gap:4px;flex-shrink:0;">' +
                                                '<button type="button" class="ilmuna-btn-icon" style="width:26px;height:26px;" onclick="MA.editSubTp(\'itp\',' + t.id + ',' + i.id + ')"><iconify-icon icon="solar:pen-bold"></iconify-icon></button>' +
                                                '<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--del" style="width:26px;height:26px;" onclick="MA.deleteSubTp(\'itp\',' + i.id + ')"><iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon></button>' +
                                                '</div>' +
                                                '</div>';
                                        }).join('') || '<div style="font-size:12px;color:#94A3B8;">Belum ada ITP.</div>';

                                        html += '<div class="ma-cur-card">' +
                                            '<div class="ma-cur-card__head">' +
                                            '<div class="ma-cur-card__badges">' +
                                            '<span class="ma-pertemuan-badge" style="padding:4px 10px;">' + esc(t.kode_tp || ('TP-' + t.id)) + '</span>' +
                                            (t.nama_elemen ? '<span class="ma-tag ma-tag--gold">' + esc(t.nama_elemen) + '</span>' : '') +
                                            '<span class="ma-tag">' + (t.alokasi_jam || 2) + ' JP</span>' +
                                            '</div>' +
                                            '<div class="ma-card-actions">' +
                                            '<button type="button" class="ilmuna-btn ilmuna-btn--teal ilmuna-btn--sm" onclick="MA.createModulFromTp(' + t.id + ')">' +
                                            '<iconify-icon icon="solar:book-bookmark-bold"></iconify-icon> Buat Modul Ajar' +
                                            '</button>' +
                                            '<button type="button" class="ilmuna-btn-icon" title="Edit TP" onclick="MA.editTpById(' + t.id + ')"><iconify-icon icon="solar:pen-bold"></iconify-icon></button>' +
                                            '<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--del" title="Hapus TP" onclick="MA.deleteTp(' + t.id + ')"><iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon></button>' +
                                            '</div>' +
                                            '</div>' +
                                            '<p class="ma-cur-card__text">' + nl2brEsc(t.tp) + '</p>' +
                                            '<div style="font-size:12px;color:#334155;background:#F8FAFC;padding:9px 12px;border-radius:9px;border:1px solid #E2E8F0;margin-bottom:8px;line-height:1.55;white-space:normal;word-break:break-word;"><strong>CP Induk:</strong> ' + nl2brEsc(t.cp_text || '-') + '</div>' +
                                            '<div class="ma-form-grid">' +
                                            '<div class="ma-nested-box">' +
                                            '<div class="ma-nested-title"><span><iconify-icon icon="solar:routing-2-bold"></iconify-icon> Alur Tujuan Pembelajaran (ATP)</span><button type="button" class="ma-expand-btn" onclick="MA.openSubTpModal(\'atp\',' + t.id + ')">+ Tambah ATP</button></div>' +
                                            atpRows +
                                            '</div>' +
                                            '<div class="ma-nested-box">' +
                                            '<div class="ma-nested-title"><span><iconify-icon icon="solar:checklist-minimalistic-bold"></iconify-icon> Indikator Ketercapaian (ITP)</span><button type="button" class="ma-expand-btn" onclick="MA.openSubTpModal(\'itp\',' + t.id + ')">+ Tambah ITP</button></div>' +
                                            itpRows +
                                            '</div>' +
                                            '</div>' +
                                            '</div>';
                                    });

                                    html += '</div></div>';
                                });
                                html += '</div>';
                                cont.innerHTML = html;
                            },

                            createModulFromTp(idTp) {
                                const tpRow = this.state.tpList.find(function (t) { return Number(t.id) === Number(idTp); });
                                if (!tpRow) return;
                                this.switchTab('modul');
                                this.openCreateWizard(tpRow.id_kelas_mata_pelajaran, tpRow);
                            },

                            renderTpCpPicker(filterText) {
                                const box = document.getElementById('tpFormCpPicker');
                                const cntEl = document.getElementById('tpFormCpCount');
                                const cpInput = document.getElementById('tpFormCp');
                                if (!box || !cpInput) return;

                                const selectedId = parseInt(cpInput.value, 10) || 0;
                                const allList = this.state.tpCpOptions || [];
                                const q = String(filterText || '').trim().toLowerCase();
                                const list = allList.filter(function (c) {
                                    if (!q) return true;
                                    const hay = (
                                        (c.nama_mata_pelajaran || '') + ' ' +
                                        (c.nama_kelas || '') + ' ' +
                                        (c.nama_elemen || '') + ' ' +
                                        (c.fase || '') + ' ' +
                                        (c.cp || '')
                                    ).toLowerCase();
                                    return hay.indexOf(q) !== -1;
                                });

                                if (cntEl) {
                                    cntEl.textContent = q
                                        ? (list.length + ' dari ' + allList.length + ' CP')
                                        : (allList.length + ' CP Tersedia');
                                }

                                if (!list.length) {
                                    box.innerHTML = '<div class="ma-cp-picker-empty">Tidak ada Capaian Pembelajaran (CP) yang cocok dengan pencarian "' + esc(q) + '".</div>';
                                    return;
                                }

                                box.innerHTML = list.map(function (c, idx) {
                                    const isSel = Number(c.id) === selectedId;
                                    return '<div class="ma-cp-option-card' + (isSel ? ' is-selected' : '') + '" data-cp-id="' + c.id + '" data-cp-num="' + (idx + 1) + '" onclick="MA.selectTpCp(' + c.id + ', event)" onkeydown="if(event.key===\'Enter\'||event.key===\' \'){event.preventDefault();MA.selectTpCp(' + c.id + ');}" role="radio" aria-checked="' + (isSel ? 'true' : 'false') + '" tabindex="0">' +
                                        '<div class="ma-cp-option-head">' +
                                        '<div class="ma-cp-option-radio">' + (isSel ? '<iconify-icon icon="solar:check-circle-bold"></iconify-icon>' : '<span class="ma-cp-option-num">' + (idx + 1) + '</span>') + '</div>' +
                                        '<div class="ma-cp-option-badges">' +
                                        (c.nama_mata_pelajaran ? '<span class="ma-tag ma-tag--navy">' + esc(c.nama_mata_pelajaran) + '</span>' : '') +
                                        (c.nama_kelas ? '<span class="ma-tag ma-tag--teal">' + esc(c.nama_kelas) + '</span>' : '') +
                                        (c.nama_elemen ? '<span class="ma-tag ma-tag--gold">' + esc(c.nama_elemen) + '</span>' : '') +
                                        (c.fase ? '<span class="ma-tag">' + esc(c.fase) + '</span>' : '') +
                                        '</div>' +
                                        '<button type="button" class="ma-cp-copy-btn" onclick="MA.copyTpCp(' + c.id + ', event, this)" title="Salin teks CP lengkap">' +
                                        '<iconify-icon icon="solar:copy-bold"></iconify-icon>' +
                                        '<span>Salin CP</span>' +
                                        '</button>' +
                                        '</div>' +
                                        '<div class="ma-cp-option-text">' + nl2brEsc(c.cp || '-') + '</div>' +
                                        '</div>';
                                }).join('');
                            },

                            selectTpCp(cpId, ev) {
                                // Jangan ganggu jika user sedang memblok/menyorot teks CP untuk disalin manual (Ctrl+C)
                                if (ev && window.getSelection && String(window.getSelection()).trim().length > 0) {
                                    return;
                                }
                                const cpInput = document.getElementById('tpFormCp');
                                const box = document.getElementById('tpFormCpPicker');
                                if (!cpInput) return;
                                const targetId = Number(cpId) || 0;
                                cpInput.value = targetId > 0 ? String(targetId) : '';
                                if (box) {
                                    box.querySelectorAll('.ma-cp-option-card').forEach(function (card) {
                                        const isSel = Number(card.getAttribute('data-cp-id')) === targetId;
                                        card.classList.toggle('is-selected', isSel);
                                        card.setAttribute('aria-checked', isSel ? 'true' : 'false');
                                        const radio = card.querySelector('.ma-cp-option-radio');
                                        if (radio) {
                                            radio.innerHTML = isSel
                                                ? '<iconify-icon icon="solar:check-circle-bold"></iconify-icon>'
                                                : '<span class="ma-cp-option-num">' + esc(card.getAttribute('data-cp-num') || '') + '</span>';
                                        }
                                    });
                                }
                                this.renderTpBabSuggestions(targetId);
                            },

                            renderTpBabSuggestions(cpId) {
                                const dl = document.getElementById('tpBabSuggestions');
                                const pills = document.getElementById('tpBabQuickPills');
                                if (!dl && !pills) return;

                                const cpObj = (this.state.tpCpOptions || []).find(function (c) { return Number(c.id) === Number(cpId); });
                                const kmpId = cpObj ? Number(cpObj.id_kelas_mata_pelajaran || 0) : 0;
                                const mapelId = cpObj ? Number(cpObj.id_mata_pelajaran || 0) : 0;

                                const seen = {};
                                const babNames = [];
                                (this.state.tpBabList || []).forEach(function (b) {
                                    if (kmpId && Number(b.id_kelas_mata_pelajaran) !== kmpId && mapelId && Number(b.id_mata_pelajaran) !== mapelId) return;
                                    const nm = String(b.nama_bab || '').trim();
                                    if (nm && !seen[nm.toLowerCase()]) {
                                        seen[nm.toLowerCase()] = true;
                                        babNames.push({ nama: nm, cnt: Number(b.tp_count || 0) });
                                    }
                                });
                                (this.state.tpList || []).forEach(function (t) {
                                    const nm = String(t.bab_nama || t.materi_pokok || '').trim();
                                    if (nm && !seen[nm.toLowerCase()]) {
                                        seen[nm.toLowerCase()] = true;
                                        babNames.push({ nama: nm, cnt: 0 });
                                    }
                                });

                                if (dl) {
                                    dl.innerHTML = babNames.map(function (b) { return '<option value="' + esc(b.nama) + '">'; }).join('');
                                }
                                if (pills) {
                                    if (!babNames.length) {
                                        pills.innerHTML = '';
                                    } else {
                                        const curVal = (document.getElementById('tpFormMateri') ? document.getElementById('tpFormMateri').value : '').trim().toLowerCase();
                                        pills.innerHTML = '<span style="font-size:11px;font-weight:700;color:#64748B;align-self:center;">Pilih Bab yang ada:</span>' +
                                            babNames.map(function (b) {
                                                const isAct = curVal === b.nama.toLowerCase();
                                                const safeArg = esc(b.nama).replace(/'/g, "\\'");
                                                return '<button type="button" class="ma-chip-btn' + (isAct ? ' is-active' : '') + '" onclick="MA.pickTpBab(\'' + safeArg + '\', this)">' +
                                                    esc(b.nama) + (b.cnt > 0 ? ' (' + b.cnt + ' TP)' : '') +
                                                    '</button>';
                                            }).join('');
                                    }
                                }
                            },

                            pickTpBab(babName, btnEl) {
                                const inp = document.getElementById('tpFormMateri');
                                if (inp) inp.value = babName || '';
                                const pills = document.getElementById('tpBabQuickPills');
                                if (pills) {
                                    pills.querySelectorAll('.ma-chip-btn').forEach(function (b) { b.classList.remove('is-active'); });
                                }
                                if (btnEl) btnEl.classList.add('is-active');
                            },

        async copyTpCp(cpId, ev, btnEl) {
                                if (ev) {
                                    ev.preventDefault();
                                    ev.stopPropagation();
                                }
                                const cpObj = (this.state.tpCpOptions || []).find(function (c) { return Number(c.id) === Number(cpId); });
                                const text = cpObj ? String(cpObj.cp || '').trim() : '';
                                if (!text) {
                                    notify('warning', 'Teks CP kosong.');
                                    return;
                                }
                                let copied = false;
                                try {
                                    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                                        await navigator.clipboard.writeText(text);
                                        copied = true;
                                    }
                                } catch (e) { }
                                if (!copied) {
                                    try {
                                        const ta = document.createElement('textarea');
                                        ta.value = text;
                                        ta.setAttribute('readonly', '');
                                        ta.style.position = 'fixed';
                                        ta.style.opacity = '0';
                                        ta.style.left = '-9999px';
                                        document.body.appendChild(ta);
                                        ta.focus();
                                        ta.select();
                                        copied = document.execCommand('copy');
                                        document.body.removeChild(ta);
                                    } catch (e2) { }
                                }
                                if (copied) {
                                    notify('success', 'Teks Capaian Pembelajaran (CP) berhasil disalin.');
                                    if (btnEl) {
                                        btnEl.classList.add('is-copied');
                                        btnEl.innerHTML = '<iconify-icon icon="solar:check-read-bold"></iconify-icon><span>Tersalin</span>';
                                        setTimeout(function () {
                                            btnEl.classList.remove('is-copied');
                                            btnEl.innerHTML = '<iconify-icon icon="solar:copy-bold"></iconify-icon><span>Salin CP</span>';
                                        }, 1800);
                                    }
                                } else {
                                    notify('warning', 'Gagal menyalin otomatis. Silakan blok teks CP lalu tekan Ctrl+C.');
                                }
                            },

        async openTpModal(editRow, forceCpId, prefillBab) {
                                if (!CFG.canManageTp) return;
                                const cpInput = document.getElementById('tpFormCp');
                                if (!this.state.tpCpOptions.length || !this.state.tpBabList.length) {
                                    try {
                                        const res = await apiGet('list_tp', { id_kmp: '', id_cp: '', q: '' });
                                        this.state.tpCpOptions = (res && res.data && res.data.cp_options) ? res.data.cp_options : [];
                                        this.state.tpBabList = (res && res.data && res.data.bab_list) ? res.data.bab_list : [];
                                    } catch (err) {
                                        if (!this.state.tpCpOptions.length) {
                                            notify('error', err.message || 'Gagal memuat daftar CP.');
                                            return;
                                        }
                                    }
                                }
                                if (!this.state.tpCpOptions.length) {
                                    notify('warning', 'Belum ada Capaian Pembelajaran (CP) dari Admin Kurikulum untuk mata pelajaran Anda.');
                                    return;
                                }

                                let targetCpId = 0;
                                if (editRow && editRow.id_cp) targetCpId = Number(editRow.id_cp);
                                else if (forceCpId) targetCpId = Number(forceCpId);
                                else targetCpId = Number(this.state.tpCpOptions[0].id);

                                cpInput.value = targetCpId > 0 ? String(targetCpId) : '';
                                const searchEl = document.getElementById('tpFormCpSearch');
                                if (searchEl) searchEl.value = '';
                                this.renderTpCpPicker('');

                                document.getElementById('tpFormId').value = editRow ? editRow.id : '0';
                                document.getElementById('tpModalTitle').textContent = editRow ? 'Edit Tujuan Pembelajaran (TP)' : 'Buat Tujuan Pembelajaran (TP)';
                                document.getElementById('tpFormKode').value = editRow ? (editRow.kode_tp || '') : '';
                                document.getElementById('tpFormJp').value = editRow ? (editRow.alokasi_jam || 4) : 4;
                                document.getElementById('tpFormMateri').value = editRow ? (editRow.bab_nama || editRow.materi_pokok || '') : (prefillBab || '');
                                this.renderTpBabSuggestions(targetCpId);
                                document.getElementById('tpFormText').value = editRow ? (editRow.tp || '') : '';
                                document.getElementById('tpFormInitAtp').value = '';
                                document.getElementById('tpFormInitItp').value = '';
                                document.getElementById('tpInitAtpWrap').style.display = editRow ? 'none' : 'flex';
                                document.getElementById('tpInitItpWrap').style.display = editRow ? 'none' : 'flex';

                                openIlmunaModal('modalTpForm');
                                setTimeout(function () {
                                    const activeCard = document.querySelector('#tpFormCpPicker .ma-cp-option-card.is-selected');
                                    if (activeCard && typeof activeCard.scrollIntoView === 'function') {
                                        activeCard.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                                    }
                                }, 80);
                            },

                            editTpById(id) {
                                const row = this.state.tpList.find(function (t) { return Number(t.id) === Number(id); });
                                if (row) this.openTpModal(row);
                            },

        async submitTp(ev) {
                                ev.preventDefault();
                                const chosenCpId = parseInt(document.getElementById('tpFormCp').value, 10) || 0;
                                if (chosenCpId <= 0) {
                                    notify('warning', 'Pilih Capaian Pembelajaran (CP) Induk terlebih dahulu.');
                                    return;
                                }
                                try {
                                    const res = await apiPost('save_tp', {
                                        id: parseInt(document.getElementById('tpFormId').value, 10) || 0,
                                        id_cp: chosenCpId,
                                        kode_tp: document.getElementById('tpFormKode').value.trim(),
                                        alokasi_jam: parseInt(document.getElementById('tpFormJp').value, 10) || 4,
                                        materi_pokok: document.getElementById('tpFormMateri').value.trim(),
                                        tp: document.getElementById('tpFormText').value.trim(),
                                        initial_atp: document.getElementById('tpFormInitAtp').value.trim(),
                                        initial_itp: document.getElementById('tpFormInitItp').value.trim()
                                    });
                                    notify('success', res.message);
                                    closeIlmunaModal('modalTpForm');
                                    await this.loadBootstrap(false);

                                    if (this.state.quickReturnToWizard) {
                                        this.state.quickReturnToWizard = false;
                                        await this.onWizKmpChange({ id_cp: res.data.id_cp, id: res.data.id });
                                    } else {
                                        await this.loadTpTab();
                                    }
                                } catch (err) {
                                    notify('error', err.message);
                                }
                            },

        async deleteTp(id) {
                                const ok = await confirmAction({
                                    title: 'Hapus Tujuan Pembelajaran (TP)',
                                    message: 'TP beserta seluruh ATP dan ITP di bawahnya akan dihapus permanen. Lanjutkan?',
                                    confirmText: 'Ya, Hapus',
                                    danger: true
                                });
                                if (!ok) return;
                                try {
                                    const res = await apiPost('delete_tp', { id: id });
                                    notify('success', res.message);
                                    await this.loadBootstrap(false);
                                    await this.loadTpTab();
                                } catch (err) {
                                    notify('error', err.message);
                                }
                            },

                            openSubTpModal(mode, idTp, editObj) {
                                if (!CFG.canManageTp) return;
                                document.getElementById('subTpMode').value = mode;
                                document.getElementById('subTpParentId').value = String(idTp);
                                document.getElementById('subTpId').value = editObj ? String(editObj.id) : '0';

                                const isItp = mode === 'itp';
                                document.getElementById('subTpModalTitle').textContent = (editObj ? 'Edit ' : 'Tambah ') + (isItp ? 'Indikator Ketercapaian (ITP)' : 'Alur Tujuan Pembelajaran (ATP)');
                                document.getElementById('subTpTextLabel').innerHTML = (isItp ? 'Uraian Indikator (ITP)' : 'Uraian Alur (ATP)') + ' <span class="req">*</span>';
                                document.getElementById('subTpKodeWrap').style.display = isItp ? 'flex' : 'none';
                                document.getElementById('subTpDescWrap').style.display = isItp ? 'flex' : 'none';

                                document.getElementById('subTpKode').value = editObj ? (editObj.kode_itp || '') : '';
                                document.getElementById('subTpUrutan').value = editObj ? (editObj.urutan || 1) : 1;
                                document.getElementById('subTpText').value = editObj ? (isItp ? editObj.itp : editObj.atp) : '';
                                document.getElementById('subTpDesc').value = editObj ? (editObj.deskripsi_ketercapaian || '') : '';
                                openIlmunaModal('modalSubTpForm');
                            },

                            editSubTp(mode, idTp, subId) {
                                const tpRow = this.state.tpList.find(function (t) { return Number(t.id) === Number(idTp); });
                                if (!tpRow) return;
                                const arr = mode === 'itp' ? (tpRow.itp_list || []) : (tpRow.atp_list || []);
                                const found = arr.find(function (x) { return Number(x.id) === Number(subId); });
                                if (found) this.openSubTpModal(mode, idTp, found);
                            },

        async submitSubTp(ev) {
                                ev.preventDefault();
                                const mode = document.getElementById('subTpMode').value;
                                const isItp = mode === 'itp';
                                try {
                                    const payload = isItp ? {
                                        id: parseInt(document.getElementById('subTpId').value, 10) || 0,
                                        id_tp: parseInt(document.getElementById('subTpParentId').value, 10),
                                        kode_itp: document.getElementById('subTpKode').value.trim(),
                                        urutan: parseInt(document.getElementById('subTpUrutan').value, 10) || 1,
                                        itp: document.getElementById('subTpText').value.trim(),
                                        deskripsi_ketercapaian: document.getElementById('subTpDesc').value.trim()
                                    } : {
                                        id: parseInt(document.getElementById('subTpId').value, 10) || 0,
                                        id_tp: parseInt(document.getElementById('subTpParentId').value, 10),
                                        urutan: parseInt(document.getElementById('subTpUrutan').value, 10) || 1,
                                        atp: document.getElementById('subTpText').value.trim()
                                    };
                                    const res = await apiPost(isItp ? 'save_itp' : 'save_atp', payload);
                                    notify('success', res.message);
                                    closeIlmunaModal('modalSubTpForm');
                                    await this.loadTpTab();
                                } catch (err) {
                                    notify('error', err.message);
                                }
                            },

        async deleteSubTp(mode, subId) {
                                const ok = await confirmAction({
                                    title: 'Hapus ' + mode.toUpperCase(),
                                    message: 'Yakin ingin menghapus item ' + mode.toUpperCase() + ' ini?',
                                    confirmText: 'Ya, Hapus',
                                    danger: true
                                });
                                if (!ok) return;
                                try {
                                    const res = await apiPost(mode === 'itp' ? 'delete_itp' : 'delete_atp', { id: subId });
                                    notify('success', res.message);
                                    await this.loadTpTab();
                                } catch (err) {
                                    notify('error', err.message);
                                }
                            },

                            /* ======================================================================
                             * DIRECT BLOB PDF DOWNLOAD (TANPA DIALOG WINDOW.PRINT / TANPA TAB BARU)
                             * ====================================================================== */
                            loadHtml2PdfLib() {
                                if (typeof window.html2pdf === 'function') {
                                    return Promise.resolve(window.html2pdf);
                                }
                                if (this._html2pdfPromise) return this._html2pdfPromise;
                                const src = CFG.html2pdfUrl || ((CFG.baseUrl || '') + '/assets/js/html2pdf.bundle.min.js');
                                this._html2pdfPromise = new Promise(function (resolve, reject) {
                                    const s = document.createElement('script');
                                    s.src = src;
                                    s.async = true;
                                    s.onload = function () {
                                        if (typeof window.html2pdf === 'function') resolve(window.html2pdf);
                                        else reject(new Error('Library generator PDF (html2pdf) gagal dimuat.'));
                                    };
                                    s.onerror = function () {
                                        reject(new Error('Gagal memuat berkas html2pdf.bundle.min.js.'));
                                    };
                                    document.head.appendChild(s);
                                });
                                return this._html2pdfPromise;
                            },

                            triggerBlobDownload(blob, filename) {
                                const safeName = (filename && /\.pdf$/i.test(filename)) ? filename : ((filename || 'Modul_Ajar') + '.pdf');
                                const blobUrl = URL.createObjectURL(blob);
                                const a = document.createElement('a');
                                a.href = blobUrl;
                                a.download = safeName;
                                a.style.display = 'none';
                                document.body.appendChild(a);
                                a.click();
                                setTimeout(function () {
                                    if (a.parentNode) a.parentNode.removeChild(a);
                                    URL.revokeObjectURL(blobUrl);
                                }, 4000);
                            },

                            scopePdfCss(rawCss, scopeClass) {
                                const cleaned = String(rawCss || '').replace(/@page\s*\{[^}]*\}/gi, '');
                                return cleaned.replace(/([^{}]+)\{([^{}]*)\}/g, function (_, selectorStr, body) {
                                    const trimSel = selectorStr.trim();
                                    if (!trimSel || trimSel.charAt(0) === '@') return '';
                                    const scoped = trimSel.split(',').map(function (part) {
                                        const p = part.trim();
                                        if (!p) return '';
                                        if (p === 'body' || p === 'html') return '.' + scopeClass;
                                        if (p === '*') return '.' + scopeClass + ' *';
                                        return '.' + scopeClass + ' ' + p;
                                    }).filter(Boolean).join(', ');
                                    return scoped + ' {' + body + '}';
                                });
                            },

        async renderHtmlToPdfBlob(htmlStr, filename, orientation) {
                                const pdfOrient = (orientation === 'landscape') ? 'landscape' : 'portrait';
                                const pdfMargin = (pdfOrient === 'landscape') ? [10, 11, 11, 11] : [14, 15, 15, 15];
                                const html2pdfFn = await this.loadHtml2PdfLib();
                                const doc = new DOMParser().parseFromString(String(htmlStr || ''), 'text/html');
                                const styleTags = Array.from(doc.querySelectorAll('style')).map(function (st) { return st.textContent || ''; }).join('\n');
                                const sheetSrc = doc.querySelector('.sheet') || doc.body;
                                const scopeClass = 'ma-pdf-root';

                                // Penting: <style> HARUS berada DI DALAM elemen yang diserahkan ke html2pdf().from(rootEl)
                                // karena html2pdf.js mengkloning rootEl ke .html2pdf__container sendiri!
                                const rootEl = document.createElement('div');
                                rootEl.className = scopeClass;
                                rootEl.style.cssText = 'width:100%;max-width:100%;background:#FFFFFF;color:#0F172A;font-family:"Segoe UI",Tahoma,Arial,Helvetica,sans-serif;font-size:9.8pt;line-height:1.52;margin:0;padding:0;box-sizing:border-box;';

                                const scopedStyle = document.createElement('style');
                                scopedStyle.textContent = this.scopePdfCss(styleTags, scopeClass);
                                rootEl.appendChild(scopedStyle);

                                const sheetWrap = document.createElement('div');
                                sheetWrap.className = 'sheet';
                                sheetWrap.style.cssText = 'width:100%;background:#FFFFFF;padding:0;margin:0;box-sizing:border-box;';
                                sheetWrap.innerHTML = sheetSrc ? sheetSrc.innerHTML : '';
                                rootEl.appendChild(sheetWrap);

                                // Biarkan html2pdf.js mengatur lebar & posisi .html2pdf__container persis sesuai margin A4 (zero crop!)
                                const pdfBlob = await html2pdfFn()
                                    .set({
                                        margin: pdfMargin,
                                        filename: filename,
                                        image: { type: 'jpeg', quality: 0.96 },
                                        html2canvas: {
                                            scale: 2,
                                            useCORS: true,
                                            allowTaint: true,
                                            logging: false,
                                            backgroundColor: '#FFFFFF',
                                            scrollX: 0,
                                            scrollY: 0
                                        },
                                        jsPDF: { unit: 'mm', format: 'a4', orientation: pdfOrient, compress: true },
                                        pagebreak: { mode: ['css', 'legacy'] }
                                    })
                                    .from(rootEl)
                                    .outputPdf('blob');

                                return pdfBlob;
                            },

        async downloadPdfBlob(mode, id, btnEl) {
                                const action = (mode === 'laporan') ? 'download_laporan_pdf' : 'download_modul_pdf';
                                const defaultName = ((mode === 'laporan') ? 'Laporan_Keterlaksanaan_' : 'Modul_Ajar_') + id + '.pdf';
                                const url = CFG.endpoint + '?action=' + action + '&id=' + encodeURIComponent(id) + '&format=blob';

                                const origHtml = btnEl ? btnEl.innerHTML : '';
                                if (btnEl) {
                                    btnEl.disabled = true;
                                    btnEl.innerHTML = '<iconify-icon icon="solar:refresh-bold"></iconify-icon> Menyiapkan PDF...';
                                }

                                try {
                                    const res = await fetch(url, {
                                        credentials: 'same-origin',
                                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                                    });
                                    if (!res.ok) {
                                        throw new Error('Gagal mengunduh dokumen PDF (HTTP ' + res.status + ').');
                                    }
                                    const ctype = (res.headers.get('Content-Type') || '').toLowerCase();

                                    // Jalur 1: Server langsung mengembalikan binary PDF (Headless Chrome/Edge tersedia)
                                    if (ctype.indexOf('application/pdf') !== -1) {
                                        const disp = res.headers.get('Content-Disposition') || '';
                                        const mName = disp.match(/filename\*?=(?:UTF-8''|")?([^";\r\n"]+)/i);
                                        const fileName = mName ? decodeURIComponent(mName[1].trim()) : defaultName;
                                        const blob = await res.blob();
                                        this.triggerBlobDownload(blob, fileName);
                                        notify('success', 'PDF berhasil diunduh: ' + fileName);
                                        return;
                                    }

                                    // Jalur 2: Shared Hosting tanpa Headless Chrome -> Konversi HTML resmi ke PDF Blob di browser (TANPA window.print!)
                                    if (ctype.indexOf('application/json') !== -1) {
                                        const data = await res.json();
                                        if (data && data.status === 'client_pdf' && data.html) {
                                            if (data.headless_error) {
                                                console.info('[ModulAjar PDF] Menggunakan fallback client PDF:', data.headless_error);
                                            }
                                            const fileName = data.filename || defaultName;
                                            const pdfBlob = await this.renderHtmlToPdfBlob(data.html, fileName);
                                            this.triggerBlobDownload(pdfBlob, fileName);
                                            notify('success', 'PDF berhasil diunduh: ' + fileName);
                                            return;
                                        }
                                        throw new Error((data && data.message) || 'Gagal menyiapkan dokumen PDF.');
                                    }

                                    throw new Error('Respons server bukan PDF yang valid. Pastikan sesi login masih aktif.');
                                } catch (err) {
                                    notify('error', (err && err.message) ? err.message : 'Gagal mengunduh PDF Modul Ajar.');
                                } finally {
                                    if (btnEl) {
                                        btnEl.disabled = false;
                                        btnEl.innerHTML = origHtml;
                                    }
                                }
                            },

        async downloadBabPdfBlob(idKmp, babKey, btnEl) {
                                const defaultName = 'Modul_Ajar_Per_Bab_' + idKmp + '.pdf';
                                const url = CFG.endpoint + '?action=download_bab_pdf&id_kmp=' + encodeURIComponent(idKmp) + '&bab_key=' + encodeURIComponent(babKey || '') + '&format=blob';

                                const origHtml = btnEl ? btnEl.innerHTML : '';
                                if (btnEl) {
                                    btnEl.disabled = true;
                                    btnEl.innerHTML = '<iconify-icon icon="solar:refresh-bold"></iconify-icon> Menyiapkan PDF Bab...';
                                }

                                try {
                                    const res = await fetch(url, {
                                        credentials: 'same-origin',
                                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                                    });
                                    if (!res.ok) {
                                        throw new Error('Gagal mengunduh PDF Per Bab (HTTP ' + res.status + ').');
                                    }
                                    const ctype = (res.headers.get('Content-Type') || '').toLowerCase();

                                    if (ctype.indexOf('application/pdf') !== -1) {
                                        const disp = res.headers.get('Content-Disposition') || '';
                                        const mName = disp.match(/filename\*?=(?:UTF-8''|")?([^";\r\n"]+)/i);
                                        const fileName = mName ? decodeURIComponent(mName[1].trim()) : defaultName;
                                        const blob = await res.blob();
                                        this.triggerBlobDownload(blob, fileName);
                                        notify('success', 'PDF Modul Per Bab berhasil diunduh: ' + fileName);
                                        return;
                                    }

                                    if (ctype.indexOf('application/json') !== -1) {
                                        const data = await res.json();
                                        if (data && data.status === 'client_pdf' && data.html) {
                                            const fileName = data.filename || defaultName;
                                            const pdfBlob = await this.renderHtmlToPdfBlob(data.html, fileName);
                                            this.triggerBlobDownload(pdfBlob, fileName);
                                            notify('success', 'PDF Modul Per Bab berhasil diunduh: ' + fileName);
                                            return;
                                        }
                                        throw new Error((data && data.message) || 'Gagal menyiapkan PDF Modul Per Bab.');
                                    }

                                    throw new Error('Respons server bukan PDF yang valid. Pastikan sesi login masih aktif.');
                                } catch (err) {
                                    notify('error', (err && err.message) ? err.message : 'Gagal mengunduh PDF Modul Per Bab.');
                                } finally {
                                    if (btnEl) {
                                        btnEl.disabled = false;
                                        btnEl.innerHTML = origHtml;
                                    }
                                }
                            },

        async downloadAtpPdfBlob(idKmpParam, btnEl) {
                                let targetKmp = Number(idKmpParam || 0);
                                if (!targetKmp) {
                                    const tpKmpSel = document.getElementById('tpKmpFilter');
                                    if (tpKmpSel && Number(tpKmpSel.value) > 0) targetKmp = Number(tpKmpSel.value);
                                }
                                if (!targetKmp && this.state.activeKmpId > 0) targetKmp = Number(this.state.activeKmpId);
                                if (!targetKmp && this.state.kmpList && this.state.kmpList.length) {
                                    targetKmp = Number(this.state.kmpList[0].id_kmp || 0);
                                }
                                if (!targetKmp) {
                                    notify('warning', 'Pilih Kelas & Mata Pelajaran terlebih dahulu untuk mengunduh ATP.');
                                    return;
                                }

                                const defaultName = 'ATP_Kurikulum_Merdeka_' + targetKmp + '.pdf';
                                const url = CFG.endpoint + '?action=download_atp_pdf&id_kmp=' + encodeURIComponent(targetKmp) + '&format=blob';

                                const origHtml = btnEl ? btnEl.innerHTML : '';
                                if (btnEl) {
                                    btnEl.disabled = true;
                                    btnEl.innerHTML = '<iconify-icon icon="solar:refresh-bold"></iconify-icon> Menyiapkan ATP PDF...';
                                }

                                try {
                                    const res = await fetch(url, {
                                        credentials: 'same-origin',
                                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                                    });
                                    if (!res.ok) {
                                        throw new Error('Gagal mengunduh dokumen ATP PDF (HTTP ' + res.status + ').');
                                    }
                                    const ctype = (res.headers.get('Content-Type') || '').toLowerCase();

                                    if (ctype.indexOf('application/pdf') !== -1) {
                                        const disp = res.headers.get('Content-Disposition') || '';
                                        const mName = disp.match(/filename\*?=(?:UTF-8''|")?([^";\r\n"]+)/i);
                                        const fileName = mName ? decodeURIComponent(mName[1].trim()) : defaultName;
                                        const blob = await res.blob();
                                        this.triggerBlobDownload(blob, fileName);
                                        notify('success', 'Dokumen ATP PDF berhasil diunduh: ' + fileName);
                                        return;
                                    }

                                    if (ctype.indexOf('application/json') !== -1) {
                                        const data = await res.json();
                                        if (data && data.status === 'client_pdf' && data.html) {
                                            const fileName = data.filename || defaultName;
                                            const pdfBlob = await this.renderHtmlToPdfBlob(data.html, fileName, data.orientation || 'landscape');
                                            this.triggerBlobDownload(pdfBlob, fileName);
                                            notify('success', 'Dokumen ATP PDF berhasil diunduh: ' + fileName);
                                            return;
                                        }
                                        throw new Error((data && data.message) || 'Gagal menyiapkan dokumen ATP PDF.');
                                    }

                                    throw new Error('Respons server bukan PDF yang valid. Pastikan sesi login masih aktif.');
                                } catch (err) {
                                    notify('error', (err && err.message) ? err.message : 'Gagal mengunduh dokumen ATP PDF.');
                                } finally {
                                    if (btnEl) {
                                        btnEl.disabled = false;
                                        btnEl.innerHTML = origHtml;
                                    }
                                }
                            },

        async openAtpSettingsModal(idKmpParam) {
                                if (!CFG.canManageTp) return;
                                let targetKmp = Number(idKmpParam || 0);
                                if (!targetKmp) {
                                    const tpKmpSel = document.getElementById('tpKmpFilter');
                                    if (tpKmpSel && Number(tpKmpSel.value) > 0) targetKmp = Number(tpKmpSel.value);
                                }
                                if (!targetKmp && this.state.activeKmpId > 0) targetKmp = Number(this.state.activeKmpId);
                                if (!targetKmp && this.state.kmpList && this.state.kmpList.length) {
                                    targetKmp = Number(this.state.kmpList[0].id_kmp || 0);
                                }
                                if (!targetKmp) {
                                    notify('warning', 'Belum ada Kelas & Mata Pelajaran yang tersedia.');
                                    return;
                                }

                                const kmpSel = document.getElementById('atpSetKmpSelect');
                                if (kmpSel) {
                                    kmpSel.innerHTML = (this.state.kmpList || []).map(function (k) {
                                        return '<option value="' + k.id_kmp + '">' + esc(k.nama_mata_pelajaran) + ' — ' + esc(k.nama_kelas) + ' (' + esc(k.fase || '') + ')</option>';
                                    }).join('');
                                    kmpSel.value = String(targetKmp);
                                }

                                openIlmunaModal('modalAtpSettings');
                                await this.loadAtpSettingsForKmp(targetKmp);
                            },

        async loadAtpSettingsForKmp(idKmp) {
                                const kmpNum = Number(idKmp || 0);
                                if (!kmpNum) return;
                                const babsBox = document.getElementById('atpSetBabsContainer');
                                if (babsBox) babsBox.innerHTML = '<div class="ma-selected-empty">Memuat pengaturan ATP...</div>';

                                try {
                                    const res = await apiGet('get_atp_settings', { id_kmp: kmpNum });
                                    const d = res.data || {};
                                    const s = d.settings || {};
                                    const kmp = d.kmp_info || {};
                                    document.getElementById('atpSetKmpId').value = String(kmpNum);
                                    document.getElementById('atpSetTahun').value = s.tahun_penyusunan || this.state.defaultTahun || '2026/2027';
                                    document.getElementById('atpSetJenjang').value = s.jenjang_sekolah || '';
                                    document.getElementById('atpSetNomorCp').value = s.nomor_cp || 'Nomor : 32 Tahun 2024';
                                    document.getElementById('atpSetJpPekan').value = s.jp_per_pekan || 3;
                                    document.getElementById('atpSetCpUmum').value = s.cp_umum_fase || '';
                                    const sub = document.getElementById('atpSetSubtitle');
                                    if (sub) {
                                        sub.textContent = (kmp.nama_mata_pelajaran || '') + ' • ' + (kmp.nama_kelas || '') + ' (' + (kmp.fase || '') + ') — Terpisah dari Modul Ajar';
                                    }
                                    this.renderAtpSettingsBabs(d.babs || []);
                                } catch (err) {
                                    notify('error', err.message || 'Gagal memuat pengaturan ATP.');
                                }
                            },

                            renderAtpSettingsBabs(babs) {
                                const babsBox = document.getElementById('atpSetBabsContainer');
                                if (!babsBox) return;
                                if (!babs.length) {
                                    babsBox.innerHTML = '<div class="ma-selected-empty">Belum ada Bab / Lingkup Materi pada kelas &amp; mapel ini. Buat TP beserta Bab / Lingkup Materi terlebih dahulu.</div>';
                                    return;
                                }
                                babsBox.innerHTML = babs.map(function (b, idx) {
                                    const semVal = (String(b.atp_semester || 'Ganjil').toLowerCase() === 'genap') ? 'Genap' : 'Ganjil';
                                    const p5Val = b.atp_profil_pancasila || 'Religius, Kebhinekaan Global, Bergotong Royong, Mandiri, Bernalar Kritis, Kreatif';
                                    return '<div class="ma-bab-meet-block atp-bab-set-item" data-bab-id="' + b.id + '" style="margin-bottom:14px;">' +
                                        '<div class="ma-bab-meet-banner" style="padding:10px 14px;">' +
                                        '<div>' +
                                        '<div class="ma-bab-meet-banner__title" style="font-size:13.8px;">Bab ' + (idx + 1) + ': ' + esc(b.nama_bab) + '</div>' +
                                        '<div class="ma-bab-meet-banner__meta">' + esc(b.nama_elemen || 'Elemen') + ' &bull; ' + (b.tp_count || 0) + ' TP &bull; Total ' + (b.total_jp || 0) + ' JP</div>' +
                                        '</div>' +
                                        '</div>' +
                                        '<div style="padding:12px 14px;">' +
                                        '<div class="ma-form-grid ma-form-grid--3" style="margin-bottom:10px;">' +
                                        '<div class="ma-field"><label class="ma-label">Urutan Bab</label><input type="number" class="ma-input atp-b-nomor" min="1" value="' + (b.nomor_bab || (idx + 1)) + '"></div>' +
                                        '<div class="ma-field"><label class="ma-label">Semester ATP</label><select class="ma-select atp-b-sem"><option value="Ganjil"' + (semVal === 'Ganjil' ? ' selected' : '') + '>Semester 1 (Ganjil)</option><option value="Genap"' + (semVal === 'Genap' ? ' selected' : '') + '>Semester 2 (Genap)</option></select></div>' +
                                        '<div class="ma-field"><label class="ma-label">Jumlah Pekan (Opsional)</label><input type="number" class="ma-input atp-b-pekan" min="0" placeholder="Otomatis dari JP" value="' + (b.atp_pekan || '') + '"></div>' +
                                        '</div>' +
                                        '<div class="ma-form-grid">' +
                                        '<div class="ma-field"><label class="ma-label">Kata / Frase Kunci (Kolom ATP)</label><input type="text" class="ma-input atp-b-kata" placeholder="Default: Nama Bab" value="' + esc(b.atp_kata_kunci || b.nama_bab || '') + '"></div>' +
                                        '<div class="ma-field"><label class="ma-label">Profil Pelajar Pancasila (Khusus ATP)</label><input type="text" class="ma-input atp-b-p5" value="' + esc(p5Val) + '"></div>' +
                                        '<div class="ma-field"><label class="ma-label">Alur Capaian Pembelajaran Per Tahun (Kosongkan = pakai CP induk)</label><textarea class="ma-textarea atp-b-alur" style="min-height:74px;" placeholder="' + esc((b.cp_default || '').slice(0, 110)) + '">' + esc(b.atp_alur_cp || '') + '</textarea></div>' +
                                        '<div class="ma-field"><label class="ma-label">Glosarium (Khusus ATP)</label><textarea class="ma-textarea atp-b-glos" style="min-height:74px;" placeholder="Istilah penting beserta penjelasannya (1 baris per istilah)...">' + esc(b.atp_glosarium || '') + '</textarea></div>' +
                                        '</div>' +
                                        '</div>' +
                                        '</div>';
                                }).join('');
                            },

        async submitAtpSettings(ev, andDownload) {
                                if (ev && typeof ev.preventDefault === 'function') ev.preventDefault();
                                const kmpId = Number(document.getElementById('atpSetKmpId').value || 0);
                                if (!kmpId) return;

                                const babsPayload = [];
                                document.querySelectorAll('#atpSetBabsContainer .atp-bab-set-item').forEach(function (el) {
                                    const bid = Number(el.getAttribute('data-bab-id') || 0);
                                    if (!bid) return;
                                    babsPayload.push({
                                        id: bid,
                                        nomor_bab: parseInt(el.querySelector('.atp-b-nomor').value, 10) || 1,
                                        atp_semester: el.querySelector('.atp-b-sem').value || 'Ganjil',
                                        atp_pekan: parseInt(el.querySelector('.atp-b-pekan').value, 10) || 0,
                                        atp_kata_kunci: el.querySelector('.atp-b-kata').value.trim(),
                                        atp_profil_pancasila: el.querySelector('.atp-b-p5').value.trim(),
                                        atp_alur_cp: el.querySelector('.atp-b-alur').value.trim(),
                                        atp_glosarium: el.querySelector('.atp-b-glos').value.trim()
                                    });
                                });

                                const btnSave = document.getElementById('btnAtpSetSave');
                                const btnDl = document.getElementById('btnAtpSetSaveDownload');
                                if (btnSave) btnSave.disabled = true;
                                if (btnDl) btnDl.disabled = true;
                                try {
                                    const res = await apiPost('save_atp_settings', {
                                        id_kelas_mata_pelajaran: kmpId,
                                        tahun_penyusunan: document.getElementById('atpSetTahun').value.trim(),
                                        jenjang_sekolah: document.getElementById('atpSetJenjang').value.trim(),
                                        nomor_cp: document.getElementById('atpSetNomorCp').value.trim(),
                                        jp_per_pekan: parseInt(document.getElementById('atpSetJpPekan').value, 10) || 3,
                                        cp_umum_fase: document.getElementById('atpSetCpUmum').value.trim(),
                                        babs: babsPayload
                                    });
                                    notify('success', res.message || 'Pengaturan ATP berhasil disimpan.');
                                    if (andDownload) {
                                        closeIlmunaModal('modalAtpSettings');
                                        await this.downloadAtpPdfBlob(kmpId, null);
                                    } else {
                                        closeIlmunaModal('modalAtpSettings');
                                    }
                                } catch (err) {
                                    notify('error', err.message || 'Gagal menyimpan pengaturan ATP.');
                                } finally {
                                    if (btnSave) btnSave.disabled = false;
                                    if (btnDl) btnDl.disabled = false;
                                }
                            },

                            /* ======================================================================
                             * TEXT POPUP EDITOR
                             * ====================================================================== */
                            openTextPopup(title, targetInputId, readOnly) {
                                const el = document.getElementById(targetInputId);
                                if (!el) return;
                                this.state.popupTargetId = targetInputId;
                                this.state.popupReadOnly = !!readOnly;
                                document.getElementById('textPopupTitle').textContent = title || 'Editor Teks';
                                const area = document.getElementById('textPopupArea');
                                area.value = el.value || '';
                                area.readOnly = !!readOnly;
                                document.getElementById('textPopupSaveBtn').style.display = readOnly ? 'none' : 'inline-flex';
                                openIlmunaModal('modalTextPopup');
                            },

                            saveTextPopup() {
                                if (this.state.popupTargetId && !this.state.popupReadOnly) {
                                    const target = document.getElementById(this.state.popupTargetId);
                                    if (target) target.value = document.getElementById('textPopupArea').value;
                                }
                                closeIlmunaModal('modalTextPopup');
                            }
                        };

                        window.MA = MA;

                        if (document.readyState === 'loading') {
                            document.addEventListener('DOMContentLoaded', function () { MA.init(); });
                        } else {
                            MA.init();
                        }
                    }) ();
