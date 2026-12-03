@extends('layouts.dashboard')

@section('title', 'Manajemen Pengguna')

@section('content')
    @php
        $editingSuperAdmin = $editingUser?->isSuperAdmin() ?? false;
        $selectedRole = old('role', $editingUser?->role ?? 'staff');
        $selectedBranch = old('branch_id', $editingUser?->branch_id ?? (auth()->user()->isBranchAdmin() ? auth()->user()->branch_id : ''));
        $selectedDivision = old('division_id', $editingUser?->division_id ?? '');
        $shouldOpenUserForm = $editingUser !== null || old('user_form') !== null;
    @endphp

    <div class="dashboard-content users-page task-page" data-user-management data-open-form="{{ $shouldOpenUserForm ? 'true' : 'false' }}">
        @if (session('status'))
            <p class="users-feedback" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="form-errors users-feedback-errors" role="alert">
                <strong>Data belum dapat disimpan.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="welcome-card task-page__heading users-page__heading" aria-labelledby="users-page-title">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1 id="users-page-title">Manajemen Pengguna</h1>
                    <p class="welcome-card__meta">
                        <span class="material-symbols-outlined" aria-hidden="true">group</span>
                        Kelola pengguna, peran, cabang, divisi, dan status akun.
                    </p>
                </div>
            </div>
            @can('create', \App\Models\User::class)
                <div class="task-page__actions">
                    <button class="button button--orange welcome-card__action task-page__create-button" type="button" data-action="open-user-form">
                        <span class="material-symbols-outlined" aria-hidden="true">person_add</span>
                        <span>Tambah Pengguna</span>
                    </button>
                </div>
            @endcan
        </section>

        <section class="kpi-grid users-summary-grid" aria-label="Ringkasan pengguna">
            <article class="metric-card">
                <span class="metric-card__top"><span>Total Pengguna</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">groups</span></span>
                <span class="metric-card__value">{{ number_format($metrics['total']) }}</span>
                <span class="metric-card__detail">Pengguna dalam cakupan akses Anda</span>
            </article>
            <article class="metric-card metric-card--blue">
                <span class="metric-card__top"><span>Pengguna Aktif</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">verified_user</span></span>
                <span class="metric-card__value">{{ number_format($metrics['active']) }}</span>
                <span class="metric-card__detail">Akun yang aktif</span>
            </article>
            <article class="metric-card metric-card--orange">
                <span class="metric-card__top"><span>Pengguna Nonaktif</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">person_off</span></span>
                <span class="metric-card__value">{{ number_format($metrics['inactive']) }}</span>
                <span class="metric-card__detail">Akun yang dinonaktifkan</span>
            </article>
            <article class="metric-card">
                <span class="metric-card__top"><span>Total Peran</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">admin_panel_settings</span></span>
                <span class="metric-card__value">{{ number_format($metrics['roles']) }}</span>
                <span class="metric-card__detail">Peran dalam cakupan akses Anda</span>
            </article>
        </section>

        <section class="task-filter-panel card users-filter-panel" aria-label="Filter pengguna">
            <form class="users-filter-form" method="GET" action="{{ route('users.index') }}">
                <div class="task-filter-group users-filter-group">
                    <label class="task-filter-label" for="users-search">Cari pengguna</label>
                    <div class="task-search users-search">
                        <span class="material-symbols-outlined" aria-hidden="true">search</span>
                        <input id="users-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari nama, nama pengguna, atau email" autocomplete="off">
                    </div>
                </div>
                <label class="task-filter-field">
                    <span class="task-filter-label">Peran</span>
                    <select name="role" aria-label="Filter berdasarkan peran">
                        <option value="">Semua peran</option>
                        @foreach ($roleOptions as $role => $label)
                            <option value="{{ $role }}" @selected($filters['role'] === $role)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @if (auth()->user()->isSuperAdmin())
                    <label class="task-filter-field">
                        <span class="task-filter-label">Cabang</span>
                        <select name="branch" aria-label="Filter berdasarkan cabang">
                            <option value="">Semua cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string) $filters['branch'] === (string) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label class="task-filter-field">
                    <span class="task-filter-label">Divisi</span>
                    <select name="division" aria-label="Filter berdasarkan divisi">
                        <option value="">Semua divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string) $filters['division'] === (string) $division->id)>{{ $division->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="task-filter-field">
                    <span class="task-filter-label">Status akun</span>
                    <select name="status" aria-label="Filter berdasarkan status akun">
                        <option value="">Semua status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                    </select>
                </label>
                <div class="users-filter-actions">
                    <a class="reset-button task-reset-button" href="{{ route('users.index') }}">
                        <span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Reset Filter
                    </a>
                </div>
            </form>
            <p class="users-feedback users-feedback-errors" role="alert" data-user-filter-error hidden>
                Gagal memuat data pengguna. Silakan coba lagi.
            </p>
            <div class="task-filter-summary">
                <div><span>Pengguna yang ditampilkan:</span><span>{{ number_format($users->total()) }}</span></div>
                @if (auth()->user()->isBranchAdmin())
                    <p>Hanya menampilkan pengguna dari cabang Anda</p>
                @endif
            </div>
        </section>

        <section class="card users-results-card" aria-label="Daftar pengguna">
            <div class="users-table-wrap">
                <table class="task-table users-table">
                    <thead>
                        <tr>
                            <th scope="col">Informasi Pengguna</th>
                            <th scope="col">Email</th>
                            <th scope="col">Peran</th>
                            <th scope="col">Cabang</th>
                            <th scope="col">Divisi</th>
                            <th scope="col">Status Akun</th>
                            <th scope="col">Tanggal Bergabung</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            @php
                                $initials = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($user->name), 0, 1));
                            @endphp
                            <tr>
                                <th scope="row">
                                    <span class="users-person">
                                        <span class="users-avatar" aria-hidden="true">{{ $initials }}</span>
                                        <span><strong>{{ $user->name }}</strong><small>@if ($user->username){{ '@'.$user->username }}@else Tanpa nama pengguna @endif</small></span>
                                    </span>
                                </th>
                                <td>{{ $user->email }}</td>
                                <td><span class="users-role-badge">{{ $roleOptions[$user->role] ?? str_replace('_', ' ', $user->role) }}</span></td>
                                <td>{{ $user->branch?->name ?? '—' }}</td>
                                <td>{{ $user->division?->name ?? '—' }}</td>
                                <td><span class="users-status-badge {{ $user->is_active ? 'is-active' : 'is-inactive' }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td>{{ $user->created_at?->format('d M Y') ?? '—' }}</td>
                                <td>
                                    @include('users.partials.actions', ['user' => $user, 'queryParameters' => $queryParameters])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($users->isNotEmpty())
                <div class="users-mobile-list">
                    @foreach ($users as $user)
                        @php
                            $initials = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($user->name), 0, 1));
                        @endphp
                        <article class="users-mobile-card">
                            <div class="users-mobile-card__heading">
                                <span class="users-avatar" aria-hidden="true">{{ $initials }}</span>
                                <div><strong>{{ $user->name }}</strong><small>{{ $user->username ? '@'.$user->username : 'Tanpa nama pengguna' }}</small></div>
                                <span class="users-status-badge {{ $user->is_active ? 'is-active' : 'is-inactive' }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </div>
                            <dl class="users-mobile-card__details">
                                <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                                <div><dt>Peran</dt><dd>{{ $roleOptions[$user->role] ?? str_replace('_', ' ', $user->role) }}</dd></div>
                                <div><dt>Cabang</dt><dd>{{ $user->branch?->name ?? '—' }}</dd></div>
                                <div><dt>Divisi</dt><dd>{{ $user->division?->name ?? '—' }}</dd></div>
                                <div><dt>Bergabung</dt><dd>{{ $user->created_at?->format('d M Y') ?? '—' }}</dd></div>
                            </dl>
                            @include('users.partials.actions', ['user' => $user, 'queryParameters' => $queryParameters])
                        </article>
                    @endforeach
                </div>
            @else
                <div class="task-empty users-empty">
                    <span class="material-symbols-outlined" aria-hidden="true">person_search</span>
                    <strong>Pengguna tidak ditemukan.</strong>
                    <span>Ubah kata pencarian atau filter, atau atur ulang filter untuk menampilkan semua pengguna dalam cakupan akses Anda.</span>
                    @if (auth()->user()->can('create', \App\Models\User::class))
                        <button class="button button--orange" type="button" data-action="open-user-form">Tambah Pengguna</button>
                    @endif
                </div>
            @endif
            @php
                $visiblePages = array_values(array_unique(array_filter(
                    [1, $users->currentPage() - 1, $users->currentPage(), $users->currentPage() + 1, $users->lastPage()],
                    fn (int $page): bool => $page >= 1 && $page <= $users->lastPage(),
                )));
                sort($visiblePages);
            @endphp
            <div class="task-pagination users-pagination" id="users-pagination">
                <label for="users-page-size">Baris per halaman</label>
                <select id="users-page-size" aria-label="Baris per halaman">
                    @foreach ([10, 20, 50] as $pageSize)
                        <option value="{{ $pageSize }}" @selected((int) $filters['per_page'] === $pageSize)>{{ $pageSize }}</option>
                    @endforeach
                </select>
                <span id="users-page-summary">{{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} dari {{ number_format($users->total()) }} pengguna</span>
                <div class="task-pagination__buttons" aria-label="Navigasi halaman">
                    <button type="button" data-page="{{ max(1, $users->currentPage() - 1) }}" aria-label="Halaman sebelumnya" @disabled($users->onFirstPage())>
                        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
                    </button>
                    @foreach ($visiblePages as $index => $page)
                        @if ($index > 0 && $page - $visiblePages[$index - 1] > 1)
                            <span class="task-pagination__ellipsis" aria-hidden="true">…</span>
                        @endif
                        <button type="button" data-page="{{ $page }}" aria-label="Halaman {{ $page }}" @if ($page === $users->currentPage()) aria-current="page" @endif>
                            {{ $page }}
                        </button>
                    @endforeach
                    <button type="button" data-page="{{ min($users->lastPage(), $users->currentPage() + 1) }}" aria-label="Halaman berikutnya" @disabled(! $users->hasMorePages())>
                        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
                    </button>
                </div>
            </div>
        </section>
    </div>

    <dialog class="dialog task-dialog task-detail-dialog users-detail-dialog" id="user-detail-dialog" aria-label="Detail pengguna">
        <div class="dialog__header users-details-shell__header users-detail-dialog__header" id="user-detail-dialog-header"></div>
        <div class="dialog__body users-detail-dialog__body" id="user-detail-dialog-content">
            <div class="loading-state" role="status">Memuat detail pengguna…</div>
        </div>
    </dialog>

    @can('create', \App\Models\User::class)
        <dialog class="dialog users-dialog" id="user-form-dialog" aria-labelledby="user-form-title">
            <form method="POST" action="{{ $editingUser ? route('users.update', ['user' => $editingUser->id] + $queryParameters) : route('users.store') }}" class="users-form">
                @csrf
                @if ($editingUser)
                    @method('PUT')
                    <input type="hidden" name="user_id" value="{{ $editingUser->id }}">
                    <input type="hidden" name="user_form" value="edit">
                @else
                    <input type="hidden" name="user_form" value="create">
                @endif
                <div class="dialog__header">
                    <div>
                        <h2 id="user-form-title">{{ $editingUser ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h2>
                        @if ($editingUser)
                            <p>Perbarui profil dan informasi organisasi pengguna.</p>
                        @endif
                    </div>
                    <button class="icon-button" type="button" data-close-dialog aria-label="Tutup formulir pengguna"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
                </div>
                <div class="dialog__body users-form-grid">
                    <label class="form-field">Nama Lengkap
                        <input name="name" value="{{ old('name', $editingUser?->name) }}" maxlength="80" required autocomplete="name" placeholder="Contoh: Budi Santoso">
                        @error('name')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Nama Pengguna
                        <input name="username" value="{{ old('username', $editingUser?->username) }}" maxlength="64" required autocomplete="username" placeholder="Contoh: budi.santoso">
                        @error('username')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field users-form-field--full">Email
                        <input name="email" type="email" value="{{ old('email', $editingUser?->email) }}" maxlength="255" required autocomplete="email" placeholder="nama@perusahaan.com">
                        @error('email')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    @if ($editingSuperAdmin)
                        <input type="hidden" name="role" value="super_admin">
                        <div class="form-field"><span>Peran</span><input value="Super Admin" disabled></div>
                    @elseif (auth()->user()->isSuperAdmin())
                        <label class="form-field">Peran
                            <select name="role" required data-user-role-select>
                                <option value="staff" @selected($selectedRole === 'staff')>Karyawan</option>
                                <option value="branch_admin" @selected($selectedRole === 'branch_admin')>Admin Cabang</option>
                            </select>
                            @error('role')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                    @else
                        <input type="hidden" name="role" value="staff">
                        <div class="form-field"><span>Peran</span><input value="Karyawan" disabled></div>
                    @endif
                    @if (! $editingSuperAdmin)
                        @if (auth()->user()->isSuperAdmin())
                            <label class="form-field">Cabang
                                <select name="branch_id" required data-user-branch-select>
                                    <option value="">Pilih cabang</option>
                                    @foreach ($branches as $branch)
                                        <option value="{{ $branch->id }}" data-active="{{ $branch->is_active ? 'true' : 'false' }}" @disabled(! $branch->is_active && (string) $selectedBranch !== (string) $branch->id) @selected((string) $selectedBranch === (string) $branch->id)>{{ $branch->name }}@if (! $branch->is_active) · Nonaktif @endif</option>
                                    @endforeach
                                </select>
                                @error('branch_id')<small class="users-field-error">{{ $message }}</small>@enderror
                            </label>
                        @else
                            <input type="hidden" name="branch_id" value="{{ auth()->user()->branch_id }}">
                            <div class="form-field"><span>Cabang</span><input value="{{ auth()->user()->branch?->name }}" disabled></div>
                        @endif
                        <label class="form-field">Divisi
                            <select name="division_id" data-user-division-select data-selected-division="{{ $selectedDivision }}" @disabled(blank($selectedBranch)) @required($selectedRole === 'staff')>
                                <option value="">{{ filled($selectedBranch) ? 'Pilih divisi' : 'Pilih cabang terlebih dahulu' }}</option>
                            </select>
                            <template data-user-division-options>
                                @foreach ($divisionOptions as $division)
                                    <option value="{{ $division->id }}" data-branch-id="{{ $division->branch_id }}" data-active="{{ $division->is_active ? 'true' : 'false' }}" data-existing="{{ $editingUser?->division_id === $division->id ? 'true' : 'false' }}">{{ $division->name }} · {{ $division->branch?->name }}@if (! $division->is_active) · Nonaktif @endif</option>
                                @endforeach
                            </template>
                            @error('division_id')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                    @else
                        <div class="form-field"><span>Cabang</span><input value="—" disabled></div>
                        <div class="form-field"><span>Divisi</span><input value="—" disabled></div>
                    @endif
                    <label class="form-field">Kata Sandi
                        <input name="password" type="password" minlength="8" maxlength="12" @required(! $editingUser) autocomplete="new-password" placeholder="{{ $editingUser ? 'Kosongkan jika tidak ingin mengganti kata sandi' : '8-12 karakter' }}">
                        @error('password')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Konfirmasi Kata Sandi
                        <input name="password_confirmation" type="password" minlength="8" maxlength="12" @required(! $editingUser) autocomplete="new-password" placeholder="Ulangi kata sandi">
                    </label>
                </div>
                <div class="dialog__footer">
                    <button class="button button--subtle" type="button" data-close-dialog>Batal</button>
                    <button class="button button--orange" type="submit" data-loading-label="Menyimpan...">
                        <span class="material-symbols-outlined" aria-hidden="true">save</span>
                    <span>{{ $editingUser ? 'Simpan Perubahan' : 'Tambah Pengguna' }}</span>
                    </button>
                </div>
            </form>
        </dialog>
    @endcan

    <dialog class="dialog dialog--compact users-confirm-dialog" id="user-confirm-dialog" aria-labelledby="user-confirm-title">
        <form id="user-confirm-form" method="POST">
            @csrf
            <input id="user-confirm-method" type="hidden" name="_method" value="PATCH">
            <div class="dialog__header">
                <div class="users-confirm-dialog__heading">
                    <span class="material-symbols-outlined task-confirm-dialog__icon users-confirm-dialog__icon" aria-hidden="true">warning</span>
                    <div>
                        <span class="dialog__eyebrow">KONFIRMASI</span>
                        <h2 id="user-confirm-title">Perbarui pengguna?</h2>
                        <p id="user-confirm-message"></p>
                    </div>
                </div>
                <button class="icon-button users-confirm-dialog__close" type="button" data-close-dialog aria-label="Tutup dialog konfirmasi"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
            </div>
            <p class="users-confirm-dialog__delete-message" id="user-confirm-delete-message"></p>
            <div class="dialog__footer">
                <button class="button button--subtle users-confirm-dialog__cancel" type="button" data-close-dialog>Batal</button>
                <button class="button button--orange users-confirm-dialog__submit" type="submit" data-loading-label="Menyimpan...">Konfirmasi</button>
            </div>
        </form>
    </dialog>

    @push('scripts')
        @if ($shouldOpenUserForm)
            <script>document.addEventListener('DOMContentLoaded', () => document.querySelector('#user-form-dialog')?.showModal());</script>
        @endif
    @endpush
@endsection
