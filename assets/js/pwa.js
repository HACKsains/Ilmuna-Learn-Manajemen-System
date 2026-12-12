/**
 * =============================================================================
 * ILMUNA LEARN - PWA Helper (Install + GPS Prayer Times + Adzan Jiharkah Penuh)
 * =============================================================================
 * Dimuat otomatis lewat renderPwaHead() di config.php.
 *
 * Fitur:
 *  1. Tombol install PWA (`[data-pwa-install]`)
 *  2. Jadwal Shalat 5 Waktu MURNI berbasis lokasi GPS pengguna (tanpa hardcode)
 *  3. Pemutar Audio Adzan Jiharkah (`assets/audio/adzan-jiharkah.m4a`) yang
 *     WAJIB diputar sampai selesai tanpa tombol hentikan/tutup selama berkumandang
 *  4. Web Push latar belakang (VAPID) + Periodic Sync + Modal Pengaturan (`[data-pwa-notif]`)
 * =============================================================================
 */
(function (window, document, navigator) {
    'use strict';

    var script = document.currentScript;
    var BASE = (script && script.getAttribute('data-base')) || '';
    BASE = BASE.replace(/\/+$/, '') + '/';

    var PREFS_STORAGE_KEY = 'ilmuna_pwa_notif_prefs_v2';
    var ADZAN_AUDIO_URL = BASE + 'assets/audio/adzan-jiharkah.m4a';
    var deferredPrompt = null;
    var swRegistration = null;
    var cachedSchedule = null;
    var activeAdzanAudio = null;
    var isAdzanPlaying = false;
    var ua = navigator.userAgent || '';
    var isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var isInAppBrowser = /FBAN|FBAV|Instagram|Line\/|WhatsApp|TikTok/i.test(ua);
    var secure = window.isSecureContext || location.hostname === 'localhost' || location.hostname === '127.0.0.1';

    function isStandalone() {
        return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
            (window.matchMedia && window.matchMedia('(display-mode: minimal-ui)').matches) ||
            navigator.standalone === true;
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatTimeSec(sec) {
        sec = Math.max(0, Math.floor(sec || 0));
        var m = Math.floor(sec / 60);
        var s = sec % 60;
        return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    }

    function loadPrefs() {
        var defaults = {
            push_active: false,
            notify_prayer: true,
            notify_update: true,
            mode: 'auto',
            lat: null,
            lon: null,
            city_label: '',
            last_update_code: 0,
            last_prayer_key: ''
        };
        try {
            var raw = localStorage.getItem(PREFS_STORAGE_KEY);
            if (!raw) return defaults;
            var parsed = JSON.parse(raw);
            var merged = Object.assign(defaults, parsed || {});
            merged.notify_prayer = true;
            merged.notify_update = true;
            return merged;
        } catch (e) {
            return defaults;
        }
    }

    function savePrefs(prefs) {
        try {
            localStorage.setItem(PREFS_STORAGE_KEY, JSON.stringify(prefs));
        } catch (e) { /* abaikan */ }
        postPrefsToSw(prefs);
    }

    function postPrefsToSw(prefs) {
        try {
            var target = (swRegistration && (swRegistration.active || swRegistration.waiting)) ||
                (navigator.serviceWorker && navigator.serviceWorker.controller);
            if (target && typeof target.postMessage === 'function') {
                target.postMessage({ type: 'SAVE_PWA_PREFS', prefs: prefs });
            }
        } catch (e) { /* abaikan */ }
    }

    function showToast(type, title, msg) {
        if (window.Ilmuna && typeof window.Ilmuna.toast === 'function') {
            window.Ilmuna.toast(type, title, msg);
        }
    }

    function showGuide(title, html) {
        if (window.Ilmuna && typeof window.Ilmuna.alert === 'function') {
            window.Ilmuna.alert('info', title, html, 'Mengerti');
        } else {
            showToast('info', title, html.replace(/<[^>]+>/g, ' '));
        }
    }

    // -------------------------------------------------------------------------
    // 1. Registrasi Service Worker + Bridge Pesan Adzan
    // -------------------------------------------------------------------------
    if ('serviceWorker' in navigator && secure) {
        navigator.serviceWorker.addEventListener('message', function (event) {
            var msg = event.data;
            if (msg && msg.type === 'PLAY_ADZAN_FULL') {
                playFullAdzan(msg.prayer || 'Shalat', msg.time || '', msg.city || 'Lokasi GPS Anda');
            }
        });

        window.addEventListener('load', function () {
            navigator.serviceWorker.register(BASE + 'sw.js', { scope: BASE })
                .then(function (reg) {
                    swRegistration = reg;
                    postPrefsToSw(loadPrefs());
                    syncExistingPushSubscription(reg);
                    registerPeriodicSyncSafe(reg);
                })
                .catch(function (err) {
                    console.warn('[IlmunaPWA] Gagal mendaftarkan service worker:', err);
                });
        });
    }

    function registerPeriodicSyncSafe(reg) {
        if (!reg || !('periodicSync' in reg)) return;
        try {
            if (navigator.permissions && navigator.permissions.query) {
                navigator.permissions.query({ name: 'periodic-background-sync' })
                    .then(function (status) {
                        if (status.state === 'granted') {
                            reg.periodicSync.register('ilmuna-bg-sync', { minInterval: 60 * 60 * 1000 }).catch(function () {});
                        }
                    })
                    .catch(function () {});
            }
        } catch (e) { /* tidak didukung */ }
    }

    function syncExistingPushSubscription(reg) {
        if (!reg || !reg.pushManager) return;
        reg.pushManager.getSubscription().then(function (sub) {
            var prefs = loadPrefs();
            var active = !!sub && ('Notification' in window && Notification.permission === 'granted');
            if (prefs.push_active !== active) {
                prefs.push_active = active;
                savePrefs(prefs);
            }
            updateBellIndicator();
            if (active && sub && prefs.lat != null && prefs.lon != null) {
                sendSubscriptionToServer(sub, prefs).catch(function () {});
            }
        }).catch(function () {});
    }

    function urlBase64ToUint8Array(base64String) {
        var padding = '='.repeat((4 - (base64String.length % 4)) % 4);
        var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        var rawData = window.atob(base64);
        var outputArray = new Uint8Array(rawData.length);
        for (var i = 0; i < rawData.length; ++i) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        return outputArray;
    }

    function sendSubscriptionToServer(sub, prefs) {
        var tz = 'Asia/Jakarta';
        try {
            tz = Intl.DateTimeFormat().resolvedOptions().timeZone || tz;
        } catch (e) { /* fallback */ }

        var subJson = sub.toJSON ? sub.toJSON() : sub;
        return fetch(BASE + 'api/pwa-push.php?action=subscribe', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                endpoint: subJson.endpoint,
                keys: subJson.keys || {},
                subscription: subJson,
                location_mode: 'auto',
                kota_id: null,
                latitude: prefs.lat,
                longitude: prefs.lon,
                city_label: prefs.city_label || (cachedSchedule && cachedSchedule.location && cachedSchedule.location.city) || '',
                timezone: tz,
                notify_prayer: prefs.notify_prayer !== false ? 1 : 0,
                notify_update: prefs.notify_update !== false ? 1 : 0
            })
        }).then(function (r) { return r.json(); });
    }

    function subscribePush(customPrefs) {
        var prefs = customPrefs || loadPrefs();
        if (!('Notification' in window)) {
            showToast('warning', 'Tidak Didukung', 'Browser ini belum mendukung notifikasi perangkat.');
            return Promise.resolve({ success: false, reason: 'unsupported' });
        }
        if (!secure) {
            showToast('warning', 'Butuh HTTPS', 'Push notifikasi latar belakang hanya aktif pada koneksi aman HTTPS atau localhost.');
            return Promise.resolve({ success: false, reason: 'insecure' });
        }

        return Notification.requestPermission().then(function (permission) {
            if (permission !== 'granted') {
                showToast('warning', 'Izin Notifikasi Ditolak', 'Aktifkan izin notifikasi di pengaturan browser agar adzan & pembaruan dapat tampil.');
                return { success: false, reason: 'denied' };
            }

            if (!('serviceWorker' in navigator)) {
                prefs.push_active = true;
                savePrefs(prefs);
                updateBellIndicator();
                return { success: true, mode: 'local_only' };
            }

            return navigator.serviceWorker.ready.then(function (reg) {
                swRegistration = reg;
                registerPeriodicSyncSafe(reg);

                if (!('PushManager' in window) || !reg.pushManager) {
                    prefs.push_active = true;
                    savePrefs(prefs);
                    updateBellIndicator();
                    return { success: true, mode: 'sw_local' };
                }

                return fetch(BASE + 'api/pwa-push.php?action=vapid_public_key', { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (keyData) {
                        var pubKey = (keyData && keyData.data && keyData.data.public_key) || (keyData && keyData.publicKey) || '';
                        if (!keyData || !keyData.success || !pubKey) {
                            throw new Error('Kunci VAPID server tidak tersedia.');
                        }
                        return reg.pushManager.getSubscription().then(function (existing) {
                            if (existing) return existing;
                            return reg.pushManager.subscribe({
                                userVisibleOnly: true,
                                applicationServerKey: urlBase64ToUint8Array(pubKey)
                            });
                        });
                    })
                    .then(function (sub) {
                        return sendSubscriptionToServer(sub, prefs).then(function (res) {
                            prefs.push_active = true;
                            savePrefs(prefs);
                            updateBellIndicator();
                            return { success: true, mode: 'web_push', server: res };
                        });
                    })
                    .catch(function (err) {
                        console.warn('[IlmunaPWA] Fallback ke notifikasi lokal/SW:', err);
                        prefs.push_active = true;
                        savePrefs(prefs);
                        updateBellIndicator();
                        return { success: true, mode: 'sw_fallback', warning: err.message };
                    });
            });
        });
    }

    function unsubscribePush() {
        var prefs = loadPrefs();
        prefs.push_active = false;
        savePrefs(prefs);
        updateBellIndicator();

        if (!('serviceWorker' in navigator)) return Promise.resolve({ success: true });
        return navigator.serviceWorker.ready.then(function (reg) {
            if (!reg.pushManager) return { success: true };
            return reg.pushManager.getSubscription().then(function (sub) {
                if (!sub) return { success: true };
                var ep = sub.endpoint;
                return sub.unsubscribe().then(function () {
                    return fetch(BASE + 'api/pwa-push.php?action=unsubscribe', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ endpoint: ep })
                    }).then(function () { return { success: true }; }).catch(function () { return { success: true }; });
                });
            });
        }).catch(function () { return { success: true }; });
    }

    function showWaNotificationLocal(payload) {
        if (!('Notification' in window) || Notification.permission !== 'granted') {
            showToast('info', payload.title || 'Notifikasi', payload.body || '');
            return;
        }
        var swTarget = (swRegistration && swRegistration.active) ||
            (navigator.serviceWorker && navigator.serviceWorker.controller);
        if (swTarget && typeof swTarget.postMessage === 'function') {
            swTarget.postMessage({ type: 'SHOW_LOCAL_NOTIF', payload: payload });
            return;
        }
        try {
            new Notification(payload.title || 'Ilmuna Learn', {
                body: payload.body || '',
                icon: BASE + 'assets/pwa/icon-192.png',
                tag: payload.tag || 'ilmuna-local'
            });
        } catch (e) {
            showToast('info', payload.title || 'Notifikasi', payload.body || '');
        }
    }

    // -------------------------------------------------------------------------
    // 2. PEMUTAR ADZAN JIHARKAH PENUH (WAJIB DIPUTAR SAMPAI HABIS)
    // -------------------------------------------------------------------------
    function playFullAdzan(prayerName, prayerTime, cityLabel) {
        injectNotifModalStyles();

        if (isAdzanPlaying && activeAdzanAudio && !activeAdzanAudio.ended) {
            showToast('info', 'Adzan Sedang Berlangsung', 'Adzan Jiharkah wajib diputar penuh sampai selesai.');
            return;
        }

        var oldBanner = document.getElementById('ilmunaAdzanBanner');
        if (oldBanner) oldBanner.remove();

        var area = cityLabel || loadPrefs().city_label || 'Lokasi GPS Anda';
        var timeSuffix = prayerTime ? (' • ' + prayerTime) : '';

        var banner = document.createElement('div');
        banner.id = 'ilmunaAdzanBanner';
        banner.className = 'ilm-adzan-banner';
        banner.innerHTML =
            '<div class="ilm-adzan-head">' +
                '<div class="ilm-adzan-badge">🕌 ADZAN JIHARKAH</div>' +
                '<span class="ilm-adzan-lock" id="ilmAdzanLockBadge">🔒 Wajib sampai habis</span>' +
            '</div>' +
            '<div class="ilm-adzan-title">Waktu Shalat ' + escapeHtml(prayerName || 'Shalat') + escapeHtml(timeSuffix) + '</div>' +
            '<div class="ilm-adzan-sub">Lokasi GPS: ' + escapeHtml(area) + '</div>' +
            '<div class="ilm-adzan-bar-wrap"><div class="ilm-adzan-bar" id="ilmAdzanBar"></div></div>' +
            '<div class="ilm-adzan-meta">' +
                '<span id="ilmAdzanTimeTxt">00:00 / 03:57</span>' +
                '<span id="ilmAdzanStatusTxt">🔊 Sedang mengumandangkan adzan...</span>' +
            '</div>' +
            '<button type="button" class="ilm-adzan-tap-btn" id="ilmAdzanTapPlay" hidden>🔊 Ketuk untuk Memulai Adzan Jiharkah Penuh</button>';
        document.body.appendChild(banner);

        var barEl = document.getElementById('ilmAdzanBar');
        var timeEl = document.getElementById('ilmAdzanTimeTxt');
        var statusEl = document.getElementById('ilmAdzanStatusTxt');
        var lockEl = document.getElementById('ilmAdzanLockBadge');
        var tapBtn = document.getElementById('ilmAdzanTapPlay');

        var audio = new Audio(ADZAN_AUDIO_URL);
        audio.preload = 'auto';
        audio.volume = 1.0;
        activeAdzanAudio = audio;
        isAdzanPlaying = true;
        var finished = false;

        // Cegah jeda/pause di tengah jalan sebelum adzan selesai penuh
        audio.addEventListener('pause', function () {
            if (!finished && !audio.ended && isAdzanPlaying) {
                audio.play().catch(function () {});
            }
        });

        audio.addEventListener('timeupdate', function () {
            var cur = audio.currentTime || 0;
            var dur = (audio.duration && isFinite(audio.duration)) ? audio.duration : 237;
            var pct = Math.min(100, (cur / dur) * 100);
            if (barEl) barEl.style.width = pct.toFixed(1) + '%';
            if (timeEl) timeEl.textContent = formatTimeSec(cur) + ' / ' + formatTimeSec(dur);
        });

        audio.addEventListener('ended', function () {
            finished = true;
            isAdzanPlaying = false;
            activeAdzanAudio = null;
            if (barEl) barEl.style.width = '100%';
            if (lockEl) lockEl.textContent = '✅ Selesai';
            if (statusEl) statusEl.textContent = 'Adzan telah selesai. Mari tunaikan shalat tepat waktu.';
            setTimeout(function () {
                if (banner && banner.parentNode) banner.remove();
            }, 5000);
        });

        audio.addEventListener('error', function () {
            finished = true;
            isAdzanPlaying = false;
            activeAdzanAudio = null;
            if (statusEl) statusEl.textContent = 'Gagal memuat audio adzan. Periksa koneksi internet.';
            setTimeout(function () {
                if (banner && banner.parentNode) banner.remove();
            }, 5000);
        });

        function startPlay() {
            var p = audio.play();
            if (p && typeof p.then === 'function') {
                p.then(function () {
                    if (tapBtn) tapBtn.hidden = true;
                    if (statusEl) statusEl.textContent = '🔊 Sedang mengumandangkan adzan...';
                }).catch(function () {
                    // Autoplay diblokir browser -> tampilkan tombol 1 ketuk wajib putar
                    if (tapBtn) tapBtn.hidden = false;
                    if (statusEl) statusEl.textContent = 'Ketuk tombol di bawah untuk memulai Adzan penuh.';
                });
            }
        }

        if (tapBtn) {
            tapBtn.addEventListener('click', function () {
                startPlay();
            });
        }

        startPlay();
    }

    // -------------------------------------------------------------------------
    // 3. DETEKSI LOKASI GPS AKTUAL (TANPA HARDCODE) & JADWAL SHALAT
    // -------------------------------------------------------------------------
    function detectUserGps(options) {
        options = options || {};
        return new Promise(function (resolve) {
            if (!navigator.geolocation) {
                resolve({ ok: false, reason: 'unsupported' });
                return;
            }
            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    var prefs = loadPrefs();
                    prefs.mode = 'auto';
                    prefs.lat = Number(pos.coords.latitude.toFixed(6));
                    prefs.lon = Number(pos.coords.longitude.toFixed(6));
                    savePrefs(prefs);
                    resolve({ ok: true, lat: prefs.lat, lon: prefs.lon, prefs: prefs });
                },
                function (err) {
                    resolve({ ok: false, reason: (err && err.code === 1) ? 'denied' : 'unavailable' });
                },
                {
                    enableHighAccuracy: !!options.highAccuracy,
                    timeout: options.timeout || 12000,
                    maximumAge: options.force ? 0 : 15 * 60 * 1000
                }
            );
        });
    }

    function readPrayerLocalCache(lat, lon) {
        try {
            var raw = localStorage.getItem('ilmuna_pwa_prayer_cache_v1');
            if (!raw) return null;
            var obj = JSON.parse(raw);
            if (!obj || !obj.data || !obj.data.timings) return null;
            var now = new Date();
            var todayKey = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
            var coordKey = Number(lat).toFixed(2) + ',' + Number(lon).toFixed(2);
            if (obj.date === todayKey && obj.coord === coordKey) {
                return obj.data;
            }
        } catch (e) {}
        return null;
    }

    function writePrayerLocalCache(lat, lon, data) {
        try {
            var now = new Date();
            var todayKey = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
            var coordKey = Number(lat).toFixed(2) + ',' + Number(lon).toFixed(2);
            localStorage.setItem('ilmuna_pwa_prayer_cache_v1', JSON.stringify({
                date: todayKey,
                coord: coordKey,
                data: data
            }));
        } catch (e) {}
    }

    function fetchPrayerSchedule(prefs, forceRefresh) {
        prefs = prefs || loadPrefs();
        if (prefs.lat == null || prefs.lon == null) {
            cachedSchedule = null;
            updateHeaderPrayerLabel();
            return Promise.resolve(null);
        }
        if (!forceRefresh) {
            var localHit = readPrayerLocalCache(prefs.lat, prefs.lon);
            if (localHit) {
                cachedSchedule = localHit;
                updateHeaderPrayerLabel();
                return Promise.resolve(localHit);
            }
        }
        var qp = new URLSearchParams();
        qp.set('lat', String(prefs.lat));
        qp.set('lon', String(prefs.lon));
        if (prefs.city_label && prefs.city_label !== 'Wilayah Anda') {
            qp.set('city', String(prefs.city_label));
        }

        // Stateless public endpoint: credentials 'omit' agar tidak pernah menyentuh PHP session lock
        return fetch(BASE + 'api/prayer-times.php?' + qp.toString(), { credentials: 'omit' })
            .then(function (r) {
                if (!r || !r.ok) return null;
                return r.json();
            })
            .then(function (data) {
                if (data && data.success && data.timings) {
                    cachedSchedule = data;
                    writePrayerLocalCache(prefs.lat, prefs.lon, data);
                    if (data.location && data.location.city) {
                        prefs.city_label = data.location.city;
                        savePrefs(prefs);
                    }
                    updateHeaderPrayerLabel();
                    return data;
                }
                return null;
            })
            .catch(function () { return null; });
    }

    function autoRefreshGpsIfGranted() {
        var prefs = loadPrefs();
        if (!navigator.geolocation) return;
        if (navigator.permissions && navigator.permissions.query) {
            navigator.permissions.query({ name: 'geolocation' }).then(function (st) {
                if (st.state === 'granted') {
                    detectUserGps({ highAccuracy: false, force: false }).then(function (g) {
                        if (g.ok) {
                            fetchPrayerSchedule(g.prefs).then(function () {
                                runForegroundCheck();
                            });
                        }
                    });
                } else if (prefs.lat != null && prefs.lon != null) {
                    fetchPrayerSchedule(prefs).then(function () { runForegroundCheck(); });
                }
            }).catch(function () {
                if (prefs.lat != null && prefs.lon != null) {
                    fetchPrayerSchedule(prefs).then(function () { runForegroundCheck(); });
                }
            });
        } else if (prefs.lat != null && prefs.lon != null) {
            fetchPrayerSchedule(prefs).then(function () { runForegroundCheck(); });
        }
    }

    function computeNextPrayer(timings) {
        if (!timings) return null;
        var order = ['Subuh', 'Dzuhur', 'Ashar', 'Maghrib', 'Isya'];
        var now = new Date();
        var nowMin = now.getHours() * 60 + now.getMinutes();
        for (var i = 0; i < order.length; i++) {
            var name = order[i];
            var hm = timings[name];
            if (!hm || !/^\d{2}:\d{2}$/.test(hm)) continue;
            var parts = hm.split(':');
            var mins = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
            if (mins > nowMin) return { name: name, time: hm };
        }
        return timings.Subuh ? { name: 'Subuh', time: timings.Subuh } : null;
    }

    function updateHeaderPrayerLabel() {
        var els = document.querySelectorAll('[data-pwa-next-prayer]');
        if (!els.length) return;
        var next = cachedSchedule && cachedSchedule.timings ? computeNextPrayer(cachedSchedule.timings) : null;
        var text = next ? (next.name + ' ' + next.time) : 'GPS Shalat';
        els.forEach(function (el) {
            el.textContent = text;
        });
    }

    function updateBellIndicator() {
        var prefs = loadPrefs();
        var active = prefs.push_active && ('Notification' in window && Notification.permission === 'granted');
        document.querySelectorAll('[data-pwa-notif-dot]').forEach(function (dot) {
            dot.hidden = !active;
        });
        document.querySelectorAll('[data-pwa-notif]').forEach(function (btn) {
            btn.classList.toggle('is-push-active', !!active);
        });
    }

    function runForegroundCheck() {
        var prefs = loadPrefs();
        if (prefs.notify_prayer === false) return;
        if (!cachedSchedule || !cachedSchedule.timings) return;

        var now = new Date();
        var nowMin = now.getHours() * 60 + now.getMinutes();
        var todayStr = cachedSchedule.date || now.toISOString().slice(0, 10);
        var city = (cachedSchedule.location && cachedSchedule.location.city) || prefs.city_label || 'Lokasi GPS Anda';
        var order = ['Subuh', 'Dzuhur', 'Ashar', 'Maghrib', 'Isya'];

        for (var i = 0; i < order.length; i++) {
            var pName = order[i];
            var hm = cachedSchedule.timings[pName];
            if (!hm || !/^\d{2}:\d{2}$/.test(hm)) continue;
            var parts = hm.split(':');
            var pMin = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
            var diff = nowMin - pMin;
            var pKey = todayStr + ':' + pName;
            if (diff >= 0 && diff <= 2 && prefs.last_prayer_key !== pKey) {
                prefs.last_prayer_key = pKey;
                savePrefs(prefs);
                showWaNotificationLocal({
                    type: 'prayer',
                    play_adzan: true,
                    prayer: pName,
                    time: hm,
                    city: city,
                    title: '🕌 Adzan ' + pName + ' • ' + city,
                    body: 'Telah masuk waktu Shalat ' + pName + ' pukul ' + hm + ' (' + city + '). Adzan Jiharkah sedang berkumandang.',
                    tag: 'ilmuna-prayer-' + pName.toLowerCase(),
                    url: '?play_adzan=1&prayer=' + encodeURIComponent(pName) + '&time=' + encodeURIComponent(hm) + '&city=' + encodeURIComponent(city)
                });
                playFullAdzan(pName, hm, city);
                break;
            }
        }
    }

    function checkApkUpdateForeground() {
        var prefs = loadPrefs();
        if (prefs.notify_update === false) return;
        fetch(BASE + 'api/check-update.php?t=' + Date.now(), { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (u) {
                var vCode = parseInt((u && u.versionCode) || 0, 10);
                if (!u || !u.hasApkFile || vCode <= 0) return;
                var lastCode = parseInt(prefs.last_update_code || 0, 10);
                if (lastCode === 0) {
                    prefs.last_update_code = vCode;
                    savePrefs(prefs);
                    return;
                }
                if (vCode > lastCode) {
                    prefs.last_update_code = vCode;
                    savePrefs(prefs);
                    var firstLine = String(u.changelog || 'Versi baru Ilmuna Exam Browser siap dipasang.').split(/\r?\n/)[0].replace(/^[-•*\s]+/, '');
                    showWaNotificationLocal({
                        type: 'apk_update',
                        title: 'Pembaruan Ilmuna Exam v' + (u.versionName || 'Terbaru'),
                        body: firstLine + ' — Ketuk untuk mengunduh APK terbaru.',
                        tag: 'ilmuna-apk-update-' + vCode,
                        url: 'download-exam.php'
                    });
                }
            })
            .catch(function () {});
    }

    // -------------------------------------------------------------------------
    // 4. MODAL PENGATURAN NOTIFIKASI GPS & ADZAN (LUMINA GOLD, 360px+)
    // -------------------------------------------------------------------------
    function injectNotifModalStyles() {
        if (document.getElementById('ilmuna-pwa-notif-style')) return;
        var style = document.createElement('style');
        style.id = 'ilmuna-pwa-notif-style';
        style.textContent =
            '.ilm-pwa-backdrop{position:fixed;inset:0;z-index:10050;background:rgba(15,29,47,.56);backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;padding:14px;animation:ilmPwaFade .18s ease-out}' +
            '@keyframes ilmPwaFade{from{opacity:0}to{opacity:1}}' +
            '.ilm-pwa-modal{width:100%;max-width:450px;max-height:92vh;overflow-y:auto;background:#fff;border-radius:24px;box-shadow:0 24px 60px rgba(15,29,47,.28);border:1px solid #E2E8F0;font-family:"Plus Jakarta Sans",system-ui,sans-serif;color:#0F1D2F;position:relative}' +
            '.ilm-pwa-topbar{height:4px;background:linear-gradient(90deg,#1D3B5E,#0D7A87,#F59E0B);border-radius:24px 24px 0 0}' +
            '.ilm-pwa-body{padding:20px}' +
            '.ilm-pwa-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:14px}' +
            '.ilm-pwa-title{font-family:"Outfit",sans-serif;font-size:17px;font-weight:800;color:#1D3B5E;margin:0;line-height:1.25}' +
            '.ilm-pwa-sub{font-size:12px;color:#64748B;margin:3px 0 0}' +
            '.ilm-pwa-close{width:34px;height:34px;border-radius:10px;border:1px solid #E2E8F0;background:#F8FAFC;color:#475569;cursor:pointer;font-size:18px;line-height:1;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}' +
            '.ilm-pwa-close:hover{background:#F1F5F9;color:#0F1D2F}' +
            '.ilm-pwa-status{display:flex;align-items:center;gap:8px;padding:10px 12px;border-radius:12px;font-size:12px;font-weight:600;margin-bottom:12px}' +
            '.ilm-pwa-status.active{background:#ECFDF5;color:#065F46;border:1px solid #A7F3D0}' +
            '.ilm-pwa-status.idle{background:#FFFBEB;color:#92400E;border:1px solid #FDE68A}' +
            '.ilm-pwa-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px 13px;border-radius:14px;border:1px solid #E2E8F0;background:#F8FAFC;margin-bottom:9px}' +
            '.ilm-pwa-row strong{display:block;font-size:13px;color:#0F1D2F}' +
            '.ilm-pwa-row span{display:block;font-size:11.5px;color:#64748B;margin-top:2px}' +
            '.ilm-pwa-switch{position:relative;width:44px;height:24px;flex-shrink:0}' +
            '.ilm-pwa-switch input{opacity:0;width:0;height:0}' +
            '.ilm-pwa-slider{position:absolute;inset:0;background:#CBD5E1;border-radius:999px;cursor:pointer;transition:.2s}' +
            '.ilm-pwa-slider:before{content:"";position:absolute;width:18px;height:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.2s;box-shadow:0 1px 3px rgba(0,0,0,.2)}' +
            '.ilm-pwa-switch input:checked+.ilm-pwa-slider{background:#0D7A87}' +
            '.ilm-pwa-switch input:checked+.ilm-pwa-slider:before{transform:translateX(20px)}' +
            '.ilm-pwa-card{background:#F1F8FA;border:1px solid #CBE7ED;border-radius:16px;padding:13px;margin:12px 0}' +
            '.ilm-pwa-region-title{font-weight:800;font-size:13px;color:#1D3B5E}' +
            '.ilm-pwa-region-src{font-size:11px;color:#475569;margin-top:2px}' +
            '.ilm-pwa-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:6px;margin-top:10px}' +
            '.ilm-pwa-cell{background:#fff;border:1px solid #E2E8F0;border-radius:10px;padding:7px 4px;text-align:center}' +
            '.ilm-pwa-cell small{display:block;font-size:10px;color:#64748B;font-weight:700}' +
            '.ilm-pwa-cell b{display:block;font-size:12.5px;color:#0D7A87;margin-top:2px;font-variant-numeric:tabular-nums}' +
            '.ilm-pwa-btn-row{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}' +
            '.ilm-pwa-btn{flex:1;min-width:120px;padding:9px 12px;border-radius:11px;font-size:12px;font-weight:700;cursor:pointer;border:1px solid transparent;transition:.15s}' +
            '.ilm-pwa-btn-primary{background:#0D7A87;color:#fff}' +
            '.ilm-pwa-btn-primary:hover{background:#095963}' +
            '.ilm-pwa-btn-outline{background:#fff;color:#0D7A87;border-color:#0D7A87}' +
            '.ilm-pwa-btn-gold{background:#FFFBEB;color:#B45309;border-color:#F59E0B}' +
            '.ilm-adzan-banner{position:fixed;right:16px;bottom:16px;z-index:10100;width:min(380px,calc(100vw - 24px));background:linear-gradient(135deg,#0F1D2F 0%,#1D3B5E 65%,#0D7A87 100%);color:#fff;border-radius:20px;padding:16px;box-shadow:0 20px 50px rgba(11,22,38,.45);border:1px solid rgba(251,191,36,.45);font-family:"Plus Jakarta Sans",system-ui,sans-serif;animation:ilmPwaFade .2s ease-out}' +
            '.ilm-adzan-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px}' +
            '.ilm-adzan-badge{font-size:10.5px;font-weight:800;letter-spacing:.06em;color:#FDE68A}' +
            '.ilm-adzan-lock{font-size:10.5px;font-weight:700;background:rgba(245,158,11,.22);border:1px solid rgba(251,191,36,.45);color:#FEF3C7;padding:2px 8px;border-radius:999px}' +
            '.ilm-adzan-title{font-family:"Outfit",sans-serif;font-size:16px;font-weight:800;line-height:1.25}' +
            '.ilm-adzan-sub{font-size:12px;color:#CBD5E1;margin-top:2px}' +
            '.ilm-adzan-bar-wrap{height:6px;background:rgba(255,255,255,.18);border-radius:999px;overflow:hidden;margin:11px 0 6px}' +
            '.ilm-adzan-bar{height:100%;width:0;background:linear-gradient(90deg,#F59E0B,#FDE68A);border-radius:999px;transition:width .25s linear}' +
            '.ilm-adzan-meta{display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:11px;color:#E2E8F0}' +
            '.ilm-adzan-tap-btn{width:100%;margin-top:10px;padding:10px 12px;border-radius:12px;border:0;background:#F59E0B;color:#0F1D2F;font-weight:800;font-size:12.5px;cursor:pointer}' +
            '@media(max-width:420px){.ilm-pwa-grid{grid-template-columns:repeat(3,1fr)}.ilm-pwa-body{padding:16px}.ilm-adzan-banner{right:12px;left:12px;bottom:12px;width:auto}}';
        document.head.appendChild(style);
    }

    function openNotificationSettings() {
        injectNotifModalStyles();
        var existing = document.getElementById('ilmunaPwaNotifBackdrop');
        if (existing) existing.remove();

        var prefs = loadPrefs();
        var isGranted = ('Notification' in window) && Notification.permission === 'granted';
        var isActive = prefs.push_active && isGranted;

        var backdrop = document.createElement('div');
        backdrop.id = 'ilmunaPwaNotifBackdrop';
        backdrop.className = 'ilm-pwa-backdrop';
        backdrop.innerHTML =
            '<div class="ilm-pwa-modal" role="dialog" aria-modal="true" aria-label="Notifikasi Shalat & Pembaruan">' +
                '<div class="ilm-pwa-topbar"></div>' +
                '<div class="ilm-pwa-body">' +
                    '<div class="ilm-pwa-head">' +
                        '<div>' +
                            '<h3 class="ilm-pwa-title">Notifikasi Adzan GPS &amp; Pembaruan</h3>' +
                            '<p class="ilm-pwa-sub">Jadwal shalat 100% mengikuti GPS Anda + Adzan Jiharkah penuh sampai selesai</p>' +
                        '</div>' +
                        '<button type="button" class="ilm-pwa-close" data-close-modal aria-label="Tutup">&times;</button>' +
                    '</div>' +
                    '<div id="ilmPwaStatusBox" class="ilm-pwa-status ' + (isActive ? 'active' : 'idle') + '">' +
                        (isActive
                            ? '✅ Push Latar Belakang Aktif — Notifikasi tetap masuk walau PWA/browser ditutup.'
                            : '🔔 Aktifkan GPS & Push agar notifikasi adzan dan pembaruan tetap masuk saat aplikasi ditutup.') +
                    '</div>' +
                    '<div class="ilm-pwa-card">' +
                        '<div class="ilm-pwa-region-title" id="ilmPwaRegionTitle">Lokasi GPS: Menunggu deteksi GPS Anda...</div>' +
                        '<div class="ilm-pwa-region-src" id="ilmPwaRegionSrc">Klik tombol Deteksi Lokasi GPS agar jadwal mengikuti posisi Anda.</div>' +
                        '<div class="ilm-pwa-grid" id="ilmPwaGrid">' +
                            '<div class="ilm-pwa-cell"><small>Subuh</small><b>--:--</b></div>' +
                            '<div class="ilm-pwa-cell"><small>Dzuhur</small><b>--:--</b></div>' +
                            '<div class="ilm-pwa-cell"><small>Ashar</small><b>--:--</b></div>' +
                            '<div class="ilm-pwa-cell"><small>Maghrib</small><b>--:--</b></div>' +
                            '<div class="ilm-pwa-cell"><small>Isya</small><b>--:--</b></div>' +
                        '</div>' +
                        '<div class="ilm-pwa-btn-row">' +
                            '<button type="button" class="ilm-pwa-btn ilm-pwa-btn-outline" id="ilmBtnDetectGps">📍 Deteksi Lokasi GPS Saya</button>' +
                        '</div>' +
                    '</div>' +
                    '<div class="ilm-pwa-btn-row">' +
                        '<button type="button" class="ilm-pwa-btn ilm-pwa-btn-primary" id="ilmBtnEnablePush">' + (isActive ? 'Simpan & Sinkronkan Push' : 'Aktifkan GPS & Push Latar Belakang') + '</button>' +
                        '<button type="button" class="ilm-pwa-btn ilm-pwa-btn-gold" id="ilmBtnTestNotif">🔊 Tes WA &amp; Adzan</button>' +
                    '</div>' +
                '</div>' +
            '</div>';

        document.body.appendChild(backdrop);

        function closeModal() {
            backdrop.remove();
        }
        backdrop.addEventListener('click', function (e) {
            if (e.target === backdrop || e.target.closest('[data-close-modal]')) closeModal();
        });

        function renderScheduleUI(data) {
            var titleEl = document.getElementById('ilmPwaRegionTitle');
            var srcEl = document.getElementById('ilmPwaRegionSrc');
            var gridEl = document.getElementById('ilmPwaGrid');
            if (!titleEl || !gridEl) return;
            var cur = loadPrefs();
            if (data && data.timings) {
                var city = (data.location && data.location.city) || cur.city_label || 'Lokasi GPS Anda';
                var coordStr = (cur.lat != null && cur.lon != null)
                    ? (' (' + Number(cur.lat).toFixed(4) + ', ' + Number(cur.lon).toFixed(4) + ')')
                    : '';
                titleEl.textContent = 'Lokasi GPS: ' + city;
                if (srcEl) srcEl.textContent = (data.source || 'Kemenag RI (GPS)') + coordStr + ' • ' + (data.date || '');
                var order = ['Subuh', 'Dzuhur', 'Ashar', 'Maghrib', 'Isya'];
                gridEl.innerHTML = order.map(function (k) {
                    return '<div class="ilm-pwa-cell"><small>' + k + '</small><b>' + escapeHtml(data.timings[k] || '--:--') + '</b></div>';
                }).join('');
            } else {
                titleEl.textContent = 'Lokasi GPS Belum Aktif';
                if (srcEl) srcEl.textContent = 'Izinkan akses GPS browser agar jadwal shalat akurat sesuai posisi Anda.';
            }
        }

        if (cachedSchedule) {
            renderScheduleUI(cachedSchedule);
        } else if (prefs.lat != null && prefs.lon != null) {
            fetchPrayerSchedule(prefs).then(function (d) { renderScheduleUI(d); });
        } else {
            renderScheduleUI(null);
        }

        function runGpsDetection(btnEl, alsoSyncPush) {
            if (btnEl) {
                btnEl.disabled = true;
                btnEl.textContent = 'Mendeteksi GPS...';
            }
            return detectUserGps({ highAccuracy: true, force: true }).then(function (res) {
                if (!res.ok) {
                    if (btnEl) {
                        btnEl.disabled = false;
                        btnEl.textContent = '📍 Deteksi Lokasi GPS Saya';
                    }
                    showToast('warning', 'GPS Diperlukan', 'Aktifkan GPS dan izinkan akses lokasi pada browser agar jadwal shalat sesuai posisi Anda.');
                    return null;
                }
                return fetchPrayerSchedule(res.prefs, true).then(function (data) {
                    if (btnEl) {
                        btnEl.disabled = false;
                        btnEl.textContent = '📍 Deteksi Lokasi GPS Saya';
                    }
                    renderScheduleUI(data);
                    if (data) {
                        showToast('success', 'Lokasi GPS Terdeteksi', 'Jadwal shalat disinkronkan untuk ' + ((data.location && data.location.city) || 'posisi GPS Anda') + '.');
                        if (alsoSyncPush || loadPrefs().push_active) {
                            subscribePush(loadPrefs());
                        }
                    }
                    return data;
                });
            });
        }

        document.getElementById('ilmBtnDetectGps').addEventListener('click', function () {
            runGpsDetection(this, false);
        });

        document.getElementById('ilmBtnEnablePush').addEventListener('click', function () {
            var btn = this;
            var p = loadPrefs();
            p.notify_update = true;
            p.notify_prayer = true;
            savePrefs(p);

            btn.disabled = true;
            btn.textContent = 'Mendeteksi GPS & Menyinkronkan...';

            var ensureGps = (p.lat != null && p.lon != null)
                ? Promise.resolve({ ok: true, prefs: p })
                : detectUserGps({ highAccuracy: true, force: true });

            ensureGps.then(function (g) {
                var latest = loadPrefs();
                var schedStep = g.ok ? fetchPrayerSchedule(latest) : Promise.resolve(null);
                return schedStep.then(function (d) {
                    if (d) renderScheduleUI(d);
                    return subscribePush(loadPrefs());
                });
            }).then(function (res) {
                btn.disabled = false;
                if (res && res.success) {
                    var statusEl = document.getElementById('ilmPwaStatusBox');
                    if (statusEl) {
                        statusEl.className = 'ilm-pwa-status active';
                        statusEl.textContent = res.mode === 'web_push'
                            ? '✅ Push Latar Belakang Aktif — Notifikasi Adzan GPS & pembaruan tetap masuk walau browser ditutup!'
                            : '✅ Notifikasi Browser Aktif — Pengingat shalat GPS & Adzan Jiharkah telah aktif.';
                    }
                    btn.textContent = 'Simpan & Sinkronkan Push';
                    showToast('success', 'Notifikasi Aktif', 'Pengingat Adzan sesuai GPS & notifikasi pembaruan berhasil diaktifkan.');
                } else {
                    btn.textContent = 'Aktifkan GPS & Push Latar Belakang';
                }
            });
        });

        document.getElementById('ilmBtnTestNotif').addEventListener('click', function () {
            testNotification();
        });
    }

    function testNotification() {
        var runPreview = function () {
            var city = (cachedSchedule && cachedSchedule.location && cachedSchedule.location.city) || loadPrefs().city_label || 'Lokasi GPS Anda';
            var next = cachedSchedule && cachedSchedule.timings ? computeNextPrayer(cachedSchedule.timings) : { name: 'Shalat', time: '' };

            playFullAdzan(next.name, next.time, city);

            showWaNotificationLocal({
                type: 'prayer',
                play_adzan: true,
                prayer: next.name,
                time: next.time,
                city: city,
                title: '🕌 Adzan ' + next.name + ' • ' + city,
                body: 'Adzan Jiharkah sedang dikumandangkan penuh sampai selesai (' + city + ').',
                tag: 'ilmuna-preview-prayer',
                url: '?play_adzan=1&prayer=' + encodeURIComponent(next.name) + '&time=' + encodeURIComponent(next.time) + '&city=' + encodeURIComponent(city)
            });

            setTimeout(function () {
                showWaNotificationLocal({
                    type: 'apk_update',
                    title: 'Pembaruan Ilmuna Exam Browser Tersedia',
                    body: 'Versi terbaru APK Exam Browser siap dipasang. Ketuk "Unduh & Pasang" untuk memperbarui.',
                    tag: 'ilmuna-preview-update',
                    url: 'download-exam.php'
                });
            }, 900);

            showToast('success', 'Pratinjau Dimulai', 'Adzan Jiharkah sedang diputar penuh sampai selesai beserta pop-up notifikasi WA.');
        };

        if ('Notification' in window && Notification.permission !== 'granted') {
            subscribePush().then(function () { runPreview(); });
        } else {
            runPreview();
        }
    }

    // -------------------------------------------------------------------------
    // 5. Tombol install PWA (`[data-pwa-install]`)
    // -------------------------------------------------------------------------
    function buttons() {
        return Array.prototype.slice.call(document.querySelectorAll('[data-pwa-install]'));
    }

    function refreshButtons() {
        var show = !isStandalone();
        buttons().forEach(function (btn) {
            btn.hidden = !show;
            btn.classList.toggle('pwa-ready', !!deferredPrompt);
        });
    }

    function install() {
        if (isStandalone()) {
            showGuide('Sudah Terpasang', 'Aplikasi Ilmuna Learn sudah terpasang di perangkat ini.');
            return Promise.resolve('installed');
        }

        if (deferredPrompt) {
            var promptEvent = deferredPrompt;
            deferredPrompt = null;
            promptEvent.prompt();
            return promptEvent.userChoice.then(function (choice) {
                refreshButtons();
                return choice && choice.outcome;
            });
        }

        if (isIOS) {
            showGuide('Pasang di iPhone / iPad',
                'Buka halaman ini di <b>Safari</b>, lalu:<br>' +
                '1. Ketuk tombol <b>Bagikan</b> (ikon kotak dengan panah ke atas).<br>' +
                '2. Pilih <b>Tambah ke Layar Utama</b>.<br>' +
                '3. Ketuk <b>Tambah</b>.');
        } else if (isInAppBrowser) {
            showGuide('Buka di Browser',
                'Aplikasi tidak bisa dipasang dari browser bawaan aplikasi ini.<br>' +
                'Ketuk menu <b>⋮</b> lalu pilih <b>Buka di Chrome / Browser</b>, kemudian tekan tombol install lagi.');
        } else if (!secure) {
            showGuide('Belum Bisa Dipasang',
                'Instalasi aplikasi hanya tersedia melalui koneksi aman (<b>HTTPS</b>).');
        } else {
            showGuide('Pasang Aplikasi',
                'Buka menu browser (<b>⋮</b> atau <b>…</b>), lalu pilih<br>' +
                '<b>Instal aplikasi</b> / <b>Tambahkan ke Layar Utama</b>.<br><br>' +
                'Jika menu tidak muncul, muat ulang halaman lalu coba lagi.');
        }
        return Promise.resolve('manual');
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        refreshButtons();
    });

    window.addEventListener('appinstalled', function () {
        deferredPrompt = null;
        refreshButtons();
        showToast('success', 'Berhasil Dipasang', 'Ilmuna Learn sudah ada di layar utama perangkat Anda.');
    });

    document.addEventListener('click', function (e) {
        var installBtn = e.target.closest && e.target.closest('[data-pwa-install]');
        if (installBtn) {
            e.preventDefault();
            install();
            return;
        }
        var notifBtn = e.target.closest && e.target.closest('[data-pwa-notif]');
        if (notifBtn) {
            e.preventDefault();
            openNotificationSettings();
        }
    });

    function checkUrlTriggerAdzan() {
        try {
            var sp = new URLSearchParams(window.location.search);
            if (sp.get('play_adzan') === '1') {
                var p = sp.get('prayer') || 'Shalat';
                var t = sp.get('time') || '';
                var c = sp.get('city') || loadPrefs().city_label || 'Lokasi GPS Anda';
                playFullAdzan(p, t, c);
                if (window.history && window.history.replaceState) {
                    sp.delete('play_adzan');
                    sp.delete('prayer');
                    sp.delete('time');
                    sp.delete('city');
                    var qs = sp.toString();
                    var cleanUrl = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
                    window.history.replaceState({}, document.title, cleanUrl);
                }
            }
        } catch (e) { /* abaikan */ }
    }

    function initAfterDom() {
        refreshButtons();
        updateBellIndicator();
        updateHeaderPrayerLabel();
        autoRefreshGpsIfGranted();
        checkApkUpdateForeground();
        checkUrlTriggerAdzan();
        setInterval(function () {
            updateHeaderPrayerLabel();
            runForegroundCheck();
        }, 60 * 1000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAfterDom);
    } else {
        initAfterDom();
    }

    window.IlmunaPWA = {
        install: install,
        isInstalled: isStandalone,
        canPrompt: function () { return !!deferredPrompt; },
        openNotificationSettings: openNotificationSettings,
        subscribePush: subscribePush,
        unsubscribePush: unsubscribePush,
        testNotification: testNotification,
        playFullAdzan: playFullAdzan
    };
})(window, document, navigator);
