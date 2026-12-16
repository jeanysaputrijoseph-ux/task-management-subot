@php
    $profileUser = auth()->user();
    $profileRoleLabel = match ($profileUser->role) {
        'super_admin' => 'Admin Super',
        'branch_admin' => 'Admin Cabang',
        'staff' => 'Karyawan',
        default => \Illuminate\Support\Str::title(str_replace('_', ' ', $profileUser->role)),
    };

    if (! $profileUser->isSuperAdmin() && $profileUser->branch?->name) {
        $profileRoleLabel .= ' ['.$profileUser->branch->name.']';
    }
@endphp
<!DOCTYPE html>
<html lang="id" @class(['dashboard-navigation-loading' => session('show_dashboard_loader')])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="tab-session-id" content="{{ request()->attributes->get('tab_session_id') }}">
    <title>@yield('title', 'Dasbor') - Sukarobot Task Management</title>
    <script>
        if (sessionStorage.getItem('dashboard-navigation-loading') === 'true') {
            sessionStorage.removeItem('dashboard-navigation-loading');
            document.documentElement.classList.add('dashboard-navigation-loading');
        }

        if (localStorage.getItem('sidebar-collapsed') === 'true') {
            document.documentElement.classList.add('sidebar-collapsed');
        }
    </script>
    <style>
        #dashboard-load-screen {
            position: fixed;
            z-index: 10000;
            inset: 0;
            display: none;
            place-content: center;
            justify-items: center;
            gap: 12px;
            background: #fff;
            color: #111827;
            font: 500 14px/1.5 system-ui, sans-serif;
        }

        html.dashboard-navigation-loading #dashboard-load-screen {
            display: grid;
        }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="dashboard-body">
    <div class="dashboard-load-screen" id="dashboard-load-screen" role="status" aria-live="polite">
        <span class="dashboard-load-screen__spinner" aria-hidden="true"></span>
        <span>Menyiapkan halaman Anda…</span>
    </div>
    <div class="app-shell" id="app-shell">
        <aside class="sidebar" id="desktop-sidebar" aria-label="Panel navigasi dasbor">
            <div class="sidebar__top">
                <a class="brand brand--sidebar" href="{{ route('dashboard') }}" aria-label="Dasbor Sukarobot">
                    <img class="brand__logo" src="{{ asset('images/sukarobot-academy.png') }}" alt="Sukarobot Academy">
                    <img class="brand__logo brand__logo--compact" src="{{ asset('images/sukarobot-academy.png') }}" alt="Sukarobot Academy">
                </a>
                <x-dashboard.navigation :branches="$navigationBranches" />
            </div>
            <div class="sidebar__bottom">
                <details class="sidebar-profile-menu">
                    <summary class="sidebar-profile-menu__trigger">
                        @if (auth()->user()->profile_photo_path)
                            <img class="profile-avatar profile-avatar--image" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url(auth()->user()->profile_photo_path) }}" alt="">
                        @else
                            <span class="profile-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span>
                        @endif
                        <span class="sidebar__profile-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ $profileRoleLabel }}</small></span>
                        <span class="material-symbols-outlined sidebar-profile-menu__chevron" aria-hidden="true">expand_more</span>
                    </summary>
                    <div class="sidebar-profile-menu__content">
                        <a href="{{ route('profile.edit') }}"><span class="material-symbols-outlined" aria-hidden="true">person</span>Profil</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"><span class="material-symbols-outlined" aria-hidden="true">logout</span>Keluar</button>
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
            <x-dashboard.navigation variant="mobile" :branches="$navigationBranches" />
            <details class="mobile-drawer__profile sidebar-profile-menu">
                <summary class="sidebar-profile-menu__trigger">
                    @if (auth()->user()->profile_photo_path)
                        <img class="profile-avatar profile-avatar--image" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url(auth()->user()->profile_photo_path) }}" alt="">
                    @else
                        <span class="profile-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span>
                    @endif
                    <span class="sidebar__profile-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ $profileRoleLabel }}</small></span>
                    <span class="material-symbols-outlined sidebar-profile-menu__chevron" aria-hidden="true">expand_more</span>
                </summary>
                <div class="sidebar-profile-menu__content">
                    <a href="{{ route('profile.edit') }}"><span class="material-symbols-outlined" aria-hidden="true">person</span>Profil</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"><span class="material-symbols-outlined" aria-hidden="true">logout</span>Keluar</button>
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
                    <div class="breadcrumb">
                        <span class="material-symbols-outlined" aria-hidden="true">home</span>
                        <span>/</span>
                        @if (request()->routeIs('branches.*'))
                            <a href="{{ route('branches.index') }}">Manajemen Cabang</a>
                            <span>/</span>
                            @if (request()->routeIs('branches.index'))
                                <span>Dasbor</span>
                            @elseif (request()->routeIs('branches.create'))
                                <span>Tambah Cabang</span>
                            @elseif (($breadcrumbBranch = request()->route('branch')) instanceof \App\Models\Branch)
                                <a href="{{ route('branches.show', $breadcrumbBranch) }}">{{ $breadcrumbBranch->name }}</a>
                                <span>/</span>
                                @if (request()->routeIs('branches.show'))
                                    @php
                                        $branchTabLabels = [
                                            'overview' => 'Ikhtisar',
                                            'members' => 'Anggota',
                                            'divisions' => 'Divisi',
                                            'tasks' => 'Tugas',
                                            'activities' => 'Aktivitas',
                                        ];
                                    @endphp
                                    <span>{{ $branchTabLabels[request()->query('tab', 'overview')] ?? 'Ikhtisar' }}</span>
                                @elseif (request()->routeIs('branches.schedule'))
                                    <span>Jadwal</span>
                                @elseif (request()->routeIs('branches.divisions.*'))
                                    <span>{{ request()->routeIs('branches.divisions.create') ? 'Tambah Divisi' : (request()->routeIs('branches.divisions.edit') ? 'Ubah Divisi' : 'Divisi') }}</span>
                                @else
                                    <span>{{ request()->routeIs('branches.edit') ? 'Ubah Cabang' : 'Detail Cabang' }}</span>
                                @endif
                            @endif
                        @elseif (request()->routeIs('tasks.*'))
                            <span>Manajemen Tugas</span>
                        @elseif (request()->routeIs('schedule.*'))
                            <span>Jadwal</span>
                        @elseif (request()->routeIs('reports.*'))
                            <span>Laporan &amp; Analitik</span>
                        @elseif (request()->routeIs('audit-trail.*'))
                            <span>Riwayat Audit</span>
                        @elseif (request()->routeIs('users.*'))
                            <span>Manajemen Pengguna</span>
                        @elseif (request()->routeIs('settings.*'))
                            <span>Pengaturan</span>
                        @else
                            <span>Dasbor</span>
                        @endif
                    </div>
                </div>
                <div class="topbar__actions">
                    <div
                        class="notification-center"
                        data-notification-center
                        data-user-id="{{ auth()->id() }}"
                        data-notifications-url="{{ route('notifications.index') }}"
                        data-read-all-url="{{ route('notifications.read-all') }}"
                        data-read-url-template="{{ route('notifications.read', ['notification' => '__notification__']) }}"
                        data-timezone="{{ config('app.timezone') }}"
                    >
                        <button class="icon-button notification-button" type="button" data-notification-toggle aria-expanded="false" aria-controls="notification-panel" aria-label="Buka pusat notifikasi" title="Notifikasi">
                            <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
                            <span class="notification-count" data-notification-count hidden></span>
                        </button>
                        <section class="notification-panel" id="notification-panel" aria-labelledby="notification-panel-title" hidden>
                            <header class="notification-panel__header">
                                <div>
                                    <h2 id="notification-panel-title">Notifikasi</h2>
                                    <span data-notification-connection aria-live="polite" hidden></span>
                                </div>
                                <button type="button" data-notification-read-all disabled>Tandai sudah dibaca</button>
                            </header>
                            <p class="notification-panel__status" data-notification-status role="status" hidden></p>
                            <div class="notification-panel__list" data-notification-list tabindex="-1" aria-label="Daftar notifikasi"></div>
                        </section>
                    </div>
                </div>
            </header>

            <main class="dashboard-main" id="dashboard" @if (session('show_dashboard_loader')) aria-busy="true" @endif>
                @yield('content')
            </main>
        </div>

    </div>

    <div class="toast" id="toast" role="status" aria-live="polite" aria-atomic="true" hidden>
        <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
        <span id="toast-message"></span>
    </div>

    <div class="notification-toast-container" data-notification-toasts aria-live="polite" aria-relevant="additions text"></div>

    @stack('dialogs')
    @stack('scripts')
</body>
</html>
