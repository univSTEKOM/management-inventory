@props(['locations'])
<section aria-labelledby="locations-heading" class="ha-location-section">
    <div class="ha-panel ha-location-panel">
        <div class="ha-panel-header ha-location-header">
            <h2 id="locations-heading" class="ha-panel-title">Akses Cepat Lokasi</h2>
            <span class="ha-location-count">{{ $locations->count() }} lokasi</span>
        </div>
        <div class="ha-locations-scroll" tabindex="0" role="region" aria-label="Daftar lokasi penyimpanan">
            <div class="ha-locations">
                @forelse ($locations as $location)
                    <a class="ha-location" href="{{ $location['url'] }}">
                        <span class="ha-location-icon" aria-hidden="true"><x-filament::icon icon="heroicon-o-building-office-2" /></span>
                        <div class="ha-location-body">
                            <h3>{{ $location['name'] }}</h3>
                            <span class="ha-link">Lihat Stok <span aria-hidden="true">→</span></span>
                        </div>
                    </a>
                @empty
                    <p class="ha-message ha-location-empty">Belum ada lokasi yang tersedia.</p>
                @endforelse
            </div>
        </div>
    </div>
</section>
