@extends('layouts.dashboard')

@section('title', 'Dashboard Super Admin')

@section('content')
    <div class="dashboard-content">
        @if (session('status'))
            <p class="form-success" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="form-errors" role="alert">
                <strong>Data belum dapat disimpan.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="welcome-card" aria-labelledby="welcome-title">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1 id="welcome-title">Selamat datang, {{ auth()->user()->name }}!</h1>
                    <span class="access-badge"><span aria-hidden="true"></span>{{ auth()->user()->isSuperAdmin() ? 'Akses Global' : 'Akses Pengguna' }}</span>
                </div>
                <p class="welcome-card__meta">
                    <span class="material-symbols-outlined" aria-hidden="true">calendar_today</span>
                    {{ $dashboard['dateLabel'] }}
                    <span class="meta-divider" aria-hidden="true">·</span>
                    <span>Ringkasan dari database operasional</span>
                </p>
            </div>
        </section>

        <form class="filter-panel card" id="dashboard-filters" method="GET" action="{{ route('dashboard') }}" aria-label="Filter dashboard">
            <div class="filter-panel__period">
                <span class="field-label">Periode Task Dibuat</span>
                <div class="period-options" role="group" aria-label="Pilih periode waktu">
                    @foreach (['today' => 'Hari Ini', '7days' => '7 Hari Terakhir', 'month' => 'Bulan Ini', 'custom' => 'Rentang Tanggal'] as $period => $label)
                        <button class="period-option {{ $filters['period'] === $period ? 'is-selected' : '' }}" type="button" data-period="{{ $period }}" aria-pressed="{{ $filters['period'] === $period ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="custom-range" id="custom-range" @if ($filters['period'] !== 'custom') hidden @endif>
                    <label class="sr-only" for="custom-start">Tanggal mulai</label>
                    <input id="custom-start" name="start" type="date" value="{{ $filters['start'] ?? '' }}" @required($filters['period'] === 'custom')>
                    <span aria-hidden="true">—</span>
                    <label class="sr-only" for="custom-end">Tanggal akhir</label>
                    <input id="custom-end" name="end" type="date" value="{{ $filters['end'] ?? '' }}" @required($filters['period'] === 'custom')>
                    <button class="button button--subtle" type="submit">Terapkan</button>
                </div>
            </div>
            <div class="filter-panel__select">
                <label class="field-label" for="branch-filter">Cabang Operasional</label>
                <select id="branch-filter" name="branch" class="field-control">
                    <option value="">Semua Cabang</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) ($filters['branch'] ?? '') === (string) $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-panel__select filter-panel__division">
                <label class="field-label" for="division-filter">Divisi Tim</label>
                <select id="division-filter" name="division" class="field-control">
                    <option value="">Semua Divisi</option>
                    @foreach ($divisions as $division)
                        <option value="{{ $division->id }}" @selected((string) ($filters['division'] ?? '') === (string) $division->id)>{{ $division->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" class="reset-button" data-action="reset-filters"><span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Reset Filter</button>
            <input type="hidden" name="period" value="{{ $filters['period'] }}">
        </form>

        <p class="filter-summary" aria-live="polite">{{ number_format($metrics['total']) }} task · periode {{ $filters['period'] === '7days' ? '7 hari terakhir' : ($filters['period'] === 'today' ? 'hari ini' : ($filters['period'] === 'month' ? 'bulan ini' : 'pilihan')) }}</p>

        <section class="kpi-grid" aria-label="Ringkasan tugas">
            <x-dashboard.metric-card label="Total Tasks" :value="$metrics['total']" icon="format_list_bulleted" detail="Jumlah task pada filter aktif" status="all" />
            <x-dashboard.metric-card label="In Progress" :value="$metrics['in_progress']" icon="autorenew" tone="blue" detail="Belum melewati tenggat" status="in_progress" />
            <x-dashboard.metric-card label="Completed (Done)" :value="$metrics['completed']" icon="task_alt" detail="Tugas terselesaikan" status="completed" />
            <x-dashboard.metric-card label="Overdue (Terlambat)" :value="$metrics['overdue']" icon="warning" tone="orange" detail="Dihitung dari tenggat task" status="overdue" />
        </section>

        <a class="personal-strip" href="{{ route('tasks.index', ['personal' => 1]) }}">
            <span class="material-symbols-outlined" aria-hidden="true">admin_panel_settings</span>
            <span><strong>Tugas Personal:</strong> <b>{{ $dashboard['personalTasksCount'] }}</b> task tersimpan dalam filter aktif.</span>
            <span class="personal-strip__action">Lihat Tugas Personal <span aria-hidden="true">›</span></span>
        </a>

        <div class="overview-grid">
            <section class="card distribution-card" id="distribution" aria-labelledby="distribution-title">
                <x-dashboard.panel-heading icon="donut_small" title="Distribusi Beban Kerja" subtitle="Status task berdasarkan data tersimpan">
                    <span class="panel-heading__aside">{{ number_format($metrics['total']) }} Total Task</span>
                </x-dashboard.panel-heading>
                @php
                    $completedPercent = $metrics['total'] ? round($metrics['completed'] / $metrics['total'] * 100, 1) : 0;
                    $progressPercent = $metrics['total'] ? round($metrics['in_progress'] / $metrics['total'] * 100, 1) : 0;
                    $overduePercent = $metrics['total'] ? round($metrics['overdue'] / $metrics['total'] * 100, 1) : 0;
                @endphp
                <div class="distribution-content">
                    <div class="donut-chart" role="img" aria-label="Distribusi {{ $metrics['total'] }} task" style="--done-angle: {{ $completedPercent }}%; --progress-angle: {{ $progressPercent }}%; @if ($metrics['total'] === 0) background: conic-gradient(var(--dashboard-border) 0 100%); @endif">
                        <span class="donut-chart__hole"><strong>{{ number_format($metrics['total']) }}</strong><small>TASK</small></span>
                    </div>
                    <div class="chart-legend">
                        @foreach ([
                            ['completed', 'Done / Selesai', $metrics['completed'], $completedPercent, 'done'],
                            ['in_progress', 'In Progress', $metrics['in_progress'], $progressPercent, 'progress'],
                            ['overdue', 'Terlambat', $metrics['overdue'], $overduePercent, 'overdue'],
                        ] as [$status, $label, $count, $percent, $tone])
                            <a class="chart-legend__item" href="{{ route('tasks.index', ['status' => $status]) }}">
                                <span class="legend-swatch legend-swatch--{{ $tone }}"></span><span>{{ $label }}</span><strong>{{ number_format($count) }}</strong><small>{{ number_format($percent, 1) }}%</small>
                            </a>
                        @endforeach
                    </div>
                </div>
                <p class="chart-note"><span class="material-symbols-outlined" aria-hidden="true">info</span>Task aktif otomatis menjadi terlambat saat tenggat waktunya terlewati.</p>
            </section>

            <section class="card telemetry-card" aria-labelledby="recent-tasks-title">
                <x-dashboard.panel-heading icon="assignment" title="Task Terbaru" subtitle="Pekerjaan yang baru tersimpan">
                    <a class="text-link" href="{{ route('tasks.index') }}">Semua task →</a>
                </x-dashboard.panel-heading>
                <div class="task-preview-list">
                    @forelse ($recentTasks as $task)
                        <article class="task-preview">
                            <span class="task-preview__title">{{ $task->title }}</span>
                            <x-dashboard.status-badge :status="$task->status === 'completed' ? 'completed' : ($task->due_at && $task->due_at->isPast() ? 'overdue' : 'in_progress')" />
                            <span class="task-preview__meta"><span>{{ $task->branch->name }} · {{ $task->division->name }}</span><span>{{ $task->assignee?->name ?? 'Belum ditugaskan' }}</span></span>
                        </article>
                    @empty
                        <p class="dialog-empty">Belum ada task. Buat task pertama agar ringkasan mulai terisi.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <section class="task-panels" id="tasks" aria-label="Task yang membutuhkan perhatian">
            <article class="card task-panel task-panel--overdue">
                <x-dashboard.panel-heading icon="error" title="Task Terlambat">
                    <span class="count-badge count-badge--orange">{{ number_format($metrics['overdue']) }} task</span>
                </x-dashboard.panel-heading>
                <div class="task-preview-list">
                    @forelse ($overdueTasks as $task)
                        <article class="task-preview">
                            <span class="task-preview__title">{{ $task->title }}</span>
                            <x-dashboard.status-badge status="overdue" />
                            <span class="task-preview__meta"><span>{{ $task->assignee?->name ?? 'Belum ditugaskan' }} · {{ $task->branch->name }}</span><span class="text-orange">Tenggat: {{ $task->due_at->format('d M H:i') }}</span></span>
                        </article>
                    @empty
                        <p class="dialog-empty">Tidak ada task terlambat pada filter ini.</p>
                    @endforelse
                </div>
                <a class="text-link task-panel__link" href="{{ route('tasks.index', ['status' => 'overdue']) }}">Lihat task terlambat →</a>
            </article>
            <article class="card task-panel">
                <x-dashboard.panel-heading icon="schedule" title="Mendekati Tenggat">
                    <span class="count-badge">48 jam mendatang</span>
                </x-dashboard.panel-heading>
                <div class="task-preview-list">
                    @forelse ($upcomingTasks as $task)
                        <article class="task-preview">
                            <span class="task-preview__title">{{ $task->title }}</span>
                            <x-dashboard.status-badge status="in_progress" />
                            <span class="task-preview__meta"><span>{{ $task->assignee?->name ?? 'Belum ditugaskan' }} · {{ $task->branch->name }}</span><span>Tenggat: {{ $task->due_at->format('d M H:i') }}</span></span>
                        </article>
                    @empty
                        <p class="dialog-empty">Tidak ada tenggat dalam 48 jam pada filter ini.</p>
                    @endforelse
                </div>
                <a class="text-link task-panel__link" href="{{ route('tasks.index', ['status' => 'in_progress']) }}">Lihat task aktif →</a>
            </article>
        </section>

        <section class="card branch-panel" id="branches" aria-labelledby="branches-title">
            <x-dashboard.panel-heading icon="apartment" title="Performa Cabang" subtitle="Agregasi status task per cabang">
                <label class="branch-sort"><span>Urutkan:</span>
                    <select id="branch-sort" aria-label="Urutkan cabang">
                        <option value="completion">Completion Rate</option>
                        <option value="name">Nama Cabang</option>
                        <option value="tasks">Jumlah Task</option>
                    </select>
                </label>
            </x-dashboard.panel-heading>
            <div class="branch-table-wrap">
                <table class="branch-table">
                    <thead><tr><th scope="col">Cabang</th><th scope="col">Total</th><th scope="col">Selesai</th><th scope="col">Dalam Pengerjaan</th><th scope="col">Terlambat</th><th scope="col">Completion Rate</th><th scope="col">Kemajuan</th></tr></thead>
                    <tbody id="branch-table-body">
                        @forelse ($branches as $branch)
                            @php $completion = $branch->total_tasks ? round($branch->completed_tasks / $branch->total_tasks * 100, 1) : 0; @endphp
                            <tr data-branch-row data-branch-name="{{ $branch->name }}" data-branch-total="{{ $branch->total_tasks }}" data-branch-completion="{{ $completion }}">
                                <th scope="row"><a class="branch-name" href="{{ route('dashboard', array_merge($filters, ['branch' => $branch->id])) }}"><span class="material-symbols-outlined" aria-hidden="true">location_on</span>{{ $branch->name }}</a></th>
                                <td>{{ $branch->total_tasks }}</td><td>{{ $branch->completed_tasks }}</td><td>{{ $branch->in_progress_tasks }}</td><td class="text-orange">{{ $branch->overdue_tasks }}</td>
                                <td>{{ number_format($completion, 1) }}%</td><td><span class="progress-track"><span class="progress-fill" style="width: {{ $completion }}%"></span></span></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="dialog-empty">Belum ada cabang. Cabang akan tercatat saat task pertama dibuat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <div class="activity-grid">
            <section class="card activity-panel" id="activity" aria-labelledby="activity-title">
                <x-dashboard.panel-heading icon="history" title="Aktivitas Terkini" subtitle="Perubahan yang tersimpan di audit log" />
                <ol class="activity-list">
                    @forelse ($activities as $activity)
                        <li><time datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->format('d M H:i') }}</time><p><strong>{{ $activity->user?->name ?? 'Pengguna dihapus' }}</strong> {{ $activity->description }}.</p></li>
                    @empty
                        <li><p>Belum ada aktivitas yang tercatat.</p></li>
                    @endforelse
                </ol>
            </section>

            <div class="organization-stack">
                <section class="card users-summary" aria-labelledby="users-summary-title">
                    <x-dashboard.panel-heading icon="groups" title="Pengguna Terdaftar">
                        @if (auth()->user()->isSuperAdmin())
                            <button type="button" class="panel-icon-button" data-action="open-users" aria-label="Tambah pengguna"><span class="material-symbols-outlined" aria-hidden="true">person_add</span></button>
                        @endif
                    </x-dashboard.panel-heading>
                    <strong class="summary-number">{{ number_format($dashboard['usersCount']) }}</strong>
                    <span class="summary-caption">Akun</span>
                    <div class="user-role-chips"><span>Super Admin: {{ $dashboard['superAdminCount'] }}</span><span>Admin Cabang: {{ $dashboard['branchAdminCount'] }}</span><span>Staff: {{ $dashboard['staffCount'] }}</span></div>
                    @if (auth()->user()->isSuperAdmin())
                        <button class="text-link" type="button" data-action="open-users">Tambah Pengguna <span aria-hidden="true">→</span></button>
                    @endif
                </section>
                <section class="card organization-summary" id="organization" aria-labelledby="organization-title">
                    <x-dashboard.panel-heading icon="domain" title="Struktur Organisasi" />
                    <div class="organization-stats">
                        <div><strong>{{ $dashboard['activeBranchesCount'] }}</strong><span>Cabang Aktif</span></div>
                        <div><strong>{{ $dashboard['divisionsCount'] }}</strong><span>Divisi</span></div>
                    </div>
                    <p class="database-status"><span>Statistik diperbarui dari database</span><span aria-label="Terhubung" title="Terhubung"></span></p>
                </section>
            </div>
        </div>
    </div>
@endsection

@push('dialogs')
    @if (auth()->user()->role !== 'staff')
    <dialog class="dialog" id="create-task-dialog" aria-labelledby="create-task-title">
        <form method="POST" action="{{ route('tasks.store') }}">
            @csrf
            <div class="dialog__header">
                <div><span class="dialog__eyebrow">TASK OPERASIONAL</span><h2 id="create-task-title">Buat Task Baru</h2><p>Task disimpan ke database dan aktivitasnya tercatat.</p></div>
                <button class="icon-button" type="button" data-close-dialog aria-label="Tutup formulir task"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
            </div>
            <div class="dialog__body form-grid">
                <label class="form-field form-field--full" for="task-title">Nama task<input id="task-title" name="title" type="text" value="{{ old('title') }}" maxlength="120" required placeholder="Contoh: Kalibrasi sensor robot"></label>
                <label class="form-field" for="task-branch">Cabang<input id="task-branch" name="branch" value="{{ old('branch') }}" maxlength="120" required list="branch-options" placeholder="Nama cabang"></label>
                <label class="form-field" for="task-division">Divisi<input id="task-division" name="division" value="{{ old('division') }}" maxlength="120" required list="division-options" placeholder="Nama divisi"></label>
                <datalist id="branch-options">@foreach ($branches as $branch)<option value="{{ $branch->name }}">@endforeach</datalist>
                <datalist id="division-options">@foreach ($divisions as $division)<option value="{{ $division->name }}">@endforeach</datalist>
                <label class="form-field" for="task-assignee">Penanggung jawab
                    <select id="task-assignee" name="assignee_id"><option value="">Belum ditugaskan</option>@foreach ($assignees as $user)<option value="{{ $user->id }}" @selected((string) old('assignee_id') === (string) $user->id)>{{ $user->name }} ({{ $user->email }})</option>@endforeach</select>
                </label>
                <label class="form-field" for="task-due">Tenggat waktu<input id="task-due" name="due_at" type="datetime-local" value="{{ old('due_at') }}"></label>
                <label class="form-field" for="task-priority">Prioritas<select id="task-priority" name="priority"><option value="normal">Normal</option><option value="medium">Medium</option><option value="high">High</option></select></label>
                <label class="form-field form-field--full" for="task-description">Deskripsi<textarea id="task-description" name="description" rows="3" maxlength="5000">{{ old('description') }}</textarea></label>
                <label class="form-field form-field--check"><input type="checkbox" name="personal" value="1" @checked(old('personal'))> Task personal</label>
            </div>
            <div class="dialog__footer"><button class="button button--subtle" type="button" data-close-dialog>Batal</button><button class="button button--orange" type="submit"><span class="material-symbols-outlined" aria-hidden="true">add_task</span>Simpan Task</button></div>
        </form>
    </dialog>
    @endif

    @if (auth()->user()->isSuperAdmin())
        <dialog class="dialog" id="users-dialog" aria-labelledby="users-dialog-title">
            <div class="dialog__header">
                <div><span class="dialog__eyebrow">AKUN AKTIF</span><h2 id="users-dialog-title">Tambah Pengguna</h2><p>Berikan kata sandi awal secara aman kepada pengguna baru.</p></div>
                <button class="icon-button" type="button" data-close-dialog aria-label="Tutup pengelolaan pengguna"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
            </div>
            <div class="dialog__body">
                <div class="user-list">
                    @foreach ($users as $user)
                        <div class="user-list__item"><span class="user-list__avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($user->name, 0, 1)) }}</span><span class="user-list__copy"><strong>{{ $user->name }}</strong><small>{{ $user->branch?->name ?? $user->email }}</small></span><span class="user-list__role">{{ str_replace('_', ' ', $user->role) }}</span></div>
                    @endforeach
                </div>
                <form id="create-user-form" method="POST" action="{{ route('users.store') }}" class="form-grid user-form">
                    @csrf
                    <label class="form-field" for="user-name">Nama pengguna<input id="user-name" name="name" value="{{ old('name') }}" maxlength="80" required placeholder="Nama lengkap"></label>
                    <label class="form-field" for="user-email">Email<input id="user-email" name="email" type="email" value="{{ old('email') }}" maxlength="255" required autocomplete="off"></label>
                    <label class="form-field" for="user-role">Peran<select id="user-role" name="role"><option value="staff">PIC / Staff</option><option value="branch_admin">Admin Cabang</option></select></label>
                    <label class="form-field" for="user-branch">Cabang<select id="user-branch" name="branch_id"><option value="">Belum ditentukan</option>@foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((string) old('branch_id') === (string) $branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
                    <label class="form-field" for="user-password">Kata sandi<input id="user-password" name="password" type="password" minlength="12" required autocomplete="new-password"></label>
                    <label class="form-field" for="user-password-confirmation">Konfirmasi kata sandi<input id="user-password-confirmation" name="password_confirmation" type="password" minlength="12" required autocomplete="new-password"></label>
                    <div class="dialog__footer form-field--full"><button class="button button--teal" type="submit"><span class="material-symbols-outlined" aria-hidden="true">person_add</span>Simpan Pengguna</button></div>
                </form>
            </div>
        </dialog>
    @endif
@endpush

@push('scripts')
    @if ($errors->any() && old('title'))
        <script>document.addEventListener('DOMContentLoaded', () => document.querySelector('#create-task-dialog')?.showModal());</script>
    @elseif ($errors->any() && old('email'))
        @if (auth()->user()->isSuperAdmin())
            <script>document.addEventListener('DOMContentLoaded', () => document.querySelector('#users-dialog')?.showModal());</script>
        @endif
    @endif
@endpush
