<section class="ha-scanner-edit" wire:key="edit-scanned-{{ $scannedAsset->id }}" aria-labelledby="scan-edit-heading">
    <h3 id="scan-edit-heading">Edit Detail &amp; Foto Fisik</h3>
    <form wire:submit="saveDetails">
        {{ $this->form }}
        <input x-ref="capture" type="file" accept="image/*" capture="environment" multiple class="sr-only" @change="capturePhotos($event)" tabindex="-1" aria-label="Ambil foto aset" />
        <button type="button" class="ha-scanner-secondary ha-scanner-wide" @click="$refs.capture.click()">
            <x-filament::icon icon="heroicon-o-camera" /> Ambil Foto dari Kamera
        </button>
        <p class="ha-scanner-helper">Atau gunakan tombol upload di atas untuk memilih dari galeri.</p>
        <p class="ha-camera-message" x-cloak x-show="photoError" x-text="photoError" role="alert"></p>
        <x-filament::button type="submit" class="ha-scanner-wide" wire:loading.attr="disabled" wire:target="saveDetails">Simpan Perubahan</x-filament::button>
    </form>
</section>
