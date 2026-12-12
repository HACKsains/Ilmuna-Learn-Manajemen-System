/**
 * =============================================================================
 * ILMUNA LEARN - Service Worker (PWA + Background Web Push + Periodic Sync)
 * =============================================================================
 * Strategi:
 *  - Halaman (navigasi)  : SELALU dari jaringan (data login/nilai tidak di-cache).
 *                          Jika offline -> tampilkan offline.html.
 *  - Aset statis /assets : stale-while-revalidate (cepat + tetap ter-update).
 *  - API, upload, POST   : tidak disentuh oleh fetch cache.
 *  - Web Push (`push`)   : Menampilkan notifikasi gaya WhatsApp untuk waktu shalat
 *                          sesuai daerah & pembaruan APK meski PWA/browser ditutup!
 *  - Periodic Sync       : Sinkronisasi latar belakang cadangan pada Android Chrome.
 *
 * Naikkan CACHE_VERSION setiap kali ingin memaksa semua cache lama dibuang.
 * =============================================================================
 */
var CACHE_VERSION = 'v5';
var STATIC_CACHE  = 'ilmuna-static-' + CACHE_VERSION;
var META_CACHE    = 'ilmuna-pwa-meta';
var SCOPE         = self.registration.scope; // mis. https://learn.ilmuna.my.id/
var OFFLINE_URL   = new URL('offline.html', SCOPE).href;
var DEFAULT_ICON  = new URL('assets/pwa/icon-192.png', SCOPE).href;
var DEFAULT_BADGE = new URL('assets/pwa/badge-gunungan-96.png', SCOPE).href;
var PREFS_KEY_URL = new URL('_ilmuna_pwa_prefs.json', SCOPE).href;

var PRECACHE_URLS = [
    'offline.html',
    'manifest.json',
    'assets/pwa/icon-192.png',
    'assets/pwa/icon-512.png',
    'assets/pwa/badge-gunungan-96.png',
    'assets/img/gunungan.png'
].map(function (p) { return new URL(p, SCOPE).href; });

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then(function (cache) { return cache.addAll(PRECACHE_URLS); })
            .then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil((async function () {
        var keys = await caches.keys();
        await Promise.all(keys.map(function (key) {
            if (key.indexOf('ilmuna-') === 0 && key !== STATIC_CACHE && key !== META_CACHE) {
                return caches.delete(key);
            }
        }));
        if (self.registration.navigationPreload) {
            try { await self.registration.navigationPreload.disable(); } catch (e) { /* abaikan */ }
        }
        await self.clients.claim();
    })());
});

function isStaticAsset(url, request) {
    if (url.origin !== self.location.origin) return false;
    if (!url.href.startsWith(SCOPE)) return false;
    var path = url.href.slice(SCOPE.length);
    if (path.indexOf('assets/') !== 0) return false;
    return ['style', 'script', 'image', 'font', 'audio'].indexOf(request.destination) !== -1 ||
        /\.(css|js|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|otf|m4a|mp3|ogg|wav)$/i.test(url.pathname);
}

self.addEventListener('fetch', function (event) {
    var request = event.request;
    if (request.method !== 'GET') {
        if (event.preloadResponse) {
            event.waitUntil(Promise.resolve(event.preloadResponse).catch(function () {}));
        }
        return;
    }

    var url = new URL(request.url);

    // 1) Navigasi halaman -> network-first, fallback offline.html
    if (request.mode === 'navigate') {
        event.respondWith((async function () {
            try {
                var preload = event.preloadResponse
                    ? await Promise.resolve(event.preloadResponse).catch(function () { return null; })
                    : null;
                if (preload) return preload;
                return await fetch(request);
            } catch (err) {
                var cached = await caches.match(OFFLINE_URL);
                return cached || new Response('Anda sedang offline.', {
                    status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' }
                });
            }
        })());
        return;
    }

    if (event.preloadResponse) {
        event.waitUntil(Promise.resolve(event.preloadResponse).catch(function () {}));
    }

    // 2) Aset statis -> stale-while-revalidate
    if (isStaticAsset(url, request)) {
        event.respondWith((async function () {
            var cache = await caches.open(STATIC_CACHE);
            var cached = await cache.match(request);
            var network = fetch(request).then(function (response) {
                if (response && response.ok && response.type === 'basic') {
                    cache.put(request, response.clone());
                }
                return response;
            }).catch(function () { return cached; });
            return cached || network;
        })());
    }
    // 3) Lainnya (api/, uploads/, *.php, CDN) -> biarkan browser menangani
});

// =============================================================================
// WHATSAPP-STYLE NOTIFICATION RENDERER (Digunakan Push, Periodic Sync & Local)
// =============================================================================
function buildNotificationOptions(payload) {
    var type = payload.type || 'general';
    var isUpdate = (type === 'apk_update' || type === 'app_update');
    var isPrayer = (type === 'prayer' || type === 'prayer_time');
    var icon = payload.icon ? new URL(payload.icon, SCOPE).href : DEFAULT_ICON;
    var badge = payload.badge ? new URL(payload.badge, SCOPE).href : DEFAULT_BADGE;
    var url = payload.url ? new URL(payload.url, SCOPE).href : SCOPE;
    var vibrate = Array.isArray(payload.vibrate)
        ? payload.vibrate
        : (isPrayer ? [220, 120, 220, 120, 260] : [180, 100, 180]);

    var actions = Array.isArray(payload.actions) ? payload.actions : (
        isUpdate
            ? [
                { action: 'open', title: 'Unduh & Pasang' },
                { action: 'dismiss', title: 'Nanti' }
            ]
            : (isPrayer
                ? [
                    { action: 'open', title: '🔊 Dengarkan Adzan' }
                ]
                : [
                    { action: 'open', title: 'Buka Ilmuna' },
                    { action: 'dismiss', title: 'Tutup' }
                ])
    );

    return {
        body: payload.body || '',
        icon: icon,
        badge: badge,
        tag: payload.tag || ('ilmuna-' + type),
        renotify: true,
        requireInteraction: isUpdate || isPrayer,
        vibrate: vibrate,
        timestamp: payload.timestamp || Date.now(),
        actions: actions,
        data: {
            url: url,
            type: type,
            play_adzan: !!payload.play_adzan || isPrayer,
            prayer: payload.prayer || '',
            time: payload.time || '',
            city: payload.city || ''
        }
    };
}

// -----------------------------------------------------------------------------
// 4. WEB PUSH EVENT (Berjalan meski PWA / Browser ditutup penuh!)
// -----------------------------------------------------------------------------
self.addEventListener('push', function (event) {
    var payload = {
        title: 'Ilmuna Learn',
        body: 'Ada pemberitahuan baru dari Ilmuna Learn.',
        type: 'general',
        url: SCOPE
    };

    if (event.data) {
        try {
            var parsed = event.data.json();
            if (parsed && typeof parsed === 'object') {
                payload = Object.assign(payload, parsed);
            }
        } catch (e) {
            try {
                payload.body = event.data.text();
            } catch (e2) { /* abaikan */ }
        }
    }

    var isPrayer = (payload.type === 'prayer' || payload.type === 'prayer_time' || !!payload.play_adzan);

    event.waitUntil((async function () {
        await self.registration.showNotification(payload.title || 'Ilmuna Learn', buildNotificationOptions(payload));
        if (isPrayer) {
            // Jika ada tab Ilmuna terbuka di latar belakang, langsung kumandangkan Adzan Jiharkah penuh!
            var wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            for (var i = 0; i < wins.length; i++) {
                try {
                    wins[i].postMessage({
                        type: 'PLAY_ADZAN_FULL',
                        prayer: payload.prayer || 'Shalat',
                        time: payload.time || '',
                        city: payload.city || 'Lokasi GPS Anda'
                    });
                } catch (e) { /* abaikan */ }
            }
        }
    })());
});

// -----------------------------------------------------------------------------
// 5. NOTIFICATION CLICK HANDLER
// -----------------------------------------------------------------------------
self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    if (event.action === 'dismiss') return;

    var data = event.notification.data || {};
    var targetUrl = data.url || SCOPE;

    event.waitUntil((async function () {
        var allClients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (var i = 0; i < allClients.length; i++) {
            var client = allClients[i];
            if (client.url && client.url.indexOf(SCOPE) === 0 && 'focus' in client) {
                try {
                    if (data.play_adzan) {
                        client.postMessage({
                            type: 'PLAY_ADZAN_FULL',
                            prayer: data.prayer || 'Shalat',
                            time: data.time || '',
                            city: data.city || 'Lokasi GPS Anda'
                        });
                        return await client.focus();
                    }
                    if (client.url !== targetUrl && 'navigate' in client) {
                        await client.navigate(targetUrl);
                    }
                    return await client.focus();
                } catch (err) { /* fallback openWindow */ }
            }
        }
        if (self.clients.openWindow) {
            return self.clients.openWindow(targetUrl);
        }
    })());
});

// -----------------------------------------------------------------------------
// 6. PERIODIC BACKGROUND SYNC (Android Chrome Installed PWA)
// -----------------------------------------------------------------------------
async function readMetaPrefs() {
    try {
        var cache = await caches.open(META_CACHE);
        var res = await cache.match(PREFS_KEY_URL);
        if (!res) return {};
        return await res.json();
    } catch (e) {
        return {};
    }
}

async function writeMetaPrefs(prefs) {
    try {
        var cache = await caches.open(META_CACHE);
        await cache.put(PREFS_KEY_URL, new Response(JSON.stringify(prefs || {}), {
            headers: { 'Content-Type': 'application/json' }
        }));
    } catch (e) { /* abaikan */ }
}

self.addEventListener('periodicsync', function (event) {
    if (event.tag !== 'ilmuna-bg-sync') return;
    event.waitUntil((async function () {
        var prefs = await readMetaPrefs();
        var changed = false;

        // A. Cek Pembaruan APK Exam Browser
        if (prefs.notify_update !== false) {
            try {
                var uRes = await fetch(new URL('api/check-update.php?t=' + Date.now(), SCOPE).href, { cache: 'no-store' });
                if (uRes && uRes.ok) {
                    var uData = await uRes.json();
                    var vCode = parseInt(uData.versionCode || 0, 10);
                    var lastCode = parseInt(prefs.last_update_code || 0, 10);
                    if (uData.hasApkFile && vCode > 0 && lastCode > 0 && vCode > lastCode) {
                        var vName = uData.versionName || 'Terbaru';
                        var firstLine = String(uData.changelog || 'Pembaruan fitur dan keamanan tersedia.').split(/\r?\n/)[0].replace(/^[-•*\s]+/, '');
                        await self.registration.showNotification(
                            'Pembaruan Ilmuna Exam v' + vName,
                            buildNotificationOptions({
                                type: 'apk_update',
                                body: firstLine + ' — Ketuk untuk mengunduh APK terbaru.',
                                tag: 'ilmuna-apk-update-' + vCode,
                                url: 'download-exam.php'
                            })
                        );
                        prefs.last_update_code = vCode;
                        changed = true;
                    } else if (vCode > 0 && lastCode === 0) {
                        prefs.last_update_code = vCode;
                        changed = true;
                    }
                }
            } catch (e) { /* offline */ }
        }

        // B. Cek Jadwal Shalat Murni Berdasarkan GPS Pengguna (tanpa hardcode)
        if (prefs.notify_prayer !== false && prefs.lat != null && prefs.lon != null) {
            try {
                var qp = new URLSearchParams();
                qp.set('lat', String(prefs.lat));
                qp.set('lon', String(prefs.lon));
                var pRes = await fetch(new URL('api/prayer-times.php?' + qp.toString(), SCOPE).href, { cache: 'no-store' });
                if (pRes && pRes.ok) {
                    var pData = await pRes.json();
                    if (pData && pData.success && pData.timings) {
                        var now = new Date();
                        var nowMin = now.getHours() * 60 + now.getMinutes();
                        var todayStr = pData.date || now.toISOString().slice(0, 10);
                        var city = (pData.location && pData.location.city) || prefs.city_label || 'Lokasi GPS Anda';
                        var order = ['Subuh', 'Dzuhur', 'Ashar', 'Maghrib', 'Isya'];
                        for (var i = 0; i < order.length; i++) {
                            var pName = order[i];
                            var hm = pData.timings[pName];
                            if (!hm || !/^\d{2}:\d{2}$/.test(hm)) continue;
                            var parts = hm.split(':');
                            var pMin = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
                            var diff = nowMin - pMin;
                            var pKey = todayStr + ':' + pName;
                            if (diff >= 0 && diff <= 15 && prefs.last_prayer_key !== pKey) {
                                var adzanUrl = '?play_adzan=1&prayer=' + encodeURIComponent(pName) +
                                    '&time=' + encodeURIComponent(hm) +
                                    '&city=' + encodeURIComponent(city);
                                await self.registration.showNotification(
                                    '🕌 Adzan ' + pName + ' • ' + city,
                                    buildNotificationOptions({
                                        type: 'prayer',
                                        play_adzan: true,
                                        prayer: pName,
                                        time: hm,
                                        city: city,
                                        body: 'Telah masuk waktu Shalat ' + pName + ' pukul ' + hm + ' (' + city + '). Ketuk untuk mendengarkan Adzan Jiharkah penuh.',
                                        tag: 'ilmuna-prayer-' + pName.toLowerCase(),
                                        url: adzanUrl
                                    })
                                );
                                prefs.last_prayer_key = pKey;
                                changed = true;
                                break;
                            }
                        }
                    }
                }
            } catch (e) { /* offline */ }
        }

        if (changed) {
            await writeMetaPrefs(prefs);
        }
    })());
});

// -----------------------------------------------------------------------------
// 7. MESSAGE BRIDGE (Halaman <-> Service Worker)
// -----------------------------------------------------------------------------
self.addEventListener('message', function (event) {
    var data = event.data;
    if (data === 'SKIP_WAITING') {
        self.skipWaiting();
        return;
    }
    if (data && typeof data === 'object') {
        if (data.type === 'SAVE_PWA_PREFS' && data.prefs) {
            event.waitUntil(writeMetaPrefs(data.prefs));
        } else if (data.type === 'SHOW_LOCAL_NOTIF' && data.payload) {
            var p = data.payload;
            event.waitUntil(
                self.registration.showNotification(p.title || 'Ilmuna Learn', buildNotificationOptions(p))
            );
        }
    }
});
