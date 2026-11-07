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
<body class="dashboard-body {{ request()->routeIs('dashboard') || request()->routeIs('tasks.*') ? 'dashboard-body--enlarged' : '' }}">
    <div class="app-shell" id="app-shell">
        <aside class="sidebar" id="desktop-sidebar" aria-label="Sidebar dashboard">
            <div class="sidebar__top">
                <a class="brand brand--sidebar" href="{{ route('dashboard') }}" aria-label="Sukarobot Dashboard">
                    <img class="brand__logo" src="{{ asset('images/sukarobot-academy.png') }}" alt="Sukarobot Academy">
                </a>
                <x-dashboard.navigation />
            </div>
            <div class="sidebar__bottom">
                <div class="profile-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</div>
                <div class="sidebar__profile-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ \Illuminate\Support\Str::title(str_replace('_', ' ', auth()->user()->role)) }}</small></div>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="sidebar__profile-icon logout-button" type="submit" aria-label="Keluar"><span class="material-symbols-outlined" aria-hidden="true">logout</span></button></form>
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
            <div class="mobile-drawer__profile">
                <div class="profile-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</div>
                <div><strong>{{ auth()->user()->name }}</strong><small>{{ \Illuminate\Support\Str::title(str_replace('_', ' ', auth()->user()->role)) }}</small></div>
            </div>
            <x-dashboard.navigation variant="mobile" />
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
                    <div class="breadcrumb"><span class="material-symbols-outlined" aria-hidden="true">home</span><span>/</span><span>Sukarobot Operations</span>@if (request()->routeIs('tasks.*'))<span>/</span><span>Task Management</span>@endif</div>
                    <span class="sync-status"><span class="material-symbols-outlined" aria-hidden="true">database</span> Database Operasional</span>
                </div>
                <div class="topbar__actions">
                    <a class="icon-button notification-button" href="{{ route('tasks.index', ['status' => 'overdue']) }}" aria-label="Lihat tugas terlambat" title="Tugas terlambat">
                        <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
                    </a>
                    @unless (request()->routeIs('dashboard'))
                        @unless (request()->routeIs('tasks.*'))
                            <button class="button button--teal topbar__users" type="button" data-action="open-users">
                                <span class="material-symbols-outlined" aria-hidden="true">group_add</span><span>Tambah Pengguna</span>
                            </button>
                        @endunless
                        @if (auth()->user()->isSuperAdmin() || (auth()->user()->role === 'branch_admin' && auth()->user()->branch_id))
                            <button class="button button--orange topbar__create" type="button" data-action="open-task-form">
                                <span class="material-symbols-outlined" aria-hidden="true">add_task</span><span>Buat Task</span>
                            </button>
                        @endif
                    @endunless
                    @unless (request()->routeIs('dashboard'))
                        <span class="profile-avatar profile-avatar--button" aria-label="{{ auth()->user()->name }}">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span>
                    @endunless
                </div>
            </header>

            <main class="dashboard-main" id="dashboard">
                @yield('content')
            </main>
        </div>

        <nav class="mobile-bottom-nav" aria-label="Navigasi cepat">
            <a href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">dashboard</span><span>Dashboard</span></a>
            <a href="{{ route('tasks.index') }}" @if (request()->routeIs('tasks.*')) aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">assignment</span><span>Tasks</span></a>
            <a href="{{ route('dashboard') }}#distribution"><span class="material-symbols-outlined" aria-hidden="true">insights</span><span>Reports</span></a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit"><span class="material-symbols-outlined" aria-hidden="true">logout</span><span>Keluar</span></button></form>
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
