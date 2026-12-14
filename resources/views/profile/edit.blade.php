@extends('layouts.dashboard')

@section('title', 'Profil')

@section('content')
    <div class="dashboard-content profile-page">
        @if (session('status'))
            <p class="form-success" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="form-errors" role="alert">
                <strong>Profil belum dapat diperbarui.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="welcome-card users-page__heading">
            <div class="welcome-card__copy">
                <h1>Profil</h1>
                <p class="welcome-card__meta"><span class="material-symbols-outlined" aria-hidden="true">account_circle</span>Kelola informasi akun Anda.</p>
            </div>
        </section>

        <section class="card profile-card" aria-labelledby="profile-form-title">
            <div class="profile-card__heading">
                <span class="profile-card__heading-icon material-symbols-outlined" aria-hidden="true">manage_accounts</span>
                <div class="profile-card__heading-copy">
                    <h2 id="profile-form-title">Informasi Utama</h2>
                    <p>Perbarui nama, nama pengguna, email, dan foto profil. Peran dan akses hanya dapat diubah administrator.</p>
                </div>
            </div>
            <div class="profile-photo">
                <strong class="profile-photo__title">Foto Profil</strong>
                <div class="profile-photo__avatar" aria-hidden="true">
                    @if ($user->profile_photo_path)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($user->profile_photo_path) }}" alt="">
                    @else
                        <span>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($user->name, 0, 1)) }}</span>
                    @endif
                </div>
                <div class="profile-photo__actions">
                    <label class="button button--subtle profile-photo__choose">
                        <span class="material-symbols-outlined" aria-hidden="true">photo_camera</span>
                        Pilih Foto
                        <input id="profile-avatar" class="profile-photo__file" type="file" name="avatar" form="profile-update-form" accept="image/jpeg,image/png" aria-describedby="profile-photo-hint">
                    </label>
                    @if ($user->profile_photo_path)
                        <form method="POST" action="{{ route('profile.avatar.destroy') }}" class="profile-photo__delete-form">
                            @csrf
                            @method('DELETE')
                            <button class="button button--subtle" type="submit"><span class="material-symbols-outlined" aria-hidden="true">delete</span>Hapus</button>
                        </form>
                    @endif
                </div>
                <div class="profile-photo__details">
                    <p id="profile-photo-hint" class="profile-photo__hint">Gunakan format JPG/PNG, maks. 2MB.</p>
                    @error('avatar')<small class="users-field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <form id="profile-update-form" method="POST" action="{{ route('profile.update') }}" class="profile-form" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="form-grid">
                    <label class="form-field" for="profile-name">Nama
                        <input id="profile-name" name="name" value="{{ old('name', $user->name) }}" maxlength="80" required autocomplete="name">
                        @error('name')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field" for="profile-username">Nama Pengguna
                        <input id="profile-username" name="username" value="{{ old('username', $user->username) }}" maxlength="64" autocomplete="username">
                        @error('username')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field form-field--full" for="profile-email">Email
                        <input id="profile-email" name="email" type="email" value="{{ old('email', $user->email) }}" maxlength="255" required autocomplete="email">
                        @error('email')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                </div>
                <div class="dialog__footer">
                    <a class="button button--subtle" href="{{ route('dashboard') }}">Batal</a>
                    <button class="button button--orange" type="submit"><span class="material-symbols-outlined" aria-hidden="true">save</span>Simpan Perubahan</button>
                </div>
            </form>
        </section>

        <section class="card profile-card profile-security-card" aria-labelledby="profile-security-title">
            <div class="profile-card__heading">
                <span class="profile-card__heading-icon material-symbols-outlined" aria-hidden="true">lock</span>
                <div class="profile-card__heading-copy">
                    <h2 id="profile-security-title">Keamanan</h2>
                    <p>Masukkan kata sandi lama. Kata sandi baru harus terdiri dari 8 hingga 12 karakter.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('profile.password.update') }}" class="profile-form">
                @csrf
                @method('PUT')
                <div class="form-grid">
                    <div class="form-field">
                        <label for="profile-current-password">Kata sandi lama</label>
                        <div class="password-input-control" data-password-control>
                            <input id="profile-current-password" name="current_password" type="password" autocomplete="current-password" required>
                            <button class="password-input-toggle" type="button" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false">
                                <span class="material-symbols-outlined" data-password-eye aria-hidden="true">visibility</span>
                                <span class="material-symbols-outlined" data-password-eye-off aria-hidden="true" hidden>visibility_off</span>
                            </button>
                        </div>
                        @error('current_password')<small class="users-field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="form-field">
                        <label for="profile-new-password">Kata sandi baru</label>
                        <div class="password-input-control" data-password-control>
                            <input id="profile-new-password" name="password" type="password" minlength="8" maxlength="12" autocomplete="new-password" required>
                            <button class="password-input-toggle" type="button" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false">
                                <span class="material-symbols-outlined" data-password-eye aria-hidden="true">visibility</span>
                                <span class="material-symbols-outlined" data-password-eye-off aria-hidden="true" hidden>visibility_off</span>
                            </button>
                        </div>
                        @error('password')<small class="users-field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="form-field form-field--full">
                        <label for="profile-password-confirmation">Konfirmasi kata sandi baru</label>
                        <div class="password-input-control" data-password-control>
                            <input id="profile-password-confirmation" name="password_confirmation" type="password" minlength="8" maxlength="12" autocomplete="new-password" required>
                            <button class="password-input-toggle" type="button" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false">
                                <span class="material-symbols-outlined" data-password-eye aria-hidden="true">visibility</span>
                                <span class="material-symbols-outlined" data-password-eye-off aria-hidden="true" hidden>visibility_off</span>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="dialog__footer">
                    <button class="button button--orange" type="submit"><span class="material-symbols-outlined" aria-hidden="true">lock_reset</span>Perbarui Kata Sandi</button>
                </div>
            </form>
        </section>
    </div>
@endsection
