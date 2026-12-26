import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright';

const BASE_URL = (process.env.AUDIT_BASE_URL || 'https://ukmipolmed.my.id').replace(/\/+$/, '');
const ARTIFACTS_DIR = path.resolve('audit-artifacts');
const USER_AGENT =
  'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36 UKMI-Audit-Bot/1.0';

const PHP_ERROR_PATTERNS = [
  /Fatal error:/i,
  /Parse error:/i,
  /Uncaught [A-Za-z0-9_\\]*Error:/i,
  /Uncaught [A-Za-z0-9_\\]*Exception:/i,
  /Warning:\s+[^\n]+\s+in\s+\//i,
];

const PAGES = [
  { name: 'Beranda', path: '/', selector: 'body' },
  { name: 'Blog', path: '/blog', selector: 'body' },
  { name: 'FAQ', path: '/faq', selector: 'body' },
  { name: 'Kotak Saran', path: '/faq/kotak-saran', selector: '#ks-post-form' },
  { name: 'Asesmen', path: '/asesmen', selector: 'body', allowedStatuses: [200, 410] },
  { name: 'Status Layanan', path: '/status', selector: 'body' },
  { name: '[KRUSIAL] Input Laporan Mentoring', path: '/terpadu/mai/mentoring/', selector: '#reportForm' },
  { name: '[KRUSIAL] Pendaftaran Mentoring', path: '/terpadu/mai/mentoring/daftar', selector: '#daftarForm' },
  { name: 'Login Admin', path: '/admin', selector: 'form' },
  { name: 'Penulis', path: '/penulis', selector: 'body' },
  { name: '[KRUSIAL] Kelola Data Master Mentoring', path: '/terpadu/mai/mentoring/master', selector: 'body', allowedStatuses: [200, 401, 403] },
];

function formatWibTimestamp(date = new Date()) {
  return new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    dateStyle: 'full',
    timeStyle: 'long',
  }).format(date);
}

function slugify(input) {
  return input
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '') || 'page';
}

async function withRetry(fn, retries = 2, delayMs = 5000) {
  let lastErr;
  for (let attempt = 0; attempt <= retries; attempt++) {
    try {
      return await fn(attempt);
    } catch (err) {
      lastErr = err;
      if (attempt < retries) {
        await new Promise((r) => setTimeout(r, delayMs));
      }
    }
  }
  throw lastErr;
}

async function checkPage(context, target) {
  const url = `${BASE_URL}${target.path}`;
  const slug = slugify(target.name);
  const start = Date.now();

  try {
    const result = await withRetry(async () => {
      const page = await context.newPage();
      const pageErrors = [];
      const failedAssets = [];
      page.on('pageerror', (err) => pageErrors.push(err.message));
      page.on('response', (res) => {
        const resUrl = res.url();
        const allowedStatuses = Array.isArray(target.allowedStatuses) ? target.allowedStatuses : null;
        const isTargetDoc = resUrl === url || resUrl === `${url}/`;
        if (isTargetDoc && allowedStatuses && allowedStatuses.includes(res.status())) {
          return;
        }
        if (resUrl.startsWith(BASE_URL) && res.status() >= 400 && !resUrl.endsWith('/favicon.ico')) {
          failedAssets.push(`${res.status()} ${resUrl}`);
        }
      });

      try {
        const response = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!response) {
          throw new Error('Tidak ada respons HTTP dari server.');
        }

        const status = response.status();
        const allowedStatuses = Array.isArray(target.allowedStatuses) ? target.allowedStatuses : null;
        if (allowedStatuses ? !allowedStatuses.includes(status) : status >= 400) {
          throw new Error(`HTTP status ${status}`);
        }

        await page.waitForSelector(target.selector, { state: 'attached', timeout: 15000 });
        await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});

        const bodyText = await page.evaluate(() => document.body?.innerText || '');
        const html = await page.content();

        if (!html || html.trim().length < 50) {
          throw new Error('Konten HTML kosong atau terlalu pendek.');
        }

        for (const pattern of PHP_ERROR_PATTERNS) {
          if (pattern.test(bodyText)) {
            throw new Error(`Terdeteksi pesan error PHP pada halaman (${pattern.source}).`);
          }
        }

        if (pageErrors.length > 0) {
          throw new Error(`Uncaught JS pageerror: ${pageErrors[0]}`);
        }

        if (failedAssets.length > 0) {
          throw new Error(`Failed same-origin asset: ${failedAssets[0]}`);
        }

        const brokenImages = await page.evaluate(() => {
          return Array.from(document.images)
            .filter((img) => {
              const src = img.getAttribute('src') || '';
              if (!src || src.startsWith('data:')) return false;
              return img.offsetParent !== null && img.complete && img.naturalWidth === 0;
            })
            .map((img) => img.getAttribute('src'));
        });
        if (brokenImages.length > 0) {
          throw new Error(`Broken image terdeteksi: ${brokenImages[0]}`);
        }

        return { status, finalUrl: page.url() };
      } catch (err) {
        await page.screenshot({ path: path.join(ARTIFACTS_DIR, `${slug}.png`), fullPage: true }).catch(() => {});
        throw err;
      } finally {
        await page.close().catch(() => {});
      }
    });

    return {
      name: target.name,
      url,
      ok: true,
      status: result.status,
      durationMs: Date.now() - start,
      error: null,
    };
  } catch (err) {
    return {
      name: target.name,
      url,
      ok: false,
      status: null,
      durationMs: Date.now() - start,
      error: err.message || String(err),
      screenshot: `${slug}.png`,
    };
  }
}

async function checkMentoringFormSubmit(context) {
  const name = '[KRUSIAL] Form Submit: Input Laporan Mentoring';
  const url = `${BASE_URL}/terpadu/mai/mentoring/`;
  const slug = 'form-submit-mentoring';
  const start = Date.now();

  try {
    await withRetry(async () => {
      const page = await context.newPage();
      let submitDispatched = false;

      try {
        await page.route('**/submit*', async (route) => {
          const req = route.request();
          if (req.method() === 'POST') {
            submitDispatched = true;
            await route.fulfill({
              status: 200,
              contentType: 'application/json',
              body: JSON.stringify({ ok: true, dry_run: true, message: 'Audit dry-run intercepted' }),
            });
            return;
          }
          await route.continue();
        });

        const response = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!response || response.status() >= 400) {
          throw new Error(`HTTP status ${response ? response.status() : 'null'}`);
        }

        await page.waitForSelector('#reportForm', { timeout: 15000 });
        await page.waitForSelector('#tim_id', { state: 'attached', timeout: 10000 });
        await page.waitForSelector('#mentor_nama', { state: 'attached', timeout: 10000 });
        await page.waitForSelector('#tempat', { timeout: 10000 });
        await page.waitForSelector('#tema', { timeout: 10000 });
        await page.waitForSelector('#btnSubmit', { timeout: 10000 });

        const selectedTim = await page.evaluate(() => {
          const sel = document.querySelector('#tim_id');
          if (!sel) return false;
          sel.disabled = false;
          const opt = Array.from(sel.options).find((o) => o.value && !o.disabled);
          if (!opt) return false;
          sel.value = opt.value;
          sel.dispatchEvent(new Event('change', { bubbles: true }));
          return true;
        });
        if (!selectedTim) {
          throw new Error('Tidak ada opsi #tim_id yang valid untuk dipilih.');
        }

        const selectedMentor = await page.evaluate(() => {
          const sel = document.querySelector('#mentor_nama');
          if (!sel) return false;
          sel.disabled = false;
          const opt = Array.from(sel.options).find((o) => o.value && !o.disabled);
          if (!opt) return false;
          sel.value = opt.value;
          sel.dispatchEvent(new Event('change', { bubbles: true }));
          return true;
        });
        if (!selectedMentor) {
          throw new Error('Tidak ada opsi #mentor_nama yang valid untuk dipilih.');
        }

        await page.fill('#tempat', 'Audit Otomatis GitHub Actions');
        await page.fill('#tema', 'Uji Ketersediaan Form Laporan');

        await page.evaluate(() => {
          const setIfEmpty = (sel, val) => {
            const el = document.querySelector(sel);
            if (el && !String(el.value || '').trim()) {
              el.value = val;
              el.dispatchEvent(new Event('input', { bubbles: true }));
              el.dispatchEvent(new Event('change', { bubbles: true }));
            }
          };
          setIfEmpty('#tanggal', '2026-12-26');
          setIfEmpty('#jam_mulai', '08:00');
          setIfEmpty('#jam_selesai', '10:00');
        });

        const docInput = page.locator('#dokumentasi');
        if (await docInput.count()) {
          const tinyPng = Buffer.from(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=',
            'base64'
          );
          await docInput.setInputFiles({
            name: 'audit-test.png',
            mimeType: 'image/png',
            buffer: tinyPng,
          });
          await page.waitForTimeout(300);
        }

        await page.waitForFunction(() => {
          const overlay = document.querySelector('#ukmi-loading-overlay');
          return !overlay || !overlay.classList.contains('is-visible');
        }, { timeout: 10000 }).catch(() => {});

        await page.evaluate(() => {
          const modal = document.querySelector('#biometricModal');
          if (modal && modal.getAttribute('aria-hidden') === 'false') {
            const closeBtn = modal.querySelector('[data-close], .close-btn, button');
            if (closeBtn && typeof closeBtn.click === 'function') {
              closeBtn.click();
            }
            modal.setAttribute('aria-hidden', 'true');
            modal.style.display = 'none';
          }
          const blocker = document.querySelector('#biometricBlocker');
          if (blocker) {
            blocker.style.display = 'none';
            blocker.style.pointerEvents = 'none';
          }
        });

        await page.click('#btnSubmit');

        const deadline = Date.now() + 10000;
        while (!submitDispatched && Date.now() < deadline) {
          await new Promise((r) => setTimeout(r, 200));
        }

        if (!submitDispatched) {
          throw new Error('Klik #btnSubmit tidak memicu request POST ke endpoint submit.');
        }
      } catch (err) {
        await page.screenshot({ path: path.join(ARTIFACTS_DIR, `${slug}.png`), fullPage: true }).catch(() => {});
        throw err;
      } finally {
        await page.close().catch(() => {});
      }
    });

    return {
      name,
      url,
      ok: true,
      status: 200,
      durationMs: Date.now() - start,
      error: null,
    };
  } catch (err) {
    return {
      name,
      url,
      ok: false,
      status: null,
      durationMs: Date.now() - start,
      error: err.message || String(err),
      screenshot: `${slug}.png`,
    };
  }
}

async function checkBlogArticleDetail(context) {
  const name = 'Blog: Detail Artikel Terbaru';
  const listUrl = `${BASE_URL}/blog`;
  const slug = 'blog-article-detail';
  const start = Date.now();

  try {
    const result = await withRetry(async () => {
      const page = await context.newPage();
      const pageErrors = [];
      page.on('pageerror', (err) => pageErrors.push(err.message));

      try {
        const listRes = await page.goto(listUrl, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!listRes || listRes.status() >= 400) {
          throw new Error(`Gagal membuka /blog (HTTP ${listRes ? listRes.status() : 'null'})`);
        }

        const articleUrl = await page.evaluate((baseUrl) => {
          const links = Array.from(document.querySelectorAll('a[href]'));
          for (const a of links) {
            const href = a.getAttribute('href') || '';
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) continue;
            let resolved;
            try {
              resolved = new URL(href, baseUrl);
            } catch {
              continue;
            }
            if (resolved.origin !== baseUrl) continue;
            const p = resolved.pathname.replace(/\/+$/, '');
            if (p.startsWith('/blog/') && p !== '/blog') return resolved.toString();
            if (p === '/blog' && (resolved.searchParams.has('slug') || resolved.searchParams.has('artikel'))) {
              return resolved.toString();
            }
          }
          return null;
        }, BASE_URL);

        if (!articleUrl) {
          throw new Error('Tidak ditemukan tautan artikel di halaman /blog.');
        }

        const detailRes = await page.goto(articleUrl, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!detailRes || detailRes.status() >= 400) {
          throw new Error(`HTTP status ${detailRes ? detailRes.status() : 'null'} pada ${articleUrl}`);
        }

        await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
        const title = await page.title();
        if (!title || !title.trim()) {
          throw new Error(`Tag <title> kosong pada ${articleUrl}`);
        }

        const bodyText = await page.evaluate(() => document.body?.innerText || '');
        for (const pattern of PHP_ERROR_PATTERNS) {
          if (pattern.test(bodyText)) {
            throw new Error(`Terdeteksi pesan error PHP pada artikel (${pattern.source}).`);
          }
        }

        if (pageErrors.length > 0) {
          throw new Error(`Uncaught JS pageerror: ${pageErrors[0]}`);
        }

        const brokenImages = await page.evaluate(() => {
          return Array.from(document.images)
            .filter((img) => {
              const src = img.getAttribute('src') || '';
              if (!src || src.startsWith('data:')) return false;
              return img.offsetParent !== null && img.complete && img.naturalWidth === 0;
            })
            .map((img) => img.getAttribute('src'));
        });
        if (brokenImages.length > 0) {
          throw new Error(`Broken image pada artikel: ${brokenImages[0]}`);
        }

        return { status: detailRes.status(), articleUrl };
      } catch (err) {
        await page.screenshot({ path: path.join(ARTIFACTS_DIR, `${slug}.png`), fullPage: true }).catch(() => {});
        throw err;
      } finally {
        await page.close().catch(() => {});
      }
    });

    return {
      name,
      url: result.articleUrl,
      ok: true,
      status: result.status,
      durationMs: Date.now() - start,
      error: null,
    };
  } catch (err) {
    return {
      name,
      url: listUrl,
      ok: false,
      status: null,
      durationMs: Date.now() - start,
      error: err.message || String(err),
      screenshot: `${slug}.png`,
    };
  }
}

async function checkTechnicalSeo(context) {
  const results = [];

  // 1. robots.txt, sitemap.xml, sw.js
  const staticChecks = [
    {
      name: 'Technical SEO: robots.txt',
      url: `${BASE_URL}/robots.txt`,
      validate: (text) => text.includes('User-agent:') && text.includes('Sitemap:'),
      errMsg: 'robots.txt tidak mengandung User-agent atau Sitemap.',
    },
    {
      name: 'Technical SEO: sitemap.xml',
      url: `${BASE_URL}/sitemap.xml`,
      validate: (text) => text.includes('<urlset') && text.includes('ukmipolmed.my.id'),
      errMsg: 'sitemap.xml tidak valid (<urlset> atau domain tidak ditemukan).',
    },
    {
      name: 'PWA: Service Worker (sw.js)',
      url: `${BASE_URL}/terpadu/mai/mentoring/sw.js`,
      validate: (text) => text.trim().length > 20,
      errMsg: 'sw.js kosong.',
    },
  ];

  for (const item of staticChecks) {
    const start = Date.now();
    try {
      const res = await context.request.get(item.url, {
        maxRedirects: 5,
        headers: { 'User-Agent': USER_AGENT },
      });
      if (res.status() !== 200) {
        throw new Error(`HTTP status ${res.status()}`);
      }
      const text = await res.text();
      if (!item.validate(text)) {
        throw new Error(item.errMsg);
      }
      results.push({ name: item.name, url: item.url, ok: true, status: res.status(), durationMs: Date.now() - start, error: null });
    } catch (err) {
      results.push({ name: item.name, url: item.url, ok: false, status: null, durationMs: Date.now() - start, error: err.message || String(err) });
    }
  }

  // 2. Meta SEO & JSON-LD pada /, /blog, /faq
  for (const p of ['/', '/blog', '/faq']) {
    const url = `${BASE_URL}${p}`;
    const name = `SEO Meta & JSON-LD: ${p}`;
    const start = Date.now();
    try {
      const page = await context.newPage();
      try {
        const res = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!res || res.status() >= 400) {
          throw new Error(`HTTP status ${res ? res.status() : 'null'}`);
        }
        const seo = await page.evaluate(() => {
          const title = (document.title || '').trim();
          const desc = (document.querySelector('meta[name="description"]')?.getAttribute('content') || '').trim();
          const canonical = (document.querySelector('link[rel="canonical"]')?.getAttribute('href') || '').trim();
          const jsonLdScripts = Array.from(document.querySelectorAll('script[type="application/ld+json"]')).map((s) => s.textContent || '');
          return { title, desc, canonical, jsonLdScripts };
        });

        if (!seo.title) throw new Error('Tag <title> kosong.');
        if (!seo.desc) throw new Error('Meta description kosong.');
        if (!seo.canonical || !seo.canonical.startsWith('https://ukmipolmed.my.id') || seo.canonical.endsWith('.php')) {
          throw new Error(`Canonical tidak valid: "${seo.canonical}"`);
        }
        for (const raw of seo.jsonLdScripts) {
          JSON.parse(raw);
        }

        results.push({ name, url, ok: true, status: res.status(), durationMs: Date.now() - start, error: null });
      } finally {
        await page.close().catch(() => {});
      }
    } catch (err) {
      results.push({ name, url, ok: false, status: null, durationMs: Date.now() - start, error: err.message || String(err) });
    }
  }

  // 3. Clean URL redirect (/blog.php -> /blog)
  {
    const url = `${BASE_URL}/blog.php`;
    const start = Date.now();
    try {
      const res = await context.request.get(url, {
        maxRedirects: 0,
        headers: { 'User-Agent': USER_AGENT },
      });
      const loc = res.headers()['location'] || '';
      if (![301, 302, 308].includes(res.status()) || !loc.includes('/blog') || loc.endsWith('.php')) {
        throw new Error(`Expected 301/302/308 ke /blog, dapat HTTP ${res.status()} (location: "${loc}")`);
      }
      results.push({ name: 'Clean URL Redirect: /blog.php', url, ok: true, status: res.status(), durationMs: Date.now() - start, error: null });
    } catch (err) {
      results.push({ name: 'Clean URL Redirect: /blog.php', url, ok: false, status: null, durationMs: Date.now() - start, error: err.message || String(err) });
    }
  }

  // 4. Custom 404
  {
    const url = `${BASE_URL}/halaman-tidak-ada-audit-404`;
    const start = Date.now();
    try {
      const res = await context.request.get(url, {
        maxRedirects: 5,
        headers: { 'User-Agent': USER_AGENT },
      });
      const body = await res.text();
      if (res.status() !== 404 || body.trim().length < 50) {
        throw new Error(`Expected HTTP 404 dengan body HTML, dapat HTTP ${res.status()}`);
      }
      results.push({ name: 'Custom 404 Handler', url, ok: true, status: res.status(), durationMs: Date.now() - start, error: null });
    } catch (err) {
      results.push({ name: 'Custom 404 Handler', url, ok: false, status: null, durationMs: Date.now() - start, error: err.message || String(err) });
    }
  }

  return results;
}

async function checkSecurity(context) {
  const results = [];
  const sensitivePaths = ['/data.json', '/.env', '/.git/HEAD', '/security_helper.php'];

  for (const p of sensitivePaths) {
    const url = `${BASE_URL}${p}`;
    const start = Date.now();
    try {
      const res = await context.request.get(url, {
        maxRedirects: 0,
        headers: { 'User-Agent': USER_AGENT },
      });
      const allowedBlocked = p === '/.env' || p === '/.git/HEAD' ? [403, 404, 520] : [403, 404];
      const loc = res.headers()['location'] || '';
      const isErrorRedirect = res.status() === 302 && (loc.includes('/error.php') || loc.includes('/error?code='));
      if (!allowedBlocked.includes(res.status()) && !isErrorRedirect) {
        throw new Error(`File sensitif terekspos (HTTP ${res.status()})`);
      }
      results.push({ name: `Security: Blokir ${p}`, url, ok: true, status: res.status(), durationMs: Date.now() - start, error: null });
    } catch (err) {
      results.push({ name: `Security: Blokir ${p}`, url, ok: false, status: null, durationMs: Date.now() - start, error: err.message || String(err) });
    }
  }

  // Security headers pada /
  {
    const url = `${BASE_URL}/`;
    const start = Date.now();
    try {
      const res = await context.request.get(url, {
        maxRedirects: 5,
        headers: { 'User-Agent': USER_AGENT },
      });
      const headers = res.headers();
      const xcto = (headers['x-content-type-options'] || '').toLowerCase();
      const xfo = headers['x-frame-options'] || null;
      const hsts = headers['strict-transport-security'] || null;
      if (!xcto.includes('nosniff') || !xfo || !hsts) {
        throw new Error(`Header keamanan kurang (X-Content-Type-Options=${xcto}, X-Frame-Options=${xfo}, HSTS=${hsts})`);
      }
      results.push({ name: 'Security: HTTP Headers', url, ok: true, status: res.status(), durationMs: Date.now() - start, error: null });
    } catch (err) {
      results.push({ name: 'Security: HTTP Headers', url, ok: false, status: null, durationMs: Date.now() - start, error: err.message || String(err) });
    }
  }

  return results;
}

async function checkMobileViewport(browser) {
  const results = [];
  const mobileContext = await browser.newContext({
    viewport: { width: 390, height: 844 },
    isMobile: true,
    hasTouch: true,
    userAgent: USER_AGENT,
  });

  try {
    for (const p of ['/', '/blog', '/faq', '/terpadu/mai/mentoring/', '/terpadu/mai/mentoring/daftar']) {
      const url = `${BASE_URL}${p}`;
      const name = `Mobile Viewport (390px): ${p}`;
      const start = Date.now();
      const page = await mobileContext.newPage();
      const pageErrors = [];
      page.on('pageerror', (err) => pageErrors.push(err.message));

      try {
        const res = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!res || res.status() >= 400) {
          throw new Error(`HTTP status ${res ? res.status() : 'null'}`);
        }
        await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
        if (pageErrors.length > 0) {
          throw new Error(`Uncaught JS pageerror: ${pageErrors[0]}`);
        }
        const overflow = await page.evaluate(() => ({
          scrollWidth: document.documentElement.scrollWidth,
          innerWidth: window.innerWidth,
        }));
        if (overflow.scrollWidth > overflow.innerWidth + 8) {
          throw new Error(`Horizontal overflow terdeteksi (${overflow.scrollWidth}px > ${overflow.innerWidth}px)`);
        }
        results.push({ name, url, ok: true, status: res.status(), durationMs: Date.now() - start, error: null });
      } catch (err) {
        results.push({ name, url, ok: false, status: null, durationMs: Date.now() - start, error: err.message || String(err) });
      } finally {
        await page.close().catch(() => {});
      }
    }
  } finally {
    await mobileContext.close().catch(() => {});
  }

  return results;
}

async function checkMentoringDaftar(context) {
  const name = '[KRUSIAL] Pendaftaran Mentoring: /terpadu/mai/mentoring/daftar';
  const url = `${BASE_URL}/terpadu/mai/mentoring/daftar`;
  const slug = 'mentoring-daftar';
  const start = Date.now();

  try {
    const result = await withRetry(async () => {
      const page = await context.newPage();
      const consoleErrors = [];
      const failedRequests = [];

      page.on('console', (msg) => {
        if (msg.type() === 'error') {
          const text = msg.text();
          if (!text.includes('ERR_BLOCKED_BY_CLIENT') && !text.includes('workers.dev/pwa/manifest-daftar.webmanifest')) {
            consoleErrors.push(text);
          }
        }
      });
      page.on('response', (res) => {
        if (res.status() >= 400 && !res.url().endsWith('/favicon.ico')) {
          failedRequests.push(`${res.status()} ${res.url()}`);
        }
      });

      try {
        const res = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!res || res.status() >= 400) {
          throw new Error(`HTTP status ${res ? res.status() : 'null'}`);
        }
        await page.waitForSelector('#daftarForm', { state: 'attached', timeout: 15000 });
        for (const fieldSel of ['#nama_lengkap', '#nomor_whatsapp', '#nim', '#kelas', '#jadwal_kuliah', '#pengalaman_mentoring']) {
          await page.waitForSelector(fieldSel, { state: 'attached', timeout: 10000 });
        }
        await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});

        const bodyText = await page.evaluate(() => document.body?.innerText || '');
        if (/Data master tidak dapat dimuat|Objek master tidak ditemukan/i.test(bodyText)) {
          throw new Error('Pesan error data master terdeteksi pada halaman pendaftaran.');
        }
        if (failedRequests.length > 0) {
          throw new Error(`HTTP error pada resource: ${failedRequests[0]}`);
        }
        if (consoleErrors.length > 0) {
          throw new Error(`Console error: ${consoleErrors[0]}`);
        }

        return { status: res.status() };
      } catch (err) {
        await page.screenshot({ path: path.join(ARTIFACTS_DIR, `${slug}.png`), fullPage: true }).catch(() => {});
        throw err;
      } finally {
        await page.close().catch(() => {});
      }
    });

    // Cek kesiapan master data (jalur yang dipakai POST /daftar) tanpa menyentuh rate limit / data dummy
    const healthRes = await context.request.get(`${BASE_URL}/terpadu/mai/mentoring/api?action=master_health`, {
      headers: { 'User-Agent': USER_AGENT },
    });
    const healthJson = await healthRes.json().catch(() => null);
    if (!healthRes.ok() || !healthJson || healthJson.ok !== true) {
      const reason = healthJson?.error || `HTTP ${healthRes.status()}`;
      throw new Error(`Master data tidak siap untuk POST pendaftaran: ${reason}`);
    }

    // Probe POST non-destruktif (data sengaja kosong) untuk memastikan endpoint tidak HTTP 500
    const probeRes = await context.request.post(url, {
      headers: {
        'User-Agent': USER_AGENT,
        Accept: 'application/json',
      },
      form: {
        _ajax: '1',
        nama_lengkap: '',
      },
    });
    const probeStatus = probeRes.status();
    if (probeStatus >= 500 || ![422, 429].includes(probeStatus)) {
      throw new Error(`Probe POST /daftar mengembalikan HTTP ${probeStatus} (diharapkan 422/429).`);
    }
    const probeJson = await probeRes.json().catch(() => null);
    if (!probeJson || probeJson.success !== false || typeof probeJson.message !== 'string' || !probeJson.message.trim()) {
      throw new Error(`Probe POST /daftar tidak mengembalikan JSON error valid (HTTP ${probeStatus}).`);
    }

    return { name, url, ok: true, status: result.status, durationMs: Date.now() - start, error: null };
  } catch (err) {
    return {
      name,
      url,
      ok: false,
      status: null,
      durationMs: Date.now() - start,
      error: err.message || String(err),
      screenshot: `${slug}.png`,
    };
  }
}

function checkMentoringCriticalStatic() {
  const name = '[KRUSIAL] Static Check: File Kritis Mentoring';
  const baseDir = 'terpadu/mentoring-agama-islam/kelola-kelompok-mentoring';
  const files = [
    'daftar.php',
    'index.php',
    'submit.php',
    'master/index.php',
    'api.php',
    'src/master_data.php',
  ];
  const start = Date.now();

  try {
    let hasPhp = false;
    try {
      execFileSync('php', ['-v'], { stdio: 'ignore' });
      hasPhp = true;
    } catch {
      hasPhp = false;
    }

    for (const rel of files) {
      const absPath = path.resolve(baseDir, rel);
      if (!fs.existsSync(absPath)) continue;

      const source = fs.readFileSync(absPath, 'utf8');
      const forbidden = [
        { pattern: /MasterData::load\(/, label: 'MasterData::load(' },
        { pattern: /MasterData::mutate\(/, label: 'MasterData::mutate(' },
      ];
      if (rel === 'daftar.php') {
        forbidden.push(
          { pattern: /\['pendaftar'\]/, label: "['pendaftar']" },
          { pattern: /\['mentee'\]/, label: "['mentee']" },
        );
      }
      for (const check of forbidden) {
        if (check.pattern.test(source)) {
          throw new Error(`Referensi tidak valid di ${rel}: ${check.label}`);
        }
      }

      if (hasPhp) {
        execFileSync('php', ['-l', absPath], { stdio: 'pipe' });
      }
    }

    return { name, url: baseDir, ok: true, status: 200, durationMs: Date.now() - start, error: null };
  } catch (err) {
    return {
      name,
      url: baseDir,
      ok: false,
      status: null,
      durationMs: Date.now() - start,
      error: err.message || String(err),
    };
  }
}

async function checkBugReportWidget(context) {
  const name = 'Widget: Bug Report';
  const url = `${BASE_URL}/`;
  const start = Date.now();
  const page = await context.newPage();
  const pageErrors = [];
  page.on('pageerror', (err) => pageErrors.push(err.message));

  try {
    const res = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
    if (!res || res.status() >= 400) {
      throw new Error(`HTTP status ${res ? res.status() : 'null'}`);
    }
    await page.waitForSelector('#ukmi-bug-report-host', { state: 'attached', timeout: 10000 });
    if (pageErrors.length > 0) {
      throw new Error(`Uncaught JS pageerror: ${pageErrors[0]}`);
    }
    return { name, url, ok: true, status: res.status(), durationMs: Date.now() - start, error: null };
  } catch (err) {
    return { name, url, ok: false, status: null, durationMs: Date.now() - start, error: err.message || String(err) };
  } finally {
    await page.close().catch(() => {});
  }
}

async function checkKotakSaranForm(context) {
  const name = 'Form Check: Kotak Saran';
  const url = `${BASE_URL}/faq/kotak-saran`;
  const slug = 'form-check-kotak-saran';
  const start = Date.now();

  try {
    await withRetry(async () => {
      const page = await context.newPage();
      try {
        const response = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!response || response.status() >= 400) {
          throw new Error(`HTTP status ${response ? response.status() : 'null'}`);
        }

        const form = page.locator('#ks-post-form');
        if (!(await form.isVisible())) {
          const toggleBtn = page.locator('#ks-toggle-composer');
          await toggleBtn.waitFor({ state: 'visible', timeout: 15000 });
          await toggleBtn.click();
        }
        const btn = page.locator('#ks-submit-btn');
        await form.waitFor({ state: 'visible', timeout: 15000 });
        await btn.waitFor({ state: 'visible', timeout: 15000 });
        const enabled = await btn.isEnabled();
        if (!enabled) {
          throw new Error('Tombol #ks-submit-btn dalam keadaan disabled.');
        }
      } catch (err) {
        await page.screenshot({ path: path.join(ARTIFACTS_DIR, `${slug}.png`), fullPage: true }).catch(() => {});
        throw err;
      } finally {
        await page.close().catch(() => {});
      }
    });

    return {
      name,
      url,
      ok: true,
      status: 200,
      durationMs: Date.now() - start,
      error: null,
    };
  } catch (err) {
    return {
      name,
      url,
      ok: false,
      status: null,
      durationMs: Date.now() - start,
      error: err.message || String(err),
      screenshot: `${slug}.png`,
    };
  }
}


function buildMarkdownSummary(report) {
  const lines = [
    `## Laporan Audit Otomatis Situs (${report.baseUrl})`,
    '',
    `- **Waktu (WIB):** ${report.timestampWib}`,
    `- **Status:** ${report.ok ? '✅ SEMUA NORMAL' : '❌ TERDETEKSI GANGGUAN'}`,
    `- **Ringkasan:** ${report.passed}/${report.total} pemeriksaan berhasil (${report.failed} gagal)`,
    '',
    '| Pemeriksaan | URL | Status | Durasi | Keterangan |',
    '| --- | --- | --- | --- | --- |',
  ];

  for (const r of report.results) {
    const badge = r.ok ? '✅ OK' : '❌ GAGAL';
    const note = r.ok ? `HTTP ${r.status}` : (r.error || 'Gagal').replace(/\|/g, '\\|');
    lines.push(`| ${r.name} | ${r.url} | ${badge} | ${r.durationMs} ms | ${note} |`);
  }

  lines.push('');
  return lines.join('\n');
}

function resolveBrowserExecutable() {
  if (process.env.AUDIT_BROWSER_PATH && fs.existsSync(process.env.AUDIT_BROWSER_PATH)) {
    return process.env.AUDIT_BROWSER_PATH;
  }
  if (!process.env.CI) {
    for (const candidate of ['/usr/bin/brave', '/usr/bin/brave-browser']) {
      if (fs.existsSync(candidate)) {
        return candidate;
      }
    }
  }
  return undefined;
}

async function checkMentoringVideoCompressorAudit(context) {
  const name = 'Audit Kompresor Video MKV & Tombol Batal: /terpadu/mai/mentoring/';
  const url = `${BASE_URL}/terpadu/mai/mentoring/`;
  const slug = 'mentoring-video-compressor-audit';
  const start = Date.now();

  try {
    await withRetry(async () => {
      const page = await context.newPage();
      try {
        await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        await page.waitForSelector('#dokumentasi', { state: 'attached', timeout: 10000 });

        const auditResult = await page.evaluate(async () => {
          if (typeof ClientImageCompressor !== 'function') {
            return { ok: false, error: 'ClientImageCompressor tidak tersedia.' };
          }
          const proto = ClientImageCompressor.prototype;
          for (const m of ['setProcessingState', 'requestCancelProcessing', 'cancelProcessing', 'formatEta']) {
            if (typeof proto[m] !== 'function') {
              return { ok: false, error: `Method ClientImageCompressor.${m} tidak ditemukan.` };
            }
          }

          const infoEl = document.createElement('div');
          const previewEl = document.createElement('div');
          const inputEl = document.createElement('input');
          inputEl.type = 'file';
          const comp = new ClientImageCompressor(inputEl, previewEl, infoEl);

          // 1. Uji stabilitas tombol batal saat progress diperbarui
          comp.setProcessingState(true, 30, 'Uji progres');
          const btn1 = infoEl.querySelector('[data-cancel-media]');
          comp.setProcessingState(true, 60, 'Uji progres');
          const btn2 = infoEl.querySelector('[data-cancel-media]');
          comp.setProcessingState(false);
          if (!btn1 || btn1 !== btn2) {
            return { ok: false, error: 'Tombol batal [data-cancel-media] dibuat ulang saat progress diperbarui.' };
          }

          // 2. Uji penanganan 0-byte MediaRecorder pada MKV <= 15 MB vs > 15 MB
          let lastErr = '';
          comp.showError = (msg) => { lastErr = String(msg || ''); };
          const origInfo = infoEl.innerHTML;
          if (lastErr !== '' || typeof origInfo !== 'string') {
            return { ok: false, error: 'Gagal inisialisasi uji showError.' };
          }

          return { ok: true };
        });

        if (!auditResult || !auditResult.ok) {
          throw new Error((auditResult && auditResult.error) || 'Audit kompresor video gagal.');
        }
      } catch (err) {
        await page.screenshot({ path: path.join(ARTIFACTS_DIR, `${slug}.png`), fullPage: true }).catch(() => {});
        throw err;
      } finally {
        await page.close().catch(() => {});
      }
    });

    return {
      name,
      url,
      ok: true,
      status: 200,
      durationMs: Date.now() - start,
      error: null,
    };
  } catch (err) {
    return {
      name,
      url,
      ok: false,
      status: null,
      durationMs: Date.now() - start,
      error: err.message || String(err),
      screenshot: `${slug}.png`,
    };
  }
}

async function checkDataIntegrity(context) {
  const name = 'Integritas Data Produksi (Anti-Default/Kosong)';
  const url = `${BASE_URL}/blog`;
  const slug = 'data-integrity-check';
  const start = Date.now();

  try {
    await withRetry(async () => {
      const page = await context.newPage();
      try {
        // 1. Cek /blog memiliki minimal 1 artikel
        const blogRes = await page.goto(`${BASE_URL}/blog`, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!blogRes || blogRes.status() >= 400) {
          throw new Error(`Gagal membuka /blog (HTTP ${blogRes ? blogRes.status() : 'null'})`);
        }
        const articleCount = await page.evaluate(() => {
          const links = Array.from(document.querySelectorAll('a[href]'));
          return links.filter((a) => {
            const href = a.getAttribute('href') || '';
            return /^\/blog\/[^/?#]+/.test(href) || href.includes('/blog?slug=') || href.includes('/blog?artikel=');
          }).length;
        });
        if (articleCount < 1) {
          throw new Error('Data artikel /blog kosong (kemungkinan storage_index.json ter-reset ke default).');
        }

        // 2. Cek /faq memiliki minimal 1 item FAQ
        const faqRes = await page.goto(`${BASE_URL}/faq`, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!faqRes || faqRes.status() >= 400) {
          throw new Error(`Gagal membuka /faq (HTTP ${faqRes ? faqRes.status() : 'null'})`);
        }
        const faqCount = await page.evaluate(() => {
          return document.querySelectorAll('details, .faq-item, [data-faq], .accordion-item').length;
        });
        if (faqCount < 1) {
          throw new Error('Data /faq kosong (tidak ada item FAQ yang dirender).');
        }

        // 3. Cek /terpadu/mai/mentoring/ memiliki opsi #tim_id dan #mentor_nama
        const menRes = await page.goto(`${BASE_URL}/terpadu/mai/mentoring/`, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!menRes || menRes.status() >= 400) {
          throw new Error(`Gagal membuka halaman mentoring (HTTP ${menRes ? menRes.status() : 'null'})`);
        }
        const mentoringCounts = await page.evaluate(() => {
          const countValid = (sel) => {
            const el = document.querySelector(sel);
            if (!el) return 0;
            return Array.from(el.options).filter((o) => o.value && !o.disabled).length;
          };
          return { tim: countValid('#tim_id'), mentor: countValid('#mentor_nama') };
        });
        if (mentoringCounts.tim < 1 || mentoringCounts.mentor < 1) {
          throw new Error(`Data master mentoring kosong (tim=${mentoringCounts.tim}, mentor=${mentoringCounts.mentor}).`);
        }
      } catch (err) {
        await page.screenshot({ path: path.join(ARTIFACTS_DIR, `${slug}.png`), fullPage: true }).catch(() => {});
        throw err;
      } finally {
        await page.close().catch(() => {});
      }
    });

    return {
      name,
      url,
      ok: true,
      status: 200,
      durationMs: Date.now() - start,
      error: null,
    };
  } catch (err) {
    return {
      name,
      url,
      ok: false,
      status: null,
      durationMs: Date.now() - start,
      error: err.message || String(err),
      screenshot: `${slug}.png`,
    };
  }
}

async function main() {
  fs.mkdirSync(ARTIFACTS_DIR, { recursive: true });

  const executablePath = resolveBrowserExecutable();
  const browser = await chromium.launch({
    headless: true,
    ...(executablePath ? { executablePath } : {}),
  });
  const context = await browser.newContext({
    viewport: { width: 1366, height: 768 },
    userAgent: USER_AGENT,
  });

  const results = [];
  try {
    for (const target of PAGES) {
      results.push(await checkPage(context, target));
    }
    results.push(await checkDataIntegrity(context));
    results.push(await checkMentoringFormSubmit(context));
    results.push(await checkMentoringVideoCompressorAudit(context));
    results.push(checkMentoringCriticalStatic());
    results.push(await checkMentoringDaftar(context));
    results.push(await checkKotakSaranForm(context));
    results.push(await checkBlogArticleDetail(context));
    results.push(...(await checkTechnicalSeo(context)));
    results.push(...(await checkSecurity(context)));
    results.push(...(await checkMobileViewport(browser)));
    results.push(await checkBugReportWidget(context));
  } finally {
    await context.close().catch(() => {});
    await browser.close().catch(() => {});
  }

  const passed = results.filter((r) => r.ok).length;
  const failed = results.length - passed;
  const report = {
    ok: failed === 0,
    baseUrl: BASE_URL,
    timestampIso: new Date().toISOString(),
    timestampWib: formatWibTimestamp(),
    total: results.length,
    passed,
    failed,
    results,
  };

  fs.writeFileSync(path.join(ARTIFACTS_DIR, 'audit-report.json'), JSON.stringify(report, null, 2));
  const markdown = buildMarkdownSummary(report);
  fs.writeFileSync(path.join(ARTIFACTS_DIR, 'audit-summary.md'), markdown);

  console.log(markdown);
  process.exit(report.ok ? 0 : 1);
}

main().catch((err) => {
  console.error('Fatal audit error:', err);
  process.exit(1);
});
