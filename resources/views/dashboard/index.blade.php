@extends('layouts.dashboard')

@section('title', auth()->user()->isSuperAdmin() ? 'Dasbor Admin Super' : (auth()->user()->isBranchAdmin() ? 'Dasbor Admin Cabang' : 'Dasbor Karyawan'))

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

        <section class="welcome-card dashboard-welcome-card" aria-labelledby="welcome-title">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1 id="welcome-title">
                        <span class="welcome-card__greeting-icon" aria-hidden="true">👋</span>
                        {{ $dashboard['greeting'] }}, {{ auth()->user()->name }}!
                    </h1>
                    <span class="welcome-card__divider" aria-hidden="true"></span>
                    <p class="welcome-card__meta">
                        <span class="material-symbols-outlined" aria-hidden="true">calendar_today</span>
                        {{ $dashboard['dateLabel'] }}
                    </p>
                </div>
            </div>
            <button class="button button--orange welcome-card__action" type="button" data-action="open-task-form">
                <span class="material-symbols-outlined" aria-hidden="true">add_task</span>
                Buat Tugas Baru
            </button>
        </section>

        <form class="filter-panel card dashboard-filter-panel{{ auth()->user()->role === 'staff' ? ' dashboard-filter-panel--staff' : '' }}" id="dashboard-filters" data-date-range-always-visible="{{ auth()->user()->role === 'staff' ? 'true' : 'false' }}" method="GET" action="{{ route('dashboard') }}" aria-label="Filter dasbor">
            <div class="filter-panel__period">
                <label class="field-label" for="period-filter">Periode Pembuatan Tugas</label>
                <div class="period-control">
                    <select id="period-filter" name="period" class="field-control period-select">
                        @foreach (['today' => 'Hari Ini', '7days' => '7 Hari Terakhir', 'month' => 'Bulan Ini'] as $period => $label)
                            <option value="{{ $period }}" @selected($filters['period'] === $period)>{{ $label }}</option>
                        @endforeach
                        @unless (auth()->user()->role === 'staff')
                            <option value="custom" @selected($filters['period'] === 'custom')>Rentang Tanggal</option>
                        @endunless
                    </select>
                    <div class="custom-range" id="custom-range" @if (auth()->user()->role !== 'staff' && $filters['period'] !== 'custom') hidden @endif>
                        <label class="sr-only" for="custom-start">Tanggal mulai</label>
                        <input id="custom-start" name="start" type="date" value="{{ old('start', $filters['start'] ?? '') }}" @required(auth()->user()->role !== 'staff' && $filters['period'] === 'custom')>
                        <label class="sr-only" for="custom-end">Tanggal akhir</label>
                        <input id="custom-end" name="end" type="date" value="{{ old('end', $filters['end'] ?? '') }}" @required(auth()->user()->role !== 'staff' && $filters['period'] === 'custom')>
                        <button class="button button--subtle" type="submit">Terapkan</button>
                    </div>
                </div>
            </div>
            @if (auth()->user()->isSuperAdmin())
                <div class="filter-panel__select">
                    <label class="field-label" for="branch-filter">Cabang Operasional</label>
                    <select id="branch-filter" name="branch" class="field-control">
                        <option value="">Semua Cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) ($filters['branch'] ?? '') === (string) $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if (auth()->user()->isSuperAdmin() || auth()->user()->isBranchAdmin())
                <div class="filter-panel__select filter-panel__division">
                    <label class="field-label" for="division-filter">Divisi Tim</label>
                    <select id="division-filter" name="division" class="field-control">
                        <option value="">Semua Divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string) ($filters['division'] ?? '') === (string) $division->id)>{{ $division->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <button type="button" class="reset-button" data-action="reset-filters"><span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Atur Ulang Filter</button>
        </form>

        <p class="filter-summary" aria-live="polite">
            {{ number_format($metrics['total']) }} tugas ·
            @if (isset($filters['start'], $filters['end']))
                rentang {{ \Illuminate\Support\Carbon::parse($filters['start'])->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($filters['end'])->format('d/m/Y') }}
            @else
                periode {{ $filters['period'] === '7days' ? '7 hari terakhir' : ($filters['period'] === 'today' ? 'hari ini' : 'bulan ini') }}
            @endif
        </p>

        <section class="kpi-grid" aria-label="Ringkasan tugas">
            <x-dashboard.metric-card label="Total Tugas" :value="$metrics['total']" icon="format_list_bulleted" detail="Jumlah tugas pada filter aktif" status="all" />
            <x-dashboard.metric-card label="Sedang Dikerjakan" :value="$metrics['in_progress']" icon="autorenew" tone="blue" detail="Belum melewati tenggat" status="in_progress" />
            <x-dashboard.metric-card label="Selesai" :value="$metrics['completed']" icon="task_alt" detail="Tugas terselesaikan" status="completed" />
            <x-dashboard.metric-card label="Terlambat" :value="$metrics['overdue']" icon="warning" tone="orange" detail="Dihitung dari tenggat tugas" status="overdue" />
        </section>

        <div class="overview-grid">
            <section class="card distribution-card" id="distribution" aria-labelledby="distribution-title">
                <x-dashboard.panel-heading icon="donut_small" title="Distribusi Beban Kerja" subtitle="Status tugas berdasarkan data tersimpan">
                    <span class="panel-heading__aside">{{ number_format($metrics['total']) }} Total Tugas</span>
                </x-dashboard.panel-heading>
                @php
                    $completedPercent = $metrics['total'] ? round($metrics['completed'] / $metrics['total'] * 100, 1) : 0;
                    $progressPercent = $metrics['total'] ? round($metrics['in_progress'] / $metrics['total'] * 100, 1) : 0;
                    $overduePercent = $metrics['total'] ? round($metrics['overdue'] / $metrics['total'] * 100, 1) : 0;
                @endphp
                <div class="distribution-content">
                    <div class="donut-chart" role="img" aria-label="Distribusi {{ $metrics['total'] }} tugas" style="--done-angle: {{ $completedPercent }}%; --progress-angle: {{ $progressPercent }}%; @if ($metrics['total'] === 0) background: conic-gradient(var(--dashboard-border) 0 100%); @endif">
                        <span class="donut-chart__hole"><strong>{{ number_format($metrics['total']) }}</strong><small>TUGAS</small></span>
                    </div>
                    <div class="chart-legend">
                        @foreach ([
                            ['completed', 'Selesai', $metrics['completed'], $completedPercent, 'done'],
                            ['in_progress', 'Sedang Dikerjakan', $metrics['in_progress'], $progressPercent, 'progress'],
                            ['overdue', 'Terlambat', $metrics['overdue'], $overduePercent, 'overdue'],
                        ] as [$status, $label, $count, $percent, $tone])
                            <a class="chart-legend__item" href="{{ route('tasks.index', ['status' => $status]) }}">
                                <span class="legend-swatch legend-swatch--{{ $tone }}"></span><span>{{ $label }}</span><strong>{{ number_format($count) }}</strong><small>{{ number_format($percent, 1) }}%</small>
                            </a>
                        @endforeach
                    </div>
                </div>
                <p class="chart-note"><span class="material-symbols-outlined" aria-hidden="true">info</span>Tugas aktif otomatis menjadi terlambat saat tenggat waktunya terlewati.</p>
            </section>

            <section class="card telemetry-card" aria-labelledby="recent-tasks-title">
                <x-dashboard.panel-heading icon="assignment" title="Tugas Terbaru" subtitle="Pekerjaan yang baru tersimpan">
                    <a class="text-link" href="{{ route('tasks.index') }}">Semua tugas →</a>
                </x-dashboard.panel-heading>
                <div class="task-preview-list">
                    @forelse ($recentTasks as $task)
                        <article class="task-preview">
                            <span class="task-preview__title">{{ $task->title }}</span>
                            <x-dashboard.status-badge :status="$task->status === 'completed' ? 'completed' : ($task->due_at && $task->due_at->isPast() ? 'overdue' : 'in_progress')" />
                            <span class="task-preview__meta"><span>{{ $task->branch->name }} · {{ $task->division->name }}</span><span>{{ $task->visible_assignee_names }}</span></span>
                        </article>
                    @empty
                        <p class="dialog-empty task-preview-empty">
                            <span class="material-symbols-outlined" aria-hidden="true">description</span>
                            <span>Belum ada tugas. Buat tugas pertama agar ringkasan mulai terisi.</span>
                        </p>
                    @endforelse
                </div>
            </section>
        </div>

        <section class="task-panels" id="tasks" aria-label="Tugas yang membutuhkan perhatian">
            <article @class(['card task-panel task-panel--overdue', 'has-overdue-tasks' => $overdueTasks->isNotEmpty()])>
                <x-dashboard.panel-heading :icon="$overdueTasks->isNotEmpty() ? 'error' : 'check_circle'" title="Tugas Terlambat">
                    <span @class(['count-badge', 'count-badge--orange' => $metrics['overdue'] > 0, 'count-badge--muted' => $metrics['overdue'] === 0])>{{ number_format($metrics['overdue']) }} tugas</span>
                </x-dashboard.panel-heading>
                <div class="task-preview-list">
                    @forelse ($overdueTasks as $task)
                        <article class="task-preview">
                            <span class="task-preview__title">{{ $task->title }}</span>
                            <x-dashboard.status-badge status="overdue" />
                            <span class="task-preview__meta"><span>{{ $task->visible_assignee_names }} · {{ $task->branch->name }}</span><span class="text-orange">Tenggat: {{ $task->due_at->format('d M H:i') }}</span></span>
                        </article>
                    @empty
                        <p class="task-panel-empty" role="status">
                            <span class="material-symbols-outlined" aria-hidden="true">sentiment_satisfied</span>
                            <span>Tidak ada tugas terlambat.</span>
                        </p>
                    @endforelse
                </div>
                <a class="text-link task-panel__link" href="{{ route('tasks.index', ['status' => 'overdue']) }}">Lihat tugas terlambat →</a>
            </article>
            <article class="card task-panel task-panel--upcoming">
                <x-dashboard.panel-heading icon="schedule" title="Mendekati Tenggat">
                    <span class="count-badge count-badge--amber">48 jam mendatang</span>
                </x-dashboard.panel-heading>
                <div class="task-preview-list">
                    @forelse ($upcomingTasks as $task)
                        <article class="task-preview">
                            <span class="task-preview__title">{{ $task->title }}</span>
                            <x-dashboard.status-badge status="in_progress" />
                            <span class="task-preview__meta"><span>{{ $task->visible_assignee_names }} · {{ $task->branch->name }}</span><span class="text-amber">Tenggat: {{ $task->due_at->format('d M H:i') }}</span></span>
                        </article>
                    @empty
                        <p class="task-panel-empty" role="status">Tidak ada tenggat dalam 48 jam pada filter ini.</p>
                    @endforelse
                </div>
                <a class="text-link task-panel__link" href="{{ route('tasks.index', ['status' => 'in_progress']) }}">Lihat tugas aktif →</a>
            </article>
        </section>

        <section class="card branch-panel" id="branches" aria-labelledby="branches-title">
            <x-dashboard.panel-heading icon="apartment" title="Performa Cabang" subtitle="Agregasi status tugas per cabang">
                <label class="branch-sort"><span>Urutkan:</span>
                    <select id="branch-sort" aria-label="Urutkan cabang">
                        <option value="completion">Tingkat Penyelesaian</option>
                        <option value="name">Nama Cabang</option>
                        <option value="tasks">Jumlah Tugas</option>
                    </select>
                </label>
            </x-dashboard.panel-heading>
            <div class="branch-table-wrap">
                <table class="branch-table">
                    <thead><tr><th scope="col">Cabang</th><th scope="col">Total</th><th scope="col">Selesai</th><th scope="col">Dalam Pengerjaan</th><th scope="col">Terlambat</th><th scope="col">Tingkat Penyelesaian</th><th scope="col">Kemajuan</th></tr></thead>
                    <tbody id="branch-table-body">
                        @forelse ($branches as $branch)
                            @php $completion = $branch->total_tasks ? round($branch->completed_tasks / $branch->total_tasks * 100, 1) : 0; @endphp
                            <tr data-branch-row data-branch-name="{{ $branch->name }}" data-branch-total="{{ $branch->total_tasks }}" data-branch-completion="{{ $completion }}">
                                <th scope="row"><a class="branch-name" href="{{ route('dashboard', array_merge($filters, ['branch' => $branch->id])) }}"><span class="material-symbols-outlined" aria-hidden="true">location_on</span>{{ $branch->name }}</a></th>
                                <td>{{ $branch->total_tasks }}</td><td>{{ $branch->completed_tasks }}</td><td>{{ $branch->in_progress_tasks }}</td><td class="text-orange">{{ $branch->overdue_tasks }}</td>
                                <td>{{ number_format($completion, 1) }}%</td><td><span class="progress-track"><span class="progress-fill" style="width: {{ $completion }}%"></span></span></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="dialog-empty">Belum ada cabang. Cabang akan tercatat saat tugas pertama dibuat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <div class="activity-grid">
            <section class="card activity-panel" id="activity" aria-labelledby="activity-title">
                <x-dashboard.panel-heading icon="history" title="Aktivitas Terkini" subtitle="Perubahan yang tersimpan di riwayat audit" />
                <ol class="activity-list">
                    @forelse ($activities as $activity)
                        @php
                            [$activityIcon, $activityType] = match (true) {
                                str_contains($activity->action, 'created') => ['add', 'added'],
                                str_contains($activity->action, 'updated') => ['edit', 'edited'],
                                str_contains($activity->action, 'deleted'), str_contains($activity->action, 'archived') => ['delete', 'removed'],
                                default => ['history', 'updated'],
                            };
                        @endphp
                        <li class="activity-item activity-item--{{ $activityType }}">
                            <span class="activity-item__icon material-symbols-outlined" aria-hidden="true">{{ $activityIcon }}</span>
                            <div class="activity-item__content">
                                <p><strong>{{ $activity->user?->name ?? 'Pengguna dihapus' }}</strong></p>
                                <p>{{ $activity->description }}.</p>
                                <time datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->format('d M Y · H:i') }}</time>
                            </div>
                        </li>
                    @empty
                        <li class="activity-empty">
                            <span class="material-symbols-outlined" aria-hidden="true">schedule</span>
                            <p>Belum ada aktivitas tercatat hari ini.</p>
                        </li>
                    @endforelse
                </ol>
            </section>

            <div class="organization-stack">
                <section class="card users-summary" aria-labelledby="users-summary-title">
                    <x-dashboard.panel-heading icon="groups" title="Pengguna Terdaftar">
                        @can('create', \App\Models\User::class)
                            <a href="{{ route('users.index') }}" class="panel-icon-button" aria-label="Tambah pengguna"><span class="material-symbols-outlined" aria-hidden="true">person_add</span></a>
                        @endcan
                    </x-dashboard.panel-heading>
                    <strong class="summary-number">{{ number_format($dashboard['usersCount']) }}</strong>
                    <span class="summary-caption">Akun</span>
                    <div class="user-role-chips"><span>Admin Super: {{ $dashboard['superAdminCount'] }}</span><span>Admin Cabang: {{ $dashboard['branchAdminCount'] }}</span><span>Karyawan: {{ $dashboard['staffCount'] }}</span></div>
                    @can('viewAny', \App\Models\User::class)
                        <a class="text-link" href="{{ route('users.index') }}">Kelola Pengguna <span aria-hidden="true">→</span></a>
                    @endcan
                </section>
                <section class="card organization-summary" id="organization" aria-labelledby="organization-title">
                    <x-dashboard.panel-heading icon="domain" title="Struktur Organisasi" />
                    <div class="organization-stats">
                        <div><strong>{{ $dashboard['activeBranchesCount'] }}</strong><span>Cabang Aktif</span></div>
                        <div><strong>{{ $dashboard['divisionsCount'] }}</strong><span>Divisi</span></div>
                    </div>
                    <p class="database-status"><span>Statistik diperbarui dari basis data</span><span aria-label="Terhubung" title="Terhubung"></span></p>
                </section>
            </div>
        </div>
    </div>
@endsection

@push('dialogs')
    <dialog class="dialog task-dialog" id="create-task-dialog" aria-labelledby="create-task-title">
        <form method="POST" action="{{ route('tasks.store') }}" enctype="multipart/form-data" data-task-form>
            @csrf
            <div class="dialog__header">
                <div><h2 id="create-task-title">Buat Tugas Baru</h2><p>Isi informasi tugas dan penerima. Status awal ditentukan otomatis.</p></div>
                <button class="icon-button" type="button" data-close-dialog aria-label="Tutup formulir tugas"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
            </div>
            <div class="dialog__body">
                <div class="task-form-layout">
                    <div class="task-form-main">
                        <label class="form-field" for="task-title">Nama tugas
                            <input id="task-title" name="title" type="text" value="{{ old('title') }}" maxlength="120" required placeholder="Contoh: Kalibrasi sensor robot">
                        </label>
                        <div class="form-field">
                            <label for="task-description-editor">Deskripsi (opsional)</label>
                            <div class="task-rich-editor" data-rich-text-editor>
                                <div class="task-rich-editor__toolbar" role="toolbar" aria-label="Pemformatan deskripsi">
                                    <button type="button" data-editor-command="bold" aria-label="Tebalkan teks" title="Tebalkan teks"><strong>B</strong></button>
                                    <button type="button" data-editor-command="italic" aria-label="Miringkan teks" title="Miringkan teks"><em>I</em></button>
                                    <button type="button" data-editor-command="insertUnorderedList" aria-label="Buat daftar bullet" title="Buat daftar bullet"><span aria-hidden="true">•</span> Daftar</button>
                                    <button type="button" data-editor-command="insertOrderedList" aria-label="Buat daftar bernomor" title="Buat daftar bernomor"><span aria-hidden="true">1.</span> Daftar Bernomor</button>
                                </div>
                                <div id="task-description-editor" class="task-rich-editor__content" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Deskripsi tugas" data-rich-text-content data-placeholder="Tulis deskripsi tugas..."></div>
                            </div>
                            <textarea id="task-description" name="description" rows="3" maxlength="5000" data-rich-text-source hidden>{{ old('description') }}</textarea>
                        </div>
                        <div class="form-field">
                            <label for="task-attachment">Lampiran (opsional)</label>
                            <div class="file-upload" data-file-upload>
                                <input class="file-upload__input" id="task-attachment" name="attachment" type="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv" data-file-input tabindex="-1" aria-hidden="true">
                                <button class="file-upload__dropzone" type="button" data-file-select aria-controls="task-attachment" aria-describedby="task-attachment-help">
                                    <span class="material-symbols-outlined" aria-hidden="true">cloud_upload</span>
                                    <span>Seret File ke sini atau <strong>Pilih File</strong></span>
                                </button>
                                <div class="file-upload__selected" data-file-selected role="status" aria-live="polite" hidden></div>
                            </div>
                            <small id="task-attachment-help">PDF, JPG, PNG, DOCX, XLSX, atau CSV; maksimal 10 MB.</small>
                        </div>
                    </div>
                    <div class="task-form-settings">
                        @if (auth()->user()->role === 'staff')
                            <p class="task-form-note">Tugas ini akan diberikan kepada akun Anda.</p>
                        @else
                            <div class="form-field assignee-picker" data-assignee-picker data-assignee-search-url="{{ route('tasks.assignees') }}">
                                <label for="dashboard-assignee-search">Penerima tugas</label>
                                <div class="assignee-picker__control">
                                    <input id="dashboard-assignee-search" type="search" placeholder="Cari nama, nama pengguna, cabang, atau divisi…" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="dashboard-assignee-results" aria-describedby="dashboard-assignee-help" data-assignee-search>
                                    <div class="assignee-picker__selected" data-assignee-selected aria-live="polite"></div>
                                    <div class="assignee-picker__results" id="dashboard-assignee-results" role="listbox" aria-label="Pilih penerima tugas" aria-multiselectable="true" hidden data-assignee-results></div>
                                    <select id="task-assignee" class="assignee-picker__native" name="assignee_ids[]" multiple size="5" required aria-describedby="dashboard-assignee-help" data-assignee-options>
                                        @foreach ($assignees as $user)
                                            <option value="{{ $user->id }}" data-branch-id="{{ $user->branch_id }}" data-name="{{ $user->name }}" data-branch="{{ $user->branch?->name ?? 'Tanpa cabang' }}" data-division="{{ $user->division?->name ?? 'Tanpa divisi' }}" @selected(in_array((string) $user->id, (array) old('assignee_ids', []), true))>{{ $user->name }} · {{ $user->branch?->name ?? 'Tanpa cabang' }} · {{ $user->division?->name ?? 'Tanpa divisi' }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <small id="dashboard-assignee-help">Cabang dan divisi diambil dari profil penerima.</small>
                            </div>
                        @endif
                        <label class="form-field" for="task-due">Tenggat Waktu
                            <input id="task-due" name="due_at" type="datetime-local" value="{{ old('due_at') }}" required>
                        </label>
                        <label class="form-field" for="task-priority">Prioritas
                            <span class="task-priority-select" data-priority-select data-priority="{{ old('priority', 'low') }}">
                                <span class="task-priority-select__dot" aria-hidden="true"></span>
                                <select id="task-priority" name="priority" required>
                                    <option value="low" @selected(old('priority', 'low') === 'low')>Rendah</option>
                                    <option value="medium" @selected(old('priority') === 'medium')>Sedang</option>
                                    <option value="high" @selected(old('priority') === 'high')>Tinggi</option>
                                </select>
                            </span>
                        </label>
                        <label class="form-field" for="task-status">Status Tugas
                            <select id="task-status" name="status" required data-task-initial-status>
                                @foreach ($statuses as $status)
                                    <option value="{{ $status->slug }}" @selected(old('status', $defaultTaskStatus) === $status->slug)>{{ $status->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </div>
            </div>
            <div class="dialog__footer"><button class="button button--subtle" type="button" data-close-dialog>Batal</button><button class="button button--orange" type="submit"><span class="material-symbols-outlined" aria-hidden="true">add_task</span>Simpan Tugas</button></div>
        </form>
    </dialog>

@endpush

@push('scripts')
    @if ($errors->any() && old('title'))
        <script>document.addEventListener('DOMContentLoaded', () => document.querySelector('#create-task-dialog')?.showModal());</script>
    @endif
@endpush
