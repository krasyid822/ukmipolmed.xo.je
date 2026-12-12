<?php
/**
 * src/biometric_gate.php — Komponen bersama Biometric Gate (Blocker + Modal).
 * Dipakai oleh index.php (input laporan) dan waiting.php (pendaftar menunggu).
 */

declare(strict_types=1);

if (!function_exists('mentoring_biometric_gate')) {
    /**
     * Render #biometricBlocker dan #biometricModal.
     *
     * @param array{
     *   title?: string,
     *   description?: string,
     *   patternDesc?: string,
     *   identitiesLabel?: string
     * } $options
     */
    function mentoring_biometric_gate(array $options = []): void
    {
        $title = (string)($options['title'] ?? 'Verifikasi Akses Laporan');
        $description = (string)($options['description'] ?? 'Halaman input laporan mentoring dilindungi data biometrik. Verifikasi terlebih dahulu sebelum mengisi formulir.');
        $patternDesc = (string)($options['patternDesc'] ?? 'Pilih identitas lalu gambar pola');
        $identitiesLabel = (string)($options['identitiesLabel'] ?? 'Pilih Identitas');
        $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        ?>
<!-- Blocker yang menutupi halaman hingga verifikasi biometrik lulus -->
<div id="biometricBlocker" class="biometric-blocker">
    <div class="biometric-blocker-backdrop"></div>
</div>

<!-- Modal verifikasi biometrik -->
<div class="biometric-modal" id="biometricModal" aria-hidden="true">
    <div class="biometric-modal-box">
        <div class="biometric-modal-header">
            <div class="biometric-modal-icon">🔐</div>
            <div class="biometric-modal-heading">
                <h3 class="biometric-modal-title"><?= $h($title) ?></h3>
                <p class="biometric-modal-desc"><?= $h($description) ?></p>
            </div>
        </div>

        <div class="biometric-modal-body">
            <!-- Status: pilih metode verifikasi (Pola 3x3 vs Biometrik / Passkey) -->
            <div class="biometric-step" id="bioStateChoice" style="display:none;">
                <div class="biometric-step-label">Pilih Metode Verifikasi</div>
                <div class="biometric-choice-grid">
                    <button type="button" class="biometric-choice-card" id="bioChoicePattern">
                        <span class="biometric-choice-badge" id="bioBadgePattern" style="display:none;">Terakhir dipakai</span>
                        <span class="biometric-choice-icon">🔢</span>
                        <span class="biometric-choice-title">Pola 3×3</span>
                        <span class="biometric-choice-desc"><?= $h($patternDesc) ?></span>
                    </button>
                    <button type="button" class="biometric-choice-card" id="bioChoiceWebauthn">
                        <span class="biometric-choice-badge" id="bioBadgeWebauthn" style="display:none;">Terakhir dipakai</span>
                        <span class="biometric-choice-icon">👆</span>
                        <span class="biometric-choice-title">Biometrik / Passkey</span>
                        <span class="biometric-choice-desc" id="bioChoiceWebauthnDesc">Sidik jari / wajah (tanpa pilih nama)</span>
                    </button>
                </div>
                <p class="biometric-hint" id="bioChoiceHint"></p>
            </div>

            <!-- Status: pilih identitas -->
            <div class="biometric-step" id="bioStateIdentities" style="display:none;">
                <div class="biometric-step-label"><?= $h($identitiesLabel) ?></div>
                <div id="bioIdentities" class="biometric-identities"></div>
                <p class="biometric-hint" id="bioIdentitiesHint"></p>
            </div>

            <!-- Status: proses verifikasi (sensor atau pola) -->
            <div class="biometric-step" id="bioStateMethod" style="display:none;">
                <div class="biometric-step-label" id="bioMethodLabel">Verifikasi Biometrik</div>
                <div id="bioMethods"></div>
                <div id="bioWebauthnHint" class="biometric-hint" style="display:none;">Menunggu respons sensor biometrik perangkat...</div>
            </div>

            <!-- Status: mencocokkan siapa yang terverifikasi -->
            <div class="biometric-step" id="bioStateMatched" style="display:none;">
                <div class="biometric-matched">
                    <div class="biometric-matched-icon">✓</div>
                    <div class="biometric-matched-text">
                        <div style="font-weight:700;color:#f1f5f9;">Verifikasi berhasil</div>
                        <div style="font-size:0.86rem;color:var(--text-muted);" id="bioMatchedName">—</div>
                    </div>
                </div>
            </div>

            <div id="bioResult" class="biometric-result" style="display:none;"></div>
        </div>

        <div class="biometric-modal-footer">
            <button type="button" class="biometric-btn biometric-btn-back" id="bioBtnBack" style="display:none;">Kembali</button>
            <p class="biometric-hint biometric-hint-help">Belum terdaftar biometrik? Hubungi admin melalui <b>Data Master → Pengaturan</b> untuk membuat link pendaftaran sekali pakai.</p>
        </div>
    </div>
</div>
        <?php
    }
}
