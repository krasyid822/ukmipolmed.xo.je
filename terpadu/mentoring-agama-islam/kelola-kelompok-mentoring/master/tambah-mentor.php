<?php
/**
 * master/tambah-mentor.php — Subhalaman Tambah Mentor Baru
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

$basePath = mentoring_base_path(__DIR__);
$appBase = mentoring_base_path(dirname(__DIR__));

use Mentoring\Academic;
use Mentoring\AdminAuth;
use Mentoring\MasterData;
use Mentoring\MasterSchema;
use Mentoring\ProfilePhoto;

AdminAuth::guard();
$lockedGender = AdminAuth::allowedGender();

$masterAll = AdminAuth::filterMasterData(MasterData::loadAll());
$linkedMenteeIds = [];
foreach ($masterAll['mentors'] ?? [] as $mRow) {
    $smid = trim((string)($mRow['source_mentee_id'] ?? ''));
    if ($smid !== '') {
        $linkedMenteeIds[$smid] = true;
    }
}
$teamNameMap = [];
foreach ($masterAll['teams'] ?? [] as $tRow) {
    $teamNameMap[(string)($tRow['id'] ?? '')] = (string)($tRow['nama_tim'] ?? '');
}
$availableMentees = [];
foreach ($masterAll['mentees'] ?? [] as $meRow) {
    $meid = (string)($meRow['id'] ?? '');
    if ($meid === '' || isset($linkedMenteeIds[$meid])) {
        continue;
    }
    $meCopy = $meRow;
    $meCopy['team_name'] = $teamNameMap[(string)($meRow['tim_id'] ?? '')] ?? '';
    $meCopy['foto_profil_url'] = ProfilePhoto::urlFor($meRow['foto_profil'] ?? null);
    $availableMentees[] = $meCopy;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Data Master lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary']],
        ]);
    }
    $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
    $nomorWa = trim($_POST['nomor_whatsapp'] ?? '');
    $genderInput = $lockedGender ?? trim($_POST['gender'] ?? 'Laki-laki');

    $validationError = MasterSchema::validatePersonInput([
        'nama_lengkap' => $namaLengkap,
        'nomor_whatsapp' => $nomorWa,
        'gender' => $genderInput,
        'tempat_lahir' => $_POST['tempat_lahir'] ?? '',
        'tanggal_lahir' => $_POST['tanggal_lahir'] ?? '',
        'nim' => $_POST['nim'] ?? '',
        'kelas' => $_POST['kelas'] ?? '',
        'jadwal_kuliah' => $_POST['jadwal_kuliah_mentor'] ?? 'Tidak Menentu',
        'status_kesibukan' => $_POST['status_kesibukan'] ?? 'Kuliah',
        'alamat_sekarang' => $_POST['alamat_sekarang'] ?? '',
        'alamat_orang_tua' => $_POST['alamat_orang_tua'] ?? '',
    ], true);
    if ($validationError !== null) {
        header('Location: ' . $basePath . 'tambah-mentor?error=validasi&pesan=' . rawurlencode($validationError), true, 303);
        exit;
    }
    $nomorWa = MasterSchema::normalizePhone($nomorWa);

    $newId = 'mtr-' . substr(bin2hex(random_bytes(3)), 0, 6);

    $fotoPath = null;
    if (!empty($_FILES['foto_profil']['name'])) {
        try {
            $fotoPath = ProfilePhoto::storeUpload('mentor', $newId, $_FILES['foto_profil']);
        } catch (\Throwable $e) {
            header('Location: ' . $basePath . 'tambah-mentor?error=foto', true, 303);
            exit;
        }
    }

    $sourceMenteeId = trim((string)($_POST['source_mentee_id'] ?? ''));

    $result = MasterData::transaction(static function (array $master) use ($newId, $fotoPath, $namaLengkap, $nomorWa, $genderInput, $sourceMenteeId): array {
        $resolvedFotoPath = $fotoPath;
        if ($sourceMenteeId !== '') {
            $srcMentee = null;
            foreach ($master['mentees'] ?? [] as $meRow) {
                if ((string)($meRow['id'] ?? '') === $sourceMenteeId) {
                    $srcMentee = $meRow;
                    break;
                }
            }
            if ($srcMentee === null || !AdminAuth::canAccessRecord($master, 'mentee', $srcMentee)) {
                throw new MasterDataException('Mentee sumber tidak ditemukan atau tidak dapat diakses.', 'notfound');
            }
            foreach ($master['mentors'] ?? [] as $mRow) {
                if (trim((string)($mRow['source_mentee_id'] ?? '')) === $sourceMenteeId) {
                    throw new MasterDataException('Mentee ini sudah terdaftar sebagai mentor.', 'duplikat');
                }
            }
            if ($resolvedFotoPath === null && !empty($srcMentee['foto_profil'])) {
                $resolvedFotoPath = (string)$srcMentee['foto_profil'];
            }
        }

        $newMentorRecord = [
            'id' => $newId,
            'foto_profil' => $resolvedFotoPath,
            'nama_lengkap' => $namaLengkap,
            'gender' => $genderInput,
            'tempat_lahir' => MasterSchema::normalizeName((string)($_POST['tempat_lahir'] ?? '')),
            'tanggal_lahir' => trim($_POST['tanggal_lahir'] ?? ''),
            'nomor_whatsapp' => $nomorWa,
            'status_kesibukan' => trim($_POST['status_kesibukan'] ?? 'Kuliah'),
            'detail_kesibukan' => [
                'instansi_perusahaan' => trim($_POST['instansi_perusahaan'] ?? ''),
                'profesi_jabatan' => trim($_POST['profesi_jabatan'] ?? ''),
                'jadwal_kerja' => trim($_POST['jadwal_kerja'] ?? ''),
                'nim' => trim($_POST['nim'] ?? ''),
                'kelas' => Academic::normalizeClass($_POST['kelas'] ?? ''),
                'jadwal_kuliah' => trim($_POST['jadwal_kuliah_mentor'] ?? 'Tidak Menentu') ?: 'Tidak Menentu',
            ],
            'alamat_sekarang' => MasterSchema::normalizeName((string)($_POST['alamat_sekarang'] ?? '')),
            'alamat_orang_tua' => MasterSchema::normalizeName((string)($_POST['alamat_orang_tua'] ?? '')),
            'amanah_organisasi' => trim($_POST['amanah_organisasi'] ?? 'Tidak Ada'),
            'status' => 'Tidak Membina',
        ];
        if ($sourceMenteeId !== '') {
            $newMentorRecord['source_mentee_id'] = $sourceMenteeId;
        }
        $master['mentors'][] = $newMentorRecord;
        $newMentor = $master['mentors'][array_key_last($master['mentors'])];
        $conflict = MasterSchema::checkConflict($master, 'mentor', $newMentor, $newId);
        if ($conflict !== null) {
            throw new MasterDataException($conflict, 'duplikat');
        }

        return $master;
    }, 'tambah-mentor');

    if (!$result['ok']) {
        mentoring_redirect_master_error($basePath . 'tambah-mentor', $result);
    }

    header('Location: ' . $basePath . '?msg=mentor_added#tab-mentors', true, 303);
    exit;
}

$errorWajib = ($_GET['error'] ?? '') === 'wajib';
$errorFoto = ($_GET['error'] ?? '') === 'foto';
$formError = mentoring_form_error();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Mentor — Kelola Data Master Mentoring</title>
    <link rel="icon" type="image/jpeg" href="../public/assets/img/favicon.jpeg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBase) ?>public/assets/css/style.css">
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container master-subpage" style="max-width: 960px;">
    <header class="page-header">
        <div>
            <h1 class="page-title">Tambah Mentor Baru</h1>
            <p class="page-subtitle">Lengkapi biodata mentor pendamping mentoring</p>
        </div>
        <div class="subpage-back">
            <a href="<?= htmlspecialchars($basePath) ?>">&larr; Kembali ke Data Master</a>
        </div>
    </header>

    <?php if ($errorWajib): ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
            Nama lengkap dan Nomor WhatsApp wajib diisi.
        </div>
    <?php endif; ?>

    <?php if ($errorFoto): ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
            Foto gagal diproses. Gunakan foto selfie (JPG/PNG/WEBP) maksimal 8 MB.
        </div>
    <?php endif; ?>

    <?php if (!$errorWajib && !$errorFoto && $formError !== ''): ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
            <?= htmlspecialchars($formError) ?>
        </div>
    <?php endif; ?>

    <div id="draftRestoreBanner" style="display:none; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.35); color: #6ee7b7; padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; font-size: 0.85rem; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
        <span>Progres pengisian terakhir Anda dipulihkan otomatis.</span>
        <button type="button" id="btnResetDraft" style="background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.45); color: #fca5a5; padding: 5px 11px; border-radius: 7px; font-size: 0.78rem; font-weight: 600; cursor: pointer; font-family: inherit;">Reset Isian</button>
    </div>

    <div class="card">
        <form method="POST" enctype="multipart/form-data">
            <?= AdminAuth::csrfField() ?>
            <input type="hidden" name="source_mentee_id" id="source_mentee_id" value="">

            <div style="background: rgba(56, 189, 248, 0.08); border: 1px solid rgba(56, 189, 248, 0.3); border-radius: 10px; padding: 12px 14px; margin-bottom: 18px;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:8px;">
                    <label for="mentee-source-select" style="font-weight:700; color:#7dd3fc; font-size:0.9rem; margin:0;">Ambil Data dari Mentee (Opsional)</label>
                    <button type="button" id="btn-clear-mentee-source" style="display:none; background:rgba(239,68,68,0.14); border:1px solid rgba(239,68,68,0.35); color:#fca5a5; padding:4px 10px; border-radius:6px; font-size:0.78rem; cursor:pointer;">Batal / Input Manual</button>
                </div>
                <select id="mentee-source-select" class="form-control">
                    <option value="">-- Pilih Mentee untuk Dijadikan Mentor --</option>
                    <?php foreach ($availableMentees as $meItem): ?>
                        <?php
                        $meLabel = (string)($meItem['nama_lengkap'] ?? '');
                        if (!empty($meItem['nim'])) $meLabel .= ' — ' . $meItem['nim'];
                        if (!empty($meItem['team_name'])) $meLabel .= ' — ' . $meItem['team_name'];
                        ?>
                        <option value="<?= htmlspecialchars((string)$meItem['id']) ?>"><?= htmlspecialchars($meLabel) ?></option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size:0.78rem; color:var(--text-muted); margin-top:6px;">
                    Data biodata &amp; foto profil mentee akan terisi otomatis dan ditautkan agar tidak memicu peringatan duplikasi.
                </div>
            </div>

            <div class="master-form-split">
            <div class="master-form-col">
            <div class="form-section-label">Foto Profil</div>
            <div class="form-group">
                <label>Foto Selfie Mentor:</label>
                <div class="photo-upload-box">
                    <div class="photo-preview" id="mentor-photo-preview"></div>
                    <div class="photo-fields">
                        <input type="file" name="foto_profil" accept="image/*" capture="user"
                               class="form-control" data-profile-photo
                               data-allow-clipboard="true"
                               data-preview="mentor-photo-preview" data-info="mentor-photo-info">
                        <div class="photo-hint" id="mentor-photo-info">
                            Wajib berupa <b>foto selfie</b> yang memperlihatkan wajah dengan jelas
                            (tanpa masker/kacamata gelap). Maks. 8 MB — otomatis dipotong persegi
                            dan dikompres di perangkat Anda.
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label>Nama Lengkap &amp; Gelar: <span style="color:#f87171">*</span></label>
                    <input type="text" name="nama_lengkap" class="form-control" required minlength="2" maxlength="120" placeholder="Ahmad Fauzi, S.Kom.">
                </div>
                <div class="form-group">
                    <label>Nomor WhatsApp: <span style="color:#f87171">*</span></label>
                    <input type="tel" name="nomor_whatsapp" class="form-control" required inputmode="numeric" pattern="(\+?62|0)8[0-9\s\-]{7,15}" title="Gunakan nomor WhatsApp Indonesia yang valid, mis. 6281234567890 atau 081234567890" placeholder="6281234567890">
                </div>
                <div class="form-group">
                    <label>Gender:</label>
                    <?php if ($lockedGender !== null): ?>
                        <input type="hidden" name="gender" value="<?= htmlspecialchars($lockedGender) ?>">
                        <input type="text" class="form-control" value="<?= htmlspecialchars($lockedGender) ?>" readonly>
                    <?php else: ?>
                        <select name="gender" class="form-control">
                            <option value="Laki-laki">Laki-laki</option>
                            <option value="Perempuan">Perempuan</option>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Tempat Lahir:</label>
                    <input type="text" name="tempat_lahir" class="form-control" minlength="2" maxlength="80" placeholder="Medan">
                </div>
                <div class="form-group">
                    <label>Tanggal Lahir:</label>
                    <input type="date" name="tanggal_lahir" class="form-control" min="1940-01-01" max="<?= date('Y-m-d', strtotime('-10 years')) ?>">
                </div>
                <div class="form-group">
                    <label>Status Kesibukan:</label>
                    <select name="status_kesibukan" class="form-control" id="mentor-status-kesibukan" onchange="toggleDetailKesibukan()">
                        <option value="Kuliah">Kuliah</option>
                        <option value="Bekerja">Bekerja</option>
                        <option value="Kuliah & Bekerja">Kuliah &amp; Bekerja</option>
                    </select>
                </div>
            </div>
            </div>
            <div class="master-form-col">
            <!-- Detail Kuliah (tampil saat Kuliah / Kuliah & Bekerja) -->
            <div id="detail-kuliah">
                <div class="form-section-label">Detail Perkuliahan</div>
                <div class="form-grid cols-3">
                    <div class="form-group">
                        <label>NIM:</label>
                        <input type="text" name="nim" class="form-control" inputmode="numeric" pattern="\d{6,15}" title="NIM harus berupa angka 6–15 digit" placeholder="2305181010">
                    </div>
                    <div class="form-group">
                        <label>Kelas:</label>
                        <input type="text" name="kelas" class="form-control" pattern="[A-Za-z]{2,10}([\s\-]?[0-9]*[A-Za-z][A-Za-z0-9]*)?" title="Contoh: TRPL-A atau MI-B" placeholder="TRPL-A">
                        <div class="photo-hint">Cukup program studi + kelas, contoh <b>TRPL-A</b>. Semester dihitung otomatis dari dua digit awal NIM.</div>
                    </div>
                    <div class="form-group">
                        <label>Jadwal Kuliah:</label>
                        <select name="jadwal_kuliah_mentor" class="form-control">
                            <option value="Pagi">Pagi</option>
                            <option value="Sore">Sore</option>
                            <option value="Tidak Menentu" selected>Tidak Menentu</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Detail Bekerja (tampil saat Bekerja / Kuliah & Bekerja) -->
            <div id="detail-bekerja" style="display:none;">
                <div class="form-section-label">Detail Pekerjaan</div>
                <div class="form-grid cols-3">
                    <div class="form-group">
                        <label>Instansi / Perusahaan:</label>
                        <input type="text" name="instansi_perusahaan" class="form-control" placeholder="PT. Contoh">
                    </div>
                    <div class="form-group">
                        <label>Profesi / Jabatan:</label>
                        <input type="text" name="profesi_jabatan" class="form-control" placeholder="Staff IT">
                    </div>
                    <div class="form-group">
                        <label>Jadwal Kerja:</label>
                        <input type="text" name="jadwal_kerja" class="form-control" placeholder="Senin–Jumat, 08.00–17.00">
                    </div>
                </div>
            </div>

            <div class="form-section-label">Domisili &amp; Organisasi</div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Alamat Sekarang:</label>
                    <input type="text" name="alamat_sekarang" class="form-control" minlength="4" maxlength="250" placeholder="Jl. Medan, No. 1">
                </div>
                <div class="form-group">
                    <label>Alamat Orang Tua:</label>
                    <input type="text" name="alamat_orang_tua" class="form-control" minlength="4" maxlength="250" placeholder="Jl. Kampung, No. 2">
                </div>
                <div class="form-group col-span-2">
                    <label>Amanah Organisasi:</label>
                    <input type="text" name="amanah_organisasi" class="form-control" placeholder="Staff Kaderisasi / Tidak Ada">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="submit-btn">Simpan Mentor</button>
                <a href="<?= htmlspecialchars($basePath) ?>" class="btn-cancel">Batal</a>
            </div>
            </div>
            </div>
        </form>
    </div>
</div>

<script src="<?= htmlspecialchars($appBase) ?>public/assets/js/master-form-utils.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    toggleDetailKesibukan();
    document.querySelectorAll('select.form-control').forEach(el => {
        if (typeof initSearchableSelect === 'function') initSearchableSelect(el);
    });
    if (typeof initTitleCaseInputs === 'function') initTitleCaseInputs();
});
</script>
<script src="<?= htmlspecialchars($appBase) ?>public/assets/js/searchable-select.js"></script>
<script src="<?= htmlspecialchars($appBase) ?>public/assets/js/profile-photo.js"></script>
<script src="<?= htmlspecialchars($appBase) ?>public/assets/js/master-draft.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof initMasterFormDraft === 'function') {
        initMasterFormDraft({
            key: 'mai_master_draft_mentor_v1',
            photoPreviewId: 'mentor-photo-preview',
            photoInfoId: 'mentor-photo-info'
        });
    }

    const availableMentees = <?= json_encode($availableMentees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const menteeMap = {};
    availableMentees.forEach(m => { menteeMap[m.id] = m; });

    const sourceSelect = document.getElementById('mentee-source-select');
    const sourceIdInput = document.getElementById('source_mentee_id');
    const clearBtn = document.getElementById('btn-clear-mentee-source');

    function setField(name, val) {
        const el = document.querySelector('[name="' + name + '"]');
        if (!el) return;
        el.value = val || '';
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (sourceSelect) {
        sourceSelect.addEventListener('change', () => {
            const id = sourceSelect.value;
            if (!id || !menteeMap[id]) {
                sourceIdInput.value = '';
                if (clearBtn) clearBtn.style.display = 'none';
                return;
            }
            const m = menteeMap[id];
            sourceIdInput.value = id;
            if (clearBtn) clearBtn.style.display = 'inline-block';

            setField('nama_lengkap', m.nama_lengkap || '');
            setField('gender', m.gender || 'Laki-laki');
            setField('tempat_lahir', m.tempat_lahir || '');
            setField('tanggal_lahir', m.tanggal_lahir || '');
            setField('nomor_whatsapp', m.nomor_whatsapp || '');
            setField('status_kesibukan', 'Kuliah');
            if (typeof toggleDetailKesibukan === 'function') toggleDetailKesibukan();
            setField('nim', m.nim || '');
            setField('kelas', m.kelas || '');
            setField('jadwal_kuliah_mentor', m.jadwal_kuliah || 'Tidak Menentu');
            setField('alamat_sekarang', m.alamat_sekarang || '');
            setField('alamat_orang_tua', m.alamat_orang_tua || '');
            setField('amanah_organisasi', m.amanah_organisasi || 'Tidak Ada');

            const preview = document.getElementById('mentor-photo-preview');
            const info = document.getElementById('mentor-photo-info');
            if (preview && m.foto_profil_url) {
                preview.innerHTML = '<img src="' + m.foto_profil_url + '" alt="Foto Mentee" style="width:100%;height:100%;object-fit:cover;">';
                if (info) {
                    info.innerHTML = 'Foto profil mentee akan digunakan ulang secara otomatis (unggah foto baru di atas jika ingin mengganti).';
                }
            }
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            sourceIdInput.value = '';
            if (sourceSelect) {
                sourceSelect.value = '';
                sourceSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            clearBtn.style.display = 'none';
        });
    }

    if (new URLSearchParams(window.location.search).get('from') === 'mentee' && sourceSelect) {
        sourceSelect.focus();
    }
});
</script>
</body>
</html>
