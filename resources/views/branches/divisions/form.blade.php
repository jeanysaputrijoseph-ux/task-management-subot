@extends('layouts.dashboard')

@section('title', $division ? 'Ubah Divisi' : 'Tambah Divisi')

@section('content')
    <div class="dashboard-content branches-page">
        @if ($errors->any())
            <div class="form-errors users-feedback-errors" role="alert">
                <strong>Data belum dapat disimpan.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="welcome-card task-page__heading branches-page__heading" aria-labelledby="division-form-title">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1 id="division-form-title">{{ $division ? 'Ubah Divisi' : 'Tambah Divisi' }}</h1>
                    <p class="welcome-card__meta">
                        <span class="material-symbols-outlined" aria-hidden="true">schema</span>
                        Cabang: <strong>{{ $branch->name }}</strong>
                    </p>
                </div>
            </div>
            <a class="button button--subtle welcome-card__action" href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'divisions']) }}">Kembali ke Divisi</a>
        </section>

        <section class="card branch-form-card" aria-label="Formulir data divisi">
            <form method="POST" action="{{ $division ? route('branches.divisions.update', ['branch' => $branch, 'division' => $division]) : route('branches.divisions.store', $branch) }}" class="branch-form">
                @csrf
                @if ($division)
                    @method('PUT')
                @endif
                <div class="branch-form__intro">
                    <h2>Informasi Divisi</h2>
                    <p>Nama divisi boleh sama pada cabang berbeda, tetapi harus unik di cabang ini.</p>
                </div>
                <div class="form-grid branch-form-grid">
                    <label class="form-field">Nama Divisi
                        <input name="name" value="{{ old('name', $division?->name) }}" maxlength="120" required autocomplete="organization-title">
                        @error('name')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field">Status
                        <select name="is_active" required>
                            <option value="1" @selected((string) old('is_active', $division?->is_active ?? true) === '1')>Aktif</option>
                            <option value="0" @selected((string) old('is_active', $division?->is_active ?? true) === '0')>Nonaktif</option>
                        </select>
                        @error('is_active')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="form-field branch-form-field--full">Keterangan
                        <textarea name="description" rows="4" maxlength="2000">{{ old('description', $division?->description) }}</textarea>
                        @error('description')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                </div>
                <div class="branch-form__actions">
                    <a class="button button--subtle" href="{{ route('branches.show', ['branch' => $branch, 'tab' => 'divisions']) }}">Batal</a>
                    <button class="button button--orange" type="submit">
                        <span class="material-symbols-outlined" aria-hidden="true">save</span>
                        <span>{{ $division ? 'Simpan Perubahan' : 'Tambah Divisi' }}</span>
                    </button>
                </div>
            </form>
        </section>
    </div>
@endsection
