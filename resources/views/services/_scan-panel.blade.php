{{-- "Scan with my phone": used inside an x-data="scanPanel(...)" (app.js), by the report and by every "Other documents" row. --}}
<div class="scan-panel" x-cloak x-show="copy === 'scanned'">
    <button type="button" class="btn btn-secondary" data-scan-start x-show="!open" @click="start()" :disabled="busy">
        <x-icon name="phone" /> Scan with my phone
    </button>
    <p class="scan-error" role="alert" x-show="error && !open" x-text="error"></p>

    <div class="scan-box" x-show="open" x-motion.unfold role="group" aria-label="Scan with my phone">
        <div class="scan-qr" x-show="qr">
            <div class="scan-qr-image" x-html="qr" aria-hidden="true"></div>
            <div>
                <p>Scan this with your phone's camera. The link works for {{ (int) config('extrack.scan.open_minutes') }} minutes.</p>
                <p class="scan-link"><a :href="url" x-text="url" target="_blank" rel="noopener"></a></p>
                <p class="callout callout-warning" x-show="localhost">Phones can't open localhost. Set PHONE_SCAN_URL to this computer's network address.</p>
            </div>
        </div>

        <p class="scan-status" x-ref="status" role="status" aria-live="polite" x-text="message"></p>
        <p class="scan-note" x-show="chosen && pages > 0">The file you chose will be used, not the scanned pages.</p>
        <p class="scan-error" role="alert" x-show="error" x-text="error"></p>

        <div class="scan-actions">
            <button type="button" class="btn btn-ghost" @click="startOver()" :disabled="busy">Start over</button>
            <button type="button" class="btn btn-ghost" @click="cancel()" :disabled="busy">Cancel</button>
        </div>
    </div>
</div>
