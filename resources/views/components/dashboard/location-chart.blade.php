@props(['bars', 'maximum'])
<section class="ha-chart-card" aria-labelledby="location-chart-heading">
    <h2 id="location-chart-heading">Jumlah barang per lokasi</h2>
    <p class="ha-chart-description"><span class="ha-dot" style="background: #F5C34F"></span>Kuning: lokasi dengan jumlah barang terbanyak</p>
    @if ($maximum > 0)
        <div class="ha-bar-scroll" tabindex="0" role="region" aria-label="Grafik jumlah barang per lokasi. Geser untuk melihat lokasi lainnya.">
            <div class="ha-bars" style="--bar-count: {{ $bars->count() }}">
                @foreach ($bars as $bar)
                    <div class="ha-bar-column" tabindex="0" aria-label="{{ $bar['name'] }}: {{ number_format($bar['total'], 0, ',', '.') }} barang">
                        <div class="ha-bar-track">
                            <div class="ha-bar {{ $bar['isLargest'] ? 'ha-bar-gold' : '' }}" style="height: {{ $bar['height'] }}%">
                                <span class="ha-bar-value">{{ number_format($bar['total'], 0, ',', '.') }}</span>
                            </div>
                        </div>
                        <span class="ha-bar-label">{{ $bar['label'] }}</span>
                        <span class="ha-tooltip" role="tooltip">{{ $bar['name'] }} · {{ number_format($bar['total'], 0, ',', '.') }} barang</span>
                    </div>
                @endforeach
            </div>
        </div>
    @else
        <div class="ha-chart-empty"><x-filament::icon icon="heroicon-o-chart-bar" /><p>Belum ada barang untuk ditampilkan.</p></div>
    @endif
</section>
