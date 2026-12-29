    <script src="/components/insight-helper.js"></script>
    <script>
        window.ukmiSpotlightTarget = function (target) {
            if (!target) return;
            var existingBackdrop = document.querySelector('.cta-spotlight-backdrop');
            var existingRing = document.querySelector('.cta-spotlight-ring');
            if (existingBackdrop) existingBackdrop.remove();
            if (existingRing) existingRing.remove();

            var backdrop = document.createElement('div');
            backdrop.className = 'cta-spotlight-backdrop';
            backdrop.setAttribute('aria-hidden', 'true');

            var ring = document.createElement('div');
            ring.className = 'cta-spotlight-ring';
            ring.setAttribute('aria-hidden', 'true');

            function updateHole() {
                var r = target.getBoundingClientRect();
                var pad = 8;
                var l = Math.max(0, r.left - pad);
                var t = Math.max(0, r.top - pad);
                var ri = Math.min(window.innerWidth, r.right + pad);
                var b = Math.min(window.innerHeight, r.bottom + pad);
                backdrop.style.clipPath = 'polygon(evenodd, 0 0, 100% 0, 100% 100%, 0 100%, 0 0, ' +
                    l + 'px ' + t + 'px, ' +
                    l + 'px ' + b + 'px, ' +
                    ri + 'px ' + b + 'px, ' +
                    ri + 'px ' + t + 'px, ' +
                    l + 'px ' + t + 'px)';
                ring.style.left = l + 'px';
                ring.style.top = t + 'px';
                ring.style.width = Math.max(0, ri - l) + 'px';
                ring.style.height = Math.max(0, b - t) + 'px';
            }

            updateHole();
            document.body.appendChild(backdrop);
            document.body.appendChild(ring);
            requestAnimationFrame(function () {
                backdrop.classList.add('is-visible');
                ring.classList.add('is-visible');
            });

            var cleaned = false;
            var cleanup = function () {
                if (cleaned) return;
                cleaned = true;
                window.removeEventListener('resize', updateHole);
                window.removeEventListener('scroll', cleanup);
                backdrop.removeEventListener('click', cleanup);
                backdrop.classList.remove('is-visible');
                ring.classList.remove('is-visible');
                setTimeout(function () {
                    if (backdrop.parentNode) backdrop.parentNode.removeChild(backdrop);
                    if (ring.parentNode) ring.parentNode.removeChild(ring);
                }, 260);
            };

            window.addEventListener('resize', updateHole, { passive: true });
            window.addEventListener('scroll', cleanup, { passive: true, once: true });
            backdrop.addEventListener('click', cleanup, { once: true });
            setTimeout(cleanup, 2200);
        };

        // Scroll-to-CTA helper, also reused by header.php.
        window.ukmiScrollToCta = function (targetId, sectionId) {
            const target = document.getElementById(targetId);
            if (!target) return false;
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const header = document.querySelector('.header');
            const headerHeight = header ? header.offsetHeight : 0;
            const rect = target.getBoundingClientRect();
            const vh = window.innerHeight || document.documentElement.clientHeight;
            const isFullyVisible = rect.width > 0 && rect.height > 0 && rect.top >= headerHeight && rect.bottom <= vh;

            if (isFullyVisible && !reduced && typeof window.ukmiSpotlightTarget === 'function') {
                window.ukmiSpotlightTarget(target);
            } else {
                const offset = headerHeight + 16;
                const top = rect.top + window.scrollY - offset;
                window.scrollTo({ top: Math.max(0, top), behavior: reduced ? 'auto' : 'smooth' });

                if (!reduced) {
                    setTimeout(() => {
                        target.classList.remove('cta-attention');
                        void target.offsetWidth;
                        target.classList.add('cta-attention');
                        setTimeout(() => target.classList.remove('cta-attention'), 3000);
                    }, 600);
                }
            }

            if (sectionId) {
                history.replaceState(null, '', '#' + sectionId);
            }
            target.setAttribute('tabindex', '-1');
            try {
                target.focus({ preventScroll: true });
            } catch (_) {
                target.focus();
            }
            return true;
        };

        // Delegated triggers for duplicate external links (nav header handled in header.php).
        document.addEventListener('click', (event) => {
            const trigger = event.target.closest('[data-scroll-cta]');
            if (!trigger || trigger.closest('#nav-actions')) return;
            const targetId = trigger.getAttribute('data-scroll-cta');
            const fallback = trigger.getAttribute('data-scroll-fallback') || '';
            if (window.ukmiScrollToCta(targetId, fallback.replace(/^#/, ''))) {
                event.preventDefault();
                return;
            }
            // Target card removed by admin: fall back to its section, else keep default navigation.
            const fallbackTarget = fallback ? document.querySelector(fallback) : null;
            if (fallbackTarget) {
                event.preventDefault();
                const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                const header = document.querySelector('.header');
                const offset = (header ? header.offsetHeight : 0) + 16;
                const top = fallbackTarget.getBoundingClientRect().top + window.scrollY - offset;
                window.scrollTo({ top: Math.max(0, top), behavior: reduced ? 'auto' : 'smooth' });
                history.replaceState(null, '', fallback);
            }
        });

        // Pulse the canonical CTA when landing with a hash (e.g. nav from /blog).
        window.addEventListener('load', () => {
            if (window.location.hash === '#program' && typeof window.ukmiOpenRandomDivision === 'function') {
                window.ukmiOpenRandomDivision();
                return;
            }
            const hashMap = { '#daftar': 'cta-daftar-primary', '#dokumentasi': 'doc-arsip-ig' };
            const pulseId = hashMap[window.location.hash];
            if (!pulseId) return;
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            const pulseTarget = document.getElementById(pulseId);
            if (!pulseTarget) return;
            setTimeout(() => {
                pulseTarget.classList.remove('cta-attention');
                void pulseTarget.offsetWidth;
                pulseTarget.classList.add('cta-attention');
                setTimeout(() => pulseTarget.classList.remove('cta-attention'), 3000);
            }, 900);
        });

        // Smooth scroll for in-page anchors (passive listener for INP)
        document.querySelectorAll('a[href^="#"]').forEach(link => {
            if (link.hasAttribute('data-scroll-cta')) return;
            link.addEventListener('click', (e) => {
                const targetId = link.getAttribute('href');
                const target = document.querySelector(targetId);
                if (target) {
                    e.preventDefault();
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });

        // Structured data for SEO
        const orgSchema = {
            '@context': 'https://schema.org',
            '@type': 'Organization',
            name: 'Unit Kegiatan Mahasiswa Islam Politeknik Negeri Medan',
            alternateName: 'UKMI Politeknik Negeri Medan',
            url: <?php echo json_encode($homeUrl, JSON_UNESCAPED_SLASHES); ?>,
            logo: <?php echo json_encode($logoAbsoluteUrl, JSON_UNESCAPED_SLASHES); ?>,
            sameAs: [
                'https://www.instagram.com/ukmipolmed/',
                'https://www.youtube.com/@UKMIPolmedTV',
                'https://web.facebook.com/ukmipolmedmedan/',
                'https://x.com/ukmipolmed',
                'https://www.linkedin.com/company/unit-kegiatan-mahasiswa-islam-ukmi-politeknik-negeri-medan',
                'https://forms.gle/e4e6egXHiRnyQVPV7'
            ],
            contactPoint: [{
                '@type': 'ContactPoint',
                contactType: 'student affairs',
                url: 'https://www.instagram.com/ukmipolmed/'
            }],
            parentOrganization: {
                '@type': 'CollegeOrUniversity',
                name: 'Politeknik Negeri Medan',
                url: 'https://polmed.ac.id'
            }
        };
        const ld = document.createElement('script');
        ld.type = 'application/ld+json';
        ld.textContent = JSON.stringify(orgSchema);
        document.head.appendChild(ld);

        function flipCard(card, onMidpoint) {
            if (!card) return;
            card.classList.add('flipping-out');
            setTimeout(() => {
                onMidpoint();
                card.classList.remove('flipping-out');
                card.classList.add('flipping-in');
                void card.offsetWidth;
                card.classList.remove('flipping-in');
            }, 280);
        }

        // Rotasi agenda pada kartu shortcut (satu kartu, bergantian jika lebih dari satu entri).
        const agendas = <?php echo json_encode($agendas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const tagEl = document.getElementById('agenda-tag');
        const titleEl = document.getElementById('agenda-title');
        const detailEl = document.getElementById('agenda-detail');
        const agendaCard = tagEl ? tagEl.closest('.agenda-rotator') : null;

        let agendaIndex = 0;
        function swapAgenda(next) {
            if (!tagEl || !titleEl || !detailEl || !agendaCard) return;
            flipCard(agendaCard, () => {
                tagEl.textContent = next.tag || '';
                titleEl.textContent = next.title || '';
                detailEl.textContent = next.detail || '';
            });
        }

        if (agendas.length > 1) {
            setInterval(() => {
                agendaIndex = (agendaIndex + 1) % agendas.length;
                swapAgenda(agendas[agendaIndex]);
            }, 5200);
        }

        // Thumbnail dokumentasi dari layanan eksternal: hilangkan gambar jika gagal dimuat.
        document.querySelectorAll('.doc-thumb').forEach((img) => {
            img.addEventListener('error', () => img.remove(), { once: true });
        });

        // Rotasi per kartu "Baca ini.." yang dibuat admin. Setiap kartu punya slide sendiri.
        document.querySelectorAll('.shortcut-rotator').forEach((card, cardIndex) => {
            let slides = [];
            try {
                slides = JSON.parse(card.dataset.slides || '[]');
            } catch (_) {
                slides = [];
            }
            if (!Array.isArray(slides)) return;
            slides = slides.slice(0, 2);
            if (slides.length < 2) return;
            const cardTag = card.querySelector('.shortcut-tag');
            const cardTitle = card.querySelector('.shortcut-title');
            const cardDetail = card.querySelector('.shortcut-detail');
            if (!cardTag || !cardTitle || !cardDetail) return;
            let slideIndex = 0;
            function swapSlide(next) {
                flipCard(card, () => {
                    cardTag.textContent = next.tag || '';
                    cardTitle.textContent = next.title || '';
                    cardDetail.textContent = next.detail || '';
                });
            }
            setInterval(() => {
                slideIndex = (slideIndex + 1) % slides.length;
                swapSlide(slides[slideIndex]);
            }, 5200 + (cardIndex * 900));
        });

        const heroCarousel = document.getElementById('hero-carousel');
        const heroPrev = document.getElementById('hero-prev');
        const heroNext = document.getElementById('hero-next');
        const heroEl = document.querySelector('.hero');
        const heroDots = document.getElementById('hero-dots');
        const heroDotButtons = heroDots ? Array.from(heroDots.querySelectorAll('.hero-dot')) : [];

        function updateHeroDots(activeIndex) {
            if (heroDotButtons.length === 0) return;
            heroDotButtons.forEach((btn, idx) => {
                const isActive = idx === activeIndex;
                btn.classList.toggle('is-active', isActive);
                btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
        }

        function updateHeroNav() {
            if (!heroCarousel) return;
            const maxScroll = heroCarousel.scrollWidth - heroCarousel.clientWidth;
            const current = Math.max(0, heroCarousel.scrollLeft);
            heroPrev && (heroPrev.disabled = current <= 4);
            heroNext && (heroNext.disabled = current >= (maxScroll - 4));
        }

        let heroWheelLockUntil = 0;

        function getHeroActiveIndex() {
            if (!heroCarousel) return 0;
            const slides = heroCarousel.querySelectorAll('.hero-slide');
            if (slides.length < 2) return 0;
            const rect = heroCarousel.getBoundingClientRect();
            const centerX = rect.left + (rect.width / 2);
            let activeIndex = 0;
            let minDist = Infinity;
            slides.forEach((slide, idx) => {
                const r = slide.getBoundingClientRect();
                const mid = (r.left + r.right) / 2;
                const d = Math.abs(mid - centerX);
                if (d < minDist) { minDist = d; activeIndex = idx; }
            });
            return activeIndex;
        }

        function scrollHero(direction) {
            if (!heroCarousel) return;
            const slides = heroCarousel.querySelectorAll('.hero-slide');
            if (!slides.length) return;
            const currentIndex = getHeroActiveIndex();
            const nextIndex = Math.max(0, Math.min(slides.length - 1, currentIndex + (direction > 0 ? 1 : -1)));
            const target = slides[nextIndex];
            if (!target) return;
            heroCarousel.scrollTo({ left: target.offsetLeft, behavior: 'smooth' });
        }

        // Mark the slide closest to the viewport centre so the partially
        // visible neighbour slides can be rendered as frosted glass.
        function updateHeroActive() {
            if (!heroCarousel) return;
            const slides = heroCarousel.querySelectorAll('.hero-slide');
            if (slides.length < 2) return;
            const rect = heroCarousel.getBoundingClientRect();
            const centerX = rect.left + (rect.width / 2);
            let active = slides[0];
            let activeIndex = 0;
            let minDist = Infinity;
            slides.forEach((slide, idx) => {
                const r = slide.getBoundingClientRect();
                const mid = (r.left + r.right) / 2;
                const d = Math.abs(mid - centerX);
                if (d < minDist) { minDist = d; active = slide; activeIndex = idx; }
            });
            slides.forEach(slide => slide.classList.toggle('is-active', slide === active));
            updateHeroDots(activeIndex);
            heroCarousel.classList.add('has-glass');
        }

        heroPrev?.addEventListener('click', () => scrollHero(-1));
        heroNext?.addEventListener('click', () => scrollHero(1));
        heroDotButtons.forEach((btn, idx) => {
            btn.addEventListener('click', () => {
                if (!heroCarousel) return;
                const slides = heroCarousel.querySelectorAll('.hero-slide');
                const target = slides[idx];
                if (!target) return;
                heroCarousel.scrollTo({ left: target.offsetLeft, behavior: 'smooth' });
            });
        });
        heroCarousel?.addEventListener('wheel', (e) => {
            if (Math.abs(e.deltaX) <= Math.abs(e.deltaY) || Math.abs(e.deltaX) < 12) return;
            e.preventDefault();
            const now = Date.now();
            if (now < heroWheelLockUntil) return;
            heroWheelLockUntil = now + 380;
            scrollHero(e.deltaX > 0 ? 1 : -1);
        }, { passive: false });
        if (heroCarousel) {
            let touchStartX = 0;
            let touchStartY = 0;
            let touchStartIndex = 0;
            let touchStartLeft = 0;
            let touchLockAxis = '';
            let touchLastDx = 0;

            heroCarousel.addEventListener('touchstart', (e) => {
                if (!e.touches || e.touches.length !== 1) return;
                const slides = heroCarousel.querySelectorAll('.hero-slide');
                if (!slides.length) return;
                touchStartX = e.touches[0].clientX;
                touchStartY = e.touches[0].clientY;
                touchStartIndex = getHeroActiveIndex();
                touchStartLeft = slides[touchStartIndex] ? slides[touchStartIndex].offsetLeft : heroCarousel.scrollLeft;
                touchLockAxis = '';
                touchLastDx = 0;
            }, { passive: true });

            heroCarousel.addEventListener('touchmove', (e) => {
                if (!e.touches || e.touches.length !== 1) return;
                const dx = e.touches[0].clientX - touchStartX;
                const dy = e.touches[0].clientY - touchStartY;
                if (!touchLockAxis && (Math.abs(dx) > 6 || Math.abs(dy) > 6)) {
                    touchLockAxis = Math.abs(dx) > Math.abs(dy) ? 'x' : 'y';
                    if (touchLockAxis === 'x') {
                        heroCarousel.style.scrollBehavior = 'auto';
                        heroCarousel.style.scrollSnapType = 'none';
                    }
                }
                if (touchLockAxis !== 'x') return;
                e.preventDefault();
                touchLastDx = dx;
                const slideW = Math.max(heroCarousel.clientWidth, 1);
                const clampedDx = Math.max(-slideW, Math.min(slideW, dx));
                heroCarousel.scrollLeft = Math.max(0, touchStartLeft - clampedDx);
            }, { passive: false });

            const finishHeroTouch = () => {
                if (touchLockAxis !== 'x') {
                    touchLockAxis = '';
                    return;
                }
                heroCarousel.style.scrollBehavior = '';
                heroCarousel.style.scrollSnapType = '';
                const slides = heroCarousel.querySelectorAll('.hero-slide');
                let targetIndex = touchStartIndex;
                if (Math.abs(touchLastDx) > 36) {
                    targetIndex = Math.max(0, Math.min(slides.length - 1, touchStartIndex + (touchLastDx < 0 ? 1 : -1)));
                }
                const target = slides[targetIndex];
                if (target) {
                    heroCarousel.scrollTo({ left: target.offsetLeft, behavior: 'smooth' });
                }
                touchLockAxis = '';
                touchLastDx = 0;
            };
            heroCarousel.addEventListener('touchend', finishHeroTouch, { passive: true });
            heroCarousel.addEventListener('touchcancel', finishHeroTouch, { passive: true });
        }
        heroCarousel?.addEventListener('scroll', () => {
            window.requestAnimationFrame(() => { updateHeroNav(); updateHeroActive(); updateHeroHeight(); });
        }, { passive: true });
        window.addEventListener('resize', () => { updateHeroNav(); updateHeroActive(); adaptHeroFrames(); updateHeroHeight(); });
        updateHeroNav();
        updateHeroActive();
        // set initial hero height to the active slide
        updateHeroHeight();

        // Make hero visual frames adapt to their actual content (image/iframe).
        function adaptHeroFrames() {
            const frames = document.querySelectorAll('.hero-visual-frame');
            if (!frames || frames.length === 0) return;
            frames.forEach(frame => {
                const img = frame.querySelector('img');
                const iframe = frame.querySelector('iframe');

                if (img) {
                    const applyImgRatio = () => {
                        const w = img.naturalWidth || img.width || 16;
                        const h = img.naturalHeight || img.height || 9;
                        if (w && h) {
                            frame.style.setProperty('aspect-ratio', `${w} / ${h}`);
                        }
                        img.style.width = '100%';
                        img.style.height = '100%';
                        img.style.objectFit = 'contain';
                        window.requestAnimationFrame(updateHeroHeight);
                    };
                    if (img.complete) applyImgRatio();
                    else img.addEventListener('load', applyImgRatio, { once: true });
                } else if (iframe) {
                    // try to infer aspect from attributes or data-aspect, otherwise fallback to 16/9
                    const aw = parseInt(iframe.getAttribute('width') || iframe.width || '', 10) || 0;
                    const ah = parseInt(iframe.getAttribute('height') || iframe.height || '', 10) || 0;
                    if (aw > 0 && ah > 0) {
                        frame.style.setProperty('aspect-ratio', `${aw} / ${ah}`);
                    } else if (iframe.dataset && iframe.dataset.aspect) {
                        frame.style.setProperty('aspect-ratio', iframe.dataset.aspect);
                    } else {
                        frame.style.setProperty('aspect-ratio', '16 / 9');
                    }
                    iframe.style.width = '100%';
                    iframe.style.height = '100%';
                    iframe.style.display = 'block';
                    window.requestAnimationFrame(updateHeroHeight);
                } else {
                    // no media -> remove explicit ratio to let layout flow
                    frame.style.removeProperty('aspect-ratio');
                    window.requestAnimationFrame(updateHeroHeight);
                }
            });
            window.requestAnimationFrame(() => {
                updateHeroNav();
                updateHeroActive();
                updateHeroHeight();
            });
        }

        // run once and on resize to adapt frames to content
        adaptHeroFrames();
        window.addEventListener('resize', adaptHeroFrames);

        // Lite YouTube facade: muat iframe youtube-nocookie hanya saat diklik
        document.addEventListener('click', (ev) => {
            const btn = ev.target && ev.target.closest ? ev.target.closest('.yt-lite') : null;
            if (!btn) return;
            const id = btn.getAttribute('data-yt-id') || '';
            if (!id) return;
            const title = btn.getAttribute('data-yt-title') || 'Video YouTube UKMI POLMED';
            const iframe = document.createElement('iframe');
            iframe.src = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(id)}?autoplay=1&rel=0`;
            iframe.title = title;
            iframe.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture');
            iframe.setAttribute('allowfullscreen', '');
            iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
            iframe.style.width = '100%';
            iframe.style.height = '100%';
            iframe.style.border = '0';
            iframe.style.display = 'block';
            btn.replaceWith(iframe);
            window.requestAnimationFrame(updateHeroHeight);
        });

        // adjust the .hero section height to match the currently visible slide
        function updateHeroHeight() {
            if (!heroCarousel || !heroEl) return;
            const slides = heroCarousel.querySelectorAll('.hero-slide');
            if (!slides || slides.length === 0) return;
            const carouselRect = heroCarousel.getBoundingClientRect();
            const centerX = carouselRect.left + (carouselRect.width / 2);
            let active = slides[0];
            let minDist = Infinity;
            slides.forEach(slide => {
                const rect = slide.getBoundingClientRect();
                if (rect.left <= centerX && rect.right >= centerX) {
                    active = slide;
                    minDist = 0;
                    return;
                }
                const mid = (rect.left + rect.right) / 2;
                const d = Math.abs(mid - centerX);
                if (d < minDist) { minDist = d; active = slide; }
            });

            const slideHeight = active.offsetHeight || active.getBoundingClientRect().height || 0;
            const style = window.getComputedStyle(heroEl);
            const pt = parseFloat(style.paddingTop) || 0;
            const pb = parseFloat(style.paddingBottom) || 0;
            const desired = Math.round(slideHeight);
            if (desired > 0) {
                heroCarousel.style.height = desired + 'px';
                heroEl.style.minHeight = Math.round(desired + pt + pb) + 'px';
            }
        }

        const sendInsight = (name) => window.ukmiSendInsight && window.ukmiSendInsight(name);

        window.addEventListener('load', () => {
            sendInsight('home_view');
        });

        document.querySelectorAll('[data-insight]').forEach(el => {
            el.addEventListener('click', () => sendInsight(el.getAttribute('data-insight')));
        });

        // Division program kerja modal & random division selector from "Program" nav link.
        <?php
        $divisionsForModal = array_map(static function ($div) {
            return [
                'name' => (string) ($div['name'] ?? 'Divisi'),
                'description' => (string) ($div['description'] ?? ''),
                'avatar' => s3_to_relative_url($div['avatar'] ?? ''),
                'programs' => is_array($div['programs'] ?? null) ? array_values($div['programs']) : [],
            ];
        }, $divisions);
        ?>
        const divisionData = <?php echo json_encode($divisionsForModal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const divisionCards = Array.from(document.querySelectorAll('.division-card-btn[data-division-index]'));
        const dpmOverlay = document.getElementById('division-program-modal');
        const dpmAvatar = document.getElementById('dpm-avatar');
        const dpmTitle = document.getElementById('dpm-title');
        const dpmDesc = document.getElementById('dpm-desc');
        const dpmBody = document.getElementById('dpm-body');
        const dpmClose = document.getElementById('dpm-close');
        let dpmPreviousFocus = null;

        function closeDivisionModal() {
            if (!dpmOverlay || dpmOverlay.hidden) return;
            dpmOverlay.classList.remove('is-open');
            document.body.style.overflow = '';
            window.setTimeout(() => {
                dpmOverlay.hidden = true;
                if (dpmPreviousFocus && typeof dpmPreviousFocus.focus === 'function') {
                    try { dpmPreviousFocus.focus(); } catch (_) {}
                }
                dpmPreviousFocus = null;
            }, 180);
        }

        function openDivisionModal(index) {
            const div = divisionData[index];
            if (!div || !dpmOverlay || !dpmTitle || !dpmDesc || !dpmBody || !dpmAvatar) return;
            sendInsight('divisi_open');
            dpmPreviousFocus = document.activeElement;
            dpmTitle.textContent = div.name || 'Divisi';
            dpmDesc.textContent = div.description || '';

            dpmAvatar.replaceChildren();
            dpmAvatar.classList.remove('division-avatar-fallback');
            if (div.avatar) {
                const img = document.createElement('img');
                img.src = div.avatar;
                img.alt = 'Avatar divisi ' + (div.name || '');
                dpmAvatar.appendChild(img);
            } else {
                dpmAvatar.classList.add('division-avatar-fallback');
                dpmAvatar.textContent = (div.name || 'D').charAt(0).toUpperCase();
            }

            dpmBody.replaceChildren();
            const programs = Array.isArray(div.programs) ? div.programs : [];
            if (programs.length === 0) {
                const empty = document.createElement('p');
                empty.className = 'dpm-empty';
                empty.textContent = 'Belum ada program kerja yang ditambahkan untuk divisi ini.';
                dpmBody.appendChild(empty);
            } else {
                const list = document.createElement('ol');
                list.className = 'dpm-program-list';
                programs.forEach((prog) => {
                    const li = document.createElement('li');
                    li.className = 'dpm-program-item';
                    const titleEl = document.createElement('strong');
                    titleEl.textContent = prog.title || 'Program Kerja';
                    li.appendChild(titleEl);
                    if (prog.description) {
                        const descEl = document.createElement('p');
                        descEl.textContent = prog.description;
                        li.appendChild(descEl);
                    }
                    list.appendChild(li);
                });
                dpmBody.appendChild(list);
            }

            dpmOverlay.hidden = false;
            document.body.style.overflow = 'hidden';
            window.requestAnimationFrame(() => {
                dpmOverlay.classList.add('is-open');
                if (dpmClose) dpmClose.focus();
            });
        }

        divisionCards.forEach((card) => {
            card.addEventListener('click', () => {
                const idx = parseInt(card.getAttribute('data-division-index') || '', 10);
                if (!Number.isNaN(idx)) openDivisionModal(idx);
            });
        });

        dpmClose?.addEventListener('click', closeDivisionModal);
        dpmOverlay?.addEventListener('mousedown', (event) => {
            if (event.target === dpmOverlay) closeDivisionModal();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && dpmOverlay && !dpmOverlay.hidden) {
                closeDivisionModal();
            }
        });

        window.ukmiOpenRandomDivision = function () {
            const section = document.getElementById('divisi');
            if (!section || divisionCards.length === 0) return;
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const header = document.querySelector('.header');
            const offset = (header ? header.offsetHeight : 0) + 16;
            const top = section.getBoundingClientRect().top + window.scrollY - offset;
            window.scrollTo({ top: Math.max(0, top), behavior: reduced ? 'auto' : 'smooth' });
            history.replaceState(null, '', '#program');

            const randomIdx = Math.floor(Math.random() * divisionCards.length);
            const chosenCard = divisionCards[randomIdx];
            if (!reduced && chosenCard) {
                chosenCard.classList.remove('cta-attention');
                void chosenCard.offsetWidth;
                chosenCard.classList.add('cta-attention');
                setTimeout(() => chosenCard.classList.remove('cta-attention'), 3000);
            }
            setTimeout(() => {
                openDivisionModal(randomIdx);
            }, reduced ? 0 : 450);
        };

    (function () {
        const marquee = document.querySelector('.docs-marquee[data-auto-scroll="1"]');
        if (!marquee) return;
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const track = marquee.querySelector('.docs-track');
        if (!track || track.children.length === 0) return;

        const originals = Array.from(track.children);
        const speed = Math.max(10, Math.min(200, Number(marquee.getAttribute('data-speed')) || 52));
        let singleSetWidth = 0;

        function measureSetWidth() {
            const first = originals[0];
            const last = originals[originals.length - 1];
            if (!first || !last) return 0;
            const style = window.getComputedStyle(track);
            const gap = parseFloat(style.columnGap || style.gap || '16') || 16;
            return (last.offsetLeft + last.offsetWidth) - first.offsetLeft + gap;
        }

        singleSetWidth = measureSetWidth();
        if (singleSetWidth <= 0) return;

        const minCopies = Math.max(1, Math.ceil((marquee.clientWidth + singleSetWidth) / singleSetWidth));
        for (let c = 0; c < minCopies; c++) {
            originals.forEach((node) => {
                const clone = node.cloneNode(true);
                clone.removeAttribute('id');
                clone.setAttribute('aria-hidden', 'true');
                clone.setAttribute('tabindex', '-1');
                clone.querySelectorAll('a, button').forEach((el) => {
                    el.setAttribute('tabindex', '-1');
                    el.setAttribute('aria-hidden', 'true');
                });
                track.appendChild(clone);
            });
        }

        let offset = 0;
        let lastTs = 0;
        let isHovered = false;
        let isFocused = false;
        let pointerActive = false;

        function normalizeOffset(val) {
            if (singleSetWidth <= 0) return 0;
            return ((val % singleSetWidth) + singleSetWidth) % singleSetWidth;
        }

        function applyOffset() {
            track.style.transform = 'translate3d(' + (-offset) + 'px, 0, 0)';
        }

        function step(ts) {
            if (!lastTs) lastTs = ts;
            const dt = Math.min(0.1, (ts - lastTs) / 1000);
            lastTs = ts;
            if (!(isHovered || isFocused || pointerActive) && singleSetWidth > 0) {
                offset = normalizeOffset(offset + dt * speed);
                applyOffset();
            }
            window.requestAnimationFrame(step);
        }

        marquee.addEventListener('mouseenter', () => { isHovered = true; });
        marquee.addEventListener('mouseleave', () => { isHovered = false; });
        marquee.addEventListener('focusin', () => { isFocused = true; });
        marquee.addEventListener('focusout', () => { isFocused = false; });
        marquee.addEventListener('dragstart', (e) => { e.preventDefault(); });

        let isPointerDown = false;
        let isDragging = false;
        let suppressClick = false;
        let activePointerId = null;
        let startX = 0;
        let startY = 0;
        let startOffset = 0;

        marquee.addEventListener('pointerdown', (e) => {
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            isPointerDown = true;
            isDragging = false;
            pointerActive = true;
            activePointerId = e.pointerId;
            startX = e.clientX;
            startY = e.clientY;
            startOffset = offset;
        });

        marquee.addEventListener('pointermove', (e) => {
            if (!isPointerDown || e.pointerId !== activePointerId) return;
            const dx = e.clientX - startX;
            const dy = e.clientY - startY;
            if (!isDragging && Math.abs(dx) > 6 && Math.abs(dx) > Math.abs(dy)) {
                isDragging = true;
                suppressClick = true;
                marquee.classList.add('is-dragging');
                try {
                    marquee.setPointerCapture(e.pointerId);
                } catch (_) {}
            }
            if (isDragging) {
                offset = normalizeOffset(startOffset - dx);
                applyOffset();
            }
        });

        function endPointerDrag(e) {
            if (!isPointerDown || e.pointerId !== activePointerId) return;
            isPointerDown = false;
            pointerActive = false;
            activePointerId = null;
            marquee.classList.remove('is-dragging');
            try {
                if (marquee.hasPointerCapture(e.pointerId)) {
                    marquee.releasePointerCapture(e.pointerId);
                }
            } catch (_) {}
            if (isDragging) {
                isDragging = false;
                setTimeout(() => { suppressClick = false; }, 0);
            }
        }

        marquee.addEventListener('pointerup', endPointerDrag);
        marquee.addEventListener('pointercancel', endPointerDrag);

        marquee.addEventListener('click', (e) => {
            if (!suppressClick) return;
            e.preventDefault();
            e.stopPropagation();
            suppressClick = false;
        }, true);

        marquee.addEventListener('wheel', (e) => {
            const isHorizontalSwipe = Math.abs(e.deltaX) > Math.abs(e.deltaY);
            const isShiftWheel = e.shiftKey && e.deltaY !== 0;
            if (!isHorizontalSwipe && !isShiftWheel) return;
            const delta = isHorizontalSwipe ? e.deltaX : e.deltaY;
            if (delta === 0) return;
            e.preventDefault();
            offset = normalizeOffset(offset + delta);
            applyOffset();
        }, { passive: false });

        window.addEventListener('resize', () => {
            const w = measureSetWidth();
            if (w > 0) {
                singleSetWidth = w;
                offset = normalizeOffset(offset);
                applyOffset();
            }
        });

        window.requestAnimationFrame(step);
    })();
    </script>
