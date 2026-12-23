/**
 * searchable-select.js — Custom Searchable Select Dropdown
 * Ringan, tanpa jQuery, mendukung pencarian responsif untuk elemen <select>
 */

function initSearchableSelect(selectElement) {
    if (!selectElement || selectElement.dataset.searchableInit === 'true') {
        return;
    }
    selectElement.dataset.searchableInit = 'true';
    selectElement.style.display = 'none';

    // Wrapper container
    const wrapper = document.createElement('div');
    wrapper.className = 'searchable-select-wrapper';

    // Trigger button
    const trigger = document.createElement('div');
    trigger.className = 'searchable-select-trigger';
    trigger.tabIndex = 0;
    
    const triggerText = document.createElement('span');
    triggerText.className = 'trigger-text';
    triggerText.textContent = selectElement.options[selectElement.selectedIndex]?.text || '-- Pilih --';
    
    const triggerArrow = document.createElement('span');
    triggerArrow.className = 'trigger-arrow';
    triggerArrow.innerHTML = '&#9662;';

    trigger.appendChild(triggerText);
    trigger.appendChild(triggerArrow);
    wrapper.appendChild(trigger);

    // Dropdown panel
    const panel = document.createElement('div');
    panel.className = 'searchable-select-panel';

    // Search input
    const searchInput = document.createElement('input');
    searchInput.type = 'text';
    searchInput.className = 'searchable-select-search';
    searchInput.placeholder = 'Cari pilihan...';
    panel.appendChild(searchInput);

    // Options list container
    const list = document.createElement('div');
    list.className = 'searchable-select-list';
    panel.appendChild(list);

    function renderOptions(filterText = '') {
        list.replaceChildren();
        const options = Array.from(selectElement.options);
        const lowerFilter = filterText.toLowerCase().trim();

        let visibleCount = 0;
        options.forEach(opt => {
            if (lowerFilter && !opt.text.toLowerCase().includes(lowerFilter)) {
                return;
            }
            visibleCount++;
            const item = document.createElement('div');
            item.className = 'searchable-select-item' + (opt.value === selectElement.value ? ' selected' : '');
            item.textContent = opt.text;
            item.dataset.value = opt.value;

            item.addEventListener('click', (e) => {
                e.stopPropagation();
                selectElement.value = opt.value;
                triggerText.textContent = opt.text;
                closeDropdown();
                selectElement.dispatchEvent(new Event('change', { bubbles: true }));
            });

            list.appendChild(item);
        });

        if (visibleCount === 0) {
            const empty = document.createElement('div');
            empty.className = 'searchable-select-empty';
            empty.textContent = 'Tidak ada hasil yang cocok';
            list.appendChild(empty);
        }
    }

function positionDropdownPanel(anchorEl, panelEl, listEl) {
    if (!anchorEl || !panelEl) return;
    panelEl.style.top = '';
    panelEl.style.bottom = '';
    if (listEl) listEl.style.maxHeight = '';
    const rect = anchorEl.getBoundingClientRect();
    const spaceBelow = Math.max(0, window.innerHeight - rect.bottom - 12);
    const spaceAbove = Math.max(0, rect.top - 12);
    const panelH = panelEl.offsetHeight || 260;
    const openUp = spaceBelow < panelH && spaceAbove > spaceBelow;
    if (openUp) {
        panelEl.style.top = 'auto';
        panelEl.style.bottom = 'calc(100% + 6px)';
        if (listEl) listEl.style.maxHeight = Math.max(110, Math.min(240, spaceAbove - 58)) + 'px';
    } else if (listEl && spaceBelow < panelH) {
        listEl.style.maxHeight = Math.max(110, Math.min(240, spaceBelow - 58)) + 'px';
    }
}

function openDropdown() {
        // Tutup dropdown lain
        document.querySelectorAll('.searchable-select-panel.active').forEach(p => p.classList.remove('active'));
        panel.classList.add('active');
        searchInput.value = '';
        renderOptions();
        positionDropdownPanel(trigger, panel, list);
        setTimeout(() => searchInput.focus(), 50);
    }

    function closeDropdown() {
        panel.classList.remove('active');
        panel.style.top = '';
        panel.style.bottom = '';
        list.style.maxHeight = '';
    }

    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        if (panel.classList.contains('active')) {
            closeDropdown();
        } else {
            openDropdown();
        }
    });

    searchInput.addEventListener('input', (e) => {
        renderOptions(e.target.value);
    });

    searchInput.addEventListener('click', (e) => {
        e.stopPropagation();
    });

    document.addEventListener('click', (e) => {
        if (!wrapper.contains(e.target)) {
            closeDropdown();
        }
    });

    wrapper.appendChild(panel);
    selectElement.parentNode.insertBefore(wrapper, selectElement.nextSibling);

    // Observer bila isi option diubah secara dinamis via JS
    const observer = new MutationObserver(() => {
        triggerText.textContent = selectElement.options[selectElement.selectedIndex]?.text || '-- Pilih --';
        renderOptions();
    });
    observer.observe(selectElement, { childList: true, subtree: true });

    return {
        update: () => {
            triggerText.textContent = selectElement.options[selectElement.selectedIndex]?.text || '-- Pilih --';
            renderOptions();
        }
    };
}

/**
 * initSearchableCombobox — Input teks dengan dropdown saran yang dapat dicari.
 * Pengguna tetap dapat mengetik nilai baru atau memilih dari daftar riwayat.
 */
function initSearchableCombobox(inputElement, items = []) {
    if (!inputElement || inputElement.dataset.comboboxInit === 'true') {
        return null;
    }
    inputElement.dataset.comboboxInit = 'true';

    const normalizedItems = (Array.isArray(items) ? items : [])
        .filter(item => item && typeof item.value === 'string' && item.value.trim() !== '')
        .map(item => ({
            value: item.value.trim(),
            count: Number(item.count || 0),
        }));

    const wrapper = document.createElement('div');
    wrapper.className = 'searchable-select-wrapper searchable-combobox-wrapper';

    const inputWrap = document.createElement('div');
    inputWrap.className = 'searchable-combobox-input-wrap';

    const parent = inputElement.parentNode;
    parent.insertBefore(wrapper, inputElement);
    inputWrap.appendChild(inputElement);

    const toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.className = 'searchable-combobox-toggle';
    toggleBtn.setAttribute('aria-label', 'Tampilkan daftar tempat');
    toggleBtn.innerHTML = '&#9662;';
    inputWrap.appendChild(toggleBtn);

    wrapper.appendChild(inputWrap);

    const panel = document.createElement('div');
    panel.className = 'searchable-select-panel';

    const list = document.createElement('div');
    list.className = 'searchable-select-list';
    panel.appendChild(list);
    wrapper.appendChild(panel);

    let highlightedIndex = -1;

    function getSelectableItems() {
        return Array.from(list.querySelectorAll('.searchable-select-item'));
    }

    function updateHighlight(nextIndex) {
        const optionEls = getSelectableItems();
        optionEls.forEach(el => el.classList.remove('highlighted'));
        if (optionEls.length === 0) {
            highlightedIndex = -1;
            return;
        }
        if (nextIndex < 0) nextIndex = optionEls.length - 1;
        if (nextIndex >= optionEls.length) nextIndex = 0;
        highlightedIndex = nextIndex;
        optionEls[highlightedIndex].classList.add('highlighted');
        optionEls[highlightedIndex].scrollIntoView({ block: 'nearest' });
    }

    function selectValue(val) {
        inputElement.value = val;
        closeDropdown();
        inputElement.dispatchEvent(new Event('input', { bubbles: true }));
        inputElement.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function renderOptions(showAll = false) {
        list.replaceChildren();
        highlightedIndex = -1;

        const rawQuery = inputElement.value.trim();
        const lowerQuery = rawQuery.toLowerCase();
        const exactMatch = normalizedItems.some(item => item.value.toLowerCase() === lowerQuery);
        const effectiveQuery = (showAll || exactMatch) ? '' : lowerQuery;

        const filtered = effectiveQuery
            ? normalizedItems.filter(item => item.value.toLowerCase().includes(effectiveQuery))
            : normalizedItems;

        filtered.forEach(item => {
            const el = document.createElement('div');
            el.className = 'searchable-select-item' + (item.value.toLowerCase() === lowerQuery ? ' selected' : '');
            el.dataset.value = item.value;

            const textSpan = document.createElement('span');
            textSpan.textContent = item.value;
            el.appendChild(textSpan);

            if (item.count > 0) {
                const badge = document.createElement('span');
                badge.className = 'searchable-combobox-badge';
                badge.textContent = `${item.count}x`;
                el.appendChild(badge);
            }

            el.addEventListener('click', (e) => {
                e.stopPropagation();
                selectValue(item.value);
            });

            list.appendChild(el);
        });

        if (filtered.length === 0) {
            if (rawQuery !== '') {
                const customEl = document.createElement('div');
                customEl.className = 'searchable-select-item searchable-combobox-custom';
                customEl.dataset.value = rawQuery;
                customEl.textContent = `Gunakan "${rawQuery}"`;
                customEl.addEventListener('click', (e) => {
                    e.stopPropagation();
                    closeDropdown();
                });
                list.appendChild(customEl);
            } else {
                const empty = document.createElement('div');
                empty.className = 'searchable-select-empty';
                empty.textContent = 'Belum ada riwayat tempat';
                list.appendChild(empty);
            }
        }
    }

    function openDropdown(showAll = false) {
        document.querySelectorAll('.searchable-select-panel.active').forEach(p => {
            if (p !== panel) p.classList.remove('active');
        });
        panel.classList.add('active');
        renderOptions(showAll);
    }

    function closeDropdown() {
        panel.classList.remove('active');
        highlightedIndex = -1;
    }

    inputElement.addEventListener('focus', () => {
        openDropdown(false);
    });

    inputElement.addEventListener('input', () => {
        openDropdown(false);
    });

    inputElement.addEventListener('keydown', (e) => {
        if (!panel.classList.contains('active')) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                openDropdown(true);
            }
            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            updateHighlight(highlightedIndex + 1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            updateHighlight(highlightedIndex - 1);
        } else if (e.key === 'Enter') {
            const optionEls = getSelectableItems();
            if (highlightedIndex >= 0 && optionEls[highlightedIndex]) {
                e.preventDefault();
                const val = optionEls[highlightedIndex].dataset.value;
                if (typeof val === 'string') {
                    selectValue(val);
                }
            } else {
                closeDropdown();
            }
        } else if (e.key === 'Escape') {
            closeDropdown();
        }
    });

    toggleBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        if (panel.classList.contains('active')) {
            closeDropdown();
        } else {
            openDropdown(true);
            inputElement.focus();
        }
    });

    document.addEventListener('click', (e) => {
        if (!wrapper.contains(e.target)) {
            closeDropdown();
        }
    });

    return {
        open: () => openDropdown(true),
        close: closeDropdown,
    };
}
