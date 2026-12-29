<?php
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/html_helper.php';
require_once __DIR__ . '/biodata_helper.php';

$config = [];
if (function_exists('data_store_is_sharded') && data_store_is_sharded()) {
    $meta = function_exists('data_store_meta_read') ? data_store_meta_read() : [];
    $extra = function_exists('data_store_extra_read') ? data_store_extra_read() : [];
    if (is_array($meta)) {
        $config = array_merge($config, $meta);
    }
    if (is_array($extra)) {
        $config = array_merge($config, $extra);
    }
} else {
    $loaded = function_exists('store_read_json') ? store_read_json(__DIR__ . '/data.json') : null;
    if (is_array($loaded)) {
        $config = $loaded;
    }
}

$biodata = ukmi_biodata_load($config);
$identitas = $biodata['identitas'];
$profil = $biodata['profil'];
$logo = $biodata['logo'];
$pengurus = $biodata['pengurus'];
$kegiatan = $biodata['kegiatan'];
$dokumentasi = $biodata['dokumentasi'];
$kontak = $biodata['kontak'];
$yelYel = trim((string) ($config['yel_yel'] ?? ''));

$canonical = 'https://ukmipolmed.my.id/biodata';
$pageTitle = 'Biodata ' . $identitas['singkatan'] . ' — ' . $identitas['nama_lengkap'];
$metaDesc = 'Profil resmi, identitas organisasi, sejarah, visi & misi, prestasi, makna logo (vektor SVG & original PNG), struktur kepengurusan, program kerja, dokumentasi, dan kontak ' . $identitas['singkatan'] . '.';

$sameAs = array_values(array_filter([
    $kontak['instagram'] !== '' ? $kontak['instagram'] : null,
    $kontak['tiktok'] !== '' ? $kontak['tiktok'] : null,
]));

$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Organization',
            '@id' => 'https://ukmipolmed.my.id/#organization',
            'name' => $identitas['nama_lengkap'],
            'alternateName' => $identitas['singkatan'],
            'url' => 'https://ukmipolmed.my.id/',
            'logo' => preg_match('#^https?://#i', (string) $logo['original_url']) ? $logo['original_url'] : 'https://ukmipolmed.my.id' . $logo['original_url'],
            'email' => $kontak['email'],
            'foundingDate' => '1999-11-23',
            'slogan' => $yelYel !== '' ? $yelYel : 'Bersama bertumbuh dalam kebaikan.',
            'sameAs' => $sameAs,
        ],
        [
            '@type' => 'AboutPage',
            '@id' => $canonical . '#about',
            'url' => $canonical,
            'name' => $pageTitle,
            'description' => $metaDesc,
            'mainEntity' => ['@id' => 'https://ukmipolmed.my.id/#organization'],
            'inLanguage' => 'id-ID',
        ],
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Beranda',
                    'item' => 'https://ukmipolmed.my.id/',
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => 'Biodata',
                    'item' => $canonical,
                ],
            ],
        ],
    ],
];
$styleVer = (int) @filemtime(__DIR__ . '/style.css');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?></title>
    <meta name="description" content="<?php echo e($metaDesc); ?>">
    <link rel="canonical" href="<?php echo e($canonical); ?>">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?php echo e($pageTitle); ?>">
    <meta property="og:description" content="<?php echo e($metaDesc); ?>">
    <meta property="og:url" content="<?php echo e($canonical); ?>">
    <meta property="og:image" content="https://ukmipolmed.my.id/logo-ukmi-original.png">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo e($pageTitle); ?>">
    <meta name="twitter:description" content="<?php echo e($metaDesc); ?>">
    <meta name="twitter:image" content="https://ukmipolmed.my.id/logo-ukmi-original.png">
    <meta name="theme-color" content="#0f172a">
    <link rel="icon" type="image/png" href="/logo-ukmi.png">
    <link rel="apple-touch-icon" href="/logo-ukmi.png">
    <link rel="stylesheet" href="/style.css?v=<?php echo $styleVer; ?>">
    <script type="application/ld+json"><?php echo json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?></script>
    <style>
        body.page-biodata {
            margin: 0;
            min-height: 100vh;
            font-family: 'Manrope', 'Space Grotesk', system-ui, sans-serif;
            background: radial-gradient(circle at 20% 20%, rgba(108, 247, 197, 0.2), transparent 35%),
                        radial-gradient(circle at 80% 0%, rgba(124, 201, 255, 0.25), transparent 40%),
                        linear-gradient(145deg, #050814, #0e1427 55%, #0a0f20 100%);
            color: var(--text);
            overflow-x: hidden;
        }
        html[data-theme="light"] body.page-biodata {
            background: var(--bg);
            color: var(--text);
        }
        .biodata-wrap { max-width: 1120px; margin: 0 auto; padding: 28px 18px 64px; position: relative; z-index: 1; }
        .biodata-wrap a:not(.biodata-btn):not(.biodata-jump-link) { color: var(--accent); text-decoration: none; border-bottom: 1px dashed color-mix(in srgb, var(--accent) 45%, transparent); }
        .biodata-wrap a:not(.biodata-btn):not(.biodata-jump-link):hover { border-bottom-style: solid; }
        .biodata-hero { background: var(--card); border: 1px solid var(--stroke); border-radius: 18px; padding: 28px; margin-bottom: 24px; box-shadow: var(--shadow); backdrop-filter: blur(12px); }
        .biodata-hero-badge { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; background: var(--accent-soft); color: var(--accent); margin-bottom: 10px; }
        .biodata-hero h1 { margin: 0 0 8px; font-size: clamp(1.45rem, 3vw, 2.2rem); line-height: 1.25; color: var(--text); }
        .biodata-yelyel { margin: 10px 0 0; font-style: italic; color: var(--muted); font-size: 1.02rem; }
        .biodata-jump { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 18px; }
        .biodata-jump a { display: inline-flex; align-items: center; padding: 6px 13px; border-radius: 999px; border: 1px solid var(--stroke); background: var(--panel-soft); text-decoration: none; font-size: 13px; font-weight: 600; color: var(--text); transition: border-color .15s ease, background .15s ease, color .15s ease; }
        .biodata-jump a:hover { border-color: var(--accent); background: var(--accent-soft); color: var(--accent); }
        .biodata-section { background: var(--card); border: 1px solid var(--stroke); border-radius: 16px; padding: 24px; margin-bottom: 20px; scroll-margin-top: 88px; box-shadow: var(--shadow); backdrop-filter: blur(10px); }
        .biodata-section h2 { margin: 0 0 16px; font-size: 1.25rem; color: var(--text); display: flex; align-items: center; gap: 8px; }
        .biodata-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; }
        .biodata-kv { padding: 14px 16px; border-radius: 12px; border: 1px solid var(--stroke); background: var(--panel-soft); }
        .biodata-kv-label { font-size: 12px; font-weight: 700; color: var(--muted); margin-bottom: 6px; text-transform: uppercase; letter-spacing: .04em; }
        .biodata-kv-value { font-size: 15px; line-height: 1.55; color: var(--text); }
        .biodata-list { margin: 0; padding-left: 20px; line-height: 1.65; color: var(--text); }
        .biodata-list li { margin-bottom: 6px; }
        .biodata-logos { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 18px; }
        .biodata-logo-card { border: 1px solid var(--stroke); border-radius: 14px; padding: 16px; text-align: center; background: var(--panel-soft); }
        .biodata-logo-box { height: 220px; display: flex; align-items: center; justify-content: center; border-radius: 10px; background: #ffffff; padding: 14px; margin-bottom: 12px; border: 1px solid var(--stroke); }
        .biodata-logo-box.is-dark { background: #0f172a; }
        .biodata-logo-box img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .biodata-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 16px; border-radius: 10px; border: 1px solid var(--stroke); background: var(--accent-soft); color: var(--accent); font-size: 13.5px; font-weight: 700; text-decoration: none; transition: transform .15s ease, border-color .15s ease, background .15s ease; }
        .biodata-btn:hover { transform: translateY(-1px); border-color: var(--accent); background: color-mix(in srgb, var(--accent) 20%, transparent); }
        .biodata-table-wrap { overflow-x: auto; border: 1px solid var(--stroke); border-radius: 12px; background: var(--panel-soft); }
        .biodata-table { width: 100%; border-collapse: collapse; min-width: 580px; }
        .biodata-table th, .biodata-table td { padding: 12px 14px; text-align: left; border-bottom: 1px solid var(--stroke); vertical-align: top; font-size: 14px; line-height: 1.5; color: var(--text); }
        .biodata-table tbody tr:last-child td { border-bottom: 0; }
        .biodata-table th { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); background: rgba(255, 255, 255, 0.04); }
        html[data-theme="light"] .biodata-table th { background: rgba(30, 130, 76, 0.08); }
        .biodata-kegiatan-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; }
        .biodata-kegiatan-card { border: 1px solid var(--stroke); border-radius: 12px; padding: 14px 16px; background: var(--panel-soft); }
        .biodata-kegiatan-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 8px; }
        .biodata-kegiatan-head h3 { margin: 0; font-size: 15px; color: var(--text); }
        .biodata-chip { display: inline-block; font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: var(--accent-soft); color: var(--accent); white-space: nowrap; }
        .biodata-desc-pre { white-space: pre-line; margin: 0; font-size: 13.5px; line-height: 1.6; color: var(--muted); }
        .biodata-footer { text-align: center; color: var(--muted); font-size: 13px; margin-top: 28px; }
        @media (max-width: 640px) {
            .biodata-wrap { padding: 18px 14px 48px; }
            .biodata-hero, .biodata-section { padding: 18px; }
            .biodata-logo-box { height: 180px; }
        }
    </style>
</head>
<body class="page-biodata">
<?php require __DIR__ . '/components/loading-overlay.php'; ?>
<?php require __DIR__ . '/header.php'; ?>

<main class="biodata-wrap">
    <section class="biodata-hero">
        <span class="biodata-hero-badge">Periode <?php echo e($identitas['periode']); ?></span>
        <h1><?php echo e($identitas['nama_lengkap']); ?> (<?php echo e($identitas['singkatan']); ?>)</h1>
        <?php if ($yelYel !== ''): ?>
            <p class="biodata-yelyel">&ldquo;<?php echo e($yelYel); ?>&rdquo;</p>
        <?php else: ?>
            <p class="biodata-yelyel">&ldquo;Bersama bertumbuh dalam kebaikan.&rdquo;</p>
        <?php endif; ?>
        <nav class="biodata-jump" aria-label="Navigasi bagian biodata">
            <a href="#identitas">A. Identitas</a>
            <a href="#profil">B. Profil</a>
            <a href="#logo">C. Logo</a>
            <a href="#pengurus">D. Pengurus</a>
            <a href="#kegiatan">E1. Kegiatan</a>
            <a href="#dokumentasi">E2. Dokumentasi</a>
            <a href="#kontak">F. Kontak</a>
        </nav>
    </section>

    <section class="biodata-section" id="identitas">
        <h2>A. Identitas UKM</h2>
        <div class="biodata-grid-2">
            <div class="biodata-kv">
                <div class="biodata-kv-label">Nama Lengkap UKM</div>
                <div class="biodata-kv-value"><?php echo e($identitas['nama_lengkap']); ?></div>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Singkatan / Nama Panggilan</div>
                <div class="biodata-kv-value"><?php echo e($identitas['singkatan']); ?></div>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Posisi Organisasi</div>
                <div class="biodata-kv-value"><?php echo e($identitas['posisi_organisasi']); ?></div>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Tahun Berdiri</div>
                <div class="biodata-kv-value"><?php echo e($identitas['tahun_berdiri']); ?></div>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Periode Kepengurusan</div>
                <div class="biodata-kv-value"><?php echo e($identitas['periode']); ?></div>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Jumlah Anggota Aktif</div>
                <div class="biodata-kv-value"><?php echo e($identitas['jumlah_anggota_aktif']); ?></div>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Alamat Sekretariat / Basecamp</div>
                <div class="biodata-kv-value"><?php echo e($identitas['alamat']); ?></div>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Pembina</div>
                <div class="biodata-kv-value">
                    <ul class="biodata-list">
                        <?php foreach ($identitas['pembina'] as $p): ?>
                            <li><?php echo e($p); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <section class="biodata-section" id="profil">
        <h2>B. Profil UKM</h2>
        <div class="biodata-grid-2" style="margin-bottom:14px;">
            <div class="biodata-kv">
                <div class="biodata-kv-label">Deskripsi Singkat</div>
                <p class="biodata-desc-pre"><?php echo e($profil['deskripsi_singkat']); ?></p>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Sejarah Singkat</div>
                <p class="biodata-desc-pre"><?php echo e($profil['sejarah_singkat']); ?></p>
            </div>
        </div>
        <div class="biodata-kv" style="margin-bottom:14px;">
            <div class="biodata-kv-label">Visi</div>
            <div class="biodata-kv-value"><?php echo e($profil['visi']); ?></div>
        </div>
        <div class="biodata-grid-2">
            <div class="biodata-kv">
                <div class="biodata-kv-label">Misi</div>
                <ol class="biodata-list">
                    <?php foreach ($profil['misi'] as $m): ?>
                        <li><?php echo e($m); ?></li>
                    <?php endforeach; ?>
                </ol>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Prestasi yang Pernah Diraih</div>
                <ol class="biodata-list">
                    <?php foreach ($profil['prestasi'] as $pr): ?>
                        <li><?php echo e($pr); ?></li>
                    <?php endforeach; ?>
                </ol>
            </div>
        </div>
    </section>

    <section class="biodata-section" id="logo">
        <h2>C. Logo UKM &amp; Maknanya</h2>
        <div class="biodata-logos">
            <div class="biodata-logo-card">
                <div class="biodata-logo-box is-dark">
                    <img src="<?php echo e($logo['vector_url']); ?>" alt="Logo UKMI POLMED Vektor SVG" loading="lazy" decoding="async">
                </div>
                <p style="margin:0 0 10px; font-weight:600;">Logo Vektor (SVG)</p>
                <a class="biodata-btn" href="<?php echo e($logo['vector_url']); ?>" download="logo-ukmi-vector.svg">Unduh SVG</a>
            </div>
            <div class="biodata-logo-card">
                <div class="biodata-logo-box">
                    <img src="<?php echo e($logo['original_url']); ?>" alt="Logo UKMI POLMED Original PNG" loading="lazy" decoding="async">
                </div>
                <p style="margin:0 0 10px; font-weight:600;">Logo Original (PNG)</p>
                <a class="biodata-btn" href="<?php echo e($logo['original_url']); ?>" download="logo-ukmi-original.png">Unduh PNG</a>
            </div>
        </div>
        <div class="biodata-kv">
            <div class="biodata-kv-label">Makna Logo</div>
            <ol class="biodata-list">
                <?php foreach ($logo['makna'] as $mk): ?>
                    <li><?php echo e($mk); ?></li>
                <?php endforeach; ?>
            </ol>
        </div>
    </section>

    <section class="biodata-section" id="pengurus">
        <h2>D. Struktur Kepengurusan</h2>
        <div class="biodata-table-wrap">
            <table class="biodata-table">
                <thead>
                    <tr>
                        <th style="width:44px;">No</th>
                        <th>Nama Lengkap</th>
                        <th>Jabatan</th>
                        <th>Program Studi / Angkatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pengurus as $i => $row): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><?php echo e($row['nama'] ?? '-'); ?></td>
                            <td><?php echo e($row['jabatan'] ?? '-'); ?></td>
                            <td><?php echo e($row['prodi_angkatan'] ?? '-'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="biodata-section" id="kegiatan">
        <h2>E1. Program Kerja &amp; Kegiatan Rutin</h2>
        <div class="biodata-kegiatan-grid">
            <?php foreach ($kegiatan as $i => $k): ?>
                <article class="biodata-kegiatan-card">
                    <div class="biodata-kegiatan-head">
                        <h3><?php echo ($i + 1) . '. ' . e($k['nama'] ?? ''); ?></h3>
                        <?php if (!empty($k['waktu'])): ?>
                            <span class="biodata-chip"><?php echo e($k['waktu']); ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="biodata-desc-pre"><?php echo e($k['deskripsi'] ?? ''); ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="biodata-section" id="dokumentasi">
        <h2>E2. Dokumentasi Kegiatan</h2>
        <div class="biodata-table-wrap">
            <table class="biodata-table">
                <thead>
                    <tr>
                        <th style="width:44px;">No</th>
                        <th>Nama Kegiatan</th>
                        <th>Tanggal Kegiatan</th>
                        <th>Tautan Dokumentasi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($dokumentasi as $i => $d): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><?php echo e($d['nama'] ?? '-'); ?></td>
                            <td><?php echo e($d['tanggal'] ?? '-'); ?></td>
                            <td>
                                <?php if (!empty($d['url'])): ?>
                                    <a href="<?php echo e($d['url']); ?>" target="_blank" rel="noopener noreferrer">Buka Folder Google Drive</a>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="biodata-section" id="kontak">
        <h2>F. Kontak &amp; Media Sosial</h2>
        <div class="biodata-grid-2">
            <div class="biodata-kv">
                <div class="biodata-kv-label">Email UKM</div>
                <div class="biodata-kv-value">
                    <?php if ($kontak['email'] !== ''): ?>
                        <a href="mailto:<?php echo e($kontak['email']); ?>"><?php echo e($kontak['email']); ?></a>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </div>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Instagram</div>
                <div class="biodata-kv-value">
                    <?php if ($kontak['instagram'] !== ''): ?>
                        <a href="<?php echo e($kontak['instagram']); ?>" target="_blank" rel="noopener noreferrer">@ukmipolmed</a>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </div>
            </div>
            <div class="biodata-kv">
                <div class="biodata-kv-label">TikTok</div>
                <div class="biodata-kv-value">
                    <?php if ($kontak['tiktok'] !== ''): ?>
                        <a href="<?php echo e($kontak['tiktok']); ?>" target="_blank" rel="noopener noreferrer">@ukmipolmed</a>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!empty($kontak['lainnya'])): ?>
            <div class="biodata-kv">
                <div class="biodata-kv-label">Lainnya</div>
                <div class="biodata-kv-value"><?php echo e($kontak['lainnya']); ?></div>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <footer class="biodata-footer">
        <p><?php echo e($identitas['nama_lengkap']); ?> &middot; Periode <?php echo e($identitas['periode']); ?></p>
    </footer>
</main>
<?php require __DIR__ . '/components/bug-report-inject.php'; ?>
</body>
</html>
