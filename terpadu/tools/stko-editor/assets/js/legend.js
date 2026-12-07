/**
 * legend.js — Penempatan legenda otomatis bebas tabrakan (collision-free) pada kanvas A4 Landscape.
 */

export function createLegendElement(hasMultiplePages) {
    const legend = document.createElement('div');
    legend.className = 'paper-legend pos-br';

    let html = `
        <div class="paper-legend-title">Legenda</div>
        <div class="legend-item">
            <span class="legend-line-solid"></span>
            <span>Garis Komando</span>
        </div>
        <div class="legend-item">
            <span class="legend-line-dashed"></span>
            <span>Garis Koordinasi</span>
        </div>
    `;

    if (hasMultiplePages) {
        html += `
            <div class="legend-item">
                <span class="legend-circle">1</span>
                <span>Simbol Penghubung</span>
            </div>
        `;
    }

    legend.innerHTML = html;
    return legend;
}

function rectsOverlap(a, b) {
    return !(a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom);
}

/**
 * Tempatkan legenda di area kosong dengan urutan prioritas:
 * 1. Pojok Kanan Bawah
 * 2. Pojok Kiri Bawah
 * 3. Pojok Kanan Atas (di bawah header)
 * 4. Slot cadangan bagian bawah kertas (mengurangi tinggi area diagram)
 */
export function placeLegendCollisionFree(paperEl, diagramAreaEl, legendEl) {
    const svgEl = diagramAreaEl.querySelector('svg');
    if (!svgEl) {
        legendEl.className = 'paper-legend pos-br';
        return 'br';
    }

    const candidates = ['br', 'bl', 'tr'];
    const svgRect = svgEl.getBoundingClientRect();

    for (const pos of candidates) {
        legendEl.className = `paper-legend pos-${pos}`;
        const legRect = legendEl.getBoundingClientRect();
        if (!rectsOverlap(svgRect, legRect)) {
            return pos;
        }
    }

    // Fallback: slot cadangan di bawah diagram agar tidak tumpang tindih
    legendEl.className = 'paper-legend pos-slot';
    paperEl.appendChild(legendEl);
    return 'slot';
}
