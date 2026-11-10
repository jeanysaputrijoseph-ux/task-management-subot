<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard Super Admin') · Sukarobot</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="dashboard-body">
    <div class="app-shell" id="app-shell">
        <aside class="sidebar" id="desktop-sidebar" aria-label="Sidebar dashboard">
            <div class="sidebar__top">
                <a class="brand brand--sidebar" href="{{ route('dashboard') }}" aria-label="Sukarobot Dashboard">
                    <img class="brand__logo" src="{{ asset('images/sukarobot-academy.png') }}" alt="Sukarobot Academy">
                </a>
                <x-dashboard.navigation />
            </div>
            <div class="sidebar__bottom">
                <details class="sidebar-profile-menu">
                    <summary class="sidebar-profile-menu__trigger">
                        <span class="profile-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span>
                        <span class="sidebar__profile-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ \Illuminate\Support\Str::title(str_replace('_', ' ', auth()->user()->role)) }}</small></span>
                        <span class="material-symbols-outlined sidebar-profile-menu__chevron" aria-hidden="true">expand_more</span>
                    </summary>
                    <div class="sidebar-profile-menu__content">
                        <a href="{{ route('profile.edit') }}"><span class="material-symbols-outlined" aria-hidden="true">person</span>Profile</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"><span class="material-symbols-outlined" aria-hidden="true">logout</span>Logout</button>
                        </form>
                    </div>
                </details>
            </div>
            <button type="button" class="sidebar__collapse" data-action="toggle-sidebar" aria-label="Ciutkan sidebar" title="Ciutkan sidebar">
                <span class="material-symbols-outlined" aria-hidden="true">left_panel_close</span>
            </button>
        </aside>

        <div class="mobile-drawer-backdrop" id="drawer-backdrop" hidden></div>
        <aside class="mobile-drawer" id="mobile-drawer" aria-label="Navigasi mobile" aria-hidden="true" inert>
            <div class="mobile-drawer__header">
                <a class="brand" href="{{ route('dashboard') }}">
                    <img class="brand__logo" src="{{ asset('images/sukarobot-academy.png') }}" alt="Sukarobot Academy">
                </a>
                <button class="icon-button" type="button" data-action="close-drawer" aria-label="Tutup menu">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </button>
            </div>
            <x-dashboard.navigation variant="mobile" />
            <details class="mobile-drawer__profile sidebar-profile-menu">
                <summary class="sidebar-profile-menu__trigger">
                    <span class="profile-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="sidebar__profile-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ \Illuminate\Support\Str::title(str_replace('_', ' ', auth()->user()->role)) }}</small></span>
                    <span class="material-symbols-outlined sidebar-profile-menu__chevron" aria-hidden="true">expand_more</span>
                </summary>
                <div class="sidebar-profile-menu__content">
                    <a href="{{ route('profile.edit') }}"><span class="material-symbols-outlined" aria-hidden="true">person</span>Profile</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"><span class="material-symbols-outlined" aria-hidden="true">logout</span>Logout</button>
                    </form>
                </div>
            </details>
        </aside>

        <div class="workspace">
            <header class="topbar">
                <div class="topbar__leading">
                    <button class="icon-button mobile-menu-button" type="button" data-action="open-drawer" aria-label="Buka navigasi">
                        <span class="material-symbols-outlined" aria-hidden="true">menu</span>
                    </button>
                    <a class="brand brand--mobile" href="{{ route('dashboard') }}">
                        <img class="brand__logo" src="{{ asset('images/sukarobot-academy.png') }}" alt="Sukarobot Academy">
                    </a>
                    <div class="breadcrumb"><span class="material-symbols-outlined" aria-hidden="true">home</span><span>/</span><span>@if (request()->routeIs('tasks.*'))Manajemen Tugas @elseif (request()->routeIs('users.*'))Manajemen Pengguna @elseif (request()->routeIs('settings.*'))Pengaturan @else Dashboard @endif</span></div>
                </div>
                <div class="topbar__actions">
                    <a class="icon-button notification-button" href="{{ route('tasks.index', ['status' => 'overdue']) }}" aria-label="Lihat tugas terlambat" title="Tugas terlambat">
                        <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
                    </a>
                </div>
            </header>

            <main class="dashboard-main" id="dashboard">
                @yield('content')
            </main>
        </div>

        <nav class="mobile-bottom-nav" aria-label="Navigasi cepat">
            <a href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">dashboard</span><span>Dashboard</span></a>
            <a href="{{ route('tasks.index') }}" @if (request()->routeIs('tasks.*')) aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">assignment</span><span>Tugas</span></a>
            <a href="{{ route('dashboard') }}#distribution"><span class="material-symbols-outlined" aria-hidden="true">insights</span><span>Reports</span></a>
        </nav>
    </div>

    <div class="toast" id="toast" role="status" aria-live="polite" aria-atomic="true" hidden>
        <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
        <span id="toast-message"></span>
    </div>

    @stack('dialogs')
    @stack('scripts')
</body>
</html>
