@extends('layouts.dashboard')

@section('title', 'User Management')

@section('content')
    @php
        $editingSuperAdmin = $editingUser?->isSuperAdmin() ?? false;
        $selectedRole = old('role', $editingUser?->role ?? 'staff');
        $selectedBranch = old('branch_id', $editingUser?->branch_id ?? (auth()->user()->isBranchAdmin() ? auth()->user()->branch_id : ''));
        $selectedDivision = old('division', $editingUser?->division?->name ?? '');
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
                    <h1 id="users-page-title">User Management</h1>
                    <p class="welcome-card__meta">
                        <span class="material-symbols-outlined" aria-hidden="true">group</span>
                        Manage users, roles, branches, divisions, and account status.
                    </p>
                </div>
            </div>
            @can('create', \App\Models\User::class)
                <div class="task-page__actions">
                    <button class="button button--orange welcome-card__action task-page__create-button" type="button" data-action="open-user-form">
                        <span class="material-symbols-outlined" aria-hidden="true">person_add</span>
                        <span>Add User</span>
                    </button>
                </div>
            @endcan
        </section>

        <section class="kpi-grid users-summary-grid" aria-label="User summary">
            <article class="metric-card">
                <span class="metric-card__top"><span>Total Users</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">groups</span></span>
                <span class="metric-card__value">{{ number_format($metrics['total']) }}</span>
                <span class="metric-card__detail">Users in your access scope</span>
            </article>
            <article class="metric-card metric-card--blue">
                <span class="metric-card__top"><span>Active Users</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">verified_user</span></span>
                <span class="metric-card__value">{{ number_format($metrics['active']) }}</span>
                <span class="metric-card__detail">Accounts enabled</span>
            </article>
            <article class="metric-card metric-card--orange">
                <span class="metric-card__top"><span>Inactive Users</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">person_off</span></span>
                <span class="metric-card__value">{{ number_format($metrics['inactive']) }}</span>
                <span class="metric-card__detail">Accounts disabled</span>
            </article>
            <article class="metric-card">
                <span class="metric-card__top"><span>Total Roles</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">admin_panel_settings</span></span>
                <span class="metric-card__value">{{ number_format($metrics['roles']) }}</span>
                <span class="metric-card__detail">Roles represented in your scope</span>
            </article>
        </section>

        <section class="task-filter-panel card users-filter-panel" aria-label="Filter users">
            <form class="users-filter-form" method="GET" action="{{ route('users.index') }}">
                <div class="task-filter-group users-filter-group">
                    <label class="task-filter-label" for="users-search">Search users</label>
                    <div class="task-search users-search">
                        <span class="material-symbols-outlined" aria-hidden="true">search</span>
                        <input id="users-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search name, username, or email" autocomplete="off">
                    </div>
                </div>
                <label class="task-filter-field">
                    <span class="task-filter-label">Role</span>
                    <select name="role" aria-label="Filter by role">
                        <option value="">All roles</option>
                        @foreach ($roleOptions as $role => $label)
                            <option value="{{ $role }}" @selected($filters['role'] === $role)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @if (auth()->user()->isSuperAdmin())
                    <label class="task-filter-field">
                        <span class="task-filter-label">Branch</span>
                        <select name="branch" aria-label="Filter by branch">
                            <option value="">All branches</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string) $filters['branch'] === (string) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label class="task-filter-field">
                    <span class="task-filter-label">Division</span>
                    <select name="division" aria-label="Filter by division">
                        <option value="">All divisions</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string) $filters['division'] === (string) $division->id)>{{ $division->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="task-filter-field">
                    <span class="task-filter-label">Account status</span>
                    <select name="status" aria-label="Filter by account status">
                        <option value="">All statuses</option>
                        <option value="active" @selected($filters['status'] === 'active')>Active</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
                    </select>
                </label>
                <label class="task-filter-field users-page-size">
                    <span class="task-filter-label">Users per page</span>
                    <select name="per_page" aria-label="Users per page">
                        @foreach ([10, 20, 50] as $pageSize)
                            <option value="{{ $pageSize }}" @selected((int) $filters['per_page'] === $pageSize)>{{ $pageSize }} per page</option>
                        @endforeach
                    </select>
                </label>
                <div class="users-filter-actions">
                    <button class="button button--orange" type="submit">Apply filters</button>
                    <a class="task-reset-button" href="{{ route('users.index') }}">
                        <span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Reset filters
                    </a>
                </div>
            </form>
            <div class="task-filter-summary">
                <div><span>Visible users:</span><span>{{ number_format($users->total()) }}</span></div>
                @if (auth()->user()->isBranchAdmin())
                    <p>Restricted to your branch</p>
                @endif
            </div>
        </section>

        <section class="card users-results-card" aria-label="User list">
            @if ($users->isNotEmpty())
                <div class="users-table-wrap">
                    <table class="task-table users-table">
                        <thead>
                            <tr>
                                <th scope="col">User information</th>
                                <th scope="col">Email</th>
                                <th scope="col">Role</th>
                                <th scope="col">Branch</th>
                                <th scope="col">Division</th>
                                <th scope="col">Account status</th>
                                <th scope="col">Joined date</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $user)
                                @php
                                    $initials = \Illuminate\Support\Str::of($user->name)
                                        ->explode(' ')
                                        ->filter()
                                        ->take(2)
                                        ->map(fn (string $part): string => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))
                                        ->implode('');
                                @endphp
                                <tr>
                                    <th scope="row">
                                        <span class="users-person">
                                            <span class="users-avatar" aria-hidden="true">{{ $initials }}</span>
                                            <span><strong>{{ $user->name }}</strong><small>@if ($user->username){{ '@'.$user->username }}@else No username @endif</small></span>
                                        </span>
                                    </th>
                                    <td>{{ $user->email }}</td>
                                    <td><span class="users-role-badge">{{ $roleOptions[$user->role] ?? str_replace('_', ' ', $user->role) }}</span></td>
                                    <td>{{ $user->branch?->name ?? '—' }}</td>
                                    <td>{{ $user->division?->name ?? '—' }}</td>
                                    <td><span class="users-status-badge {{ $user->is_active ? 'is-active' : 'is-inactive' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span></td>
                                    <td>{{ $user->created_at?->format('d M Y') ?? '—' }}</td>
                                    <td>
                                        @include('users.partials.actions', ['user' => $user, 'queryParameters' => $queryParameters])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="users-mobile-list">
                    @foreach ($users as $user)
                        @php
                            $initials = \Illuminate\Support\Str::of($user->name)
                                ->explode(' ')
                                ->filter()
                                ->take(2)
                                ->map(fn (string $part): string => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))
                                ->implode('');
                        @endphp
                        <article class="users-mobile-card">
                            <div class="users-mobile-card__heading">
                                <span class="users-avatar" aria-hidden="true">{{ $initials }}</span>
                                <div><strong>{{ $user->name }}</strong><small>{{ $user->username ? '@'.$user->username : 'No username' }}</small></div>
                                <span class="users-status-badge {{ $user->is_active ? 'is-active' : 'is-inactive' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span>
                            </div>
                            <dl class="users-mobile-card__details">
                                <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                                <div><dt>Role</dt><dd>{{ $roleOptions[$user->role] ?? str_replace('_', ' ', $user->role) }}</dd></div>
                                <div><dt>Branch</dt><dd>{{ $user->branch?->name ?? '—' }}</dd></div>
                                <div><dt>Division</dt><dd>{{ $user->division?->name ?? '—' }}</dd></div>
                                <div><dt>Joined</dt><dd>{{ $user->created_at?->format('d M Y') ?? '—' }}</dd></div>
                            </dl>
                            @include('users.partials.actions', ['user' => $user, 'queryParameters' => $queryParameters])
                        </article>
                    @endforeach
                </div>
                <div class="users-pagination">{{ $users->links() }}</div>
            @else
                <div class="task-empty users-empty">
                    <span class="material-symbols-outlined" aria-hidden="true">person_search</span>
                    <strong>No users found.</strong>
                    <span>Change your search or filters, or reset filters to see all users in your scope.</span>
                    @if (auth()->user()->can('create', \App\Models\User::class))
                        <button class="button button--orange" type="button" data-action="open-user-form">Add User</button>
                    @endif
                </div>
            @endif
        </section>
    </div>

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
                    <div><span class="dialog__eyebrow">ACCOUNT DETAILS</span><h2 id="user-form-title">{{ $editingUser ? 'Edit User' : 'Add User' }}</h2><p>{{ $editingUser ? 'Update profile and organization details.' : 'Create a user account with the appropriate role and scope.' }}</p></div>
                    <button class="icon-button" type="button" data-close-dialog aria-label="Close user form"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
                </div>
                <div class="dialog__body users-form-grid">
                    <label class="form-field">Full Name
                        <input name="name" value="{{ old('name', $editingUser?->name) }}" maxlength="80" required autocomplete="name">
                        @error('name')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Username
                        <input name="username" value="{{ old('username', $editingUser?->username) }}" maxlength="64" required autocomplete="username">
                        @error('username')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field users-form-field--full">Email
                        <input name="email" type="email" value="{{ old('email', $editingUser?->email) }}" maxlength="255" required autocomplete="email">
                        @error('email')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    @if ($editingSuperAdmin)
                        <input type="hidden" name="role" value="super_admin">
                        <div class="form-field"><span>Role</span><input value="Super Admin" disabled></div>
                    @elseif (auth()->user()->isSuperAdmin())
                        <label class="form-field">Role
                            <select name="role" required>
                                <option value="staff" @selected($selectedRole === 'staff')>Karyawan</option>
                                <option value="branch_admin" @selected($selectedRole === 'branch_admin')>Admin Cabang</option>
                            </select>
                            @error('role')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                    @else
                        <input type="hidden" name="role" value="staff">
                        <div class="form-field"><span>Role</span><input value="Karyawan" disabled></div>
                    @endif
                    @if (! $editingSuperAdmin)
                        @if (auth()->user()->isSuperAdmin())
                            <label class="form-field">Branch
                                <select name="branch_id" required>
                                    <option value="">Select a branch</option>
                                    @foreach ($branches as $branch)
                                        <option value="{{ $branch->id }}" @selected((string) $selectedBranch === (string) $branch->id)>{{ $branch->name }}</option>
                                    @endforeach
                                </select>
                                @error('branch_id')<small class="users-field-error">{{ $message }}</small>@enderror
                            </label>
                        @else
                            <input type="hidden" name="branch_id" value="{{ auth()->user()->branch_id }}">
                            <div class="form-field"><span>Branch</span><input value="{{ auth()->user()->branch?->name }}" disabled></div>
                        @endif
                        <label class="form-field">Division
                            <input name="division" value="{{ $selectedDivision }}" maxlength="255" list="user-division-options" required placeholder="Select or enter a division">
                            <datalist id="user-division-options">
                                @foreach ($divisions as $division)
                                    <option value="{{ $division->name }}">
                                @endforeach
                            </datalist>
                            @error('division')<small class="users-field-error">{{ $message }}</small>@enderror
                        </label>
                    @else
                        <div class="form-field"><span>Branch</span><input value="—" disabled></div>
                        <div class="form-field"><span>Division</span><input value="—" disabled></div>
                    @endif
                    <label class="form-field">Password
                        <input name="password" type="password" minlength="12" @required(! $editingUser) autocomplete="new-password" placeholder="{{ $editingUser ? 'Leave blank to keep current password' : '' }}">
                        @error('password')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Password Confirmation
                        <input name="password_confirmation" type="password" minlength="12" @required(! $editingUser) autocomplete="new-password">
                    </label>
                </div>
                <div class="dialog__footer">
                    <button class="button button--subtle" type="button" data-close-dialog>Cancel</button>
                    <button class="button button--orange" type="submit" data-loading-label="Saving...">
                        <span class="material-symbols-outlined" aria-hidden="true">save</span>
                        <span>{{ $editingUser ? 'Save Changes' : 'Add User' }}</span>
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
                <div><span class="dialog__eyebrow">CONFIRMATION</span><h2 id="user-confirm-title">Update user?</h2><p id="user-confirm-message"></p></div>
                <button class="icon-button" type="button" data-close-dialog aria-label="Close confirmation"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
            </div>
            <div class="dialog__footer">
                <button class="button button--subtle" type="button" data-close-dialog>Cancel</button>
                <button class="button button--orange" type="submit" data-loading-label="Saving...">Confirm</button>
            </div>
        </form>
    </dialog>

    @push('scripts')
        @if ($shouldOpenUserForm)
            <script>document.addEventListener('DOMContentLoaded', () => document.querySelector('#user-form-dialog')?.showModal());</script>
        @endif
    @endpush
@endsection
