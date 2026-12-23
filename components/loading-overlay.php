<?php
if (!defined('UKMI_LOADING_OVERLAY')) {
	define('UKMI_LOADING_OVERLAY', true);
	$cfg = (isset($ukmiLoadingOverlayConfig) && is_array($ukmiLoadingOverlayConfig)) ? $ukmiLoadingOverlayConfig : [];
	$gifSrc = (string) ($cfg['gifSrc'] ?? '/palestine.gif');
	$logoSrc = (string) ($cfg['logoSrc'] ?? '/logo-ukmi.png');
	$logoWebpSrc = (string) ($cfg['logoWebpSrc'] ?? '');
	$logoAlt = (string) ($cfg['logoAlt'] ?? 'Logo UKMI POLMED');
	$minVisible = (int) ($cfg['minVisible'] ?? 120);
	$statusCheckUrl = (string) ($cfg['statusCheckUrl'] ?? '');
	$cssHref = (string) ($cfg['cssHref'] ?? '/components/loading-overlay.css');
	if (strpos($cssHref, '?') === false) {
		$loVer = (int) @filemtime(__DIR__ . '/loading-overlay.css');
		$cssHref .= '?v=' . ($loVer > 0 ? $loVer : 7);
	}
	?>
<script>try{var _t=localStorage.getItem('ukmi-theme');if(_t==='light'||_t==='dark')document.documentElement.setAttribute('data-theme',_t);}catch(e){}</script>
<style>
.ukmi-loading-overlay{position:fixed;inset:0;z-index:2147483000;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18px;padding:24px;background:rgba(6,9,16,0.92);color:#f6f8fb;opacity:1;visibility:visible}
.ukmi-loading-overlay.is-hidden{opacity:0;visibility:hidden;pointer-events:none}
.ukmi-loading-media{position:relative;width:min(260px,62vw);display:grid;place-items:center}
.ukmi-loading-media img.ukmi-loading-gif{display:block;width:100%;height:auto}
.ukmi-loading-media img.ukmi-loading-logo{position:absolute;width:38%;height:auto;max-width:110px;max-height:110px;aspect-ratio:1/1;object-fit:contain}
.ukmi-loading-card{width:min(360px,88vw);padding:14px 16px 16px;border-radius:14px;background:rgba(0,0,0,0.55);border:1px solid rgba(255,255,255,0.08);text-align:center;font-size:14px;font-weight:600}
.ukmi-loading-track{position:relative;width:100%;height:8px;margin-top:10px;border-radius:999px;background:rgba(255,255,255,0.12);overflow:hidden}
[data-theme="light"] .ukmi-loading-overlay{background:rgba(236,238,233,0.94);color:#1b2420}
[data-theme="light"] .ukmi-loading-card{background:#ffffff;border-color:rgba(34,40,37,0.12);box-shadow:0 12px 30px rgba(34,40,37,0.08)}
[data-theme="light"] .ukmi-loading-track{background:#e6efe9}
</style>
<link rel="stylesheet" href="<?= htmlspecialchars($cssHref, ENT_QUOTES, 'UTF-8') ?>">
<div class="ukmi-loading-overlay is-visible" id="ukmi-loading-overlay" role="progressbar" aria-busy="true" aria-label="Memuat konten">
	<div class="ukmi-loading-media">
		<img class="ukmi-loading-gif" src="<?= htmlspecialchars($gifSrc, ENT_QUOTES, 'UTF-8') ?>" alt="Animasi pemuatan" width="260" height="260">
		<?php if ($logoWebpSrc !== ''): ?>
		<picture class="ukmi-loading-picture-logo">
			<source srcset="<?= htmlspecialchars($logoWebpSrc, ENT_QUOTES, 'UTF-8') ?>" type="image/webp">
			<img class="ukmi-loading-logo" src="<?= htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($logoAlt, ENT_QUOTES, 'UTF-8') ?>" width="110" height="110" onerror="this.onerror=null;var p=this.parentNode;if(p){var s=p.querySelectorAll('source');for(var i=0;i<s.length;i++){p.removeChild(s[i]);}}this.src='<?= htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8') ?>';">
		</picture>
		<?php else: ?>
		<img class="ukmi-loading-logo" src="<?= htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($logoAlt, ENT_QUOTES, 'UTF-8') ?>" width="110" height="110">
		<?php endif; ?>
	</div>
	<div class="ukmi-loading-card">
		<span id="ukmi-loading-text">Memuat konten, mohon tunggu...</span>
		<div class="ukmi-loading-track" aria-hidden="true"><span></span></div>
		<div class="ukmi-loading-detail" id="ukmi-loading-detail" hidden aria-live="polite">
			<div class="ukmi-loading-detail-head">
				<span class="ukmi-loading-detail-title" id="ukmi-loading-detail-title">Proses memuat agak lambat</span>
				<span class="ukmi-loading-detail-elapsed" id="ukmi-loading-detail-elapsed">0 dtk</span>
			</div>
			<ul class="ukmi-loading-detail-list" id="ukmi-loading-detail-list"></ul>
		</div>
	</div>
</div>
<script>
(function () {
	var el = document.getElementById('ukmi-loading-overlay');
	if (!el) return;
	var textEl = document.getElementById('ukmi-loading-text');
	var detailEl = document.getElementById('ukmi-loading-detail');
	var detailTitleEl = document.getElementById('ukmi-loading-detail-title');
	var detailElapsedEl = document.getElementById('ukmi-loading-detail-elapsed');
	var detailListEl = document.getElementById('ukmi-loading-detail-list');
	var defaultText = 'Memuat konten, mohon tunggu...';
	var minVisible = <?= $minVisible ?>;
	var SLOW_THRESHOLD_MS = 2500;
	var STUCK_THRESHOLD_MS = 8000;
	var TIMEOUT_ERROR_MS = 60000;
	var timeoutTriggered = false;
	var statusCheckUrl = <?= json_encode($statusCheckUrl) ?>;
	var storageAlert = '';
	var lastStatusCheckAt = 0;
	var statusCheckInFlight = false;
	var shownAt = Date.now();
	var visibleElapsedMs = 0;
	var lastTickAt = Date.now();
	var done = false;
	var activeOverride = false;
	var activeContext = { kind: 'initial', target: '' };
	var capturedErrors = [];
	var hideTimer = null;
	var diagInterval = null;

	function clearTimers() {
		if (hideTimer) {
			clearTimeout(hideTimer);
			hideTimer = null;
		}
		if (diagInterval) {
			clearInterval(diagInterval);
			diagInterval = null;
		}
	}

	function shortUrl(raw) {
		if (!raw) return '';
		try {
			var parsed = new URL(String(raw), window.location.href);
			var label = parsed.origin === window.location.origin
				? (parsed.pathname + parsed.search)
				: (parsed.host + parsed.pathname);
			if (label.length > 48) {
				label = label.slice(0, 22) + '...' + label.slice(-23);
			}
			return label || raw;
		} catch (e) {
			var str = String(raw);
			return str.length > 48 ? str.slice(0, 45) + '...' : str;
		}
	}

	function pushCapturedError(msg) {
		if (!msg) return;
		if (capturedErrors.indexOf(msg) !== -1) return;
		capturedErrors.push(msg);
		if (capturedErrors.length > 5) {
			capturedErrors.shift();
		}
	}

	function resetDiagnosticsUI() {
		timeoutTriggered = false;
		el.classList.remove('is-slow', 'is-stuck');
		if (detailEl) detailEl.hidden = true;
		if (detailListEl) detailListEl.textContent = '';
	}

	function collectDiagnostics() {
		var items = [];
		if (typeof navigator !== 'undefined' && navigator.onLine === false) {
			items.push('Koneksi internet terputus (offline).');
		}
		var conn = typeof navigator !== 'undefined' ? (navigator.connection || navigator.mozConnection || navigator.webkitConnection) : null;
		if (conn) {
			var eff = conn.effectiveType || '';
			var rtt = typeof conn.rtt === 'number' ? conn.rtt : 0;
			if (eff === 'slow-2g' || eff === '2g' || rtt >= 600 || conn.saveData) {
				var netInfo = eff ? eff : 'hemat data';
				if (rtt > 0) netInfo += ', RTT ~' + rtt + 'ms';
				items.push('Jaringan lambat (' + netInfo + ').');
			}
		}
		if (activeOverride) {
			if (activeContext.kind === 'form') {
				items.push('Menunggu respons server untuk formulir (' + shortUrl(activeContext.target || window.location.pathname) + ').');
			} else if (activeContext.kind === 'navigation') {
				items.push('Menunggu server memuat halaman ' + shortUrl(activeContext.target) + '.');
			} else {
				items.push('Menunggu proses selesai di halaman ini.');
			}
		} else {
			if (document.readyState === 'loading') {
				items.push('Menunggu respons server & penguraian HTML.');
			} else {
				var imgs = Array.prototype.slice.call(document.images || []);
				var pendingImgs = imgs.filter(function (img) {
					return !img.complete && img.loading !== 'lazy' && (img.currentSrc || img.src);
				});
				if (pendingImgs.length > 0) {
					var firstSrc = pendingImgs[0].currentSrc || pendingImgs[0].src;
					items.push('Menunggu ' + pendingImgs.length + ' gambar selesai dimuat (' + shortUrl(firstSrc) + ').');
				}
				if (document.fonts && document.fonts.status === 'loading') {
					items.push('Menunggu font halaman selesai dimuat.');
				}
				if (typeof performance !== 'undefined' && typeof performance.getEntriesByType === 'function') {
					var resources = performance.getEntriesByType('resource') || [];
					var slowest = null;
					for (var i = 0; i < resources.length; i++) {
						var entry = resources[i];
						if (entry && entry.duration >= 1200 && (!slowest || entry.duration > slowest.duration)) {
							slowest = entry;
						}
					}
					if (slowest) {
						items.push('Aset lambat: ' + shortUrl(slowest.name) + ' (' + (slowest.duration / 1000).toFixed(1) + ' dtk).');
					}
				}
			}
		}
		if (capturedErrors.length > 0) {
			var recentErrors = capturedErrors.slice(-2);
			for (var j = 0; j < recentErrors.length; j++) {
				items.push(recentErrors[j]);
			}
		}
		if (items.length === 0) {
			items.push('Menunggu respons server atau aset eksternal selesai.');
		}
		if (storageAlert !== '') {
			items.unshift(storageAlert);
		}
		return items.slice(0, 4);
	}

	function checkStorageStatus() {
		if (!statusCheckUrl || statusCheckInFlight || typeof window.fetch !== 'function') return;
		var now = Date.now();
		if (now - lastStatusCheckAt < 4000) return;
		lastStatusCheckAt = now;
		statusCheckInFlight = true;
		window.fetch(statusCheckUrl, { cache: 'no-store' })
			.then(function (res) { return res.ok ? res.json() : null; })
			.then(function (data) {
				if (data && data.address_banned) {
					storageAlert = 'Akses ke penyimpanan Blomp S3 diblokir (x-blomp-error: address-banned). Coba ganti jaringan/IP atau tunggu beberapa saat.';
				} else {
					storageAlert = '';
				}
				updateDiagnostics();
			})
			.catch(function () {})
			.finally(function () { statusCheckInFlight = false; });
	}

	function updateDiagnostics() {
		if (!el || !el.isConnected || done || !el.classList.contains('is-visible')) {
			clearTimers();
			return;
		}
		if (document.hidden === true) {
			lastTickAt = Date.now();
			return;
		}
		var now = Date.now();
		visibleElapsedMs += Math.min(Math.max(0, now - lastTickAt), 2500);
		lastTickAt = now;
		if (!detailEl) return;
		var elapsedMs = visibleElapsedMs;
		if (elapsedMs < SLOW_THRESHOLD_MS) {
			detailEl.hidden = true;
			return;
		}
		checkStorageStatus();
		detailEl.hidden = false;
		el.classList.add('is-slow');
		if (detailElapsedEl) {
			detailElapsedEl.textContent = Math.floor(elapsedMs / 1000) + ' dtk';
		}
		if (elapsedMs >= TIMEOUT_ERROR_MS && !timeoutTriggered) {
			timeoutTriggered = true;
			clearTimers();
			if (detailTitleEl) detailTitleEl.textContent = 'Waktu tunggu habis (>60 dtk) — mengalihkan ke halaman error...';
			var diagSummary = collectDiagnostics().join(' | ').slice(0, 350);
			var fromPath = (window.location.pathname || '/') + (window.location.search || '');
			var errUrl = '/error?code=504&source=loading-timeout&diag=' + encodeURIComponent(diagSummary) + '&from=' + encodeURIComponent(fromPath);
			window.location.replace(errUrl);
			return;
		}
		if (elapsedMs >= STUCK_THRESHOLD_MS) {
			el.classList.add('is-stuck');
			if (detailTitleEl) detailTitleEl.textContent = 'Proses memuat tampak macet';
		} else {
			el.classList.remove('is-stuck');
			if (detailTitleEl) detailTitleEl.textContent = 'Proses memuat agak lambat';
		}
		if (detailListEl) {
			var lines = collectDiagnostics();
			detailListEl.textContent = '';
			for (var i = 0; i < lines.length; i++) {
				var li = document.createElement('li');
				li.textContent = lines[i];
				detailListEl.appendChild(li);
			}
		}
	}

	function startDiagTimer() {
		if (diagInterval) clearInterval(diagInterval);
		diagInterval = setInterval(updateDiagnostics, 1000);
	}

	function ensureAttached() {
		if (!el.parentNode && document.body) {
			document.body.appendChild(el);
		}
	}

	function showNow(customText, meta) {
		clearTimers();
		ensureAttached();
		done = false;
		activeOverride = true;
		activeContext = (meta && typeof meta === 'object')
			? { kind: meta.kind || 'custom', target: meta.target || '' }
			: { kind: 'custom', target: '' };
		capturedErrors = [];
		storageAlert = '';
		lastStatusCheckAt = 0;
		resetDiagnosticsUI();
		if (textEl) {
			textEl.textContent = customText || defaultText;
		}
		el.setAttribute('aria-busy', 'true');
		el.classList.remove('is-hidden');
		el.classList.add('is-visible');
		shownAt = Date.now();
		visibleElapsedMs = 0;
		lastTickAt = shownAt;
		startDiagTimer();
	}

	function hide() {
		activeOverride = false;
		if (done) return;
		done = true;
		clearTimers();
		resetDiagnosticsUI();
		var wait = 0;
		if (el && el.classList.contains('is-visible')) {
			wait = Math.max(0, minVisible - (Date.now() - shownAt));
		}
		hideTimer = setTimeout(function () {
			if (!el) return;
			el.setAttribute('aria-busy', 'false');
			el.classList.remove('is-visible');
			el.classList.add('is-hidden');
		}, wait);
	}

	window.ukmiShowLoadingOverlay = showNow;
	window.ukmiHideLoadingOverlay = hide;

	if (document.readyState === 'complete') {
		hide();
	} else {
		startDiagTimer();
		var scheduleDomHide = function () {
			setTimeout(function () {
				if (!activeOverride) hide();
			}, 1200);
		};
		if (document.readyState === 'interactive') {
			scheduleDomHide();
		} else {
			document.addEventListener('DOMContentLoaded', scheduleDomHide);
		}
		window.addEventListener('load', function () {
			if (!activeOverride) hide();
		});
	}

	if (!window.__ukmiLoadingOverlayListenersBound) {
		window.__ukmiLoadingOverlayListenersBound = true;

		window.addEventListener('error', function (event) {
			if (!event) return;
			var t = event.target;
			if (t && t !== window && t.tagName) {
				var tag = t.tagName.toLowerCase();
				var src = t.currentSrc || t.src || t.href || '';
				var kindLabel = tag === 'img' ? 'gambar' : (tag === 'script' ? 'skrip' : 'aset');
				pushCapturedError('Gagal memuat ' + kindLabel + ': ' + shortUrl(src || tag));
			} else if (event.message) {
				var msg = String(event.message);
				if (msg.length > 60) msg = msg.slice(0, 57) + '...';
				pushCapturedError('Error JS: ' + msg);
			}
		}, true);

		window.addEventListener('unhandledrejection', function (event) {
			var reason = event && event.reason ? (event.reason.message || String(event.reason)) : 'Unknown';
			if (reason.length > 60) reason = reason.slice(0, 57) + '...';
			pushCapturedError('Promise gagal: ' + reason);
		});

		window.addEventListener('pageshow', function (event) {
			if (event.persisted && typeof window.ukmiHideLoadingOverlay === 'function') {
				window.ukmiHideLoadingOverlay();
			}
		});

		window.addEventListener('pagehide', clearTimers);

		document.addEventListener('ukmi:softswap', function () {
			if (typeof window.ukmiHideLoadingOverlay === 'function') {
				window.ukmiHideLoadingOverlay();
			}
		});

		document.addEventListener('submit', function (event) {
			var form = event.target;
			if (!form || form.tagName !== 'FORM') return;
			if (event.defaultPrevented) return;
			if (form.hasAttribute('data-no-loading') || form.hasAttribute('download')) return;
			if (form.target && form.target !== '_self') return;
			setTimeout(function () {
				if (event.defaultPrevented) return;
				if (typeof window.ukmiShowLoadingOverlay === 'function') {
					window.ukmiShowLoadingOverlay('Memproses permintaan, mohon tunggu...', {
						kind: 'form',
						target: form.getAttribute('action') || window.location.pathname
					});
				}
			}, 0);
		});

		document.addEventListener('click', function (event) {
			if (event.defaultPrevented || event.button !== 0) return;
			if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
			var target = event.target;
			var link = target && target.closest ? target.closest('a[href]') : null;
			if (!link) return;
			if (link.hasAttribute('download') || link.hasAttribute('data-no-loading')) return;
			var linkTarget = link.getAttribute('target');
			if (linkTarget && linkTarget !== '_self') return;
			var rawHref = (link.getAttribute('href') || '').trim();
			if (!rawHref || rawHref.charAt(0) === '#' || /^(javascript|mailto|tel|blob|data):/i.test(rawHref)) return;
			var nextPath = '';
			try {
				var nextUrl = new URL(link.href, window.location.href);
				if (nextUrl.origin !== window.location.origin) return;
				if (nextUrl.pathname === window.location.pathname && nextUrl.search === window.location.search && nextUrl.hash !== '') {
					return;
				}
				nextPath = nextUrl.pathname + nextUrl.search;
			} catch (e) {
				return;
			}
			setTimeout(function () {
				if (event.defaultPrevented) return;
				if (typeof window.ukmiShowLoadingOverlay === 'function') {
					window.ukmiShowLoadingOverlay('Memuat halaman, mohon tunggu...', {
						kind: 'navigation',
						target: nextPath
					});
				}
			}, 0);
		});
	}
})();
</script>
	<?php
}
