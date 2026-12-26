import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright';

const ARTIFACTS_DIR = path.resolve('audit-artifacts');
const REPORT_PATH = path.join(ARTIFACTS_DIR, 'audit-report.json');
const AUTOFIX_PATH = path.join(ARTIFACTS_DIR, 'autofix-report.json');

const KEY_PHP_FILES = [
  'index.php',
  'blog.php',
  'faq.php',
  'kotak-saran.php',
  'asesmen.php',
  'status.php',
  'admin.php',
  'penulis.php',
  'bug-report.php',
  'error.php',
  'storage_driver.php',
  'data_store.php',
  'store.php',
  's3_helper.php',
  'security_helper.php',
  'terpadu/mentoring-agama-islam/kelola-kelompok-mentoring/index.php',
  'terpadu/mentoring-agama-islam/kelola-kelompok-mentoring/submit.php',
  'terpadu/mentoring-agama-islam/kelola-kelompok-mentoring/daftar.php',
];

function runPhpLint() {
  const lintErrors = [];
  let phpAvailable = true;

  try {
    execFileSync('php', ['-v'], { stdio: 'ignore' });
  } catch {
    phpAvailable = false;
  }

  if (!phpAvailable) {
    return { phpAvailable: false, lintErrors: [] };
  }

  for (const relPath of KEY_PHP_FILES) {
    if (!fs.existsSync(relPath)) continue;
    try {
      execFileSync('php', ['-l', relPath], { stdio: 'pipe' });
    } catch (err) {
      lintErrors.push({
        file: relPath,
        output: err.stderr?.toString().trim() || err.stdout?.toString().trim() || err.message,
      });
    }
  }

  return { phpAvailable: true, lintErrors };
}

async function recheckFailedUrls(failedItems) {
  if (failedItems.length === 0) return [];

  // Cooldown 15 detik sebelum re-check untuk mendeteksi pemulihan sementara
  await new Promise((r) => setTimeout(r, 15000));

  const uniqueUrls = [...new Set(failedItems.map((item) => item.url))];
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: { width: 1366, height: 768 },
  });

  const recheckResults = [];
  try {
    for (const url of uniqueUrls) {
      const page = await context.newPage();
      try {
        const res = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        const status = res ? res.status() : 0;
        recheckResults.push({ url, ok: status > 0 && status < 400, status });
      } catch (err) {
        recheckResults.push({ url, ok: false, status: null, error: err.message });
      } finally {
        await page.close().catch(() => {});
      }
    }
  } finally {
    await context.close().catch(() => {});
    await browser.close().catch(() => {});
  }

  return recheckResults;
}

async function main() {
  if (!fs.existsSync(REPORT_PATH)) {
    console.error('audit-report.json tidak ditemukan.');
    process.exit(1);
  }

  const report = JSON.parse(fs.readFileSync(REPORT_PATH, 'utf8'));
  const failedItems = (report.results || []).filter((r) => !r.ok);

  const actions = [];
  const lint = runPhpLint();
  actions.push(
    lint.phpAvailable
      ? `PHP lint dijalankan pada ${KEY_PHP_FILES.length} file (${lint.lintErrors.length} error sintaks).`
      : 'PHP CLI tidak tersedia di runner; PHP lint dilewati.'
  );

  const rechecks = await recheckFailedUrls(failedItems);
  const allRecovered = rechecks.length > 0 && rechecks.every((r) => r.ok);
  actions.push(`Re-check ${rechecks.length} URL gagal setelah cooldown 15 detik: ${allRecovered ? 'semua pulih' : 'masih ada yang gagal'}.`);

  const autofixReport = {
    recovered: allRecovered && lint.lintErrors.length === 0,
    timestampIso: new Date().toISOString(),
    diagnostics: {
      phpAvailable: lint.phpAvailable,
      phpLintErrors: lint.lintErrors,
      rechecks,
    },
    actions,
  };

  fs.writeFileSync(AUTOFIX_PATH, JSON.stringify(autofixReport, null, 2));

  if (autofixReport.recovered) {
    report.ok = true;
    report.recoveredByAutofix = true;
    fs.writeFileSync(REPORT_PATH, JSON.stringify(report, null, 2));
    console.log('Semua URL yang sempat gagal telah pulih pada pemeriksaan ulang.');
    process.exit(0);
  }

  console.error('Gangguan masih berlanjut setelah auto-remediation/recheck.');
  process.exit(1);
}

main().catch((err) => {
  console.error('Autofix error:', err);
  process.exit(1);
});
