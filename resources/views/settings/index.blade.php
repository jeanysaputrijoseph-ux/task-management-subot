@extends('layouts.dashboard')

@section('title', 'Settings')

@section('content')
    <div class="dashboard-content settings-page">
        <section class="welcome-card" aria-labelledby="settings-title">
            <div class="welcome-card__copy">
                <h1 id="settings-title">Settings</h1>
                <p class="welcome-card__meta">Kelola pilihan status yang tersedia saat task dibuat.</p>
            </div>
        </section>

        @if (session('status'))
            <p class="form-success" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="form-errors" role="alert">
                <strong>Pengaturan belum dapat disimpan.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="card settings-panel" aria-labelledby="task-statuses-title">
            <div class="settings-panel__heading">
                <div>
                    <h2 id="task-statuses-title">Status task</h2>
                    <p>Status bawaan tidak dapat dihapus. Status kustom yang sudah dipakai juga harus dilepas dari task sebelum dihapus.</p>
                </div>
            </div>

            <div class="settings-status-list">
                @foreach ($statuses as $status)
                    @php
                        $progressLabel = match ($status->progress) {
                            'todo' => 'Belum dikerjakan',
                            'in_progress' => 'Sedang dikerjakan',
                            'completed' => 'Selesai',
                        };
                    @endphp
                    <article class="settings-status">
                        <div>
                            <strong>{{ $status->name }}</strong>
                            <span class="settings-status__progress settings-status__progress--{{ $status->progress }}">{{ $progressLabel }}</span>
                        </div>
                        @if ($status->is_default)
                            <span class="settings-status__locked">Status bawaan</span>
                        @else
                            <form method="POST" action="{{ route('tasks.statuses.destroy', $status) }}">
                                @csrf
                                @method('DELETE')
                                <button class="button button--subtle" type="submit">Hapus</button>
                            </form>
                        @endif
                    </article>
                @endforeach
            </div>

            <form class="settings-status-form" method="POST" action="{{ route('tasks.statuses.store') }}">
                @csrf
                <h3>Tambah status kustom</h3>
                <div class="settings-status-form__fields">
                    <label class="form-field" for="task-status-name">Nama status
                        <input id="task-status-name" name="name" maxlength="80" value="{{ old('name') }}" required>
                    </label>
                    <label class="form-field" for="task-status-progress">Kelompok progres
                        <select id="task-status-progress" name="progress" required>
                            <option value="todo" @selected(old('progress', 'todo') === 'todo')>Belum Dikerjakan</option>
                            <option value="in_progress" @selected(old('progress') === 'in_progress')>Sedang Dikerjakan</option>
                            <option value="completed" @selected(old('progress') === 'completed')>Selesai</option>
                        </select>
                    </label>
                </div>
                <button class="button button--orange" type="submit">Tambah Status</button>
            </form>
        </section>
    </div>
@endsection
