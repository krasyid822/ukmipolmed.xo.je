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
$isAdmin = !empty($owner['is_admin']);
$storage = new Storage();
$allApps = $storage->getApps();
$myApps = array_values(array_filter($allApps, static fn(array $a): bool => ($a['owner_id'] ?? '') === $owner['id']));
$allReviews = [];
if ($isAdmin) {
    foreach ($allApps as $a) {
        $appId = (string)($a['id'] ?? '');
        if ($appId === '') {
            continue;
        }
        foreach ($storage->getReviews($appId) as $rev) {
            $allReviews[] = [
                'app_id'      => $appId,
                'app_name'    => (string)($a['name'] ?? ''),
                'app_slug'    => (string)($a['slug'] ?? ''),
                'review_id'   => (string)($rev['id'] ?? ''),
                'author_name' => (string)($rev['author_name'] ?? ''),
                'rating'      => (int)($rev['rating'] ?? 0),
                'comment'     => (string)($rev['comment'] ?? ''),
                'created_at'  => (string)($rev['created_at'] ?? ''),
            ];
        }
    }
    usort($allReviews, static fn(array $x, array $y): int => strcmp($y['created_at'], $x['created_at']));
}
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
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
        <h2 style="margin:0;">Daftar Aplikasi Saya (<?= count($myApps) ?>)</h2>
        <button type="button" id="btn-open-create-modal" class="btn btn--sm">+ Tambah Aplikasi</button>
    </div>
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
                        $editPayload = [
                            'id'          => (string)($app['id'] ?? ''),
                            'name'        => (string)($app['name'] ?? ''),
                            'version'     => (string)($app['version'] ?? ''),
                            'category'    => (string)($app['category'] ?? 'Lainnya'),
                            'short_desc'  => (string)($app['short_desc'] ?? ''),
                            'description' => (string)($app['description'] ?? ''),
                            'source_type' => (string)($app['source_type'] ?? 'github'),
                            'os'          => $osKey,
                            'release_url' => (string)($app['release_url'] ?? ($app['marketplace_url'] ?? '')),
                        ];
                    ?>
                        <tr>
                            <td><a href="<?= appstore_e($base) ?>/app/<?= urlencode((string)$app['slug']) ?>"><?= appstore_e((string)$app['name']) ?></a></td>
                            <td><span class="badge badge--<?= appstore_e($osKey) ?>"><?= appstore_e($osLabel) ?></span></td>
                            <td><?= appstore_e((string)$app['version']) ?></td>
                            <td>&#9733; <?= number_format((float)($app['rating_avg'] ?? 0), 1) ?> (<?= (int)($app['rating_count'] ?? 0) ?>)</td>
                            <td><?= (int)($app['downloads'] ?? 0) ?></td>
                            <td>
                                <div class="table-actions">
                                    <button type="button" class="btn btn--ghost btn--sm"
                                        data-edit-app="<?= appstore_e(json_encode($editPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                                        Edit
                                    </button>
                                    <button type="button" class="btn btn--danger btn--sm"
                                        data-delete-url="<?= appstore_e($base) ?>/api?action=app-delete"
                                        data-confirm="Hapus aplikasi <?= appstore_e((string)$app['name']) ?> beserta seluruh aset dan ulasannya?"
                                        data-payload="<?= appstore_e(json_encode(['id' => $app['id']])) ?>">
                                        Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($isAdmin): ?>
<section class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
        <div>
            <h2 style="margin:0 0 4px;">Moderasi Ulasan (<?= count($allReviews) ?>)</h2>
            <p style="margin:0;color:var(--muted);font-size:0.88rem;">Khusus Admin UKMI &mdash; hapus ulasan yang tidak relevan atau spam.</p>
        </div>
    </div>
    <?php if (empty($allReviews)): ?>
        <p style="color:var(--muted);margin:0;">Belum ada ulasan dari pengguna.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Aplikasi</th>
                        <th>Pengulas</th>
                        <th>Rating</th>
                        <th>Komentar</th>
                        <th>Tanggal</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allReviews as $rev): ?>
                        <tr>
                            <td><a href="<?= appstore_e($base) ?>/app/<?= urlencode($rev['app_slug']) ?>"><?= appstore_e($rev['app_name']) ?></a></td>
                            <td><?= appstore_e($rev['author_name']) ?></td>
                            <td>&#9733; <?= (int)$rev['rating'] ?>/5</td>
                            <td style="max-width:340px;white-space:normal;word-break:break-word;"><?= appstore_e($rev['comment']) ?></td>
                            <td><?= appstore_e(substr($rev['created_at'], 0, 10)) ?></td>
                            <td>
                                <button type="button" class="btn btn--danger btn--sm"
                                    data-delete-url="<?= appstore_e($base) ?>/api?action=admin-review-delete"
                                    data-confirm="Hapus ulasan dari <?= appstore_e($rev['author_name']) ?> di <?= appstore_e($rev['app_name']) ?>?"
                                    data-payload="<?= appstore_e((string)json_encode(['app_id' => $rev['app_id'], 'review_id' => $rev['review_id']])) ?>">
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
<?php endif; ?>

<div id="appstore-create-modal" class="modal-overlay" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="appstore-create-title">
    <div class="modal modal--wide" role="document">
        <div class="modal__header">
            <h2 id="appstore-create-title" class="modal__title">Tambah Aplikasi Baru</h2>
            <button type="button" id="appstore-create-close" class="modal__close" aria-label="Tutup">&times;</button>
        </div>
        <form action="<?= appstore_e($base) ?>/api?action=app-create" method="post" enctype="multipart/form-data" data-ajax-form data-loading-text="Mengunggah & memproses aset...">
            <div class="modal__body">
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
                    <textarea id="app-desc" name="description" rows="4" required data-md-editor placeholder="Jelaskan fitur, keunggulan, dan cara penggunaan aplikasi..."></textarea>
                    <small class="form-hint">Mendukung Markdown: # judul, **tebal**, *miring*, `kode`, daftar (- / 1.), kutipan (&gt;), &amp; tautan [teks](https://...).</small>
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
                        <label for="app-release-url">URL File Unduhan Langsung (HTTPS)</label>
                        <input id="app-release-url" type="url" name="release_url" required placeholder="https://github.com/org/repo/releases/download/v1.0.0/aplikasi.apk">
                        <small class="form-hint">Masukkan tautan langsung ke file unduhan (misal .apk, .exe, .dmg, .AppImage) agar langsung terunduh tanpa langkah tambahan. Khusus Marketplace Resmi, gunakan tautan halaman aplikasi resmi.</small>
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
            </div>
            <div class="modal__actions">
                <button type="button" id="appstore-create-cancel" class="btn btn--ghost">Batal</button>
                <button type="submit" class="btn">Publikasikan Aplikasi</button>
            </div>
        </form>
    </div>
</div>

<div id="appstore-edit-modal" class="modal-overlay" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="appstore-edit-title">
    <div class="modal modal--wide" role="document">
        <div class="modal__header">
            <h2 id="appstore-edit-title" class="modal__title">Edit Aplikasi</h2>
            <button type="button" id="appstore-edit-close" class="modal__close" aria-label="Tutup">&times;</button>
        </div>
        <form id="appstore-edit-form" action="<?= appstore_e($base) ?>/api?action=app-update" method="post" enctype="multipart/form-data" data-ajax-form data-loading-text="Menyimpan perubahan...">
            <div class="modal__body">
                <input type="hidden" name="id" id="edit-app-id">
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit-app-name">Nama Aplikasi</label>
                        <input id="edit-app-name" type="text" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-app-version">Versi</label>
                        <input id="edit-app-version" type="text" name="version" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-app-category">Kategori</label>
                        <select id="edit-app-category" name="category">
                            <?php foreach (APPSTORE_CATEGORIES as $cat): ?>
                                <option value="<?= appstore_e($cat) ?>"><?= appstore_e($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit-app-short">Ringkasan Singkat</label>
                    <input id="edit-app-short" type="text" name="short_desc" required maxlength="160">
                </div>

                <div class="form-group">
                    <label for="edit-app-desc">Deskripsi Lengkap</label>
                    <textarea id="edit-app-desc" name="description" rows="4" required data-md-editor></textarea>
                    <small class="form-hint">Mendukung Markdown: # judul, **tebal**, *miring*, `kode`, daftar (- / 1.), kutipan (&gt;), &amp; tautan [teks](https://...).</small>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="edit-app-source">Sumber Rilis</label>
                        <select id="edit-app-source" name="source_type">
                            <option value="github">GitHub Release (HTTPS)</option>
                            <option value="marketplace">Marketplace Resmi (Play Store, App Store, Microsoft Store, Flathub, Snapcraft)</option>
                            <option value="external">Tautan Rilis Eksternal HTTPS (GitLab, F-Droid, SourceForge, dll.)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit-app-os">Sistem Operasi Target</label>
                        <select id="edit-app-os" name="os">
                            <?php foreach (APPSTORE_OS_LABELS as $osKey => $osLabel): ?>
                                <option value="<?= appstore_e($osKey) ?>"><?= appstore_e($osLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit-app-release-url">URL File Unduhan Langsung (HTTPS)</label>
                        <input id="edit-app-release-url" type="url" name="release_url" required placeholder="https://github.com/org/repo/releases/download/v1.0.0/aplikasi.apk">
                        <small class="form-hint">Masukkan tautan langsung ke file unduhan (misal .apk, .exe, .dmg, .AppImage) agar langsung terunduh tanpa langkah tambahan. Khusus Marketplace Resmi, gunakan tautan halaman aplikasi resmi.</small>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="edit-app-logo">Logo Aplikasi (Opsional, kosongkan jika tidak diganti)</label>
                        <input id="edit-app-logo" type="file" name="logo" accept="image/*">
                    </div>
                    <div class="form-group">
                        <label for="edit-app-ss">Screenshot (Opsional, unggah untuk mengganti screenshot)</label>
                        <input id="edit-app-ss" type="file" name="screenshots[]" accept="image/*" multiple>
                    </div>
                </div>
            </div>
            <div class="modal__actions">
                <button type="button" id="appstore-edit-cancel" class="btn btn--ghost">Batal</button>
                <button type="submit" class="btn">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<?php Layout::footer();
