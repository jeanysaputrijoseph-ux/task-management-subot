@props(['variant' => 'desktop'])

@php
    $isTaskManagementPage = request()->routeIs('tasks.*');
    $isUserManagementPage = request()->routeIs('users.*');
    $isDashboardPage = request()->routeIs('dashboard');
    $isSettingsPage = request()->routeIs('settings.*');
    $groups = [
        [
            'label' => 'Workspace',
            'items' => [
                ['label' => 'Manajemen Tugas', 'icon' => 'assignment', 'href' => route('tasks.index'), 'active' => $isTaskManagementPage],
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
                ['label' => 'Settings', 'icon' => 'settings', 'href' => auth()->user()->isSuperAdmin() ? route('settings.index') : null, 'active' => $isSettingsPage],
            ],
        ],
    ];

    if (auth()->user()->can('viewAny', \App\Models\User::class)) {
        $groups[0]['items'][] = [
            'label' => 'Users Management',
            'icon' => 'group',
            'href' => route('users.index'),
            'active' => $isUserManagementPage,
        ];
    }
@endphp

<nav class="navigation navigation--{{ $variant }}" aria-label="Navigasi utama">
    <a href="{{ $isDashboardPage ? '#dashboard' : route('dashboard') }}" @class(['navigation__link', 'is-active' => $isDashboardPage]) @if ($isDashboardPage) aria-current="page" @endif>
        <span class="material-symbols-outlined" aria-hidden="true">dashboard</span>
        <span class="navigation__text">Dashboard</span>
    </a>
    @foreach ($groups as $group)
        <div class="navigation__group">
            <p class="navigation__label">{{ $group['label'] }}</p>
            @foreach ($group['items'] as $item)
                @if (isset($item['href']))
                    <a href="{{ ($isTaskManagementPage || $isUserManagementPage) && str_starts_with($item['href'], '#') ? route('dashboard').$item['href'] : $item['href'] }}" @class(['navigation__link', 'is-active' => $item['active'] ?? false]) @if ($item['active'] ?? false) aria-current="page" @endif>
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
