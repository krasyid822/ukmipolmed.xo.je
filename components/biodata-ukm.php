<?php
require_once __DIR__ . '/../biodata_helper.php';

if (($adminComponentMode ?? '') === 'handle') {
    $extractBiodataLogoKey = static function (string $url): string {
        $url = trim($url);
        if (!str_starts_with($url, '/foto?key=')) {
            return '';
        }
        $query = (string) parse_url($url, PHP_URL_QUERY);
        $params = [];
        parse_str($query, $params);
        $key = isset($params['key']) ? (string) $params['key'] : '';
        if ($key === '' || strpos($key, 'uploads/biodata-logo-') === false) {
            return '';
        }
        return $key;
    };

    if ($loggedIn && isset($_POST['delete_biodata_logo'])) {
        require_once __DIR__ . '/../storage_driver.php';
        $slot = (string) ($_POST['delete_biodata_logo'] ?? '');
        if (in_array($slot, ['vector', 'original'], true)) {
            $defaults = ukmi_biodata_defaults();
            $currentBiodata = isset($config['biodata']) && is_array($config['biodata']) ? $config['biodata'] : [];
            $loaded = ukmi_biodata_load(['biodata' => $currentBiodata]);
            $urlField = $slot . '_url';
            $oldUrl = (string) ($loaded['logo'][$urlField] ?? '');
            $oldKey = $extractBiodataLogoKey($oldUrl);
            if ($oldKey !== '' && function_exists('storage_delete')) {
                $delDebug = null;
                storage_delete($oldKey, $delDebug);
            }
            $loaded['logo'][$urlField] = $defaults['logo'][$urlField];
            $config['biodata'] = $loaded;
            $encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
                $error = 'Gagal menghapus file upload logo.';
            } else {
                appendLog($config, $configPath, 'biodata-logo-deleted', $maxLogs, $archiveLimitDays);
                $message = 'File upload logo berhasil dihapus dari Telegram Storage dan dikembalikan ke aset bawaan.';
            }
        }
        return;
    }

    if ($loggedIn && isset($_POST['save_biodata'])) {
        require_once __DIR__ . '/../storage_driver.php';
        $postData = $_POST;
        $uploadError = '';
        $maxLogoBytes = 5 * 1024 * 1024;
        $logoSlots = [
            'vector' => [
                'field' => 'bio_logo_vector_file',
                'target' => 'bio_logo_vector_url',
                'label' => 'Logo Vektor (SVG)',
                'exts' => ['svg'],
                'mime' => 'image/svg+xml',
            ],
            'original' => [
                'field' => 'bio_logo_original_file',
                'target' => 'bio_logo_original_url',
                'label' => 'Logo Original (PNG/JPG/WEBP)',
                'exts' => ['png', 'jpg', 'jpeg', 'webp'],
                'mime' => '',
            ],
        ];

        foreach ($logoSlots as $slot => $cfg) {
            $file = $_FILES[$cfg['field']] ?? null;
            if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ((int) ($file['error'] ?? -1) !== UPLOAD_ERR_OK) {
                $uploadError = 'Gagal mengunggah ' . $cfg['label'] . '.';
                break;
            }
            $tmpPath = (string) ($file['tmp_name'] ?? '');
            $origName = (string) ($file['name'] ?? '');
            $fileSize = (int) ($file['size'] ?? 0);
            $ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));

            if ($fileSize <= 0 || $fileSize > $maxLogoBytes) {
                $uploadError = 'Ukuran file ' . $cfg['label'] . ' maksimal 5 MB.';
                break;
            }
            if (!in_array($ext, $cfg['exts'], true) || $tmpPath === '' || !is_uploaded_file($tmpPath)) {
                $uploadError = 'Format file ' . $cfg['label'] . ' tidak didukung.';
                break;
            }
            $bin = @file_get_contents($tmpPath);
            if ($bin === false || $bin === '') {
                $uploadError = 'Gagal membaca file ' . $cfg['label'] . '.';
                break;
            }

            $mime = $cfg['mime'];
            if ($slot === 'vector') {
                if (stripos($bin, '<svg') === false || stripos($bin, '<?php') !== false) {
                    $uploadError = 'File ' . $cfg['label'] . ' bukan SVG yang valid.';
                    break;
                }
            } else {
                $imgInfo = @getimagesizefromstring($bin);
                $detectedMime = is_array($imgInfo) ? strtolower((string) ($imgInfo['mime'] ?? '')) : '';
                if (!in_array($detectedMime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                    $uploadError = 'File ' . $cfg['label'] . ' harus berupa gambar PNG, JPG, atau WEBP yang valid.';
                    break;
                }
                $mime = $detectedMime;
            }

            $prefix = function_exists('s3_prefix') ? s3_prefix() : 'ukmipolmed/';
            $key = $prefix . 'uploads/biodata-logo-' . $slot . '-' . substr(sha1($bin . microtime(true)), 0, 12) . '.' . $ext;
            $tgDebug = null;
            if (!function_exists('storage_put') || !storage_put($key, $bin, $mime, $tgDebug)) {
                $uploadError = 'Gagal menyimpan ' . $cfg['label'] . ' ke Telegram Storage.';
                break;
            }
            $postData[$cfg['target']] = '/foto?key=' . rawurlencode($key);
        }

        if ($uploadError !== '') {
            $error = $uploadError;
        } else {
            $config['yel_yel'] = trim((string) ($postData['yel_yel'] ?? ''));
            $currentBiodata = isset($config['biodata']) && is_array($config['biodata']) ? $config['biodata'] : [];
            $prevLoaded = ukmi_biodata_load(['biodata' => $currentBiodata]);
            $prevVectorUrl = (string) ($prevLoaded['logo']['vector_url'] ?? '');
            $prevOriginalUrl = (string) ($prevLoaded['logo']['original_url'] ?? '');

            $config['biodata'] = ukmi_biodata_from_post($postData, $currentBiodata);

            $encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
                $error = 'Gagal menyimpan biodata UKM.';
            } else {
                $newVectorUrl = (string) ($config['biodata']['logo']['vector_url'] ?? '');
                $newOriginalUrl = (string) ($config['biodata']['logo']['original_url'] ?? '');
                if (function_exists('storage_delete')) {
                    foreach ([[$prevVectorUrl, $newVectorUrl], [$prevOriginalUrl, $newOriginalUrl]] as [$prevU, $newU]) {
                        if ($prevU !== $newU) {
                            $oldKey = $extractBiodataLogoKey($prevU);
                            if ($oldKey !== '') {
                                $delDebug = null;
                                storage_delete($oldKey, $delDebug);
                            }
                        }
                    }
                }
                appendLog($config, $configPath, 'biodata-updated', $maxLogs, $archiveLimitDays);
                $message = 'Biodata UKM & yel-yel berhasil disimpan.';
            }
        }
    }
    return;
}

$bioData = ukmi_biodata_load($config);
$bioId = $bioData['identitas'];
$bioProfil = $bioData['profil'];
$bioLogo = $bioData['logo'];
$bioPengurus = $bioData['pengurus'];
$bioKegiatan = $bioData['kegiatan'];
$bioDok = $bioData['dokumentasi'];
$bioKontak = $bioData['kontak'];
$bioYelYel = (string) ($config['yel_yel'] ?? '');
?>
<div class="section" id="biodata-ukm">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
        <div>
            <h2 style="margin:0;">Biodata UKM (/biodata)</h2>
            <p class="muted-text" style="margin:4px 0 0; font-size:13px;">Atur seluruh informasi resmi halaman /biodata beserta yel-yel / tagline UKMI.</p>
        </div>
        <a class="btn-secondary" href="/biodata" target="_blank" rel="noopener" style="width:auto;">Lihat Halaman /biodata</a>
    </div>

    <form method="post" enctype="multipart/form-data" class="stack-sm">
        <?php echo ukmi_csrf_field(); ?>
        <input type="hidden" name="save_biodata" value="1">

        <details open style="border:1px solid rgba(148,163,184,0.2); border-radius:12px; padding:12px;">
            <summary style="cursor:pointer; font-weight:600;">Yel-yel / Tagline &amp; A. Identitas UKM</summary>
            <div style="margin-top:12px; display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:10px;">
                <div style="grid-column:1 / -1;">
                    <label for="bio_yel_yel">Yel-yel / Tagline UKMI (digunakan juga di bio admin blog &amp; beranda)</label>
                    <textarea id="bio_yel_yel" name="yel_yel" rows="2" placeholder="Yel-yel / tagline UKMI POLMED"><?php echo htmlspecialchars($bioYelYel, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div>
                    <label for="bio_nama_lengkap">Nama Lengkap UKM</label>
                    <input type="text" id="bio_nama_lengkap" name="bio_nama_lengkap" value="<?php echo htmlspecialchars($bioId['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="bio_singkatan">Singkatan / Nama Panggilan</label>
                    <input type="text" id="bio_singkatan" name="bio_singkatan" value="<?php echo htmlspecialchars($bioId['singkatan'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="bio_posisi_organisasi">Posisi Organisasi</label>
                    <input type="text" id="bio_posisi_organisasi" name="bio_posisi_organisasi" value="<?php echo htmlspecialchars($bioId['posisi_organisasi'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="bio_tahun_berdiri">Tahun Berdiri</label>
                    <input type="text" id="bio_tahun_berdiri" name="bio_tahun_berdiri" value="<?php echo htmlspecialchars($bioId['tahun_berdiri'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="bio_periode">Periode Kepengurusan</label>
                    <input type="text" id="bio_periode" name="bio_periode" value="<?php echo htmlspecialchars($bioId['periode'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="bio_jumlah_anggota_aktif">Jumlah Anggota Aktif</label>
                    <input type="text" id="bio_jumlah_anggota_aktif" name="bio_jumlah_anggota_aktif" value="<?php echo htmlspecialchars($bioId['jumlah_anggota_aktif'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div style="grid-column:1 / -1;">
                    <label for="bio_alamat">Alamat Sekretariat / Basecamp</label>
                    <input type="text" id="bio_alamat" name="bio_alamat" value="<?php echo htmlspecialchars($bioId['alamat'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div style="grid-column:1 / -1;">
                    <label for="bio_pembina">Nama Pembina (satu nama per baris)</label>
                    <textarea id="bio_pembina" name="bio_pembina" rows="4"><?php echo htmlspecialchars(implode("\n", $bioId['pembina']), ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
            </div>
        </details>

        <details style="border:1px solid rgba(148,163,184,0.2); border-radius:12px; padding:12px;">
            <summary style="cursor:pointer; font-weight:600;">B. Profil UKM (Deskripsi, Sejarah, Visi, Misi, Prestasi)</summary>
            <div style="margin-top:12px;" class="stack-sm">
                <div>
                    <label for="bio_deskripsi_singkat">Deskripsi Singkat</label>
                    <textarea id="bio_deskripsi_singkat" name="bio_deskripsi_singkat" rows="3"><?php echo htmlspecialchars($bioProfil['deskripsi_singkat'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div>
                    <label for="bio_sejarah_singkat">Sejarah Singkat</label>
                    <textarea id="bio_sejarah_singkat" name="bio_sejarah_singkat" rows="3"><?php echo htmlspecialchars($bioProfil['sejarah_singkat'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div>
                    <label for="bio_visi">Visi</label>
                    <textarea id="bio_visi" name="bio_visi" rows="2"><?php echo htmlspecialchars($bioProfil['visi'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div>
                    <label for="bio_misi">Misi (satu poin per baris)</label>
                    <textarea id="bio_misi" name="bio_misi" rows="6"><?php echo htmlspecialchars(implode("\n", $bioProfil['misi']), ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div>
                    <label for="bio_prestasi">Prestasi (satu item per baris)</label>
                    <textarea id="bio_prestasi" name="bio_prestasi" rows="5"><?php echo htmlspecialchars(implode("\n", $bioProfil['prestasi']), ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
            </div>
        </details>

        <details style="border:1px solid rgba(148,163,184,0.2); border-radius:12px; padding:12px;">
            <summary style="cursor:pointer; font-weight:600;">C. Logo UKM &amp; Maknanya</summary>
            <?php
            $isVectorUploaded = str_starts_with((string) ($bioLogo['vector_url'] ?? ''), '/foto?key=');
            $isOriginalUploaded = str_starts_with((string) ($bioLogo['original_url'] ?? ''), '/foto?key=');
            ?>
            <div style="margin-top:12px; display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:10px;">
                <div class="bio-logo-field" data-logo-slot="vector" data-default-url="/logo-ukmi-vector.svg" data-saved-uploaded="<?php echo $isVectorUploaded ? '1' : '0'; ?>">
                    <div class="bio-logo-uploaded-box" style="<?php echo $isVectorUploaded ? '' : 'display:none;'; ?> margin-bottom:8px; padding:10px; border:1px solid rgba(148,163,184,0.24); border-radius:10px; background:rgba(15,23,42,0.28);">
                        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                            <img class="bio-logo-preview" src="<?php echo $isVectorUploaded ? htmlspecialchars($bioLogo['vector_url'], ENT_QUOTES, 'UTF-8') : ''; ?>" alt="Preview Logo Vektor" style="width:40px; height:40px; object-fit:contain; border-radius:6px; background:rgba(15,23,42,0.5); padding:4px;">
                            <span class="bio-logo-status-text" style="font-size:12px; flex:1; min-width:140px;">Menggunakan file upload (Telegram Storage)</span>
                            <button type="button" class="btn-secondary bio-logo-remove-upload" style="width:auto;">Hapus File Upload</button>
                        </div>
                    </div>
                    <div class="bio-logo-url-wrap" style="<?php echo $isVectorUploaded ? 'display:none;' : ''; ?>">
                        <label for="bio_logo_vector_url">URL Logo Vektor (SVG)</label>
                        <input type="text" class="bio-logo-url-input" id="bio_logo_vector_url" name="bio_logo_vector_url" value="<?php echo htmlspecialchars($bioLogo['vector_url'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="/logo-ukmi-vector.svg">
                    </div>
                    <label for="bio_logo_vector_file" style="margin-top:6px; font-size:12px; display:block;">Atau upload file SVG (maks. 5 MB)</label>
                    <input type="file" class="bio-logo-file-input" id="bio_logo_vector_file" name="bio_logo_vector_file" accept=".svg,image/svg+xml" style="margin-top:4px;">
                </div>
                <div class="bio-logo-field" data-logo-slot="original" data-default-url="/logo-ukmi-original.png" data-saved-uploaded="<?php echo $isOriginalUploaded ? '1' : '0'; ?>">
                    <div class="bio-logo-uploaded-box" style="<?php echo $isOriginalUploaded ? '' : 'display:none;'; ?> margin-bottom:8px; padding:10px; border:1px solid rgba(148,163,184,0.24); border-radius:10px; background:rgba(15,23,42,0.28);">
                        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                            <img class="bio-logo-preview" src="<?php echo $isOriginalUploaded ? htmlspecialchars($bioLogo['original_url'], ENT_QUOTES, 'UTF-8') : ''; ?>" alt="Preview Logo Original" style="width:40px; height:40px; object-fit:contain; border-radius:6px; background:rgba(15,23,42,0.5); padding:4px;">
                            <span class="bio-logo-status-text" style="font-size:12px; flex:1; min-width:140px;">Menggunakan file upload (Telegram Storage)</span>
                            <button type="button" class="btn-secondary bio-logo-remove-upload" style="width:auto;">Hapus File Upload</button>
                        </div>
                    </div>
                    <div class="bio-logo-url-wrap" style="<?php echo $isOriginalUploaded ? 'display:none;' : ''; ?>">
                        <label for="bio_logo_original_url">URL Logo Original (PNG)</label>
                        <input type="text" class="bio-logo-url-input" id="bio_logo_original_url" name="bio_logo_original_url" value="<?php echo htmlspecialchars($bioLogo['original_url'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="/logo-ukmi-original.png">
                    </div>
                    <label for="bio_logo_original_file" style="margin-top:6px; font-size:12px; display:block;">Atau upload file PNG/JPG/WEBP (maks. 5 MB)</label>
                    <input type="file" class="bio-logo-file-input" id="bio_logo_original_file" name="bio_logo_original_file" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" style="margin-top:4px;">
                </div>
                <div style="grid-column:1 / -1;">
                    <label for="bio_logo_makna">Makna Logo (satu poin per baris)</label>
                    <textarea id="bio_logo_makna" name="bio_logo_makna" rows="5"><?php echo htmlspecialchars(implode("\n", $bioLogo['makna']), ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
            </div>
        </details>

        <details style="border:1px solid rgba(148,163,184,0.2); border-radius:12px; padding:12px;">
            <summary style="cursor:pointer; font-weight:600;">D. Struktur Kepengurusan (<?php echo count($bioPengurus); ?> baris)</summary>
            <div id="bio-pengurus-list" style="margin-top:12px;" class="stack-sm">
                <?php foreach ($bioPengurus as $row): ?>
                    <div class="bio-row-item" style="display:grid; grid-template-columns:1fr 1.2fr 1fr auto; gap:8px; align-items:center;">
                        <input type="text" name="pengurus_jabatan[]" value="<?php echo htmlspecialchars($row['jabatan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Jabatan">
                        <input type="text" name="pengurus_nama[]" value="<?php echo htmlspecialchars($row['nama'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Nama lengkap">
                        <input type="text" name="pengurus_prodi[]" value="<?php echo htmlspecialchars($row['prodi_angkatan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Prodi / Angkatan">
                        <input type="hidden" name="pengurus_foto[]" value="<?php echo htmlspecialchars($row['foto'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="button" class="btn-secondary bio-remove-row" style="width:auto;" aria-label="Hapus baris">Hapus</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn-secondary" id="bio-add-pengurus" style="width:auto; margin-top:10px;">+ Tambah Pengurus</button>
        </details>

        <details style="border:1px solid rgba(148,163,184,0.2); border-radius:12px; padding:12px;">
            <summary style="cursor:pointer; font-weight:600;">E1. Program Kerja &amp; Kegiatan Rutin (<?php echo count($bioKegiatan); ?> kegiatan)</summary>
            <div id="bio-kegiatan-list" style="margin-top:12px;" class="stack-sm">
                <?php foreach ($bioKegiatan as $k): ?>
                    <div class="bio-row-item" style="border:1px solid rgba(148,163,184,0.16); border-radius:10px; padding:10px;">
                        <div style="display:grid; grid-template-columns:1.5fr 1fr auto; gap:8px; margin-bottom:8px; align-items:center;">
                            <input type="text" name="kegiatan_nama[]" value="<?php echo htmlspecialchars($k['nama'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Nama kegiatan">
                            <input type="text" name="kegiatan_waktu[]" value="<?php echo htmlspecialchars($k['waktu'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Waktu pelaksanaan">
                            <button type="button" class="btn-secondary bio-remove-row" style="width:auto;">Hapus</button>
                        </div>
                        <textarea name="kegiatan_deskripsi[]" rows="2" placeholder="Deskripsi singkat"><?php echo htmlspecialchars($k['deskripsi'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn-secondary" id="bio-add-kegiatan" style="width:auto; margin-top:10px;">+ Tambah Kegiatan</button>
        </details>

        <details style="border:1px solid rgba(148,163,184,0.2); border-radius:12px; padding:12px;">
            <summary style="cursor:pointer; font-weight:600;">E2. Dokumentasi Kegiatan (<?php echo count($bioDok); ?> item)</summary>
            <div id="bio-dok-list" style="margin-top:12px;" class="stack-sm">
                <?php foreach ($bioDok as $d): ?>
                    <div class="bio-row-item" style="display:grid; grid-template-columns:1.1fr 0.9fr 1.6fr auto; gap:8px; align-items:center;">
                        <input type="text" name="dok_nama[]" value="<?php echo htmlspecialchars($d['nama'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Nama kegiatan">
                        <input type="text" name="dok_tanggal[]" value="<?php echo htmlspecialchars($d['tanggal'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Tanggal">
                        <input type="url" name="dok_url[]" value="<?php echo htmlspecialchars($d['url'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="https://drive.google.com/...">
                        <button type="button" class="btn-secondary bio-remove-row" style="width:auto;">Hapus</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn-secondary" id="bio-add-dok" style="width:auto; margin-top:10px;">+ Tambah Dokumentasi</button>
        </details>

        <details style="border:1px solid rgba(148,163,184,0.2); border-radius:12px; padding:12px;">
            <summary style="cursor:pointer; font-weight:600;">F. Kontak &amp; Media Sosial</summary>
            <div style="margin-top:12px; display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:10px;">
                <div>
                    <label for="bio_email">Email UKM</label>
                    <input type="email" id="bio_email" name="bio_email" value="<?php echo htmlspecialchars($bioKontak['email'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="bio_instagram">Instagram URL</label>
                    <input type="url" id="bio_instagram" name="bio_instagram" value="<?php echo htmlspecialchars($bioKontak['instagram'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="bio_tiktok">TikTok URL</label>
                    <input type="url" id="bio_tiktok" name="bio_tiktok" value="<?php echo htmlspecialchars($bioKontak['tiktok'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="bio_kontak_lainnya">Lainnya (opsional)</label>
                    <input type="text" id="bio_kontak_lainnya" name="bio_kontak_lainnya" value="<?php echo htmlspecialchars($bioKontak['lainnya'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>
        </details>

        <div class="inline-actions" style="justify-content:flex-end; margin-top:8px;">
            <button type="submit" style="width:auto;">Simpan Biodata UKM</button>
        </div>
    </form>
</div>
<script>
(() => {
    const root = document.getElementById('biodata-ukm');
    if (!root) return;
    root.addEventListener('click', (e) => {
        const rm = e.target.closest('.bio-remove-row');
        if (rm) {
            const row = rm.closest('.bio-row-item');
            if (row) row.remove();
        }
    });
    const addPengurus = document.getElementById('bio-add-pengurus');
    if (addPengurus) {
        addPengurus.addEventListener('click', () => {
            const list = document.getElementById('bio-pengurus-list');
            const div = document.createElement('div');
            div.className = 'bio-row-item';
            div.style.cssText = 'display:grid; grid-template-columns:1fr 1.2fr 1fr auto; gap:8px; align-items:center;';
            div.innerHTML = '<input type="text" name="pengurus_jabatan[]" placeholder="Jabatan">' +
                '<input type="text" name="pengurus_nama[]" placeholder="Nama lengkap">' +
                '<input type="text" name="pengurus_prodi[]" placeholder="Prodi / Angkatan">' +
                '<input type="hidden" name="pengurus_foto[]" value="-">' +
                '<button type="button" class="btn-secondary bio-remove-row" style="width:auto;">Hapus</button>';
            list.appendChild(div);
        });
    }
    const addKegiatan = document.getElementById('bio-add-kegiatan');
    if (addKegiatan) {
        addKegiatan.addEventListener('click', () => {
            const list = document.getElementById('bio-kegiatan-list');
            const div = document.createElement('div');
            div.className = 'bio-row-item';
            div.style.cssText = 'border:1px solid rgba(148,163,184,0.16); border-radius:10px; padding:10px;';
            div.innerHTML = '<div style="display:grid; grid-template-columns:1.5fr 1fr auto; gap:8px; margin-bottom:8px; align-items:center;">' +
                '<input type="text" name="kegiatan_nama[]" placeholder="Nama kegiatan">' +
                '<input type="text" name="kegiatan_waktu[]" placeholder="Waktu pelaksanaan">' +
                '<button type="button" class="btn-secondary bio-remove-row" style="width:auto;">Hapus</button></div>' +
                '<textarea name="kegiatan_deskripsi[]" rows="2" placeholder="Deskripsi singkat"></textarea>';
            list.appendChild(div);
        });
    }
    const addDok = document.getElementById('bio-add-dok');
    if (addDok) {
        addDok.addEventListener('click', () => {
            const list = document.getElementById('bio-dok-list');
            const div = document.createElement('div');
            div.className = 'bio-row-item';
            div.style.cssText = 'display:grid; grid-template-columns:1.1fr 0.9fr 1.6fr auto; gap:8px; align-items:center;';
            div.innerHTML = '<input type="text" name="dok_nama[]" placeholder="Nama kegiatan">' +
                '<input type="text" name="dok_tanggal[]" placeholder="Tanggal">' +
                '<input type="url" name="dok_url[]" placeholder="https://drive.google.com/...">' +
                '<button type="button" class="btn-secondary bio-remove-row" style="width:auto;">Hapus</button>';
            list.appendChild(div);
        });
    }
    root.querySelectorAll('.bio-logo-field').forEach((field) => {
        const fileInput = field.querySelector('.bio-logo-file-input');
        const urlWrap = field.querySelector('.bio-logo-url-wrap');
        const urlInput = field.querySelector('.bio-logo-url-input');
        const uploadedBox = field.querySelector('.bio-logo-uploaded-box');
        const statusText = field.querySelector('.bio-logo-status-text');
        const previewImg = field.querySelector('.bio-logo-preview');
        const removeBtn = field.querySelector('.bio-logo-remove-upload');
        if (!fileInput || !urlWrap || !urlInput || !uploadedBox || !removeBtn) return;

        fileInput.addEventListener('change', () => {
            const file = fileInput.files && fileInput.files[0];
            if (!file) return;
            urlWrap.style.display = 'none';
            uploadedBox.style.display = '';
            if (statusText) {
                statusText.textContent = 'File dipilih: ' + file.name + ' (akan disimpan ke Telegram Storage)';
            }
            if (previewImg && typeof URL !== 'undefined' && URL.createObjectURL) {
                previewImg.src = URL.createObjectURL(file);
            }
        });

        removeBtn.addEventListener('click', () => {
            if (fileInput.files && fileInput.files.length > 0) {
                fileInput.value = '';
                if (field.dataset.savedUploaded === '1') {
                    const prevSrc = field.dataset.savedSrc || '';
                    if (previewImg && prevSrc) previewImg.src = prevSrc;
                    if (statusText) statusText.textContent = 'Menggunakan file upload (Telegram Storage)';
                    return;
                }
                urlInput.value = '';
                if (previewImg) {
                    previewImg.removeAttribute('src');
                }
                uploadedBox.style.display = 'none';
                urlWrap.style.display = '';
                urlInput.focus();
                return;
            }
            if (field.dataset.savedUploaded === '1') {
                const delForm = document.getElementById('bio-delete-logo-form');
                const delSlot = document.getElementById('bio-delete-logo-slot');
                if (!delForm || !delSlot) return;
                const doSubmit = () => {
                    delSlot.value = field.dataset.logoSlot || '';
                    delForm.submit();
                };
                if (window.UkmiModal && typeof window.UkmiModal.confirm === 'function') {
                    Promise.resolve(window.UkmiModal.confirm({
                        title: 'Hapus File Upload Logo',
                        message: 'File logo akan dihapus dari Telegram Storage dan dikembalikan ke aset bawaan. Lanjutkan?',
                        confirmText: 'Hapus',
                        cancelText: 'Batal',
                    })).then((ok) => {
                        if (ok) doSubmit();
                    });
                } else {
                    doSubmit();
                }
                return;
            }
            fileInput.value = '';
            urlInput.value = '';
            if (previewImg) {
                previewImg.removeAttribute('src');
            }
            uploadedBox.style.display = 'none';
            urlWrap.style.display = '';
            urlInput.focus();
        });
    });
})();
</script>
<form method="post" id="bio-delete-logo-form" style="display:none;">
    <?php echo ukmi_csrf_field(); ?>
    <input type="hidden" name="delete_biodata_logo" id="bio-delete-logo-slot" value="">
</form>
