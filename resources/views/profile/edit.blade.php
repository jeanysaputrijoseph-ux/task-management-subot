@extends('layouts.dashboard')

@section('title', 'Profile')

@section('content')
    <div class="dashboard-content profile-page">
        @if (session('status'))
            <p class="form-success" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="form-errors" role="alert">
                <strong>Profile belum dapat diperbarui.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="welcome-card users-page__heading">
            <div class="welcome-card__copy">
                <h1>Profile</h1>
                <p class="welcome-card__meta"><span class="material-symbols-outlined" aria-hidden="true">account_circle</span>Kelola informasi akun Anda.</p>
            </div>
        </section>

        <section class="card profile-card" aria-labelledby="profile-form-title">
            <div class="panel-heading">
                <span class="panel-heading__icon material-symbols-outlined" aria-hidden="true">manage_accounts</span>
                <div>
                    <h2 id="profile-form-title">Informasi Akun</h2>
                    <p>Perubahan role dan akses hanya dapat dilakukan oleh administrator.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('profile.update') }}" class="profile-form">
                @csrf
                @method('PUT')
                <div class="form-grid">
                    <label class="form-field" for="profile-name">Nama
                        <input id="profile-name" name="name" value="{{ old('name', $user->name) }}" maxlength="80" required autocomplete="name">
                        @error('name')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field" for="profile-username">Username
                        <input id="profile-username" name="username" value="{{ old('username', $user->username) }}" maxlength="64" autocomplete="username">
                        @error('username')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field form-field--full" for="profile-email">Email
                        <input id="profile-email" name="email" type="email" value="{{ old('email', $user->email) }}" maxlength="255" required autocomplete="email">
                        @error('email')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field" for="profile-password">Kata sandi baru
                        <input id="profile-password" name="password" type="password" minlength="12" autocomplete="new-password" placeholder="Kosongkan jika tidak ingin mengganti">
                        @error('password')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field" for="profile-password-confirmation">Konfirmasi kata sandi
                        <input id="profile-password-confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password">
                    </label>
                </div>
                <div class="dialog__footer">
                    <a class="button button--subtle" href="{{ route('dashboard') }}">Batal</a>
                    <button class="button button--orange" type="submit"><span class="material-symbols-outlined" aria-hidden="true">save</span>Simpan Perubahan</button>
                </div>
            </form>
        </section>
    </div>
@endsection
