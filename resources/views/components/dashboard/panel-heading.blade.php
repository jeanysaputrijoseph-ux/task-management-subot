@props(['icon', 'title', 'subtitle' => ''])

<div class="panel-heading">
    <div class="panel-heading__title-row">
        <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
        <h2>{{ $title }}</h2>
    </div>
    @if ($subtitle !== '')
        <p>{{ $subtitle }}</p>
    @endif
    {{ $slot }}
</div>
