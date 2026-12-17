<?php
/**
 * login.php — Halaman login pemilik toko AppStore.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/Layout.php';

use AppStore\Layout;

if (appstore_current_owner() !== null) {
    header('Location: ' . APPSTORE_BASE_URL . '/dashboard');
    exit;
}

$base = APPSTORE_BASE_URL;

Layout::header([
    'title'       => 'Masuk Pemilik Toko — AppStore UKMI Polmed',
    'description' => 'Masuk ke dashboard pemilik toko untuk mengelola aplikasi di AppStore UKMI Polmed.',
    'canonical'   => appstore_absolute_url('/login'),
]);
?>

<section class="card" style="max-width:440px;margin:24px auto;">
    <h1 style="margin-top:0;">Masuk Pemilik Toko</h1>
    <p style="color:var(--muted);font-size:0.92rem;">Gunakan akun pemilik toko yang dibuat oleh Admin di halaman <code>/admin</code>.</p>

    <form action="<?= appstore_e($base) ?>/api?action=login" method="post" data-ajax-form data-loading-text="Memverifikasi akun...">
        <div class="form-group">
            <label for="login-username">Username</label>
            <input id="login-username" type="text" name="username" required autocomplete="username" placeholder="username">
        </div>
        <div class="form-group">
            <label for="login-password">Kata Sandi</label>
            <input id="login-password" type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
        </div>
        <button type="submit" class="btn" style="width:100%;">Masuk</button>
    </form>
</section>

<?php Layout::footer();
