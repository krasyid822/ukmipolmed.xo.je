<?php
/**
 * dashboard.php — Dashboard pemilik toko untuk mengelola aplikasi & memantau kuota FUP.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/Storage.php';
require_once __DIR__ . '/lib/Layout.php';

use AppStore\Layout;
use AppStore\Storage;

$owner = appstore_require_owner();
$storage = new Storage();
$allApps = $storage->getApps();
$myApps = array_values(array_filter($allApps, static fn(array $a): bool => ($a['owner_id'] ?? '') === $owner['id']));
$fup = $storage->getFupStatus();
$fupPct = $fup['limit_bytes'] > 0 ? min(100, round(($fup['used_bytes'] / $fup['limit_bytes']) * 100, 1)) : 0;

$base = APPSTORE_BASE_URL;

Layout::header([
    'title'       => 'Dashboard Pemilik Toko — AppStore UKMI Polmed',
    'description' => 'Kelola aplikasi, paket rilis, tautan marketplace, dan logo di AppStore UKMI Polmed.',
    'canonical'   => appstore_absolute_url('/dashboard'),
]);
?>

<section class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
        <div>
            <h1 style="margin:0 0 4px;">Dashboard: <?= appstore_e($owner['store_name']) ?></h1>
            <p style="margin:0;color:var(--muted);">Username: <code><?= appstore_e($owner['username']) ?></code></p>
        </div>
    </div>
    <div style="margin-top:16px;">
        <div style="display:flex;justify-content:space-between;font-size:0.88rem;">
            <span>Kuota Unggahan Harian (FUP 20 MB/hari)</span>
            <strong><?= appstore_e(appstore_format_bytes($fup['used_bytes'])) ?> / <?= appstore_e(appstore_format_bytes($fup['limit_bytes'])) ?> (<?= $fupPct ?>%)</strong>
        </div>
        <div class="fup-bar"><div class="fup-bar__fill" style="width:<?= $fupPct ?>%;"></div></div>
    </div>
</section>

<section class="card">
    <h2 style="margin-top:0;">Tambah Aplikasi Baru</h2>
    <form action="<?= appstore_e($base) ?>/api?action=app-create" method="post" enctype="multipart/form-data" data-ajax-form data-loading-text="Mengunggah & memproses aset...">
        <div class="form-row">
            <div class="form-group">
                <label for="app-name">Nama Aplikasi</label>
                <input id="app-name" type="text" name="name" required placeholder="Contoh: Kajian Polmed">
            </div>
            <div class="form-group">
                <label for="app-version">Versi</label>
                <input id="app-version" type="text" name="version" required placeholder="1.0.0">
            </div>
            <div class="form-group">
                <label for="app-category">Kategori</label>
                <select id="app-category" name="category">
                    <?php foreach (APPSTORE_CATEGORIES as $cat): ?>
                        <option value="<?= appstore_e($cat) ?>"><?= appstore_e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="app-short">Ringkasan Singkat</label>
            <input id="app-short" type="text" name="short_desc" required maxlength="160" placeholder="Deskripsi singkat 1 kalimat untuk kartu katalog">
        </div>

        <div class="form-group">
            <label for="app-desc">Deskripsi Lengkap</label>
            <textarea id="app-desc" name="description" rows="4" required placeholder="Jelaskan fitur, keunggulan, dan cara penggunaan aplikasi..."></textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="app-source">Sumber Rilis</label>
                <select id="app-source" name="source_type">
                    <option value="github">GitHub Release (HTTPS)</option>
                    <option value="marketplace">Marketplace Resmi (Play Store, App Store, Microsoft Store, Flathub, Snapcraft)</option>
                    <option value="external">Tautan Rilis Eksternal HTTPS (GitLab, F-Droid, SourceForge, dll.)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="app-os">Sistem Operasi Target</label>
                <select id="app-os" name="os">
                    <?php foreach (APPSTORE_OS_LABELS as $osKey => $osLabel): ?>
                        <option value="<?= appstore_e($osKey) ?>"><?= appstore_e($osLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="app-release-url">URL Rilis / Unduhan (HTTPS)</label>
                <input id="app-release-url" type="url" name="release_url" required placeholder="https://github.com/org/repo/releases/latest">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="app-logo">Logo Aplikasi (Wajib, otomatis dikonversi ke AVIF/WebP)</label>
                <input id="app-logo" type="file" name="logo" accept="image/*" required>
            </div>
            <div class="form-group">
                <label for="app-ss">Screenshot (Maks 5 gambar, otomatis AVIF/WebP)</label>
                <input id="app-ss" type="file" name="screenshots[]" accept="image/*" multiple>
            </div>
        </div>

        <button type="submit" class="btn">Publikasikan Aplikasi</button>
    </form>
</section>

<section class="card">
    <h2 style="margin-top:0;">Daftar Aplikasi Saya (<?= count($myApps) ?>)</h2>
    <?php if (empty($myApps)): ?>
        <p style="color:var(--muted);margin:0;">Anda belum mempublikasikan aplikasi apa pun.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Aplikasi</th>
                        <th>OS</th>
                        <th>Versi</th>
                        <th>Rating</th>
                        <th>Unduhan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($myApps as $app):
                        $osKey = strtolower((string)($app['os'] ?? ''));
                        $osLabel = APPSTORE_OS_LABELS[$osKey] ?? strtoupper($osKey);
                    ?>
                        <tr>
                            <td><a href="<?= appstore_e($base) ?>/app/<?= urlencode((string)$app['slug']) ?>"><?= appstore_e((string)$app['name']) ?></a></td>
                            <td><span class="badge badge--<?= appstore_e($osKey) ?>"><?= appstore_e($osLabel) ?></span></td>
                            <td><?= appstore_e((string)$app['version']) ?></td>
                            <td>&#9733; <?= number_format((float)($app['rating_avg'] ?? 0), 1) ?> (<?= (int)($app['rating_count'] ?? 0) ?>)</td>
                            <td><?= (int)($app['downloads'] ?? 0) ?></td>
                            <td>
                                <button type="button" class="btn btn--danger btn--sm"
                                    data-delete-url="<?= appstore_e($base) ?>/api?action=app-delete"
                                    data-confirm="Hapus aplikasi <?= appstore_e((string)$app['name']) ?> beserta seluruh aset dan ulasannya?"
                                    data-payload="<?= appstore_e(json_encode(['id' => $app['id']])) ?>">
                                    Hapus
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php Layout::footer();
