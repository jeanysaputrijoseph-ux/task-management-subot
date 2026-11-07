@props(['variant' => 'desktop'])

@php
    $isTaskManagementPage = request()->routeIs('tasks.*');
    $groups = [
        [
            'label' => 'Workspace',
            'items' => [
                ['label' => 'Task Management', 'icon' => 'assignment', 'href' => route('tasks.index'), 'active' => $isTaskManagementPage],
            ],
        ],
        [
            'label' => 'Organization',
            'items' => [
                ['label' => 'Branch Management', 'icon' => 'store', 'href' => '#branches'],
                ['label' => 'Division Management', 'icon' => 'schema', 'href' => '#organization'],
            ],
        ],
        [
            'label' => 'Monitoring',
            'items' => [
                ['label' => 'Reports & Analytics', 'icon' => 'insights', 'href' => '#distribution'],
                ['label' => 'Audit Trail', 'icon' => 'history', 'href' => '#activity'],
            ],
        ],
        [
            'label' => 'Preference',
            'items' => [
                ['label' => 'Settings', 'icon' => 'settings', 'disabled' => true],
            ],
        ],
    ];

    if (auth()->user()->isSuperAdmin()) {
        $groups[0]['items'][] = ['label' => 'Users Management', 'icon' => 'group', 'action' => 'open-users'];
    }
@endphp

<nav class="navigation navigation--{{ $variant }}" aria-label="Navigasi utama">
    <a href="{{ $isTaskManagementPage ? route('dashboard') : '#dashboard' }}" @class(['navigation__link', 'is-active' => request()->routeIs('dashboard')]) @if (request()->routeIs('dashboard')) aria-current="page" @endif>
        <span class="material-symbols-outlined" aria-hidden="true">dashboard</span>
        <span class="navigation__text">Dashboard</span>
    </a>
    @foreach ($groups as $group)
        <div class="navigation__group">
            <p class="navigation__label">{{ $group['label'] }}</p>
            @foreach ($group['items'] as $item)
                @if (isset($item['href']))
                    <a href="{{ $isTaskManagementPage && str_starts_with($item['href'], '#') ? route('dashboard').$item['href'] : $item['href'] }}" @class(['navigation__link', 'is-active' => $item['active'] ?? false]) @if ($item['active'] ?? false) aria-current="page" @endif>
                        <span class="material-symbols-outlined" aria-hidden="true">{{ $item['icon'] }}</span>
                        <span class="navigation__text">{{ $item['label'] }}</span>
                    </a>
                @else
                    @if (isset($item['action']))
                        <button type="button" data-action="{{ $item['action'] }}" class="navigation__link">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $item['icon'] }}</span>
                            <span class="navigation__text">{{ $item['label'] }}</span>
                        </button>
                    @else
                        <button type="button" class="navigation__link" disabled title="Pengaturan belum tersedia">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $item['icon'] }}</span>
                            <span class="navigation__text">{{ $item['label'] }}</span>
                        </button>
                    @endif
                @endif
            @endforeach
        </div>
    @endforeach
</nav>
