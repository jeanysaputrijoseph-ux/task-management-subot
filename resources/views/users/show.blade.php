@extends('layouts.dashboard')

@section('title', 'User Details')

@section('content')
    <div class="dashboard-content users-page users-details-page">
        <section class="welcome-card users-page__heading">
            <div class="welcome-card__copy">
                <h1>User Details</h1>
                <p class="welcome-card__meta"><span class="material-symbols-outlined" aria-hidden="true">account_circle</span>{{ $user->name }}</p>
            </div>
            <a class="button button--subtle" href="{{ route('users.index') }}">
                <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span><span>Back to users</span>
            </a>
        </section>

        <section class="card users-details-card" aria-label="User details">
            <div class="users-details-card__identity">
                <span class="users-avatar users-avatar--large" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($user->name, 0, 1)) }}</span>
                <div><h2>{{ $user->name }}</h2><p>{{ $user->username ? '@'.$user->username : 'No username' }}</p></div>
                <span class="users-status-badge {{ $user->is_active ? 'is-active' : 'is-inactive' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span>
            </div>
            <dl class="users-detail-grid">
                <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                <div><dt>Role</dt><dd>{{ ['super_admin' => 'Super Admin', 'branch_admin' => 'Admin Cabang', 'staff' => 'Karyawan'][$user->role] ?? $user->role }}</dd></div>
                <div><dt>Branch</dt><dd>{{ $user->branch?->name ?? '—' }}</dd></div>
                <div><dt>Division</dt><dd>{{ $user->division?->name ?? '—' }}</dd></div>
                <div><dt>Account status</dt><dd>{{ $user->is_active ? 'Active' : 'Inactive' }}</dd></div>
                <div><dt>Account creation date</dt><dd>{{ $user->created_at?->format('d M Y, H:i') ?? '—' }}</dd></div>
            </dl>
            @can('update', $user)
                <div class="users-details-card__actions">
                    <a class="button button--orange" href="{{ route('users.edit', $user) }}">Edit User</a>
                    <a class="button button--subtle" href="{{ route('users.index') }}">Return to user list</a>
                </div>
            @endcan
        </section>
    </div>
@endsection
