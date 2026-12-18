<section class="ha-scanner-card" aria-labelledby="scan-heading">
    <div class="ha-scanner-card-heading">
        <h2 id="scan-heading">Pindai kode batang</h2>
        <span class="ha-camera-badge" :data-state="cameraState" role="status" x-text="cameraLabel">Kamera tidak aktif</span>
    </div>

    <div class="ha-camera-area" :class="{ 'is-live': cameraState === 'active' }">
        <div class="ha-camera-placeholder" x-show="cameraState !== 'active'">
            <x-filament::icon icon="heroicon-o-qr-code" x-show="cameraState !== 'loading'" />
            <span class="ha-scanner-spinner" x-cloak x-show="cameraState === 'loading'" aria-hidden="true"></span>
            <p x-text="cameraState === 'loading' ? 'Membuka kamera...' : 'Kamera belum aktif'">Kamera belum aktif</p>
            <button type="button" class="ha-scanner-primary" @click="startScanner()" :disabled="cameraStartPending || stopping" x-show="cameraState !== 'loading'">Aktifkan Kamera</button>
            <button type="button" class="ha-scanner-secondary" @click="stopScanner()" x-cloak x-show="cameraState === 'loading'">Batalkan</button>
        </div>
        <div class="ha-camera-preview" wire:ignore x-show="cameraState === 'loading' || cameraState === 'active'" x-cloak>
            <div x-ref="reader" id="asset-scanner-reader-{{ $this->getId() }}"></div>
        </div>
        <div class="ha-camera-guide" x-cloak x-show="cameraState === 'active'" aria-hidden="true">
            <span></span><span></span><span></span><span></span>
        </div>
    </div>

    <div class="ha-camera-controls" x-cloak x-show="cameraState === 'active'">
        <p>Arahkan kamera ke kode batang aset.</p>
        <div>
            <button type="button" class="ha-scanner-secondary" x-show="torchSupported" @click="toggleTorch()" :aria-pressed="torchOn" x-text="torchOn ? 'Matikan lampu' : 'Nyalakan lampu'"></button>
            <button type="button" class="ha-scanner-secondary" @click="stopScanner()">Nonaktifkan Kamera</button>
        </div>
    </div>
    <p class="ha-camera-message" x-cloak x-show="cameraMessage" x-text="cameraMessage" role="status"></p>

    <div class="ha-scanner-usb">
        <label for="usb-scanner-input">Atau pakai pemindai USB</label>
        <input id="usb-scanner-input" type="text" x-model="barcode" @keydown.enter.prevent="submitBarcode()"
            placeholder="Pindai atau ketik kode batang..." autocomplete="off" spellcheck="false" autocapitalize="off"
            maxlength="255" aria-describedby="usb-scanner-help" />
        <p id="usb-scanner-help">Pemindai USB akan mengisi kode batang secara otomatis.</p>
    </div>
</section>
