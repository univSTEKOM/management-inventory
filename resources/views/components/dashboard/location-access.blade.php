@props(['locations'])
<section aria-labelledby="locations-heading" class="ha-location-section">
    <div class="ha-section-banner">
        <h2 id="locations-heading">Akses Cepat Lokasi</h2>
        <p>Pilih cabang untuk melihat daftar barang langsung</p>
    </div>
    <div class="ha-locations">
        @forelse ($locations as $location)
            <a class="ha-location" href="{{ $location['url'] }}">
                <div><span class="ha-small">Lokasi / Cabang</span><h3>{{ $location['name'] }}</h3><span class="ha-link">Lihat Stok <span aria-hidden="true">→</span></span></div>
                <span class="ha-location-icon"><x-filament::icon icon="heroicon-o-building-office-2" /></span>
            </a>
        @empty
            <p class="ha-message">Belum ada lokasi yang tersedia.</p>
        @endforelse
    </div>
</section>
