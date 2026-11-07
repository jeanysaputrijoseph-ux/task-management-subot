@props([
    'label',
    'value',
    'icon',
    'tone' => 'teal',
    'detail' => '',
    'status' => 'all',
])

<a
    {{ $attributes->merge(['class' => 'metric-card metric-card--'.$tone]) }}
    href="{{ route('tasks.index', ['status' => $status]) }}"
    aria-label="{{ $label }}: {{ $value }}. Buka daftar tugas."
    style="color: inherit; text-decoration: none;"
>
    <span class="metric-card__top">
        <span>{{ $label }}</span>
        <span class="material-symbols-outlined metric-card__icon" aria-hidden="true">{{ $icon }}</span>
    </span>
    <span class="metric-card__value" data-metric-value="{{ $status }}">{{ $value }}</span>
    <span class="metric-card__detail" data-metric-detail="{{ $status }}">{{ $detail }}</span>
    <span class="metric-card__footer">Klik untuk melihat tugas <span aria-hidden="true">→</span></span>
</a>
