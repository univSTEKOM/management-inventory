<x-filament::widget class="ha-dashboard">
    <x-dashboard.welcome-banner :user="$user" :team-photo="$teamPhoto" />

    <div class="ha-dashboard-heading">
        <h1>Dasbor</h1>
        <div class="ha-dashboard-actions">
            @if ($scannerUrl)
                <a href="{{ $scannerUrl }}" class="ha-scanner"><x-filament::icon icon="heroicon-o-qr-code" /> Scanner Aset</a>
            @endif
            <div class="ha-profile"><strong>{{ $user->name }}</strong><span>{{ $user->email }}</span></div>
        </div>
    </div>

    @if ($error)
        <div class="ha-message ha-error" role="alert">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" />
            <div><strong>Gagal memuat data dasbor</strong><p>Data belum tersedia. Silakan coba lagi.</p></div>
            <button type="button" wire:click="retry" wire:loading.attr="disabled" class="ha-scanner">Coba lagi</button>
        </div>
    @elseif ($canBrowse && $overview)
        <div class="ha-overview-split {{ ! $canSeeTotals ? 'ha-overview-split--single' : '' }}">
            @if ($canSeeTotals)
                <section class="ha-panel ha-stats-panel" aria-labelledby="stats-heading">
                    <div class="ha-panel-header">
                        <h2 id="stats-heading" class="ha-panel-title">Ringkasan Barang</h2>
                    </div>
                    <div class="ha-stats">
                        @foreach ($overview['stats'] as $stat)
                            <x-dashboard.stat-card :label="$stat['label']" :value="$stat['value']"
                                :icon="$stat['icon']" :tone="$stat['tone']" :url="$stat['url']" />
                        @endforeach
                    </div>
                </section>
            @endif

            <x-dashboard.location-access :locations="$overview['locations']" />
        </div>

        <div class="ha-charts {{ ! $canSeeTotals ? 'ha-charts-single' : '' }}">
            <x-dashboard.location-chart :bars="$overview['bars']" :maximum="$overview['maximum']" />
            @if ($canSeeTotals)
                <x-dashboard.composition-chart :segments="$overview['segments']" :total="$overview['total']" />
            @endif
        </div>
    @elseif (! $canBrowse)
        <p class="ha-message">Ringkasan barang memerlukan izin melihat barang. Gunakan menu yang tersedia sesuai akses Anda.</p>
    @endif
</x-filament::widget>
