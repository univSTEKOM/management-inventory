<section class="ha-scanner-card ha-scanner-results" aria-labelledby="scan-results-heading" :aria-busy="searching">
    <h2 id="scan-results-heading">Hasil pemindaian</h2>
    <div class="ha-scanner-result-panel" x-cloak x-show="searching" role="status">
        <span class="ha-scanner-spinner" aria-hidden="true"></span>
        <h3>Mencari data aset...</h3><p>Mohon tunggu sebentar.</p>
    </div>
    <div x-cloak x-show="!searching && requestError" class="ha-scanner-result-panel is-error" role="alert">
        <x-filament::icon icon="heroicon-o-exclamation-circle" />
        <h3>Gagal memuat data aset</h3><p x-text="requestError"></p>
        <button type="button" class="ha-scanner-secondary" @click="submitBarcode(lastSubmitted, true)">Coba lagi</button>
    </div>

    <div x-show="!searching && !requestError">
        <div @class([
            'ha-scanner-result-panel',
            'is-success' => $scanState === 'found',
            'is-error' => $scanState === 'error',
            'is-warning' => $scanError && ! in_array($scanState, ['found', 'error']),
        ]) role="status" aria-live="polite" aria-atomic="true">
            @if ($scannedAsset)
                <x-filament::icon icon="heroicon-o-check-circle" />
                <h3>Aset ditemukan</h3><p>Data aset berhasil ditampilkan.</p>
            @elseif ($scanState === 'error')
                <x-filament::icon icon="heroicon-o-exclamation-circle" />
                <h3>Gagal memuat data aset</h3><p>{{ $scanError }}</p>
                <button type="button" class="ha-scanner-secondary" @click="submitBarcode(lastSubmitted, true)">Coba lagi</button>
            @elseif ($scanError)
                <x-filament::icon icon="heroicon-o-exclamation-triangle" />
                <h3>
                    @switch($scanState)
                        @case('deleted') Aset telah dihapus @break
                        @case('invalid') Kode batang tidak valid @break
                        @default Aset tidak ditemukan
                    @endswitch
                </h3>
                <p>{{ $scanError }}</p>
            @else
                <x-filament::icon icon="heroicon-o-qr-code" />
                <h3>Belum ada hasil scan</h3><p>Informasi aset akan muncul di bawah ini.</p>
            @endif
        </div>

        <dl class="ha-scanner-fields">
            <div><dt>Nama aset</dt><dd>{{ $scannedAsset?->name ?? '-' }}</dd></div>
            <div><dt>Kode batang</dt><dd>{{ $scannedAsset?->barcode ?? '-' }}</dd></div>
            <div><dt>Lokasi</dt><dd>{{ $scannedAsset ? (collect([$scannedAsset->campus?->name, $scannedAsset->location?->name])->filter()->join(' → ') ?: '-') : '-' }}</dd></div>
            <div><dt>Kondisi</dt><dd>{{ \App\Filament\Inventory\Forms\AssetScannerForm::CONDITIONS[$scannedAsset?->kondisi] ?? $scannedAsset?->kondisi ?? '-' }}</dd></div>
            @if ($scannedAsset)
                <div><dt>Kode inventaris</dt><dd>{{ $scannedAsset->inventory_number ?? '-' }}</dd></div>
                <div><dt>No. seri</dt><dd>{{ $scannedAsset->serial_number ?? '-' }}</dd></div>
                <div><dt>Penanggung jawab</dt><dd>{{ $scannedAsset->pic?->name ?? '-' }}</dd></div>
            @endif
        </dl>

        @if ($scannedAsset)
            @if ($scannedAsset->photos->isNotEmpty())
                <div class="ha-scanner-photos">@include('filament.components.asset-photos-viewer', ['record' => $scannedAsset])</div>
            @endif

            @include('filament.pages.asset-scanner.edit-form')

            @if (\App\Filament\Inventory\Resources\AssetResource::canView($scannedAsset))
                <a class="ha-scanner-secondary ha-scanner-wide" href="{{ \App\Filament\Inventory\Resources\AssetResource::getUrl('view', ['record' => $scannedAsset]) }}">Lihat Detail Penuh Aset <span aria-hidden="true">→</span></a>
            @endif
        @endif
    </div>
</section>
