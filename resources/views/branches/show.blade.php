@extends('layouts.dashboard')

@section('title', $branch->name)

@section('content')
    @php
        $branchDashboardQuery = request()->only(['q', 'status', 'sort', 'direction', 'per_page', 'page']);
        $returnToDashboard = request()->boolean('return_to_dashboard');
        $branchEditQueryParameters = array_merge(
            array_filter($filters, fn (mixed $value): bool => $value !== '' && $value !== null),
            $branchDashboardQuery,
            ['edit' => '1'],
        );
        if ($returnToDashboard) {
            $branchEditQueryParameters['return_to_dashboard'] = '1';
        }
        $shouldOpenBranchEditDialog = request()->boolean('edit') || old('branch_form') !== null;
        $shouldOpenUserForm = old('user_form') !== null;
    @endphp
    <div class="dashboard-content branches-page branch-detail-page">
        @if (session('status'))
            <p class="users-feedback" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="form-errors users-feedback-errors" role="alert">
                <strong>Permintaan belum dapat diproses.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="welcome-card task-page__heading branches-page__heading" aria-labelledby="branch-detail-title">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1 id="branch-detail-title">{{ $branch->name }}</h1>
                    <p class="welcome-card__meta">
                        <span class="material-symbols-outlined" aria-hidden="true">store</span>
                        <span class="branch-code">{{ $branch->code }}</span>
                        <span class="users-status-badge {{ $branch->is_active ? 'is-active' : 'is-inactive' }}">{{ $branch->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </p>
                </div>
            </div>
            <div class="branch-header-actions">
                <button class="button button--primary-blue" type="button" data-action="open-edit-branch-dialog">
                    <span class="material-symbols-outlined" aria-hidden="true">edit</span>
                    <span>Ubah Cabang</span>
                </button>
                <form method="POST" action="{{ route('branches.status', $branch) }}" data-branch-status-confirm data-branch-name="{{ $branch->name }}" data-next-status="{{ $branch->is_active ? 'inactive' : 'active' }}">
                    @csrf
                    @method('PATCH')
                    <button class="button {{ $branch->is_active ? 'button--amber' : 'button--teal' }}" type="submit">{{ $branch->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                </form>
            </div>
        </section>

        <section class="kpi-grid branches-summary-grid" aria-label="Ringkasan {{ $branch->name }}">
            <article class="metric-card">
                <span class="metric-card__top"><span>Total Anggota</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">groups</span></span>
                <span class="metric-card__value">{{ number_format($branch->members_count) }}</span>
                <span class="metric-card__detail">Administrator dan karyawan</span>
            </article>
            <article class="metric-card metric-card--blue">
                <span class="metric-card__top"><span>Administrator</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">manage_accounts</span></span>
                <span class="metric-card__value">{{ number_format($branch->administrators_count) }}</span>
                <span class="metric-card__detail">Akun admin cabang</span>
            </article>
            <article class="metric-card">
                <span class="metric-card__top"><span>Karyawan</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">badge</span></span>
                <span class="metric-card__value">{{ number_format($branch->employees_count) }}</span>
                <span class="metric-card__detail">Akun karyawan cabang</span>
            </article>
            <article class="metric-card">
                <span class="metric-card__top"><span>Divisi</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">schema</span></span>
                <span class="metric-card__value">{{ number_format($branch->divisions_count) }}</span>
                <span class="metric-card__detail">Divisi terdaftar pada cabang</span>
            </article>
            <article class="metric-card metric-card--orange">
                <span class="metric-card__top"><span>Total Tugas</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">task_alt</span></span>
                <span class="metric-card__value">{{ number_format($taskStats['total']) }}</span>
                <span class="metric-card__detail">Tugas yang memiliki penugasan di cabang</span>
            </article>
            <article class="metric-card metric-card--blue">
                <span class="metric-card__top"><span>Sedang Dikerjakan</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">autorenew</span></span>
                <span class="metric-card__value">{{ number_format($taskStats['in_progress']) }}</span>
                <span class="metric-card__detail">Tugas yang belum melewati tenggat waktu</span>
            </article>
            <article class="metric-card">
                <span class="metric-card__top"><span>Tugas Selesai</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">task_alt</span></span>
                <span class="metric-card__value">{{ number_format($taskStats['completed']) }}</span>
                <span class="metric-card__detail">Selesai oleh seluruh penerima</span>
            </article>
            <article class="metric-card metric-card--orange">
                <span class="metric-card__top"><span>Tugas Terlambat</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">warning</span></span>
                <span class="metric-card__value">{{ number_format($taskStats['overdue']) }}</span>
                <span class="metric-card__detail">Belum selesai dan melewati tenggat waktu</span>
            </article>
        </section>

        <nav class="branch-tabs" aria-label="Bagian detail cabang">
            <a href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'overview']) }}" @if ($filters['tab'] === 'overview') aria-current="page" @endif>
                <span class="material-symbols-outlined" aria-hidden="true">info</span>Ringkasan
            </a>
            <a href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'members']) }}" @if ($filters['tab'] === 'members') aria-current="page" @endif>
                <span class="material-symbols-outlined" aria-hidden="true">groups</span>Anggota
                <span class="branch-tab-count">{{ number_format($branch->members_count) }}</span>
            </a>
            <a href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'divisions']) }}" @if ($filters['tab'] === 'divisions') aria-current="page" @endif>
                <span class="material-symbols-outlined" aria-hidden="true">schema</span>Divisi
                <span class="branch-tab-count">{{ number_format($branch->divisions_count) }}</span>
            </a>
            <a href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'tasks']) }}" @if ($filters['tab'] === 'tasks') aria-current="page" @endif>
                <span class="material-symbols-outlined" aria-hidden="true">assignment</span>Tugas
                <span class="branch-tab-count">{{ number_format($taskStats['total']) }}</span>
            </a>
            <a href="{{ route('branches.schedule', $branch) }}">
                <span class="material-symbols-outlined" aria-hidden="true">calendar_month</span>Jadwal
            </a>
            <a href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'activities']) }}" @if ($filters['tab'] === 'activities') aria-current="page" @endif>
                <span class="material-symbols-outlined" aria-hidden="true">history</span>Aktivitas
            </a>
        </nav>

        @if ($filters['tab'] === 'overview')
            <div class="branch-overview-grid">
                <section class="card branch-detail-card" aria-labelledby="branch-info-heading">
                    <div class="branch-section-heading">
                        <div>
                            <h2 id="branch-info-heading">Informasi Cabang</h2>
                            <p>Data kontak dan identitas cabang.</p>
                        </div>
                        <button class="button button--subtle" type="button" data-action="open-edit-branch-dialog">Ubah Informasi</button>
                    </div>
                    <dl class="branch-info-grid">
                        <div><dt>Kode Cabang</dt><dd>{{ $branch->code }}</dd></div>
                        <div><dt>Status</dt><dd>{{ $branch->is_active ? 'Aktif' : 'Nonaktif' }}</dd></div>
                        <div><dt>Alamat</dt><dd>{{ $branch->address ?: 'Belum diisi' }}</dd></div>
                        <div><dt>Nomor Telepon</dt><dd>{{ $branch->phone ?: 'Belum diisi' }}</dd></div>
                        <div><dt>Email</dt><dd>{{ $branch->email ?: 'Belum diisi' }}</dd></div>
                        <div><dt>Dibuat</dt><dd>{{ $branch->created_at?->format('d M Y') ?: '—' }}</dd></div>
                        <div class="branch-info-grid__full"><dt>Deskripsi</dt><dd>{{ $branch->description ?: 'Belum ada deskripsi.' }}</dd></div>
                    </dl>
                </section>

                <section class="card branch-detail-card" aria-labelledby="branch-task-heading">
                    <div class="branch-section-heading">
                        <div>
                            <h2 id="branch-task-heading">Ringkasan Tugas</h2>
                            <p>Status penugasan yang tercatat pada cabang ini.</p>
                        </div>
                    </div>
                    <dl class="branch-task-stats">
                        <div><dt>Belum dimulai</dt><dd>{{ number_format($taskStats['todo']) }}</dd></div>
                        <div><dt>Sedang dikerjakan</dt><dd>{{ number_format($taskStats['in_progress']) }}</dd></div>
                        <div><dt>Selesai</dt><dd>{{ number_format($taskStats['completed']) }}</dd></div>
                        <div><dt>Terlambat</dt><dd>{{ number_format($taskStats['overdue']) }}</dd></div>
                    </dl>
                    <a class="button button--subtle branch-overview-task-link" href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'tasks']) }}">Lihat tugas cabang</a>
                </section>

                <section class="card branch-detail-card branch-overview-activity" aria-labelledby="branch-recent-activity-heading">
                    <div class="branch-section-heading">
                        <div>
                            <h2 id="branch-recent-activity-heading">Aktivitas Terbaru</h2>
                            <p>Perubahan administratif yang tercatat untuk cabang ini.</p>
                        </div>
                        <a class="button button--subtle" href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'activities']) }}">Semua aktivitas</a>
                    </div>
                    <ol class="branch-activity-list">
                        @forelse ($recentActivities as $activity)
                            <li>
                                <span class="branch-activity-list__icon material-symbols-outlined" aria-hidden="true">{{ str_starts_with($activity->action, 'division.') ? 'schema' : 'history' }}</span>
                                <div>
                                    <p>{{ $activity->description }}</p>
                                    <small>{{ $activity->user?->name ?: 'Pengguna tidak diketahui' }} · {{ $activity->created_at?->format('d M Y, H:i') }}</small>
                                </div>
                            </li>
                        @empty
                            <li class="branch-activity-list__empty">Belum ada aktivitas administratif yang tercatat.</li>
                        @endforelse
                    </ol>
                </section>
            </div>
        @elseif ($filters['tab'] === 'members')
            <section class="card branch-detail-card branch-members-panel" aria-labelledby="branch-members-heading">
                <div class="branch-section-heading">
                    <div>
                        <h2 id="branch-members-heading">Anggota Cabang</h2>
                        <p>Daftar administrator dan karyawan yang terhubung ke cabang ini.</p>
                        <p class="branch-user-management-note">Untuk mengubah atau menonaktifkan pengguna, buka halaman Manajemen Pengguna.</p>
                    </div>
                    @if ($branch->is_active)
                        @can('create', \App\Models\User::class)
                            <div data-user-management data-open-form="{{ $shouldOpenUserForm ? 'true' : 'false' }}">
                                <button class="button button--orange" type="button" data-action="open-user-form">
                                    <span class="material-symbols-outlined" aria-hidden="true">person_add</span>
                                    <span>Tambah Pengguna</span>
                                </button>
                            </div>
                        @endcan
                    @endif
                </div>
                <form class="branch-inline-filters" method="GET" action="{{ route('branches.show', $branch) }}">
                    <input type="hidden" name="tab" value="members">
                    <label class="task-search">
                        <span class="material-symbols-outlined" aria-hidden="true">search</span>
                        <input type="search" name="member_q" value="{{ $filters['member_q'] }}" placeholder="Cari nama, nama pengguna, atau email" aria-label="Cari anggota">
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Peran</span>
                        <select name="member_role" aria-label="Filter peran anggota">
                            <option value="">Semua peran</option>
                            <option value="branch_admin" @selected($filters['member_role'] === 'branch_admin')>Administrator Cabang</option>
                            <option value="staff" @selected($filters['member_role'] === 'staff')>Karyawan</option>
                        </select>
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Status akun</span>
                        <select name="member_status" aria-label="Filter status akun">
                            <option value="">Semua status</option>
                            <option value="active" @selected($filters['member_status'] === 'active')>Aktif</option>
                            <option value="inactive" @selected($filters['member_status'] === 'inactive')>Nonaktif</option>
                        </select>
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Divisi</span>
                        <select name="member_division" aria-label="Filter divisi anggota">
                            <option value="">Semua divisi</option>
                            @foreach ($branchDivisions as $division)
                                <option value="{{ $division->id }}" @selected((string) $filters['member_division'] === (string) $division->id)>
                                    {{ $division->name }}{{ $division->is_active ? '' : ' (Nonaktif)' }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Baris per halaman</span>
                        <select name="member_per_page" aria-label="Jumlah anggota per halaman">
                            @foreach ([10, 20, 50] as $pageSize)
                                <option value="{{ $pageSize }}" @selected((int) $filters['member_per_page'] === $pageSize)>{{ $pageSize }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="users-filter-actions">
                        <button class="button button--orange" type="submit">Terapkan</button>
                        <a class="reset-button task-reset-button" href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'members']) }}"><span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Atur Ulang Filter</a>
                    </div>
                </form>
                <div class="task-table-wrap branches-table-wrap">
                    <table class="task-table branch-members-table">
                        <thead><tr><th scope="col">Anggota</th><th scope="col">Nama Pengguna</th><th scope="col">Peran</th><th scope="col">Divisi</th><th scope="col">Status Akun</th></tr></thead>
                        <tbody>
                            @forelse ($members as $member)
                                <tr>
                                    <th scope="row"><span class="branch-name-link">{{ $member->name }}</span><small>{{ $member->email }}</small></th>
                                    <td>{{ $member->username }}</td>
                                    <td>{{ $member->role === 'branch_admin' ? 'Administrator Cabang' : 'Karyawan' }}</td>
                                    <td>{{ $member->division?->name ?: 'Belum ditentukan' }}</td>
                                    <td><span class="users-status-badge {{ $member->is_active ? 'is-active' : 'is-inactive' }}">{{ $member->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                </tr>
                            @empty
                                <tr><td class="table-empty-cell" colspan="5">Anggota tidak ditemukan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($members->total() > 0)
                    @php
                        $memberPage = $members->currentPage();
                        $memberLastPage = $members->lastPage();
                        $memberVisiblePages = collect(range(1, $memberLastPage))->filter(
                            fn (int $page): bool => $page === 1
                                || $page === $memberLastPage
                                || abs($page - $memberPage) <= 1,
                        )->values()->all();
                    @endphp
                    <nav class="branches-pagination branch-members-pagination" aria-label="Navigasi halaman anggota">
                        <span>{{ $members->firstItem() ?? 0 }}–{{ $members->lastItem() ?? 0 }} dari {{ number_format($members->total()) }} anggota</span>
                        <div class="branches-pagination__buttons">
                            @if ($members->onFirstPage())
                                <span class="is-disabled" aria-disabled="true" aria-label="Halaman sebelumnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span></span>
                            @else
                                <a href="{{ $members->previousPageUrl() }}" aria-label="Halaman sebelumnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span></a>
                            @endif
                            @foreach ($memberVisiblePages as $index => $page)
                                @if ($index > 0 && $page - $memberVisiblePages[$index - 1] > 1)
                                    <span class="branches-pagination__ellipsis" aria-hidden="true">…</span>
                                @endif
                                <a href="{{ $members->url($page) }}" aria-label="Halaman {{ $page }}" @if ($page === $memberPage) aria-current="page" @endif>{{ $page }}</a>
                            @endforeach
                            @if ($members->hasMorePages())
                                <a href="{{ $members->nextPageUrl() }}" aria-label="Halaman berikutnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></a>
                            @else
                                <span class="is-disabled" aria-disabled="true" aria-label="Halaman berikutnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></span>
                            @endif
                        </div>
                    </nav>
                @endif
            </section>
        @elseif ($filters['tab'] === 'divisions')
            <section class="card branch-detail-card branch-divisions-panel" aria-labelledby="branch-divisions-heading">
                <div class="branch-section-heading">
                    <div>
                        <h2 id="branch-divisions-heading">Divisi {{ $branch->name }}</h2>
                        <p>{{ $branch->is_active ? 'Setiap divisi hanya digunakan pada cabang ini.' : 'Cabang nonaktif: divisi tetap dapat dilihat dan riwayatnya terjaga, tetapi divisi baru tidak dapat ditambahkan.' }}</p>
                    </div>
                    @if ($branch->is_active)
                        <button class="button button--orange" type="button" data-action="open-add-division-dialog">
                            <span class="material-symbols-outlined" aria-hidden="true">add</span>Tambah Divisi
                        </button>
                    @endif
                </div>
                <form class="branch-inline-filters" method="GET" action="{{ route('branches.show', $branch) }}">
                    <input type="hidden" name="tab" value="divisions">
                    <label class="task-search">
                        <span class="material-symbols-outlined" aria-hidden="true">search</span>
                        <input type="search" name="division_q" value="{{ $filters['division_q'] }}" placeholder="Cari nama divisi" aria-label="Cari divisi">
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Status</span>
                        <select name="division_status" aria-label="Filter status divisi">
                            <option value="">Semua status</option>
                            <option value="active" @selected($filters['division_status'] === 'active')>Aktif</option>
                            <option value="inactive" @selected($filters['division_status'] === 'inactive')>Nonaktif</option>
                        </select>
                    </label>
                    <div class="users-filter-actions"><button class="button button--orange" type="submit">Terapkan</button><a class="reset-button task-reset-button" href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'divisions']) }}"><span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Atur Ulang Filter</a></div>
                </form>
                <div class="task-table-wrap branches-table-wrap">
                    <table class="task-table branch-divisions-table">
                        <thead><tr><th scope="col">Nama Divisi</th><th scope="col">Keterangan</th><th scope="col">Anggota</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
                        <tbody>
                            @forelse ($divisions as $division)
                                <tr>
                                    <th scope="row"><span class="branch-name-link">{{ $division->name }}</span></th>
                                    <td>{{ $division->description ?: '—' }}</td>
                                    <td>{{ number_format($division->users_count) }}</td>
                                    <td><span class="users-status-badge {{ $division->is_active ? 'is-active' : 'is-inactive' }}">{{ $division->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                    <td>
                                        <div class="users-row-actions branch-row-actions">
                                            <a class="button button--primary-blue" href="{{ route('branches.divisions.edit', ['branch' => $branch, 'division' => $division]) }}">Ubah</a>
                                            @if ($branch->is_active || $division->is_active)
                                                <form method="POST" action="{{ route('branches.divisions.status', ['branch' => $branch, 'division' => $division]) }}" data-confirm-message="{{ $division->is_active ? 'Nonaktifkan divisi ini? Anggota dan riwayat task tetap tersimpan.' : 'Aktifkan kembali divisi ini?' }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button class="button {{ $division->is_active ? 'button--amber' : 'button--teal' }}" type="submit">{{ $division->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                                </form>
                                            @else
                                                <span class="branch-inactive-management-note">Cabang nonaktif</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="table-empty-cell" colspan="5">Belum ada divisi yang sesuai dengan filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($divisions->total() > 0)
                    @php
                        $divisionPage = $divisions->currentPage();
                        $divisionLastPage = $divisions->lastPage();
                        $divisionVisiblePages = collect(range(1, $divisionLastPage))->filter(
                            fn (int $page): bool => $page === 1
                                || $page === $divisionLastPage
                                || abs($page - $divisionPage) <= 1,
                        )->values()->all();
                    @endphp
                    <nav class="branches-pagination branch-divisions-pagination" aria-label="Navigasi halaman divisi">
                        <span>{{ $divisions->firstItem() ?? 0 }}–{{ $divisions->lastItem() ?? 0 }} dari {{ number_format($divisions->total()) }} divisi</span>
                        <div class="branches-pagination__buttons">
                            @if ($divisions->onFirstPage())
                                <span class="is-disabled" aria-disabled="true" aria-label="Halaman sebelumnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span></span>
                            @else
                                <a href="{{ $divisions->previousPageUrl() }}" aria-label="Halaman sebelumnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span></a>
                            @endif
                            @foreach ($divisionVisiblePages as $index => $page)
                                @if ($index > 0 && $page - $divisionVisiblePages[$index - 1] > 1)
                                    <span class="branches-pagination__ellipsis" aria-hidden="true">…</span>
                                @endif
                                <a href="{{ $divisions->url($page) }}" aria-label="Halaman {{ $page }}" @if ($page === $divisionPage) aria-current="page" @endif>{{ $page }}</a>
                            @endforeach
                            @if ($divisions->hasMorePages())
                                <a href="{{ $divisions->nextPageUrl() }}" aria-label="Halaman berikutnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></a>
                            @else
                                <span class="is-disabled" aria-disabled="true" aria-label="Halaman berikutnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></span>
                            @endif
                        </div>
                    </nav>
                @endif
            </section>
        @elseif ($filters['tab'] === 'tasks')
            <section class="card branch-detail-card branch-tasks-panel" aria-labelledby="branch-tasks-heading">
                <div class="branch-section-heading">
                    <div>
                        <h2 id="branch-tasks-heading">Tugas {{ $branch->name }}</h2>
                        <p>Tugas ditampilkan berdasarkan cabang pembuat maupun snapshot cabang setiap penerima.</p>
                        <p class="branch-task-management-note">Untuk menambah, mengubah, atau memperbarui tugas, kelola melalui tombol Manajemen Tugas.</p>
                    </div>
                    <a class="button button--primary-blue" href="{{ route('tasks.index') }}" title="Kelola tugas di halaman Manajemen Tugas">
                        <span class="material-symbols-outlined" aria-hidden="true">assignment</span>
                        <span>Manajemen Tugas</span>
                    </a>
                </div>
                <form class="branch-inline-filters branch-task-filters" method="GET" action="{{ route('branches.show', $branch) }}">
                    <input type="hidden" name="tab" value="tasks">
                    <label class="task-search">
                        <span class="material-symbols-outlined" aria-hidden="true">search</span>
                        <input type="search" name="task_q" value="{{ $filters['task_q'] }}" placeholder="Cari judul, deskripsi, pembuat, atau penerima" aria-label="Cari tugas">
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Status</span>
                        <select name="task_status" aria-label="Filter status tugas">
                            <option value="">Semua status</option>
                            @foreach ($taskStatuses as $status)
                                <option value="{{ $status->slug }}" @selected($filters['task_status'] === $status->slug)>{{ $status->name }}</option>
                            @endforeach
                            <option value="overdue" @selected($filters['task_status'] === 'overdue')>Terlambat</option>
                        </select>
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Divisi</span>
                        <select name="task_division" aria-label="Filter divisi tugas">
                            <option value="">Semua divisi</option>
                            @foreach ($branchDivisions as $division)
                                <option value="{{ $division->id }}" @selected((string) $filters['task_division'] === (string) $division->id)>
                                    {{ $division->name }}{{ $division->is_active ? '' : ' (Nonaktif)' }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Prioritas</span>
                        <select name="task_priority" aria-label="Filter prioritas tugas">
                            <option value="">Semua prioritas</option>
                            <option value="high" @selected($filters['task_priority'] === 'high')>Tinggi</option>
                            <option value="medium" @selected($filters['task_priority'] === 'medium')>Sedang</option>
                            <option value="low" @selected($filters['task_priority'] === 'low')>Rendah</option>
                        </select>
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Tenggat Waktu</span>
                        <select name="task_deadline" aria-label="Filter tenggat waktu tugas">
                            <option value="all" @selected($filters['task_deadline'] === 'all')>Semua tenggat</option>
                            <option value="overdue" @selected($filters['task_deadline'] === 'overdue')>Terlambat</option>
                            <option value="today" @selected($filters['task_deadline'] === 'today')>Hari ini</option>
                            <option value="next-7-days" @selected($filters['task_deadline'] === 'next-7-days')>7 hari ke depan</option>
                            <option value="no-deadline" @selected($filters['task_deadline'] === 'no-deadline')>Tanpa tenggat waktu</option>
                        </select>
                    </label>
                    <label class="task-filter-field">
                        <span class="task-filter-label">Baris per halaman</span>
                        <select name="task_per_page" aria-label="Jumlah tugas per halaman">
                            @foreach ([10, 20, 50] as $pageSize)
                                <option value="{{ $pageSize }}" @selected((int) $filters['task_per_page'] === $pageSize)>{{ $pageSize }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="users-filter-actions">
                        <button class="button button--orange" type="submit">Terapkan</button>
                        <a class="reset-button task-reset-button" href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'tasks']) }}"><span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Atur Ulang Filter</a>
                    </div>
                </form>
                <div class="task-table-wrap branches-table-wrap">
                    <table class="task-table branch-task-table">
                        <thead>
                            <tr>
                                <th scope="col">Tugas</th>
                                <th scope="col">Dibuat oleh</th>
                                <th scope="col">Penerima dan progres</th>
                                <th scope="col">Divisi</th>
                                <th scope="col">Prioritas</th>
                                <th scope="col">Tenggat waktu</th>
                                <th scope="col">Status</th>
                                <th scope="col">Detail</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($tasks as $task)
                                @php
                                    $isOverdue = $task->status !== 'completed' && $task->due_at?->isPast();
                                    $displayStatus = $isOverdue ? 'overdue' : $task->status;
                                    $statusLabels = ['todo' => 'Belum dikerjakan', 'in_progress' => 'Sedang dikerjakan', 'completed' => 'Selesai', 'overdue' => 'Terlambat'];
                                    $priorityLabels = ['high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah', 'normal' => 'Rendah'];
                                @endphp
                                <tr>
                                    <th scope="row">
                                        <a class="branch-name-link" href="{{ route('tasks.index', ['task' => $task->id]) }}">{{ $task->title }}</a>
                                        <small>{{ \Illuminate\Support\Str::limit(strip_tags($task->description ?? ''), 120) ?: 'Tanpa deskripsi' }}</small>
                                    </th>
                                    <td>{{ $task->creator?->name ?: 'Pengguna tidak diketahui' }}</td>
                                    <td>
                                        <ul class="branch-task-assignees">
                                            @forelse ($task->assignees as $assignment)
                                                <li>
                                                    <strong>{{ $assignment->user?->name ?: 'Pengguna dihapus' }}</strong>
                                                    <small>{{ $assignment->branch?->name ?: 'Cabang tidak tersedia' }} · {{ $assignment->division?->name ?: 'Divisi tidak tersedia' }}</small>
                                                    <span class="task-status-badge task-status-badge--{{ $assignment->status?->progress ?: 'todo' }}">{{ $assignment->status?->name ?: 'Belum dikerjakan' }}</span>
                                                </li>
                                            @empty
                                                <li>Belum ada penerima.</li>
                                            @endforelse
                                        </ul>
                                    </td>
                                    <td>{{ $task->division?->name ?: 'Belum ditentukan' }}</td>
                                    <td><span class="branch-task-priority branch-task-priority--{{ $task->priority === 'normal' ? 'low' : $task->priority }}">{{ $priorityLabels[$task->priority] ?? $task->priority }}</span></td>
                                    <td>{{ $task->due_at?->format('d M Y, H:i') ?: 'Tanpa tenggat waktu' }}</td>
                                    <td><span class="task-status-badge task-status-badge--{{ $displayStatus }}">{{ $statusLabels[$displayStatus] ?? $displayStatus }}</span></td>
                                    <td><a class="button button--subtle" href="{{ route('tasks.index', ['task' => $task->id]) }}">Lihat</a></td>
                                </tr>
                            @empty
                                <tr><td class="table-empty-cell" colspan="8">Tidak ada tugas yang cocok dengan filter cabang ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="branch-task-mobile-list">
                    @forelse ($tasks as $task)
                        @php
                            $isOverdue = $task->status !== 'completed' && $task->due_at?->isPast();
                            $displayStatus = $isOverdue ? 'overdue' : $task->status;
                            $statusLabels = ['todo' => 'Belum dikerjakan', 'in_progress' => 'Sedang dikerjakan', 'completed' => 'Selesai', 'overdue' => 'Terlambat'];
                            $priorityLabels = ['high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah', 'normal' => 'Rendah'];
                        @endphp
                        <article class="branch-task-mobile-card">
                            <div class="branch-task-mobile-card__heading">
                                <a class="branch-name-link" href="{{ route('tasks.index', ['task' => $task->id]) }}">{{ $task->title }}</a>
                                <span class="task-status-badge task-status-badge--{{ $displayStatus }}">{{ $statusLabels[$displayStatus] ?? $displayStatus }}</span>
                            </div>
                            <p>{{ \Illuminate\Support\Str::limit(strip_tags($task->description ?? ''), 120) ?: 'Tanpa deskripsi' }}</p>
                            <dl>
                                <div><dt>Dibuat oleh</dt><dd>{{ $task->creator?->name ?: 'Pengguna tidak diketahui' }}</dd></div>
                                <div><dt>Divisi</dt><dd>{{ $task->division?->name ?: 'Belum ditentukan' }}</dd></div>
                                <div><dt>Prioritas</dt><dd>{{ $priorityLabels[$task->priority] ?? $task->priority }}</dd></div>
                                <div><dt>Tenggat waktu</dt><dd>{{ $task->due_at?->format('d M Y, H:i') ?: 'Tanpa tenggat waktu' }}</dd></div>
                            </dl>
                            <ul class="branch-task-assignees">
                                @forelse ($task->assignees as $assignment)
                                    <li>
                                        <strong>{{ $assignment->user?->name ?: 'Pengguna dihapus' }}</strong>
                                        <small>{{ $assignment->branch?->name ?: 'Cabang tidak tersedia' }} · {{ $assignment->division?->name ?: 'Divisi tidak tersedia' }}</small>
                                        <span class="task-status-badge task-status-badge--{{ $assignment->status?->progress ?: 'todo' }}">{{ $assignment->status?->name ?: 'Belum dikerjakan' }}</span>
                                    </li>
                                @empty
                                    <li>Belum ada penerima.</li>
                                @endforelse
                            </ul>
                            <a class="button button--subtle" href="{{ route('tasks.index', ['task' => $task->id]) }}">Lihat detail tugas</a>
                        </article>
                    @empty
                        <p class="branch-empty-state">Tidak ada tugas yang cocok dengan filter cabang ini.</p>
                    @endforelse
                </div>
                @if ($tasks->total() > 0)
                    @php
                        $taskPage = $tasks->currentPage();
                        $taskLastPage = $tasks->lastPage();
                        $taskVisiblePages = collect(range(1, $taskLastPage))->filter(
                            fn (int $page): bool => $page === 1
                                || $page === $taskLastPage
                                || abs($page - $taskPage) <= 1,
                        )->values()->all();
                    @endphp
                    <nav class="branches-pagination branch-tasks-pagination" aria-label="Navigasi halaman tugas cabang">
                        <span>{{ $tasks->firstItem() ?? 0 }}–{{ $tasks->lastItem() ?? 0 }} dari {{ number_format($tasks->total()) }} tugas</span>
                        <div class="branches-pagination__buttons">
                            @if ($tasks->onFirstPage())
                                <span class="is-disabled" aria-disabled="true" aria-label="Halaman sebelumnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span></span>
                            @else
                                <a href="{{ $tasks->previousPageUrl() }}" aria-label="Halaman sebelumnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span></a>
                            @endif
                            @foreach ($taskVisiblePages as $index => $page)
                                @if ($index > 0 && $page - $taskVisiblePages[$index - 1] > 1)
                                    <span class="branches-pagination__ellipsis" aria-hidden="true">…</span>
                                @endif
                                <a href="{{ $tasks->url($page) }}" aria-label="Halaman {{ $page }}" @if ($page === $taskPage) aria-current="page" @endif>{{ $page }}</a>
                            @endforeach
                            @if ($tasks->hasMorePages())
                                <a href="{{ $tasks->nextPageUrl() }}" aria-label="Halaman berikutnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></a>
                            @else
                                <span class="is-disabled" aria-disabled="true" aria-label="Halaman berikutnya"><span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></span>
                            @endif
                        </div>
                    </nav>
                @endif
            </section>
        @else
            <section class="card branch-detail-card" aria-labelledby="branch-activities-heading">
                <div class="branch-section-heading">
                    <div>
                        <h2 id="branch-activities-heading">Aktivitas Cabang</h2>
                        <p>Riwayat perubahan cabang dan divisi yang dicatat sistem.</p>
                    </div>
                </div>
                <ol class="branch-activity-list">
                    @forelse ($activities as $activity)
                        <li>
                            <span class="branch-activity-list__icon material-symbols-outlined" aria-hidden="true">{{ str_starts_with($activity->action, 'division.') ? 'schema' : 'history' }}</span>
                            <div>
                                <p>{{ $activity->description }}</p>
                                <small>{{ $activity->user?->name ?: 'Pengguna tidak diketahui' }} · {{ $activity->created_at?->format('d M Y, H:i') }}</small>
                                @if ($activity->old_values || $activity->new_values)
                                    <details>
                                        <summary>Lihat perubahan</summary>
                                        <div class="branch-activity-changes">
                                            @if ($activity->old_values)<div><strong>Sebelum</strong><pre>{{ json_encode($activity->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>@endif
                                            @if ($activity->new_values)<div><strong>Sesudah</strong><pre>{{ json_encode($activity->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>@endif
                                        </div>
                                    </details>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="branch-activity-list__empty">Belum ada aktivitas tercatat untuk cabang ini.</li>
                    @endforelse
                </ol>
                @if ($activities->hasPages())
                    <nav class="branches-pagination" aria-label="Navigasi halaman aktivitas">
                        <span>Halaman {{ $activities->currentPage() }} dari {{ $activities->lastPage() }}</span>
                        <div>
                            @if ($activities->onFirstPage())<span aria-disabled="true">Sebelumnya</span>@else<a href="{{ $activities->previousPageUrl() }}">Sebelumnya</a>@endif
                            @if ($activities->hasMorePages())<a href="{{ $activities->nextPageUrl() }}">Berikutnya</a>@else<span aria-disabled="true">Berikutnya</span>@endif
                        </div>
                    </nav>
                @endif
            </section>
        @endif
    </div>

    @push('dialogs')
        @if ($branch->is_active)
            <dialog class="dialog division-edit-dialog" id="add-division-dialog" aria-labelledby="add-division-title">
                <form method="POST" action="{{ route('branches.divisions.store', $branch) }}" class="division-edit-form">
                    @csrf
                    <div class="dialog__header">
                        <div>
                            <h2 id="add-division-title">Tambah Divisi</h2>
                            <p>Cabang: {{ $branch->name }}</p>
                        </div>
                        <button class="icon-button" type="button" data-close-dialog aria-label="Tutup formulir divisi">
                            <span class="material-symbols-outlined" aria-hidden="true">close</span>
                        </button>
                    </div>
                    <div class="dialog__body">
                        <div class="division-edit-form__intro">
                            <h3>Informasi Divisi</h3>
                            <p>Nama divisi boleh sama pada cabang berbeda, tetapi harus unik di cabang ini.</p>
                        </div>
                        <div class="form-grid division-edit-form__grid">
                            <label class="form-field">Nama Divisi
                                <input name="name" value="{{ old('name') }}" maxlength="120" required autocomplete="organization-title">
                                @error('name')<small class="users-field-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="form-field">Status
                                <select name="is_active" required>
                                    <option value="1" @selected((string) old('is_active', '1') === '1')>Aktif</option>
                                    <option value="0" @selected((string) old('is_active', '1') === '0')>Nonaktif</option>
                                </select>
                                @error('is_active')<small class="users-field-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="form-field division-edit-form__full">Keterangan
                                <textarea name="description" rows="4" maxlength="2000">{{ old('description') }}</textarea>
                                @error('description')<small class="users-field-error">{{ $message }}</small>@enderror
                            </label>
                        </div>
                    </div>
                    <div class="dialog__footer">
                        <button class="button button--subtle" type="button" data-close-dialog>Batal</button>
                        <button class="button button--orange" type="submit">
                            <span class="material-symbols-outlined" aria-hidden="true">save</span>
                            <span>Tambah Divisi</span>
                        </button>
                    </div>
                </form>
            </dialog>
        @endif
        <dialog class="dialog branch-edit-dialog" id="edit-branch-dialog" aria-labelledby="edit-branch-title" data-open-on-load="{{ $shouldOpenBranchEditDialog ? 'true' : 'false' }}">
            <form method="POST" action="{{ route('branches.update', ['branch' => $branch] + $branchEditQueryParameters) }}" class="branch-edit-form">
                @csrf
                @method('PUT')
                <input type="hidden" name="branch_form" value="edit">
                <div class="dialog__header">
                    <div>
                        <h2 id="edit-branch-title">Ubah Cabang</h2>
                    </div>
                    @if ($returnToDashboard)
                        <a class="icon-button" href="{{ route('branches.index', $branchDashboardQuery) }}" aria-label="Kembali ke Dasbor Cabang">
                            <span class="material-symbols-outlined" aria-hidden="true">close</span>
                        </a>
                    @else
                        <button class="icon-button" type="button" data-close-dialog aria-label="Tutup formulir cabang">
                            <span class="material-symbols-outlined" aria-hidden="true">close</span>
                        </button>
                    @endif
                </div>
                <div class="dialog__body">
                    <div class="branch-edit-form__intro">
                        <h3>Informasi Cabang</h3>
                        <p>Perbarui informasi cabang tanpa mengubah pengguna atau riwayat tugas yang terkait.</p>
                    </div>
                    <div class="form-grid branch-edit-form__grid">
                        <label class="form-field">Nama Cabang
                            <input name="name" value="{{ old('name', $branch->name) }}" maxlength="120" required autocomplete="organization">
                            @error('name')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="form-field">Kode Cabang
                            <input name="code" value="{{ old('code', $branch->code) }}" maxlength="32" required autocomplete="off">
                            @error('code')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="form-field">Alamat
                            <input name="address" value="{{ old('address', $branch->address) }}" maxlength="255" autocomplete="street-address">
                            @error('address')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="form-field">Nomor Telepon
                            <input name="phone" value="{{ old('phone', $branch->phone) }}" maxlength="32" type="tel" autocomplete="tel">
                            @error('phone')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="form-field">Email
                            <input name="email" value="{{ old('email', $branch->email) }}" maxlength="255" type="email" autocomplete="email">
                            @error('email')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="form-field">Status
                            <select name="is_active" required>
                                <option value="1" @selected((string) old('is_active', $branch->is_active ? '1' : '0') === '1')>Aktif</option>
                                <option value="0" @selected((string) old('is_active', $branch->is_active ? '1' : '0') === '0')>Nonaktif</option>
                            </select>
                            @error('is_active')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="form-field branch-edit-form__full">Deskripsi
                            <textarea name="description" rows="4" maxlength="2000">{{ old('description', $branch->description) }}</textarea>
                            @error('description')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                    </div>
                </div>
                <div class="dialog__footer">
                    @if ($returnToDashboard)
                        <a class="button button--subtle" href="{{ route('branches.index', $branchDashboardQuery) }}">Batal</a>
                    @else
                        <button class="button button--subtle" type="button" data-close-dialog>Batal</button>
                    @endif
                    <button class="button button--orange" type="submit">
                        <span class="material-symbols-outlined" aria-hidden="true">save</span>
                        <span>Simpan Perubahan</span>
                    </button>
                </div>
            </form>
        </dialog>
        @if ($filters['tab'] === 'members' && $branch->is_active)
            @can('create', \App\Models\User::class)
                <x-user-form-dialog
                    :branches="$userFormBranches"
                    :division-options="$userFormDivisionOptions"
                    :editing-user="null"
                    :editing-super-admin="false"
                    :selected-role="old('role', 'staff')"
                    :selected-branch="old('branch_id', $branch->id)"
                    :selected-division="old('division_id', '')"
                    :query-parameters="[]"
                    :return-branch="$branch"
                />
            @endcan
        @endif
        <x-branch-status-confirm-dialog />
    @endpush
@endsection
