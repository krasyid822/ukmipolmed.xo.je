/**
 * cloudflare_worker_redirector.js
 * Cloudflare Worker untuk link preview WhatsApp/Telegram/sosmed dan redirect
 * pengunjung manusia ke halaman laporan di InfinityFree.
 *
 * Mengambil og_meta/<id>.json dan dokumentasi/<id>.webp (atau .jpg) melalui Google Apps Script
 * (GAS_URL) agar tidak terblokir JS Bot Challenge InfinityFree.
 *
 * Environment Variables / Secrets di Cloudflare Worker:
 *   GAS_URL       (wajib)
 *   GAS_SECRET    (wajib)
 *   STORAGE_PREFIX (opsional, default: ukmipolmed/terpadu/mai/mentoring/)
 *   VIEW_BASE      (opsional, default: https://ukmipolmed.my.id/terpadu/mai/mentoring/view)
 */

const DEFAULTS = {
    STORAGE_PREFIX: "ukmipolmed/terpadu/mai/mentoring/",
    VIEW_BASE: "https://ukmipolmed.my.id/terpadu/mai/mentoring/view",
    APP_LAPORAN_URL: "https://ukmipolmed.my.id/terpadu/mai/mentoring/?source=pwa",
    APP_DAFTAR_URL: "https://ukmipolmed.my.id/terpadu/mai/mentoring/daftar?source=pwa",
    BLOG_STORAGE_PREFIX: "ukmipolmed",
    BLOG_BASE: "https://ukmipolmed.my.id",
};

const WORKER_SW_SCRIPT = `self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') return;
    if (event.request.mode === 'navigate') {
        event.respondWith(
            fetch(event.request).catch(() => {
                const url = new URL(event.request.url);
                const isDaftar = url.pathname.includes('daftar') || url.searchParams.get('mode') === 'daftar';
                const target = isDaftar ? ${JSON.stringify(DEFAULTS.APP_DAFTAR_URL)} : ${JSON.stringify(DEFAULTS.APP_LAPORAN_URL)};
                const html = '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">' +
                    '<meta http-equiv="refresh" content="0; url=' + target + '">' +
                    '<title>Membuka Aplikasi...</title></head><body>' +
                    '<script>window.location.replace(' + JSON.stringify(target) + ');</script>' +
                    '<p>Membuka aplikasi offline... <a href="' + target + '">Lanjutkan</a></p>' +
                    '</body></html>';
                return new Response(html, {
                    status: 200,
                    headers: { 'Content-Type': 'text/html; charset=utf-8' }
                });
            })
        );
        return;
    }
    event.respondWith(fetch(event.request));
});
`;

function isPwaAnalyzer(request, url) {
    if (url.searchParams.get("pwabuilder") === "1") {
        return true;
    }
    const ua = request.headers.get("User-Agent") || "";
    return /PWABuilder|HeadlessChrome|Lighthouse|PageSpeed|GTmetrix/i.test(ua);
}

function buildPwaLandingResponse(url, mode, autoRedirect = false) {
    const isLaporan = mode !== "daftar";
    const targetAppUrl = isLaporan ? DEFAULTS.APP_LAPORAN_URL : DEFAULTS.APP_DAFTAR_URL;
    const manifestUrl = `${url.origin}/pwa/${isLaporan ? "manifest-laporan.webmanifest" : "manifest-daftar.webmanifest"}`;
    const title = isLaporan
        ? "Pelaporan Mentoring Agama Islam UKMI Polmed"
        : "Pendaftaran Mentoring Agama Islam UKMI Polmed";
    const iconUrl = `${url.origin}/pwa/${isLaporan ? "icon-192x192.png" : "icon-daftar-192x192.png"}`;
    const redirectScript = autoRedirect
        ? `
        var redirected = false;
        function goApp() {
            if (redirected) return;
            redirected = true;
            window.location.replace(${JSON.stringify(targetAppUrl)});
        }
        setTimeout(goApp, 800);
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/pwa/sw.js', { scope: '/' })
                .then(goApp)
                .catch(goApp);
        } else {
            goApp();
        }`
        : `
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/pwa/sw.js', { scope: '/' }).catch(function () {});
        }`;
    const html = `<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>${escapeHtml(title)}</title>
    <link rel="manifest" href="${escapeHtml(manifestUrl)}">
    <link rel="icon" type="image/png" href="${escapeHtml(iconUrl)}">
    <link rel="apple-touch-icon" href="${escapeHtml(iconUrl)}">
    <meta name="theme-color" content="#0284c7">
</head>
<body>
    <p>Membuka <a href="${escapeHtml(targetAppUrl)}">${escapeHtml(title)}</a>...</p>
    <script>${redirectScript}
    </script>
</body>
</html>`;
    return new Response(html, {
        status: 200,
        headers: {
            "Content-Type": "text/html; charset=utf-8",
            "Cache-Control": autoRedirect ? "no-cache" : "public, max-age=3600",
        },
    });
}

const CACHE_ALLOWLIST_PARAMS = ["img", "key", "slug", "id", "mode", "pwabuilder"];

function buildNormalizedCacheKey(requestUrl) {
    const parsed = new URL(requestUrl);
    const normalized = new URL(parsed.origin + parsed.pathname);
    for (const param of CACHE_ALLOWLIST_PARAMS) {
        const val = parsed.searchParams.get(param);
        if (val !== null && val !== "") {
            normalized.searchParams.set(param, val);
        }
    }
    return new Request(normalized.toString(), { method: "GET" });
}

async function withEdgeCache(request, ctx, ttlSeconds, negativeTtlSeconds, producer) {
    if (request.method !== "GET" || typeof caches === "undefined" || !caches.default) {
        return producer();
    }
    const cache = caches.default;
    const cacheKey = buildNormalizedCacheKey(request.url);
    const cached = await cache.match(cacheKey);
    if (cached) {
        return cached;
    }
    const response = await producer();
    if (!response) {
        return response;
    }
    let cacheTtl = 0;
    if (response.status === 200 && ttlSeconds > 0) {
        cacheTtl = ttlSeconds;
    } else if (response.status === 404 && negativeTtlSeconds > 0) {
        cacheTtl = negativeTtlSeconds;
    }
    if (cacheTtl > 0) {
        const headers = new Headers(response.headers);
        if (!headers.has("Cache-Control") || response.status === 404) {
            headers.set("Cache-Control", `public, max-age=${cacheTtl}`);
        }
        const toCache = new Response(response.clone().body, {
            status: response.status,
            statusText: response.statusText,
            headers,
        });
        if (ctx && typeof ctx.waitUntil === "function") {
            ctx.waitUntil(cache.put(cacheKey, toCache));
        } else {
            await cache.put(cacheKey, toCache);
        }
    }
    return response;
}

const INLINE_PWA_MANIFESTS = {
    "manifest-daftar.webmanifest": JSON.stringify({
        id: "mai-daftar-pwa",
        name: "Pendaftaran Mentoring Agama Islam UKMI Polmed",
        short_name: "Daftar MAI",
        description: "Formulir pendaftaran peserta Mentoring Agama Islam (MAI) UKMI Politeknik Negeri Medan yang dapat diisi dan dikirim kapan saja meski sedang offline.",
        lang: "id",
        dir: "ltr",
        start_url: "https://laporan-mai.krasyid822.workers.dev/pwa/daftar?source=pwa",
        scope: "https://laporan-mai.krasyid822.workers.dev/",
        display: "standalone",
        display_override: ["standalone", "minimal-ui"],
        orientation: "portrait-primary",
        background_color: "#0f172a",
        theme_color: "#0284c7",
        categories: ["education", "lifestyle"],
        prefer_related_applications: false,
        launch_handler: { client_mode: ["navigate-existing", "auto"] },
        icons: [
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-daftar-192x192.png", sizes: "192x192", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-daftar-512x512.png", sizes: "512x512", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-maskable-192x192.png", sizes: "192x192", type: "image/png", purpose: "maskable" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-maskable-512x512.png", sizes: "512x512", type: "image/png", purpose: "maskable" },
        ],
        screenshots: [
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/screenshot-mobile-1.png", sizes: "540x720", type: "image/png", form_factor: "narrow", label: "Formulir Pendaftaran Mentoring MAI" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/screenshot-desktop-1.png", sizes: "1280x720", type: "image/png", form_factor: "wide", label: "Pendaftaran Mentoring Agama Islam UKMI Polmed" },
        ],
        shortcuts: [
            {
                name: "Formulir Pendaftaran",
                short_name: "Daftar",
                description: "Buka formulir pendaftaran peserta mentoring",
                url: "https://laporan-mai.krasyid822.workers.dev/pwa/daftar?source=pwa",
                icons: [{ src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-daftar-192x192.png", sizes: "192x192", type: "image/png" }],
            },
        ],
    }),
    "manifest-laporan.webmanifest": JSON.stringify({
        id: "mai-laporan-pwa",
        name: "Pelaporan Mentoring Agama Islam UKMI Polmed",
        short_name: "Laporan MAI",
        description: "Aplikasi resmi input pelaporan kegiatan dan presensi Mentoring Agama Islam (MAI) UKMI Politeknik Negeri Medan dengan dukungan kerja offline & sinkronisasi otomatis.",
        lang: "id",
        dir: "ltr",
        start_url: "https://laporan-mai.krasyid822.workers.dev/pwa/laporan?source=pwa",
        scope: "https://laporan-mai.krasyid822.workers.dev/",
        display: "standalone",
        display_override: ["window-controls-overlay", "standalone", "minimal-ui"],
        orientation: "portrait-primary",
        background_color: "#0f172a",
        theme_color: "#0284c7",
        categories: ["education", "productivity", "utilities"],
        prefer_related_applications: false,
        launch_handler: { client_mode: ["navigate-existing", "auto"] },
        icons: [
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-72x72.png", sizes: "72x72", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-96x96.png", sizes: "96x96", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-128x128.png", sizes: "128x128", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-144x144.png", sizes: "144x144", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-152x152.png", sizes: "152x152", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-192x192.png", sizes: "192x192", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-384x384.png", sizes: "384x384", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-512x512.png", sizes: "512x512", type: "image/png", purpose: "any" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-maskable-192x192.png", sizes: "192x192", type: "image/png", purpose: "maskable" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-maskable-512x512.png", sizes: "512x512", type: "image/png", purpose: "maskable" },
        ],
        screenshots: [
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/screenshot-mobile-1.png", sizes: "540x720", type: "image/png", form_factor: "narrow", label: "Formulir Input Laporan Mentoring" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/screenshot-mobile-2.png", sizes: "540x720", type: "image/png", form_factor: "narrow", label: "Presensi Kehadiran & Sinkronisasi Offline" },
            { src: "https://laporan-mai.krasyid822.workers.dev/pwa/screenshot-desktop-1.png", sizes: "1280x720", type: "image/png", form_factor: "wide", label: "Dashboard Input Pelaporan Mentoring MAI UKMI Polmed" },
        ],
        shortcuts: [
            {
                name: "Buat Laporan Baru",
                short_name: "Laporan Baru",
                description: "Buka formulir input laporan mentoring",
                url: "https://laporan-mai.krasyid822.workers.dev/pwa/laporan?source=pwa",
                icons: [{ src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-96x96.png", sizes: "96x96", type: "image/png" }],
            },
            {
                name: "Antrean Offline",
                short_name: "Antrean",
                description: "Lihat laporan yang menunggu sinkronisasi",
                url: "https://laporan-mai.krasyid822.workers.dev/pwa/laporan?source=pwa#offlineQueuePanel",
                icons: [{ src: "https://laporan-mai.krasyid822.workers.dev/pwa/icon-96x96.png", sizes: "96x96", type: "image/png" }],
            },
        ],
    }),
};

export default {
    async fetch(request, env, ctx) {
        const url = new URL(request.url);

        // Proxy ringan ke Telegram Bot API (untuk hosting yang memblokir DNS api.telegram.org)
        if (url.pathname.startsWith("/tg-proxy/")) {
            const tgPath = url.pathname.slice("/tg-proxy".length);
            if (!/^\/(?:file\/)?bot[0-9]+:[A-Za-z0-9_-]+\//.test(tgPath)) {
                return new Response("Forbidden", { status: 403 });
            }
            const targetUrl = "https://api.telegram.org" + tgPath + url.search;
            const fwdHeaders = new Headers();
            const ct = request.headers.get("Content-Type");
            if (ct) fwdHeaders.set("Content-Type", ct);
            return fetch(targetUrl, {
                method: request.method,
                headers: fwdHeaders,
                body: (request.method !== "GET" && request.method !== "HEAD") ? request.body : undefined,
            });
        }

        // Service Worker ringan pada origin worker agar PWABuilder mendeteksi SW valid
        if (url.pathname === "/pwa/sw.js" || url.pathname === "/sw.js") {
            return new Response(WORKER_SW_SCRIPT, {
                status: 200,
                headers: {
                    "Content-Type": "application/javascript; charset=utf-8",
                    "Service-Worker-Allowed": "/",
                    "Cache-Control": "public, max-age=3600",
                },
            });
        }

        // Route aset & landing PWA: /pwa/<filename> atau /pwa/laporan | /pwa/daftar
        if (url.pathname.startsWith("/pwa/")) {
            const pwaName = url.pathname.slice("/pwa/".length).replace(/^\/+/, "");
            if (pwaName === "laporan" || pwaName === "daftar") {
                return buildPwaLandingResponse(url, pwaName, !isPwaAnalyzer(request, url));
            }

            if (pwaName === "manifest-daftar.webmanifest" || pwaName === "manifest-laporan.webmanifest") {
                return new Response(INLINE_PWA_MANIFESTS[pwaName], {
                    status: 200,
                    headers: {
                        "Content-Type": "application/manifest+json; charset=utf-8",
                        "Access-Control-Allow-Origin": "*",
                        "Cache-Control": "public, max-age=3600",
                        "X-Content-Type-Options": "nosniff",
                    },
                });
            }

            if (!/^[A-Za-z0-9._-]+\.(webmanifest|png)$/i.test(pwaName)) {
                return new Response("Aset PWA tidak valid", {
                    status: 400,
                    headers: { "Access-Control-Allow-Origin": "*" },
                });
            }
            const isManifest = pwaName.toLowerCase().endsWith(".webmanifest");
            const pwaTtl = isManifest ? 3600 : 2592000;
            return withEdgeCache(request, ctx, pwaTtl, 120, async () => {
                const res = await storageGet(env, `pwa/${pwaName}`);
                if (!res || !res.ok) {
                    return new Response("Aset PWA tidak ditemukan", {
                        status: 404,
                        headers: { "Access-Control-Allow-Origin": "*" },
                    });
                }
                const headers = {
                    "Content-Type": isManifest ? "application/manifest+json; charset=utf-8" : "image/png",
                    "Access-Control-Allow-Origin": "*",
                    "Cache-Control": `public, max-age=${pwaTtl}`,
                    "X-Content-Type-Options": "nosniff",
                };
                const contentLength = res.headers.get("content-length");
                if (contentLength) {
                    headers["Content-Length"] = contentLength;
                }
                return new Response(res.body, { status: 200, headers });
            });
        }

        // Endpoint internal untuk pre-warm cache Cloudflare KV (dengan auto-delete TTL)
        if (url.pathname === "/kv-put" && request.method === "POST") {
            const expectedSecret = String(env.CACHE_PUT_SECRET || env.GAS_SECRET || "").trim();
            if (!expectedSecret) {
                return new Response(JSON.stringify({ ok: false, error: "secret_not_configured" }), {
                    status: 500,
                    headers: { "Content-Type": "application/json" },
                });
            }
            if (!env.OG_KV) {
                return new Response(JSON.stringify({ ok: false, error: "kv_not_bound" }), {
                    status: 500,
                    headers: { "Content-Type": "application/json" },
                });
            }
            let body;
            try {
                body = await request.json();
            } catch (_e) {
                return new Response(JSON.stringify({ ok: false, error: "invalid_json" }), {
                    status: 400,
                    headers: { "Content-Type": "application/json" },
                });
            }
            const providedSecret = String(request.headers.get("X-Cache-Secret") || body?.secret || "").trim();
            if (providedSecret !== expectedSecret) {
                return new Response(JSON.stringify({ ok: false, error: "unauthorized" }), {
                    status: 403,
                    headers: { "Content-Type": "application/json" },
                });
            }
            const prefix = String(env.STORAGE_PREFIX || env.S3_PREFIX || DEFAULTS.STORAGE_PREFIX).replace(/^\/+|\/+$/g, "");
            const cleanKey = String(body?.key || "").replace(/^\/+/, "");
            const isAllowed = cleanKey.startsWith(`${prefix}/og_meta/`) || cleanKey.startsWith(`${prefix}/dokumentasi/`);
            if (!isAllowed || cleanKey.includes("..") || typeof body?.content_b64 !== "string") {
                return new Response(JSON.stringify({ ok: false, error: "invalid_key_or_content" }), {
                    status: 400,
                    headers: { "Content-Type": "application/json" },
                });
            }
            const binStr = atob(body.content_b64);
            const bytes = new Uint8Array(binStr.length);
            for (let i = 0; i < binStr.length; i++) {
                bytes[i] = binStr.charCodeAt(i);
            }
            const mime = String(body.mime || "application/octet-stream");
            const ttl = Number.isFinite(Number(body.ttl)) && Number(body.ttl) >= 60
                ? Math.floor(Number(body.ttl))
                : getKvTtlSeconds(env);
            await env.OG_KV.put(cleanKey, bytes.buffer, {
                expirationTtl: ttl,
                metadata: { mime },
            });
            return new Response(JSON.stringify({ ok: true, key: cleanKey, size: bytes.byteLength, ttl }), {
                status: 200,
                headers: { "Content-Type": "application/json" },
            });
        }

        // Route gambar dokumentasi: ?img=<reportId> atau /img/<reportId>.jpg
        const imgPathMatch = url.pathname.match(/^\/img\/([A-Za-z0-9_-]+)\.(jpg|jpeg|webp)$/i);
        const imgId = imgPathMatch ? imgPathMatch[1] : (url.searchParams.get("img") || "");
        if (imgId !== "") {
            if (!/^[A-Za-z0-9_-]+$/.test(imgId)) {
                return new Response("ID Gambar tidak valid", { status: 400 });
            }
            return withEdgeCache(request, ctx, 2592000, 120, async () => {
                let res = await storageGet(env, `dokumentasi/${imgId}.jpg`, ctx);
                let contentType = "image/jpeg";
                if (!res || !res.ok) {
                    res = await storageGet(env, `dokumentasi/${imgId}.webp`, ctx);
                    contentType = "image/webp";
                }
                if (!res || !res.ok) {
                    return new Response("Gambar tidak ditemukan", { status: 404 });
                }
                const headers = {
                    "Content-Type": contentType,
                    "Cache-Control": "public, max-age=2592000",
                    "X-Content-Type-Options": "nosniff",
                };
                const contentLength = res.headers.get("content-length");
                if (contentLength) {
                    headers["Content-Length"] = contentLength;
                }
                return new Response(res.body, {
                    status: 200,
                    headers,
                });
            });
        }

        // Route gambar blog: /blog-img?key=<storageKey> atau /blog-img?slug=<slug>
        if (url.pathname === "/blog-img") {
            const blogPrefix = String(env.BLOG_STORAGE_PREFIX || env.BLOG_S3_PREFIX || DEFAULTS.BLOG_STORAGE_PREFIX).replace(/^\/+|\/+$/g, "");
            let imgKey = url.searchParams.get("key") || "";
            if (imgKey !== "") {
                const mime = isAllowedBlogImageKey(imgKey, blogPrefix);
                if (!mime) {
                    return new Response("Kunci gambar tidak valid", { status: 400 });
                }
                return withEdgeCache(request, ctx, 2592000, 120, async () => {
                    const res = await gasGetRaw(env, imgKey);
                    if (!res || !res.ok) {
                        return new Response("Gambar tidak ditemukan", { status: 404 });
                    }
                    const headers = {
                        "Content-Type": mime,
                        "Cache-Control": "public, max-age=2592000",
                        "X-Content-Type-Options": "nosniff",
                    };
                    const contentLength = res.headers.get("content-length");
                    if (contentLength) {
                        headers["Content-Length"] = contentLength;
                    }
                    return new Response(res.body, { status: 200, headers });
                });
            }

            const imgSlug = url.searchParams.get("slug") || "";
            if (!/^[A-Za-z0-9._-]+$/.test(imgSlug)) {
                return new Response("Slug gambar tidak valid", { status: 400 });
            }
            return withEdgeCache(request, ctx, 2592000, 120, async () => {
                const post = await findBlogPost(env, blogPrefix, imgSlug, ctx);
                if (!post) {
                    return new Response("Postingan tidak ditemukan", { status: 404 });
                }
                const rawImage = typeof post?.image === "string" ? post.image.trim() : "";
                const extractedKey = extractFotoKey(rawImage);
                if (extractedKey) {
                    const mime = isAllowedBlogImageKey(extractedKey, blogPrefix);
                    if (mime) {
                        const res = await gasGetRaw(env, extractedKey);
                        if (res && res.ok) {
                            const headers = {
                                "Content-Type": mime,
                                "Cache-Control": "public, max-age=2592000",
                                "X-Content-Type-Options": "nosniff",
                            };
                            const contentLength = res.headers.get("content-length");
                            if (contentLength) {
                                headers["Content-Length"] = contentLength;
                            }
                            return new Response(res.body, { status: 200, headers });
                        }
                    }
                }
                const decoded = decodeDataUriImage(rawImage);
                if (decoded) {
                    return new Response(decoded.bytes, {
                        status: 200,
                        headers: {
                            "Content-Type": decoded.mime,
                            "Cache-Control": "public, max-age=86400",
                            "X-Content-Type-Options": "nosniff",
                        },
                    });
                }
                return new Response("Gambar tidak ditemukan", { status: 404 });
            });
        }

        // Route link preview blog: /blog/<slug> atau /blog?slug=<slug>
        if (url.pathname === "/blog" || url.pathname.startsWith("/blog/")) {
            const blogBase = String(env.BLOG_BASE || DEFAULTS.BLOG_BASE).replace(/\/+$/, "");
            const blogPrefix = String(env.BLOG_S3_PREFIX || DEFAULTS.BLOG_S3_PREFIX).replace(/^\/+|\/+$/g, "");
            let slug = "";
            if (url.pathname.startsWith("/blog/")) {
                const rawSeg = url.pathname.slice("/blog/".length).replace(/^\/+|\/+$/g, "");
                try {
                    slug = decodeURIComponent(rawSeg);
                } catch (_e) {
                    return new Response("Slug tidak valid", { status: 400 });
                }
            } else {
                slug = (url.searchParams.get("slug") || "").trim();
            }

            if (slug === "") {
                return Response.redirect(`${blogBase}/blog`, 302);
            }
            if (!/^[A-Za-z0-9._-]+$/.test(slug)) {
                return new Response("Slug tidak valid", { status: 400 });
            }

            const targetUrl = `${blogBase}/blog/${encodeURIComponent(slug)}`;
            const userAgent = request.headers.get("User-Agent") || "";
            const isBot = /WhatsApp|TelegramBot|facebookexternalhit|Facebot|Twitterbot|LinkedInBot|Slackbot|Discordbot|Pinterest|Embedly|SkypeUriPreview|Viber|Line/i.test(userAgent);

            if (!isBot) {
                return Response.redirect(targetUrl, 302);
            }

            return withEdgeCache(request, ctx, 300, 120, async () => {
                let title = "Blog UKMI POLMED";
                let description = "Baca berita, catatan kegiatan, dan tulisan inspiratif dari UKMI Politeknik Negeri Medan.";
                let imageUrl = `${url.origin}/pwa/icon-512x512.png`;

                try {
                    const post = await findBlogPost(env, blogPrefix, slug, ctx);
                    if (post) {
                        if (typeof post.title === "string" && post.title.trim() !== "") {
                            title = post.title.trim();
                        }
                        const rawSummary = typeof post?.summary === "string" ? post.summary.trim() : "";
                        if (rawSummary !== "") {
                            description = stripMarkdown(rawSummary, 200) || description;
                        } else if (typeof post?.body === "string" && post.body.trim() !== "") {
                            description = stripMarkdown(post.body, 180) || description;
                        }
                        const rawImage = typeof post?.image === "string" ? post.image.trim() : "";
                        const fotoKey = extractFotoKey(rawImage);
                        if (fotoKey && isAllowedBlogImageKey(fotoKey, blogPrefix)) {
                            imageUrl = `${url.origin}/blog-img?key=${encodeURIComponent(fotoKey)}`;
                        } else if (/^data:image\//i.test(rawImage)) {
                            imageUrl = `${url.origin}/blog-img?slug=${encodeURIComponent(slug)}`;
                        } else if (/^https?:\/\//i.test(rawImage)) {
                            try {
                                const imgParsed = new URL(rawImage);
                                const baseParsed = new URL(blogBase);
                                if (imgParsed.host !== baseParsed.host) {
                                    imageUrl = rawImage;
                                }
                            } catch (_e) {
                                // Abaikan URL gambar tidak valid
                            }
                        }
                    }
                } catch (_e) {
                    // Gunakan fallback metadata bila objek belum ada atau gagal dibaca
                }

                return new Response(
                    generateBlogHtml(targetUrl, title, description, imageUrl),
                    {
                        headers: {
                            "Content-Type": "text/html; charset=utf-8",
                            "Cache-Control": "public, max-age=300",
                        },
                    }
                );
            });
        }

        // Route utama: ?id=<reportId> atau landing root (/)
        if (!url.searchParams.has("id")) {
            const isDaftar = url.pathname === "/daftar" || url.searchParams.get("mode") === "daftar";
            return buildPwaLandingResponse(url, isDaftar ? "daftar" : "laporan", !isPwaAnalyzer(request, url));
        }

        const reportId = url.searchParams.get("id") || "";
        if (!/^[A-Za-z0-9_-]+$/.test(reportId)) {
            return new Response("ID Laporan tidak valid", { status: 400 });
        }

        const viewBase = String(env.VIEW_BASE || DEFAULTS.VIEW_BASE);
        const userAgent = request.headers.get("User-Agent") || "";
        const isBot = /WhatsApp|TelegramBot|facebookexternalhit|Facebot|Meta-ExternalAgent|Twitterbot|LinkedInBot|Slackbot|Discordbot/i.test(userAgent);

        if (!isBot) {
            return Response.redirect(`${viewBase}?id=${encodeURIComponent(reportId)}`, 302);
        }

        return withEdgeCache(request, ctx, 300, 120, async () => {
            const imageUrl = `${url.origin}/img/${encodeURIComponent(reportId)}.jpg`;
            const canonicalUrl = `${url.origin}/?id=${encodeURIComponent(reportId)}`;
            const fallbackTitle = "Laporan Mentoring Agama Islam";
            const fallbackDescription = "Dokumentasi dan laporan kegiatan mentoring UKMI Polmed";

            let title = fallbackTitle;
            let description = fallbackDescription;

            try {
                const metaRes = await storageGet(env, `og_meta/${reportId}.json`, ctx);
                if (metaRes && metaRes.ok) {
                    const meta = await metaRes.json();
                    if (meta && typeof meta.title === "string" && meta.title !== "") {
                        title = meta.title;
                    }
                    if (meta && typeof meta.description === "string" && meta.description !== "") {
                        description = meta.description;
                    }
                }
            } catch (_e) {
                // Gunakan fallback title & description bila objek belum ada atau gagal dibaca
            }

            return new Response(
                generateHtml(reportId, viewBase, title, description, imageUrl, canonicalUrl),
                {
                    headers: {
                        "Content-Type": "text/html; charset=utf-8",
                        "Cache-Control": "public, max-age=300",
                    },
                }
            );
        });
    },
};

function getKvTtlSeconds(env) {
    const raw = Number(env && env.KV_TTL_SECONDS);
    if (Number.isFinite(raw) && raw >= 60) {
        return Math.floor(raw);
    }
    // Default 90 hari agar KV auto-delete dan tidak melebihi batas 1 GB
    return 7776000;
}

async function kvGetResponse(env, key) {
    if (!env || !env.OG_KV || typeof env.OG_KV.getWithMetadata !== "function") {
        return null;
    }
    try {
        const result = await env.OG_KV.getWithMetadata(key, { type: "arrayBuffer" });
        if (result && result.value) {
            const mime = (result.metadata && result.metadata.mime) || "application/octet-stream";
            return new Response(result.value, {
                status: 200,
                headers: {
                    "Content-Type": String(mime),
                    "Content-Length": String(result.value.byteLength),
                },
            });
        }
    } catch (_e) {
        // Fallback ke GAS bila KV gagal dibaca
    }
    return null;
}

async function kvPutBuffer(env, ctx, key, arrayBuffer, mime) {
    if (!env || !env.OG_KV || typeof env.OG_KV.put !== "function") {
        return;
    }
    try {
        const p = env.OG_KV.put(key, arrayBuffer, {
            expirationTtl: getKvTtlSeconds(env),
            metadata: { mime: String(mime || "application/octet-stream") },
        });
        if (ctx && typeof ctx.waitUntil === "function") {
            ctx.waitUntil(p);
        } else {
            await p;
        }
    } catch (_e) {
        // Abaikan bila gagal menulis ke KV
    }
}

async function storageGet(env, relativeKey, ctx) {
    const prefix = String(env.STORAGE_PREFIX || env.S3_PREFIX || DEFAULTS.STORAGE_PREFIX).replace(/^\/+|\/+$/g, "");
    const rel = relativeKey.replace(/^\/+/, "");
    const fullKey = (prefix ? `${prefix}/` : "") + rel;
    const isCacheableInKv = rel.startsWith("og_meta/") || rel.startsWith("dokumentasi/");

    if (isCacheableInKv && env && env.OG_KV) {
        const cached = await kvGetResponse(env, fullKey);
        if (cached) {
            return cached;
        }
    }

    const res = await gasGetRaw(env, fullKey);
    if (isCacheableInKv && res && res.ok) {
        const mime = res.headers.get("Content-Type") || "application/octet-stream";
        const buf = await res.arrayBuffer();
        await kvPutBuffer(env, ctx, fullKey, buf, mime);
        return new Response(buf, {
            status: 200,
            headers: {
                "Content-Type": mime,
                "Content-Length": String(buf.byteLength),
            },
        });
    }
    if (res) {
        return res;
    }
    return new Response(null, { status: 404 });
}

async function gasGetRaw(env, cleanKey) {
    const gasUrl = String(env.GAS_URL || "").trim();
    const gasSecret = String(env.GAS_SECRET || "").trim();
    if (!gasUrl || !gasSecret || !cleanKey) {
        return null;
    }

    const res = await fetch(gasUrl, {
        method: "POST",
        redirect: "follow",
        signal: typeof AbortSignal !== "undefined" && typeof AbortSignal.timeout === "function" ? AbortSignal.timeout(15000) : undefined,
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
            action: "get",
            secret: gasSecret,
            key: cleanKey,
        }),
    });

    if (!res.ok) {
        return new Response(null, { status: res.status });
    }

    let data;
    try {
        data = await res.json();
    } catch (_) {
        return new Response(null, { status: 502 });
    }

    if (!data || !data.ok || typeof data.content_b64 !== "string") {
        return new Response(null, { status: 404 });
    }

    const binStr = atob(data.content_b64);
    const bytes = new Uint8Array(binStr.length);
    for (let i = 0; i < binStr.length; i++) {
        bytes[i] = binStr.charCodeAt(i);
    }

    return new Response(bytes, {
        status: 200,
        headers: {
            "Content-Type": String(data.mime || "application/octet-stream"),
            "Content-Length": String(bytes.byteLength),
        },
    });
}

function encodeUtf8(str) {
    return new TextEncoder().encode(str);
}

function toHex(buffer) {
    return Array.from(new Uint8Array(buffer))
        .map((b) => b.toString(16).padStart(2, "0"))
        .join("");
}

function generateHtml(id, viewBase, title, description, imageUrl, canonicalUrl) {
    const targetUrl = `${viewBase}?id=${encodeURIComponent(id)}`;
    const ogUrl = canonicalUrl || targetUrl;
    return `<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>${escapeHtml(title)}</title>
    <meta name="description" content="${escapeHtml(description)}">
    <meta property="og:type" content="article">
    <meta property="og:title" content="${escapeHtml(title)}">
    <meta property="og:description" content="${escapeHtml(description)}">
    <meta property="og:image" content="${escapeHtml(imageUrl)}">
    <meta property="og:image:secure_url" content="${escapeHtml(imageUrl)}">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:url" content="${escapeHtml(ogUrl)}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="${escapeHtml(imageUrl)}">
</head>
<body>
    <p>Mengalihkan ke laporan: <a href="${escapeHtml(targetUrl)}">${escapeHtml(title)}</a></p>
</body>
</html>`;
}

function escapeHtml(str) {
    return String(str || "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
}

async function findBlogPost(env, blogPrefix, slug, ctx) {
    try {
        const postRes = await gasGetRaw(env, `${blogPrefix}/data_json/posts/${await sha1Hex(slug)}.json`);
        if (postRes && postRes.ok) {
            const post = await postRes.json();
            if (post && typeof post === "object") {
                return post;
            }
        }
    } catch (_e) {
        // Lanjut ke fallback data.json
    }

    try {
        const cache = typeof caches !== "undefined" && caches.default ? caches.default : null;
        const synthReq = new Request(`https://cache.internal/${blogPrefix}/data/data.json`, { method: "GET" });
        let dataRes = cache ? await cache.match(synthReq) : null;
        if (!dataRes) {
            dataRes = await gasGetRaw(env, `${blogPrefix}/data/data.json`);
            if (dataRes && dataRes.ok && cache) {
                const toCache = new Response(dataRes.clone().body, {
                    status: 200,
                    headers: { "Content-Type": "application/json", "Cache-Control": "public, max-age=300" },
                });
                if (ctx && typeof ctx.waitUntil === "function") {
                    ctx.waitUntil(cache.put(synthReq, toCache));
                } else {
                    await cache.put(synthReq, toCache);
                }
            }
        }
        if (dataRes && dataRes.ok) {
            const data = await dataRes.json();
            const lists = [
                Array.isArray(data?.posts) ? data.posts : [],
                Array.isArray(data?.posts_archived) ? data.posts_archived : [],
            ];
            for (const list of lists) {
                const found = list.find((p) => p && typeof p.slug === "string" && p.slug === slug);
                if (found) return found;
            }
        }
    } catch (_e) {
        // Abaikan jika fallback gagal
    }
    return null;
}

async function sha1Hex(str) {
    const digest = await crypto.subtle.digest("SHA-1", encodeUtf8(str));
    return toHex(digest);
}

function stripMarkdown(text, maxLen = 180) {
    const clean = String(text || "")
        .replace(/!\[[^\]]*\]\([^)]*\)/g, " ")
        .replace(/\[([^\]]+)\]\([^)]*\)/g, "$1")
        .replace(/`{1,3}[^`]*`{1,3}/g, " ")
        .replace(/^#{1,6}\s+/gm, "")
        .replace(/[*_~>-]+/g, " ")
        .replace(/\s+/g, " ")
        .trim();
    if (!maxLen || clean.length <= maxLen) return clean;
    return clean.slice(0, maxLen).trim();
}

function extractFotoKey(imageStr) {
    const raw = String(imageStr || "").trim();
    if (!raw) return "";
    try {
        const parsed = raw.startsWith("/") ? new URL(raw, DEFAULTS.BLOG_BASE) : new URL(raw);
        if (parsed.pathname === "/foto" || parsed.pathname === "/foto.php") {
            return (parsed.searchParams.get("key") || "").trim();
        }
    } catch (_e) {
        // Bukan URL valid
    }
    return "";
}

function isAllowedBlogImageKey(key, blogPrefix) {
    const k = String(key || "");
    if (!k || k.includes("..")) return null;
    const prefix = String(blogPrefix || DEFAULTS.BLOG_STORAGE_PREFIX).replace(/^\/+|\/+$/g, "");
    const allowed = [`${prefix}/uploads/`, `${prefix}/assets/`];
    if (!allowed.some((p) => k.startsWith(p))) return null;
    const match = k.match(/\.([a-z0-9]+)$/i);
    if (!match) return null;
    const ext = match[1].toLowerCase();
    const map = {
        jpg: "image/jpeg",
        jpeg: "image/jpeg",
        png: "image/png",
        gif: "image/gif",
        webp: "image/webp",
    };
    return map[ext] || null;
}

function decodeDataUriImage(dataUri) {
    const match = String(dataUri || "").match(/^data:(image\/(?:jpeg|jpg|png|gif|webp));base64,(.+)$/is);
    if (!match) return null;
    const mime = match[1].toLowerCase() === "image/jpg" ? "image/jpeg" : match[1].toLowerCase();
    try {
        const bin = atob(match[2].replace(/\s+/g, ""));
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) {
            bytes[i] = bin.charCodeAt(i);
        }
        return { mime, bytes };
    } catch (_e) {
        return null;
    }
}

function generateBlogHtml(targetUrl, title, description, imageUrl) {
    return `<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>${escapeHtml(title)}</title>
    <meta name="description" content="${escapeHtml(description)}">
    <link rel="canonical" href="${escapeHtml(targetUrl)}">
    <meta property="og:locale" content="id_ID">
    <meta property="og:site_name" content="UKMI POLMED">
    <meta property="og:type" content="article">
    <meta property="og:title" content="${escapeHtml(title)}">
    <meta property="og:description" content="${escapeHtml(description)}">
    <meta property="og:image" content="${escapeHtml(imageUrl)}">
    <meta property="og:url" content="${escapeHtml(targetUrl)}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="${escapeHtml(title)}">
    <meta name="twitter:description" content="${escapeHtml(description)}">
    <meta name="twitter:image" content="${escapeHtml(imageUrl)}">
    <meta http-equiv="refresh" content="0; url=${escapeHtml(targetUrl)}">
</head>
<body>
    <p>Mengalihkan ke artikel: <a href="${escapeHtml(targetUrl)}">${escapeHtml(title)}</a></p>
</body>
</html>`;
}
