@props(['segments', 'total'])
<section class="ha-chart-card" aria-labelledby="composition-heading">
    <h2 id="composition-heading">Komposisi barang</h2>
    @if ($total > 0)
        <div class="ha-donut">
            <svg viewBox="0 0 220 220" role="img" aria-label="Komposisi barang berdasarkan klasifikasi; rincian pada legenda di bawah">
                <circle cx="110" cy="110" r="88" fill="none" stroke="#F3F5FA" stroke-width="30" />
                @foreach ($segments as $segment)
                    @if ($segment['percentage'] > 0)
                        <circle cx="110" cy="110" r="88" fill="none" stroke="{{ $segment['color'] }}" stroke-width="30" pathLength="100" stroke-dasharray="{{ $segment['dashLength'] }} 100" stroke-dashoffset="{{ $segment['offset'] }}" transform="rotate(-90 110 110)">
                            <title>{{ $segment['label'] }}: {{ number_format($segment['value'], 0, ',', '.') }}</title>
                        </circle>
                    @endif
                @endforeach
            </svg>
            <div class="ha-donut-total"><strong>{{ number_format($total, 0, ',', '.') }}</strong><span>total barang</span></div>
        </div>
    @else
        <div class="ha-chart-empty ha-composition-empty"><x-filament::icon icon="heroicon-o-chart-pie" /><p>Belum ada komposisi barang.</p></div>
    @endif
    <ul class="ha-legend">
        @foreach ($segments as $segment)
            <li><span class="ha-dot" style="background: {{ $segment['color'] }}"></span><span>{{ $segment['label'] }}</span><strong>{{ number_format($segment['value'], 0, ',', '.') }}</strong><span class="ha-percentage">{{ number_format($segment['percentage'], 1, ',', '.') }}%</span></li>
        @endforeach
    </ul>
</section>
