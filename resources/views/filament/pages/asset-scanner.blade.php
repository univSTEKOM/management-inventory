<x-filament-panels::page>
    <div class="ha-asset-scanner"
        x-load
        x-load-src="{{ \Illuminate\Support\Facades\Vite::asset('resources/js/asset-scanner.js') }}"
        x-data="assetScanner($wire)"
        @confirm-scanner-photo-removal.stop="requestPhotoRemoval($event.detail)"
        @modal-closed.window="if ($event.detail.id === 'scanner-photo-removal') finishPhotoRemoval(false)">
        <header class="ha-scanner-header">
            <x-filament::icon icon="heroicon-o-qr-code" />
            <div><h1>Scanner Aset</h1><p>Pindai kode batang untuk menemukan aset.</p></div>
        </header>

        <ol class="ha-scanner-steps" aria-label="Panduan pemindaian">
            <li><span aria-hidden="true">1</span>Pilih kamera atau USB</li>
            <li><span aria-hidden="true">2</span>Pindai kode batang</li>
            <li><span aria-hidden="true">3</span>Cek data aset</li>
        </ol>

        <div class="ha-scanner-layout">
            @include('filament.pages.asset-scanner.scan-panel')

            @include('filament.pages.asset-scanner.result-panel')
        </div>

        @include('filament.pages.asset-scanner.photo-removal-modal')
    </div>
</x-filament-panels::page>
