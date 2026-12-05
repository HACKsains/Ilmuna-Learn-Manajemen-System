<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — PORTAL JADWAL & KREDENSIAL KUESIONER, ANGKET & SURVEI SISWA
 * ==============================================================================
 * Kebijakan Paten Sistem:
 * - Scope ketat per kelas siswa.
 * - Pengisian WAJIB menggunakan Aplikasi Native Android Ilmuna Exam Browser (APK).
 * - Mode Anonim aktif permanen, urutan pernyataan diacak otomatis, wajib token sesi,
 *   dan skor/interpretasi TIDAK pernah ditampilkan kepada siswa.
 * ==============================================================================
 */

date_default_timezone_set('Asia/Jakarta');
$isSiswaAjax = isset($_REQUEST['action']);
if ($isSiswaAjax) {
    if (ob_get_level() === 0) ob_start();
    @ini_set('display_errors', '0');
}

require_once __DIR__ . '/../../config.php';

if (!$isSiswaAjax && isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'kuesioner.php') !== false) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !isset($_GET['action'])) {
        $cleanUrl = str_replace('kuesioner.php', 'kuesioner', $_SERVER['REQUEST_URI']);
        header('Location: ' . $cleanUrl, true, 301);
        exit;
    }
}

require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../database.php';
require_once __DIR__ . '/../../includes/kuesioner-schema.php';

function siswaKueJson($ok, $data = [], $msg = '', $httpCode = 200) {
    while (ob_get_level()) ob_end_clean();
    if ($httpCode !== 200 && !headers_sent()) {
        http_response_code($httpCode);
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo json_encode(['success' => (bool)$ok, 'message' => (string)$msg, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

if (php_sapi_name() !== 'cli') {
    if ($isSiswaAjax) {
        if (!isLoggedIn()) {
            siswaKueJson(false, ['session_expired' => true], 'Sesi login telah berakhir. Silakan login kembali.', 401);
        }
        if (!hasRole('siswa') && !hasRole('admin') && !hasRole('guru')) {
            siswaKueJson(false, [], 'Akses ditolak.', 403);
        }
    } else {
        requireRole(['siswa', 'admin', 'guru']);
    }
}

try {
    $pdo = getDBConnection();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        throw new RuntimeException('Layanan MySQL belum aktif.');
    }
    ensureKuesionerSchema($pdo);
} catch (Throwable $dbErr) {
    if ($isSiswaAjax) {
        siswaKueJson(false, ['db_error' => true], 'Koneksi database gagal: ' . $dbErr->getMessage(), 503);
    }
    throw $dbErr;
}

$currentUser = getCurrentUser();
$activeRole  = hasRole('siswa') ? 'siswa' : (hasRole('guru') ? 'guru' : 'admin');
$GLOBALS['activeRole'] = $activeRole;

// Resolusi data siswa & kelas aktif
$currentSiswa = null;
$overrideSiswaId = (int)($_REQUEST['siswa_id'] ?? 0);
if (($activeRole === 'admin' || $activeRole === 'guru') && $overrideSiswaId > 0) {
    $stS = $pdo->prepare("SELECT s.*, k.nama_kelas, k.tahun_pelajaran FROM siswa s LEFT JOIN kelas k ON s.id_kelas = k.id WHERE s.id = ? LIMIT 1");
    $stS->execute([$overrideSiswaId]);
    $currentSiswa = $stS->fetch(PDO::FETCH_ASSOC);
}
if (!$currentSiswa) {
    $stS = $pdo->prepare("
        SELECT s.*, k.nama_kelas, k.tahun_pelajaran
        FROM siswa s
        LEFT JOIN kelas k ON s.id_kelas = k.id
        WHERE s.nis = ? OR s.nisn = ? OR s.gmail = ? OR s.gmail = ?
        LIMIT 1
    ");
    $stS->execute([
        $currentUser['username'] ?? '',
        $currentUser['nisn_nip'] ?? '',
        $currentUser['email'] ?? '',
        $currentUser['email_google'] ?? ''
    ]);
    $currentSiswa = $stS->fetch(PDO::FETCH_ASSOC);
}
if (!$currentSiswa) {
    $currentSiswa = $pdo->query("SELECT s.*, k.nama_kelas, k.tahun_pelajaran FROM siswa s LEFT JOIN kelas k ON s.id_kelas = k.id ORDER BY s.id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}

$idSiswa   = (int)($currentSiswa['id'] ?? 0);
$idKelas   = (int)($currentSiswa['id_kelas'] ?? 0);
$namaKelas = $currentSiswa['nama_kelas'] ?? 'Kelas';

/* ==============================================================================
 * AJAX ENDPOINTS SISWA (HANYA LIST JADWAL & KREDENSIAL APK EXAM; ZERO WEB FILLING)
 * ============================================================================== */
if (isset($_REQUEST['action'])) {
    $act = trim((string)$_REQUEST['action']);

    try {
        // Blokir ketat segala percobaan pengisian via Web Portal
        if (in_array($act, ['open_form', 'save_answer', 'submit_kuesioner'], true)) {
            siswaKueJson(false, ['apk_required' => true], 'Pengisian kuesioner, angket, dan survei wajib dilakukan melalui Aplikasi Ilmuna Exam Browser (APK) menggunakan kredensial peserta dan token sesi dari pengawas.');
        }

        // 1. LIST KUESIONER UNTUK KELAS SISWA (TANPA TOKEN & TANPA SKOR)
        if ($act === 'list') {
            $st = $pdo->prepare("
                SELECT q.id, q.kode_kuesioner, q.jenis_instrumen, q.judul, q.deskripsi,
                       q.tujuan_instrumen, q.skala_default, q.skala_pengukuran_json,
                       q.tahap_pengukuran, q.durasi_menit, q.tanggal_mulai, q.tanggal_selesai,
                       q.tahun_pelajaran, q.semester,
                       (SELECT COUNT(*) FROM kuesioner_item ki WHERE ki.id_kuesioner = q.id) AS total_item,
                       kr.status_respon, kr.total_terjawab, kr.waktu_selesai,
                       ak.nomor_peserta, ak.username_ujian, ak.password_ujian, ak.status_akses
                FROM kuesioner q
                JOIN kuesioner_kelas kk ON kk.id_kuesioner = q.id AND kk.id_kelas = ?
                LEFT JOIN kuesioner_respon kr ON kr.id_kuesioner = q.id AND kr.id_siswa = ?
                LEFT JOIN akses_kuesioner ak ON ak.id_kuesioner = q.id AND ak.id_siswa = ?
                WHERE q.status = 'Aktif'
                ORDER BY (CASE WHEN kr.status_respon = 'Selesai' OR ak.status_akses = 'Selesai' THEN 1 ELSE 0 END) ASC, q.id DESC
            ");
            $st->execute([$idKelas, $idSiswa, $idSiswa]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            $catalog = getKuesionerScaleCatalog();
            $today = date('Y-m-d');

            foreach ($rows as &$r) {
                $scaleKeys = parseKuesionerScales($r);
                $r['scales'] = array_map(function($sk) use ($catalog) {
                    $sc = $catalog[$sk] ?? $catalog['likert_5'];
                    return ['key' => $sk, 'name' => $sc['short_name'], 'color' => $sc['badge_color']];
                }, $scaleKeys);
                $r['is_done'] = (($r['status_respon'] ?? '') === 'Selesai' || ($r['status_akses'] ?? '') === 'Selesai');
                $r['is_locked'] = (($r['status_akses'] ?? '') === 'Terkunci');
                $r['is_schedule_open'] = true;
                if (!empty($r['tanggal_mulai']) && $today < $r['tanggal_mulai']) $r['is_schedule_open'] = false;
                if (!empty($r['tanggal_selesai']) && $today > $r['tanggal_selesai']) $r['is_schedule_open'] = false;
                unset($r['skala_pengukuran_json']);
            }
            unset($r);

            siswaKueJson(true, ['rows' => $rows, 'kelas' => $namaKelas], 'Daftar kuesioner kelas dimuat.');
        }

        siswaKueJson(false, [], 'Action tidak dikenali.');
    } catch (Throwable $e) {
        siswaKueJson(false, [], 'Galat: ' . $e->getMessage());
    }
}

$pageTitle = 'Kuesioner & Survei Kelas';
$pageIcon  = 'solar:clipboard-check-bold';
require_once BASE_PATH . '/includes/header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-kuesioner.css?v=<?= @filemtime(BASE_PATH . '/assets/css/admin-kuesioner.css') ?: 1 ?>">
<style>
.sk-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); gap: 16px; }
.sk-card { background:#FFF; border:1px solid #E2E8F0; border-radius:18px; padding:18px; display:flex; flex-direction:column; gap:12px; box-shadow:0 4px 14px rgba(15,23,42,0.04); }
.sk-card-title { font-family:'Outfit',sans-serif; font-size:16px; font-weight:800; color:#1D3B5E; line-height:1.35; }
.sk-cred-box { background:#F8FAFC; border:1.5px solid #CBD5E1; border-radius:13px; padding:12px; display:flex; flex-direction:column; gap:7px; }
.sk-cred-row { display:flex; align-items:center; justify-content:space-between; gap:8px; font-size:12.5px; }
.sk-cred-label { color:#64748B; font-weight:600; }
.sk-cred-val-wrap { display:inline-flex; align-items:center; gap:6px; }
.sk-copy-btn { border:1px solid #CBD5E1; background:#FFFFFF; color:#0D7A87; border-radius:7px; padding:3px 7px; font-size:11px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:4px; }
.sk-copy-btn:hover { background:#F0FDFA; border-color:#0D7A87; }
.sk-apk-banner { background:linear-gradient(135deg,#FFFBEB 0%,#F0FDFA 100%); border:1px solid #FDE68A; border-radius:14px; padding:12px 16px; margin-bottom:16px; display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; font-size:13px; color:#1D3B5E; }
@media (max-width: 640px) {
    .sk-grid { grid-template-columns: 1fr; }
}
</style>

<div class="kue-app" id="siswaKueApp" data-api="<?= BASE_URL ?>/dashboard/siswa/kuesioner" data-apk="<?= BASE_URL ?>/download-exam">

    <div class="curriculum-main-tabs" id="siswaKueTabs" role="tablist">
        <button type="button" class="curriculum-tab-btn is-active" data-filter="pending">
            <iconify-icon icon="solar:clipboard-text-bold" width="17"></iconify-icon>
            <span class="curriculum-tab-label">Belum Diisi</span>
            <span class="curriculum-tab-counter" id="cntPending">0</span>
        </button>
        <button type="button" class="curriculum-tab-btn" data-filter="done">
            <iconify-icon icon="solar:check-circle-bold" width="17"></iconify-icon>
            <span class="curriculum-tab-label">Sudah Selesai</span>
            <span class="curriculum-tab-counter" id="cntDone">0</span>
        </button>
        <button type="button" class="curriculum-tab-btn" data-filter="all">
            <iconify-icon icon="solar:layers-minimalistic-bold" width="17"></iconify-icon>
            <span class="curriculum-tab-label">Semua (<?= htmlspecialchars($namaKelas) ?>)</span>
            <span class="curriculum-tab-counter" id="cntAll">0</span>
        </button>
    </div>

    <div class="sk-apk-banner">
        <div style="display:flex; align-items:center; gap:10px;">
            <iconify-icon icon="solar:smartphone-bold" width="24" style="color:#D97706; flex-shrink:0;"></iconify-icon>
            <div>
                <strong>Pengisian Wajib Melalui APK Ilmuna Exam Browser</strong>
                <div style="font-size:12px; color:#475569;">Gunakan <strong>Username &amp; PIN</strong> pada kartu di bawah serta <strong>Token Sesi</strong> dari Guru/Pengawas untuk masuk di aplikasi Android Exam Browser.</div>
            </div>
        </div>
        <a href="<?= BASE_URL ?>/download-exam" class="ilmuna-nav-btn ilmuna-nav-btn--gold">
            <iconify-icon icon="solar:download-square-bold" width="17"></iconify-icon>
            <span>Unduh APK Exam Browser</span>
        </a>
    </div>

    <div class="sk-grid" id="siswaKueGrid">
        <div class="kue-card" style="grid-column:1/-1;"><div class="kue-empty">Memuat daftar kuesioner &amp; survei kelas <?= htmlspecialchars($namaKelas) ?>...</div></div>
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const app = document.getElementById('siswaKueApp');
    const API = window.location.pathname || app.dataset.api;
    const APK_URL = app.dataset.apk;
    const esc = (s) => (window.Ilmuna && Ilmuna.escape) ? Ilmuna.escape(String(s ?? '')) : String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

    let allRows = [];
    let activeFilter = 'pending';

    async function loadList() {
        try {
            const fd = new FormData();
            fd.append('action', 'list');
            const resp = await fetch(API, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            });
            const raw = await resp.text();
            let res = null;
            try { res = JSON.parse(raw); } catch (_) {
                const s = raw.indexOf('{'), e = raw.lastIndexOf('}');
                if (s !== -1 && e > s) try { res = JSON.parse(raw.slice(s, e + 1)); } catch (__) {}
            }
            if (!res) throw new Error(`HTTP ${resp.status}: Respons server bukan JSON valid.`);
            if (!res.success) { Ilmuna.toast('error', 'Gagal', res.message); return; }
            allRows = res.data.rows || [];
            const pending = allRows.filter(r => !r.is_done);
            const done = allRows.filter(r => r.is_done);
            document.getElementById('cntPending').textContent = pending.length;
            document.getElementById('cntDone').textContent = done.length;
            document.getElementById('cntAll').textContent = allRows.length;
            renderGrid();
        } catch (err) {
            console.error('[Siswa Kuesioner] loadList error:', err);
            Ilmuna.toast('error', 'Gagal Memuat Data', (err && err.message) ? err.message : 'Tidak dapat memuat daftar kuesioner kelas.');
        }
    }

    function renderGrid() {
        const grid = document.getElementById('siswaKueGrid');
        const list = activeFilter === 'pending' ? allRows.filter(r => !r.is_done)
            : (activeFilter === 'done' ? allRows.filter(r => r.is_done) : allRows);

        if (!list.length) {
            grid.innerHTML = `<div class="kue-card" style="grid-column:1/-1;"><div class="kue-empty">
                <iconify-icon icon="solar:clipboard-check-bold-duotone" width="46"></iconify-icon>
                <div style="font-weight:700; color:#1D3B5E;">Tidak ada instrumen pada tab ini</div>
                <div style="font-size:12.5px; margin-top:3px;">Semua kuesioner, angket, dan survei aktif untuk kelas Anda akan otomatis tampil di sini.</div>
            </div></div>`;
            return;
        }

        grid.innerHTML = list.map(r => {
            const jBadge = r.jenis_instrumen === 'Survey' ? 'kue-badge--gold' : (r.jenis_instrumen === 'Angket' ? 'kue-badge--purple' : 'kue-badge--teal');
            const tahapBadge = r.tahap_pengukuran === 'Pre-Test / Awal'
                ? '<span class="kue-badge kue-badge--navy">Pre-Test</span>'
                : (r.tahap_pengukuran === 'Post-Test / Akhir' ? '<span class="kue-badge kue-badge--emerald">Post-Test</span>' : '');

            const statusHtml = r.is_done
                ? '<span class="kue-badge kue-badge--emerald">Selesai</span>'
                : (r.is_locked
                    ? '<span class="kue-badge kue-badge--rose">Terkunci / Freeze</span>'
                    : `<span class="kue-badge kue-badge--gold">${r.total_terjawab > 0 ? 'Sedang Mengisi (' + r.total_terjawab + '/' + r.total_item + ')' : 'Belum Diisi'}</span>`);

            const scalesHtml = (r.scales || []).map(sc =>
                `<span class="kue-badge" style="background:${esc(sc.color)}1A; color:${esc(sc.color)};">${esc(sc.name)}</span>`
            ).join('');

            let scheduleInfo = '';
            if (r.tanggal_mulai || r.tanggal_selesai) {
                scheduleInfo = `<div style="font-size:11.5px; color:#64748B;">Periode: ${esc(r.tanggal_mulai || 'Sekarang')} s.d. ${esc(r.tanggal_selesai || 'Terbuka')}</div>`;
            }

            let footerBlock = '';
            if (r.is_done) {
                footerBlock = `<div style="font-size:12.5px; color:#047857; font-weight:700; text-align:center; padding:10px 12px; background:#ECFDF5; border:1px solid #A7F3D0; border-radius:12px;">
                    <iconify-icon icon="solar:verified-check-bold" width="16" style="vertical-align:-3px; margin-right:4px;"></iconify-icon>
                    Tanggapan Anda telah tersimpan secara anonim. Terima kasih!
                </div>`;
            } else if (r.username_ujian) {
                footerBlock = `
                    <div class="sk-cred-box">
                        <div style="font-size:11px; font-weight:800; color:#1D3B5E; text-transform:uppercase; letter-spacing:0.04em;">Kredensial Login APK Exam Browser</div>
                        <div class="sk-cred-row">
                            <span class="sk-cred-label">No. Peserta</span>
                            <span class="kue-mono">${esc(r.nomor_peserta || '-')}</span>
                        </div>
                        <div class="sk-cred-row">
                            <span class="sk-cred-label">Username</span>
                            <span class="sk-cred-val-wrap">
                                <span class="kue-mono">${esc(r.username_ujian)}</span>
                                <button type="button" class="sk-copy-btn btn-copy-cred" data-val="${esc(r.username_ujian)}" data-lbl="Username">Salin</button>
                            </span>
                        </div>
                        <div class="sk-cred-row">
                            <span class="sk-cred-label">PIN / Password</span>
                            <span class="sk-cred-val-wrap">
                                <span class="kue-mono">${esc(r.password_ujian || '-')}</span>
                                <button type="button" class="sk-copy-btn btn-copy-cred" data-val="${esc(r.password_ujian || '')}" data-lbl="PIN">Salin</button>
                            </span>
                        </div>
                        <div style="font-size:11px; color:#B45309; background:#FFFBEB; padding:6px 8px; border-radius:8px; margin-top:2px;">
                            <strong>Token Sesi Wajib:</strong> Minta token aktif kepada Guru/Pengawas saat mulai mengisi di APK Exam Browser.
                        </div>
                    </div>
                    <a href="${esc(APK_URL)}" class="ilmuna-nav-btn ilmuna-nav-btn--primary" style="width:100%;">
                        <iconify-icon icon="solar:smartphone-bold" width="17"></iconify-icon>
                        <span>Buka / Unduh APK Exam Browser</span>
                    </a>
                `;
            } else {
                footerBlock = `<div style="font-size:12px; color:#64748B; text-align:center; padding:10px; background:#F1F5F9; border-radius:11px;">
                    Kredensial Exam Browser sedang disiapkan oleh Admin / Guru kelas.
                </div>`;
            }

            return `<div class="sk-card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; flex-wrap:wrap;">
                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                        <span class="kue-badge ${jBadge}">${esc(r.jenis_instrumen)}</span>
                        ${tahapBadge}
                    </div>
                    ${statusHtml}
                </div>
                <div class="sk-card-title">${esc(r.judul)}</div>
                <div style="font-size:12.5px; color:#475569; line-height:1.5;">${esc(r.tujuan_instrumen || r.deskripsi || 'Instrumen pengumpulan data dan refleksi kelas melalui Ilmuna Exam Browser.')}</div>
                ${scheduleInfo}
                <div style="display:flex; gap:5px; flex-wrap:wrap;">
                    ${scalesHtml}
                    <span class="kue-badge kue-badge--slate">${r.total_item} Pernyataan</span>
                    <span class="kue-badge kue-badge--slate">${r.durasi_menit > 0 ? r.durasi_menit + ' Menit' : 'Fleksibel'}</span>
                </div>
                <div style="margin-top:auto; display:flex; flex-direction:column; gap:8px;">${footerBlock}</div>
            </div>`;
        }).join('');

        document.querySelectorAll('.btn-copy-cred').forEach(btn => {
            btn.onclick = async () => {
                try {
                    await navigator.clipboard.writeText(btn.dataset.val || '');
                    Ilmuna.toast('success', 'Disalin', `${btn.dataset.lbl} berhasil disalin ke clipboard.`);
                } catch (_) {
                    Ilmuna.toast('info', btn.dataset.lbl, btn.dataset.val || '');
                }
            };
        });
    }

    document.querySelectorAll('#siswaKueTabs .curriculum-tab-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('#siswaKueTabs .curriculum-tab-btn').forEach(x => x.classList.remove('is-active'));
            btn.classList.add('is-active');
            activeFilter = btn.dataset.filter;
            renderGrid();
        });
    });

    loadList();
});
</script>
<?php require_once BASE_PATH . '/includes/footer.php'; ?>
