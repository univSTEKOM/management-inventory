@props(['label', 'value', 'icon', 'tone', 'url'])
<article class="ha-stat ha-tone-{{ $tone }}">
    <div class="ha-stat-heading">
        <span class="ha-stat-icon"><x-filament::icon :icon="$icon" /></span>
        <h3>{{ $label }}</h3>
    </div>
    <p class="ha-stat-number">{{ number_format($value, 0, ',', '.') }}</p>
    <a href="{{ $url }}" class="ha-link" aria-label="Buka menu {{ $label }}">Buka menu <span aria-hidden="true">→</span></a>
</article>
