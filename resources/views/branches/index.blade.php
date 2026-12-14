@extends('layouts.dashboard')

@section('title', auth()->user()->isBranchAdmin() ? 'Dasbor Cabang' : 'Manajemen Cabang')

@section('content')
    @php
        $branchDashboardQuery = array_filter([
            'q' => $filters['q'],
            'status' => $filters['status'],
            'sort' => $filters['sort'],
            'direction' => $filters['direction'],
            'per_page' => $filters['per_page'],
            'page' => $branches->currentPage(),
        ], fn (mixed $value): bool => $value !== '' && $value !== null);
    @endphp
    <div class="dashboard-content branches-page" data-branch-management>
        @if (session('status'))
            <p class="users-feedback" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="form-errors users-feedback-errors" role="alert">
                <strong>Data belum dapat disimpan.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="welcome-card task-page__heading branches-page__heading" aria-labelledby="branches-page-title">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1 id="branches-page-title">Dasbor Cabang</h1>
                    <p class="welcome-card__meta">
                        <span class="material-symbols-outlined" aria-hidden="true">store</span>
                        {{ auth()->user()->isBranchAdmin() ? 'Ringkasan performa, aktivitas, dan akses cepat cabang Anda.' : 'Ringkasan performa, aktivitas, dan akses cepat seluruh cabang.' }}
                    </p>
                </div>
            </div>
            @can('create', \App\Models\Branch::class)
                <a class="button button--orange welcome-card__action" href="{{ route('branches.create') }}">
                    <span class="material-symbols-outlined" aria-hidden="true">add</span>
                    <span>Tambah Cabang</span>
                </a>
            @endcan
        </section>

        <section class="kpi-grid branches-summary-grid" aria-label="Ringkasan cabang">
            <article class="metric-card">
                <span class="metric-card__top"><span>Total Cabang</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">store</span></span>
                <span class="metric-card__value">{{ number_format($metrics['total']) }}</span>
                <span class="metric-card__detail">Semua cabang terdaftar</span>
            </article>
            <article class="metric-card metric-card--blue">
                <span class="metric-card__top"><span>Cabang Aktif</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">verified</span></span>
                <span class="metric-card__value">{{ number_format($metrics['active']) }}</span>
                <span class="metric-card__detail">Dapat menerima penugasan baru</span>
            </article>
            <article class="metric-card">
                <span class="metric-card__top"><span>Total Anggota</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">groups</span></span>
                <span class="metric-card__value">{{ number_format($metrics['members']) }}</span>
                <span class="metric-card__detail">Akun yang terhubung ke cabang</span>
            </article>
            <article class="metric-card metric-card--orange">
                <span class="metric-card__top"><span>Total Divisi</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">schema</span></span>
                <span class="metric-card__value">{{ number_format($metrics['divisions']) }}</span>
                <span class="metric-card__detail">Struktur divisi per cabang</span>
            </article>
            <article class="metric-card metric-card--blue">
                <span class="metric-card__top"><span>Total Tugas</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">task_alt</span></span>
                <span class="metric-card__value">{{ number_format($metrics['tasks']) }}</span>
                <span class="metric-card__detail">Tugas yang terkait cabang</span>
            </article>
            <article class="metric-card metric-card--orange">
                <span class="metric-card__top"><span>Tugas Terlambat</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">warning</span></span>
                <span class="metric-card__value">{{ number_format($metrics['overdue']) }}</span>
                <span class="metric-card__detail">Belum selesai dan melewati tenggat waktu</span>
            </article>
        </section>

        <section class="card branch-dashboard-panel" aria-labelledby="branch-task-overview-title">
            <div class="branch-section-heading">
                <div>
                    <h2 id="branch-task-overview-title">Ringkasan Tugas</h2>
                    <p>Distribusi status tugas aktif yang melibatkan cabang.</p>
                </div>
                <a class="button button--subtle" href="{{ route('tasks.index') }}">Buka Manajemen Tugas</a>
            </div>
            <div class="branch-task-distribution">
                @foreach ([
                    'todo' => ['Belum dimulai', 'pending_actions'],
                    'in_progress' => ['Sedang dikerjakan', 'autorenew'],
                    'completed' => ['Selesai', 'task_alt'],
                    'overdue' => ['Terlambat', 'warning'],
                ] as $status => [$label, $icon])
                    @php
                        $count = $taskOverview[$status];
                        $percentage = $taskOverview['total'] > 0 ? min(100, (int) round($count / $taskOverview['total'] * 100)) : 0;
                    @endphp
                    <div class="branch-task-distribution__item">
                        <div class="branch-task-distribution__label">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
                            <span>{{ $label }}</span>
                            <strong>{{ number_format($count) }}</strong>
                        </div>
                        <div class="branch-task-distribution__track" role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percentage }}">
                            <span style="width: {{ $percentage }}%"></span>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="card branch-dashboard-panel" aria-labelledby="branch-performance-title">
            <div class="branch-section-heading">
                <div>
                    <h2 id="branch-performance-title">Performa Cabang</h2>
                    <p>{{ auth()->user()->isBranchAdmin() ? 'Ringkasan anggota, divisi, dan status tugas cabang Anda.' : 'Perbandingan anggota, divisi, dan status tugas per cabang.' }}</p>
                </div>
            </div>
            <div class="task-table-wrap branches-table-wrap">
                <table class="task-table branch-performance-table">
                    <thead>
                        <tr>
                            <th scope="col">Cabang</th>
                            <th scope="col">Anggota</th>
                            <th scope="col">Divisi</th>
                            <th scope="col">Total Tugas</th>
                            <th scope="col">Berlangsung</th>
                            <th scope="col">Selesai</th>
                            <th scope="col">Terlambat</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($branchPerformance as $branch)
                            <tr>
                                <th scope="row">
                                    <a class="branch-name-link" href="{{ route('branches.show', $branch) }}">{{ $branch->name }}</a>
                                    <small>
                                        <span class="branch-code">{{ $branch->code }}</span>
                                        <span class="users-status-badge {{ $branch->is_active ? 'is-active' : 'is-inactive' }}">{{ $branch->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                    </small>
                                </th>
                                <td>{{ number_format($branch->members_count) }}</td>
                                <td>{{ number_format($branch->divisions_count) }}</td>
                                <td>{{ number_format($branch->tasks_count) }}</td>
                                <td>{{ number_format($branch->in_progress_tasks_count) }}</td>
                                <td>{{ number_format($branch->completed_tasks_count) }}</td>
                                <td>{{ number_format($branch->overdue_tasks_count) }}</td>
                            </tr>
                        @empty
                            <tr><td class="table-empty-cell" colspan="7">Belum ada data performa cabang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="branch-performance-mobile-list">
                @forelse ($branchPerformance as $branch)
                    <article class="branch-performance-mobile-card">
                        <div class="branch-performance-mobile-card__heading">
                            <a class="branch-name-link" href="{{ route('branches.show', $branch) }}">{{ $branch->name }}</a>
                            <span class="users-status-badge {{ $branch->is_active ? 'is-active' : 'is-inactive' }}">{{ $branch->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </div>
                        <p class="branch-code">{{ $branch->code }}</p>
                        <dl>
                            <div><dt>Anggota</dt><dd>{{ number_format($branch->members_count) }}</dd></div>
                            <div><dt>Divisi</dt><dd>{{ number_format($branch->divisions_count) }}</dd></div>
                            <div><dt>Total Tugas</dt><dd>{{ number_format($branch->tasks_count) }}</dd></div>
                            <div><dt>Berlangsung</dt><dd>{{ number_format($branch->in_progress_tasks_count) }}</dd></div>
                            <div><dt>Selesai</dt><dd>{{ number_format($branch->completed_tasks_count) }}</dd></div>
                            <div><dt>Terlambat</dt><dd>{{ number_format($branch->overdue_tasks_count) }}</dd></div>
                        </dl>
                    </article>
                @empty
                    <p class="branch-empty-state">Belum ada data performa cabang.</p>
                @endforelse
            </div>
        </section>

        <section class="task-filter-panel card branches-filter-panel" aria-label="Cari dan filter cabang">
            <div class="branch-section-heading branch-dashboard-list-heading">
                <div>
                    <h2>Daftar Cabang</h2>
                    <p>{{ auth()->user()->isBranchAdmin() ? 'Informasi dan pengelolaan cabang Anda.' : 'Cari cabang atau akses informasi, ubah identitas, dan atur status cabang.' }}</p>
                </div>
            </div>
            <form id="branches-filter-form" class="task-filter-form branches-filter-form" method="GET" action="{{ route('branches.index') }}">
                <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                <label class="task-filter-group">
                    <span class="task-filter-label">Cari cabang</span>
                    <span class="task-search">
                        <span class="material-symbols-outlined" aria-hidden="true">search</span>
                        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nama atau kode cabang">
                    </span>
                </label>
                <label class="task-filter-field">
                    <span class="task-filter-label">Status</span>
                    <select name="status">
                        <option value="">Semua status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                    </select>
                </label>
                <label class="task-filter-field">
                    <span class="task-filter-label">Urutkan berdasarkan</span>
                    <select name="sort">
                        <option value="name" @selected($filters['sort'] === 'name')>Nama cabang</option>
                        <option value="code" @selected($filters['sort'] === 'code')>Kode cabang</option>
                        <option value="administrators" @selected($filters['sort'] === 'administrators')>Jumlah administrator</option>
                        <option value="employees" @selected($filters['sort'] === 'employees')>Jumlah karyawan</option>
                        <option value="divisions" @selected($filters['sort'] === 'divisions')>Jumlah divisi</option>
                    </select>
                </label>
                <label class="task-filter-field">
                    <span class="task-filter-label">Arah</span>
                    <select name="direction">
                        <option value="asc" @selected($filters['direction'] === 'asc')>Naik</option>
                        <option value="desc" @selected($filters['direction'] === 'desc')>Turun</option>
                    </select>
                </label>
                <div class="users-filter-actions branches-filter-actions">
                    <a class="reset-button task-reset-button" href="{{ route('branches.index') }}"><span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Atur Ulang Filter</a>
                    <button class="button button--orange" type="submit">Terapkan</button>
                </div>
            </form>
            <p class="task-filter-summary">Cabang yang ditampilkan: <strong>{{ number_format($branches->total()) }}</strong></p>
            <p class="users-feedback" data-branch-filter-progress role="status" aria-live="polite" hidden>Memperbarui hasil cabang…</p>
            <p class="users-feedback users-feedback-errors" data-branch-filter-error role="alert" hidden>Pencarian gagal diperbarui. Hasil sebelumnya tetap ditampilkan; silakan coba lagi.</p>
        </section>

        <section class="card branches-results-card" aria-label="Daftar cabang">
            <div class="task-table-wrap branches-table-wrap">
                <table class="task-table branches-table">
                    <thead>
                        <tr>
                            <th scope="col">Nama Cabang</th>
                            <th scope="col">Kode</th>
                            <th scope="col">Administrator</th>
                            <th scope="col">Karyawan</th>
                            <th scope="col">Divisi</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($branches as $branch)
                            <tr>
                                <th scope="row">
                                    <a class="branch-name-link" href="{{ route('branches.show', $branch) }}">{{ $branch->name }}</a>
                                    <small>{{ $branch->address ?: 'Alamat belum diisi' }}</small>
                                </th>
                                <td><span class="branch-code">{{ $branch->code }}</span></td>
                                <td>{{ number_format($branch->administrators_count) }}</td>
                                <td>{{ number_format($branch->employees_count) }}</td>
                                <td>{{ number_format($branch->divisions_count) }}</td>
                                <td><span class="users-status-badge {{ $branch->is_active ? 'is-active' : 'is-inactive' }}">{{ $branch->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td>
                                    <div class="users-row-actions branch-row-actions">
                                        <a class="button button--slate" href="{{ route('branches.show', $branch) }}" aria-label="Detail cabang {{ $branch->name }}">Detail</a>
                                        <a class="button button--primary-blue" href="{{ route('branches.edit', ['branch' => $branch] + $branchDashboardQuery + ['return_to_dashboard' => 1]) }}">Ubah</a>
                                        <form method="POST" action="{{ route('branches.status', $branch) }}" data-branch-status-confirm data-branch-name="{{ $branch->name }}" data-next-status="{{ $branch->is_active ? 'inactive' : 'active' }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="button {{ $branch->is_active ? 'button--amber' : 'button--teal' }}" type="submit">{{ $branch->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="table-empty-cell" colspan="7">Belum ada cabang yang sesuai dengan filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="branches-mobile-list">
                @forelse ($branches as $branch)
                    <article class="branch-mobile-card">
                        <div class="branch-mobile-card__heading">
                            <a class="branch-name-link" href="{{ route('branches.show', $branch) }}">{{ $branch->name }}</a>
                            <span class="users-status-badge {{ $branch->is_active ? 'is-active' : 'is-inactive' }}">{{ $branch->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </div>
                        <p class="branch-code">{{ $branch->code }}</p>
                        <dl>
                            <div><dt>Administrator</dt><dd>{{ number_format($branch->administrators_count) }}</dd></div>
                            <div><dt>Karyawan</dt><dd>{{ number_format($branch->employees_count) }}</dd></div>
                            <div><dt>Divisi</dt><dd>{{ number_format($branch->divisions_count) }}</dd></div>
                        </dl>
                        <div class="users-row-actions branch-row-actions">
                            <a class="button button--slate" href="{{ route('branches.show', $branch) }}" aria-label="Detail cabang {{ $branch->name }}">Detail</a>
                            <a class="button button--primary-blue" href="{{ route('branches.edit', ['branch' => $branch] + $branchDashboardQuery + ['return_to_dashboard' => 1]) }}">Ubah</a>
                            <form method="POST" action="{{ route('branches.status', $branch) }}" data-branch-status-confirm data-branch-name="{{ $branch->name }}" data-next-status="{{ $branch->is_active ? 'inactive' : 'active' }}">
                                @csrf
                                @method('PATCH')
                                <button class="button {{ $branch->is_active ? 'button--amber' : 'button--teal' }}" type="submit">{{ $branch->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </div>
                    </article>
                @empty
                    <p class="branch-empty-state">Belum ada cabang yang sesuai dengan filter.</p>
                @endforelse
            </div>

            @php
                $visiblePages = array_values(array_unique(array_filter(
                    [1, $branches->currentPage() - 1, $branches->currentPage(), $branches->currentPage() + 1, $branches->lastPage()],
                    fn (int $page): bool => $page >= 1 && $page <= $branches->lastPage(),
                )));
                sort($visiblePages);
            @endphp
            <div class="task-pagination branches-pagination" id="branches-pagination">
                <form class="branches-pagination__size" method="GET" action="{{ route('branches.index') }}">
                    <input type="hidden" name="q" value="{{ $filters['q'] }}">
                    <input type="hidden" name="status" value="{{ $filters['status'] }}">
                    <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
                    <input type="hidden" name="direction" value="{{ $filters['direction'] }}">
                    <label for="branches-page-size">Baris per halaman</label>
                    <select id="branches-page-size" name="per_page" aria-label="Baris per halaman">
                        @foreach ([10, 20, 50] as $pageSize)
                            <option value="{{ $pageSize }}" @selected((int) $filters['per_page'] === $pageSize)>{{ $pageSize }}</option>
                        @endforeach
                    </select>
                    <span>{{ $branches->firstItem() ?? 0 }}–{{ $branches->lastItem() ?? 0 }} dari {{ number_format($branches->total()) }} cabang</span>
                </form>
                <nav class="branches-pagination__buttons" aria-label="Navigasi halaman cabang">
                    @if ($branches->onFirstPage())
                        <span class="is-disabled" aria-disabled="true" aria-label="Halaman sebelumnya">
                            <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
                        </span>
                    @else
                        <a href="{{ $branches->previousPageUrl() }}" aria-label="Halaman sebelumnya">
                            <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
                        </a>
                    @endif
                    @foreach ($visiblePages as $index => $page)
                        @if ($index > 0 && $page - $visiblePages[$index - 1] > 1)
                            <span class="branches-pagination__ellipsis" aria-hidden="true">…</span>
                        @endif
                        <a href="{{ $branches->url($page) }}" aria-label="Halaman {{ $page }}" @if ($page === $branches->currentPage()) aria-current="page" @endif>
                            {{ $page }}
                        </a>
                    @endforeach
                    @if ($branches->hasMorePages())
                        <a href="{{ $branches->nextPageUrl() }}" aria-label="Halaman berikutnya">
                            <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
                        </a>
                    @else
                        <span class="is-disabled" aria-disabled="true" aria-label="Halaman berikutnya">
                            <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
                        </span>
                    @endif
                </nav>
            </div>
        </section>

        <section class="card branch-dashboard-panel" aria-labelledby="branch-recent-activity-title">
            <div class="branch-section-heading">
                <div>
                    <h2 id="branch-recent-activity-title">Aktivitas Cabang Terbaru</h2>
                    <p>Perubahan administratif cabang dan divisi yang tercatat di riwayat audit.</p>
                </div>
            </div>
            <ol class="branch-activity-list">
                @forelse ($recentActivities as $activity)
                    <li>
                        <span class="branch-activity-list__icon material-symbols-outlined" aria-hidden="true">{{ str_starts_with($activity->action, 'division.') ? 'schema' : 'history' }}</span>
                        <div>
                            <p>{{ $activity->description }}</p>
                            <small>
                                @if ($activity->branch)
                                    <a class="branch-name-link" href="{{ route('branches.show', $activity->branch) }}">{{ $activity->branch->name }}</a>
                                    ·
                                @endif
                                {{ $activity->user?->name ?: 'Pengguna tidak diketahui' }} · {{ $activity->created_at?->format('d M Y, H:i') }}
                            </small>
                        </div>
                    </li>
                @empty
                    <li class="branch-activity-list__empty">Belum ada aktivitas administratif yang tercatat.</li>
                @endforelse
            </ol>
        </section>

        <x-branch-status-confirm-dialog />
    </div>
@endsection
