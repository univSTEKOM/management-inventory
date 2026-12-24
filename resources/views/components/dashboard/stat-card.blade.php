@props(['label', 'value', 'icon', 'tone', 'url'])
<a href="{{ $url }}" class="ha-stat ha-tone-{{ $tone }}" aria-label="Buka menu {{ $label }}">
    <div class="ha-stat-heading">
        <span class="ha-stat-icon" aria-hidden="true"><x-filament::icon :icon="$icon" /></span>
        <h3>{{ $label }}</h3>
    </div>
    <div class="ha-stat-footer">
        <p class="ha-stat-number">{{ number_format($value, 0, ',', '.') }}</p>
        <span class="ha-stat-arrow" aria-hidden="true">→</span>
    </div>
</a>
