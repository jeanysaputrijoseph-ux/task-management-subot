@extends('layouts.dashboard')

@section('title', 'Settings')

@section('content')
    <div class="dashboard-content settings-page">
        <section class="welcome-card" aria-labelledby="settings-title">
            <div class="welcome-card__copy">
                <h1 id="settings-title">Settings</h1>
                <p class="welcome-card__meta">Kelola koneksi Google Calendar dan pengaturan akun Anda.</p>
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

        <section class="card settings-panel settings-google-calendar" aria-labelledby="google-calendar-settings-title">
            <div class="settings-google-calendar__main">
                <div class="settings-panel__heading settings-google-calendar__heading">
                    <span class="settings-google-calendar__icon" aria-hidden="true">
                        <span class="material-symbols-outlined">calendar_month</span>
                    </span>
                    <div class="settings-google-calendar__heading-copy">
                        <div class="settings-google-calendar__title-row">
                            <h2 id="google-calendar-settings-title">Google Calendar</h2>
                            <span class="settings-google-calendar__badge {{ $connection ? 'is-connected' : 'is-disconnected' }}">
                                <span class="settings-google-calendar__badge-dot" aria-hidden="true"></span>
                                {{ $connection ? 'Terhubung' : 'Belum terhubung' }}
                            </span>
                        </div>
                        <p>Sinkronkan jadwal Sukarobot agar agenda mudah dipantau di Google Calendar.</p>
                    </div>
                </div>
                @if ($connection)
                    <div class="settings-google-calendar__details">
                        <p class="settings-google-calendar__account">
                            <span class="material-symbols-outlined" aria-hidden="true">account_circle</span>
                            <span>{{ $connection->email }}</span>
                        </p>
                        <p class="settings-google-calendar__sync-status">
                            <span class="material-symbols-outlined" aria-hidden="true">schedule</span>
                            <span>
                                @if ($connection->last_synced_at)
                                    Sinkron terakhir {{ $connection->last_synced_at->locale('id')->diffForHumans() }}
                                @else
                                    Belum pernah disinkronkan
                                @endif
                            </span>
                        </p>
                        @if ($connection->last_sync_error)
                            <p class="settings-google-calendar__error" role="status">{{ $connection->last_sync_error }}</p>
                        @endif
                    </div>
                @endif
            </div>
            <div class="settings-google-calendar__actions">
                @if ($connection)
                    <form class="settings-google-calendar__action-form" method="POST" action="{{ route('schedule.google.sync') }}">
                        @csrf
                        <input type="hidden" name="return_to" value="settings">
                        <button class="button button--primary-blue" type="submit">
                            <span class="material-symbols-outlined" aria-hidden="true">sync</span>
                            Sinkronkan sekarang
                        </button>
                    </form>
                    <form method="POST" action="{{ route('schedule.google.disconnect') }}" onsubmit="return confirm('Putuskan koneksi Google Calendar?')">
                        @csrf
                        @method('DELETE')
                        <button class="button button--outline-neutral" type="submit">
                            <span class="material-symbols-outlined" aria-hidden="true">link_off</span>
                            Putuskan koneksi
                        </button>
                    </form>
                @else
                    <a class="button google-calendar-connect-button" href="{{ route('schedule.google.connect', ['return_to' => 'settings']) }}">
                        <span class="material-symbols-outlined" aria-hidden="true">calendar_add_on</span>
                        Hubungkan Google Calendar
                    </a>
                @endif
            </div>
        </section>

        @if ($isSuperAdmin)
        <section class="card settings-panel" aria-labelledby="task-statuses-title">
            <div class="settings-panel__heading">
                <div>
                    <h2 id="task-statuses-title">Status task</h2>
                    <p>Pilih kategori workflow untuk setiap status kustom. Kategori tidak dapat diubah setelah status dipakai pada assignment.</p>
                </div>
            </div>

            <div class="settings-status-list">
                @foreach ($statuses as $status)
                    <article class="settings-status">
                        <div class="settings-status__content">
                            <span class="settings-status__badge" style="--status-color: {{ $status->color }}">{{ $status->name }}</span>
                            <span class="settings-status__locked">{{ ['todo' => 'Belum Dimulai', 'in_progress' => 'Sedang Dikerjakan', 'completed' => 'Selesai'][$status->progress] ?? 'Kategori tidak tersedia' }}</span>
                            @if ($status->is_default)
                                <span class="settings-status__locked">Status bawaan</span>
                            @endif
                        </div>
                        <div class="settings-status__actions">
                            <details class="task-actions-menu settings-status__menu" name="task-status-actions">
                                <summary aria-label="Aksi status {{ $status->name }}" title="Aksi status">
                                    <span class="material-symbols-outlined" aria-hidden="true">more_vert</span>
                                </summary>
                                <div class="task-actions-menu__items">
                                    <button type="button" data-action="edit-task-status" data-dialog="edit-task-status-{{ $status->id }}">Edit</button>
                                    <form method="POST" action="{{ route('tasks.statuses.destroy', $status) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="is-danger" type="submit">Hapus</button>
                                    </form>
                                </div>
                            </details>
                        </div>
                        <dialog class="dialog dialog--compact settings-status__dialog" id="edit-task-status-{{ $status->id }}" aria-labelledby="edit-task-status-title-{{ $status->id }}">
                            <form class="settings-status__edit-form" method="POST" action="{{ route('tasks.statuses.update', $status) }}">
                                @csrf
                                @method('PUT')
                                <div class="dialog__header">
                                    <h2 id="edit-task-status-title-{{ $status->id }}">Edit status task</h2>
                                    <button class="icon-button" type="button" data-close-dialog aria-label="Tutup formulir status"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
                                </div>
                                <div class="dialog__body">
                                    <label class="form-field" for="task-status-name-{{ $status->id }}">Nama status
                                        <input id="task-status-name-{{ $status->id }}" name="name" maxlength="80" value="{{ $status->name }}" required>
                                    </label>
                                    <label class="form-field" for="task-status-color-{{ $status->id }}">Warna status
                                        <input id="task-status-color-{{ $status->id }}" name="color" type="color" value="{{ $status->color }}" required>
                                    </label>
                                    <label class="form-field" for="task-status-progress-{{ $status->id }}">Kategori workflow
                                        @if ($status->is_default || $status->assignments_count > 0)
                                            <input type="hidden" name="progress" value="{{ $status->progress }}">
                                            <select id="task-status-progress-{{ $status->id }}" class="field-control" disabled aria-describedby="task-status-progress-help-{{ $status->id }}">
                                        @else
                                            <select id="task-status-progress-{{ $status->id }}" class="field-control" name="progress" required>
                                        @endif
                                            <option value="todo" @selected($status->progress === 'todo')>Belum Dimulai</option>
                                            <option value="in_progress" @selected($status->progress === 'in_progress')>Sedang Dikerjakan</option>
                                            <option value="completed" @selected($status->progress === 'completed')>Selesai</option>
                                        </select>
                                        @if ($status->is_default || $status->assignments_count > 0)
                                            <small id="task-status-progress-help-{{ $status->id }}">Kategori dikunci setelah status digunakan.</small>
                                        @endif
                                    </label>
                                </div>
                                <div class="dialog__footer">
                                    <button class="button button--subtle" type="button" data-close-dialog>Batal</button>
                                    <button class="button button--orange" type="submit">Simpan Perubahan</button>
                                </div>
                            </form>
                        </dialog>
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
                    <label class="form-field" for="task-status-color">Warna status
                        <input id="task-status-color" name="color" type="color" value="{{ old('color', '#8b5cf6') }}" required>
                    </label>
                    <label class="form-field" for="task-status-progress">Kategori workflow
                        <select id="task-status-progress" class="field-control" name="progress" required>
                            <option value="todo" @selected(old('progress', 'todo') === 'todo')>Belum Dimulai</option>
                            <option value="in_progress" @selected(old('progress') === 'in_progress')>Sedang Dikerjakan</option>
                            <option value="completed" @selected(old('progress') === 'completed')>Selesai</option>
                        </select>
                    </label>
                </div>
                <button class="button button--orange" type="submit">Tambah Status</button>
            </form>
        </section>
        @endif
    </div>
@endsection
