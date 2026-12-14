@extends('layouts.dashboard')

@section('title', $branch ? 'Ubah Cabang' : 'Tambah Cabang')

@section('content')
    @php
        $branchDashboardQuery = request()->only(['q', 'status', 'sort', 'direction', 'per_page', 'page']);
    @endphp
    <div class="dashboard-content branches-page">
        @if ($errors->any())
            <div class="form-errors users-feedback-errors" role="alert">
                <strong>Data belum dapat disimpan.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="welcome-card task-page__heading branches-page__heading" aria-labelledby="branch-form-title">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1 id="branch-form-title">{{ $branch ? 'Ubah Cabang' : 'Tambah Cabang' }}</h1>
                    <p class="welcome-card__meta">
                        <span class="material-symbols-outlined" aria-hidden="true">store</span>
                        Data administrator dan akun cabang dikelola melalui Manajemen Pengguna.
                    </p>
                </div>
            </div>
            <a class="button button--subtle welcome-card__action" href="{{ route('branches.index', $branchDashboardQuery) }}">Kembali</a>
        </section>

        <section class="card branch-form-card" aria-label="Formulir data cabang">
            <form method="POST" action="{{ $branch ? route('branches.update', ['branch' => $branch] + $branchDashboardQuery) : route('branches.store') }}" class="branch-form">
                @csrf
                @if ($branch)
                    @method('PUT')
                @endif
                <div class="branch-form__intro">
                    <h2>Informasi Cabang</h2>
                    <p>{{ $branch ? 'Perbarui informasi cabang tanpa mengubah pengguna atau riwayat tugas yang terkait.' : 'Cabang baru akan berstatus aktif secara default.' }}</p>
                </div>
                <div class="form-grid branch-form-grid">
                    <label class="form-field">Nama Cabang
                        <input name="name" value="{{ old('name', $branch?->name) }}" maxlength="120" required autocomplete="organization">
                        @error('name')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Kode Cabang
                        <input name="code" value="{{ old('code', $branch?->code) }}" maxlength="32" required autocomplete="off">
                        @error('code')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Alamat
                        <input name="address" value="{{ old('address', $branch?->address) }}" maxlength="255" autocomplete="street-address">
                        @error('address')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Nomor Telepon
                        <input name="phone" value="{{ old('phone', $branch?->phone) }}" maxlength="32" type="tel" autocomplete="tel">
                        @error('phone')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Email
                        <input name="email" value="{{ old('email', $branch?->email) }}" maxlength="255" type="email" autocomplete="email">
                        @error('email')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Status
                        <select name="is_active" required>
                            <option value="1" @selected((string) old('is_active', $branch?->is_active ?? true) === '1')>Aktif</option>
                            <option value="0" @selected((string) old('is_active', $branch?->is_active ?? true) === '0')>Nonaktif</option>
                        </select>
                        @error('is_active')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field branch-form-field--full">Deskripsi
                        <textarea name="description" rows="4" maxlength="2000">{{ old('description', $branch?->description) }}</textarea>
                        @error('description')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                </div>
                <div class="branch-form__actions">
                    <a class="button button--subtle" href="{{ route('branches.index', $branchDashboardQuery) }}">Batal</a>
                    <button class="button button--orange" type="submit">
                        <span class="material-symbols-outlined" aria-hidden="true">save</span>
                        <span>{{ $branch ? 'Simpan Perubahan' : 'Tambah Cabang' }}</span>
                    </button>
                </div>
            </form>
        </section>
    </div>
@endsection
