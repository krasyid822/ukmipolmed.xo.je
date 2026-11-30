<?php
/**
 * master/edit-mentor.php — Subhalaman Ubah Biodata Mentor
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Mentoring\Academic;
use Mentoring\AdminAuth;
use Mentoring\MasterData;
use Mentoring\MasterDataException;
use Mentoring\MasterSchema;
use Mentoring\Biometric;

AdminAuth::guard();

$basePath = mentoring_base_path(__DIR__);
$appBase = mentoring_base_path(dirname(__DIR__));
$mentorId = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));

$master = MasterData::loadAll();
$index = null;
foreach ($master['mentors'] ?? [] as $i => $mentor) {
    if (($mentor['id'] ?? '') === $mentorId) {
        $index = $i;
        break;
    }
}

if ($index === null) {
    header('Location: ' . $basePath . '?error=notfound#tab-mentors', true, 303);
    exit;
}

$mentor = $master['mentors'][$index];
$lockedGender = AdminAuth::allowedGender();
if (!AdminAuth::canAccessGender($mentor['gender'] ?? '')) {
    header('Location: ' . $basePath . '?error=notfound#tab-mentors', true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!AdminAuth::verifyCsrfToken()) {
        http_response_code(403);
        die('Token CSRF tidak valid atau sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
    $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
    $nomorWa = trim($_POST['nomor_whatsapp'] ?? '');

    if ($namaLengkap === '' || $nomorWa === '') {
        header('Location: ' . $basePath . 'edit-mentor?id=' . urlencode($mentorId) . '&error=wajib', true, 303);
        exit;
    }

    $result = MasterData::transaction(static function (array $master) use ($mentorId, $namaLengkap, $nomorWa, $lockedGender): array {
        $index = null;
        foreach ($master['mentors'] ?? [] as $i => $mentor) {
            if (($mentor['id'] ?? '') === $mentorId) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            throw new MasterDataException('Mentor tidak ditemukan atau sudah dihapus.', 'notfound');
        }

        $mentor = $master['mentors'][$index];
        if (!AdminAuth::canAccessGender($mentor['gender'] ?? '')) {
            throw new MasterDataException('Anda tidak memiliki akses ke data mentor ini.', 'notfound');
        }
        $mentor['nama_lengkap'] = $namaLengkap;
        $mentor['nomor_whatsapp'] = $nomorWa;
        $mentor['gender'] = $lockedGender ?? trim($_POST['gender'] ?? 'Laki-laki');
        $mentor['tempat_lahir'] = MasterSchema::normalizeName((string)($_POST['tempat_lahir'] ?? ''));
        $mentor['tanggal_lahir'] = trim($_POST['tanggal_lahir'] ?? '');
        $mentor['status_kesibukan'] = trim($_POST['status_kesibukan'] ?? 'Kuliah');
        $mentor['detail_kesibukan'] = array_merge($mentor['detail_kesibukan'] ?? [], [
            'instansi_perusahaan' => trim($_POST['instansi_perusahaan'] ?? ''),
            'profesi_jabatan' => trim($_POST['profesi_jabatan'] ?? ''),
            'jadwal_kerja' => trim($_POST['jadwal_kerja'] ?? ''),
            'nim' => trim($_POST['nim'] ?? ''),
            'kelas' => Academic::normalizeClass($_POST['kelas'] ?? ''),
            'jadwal_kuliah' => trim($_POST['jadwal_kuliah_mentor'] ?? ''),
        ]);
        $mentor['alamat_sekarang'] = MasterSchema::normalizeName((string)($_POST['alamat_sekarang'] ?? ''));
        $mentor['alamat_orang_tua'] = MasterSchema::normalizeName((string)($_POST['alamat_orang_tua'] ?? ''));
        $mentor['amanah_organisasi'] = trim($_POST['amanah_organisasi'] ?? 'Tidak Ada');
        $mentor['status'] = trim($_POST['status'] ?? 'Aktif');

        $master['mentors'][$index] = $mentor;
        return $master;
    }, 'edit-mentor');

    if (!$result['ok']) {
        mentoring_redirect_master_error($basePath . 'edit-mentor?id=' . urlencode($mentorId), $result);
    }

    // Atur mentee perwakilan per tim (maksimal 1 per tim, boleh kosong untuk membatalkan)
    $delegateByTeam = $_POST['delegate_by_team'] ?? [];
    if (is_array($delegateByTeam)) {
        Biometric::setTeamDelegates($mentorId, $delegateByTeam);
    }

    header('Location: ' . $basePath . '?msg=mentor_updated#tab-mentors', true, 303);
    exit;
}

$errorKey = $_GET['error'] ?? '';
$formError = mentoring_form_error();
$detail = is_array($mentor['detail_kesibukan'] ?? null) ? $mentor['detail_kesibukan'] : [];
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);

// Daftar tim yang dikelola mentor ini dan pengelompokan mentee per tim
$teamsOfMentor = [];
foreach ($master['teams'] ?? [] as $t) {
    if ((string)($t['mentor_id'] ?? '') === $mentorId) {
        $teamsOfMentor[] = $t;
    }
}

$menteesByTeam = [];
$currentDelegatesByTeam = [];
foreach ($master['mentees'] ?? [] as $m) {
    if ((string)($m['mentor_id'] ?? '') !== $mentorId) {
        continue;
    }
    $tid = (string)($m['tim_id'] ?? '');
    if ($tid === '') {
        continue;
    }
    $menteesByTeam[$tid][] = [
        'id' => (string)($m['id'] ?? ''),
        'nama_lengkap' => (string)($m['nama_lengkap'] ?? ''),
        'nim' => (string)($m['nim'] ?? '-'),
    ];
    if (!empty($m['delegate_for'] ?? '') && !isset($currentDelegatesByTeam[$tid])) {
        $currentDelegatesByTeam[$tid] = (string)($m['id'] ?? '');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ubah Mentor — Kelola Data Master Mentoring</title>
    <link rel="icon" type="image/jpeg" href="../public/assets/img/favicon.jpeg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/style.css">
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container master-subpage" style="max-width: 960px;">
    <header class="page-header">
        <div>
            <h1 class="page-title">Ubah Data Mentor</h1>
            <p class="page-subtitle">Perbarui biodata mentor pendamping mentoring</p>
        </div>
        <div class="subpage-back">
            <a href="<?= $h($basePath) ?>#tab-mentors">&larr; Kembali ke Data Master</a>
        </div>
    </header>

    <?php if ($errorKey === 'wajib'): ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
            Nama lengkap dan Nomor WhatsApp wajib diisi.
        </div>
    <?php elseif ($formError !== ''): ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
            <?= htmlspecialchars($formError) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <form method="POST" enctype="multipart/form-data">
            <?= AdminAuth::csrfField() ?>
            <input type="hidden" name="id" value="<?= $h($mentorId) ?>">
            <div class="master-form-split">
            <div class="master-form-col">
            <div class="form-grid">
                <div class="form-group">
                    <label>Nama Lengkap &amp; Gelar: <span style="color:#f87171">*</span></label>
                    <input type="text" name="nama_lengkap" class="form-control" required value="<?= $h($mentor['nama_lengkap'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Nomor WhatsApp: <span style="color:#f87171">*</span></label>
                    <input type="text" name="nomor_whatsapp" class="form-control" required value="<?= $h($mentor['nomor_whatsapp'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Gender:</label>
                    <?php if ($lockedGender !== null): ?>
                        <input type="hidden" name="gender" value="<?= $h($lockedGender) ?>">
                        <input type="text" class="form-control" value="<?= $h($lockedGender) ?>" readonly>
                    <?php else: ?>
                        <select name="gender" class="form-control">
                            <?php foreach (['Laki-laki', 'Perempuan'] as $gender): ?>
                                <option value="<?= $h($gender) ?>" <?= ($mentor['gender'] ?? '') === $gender ? 'selected' : '' ?>><?= $h($gender) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Tempat Lahir:</label>
                    <input type="text" name="tempat_lahir" class="form-control" value="<?= $h($mentor['tempat_lahir'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Tanggal Lahir:</label>
                    <input type="date" name="tanggal_lahir" class="form-control" value="<?= $h($mentor['tanggal_lahir'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Status Kesibukan:</label>
                    <select name="status_kesibukan" class="form-control" id="mentor-status-kesibukan" onchange="toggleDetailKesibukan()">
                        <?php foreach (['Kuliah', 'Bekerja', 'Kuliah & Bekerja'] as $kesibukan): ?>
                            <option value="<?= $h($kesibukan) ?>" <?= ($mentor['status_kesibukan'] ?? '') === $kesibukan ? 'selected' : '' ?>><?= $h($kesibukan) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Status Keanggotaan:</label>
                    <select name="status" class="form-control">
                        <?php foreach (['Aktif', 'Peringatan', 'Tidak Aktif'] as $status): ?>
                            <option value="<?= $h($status) ?>" <?= ($mentor['status'] ?? 'Aktif') === $status ? 'selected' : '' ?>><?= $h($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-section-label">Mentee Perwakilan (Penginput Laporan)</div>
            <div class="form-grid">
                <?php if ($teamsOfMentor === []): ?>
                    <div class="form-group col-span-2">
                        <div class="photo-hint">
                            Mentor ini belum mengelola tim mentoring mana pun. Tambahkan atau tugaskan tim terlebih dahulu untuk mengatur mentee perwakilan.
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($teamsOfMentor as $t): ?>
                        <?php $tid = (string)($t['id'] ?? ''); ?>
                        <input type="hidden" name="delegate_by_team[<?= $h($tid) ?>]" value="<?= $h($currentDelegatesByTeam[$tid] ?? '') ?>" data-delegate-team="<?= $h($tid) ?>">
                    <?php endforeach; ?>
                    <div class="form-group col-span-2">
                        <label>Pilih Tim yang Dikelola:</label>
                        <select id="delegate-team-select" class="form-control">
                            <option value="">-- Pilih Tim --</option>
                            <?php foreach ($teamsOfMentor as $t): ?>
                                <?php
                                $tid = (string)($t['id'] ?? '');
                                $curId = $currentDelegatesByTeam[$tid] ?? '';
                                $curName = '';
                                if ($curId !== '') {
                                    foreach ($menteesByTeam[$tid] ?? [] as $mt) {
                                        if ($mt['id'] === $curId) {
                                            $curName = $mt['nama_lengkap'];
                                            break;
                                        }
                                    }
                                }
                                $statusText = $curName !== '' ? ('Perwakilan: ' . $curName) : 'Belum ada perwakilan';
                                ?>
                                <option value="<?= $h($tid) ?>" data-team-name="<?= $h($t['nama_tim'] ?? '') ?>">
                                    <?= $h($t['nama_tim'] ?? '') ?> • <?= $h($statusText) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group col-span-2" id="delegate-mentee-container" style="display: none;">
                        <label>Mentee yang diizinkan menginput laporan atas nama mentor:</label>
                        <select id="delegate-mentee-select" class="form-control">
                            <option value="">-- Tidak ada perwakilan --</option>
                        </select>
                        <div class="photo-hint">
                            Mentee yang dipilih akan menerima link pendaftaran biometrik sekali pakai
                            (dibuat lewat halaman Pengaturan → Atur Ulang Biometrik) untuk menyiapkan data
                            biometrik pribadinya. Maksimal satu mentee perwakilan untuk setiap tim yang dikelola mentor.
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            </div>
            <div class="master-form-col">
            <div id="detail-kuliah">
                <div class="form-section-label">Detail Perkuliahan</div>
                <div class="form-grid cols-3">
                    <div class="form-group">
                        <label>NIM:</label>
                        <input type="text" name="nim" class="form-control" value="<?= $h($detail['nim'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Kelas:</label>
                        <input type="text" name="kelas" class="form-control" value="<?= $h(Academic::normalizeClass($detail['kelas'] ?? '')) ?>" placeholder="TRPL-A">
                        <?php $semesterAkademik = Academic::semesterFromNim($detail['nim'] ?? ''); $stambukAkademik = Academic::entryYearFromNim($detail['nim'] ?? ''); ?>
                        <div class="photo-hint">
                            <?php if ($semesterAkademik !== null): ?>
                                Semester saat ini: <b><?= $h($semesterAkademik) ?></b> (stambuk <?= $h($stambukAkademik) ?>).
                            <?php else: ?>
                                Cukup program studi + kelas, contoh <b>TRPL-A</b>. Semester dihitung otomatis dari dua digit awal NIM.
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Jadwal Kuliah:</label>
                        <select name="jadwal_kuliah_mentor" class="form-control">
                            <?php foreach (['Pagi', 'Sore', 'Tidak Menentu'] as $jadwal): ?>
                                <option value="<?= $h($jadwal) ?>" <?= (($detail['jadwal_kuliah'] ?? '') ?: 'Tidak Menentu') === $jadwal ? 'selected' : '' ?>><?= $h($jadwal) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

            </div>

            <div id="detail-bekerja">
                <div class="form-section-label">Detail Pekerjaan</div>
                <div class="form-grid cols-3">
                    <div class="form-group">
                        <label>Instansi / Perusahaan:</label>
                        <input type="text" name="instansi_perusahaan" class="form-control" value="<?= $h($detail['instansi_perusahaan'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Profesi / Jabatan:</label>
                        <input type="text" name="profesi_jabatan" class="form-control" value="<?= $h($detail['profesi_jabatan'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Jadwal Kerja:</label>
                        <input type="text" name="jadwal_kerja" class="form-control" value="<?= $h($detail['jadwal_kerja'] ?? '') ?>">
                    </div>
                </div>

            </div>

            <div class="form-section-label">Domisili &amp; Organisasi</div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Alamat Sekarang:</label>
                    <input type="text" name="alamat_sekarang" class="form-control" value="<?= $h($mentor['alamat_sekarang'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Alamat Orang Tua:</label>
                    <input type="text" name="alamat_orang_tua" class="form-control" value="<?= $h($mentor['alamat_orang_tua'] ?? '') ?>">
                </div>
                <div class="form-group col-span-2">
                    <label>Amanah Organisasi:</label>
                    <input type="text" name="amanah_organisasi" class="form-control" value="<?= $h($mentor['amanah_organisasi'] ?? '') ?>">
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" class="submit-btn">Simpan Perubahan</button>
                <a href="<?= $h($basePath) ?>#tab-mentors" class="btn-cancel">Batal</a>
            </div>

            </div>
            </div>
        </form>
    </div>
</div>

<script>
function getColContentHeight(col, actions) {
    let height = 0;
    const colTop = col.getBoundingClientRect().top;
    for (const child of col.children) {
        if (child === actions || child.style.display === 'none') continue;
        const rect = child.getBoundingClientRect();
        const bottom = rect.bottom - colTop;
        if (bottom > height) height = bottom;
    }
    return height;
}

function relocateFormActions() {
    const split = document.querySelector('.master-form-split');
    const actions = split ? split.querySelector('.form-actions') : null;
    if (!split || !actions) return;
    const cols = split.querySelectorAll('.master-form-col');
    if (cols.length < 2) return;
    const [leftCol, rightCol] = cols;

    if (window.innerWidth < 1024) {
        if (actions.parentElement !== rightCol) rightCol.appendChild(actions);
        return;
    }

    const leftHeight = getColContentHeight(leftCol, actions);
    const rightHeight = getColContentHeight(rightCol, actions);

    if (rightHeight > leftHeight) {
        if (actions.parentElement !== leftCol) leftCol.appendChild(actions);
    } else {
        if (actions.parentElement !== rightCol) rightCol.appendChild(actions);
    }
}

function toggleDetailKesibukan() {
    const val = document.getElementById('mentor-status-kesibukan').value;
    document.getElementById('detail-kuliah').style.display =
        (val === 'Kuliah' || val === 'Kuliah & Bekerja') ? '' : 'none';
    document.getElementById('detail-bekerja').style.display =
        (val === 'Bekerja' || val === 'Kuliah & Bekerja') ? '' : 'none';
    relocateFormActions();
}

document.addEventListener('DOMContentLoaded', () => {
    toggleDetailKesibukan();
    const selectCtrls = new Map();
    document.querySelectorAll('select.form-control').forEach(el => {
        if (typeof initSearchableSelect === 'function') {
            selectCtrls.set(el, initSearchableSelect(el));
        }
    });

    const menteesByTeam = <?= json_encode($menteesByTeam, JSON_UNESCAPED_UNICODE) ?>;
    const delegateTeamSelect = document.getElementById('delegate-team-select');
    const delegateMenteeContainer = document.getElementById('delegate-mentee-container');
    const delegateMenteeSelect = document.getElementById('delegate-mentee-select');

    if (delegateTeamSelect && delegateMenteeContainer && delegateMenteeSelect) {
        const teamCtrl = selectCtrls.get(delegateTeamSelect);
        const menteeCtrl = selectCtrls.get(delegateMenteeSelect);

        delegateTeamSelect.addEventListener('change', () => {
            const teamId = delegateTeamSelect.value;
            if (!teamId) {
                delegateMenteeContainer.style.display = 'none';
                relocateFormActions();
                return;
            }

            const hiddenInput = document.querySelector(`input[data-delegate-team="${CSS.escape(teamId)}"]`);
            const currentMenteeId = hiddenInput ? hiddenInput.value : '';
            const teamMentees = Array.isArray(menteesByTeam[teamId]) ? menteesByTeam[teamId] : [];

            delegateMenteeSelect.replaceChildren();
            const emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = '-- Tidak ada perwakilan --';
            delegateMenteeSelect.appendChild(emptyOpt);

            teamMentees.forEach(m => {
                const opt = document.createElement('option');
                opt.value = m.id;
                opt.textContent = `${m.nama_lengkap} (${m.nim || '-'})`;
                if (m.id === currentMenteeId) {
                    opt.selected = true;
                }
                delegateMenteeSelect.appendChild(opt);
            });

            delegateMenteeSelect.value = currentMenteeId;
            if (menteeCtrl && typeof menteeCtrl.update === 'function') {
                menteeCtrl.update();
            }

            delegateMenteeContainer.style.display = '';
            relocateFormActions();
        });

        delegateMenteeSelect.addEventListener('change', () => {
            const teamId = delegateTeamSelect.value;
            if (!teamId) return;

            const menteeId = delegateMenteeSelect.value;
            const hiddenInput = document.querySelector(`input[data-delegate-team="${CSS.escape(teamId)}"]`);
            if (hiddenInput) {
                hiddenInput.value = menteeId;
            }

            const teamOpt = delegateTeamSelect.options[delegateTeamSelect.selectedIndex];
            if (teamOpt) {
                const teamName = teamOpt.dataset.teamName || teamOpt.textContent.split(' • ')[0];
                const teamMentees = Array.isArray(menteesByTeam[teamId]) ? menteesByTeam[teamId] : [];
                const chosen = teamMentees.find(m => m.id === menteeId);
                const statusText = chosen ? `Perwakilan: ${chosen.nama_lengkap}` : 'Belum ada perwakilan';
                teamOpt.textContent = `${teamName} • ${statusText}`;
                if (teamCtrl && typeof teamCtrl.update === 'function') {
                    teamCtrl.update();
                }
            }
        });
    }

    relocateFormActions();
    window.addEventListener('resize', relocateFormActions);
    const toTitleCase = (val) => val.toLowerCase().replace(/(^|[\s\-'.,\/()])(\S)/g, (_, sep, ch) => sep + ch.toUpperCase());
    ['tempat_lahir', 'alamat_sekarang', 'alamat_orang_tua'].forEach((name) => {
        const el = document.querySelector(`input[name="${name}"]`);
        if (!el) return;
        el.addEventListener('input', () => {
            const start = el.selectionStart;
            const end = el.selectionEnd;
            const formatted = toTitleCase(el.value);
            if (el.value !== formatted) {
                el.value = formatted;
                if (start !== null && end !== null) el.setSelectionRange(start, end);
            }
        });
        el.addEventListener('blur', () => {
            el.value = toTitleCase(el.value).replace(/\s+/g, ' ').trim();
        });
    });
});
</script>
<script src="<?= $h($appBase) ?>public/assets/js/searchable-select.js"></script>
</body>
</html>
