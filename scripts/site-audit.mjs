import fs from 'node:fs';
import path from 'node:path';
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
  { name: 'Asesmen', path: '/asesmen', selector: 'body' },
  { name: 'Status Layanan', path: '/status', selector: 'body' },
  { name: 'Input Laporan Mentoring', path: '/terpadu/mai/mentoring/', selector: '#reportForm' },
  { name: 'Daftar Laporan Mentoring', path: '/terpadu/mai/mentoring/daftar', selector: 'body' },
  { name: 'Login Admin', path: '/admin', selector: 'form' },
  { name: 'Penulis', path: '/penulis', selector: 'body' },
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
      page.on('pageerror', (err) => pageErrors.push(err.message));

      try {
        const response = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        if (!response) {
          throw new Error('Tidak ada respons HTTP dari server.');
        }

        const status = response.status();
        if (status >= 400) {
          throw new Error(`HTTP status ${status}`);
        }

        await page.waitForSelector(target.selector, { state: 'attached', timeout: 15000 });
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
  const name = 'Form Submit: Input Laporan Mentoring';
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
        await page.waitForSelector('#tim_id', { timeout: 10000 });
        await page.waitForSelector('#mentor_nama', { timeout: 10000 });
        await page.waitForSelector('#tempat', { timeout: 10000 });
        await page.waitForSelector('#tema', { timeout: 10000 });
        await page.waitForSelector('#btnSubmit', { timeout: 10000 });

        const selectedTim = await page.evaluate(() => {
          const sel = document.querySelector('#tim_id');
          if (!sel) return false;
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

async function main() {
  fs.mkdirSync(ARTIFACTS_DIR, { recursive: true });

  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: { width: 1366, height: 768 },
    userAgent: USER_AGENT,
  });

  const results = [];
  try {
    for (const target of PAGES) {
      results.push(await checkPage(context, target));
    }
    results.push(await checkMentoringFormSubmit(context));
    results.push(await checkKotakSaranForm(context));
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
