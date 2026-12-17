<?php
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && isset($_POST['save_shortcut_cards'])) {
		if (!empty($_POST['unified_order']) && is_array($_POST['unified_order'])) {
			$agList = !empty($config['agendas']) && is_array($config['agendas']) ? array_values($config['agendas']) : (is_array($agendas ?? null) ? array_values($agendas) : []);
			$scList = !empty($config['shortcut_cards']) && is_array($config['shortcut_cards']) ? array_values($config['shortcut_cards']) : (is_array($shortcutCards ?? null) ? array_values($shortcutCards) : []);
			$agCount = count($agList);
			$reorderedSlides = [];
			foreach ($_POST['unified_order'] as $token) {
				$token = (string) $token;
				if (strpos($token, 'agenda:') === 0) {
					$i = (int) substr($token, 7);
					if (isset($agList[$i])) {
						$ag = $agList[$i];
						$slides = [[
							'tag' => (string) ($ag['tag'] ?? ''),
							'title' => (string) ($ag['title'] ?? ''),
							'detail' => (string) ($ag['detail'] ?? ''),
						]];
						if (!empty($ag['slide2']) && is_array($ag['slide2'])) {
							$slides[] = [
								'tag' => (string) ($ag['slide2']['tag'] ?? ''),
								'title' => (string) ($ag['slide2']['title'] ?? ''),
								'detail' => (string) ($ag['slide2']['detail'] ?? ''),
							];
						}
						$reorderedSlides[] = ['slides' => $slides, 'extra' => $ag];
					}
				} elseif (strpos($token, 'shortcut:') === 0) {
					$i = (int) substr($token, 9);
					if (isset($scList[$i])) {
						$reorderedSlides[] = ['slides' => array_slice((array) ($scList[$i]['slides'] ?? []), 0, 2), 'extra' => []];
					}
				} elseif (strpos($token, 'restore:') === 0) {
					$rIdx = (int) substr($token, 8);
					$archList = is_array($config['agenda_archive'] ?? null) ? $config['agenda_archive'] : [];
					if (isset($archList[$rIdx])) {
						$rItem = $archList[$rIdx];
						$rSlides = [[
							'tag' => trim((string) ($rItem['tag'] ?? '')),
							'title' => trim((string) ($rItem['title'] ?? '')),
							'detail' => trim((string) ($rItem['detail'] ?? '')),
						]];
						if (!empty($rItem['slide2']) && is_array($rItem['slide2'])) {
							$rSlides[] = [
								'tag' => trim((string) ($rItem['slide2']['tag'] ?? '')),
								'title' => trim((string) ($rItem['slide2']['title'] ?? '')),
								'detail' => trim((string) ($rItem['slide2']['detail'] ?? '')),
							];
						}
						$reorderedSlides[] = ['slides' => $rSlides, 'extra' => []];
						$restoredArchIndices[] = $rIdx;
					}
				}
			}
			$newAgList = [];
			$newScList = [];
			foreach ($reorderedSlides as $pos => $entry) {
				if ($pos < $agCount) {
					$s1 = $entry['slides'][0] ?? ['tag' => '', 'title' => '', 'detail' => ''];
					$agItem = is_array($entry['extra']) ? $entry['extra'] : [];
					$agItem['tag'] = (string) ($s1['tag'] ?? '');
					$agItem['title'] = (string) ($s1['title'] ?? '');
					$agItem['detail'] = (string) ($s1['detail'] ?? '');
					if (!empty($entry['slides'][1]) && is_array($entry['slides'][1])) {
						$agItem['slide2'] = $entry['slides'][1];
					} else {
						unset($agItem['slide2']);
					}
					$newAgList[] = $agItem;
				} else {
					$newScList[] = ['slides' => $entry['slides']];
				}
			}
			if (!empty($_POST['archive_unified_tokens']) && is_array($_POST['archive_unified_tokens'])) {
				$archList = is_array($config['agenda_archive'] ?? null) ? $config['agenda_archive'] : [];
				foreach ($_POST['archive_unified_tokens'] as $aTok) {
					$aTok = (string) $aTok;
					if (strpos($aTok, 'agenda:') === 0) {
						$ai = (int) substr($aTok, 7);
						if (isset($agList[$ai])) {
							$aItem = $agList[$ai];
							$aItem['archived_at'] = date('c');
							array_unshift($archList, $aItem);
						}
					} elseif (strpos($aTok, 'shortcut:') === 0) {
						$si = (int) substr($aTok, 9);
						if (isset($scList[$si])) {
							$sSlides = array_slice((array) ($scList[$si]['slides'] ?? []), 0, 2);
							$fs = $sSlides[0] ?? [];
							$aItem = [
								'tag' => trim((string) ($fs['tag'] ?? '')),
								'title' => trim((string) ($fs['title'] ?? '')),
								'detail' => trim((string) ($fs['detail'] ?? '')),
								'archived_at' => date('c'),
							];
							if (!empty($sSlides[1]) && is_array($sSlides[1])) {
								$aItem['slide2'] = $sSlides[1];
							}
							array_unshift($archList, $aItem);
						}
					}
				}
				$config['agenda_archive'] = array_slice($archList, 0, 50);
				$agendaArchive = $config['agenda_archive'];
			}
			$config['agendas'] = $newAgList;
			if (!empty($newAgList[0])) {
				$config['agenda'] = $newAgList[0];
			}
			if (!empty($restoredArchIndices)) {
				$archList = is_array($config['agenda_archive'] ?? null) ? $config['agenda_archive'] : [];
				$uniqRestored = array_unique(array_map('intval', $restoredArchIndices));
				rsort($uniqRestored);
				foreach ($uniqRestored as $rIdx) {
					unset($archList[$rIdx]);
				}
				$config['agenda_archive'] = array_values($archList);
				$agendaArchive = $config['agenda_archive'];
			}
			$config['shortcut_cards'] = $newScList;
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal menyimpan urutan kartu slide.';
			} else {
				$agendas = $newAgList;
				$primaryAgenda = $newAgList[0] ?? ($primaryAgenda ?? []);
				$shortcutCards = $newScList;
				$message = 'Urutan kartu slide disimpan.';
				appendLog($config, $configPath, 'shortcut-cards-updated', $maxLogs, $archiveLimitDays);
			}
			return;
		}
		$rawCards = (array) ($_POST['shortcut_cards'] ?? []);
		$newCards = [];
		$cardLimit = 8;
		$slideLimit = 2;
		foreach ($rawCards as $card) {
			if (!is_array($card)) continue;
			$slides = [];
			foreach ((array) ($card['slides'] ?? []) as $slide) {
				if (!is_array($slide)) continue;
				$tag = trim((string) ($slide['tag'] ?? ''));
				$title = trim((string) ($slide['title'] ?? ''));
				$detail = trim((string) ($slide['detail'] ?? ''));
				if ($tag === '' && $title === '' && $detail === '') continue;
				$slides[] = [
					'tag' => $tag,
					'title' => $title,
					'detail' => $detail,
				];
				if (count($slides) >= $slideLimit) break;
			}
			if (empty($slides)) continue;
			$newCards[] = ['slides' => $slides];
			if (count($newCards) >= $cardLimit) break;
		}

		$config['shortcut_cards'] = $newCards;
		$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
			$error = 'Gagal menyimpan kartu Baca ini.';
		} else {
			$shortcutCards = $newCards;
			$message = 'Kartu Baca ini diperbarui.';
			appendLog($config, $configPath, 'shortcut-cards-updated', $maxLogs, $archiveLimitDays);
		}
	}

	if ($loggedIn && isset($_POST['archive_shortcut_idx'])) {
		$sIdx = (int) $_POST['archive_shortcut_idx'];
		$cardsList = !empty($config['shortcut_cards']) && is_array($config['shortcut_cards']) ? array_values($config['shortcut_cards']) : (is_array($shortcutCards ?? null) ? array_values($shortcutCards) : []);
		if (isset($cardsList[$sIdx])) {
			$targetCard = $cardsList[$sIdx];
			$firstSlide = is_array($targetCard['slides'][0] ?? null) ? $targetCard['slides'][0] : [];
			$archiveItem = [
				'tag' => trim((string) ($firstSlide['tag'] ?? '')),
				'title' => trim((string) ($firstSlide['title'] ?? '')),
				'detail' => trim((string) ($firstSlide['detail'] ?? '')),
				'archived_at' => date('c'),
			];
			$archiveList = is_array($config['agenda_archive'] ?? null) ? $config['agenda_archive'] : [];
			array_unshift($archiveList, $archiveItem);
			$archiveList = array_slice($archiveList, 0, 50);
			array_splice($cardsList, $sIdx, 1);
			$config['shortcut_cards'] = array_values($cardsList);
			$config['agenda_archive'] = $archiveList;
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal mengarsipkan kartu slide.';
			} else {
				$shortcutCards = $config['shortcut_cards'];
				$message = 'Kartu slide diarsipkan.';
				appendLog($config, $configPath, 'shortcut-card-archived', $maxLogs, $archiveLimitDays);
			}
		}
	}

	if ($loggedIn && isset($_POST['add_shortcut_card'])) {
		$cardsList = !empty($config['shortcut_cards']) && is_array($config['shortcut_cards']) ? array_values($config['shortcut_cards']) : (is_array($shortcutCards ?? null) ? array_values($shortcutCards) : []);
		if (count($cardsList) >= 8) {
			$error = 'Maksimal 8 kartu slide.';
		} else {
			$slides = [];
			for ($sNum = 1; $sNum <= 2; $sNum++) {
				$sTag = trim((string) ($_POST['new_slide' . $sNum . '_tag'] ?? ''));
				$sTitle = trim((string) ($_POST['new_slide' . $sNum . '_title'] ?? ''));
				$sDetail = trim((string) ($_POST['new_slide' . $sNum . '_detail'] ?? ''));
				if ($sTag !== '' || $sTitle !== '' || $sDetail !== '') {
					$slides[] = ['tag' => $sTag, 'title' => $sTitle, 'detail' => $sDetail];
				}
			}
			if (empty($slides)) {
				$error = 'Minimal satu slide wajib diisi.';
			} else {
				$cardsList[] = ['slides' => $slides];
				$config['shortcut_cards'] = $cardsList;
				$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
				if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
					$error = 'Gagal menambah kartu slide.';
				} else {
					$shortcutCards = $cardsList;
					$message = 'Kartu slide baru ditambahkan.';
					appendLog($config, $configPath, 'shortcut-cards-updated', $maxLogs, $archiveLimitDays);
				}
			}
		}
	}

	if ($loggedIn && isset($_POST['edit_shortcut_card_idx'])) {
		$eIdx = (int) $_POST['edit_shortcut_card_idx'];
		$cardsList = !empty($config['shortcut_cards']) && is_array($config['shortcut_cards']) ? array_values($config['shortcut_cards']) : (is_array($shortcutCards ?? null) ? array_values($shortcutCards) : []);
		if (isset($cardsList[$eIdx])) {
			$slides = [];
			for ($sNum = 1; $sNum <= 2; $sNum++) {
				$sTag = trim((string) ($_POST['edit_slide' . $sNum . '_tag'] ?? ''));
				$sTitle = trim((string) ($_POST['edit_slide' . $sNum . '_title'] ?? ''));
				$sDetail = trim((string) ($_POST['edit_slide' . $sNum . '_detail'] ?? ''));
				if ($sTag !== '' || $sTitle !== '' || $sDetail !== '') {
					$slides[] = ['tag' => $sTag, 'title' => $sTitle, 'detail' => $sDetail];
				}
			}
			if (empty($slides)) {
				$error = 'Minimal satu slide wajib diisi.';
			} else {
				$cardsList[$eIdx] = ['slides' => $slides];
				$config['shortcut_cards'] = array_values($cardsList);
				$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
				if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
					$error = 'Gagal memperbarui kartu slide.';
				} else {
					$shortcutCards = $config['shortcut_cards'];
					$message = 'Kartu slide diperbarui.';
					appendLog($config, $configPath, 'shortcut-cards-updated', $maxLogs, $archiveLimitDays);
				}
			}
		}
	}

	if ($loggedIn && isset($_POST['delete_shortcut_idx'])) {
		$dIdx = (int) $_POST['delete_shortcut_idx'];
		$cardsList = !empty($config['shortcut_cards']) && is_array($config['shortcut_cards']) ? array_values($config['shortcut_cards']) : (is_array($shortcutCards ?? null) ? array_values($shortcutCards) : []);
		if (isset($cardsList[$dIdx])) {
			array_splice($cardsList, $dIdx, 1);
			$config['shortcut_cards'] = array_values($cardsList);
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal menghapus kartu slide.';
			} else {
				$shortcutCards = $config['shortcut_cards'];
				$message = 'Kartu slide dihapus.';
				appendLog($config, $configPath, 'shortcut-cards-updated', $maxLogs, $archiveLimitDays);
			}
		}
	}

	if ($loggedIn && isset($_POST['move_shortcut_idx'], $_POST['move_dir'])) {
		$mIdx = (int) $_POST['move_shortcut_idx'];
		$dir = $_POST['move_dir'] === 'up' ? -1 : 1;
		$cardsList = !empty($config['shortcut_cards']) && is_array($config['shortcut_cards']) ? array_values($config['shortcut_cards']) : (is_array($shortcutCards ?? null) ? array_values($shortcutCards) : []);
		$target = $mIdx + $dir;
		if (isset($cardsList[$mIdx], $cardsList[$target])) {
			$tmp = $cardsList[$mIdx];
			$cardsList[$mIdx] = $cardsList[$target];
			$cardsList[$target] = $tmp;
			$config['shortcut_cards'] = array_values($cardsList);
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal mengubah urutan kartu slide.';
			} else {
				$shortcutCards = $config['shortcut_cards'];
				$message = 'Urutan kartu slide diperbarui.';
				appendLog($config, $configPath, 'shortcut-cards-updated', $maxLogs, $archiveLimitDays);
			}
		}
	}
	if ($loggedIn && isset($_POST['move_unified_card_idx'], $_POST['move_dir'])) {
		$from = (int) $_POST['move_unified_card_idx'];
		$dir = $_POST['move_dir'] === 'up' ? -1 : 1;
		$to = $from + $dir;
		$agList = !empty($config['agendas']) && is_array($config['agendas']) ? array_values($config['agendas']) : (is_array($agendas ?? null) ? array_values($agendas) : []);
		$scList = !empty($config['shortcut_cards']) && is_array($config['shortcut_cards']) ? array_values($config['shortcut_cards']) : (is_array($shortcutCards ?? null) ? array_values($shortcutCards) : []);
		$agCount = count($agList);
		$total = $agCount + count($scList);
		if ($from >= 0 && $from < $total && $to >= 0 && $to < $total) {
			if ($from < $agCount && $to < $agCount) {
				$tmp = $agList[$from];
				$agList[$from] = $agList[$to];
				$agList[$to] = $tmp;
			} elseif ($from >= $agCount && $to >= $agCount) {
				$sf = $from - $agCount;
				$st = $to - $agCount;
				$tmp = $scList[$sf];
				$scList[$sf] = $scList[$st];
				$scList[$st] = $tmp;
			} else {
				$agPos = min($from, $to);
				$scPos = max($from, $to) - $agCount;
				$agItem = $agList[$agPos];
				$scItem = $scList[$scPos];

				$agSlides = [[
					'tag' => (string) ($agItem['tag'] ?? ''),
					'title' => (string) ($agItem['title'] ?? ''),
					'detail' => (string) ($agItem['detail'] ?? ''),
				]];
				if (!empty($agItem['slide2']) && is_array($agItem['slide2'])) {
					$agSlides[] = [
						'tag' => (string) ($agItem['slide2']['tag'] ?? ''),
						'title' => (string) ($agItem['slide2']['title'] ?? ''),
						'detail' => (string) ($agItem['slide2']['detail'] ?? ''),
					];
				}

				$scSlides = array_slice((array) ($scItem['slides'] ?? []), 0, 2);
				$s1 = $scSlides[0] ?? ['tag' => '', 'title' => '', 'detail' => ''];
				$newAg = [
					'tag' => (string) ($s1['tag'] ?? ''),
					'title' => (string) ($s1['title'] ?? ''),
					'detail' => (string) ($s1['detail'] ?? ''),
				];
				if (!empty($scSlides[1]) && is_array($scSlides[1])) {
					$newAg['slide2'] = [
						'tag' => (string) ($scSlides[1]['tag'] ?? ''),
						'title' => (string) ($scSlides[1]['title'] ?? ''),
						'detail' => (string) ($scSlides[1]['detail'] ?? ''),
					];
				}

				$agList[$agPos] = $newAg;
				$scList[$scPos] = ['slides' => $agSlides];
			}

			$config['agendas'] = $agList;
			if (!empty($agList[0])) {
				$config['agenda'] = $agList[0];
			}
			$config['shortcut_cards'] = $scList;
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal mengubah urutan kartu.';
			} else {
				$agendas = $agList;
				$primaryAgenda = $agList[0] ?? ($primaryAgenda ?? []);
				$shortcutCards = $scList;
				$message = 'Urutan kartu diperbarui.';
				appendLog($config, $configPath, 'shortcut-cards-updated', $maxLogs, $archiveLimitDays);
			}
		}
	}
	return;
}
?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Kartu "Baca ini.."</h2>
		<span class="cred-badge cred-badge--accent"><?php echo count($agendas ?? []) + count($shortcutCards); ?> Kartu</span>
	</div>
	<p class="muted-text" style="margin:0 0 10px;">Semua kartu di section "Baca ini.." pada beranda dikelola di sini. Setiap kartu bisa berisi beberapa slide yang berganti otomatis dengan animasi membalik.</p>
	<div class="admin-box" style="margin-top:10px;">
		<h3 style="margin:0 0 8px; font-size:15px;">Kartu slide</h3>
		<p class="muted-text" style="margin:0 0 10px;">Tambahkan kartu sebanyak yang dibutuhkan (maksimal 8 kartu, 2 slide per kartu).</p>
	<form method="post" id="shortcut-cards-form"><?php echo ukmi_csrf_field(); ?>
		<div class="cred-toolbar">
			<input type="search" id="shortcut_cards_search" placeholder="Cari tag, judul, atau detail slide..." aria-label="Cari kartu Baca ini">
			<label class="cred-per-page" for="shortcut_cards_per_page">
				<span>Tampilkan</span>
				<select id="shortcut_cards_per_page">
					<option value="5">5</option>
					<option value="10" selected>10</option>
					<option value="25">25</option>
					<option value="50">50</option>
				</select>
				<span>baris</span>
			</label>
		</div>
		<div class="cred-table-wrap">
			<table class="cred-table" id="shortcut_cards_table" style="min-width:780px;">
				<thead>
					<tr>
						<th style="width:90px;">Kartu</th>
						<th style="min-width:480px;">Daftar Slide (maks 2)</th>
						<th style="width:120px;">Aksi</th>
					</tr>
				</thead>
				<tbody id="shortcut-card-list">
					<?php $totalUnified = count($agendas ?? []) + count($shortcutCards); ?>
					<?php foreach (($agendas ?? []) as $agIdx => $agItem):
						$agTitle = (string) ($agItem['title'] ?? '-');
						$agTag = (string) ($agItem['tag'] ?? '-');
						$agDetail = (string) ($agItem['detail'] ?? '-');
						$agSearch = strtolower(trim('agenda ' . $agTitle . ' ' . $agTag . ' ' . $agDetail . ($agIdx === 0 ? ' utama' : '')));
						$unifiedIdx = $agIdx;
					?>
					<tr class="agenda-merged-row cred-data-row" data-search="<?php echo htmlspecialchars($agSearch, ENT_QUOTES, 'UTF-8'); ?>">
						<td>
							<input type="hidden" name="unified_order[]" value="agenda:<?php echo (int) $agIdx; ?>">
							<strong class="cred-row-num" style="font-size:13px; color: var(--muted);"><?php echo $agIdx + 1; ?></strong>
						</td>
						<td>
							<?php
							$agS2 = is_array($agItem['slide2'] ?? null) ? $agItem['slide2'] : null;
							$hasAgS2 = $agS2 !== null && (trim((string) ($agS2['tag'] ?? '')) !== '' || trim((string) ($agS2['title'] ?? '')) !== '' || trim((string) ($agS2['detail'] ?? '')) !== '');
							?>
							<?php if ($hasAgS2): ?>
							<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap:10px;">
								<div style="border:1px dashed var(--stroke); padding:8px 10px; border-radius:8px;">
									<span class="cred-badge cred-badge--muted" style="margin-bottom:4px;">Slide 1</span>
									<div style="font-weight:600; font-size:13px;"><?php echo htmlspecialchars($agTitle, ENT_QUOTES, 'UTF-8'); ?></div>
									<?php if ($agTag !== '' && $agTag !== '-'): ?><div class="muted-text" style="font-size:11.5px;"><?php echo htmlspecialchars($agTag, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
									<?php if ($agDetail !== '' && $agDetail !== '-'): ?><div class="muted-text" style="font-size:12px; margin-top:3px;"><?php echo htmlspecialchars($agDetail, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
								</div>
								<div style="border:1px dashed var(--stroke); padding:8px 10px; border-radius:8px;">
									<span class="cred-badge cred-badge--muted" style="margin-bottom:4px;">Slide 2</span>
									<div style="font-weight:600; font-size:13px;"><?php echo htmlspecialchars(($agS2['title'] ?? '') !== '' ? $agS2['title'] : '-', ENT_QUOTES, 'UTF-8'); ?></div>
									<?php if (($agS2['tag'] ?? '') !== ''): ?><div class="muted-text" style="font-size:11.5px;"><?php echo htmlspecialchars($agS2['tag'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
									<?php if (($agS2['detail'] ?? '') !== ''): ?><div class="muted-text" style="font-size:12px; margin-top:3px;"><?php echo htmlspecialchars($agS2['detail'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
								</div>
							</div>
							<?php else: ?>
								<div style="font-weight:600; font-size:13px;"><?php echo htmlspecialchars($agTitle, ENT_QUOTES, 'UTF-8'); ?></div>
								<div class="muted-text" style="font-size:11.5px;"><?php echo htmlspecialchars($agTag, ENT_QUOTES, 'UTF-8'); ?></div>
								<div class="muted-text" style="font-size:12px; margin-top:3px;"><?php echo htmlspecialchars($agDetail, ENT_QUOTES, 'UTF-8'); ?></div>
							<?php endif; ?>
						</td>
						<td>
							<div class="cred-actions">
								<button type="button" class="btn-secondary" onclick="window.ukmiAgendaAction && window.ukmiAgendaAction('edit_idx', <?php echo (int) $agIdx; ?>)">Edit</button>
								<button type="button" class="btn-secondary cred-stage-archive-btn" data-token="agenda:<?php echo (int) $agIdx; ?>">Arsipkan</button>
								<button type="button" class="btn-secondary move-unified-up" title="Naikkan urutan" <?php echo $unifiedIdx === 0 ? 'disabled' : ''; ?>>&uarr;</button>
								<button type="button" class="btn-secondary move-unified-down" title="Turunkan urutan" <?php echo ($unifiedIdx === $totalUnified - 1) ? 'disabled' : ''; ?>>&darr;</button>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
					<?php foreach ($shortcutCards as $cardIdx => $shortcutCard):
						$unifiedIdx = count($agendas ?? []) + $cardIdx;
						$slidesArr = array_slice((array) ($shortcutCard['slides'] ?? []), 0, 2);
						$s1 = $slidesArr[0] ?? ['tag' => '', 'title' => '', 'detail' => ''];
						$s2 = $slidesArr[1] ?? ['tag' => '', 'title' => '', 'detail' => ''];
						$scSearchParts = [];
						foreach ($slidesArr as $sl) {
							$scSearchParts[] = ($sl['tag'] ?? '') . ' ' . ($sl['title'] ?? '') . ' ' . ($sl['detail'] ?? '');
						}
						$scSearch = strtolower(trim(implode(' ', $scSearchParts)));
					?>
					<tr class="shortcut-card-item cred-data-row" data-search="<?php echo htmlspecialchars($scSearch, ENT_QUOTES, 'UTF-8'); ?>">
						<td>
							<input type="hidden" name="unified_order[]" value="shortcut:<?php echo (int) $cardIdx; ?>">
							<strong class="shortcut-card-index cred-row-num" style="font-size:13px; color: var(--muted);"><?php echo $unifiedIdx + 1; ?></strong>
						</td>
						<td>
							<?php if (count($slidesArr) > 1): ?>
							<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap:10px;">
								<?php foreach ($slidesArr as $slideIdx => $slide): ?>
								<div style="border:1px dashed var(--stroke); padding:8px 10px; border-radius:8px;">
									<span class="cred-badge cred-badge--muted" style="margin-bottom:4px;">Slide <?php echo $slideIdx + 1; ?></span>
									<div style="font-weight:600; font-size:13px;"><?php echo htmlspecialchars(($slide['title'] ?? '') !== '' ? $slide['title'] : '-', ENT_QUOTES, 'UTF-8'); ?></div>
									<?php if (($slide['tag'] ?? '') !== ''): ?>
										<div class="muted-text" style="font-size:11.5px;"><?php echo htmlspecialchars($slide['tag'], ENT_QUOTES, 'UTF-8'); ?></div>
									<?php endif; ?>
									<?php if (($slide['detail'] ?? '') !== ''): ?>
										<div class="muted-text" style="font-size:12px; margin-top:3px;"><?php echo htmlspecialchars($slide['detail'], ENT_QUOTES, 'UTF-8'); ?></div>
									<?php endif; ?>
								</div>
								<?php endforeach; ?>
							</div>
							<?php else: $slide = $s1; ?>
								<div style="font-weight:600; font-size:13px;"><?php echo htmlspecialchars(($slide['title'] ?? '') !== '' ? $slide['title'] : '-', ENT_QUOTES, 'UTF-8'); ?></div>
								<?php if (($slide['tag'] ?? '') !== ''): ?>
									<div class="muted-text" style="font-size:11.5px;"><?php echo htmlspecialchars($slide['tag'], ENT_QUOTES, 'UTF-8'); ?></div>
								<?php endif; ?>
								<?php if (($slide['detail'] ?? '') !== ''): ?>
									<div class="muted-text" style="font-size:12px; margin-top:3px;"><?php echo htmlspecialchars($slide['detail'], ENT_QUOTES, 'UTF-8'); ?></div>
								<?php endif; ?>
							<?php endif; ?>
						</td>
						<td>
							<div class="cred-actions">
								<button
									type="button"
									class="btn-secondary cred-edit-shortcut-btn"
									data-idx="<?php echo (int) $cardIdx; ?>"
									data-s1-tag="<?php echo htmlspecialchars((string) ($s1['tag'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
									data-s1-title="<?php echo htmlspecialchars((string) ($s1['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
									data-s1-detail="<?php echo htmlspecialchars((string) ($s1['detail'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
									data-s2-tag="<?php echo htmlspecialchars((string) ($s2['tag'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
									data-s2-title="<?php echo htmlspecialchars((string) ($s2['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
									data-s2-detail="<?php echo htmlspecialchars((string) ($s2['detail'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
								>Edit</button>
								<button type="button" class="btn-secondary cred-stage-archive-btn" data-token="shortcut:<?php echo (int) $cardIdx; ?>">Arsipkan</button>
								<button type="button" class="btn-secondary move-unified-up" title="Naikkan urutan" <?php echo $unifiedIdx === 0 ? 'disabled' : ''; ?>>&uarr;</button>
								<button type="button" class="btn-secondary move-unified-down" title="Turunkan urutan" <?php echo ($unifiedIdx === $totalUnified - 1) ? 'disabled' : ''; ?>>&darr;</button>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
					<tr id="shortcut_cards_empty" style="display:none;">
						<td colspan="3" class="muted-text" style="text-align:center; padding:16px;">Tidak ada kartu yang cocok dengan pencarian.</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div id="shortcut_cards_pagination" class="cred-pagination">
			<span class="muted-text" id="shortcut_cards_page_info" style="font-size:12px;"></span>
			<div id="shortcut_cards_page_controls" class="cred-page-controls">
				<button type="button" id="shortcut_cards_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
				<span id="shortcut_cards_page_numbers" class="cred-page-controls"></span>
				<button type="button" id="shortcut_cards_next" class="btn-secondary cred-page-btn">Berikutnya</button>
			</div>
		</div>
		<div class="inline-actions" style="margin-top: 6px;">
			<button type="button" id="add-shortcut-card" style="background: rgba(255,255,255,0.08); color: var(--text); box-shadow: none; border: 1px solid rgba(148,163,184,0.25);">Tambah kartu</button>
			<button type="submit" name="save_shortcut_cards" value="1">Simpan</button>
		</div>
		<p class="muted-text" style="margin:4px 0 0;">Kartu akan tampil di section "Baca ini.." pada beranda. Hanya kartu yang memiliki minimal satu slide terisi yang disimpan.</p>
	</form>
	<?php require __DIR__ . '/agenda-terdekat.php'; ?>
	</div>
</div>

<!-- Modal Edit Kartu Slide -->
<div id="shortcut_card_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="shortcut_edit_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="shortcut_edit_modal_title">Edit Kartu Slide</h3>
		</div>
		<form method="post" class="stack-sm"><?php echo ukmi_csrf_field(); ?>
			<input type="hidden" name="edit_shortcut_card_idx" id="modal_edit_shortcut_idx" value="">
			<div style="font-size:12px; font-weight:700; color:var(--accent);">Slide 1 (Wajib)</div>
			<div>
				<label for="edit_slide1_tag">Tag</label>
				<input type="text" id="edit_slide1_tag" name="edit_slide1_tag" placeholder="Skill Class">
			</div>
			<div>
				<label for="edit_slide1_title">Judul</label>
				<input type="text" id="edit_slide1_title" name="edit_slide1_title" placeholder="Judul slide" required>
			</div>
			<div>
				<label for="edit_slide1_detail">Detail</label>
				<textarea id="edit_slide1_detail" name="edit_slide1_detail" rows="2" placeholder="Deskripsi singkat"></textarea>
			</div>
			<details id="edit_slide2_details" style="margin-top:6px;">
				<summary style="cursor:pointer; font-size:12px; font-weight:600; color:var(--accent);">+ Slide 2 (Opsional)</summary>
				<div class="stack-sm" style="margin-top:8px;">
					<div>
						<label for="edit_slide2_tag">Tag</label>
						<input type="text" id="edit_slide2_tag" name="edit_slide2_tag" placeholder="Skill Class">
					</div>
					<div>
						<label for="edit_slide2_title">Judul</label>
						<input type="text" id="edit_slide2_title" name="edit_slide2_title" placeholder="Judul slide 2">
					</div>
					<div>
						<label for="edit_slide2_detail">Detail</label>
						<textarea id="edit_slide2_detail" name="edit_slide2_detail" rows="2" placeholder="Deskripsi singkat"></textarea>
					</div>
				</div>
			</details>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('shortcut_card_edit_modal')" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>

<!-- Modal Tambah Kartu Slide -->
<div id="shortcut_card_add_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="shortcut_add_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="shortcut_add_modal_title">Tambah Kartu Slide</h3>
		</div>
		<form method="post" class="stack-sm"><?php echo ukmi_csrf_field(); ?>
			<input type="hidden" name="add_shortcut_card" value="1">
			<div style="font-size:12px; font-weight:700; color:var(--accent);">Slide 1 (Wajib)</div>
			<div>
				<label for="new_slide1_tag">Tag</label>
				<input type="text" id="new_slide1_tag" name="new_slide1_tag" placeholder="Skill Class">
			</div>
			<div>
				<label for="new_slide1_title">Judul</label>
				<input type="text" id="new_slide1_title" name="new_slide1_title" placeholder="Judul slide" required>
			</div>
			<div>
				<label for="new_slide1_detail">Detail</label>
				<textarea id="new_slide1_detail" name="new_slide1_detail" rows="2" placeholder="Deskripsi singkat"></textarea>
			</div>
			<details style="margin-top:6px;">
				<summary style="cursor:pointer; font-size:12px; font-weight:600; color:var(--accent);">+ Slide 2 (Opsional)</summary>
				<div class="stack-sm" style="margin-top:8px;">
					<div>
						<label for="new_slide2_tag">Tag</label>
						<input type="text" id="new_slide2_tag" name="new_slide2_tag" placeholder="Skill Class">
					</div>
					<div>
						<label for="new_slide2_title">Judul</label>
						<input type="text" id="new_slide2_title" name="new_slide2_title" placeholder="Judul slide 2">
					</div>
					<div>
						<label for="new_slide2_detail">Detail</label>
						<textarea id="new_slide2_detail" name="new_slide2_detail" rows="2" placeholder="Deskripsi singkat"></textarea>
					</div>
				</div>
			</details>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('shortcut_card_add_modal')" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>
<script>
(function () {
	function initShortcutCardsUI() {
		var cardList = document.getElementById('shortcut-card-list');
		var addCard = document.getElementById('add-shortcut-card');
		var CARD_LIMIT = 8;
		if (addCard && cardList) {
			var countCards = cardList.querySelectorAll('.shortcut-card-item').length;
			addCard.disabled = countCards >= CARD_LIMIT;
			addCard.title = addCard.disabled ? ('Maksimal ' + CARD_LIMIT + ' kartu') : '';
			addCard.onclick = function () {
				if (cardList.querySelectorAll('.shortcut-card-item').length >= CARD_LIMIT) return;
				if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('shortcut_card_add_modal');
			};
		}

		function syncUnifiedRows() {
			if (!cardList) return;
			var rows = Array.prototype.slice.call(cardList.querySelectorAll('tr.cred-data-row'));
			rows.forEach(function (tr, idx) {
				var num = tr.querySelector('.cred-row-num');
				if (num) num.textContent = String(idx + 1);
				var up = tr.querySelector('.move-unified-up');
				var down = tr.querySelector('.move-unified-down');
				if (up) up.disabled = idx === 0;
				if (down) down.disabled = idx === rows.length - 1;
			});
		}

		function swapRowsSmooth(rowA, rowB, mutateFn) {
			if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
				mutateFn();
				return;
			}
			var firstA = rowA.getBoundingClientRect().top;
			var firstB = rowB.getBoundingClientRect().top;
			mutateFn();
			var deltaA = firstA - rowA.getBoundingClientRect().top;
			var deltaB = firstB - rowB.getBoundingClientRect().top;
			if (typeof rowA.animate === 'function') {
				var opts = { duration: 220, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' };
				rowA.animate([{ transform: 'translateY(' + deltaA + 'px)' }, { transform: 'translateY(0)' }], opts);
				rowB.animate([{ transform: 'translateY(' + deltaB + 'px)' }, { transform: 'translateY(0)' }], opts);
			}
		}

		function bindAndSyncUnifiedRows() {
			if (!cardList) return;
			cardList.querySelectorAll('.move-unified-up').forEach(function (btn) {
				btn.onclick = function () {
					var row = btn.closest('tr.cred-data-row');
					if (!row) return;
					var prev = row.previousElementSibling;
					if (!prev || !prev.classList.contains('cred-data-row')) return;
					swapRowsSmooth(row, prev, function () {
						cardList.insertBefore(row, prev);
						syncUnifiedRows();
					});
				};
			});
			cardList.querySelectorAll('.move-unified-down').forEach(function (btn) {
				btn.onclick = function () {
					var row = btn.closest('tr.cred-data-row');
					if (!row) return;
					var next = row.nextElementSibling;
					if (!next || !next.classList.contains('cred-data-row')) return;
					swapRowsSmooth(row, next, function () {
						cardList.insertBefore(next, row);
						syncUnifiedRows();
					});
				};
			});
			syncUnifiedRows();
		}
		window.ukmiSyncUnifiedCardRows = bindAndSyncUnifiedRows;

		if (cardList) {
			bindAndSyncUnifiedRows();
			cardList.querySelectorAll('.cred-stage-archive-btn').forEach(function (btn) {
				btn.onclick = function () {
					var tok = btn.getAttribute('data-token');
					var row = btn.closest('tr.cred-data-row');
					var mainForm = document.getElementById('shortcut-cards-form');
					if (!row || !mainForm) return;

					var archTbody = document.querySelector('#agenda_archive_table tbody');
					var newArchRow = null;
					if (archTbody) {
						var infoCell = row.querySelectorAll('td')[1];
						var lines = infoCell ? Array.prototype.slice.call(infoCell.querySelectorAll('div')).map(function (d) { return (d.textContent || '').trim(); }).filter(Boolean) : [];
						var aTitle = lines[0] || '-';
						var aTag = lines[1] || '';
						var aDetail = lines[2] || '';
						var tb = document.createElement('tbody');
						tb.innerHTML = '<tr class="cred-data-row cred-row-pending">' +
							'<td class="cred-row-num muted-text">1</td>' +
							'<td><div style="font-weight:600;"></div><div class="muted-text" style="font-size:12px;"></div></td>' +
							'<td class="muted-text" style="font-size:12.5px; max-width:300px; word-break:break-word;"></td>' +
							'<td class="muted-text" style="white-space:nowrap; font-size:12px;">Baru diarsipkan</td>' +
							'<td><div class="cred-actions">' +
								'<button type="button" class="btn-secondary" disabled>Preview</button>' +
								'<button type="button" class="btn-secondary" disabled>Pulihkan</button>' +
								'<button type="button" class="btn-danger-outline" disabled>Hapus</button>' +
							'</div></td>' +
							'</tr>';
						newArchRow = tb.firstElementChild;
						var c1 = newArchRow.querySelectorAll('td')[1].children;
						c1[0].textContent = aTitle;
						c1[1].textContent = aTag;
						newArchRow.querySelectorAll('td')[2].textContent = aDetail;
					}

					function applyArchiveMove() {
						if (tok) {
							var inp = document.createElement('input');
							inp.type = 'hidden';
							inp.name = 'archive_unified_tokens[]';
							inp.value = tok;
							mainForm.appendChild(inp);
						}
						row.remove();
						syncUnifiedRows();
						if (archTbody && newArchRow) {
							archTbody.insertBefore(newArchRow, archTbody.firstChild);
						}
					}

					var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
					if (!reduced && typeof document.startViewTransition === 'function' && newArchRow) {
						row.style.viewTransitionName = 'ukmi-archive-row';
						var vt = document.startViewTransition(function () {
							row.style.viewTransitionName = '';
							applyArchiveMove();
							newArchRow.style.viewTransitionName = 'ukmi-archive-row';
						});
						Promise.resolve(vt.finished).finally(function () {
							newArchRow.style.viewTransitionName = '';
						});
						return;
					}

					var firstTop = row.getBoundingClientRect().top;
					applyArchiveMove();
					if (!reduced && newArchRow && typeof newArchRow.animate === 'function') {
						var deltaY = firstTop - newArchRow.getBoundingClientRect().top;
						newArchRow.animate(
							[{ transform: 'translateY(' + deltaY + 'px)', opacity: 0.4 }, { transform: 'translateY(0)', opacity: 1 }],
							{ duration: 300, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' }
						);
					}
				};
			});
		}

		document.querySelectorAll('.cred-edit-shortcut-btn').forEach(function (btn) {
			btn.onclick = function () {
				document.getElementById('modal_edit_shortcut_idx').value = btn.getAttribute('data-idx') || '0';
				document.getElementById('edit_slide1_tag').value = btn.getAttribute('data-s1-tag') || '';
				document.getElementById('edit_slide1_title').value = btn.getAttribute('data-s1-title') || '';
				document.getElementById('edit_slide1_detail').value = btn.getAttribute('data-s1-detail') || '';
				var s2Tag = btn.getAttribute('data-s2-tag') || '';
				var s2Title = btn.getAttribute('data-s2-title') || '';
				var s2Detail = btn.getAttribute('data-s2-detail') || '';
				document.getElementById('edit_slide2_tag').value = s2Tag;
				document.getElementById('edit_slide2_title').value = s2Title;
				document.getElementById('edit_slide2_detail').value = s2Detail;
				var det = document.getElementById('edit_slide2_details');
				if (det) det.open = !!(s2Tag || s2Title || s2Detail);
				if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('shortcut_card_edit_modal');
			};
		});

		['shortcut_card_add_modal', 'shortcut_card_edit_modal'].forEach(function (mId) {
			var mEl = document.getElementById(mId);
			if (!mEl) return;
			mEl.addEventListener('click', function (e) {
				if (e.target === mEl && window.ukmiCloseCredModal) window.ukmiCloseCredModal(mId);
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && mEl.classList.contains('is-open') && window.ukmiCloseCredModal) {
					window.ukmiCloseCredModal(mId);
				}
			});
		});

		if (window.ukmiInitAdminTable) {
			window.ukmiInitAdminTable({
				tableId: 'shortcut_cards_table',
				searchId: 'shortcut_cards_search',
				perPageId: 'shortcut_cards_per_page',
				emptyRowId: 'shortcut_cards_empty',
				paginationId: 'shortcut_cards_pagination',
				pageInfoId: 'shortcut_cards_page_info',
				pageControlsId: 'shortcut_cards_page_controls',
				pageNumbersId: 'shortcut_cards_page_numbers',
				prevId: 'shortcut_cards_prev',
				nextId: 'shortcut_cards_next',
				itemLabel: 'kartu'
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initShortcutCardsUI);
	} else {
		initShortcutCardsUI();
	}
})();
</script>
