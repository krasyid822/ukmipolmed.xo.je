		<script>
		const fmt = (n) => typeof n === 'number' ? n.toLocaleString('id-ID') : '-';
		const fmtSize = (n) => {
			if (typeof n !== 'number') return '-';
			if (n >= 1024 * 1024 * 1024) return (n / (1024 * 1024 * 1024)).toFixed(2) + ' GB';
			if (n >= 1024 * 1024) return (n / (1024 * 1024)).toFixed(2) + ' MB';
			if (n >= 1024) return (n / 1024).toFixed(1) + ' KB';
			return n + ' B';
		};
		const escHtml = (str) => String(str ?? '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
		const chartPalette = () => {
			const isLight = document.documentElement.getAttribute('data-theme') === 'light';
			return {
				text: isLight ? 'rgba(15,23,42,0.88)' : 'rgba(226,232,240,0.9)',
				muted: isLight ? 'rgba(51,65,85,0.75)' : 'rgba(196,206,222,0.8)',
				grid: isLight ? 'rgba(15,23,42,0.1)' : 'rgba(255,255,255,0.12)',
				dotBg: isLight ? '#ffffff' : '#050814',
				colors: ['#6cf7c5', '#7cc9ff', '#fbbf24', '#f472b6', '#a78bfa', '#34d399', '#fb7185', '#60a5fa']
			};
		};
		const kvFill = (id, rows) => {
			const el = document.getElementById(id);
			if (!el) return;
			el.innerHTML = rows.map(r => {
				const link = r[2] && r[2].href
					? `<a href="${escHtml(r[2].href)}" title="${escHtml(r[2].title || 'Buka detail')}" aria-label="${escHtml(r[2].title || 'Buka detail')}" style="display:inline-flex;align-items:center;margin-left:6px;vertical-align:middle;color:inherit;opacity:.85;text-decoration:none;"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg></a>`
					: '';
				return `<div><span>${escHtml(r[0])}${link}</span><strong>${escHtml(r[1])}</strong></div>`;
			}).join('');
		};
		const fitCanvas = (canvas) => {
			const rect = canvas.getBoundingClientRect();
			const dpr = window.devicePixelRatio || 1;
			const width = Math.max(220, Math.round(rect.width));
			const height = Math.max(200, Math.round(rect.height));
			canvas.width = Math.round(width * dpr);
			canvas.height = Math.round(height * dpr);
			const ctx = canvas.getContext('2d');
			ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
			return { ctx, width, height };
		};
		const drawTrendChart = (canvas, points) => {
			if (!canvas) return;
			const { ctx, width, height } = fitCanvas(canvas);
			const pal = chartPalette();
			ctx.clearRect(0, 0, width, height);
			const pad = { top: 18, right: 16, bottom: 34, left: 42 };
			const chartW = width - pad.left - pad.right;
			const chartH = height - pad.top - pad.bottom;
			const values = points.map((p) => Number(p.total) || 0);
			const max = Math.max(1, ...values);
			ctx.strokeStyle = pal.grid;
			ctx.lineWidth = 1;
			ctx.font = '11px Manrope, sans-serif';
			ctx.fillStyle = pal.muted;
			ctx.textAlign = 'right';
			ctx.textBaseline = 'middle';
			for (let i = 0; i <= 4; i++) {
				const y = pad.top + (chartH / 4) * i;
				ctx.beginPath();
				ctx.moveTo(pad.left, y);
				ctx.lineTo(width - pad.right, y);
				ctx.stroke();
				ctx.fillText(Math.round(max - (max / 4) * i).toString(), pad.left - 8, y);
			}
			if (!points.length) {
				ctx.fillStyle = pal.muted;
				ctx.textAlign = 'center';
				ctx.textBaseline = 'middle';
				ctx.fillText('Belum ada history', width / 2, height / 2);
				return;
			}
			const xStep = points.length > 1 ? chartW / (points.length - 1) : chartW;
			const coords = points.map((point, index) => {
				const x = pad.left + xStep * index;
				const y = pad.top + chartH - ((Number(point.total) || 0) / max) * chartH;
				return { x, y, label: String(point.date || ''), value: Number(point.total) || 0 };
			});
			const path = new Path2D();
			coords.forEach((point, index) => {
				if (index === 0) path.moveTo(point.x, point.y);
				else path.lineTo(point.x, point.y);
			});
			ctx.strokeStyle = pal.colors[0];
			ctx.lineWidth = 2.5;
			ctx.lineJoin = 'round';
			ctx.lineCap = 'round';
			ctx.stroke(path);
			const fillPath = new Path2D(path);
			fillPath.lineTo(coords[coords.length - 1].x, height - pad.bottom);
			fillPath.lineTo(coords[0].x, height - pad.bottom);
			fillPath.closePath();
			const gradient = ctx.createLinearGradient(0, pad.top, 0, height - pad.bottom);
			gradient.addColorStop(0, 'rgba(108,247,197,0.32)');
			gradient.addColorStop(1, 'rgba(108,247,197,0.02)');
			ctx.fillStyle = gradient;
			ctx.fill(fillPath);
			coords.forEach((point) => {
				ctx.beginPath();
				ctx.arc(point.x, point.y, 4, 0, Math.PI * 2);
				ctx.fillStyle = pal.dotBg;
				ctx.fill();
				ctx.lineWidth = 2;
				ctx.strokeStyle = pal.colors[0];
				ctx.stroke();
			});
			ctx.fillStyle = pal.muted;
			ctx.font = '11px Manrope, sans-serif';
			ctx.textAlign = 'center';
			ctx.textBaseline = 'top';
			coords.forEach((point) => {
				ctx.save();
				ctx.translate(point.x, height - pad.bottom + 8);
				ctx.rotate(-0.45);
				ctx.fillText(point.label.slice(5), 0, 0);
				ctx.restore();
			});
		};

		const drawEngagementDonut = (canvas, data) => {
			if (!canvas) return;
			const { ctx, width, height } = fitCanvas(canvas);
			const pal = chartPalette();
			ctx.clearRect(0, 0, width, height);
			const items = [
				{ label: 'CTA Non-Daftar', value: Number(data.engagement?.cta_clicks) || 0, color: pal.colors[0] },
				{ label: 'Dokumen', value: Number(data.engagement?.doc_opens) || 0, color: pal.colors[1] },
				{ label: 'Divisi', value: Number(data.engagement?.divisi_opens) || 0, color: pal.colors[2] },
				{ label: 'Sosmed', value: Number(data.engagement?.social_clicks) || 0, color: pal.colors[3] },
				{ label: 'Bagikan', value: Number(data.engagement?.share_clicks) || 0, color: pal.colors[4] },
				{ label: 'CTA Daftar', value: Number(data.conversion?.form_clicks) || 0, color: pal.colors[0] }
			];
			const total = items.reduce((sum, it) => sum + it.value, 0);
			if (total <= 0) {
				ctx.fillStyle = pal.muted;
				ctx.font = '12px Manrope, sans-serif';
				ctx.textAlign = 'center';
				ctx.textBaseline = 'middle';
				ctx.fillText('Belum ada data interaksi', width / 2, height / 2);
				return;
			}
			const compact = width < 380;
			const cx = compact ? width * 0.34 : width * 0.32;
			const cy = height / 2;
			const outerR = Math.min(cx - 14, cy - 16, 86);
			const innerR = outerR * 0.58;
			let angle = -Math.PI / 2;
			items.forEach((it) => {
				if (it.value <= 0) return;
				const slice = (it.value / total) * Math.PI * 2;
				ctx.beginPath();
				ctx.arc(cx, cy, outerR, angle, angle + slice);
				ctx.arc(cx, cy, innerR, angle + slice, angle, true);
				ctx.closePath();
				ctx.fillStyle = it.color;
				ctx.fill();
				angle += slice;
			});
			ctx.fillStyle = pal.text;
			ctx.font = '700 15px Space Grotesk, sans-serif';
			ctx.textAlign = 'center';
			ctx.textBaseline = 'middle';
			ctx.fillText(fmt(total), cx, cy - 6);
			ctx.fillStyle = pal.muted;
			ctx.font = '11px Manrope, sans-serif';
			ctx.fillText('Total', cx, cy + 12);

			const legendX = cx + outerR + 18;
			let legendY = Math.max(24, (height - items.length * 26) / 2);
			items.forEach((it) => {
				const pct = Math.round((it.value / total) * 100);
				ctx.fillStyle = it.color;
				ctx.fillRect(legendX, legendY + 2, 10, 10);
				ctx.fillStyle = pal.text;
				ctx.font = '12px Manrope, sans-serif';
				ctx.textAlign = 'left';
				ctx.textBaseline = 'top';
				ctx.fillText(`${it.label} (${pct}%)`, legendX + 16, legendY);
				legendY += 26;
			});
		};

		const drawTopEventsBar = (canvas, topRows) => {
			if (!canvas) return;
			const { ctx, width, height } = fitCanvas(canvas);
			const pal = chartPalette();
			ctx.clearRect(0, 0, width, height);
			const rows = topRows.slice(0, 7);
			if (!rows.length) {
				ctx.fillStyle = pal.muted;
				ctx.font = '12px Manrope, sans-serif';
				ctx.textAlign = 'center';
				ctx.textBaseline = 'middle';
				ctx.fillText('Belum ada event', width / 2, height / 2);
				return;
			}
			const maxVal = Math.max(1, ...rows.map((r) => r[1]));
			const labelW = Math.min(145, Math.max(90, width * 0.34));
			const pad = { top: 14, right: 44, bottom: 14, left: labelW };
			const barAreaW = Math.max(40, width - pad.left - pad.right);
			const rowH = (height - pad.top - pad.bottom) / rows.length;
			const barH = Math.min(18, Math.max(10, rowH * 0.54));

			rows.forEach(([name, val], idx) => {
				const y = pad.top + idx * rowH + (rowH - barH) / 2;
				const bw = (val / maxVal) * barAreaW;
				const shortName = name.length > 18 ? name.slice(0, 17) + '…' : name;

				ctx.fillStyle = pal.muted;
				ctx.font = '11px Manrope, sans-serif';
				ctx.textAlign = 'right';
				ctx.textBaseline = 'middle';
				ctx.fillText(shortName, pad.left - 8, y + barH / 2);

				ctx.fillStyle = pal.grid;
				ctx.fillRect(pad.left, y, barAreaW, barH);

				ctx.fillStyle = pal.colors[idx % pal.colors.length];
				ctx.fillRect(pad.left, y, Math.max(3, bw), barH);

				ctx.fillStyle = pal.text;
				ctx.textAlign = 'left';
				ctx.fillText(fmt(val), pad.left + Math.max(3, bw) + 6, y + barH / 2);
			});
		};

		const drawStorageBreakdown = (canvas, data) => {
			if (!canvas) return;
			const { ctx, width, height } = fitCanvas(canvas);
			const pal = chartPalette();
			ctx.clearRect(0, 0, width, height);
			const fu = data.technical?.fair_use || {};
			const uploads = Number(data.technical?.uploads?.size_bytes) || 0;
			const dataJson = Number(data.technical?.data_json?.size_bytes) || 0;
			const insights = Number(data.technical?.insights_file?.size_bytes) || 0;
			const comments = Number(data.technical?.comments_storage?.used_bytes) || 0;
			const usedTotal = Number(fu.total_bytes) || (uploads + dataJson + insights + comments);
			const largest = Number(fu.largest_object_bytes) || 0;
			const dlLimit = Number(fu.download_limit_bytes) || 20971520;
			const largestRatio = Math.min(1, largest / Math.max(1, dlLimit));

			const padX = 18;
			const barW = width - padX * 2;
			const barH = 16;

			// Bar 1: File terbesar vs batas download 20 MB Telegram Bot API
			ctx.fillStyle = pal.text;
			ctx.font = '600 12px Manrope, sans-serif';
			ctx.textAlign = 'left';
			ctx.textBaseline = 'top';
			ctx.fillText(`File terbesar: ${fmtSize(largest)} / ${fmtSize(dlLimit)} (${Math.round(largestRatio * 100)}%)`, padX, 12);

			ctx.fillStyle = pal.grid;
			ctx.fillRect(padX, 32, barW, barH);
			ctx.fillStyle = largest > dlLimit ? pal.colors[6] : pal.colors[0];
			ctx.fillRect(padX, 32, Math.max(3, largestRatio * barW), barH);

			// Bar 2: Komposisi pemakaian data aktual
			const compTotal = Math.max(1, uploads + dataJson + insights + comments);
			ctx.fillStyle = pal.text;
			ctx.fillText(`Total tersimpan: ${fmtSize(usedTotal)} · Status: ${fu.status || 'Wajar'}`, padX, 60);

			ctx.fillStyle = pal.grid;
			ctx.fillRect(padX, 80, barW, barH);

			const segments = [
				{ label: 'Uploads', bytes: uploads, color: pal.colors[0] },
				{ label: 'Data JSON', bytes: dataJson, color: pal.colors[1] },
				{ label: 'Insights', bytes: insights, color: pal.colors[2] },
				{ label: 'Komentar', bytes: comments, color: pal.colors[3] }
			];
			let curX = padX;
			segments.forEach((seg) => {
				if (seg.bytes <= 0) return;
				const segW = (seg.bytes / compTotal) * barW;
				ctx.fillStyle = seg.color;
				ctx.fillRect(curX, 80, Math.max(2, segW), barH);
				curX += segW;
			});

			let ly = 112;
			segments.forEach((seg) => {
				ctx.fillStyle = seg.color;
				ctx.fillRect(padX, ly + 2, 10, 10);
				ctx.fillStyle = pal.text;
				ctx.font = '12px Manrope, sans-serif';
				ctx.textAlign = 'left';
				ctx.textBaseline = 'top';
				ctx.fillText(seg.label, padX + 18, ly);

				ctx.fillStyle = pal.muted;
				ctx.textAlign = 'right';
				ctx.fillText(fmtSize(seg.bytes), width - padX, ly);
				ly += 24;
			});
		};

		const expandedTreePaths = new Set(['__root__']);
		let lastTreeKey = '';
		const renderFolderTree = (container, treeData) => {
			if (!container) return;
			const metaEl = document.getElementById('tree-summary-meta');
			if (!treeData || !Array.isArray(treeData.children)) {
				lastTreeKey = '';
				container.innerHTML = '<small>Struktur folder penyimpanan belum tersedia.</small>';
				return;
			}
			const treeKey = JSON.stringify(treeData);
			if (treeKey === lastTreeKey) {
				return;
			}
			lastTreeKey = treeKey;
			if (metaEl) {
				metaEl.textContent = `${fmt(treeData.folder_count || 0)} folder · Total ${fmtSize(treeData.total_bytes || 0)}`;
			}
			const totalBytes = Math.max(1, Number(treeData.total_bytes) || 0);
			const buildNode = (node, keyPath) => {
				const children = Array.isArray(node.children) ? node.children : [];
				const hasChildren = children.length > 0;
				const isOpen = expandedTreePaths.has(keyPath);
				const pct = Math.min(100, Math.round(((Number(node.size_bytes) || 0) / totalBytes) * 100));
				const childHtml = hasChildren
					? `<div class="tree-children">${children.map((c) => buildNode(c, c.path || c.name)).join('')}</div>`
					: '';
				return `
					<details class="tree-node" data-path="${escHtml(keyPath)}" ${isOpen ? 'open' : ''}>
						<summary class="tree-summary">
							<span class="tree-left">
								<span class="tree-caret ${hasChildren ? '' : 'is-leaf'}">▶</span>
								<span class="tree-name">📁 ${escHtml(node.name || 'folder')}</span>
							</span>
							<span class="tree-right">
								<span class="tree-bar"><span style="width:${pct}%"></span></span>
								<span class="tree-size">${escHtml(fmtSize(node.size_bytes || 0))}</span>
							</span>
						</summary>
						${childHtml}
					</details>
				`;
			};

			const rootNode = {
				name: treeData.root || 'storage',
				size_bytes: treeData.total_bytes || 0,
				children: treeData.children
			};
			container.innerHTML = buildNode(rootNode, '__root__');
			container.querySelectorAll('details.tree-node').forEach((det) => {
				det.addEventListener('toggle', () => {
					const p = det.getAttribute('data-path');
					if (!p) return;
					if (det.open) expandedTreePaths.add(p);
					else expandedTreePaths.delete(p);
				});
			});
		};

		let lastDashboardData = null;
		const renderDashboard = (data) => {
			lastDashboardData = data;
			const updEl = document.getElementById('status-updated');
			if (updEl && data.meta?.generated_at) {
				updEl.textContent = 'Diperbarui: ' + new Date(data.meta.generated_at).toLocaleTimeString('id-ID');
			}

			kvFill('kv-traffic', [
				['Lifetime events', fmt(data.traffic?.lifetime_total)],
				['Hari ini', fmt(data.traffic?.today_total)],
			]);
			kvFill('kv-engagement', [
				['CTA non-daftar', fmt(data.engagement?.cta_clicks)],
				['Dokumentasi dibuka', fmt(data.engagement?.doc_opens)],
				['Modal divisi dibuka', fmt(data.engagement?.divisi_opens)],
				['Klik sosial media', fmt(data.engagement?.social_clicks)],
				['Klik navigasi blog', fmt(data.engagement?.nav_blog_clicks)],
				['Komentar blog', fmt(data.engagement?.blog_comments)],
				['Kiriman kotak saran', fmt(data.engagement?.saran_submits)],
				['Bagikan artikel', fmt(data.engagement?.share_clicks)],
			]);
			kvFill('kv-conv', [
				['Total CTA daftar', fmt(data.conversion?.form_clicks)],
				['Nav daftar', fmt(data.conversion?.nav_daftar)],
				['Footer daftar', fmt(data.conversion?.footer_daftar)],
				['Rasio konversi', (data.conversion?.conversion_rate_pct ?? 0) + '%'],
			]);
			const sm = data.technical?.sitemap || {};
			const fu = data.technical?.fair_use || null;
			const up = data.technical?.uploads || null;
			const ks = data.technical?.kotak_saran_storage || null;
			const mm = data.technical?.mentoring_module || null;
			const hs = data.technical?.hosting_storage || null;
			const techRows = [
				['insights.json', fmtSize(data.technical?.insights_file?.size_bytes)],
				['Uploads', up?.tracked ? ((up.file_count ?? 0) + ' file · ' + fmtSize(up.size_bytes)) : 'Belum terhitung'],
				['Assessments', data.technical?.assessments_storage ? (fmt(data.technical.assessments_storage.assessments) + ' asesmen · ' + fmt(data.technical.assessments_storage.responses) + ' respons') : '-'],
				['Kotak Saran', ks ? (fmt(ks.posts) + ' aspirasi · ' + fmt(ks.comments) + ' tanggapan') : '-'],
				[(data.technical?.data_json?.sharded ? 'data_json' : 'data.json'), fmtSize(data.technical?.data_json?.size_bytes) + ' · pointer ' + fmtSize(data.technical?.data_json?.pointer_bytes)],
				['Komentar terpakai', fmtSize(data.technical?.comments_storage?.used_bytes)],
				['Status Penggunaan Wajar', fu ? fu.status : 'Wajar'],
				['Total tersimpan', fu ? (fmtSize(fu.total_bytes) + ' · ' + fmt(fu.total_objects) + ' objek (rata-rata ' + fmtSize(fu.avg_object_bytes) + ')') : '-'],
				['File terbesar', fu ? (fmtSize(fu.largest_object_bytes) + ' / ' + fmtSize(fu.download_limit_bytes) + ' (batas download)') : '-'],
				['File > 20 MB', fu ? (fmt(fu.objects_over_download_limit) + ' objek') : '0 objek'],
				['Batas Bot API', 'Upload ≤50 MB · Download ≤20 MB · ≤20 pesan/mnt/chat'],
			];
			if (hs) {
				const scopeLabel = hs.root_mode === 'account' ? 'Seluruh akun' : 'Docroot';
				techRows.push(
					['Hosting terpakai (' + scopeLabel + ')', fmtSize(hs.bytes_used) + ' / ' + (hs.limit_bytes > 0 ? fmtSize(hs.limit_bytes) : 'n/a') + ' · ' + (hs.percent_used === null ? 'n/a' : fmt(hs.percent_used) + '%')],
					['Inode hosting', fmt(hs.inodes_used) + ' / ' + (hs.inode_limit > 0 ? fmt(hs.inode_limit) : 'n/a') + ' · ' + (hs.inode_percent_used === null ? 'n/a' : fmt(hs.inode_percent_used) + '%')],
					['Cache seo-cache', hs.cache ? fmtSize(hs.cache.bytes_used) + ' / ' + fmtSize(data.technical?.storage_model?.local_cache_max_bytes) + ' · ' + fmt(hs.cache.files) + ' file' : '-'],
					['Scan hosting', hs.updated_at ? hs.updated_at + ' · ' + fmt(hs.age_seconds) + ' dtk lalu' + (hs.stale ? ' (stale)' : '') : '-']
				);
			}
			techRows.push(
				['Modul Mentoring', mm ? (mm.available ? 'Aktif (' + mm.mode + ')' : 'Tidak ditemukan') : '-'],
				['Sitemap', sm.type === 'dynamic' ? 'Dinamis · ' + fmt(sm.url_count) + ' URL · ' + fmt(sm.blog_post_count) + ' artikel · lastmod ' + (sm.lastmod_newest || '-') + ' · robots ' + (sm.declared_in_robots ? '✓' : '✗') : 'Tidak diketahui'],
				['HTTPS', data.technical?.https ? 'Aktif' : 'Belum'],
				['Waktu respon server', (data.technical?.runtime_ms || '-') + ' ms']
			);
			kvFill('kv-tech', techRows);
			kvFill('kv-org', [
				['Pembaruan konten (agenda + blog)', fmt(data.org_specific?.agenda_updates)],
				['Artikel blog', fmt(data.org_specific?.blog_posts_published) + ' terbit · ' + fmt(data.org_specific?.blog_posts_archived) + ' arsip'],
				['Blog dibuka (total)', fmt(data.org_specific?.blog_views_total)],
				['Kunjungan halaman utama', fmt(data.org_specific?.home_views)],
				['Kunjungan FAQ', fmt(data.org_specific?.faq_views)],
				['Kunjungan Mentoring', fmt(data.org_specific?.mentoring_views)],
				['Kunjungan Docs', fmt(data.org_specific?.docs_views), { href: '/status?sub=docs', title: 'Buka pemantauan subdomain Docs' }],
			]);

			if (Number(data.org_specific?.docs_views || 0) === 0) {
				const updateDocsCell = (total) => {
					const orgEl = document.getElementById('kv-org');
					const lastStrong = orgEl ? orgEl.querySelector('div:last-child strong') : null;
					if (lastStrong) lastStrong.textContent = fmt(total);
				};
				if (window.__docsBiTotalCache !== undefined) {
					updateDocsCell(window.__docsBiTotalCache);
				} else {
					fetch('https://docs-bi.ukmipolmed.my.id/summary')
						.then((r) => r.ok ? r.json() : null)
						.then((d) => {
							if (d && d.ok && typeof d.total === 'number') {
								window.__docsBiTotalCache = d.total;
								updateDocsCell(d.total);
							}
						})
						.catch(() => {});
				}
			}

			const topRows = Object.entries(data.traffic?.top_events || {}).map(([k, v]) => [k, Number(v) || 0]);
			drawTrendChart(document.getElementById('chart-trend'), data.recent_history || []);
			drawEngagementDonut(document.getElementById('chart-engagement'), data);
			drawTopEventsBar(document.getElementById('chart-top-events'), topRows);
			drawStorageBreakdown(document.getElementById('chart-storage'), data);
			renderFolderTree(document.getElementById('data-treeview'), data.technical?.data_tree);
		};

		document.getElementById('btn-tree-expand')?.addEventListener('click', () => {
			document.querySelectorAll('#data-treeview details.tree-node').forEach((d) => {
				d.open = true;
				const p = d.getAttribute('data-path');
				if (p) expandedTreePaths.add(p);
			});
		});
		document.getElementById('btn-tree-collapse')?.addEventListener('click', () => {
			document.querySelectorAll('#data-treeview details.tree-node').forEach((d) => {
				const p = d.getAttribute('data-path');
				if (p === '__root__') {
					d.open = true;
					return;
				}
				d.open = false;
				if (p) expandedTreePaths.delete(p);
			});
		});

		const loadData = async () => {
			let data = null;
			try {
				const res = await fetch('/status?view=json');
				data = await res.json();
			} catch (e) {
				console.error('Load failed', e);
				return;
			}
			renderDashboard(data);
		};
		loadData();
		window.addEventListener('resize', () => {
			if (lastDashboardData) {
				renderDashboard(lastDashboardData);
			}
		});
		setInterval(loadData, 8000);
		</script>