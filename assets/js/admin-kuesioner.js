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
    const SCALES = window.ILMUNA_KUESIONER_SCALES || {};

    let state = {
        activeTab: app.dataset.initialTab || 'master',
        analyticsView: 'single',
        masterList: [],
        allInstruments: [],
        masterFilter: { jenis: 'all', kelas_id: 0, kuesioner_id: 0, status: 'all', search: '' },
        selectedKuesionerId: 0,
        accessFilter: { status: 'all', kelas_id: 0, search: '' },
        currentItems: [],
    };

    const esc = (s) => {
        if (window.Ilmuna && typeof Ilmuna.escape === 'function') return Ilmuna.escape(String(s ?? ''));
        return String(s ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m]));
    };

    async function apiFetch(params, isPost = true) {
        const fd = params instanceof FormData ? params : (() => {
            const f = new FormData();
            Object.entries(params || {}).forEach(([k, v]) => {
                if (Array.isArray(v)) v.forEach(item => f.append(k + '[]', item));
                else if (v !== undefined && v !== null) f.append(k, v);
            });
            return f;
        })();

        const resp = await fetch(API_URL, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        });

        const raw = await resp.text();
        let parsed = null;
        try {
            parsed = JSON.parse(raw);
        } catch (_) {
            const start = raw.indexOf('{');
            const end = raw.lastIndexOf('}');
            if (start !== -1 && end > start) {
                try { parsed = JSON.parse(raw.slice(start, end + 1)); } catch (__) {}
            }
        }

        if (parsed && typeof parsed === 'object') {
            return parsed;
        }
        const preview = raw.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140);
        throw new Error(`HTTP ${resp.status}: Respons server bukan JSON valid${preview ? ' (' + preview + ')' : ''}.`);
    }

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
    document.addEventListener('click', () => {
        document.querySelectorAll('.ilmuna-nav-dropdown.is-open').forEach(d => d.classList.remove('is-open'));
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

        if (tabName === 'master') loadMasterList();
        else if (tabName === 'items') { syncKuesionerSelectors(); loadItemsList(); }
        else if (tabName === 'access') { syncKuesionerSelectors(); loadAccessList(); }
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
        const selects = ['itemsSelectKuesioner', 'accessSelectKuesioner', 'anaSelectKuesioner'];
        const filterMap = {
            itemsSelectKuesioner: parseInt(document.getElementById('itemsFilterKelas')?.value || '0', 10),
            accessSelectKuesioner: parseInt(document.getElementById('accessFilterKelas')?.value || '0', 10),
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
            document.getElementById('cntItems').textContent  = cnt.total_items ?? 0;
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
            state.selectedKuesionerId = parseInt(b.dataset.id, 10);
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

    // Template Download & Import Buttons
    document.getElementById('btnDlDocxActive')?.addEventListener('click', () => {
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        const cls = parseInt(document.getElementById('itemsFilterKelas').value || '0', 10);
        window.location.href = `${TPL_URL}?action=download_template_docx&kuesioner_id=${kid}&kelas_id=${cls}`;
    });
    document.getElementById('btnDlDocxAll')?.addEventListener('click', () => {
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        window.location.href = `${TPL_URL}?action=download_template_docx&kuesioner_id=${kid}&scale=all`;
    });
    document.getElementById('btnDlXlsxActive')?.addEventListener('click', () => {
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        const cls = parseInt(document.getElementById('itemsFilterKelas').value || '0', 10);
        window.location.href = `${TPL_URL}?action=download_template_xlsx&kuesioner_id=${kid}&kelas_id=${cls}`;
    });
    document.getElementById('btnDlXlsxAll')?.addEventListener('click', () => {
        const kid = parseInt(document.getElementById('itemsSelectKuesioner').value || '0', 10);
        const cls = parseInt(document.getElementById('itemsFilterKelas').value || '0', 10);
        window.location.href = `${TPL_URL}?action=download_template_xlsx&kuesioner_id=${kid}&kelas_id=${cls}&scale=all`;
    });
    document.getElementById('btnDlPanduanDocx')?.addEventListener('click', () => {
        window.location.href = `${TPL_URL}?action=download_panduan_docx`;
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
            const resp = await fetch(TPL_URL, {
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
    // =========================================================================
    document.querySelectorAll('#accessStatusPills .ilmuna-pill-btn').forEach(p => {
        p.addEventListener('click', () => {
            document.querySelectorAll('#accessStatusPills .ilmuna-pill-btn').forEach(x => x.classList.remove('is-active'));
            p.classList.add('is-active');
            state.accessFilter.status = p.dataset.status;
            loadAccessList();
        });
    });
    document.getElementById('accessFilterKelas')?.addEventListener('change', (e) => {
        state.accessFilter.kelas_id = parseInt(e.target.value, 10) || 0;
        syncKuesionerSelectors();
        loadAccessList();
    });
    document.getElementById('accessSelectKuesioner')?.addEventListener('change', (e) => {
        state.selectedKuesionerId = parseInt(e.target.value, 10) || 0;
        loadAccessList();
    });
    let accSearchTimer = null;
    document.getElementById('accessSearch')?.addEventListener('input', (e) => {
        clearTimeout(accSearchTimer);
        accSearchTimer = setTimeout(() => { state.accessFilter.search = e.target.value.trim(); loadAccessList(); }, 220);
    });

    async function loadAccessList() {
        const kueId = parseInt(document.getElementById('accessSelectKuesioner')?.value || state.selectedKuesionerId || '0', 10);
        const tbody = document.getElementById('accessTableBody');
        const tokBadge = document.getElementById('accessTokenBadge');
        if (!kueId) {
            tbody.innerHTML = '<tr><td colspan="6" class="kue-empty">Pilih instrumen kuesioner terlebih dahulu.</td></tr>';
            if (tokBadge) tokBadge.style.display = 'none';
            return;
        }
        state.selectedKuesionerId = kueId;
        const res = await apiFetch({
            action: 'list_access',
            kuesioner_id: kueId,
            kelas_id: state.accessFilter.kelas_id,
            status: state.accessFilter.status,
            search: state.accessFilter.search,
        });
        if (!res.success) return;

        const kue = res.data.kuesioner;
        const rows = res.data.rows || [];
        if (tokBadge && kue && kue.token_sesi) {
            tokBadge.style.display = 'inline-flex';
            tokBadge.textContent = `Token Sesi Wajib: ${kue.token_sesi}`;
        } else if (tokBadge) {
            tokBadge.style.display = 'none';
        }

        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="kue-empty">Belum ada tiket akses Exam Browser untuk kelas/instrumen ini. Klik <strong>Generate Akses Per Kelas</strong> di atas.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map((r, i) => {
            const isLocked = r.status_akses === 'Terkunci' || parseInt(r.is_frozen || 0, 10) === 1;
            const stBadge = isLocked ? 'kue-badge--rose'
                : (r.status_akses === 'Selesai' ? 'kue-badge--emerald'
                : (r.status_akses === 'Sedang Mengerjakan' ? 'kue-badge--gold' : 'kue-badge--slate'));
            return `<tr>
                <td>${i + 1}</td>
                <td>
                    <div style="font-weight:700; color:#0F172A;">${esc(r.nama_lengkap)}</div>
                    <div style="font-size:11.5px; color:#64748B;">${esc(r.nama_kelas)} • NIS: ${esc(r.nis || r.nisn || '-')}</div>
                </td>
                <td>
                    <div>No: <span class="kue-mono">${esc(r.nomor_peserta)}</span></div>
                    <div style="margin-top:3px; font-size:12px;">User: <code>${esc(r.username_ujian)}</code> • PIN: <strong>${esc(r.password_ujian)}</strong></div>
                </td>
                <td>${r.token_sesi ? `<span class="kue-mono">${esc(r.token_sesi)}</span>` : '<span style="color:#94A3B8;">Tanpa Token</span>'}</td>
                <td>
                    <span class="kue-badge ${stBadge}">${isLocked ? 'Terkunci / Freeze' : esc(r.status_akses)}</span>
                    ${r.total_item ? `<div style="font-size:11px; color:#475569; margin-top:3px;">Terjawab: ${r.total_terjawab}/${r.total_item} ${r.skor_persen !== null ? '• Indeks ' + r.skor_persen + '%' : ''}</div>` : ''}
                    ${isLocked && r.alasan_freeze ? `<div style="font-size:11px; color:#DC2626; margin-top:2px;">${esc(r.alasan_freeze)}</div>` : ''}
                </td>
                <td>
                    <div class="kue-action-row">
                        ${isLocked ? `<button type="button" class="kue-icon-btn kue-icon-btn--gold btn-unfreeze" data-id="${r.id}" title="Buka Kunci (Unfreeze)"><iconify-icon icon="solar:lock-unlocked-bold" width="16"></iconify-icon></button>` : ''}
                        <button type="button" class="kue-icon-btn btn-reset-acc" data-id="${r.id}" data-nama="${esc(r.nama_lengkap)}" title="Reset / Buka Ulang Pengisian"><iconify-icon icon="solar:restart-bold" width="16"></iconify-icon></button>
                    </div>
                </td>
            </tr>`;
        }).join('');

        document.querySelectorAll('.btn-unfreeze').forEach(b => b.onclick = async () => {
            const r = await apiFetch({ action: 'unfreeze_access', id_akses: b.dataset.id }, true);
            if (r.success) { Ilmuna.toast('success', 'Kunci Dibuka', r.message); loadAccessList(); }
        });
        document.querySelectorAll('.btn-reset-acc').forEach(b => b.onclick = async () => {
            const ok = await Ilmuna.confirm('warning', 'Reset Pengisian?', `Reset jawaban dan buka ulang akses untuk ${b.dataset.nama}?`);
            if (!ok) return;
            const r = await apiFetch({ action: 'reset_access', id_akses: b.dataset.id }, true);
            if (r.success) { Ilmuna.toast('success', 'Berhasil Direset', r.message); loadAccessList(); loadMasterList(); }
        });
    }

    document.getElementById('btnGenerateAccess')?.addEventListener('click', async () => {
        const kueId = parseInt(document.getElementById('accessSelectKuesioner').value || '0', 10);
        const clsId = parseInt(document.getElementById('accessFilterKelas').value || '0', 10);
        if (!kueId) { Ilmuna.toast('warning', 'Pilih Instrumen', 'Pilih instrumen kuesioner terlebih dahulu.'); return; }
        const r = await apiFetch({ action: 'generate_access', kuesioner_id: kueId, kelas_id: clsId }, true);
        if (r.success) { Ilmuna.toast('success', 'Akses Dibuat', r.message); loadAccessList(); loadMasterList(); }
        else Ilmuna.toast('error', 'Gagal', r.message);
    });

    document.getElementById('btnUpdateToken')?.addEventListener('click', async () => {
        const kueId = parseInt(document.getElementById('accessSelectKuesioner').value || '0', 10);
        const clsId = parseInt(document.getElementById('accessFilterKelas').value || '0', 10);
        if (!kueId) { Ilmuna.toast('warning', 'Pilih Instrumen', 'Pilih instrumen terlebih dahulu.'); return; }
        const ok = await Ilmuna.confirm('info', 'Perbarui Token Sesi?', 'Sistem akan membuat token acak 6 karakter baru dan mewajibkan token saat login.');
        if (!ok) return;
        const r = await apiFetch({ action: 'update_access_token', kuesioner_id: kueId, kelas_id: clsId }, true);
        if (r.success) { Ilmuna.toast('success', 'Token Diperbarui', r.message); loadAccessList(); loadMasterList(); }
    });

    document.getElementById('btnPrintCards')?.addEventListener('click', () => {
        const kueId = parseInt(document.getElementById('accessSelectKuesioner').value || '0', 10);
        const clsId = parseInt(document.getElementById('accessFilterKelas').value || '0', 10);
        if (!kueId) { Ilmuna.toast('warning', 'Pilih Instrumen', 'Pilih instrumen terlebih dahulu.'); return; }
        window.open(`${API_URL}?action=print_access_cards&kuesioner_id=${kueId}&kelas_id=${clsId}`, '_blank');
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
    document.getElementById('btnExportResultsXlsx')?.addEventListener('click', () => {
        const kueId = parseInt(document.getElementById('anaSelectKuesioner').value || '0', 10);
        const clsId = parseInt(document.getElementById('anaFilterKelas').value || '0', 10);
        if (!kueId) { Ilmuna.toast('warning', 'Pilih Instrumen', 'Pilih instrumen kuesioner terlebih dahulu.'); return; }
        window.location.href = `${TPL_URL}?action=export_results_xlsx&kuesioner_id=${kueId}&kelas_id=${clsId}`;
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
    document.getElementById('btnExportNGainXlsx')?.addEventListener('click', () => {
        const preId = parseInt(document.getElementById('ngainSelectPre')?.value || '0', 10);
        const postId = parseInt(document.getElementById('ngainSelectPost')?.value || '0', 10);
        const clsId = parseInt(document.getElementById('ngainFilterKelas')?.value || '0', 10);
        const smVal = (document.getElementById('ngainSkorMaks')?.value || '').trim();
        const basis = document.getElementById('ngainBasis')?.value || 'skor';
        if (!preId || !postId) {
            Ilmuna.toast('warning', 'Pilih Pre & Post', 'Pilih instrumen Pre-Test dan Post-Test terlebih dahulu.');
            return;
        }
        const qs = new URLSearchParams({
            action: 'export_ngain_xlsx',
            pre_kuesioner_id: String(preId),
            post_kuesioner_id: String(postId),
            kelas_id: String(clsId),
            basis,
        });
        if (smVal !== '' && parseFloat(smVal) > 0) qs.set('skor_maks', smVal);
        window.location.href = `${TPL_URL}?${qs.toString()}`;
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
                <div class="kue-metric-sub">${esc(s.nps.kategori)} (Pro ${s.nps.pct_pro}% • Det ${s.nps.pct_det}%)</div>
            </div>` : '';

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
                        <div class="kue-metric-sub"><strong>${esc(s.kategori_kelas)}</strong> (Mean ${s.avg_skor})</div>
                    </div>
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">Skor Maks Ideal (N-Gain)</div>
                        <div class="kue-metric-val" style="font-size:20px;">${s.skor_maksimal_ngain ?? 100}</div>
                        <div class="kue-metric-sub">${d.kuesioner.skor_maksimal_ngain ? 'Kustom Instrumen' : 'Otomatis Σ Butir'} • ${esc(d.kuesioner.tahap_pengukuran || 'Umum')}</div>
                    </div>
                    <div class="kue-metric-tile">
                        <div class="kue-metric-label">Reliabilitas Cronbach's Alpha</div>
                        <div class="kue-metric-val" style="font-size:20px;">${s.cronbach_alpha !== null ? 'α = ' + s.cronbach_alpha : 'N/A'}</div>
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
