/**
 * ==============================================================================
 * ILMUNA LEARN — ADMIN KUESIONER, ANGKET & SURVEI (ZERO-RELOAD SPA ENGINE)
 * ==============================================================================
 * Standar README.md:
 * - 100% window.Ilmuna (tanpa alert()/confirm()/prompt() bawaan browser)
 * - Zero window.location.reload() (Mutasi DOM & AJAX mulus)
 * - 5 Tab Terintegrasi: Master, Butir & Template, Akses Exam Per Kelas,
 *   Rekap & Analisis Psikometrik, Panduan 19 Skala & Skor.
 * ==============================================================================
 */
document.addEventListener('DOMContentLoaded', function () {
    const app = document.getElementById('kuesionerApp');
    if (!app) return;

    const API_URL = window.location.pathname || app.dataset.api;
    const TPL_URL = window.location.pathname
        ? window.location.pathname.replace(/\/kuesioner(\.php)?\/?$/i, '/kuesioner-templates')
        : app.dataset.tpl;
    const BASE_URL = app.dataset.base;
    const STREAM_URL = app.dataset.stream || (BASE_URL ? `${BASE_URL}/api/kuesioner-access-stream.php` : '/api/kuesioner-access-stream.php');
    const SCALES = window.ILMUNA_KUESIONER_SCALES || {};

    let state = {
        activeTab: app.dataset.initialTab || 'master',
        analyticsView: 'single',
        masterList: [],
        allInstruments: [],
        masterFilter: { jenis: 'all', kelas_id: 0, kuesioner_id: 0, status: 'all', search: '' },
        selectedKuesionerId: 0,
        currentItems: [],
    };

    const accessState = {
        status: 'all',
        jenis: 'all',
        kelas_id: 0,
        kuesioner_id: 0,
        search: '',
        page: 1,
        per_page: 20,
        total: 0,
        pages: 1,
        has_more: false,
        isFetching: false,
        initialized: false,
        loadedRows: [],
        rowMap: new Map(),
        selectedRows: new Set(),
        abortCtrl: null,
        localTimerHandle: null,
        liveWatermark: '',
        eventSource: null,
        reconnectTimer: null,
        streamConnected: false,
    };

    const esc = (s) => {
        if (window.Ilmuna && typeof Ilmuna.escape === 'function') return Ilmuna.escape(String(s ?? ''));
        return String(s ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    };

    async function apiFetch(params, isPost = true, signal = null) {
        const fd = params instanceof FormData ? params : (() => {
            const f = new FormData();
            Object.entries(params || {}).forEach(([k, v]) => {
                if (Array.isArray(v)) v.forEach(item => f.append(k + '[]', item));
                else if (v !== undefined && v !== null) f.append(k, v);
            });
            return f;
        })();

        const fetchOpts = {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        };
        if (signal) fetchOpts.signal = signal;

        const resp = await fetch(API_URL, fetchOpts);

        const raw = await resp.text();
        let parsed = null;
        try {
            parsed = JSON.parse(raw);
        } catch (_) {
            const start = raw.indexOf('{');
            const end = raw.lastIndexOf('}');
            if (start !== -1 && end > start) {
                try { parsed = JSON.parse(raw.slice(start, end + 1)); } catch (__) { }
            }
        }

        if (parsed && typeof parsed === 'object') {
            return parsed;
        }
        const preview = raw.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140);
        throw new Error(`HTTP ${resp.status}: Respons server bukan JSON valid${preview ? ' (' + preview + ')' : ''}.`);
    }

    /**
     * Unduh file Excel (.xlsx) / Word (.docx) secara mulus via AJAX POST Blob pada endpoint aktif
     * tanpa navigasi halaman (zero reload, tidak pernah mereset tab aktif / tersela halaman proteksi).
     */
    async function downloadKuesionerBlob(params, fallbackFilename, triggerBtn = null) {
        const prevDisabled = triggerBtn ? triggerBtn.disabled : false;
        if (triggerBtn) triggerBtn.disabled = true;
        Ilmuna.toast('info', 'Menyiapkan Berkas', 'Sedang memproses unduhan di latar belakang...');

        const fd = new FormData();
        Object.entries(params || {}).forEach(([k, v]) => {
            if (v !== undefined && v !== null) fd.append(k, String(v));
        });

        try {
            const resp = await fetch(API_URL, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/octet-stream, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/json',
                },
            });

            const ct = (resp.headers.get('content-type') || '').toLowerCase();
            if (ct.includes('application/json')) {
                const errJson = await resp.json().catch(() => null);
                throw new Error((errJson && errJson.message) || 'Gagal membuat berkas unduhan.');
            }
            if (ct.includes('text/html')) {
                throw new Error('Server mengembalikan halaman verifikasi/sesi. Silakan coba klik ulang tombol unduh.');
            }
            if (!resp.ok) {
                throw new Error(`Gagal mengunduh berkas (HTTP ${resp.status}).`);
            }

            let filename = fallbackFilename || 'Ilmuna_Kuesioner.xlsx';
            const xName = resp.headers.get('X-Download-Filename');
            const cd = resp.headers.get('Content-Disposition') || '';
            if (xName && xName.trim()) {
                filename = xName.trim();
            } else {
                const match = cd.match(/filename\*?=(?:UTF-8'')?"?([^";\r\n]+)"?/i);
                if (match && match[1]) filename = decodeURIComponent(match[1].trim());
            }

            const blob = await resp.blob();
            if (!blob || blob.size === 0) {
                throw new Error('Berkas hasil ekspor kosong.');
            }
            const blobUrl = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.style.display = 'none';
            a.href = blobUrl;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(() => { try { window.URL.revokeObjectURL(blobUrl); } catch (_) { } }, 3000);
            Ilmuna.toast('success', 'Berhasil Diunduh', `Berkas "${filename}" berhasil diunduh.`);
        } catch (err) {
            Ilmuna.toast('error', 'Gagal Mengunduh', (err && err.message) ? err.message : 'Terjadi kendala saat mengekspor berkas.');
        } finally {
            if (triggerBtn) triggerBtn.disabled = prevDisabled;
        }
    }

    // Intercept seluruh tautan unduh template kuesioner-templates agar tidak melakukan GET navigation
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[href*="kuesioner-templates"]');
        if (!link) return;
        const href = link.getAttribute('href') || '';
        const qIdx = href.indexOf('?');
        if (qIdx === -1) return;
        e.preventDefault();
        const usp = new URLSearchParams(href.slice(qIdx + 1));
        const params = {};
        usp.forEach((v, k) => { params[k] = v; });
        const act = params.action || '';
        if (!act) return;
        const ext = act.includes('docx') ? '.docx' : '.xlsx';
        downloadKuesionerBlob(params, `Kuesioner_${act}${ext}`);
    });

    function openModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.add('is-open');
    }
    function closeModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.remove('is-open');
    }
    document.querySelectorAll('[data-close-modal]').forEach(btn => {
        btn.addEventListener('click', () => closeModal(btn.dataset.closeModal));
    });
    document.querySelectorAll('.ilm-modal-backdrop').forEach(bg => {
        bg.addEventListener('click', (e) => {
            if (e.target === bg) bg.classList.remove('is-open');
        });
    });

    // Dropdown Menus
    function bindDropdown(btnId, menuId) {
        const btn = document.getElementById(btnId);
        const menu = document.getElementById(menuId);
        if (!btn || !menu) return;
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            document.querySelectorAll('.ilmuna-nav-dropdown.is-open').forEach(d => { if (d !== menu) d.classList.remove('is-open'); });
            menu.classList.toggle('is-open');
        });
    }
    bindDropdown('btnPresetMenu', 'presetDropdown');
    bindDropdown('btnMasterTplMenu', 'masterTplDropdown');
    bindDropdown('btnItemTplMenu', 'itemTplDropdown');
    bindDropdown('btnToggleAccessMenu', 'accessQuickDropdown');
    document.addEventListener('click', () => {
        document.querySelectorAll('.ilmuna-nav-dropdown.is-open').forEach(d => d.classList.remove('is-open'));
    });

    // Access Modals (.ilmuna-assess-modal) Open/Close Helpers
    function openAccessModal(id) {
        const m = document.getElementById(id);
        if (m) {
            m.classList.add('is-open');
            document.body.classList.add('ilmuna-modal-open');
        }
    }
    function closeAccessModal(id) {
        const m = document.getElementById(id);
        if (m) {
            m.classList.remove('is-open');
            if (!document.querySelector('.ilmuna-assess-modal.is-open, .ilmuna-access-modal.is-open')) {
                document.body.classList.remove('ilmuna-modal-open');
            }
        }
    }
    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-close-access-modal]');
        if (trigger) {
            e.preventDefault();
            const targetId = trigger.getAttribute('data-close-access-modal');
            if (targetId === 'modalKueBulkSendKartu' && typeof kueBulkSendState !== 'undefined' && kueBulkSendState.isRunning) {
                Ilmuna.toast('warning', 'Proses Berjalan', 'Klik "Hentikan" terlebih dahulu sebelum menutup jendela pengiriman.');
                return;
            }
            closeAccessModal(targetId);
            return;
        }
        if (e.target && e.target.classList && e.target.classList.contains('ilmuna-assess-modal') && e.target.classList.contains('is-open')) {
            if (e.target.id === 'modalKueBulkSendKartu' && typeof kueBulkSendState !== 'undefined' && kueBulkSendState.isRunning) {
                return;
            }
            closeAccessModal(e.target.id);
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const openModals = Array.from(document.querySelectorAll('.ilmuna-assess-modal.is-open'));
        const top = openModals[openModals.length - 1];
        if (!top) return;
        if (top.id === 'modalKueBulkSendKartu' && typeof kueBulkSendState !== 'undefined' && kueBulkSendState.isRunning) {
            return;
        }
        closeAccessModal(top.id);
    });

    // =========================================================================
    // TAB SWITCHER
    // =========================================================================
    function switchTab(tabName) {
        state.activeTab = tabName;
        document.querySelectorAll('#kueMainTabs .curriculum-tab-btn').forEach(b => {
            b.classList.toggle('is-active', b.dataset.tab === tabName);
        });
        document.querySelectorAll('.kue-tab-pane').forEach(p => {
            p.classList.toggle('is-active', p.id === `pane-${tabName}`);
        });

        if (tabName !== 'access' && typeof disconnectAccessStream === 'function') {
            disconnectAccessStream();
        }

        if (tabName === 'master') loadMasterList();
        else if (tabName === 'items') { syncKuesionerSelectors(); loadItemsList(); }
        else if (tabName === 'access') {
            populateAccessInstrumentSelect();
            if (!accessState.initialized) {
                loadAccessList({ reset: true });
            } else if (typeof connectAccessStream === 'function') {
                connectAccessStream();
            }
        }
        else if (tabName === 'analytics') {
            syncKuesionerSelectors();
            if (state.analyticsView === 'ngain') loadNGainAnalytics();
            else loadAnalytics();
        }
    }

    document.querySelectorAll('#kueMainTabs .curriculum-tab-btn').forEach(btn => {
        btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });

    // =========================================================================
    // TAB 1: MASTER KUESIONER, ANGKET & SURVEI
    // =========================================================================
    function formatScaleShortSummary(k) {
        const scList = k.scales || [];
        if (scList.length <= 1) return k.skala_nama || 'Likert 5';
        const firstLabel = scList[0].name || scList[0].short_name || k.skala_nama || 'Likert 5';
        return `${firstLabel} +${scList.length - 1} skala`;
    }

    function populatePretestDropdown(excludeId = 0, selectedId = 0) {
        const sel = document.getElementById('kuePretestSelect');
        if (!sel) return;
        const source = state.allInstruments.length ? state.allInstruments : state.masterList;
        const candidates = source.filter(k => parseInt(k.id, 10) !== parseInt(excludeId, 10));
        sel.innerHTML = '<option value="0">-- Pilih Instrumen Pre-Test Pasangan (Opsional) --</option>' +
            candidates.map(k => {
                const tag = k.tahap_pengukuran && k.tahap_pengukuran !== 'Umum / Tunggal' ? `[${esc(k.tahap_pengukuran)}] ` : '';
                return `<option value="${k.id}">${tag}${esc(k.judul)} (S_maks: ${k.skor_maks_efektif ?? 100})</option>`;
            }).join('');
        if (selectedId && candidates.some(k => parseInt(k.id, 10) === parseInt(selectedId, 10))) {
            sel.value = String(selectedId);
        } else {
            sel.value = '0';
        }
    }

    function syncMasterInstrumentFilter() {
        const sel = document.getElementById('masterFilterInstrumen');
        if (!sel) return;
        const source = state.allInstruments.length ? state.allInstruments : state.masterList;
        const kelasFilter = state.masterFilter.kelas_id || 0;
        const jenisFilter = state.masterFilter.jenis || 'all';
        const filtered = source.filter(k => {
            if (kelasFilter && !(k.classes || []).some(c => parseInt(c.id_kelas, 10) === kelasFilter)) return false;
            if (jenisFilter !== 'all' && k.jenis_instrumen !== jenisFilter) return false;
            return true;
        });
        const prevVal = state.masterFilter.kuesioner_id || 0;
        sel.innerHTML = '<option value="0">-- Semua Instrumen (' + filtered.length + ') --</option>' +
            filtered.map(k => `<option value="${k.id}">[${esc(k.jenis_instrumen)}] ${esc(k.judul)} (${esc(k.kode_kuesioner)})</option>`).join('');
        if (prevVal && filtered.some(k => parseInt(k.id, 10) === prevVal)) {
            sel.value = String(prevVal);
        } else {
            sel.value = '0';
            state.masterFilter.kuesioner_id = 0;
        }
    }

    function syncNGainSelectors() {
        const preSel = document.getElementById('ngainSelectPre');
        const postSel = document.getElementById('ngainSelectPost');
        if (!preSel || !postSel) return;
        const kelasFilter = parseInt(document.getElementById('ngainFilterKelas')?.value || '0', 10);
        const prevPre = parseInt(preSel.value || '0', 10);
        const prevPost = parseInt(postSel.value || '0', 10);
        const source = state.allInstruments.length ? state.allInstruments : state.masterList;

        const filtered = source.filter(k => {
            if (!kelasFilter) return true;
            return (k.classes || []).some(c => parseInt(c.id_kelas, 10) === kelasFilter);
        });

        const buildOpts = (placeholder) => `<option value="0">${placeholder}</option>` +
            filtered.map(k => {
                const tahap = k.tahap_pengukuran && k.tahap_pengukuran !== 'Umum / Tunggal' ? `[${esc(k.tahap_pengukuran)}] ` : `[${esc(k.jenis_instrumen)}] `;
                return `<option value="${k.id}">${tahap}${esc(k.judul)} (S_maks: ${k.skor_maks_efektif ?? 100} • ${k.total_selesai} respon)</option>`;
            }).join('');

        preSel.innerHTML = buildOpts('-- Pilih Instrumen Pre-Test --');
        postSel.innerHTML = buildOpts('-- Pilih Instrumen Post-Test --');

        if (prevPre && filtered.some(k => parseInt(k.id, 10) === prevPre)) preSel.value = String(prevPre);
        if (prevPost && filtered.some(k => parseInt(k.id, 10) === prevPost)) postSel.value = String(prevPost);

        // Auto-select pre/post pair if tagged
        if (preSel.value === '0') {
            const autoPre = filtered.find(k => k.tahap_pengukuran === 'Pre-Test / Awal');
            if (autoPre) preSel.value = String(autoPre.id);
        }
        if (postSel.value === '0') {
            const autoPost = filtered.find(k => k.tahap_pengukuran === 'Post-Test / Akhir');
            if (autoPost) {
                postSel.value = String(autoPost.id);
                if (autoPost.id_kuesioner_pretest && filtered.some(k => parseInt(k.id, 10) === parseInt(autoPost.id_kuesioner_pretest, 10))) {
                    preSel.value = String(autoPost.id_kuesioner_pretest);
                }
            }
        }
    }

    function syncKuesionerSelectors() {
        const selects = ['itemsSelectKuesioner', 'anaSelectKuesioner'];
        const filterMap = {
            itemsSelectKuesioner: parseInt(document.getElementById('itemsFilterKelas')?.value || '0', 10),
            anaSelectKuesioner: parseInt(document.getElementById('anaFilterKelas')?.value || '0', 10),
        };

        selects.forEach(selId => {
            const sel = document.getElementById(selId);
            if (!sel) return;
            const prevVal = parseInt(sel.value || state.selectedKuesionerId || '0', 10);
            const kelasFilter = filterMap[selId] || 0;

            const source = state.allInstruments.length ? state.allInstruments : state.masterList;
            const filtered = source.filter(k => {
                if (!kelasFilter) return true;
                return (k.classes || []).some(c => parseInt(c.id_kelas, 10) === kelasFilter);
            });

            sel.innerHTML = '<option value="0">-- Pilih Instrumen Kuesioner / Angket / Survei --</option>' +
                filtered.map(k => `<option value="${k.id}">[${esc(k.jenis_instrumen)}] ${esc(k.judul)} (${esc(formatScaleShortSummary(k))} • ${k.total_item} butir)</option>`).join('');

            if (prevVal && filtered.some(k => parseInt(k.id, 10) === prevVal)) {
                sel.value = String(prevVal);
            } else if (state.selectedKuesionerId && filtered.some(k => parseInt(k.id, 10) === state.selectedKuesionerId)) {
                sel.value = String(state.selectedKuesionerId);
            } else if (filtered.length > 0 && sel.value === '0') {
                sel.value = String(filtered[0].id);
                state.selectedKuesionerId = parseInt(filtered[0].id, 10);
            }
        });

        populateAccessInstrumentSelect();
        syncMasterInstrumentFilter();
        syncNGainSelectors();
    }

    async function loadMasterList() {
        const tbody = document.getElementById('masterTableBody');
        try {
            const res = await apiFetch({
                action: 'list_kuesioner',
                kelas_id: state.masterFilter.kelas_id,
                kuesioner_id: state.masterFilter.kuesioner_id,
                jenis: state.masterFilter.jenis,
                status: state.masterFilter.status,
                search: state.masterFilter.search,
            });
            if (!res.success) {
                Ilmuna.toast('error', 'Gagal Memuat', res.message);
                return;
            }
            const rows = res.data.rows || [];
            const cnt = res.data.counters || {};
            state.masterList = rows;
            state.allInstruments = res.data.all_instruments || rows;

            document.getElementById('cntMaster').textContent = cnt.total_kuesioner ?? rows.length;
            document.getElementById('cntItems').textContent = cnt.total_items ?? 0;
            document.getElementById('cntAccess').textContent = cnt.total_akses ?? 0;
            document.getElementById('cntRespon').textContent = cnt.total_respon ?? 0;
            document.getElementById('masterStatCount').textContent = rows.length;

            if (!rows.length) {
                tbody.innerHTML = `<tr><td colspan="7" class="kue-empty">
                    <iconify-icon icon="solar:clipboard-check-bold-duotone" width="44"></iconify-icon>
                    <div style="font-weight:700; color:#1D3B5E; margin-bottom:4px;">Belum ada instrumen kuesioner / angket / survei</div>
                    <div style="font-size:12.5px;">Klik <strong>Buat Instrumen</strong> atau pilih <strong>Paket Preset 1-Klik</strong> di kanan atas untuk memulai.</div>
                </td></tr>`;
                syncKuesionerSelectors();
                return;
            }

            tbody.innerHTML = rows.map((r, idx) => {
                const jenisBadge = r.jenis_instrumen === 'Survey' ? 'kue-badge--gold' : (r.jenis_instrumen === 'Angket' ? 'kue-badge--purple' : 'kue-badge--teal');
                const statusBadge = r.status === 'Aktif' ? 'kue-badge--emerald' : (r.status === 'Draft' ? 'kue-badge--slate' : 'kue-badge--rose');
                const kelasChips = (r.classes || []).map(c => `<span class="kue-class-chip">${esc(c.nama_kelas)}</span>`).join('') || '<span style="color:#94A3B8;">-</span>';
                const pctPart = r.total_target_siswa > 0 ? Math.round((r.total_selesai / r.total_target_siswa) * 100) : 0;

                const tahapBadge = r.tahap_pengukuran === 'Pre-Test / Awal'
                    ? '<span class="kue-badge kue-badge--navy">Pre-Test</span>'
                    : (r.tahap_pengukuran === 'Post-Test / Akhir' ? '<span class="kue-badge kue-badge--emerald">Post-Test</span>' : '');

                const scalesArr = (r.scales && r.scales.length) ? r.scales : [{ name: r.skala_nama || 'Likert 5', color: r.skala_color || '#0D7A87' }];
                const visibleScales = scalesArr.slice(0, 3);
                const extraScaleCount = scalesArr.length - visibleScales.length;
                const scaleBadgesHtml = visibleScales.map(sc =>
                    `<span class="kue-badge" style="background:${esc(sc.color || '#0D7A87')}1A; color:${esc(sc.color || '#0D7A87')};">${esc(sc.name || sc.short_name || '')}</span>`
                ).join('') + (extraScaleCount > 0 ? `<span class="kue-badge kue-badge--slate" title="${esc(scalesArr.map(s => s.name || s.short_name || '').join(', '))}">+${extraScaleCount} skala</span>` : '');

                const smaksLabel = r.skor_maksimal_ngain !== null && parseFloat(r.skor_maksimal_ngain) > 0
                    ? `S_maks: <strong>${parseFloat(r.skor_maksimal_ngain)}</strong> (Kustom)`
                    : `S_maks: <strong>${r.skor_maks_efektif ?? 100}</strong> (Auto)`;

                return `<tr id="kue-row-${r.id}">
                    <td>${idx + 1}</td>
                    <td>
                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:4px;">
                            <span class="kue-mono">${esc(r.kode_kuesioner)}</span>
                            <span class="kue-badge ${jenisBadge}">${esc(r.jenis_instrumen)}</span>
                            ${tahapBadge}
                            <span class="kue-badge kue-badge--gold">Token: ${esc(r.token_sesi || '-')}</span>
                        </div>
                        <div style="font-weight:700; color:#0F172A; font-size:13.5px;">${esc(r.judul)}</div>
                        <div style="font-size:11.5px; color:#64748B;">${esc(r.tahun_pelajaran)} • Semester ${esc(r.semester)} • Durasi: ${r.durasi_menit > 0 ? r.durasi_menit + ' mnt' : 'Fleksibel'}</div>
                    </td>
                    <td>${kelasChips}</td>
                    <td>
                        <div class="kue-multi-scale-wrap">${scaleBadgesHtml}</div>
                        <div style="font-size:11px; color:#64748B; margin-top:5px;">${smaksLabel} • Wajib APK Exam</div>
                    </td>
                    <td>
                        <div style="font-weight:700; color:#1D3B5E;">${r.total_item} Butir • ${r.total_selesai}/${r.total_target_siswa} Respon</div>
                        <div class="kue-bar-track" style="margin-top:5px; max-width:140px;"><div class="kue-bar-fill" style="width:${pctPart}%; background:#0D7A87;"></div></div>
                    </td>
                    <td><span class="kue-badge ${statusBadge}">${esc(r.status)}</span></td>
                    <td>
                        <div class="kue-action-row">
                            <button type="button" class="kue-icon-btn btn-goto-items" data-id="${r.id}" title="Kelola Butir Pernyataan"><iconify-icon icon="solar:list-check-bold" width="16"></iconify-icon></button>
                            <button type="button" class="kue-icon-btn btn-goto-access" data-id="${r.id}" title="Akses Exam & Tiket Kelas"><iconify-icon icon="solar:key-bold" width="16"></iconify-icon></button>
                            <button type="button" class="kue-icon-btn kue-icon-btn--gold btn-goto-ana" data-id="${r.id}" title="Rekap & Analisis Skor"><iconify-icon icon="solar:chart-square-bold" width="16"></iconify-icon></button>
                            <button type="button" class="kue-icon-btn btn-edit-kue" data-id="${r.id}" title="Edit Instrumen"><iconify-icon icon="solar:pen-bold" width="16"></iconify-icon></button>
                            <button type="button" class="kue-icon-btn kue-icon-btn--danger btn-del-kue" data-id="${r.id}" data-title="${esc(r.judul)}" title="Hapus"><iconify-icon icon="solar:trash-bin-trash-bold" width="16"></iconify-icon></button>
                        </div>
                    </td>
                </tr>`;
            }).join('');

            bindMasterRowActions();
            syncKuesionerSelectors();
        } catch (err) {
            console.error('[Kuesioner] loadMasterList error:', err);
            const msg = (err && err.message) ? err.message : 'Tidak dapat mengambil data kuesioner.';
            if (tbody) {
                tbody.innerHTML = `<tr><td colspan="7" class="kue-empty" style="color:#DC2626;">${esc(msg)}</td></tr>`;
            }
            Ilmuna.toast('error', 'Gagal Memuat Data', msg);
        }
    }

    function bindMasterRowActions() {
        document.querySelectorAll('.btn-goto-items').forEach(b => b.onclick = () => {
            state.selectedKuesionerId = parseInt(b.dataset.id, 10);
            switchTab('items');
        });
        document.querySelectorAll('.btn-goto-access').forEach(b => b.onclick = () => {
            const targetId = parseInt(b.dataset.id, 10) || 0;
            state.selectedKuesionerId = targetId;
            accessState.status = 'all';
            accessState.jenis = 'all';
            accessState.kelas_id = 0;
            accessState.search = '';
            accessState.kuesioner_id = targetId;
            accessState.initialized = false;
            const searchEl = document.getElementById('accessSearch');
            if (searchEl) searchEl.value = '';
            const jenisEl = document.getElementById('accessFilterJenis');
            if (jenisEl) jenisEl.value = 'all';
            const kelasEl = document.getElementById('accessFilterKelas');
            if (kelasEl) kelasEl.value = '0';
            document.querySelectorAll('#accessStatusPills .ilmuna-pill-btn').forEach(p => p.classList.remove('is-active'));
            document.querySelector('#accessStatusPills [data-status="all"]')?.classList.add('is-active');
            switchTab('access');
        });
        document.querySelectorAll('.btn-goto-ana').forEach(b => b.onclick = () => {
            state.selectedKuesionerId = parseInt(b.dataset.id, 10);
            switchTab('analytics');
        });
        document.querySelectorAll('.btn-edit-kue').forEach(b => b.onclick = () => openEditKuesioner(parseInt(b.dataset.id, 10)));
        document.querySelectorAll('.btn-del-kue').forEach(b => b.onclick = async () => {
            const id = parseInt(b.dataset.id, 10);
            const ok = await Ilmuna.confirm('error', 'Hapus Instrumen?', `Hapus "${b.dataset.title}" beserta seluruh butir dan respon siswa?`);
            if (!ok) return;
            const res = await apiFetch({ action: 'delete_kuesioner', id }, true);
            if (res.success) {
                if (accessState.kuesioner_id === id) accessState.kuesioner_id = 0;
                accessState.initialized = false;
                const row = document.getElementById(`kue-row-${id}`);
                if (row) { row.classList.add('row-smooth-out'); setTimeout(() => loadMasterList(), 260); }
                Ilmuna.toast('success', 'Terhapus', res.message);
            } else {
                Ilmuna.toast('error', 'Gagal', res.message);
            }
        });
    }

    // Master Filter Listeners
    document.querySelectorAll('#masterJenisPills .ilmuna-pill-btn').forEach(p => {
        p.addEventListener('click', () => {
            document.querySelectorAll('#masterJenisPills .ilmuna-pill-btn').forEach(x => x.classList.remove('is-active'));
            p.classList.add('is-active');
            state.masterFilter.jenis = p.dataset.jenis;
            loadMasterList();
        });
    });
    let searchTimer = null;
    document.getElementById('masterSearch')?.addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { state.masterFilter.search = e.target.value.trim(); loadMasterList(); }, 220);
    });
    document.getElementById('masterFilterKelas')?.addEventListener('change', (e) => {
        state.masterFilter.kelas_id = parseInt(e.target.value, 10) || 0;
        state.masterFilter.kuesioner_id = 0;
        loadMasterList();
    });
    document.getElementById('masterFilterInstrumen')?.addEventListener('change', (e) => {
        state.masterFilter.kuesioner_id = parseInt(e.target.value, 10) || 0;
        loadMasterList();
    });
    document.getElementById('masterFilterStatus')?.addEventListener('change', (e) => { state.masterFilter.status = e.target.value; loadMasterList(); });

    // Multi-Scale Checklist Helpers in Modal 1
    function syncScaleChecklistUI() {
        const items = document.querySelectorAll('#kueSkalaChecklist .kue-scale-check-item');
        const selected = [];
        items.forEach(item => {
            const cb = item.querySelector('input[type="checkbox"]');
            const isOn = !!(cb && cb.checked);
            item.classList.toggle('is-checked', isOn);
            if (isOn) {
                const scObj = SCALES[cb.value];
                selected.push({ key: cb.value, name: scObj ? scObj.short_name : cb.value });
            }
        });
        const badge = document.getElementById('kueSkalaCountBadge');
        if (badge) {
            badge.textContent = `${selected.length} Skala Dipilih`;
            badge.className = 'kue-badge ' + (selected.length > 0 ? 'kue-badge--teal' : 'kue-badge--rose');
        }
        const strip = document.getElementById('kueSelectedScalesStrip');
        if (strip) {
            if (!selected.length) {
                strip.innerHTML = '<span style="font-size:11.5px; color:#DC2626; font-weight:600;">Belum ada skala dipilih — centang minimal 1 skala (boleh pilih lebih dari 1).</span>';
            } else {
                strip.innerHTML = selected.map((s, idx) =>
                    `<span class="kue-selected-scale-chip">
                        <span>${idx === 0 ? '★ ' : ''}${esc(s.name)}</span>
                        <button type="button" class="btn-rm-scale-chip" data-scale="${esc(s.key)}" title="Hapus skala ini">&times;</button>
                    </span>`
                ).join('');
                strip.querySelectorAll('.btn-rm-scale-chip').forEach(btn => {
                    btn.onclick = () => {
                        const checkedAll = document.querySelectorAll('#kueSkalaChecklist input[type="checkbox"]:checked');
                        if (checkedAll.length <= 1) {
                            Ilmuna.toast('warning', 'Minimal 1 Skala', 'Instrumen wajib memiliki minimal 1 skala pengukuran.');
                            return;
                        }
                        const targetCb = document.querySelector(`#kueSkalaChecklist input[type="checkbox"][value="${btn.dataset.scale}"]`);
                        if (targetCb) {
                            targetCb.checked = false;
                            syncScaleChecklistUI();
                        }
                    };
                });
            }
        }
    }
    document.getElementById('kueSkalaChecklist')?.addEventListener('change', syncScaleChecklistUI);
    document.getElementById('kueSkalaSearch')?.addEventListener('input', (e) => {
        const q = e.target.value.trim().toLowerCase();
        document.querySelectorAll('#kueSkalaChecklist .kue-scale-check-item').forEach(item => {
            item.style.display = (!q || (item.dataset.scaleSearch || '').includes(q)) ? '' : 'none';
        });
    });

    function togglePretestPairWrap() {
        const tahap = document.getElementById('kueTahap')?.value || 'Umum / Tunggal';
        const wrap = document.getElementById('wrapKuePretest');
        if (wrap) wrap.style.display = (tahap === 'Post-Test / Akhir') ? '' : 'none';
    }
    document.getElementById('kueTahap')?.addEventListener('change', togglePretestPairWrap);

    // Modal Create / Edit Kuesioner
    document.getElementById('btnAddKuesioner')?.addEventListener('click', () => {
        const form = document.getElementById('formKuesioner');
        form.reset();
        document.getElementById('kueId').value = '0';
        document.getElementById('modalKueTitle').textContent = 'Buat Instrumen Kuesioner / Angket / Survei';
        const searchEl = document.getElementById('kueSkalaSearch');
        if (searchEl) searchEl.value = '';
        document.querySelectorAll('#kueSkalaChecklist .kue-scale-check-item').forEach(item => {
            item.style.display = '';
            const cb = item.querySelector('input[type="checkbox"]');
            if (cb) cb.checked = (cb.value === 'likert_5');
        });
        syncScaleChecklistUI();
        document.getElementById('kueSkorMaksNGain').value = '';
        document.getElementById('kueTahap').value = 'Umum / Tunggal';
        populatePretestDropdown(0, 0);
        togglePretestPairWrap();
        document.querySelectorAll('#kueKelasChecklist input[type="checkbox"]').forEach((c, i) => {
            c.checked = (state.masterFilter.kelas_id > 0) ? (parseInt(c.value, 10) === state.masterFilter.kelas_id) : (i === 0);
        });
        openModal('modalKuesioner');
    });

    async function openEditKuesioner(id) {
        const res = await apiFetch({ action: 'get_kuesioner', id });
        if (!res.success) { Ilmuna.toast('error', 'Gagal', res.message); return; }
        const d = res.data;
        document.getElementById('kueId').value = d.id;
        document.getElementById('modalKueTitle').textContent = 'Edit Instrumen: ' + d.kode_kuesioner;
        document.getElementById('kueJenis').value = d.jenis_instrumen || 'Kuesioner';
        document.getElementById('kueJudul').value = d.judul || '';
        document.getElementById('kueStatus').value = d.status || 'Aktif';
        document.getElementById('kueMapel').value = d.id_mata_pelajaran || '';
        document.getElementById('kueDurasi').value = d.durasi_menit ?? 30;
        document.getElementById('kueTglMulai').value = d.tanggal_mulai || '';
        document.getElementById('kueTglSelesai').value = d.tanggal_selesai || '';
        document.getElementById('kueToken').value = d.token_sesi || '';
        document.getElementById('kueTahun').value = d.tahun_pelajaran || '2026/2027';
        document.getElementById('kueSemester').value = d.semester || 'Ganjil';
        document.getElementById('kueSkorMaksNGain').value = (d.skor_maksimal_ngain !== null && d.skor_maksimal_ngain !== '') ? d.skor_maksimal_ngain : '';
        document.getElementById('kueTahap').value = d.tahap_pengukuran || 'Umum / Tunggal';
        populatePretestDropdown(d.id, d.id_kuesioner_pretest || 0);
        togglePretestPairWrap();
        document.getElementById('kueTujuan').value = d.tujuan_instrumen || d.deskripsi || '';
        document.getElementById('kuePetunjuk').value = d.petunjuk_pengisian || '';

        const searchEl = document.getElementById('kueSkalaSearch');
        if (searchEl) searchEl.value = '';
        const selectedScales = new Set(d.skala_keys && d.skala_keys.length ? d.skala_keys : [d.skala_default || 'likert_5']);
        document.querySelectorAll('#kueSkalaChecklist .kue-scale-check-item').forEach(item => {
            item.style.display = '';
            const cb = item.querySelector('input[type="checkbox"]');
            if (cb) cb.checked = selectedScales.has(cb.value);
        });
        syncScaleChecklistUI();

        const selSet = new Set((d.kelas_ids || []).map(Number));
        document.querySelectorAll('#kueKelasChecklist input[type="checkbox"]').forEach(c => {
            c.checked = selSet.has(parseInt(c.value, 10));
        });
        openModal('modalKuesioner');
    }

    document.getElementById('formKuesioner')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const checkedScales = document.querySelectorAll('#kueSkalaChecklist input[type="checkbox"]:checked');
        if (!checkedScales.length) {
            Ilmuna.toast('warning', 'Skala Belum Dipilih', 'Pilih minimal 1 skala pengukuran dari daftar 19 skala.');
            return;
        }
        const fd = new FormData(e.target);
        fd.append('action', 'save_kuesioner');

        const res = await apiFetch(fd, true);
        if (res.success) {
            closeModal('modalKuesioner');
            state.selectedKuesionerId = parseInt(res.data.id, 10);
            Ilmuna.toast('success', 'Berhasil Disimpan', res.message);
            loadMasterList();
        } else {
            Ilmuna.toast('error', 'Validasi Gagal', res.message);
        }
    });

    // Preset 1-Klik
    document.querySelectorAll('.btn-create-preset').forEach(btn => {
        btn.addEventListener('click', async () => {
            const presetKey = btn.dataset.preset;
            const kelasId = state.masterFilter.kelas_id;
            const kelasInfo = kelasId > 0 ? 'kelas yang sedang difilter' : 'seluruh rombel kelas aktif';
            const ok = await Ilmuna.confirm('info', 'Buat dari Paket Preset?', `Buat instrumen siap pakai "${btn.textContent.trim()}" lengkap beserta butir pernyataan untuk ${kelasInfo}?`);
            if (!ok) return;

            const payload = { action: 'create_from_preset', preset_key: presetKey };
            if (kelasId > 0) payload.kelas_ids = [kelasId];
            const res = await apiFetch(payload, true);
            if (res.success) {
                state.selectedKuesionerId = parseInt(res.data.id, 10);
                Ilmuna.toast('success', 'Paket Preset Dibuat', res.message);
                loadMasterList();
            } else {
                Ilmuna.toast('error', 'Gagal', res.message);
            }
        });
    });

    // =========================================================================
    // TAB 2: BUTIR PERNYATAAN & TEMPLATE SOAL (DOCX / XLSX)
    // =========================================================================
    let activeItemsKue = null;
    let itemsScaleFilter = 'all';

    document.getElementById('itemsFilterKelas')?.addEventListener('change', () => { syncKuesionerSelectors(); loadItemsList(); });
    document.getElementById('itemsSelectKuesioner')?.addEventListener('change', (e) => {
        state.selectedKuesionerId = parseInt(e.target.value, 10) || 0;
        itemsScaleFilter = 'all';
        loadItemsList();
    });

    function openAddItemModalWithScale(preferredScale = null) {
        const kueId = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        if (!kueId) { Ilmuna.toast('warning', 'Pilih Instrumen', 'Pilih instrumen kuesioner terlebih dahulu.'); return; }
        const kueObj = activeItemsKue || state.masterList.find(x => parseInt(x.id, 10) === kueId);
        document.getElementById('formItem').reset();
        document.getElementById('itemId').value = '0';
        document.getElementById('itemKuesionerId').value = String(kueId);
        document.getElementById('modalItemTitle').textContent = 'Tambah Butir Pernyataan Baru';
        populateItemScaleDropdown(kueObj, preferredScale || kueObj?.skala_default || 'likert_5');
        document.getElementById('itemLabelKiri').value = '';
        document.getElementById('itemLabelKanan').value = '';
        document.getElementById('itemCustomOptionsText').value = '';
        updateItemModalScalePreview();
        openModal('modalItem');
    }

    function renderItemsScaleBar() {
        const bar = document.getElementById('itemsActiveScalesBar');
        if (!bar) return;
        if (!activeItemsKue) { bar.style.display = 'none'; return; }

        const countByScale = {};
        state.currentItems.forEach(it => {
            countByScale[it.tipe_skala] = (countByScale[it.tipe_skala] || 0) + 1;
        });

        // Gabungkan skala terpilih di master + skala yang sudah terpakai pada butir
        const scaleKeys = [];
        const addUnique = (k) => { if (k && !scaleKeys.includes(k)) scaleKeys.push(k); };
        (activeItemsKue.skala_keys || [activeItemsKue.skala_default]).forEach(addUnique);
        Object.keys(countByScale).forEach(addUnique);

        bar.style.display = 'flex';
        bar.innerHTML = `
            <div class="kue-items-scale-chips">
                <span style="font-size:11.5px; font-weight:700; color:#475569;">Skala Instrumen (${scaleKeys.length}):</span>
                <button type="button" class="kue-scale-filter-pill ${itemsScaleFilter === 'all' ? 'is-active' : ''}" data-sk="all">Semua (${state.currentItems.length})</button>
                ${scaleKeys.map(sk => {
            const scObj = SCALES[sk];
            const lbl = scObj ? scObj.short_name : sk;
            const cnt = countByScale[sk] || 0;
            return `<button type="button" class="kue-scale-filter-pill ${itemsScaleFilter === sk ? 'is-active' : ''}" data-sk="${esc(sk)}">${esc(lbl)} (${cnt})</button>`;
        }).join('')}
            </div>
            <div class="kue-items-scale-chips">
                ${scaleKeys.map(sk => {
            const scObj = SCALES[sk];
            const lbl = scObj ? scObj.short_name : sk;
            return `<button type="button" class="kue-scale-quickadd-btn" data-add-sk="${esc(sk)}" title="Tambah butir baru menggunakan skala ${esc(lbl)}">+ ${esc(lbl)}</button>`;
        }).join('')}
            </div>
        `;

        bar.querySelectorAll('.kue-scale-filter-pill').forEach(btn => {
            btn.onclick = () => {
                itemsScaleFilter = btn.dataset.sk;
                renderItemsScaleBar();
                renderItemsCards();
            };
        });
        bar.querySelectorAll('.kue-scale-quickadd-btn').forEach(btn => {
            btn.onclick = () => openAddItemModalWithScale(btn.dataset.addSk);
        });
    }

    function renderItemsCards() {
        const container = document.getElementById('itemsListContainer');
        const filteredItems = itemsScaleFilter === 'all'
            ? state.currentItems
            : state.currentItems.filter(it => it.tipe_skala === itemsScaleFilter);

        if (!state.currentItems.length) {
            container.innerHTML = `<div class="kue-empty">
                <iconify-icon icon="solar:document-add-bold-duotone" width="44"></iconify-icon>
                <div style="font-weight:700; color:#1D3B5E; margin-bottom:4px;">Belum ada butir pernyataan pada instrumen ini</div>
                <div style="font-size:12.5px;">Klik <strong>+ Tambah Butir</strong> (atau klik tombol cepat skala di atas) atau <strong>Import DOCX / XLSX</strong>.</div>
            </div>`;
            return;
        }
        if (!filteredItems.length) {
            const scName = SCALES[itemsScaleFilter]?.short_name || itemsScaleFilter;
            container.innerHTML = `<div class="kue-empty">
                <div style="font-weight:700; color:#1D3B5E; margin-bottom:6px;">Belum ada butir untuk skala "${esc(scName)}"</div>
                <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnQuickAddFilteredScale">+ Tambah Butir ${esc(scName)}</button>
            </div>`;
            document.getElementById('btnQuickAddFilteredScale')?.addEventListener('click', () => openAddItemModalWithScale(itemsScaleFilter));
            return;
        }

        container.innerHTML = filteredItems.map(it => {
            const arahCls = it.arah_pernyataan === 'Unfavorable' ? 'is-unfavorable' : (it.arah_pernyataan === 'Netral' ? 'is-netral' : '');
            const arahBadge = it.arah_pernyataan === 'Unfavorable'
                ? '<span class="kue-badge kue-badge--rose">Unfavorable (-) Reverse</span>'
                : (it.arah_pernyataan === 'Netral' ? '<span class="kue-badge kue-badge--slate">Netral / Kualitatif</span>' : '<span class="kue-badge kue-badge--emerald">Favorable (+)</span>');

            const optsHtml = (it.opsi || []).length > 0
                ? `<div class="kue-opt-strip">${it.opsi.map(o => `<span class="kue-opt-pill"><strong>${esc(o.kode_opsi)}</strong> <span>${esc(o.label_opsi)}</span> <span class="kue-opt-score">${o.nilai_skor}</span></span>`).join('')}</div>`
                : `<div style="font-size:12px; color:#64748B; font-style:italic;">Input Teks Bebas / Isian Terbuka Kualitatif</div>`;

            const bipolarHtml = (it.label_kiri || it.label_kanan)
                ? `<div style="font-size:11.5px; color:#0D7A87; margin-bottom:8px;"><strong>Kutub Kiri:</strong> ${esc(it.label_kiri || '-')} &nbsp;↔&nbsp; <strong>Kutub Kanan:</strong> ${esc(it.label_kanan || '-')}</div>` : '';

            return `<div class="kue-item-box ${arahCls}" id="item-box-${it.id}">
                <div class="kue-item-top">
                    <div class="kue-item-meta">
                        <span class="kue-mono">#${it.nomor_urut}</span>
                        <span class="kue-badge kue-badge--navy">${esc(it.aspek_dimensi)}</span>
                        ${it.kode_indikator ? `<span class="kue-mono">${esc(it.kode_indikator)}</span>` : ''}
                        <span class="kue-badge" style="background:${esc(it.skala_color)}1A; color:${esc(it.skala_color)};">${esc(it.nama_skala)}</span>
                        ${arahBadge}
                        ${it.tipe_skala === 'thurstone' ? `<span class="kue-badge kue-badge--gold">Nilai Ahli: ${it.bobot_item}</span>` : ''}
                    </div>
                    <div class="kue-action-row">
                        <button type="button" class="kue-icon-btn btn-edit-item" data-id="${it.id}" title="Edit Butir"><iconify-icon icon="solar:pen-bold" width="15"></iconify-icon></button>
                        <button type="button" class="kue-icon-btn kue-icon-btn--danger btn-del-item" data-id="${it.id}" title="Hapus Butir"><iconify-icon icon="solar:trash-bin-trash-bold" width="15"></iconify-icon></button>
                    </div>
                </div>
                <div class="kue-item-text">${esc(it.teks_pernyataan)}</div>
                ${bipolarHtml}
                ${optsHtml}
            </div>`;
        }).join('');

        document.querySelectorAll('.btn-edit-item').forEach(b => b.onclick = () => openEditItemModal(parseInt(b.dataset.id, 10)));
        document.querySelectorAll('.btn-del-item').forEach(b => b.onclick = async () => {
            const id = parseInt(b.dataset.id, 10);
            const ok = await Ilmuna.confirm('error', 'Hapus Butir?', 'Hapus butir pernyataan ini dari instrumen?');
            if (!ok) return;
            const r = await apiFetch({ action: 'delete_item', id }, true);
            if (r.success) { Ilmuna.toast('success', 'Dihapus', r.message); loadItemsList(); loadMasterList(); }
        });
    }

    async function loadItemsList() {
        const sel = document.getElementById('itemsSelectKuesioner');
        const kueId = parseInt(sel?.value || state.selectedKuesionerId || '0', 10);
        const container = document.getElementById('itemsListContainer');
        if (!kueId) {
            activeItemsKue = null;
            renderItemsScaleBar();
            container.innerHTML = `<div class="kue-empty"><iconify-icon icon="solar:clipboard-list-bold-duotone" width="44"></iconify-icon><div>Pilih instrumen di atas terlebih dahulu.</div></div>`;
            return;
        }
        state.selectedKuesionerId = kueId;
        const res = await apiFetch({ action: 'list_items', kuesioner_id: kueId });
        if (!res.success) { Ilmuna.toast('error', 'Gagal', res.message); return; }

        const kue = res.data.kuesioner;
        const items = res.data.items || [];
        activeItemsKue = kue;
        state.currentItems = items;
        document.getElementById('itemsHeaderTitle').textContent = kue ? `[${kue.jenis_instrumen}] ${kue.judul}` : 'Daftar Butir Pernyataan';
        document.getElementById('itemsCountBadge').textContent = `${items.length} Butir`;

        renderItemsScaleBar();
        renderItemsCards();
    }

    function updateItemModalScalePreview() {
        const sk = document.getElementById('itemSkala').value;
        const arah = document.getElementById('itemArah').value;
        const bobot = parseFloat(document.getElementById('itemBobot').value || '1') || 1;
        const sc = SCALES[sk] || SCALES.likert_5;

        const showBipolar = !!sc.has_bipolar;
        document.getElementById('wrapLabelKiri').style.display = showBipolar ? '' : 'none';
        document.getElementById('wrapLabelKanan').style.display = showBipolar ? '' : 'none';
        if (showBipolar) {
            if (!document.getElementById('itemLabelKiri').value) document.getElementById('itemLabelKiri').value = sc.default_left || '';
            if (!document.getElementById('itemLabelKanan').value) document.getElementById('itemLabelKanan').value = sc.default_right || '';
        }

        const isCustomChoice = ['pilihan_ganda_tunggal', 'checkbox_multi', 'ranking_prioritas', 'bogardus'].includes(sk);
        document.getElementById('wrapCustomOptions').style.display = isCustomChoice ? '' : 'none';
        document.getElementById('lblItemBobot').textContent = (sk === 'thurstone')
            ? 'Nilai Skala Ahli Thurstone (1.0 – 11.0) *' : 'Bobot Butir (Default: 1)';

        const preview = document.getElementById('itemScalePreview');
        if (!sc.options || !sc.options.length) {
            preview.innerHTML = '<span style="font-size:12px; color:#64748B;">Pertanyaan isian terbuka (kolom teks bebas bagi responden).</span>';
            return;
        }
        const isNeg = (arah === 'Unfavorable' && sc.supports_reverse);
        preview.innerHTML = sc.options.map(o => {
            let skor = isNeg ? o.skor_neg : o.skor_pos;
            if (sk === 'thurstone') skor = o.kode === 'SETUJU' ? Math.max(1, Math.min(11, bobot)) : 0;
            return `<span class="kue-opt-pill"><strong>${esc(o.kode)}</strong> <span>${esc(o.label)}</span> <span class="kue-opt-score">${skor}</span></span>`;
        }).join('');
    }
    document.getElementById('itemSkala')?.addEventListener('change', updateItemModalScalePreview);
    document.getElementById('itemArah')?.addEventListener('change', updateItemModalScalePreview);
    document.getElementById('itemBobot')?.addEventListener('input', updateItemModalScalePreview);

    function populateItemScaleDropdown(kueObj, preferredScale) {
        const sel = document.getElementById('itemSkala');
        if (!sel) return;
        const primaryKeys = (kueObj && Array.isArray(kueObj.skala_keys) && kueObj.skala_keys.length)
            ? kueObj.skala_keys
            : [kueObj?.skala_default || 'likert_5'];
        const primarySet = new Set(primaryKeys);
        const allKeys = Object.keys(SCALES);

        const primaryHtml = primaryKeys.filter(k => SCALES[k]).map(k =>
            `<option value="${esc(k)}">${esc(SCALES[k].name)}</option>`
        ).join('');
        const otherHtml = allKeys.filter(k => !primarySet.has(k)).map(k =>
            `<option value="${esc(k)}">${esc(SCALES[k].name)}</option>`
        ).join('');

        sel.innerHTML = `<optgroup label="Skala Terpilih pada Instrumen Ini (${primaryKeys.length})">${primaryHtml}</optgroup>` +
            (otherHtml ? `<optgroup label="Skala Pengukuran Lainnya (19 Skala)">${otherHtml}</optgroup>` : '');

        sel.value = (preferredScale && SCALES[preferredScale]) ? preferredScale : (primaryKeys[0] || 'likert_5');
    }

    document.getElementById('btnAddItem')?.addEventListener('click', () => {
        openAddItemModalWithScale(itemsScaleFilter !== 'all' ? itemsScaleFilter : null);
    });

    function openEditItemModal(id) {
        const it = state.currentItems.find(x => parseInt(x.id, 10) === id);
        if (!it) return;
        const kueObj = state.masterList.find(x => parseInt(x.id, 10) === parseInt(it.id_kuesioner, 10));
        document.getElementById('itemId').value = String(it.id);
        document.getElementById('itemKuesionerId').value = String(it.id_kuesioner);
        document.getElementById('modalItemTitle').textContent = `Edit Butir #${it.nomor_urut}`;
        document.getElementById('itemAspek').value = it.aspek_dimensi || 'Umum';
        document.getElementById('itemKode').value = it.kode_indikator || '';
        populateItemScaleDropdown(kueObj, it.tipe_skala || 'likert_5');
        document.getElementById('itemArah').value = it.arah_pernyataan || 'Favorable';
        document.getElementById('itemTeks').value = it.teks_pernyataan || '';
        document.getElementById('itemLabelKiri').value = it.label_kiri || '';
        document.getElementById('itemLabelKanan').value = it.label_kanan || '';
        document.getElementById('itemBobot').value = it.bobot_item ?? 1;
        document.getElementById('itemVideo').value = it.link_video || '';
        const isCustomChoice = ['pilihan_ganda_tunggal', 'checkbox_multi', 'ranking_prioritas', 'bogardus'].includes(it.tipe_skala);
        document.getElementById('itemCustomOptionsText').value = isCustomChoice
            ? (it.opsi || []).map(o => (parseFloat(o.nilai_skor) > 0 && it.tipe_skala === 'pilihan_ganda_tunggal') ? `${o.label_opsi}=${o.nilai_skor}` : o.label_opsi).join('\n')
            : '';
        updateItemModalScalePreview();
        openModal('modalItem');
    }

    document.getElementById('formItem')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        fd.append('action', 'save_item');

        const rawCustom = (document.getElementById('itemCustomOptionsText').value || '').trim();
        if (rawCustom && document.getElementById('wrapCustomOptions').style.display !== 'none') {
            const lines = rawCustom.split(/\r?\n/).map(l => l.trim()).filter(Boolean);
            const parsed = lines.map((ln, idx) => {
                if (ln.includes('=')) {
                    const parts = ln.split('=');
                    const val = parseFloat(parts.pop());
                    return { urutan: idx + 1, kode_opsi: String.fromCharCode(65 + idx), label_opsi: parts.join('=').trim(), nilai_skor: isNaN(val) ? 0 : val };
                }
                return { urutan: idx + 1, kode_opsi: String.fromCharCode(65 + idx), label_opsi: ln, nilai_skor: (document.getElementById('itemSkala').value === 'ranking_prioritas' ? (lines.length - idx) : 0) };
            });
            fd.append('opsi_json', JSON.stringify(parsed));
        }

        const res = await apiFetch(fd, true);
        if (res.success) {
            closeModal('modalItem');
            Ilmuna.toast('success', 'Butir Disimpan', res.message);
            loadItemsList();
            loadMasterList();
        } else {
            Ilmuna.toast('error', 'Gagal', res.message);
        }
    });

    // Template Download & Import Buttons (100% AJAX POST Blob — Zero Reload / Zero Redirect)
    document.getElementById('btnDlDocxActive')?.addEventListener('click', function () {
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        const cls = parseInt(document.getElementById('itemsFilterKelas').value || '0', 10);
        downloadKuesionerBlob({ action: 'download_template_docx', kuesioner_id: kid, kelas_id: cls }, 'Template_Kuesioner_Word.docx', this);
    });
    document.getElementById('btnDlDocxAll')?.addEventListener('click', function () {
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        downloadKuesionerBlob({ action: 'download_template_docx', kuesioner_id: kid, scale: 'all' }, 'Template_Kuesioner_Word_19_Skala.docx', this);
    });
    document.getElementById('btnDlXlsxActive')?.addEventListener('click', function () {
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        const cls = parseInt(document.getElementById('itemsFilterKelas').value || '0', 10);
        downloadKuesionerBlob({ action: 'download_template_xlsx', kuesioner_id: kid, kelas_id: cls }, 'Template_Kuesioner_Excel.xlsx', this);
    });
    document.getElementById('btnDlXlsxAll')?.addEventListener('click', function () {
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        const cls = parseInt(document.getElementById('itemsFilterKelas').value || '0', 10);
        downloadKuesionerBlob({ action: 'download_template_xlsx', kuesioner_id: kid, kelas_id: cls, scale: 'all' }, 'Template_Kuesioner_Excel_19_Skala.xlsx', this);
    });
    document.getElementById('btnDlPanduanDocx')?.addEventListener('click', function () {
        downloadKuesionerBlob({ action: 'download_panduan_docx' }, 'Panduan_Lengkap_Skala_dan_Skor_Kuesioner_Ilmuna.docx', this);
    });

    document.getElementById('btnOpenImportModal')?.addEventListener('click', () => {
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        if (!kid) { Ilmuna.toast('warning', 'Pilih Instrumen', 'Pilih instrumen kuesioner tujuan terlebih dahulu.'); return; }
        document.getElementById('formImport').reset();
        document.getElementById('importResultLog').style.display = 'none';
        openModal('modalImport');
    });

    document.getElementById('formImport')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        const fd = new FormData(e.target);
        fd.append('action', 'import_file');
        fd.append('kuesioner_id', String(kid));

        const btn = document.getElementById('btnSubmitImport');
        btn.disabled = true;
        try {
            const resp = await fetch(API_URL, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            });
            const res = await resp.json();
            const logBox = document.getElementById('importResultLog');
            if (res.success) {
                logBox.style.display = 'block';
                logBox.innerHTML = `<div style="font-weight:700; color:#059669; margin-bottom:6px;">${esc(res.message)}</div>` +
                    (res.data.logs || []).map(l => `<div>• ${esc(l)}</div>`).join('');
                Ilmuna.toast('success', 'Import Berhasil', res.message);
                loadItemsList();
                loadMasterList();
            } else {
                Ilmuna.toast('error', 'Import Gagal', res.message);
            }
        } catch (err) {
            Ilmuna.toast('error', 'Galat', 'Gagal mengirim berkas ke server.');
        } finally {
            btn.disabled = false;
        }
    });

    // =========================================================================
    // TAB 3: AKSES EXAM BROWSER PER KELAS
    // 100% PARITY ASSESSMENT-ACCESS.PHP — REAL-TIME LAZY LOAD + KEYED DOM DIFF
    // ZERO PAGE RELOAD, ZERO FULL TABLE RE-RENDER, ZERO PERIODIC AUTO-REFRESH
    // =========================================================================
    const accessAvatarColors = ['navy', 'teal', 'gold', 'sky'];

    function formatAccessSec(sec) {
        const n = parseInt(sec, 10);
        if (isNaN(n) || n <= 0) return '0s';
        const m = Math.floor(n / 60);
        const s = n % 60;
        return m > 0 ? (m + 'm ' + s + 's') : (s + 's');
    }

    function randomAccessToken() {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        let res = '';
        for (let i = 0; i < 6; i++) res += chars.charAt(Math.floor(Math.random() * chars.length));
        return res;
    }

    function setAccessTopLoading(isLoading) {
        const bar = document.getElementById('accessTopProgress');
        if (bar) bar.classList.toggle('is-loading', !!isLoading);
    }

    function renderAccessSkeletonRows() {
        const tbody = document.getElementById('accessTableBody');
        if (!tbody) return;
        let html = '';
        for (let i = 0; i < 5; i++) {
            html += '<tr class="ilmuna-skeleton-row">' +
                '<td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 16px; height: 16px;"></div></td>' +
                '<td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 22px;"></div></td>' +
                '<td><div class="ilmuna-skeleton-box" style="width: 110px;"></div></td>' +
                '<td><div style="display: flex; align-items: center; gap: 10px;"><div class="ilmuna-skeleton-circle"></div><div><div class="ilmuna-skeleton-box" style="width: 130px; margin-bottom: 4px;"></div><br><div class="ilmuna-skeleton-box" style="width: 80px; height: 10px;"></div></div></div></td>' +
                '<td><div class="ilmuna-skeleton-box" style="width: 120px; margin-bottom: 4px;"></div><br><div class="ilmuna-skeleton-box" style="width: 70px; height: 10px;"></div></td>' +
                '<td><div class="ilmuna-skeleton-box" style="width: 85px;"></div></td>' +
                '<td><div class="ilmuna-skeleton-box" style="width: 75px;"></div></td>' +
                '<td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 65px;"></div></td>' +
                '<td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 85px;"></div></td>' +
                '<td style="text-align: center;"><div class="ilmuna-skeleton-box" style="width: 95px;"></div></td>' +
                '</tr>';
        }
        tbody.innerHTML = html;
    }

    function updateAccessKpis(s) {
        if (!s) return;
        const elActive = document.getElementById('accessKpiActiveNow');
        if (elActive) elActive.textContent = Number(s.active_now || 0).toLocaleString('id-ID');

        const elStatInline = document.getElementById('accessNavStatInline');
        if (elStatInline) {
            elStatInline.title = `${s.locked || 0} Terkunci • ${s.completed || 0} Selesai • ${s.not_started || 0} Belum Mulai`;
        }

        const cntAccess = document.getElementById('cntAccess');
        if (cntAccess && s.total !== undefined) {
            cntAccess.textContent = Number(s.total || 0).toLocaleString('id-ID');
        }
    }

    function updateAccessBulkBar() {
        const bar = document.getElementById('kueBulkActionBar');
        const cnt = document.getElementById('kueBulkSelectedCount');
        if (cnt) cnt.textContent = String(accessState.selectedRows.size);
        if (bar) bar.classList.toggle('is-open', accessState.selectedRows.size > 0);
    }

    function computeAccessRowSig(r) {
        return [
            r.status_akses, r.is_frozen, r.is_locked_admin, r.total_pelanggaran,
            r.token_sesi, r.password_ujian, r.username_ujian,
            r.judul_kuesioner || r.judul_asesmen, r.nama_kelas,
            r.nama_mata_pelajaran, r.total_terjawab, r.total_item,
        ].join('|');
    }

    function buildAccessRowContent(r, rowNum, uniqueRowId, isChecked) {
        const avColor = accessAvatarColors[(parseInt(r.id_siswa, 10) || rowNum) % accessAvatarColors.length];
        const namaSiswa = r.nama_siswa || r.nama_lengkap || 'Siswa';
        const initial = namaSiswa.trim().charAt(0).toUpperCase() || 'S';
        const isLockedOrFrozen = (r.status_akses === 'Terkunci' || parseInt(r.is_frozen || 0, 10) === 1 || parseInt(r.is_locked_admin || 0, 10) === 1);
        const totalPelanggaran = parseInt(r.total_pelanggaran || 0, 10);

        let avatarHtml = '';
        if (r.foto) {
            avatarHtml = `<div class="ilmuna-avatar"><img src="../../${esc(r.foto)}" alt="${esc(namaSiswa)}" loading="lazy" onerror="this.onerror=null; this.parentElement.innerHTML='${esc(initial)}';"></div>`;
        } else {
            avatarHtml = `<div class="ilmuna-avatar ilmuna-avatar--${avColor}">${esc(initial)}</div>`;
        }

        const jenis = r.jenis_instrumen || 'Kuesioner';
        let jenisBadge = '';
        if (jenis === 'Survey') {
            jenisBadge = '<span class="ilmuna-badge ilmuna-badge--gold"><iconify-icon icon="solar:chart-square-bold" width="11"></iconify-icon> SURVEY</span>';
        } else if (jenis === 'Angket') {
            jenisBadge = '<span class="ilmuna-badge ilmuna-badge--purple"><iconify-icon icon="solar:pen-new-square-bold" width="11"></iconify-icon> ANGKET</span>';
        } else {
            jenisBadge = '<span class="ilmuna-badge ilmuna-badge--teal"><iconify-icon icon="solar:clipboard-check-bold" width="11"></iconify-icon> KUESIONER</span>';
        }

        let statusBadge = '';
        if (isLockedOrFrozen) {
            statusBadge = '<span class="ilmuna-badge ilmuna-badge--rose" title="Sesi Dibekukan"><iconify-icon icon="solar:lock-bold"></iconify-icon> Terkunci (Freeze)</span>';
            if (totalPelanggaran > 0) {
                statusBadge += `<div class="btn-kue-show-violations" data-siswa="${r.id_siswa}" data-kuesioner="${r.id_kuesioner}" data-id="${r.id}" data-name="${esc(namaSiswa)}" style="font-size: 11px; color: #DC2626; font-weight: 700; margin-top: 3px; cursor: pointer; display: flex; align-items: center; gap: 4px; justify-content: center;" title="Klik untuk lihat riwayat insiden"><iconify-icon icon="solar:danger-triangle-bold"></iconify-icon> Keluar ${totalPelanggaran}x</div>`;
            }
            if (r.sisa_waktu_detik && parseInt(r.sisa_waktu_detik, 10) > 0) {
                const secFrozen = parseInt(r.sisa_waktu_detik, 10);
                const targetEndFrozenMs = Date.now() + (secFrozen * 1000);
                statusBadge += `<div class="ilmuna-live-timer-container is-frozen is-running" data-sec="${secFrozen}" data-target-end="${targetEndFrozenMs}" data-active="1" style="font-size: 10.5px; color: #B45309; margin-top: 2px; font-weight: 600;">⏳ Sisa: <span class="timer-display">${formatAccessSec(secFrozen)}</span></div>`;
            }
        } else if (r.status_akses === 'Sedang Mengerjakan') {
            statusBadge = '<span class="ilmuna-badge ilmuna-badge--gold"><iconify-icon icon="solar:clock-circle-bold"></iconify-icon> Mengerjakan</span>';
            if (r.sisa_waktu_detik && parseInt(r.sisa_waktu_detik, 10) > 0) {
                const secNum = parseInt(r.sisa_waktu_detik, 10);
                const targetEndMs = Date.now() + (secNum * 1000);
                statusBadge += `<div class="ilmuna-live-timer-container is-running" data-target-end="${targetEndMs}" data-active="1" style="font-size: 10.5px; color: #D97706; margin-top: 2px; font-weight: 600;">⏳ Sisa: <span class="timer-display">${formatAccessSec(secNum)}</span></div>`;
            }
        } else if (r.status_akses === 'Selesai') {
            statusBadge = '<span class="ilmuna-badge ilmuna-badge--emerald"><iconify-icon icon="solar:check-circle-bold"></iconify-icon> Selesai</span>';
        } else if (r.status_akses === 'Izin Keluar') {
            statusBadge = '<span class="ilmuna-badge ilmuna-badge--purple"><iconify-icon icon="solar:logout-2-bold"></iconify-icon> Izin Keluar</span>';
        } else {
            statusBadge = '<span class="ilmuna-badge ilmuna-badge--gray"><iconify-icon icon="solar:play-circle-bold"></iconify-icon> Belum Mulai</span>';
        }

        if (r.total_item && parseInt(r.total_item, 10) > 0) {
            statusBadge += `<div style="font-size: 10.5px; color: #64748B; margin-top: 2px; font-weight: 600;">Terjawab: ${parseInt(r.total_terjawab || 0, 10)}/${parseInt(r.total_item, 10)}</div>`;
        }

        let tokenHtml = '';
        if (r.token_sesi) {
            tokenHtml = `<div style="display: flex; flex-direction: column; align-items: center;">
                <span class="ilmuna-badge ilmuna-badge--emerald" style="font-family: monospace; font-size: 12px; font-weight: 800; padding: 3px 8px;">${esc(r.token_sesi)}</span>
                <span style="font-size: 10px; color: #0D7A87; font-weight: 700; background: #F0FDFA; padding: 2px 6px; border-radius: 4px; border: 1px solid #99F6E4; white-space: nowrap; margin-top: 3px;">Wajib Token APK</span>
            </div>`;
        } else {
            tokenHtml = '<span style="color: #94A3B8; font-size: 11.5px; font-style: italic;">(Bebas Token)</span>';
        }

        let actionBtns = '';
        if (isLockedOrFrozen) {
            actionBtns += `<button type="button" class="ilmuna-btn-icon btn-kue-unfreeze-row" data-id="${r.id}" data-name="${esc(namaSiswa)}" title="Buka Kunci (Unfreeze)" style="background: #FEF3C7; color: #B45309; border: 1px solid #F59E0B; width: 28px; height: 28px;"><iconify-icon icon="solar:lock-unlocked-bold" width="16"></iconify-icon></button>`;
        }
        if (totalPelanggaran > 0) {
            actionBtns += `<button type="button" class="ilmuna-btn-icon btn-kue-show-violations" data-siswa="${r.id_siswa}" data-kuesioner="${r.id_kuesioner}" data-id="${r.id}" data-name="${esc(namaSiswa)}" title="Riwayat Pelanggaran" style="background: #FEE2E2; color: #DC2626; border: 1px solid #FCA5A5; width: 28px; height: 28px;"><iconify-icon icon="solar:history-bold" width="15"></iconify-icon></button>`;
        }
        actionBtns += `<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--reset btn-kue-reset-row" data-id="${r.id}" data-name="${esc(namaSiswa)}" title="Reset Status"><iconify-icon icon="solar:restart-bold" width="15"></iconify-icon></button>`;
        actionBtns += `<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--print btn-kue-print-single" data-row="${uniqueRowId}" title="Cetak Kartu"><iconify-icon icon="solar:printer-bold" width="16"></iconify-icon></button>`;
        actionBtns += `<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--mail btn-kue-send-card-email" data-id="${r.id}" data-name="${esc(namaSiswa)}" data-email="${esc(r.gmail || '')}" title="Kirim Kartu ke Gmail"><iconify-icon icon="solar:letter-bold" width="15"></iconify-icon></button>`;
        actionBtns += `<button type="button" class="ilmuna-btn-icon ilmuna-btn-icon--del btn-kue-delete-row" data-id="${r.id}" data-name="${esc(namaSiswa)}" title="Hapus Tiket"><iconify-icon icon="solar:trash-bin-trash-bold" width="16"></iconify-icon></button>`;

        const durasiTxt = (parseInt(r.durasi_menit || 0, 10) > 0) ? `${r.durasi_menit} Menit` : 'Fleksibel';
        const judulTxt = r.judul_kuesioner || r.judul_asesmen || '-';

        return `<td style="text-align: center;"><input type="checkbox" class="kue-access-cb" value="${uniqueRowId}" ${isChecked ? 'checked' : ''} style="cursor: pointer; width: 16px; height: 16px;"></td>` +
            `<td style="text-align: center; color: #94A3B8; font-weight: 700; font-size: 12px;" class="row-index-num">${rowNum}</td>` +
            `<td><span class="ilmuna-code-pill ilmuna-code-pill--gold">${esc(r.nomor_peserta)}</span></td>` +
            `<td><div style="display: flex; align-items: center; gap: 12px;">${avatarHtml}<div class="ilmuna-user-meta"><strong>${esc(namaSiswa)}</strong><div style="font-size: 11.5px; color: #64748B;"><span>NIS: ${esc(r.nis || '-')}</span> &bull; <span class="ilmuna-badge ilmuna-badge--teal" style="padding: 1px 6px; font-size: 10px;">${esc(r.nama_kelas)}</span></div></div></div></td>` +
            `<td><div style="display: flex; align-items: center; gap: 6px; margin-bottom: 2px;">${jenisBadge}<span style="font-size: 11px; color: #64748B;">(${durasiTxt})</span></div><div style="font-weight: 700; color: #1E293B; font-size: 13px; max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${esc(judulTxt)}">${esc(judulTxt)}</div><div style="font-size: 11.5px; color: #475569; margin-top: 2px;"><iconify-icon icon="solar:book-bookmark-bold" width="12" style="color:#0D7A87; vertical-align:-1px;"></iconify-icon> Mapel: <strong>${esc(r.nama_mata_pelajaran || 'Umum')}</strong> &bull; <span style="font-family:monospace; color:#64748B;">${esc(r.kode_kuesioner || '')}</span></div></td>` +
            `<td><div style="display: flex; align-items: center; gap: 6px;"><span class="ilmuna-code-pill">@${esc(r.username_ujian)}</span><button type="button" class="ilmuna-btn-icon btn-kue-copy" data-text="${esc(r.username_ujian)}" title="Salin" style="width: 26px; height: 26px; flex-shrink: 0;"><iconify-icon icon="solar:copy-bold" width="14"></iconify-icon></button></div></td>` +
            `<td><div style="display: flex; align-items: center; gap: 6px;"><span class="ilmuna-code-pill ilmuna-code-pill--gold">${esc(r.password_ujian)}</span><button type="button" class="ilmuna-btn-icon btn-kue-copy" data-text="${esc(r.password_ujian)}" title="Salin" style="width: 26px; height: 26px; flex-shrink: 0;"><iconify-icon icon="solar:copy-bold" width="14"></iconify-icon></button></div></td>` +
            `<td style="text-align: center;">${tokenHtml}</td>` +
            `<td style="text-align: center;">${statusBadge}</td>` +
            `<td style="text-align: center;"><div style="display: flex; gap: 4px; justify-content: center; align-items: center;">${actionBtns}</div></td>`;
    }

    function scheduleAccessLocalTimerTick() {
        if (accessState.localTimerHandle) return;
        const activeTimers = document.querySelectorAll('#tableKueAccess .ilmuna-live-timer-container[data-active="1"]');
        if (!activeTimers.length) return;
        accessState.localTimerHandle = setTimeout(() => {
            accessState.localTimerHandle = null;
            const now = Date.now();
            let stillActive = 0;
            document.querySelectorAll('#tableKueAccess .ilmuna-live-timer-container[data-active="1"]').forEach(el => {
                const targetEnd = parseInt(el.getAttribute('data-target-end'), 10);
                if (!targetEnd || isNaN(targetEnd)) return;
                const sec = Math.max(0, Math.ceil((targetEnd - now) / 1000));
                const disp = el.querySelector('.timer-display');
                if (sec <= 0) {
                    el.setAttribute('data-active', '0');
                    if (disp) disp.textContent = '0s (Habis)';
                } else {
                    if (disp) disp.textContent = formatAccessSec(sec);
                    stillActive++;
                }
            });
            if (stillActive > 0) scheduleAccessLocalTimerTick();
        }, 1000);
    }

    function updateAccessLazyFooter() {
        const info = document.getElementById('accessPaginationInfo');
        const btnMore = document.getElementById('btnAccessLoadMore');
        const statusEl = document.getElementById('accessLazyStatus');
        const loadedCount = accessState.loadedRows.length;
        const total = accessState.total;

        if (info) {
            if (total === 0) {
                info.textContent = 'Menampilkan 0 tiket akses';
            } else {
                info.innerHTML = `Menampilkan <strong>1 – ${loadedCount}</strong> dari total <strong>${total}</strong> tiket akses kuesioner`;
            }
        }
        if (btnMore) {
            btnMore.style.display = accessState.has_more ? 'inline-flex' : 'none';
            btnMore.disabled = accessState.isFetching;
            const span = btnMore.querySelector('span');
            if (span) {
                const rem = Math.max(0, total - loadedCount);
                span.textContent = accessState.isFetching ? 'Memuat...' : `Muat Lebih Banyak (${rem} tersisa)`;
            }
        }
        if (statusEl) {
            if (accessState.isFetching && loadedCount > 0) {
                statusEl.textContent = 'Memuat batch berikutnya...';
            } else if (!accessState.has_more && total > 0) {
                statusEl.textContent = 'Semua data telah dimuat';
            } else {
                statusEl.textContent = '';
            }
        }
    }

    function syncAccessCheckAllBox() {
        const tbody = document.getElementById('accessTableBody');
        const checkAll = document.getElementById('checkAllKueAccessRows');
        if (!tbody || !checkAll) return;
        const allCbs = tbody.querySelectorAll('.kue-access-cb');
        checkAll.checked = allCbs.length > 0 && Array.from(allCbs).every(cb => cb.checked);
    }

    function patchAccessTableRows(rows, { append = false } = {}) {
        const tbody = document.getElementById('accessTableBody');
        if (!tbody) return;

        if (!append && (!rows || rows.length === 0)) {
            tbody.innerHTML = '<tr class="ilmuna-empty-row"><td colspan="10" style="text-align: center; padding: 48px 20px; color: #64748B;"><iconify-icon icon="solar:shield-cross-bold" width="46" style="color:#CBD5E1; margin-bottom: 8px; display:inline-block;"></iconify-icon><h4 style="margin: 0 0 4px; color:#1D3B5E; font-size:15px;">Tidak Ditemukan Tiket Akses Kuesioner</h4><p style="margin:0; font-size:12.5px;">Coba ubah filter atau klik <strong>Generate Akses</strong> untuk membuat tiket siswa.</p></td></tr>';
            const checkAll = document.getElementById('checkAllKueAccessRows');
            if (checkAll) checkAll.checked = false;
            return;
        }

        tbody.querySelectorAll('.ilmuna-empty-row, .ilmuna-skeleton-row, tr:not([data-row-id])').forEach(el => el.remove());

        if (append) {
            const startIdx = accessState.loadedRows.length - rows.length;
            const fragment = document.createDocumentFragment();
            rows.forEach((r, idx) => {
                const uniqueRowId = 'kuesioner_' + r.id;
                if (tbody.querySelector(`tr[data-row-id="${uniqueRowId}"]`)) return;
                const rowNum = startIdx + idx + 1;
                const isChecked = accessState.selectedRows.has(uniqueRowId);
                const tr = document.createElement('tr');
                tr.dataset.rowId = uniqueRowId;
                tr.dataset.sig = computeAccessRowSig(r);
                tr.className = (isChecked ? 'is-selected ' : '') + 'row-pulse-new';
                tr.innerHTML = buildAccessRowContent(r, rowNum, uniqueRowId, isChecked);
                setTimeout(() => tr.classList.remove('row-pulse-new'), 1400);
                fragment.appendChild(tr);
            });
            tbody.appendChild(fragment);
            syncAccessCheckAllBox();
            scheduleAccessLocalTimerTick();
            return;
        }

        const existingMap = new Map();
        tbody.querySelectorAll('tr[data-row-id]').forEach(tr => existingMap.set(tr.dataset.rowId, tr));
        const newKeySet = new Set();
        const fragment = document.createDocumentFragment();

        rows.forEach((r, idx) => {
            const rowNum = idx + 1;
            const uniqueRowId = 'kuesioner_' + r.id;
            newKeySet.add(uniqueRowId);
            const isChecked = accessState.selectedRows.has(uniqueRowId);
            const rowSig = computeAccessRowSig(r);

            let tr = existingMap.get(uniqueRowId);
            if (tr) {
                if (tr.dataset.sig !== rowSig) {
                    tr.innerHTML = buildAccessRowContent(r, rowNum, uniqueRowId, isChecked);
                    tr.dataset.sig = rowSig;
                    tr.classList.add('row-pulse-update');
                    setTimeout(() => tr.classList.remove('row-pulse-update'), 1600);
                } else {
                    const numEl = tr.querySelector('.row-index-num');
                    if (numEl && numEl.textContent != rowNum) numEl.textContent = rowNum;
                    const cb = tr.querySelector('.kue-access-cb');
                    if (cb && cb.checked !== isChecked) {
                        cb.checked = isChecked;
                        tr.classList.toggle('is-selected', isChecked);
                    }
                }
            } else {
                tr = document.createElement('tr');
                tr.dataset.rowId = uniqueRowId;
                tr.dataset.sig = rowSig;
                tr.className = (isChecked ? 'is-selected ' : '') + 'row-pulse-new';
                tr.innerHTML = buildAccessRowContent(r, rowNum, uniqueRowId, isChecked);
                setTimeout(() => tr.classList.remove('row-pulse-new'), 1600);
            }
            fragment.appendChild(tr);
        });

        existingMap.forEach((oldTr, k) => { if (!newKeySet.has(k)) oldTr.remove(); });
        tbody.appendChild(fragment);
        syncAccessCheckAllBox();
        scheduleAccessLocalTimerTick();
    }

    function doesRowMatchCurrentAccessStatus(r) {
        if (accessState.status === 'all') return true;
        const isLocked = (r.status_akses === 'Terkunci' || parseInt(r.is_frozen || 0, 10) === 1 || parseInt(r.is_locked_admin || 0, 10) === 1);
        if (accessState.status === 'Terkunci') return isLocked && r.status_akses !== 'Selesai';
        if (accessState.status === 'Selesai') return r.status_akses === 'Selesai';
        if (accessState.status === 'Sedang Mengerjakan') return !isLocked && r.status_akses === 'Sedang Mengerjakan';
        if (accessState.status === 'Belum Mulai') return !isLocked && r.status_akses === 'Belum Mulai';
        return r.status_akses === accessState.status;
    }

    function renumberAccessTableRows() {
        const tbody = document.getElementById('accessTableBody');
        if (!tbody) return;
        let idx = 1;
        tbody.querySelectorAll('tr[data-row-id]').forEach(tr => {
            const numEl = tr.querySelector('.row-index-num');
            if (numEl) numEl.textContent = String(idx);
            idx++;
        });
    }

    function patchSingleAccessRowInPlace(updatedRow) {
        if (!updatedRow || !updatedRow.id) return;
        const uniqueRowId = 'kuesioner_' + updatedRow.id;
        if (!doesRowMatchCurrentAccessStatus(updatedRow)) {
            removeAccessRowInPlace(updatedRow.id);
            return;
        }
        accessState.rowMap.set(uniqueRowId, updatedRow);
        const arrIdx = accessState.loadedRows.findIndex(x => String(x.id) === String(updatedRow.id));
        if (arrIdx !== -1) accessState.loadedRows[arrIdx] = updatedRow;

        const tr = document.querySelector(`#tableKueAccess tbody tr[data-row-id="${uniqueRowId}"]`);
        if (tr) {
            const newSig = computeAccessRowSig(updatedRow);
            if (tr.dataset.sig === newSig) {
                // Tidak ada perubahan status/progres; cukup sinkronkan sisa waktu jika meleset >= 3 detik
                const timerEl = tr.querySelector('.ilmuna-live-timer-container');
                if (timerEl) {
                    const serverSec = parseInt(updatedRow.sisa_waktu_detik || 0, 10);
                    const curTarget = parseInt(timerEl.getAttribute('data-target-end') || '0', 10);
                    const clientSec = curTarget ? Math.max(0, Math.ceil((curTarget - Date.now()) / 1000)) : 0;
                    if (serverSec > 0 && Math.abs(clientSec - serverSec) >= 3) {
                        timerEl.setAttribute('data-target-end', String(Date.now() + (serverSec * 1000)));
                        const disp = timerEl.querySelector('.timer-display');
                        if (disp) disp.textContent = formatAccessSec(serverSec);
                    }
                }
                return;
            }
            const numEl = tr.querySelector('.row-index-num');
            const rowNum = numEl ? (parseInt(numEl.textContent, 10) || (arrIdx + 1)) : (arrIdx + 1);
            const isChecked = accessState.selectedRows.has(uniqueRowId);
            tr.innerHTML = buildAccessRowContent(updatedRow, rowNum, uniqueRowId, isChecked);
            tr.dataset.sig = newSig;
            tr.classList.add('row-pulse-update');
            setTimeout(() => tr.classList.remove('row-pulse-update'), 1600);
            scheduleAccessLocalTimerTick();
        }
    }

    function upsertAccessRowInPlace(row) {
        if (!row || !row.id) return;
        const uniqueRowId = 'kuesioner_' + row.id;
        if (accessState.rowMap.has(uniqueRowId)) {
            patchSingleAccessRowInPlace(row);
            return;
        }
        if (!doesRowMatchCurrentAccessStatus(row)) return;
        if (accessState.kuesioner_id > 0 && parseInt(row.id_kuesioner, 10) !== accessState.kuesioner_id) return;
        if (accessState.kelas_id > 0 && parseInt(row.id_kelas, 10) !== accessState.kelas_id) return;
        if (accessState.jenis !== 'all' && row.jenis_instrumen !== accessState.jenis) return;

        const tbody = document.getElementById('accessTableBody');
        if (!tbody) return;
        tbody.querySelectorAll('.ilmuna-empty-row, .ilmuna-skeleton-row, tr:not([data-row-id])').forEach(el => el.remove());

        accessState.rowMap.set(uniqueRowId, row);
        accessState.loadedRows.unshift(row);

        const tr = document.createElement('tr');
        tr.dataset.rowId = uniqueRowId;
        tr.dataset.sig = computeAccessRowSig(row);
        tr.className = 'row-pulse-new';
        tr.innerHTML = buildAccessRowContent(row, 1, uniqueRowId, false);
        setTimeout(() => tr.classList.remove('row-pulse-new'), 1600);
        tbody.prepend(tr);

        renumberAccessTableRows();
        syncAccessCheckAllBox();
        scheduleAccessLocalTimerTick();
    }

    function setAccessStreamIndicator(isLive) {
        accessState.streamConnected = isLive;
        const statEl = document.getElementById('accessNavStatInline');
        if (statEl) {
            statEl.classList.toggle('is-sse-live', isLive);
        }
    }

    function disconnectAccessStream() {
        if (accessState.reconnectTimer) {
            clearTimeout(accessState.reconnectTimer);
            accessState.reconnectTimer = null;
        }
        if (accessState.eventSource) {
            try { accessState.eventSource.close(); } catch (_) {}
            accessState.eventSource = null;
        }
        setAccessStreamIndicator(false);
    }

    function connectAccessStream() {
        disconnectAccessStream();
        if (typeof EventSource === 'undefined') return;
        if (state.activeTab !== 'access' || document.hidden || !accessState.initialized) return;

        const qs = new URLSearchParams({
            kuesioner_id: String(accessState.kuesioner_id || 0),
            kelas_id: String(accessState.kelas_id || 0),
            jenis: accessState.jenis || 'all',
            status: accessState.status || 'all',
            search: accessState.search || '',
            limit: String(Math.min(200, Math.max(accessState.per_page, accessState.loadedRows.length, 40))),
        });
        if (accessState.liveWatermark) {
            qs.set('wm', accessState.liveWatermark);
        }

        const es = new EventSource(`${STREAM_URL}?${qs.toString()}`, { withCredentials: true });
        accessState.eventSource = es;

        es.addEventListener('connected', (evt) => {
            setAccessStreamIndicator(true);
            try {
                const d = JSON.parse(evt.data || '{}');
                if (d.wm) accessState.liveWatermark = d.wm;
                if (d.stats) updateAccessKpis(d.stats);
            } catch (_) {}
        });

        es.addEventListener('access_delta', (evt) => {
            if (state.activeTab !== 'access') return;
            try {
                const payload = JSON.parse(evt.data || '{}');
                if (payload.wm) accessState.liveWatermark = payload.wm;
                if (payload.stats) updateAccessKpis(payload.stats);

                if (Array.isArray(payload.removed_ids) && payload.removed_ids.length) {
                    payload.removed_ids.forEach(rid => removeAccessRowInPlace(rid));
                }
                if (Array.isArray(payload.upsert) && payload.upsert.length) {
                    // Proses dari ID terkecil ke terbesar agar prepend baris baru tetap terurut DESC
                    const ordered = payload.upsert.slice().sort((a, b) => (parseInt(a.id, 10) || 0) - (parseInt(b.id, 10) || 0));
                    ordered.forEach(r => upsertAccessRowInPlace(r));
                }
                if (typeof payload.total_filtered === 'number') {
                    accessState.total = payload.total_filtered;
                    accessState.has_more = accessState.loadedRows.length < accessState.total;
                    updateAccessLazyFooter();
                }
            } catch (_) {}
        });

        es.addEventListener('rotate', (evt) => {
            try {
                const d = JSON.parse(evt.data || '{}');
                if (d.wm) accessState.liveWatermark = d.wm;
            } catch (_) {}
            disconnectAccessStream();
            if (state.activeTab === 'access' && !document.hidden) {
                accessState.reconnectTimer = setTimeout(connectAccessStream, 350);
            }
        });

        es.addEventListener('stream_error', () => {
            disconnectAccessStream();
        });

        es.onerror = () => {
            disconnectAccessStream();
            if (state.activeTab === 'access' && !document.hidden && accessState.initialized) {
                accessState.reconnectTimer = setTimeout(connectAccessStream, 2500);
            }
        };
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            disconnectAccessStream();
        } else if (state.activeTab === 'access' && accessState.initialized) {
            connectAccessStream();
        }
    });
    window.addEventListener('beforeunload', disconnectAccessStream);

    function removeAccessRowInPlace(idAkses) {
        const uniqueRowId = 'kuesioner_' + idAkses;
        accessState.selectedRows.delete(uniqueRowId);
        accessState.rowMap.delete(uniqueRowId);
        const beforeLen = accessState.loadedRows.length;
        accessState.loadedRows = accessState.loadedRows.filter(x => String(x.id) !== String(idAkses));
        if (accessState.loadedRows.length < beforeLen && accessState.total > 0) {
            accessState.total = Math.max(0, accessState.total - 1);
        }
        const tr = document.querySelector(`#tableKueAccess tbody tr[data-row-id="${uniqueRowId}"]`);
        if (tr) {
            tr.classList.add('row-pulse-delete');
            setTimeout(() => {
                tr.remove();
                renumberAccessTableRows();
                if (accessState.loadedRows.length === 0) {
                    patchAccessTableRows([], { append: false });
                }
                syncAccessCheckAllBox();
                updateAccessBulkBar();
                updateAccessLazyFooter();
            }, 300);
        } else {
            updateAccessBulkBar();
            updateAccessLazyFooter();
        }
    }

    function patchTokenForKuesionerInPlace(kuesionerId, newToken) {
        const kid = parseInt(kuesionerId, 10);
        accessState.loadedRows.forEach(r => {
            if (parseInt(r.id_kuesioner, 10) === kid) {
                r.token_sesi = newToken;
                patchSingleAccessRowInPlace(r);
            }
        });
        [state.allInstruments, state.masterList].forEach(list => {
            (list || []).forEach(inst => {
                if (parseInt(inst.id, 10) === kid) inst.token_sesi = newToken;
            });
        });
    }

    async function loadAccessList({ reset = true } = {}) {
        const tbody = document.getElementById('accessTableBody');
        if (!tbody) return;

        if (reset) {
            if (accessState.abortCtrl) accessState.abortCtrl.abort();
            accessState.page = 1;
            accessState.has_more = false;
            accessState.selectedRows.clear();
            updateAccessBulkBar();
            if (!accessState.initialized || tbody.querySelectorAll('tr[data-row-id]').length === 0) {
                renderAccessSkeletonRows();
            }
        } else {
            if (accessState.isFetching || !accessState.has_more) return;
            accessState.page += 1;
        }

        accessState.abortCtrl = new AbortController();
        accessState.isFetching = true;
        setAccessTopLoading(true);
        updateAccessLazyFooter();

        try {
            const res = await apiFetch({
                action: 'list_access',
                kuesioner_id: accessState.kuesioner_id,
                kelas_id: accessState.kelas_id,
                jenis: accessState.jenis,
                status: accessState.status,
                search: accessState.search,
                page: accessState.page,
                per_page: accessState.per_page,
            }, true, accessState.abortCtrl.signal);

            accessState.isFetching = false;
            setAccessTopLoading(false);

            if (!res || !res.success || !res.data) {
                if (reset) {
                    tbody.innerHTML = '<tr><td colspan="10" style="text-align:center; padding:30px; color:#ef4444;">Gagal memuat data tiket akses.</td></tr>';
                }
                updateAccessLazyFooter();
                return;
            }

            const d = res.data;
            const batchRows = d.rows || [];
            accessState.initialized = true;
            accessState.total = parseInt(d.total || 0, 10);
            accessState.pages = parseInt(d.pages || 1, 10);
            accessState.has_more = Boolean(d.has_more);
            if (d.live_watermark) accessState.liveWatermark = d.live_watermark;

            if (d.stats) updateAccessKpis(d.stats);

            if (reset) {
                accessState.loadedRows = batchRows.slice();
                accessState.rowMap.clear();
                batchRows.forEach(r => accessState.rowMap.set('kuesioner_' + r.id, r));
                patchAccessTableRows(batchRows, { append: false });
            } else {
                const uniqueNew = [];
                batchRows.forEach(r => {
                    const key = 'kuesioner_' + r.id;
                    if (!accessState.rowMap.has(key)) {
                        accessState.rowMap.set(key, r);
                        accessState.loadedRows.push(r);
                        uniqueNew.push(r);
                    }
                });
                patchAccessTableRows(uniqueNew, { append: true });
            }
            updateAccessLazyFooter();
            if (state.activeTab === 'access' && !document.hidden) {
                connectAccessStream();
            }
        } catch (err) {
            accessState.isFetching = false;
            setAccessTopLoading(false);
            if (err && err.name === 'AbortError') return;
            if (!reset) accessState.page = Math.max(1, accessState.page - 1);
            else tbody.innerHTML = '<tr><td colspan="10" style="text-align:center; padding:30px; color:#ef4444;">Terjadi kendala jaringan saat memuat tiket akses.</td></tr>';
            updateAccessLazyFooter();
        }
    }

    (function initAccessLazyObserver() {
        const sentinel = document.getElementById('accessLazySentinel');
        if (!sentinel || typeof IntersectionObserver === 'undefined') return;
        const io = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting && state.activeTab === 'access' && accessState.has_more && !accessState.isFetching) {
                    loadAccessList({ reset: false });
                }
            });
        }, { rootMargin: '240px 0px' });
        io.observe(sentinel);
    })();

    document.getElementById('btnAccessLoadMore')?.addEventListener('click', () => {
        if (accessState.has_more && !accessState.isFetching) {
            loadAccessList({ reset: false });
        }
    });

    function populateAccessInstrumentSelect() {
        const sel = document.getElementById('accessSelectKuesioner');
        if (!sel) return;
        const source = state.allInstruments.length ? state.allInstruments : state.masterList;
        const filtered = source.filter(k => {
            if (accessState.jenis !== 'all' && k.jenis_instrumen !== accessState.jenis) return false;
            if (accessState.kelas_id > 0 && !(k.classes || []).some(c => parseInt(c.id_kelas, 10) === accessState.kelas_id)) return false;
            return true;
        });

        let html = '<option value="0">Semua Instrumen</option>';
        filtered.forEach(k => {
            const selAttr = (accessState.kuesioner_id === parseInt(k.id, 10)) ? 'selected' : '';
            html += `<option value="${k.id}" ${selAttr}>#${k.id} - [${esc(k.jenis_instrumen)}] ${esc(k.judul)}</option>`;
        });
        sel.innerHTML = html;

        if (accessState.kuesioner_id > 0 && !filtered.some(k => parseInt(k.id, 10) === accessState.kuesioner_id)) {
            sel.value = '0';
            accessState.kuesioner_id = 0;
        }
    }

    document.querySelectorAll('#accessStatusPills .ilmuna-pill-btn').forEach(p => {
        p.addEventListener('click', () => {
            document.querySelectorAll('#accessStatusPills .ilmuna-pill-btn').forEach(x => x.classList.remove('is-active'));
            p.classList.add('is-active');
            accessState.status = p.dataset.status;
            loadAccessList({ reset: true });
        });
    });

    document.getElementById('accessFilterJenis')?.addEventListener('change', (e) => {
        accessState.jenis = e.target.value || 'all';
        populateAccessInstrumentSelect();
        loadAccessList({ reset: true });
    });

    document.getElementById('accessFilterKelas')?.addEventListener('change', (e) => {
        accessState.kelas_id = parseInt(e.target.value, 10) || 0;
        populateAccessInstrumentSelect();
        loadAccessList({ reset: true });
    });

    document.getElementById('accessSelectKuesioner')?.addEventListener('change', (e) => {
        accessState.kuesioner_id = parseInt(e.target.value, 10) || 0;
        if (accessState.kuesioner_id > 0) state.selectedKuesionerId = accessState.kuesioner_id;
        loadAccessList({ reset: true });
    });

    document.getElementById('accessFilterPerPage')?.addEventListener('change', (e) => {
        accessState.per_page = parseInt(e.target.value, 10) || 20;
        loadAccessList({ reset: true });
    });

    document.getElementById('btnAccessResetFilter')?.addEventListener('click', () => {
        accessState.status = 'all';
        accessState.jenis = 'all';
        accessState.kelas_id = 0;
        accessState.kuesioner_id = 0;
        accessState.search = '';
        const searchEl = document.getElementById('accessSearch');
        if (searchEl) searchEl.value = '';
        const jenisEl = document.getElementById('accessFilterJenis');
        if (jenisEl) jenisEl.value = 'all';
        const kelasEl = document.getElementById('accessFilterKelas');
        if (kelasEl) kelasEl.value = '0';
        document.querySelectorAll('#accessStatusPills .ilmuna-pill-btn').forEach(b => b.classList.remove('is-active'));
        document.querySelector('#accessStatusPills [data-status="all"]')?.classList.add('is-active');
        populateAccessInstrumentSelect();
        loadAccessList({ reset: true });
    });

    let accSearchTimer = null;
    document.getElementById('accessSearch')?.addEventListener('input', (e) => {
        clearTimeout(accSearchTimer);
        const q = e.target.value.trim();
        accSearchTimer = setTimeout(() => {
            accessState.search = q;
            loadAccessList({ reset: true });
        }, 220);
    });

    // MODAL 5: GENERATE AKSES MASSAL KUESIONER
    function populateKueGenModalSelects() {
        const sel = document.getElementById('kueGenIdSelect');
        if (!sel) return;
        const source = state.allInstruments.length ? state.allInstruments : state.masterList;
        if (!source.length) {
            sel.innerHTML = '<option value="">Belum ada instrumen kuesioner dibuat</option>';
            return;
        }
        let html = '<option value="all">-- Semua Instrumen Aktif (Generate Serentak) --</option>';
        source.forEach(k => {
            const clsNames = (k.classes || []).map(c => c.nama_kelas).join(', ') || 'Semua Kelas';
            html += `<option value="${k.id}" data-kelas-nama="${esc(clsNames)}" data-token="${esc(k.token_sesi || '')}">#${k.id} - [${esc(k.jenis_instrumen)}] ${esc(k.judul)} (${esc(clsNames)})</option>`;
        });
        sel.innerHTML = html;
        if (accessState.kuesioner_id > 0 && source.some(k => parseInt(k.id, 10) === accessState.kuesioner_id)) {
            sel.value = String(accessState.kuesioner_id);
        } else if (source.length > 0) {
            sel.value = String(source[0].id);
        }
        const kelasSel = document.getElementById('kueGenKelasSelect');
        if (kelasSel) kelasSel.value = accessState.kelas_id > 0 ? String(accessState.kelas_id) : '0';
        updateKueGenTargetDisplay();
    }

    function updateKueGenTargetDisplay() {
        const sel = document.getElementById('kueGenIdSelect');
        const kelasSel = document.getElementById('kueGenKelasSelect');
        const display = document.getElementById('kueGenDisplayKelas');
        const tokenInput = document.getElementById('kueGenTokenSesi');
        const btnAcak = document.getElementById('btnKueGenRandomToken');
        const labelTok = document.getElementById('kueLabelGenToken');
        if (!sel || !display) return;

        if (sel.value === 'all') {
            display.innerHTML = '<span style="color: #0D7A87; font-weight: 800;">Seluruh Rombel Terdaftar pada Masing-Masing Instrumen</span>';
            if (tokenInput) {
                tokenInput.value = '[OTOMATIS DI-MAPPING SISTEM BERBEDA TIAP INSTRUMEN]';
                tokenInput.readOnly = true;
            }
            if (btnAcak) btnAcak.disabled = true;
            if (labelTok) labelTok.textContent = 'Token Sesi Kuesioner (Otomatis Unik Berbeda Tiap Instrumen)';
            return;
        }

        if (tokenInput) tokenInput.readOnly = false;
        if (btnAcak) btnAcak.disabled = false;
        if (labelTok) labelTok.textContent = 'Token Sesi Kuesioner (Wajib)';

        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) {
            display.innerHTML = '<span style="color: #EF4444; font-weight: 600;">Belum ada instrumen yang dipilih</span>';
            return;
        }
        const chosenKelasId = kelasSel ? parseInt(kelasSel.value, 10) : 0;
        const chosenKelasTxt = (chosenKelasId > 0 && kelasSel.options[kelasSel.selectedIndex])
            ? kelasSel.options[kelasSel.selectedIndex].text
            : (opt.dataset.kelasNama || 'Otomatis sesuai rombel pada master instrumen');
        display.innerHTML = `<span style="color: #0D7A87; font-weight: 800;">${esc(chosenKelasTxt)}</span>`;

        const existingTok = (opt.dataset.token || '').trim();
        if (tokenInput) {
            tokenInput.value = existingTok || randomAccessToken();
        }
    }

    document.getElementById('btnOpenKueGenModal')?.addEventListener('click', () => {
        populateKueGenModalSelects();
        openAccessModal('modalKueGenerateMassal');
    });
    document.getElementById('kueGenIdSelect')?.addEventListener('change', updateKueGenTargetDisplay);
    document.getElementById('kueGenKelasSelect')?.addEventListener('change', updateKueGenTargetDisplay);
    document.getElementById('btnKueGenRandomToken')?.addEventListener('click', () => {
        const inp = document.getElementById('kueGenTokenSesi');
        if (inp && !inp.readOnly) inp.value = randomAccessToken();
    });

    document.getElementById('btnKueSubmitGenerate')?.addEventListener('click', async () => {
        const btn = document.getElementById('btnKueSubmitGenerate');
        const selVal = document.getElementById('kueGenIdSelect')?.value || '';
        const kelasId = parseInt(document.getElementById('kueGenKelasSelect')?.value || '0', 10);
        const userOpt = document.getElementById('kueGenUserOption')?.value || 'nis';
        const passOpt = document.getElementById('kueGenPassOption')?.value || 'pin6';
        const tokenSesi = (document.getElementById('kueGenTokenSesi')?.value || '').trim();

        if (!selVal) {
            Ilmuna.toast('warning', 'Pilih Instrumen', 'Silakan pilih instrumen kuesioner terlebih dahulu.');
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<iconify-icon icon="solar:restart-bold" class="ilmuna-spin" width="16"></iconify-icon> Memproses...';
        try {
            const res = await apiFetch({
                action: 'generate_access',
                ids_kuesioner: selVal,
                kelas_id: kelasId,
                user_option: userOpt,
                pass_option: passOpt,
                token_sesi: (selVal === 'all') ? '' : tokenSesi,
            }, true);

            if (!res || !res.success) {
                Ilmuna.toast('error', 'Gagal Generate', (res && res.message) || 'Gagal generate tiket.');
                return;
            }
            Ilmuna.toast('success', 'Berhasil Generate', res.message);
            closeAccessModal('modalKueGenerateMassal');
            if (res.data && res.data.stats) updateAccessKpis(res.data.stats);
            if (selVal !== 'all') {
                accessState.kuesioner_id = parseInt(selVal, 10) || 0;
                populateAccessInstrumentSelect();
            }
            loadAccessList({ reset: true });
        } catch (err) {
            Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<iconify-icon icon="solar:check-circle-bold" width="16"></iconify-icon> Generate Akses Sekarang';
        }
    });

    // MODAL 6: UPDATE TOKEN SESI MASSAL
    function syncKueUpdateTokenInput() {
        const sel = document.getElementById('kueTokenTargetSelect');
        const inp = document.getElementById('kueTokenInputBaru');
        if (!sel || !inp) return;
        const opt = sel.options[sel.selectedIndex];
        const existingTok = opt ? (opt.dataset.token || '').trim() : '';
        inp.value = existingTok || randomAccessToken();
    }

    document.getElementById('btnOpenKueUpdateToken')?.addEventListener('click', () => {
        const sel = document.getElementById('kueTokenTargetSelect');
        const source = state.allInstruments.length ? state.allInstruments : state.masterList;
        if (sel) {
            if (!source.length) {
                sel.innerHTML = '<option value="">Belum ada instrumen kuesioner</option>';
            } else {
                sel.innerHTML = source.map(k => {
                    const clsNames = (k.classes || []).map(c => c.nama_kelas).join(', ') || 'Semua Kelas';
                    return `<option value="${k.id}" data-token="${esc(k.token_sesi || '')}">#${k.id} - [${esc(k.jenis_instrumen)}] ${esc(k.judul)} (${esc(clsNames)})</option>`;
                }).join('');
                if (accessState.kuesioner_id > 0 && source.some(k => parseInt(k.id, 10) === accessState.kuesioner_id)) {
                    sel.value = String(accessState.kuesioner_id);
                }
            }
            syncKueUpdateTokenInput();
        }
        openAccessModal('modalKueUpdateToken');
    });

    document.getElementById('kueTokenTargetSelect')?.addEventListener('change', syncKueUpdateTokenInput);
    document.getElementById('btnKueAcakTokenMassal')?.addEventListener('click', () => {
        const inp = document.getElementById('kueTokenInputBaru');
        if (inp) inp.value = randomAccessToken();
    });

    document.getElementById('btnKueSaveUpdateToken')?.addEventListener('click', async () => {
        const btn = document.getElementById('btnKueSaveUpdateToken');
        const kueId = parseInt(document.getElementById('kueTokenTargetSelect')?.value || '0', 10);
        const tokenBaru = (document.getElementById('kueTokenInputBaru')?.value || '').trim();
        if (!kueId) {
            Ilmuna.toast('warning', 'Pilih Instrumen', 'Pilih instrumen kuesioner sasaran.');
            return;
        }
        btn.disabled = true;
        try {
            const res = await apiFetch({
                action: 'update_access_token',
                kuesioner_id: kueId,
                token_baru: tokenBaru,
            }, true);
            if (!res || !res.success) {
                Ilmuna.toast('error', 'Gagal Update Token', (res && res.message) || 'Gagal memperbarui token.');
                return;
            }
            Ilmuna.toast('success', 'Token Diperbarui', res.message);
            closeAccessModal('modalKueUpdateToken');
            if (res.data && res.data.token) {
                patchTokenForKuesionerInPlace(kueId, res.data.token);
            }
        } catch (err) {
            Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
        } finally {
            btn.disabled = false;
        }
    });

    // ROW DELEGATED ACTIONS (COPY, UNFREEZE, VIOLATIONS, RESET, PRINT, MAIL, DELETE)
    document.addEventListener('click', async (e) => {
        const copyBtn = e.target.closest('.btn-kue-copy');
        if (copyBtn) {
            e.preventDefault();
            const text = copyBtn.dataset.text || '';
            if (text) {
                try { await navigator.clipboard.writeText(text); } catch (_) { }
                Ilmuna.toast('info', 'Tersalin', `Tersalin: ${text}`);
            }
            return;
        }

        const unfreezeBtn = e.target.closest('.btn-kue-unfreeze-row');
        if (unfreezeBtn) {
            e.preventDefault();
            const uId = unfreezeBtn.dataset.id;
            const uName = unfreezeBtn.dataset.name;
            const ok = await Ilmuna.confirm('warning', 'Buka Kunci (Unfreeze)', `Buka kunci sesi kuesioner siswa "${uName}"? Siswa dapat login kembali dan langsung melanjutkan pengisian dengan jawaban tetap utuh.`, 'Buka Kunci & Izinkan Lanjut', 'Batal');
            if (!ok) return;
            try {
                const res = await apiFetch({ action: 'unfreeze_access', id_akses: uId }, true);
                if (!res || !res.success) {
                    Ilmuna.toast('error', 'Gagal', (res && res.message) || 'Gagal membuka kunci.');
                    return;
                }
                Ilmuna.toast('success', 'Kunci Dibuka', res.message);
                if (res.data && res.data.stats) updateAccessKpis(res.data.stats);
                if (res.data && res.data.row) patchSingleAccessRowInPlace(res.data.row);
            } catch (_) {
                Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
            }
            return;
        }

        const violBtn = e.target.closest('.btn-kue-show-violations');
        if (violBtn) {
            e.preventDefault();
            const vSiswaId = violBtn.dataset.siswa;
            const vKueId = violBtn.dataset.kuesioner;
            const vAksesId = violBtn.dataset.id;
            const vName = violBtn.dataset.name;
            document.getElementById('kueViolStudentName').textContent = vName;
            document.getElementById('kueViolStudentSub').textContent = 'Memuat rekaman log audit keamanan Kiosk...';
            const vTbody = document.getElementById('kueViolationLogsBody');
            vTbody.innerHTML = '<tr><td colspan="6" style="text-align: center; padding: 24px; color: #64748B;"><iconify-icon icon="solar:restart-bold" class="ilmuna-spin" width="22"></iconify-icon> Memuat riwayat...</td></tr>';
            const btnUnfNow = document.getElementById('btnKueViolUnfreezeNow');
            if (btnUnfNow) btnUnfNow.dataset.idAkses = vAksesId || '';
            openAccessModal('modalKueViolationLogs');

            try {
                const res = await apiFetch({ action: 'get_access_violations', id_siswa: vSiswaId, id_kuesioner: vKueId }, true);
                if (!res || !res.success || !res.data) {
                    vTbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:20px; color:#ef4444;">Gagal memuat log.</td></tr>';
                    return;
                }
                const logs = res.data.logs || [];
                document.getElementById('kueViolStudentSub').textContent = `Total Insiden Terdeteksi: ${logs.length} kali.`;
                if (!logs.length) {
                    vTbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:20px; color:#64748B;">Tidak ada catatan pelanggaran.</td></tr>';
                    return;
                }
                vTbody.innerHTML = logs.map(l => `<tr>
                    <td style="text-align: center; font-weight: 700; color: #EF4444;">#${esc(l.pelanggaran_ke)}</td>
                    <td><strong style="color: #1E293B;">${esc(l.waktu_kejadian)}</strong></td>
                    <td><span class="ilmuna-badge ilmuna-badge--rose" style="font-size: 11px;"><iconify-icon icon="solar:danger-triangle-bold"></iconify-icon> ${esc(l.jenis_pelanggaran)}</span></td>
                    <td style="color: #475569;">${esc(l.keterangan || '-')}</td>
                    <td style="text-align: center; font-weight: 600; color: #D97706;">${l.sisa_waktu_detik ? esc(l.sisa_waktu_detik) + 's' : '-'}</td>
                    <td style="font-size: 11px; color: #64748B;">${esc(l.ip_address || '-')}</td>
                </tr>`).join('');
            } catch (_) {
                vTbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:20px; color:#ef4444;">Kesalahan jaringan.</td></tr>';
            }
            return;
        }

        const resetBtn = e.target.closest('.btn-kue-reset-row');
        if (resetBtn) {
            e.preventDefault();
            const sId = resetBtn.dataset.id;
            const sName = resetBtn.dataset.name;
            const ok = await Ilmuna.confirm('error', 'Reset Total Status Siswa', `Reset total status kuesioner siswa "${sName}" ke status Belum Mulai? Jawaban & sesi sebelumnya akan dibersihkan.`, 'Reset Total ke Awal', 'Batal');
            if (!ok) return;
            try {
                const res = await apiFetch({ action: 'reset_access', id_akses: sId, status_baru: 'Belum Mulai' }, true);
                if (!res || !res.success) {
                    Ilmuna.toast('error', 'Gagal', (res && res.message) || 'Gagal reset status.');
                    return;
                }
                Ilmuna.toast('success', 'Status Direset', res.message);
                if (res.data && res.data.stats) updateAccessKpis(res.data.stats);
                if (res.data && res.data.row) patchSingleAccessRowInPlace(res.data.row);
            } catch (_) {
                Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
            }
            return;
        }

        const delBtn = e.target.closest('.btn-kue-delete-row');
        if (delBtn) {
            e.preventDefault();
            const dId = delBtn.dataset.id;
            const dName = delBtn.dataset.name;
            const ok = await Ilmuna.confirm('error', 'Hapus Tiket Akses', `Hapus tiket akses kuesioner untuk siswa "${dName}"?`, 'Hapus Tiket', 'Batal');
            if (!ok) return;
            try {
                const res = await apiFetch({ action: 'delete_access', id_akses: dId }, true);
                if (!res || !res.success) {
                    Ilmuna.toast('error', 'Gagal', (res && res.message) || 'Gagal menghapus tiket.');
                    return;
                }
                Ilmuna.toast('success', 'Tiket Dihapus', res.message);
                if (res.data && res.data.stats) updateAccessKpis(res.data.stats);
                removeAccessRowInPlace(dId);
            } catch (_) {
                Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
            }
            return;
        }

        const printSingleBtn = e.target.closest('.btn-kue-print-single');
        if (printSingleBtn) {
            e.preventDefault();
            previewAndPrintKueCards([printSingleBtn.dataset.row]);
            return;
        }

        const sendEmailBtn = e.target.closest('.btn-kue-send-card-email');
        if (sendEmailBtn) {
            e.preventDefault();
            const sId = sendEmailBtn.dataset.id;
            const sName = sendEmailBtn.dataset.name;
            const sEmail = sendEmailBtn.dataset.email;
            if (!sEmail) {
                Ilmuna.toast('warning', 'Gmail Belum Terdaftar', `Siswa "${sName}" belum memiliki alamat Gmail terdaftar di profil siswa.`);
                return;
            }
            const ok = await Ilmuna.confirm('info', 'Kirim Kartu ke Gmail', `Kirimkan berkas PDF Kartu Peserta Kuesioner (A5) ke Gmail "${sEmail}" (${sName})?`, 'Kirim Sekarang', 'Batal');
            if (!ok) return;
            Ilmuna.toast('info', 'Mengirim Email', `Sedang memproses & mengirim kartu ke ${sEmail}...`);
            try {
                const res = await apiFetch({ action: 'send_access_kartu_email', id_akses: sId }, true);
                if (!res || !res.success) {
                    Ilmuna.toast('error', 'Gagal Mengirim', (res && res.message) || 'Gagal mengirim email.');
                    return;
                }
                if (res.data && res.data.pdf_warning) {
                    Ilmuna.toast('warning', 'Terkirim Tanpa PDF', res.message);
                } else {
                    Ilmuna.toast('success', 'Email Terkirim', res.message || 'Kartu peserta PDF A5 berhasil dikirimkan ke Gmail siswa!');
                }
            } catch (_) {
                Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
            }
        }
    });

    document.getElementById('btnKueViolUnfreezeNow')?.addEventListener('click', async function () {
        const idAkses = parseInt(this.dataset.idAkses || '0', 10);
        if (!idAkses) return;
        this.disabled = true;
        try {
            const res = await apiFetch({ action: 'unfreeze_access', id_akses: idAkses }, true);
            if (!res || !res.success) {
                Ilmuna.toast('error', 'Gagal', (res && res.message) || 'Gagal membuka kunci.');
                return;
            }
            Ilmuna.toast('success', 'Kunci Dibuka', res.message);
            closeAccessModal('modalKueViolationLogs');
            if (res.data && res.data.stats) updateAccessKpis(res.data.stats);
            if (res.data && res.data.row) patchSingleAccessRowInPlace(res.data.row);
        } catch (_) {
            Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
        } finally {
            this.disabled = false;
        }
    });

    // CHECKBOX SELECTION & FLOATING BULK ACTIONS BAR
    document.getElementById('checkAllKueAccessRows')?.addEventListener('change', (e) => {
        const checked = e.target.checked;
        document.querySelectorAll('#accessTableBody .kue-access-cb').forEach(cb => {
            cb.checked = checked;
            const tr = cb.closest('tr');
            if (checked) { accessState.selectedRows.add(cb.value); if (tr) tr.classList.add('is-selected'); }
            else { accessState.selectedRows.delete(cb.value); if (tr) tr.classList.remove('is-selected'); }
        });
        updateAccessBulkBar();
    });

    document.addEventListener('change', (e) => {
        const rowCb = e.target.closest('.kue-access-cb');
        if (rowCb) {
            const tr = rowCb.closest('tr');
            if (rowCb.checked) { accessState.selectedRows.add(rowCb.value); if (tr) tr.classList.add('is-selected'); }
            else { accessState.selectedRows.delete(rowCb.value); if (tr) tr.classList.remove('is-selected'); }
            syncAccessCheckAllBox();
            updateAccessBulkBar();
        }
    });

    function clearKueAccessSelection() {
        accessState.selectedRows.clear();
        const checkAll = document.getElementById('checkAllKueAccessRows');
        if (checkAll) checkAll.checked = false;
        document.querySelectorAll('#accessTableBody .kue-access-cb').forEach(cb => {
            cb.checked = false;
            const tr = cb.closest('tr');
            if (tr) tr.classList.remove('is-selected');
        });
        updateAccessBulkBar();
    }

    document.getElementById('btnKueBulkCancel')?.addEventListener('click', clearKueAccessSelection);

    document.getElementById('btnKueBulkUnfreeze')?.addEventListener('click', async () => {
        if (accessState.selectedRows.size === 0) return;
        const ok = await Ilmuna.confirm('warning', 'Buka Kunci Massal', `Buka kunci (Unfreeze) untuk ${accessState.selectedRows.size} siswa terpilih?`, 'Buka Kunci & Izinkan Lanjut', 'Batal');
        if (!ok) return;
        try {
            const res = await apiFetch({
                action: 'bulk_access_action',
                bulk_action_type: 'unfreeze',
                selected_ids: JSON.stringify(Array.from(accessState.selectedRows)),
            }, true);
            if (!res || !res.success) {
                Ilmuna.toast('error', 'Gagal', (res && res.message) || 'Gagal unfreeze massal.');
                return;
            }
            Ilmuna.toast('success', 'Berhasil', res.message);
            clearKueAccessSelection();
            if (res.data && res.data.stats) updateAccessKpis(res.data.stats);
            if (res.data && Array.isArray(res.data.rows)) {
                res.data.rows.forEach(r => patchSingleAccessRowInPlace(r));
            }
        } catch (_) {
            Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
        }
    });

    document.getElementById('btnKueBulkDelete')?.addEventListener('click', async () => {
        if (accessState.selectedRows.size === 0) return;
        const ok = await Ilmuna.confirm('error', 'Hapus Tiket Massal', `Hapus tiket akses kuesioner untuk ${accessState.selectedRows.size} siswa terpilih secara permanen?`, 'Hapus Permanen', 'Batal');
        if (!ok) return;
        try {
            const res = await apiFetch({
                action: 'bulk_access_action',
                bulk_action_type: 'delete',
                selected_ids: JSON.stringify(Array.from(accessState.selectedRows)),
            }, true);
            if (!res || !res.success) {
                Ilmuna.toast('error', 'Gagal', (res && res.message) || 'Gagal menghapus massal.');
                return;
            }
            Ilmuna.toast('success', 'Terhapus', res.message);
            clearKueAccessSelection();
            if (res.data && res.data.stats) updateAccessKpis(res.data.stats);
            if (res.data && Array.isArray(res.data.deleted_ids)) {
                res.data.deleted_ids.forEach(id => removeAccessRowInPlace(id));
            }
        } catch (_) {
            Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
        }
    });

    document.getElementById('btnKueBulkSendEmail')?.addEventListener('click', () => {
        if (accessState.selectedRows.size === 0) return;
        openKueBulkSendKartuModal(Array.from(accessState.selectedRows));
    });

    // MODAL 7: PRATINJAU & CETAK KARTU PESERTA (2-KOLOM A4)
    function buildKueCardHtml(r) {
        if (!r) return '';
        const namaSiswa = r.nama_siswa || r.nama_lengkap || 'Peserta';
        const photoHtml = r.foto
            ? `<img src="../../${esc(r.foto)}" alt="${esc(namaSiswa)}">`
            : '<div style="font-size: 28px; color: #CBD5E1; margin-top: 15px;"><iconify-icon icon="solar:user-bold"></iconify-icon></div><span style="font-size: 10px; color: #94A3B8;">3x4 Foto</span>';
        const jenisUpper = String(r.jenis_instrumen || 'Kuesioner').toUpperCase();

        return '<div class="ilmuna-exam-card">' +
            `<div class="ilmuna-exam-card__header"><div class="ilmuna-exam-card__logo"><iconify-icon icon="solar:diploma-bold"></iconify-icon></div><div class="ilmuna-exam-card__titles"><h4 class="ilmuna-exam-card__inst">ILMUNA LEARN — KARTU PESERTA EXAM</h4><div class="ilmuna-exam-card__type">${esc(jenisUpper)} (EXAM BROWSER) &bull; TAHUN ${esc(r.tahun_pelajaran || '2026/2027')}</div></div></div>` +
            `<div class="ilmuna-exam-card__main"><div class="ilmuna-exam-card__photo">${photoHtml}</div><div class="ilmuna-exam-card__details">` +
            `<div class="ilmuna-exam-card__row"><span class="ilmuna-exam-card__label">No. Peserta:</span><span class="ilmuna-exam-card__val" style="color: #0D7A87; font-family: monospace;">${esc(r.nomor_peserta)}</span></div>` +
            `<div class="ilmuna-exam-card__row"><span class="ilmuna-exam-card__label">Nama Siswa:</span><span class="ilmuna-exam-card__val">${esc(namaSiswa)}</span></div>` +
            `<div class="ilmuna-exam-card__row"><span class="ilmuna-exam-card__label">NIS / NISN:</span><span class="ilmuna-exam-card__val">${esc((r.nis || '-') + ' / ' + (r.nisn || '-'))}</span></div>` +
            `<div class="ilmuna-exam-card__row"><span class="ilmuna-exam-card__label">Rombel Kelas:</span><span class="ilmuna-exam-card__val">${esc(r.nama_kelas)}</span></div>` +
            `<div class="ilmuna-exam-card__row"><span class="ilmuna-exam-card__label">Mata Pelajaran:</span><span class="ilmuna-exam-card__val">${esc(r.nama_mata_pelajaran || 'Umum')}</span></div>` +
            `<div class="ilmuna-exam-card__row"><span class="ilmuna-exam-card__label">Instrumen:</span><span class="ilmuna-exam-card__val">${esc(r.judul_kuesioner || r.judul_asesmen)}</span></div>` +
            '</div></div>' +
            `<div class="ilmuna-exam-card__cred-box"><div class="ilmuna-exam-card__cred-item" style="flex: 1;"><small>Username Login Exam</small><span>@${esc(r.username_ujian)}</span></div><div class="ilmuna-exam-card__cred-item" style="flex: 1; border-left: 1.5px dashed #52B2DC; padding-left: 12px;"><small>Password / PIN Exam</small><span style="color: #0D7A87;">${esc(r.password_ujian)}</span></div></div>` +
            '<div class="ilmuna-exam-card__footer"><div>* Wajib login melalui APK Ilmuna Exam Browser &amp; Token Sesi dari pengawas. Pengisian bersifat anonim.</div><div class="ilmuna-exam-card__sign"><span>Proktor / Pengawas</span><div class="ilmuna-exam-card__sign-line"></div></div></div>' +
            '</div>';
    }

    function previewAndPrintKueCards(rowIds) {
        let targets = [];
        if (rowIds && rowIds.length > 0) {
            targets = rowIds.map(id => accessState.rowMap.get(id)).filter(Boolean);
        } else {
            targets = accessState.loadedRows;
        }
        if (!targets || targets.length === 0) {
            Ilmuna.toast('warning', 'Data Kosong', 'Tidak ada data kartu yang dapat dicetak.');
            return;
        }
        const cardsHtml = targets.map(r => buildKueCardHtml(r)).join('');
        document.getElementById('kuePrintPreviewWrap').innerHTML = cardsHtml;
        document.getElementById('kuePrintCardsList').innerHTML = cardsHtml;
        openAccessModal('modalKuePrintCards');
    }

    document.getElementById('btnKueTriggerPrintAll')?.addEventListener('click', () => previewAndPrintKueCards(null));
    document.getElementById('btnKueBulkPrint')?.addEventListener('click', () => {
        if (accessState.selectedRows.size === 0) return;
        previewAndPrintKueCards(Array.from(accessState.selectedRows));
    });
    document.getElementById('btnKueExecPrint')?.addEventListener('click', () => window.print());
    document.getElementById('btnKueExecPrintFoot')?.addEventListener('click', () => window.print());

    // MODAL 8: KEBIJAKAN KEAMANAN EXAM BROWSER
    document.getElementById('btnOpenKueExambroSettings')?.addEventListener('click', async () => {
        openAccessModal('modalKueExambroSettings');
        try {
            const res = await apiFetch({ action: 'get_exambro_settings' }, true);
            if (res && res.success && res.data) {
                const d = res.data;
                document.getElementById('kueSetWajibExambro').checked = (d.wajib_exambro == 1);
                document.getElementById('kueSetBlokirScreenshot').checked = (d.blokir_screenshot == 1);
                document.getElementById('kueSetBlokirCopyPaste').checked = (d.blokir_copy_paste == 1);
                document.getElementById('kueSetAutoFreeze').checked = (d.auto_freeze_on_leave == 1);
                document.getElementById('kueSetAutoLogout').checked = (d.auto_logout_on_leave == 1);
                document.getElementById('kueSetButuhBukaManual').checked = (d.butuh_buka_manual_admin == 1);
                document.getElementById('kueSetMaksToleransi').value = d.maks_toleransi_pelanggaran ?? 3;
                document.getElementById('kueSetPinPengawas').value = d.pin_pengawas_kiosk || '123456';
            }
        } catch (_) { }
    });

    document.getElementById('btnKueSaveExambroSettings')?.addEventListener('click', async () => {
        const btn = document.getElementById('btnKueSaveExambroSettings');
        btn.disabled = true;
        btn.innerHTML = '<iconify-icon icon="solar:restart-bold" class="ilmuna-spin" width="16"></iconify-icon> Menyimpan...';
        try {
            const res = await apiFetch({
                action: 'save_exambro_settings',
                wajib_exambro: document.getElementById('kueSetWajibExambro').checked ? 1 : 0,
                blokir_screenshot: document.getElementById('kueSetBlokirScreenshot').checked ? 1 : 0,
                blokir_copy_paste: document.getElementById('kueSetBlokirCopyPaste').checked ? 1 : 0,
                auto_freeze_on_leave: document.getElementById('kueSetAutoFreeze').checked ? 1 : 0,
                auto_logout_on_leave: document.getElementById('kueSetAutoLogout').checked ? 1 : 0,
                butuh_buka_manual_admin: document.getElementById('kueSetButuhBukaManual').checked ? 1 : 0,
                maks_toleransi_pelanggaran: document.getElementById('kueSetMaksToleransi').value,
                pin_pengawas_kiosk: document.getElementById('kueSetPinPengawas').value,
            }, true);
            if (!res || !res.success) {
                Ilmuna.toast('error', 'Gagal Menyimpan', (res && res.message) || 'Gagal menyimpan kebijakan.');
                return;
            }
            Ilmuna.toast('success', 'Tersimpan', res.message);
            closeAccessModal('modalKueExambroSettings');
        } catch (_) {
            Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah ke server.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<iconify-icon icon="solar:check-circle-bold" width="16"></iconify-icon> Simpan Kebijakan';
        }
    });

    // DOWNLOAD DAFTAR TOKEN PDF (DIRECT BLOB DOWNLOAD + HTML PRINT FALLBACK)
    function openKuePrintWindow(htmlContent) {
        try {
            const blob = new Blob([htmlContent], { type: 'text/html;charset=utf-8' });
            const blobUrl = URL.createObjectURL(blob);
            const win = window.open(blobUrl, '_blank');
            if (win) {
                win.focus();
                setTimeout(() => { try { URL.revokeObjectURL(blobUrl); } catch (_) { } }, 180000);
                return;
            }
        } catch (_) { }

        let iframe = document.getElementById('ilmunaKueHiddenPrintFrame');
        if (!iframe) {
            iframe = document.createElement('iframe');
            iframe.id = 'ilmunaKueHiddenPrintFrame';
            iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:none;opacity:0.01;';
            document.body.appendChild(iframe);
        }
        const doc = iframe.contentWindow.document;
        doc.open();
        doc.write(htmlContent);
        doc.close();
        setTimeout(() => {
            try { iframe.contentWindow.focus(); iframe.contentWindow.print(); } catch (_) { }
        }, 500);
    }

    async function downloadKueTokenPdfBlob(customKueId) {
        const kueId = (customKueId !== undefined && customKueId !== null) ? parseInt(customKueId, 10) : (accessState.kuesioner_id || 0);
        Ilmuna.toast('info', 'Menyiapkan PDF', 'Sedang menyiapkan berkas PDF Daftar Token Sesi Kuesioner...');

        const fd = new FormData();
        fd.append('action', 'download_access_token_pdf');
        if (kueId > 0) fd.append('kuesioner_id', String(kueId));
        if (accessState.kelas_id > 0) fd.append('kelas_id', String(accessState.kelas_id));
        if (accessState.jenis && accessState.jenis !== 'all') fd.append('jenis', accessState.jenis);

        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 120000);
        try {
            const res = await fetch(API_URL, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            clearTimeout(timeoutId);
            const ct = res.headers.get('content-type') || '';
            if (ct.includes('application/json')) {
                const data = await res.json();
                if (data && data.fallback === 'html_print' && data.html) {
                    openKuePrintWindow(data.html);
                    Ilmuna.toast('info', 'Pratinjau Cetak', 'Membuka dokumen token... Pilih "Simpan sebagai PDF" atau printer Anda.');
                    return;
                }
                throw new Error((data && data.message) || 'Gagal memproses berkas PDF.');
            }
            if (!res.ok) throw new Error(`Gagal mengunduh PDF token (HTTP ${res.status}).`);

            const blob = await res.blob();
            const blobUrl = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.style.display = 'none';
            a.href = blobUrl;
            const timeTag = new Date().toISOString().slice(0, 10);
            a.download = `Daftar_Token_KUESIONER_${kueId > 0 ? 'ID' + kueId + '_' : ''}${timeTag}.pdf`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(() => window.URL.revokeObjectURL(blobUrl), 2500);
            Ilmuna.toast('success', 'Berhasil', 'Berkas PDF Daftar Token Sesi Kuesioner berhasil diunduh!');
        } catch (err) {
            clearTimeout(timeoutId);
            if (err && err.name === 'AbortError') {
                Ilmuna.toast('error', 'Timeout', 'Waktu pembuatan PDF habis (120 detik).');
            } else {
                Ilmuna.toast('error', 'Gagal PDF', err.message || 'Terjadi masalah saat membuat berkas PDF token.');
            }
        }
    }

    document.getElementById('btnKueDownloadTokenPdf')?.addEventListener('click', () => downloadKueTokenPdfBlob(accessState.kuesioner_id || 0));
    document.getElementById('btnKueDownloadTokenFromModal')?.addEventListener('click', () => {
        const selId = parseInt(document.getElementById('kueTokenTargetSelect')?.value || '0', 10);
        downloadKueTokenPdfBlob(selId);
    });

    // MODAL 10: KIRIM MASSAL KARTU PESERTA KE GMAIL (LIVE QUEUE ANTI-TIMEOUT)
    const kueBulkSendState = {
        targets: [],
        isRunning: false,
        stopRequested: false,
        customSelectedIds: null,
    };

    const kueBulkJenisEl = document.getElementById('kueBulkSendJenis');
    const kueBulkKelasEl = document.getElementById('kueBulkSendKelas');
    const kueBulkInstrEl = document.getElementById('kueBulkSendInstrumen');
    const btnStartKueBulk = document.getElementById('btnStartKueBulkSendKartu');
    const btnStartKueTxt = document.getElementById('btnStartKueBulkSendText');
    const btnStopKueBulk = document.getElementById('btnStopKueBulkSendKartu');
    const btnCloseKueBulk = document.getElementById('btnCloseKueBulkSendKartu');

    function populateKueBulkSendInstrOptions() {
        if (!kueBulkInstrEl) return;
        const jenis = kueBulkJenisEl ? kueBulkJenisEl.value : 'all';
        const kelasId = kueBulkKelasEl ? parseInt(kueBulkKelasEl.value, 10) : 0;
        const source = state.allInstruments.length ? state.allInstruments : state.masterList;
        const filtered = source.filter(k => {
            if (jenis !== 'all' && k.jenis_instrumen !== jenis) return false;
            if (kelasId > 0 && !(k.classes || []).some(c => parseInt(c.id_kelas, 10) === kelasId)) return false;
            return true;
        });
        kueBulkInstrEl.innerHTML = `<option value="0">Semua Instrumen (${filtered.length} paket tersedia)</option>` +
            filtered.map(k => `<option value="${k.id}">#${k.id} - [${esc(k.jenis_instrumen)}] ${esc(k.judul)}</option>`).join('');
    }

    async function refreshKueBulkSendPreview() {
        const elTotal = document.getElementById('kueBulkStatTotal');
        const elValid = document.getElementById('kueBulkStatValid');
        const elMissing = document.getElementById('kueBulkStatMissing');
        const elMissBox = document.getElementById('kueBulkSendMissingBox');
        const elBreak = document.getElementById('kueBulkSendTypeBreakdown');

        if (elTotal) elTotal.textContent = '...';
        if (elValid) elValid.textContent = '...';
        if (elMissing) elMissing.textContent = '...';
        if (btnStartKueBulk) btnStartKueBulk.disabled = true;
        if (btnStartKueTxt) btnStartKueTxt.textContent = 'Memuat target...';

        const payload = { action: 'preview_bulk_send_access_kartu' };
        if (kueBulkSendState.customSelectedIds && kueBulkSendState.customSelectedIds.length > 0) {
            payload.selected_ids = JSON.stringify(kueBulkSendState.customSelectedIds);
        } else {
            payload.jenis = kueBulkJenisEl ? kueBulkJenisEl.value : 'all';
            payload.id_kelas = kueBulkKelasEl ? kueBulkKelasEl.value : '0';
            payload.id_kuesioner = kueBulkInstrEl ? kueBulkInstrEl.value : '0';
        }

        try {
            const res = await apiFetch(payload, true);
            if (!res || !res.success || !res.data) {
                kueBulkSendState.targets = [];
                if (elTotal) elTotal.textContent = '0';
                if (elValid) elValid.textContent = '0';
                if (elMissing) elMissing.textContent = '0';
                if (btnStartKueTxt) btnStartKueTxt.textContent = 'Mulai Kirim ke Gmail';
                Ilmuna.toast('error', 'Gagal', (res && res.message) || 'Gagal memuat target pengiriman.');
                return;
            }
            const d = res.data;
            kueBulkSendState.targets = Array.isArray(d.targets) ? d.targets : [];
            if (elTotal) elTotal.textContent = Number(d.total_tickets || 0).toLocaleString('id-ID');
            if (elValid) elValid.textContent = Number(d.valid_email_count || 0).toLocaleString('id-ID');
            if (elMissing) elMissing.textContent = Number(d.missing_email_count || 0).toLocaleString('id-ID');

            if (elBreak) {
                const cb = d.counts_by_jenis || {};
                const parts = [];
                if (cb.Kuesioner > 0) parts.push(`<strong>Kuesioner:</strong> ${cb.Kuesioner}`);
                if (cb.Angket > 0) parts.push(`<strong>Angket:</strong> ${cb.Angket}`);
                if (cb.Survey > 0) parts.push(`<strong>Survey:</strong> ${cb.Survey}`);
                if (parts.length) {
                    elBreak.innerHTML = 'Rincian siap kirim &mdash; ' + parts.join(' &bull; ');
                    elBreak.style.display = 'block';
                } else {
                    elBreak.style.display = 'none';
                }
            }

            if (elMissBox) {
                if ((d.missing_email_count || 0) > 0) {
                    const samples = (d.missing_samples && d.missing_samples.length)
                        ? ': ' + d.missing_samples.map(esc).join(', ') + (d.missing_email_count > d.missing_samples.length ? ', dst.' : '.')
                        : '.';
                    elMissBox.innerHTML = `<strong>Perhatian:</strong> ${d.missing_email_count} tiket akan dilewati karena profil siswa belum memiliki alamat Gmail valid${samples}`;
                    elMissBox.style.display = 'block';
                } else {
                    elMissBox.style.display = 'none';
                }
            }

            const validCnt = kueBulkSendState.targets.length;
            if (btnStartKueBulk) btnStartKueBulk.disabled = (validCnt === 0 || kueBulkSendState.isRunning);
            if (btnStartKueTxt) {
                btnStartKueTxt.textContent = validCnt > 0 ? `Kirim Sekarang (${validCnt} Gmail)` : 'Tidak Ada Target Gmail Valid';
            }
        } catch (_) {
            kueBulkSendState.targets = [];
            if (btnStartKueBulk) btnStartKueBulk.disabled = true;
            if (btnStartKueTxt) btnStartKueTxt.textContent = 'Gagal Memuat Target';
            Ilmuna.toast('error', 'Koneksi Gagal', 'Koneksi bermasalah saat memuat daftar target email.');
        }
    }

    function openKueBulkSendKartuModal(customIds) {
        if (kueBulkSendState.isRunning) {
            openAccessModal('modalKueBulkSendKartu');
            return;
        }
        const filterCtrl = document.getElementById('kueBulkSendFilterControls');
        const selBanner = document.getElementById('kueBulkSendSelectionBanner');
        const selText = document.getElementById('kueBulkSendSelectionText');
        const progWrap = document.getElementById('kueBulkSendProgressWrap');
        const relayWarn = document.getElementById('kueBulkSendRelayWarnBox');

        if (progWrap) progWrap.style.display = 'none';
        if (relayWarn) relayWarn.style.display = 'none';

        if (Array.isArray(customIds) && customIds.length > 0) {
            kueBulkSendState.customSelectedIds = customIds;
            if (filterCtrl) filterCtrl.style.display = 'none';
            if (selBanner) selBanner.style.display = 'flex';
            if (selText) selText.innerHTML = `Mengirim <strong>${customIds.length} tiket terpilih</strong> dari tabel.`;
        } else {
            kueBulkSendState.customSelectedIds = null;
            if (filterCtrl) filterCtrl.style.display = 'block';
            if (selBanner) selBanner.style.display = 'none';
            if (kueBulkJenisEl) kueBulkJenisEl.value = accessState.jenis || 'all';
            if (kueBulkKelasEl) kueBulkKelasEl.value = accessState.kelas_id > 0 ? String(accessState.kelas_id) : '0';
            populateKueBulkSendInstrOptions();
            if (kueBulkInstrEl && accessState.kuesioner_id > 0) {
                if (kueBulkInstrEl.querySelector(`option[value="${accessState.kuesioner_id}"]`)) {
                    kueBulkInstrEl.value = String(accessState.kuesioner_id);
                }
            }
        }
        openAccessModal('modalKueBulkSendKartu');
        refreshKueBulkSendPreview();
    }

    document.getElementById('btnOpenKueBulkSendKartu')?.addEventListener('click', () => openKueBulkSendKartuModal(null));
    document.getElementById('btnKueBulkSwitchToFilter')?.addEventListener('click', () => {
        if (!kueBulkSendState.isRunning) openKueBulkSendKartuModal(null);
    });
    kueBulkJenisEl?.addEventListener('change', () => {
        if (kueBulkSendState.isRunning) return;
        populateKueBulkSendInstrOptions();
        refreshKueBulkSendPreview();
    });
    kueBulkKelasEl?.addEventListener('change', () => {
        if (kueBulkSendState.isRunning) return;
        populateKueBulkSendInstrOptions();
        refreshKueBulkSendPreview();
    });
    kueBulkInstrEl?.addEventListener('change', () => {
        if (!kueBulkSendState.isRunning) refreshKueBulkSendPreview();
    });

    btnStopKueBulk?.addEventListener('click', () => {
        if (!kueBulkSendState.isRunning) return;
        kueBulkSendState.stopRequested = true;
        btnStopKueBulk.disabled = true;
        const lbl = document.getElementById('kueBulkSendProgressLabel');
        if (lbl) lbl.textContent = 'Menghentikan setelah pengiriman saat ini selesai...';
    });

    btnStartKueBulk?.addEventListener('click', async () => {
        if (kueBulkSendState.isRunning || !kueBulkSendState.targets.length) return;
        const total = kueBulkSendState.targets.length;
        const ok = await Ilmuna.confirm('info', 'Konfirmasi Kirim Massal Gmail', `Mulai kirim berkas PDF A5 Kartu Peserta ke ${total} alamat Gmail siswa secara bertahap? Jangan tutup halaman sampai proses selesai.`, `Mulai Kirim (${total})`, 'Batal');
        if (!ok) return;

        kueBulkSendState.isRunning = true;
        kueBulkSendState.stopRequested = false;

        const progWrap = document.getElementById('kueBulkSendProgressWrap');
        const progBar = document.getElementById('kueBulkSendProgressBar');
        const progPct = document.getElementById('kueBulkSendProgressPct');
        const progLbl = document.getElementById('kueBulkSendProgressLabel');
        const elOk = document.getElementById('kueBulkSentOk');
        const elFail = document.getElementById('kueBulkSentFail');
        const elLeft = document.getElementById('kueBulkSentLeft');
        const elQuota = document.getElementById('kueBulkQuotaBadge');
        const logList = document.getElementById('kueBulkSendLogList');
        const relayWarn = document.getElementById('kueBulkSendRelayWarnBox');

        if (progWrap) progWrap.style.display = 'block';
        if (progBar) progBar.style.width = '0%';
        if (progPct) progPct.textContent = '0%';
        if (elOk) elOk.textContent = '0';
        if (elFail) elFail.textContent = '0';
        if (elLeft) elLeft.textContent = String(total);
        if (logList) logList.innerHTML = '';
        if (relayWarn) relayWarn.style.display = 'none';

        btnStartKueBulk.disabled = true;
        if (btnStopKueBulk) { btnStopKueBulk.style.display = 'inline-flex'; btnStopKueBulk.disabled = false; }
        if (btnCloseKueBulk) btnCloseKueBulk.disabled = true;
        if (kueBulkJenisEl) kueBulkJenisEl.disabled = true;
        if (kueBulkKelasEl) kueBulkKelasEl.disabled = true;
        if (kueBulkInstrEl) kueBulkInstrEl.disabled = true;

        let okCount = 0;
        let failCount = 0;
        let pdfWarnShown = false;
        const queue = kueBulkSendState.targets.slice();

        function appendKueLogItem(item, status, detailMsg) {
            if (!logList) return;
            const badgeColor = status === 'ok' ? '#059669' : (status === 'warn' ? '#D97706' : '#DC2626');
            const badgeBg = status === 'ok' ? '#ECFDF5' : (status === 'warn' ? '#FEF3C7' : '#FEF2F2');
            const statusTxt = status === 'ok' ? 'PDF A5 Terkirim' : (status === 'warn' ? 'Terkirim (Tanpa PDF)' : 'Gagal');
            const rowEl = document.createElement('div');
            rowEl.style.cssText = 'background:#FFFFFF;border:1px solid #E2E8F0;border-radius:8px;padding:7px 10px;font-size:11.5px;display:flex;justify-content:space-between;align-items:flex-start;gap:8px;flex-wrap:wrap;';
            rowEl.innerHTML =
                `<div style="min-width:0;flex:1;">
                    <div style="font-weight:700;color:#1D3B5E;word-break:break-word;">${esc(item.nama_siswa)} <span style="font-weight:500;color:#64748B;">(${esc(item.nama_kelas)})</span></div>
                    <div style="font-size:11px;color:#475569;word-break:break-all;">${esc(item.gmail)} &bull; <span style="color:#0D7A87;font-weight:700;">${esc(item.jenis_label)}</span></div>
                    ${detailMsg ? `<div style="font-size:10.5px;color:${badgeColor};margin-top:2px;">${esc(detailMsg)}</div>` : ''}
                </div>
                <span style="background:${badgeBg};color:${badgeColor};font-weight:700;padding:2px 8px;border-radius:999px;font-size:10.5px;white-space:nowrap;">${statusTxt}</span>`;
            logList.prepend(rowEl);
        }

        function finishQueue(stopped) {
            kueBulkSendState.isRunning = false;
            if (btnStopKueBulk) btnStopKueBulk.style.display = 'none';
            if (btnCloseKueBulk) btnCloseKueBulk.disabled = false;
            if (kueBulkJenisEl) kueBulkJenisEl.disabled = false;
            if (kueBulkKelasEl) kueBulkKelasEl.disabled = false;
            if (kueBulkInstrEl) kueBulkInstrEl.disabled = false;
            btnStartKueBulk.disabled = false;
            if (progLbl) {
                progLbl.textContent = stopped
                    ? `Dihentikan oleh pengguna (${okCount} berhasil, ${failCount} gagal).`
                    : `Selesai! ${okCount} berhasil dikirim, ${failCount} gagal.`;
            }
            if (okCount > 0) {
                Ilmuna.toast('success', 'Pengiriman Selesai', `${okCount} kartu peserta berhasil dikirim ke Gmail siswa.`);
            }
        }

        async function processIndex(idx) {
            if (kueBulkSendState.stopRequested || idx >= total) {
                finishQueue(kueBulkSendState.stopRequested);
                return;
            }
            const item = queue[idx];
            if (progLbl) progLbl.textContent = `Mengirim (${idx + 1}/${total}): ${item.nama_siswa}...`;

            try {
                const res = await apiFetch({ action: 'send_access_kartu_email', id_akses: item.id_akses }, true);
                const data = (res && res.data) ? res.data : {};
                if (data.sent_via && elQuota) {
                    elQuota.textContent = 'Jalur: ' + data.sent_via;
                    elQuota.style.display = 'inline-block';
                }
                if (res && res.success) {
                    okCount++;
                    if (data.pdf_warning) {
                        appendKueLogItem(item, 'warn', res.message);
                        if (!pdfWarnShown && relayWarn) {
                            pdfWarnShown = true;
                            relayWarn.innerHTML = '<strong>Google Apps Script Relay Versi Lama:</strong> Email terkirim namun lampiran PDF A5 memerlukan pembaruan Apps Script Relay.';
                            relayWarn.style.display = 'block';
                        }
                    } else {
                        appendKueLogItem(item, 'ok', '');
                    }
                } else {
                    failCount++;
                    appendKueLogItem(item, 'fail', (res && res.message) || 'Gagal mengirim email.');
                }
            } catch (_) {
                failCount++;
                appendKueLogItem(item, 'fail', 'Koneksi terputus / timeout ke server.');
            }

            const done = idx + 1;
            const pct = Math.round((done / total) * 100);
            if (progBar) progBar.style.width = pct + '%';
            if (progPct) progPct.textContent = pct + '%';
            if (elOk) elOk.textContent = String(okCount);
            if (elFail) elFail.textContent = String(failCount);
            if (elLeft) elLeft.textContent = String(Math.max(0, total - done));

            setTimeout(() => processIndex(idx + 1), 250);
        }

        processIndex(0);
    });



    // =========================================================================
    // TAB 4: REKAP & ANALISIS PSIKOMETRIK + KALKULATOR N-GAIN SCORE
    // =========================================================================
    function switchAnalyticsSubView(sub) {
        state.analyticsView = sub;
        document.querySelectorAll('#anaSubViewPills .ilmuna-pill-btn').forEach(b => {
            b.classList.toggle('is-active', b.dataset.sub === sub);
        });
        const isNgain = (sub === 'ngain');
        document.getElementById('anaSingleActions').style.display = isNgain ? 'none' : '';
        document.getElementById('anaSingleFilters').style.display = isNgain ? 'none' : '';
        document.getElementById('analyticsContainer').style.display = isNgain ? 'none' : '';

        document.getElementById('anaNgainActions').style.display = isNgain ? '' : 'none';
        document.getElementById('anaNgainFilters').style.display = isNgain ? '' : 'none';
        document.getElementById('ngainContainer').style.display = isNgain ? '' : 'none';

        if (isNgain) {
            syncNGainSelectors();
            const preId = parseInt(document.getElementById('ngainSelectPre')?.value || '0', 10);
            const postId = parseInt(document.getElementById('ngainSelectPost')?.value || '0', 10);
            if (preId > 0 && postId > 0) loadNGainAnalytics();
        } else {
            loadAnalytics();
        }
    }
    document.querySelectorAll('#anaSubViewPills .ilmuna-pill-btn').forEach(b => {
        b.addEventListener('click', () => switchAnalyticsSubView(b.dataset.sub));
    });

    document.getElementById('anaFilterKelas')?.addEventListener('change', () => { syncKuesionerSelectors(); loadAnalytics(); });
    document.getElementById('anaSelectKuesioner')?.addEventListener('change', (e) => {
        state.selectedKuesionerId = parseInt(e.target.value, 10) || 0;
        loadAnalytics();
    });
    document.getElementById('btnRefreshAnalytics')?.addEventListener('click', loadAnalytics);
    document.getElementById('btnExportResultsXlsx')?.addEventListener('click', function () {
        const kueId = parseInt(document.getElementById('anaSelectKuesioner').value || '0', 10);
        const clsId = parseInt(document.getElementById('anaFilterKelas').value || '0', 10);
        if (!kueId) { Ilmuna.toast('warning', 'Pilih Instrumen', 'Pilih instrumen kuesioner terlebih dahulu.'); return; }
        downloadKuesionerBlob(
            { action: 'export_results_xlsx', kuesioner_id: kueId, kelas_id: clsId },
            `Hasil_Analisis_Kuesioner_${kueId}.xlsx`,
            this
        );
    });

    // N-Gain Listeners
    document.getElementById('ngainFilterKelas')?.addEventListener('change', () => { syncNGainSelectors(); });
    document.getElementById('ngainSelectPost')?.addEventListener('change', (e) => {
        const postId = parseInt(e.target.value || '0', 10);
        const postObj = state.masterList.find(k => parseInt(k.id, 10) === postId);
        if (postObj) {
            if (postObj.id_kuesioner_pretest) {
                const preSel = document.getElementById('ngainSelectPre');
                if (preSel && Array.from(preSel.options).some(o => parseInt(o.value, 10) === parseInt(postObj.id_kuesioner_pretest, 10))) {
                    preSel.value = String(postObj.id_kuesioner_pretest);
                }
            }
            const smInput = document.getElementById('ngainSkorMaks');
            if (smInput && postObj.skor_maks_efektif) {
                smInput.placeholder = `Otomatis (${postObj.skor_maks_efektif})`;
            }
        }
    });
    document.getElementById('btnCalcNGain')?.addEventListener('click', loadNGainAnalytics);
    document.getElementById('btnExportNGainXlsx')?.addEventListener('click', function () {
        const preId = parseInt(document.getElementById('ngainSelectPre')?.value || '0', 10);
        const postId = parseInt(document.getElementById('ngainSelectPost')?.value || '0', 10);
        const clsId = parseInt(document.getElementById('ngainFilterKelas')?.value || '0', 10);
        const smVal = (document.getElementById('ngainSkorMaks')?.value || '').trim();
        const basis = document.getElementById('ngainBasis')?.value || 'skor';
        if (!preId || !postId) {
            Ilmuna.toast('warning', 'Pilih Pre & Post', 'Pilih instrumen Pre-Test dan Post-Test terlebih dahulu.');
            return;
        }
        const params = {
            action: 'export_ngain_xlsx',
            pre_kuesioner_id: preId,
            post_kuesioner_id: postId,
            kelas_id: clsId,
            basis,
        };
        if (smVal !== '' && parseFloat(smVal) > 0) params.skor_maks = smVal;
        downloadKuesionerBlob(params, `Laporan_NGain_${preId}_vs_${postId}.xlsx`, this);
    });

    async function loadNGainAnalytics() {
        const preId = parseInt(document.getElementById('ngainSelectPre')?.value || '0', 10);
        const postId = parseInt(document.getElementById('ngainSelectPost')?.value || '0', 10);
        const clsId = parseInt(document.getElementById('ngainFilterKelas')?.value || '0', 10);
        const smRaw = (document.getElementById('ngainSkorMaks')?.value || '').trim();
        const basis = document.getElementById('ngainBasis')?.value || 'skor';
        const box = document.getElementById('ngainContainer');

        if (!preId || !postId) {
            Ilmuna.toast('warning', 'Pilih Instrumen', 'Pilih instrumen Pre-Test dan Post-Test untuk menghitung N-Gain Score.');
            return;
        }

        const params = {
            action: 'get_ngain',
            pre_kuesioner_id: preId,
            post_kuesioner_id: postId,
            kelas_id: clsId,
            basis,
        };
        if (smRaw !== '' && parseFloat(smRaw) > 0) params.skor_maks = smRaw;

        const res = await apiFetch(params);
        if (!res.success || !res.data) {
            box.innerHTML = `<div class="kue-card"><div class="kue-empty">${esc(res.message || 'Gagal menghitung N-Gain Score.')}</div></div>`;
            return;
        }
        const d = res.data;
        const s = d.summary;
        const unit = (d.basis === 'persen') ? '%' : '';
        const smUsed = d.skor_maks ?? 100;

        const rowsHtml = (d.rows || []).length ? d.rows.map((r, i) => `
            <tr>
                <td>${r.no ?? (i + 1)}</td>
                <td><strong>${esc(r.responden_anonim)}</strong><div style="font-size:11px; color:#64748B;">${esc(r.nama_kelas)}</div></td>
                <td><span class="kue-mono">${r.skor_pre}${unit}</span></td>
                <td><span class="kue-mono">${r.skor_post}${unit}</span></td>
                <td style="font-weight:700; color:${r.selisih >= 0 ? '#059669' : '#DC2626'};">${r.selisih > 0 ? '+' : ''}${r.selisih}${unit}</td>
                <td><strong>${r.ngain !== null && r.ngain !== undefined ? r.ngain : 'N/A'}</strong></td>
                <td><strong>${r.ngain_persen !== null && r.ngain_persen !== undefined ? r.ngain_persen + '%' : 'N/A'}</strong></td>
                <td><span class="kue-badge" style="background:${esc(r.warna_gain)}1A; color:${esc(r.warna_gain)};">${esc(r.kategori_gain)}</span></td>
                <td><span class="kue-badge" style="background:${esc(r.warna_efektivitas)}1A; color:${esc(r.warna_efektivitas)};">${esc(r.kategori_efektivitas)}</span></td>
            </tr>`).join('') : '<tr><td colspan="9" class="kue-empty">Belum ada responden yang menyelesaikan kedua instrumen (Pre-Test dan Post-Test) pada filter kelas ini.</td></tr>';

        const distItems = [
            { label: 'Tinggi (g ≥ 0,70)', count: s.dist_tinggi || 0, pct: s.pct_tinggi || 0, color: '#059669' },
            { label: 'Sedang (0,30 ≤ g < 0,70)', count: s.dist_sedang || 0, pct: s.pct_sedang || 0, color: '#D97706' },
            { label: 'Rendah (g < 0,30)', count: s.dist_rendah || 0, pct: s.pct_rendah || 0, color: '#DC2626' },
        ];

        box.innerHTML = `
            <div class="kue-card">
                <div class="kue-ngain-formula-box">
                    <div>
                        <strong>Pre-Test:</strong> ${esc(d.pre_kuesioner.judul)} &nbsp;→&nbsp;
                        <strong>Post-Test:</strong> ${esc(d.post_kuesioner.judul)}
                    </div>
                    <span class="kue-mono">g = (S_post − S_pre) / (${smUsed}${unit} − S_pre)</span>
                </div>
                <div class="kue-summary-strip">
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">Responden Berpasangan</div>
                        <div class="kue-metric-val">${s.total_berpasangan} Siswa</div>
                        <div class="kue-metric-sub">Pre &amp; Post Selesai (Mode Anonim)</div>
                    </div>
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">Rata-rata Pre → Post</div>
                        <div class="kue-metric-val" style="font-size:19px;">${s.mean_pre}${unit} → ${s.mean_post}${unit}</div>
                        <div class="kue-metric-sub">Selisih Δ = <strong>${s.mean_selisih > 0 ? '+' : ''}${s.mean_selisih}${unit}</strong> • S_maks = ${smUsed}${unit}</div>
                    </div>
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">Rata-rata N-Gain (g)</div>
                        <div class="kue-metric-val" style="color:${esc(s.warna_gain)};">${s.total_berpasangan > 0 ? s.mean_ngain : 'N/A'}</div>
                        <div class="kue-metric-sub">Kategori Gain: <strong style="color:${esc(s.warna_gain)};">${esc(s.kategori_gain)}</strong> (Hake, 1999)</div>
                    </div>
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">N-Gain Persentase (%)</div>
                        <div class="kue-metric-val" style="color:${esc(s.warna_efektivitas)};">${s.total_berpasangan > 0 ? s.mean_ngain_persen + '%' : 'N/A'}</div>
                        <div class="kue-metric-sub">Tafsiran: <strong style="color:${esc(s.warna_efektivitas)};">${esc(s.kategori_efektivitas)}</strong></div>
                    </div>
                </div>
                <div class="kue-card-head"><div class="kue-card-title"><iconify-icon icon="solar:chart-bold" width="18" style="color:#0D7A87;"></iconify-icon> Distribusi Kategori N-Gain Hake (${s.total_berpasangan} Responden)</div></div>
                <div class="kue-dim-grid">
                    ${distItems.map(it => `
                        <div class="kue-dim-card">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                <strong style="color:#1D3B5E; font-size:13px;">${it.label}</strong>
                                <span class="kue-badge" style="background:${it.color}1A; color:${it.color};">${it.count} (${it.pct}%)</span>
                            </div>
                            <div class="kue-bar-track"><div class="kue-bar-fill" style="width:${it.pct}%; background:${it.color};"></div></div>
                        </div>`).join('')}
                </div>
            </div>

            <div class="kue-card">
                <div class="kue-card-head">
                    <div class="kue-card-title"><iconify-icon icon="solar:users-group-rounded-bold" width="18" style="color:#0D7A87;"></iconify-icon> Tabel Perhitungan N-Gain Per Responden (Anonim)</div>
                    <span class="kue-badge kue-badge--slate">Min: ${s.total_berpasangan > 0 ? s.min_ngain : '-'} • Max: ${s.total_berpasangan > 0 ? s.max_ngain : '-'}</span>
                </div>
                <div class="kue-table-wrap">
                    <table class="kue-table">
                        <thead>
                            <tr>
                                <th width="42">No</th>
                                <th>Responden (Anonim) &amp; Kelas</th>
                                <th>Skor Pre</th>
                                <th>Skor Post</th>
                                <th>Selisih (Δ)</th>
                                <th>N-Gain (g)</th>
                                <th>N-Gain (%)</th>
                                <th>Kategori Gain</th>
                                <th>Efektivitas</th>
                            </tr>
                        </thead>
                        <tbody>${rowsHtml}</tbody>
                    </table>
                </div>
            </div>
        `;
    }

    async function loadAnalytics() {
        const kueId = parseInt(document.getElementById('anaSelectKuesioner')?.value || state.selectedKuesionerId || '0', 10);
        const clsId = parseInt(document.getElementById('anaFilterKelas')?.value || '0', 10);
        const box = document.getElementById('analyticsContainer');
        if (!kueId) return;

        const res = await apiFetch({ action: 'get_analytics', kuesioner_id: kueId, kelas_id: clsId });
        if (!res.success || !res.data) {
            box.innerHTML = '<div class="kue-card"><div class="kue-empty">Data analisis belum tersedia.</div></div>';
            return;
        }
        const d = res.data;
        const s = d.summary;

        const npsTile = s.nps ? `
            <div class="kue-metric-tile">
                <div class="kue-metric-label">Net Promoter Score (NPS)</div>
                <div class="kue-metric-val" style="color:${s.nps.score >= 30 ? '#059669' : (s.nps.score >= 0 ? '#D97706' : '#DC2626')};">${s.nps.score > 0 ? '+' : ''}${s.nps.score}</div>
                <div class="kue-metric-sub"><strong>${esc(s.nps.kategori)}</strong> • Pro ${s.nps.pct_pro}% | Pas ${s.nps.pct_pas}% | Det ${s.nps.pct_det}%</div>
            </div>` : '';

        const alphaVal = s.cronbach_alpha;
        const alphaColor = alphaVal === null ? '#64748B' : (alphaVal >= 0.70 ? '#059669' : (alphaVal >= 0.60 ? '#D97706' : '#DC2626'));
        const meanDetail = s.is_multi_scale
            ? `Skor ${s.avg_skor_total ?? 0}/${s.skor_maksimal_ngain ?? 100} • Mean ${s.avg_skor}`
            : `Mean ${s.avg_skor}`;

        const dimHtml = (d.dimensi || []).map(dm => `
            <div class="kue-dim-card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
                    <strong style="color:#1D3B5E; font-size:13px;">${esc(dm.dimensi)}</strong>
                    <span class="kue-badge" style="background:${esc(dm.warna)}1A; color:${esc(dm.warna)};">${dm.persen}%</span>
                </div>
                <div class="kue-bar-track"><div class="kue-bar-fill" style="width:${dm.persen}%; background:${esc(dm.warna)};"></div></div>
                <div style="display:flex; justify-content:space-between; font-size:11.5px; color:#64748B; margin-top:6px;">
                    <span>${dm.jumlah_butir} butir • Mean: ${dm.rata_rata}</span>
                    <span style="font-weight:700; color:${esc(dm.warna)};">${esc(dm.kategori)}</span>
                </div>
            </div>
        `).join('');

        const itemsDistHtml = (d.items || []).map(it => {
            let bodyDist = '';
            if (it.input_mode === 'text') {
                bodyDist = (it.isian_terbuka || []).length
                    ? it.isian_terbuka.map(op => `<div style="padding:7px 10px; background:#F8FAFC; border-left:3px solid #0D7A87; border-radius:6px; margin-bottom:6px; font-size:12.5px;"><strong>${esc(op.siswa)} (${esc(op.nama_kelas)}):</strong> ${esc(op.teks)}</div>`).join('')
                    : '<div style="font-size:12px; color:#94A3B8;">Belum ada tanggapan teks.</div>';
            } else if (it.input_mode === 'ranking') {
                const sorted = [...(it.distribusi || [])].sort((a, b) => b.borda_score - a.borda_score);
                bodyDist = sorted.map((op, rk) => `<div style="display:flex; align-items:center; justify-content:space-between; padding:6px 10px; background:#F8FAFC; border-radius:8px; margin-bottom:5px; font-size:12px;">
                    <span><strong>#${rk + 1}</strong> ${esc(op.label)}</span>
                    <span class="kue-badge kue-badge--gold">Skor Borda: ${op.borda_score} • Rata-rata Rank: ${op.avg_rank ?? '-'}</span>
                </div>`).join('');
            } else {
                bodyDist = (it.distribusi || []).map(op => `
                    <div style="display:grid; grid-template-columns: 185px 1fr 78px; align-items:center; gap:8px; margin-bottom:5px; font-size:12px;">
                        <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="${esc(op.label)}"><strong>${esc(op.kode)}</strong> ${esc(op.label)}</span>
                        <div class="kue-bar-track"><div class="kue-bar-fill" style="width:${op.percent}%; background:#0D7A87;"></div></div>
                        <span style="text-align:right; font-weight:700; color:#334155;">${op.count} (${op.percent}%)</span>
                    </div>`).join('');
            }

            return `<div class="kue-item-box" style="border-left-color:${esc(it.warna)};">
                <div class="kue-item-top">
                    <div class="kue-item-meta">
                        <span class="kue-mono">P${it.nomor_urut}</span>
                        <span class="kue-badge kue-badge--navy">${esc(it.aspek_dimensi)}</span>
                        <span class="kue-badge kue-badge--slate">${esc(it.nama_skala)}</span>
                        ${it.arah_pernyataan === 'Unfavorable' ? '<span class="kue-badge kue-badge--rose">Reverse (-)</span>' : ''}
                    </div>
                    <div style="font-size:12px; font-weight:700; color:${esc(it.warna)};">
                        ${it.mean !== null ? `Mean: ${it.mean} ${it.sd !== null ? '(SD ' + it.sd + ')' : ''} • ${it.persen}% (${esc(it.kategori)})` : `${it.total_jawaban} Jawaban`}
                    </div>
                </div>
                <div class="kue-item-text">${esc(it.teks_pernyataan)}</div>
                <div>${bodyDist}</div>
            </div>`;
        }).join('');

        const respRows = (d.responden || []).length ? d.responden.map((r, i) => `
            <tr>
                <td>${i + 1}</td>
                <td><strong>${esc(r.nama_lengkap)}</strong><div style="font-size:11px; color:#64748B;">${esc(r.nama_kelas)} • ${esc(r.nis)}</div></td>
                <td><span class="kue-badge kue-badge--slate">${esc(r.sumber_pengisian)}</span></td>
                <td>${r.total_terjawab}/${r.total_item}</td>
                <td><strong>${r.skor_total}</strong> / ${r.skor_maksimal} (Mean ${r.rata_rata_skor})</td>
                <td><span class="kue-badge" style="background:${esc(r.warna_kategori)}1A; color:${esc(r.warna_kategori)};">${r.skor_persen}% • ${esc(r.kategori_interpretasi)}</span></td>
                <td>
                    <button type="button" class="kue-icon-btn btn-view-resp" data-kue="${d.kuesioner.id}" data-siswa="${r.id_siswa}" title="Rincian Jawaban"><iconify-icon icon="solar:eye-bold" width="16"></iconify-icon></button>
                </td>
            </tr>`).join('') : '<tr><td colspan="7" class="kue-empty">Belum ada responden yang menyelesaikan pengisian pada filter kelas ini.</td></tr>';

        const perSkalaHtml = (d.per_skala || []).length ? (d.per_skala || []).map(ps => `
            <div class="kue-dim-card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
                    <strong style="color:#1D3B5E; font-size:13px;">${esc(ps.nama_skala)}</strong>
                    <span class="kue-badge" style="background:${esc(ps.badge_color || '#0D7A87')}1A; color:${esc(ps.badge_color || '#0D7A87')};">${ps.persen !== null ? ps.persen + '%' : 'Non-Skor'}</span>
                </div>
                ${ps.persen !== null ? `<div class="kue-bar-track"><div class="kue-bar-fill" style="width:${ps.persen}%; background:${esc(ps.warna)};"></div></div>` : ''}
                <div style="display:flex; justify-content:space-between; font-size:11.5px; color:#64748B; margin-top:6px;">
                    <span>${ps.jumlah_butir} butir${ps.rata_rata !== null ? ' • Mean: ' + ps.rata_rata : ''}</span>
                    <span style="font-weight:700; color:${esc(ps.warna)};">${esc(ps.kategori)}</span>
                </div>
            </div>
        `).join('') : '';

        const activeScalesBadges = (d.kuesioner.scales || []).map(sc =>
            `<span class="kue-badge" style="background:${esc(sc.color || '#0D7A87')}1A; color:${esc(sc.color || '#0D7A87')};">${esc(sc.name || sc.short_name || '')}</span>`
        ).join('');

        box.innerHTML = `
            <div class="kue-card">
                ${activeScalesBadges ? `<div class="kue-items-scales-bar" style="background:#FAFCFF;">
                    <div class="kue-items-scale-chips">
                        <span style="font-size:11.5px; font-weight:700; color:#475569;">Skala Aktif pada Instrumen (${(d.kuesioner.scales || []).length}):</span>
                        ${activeScalesBadges}
                    </div>
                </div>` : ''}
                <div class="kue-summary-strip">
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">Partisipasi Kelas</div>
                        <div class="kue-metric-val">${s.total_selesai} / ${s.total_siswa_target}</div>
                        <div class="kue-metric-sub">${s.partisipasi_pct}% selesai • ${s.belum_mengisi} belum mengisi</div>
                    </div>
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">Indeks Capaian Kelas</div>
                        <div class="kue-metric-val" style="color:${esc(s.warna_kelas)};">${s.avg_persen}%</div>
                        <div class="kue-metric-sub"><strong>${esc(s.kategori_kelas)}</strong> (${meanDetail})</div>
                    </div>
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">Skor Maks Ideal (N-Gain)</div>
                        <div class="kue-metric-val" style="font-size:20px;">${s.skor_maksimal_ngain ?? 100}</div>
                        <div class="kue-metric-sub">${d.kuesioner.skor_maksimal_ngain ? 'Kustom Instrumen' : 'Otomatis Σ Butir'} • ${esc(d.kuesioner.tahap_pengukuran || 'Umum')}</div>
                    </div>
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">Reliabilitas Cronbach's Alpha</div>
                        <div class="kue-metric-val" style="font-size:20px; color:${alphaColor};">${alphaVal !== null ? 'α = ' + alphaVal : 'N/A'}</div>
                        <div class="kue-metric-sub">${esc(s.cronbach_label)}</div>
                    </div>
                    ${npsTile}
                </div>
                ${perSkalaHtml ? `
                <div class="kue-card-head"><div class="kue-card-title"><iconify-icon icon="solar:layers-minimalistic-bold" width="18" style="color:#0D7A87;"></iconify-icon> Rekap Skor Per Skala Pengukuran (${(d.per_skala || []).length} Skala)</div></div>
                <div class="kue-dim-grid">${perSkalaHtml}</div>` : ''}
                <div class="kue-card-head"><div class="kue-card-title"><iconify-icon icon="solar:pie-chart-2-bold" width="18" style="color:#0D7A87;"></iconify-icon> Rekap Skor Per Aspek / Dimensi</div></div>
                <div class="kue-dim-grid">${dimHtml || '<div class="kue-empty">Belum ada dimensi.</div>'}</div>
            </div>

            <div class="kue-card">
                <div class="kue-card-head">
                    <div class="kue-card-title"><iconify-icon icon="solar:users-group-rounded-bold" width="18" style="color:#0D7A87;"></iconify-icon> Daftar Responden Per Kelas (${d.responden.length})</div>
                    <span class="kue-badge kue-badge--slate">Mode Anonim Aktif</span>
                </div>
                <div class="kue-table-wrap">
                    <table class="kue-table">
                        <thead><tr><th width="42">No</th><th>Responden &amp; Kelas</th><th>Sumber</th><th>Terjawab</th><th>Skor Total</th><th>Indeks &amp; Kategori</th><th width="70">Detail</th></tr></thead>
                        <tbody>${respRows}</tbody>
                    </table>
                </div>
            </div>

            <div class="kue-card">
                <div class="kue-card-head"><div class="kue-card-title"><iconify-icon icon="solar:chart-2-bold" width="18" style="color:#0D7A87;"></iconify-icon> Distribusi Jawaban Per Butir Pernyataan</div></div>
                <div class="kue-item-list">${itemsDistHtml || '<div class="kue-empty">Belum ada butir.</div>'}</div>
            </div>
        `;

        document.querySelectorAll('.btn-view-resp').forEach(b => {
            b.onclick = () => openRespondentDetail(parseInt(b.dataset.kue, 10), parseInt(b.dataset.siswa, 10));
        });
    }

    async function openRespondentDetail(kueId, idSiswa) {
        document.getElementById('detRespBody').innerHTML = '<div class="kue-empty">Memuat detail jawaban...</div>';
        openModal('modalRespondenDetail');
        const res = await apiFetch({ action: 'get_respondent_detail', kuesioner_id: kueId, id_siswa: idSiswa });
        if (!res.success) {
            document.getElementById('detRespBody').innerHTML = `<div class="kue-empty">${esc(res.message)}</div>`;
            return;
        }
        const r = res.data.respon;
        const details = res.data.details || [];
        document.getElementById('detRespTitle').textContent = `${r.nama_lengkap} (${r.nama_kelas})`;
        document.getElementById('detRespSubtitle').textContent = `Skor: ${r.skor_total}/${r.skor_maksimal} • Indeks ${r.skor_persen}% (${r.kategori_interpretasi})`;

        const dimStrip = (r.detail_dimensi || []).map(dm => `<span class="kue-badge" style="background:${esc(dm.warna)}1A; color:${esc(dm.warna)}; margin:2px;">${esc(dm.dimensi)}: ${dm.persen}%</span>`).join('');
        document.getElementById('detRespBody').innerHTML = `
            <div style="margin-bottom:14px;">${dimStrip}</div>
            <div class="kue-table-wrap">
                <table class="kue-table">
                    <thead><tr><th width="42">No</th><th>Pernyataan &amp; Skala</th><th>Jawaban Responden</th><th width="70">Skor</th></tr></thead>
                    <tbody>
                        ${details.map(d => `<tr>
                            <td><span class="kue-mono">${d.nomor_urut}</span></td>
                            <td>
                                <div style="font-size:11px; color:#64748B;">${esc(d.aspek_dimensi)} • ${esc(d.nama_skala)} ${d.arah_pernyataan === 'Unfavorable' ? '(Reverse)' : ''}</div>
                                <div style="font-weight:600; color:#0F172A;">${esc(d.teks_pernyataan)}</div>
                            </td>
                            <td>${d.kode_opsi ? `<span class="kue-mono">${esc(d.kode_opsi)}</span> ` : ''}${esc(d.jawaban_teks || '-')}</td>
                            <td><strong>${d.nilai_skor !== null ? d.nilai_skor : '-'}</strong></td>
                        </tr>`).join('')}
                    </tbody>
                </table>
            </div>
        `;
    }

    // =========================================================================
    // TAB 5: LIVE FILTER PANDUAN 19 SKALA
    // =========================================================================
    document.getElementById('guideSearch')?.addEventListener('input', (e) => {
        const q = e.target.value.trim().toLowerCase();
        document.querySelectorAll('#guideScaleGrid .kue-scale-card').forEach(card => {
            card.style.display = (!q || (card.dataset.search || '').includes(q)) ? '' : 'none';
        });
    });

    // Init
    loadMasterList().then(() => {
        if (state.activeTab && state.activeTab !== 'master') {
            switchTab(state.activeTab);
        }
    });
});
