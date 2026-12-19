@extends('layouts.dashboard')

@section('title', 'Pengaturan')

@section('content')
    <div class="dashboard-content settings-page">
        <section class="welcome-card" aria-labelledby="settings-title">
            <div class="welcome-card__copy">
                <h1 id="settings-title">
                    <span class="material-symbols-outlined" aria-hidden="true">settings</span>
                    Pengaturan
                </h1>
                <p class="welcome-card__meta">Kelola integrasi kalender dan alur kerja tugas.</p>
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

        <section class="settings-section" aria-labelledby="settings-integrations-title">
            <h2 class="settings-section__title" id="settings-integrations-title">Integrasi</h2>

            <article class="card settings-panel settings-google-calendar" aria-labelledby="google-calendar-settings-title">
                <div class="settings-google-calendar__header">
                    <div class="settings-google-calendar__main">
                        <span class="settings-google-calendar__icon" aria-hidden="true">
                            <span class="material-symbols-outlined">calendar_month</span>
                        </span>
                        <div class="settings-google-calendar__heading-copy">
                            <h3 id="google-calendar-settings-title">Google Calendar</h3>
                            <p>{{ $connection ? 'Sinkronisasi jadwal dua arah' : 'Hubungkan akun untuk menyinkronkan jadwal dua arah.' }}</p>
                        </div>
                    </div>
                    <span class="settings-google-calendar__badge {{ $connection ? 'is-connected' : 'is-disconnected' }}">
                        <span class="settings-google-calendar__badge-dot" aria-hidden="true"></span>
                        {{ $connection ? 'Terhubung' : 'Belum terhubung' }}
                    </span>
                </div>

                @if ($connection)
                    <div class="settings-google-calendar__details">
                        <div class="settings-google-calendar__detail">
                            <span>Akun terhubung</span>
                            <strong>{{ $connection->email }}</strong>
                        </div>
                        <div class="settings-google-calendar__detail">
                            <span>Sinkronisasi terakhir</span>
                            <strong>
                                @if ($connection->last_synced_at)
                                    {{ $connection->last_synced_at->locale('id')->diffForHumans() }}
                                @else
                                    Belum pernah disinkronkan
                                @endif
                            </strong>
                        </div>
                        @if ($connection->last_sync_error)
                            <p class="settings-google-calendar__error" role="status">{{ $connection->last_sync_error }}</p>
                        @endif
                    </div>
                @endif

                <div class="settings-google-calendar__actions">
                    @if ($connection)
                        <button class="button button--outline-neutral settings-google-calendar__disconnect" type="button" data-action="open-dialog" data-dialog="google-calendar-disconnect-dialog">
                            <span class="material-symbols-outlined" aria-hidden="true">link_off</span>
                            Putuskan koneksi
                        </button>
                        <form class="settings-google-calendar__action-form" method="POST" action="{{ route('schedule.google.sync') }}">
                            @csrf
                            <input type="hidden" name="return_to" value="settings">
                            <button class="button button--orange" type="submit">
                                <span class="material-symbols-outlined" aria-hidden="true">sync</span>
                                Sinkronkan sekarang
                            </button>
                        </form>
                    @else
                        <a class="button google-calendar-connect-button" href="{{ route('schedule.google.connect', ['return_to' => 'settings']) }}">
                            <span class="material-symbols-outlined" aria-hidden="true">calendar_add_on</span>
                            Hubungkan Google Calendar
                        </a>
                    @endif
                </div>
            </article>
        </section>

        @if ($connection)
            <dialog class="dialog task-confirm-dialog" id="google-calendar-disconnect-dialog" aria-labelledby="google-calendar-disconnect-title" aria-describedby="google-calendar-disconnect-message">
                <form method="POST" action="{{ route('schedule.google.disconnect') }}">
                    @csrf
                    @method('DELETE')
                    <div class="dialog__header">
                        <div class="task-confirm-dialog__heading">
                            <span class="material-symbols-outlined task-confirm-dialog__icon" aria-hidden="true">warning</span>
                            <div>
                                <span class="dialog__eyebrow">KONFIRMASI</span>
                                <h2 id="google-calendar-disconnect-title">Putuskan Google Calendar?</h2>
                            </div>
                        </div>
                    </div>
                    <p id="google-calendar-disconnect-message">
                        Koneksi akun {{ $connection->email }} akan diputus dari Sukarobot. Acara di Google Calendar Anda tidak akan dihapus.
                    </p>
                    <div class="dialog__footer">
                        <button class="button button--outline-neutral" type="button" data-close-dialog>Batal</button>
                        <button class="button button--danger" type="submit">Ya, Putuskan</button>
                    </div>
                </form>
            </dialog>
        @endif

        @if ($isSuperAdmin)
            @php
                $taskStatusGroups = [
                    'todo' => ['label' => 'Belum Dimulai'],
                    'in_progress' => ['label' => 'Sedang Dikerjakan'],
                    'completed' => ['label' => 'Selesai'],
                ];
                $taskStatusColorPresets = ['#64748b', '#3777c8', '#238f80', '#d88921', '#cc4b54', '#8b5cf6', '#208d9a', '#d64d92'];
            @endphp
            <section class="settings-section settings-section--workflow" aria-labelledby="settings-workflow-title">
                <h2 class="settings-section__title" id="settings-workflow-title">Alur Kerja</h2>

                <section class="card settings-panel settings-status-panel" aria-labelledby="task-statuses-title">
                    <div class="settings-status-panel__heading">
                        <div class="settings-panel__heading">
                            <h3 id="task-statuses-title">Status Tugas</h3>
                            <p>Kelola status dan kategori pengerjaan tugas.</p>
                        </div>
                        <button class="button button--orange" type="button" data-action="open-dialog" data-dialog="create-task-status-dialog">
                            <span class="material-symbols-outlined" aria-hidden="true">add</span>
                            Tambah Status
                        </button>
                    </div>

                    <div class="settings-status-list">
                        @foreach ($taskStatusGroups as $progress => $group)
                            @php
                                $groupStatuses = $statuses->where('progress', $progress);
                            @endphp
                            <section class="settings-status-group settings-status-group--{{ $progress }}" aria-label="{{ $group['label'] }}">
                                <header class="settings-status-group__header">
                                    <span class="settings-status-group__dot" aria-hidden="true"></span>
                                    <h4>{{ $group['label'] }}</h4>
                                    <span class="settings-status-group__count">{{ $groupStatuses->count() }} status</span>
                                </header>
                                <div class="settings-status-group__list">
                                    @forelse ($groupStatuses as $status)
                                        @php
                                            $isEditingThisStatus = old('_status_form') === 'edit-'.$status->id;
                                            $statusColor = $isEditingThisStatus ? old('color', $status->color) : $status->color;
                                            $statusName = $isEditingThisStatus ? old('name', $status->name) : $status->name;
                                            $statusProgress = $isEditingThisStatus ? old('progress', $status->progress) : $status->progress;
                                        @endphp
                                        <article class="settings-status">
                                            <span class="settings-status__badge" style="--status-color: {{ $status->color }}">{{ $status->name }}</span>
                                            <span class="settings-status__kind">{{ $status->is_default ? 'Bawaan' : 'Kustom' }}</span>
                                            <details class="task-actions-menu settings-status__menu" name="task-status-actions">
                                                <summary aria-label="Aksi status {{ $status->name }}" title="Aksi status">
                                                    <span class="material-symbols-outlined" aria-hidden="true">more_vert</span>
                                                </summary>
                                                <div class="task-actions-menu__items">
                                                    <button type="button" data-action="edit-task-status" data-dialog="edit-task-status-{{ $status->id }}">Ubah</button>
                                                    <form method="POST" action="{{ route('tasks.statuses.destroy', $status) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="is-danger" type="submit">Hapus</button>
                                                    </form>
                                                </div>
                                            </details>
                                            <dialog class="dialog settings-status-dialog" id="edit-task-status-{{ $status->id }}" aria-labelledby="edit-task-status-title-{{ $status->id }}" @if ($isEditingThisStatus) data-open-on-load @endif>
                                                <form class="settings-status-form" method="POST" action="{{ route('tasks.statuses.update', $status) }}" data-task-status-form>
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="_status_form" value="edit-{{ $status->id }}">
                                                    <div class="settings-status-dialog__header">
                                                        <div>
                                                            <h2 id="edit-task-status-title-{{ $status->id }}">Ubah Status Tugas</h2>
                                                            <p>Sesuaikan status dengan kebutuhan alur kerja.</p>
                                                        </div>
                                                        <button class="icon-button" type="button" data-close-dialog aria-label="Tutup formulir status">
                                                            <span class="material-symbols-outlined" aria-hidden="true">close</span>
                                                        </button>
                                                    </div>
                                                    <div class="settings-status-dialog__body">
                                                        <label class="form-field" for="task-status-name-{{ $status->id }}">Nama status
                                                            <input id="task-status-name-{{ $status->id }}" name="name" maxlength="80" value="{{ $statusName }}" required data-status-name>
                                                        </label>
                                                        <fieldset class="settings-status-color-field">
                                                            <legend>Warna status</legend>
                                                            <div class="settings-status-colors" role="group" aria-label="Pilihan warna status">
                                                                @foreach ($taskStatusColorPresets as $colorPreset)
                                                                    <button class="settings-status-colors__preset" type="button" style="--status-color: {{ $colorPreset }}" data-status-color-preset="{{ $colorPreset }}" aria-label="Pilih warna {{ $colorPreset }}" @if (strtolower($statusColor) === $colorPreset) aria-pressed="true" @else aria-pressed="false" @endif></button>
                                                                @endforeach
                                                                <label class="settings-status-colors__custom" for="task-status-color-{{ $status->id }}" title="Pilih warna kustom">
                                                                    <input id="task-status-color-{{ $status->id }}" name="color" type="color" value="{{ $statusColor }}" required data-status-color>
                                                                    <span class="material-symbols-outlined" aria-hidden="true">palette</span>
                                                                </label>
                                                            </div>
                                                        </fieldset>
                                                        <label class="form-field" for="task-status-progress-{{ $status->id }}">Kategori alur kerja
                                                            @if ($status->is_default || $status->assignments_count > 0)
                                                                <input type="hidden" name="progress" value="{{ $status->progress }}">
                                                                <select id="task-status-progress-{{ $status->id }}" class="field-control" disabled aria-describedby="task-status-progress-help-{{ $status->id }}" data-status-progress>
                                                            @else
                                                                <select id="task-status-progress-{{ $status->id }}" class="field-control" name="progress" required data-status-progress>
                                                            @endif
                                                                <option value="todo" @selected($statusProgress === 'todo')>Belum Dimulai</option>
                                                                <option value="in_progress" @selected($statusProgress === 'in_progress')>Sedang Dikerjakan</option>
                                                                <option value="completed" @selected($statusProgress === 'completed')>Selesai</option>
                                                            </select>
                                                            @if ($status->is_default || $status->assignments_count > 0)
                                                                <small id="task-status-progress-help-{{ $status->id }}">Kategori tidak dapat diubah setelah status digunakan.</small>
                                                            @endif
                                                        </label>
                                                        <div class="settings-status-preview">
                                                            <span>Pratinjau status</span>
                                                            <div>
                                                                <span class="settings-status__badge" style="--status-color: {{ $statusColor }}" data-status-preview>{{ $statusName ?: 'Nama status' }}</span>
                                                                <span data-status-preview-category>{{ $group['label'] }}</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="settings-status-dialog__footer">
                                                        <button class="button button--subtle" type="button" data-close-dialog>Batal</button>
                                                        <button class="button button--orange" type="submit">Simpan</button>
                                                    </div>
                                                </form>
                                            </dialog>
                                        </article>
                                    @empty
                                        <p class="settings-status-group__empty">Belum ada status dalam kategori ini.</p>
                                    @endforelse
                                </div>
                            </section>
                        @endforeach
                    </div>

                    <p class="settings-status-panel__note">
                        <span class="material-symbols-outlined" aria-hidden="true">info</span>
                        Kategori alur kerja tidak dapat diubah setelah status digunakan pada penugasan.
                    </p>

                    <dialog class="dialog settings-status-dialog" id="create-task-status-dialog" aria-labelledby="create-task-status-title" @if (old('_status_form') === 'create') data-open-on-load @endif>
                        <form class="settings-status-form" method="POST" action="{{ route('tasks.statuses.store') }}" data-task-status-form>
                            @csrf
                            <input type="hidden" name="_status_form" value="create">
                            <div class="settings-status-dialog__header">
                                <div>
                                    <h2 id="create-task-status-title">Tambah Status Kustom</h2>
                                    <p>Sesuaikan status dengan kebutuhan alur kerja.</p>
                                </div>
                                <button class="icon-button" type="button" data-close-dialog aria-label="Tutup formulir status">
                                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                                </button>
                            </div>
                            <div class="settings-status-dialog__body">
                                <label class="form-field" for="task-status-name">Nama status
                                    <input id="task-status-name" name="name" maxlength="80" value="{{ old('name') }}" required data-status-name>
                                </label>
                                <fieldset class="settings-status-color-field">
                                    <legend>Warna status</legend>
                                    <div class="settings-status-colors" role="group" aria-label="Pilihan warna status">
                                        @foreach ($taskStatusColorPresets as $colorPreset)
                                            <button class="settings-status-colors__preset" type="button" style="--status-color: {{ $colorPreset }}" data-status-color-preset="{{ $colorPreset }}" aria-label="Pilih warna {{ $colorPreset }}" @if (strtolower(old('color', '#8b5cf6')) === $colorPreset) aria-pressed="true" @else aria-pressed="false" @endif></button>
                                        @endforeach
                                        <label class="settings-status-colors__custom" for="task-status-color" title="Pilih warna kustom">
                                            <input id="task-status-color" name="color" type="color" value="{{ old('color', '#8b5cf6') }}" required data-status-color>
                                            <span class="material-symbols-outlined" aria-hidden="true">palette</span>
                                        </label>
                                    </div>
                                </fieldset>
                                <label class="form-field" for="task-status-progress">Kategori alur kerja
                                    <select id="task-status-progress" class="field-control" name="progress" required data-status-progress>
                                        <option value="todo" @selected(old('progress', 'todo') === 'todo')>Belum Dimulai</option>
                                        <option value="in_progress" @selected(old('progress') === 'in_progress')>Sedang Dikerjakan</option>
                                        <option value="completed" @selected(old('progress') === 'completed')>Selesai</option>
                                    </select>
                                </label>
                                <div class="settings-status-preview">
                                    <span>Pratinjau status</span>
                                    <div>
                                        <span class="settings-status__badge" style="--status-color: {{ old('color', '#8b5cf6') }}" data-status-preview>{{ old('name') ?: 'Nama status' }}</span>
                                        <span data-status-preview-category>{{ ['todo' => 'Belum Dimulai', 'in_progress' => 'Sedang Dikerjakan', 'completed' => 'Selesai'][old('progress', 'todo')] ?? 'Belum Dimulai' }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="settings-status-dialog__footer">
                                <button class="button button--subtle" type="button" data-close-dialog>Batal</button>
                                <button class="button button--orange" type="submit">Tambah Status</button>
                            </div>
                        </form>
                    </dialog>
                </section>
            </section>
        @endif
    </div>
@endsection
