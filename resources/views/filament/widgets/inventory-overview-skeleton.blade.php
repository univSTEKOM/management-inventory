<div class="fi-wi-widget ha-dashboard ha-skeleton" style="grid-column: 1 / -1" aria-busy="true" aria-label="Memuat dasbor">
    <div class="ha-skeleton-banner"></div>
    <div class="ha-skeleton-heading"></div>
    <div class="ha-overview-split">
        <div class="ha-panel ha-stats-panel">
            <div class="ha-stats">
                @for ($i = 0; $i < 4; $i++)
                    <div class="ha-skeleton-card"></div>
                @endfor
            </div>
        </div>
        <div class="ha-location-section">
            <div class="ha-panel ha-location-panel">
                <div class="ha-locations">
                    @for ($i = 0; $i < 6; $i++)
                        <div class="ha-skeleton-location"></div>
                    @endfor
                </div>
            </div>
        </div>
    </div>
    <div class="ha-charts">
        <div class="ha-skeleton-chart"></div>
        <div class="ha-skeleton-chart"></div>
    </div>
    <span class="sr-only">Memuat data dasbor</span>
</div>
