<?php
/**
 * src/birthday_reminder.php — Pengingat Ulang Tahun Mentor & Mentee
 */

declare(strict_types=1);

namespace Mentoring;

final class BirthdayReminder {
    public const SUSPEND_COOKIE = 'mai_birthday_suspend_until';
    public const MAX_SUSPEND_SECONDS = 604800; // 7 hari

    public static function getSuspendUntil(?int $now = null): ?int {
        $raw = $_COOKIE[self::SUSPEND_COOKIE] ?? '';
        if ($raw === '' || !ctype_digit((string)$raw)) {
            return null;
        }
        $until = (int)$raw;
        $current = $now ?? time();
        return $until > $current ? $until : null;
    }

    public static function isSuspended(?int $now = null): bool {
        return self::getSuspendUntil($now) !== null;
    }

    public static function setSuspend(int $seconds, ?int $now = null): int {
        if ($seconds <= 0 || $seconds > self::MAX_SUSPEND_SECONDS) {
            throw new \InvalidArgumentException('Durasi tunda harus antara 1 detik hingga maksimal 7 hari.');
        }
        $until = ($now ?? time()) + $seconds;
        if (!headers_sent()) {
            setcookie(self::SUSPEND_COOKIE, (string)$until, [
                'expires' => $until,
                'path' => '/',
                'samesite' => 'Lax',
                'httponly' => true,
            ]);
        }
        $_COOKIE[self::SUSPEND_COOKIE] = (string)$until;
        return $until;
    }

    public static function clearSuspend(): void {
        if (!headers_sent()) {
            setcookie(self::SUSPEND_COOKIE, '', [
                'expires' => time() - 3600,
                'path' => '/',
                'samesite' => 'Lax',
                'httponly' => true,
            ]);
        }
        unset($_COOKIE[self::SUSPEND_COOKIE]);
    }

    /**
     * Ambil daftar mentor & mentee aktif yang berulang tahun hari ini.
     *
     * @return list<array{id:string,nama_lengkap:string,role:string,usia:int,tanggal_lahir:string,nama_tim:string}>
     */
    public static function getTodayBirthdays(array $master, ?\DateTimeImmutable $today = null): array {
        $today ??= new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
        $todayMonth = (int)$today->format('n');
        $todayDay = (int)$today->format('j');
        $todayYear = (int)$today->format('Y');
        $isLeapYear = (int)$today->format('L') === 1;

        $teamMap = [];
        foreach ($master['teams'] ?? [] as $team) {
            if (!is_array($team)) {
                continue;
            }
            $teamId = (string)($team['id'] ?? '');
            $teamName = trim((string)($team['nama_tim'] ?? ''));
            if ($teamId !== '' && $teamName !== '') {
                $teamMap[$teamId] = $teamName;
            }
        }

        $results = [];

        foreach ($master['mentors'] ?? [] as $mentor) {
            if (!is_array($mentor)) {
                continue;
            }
            if (($mentor['status'] ?? 'Aktif') === 'Tidak Aktif') {
                continue;
            }
            $item = self::matchBirthday($mentor, 'Mentor', '', $todayYear, $todayMonth, $todayDay, $isLeapYear);
            if ($item !== null) {
                $results[] = $item;
            }
        }

        foreach ($master['mentees'] ?? [] as $mentee) {
            if (!is_array($mentee)) {
                continue;
            }
            if (($mentee['status_keaktifan'] ?? 'Aktif') === 'Tidak Aktif') {
                continue;
            }
            $timId = (string)($mentee['tim_id'] ?? '');
            $namaTim = $timId !== '' ? ($teamMap[$timId] ?? '') : '';
            $item = self::matchBirthday($mentee, 'Mentee', $namaTim, $todayYear, $todayMonth, $todayDay, $isLeapYear);
            if ($item !== null) {
                $results[] = $item;
            }
        }

        usort($results, static function (array $a, array $b): int {
            if ($a['role'] !== $b['role']) {
                return $a['role'] === 'Mentor' ? -1 : 1;
            }
            return strcasecmp($a['nama_lengkap'], $b['nama_lengkap']);
        });

        return $results;
    }

    /**
     * Render banner HTML pengingat ulang tahun. Mengembalikan string kosong bila tidak ada yang ultah
     * atau pengingat sedang ditunda.
     *
     * @param list<array{id:string,nama_lengkap:string,role:string,usia:int,tanggal_lahir:string,nama_tim:string}> $birthdays
     */
    public static function renderBanner(array $birthdays, string $detailUrl = 'ultah', bool $respectSuspend = true): string {
        if ($birthdays === [] || ($respectSuspend && self::isSuspended())) {
            return '';
        }

        $count = count($birthdays);
        if ($count > 1) {
            $href = htmlspecialchars($detailUrl, ENT_QUOTES, 'UTF-8');
            return '<a class="birthday-banner birthday-banner-link" href="' . $href . '" aria-label="Lihat semua yang berulang tahun hari ini">'
                . '<div class="birthday-banner-header" style="margin-bottom: 0;">'
                . '<div class="birthday-banner-title">'
                . '<span aria-hidden="true">🎂</span>'
                . '<span>Ada ' . $count . ' orang berulang tahun hari ini!</span>'
                . '</div>'
                . '</div>'
                . '</a>';
        }
        $countBadge = $count > 1
            ? '<span class="birthday-count">' . $count . '</span>'
            : '';

        $baseDetailUrl = strtok($detailUrl, '?') ?: $detailUrl;

        $itemsHtml = '';
        foreach ($birthdays as $person) {
            $name = htmlspecialchars($person['nama_lengkap'], ENT_QUOTES, 'UTF-8');
            $role = htmlspecialchars($person['role'], ENT_QUOTES, 'UTF-8');
            $usia = (int)$person['usia'];
            $teamHtml = $person['nama_tim'] !== ''
                ? '<span class="birthday-team">' . htmlspecialchars($person['nama_tim'], ENT_QUOTES, 'UTF-8') . '</span>'
                : '';
            $posterHref = htmlspecialchars($baseDetailUrl . '?action=poster&id=' . rawurlencode((string)$person['id']), ENT_QUOTES, 'UTF-8');
            $jpgFileName = htmlspecialchars(self::posterFileName($person['nama_lengkap'], 'jpg'), ENT_QUOTES, 'UTF-8');
            $svgFileName = htmlspecialchars(self::posterFileName($person['nama_lengkap'], 'svg'), ENT_QUOTES, 'UTF-8');

            $itemsHtml .= '<div class="birthday-item">'
                . '<div class="birthday-person">'
                . '<span class="birthday-name">' . $name . '</span>'
                . '<span class="birthday-meta">'
                . '<span class="birthday-role">' . $role . '</span>'
                . $teamHtml
                . '</span>'
                . '</div>'
                . '<div class="birthday-actions">'
                . '<span class="birthday-age">Usia ' . $usia . ' tahun</span>'
                . '<div class="birthday-download-wrap">'
                . '<button type="button" class="birthday-download-btn birthday-download-toggle" aria-haspopup="menu" aria-expanded="false" data-no-loading title="Unduh Poster Ucapan" aria-label="Unduh poster ucapan untuk ' . $name . '">'
                . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>'
                . '</button>'
                . '<div class="birthday-download-menu" role="menu" hidden>'
                . '<button type="button" class="birthday-download-option birthday-download-jpg" role="menuitem" data-poster-svg="' . $posterHref . '" data-poster-name="' . $jpgFileName . '" data-no-loading>Unduh JPG</button>'
                . '<a class="birthday-download-option" role="menuitem" href="' . $posterHref . '" download="' . $svgFileName . '" data-no-loading>Unduh SVG</a>'
                . '</div>'
                . '</div>'
                . '</div>'
                . '</div>';
        }

        return '<div id="birthday-reminder-banner" class="birthday-banner" role="region" aria-label="Pengingat Ulang Tahun">'
            . '<div class="birthday-banner-header">'
            . '<div class="birthday-banner-title">'
            . '<span aria-hidden="true">🎂</span>'
            . '<span>Pengingat Ulang Tahun Hari Ini</span>'
            . $countBadge
            . '</div>'
            . '<button type="button" id="birthday-minimize-btn" class="birthday-minimize-btn" aria-label="Minimize Pengingat Ulang Tahun Hari Ini" title="Minimize ke balon overlay">'
            . '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line></svg>'
            . '<span>Minimize</span>'
            . '</button>'
            . '</div>'
            . '<div class="birthday-list">' . $itemsHtml . '</div>'
            . '</div>'
            . '<button type="button" id="birthday-reminder-balloon" class="birthday-balloon" hidden aria-label="Buka Pengingat Ulang Tahun Hari Ini (' . $count . ')" title="Klik untuk membuka pengingat ulang tahun, geser untuk memindahkan">'
            . '<span aria-hidden="true" style="font-size: 1.15rem; line-height: 1;">🎂</span>'
            . '<span class="birthday-balloon-count">' . $count . '</span>'
            . '</button>'
            . '<script>'
            . '(function(){'
            . 'var banner=document.getElementById("birthday-reminder-banner");'
            . 'var minBtn=document.getElementById("birthday-minimize-btn");'
            . 'var balloon=document.getElementById("birthday-reminder-balloon");'
            . 'if(!banner||!minBtn||!balloon)return;'
            . 'var MIN_KEY="mai_birthday_banner_minimized";'
            . 'var POS_KEY="mai_birthday_balloon_pos";'
            . 'function recalcPagination(){'
            . 'if(typeof window.recalcAllPaginatedCards==="function"){'
            . 'requestAnimationFrame(function(){window.recalcAllPaginatedCards();});'
            . '}'
            . '}'
            . 'function clampPos(x,y){'
            . 'var r=balloon.getBoundingClientRect();'
            . 'var w=r.width||64;var h=r.height||56;'
            . 'var maxL=Math.max(8,window.innerWidth-w-8);'
            . 'var maxT=Math.max(8,window.innerHeight-h-8);'
            . 'var cx=Math.min(Math.max(8,x),maxL);'
            . 'var cy=Math.min(Math.max(8,y),maxT);'
            . 'balloon.style.left=cx+"px";balloon.style.top=cy+"px";'
            . 'balloon.style.right="auto";balloon.style.bottom="auto";'
            . 'return{x:cx,y:cy};'
            . '}'
            . 'function restorePos(){'
            . 'try{var raw=localStorage.getItem(POS_KEY);if(!raw)return;'
            . 'var p=JSON.parse(raw);'
            . 'if(p&&typeof p.x==="number"&&typeof p.y==="number")clampPos(p.x,p.y);'
            . '}catch(_){}'
            . '}'
            . 'function setMinimized(m){'
            . 'banner.hidden=m;balloon.hidden=!m;'
            . 'try{localStorage.setItem(MIN_KEY,m?"1":"0");}catch(_){}'
            . 'if(m)restorePos();'
            . 'recalcPagination();'
            . '}'
            . 'minBtn.addEventListener("click",function(){setMinimized(true);});'
            . 'var pid=null,sx=0,sy=0,sl=0,st=0,dragged=false,suppress=false;'
            . 'balloon.addEventListener("pointerdown",function(e){'
            . 'if(e.pointerType==="mouse"&&e.button!==0)return;'
            . 'var r=balloon.getBoundingClientRect();'
            . 'pid=e.pointerId;sx=e.clientX;sy=e.clientY;sl=r.left;st=r.top;dragged=false;'
            . 'try{balloon.setPointerCapture(e.pointerId);}catch(_){}'
            . '});'
            . 'balloon.addEventListener("pointermove",function(e){'
            . 'if(pid!==e.pointerId)return;'
            . 'var dx=e.clientX-sx,dy=e.clientY-sy;'
            . 'if(!dragged&&Math.hypot(dx,dy)>6){dragged=true;balloon.classList.add("is-dragging");}'
            . 'if(dragged)clampPos(sl+dx,st+dy);'
            . '});'
            . 'function endDrag(e){'
            . 'if(pid!==e.pointerId)return;'
            . 'try{balloon.releasePointerCapture(e.pointerId);}catch(_){}'
            . 'balloon.classList.remove("is-dragging");'
            . 'if(dragged){'
            . 'var r=balloon.getBoundingClientRect();'
            . 'var saved=clampPos(r.left,r.top);'
            . 'try{localStorage.setItem(POS_KEY,JSON.stringify(saved));}catch(_){}'
            . 'suppress=true;'
            . '}'
            . 'pid=null;dragged=false;'
            . '}'
            . 'balloon.addEventListener("pointerup",endDrag);'
            . 'balloon.addEventListener("pointercancel",endDrag);'
            . 'balloon.addEventListener("click",function(){'
            . 'if(suppress){suppress=false;return;}'
            . 'setMinimized(false);'
            . 'if(typeof banner.scrollIntoView==="function")banner.scrollIntoView({behavior:"smooth",block:"nearest"});'
            . '});'
            . 'window.addEventListener("resize",function(){'
            . 'if(!balloon.hidden&&balloon.style.left){'
            . 'var cx=parseFloat(balloon.style.left),cy=parseFloat(balloon.style.top);'
            . 'if(!Number.isNaN(cx)&&!Number.isNaN(cy))clampPos(cx,cy);'
            . '}'
            . '});'
            . 'try{if(localStorage.getItem(MIN_KEY)==="1")setMinimized(true);}catch(_){}'
            . '})();'
            . '</script>'
            . self::posterJpgScript();
    }

    private static function matchBirthday(
        array $row,
        string $role,
        string $namaTim,
        int $todayYear,
        int $todayMonth,
        int $todayDay,
        bool $isLeapYear
    ): ?array {
        $tgl = trim((string)($row['tanggal_lahir'] ?? ''));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tgl, $m)) {
            return null;
        }

        $birthYear = (int)$m[1];
        $birthMonth = (int)$m[2];
        $birthDay = (int)$m[3];
        if (!checkdate($birthMonth, $birthDay, $birthYear)) {
            return null;
        }

        $isMatch = ($birthMonth === $todayMonth && $birthDay === $todayDay)
            || (!$isLeapYear && $birthMonth === 2 && $birthDay === 29 && $todayMonth === 2 && $todayDay === 28);
        if (!$isMatch) {
            return null;
        }

        $usia = $todayYear - $birthYear;
        if ($usia < 0) {
            return null;
        }

        $nama = trim((string)($row['nama_lengkap'] ?? ''));
        if ($nama === '') {
            return null;
        }

        return [
            'id' => (string)($row['id'] ?? ''),
            'nama_lengkap' => $nama,
            'role' => $role,
            'usia' => $usia,
            'tanggal_lahir' => $tgl,
            'nama_tim' => $namaTim,
        ];
    }

    public static function posterFileName(string $namaLengkap, string $ext = 'svg'): string {
        $slug = preg_replace('/[^A-Za-z0-9]+/', '-', trim($namaLengkap)) ?? '';
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'Penerima';
        }
        $safeExt = strtolower(trim($ext)) === 'jpg' ? 'jpg' : 'svg';
        return 'Poster-Ultah-' . $slug . '-A4.' . $safeExt;
    }

    /**
     * Skrip klien untuk mengonversi poster SVG ke JPG ringan (kompatibel WhatsApp Mobile).
     */
    public static function posterJpgScript(): string {
        return '<script>'
            . '(function(){'
            . 'if(window.__maiBirthdayJpgBound)return;'
            . 'window.__maiBirthdayJpgBound=true;'
            . 'function closeMenus(except){'
            . 'var menus=document.querySelectorAll(".birthday-download-menu:not([hidden])");'
            . 'menus.forEach(function(m){'
            . 'if(m===except)return;'
            . 'm.hidden=true;'
            . 'var w=m.closest(".birthday-download-wrap");'
            . 'var t=w?w.querySelector(".birthday-download-toggle"):null;'
            . 'if(t)t.setAttribute("aria-expanded","false");'
            . '});'
            . '}'
            . 'document.addEventListener("keydown",function(e){if(e.key==="Escape")closeMenus(null);});'
            . 'document.addEventListener("click",function(e){'
            . 'var toggle=e.target&&e.target.closest?e.target.closest(".birthday-download-toggle"):null;'
            . 'if(toggle){'
            . 'e.preventDefault();'
            . 'var wrap=toggle.closest(".birthday-download-wrap");'
            . 'var menu=wrap?wrap.querySelector(".birthday-download-menu"):null;'
            . 'if(!menu)return;'
            . 'var willOpen=menu.hidden;'
            . 'closeMenus(willOpen?menu:null);'
            . 'menu.hidden=!willOpen;'
            . 'toggle.setAttribute("aria-expanded",willOpen?"true":"false");'
            . 'return;'
            . '}'
            . 'var svgOpt=e.target&&e.target.closest?e.target.closest("a.birthday-download-option"):null;'
            . 'if(svgOpt){closeMenus(null);return;}'
            . 'var btn=e.target&&e.target.closest?e.target.closest(".birthday-download-jpg"):null;'
            . 'if(!btn){closeMenus(null);return;}'
            . 'if(btn.disabled)return;'
            . 'closeMenus(null);'
            . 'e.preventDefault();'
            . 'var svgUrl=btn.getAttribute("data-poster-svg")||"";'
            . 'var fileName=btn.getAttribute("data-poster-name")||"Poster-Ultah-A4.jpg";'
            . 'if(!svgUrl)return;'
            . 'var prevHtml=btn.innerHTML;'
            . 'btn.disabled=true;'
            . 'btn.textContent="...";'
            . 'fetch(svgUrl,{credentials:"same-origin"})'
            . '.then(function(res){if(!res.ok)throw new Error("HTTP "+res.status);var ct=(res.headers.get("Content-Type")||"").toLowerCase();if(ct.indexOf("image/svg+xml")===-1)throw new Error("Bukan SVG");return res.text();})'
            . '.then(function(svgText){'
            . 'if(svgText.indexOf("<svg")===-1)throw new Error("Format SVG tidak valid");'
            . 'return new Promise(function(resolve,reject){'
            . 'var blob=new Blob([svgText],{type:"image/svg+xml;charset=utf-8"});'
            . 'var url=URL.createObjectURL(blob);'
            . 'var img=new Image();'
            . 'img.onload=function(){'
            . 'try{'
            . 'var c=document.createElement("canvas");'
            . 'c.width=1191;c.height=1684;'
            . 'var ctx=c.getContext("2d");'
            . 'ctx.fillStyle="#0f172a";ctx.fillRect(0,0,c.width,c.height);'
            . 'ctx.drawImage(img,0,0,c.width,c.height);'
            . 'URL.revokeObjectURL(url);'
            . 'c.toBlob(function(jpgBlob){if(jpgBlob)resolve(jpgBlob);else reject(new Error("Canvas export gagal"));},"image/jpeg",0.84);'
            . '}catch(err){URL.revokeObjectURL(url);reject(err);}'
            . '};'
            . 'img.onerror=function(){URL.revokeObjectURL(url);reject(new Error("Gagal merender SVG"));};'
            . 'img.src=url;'
            . '});'
            . '})'
            . '.then(function(jpgBlob){'
            . 'var dlUrl=URL.createObjectURL(jpgBlob);'
            . 'var a=document.createElement("a");'
            . 'a.href=dlUrl;a.download=fileName;'
            . 'document.body.appendChild(a);a.click();a.remove();'
            . 'setTimeout(function(){URL.revokeObjectURL(dlUrl);},1500);'
            . '})'
            . '.catch(function(){'
            . 'var msg="Gagal membuat poster JPG. Silakan coba unduh versi SVG.";'
            . 'if(window.UkmiModal&&typeof window.UkmiModal.error==="function"){window.UkmiModal.error(msg,"Gagal Unduh Poster");}'
            . '})'
            . '.finally(function(){btn.disabled=false;btn.innerHTML=prevHtml;});'
            . '});'
            . '})();'
            . '</script>';
    }

    /**
     * Bangun poster ucapan ulang tahun berukuran A4 potret (210mm x 297mm) dalam format SVG.
     *
     * @param array{id:string,nama_lengkap:string,role:string,usia:int,tanggal_lahir:string,nama_tim:string} $person
     */
    public static function buildPosterSvg(array $person, string $tanggalLabel): string {
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $nama = trim((string)($person['nama_lengkap'] ?? 'Sahabat MAI'));
        $role = trim((string)($person['role'] ?? 'Mentee'));
        $tim = trim((string)($person['nama_tim'] ?? ''));
        $usia = (int)($person['usia'] ?? 0);

        $nameLen = function_exists('mb_strlen') ? mb_strlen($nama, 'UTF-8') : strlen($nama);
        $nameFontSize = $nameLen > 28 ? 30 : ($nameLen > 20 ? 36 : 44);
        $subMeta = $tim !== '' ? ($role . ' • ' . $tim) : $role;

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" width="210mm" height="297mm" viewBox="0 0 794 1123">'
            . '<defs>'
            . '<linearGradient id="bgGrad" x1="0%" y1="0%" x2="100%" y2="100%">'
            . '<stop offset="0%" stop-color="#0f172a"/>'
            . '<stop offset="55%" stop-color="#1e293b"/>'
            . '<stop offset="100%" stop-color="#064e3b"/>'
            . '</linearGradient>'
            . '<linearGradient id="goldGrad" x1="0%" y1="0%" x2="100%" y2="0%">'
            . '<stop offset="0%" stop-color="#f59e0b"/>'
            . '<stop offset="50%" stop-color="#fde68a"/>'
            . '<stop offset="100%" stop-color="#f59e0b"/>'
            . '</linearGradient>'
            . '</defs>'
            . '<rect width="794" height="1123" fill="url(#bgGrad)"/>'
            . '<circle cx="110" cy="140" r="160" fill="#10b981" fill-opacity="0.08"/>'
            . '<circle cx="690" cy="980" r="210" fill="#f59e0b" fill-opacity="0.08"/>'
            . '<rect x="36" y="36" width="722" height="1051" rx="28" fill="none" stroke="url(#goldGrad)" stroke-width="3" stroke-opacity="0.85"/>'
            . '<rect x="52" y="52" width="690" height="1019" rx="20" fill="none" stroke="#94a3b8" stroke-width="1" stroke-opacity="0.3"/>'
            . '<text x="397" y="135" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, Arial, sans-serif" font-size="16" font-weight="700" letter-spacing="4" fill="#6ee7b7">UKMI POLMED • MENTORING AGAMA ISLAM</text>'
            . '<line x1="250" y1="158" x2="544" y2="158" stroke="url(#goldGrad)" stroke-width="2" stroke-opacity="0.7"/>'
            . '<text x="397" y="255" text-anchor="middle" font-family="Georgia, Times New Roman, serif" font-size="48" font-weight="700" fill="#fde68a">Barakallahu Fii Umrik</text>'
            . '<text x="397" y="302" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, Arial, sans-serif" font-size="22" font-weight="600" fill="#cbd5e1">Selamat Milad ke-' . $usia . ' Tahun</text>'
            . '<rect x="120" y="365" width="554" height="230" rx="24" fill="#0f172a" fill-opacity="0.55" stroke="#10b981" stroke-width="2" stroke-opacity="0.65"/>'
            . '<text x="397" y="415" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, Arial, sans-serif" font-size="14" font-weight="700" letter-spacing="3" fill="#94a3b8">UCAPAN HADIAH UNTUK</text>'
            . '<text x="397" y="485" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, Arial, sans-serif" font-size="' . $nameFontSize . '" font-weight="700" fill="#ffffff">' . $esc($nama) . '</text>'
            . '<text x="397" y="545" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, Arial, sans-serif" font-size="20" font-weight="600" fill="#34d399">' . $esc($subMeta) . '</text>'
            . '<text x="397" y="690" text-anchor="middle" font-family="Georgia, Times New Roman, serif" font-size="22" font-style="italic" fill="#e2e8f0">"Semoga Allah memberkahi usiamu, melapangkan rezekimu,</text>'
            . '<text x="397" y="726" text-anchor="middle" font-family="Georgia, Times New Roman, serif" font-size="22" font-style="italic" fill="#e2e8f0">menguatkan langkahmu dalam ketaatan dan dakwah,</text>'
            . '<text x="397" y="762" text-anchor="middle" font-family="Georgia, Times New Roman, serif" font-size="22" font-style="italic" fill="#e2e8f0">serta menjadikanmu pribadi yang bermanfaat bagi sesama."</text>'
            . '<rect x="257" y="835" width="280" height="48" rx="24" fill="#10b981" fill-opacity="0.18" stroke="#34d399" stroke-width="1.5"/>'
            . '<text x="397" y="866" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, Arial, sans-serif" font-size="18" font-weight="700" fill="#6ee7b7">' . $esc($tanggalLabel) . '</text>'
            . '<text x="397" y="1010" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, Arial, sans-serif" font-size="15" font-weight="600" fill="#94a3b8">Keluarga Besar Mentoring Agama Islam (MAI) UKMI Polmed</text>'
            . '</svg>';
    }
}
