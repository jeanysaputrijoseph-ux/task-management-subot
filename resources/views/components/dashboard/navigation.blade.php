@props(['variant' => 'desktop', 'branches' => []])

@php
    $isTaskManagementPage = request()->routeIs('tasks.*');
    $isUserManagementPage = request()->routeIs('users.*');
    $isBranchManagementPage = request()->routeIs('branches.*');
    $isDashboardPage = request()->routeIs('dashboard');
    $isReportsPage = request()->routeIs('reports.*');
    $isAuditTrailPage = request()->routeIs('audit-trail.*');
    $isSettingsPage = request()->routeIs('settings.*');
    $isSchedulePage = request()->routeIs('schedule.*');
    $currentBranch = request()->route('branch');
    $currentBranchId = $currentBranch instanceof \App\Models\Branch ? $currentBranch->id : null;
    $groups = [
        [
            'label' => 'Workspace',
            'items' => [
                ['label' => 'Manajemen Tugas', 'icon' => 'assignment', 'href' => route('tasks.index'), 'active' => $isTaskManagementPage],
                ['label' => 'Jadwal', 'icon' => 'calendar_month', 'href' => route('schedule.index'), 'active' => $isSchedulePage],
            ],
        ],
        [
            'label' => 'Organization',
            'items' => [
                ['label' => 'Branch Management', 'icon' => 'store', 'active' => $isBranchManagementPage],
            ],
        ],
        [
            'label' => 'Monitoring',
            'items' => [
                ['label' => 'Reports & Analytics', 'icon' => 'insights', 'href' => route('reports.index'), 'active' => $isReportsPage],
                ['label' => 'Audit Trail', 'icon' => 'history', 'href' => route('audit-trail.index'), 'active' => $isAuditTrailPage],
            ],
        ],
        [
            'label' => 'Preference',
            'items' => [
                ['label' => 'Settings', 'icon' => 'settings', 'href' => route('settings.index'), 'active' => $isSettingsPage],
            ],
        ],
    ];

    if (auth()->user()->isBranchAdmin()) {
        $assignedBranch = collect($branches)->first();
        $groups[1]['items'] = $assignedBranch === null ? [] : [[
            'label' => 'Cabang '.$assignedBranch->name,
            'icon' => 'store',
            'href' => route('branches.show', $assignedBranch),
            'active' => $isBranchManagementPage,
        ]];
    } elseif (! auth()->user()->isSuperAdmin()) {
        $groups[1]['items'] = [];
    }

    if (! auth()->user()->isSuperAdmin() && ! auth()->user()->isBranchAdmin()) {
        $groups[2]['items'] = array_values(array_filter(
            $groups[2]['items'],
            fn (array $item): bool => ! in_array($item['label'], ['Reports & Analytics', 'Audit Trail'], true),
        ));
    }

    if (auth()->user()->can('viewAny', \App\Models\User::class)) {
        $groups[0]['items'][] = [
            'label' => 'Users Management',
            'icon' => 'group',
            'href' => route('users.index'),
            'active' => $isUserManagementPage,
        ];
    }

    $groups = array_values(array_filter(
        $groups,
        fn (array $group): bool => $group['items'] !== [],
    ));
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
                @if ($item['label'] === 'Branch Management')
                    <details class="navigation__branch-menu" data-navigation-flyout @if ($isBranchManagementPage) open @endif>
                        <summary class="navigation__link navigation__branch-toggle {{ $isBranchManagementPage ? 'is-active' : '' }}" @if ($isBranchManagementPage) aria-current="location" @endif>
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $item['icon'] }}</span>
                            <span class="navigation__text">{{ $item['label'] }}</span>
                            <span class="material-symbols-outlined navigation__branch-chevron" aria-hidden="true">expand_more</span>
                        </summary>
                        <div class="navigation__branch-submenu">
                            <strong class="navigation__branch-heading">Branch Management</strong>
                            <a class="navigation__branch-link {{ request()->routeIs('branches.index') ? 'is-active' : '' }}" href="{{ route('branches.index') }}" @if (request()->routeIs('branches.index')) aria-current="page" @endif>
                                <span class="material-symbols-outlined" aria-hidden="true">dashboard</span>
                                <span>Dashboard</span>
                            </a>
                            @foreach ($branches as $branch)
                                <a class="navigation__branch-link {{ (int) $currentBranchId === (int) $branch->id ? 'is-active' : '' }}" href="{{ route('branches.show', $branch) }}" @if ((int) $currentBranchId === (int) $branch->id) aria-current="page" @endif>
                                    <span class="material-symbols-outlined" aria-hidden="true">store</span>
                                    <span class="navigation__branch-name">{{ $branch->name }}</span>
                                    @unless ($branch->is_active)
                                        <span class="navigation__branch-status">Nonaktif</span>
                                    @endunless
                                </a>
                            @endforeach
                        </div>
                    </details>
                @elseif (isset($item['href']))
                    <a href="{{ ($isTaskManagementPage || $isUserManagementPage || $isBranchManagementPage) && str_starts_with($item['href'], '#') ? route('dashboard').$item['href'] : $item['href'] }}" @class(['navigation__link', 'is-active' => $item['active'] ?? false]) @if ($item['active'] ?? false) aria-current="page" @endif>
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
