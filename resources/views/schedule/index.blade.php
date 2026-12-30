@extends('layouts.dashboard')

@section('title', $contextBranch ? 'Jadwal - '.$contextBranch->name : 'Jadwal')

@section('content')
    <div
        class="dashboard-content schedule-page{{ $contextBranch ? ' branches-page branch-detail-page' : '' }}"
        id="schedule-app"
        data-events-url="{{ route('schedule.events.index') }}"
        data-participants-url="{{ route('schedule.participants.index') }}"
        data-creators-url="{{ route('schedule.creators.index') }}"
        data-store-url="{{ route('schedule.events.store') }}"
        data-update-url="{{ route('schedule.events.update', '__EVENT__') }}"
        data-delete-url="{{ route('schedule.events.destroy', '__EVENT__') }}"
        data-tasks-url="{{ route('tasks.index') }}"
        data-timezone="{{ $timezone }}"
        data-current-user-id="{{ auth()->id() }}"
        data-selected-branch="{{ $selectedBranchId }}"
        data-branch-context-id="{{ $contextBranch?->id }}"
    >
        @if (session('status'))
            <p class="form-success" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="form-errors schedule-page__alert" role="alert">
                <span class="material-symbols-outlined" aria-hidden="true">warning</span>
                <div class="schedule-page__alert-copy">
                    <strong>Jadwal belum dapat dimuat sepenuhnya.</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif
        <p class="form-success schedule-page__status" id="schedule-success" role="status" hidden></p>
        <p class="schedule-page__warning" id="schedule-warning" role="status" hidden></p>

        <section class="welcome-card schedule-header" aria-labelledby="schedule-title">
            <div class="welcome-card__copy schedule-header__copy">
                <h1 id="schedule-title">{{ $contextBranch ? 'Jadwal Cabang' : 'Jadwal' }}</h1>
                <p class="welcome-card__meta schedule-header__description">
                    <span class="material-symbols-outlined" aria-hidden="true">calendar_month</span>
                    @if ($contextBranch)
                        Jadwal yang diselenggarakan oleh cabang {{ $contextBranch->name }}.
                    @elseif (auth()->user()->isSuperAdmin())
                        Kelola agenda, rapat, dan tenggat seluruh cabang.
                    @elseif (auth()->user()->isBranchAdmin())
                        Kelola agenda cabang dan jadwal bersama tim Anda.
                    @else
                        Atur jadwal pribadi dan agenda bersama yang mengundang Anda.
                    @endif
                </p>
            </div>
            <div class="schedule-header__actions">
                <button class="button button--orange" type="button" data-action="create-event">
                    <span class="material-symbols-outlined" aria-hidden="true">add</span>
                    Buat Jadwal
                </button>
            </div>
        </section>

        @if ($contextBranch)
            <section class="kpi-grid branches-summary-grid" aria-label="Ringkasan jadwal {{ $contextBranch->name }}">
                <article class="metric-card">
                    <span class="metric-card__top"><span>Total Jadwal</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">event</span></span>
                    <span class="metric-card__value">{{ number_format($branchScheduleMetrics['total']) }}</span>
                    <span class="metric-card__detail">Jadwal yang tidak dibatalkan</span>
                </article>
                <article class="metric-card metric-card--blue">
                    <span class="metric-card__top"><span>Jadwal Belum Selesai</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">upcoming</span></span>
                    <span class="metric-card__value">{{ number_format($branchScheduleMetrics['upcoming']) }}</span>
                    <span class="metric-card__detail">Masih berlangsung atau akan dimulai</span>
                </article>
                <article class="metric-card metric-card--orange">
                    <span class="metric-card__top"><span>Jadwal Bulan Ini</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">calendar_month</span></span>
                    <span class="metric-card__value">{{ number_format($branchScheduleMetrics['this_month']) }}</span>
                    <span class="metric-card__detail">Dimulai pada bulan ini</span>
                </article>
                <article class="metric-card">
                    <span class="metric-card__top"><span>Peserta Terlibat</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">groups</span></span>
                    <span class="metric-card__value">{{ number_format($branchScheduleMetrics['participants']) }}</span>
                    <span class="metric-card__detail">Peserta unik pada jadwal cabang</span>
                </article>
            </section>

            <nav class="branch-tabs" aria-label="Bagian detail cabang">
                <a href="{{ route('branches.show', ['branch' => $contextBranch, 'tab' => 'overview']) }}">
                    <span class="material-symbols-outlined" aria-hidden="true">info</span>Ringkasan
                </a>
                <a href="{{ route('branches.show', ['branch' => $contextBranch, 'tab' => 'members']) }}">
                    <span class="material-symbols-outlined" aria-hidden="true">groups</span>Anggota
                </a>
                <a href="{{ route('branches.show', ['branch' => $contextBranch, 'tab' => 'divisions']) }}">
                    <span class="material-symbols-outlined" aria-hidden="true">schema</span>Divisi
                </a>
                <a href="{{ route('branches.show', ['branch' => $contextBranch, 'tab' => 'tasks']) }}">
                    <span class="material-symbols-outlined" aria-hidden="true">assignment</span>Tugas
                </a>
                <a href="{{ route('branches.schedule', $contextBranch) }}" aria-current="page">
                    <span class="material-symbols-outlined" aria-hidden="true">calendar_month</span>Jadwal
                </a>
                <a href="{{ route('branches.show', ['branch' => $contextBranch, 'tab' => 'activities']) }}">
                    <span class="material-symbols-outlined" aria-hidden="true">history</span>Aktivitas
                </a>
            </nav>
        @endif

        <section class="card schedule-toolbar" aria-label="Filter jadwal">
            <div class="schedule-toolbar__main-row">
                <div class="schedule-toolbar__quick-filters">
                    @if ($isSuperAdmin && ! $contextBranch)
                        <label class="schedule-filter schedule-filter--inline">
                            <span class="sr-only">Cabang</span>
                            <select class="field-control" id="schedule-branch-filter" aria-label="Filter cabang">
                                <option value="">Seluruh cabang</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected((string) $selectedBranchId === (string) $branch->id)>
                                        {{ $branch->name }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <label class="schedule-filter schedule-filter--inline">
                        <span class="sr-only">Jenis Jadwal</span>
                        <select class="field-control" id="schedule-event-type-filter" aria-label="Filter jenis jadwal">
                            <option value="">Semua jenis</option>
                            <option value="meeting">Rapat</option>
                            <option value="briefing">Pengarahan</option>
                            <option value="training">Pelatihan</option>
                            <option value="agenda">Agenda</option>
                            <option value="personal">Pribadi</option>
                            <option value="task_deadline">Tenggat Tugas</option>
                        </select>
                    </label>
                    <details class="schedule-more-filters" id="schedule-more-filters">
                        <summary aria-label="Buka filter lainnya">
                            <span>Filter lainnya</span>
                            <span class="schedule-more-filters__count" id="schedule-more-filter-count" hidden></span>
                            <span class="material-symbols-outlined" aria-hidden="true">expand_more</span>
                        </summary>
                        <div class="schedule-more-filters__panel">
                            <label class="schedule-filter">
                                <span>Cari kegiatan</span>
                                <input class="field-control" id="schedule-search-filter" type="search" maxlength="100" placeholder="Nama kegiatan">
                            </label>
                            <div class="schedule-filter">
                                <span>Peserta</span>
                                <div class="schedule-multi-select schedule-participant-filter" id="schedule-participant-filter">
                                    <div class="schedule-participant-filter__control">
                                        <span class="material-symbols-outlined schedule-multi-select__search-icon" aria-hidden="true">search</span>
                                        <input
                                            class="field-control"
                                            id="schedule-participant-filter-search"
                                            type="search"
                                            maxlength="100"
                                            autocomplete="off"
                                            placeholder="Cari nama atau nama pengguna"
                                            aria-label="Cari peserta atau nama pengguna"
                                            aria-controls="schedule-participant-filter-results"
                                            aria-autocomplete="list"
                                            aria-expanded="false"
                                            role="combobox"
                                        >
                                    </div>
                                    <div
                                        class="schedule-multi-select__panel schedule-participant-filter__panel"
                                        id="schedule-participant-filter-panel"
                                        hidden
                                    >
                                        <div
                                            class="schedule-participant-results"
                                            id="schedule-participant-filter-results"
                                            role="group"
                                            aria-label="Hasil pencarian peserta"
                                        ></div>
                                        <div
                                            class="schedule-participant-selected"
                                            id="schedule-participant-filter-selected"
                                            aria-live="polite"
                                        ></div>
                                    </div>
                                </div>
                            </div>
                            @if ($canFilterCreator)
                                <div class="schedule-filter">
                                    <span>Pembuat Jadwal</span>
                                    <details class="schedule-creator-select" id="schedule-creator-filter">
                                        <summary class="field-control schedule-multi-select__summary">
                                            <span class="schedule-multi-select__label" id="schedule-creator-filter-label">Semua pembuat</span>
                                            <span class="material-symbols-outlined schedule-multi-select__chevron" aria-hidden="true">expand_more</span>
                                        </summary>
                                        <div class="schedule-multi-select__panel">
                                            <label class="sr-only" for="schedule-creator-filter-search">Cari pembuat berdasarkan nama atau nama pengguna</label>
                                            <input
                                                class="field-control"
                                                id="schedule-creator-filter-search"
                                                type="search"
                                                maxlength="100"
                                                autocomplete="off"
                                                placeholder="Cari nama atau nama pengguna"
                                                aria-controls="schedule-creator-filter-results"
                                            >
                                            <div
                                                class="schedule-creator-results"
                                                id="schedule-creator-filter-results"
                                                role="group"
                                                aria-label="Hasil pencarian pembuat jadwal"
                                            ></div>
                                            <div
                                                class="schedule-creator-selected"
                                                id="schedule-creator-filter-selected"
                                                aria-live="polite"
                                            ></div>
                                        </div>
                                    </details>
                                </div>
                            @endif
                            <label class="schedule-filter">
                                <span>Status jadwal</span>
                                <select class="field-control" id="schedule-status-filter">
                                    <option value="active">Tidak dibatalkan</option>
                                    <option value="scheduled">Terjadwal</option>
                                    <option value="completed">Selesai</option>
                                    <option value="cancelled">Dibatalkan</option>
                                    <option value="all">Semua status</option>
                                </select>
                            </label>
                            <label class="schedule-filter">
                                <span>Sumber jadwal</span>
                                <select class="field-control" id="schedule-source-filter">
                                    <option value="">Semua sumber</option>
                                    <option value="manual">Sukarobot</option>
                                    <option value="task">Manajemen Tugas</option>
                                    <option value="google">Google Calendar</option>
                                </select>
                            </label>
                            <label class="schedule-filter">
                                <span>Tanggal mulai</span>
                                <input class="field-control" id="schedule-range-start" type="date">
                            </label>
                            <label class="schedule-filter">
                                <span>Tanggal akhir</span>
                                <input class="field-control" id="schedule-range-end" type="date">
                            </label>
                            <label class="schedule-filter">
                                <span>Status Sinkronisasi Google Calendar</span>
                                <select class="field-control" id="schedule-sync-filter">
                                    <option value="">Semua status</option>
                                    <option value="synced">Tersinkron</option>
                                    <option value="pending">Menunggu</option>
                                    <option value="failed">Gagal</option>
                                    <option value="not_connected">Belum Terhubung</option>
                                </select>
                            </label>
                            <div class="schedule-toolbar__filter-actions">
                                <button class="button button--outline-neutral reset-button" type="button" data-action="reset-filters">
                                    <span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>
                                    Atur Ulang Filter
                                </button>
                            </div>
                        </div>
                    </details>
                </div>
                @unless ($contextBranch)
                    <div class="schedule-toolbar__google">
                        <span class="schedule-connection__badge {{ $connection ? 'is-connected' : 'is-disconnected' }}">
                            <span class="schedule-connection__badge-dot" aria-hidden="true"></span>
                            Google Calendar · {{ $connection ? 'Terhubung' : 'Belum terhubung' }}
                        </span>
                        <details class="schedule-google-actions">
                            <summary aria-label="Aksi Google Calendar" title="Aksi Google Calendar">
                                <span class="material-symbols-outlined" aria-hidden="true">more_horiz</span>
                            </summary>
                            <div class="schedule-google-actions__panel">
                                @if ($connection)
                                    <p class="schedule-connection__details">
                                        <span>{{ $connection->email }}</span>
                                        <span>
                                            @if ($connection->last_synced_at)
                                                Sinkron terakhir {{ $connection->last_synced_at->locale('id')->diffForHumans() }}
                                            @else
                                                Belum pernah disinkronkan
                                            @endif
                                        </span>
                                    </p>
                                    @if ($connection->last_sync_error)
                                        <p class="schedule-connection__error" role="status">{{ $connection->last_sync_error }}</p>
                                    @endif
                                    <form method="POST" action="{{ route('schedule.google.sync') }}">
                                        @csrf
                                        <button class="button button--outline-neutral" type="submit">
                                            <span class="material-symbols-outlined" aria-hidden="true">sync</span>
                                            Sinkronkan
                                        </button>
                                    </form>
                                    <a class="button button--outline-neutral" href="{{ route('settings.index') }}" aria-label="Kelola Google Calendar di Pengaturan" title="Pengaturan Google Calendar">
                                        <span class="material-symbols-outlined" aria-hidden="true">settings</span>
                                        Pengaturan
                                    </a>
                                @else
                                    <p class="schedule-connection__details">Hubungkan kalender untuk melihat status sinkronisasi.</p>
                                    <a class="button button--orange google-calendar-connect-button" href="{{ route('schedule.google.connect') }}">
                                        <span class="material-symbols-outlined" aria-hidden="true">calendar_add_on</span>
                                        Hubungkan Google Calendar
                                    </a>
                                @endif
                            </div>
                        </details>
                    </div>
                @endunless
            </div>
            <div class="schedule-active-filters" id="schedule-active-filters" aria-live="polite" hidden>
                <strong>Filter aktif:</strong>
                <div id="schedule-active-filter-chips"></div>
            </div>
        </section>

        <section class="schedule-summary-grid" aria-label="Ringkasan aktivitas">
            <article class="schedule-summary-card">
                <span class="schedule-summary-card__label">Agenda Hari Ini</span>
                <strong id="schedule-today-count">—</strong>
            </article>
            <article class="schedule-summary-card schedule-summary-card--teal">
                <span class="schedule-summary-card__label">Jadwal Minggu Ini</span>
                <strong id="schedule-week-count">—</strong>
            </article>
            <article class="schedule-summary-card schedule-summary-card--orange">
                <span class="schedule-summary-card__label">Tenggat Hari Ini</span>
                <strong id="schedule-deadline-count">—</strong>
            </article>
        </section>

        <p class="schedule-alert" id="schedule-alert" role="alert" hidden></p>
        <section class="schedule-workspace" aria-label="Calendar Workspace">
            <div class="schedule-workspace__calendar-column">
                <section class="card schedule-calendar" aria-label="Kalender jadwal">
                    <header class="schedule-calendar__header" aria-label="Navigasi kalender">
                        <div class="schedule-period">
                            <button class="icon-button" type="button" data-action="previous-period" aria-label="Periode sebelumnya">
                                <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
                            </button>
                            <h2 id="schedule-period-title" aria-live="polite"></h2>
                            <button class="icon-button" type="button" data-action="next-period" aria-label="Periode berikutnya">
                                <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
                            </button>
                            <button class="button button--outline-neutral" type="button" data-action="today">Hari ini</button>
                        </div>
                        <div class="schedule-view-switch" role="group" aria-label="Tampilan kalender">
                            <button type="button" data-view="month" aria-pressed="true">Bulan</button>
                            <button type="button" data-view="week" aria-pressed="false">Minggu</button>
                            <button type="button" data-view="day" aria-pressed="false">Hari</button>
                            <button type="button" data-view="agenda" aria-pressed="false">Agenda</button>
                        </div>
                    </header>
                    <div class="schedule-empty-state" id="schedule-empty-state" hidden aria-live="polite">
                        <span class="material-symbols-outlined" aria-hidden="true">event_busy</span>
                        <div>
                            <strong id="schedule-empty-title"></strong>
                            <p id="schedule-empty-description"></p>
                            <button class="button button--outline-neutral reset-button" type="button" data-action="reset-filters" hidden>
                                <span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>
                                Atur Ulang Filter
                            </button>
                        </div>
                    </div>
                    <div class="schedule-calendar__weekdays" id="schedule-weekdays" aria-hidden="true"></div>
                    <div class="schedule-calendar__grid" id="schedule-calendar-grid" aria-live="polite"></div>
                    <div class="schedule-agenda" id="schedule-agenda" hidden></div>
                    <div class="schedule-loading" id="schedule-loading" hidden>Memuat jadwal...</div>
                    <div class="schedule-legend" aria-label="Legenda jenis jadwal">
                        <span><i class="schedule-legend__swatch schedule-event--meeting"></i>Rapat</span>
                        <span><i class="schedule-legend__swatch schedule-event--task"></i>Tenggat tugas</span>
                        <span><i class="schedule-legend__swatch schedule-event--agenda"></i>Agenda</span>
                        <span><i class="schedule-legend__swatch schedule-event--personal"></i>Pribadi</span>
                        <span><i class="schedule-legend__swatch schedule-event--briefing"></i>Pengarahan</span>
                        <span><i class="schedule-legend__swatch schedule-event--training"></i>Pelatihan</span>
                    </div>
                </section>
            </div>
            <aside class="card schedule-selected-agenda" aria-label="Agenda tanggal terpilih">
                <header class="schedule-selected-agenda__header">
                    <div>
                        <span class="schedule-selected-agenda__eyebrow" id="schedule-selected-weekday"></span>
                        <h2 id="schedule-selected-date"></h2>
                        <p id="schedule-selected-count" aria-live="polite"></p>
                    </div>
                </header>
                <div class="schedule-selected-agenda__items" id="schedule-selected-agenda-items" aria-live="polite"></div>
                <footer class="schedule-selected-agenda__footer">
                    <button class="button button--orange" type="button" data-action="add-selected-event">
                        <span class="material-symbols-outlined" aria-hidden="true">add</span>
                        Tambah Jadwal
                    </button>
                </footer>
            </aside>
        </section>

        <dialog class="dialog task-dialog task-detail-dialog schedule-dialog schedule-event-dialog" id="schedule-event-dialog" aria-labelledby="schedule-event-title">
            <div class="schedule-event-detail">
                <div class="schedule-event-detail__header">
                    <div class="schedule-event-detail__heading" id="schedule-event-detail-heading"></div>
                    <form method="dialog" class="schedule-dialog__close">
                        <button class="icon-button" type="submit" aria-label="Tutup detail jadwal" title="Tutup">
                            <span class="material-symbols-outlined" aria-hidden="true">close</span>
                        </button>
                    </form>
                </div>
            </div>
            <div id="schedule-event-detail-content"></div>
        </dialog>

        <dialog class="dialog task-confirm-dialog schedule-delete-confirm-dialog" id="schedule-delete-confirm-dialog" aria-labelledby="schedule-delete-confirm-title" aria-describedby="schedule-delete-confirm-message">
            <form method="dialog">
                <div class="dialog__header">
                    <div class="task-confirm-dialog__heading">
                        <span class="material-symbols-outlined task-confirm-dialog__icon" aria-hidden="true">warning</span>
                        <div>
                            <span class="dialog__eyebrow">PERINGATAN</span>
                            <h2 id="schedule-delete-confirm-title">Batalkan jadwal?</h2>
                        </div>
                    </div>
                </div>
                <p id="schedule-delete-confirm-message">Jadwal ini akan dibatalkan dan tidak lagi ditampilkan sebagai jadwal aktif.</p>
                <p class="schedule-delete-confirm__error" id="schedule-delete-confirm-error" role="alert" hidden></p>
                <div class="dialog__footer">
                    <button class="button button--outline-neutral" type="submit" value="cancel">Batal</button>
                    <button class="button button--danger" type="button" data-action="confirm-delete-event">Batalkan Jadwal</button>
                </div>
            </form>
        </dialog>

        <dialog class="schedule-dialog schedule-dialog--form" id="schedule-form-dialog" aria-labelledby="schedule-form-title">
            <div class="schedule-dialog__heading">
                <h2 id="schedule-form-title">Buat Jadwal</h2>
                <button class="icon-button" type="button" data-action="close-form" aria-label="Tutup formulir">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </button>
            </div>
            <form id="schedule-event-form">
                <input type="hidden" name="event_id">
                <div class="schedule-form__body">
                    <section class="schedule-form-section" aria-labelledby="schedule-form-information-title">
                        <h3 id="schedule-form-information-title">Informasi kegiatan</h3>
                        <div class="schedule-form-row">
                            <label class="schedule-form-field">
                                <span>Judul</span>
                                <input class="field-control" name="title" type="text" maxlength="255" placeholder="Contoh: Rapat koordinasi mingguan" required>
                            </label>
                            <label class="schedule-form-field">
                                <span>Jenis Jadwal</span>
                                <select class="field-control" name="event_type" required>
                                    <option value="meeting">Rapat</option>
                                    <option value="briefing">Pengarahan</option>
                                    <option value="training">Pelatihan</option>
                                    <option value="agenda">Agenda</option>
                                    <option value="personal">Pribadi</option>
                                </select>
                            </label>
                        </div>
                        <label class="schedule-form-field schedule-form-field--full">
                            <span>Deskripsi</span>
                            <textarea class="field-control" name="description" rows="3" maxlength="20000" placeholder="Tambahkan deskripsi atau agenda jadwal"></textarea>
                        </label>
                    </section>
                    <section class="schedule-form-section" aria-labelledby="schedule-form-datetime-title">
                        <h3 id="schedule-form-datetime-title">Tanggal dan waktu</h3>
                        <div class="schedule-form-row schedule-form-row--inline">
                            <label class="schedule-form-checkbox">
                                <input name="is_all_day" type="checkbox" value="1">
                                <span>Sepanjang hari</span>
                            </label>
                            <p class="schedule-form-timezone" id="schedule-form-timezone">Zona waktu {{ $timezone }}</p>
                        </div>
                        <input type="hidden" name="timezone" value="{{ $timezone }}">
                        <div class="schedule-form-row" data-time-fields>
                            <label class="schedule-form-field">
                                <span>Mulai</span>
                                <input class="field-control" id="schedule-starts-at" name="starts_at" type="datetime-local">
                            </label>
                            <label class="schedule-form-field">
                                <span>Selesai</span>
                                <input class="field-control" id="schedule-ends-at" name="ends_at" type="datetime-local">
                            </label>
                        </div>
                        <div class="schedule-form-row" data-date-fields hidden>
                            <label class="schedule-form-field">
                                <span>Tanggal mulai</span>
                                <input class="field-control" id="schedule-start-date" name="start_date" type="date">
                            </label>
                            <label class="schedule-form-field">
                                <span>Tanggal selesai</span>
                                <input class="field-control" id="schedule-end-date" name="end_date" type="date">
                            </label>
                        </div>
                    </section>
                    <section class="schedule-form-section" aria-labelledby="schedule-form-location-title">
                        <h3 id="schedule-form-location-title">Lokasi dan tautan rapat</h3>
                        <label class="schedule-form-field">
                            <span>Lokasi</span>
                            <input class="field-control" name="location" type="text" maxlength="255" placeholder="Contoh: Jl. A. Yani No. 283, Kota Sukabumi.">
                        </label>
                        <label class="schedule-form-field">
                            <span>Tautan rapat</span>
                            <input class="field-control" name="meeting_url" type="url" maxlength="2048" placeholder="https://">
                        </label>
                    </section>
                    <section class="schedule-form-section" aria-labelledby="schedule-form-branches-title">
                        <h3 id="schedule-form-branches-title">Cabang dan peserta</h3>
                        <div class="schedule-form-row schedule-form-row--participants">
                            @if ($isSuperAdmin && ! $contextBranch)
                                <fieldset class="schedule-form-field schedule-form-field--full schedule-branch-picker">
                                    <legend>Cabang</legend>
                                    <label class="schedule-form-checkbox schedule-branch-picker__all" for="schedule-branch-select-all">
                                        <input id="schedule-branch-select-all" name="is_all_branches" type="checkbox" value="1" aria-controls="schedule-branch-options">
                                        <span data-select-all-branches-label>Pilih semua</span>
                                    </label>
                                    <div class="schedule-branch-picker__options" id="schedule-branch-options">
                                        @foreach ($branches as $branch)
                                            <label class="schedule-form-checkbox">
                                                <input name="branch_ids[]" type="checkbox" value="{{ $branch->id }}">
                                                <span>{{ $branch->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <small>Pilih satu atau beberapa cabang, atau gunakan Pilih semua untuk memilih maupun membatalkan pilihan seluruh cabang.</small>
                                </fieldset>
                            @endif
                            <div class="schedule-form-field schedule-participant-field">
                                <label for="schedule-participant-search">Peserta (opsional)</label>
                                <div class="schedule-participant-picker">
                                    <input
                                        class="field-control"
                                        id="schedule-participant-search"
                                        type="search"
                                        maxlength="100"
                                        autocomplete="off"
                                        placeholder="Cari nama, nama pengguna, atau cabang"
                                        aria-controls="schedule-participant-results"
                                    >
                                    <div class="schedule-participant-results" id="schedule-participant-results">
                                        <div class="schedule-participant-results__header">
                                            <label class="schedule-participant-select-all" for="schedule-participant-select-all" title="Pilih semua peserta yang cocok, termasuk halaman berikutnya">
                                                <input id="schedule-participant-select-all" type="checkbox" aria-controls="schedule-participant-options" disabled>
                                                <span data-select-all-label>Pilih semua</span>
                                            </label>
                                        </div>
                                        <div class="schedule-participant-results__options" id="schedule-participant-options"></div>
                                    </div>
                                    <div class="schedule-participant-selected" id="schedule-participant-selected" aria-live="polite">
                                        <p class="schedule-participant-empty">Belum ada peserta lain dipilih.</p>
                                    </div>
                                </div>
                                <small>
                                    @if ($isSuperAdmin)
                                        Tanpa peserta lain, jadwal menjadi pribadi. Peserta dapat berasal dari cabang mana pun.
                                    @elseif (auth()->user()->isBranchAdmin())
                                        Tanpa peserta lain, jadwal menjadi pribadi. Admin cabang dapat mengundang peserta dari cabang lain.
                                    @else
                                        Tanpa peserta lain, jadwal menjadi pribadi. Peserta dibatasi sesuai akses cabang Anda; Super Admin dapat diundang.
                                    @endif
                                </small>
                            </div>
                        </div>
                    </section>
                    <section class="schedule-form-section" aria-labelledby="schedule-form-reminder-title">
                        <h3 id="schedule-form-reminder-title">Pengaturan pengingat</h3>
                        <div class="schedule-form-field">
                            <label for="schedule-reminder-minutes">Pengingat (menit sebelum acara)</label>
                            <input class="field-control" id="schedule-reminder-minutes" name="reminder_minutes" type="number" min="0" max="40320" placeholder="Contoh: 15">
                            <div class="schedule-reminder-presets" role="group" aria-label="Preset pengingat">
                                <button type="button" data-reminder-value="">Tanpa pengingat</button>
                                <button type="button" data-reminder-value="15">15 menit</button>
                                <button type="button" data-reminder-value="30">30 menit</button>
                                <button type="button" data-reminder-value="60">1 jam</button>
                                <button type="button" data-reminder-value="120">2 jam</button>
                            </div>
                        </div>
                        <label class="schedule-form-field" data-all-day-reminder-field hidden>
                            <span>Pengingat pada hari kegiatan</span>
                            <input class="field-control" name="reminder_at" type="time" value="09:00">
                            <small>Jadwal beberapa hari hanya mengirim pengingat pada hari pertama.</small>
                        </label>
                    </section>
                </div>
                <p class="schedule-form-error" id="schedule-form-error" role="alert" hidden></p>
                <div class="schedule-dialog__actions">
                    <button class="button button--outline-neutral" type="button" data-action="close-form">Batal</button>
                    <button class="button button--orange" type="submit">Simpan Jadwal</button>
                </div>
            </form>
        </dialog>
    </div>

    <script>
        (() => {
            const root = document.getElementById('schedule-app');
            if (!root) return;

            const calendar = root.querySelector('.schedule-calendar');
            const grid = document.getElementById('schedule-calendar-grid');
            const agenda = document.getElementById('schedule-agenda');
            const weekdays = document.getElementById('schedule-weekdays');
            const periodTitle = document.getElementById('schedule-period-title');
            const alertBox = document.getElementById('schedule-alert');
            const loading = document.getElementById('schedule-loading');
            const eventDialog = document.getElementById('schedule-event-dialog');
            const deleteConfirmDialog = document.getElementById('schedule-delete-confirm-dialog');
            const deleteConfirmMessage = document.getElementById('schedule-delete-confirm-message');
            const deleteConfirmError = document.getElementById('schedule-delete-confirm-error');
            const confirmDeleteButton = deleteConfirmDialog.querySelector('[data-action="confirm-delete-event"]');
            const formDialog = document.getElementById('schedule-form-dialog');
            const form = document.getElementById('schedule-event-form');
            const eventBranchOptions = Array.from(form.querySelectorAll('input[name="branch_ids[]"]'));
            const eventAllBranches = form.querySelector('input[name="is_all_branches"]');
            const participantSearch = document.getElementById('schedule-participant-search');
            const participantSelectAllCheckbox = document.getElementById('schedule-participant-select-all');
            const participantResultsElement = document.getElementById('schedule-participant-results');
            const participantOptionsElement = document.getElementById('schedule-participant-options');
            const participantSelectedElement = document.getElementById('schedule-participant-selected');
            const scheduleSuccess = document.getElementById('schedule-success');
            const scheduleWarning = document.getElementById('schedule-warning');
            const formTimezone = document.getElementById('schedule-form-timezone');
            const saveButton = form.querySelector('[type="submit"]');
            const reminderPresets = Array.from(form.querySelectorAll('[data-reminder-value]'));
            const eventTypeFilter = document.getElementById('schedule-event-type-filter');
            const searchFilter = document.getElementById('schedule-search-filter');
            const scheduleStatusFilter = document.getElementById('schedule-status-filter');
            const sourceFilter = document.getElementById('schedule-source-filter');
            const syncFilter = document.getElementById('schedule-sync-filter');
            const participantFilterContainer = document.getElementById('schedule-participant-filter');
            const participantFilterSearch = document.getElementById('schedule-participant-filter-search');
            const participantFilterPanel = document.getElementById('schedule-participant-filter-panel');
            const participantFilterResultsElement = document.getElementById('schedule-participant-filter-results');
            const participantFilterSelectedElement = document.getElementById('schedule-participant-filter-selected');
            const rangeStartFilter = document.getElementById('schedule-range-start');
            const rangeEndFilter = document.getElementById('schedule-range-end');
            const branchFilter = document.getElementById('schedule-branch-filter');
            const creatorFilterDetails = document.getElementById('schedule-creator-filter');
            const creatorFilterSearch = document.getElementById('schedule-creator-filter-search');
            const creatorFilterLabel = document.getElementById('schedule-creator-filter-label');
            const creatorFilterResultsElement = document.getElementById('schedule-creator-filter-results');
            const creatorFilterSelectedElement = document.getElementById('schedule-creator-filter-selected');
            const moreFilterCount = document.getElementById('schedule-more-filter-count');
            const activeFiltersElement = document.getElementById('schedule-active-filters');
            const selectedDateHeading = document.getElementById('schedule-selected-date');
            const selectedDateCount = document.getElementById('schedule-selected-count');
            const selectedAgendaItems = document.getElementById('schedule-selected-agenda-items');
            const todayCount = document.getElementById('schedule-today-count');
            const weekCount = document.getElementById('schedule-week-count');
            const deadlineCount = document.getElementById('schedule-deadline-count');

            const setParticipantFilterPanelOpen = (isOpen) => {
                participantFilterPanel.hidden = !isOpen;
                participantFilterSearch.setAttribute('aria-expanded', String(isOpen));
            };
            const activeFilterChipsElement = document.getElementById('schedule-active-filter-chips');
            const emptyState = document.getElementById('schedule-empty-state');
            const emptyStateTitle = document.getElementById('schedule-empty-title');
            const emptyStateDescription = document.getElementById('schedule-empty-description');
            const selectedWeekdayHeading = document.getElementById('schedule-selected-weekday');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
            const locale = 'id-ID';
            const calendarTimezone = root.dataset.timezone;
            const branchContextId = root.dataset.branchContextId;
            const tabSessionId = document.querySelector('meta[name="tab-session-id"]')?.content;
            const weekdayNames = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
            const expandedDayKeys = new Set();
            const contextualUrl = (path) => {
                const url = new URL(path, window.location.origin);
                if (tabSessionId) url.searchParams.set('tab_id', tabSessionId);
                if (branchContextId) url.searchParams.set('branch_context_id', branchContextId);
                return url;
            };
            let currentDate;
            let currentView = 'month';
            let selectedDateKey;
            let events = [];
            let selectedEvent = null;
            let selectedParticipants = new Map();
            let participantResults = [];
            let participantCurrentPage = 1;
            let participantLastPage = 1;
            let participantSearchTimer = null;
            let participantSearchController = null;
            let participantSearchLoading = false;
            let participantSelectAllLoading = false;
            let participantSearchError = null;
            let selectedFilterParticipants = new Map();
            let filterParticipantResults = [];
            let filterParticipantCurrentPage = 1;
            let filterParticipantLastPage = 1;
            let filterParticipantSearchTimer = null;
            let filterParticipantSearchController = null;
            let filterParticipantSearchLoading = false;
            let filterParticipantSearchError = null;
            let filterParticipantResultsLoaded = false;
            let selectedCreator = null;
            let creatorFilterResults = [];
            let creatorFilterCurrentPage = 1;
            let creatorFilterLastPage = 1;
            let creatorFilterSearchTimer = null;
            let creatorFilterSearchController = null;
            let creatorFilterSearchLoading = false;
            let creatorFilterSearchError = null;
            let creatorFilterResultsLoaded = false;
            let eventsController = null;
            let searchTimer = null;

            const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
            })[character]);
            const dateKey = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
            const dateFromKey = (key) => {
                const [year, month, day] = key.split('-').map(Number);
                return new Date(year, month - 1, day);
            };
            const shiftDate = (date, days) => {
                const shifted = new Date(date.getFullYear(), date.getMonth(), date.getDate());
                shifted.setDate(shifted.getDate() + days);
                return shifted;
            };
            const startOfWeek = (date) => shiftDate(date, -((date.getDay() + 6) % 7));
            const zonedParts = (value, timezone = calendarTimezone) => {
                const parts = new Intl.DateTimeFormat('en-CA', {
                    timeZone: timezone,
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hourCycle: 'h23',
                }).formatToParts(value instanceof Date ? value : new Date(value));
                return Object.fromEntries(parts.map((part) => [part.type, Number(part.value)]));
            };
            const zonedDateKey = (value, timezone = calendarTimezone) => {
                const parts = zonedParts(value, timezone);
                return `${parts.year}-${String(parts.month).padStart(2, '0')}-${String(parts.day).padStart(2, '0')}`;
            };
            const eventDateKey = (event) => {
                if (event.is_all_day) return event.start_date;
                return zonedDateKey(event.starts_at);
            };
            const formatDate = (date, options) => new Intl.DateTimeFormat(locale, options).format(date);
            const formatTime = (value) => new Intl.DateTimeFormat(locale, {
                hour: '2-digit',
                minute: '2-digit',
                hourCycle: 'h23',
                timeZone: calendarTimezone,
            }).format(new Date(value));
            const currentCalendarDate = () => dateFromKey(zonedDateKey(new Date()));
            const dateTimeLocalValue = (value, timezone) => {
                if (!value) return '';
                const parts = new Intl.DateTimeFormat('en-CA', {
                    timeZone: timezone || root.dataset.timezone,
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    hourCycle: 'h23',
                }).formatToParts(new Date(value));
                const values = Object.fromEntries(parts.map((part) => [part.type, part.value]));
                return `${values.year}-${values.month}-${values.day}T${values.hour}:${values.minute}`;
            };
            const sourceLabel = (source) => ({
                task: 'Manajemen Tugas',
                google: 'Google Calendar',
                manual: 'Sukarobot Task Management',
            })[source] || source;
            const eventTypeLabel = (eventType) => ({
                meeting: 'Rapat', briefing: 'Pengarahan', training: 'Pelatihan', agenda: 'Agenda', personal: 'Pribadi',
            })[eventType] || 'Agenda';
            const statusLabel = (status) => ({
                synced: 'Tersinkron', pending: 'Menunggu', failed: 'Gagal', not_connected: 'Belum terhubung',
            })[status] || status;
            const scheduleStatusLabel = (status) => ({
                scheduled: 'Terjadwal', completed: 'Selesai', cancelled: 'Dibatalkan',
            })[status] || status;
            const periodRange = () => {
                const first = new Date(currentDate.getFullYear(), currentDate.getMonth(), 1);
                const last = new Date(currentDate.getFullYear(), currentDate.getMonth() + 1, 0);
                if (currentView === 'day') return [currentDate, currentDate];
                if (currentView === 'week') {
                    const start = startOfWeek(currentDate);
                    const end = new Date(start);
                    end.setDate(end.getDate() + 6);
                    return [start, end];
                }
                if (currentView === 'month') {
                    const start = startOfWeek(first);
                    const lastDay = new Date(currentDate.getFullYear(), currentDate.getMonth() + 1, 0);
                    const end = shiftDate(startOfWeek(lastDay), 6);
                    return [start, end];
                }
                if (currentView === 'agenda') {
                    return [first, last];
                }
                return [first, last];
            };
            currentDate = currentCalendarDate();
            selectedDateKey = dateKey(currentDate);

            const eventDateSpan = (event) => {
                if (event.is_all_day) {
                    return { start: event.start_date, end: event.end_date };
                }

                const startParts = zonedParts(event.starts_at);
                const endParts = zonedParts(event.ends_at);
                const start = `${startParts.year}-${String(startParts.month).padStart(2, '0')}-${String(startParts.day).padStart(2, '0')}`;
                let end = `${endParts.year}-${String(endParts.month).padStart(2, '0')}-${String(endParts.day).padStart(2, '0')}`;
                if (end > start && endParts.hour === 0 && endParts.minute === 0 && endParts.second === 0) {
                    end = dateKey(shiftDate(dateFromKey(end), -1));
                }

                return { start, end };
            };
            const isMultiDayEvent = (event) => {
                const span = eventDateSpan(event);
                return span.start < span.end;
            };
            const dayOrdinal = (key) => {
                const [year, month, day] = key.split('-').map(Number);
                return Date.UTC(year, month - 1, day) / 86400000;
            };
            const layoutSpanningEvents = (items, rangeStart, rangeEnd) => {
                const segments = items
                    .map((event) => {
                        const span = eventDateSpan(event);
                        return {
                            event,
                            start: span.start < rangeStart ? rangeStart : span.start,
                            end: span.end > rangeEnd ? rangeEnd : span.end,
                            continuesBefore: span.start < rangeStart,
                            continuesAfter: span.end > rangeEnd,
                        };
                    })
                    .filter((segment) => segment.start <= segment.end)
                    .sort((first, second) =>
                        first.start.localeCompare(second.start)
                        || second.end.localeCompare(first.end)
                        || String(first.event.id).localeCompare(String(second.event.id)));
                const laneEnds = [];

                segments.forEach((segment) => {
                    let lane = laneEnds.findIndex((end) => end < segment.start);
                    if (lane === -1) {
                        lane = laneEnds.length;
                    }
                    laneEnds[lane] = segment.end;
                    segment.lane = lane;
                    segment.startColumn = dayOrdinal(segment.start) - dayOrdinal(rangeStart);
                    segment.endColumn = dayOrdinal(segment.end) - dayOrdinal(rangeStart) + 1;
                });

                return { segments, laneCount: laneEnds.length };
            };
            const eventAgendaTime = (event) => {
                const span = eventDateSpan(event);
                if (event.is_all_day) {
                    if (span.start === span.end) return 'Sepanjang hari';

                    const startDate = formatDate(dateFromKey(span.start), { day: 'numeric', month: 'short', year: 'numeric' });
                    const endDate = formatDate(dateFromKey(span.end), { day: 'numeric', month: 'short', year: 'numeric' });
                    return `Sepanjang hari · ${startDate} – ${endDate}`;
                }

                const startKey = zonedDateKey(event.starts_at);
                const endKey = zonedDateKey(event.ends_at);
                const startTime = formatTime(event.starts_at);
                const endTime = formatTime(event.ends_at);
                if (startKey === endKey) return `${startTime} – ${endTime}`;

                const startDate = formatDate(dateFromKey(startKey), { day: 'numeric', month: 'short', year: 'numeric' });
                const endDate = formatDate(dateFromKey(endKey), { day: 'numeric', month: 'short', year: 'numeric' });
                return `${startDate} ${startTime} – ${endDate} ${endTime}`;
            };
            const eventOccursOnDate = (event, key) => {
                const span = eventDateSpan(event);
                return span.start <= key && span.end >= key;
            };
            const eventTime = (event) => {
                return eventAgendaTime(event);
            };
            const eventSortValue = (event) => event.is_all_day
                ? `${event.start_date}T00:00:00`
                : event.starts_at;
            const sortEvents = (items) => [...items].sort((first, second) =>
                eventSortValue(first).localeCompare(eventSortValue(second)) || String(first.title).localeCompare(String(second.title)));
            const eventCategoryLabel = (event) => event.source === 'task'
                ? 'Tenggat Tugas'
                : eventTypeLabel(event.event_type);
            const eventColorClass = (event) => {
                if (event.source === 'task') {
                    return 'schedule-event--task';
                }

                const eventType = ['meeting', 'briefing', 'training', 'agenda', 'personal'].includes(event.event_type)
                    ? event.event_type
                    : 'agenda';

                return `schedule-event--${eventType}`;
            };
            const eventParticipantsLabel = (event) => {
                const names = (event.participants || []).map((participant) => participant.name).filter(Boolean);
                if (names.length === 0) return '';
                return names.length > 2
                    ? `${names.slice(0, 2).join(', ')} +${names.length - 2}`
                    : names.join(', ');
            };
            const safeWebUrl = (value) => {
                try {
                    const url = new URL(value);

                    return ['http:', 'https:'].includes(url.protocol) ? url.href : null;
                } catch {
                    return null;
                }
            };
            const updateSummary = (weekEvents) => {
                const activeEvents = weekEvents.filter((event) => event.status !== 'cancelled');
                const todayKey = dateKey(currentCalendarDate());
                const todayEvents = activeEvents.filter((event) => eventOccursOnDate(event, todayKey));
                const todaysDeadlines = todayEvents.filter((event) => event.source === 'task');

                todayCount.textContent = String(todayEvents.length);
                weekCount.textContent = String(activeEvents.length);
                deadlineCount.textContent = String(new Set(todaysDeadlines.map((event) => event.task_assignee_id || event.id)).size);
            };

            const renderSelectedAgenda = () => {
                const date = dateFromKey(selectedDateKey);
                const fullDate = formatDate(date, {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                });
                const dayEvents = sortEvents(events.filter((event) => eventOccursOnDate(event, selectedDateKey)));
                selectedWeekdayHeading.textContent = formatDate(date, { weekday: 'long' });
                selectedDateHeading.textContent = formatDate(date, { day: 'numeric', month: 'long', year: 'numeric' });
                selectedDateCount.textContent = `${dayEvents.length} kegiatan`;

                if (dayEvents.length === 0) {
                    selectedAgendaItems.innerHTML = `
                        <div class="schedule-selected-agenda__empty">
                            <span class="material-symbols-outlined" aria-hidden="true">event_available</span>
                            <strong>Belum ada kegiatan</strong>
                            <p>Belum ada agenda untuk tanggal ini.</p>
                        </div>`;

                    return;
                }

                selectedAgendaItems.innerHTML = dayEvents.map((event) => {
                    const details = [
                        event.branch,
                        eventParticipantsLabel(event),
                    ].filter(Boolean).join(' · ');

                    return `
                        <article class="schedule-selected-agenda__item ${eventColorClass(event)} ${event.status === 'cancelled' ? 'is-cancelled' : ''} ${event.status === 'completed' ? 'is-completed' : ''}">
                            <button type="button" class="schedule-selected-agenda__event" data-event-id="${escapeHtml(event.id)}">
                                <span class="schedule-selected-agenda__time">${escapeHtml(eventTime(event))}</span>
                                <strong>${escapeHtml(event.title)}</strong>
                                <span class="schedule-selected-agenda__meta">
                                    <span>${escapeHtml(eventCategoryLabel(event))}</span>
                                    <span class="schedule-selected-agenda__status">${escapeHtml(scheduleStatusLabel(event.status))}</span>
                                </span>
                                ${details ? `<span class="schedule-selected-agenda__details">${escapeHtml(details)}</span>` : ''}
                                <span class="schedule-selected-agenda__source">${escapeHtml(sourceLabel(event.source))}</span>
                            </button>
                        </article>`;
                }).join('');
            };

            const eventSegmentForDate = (event, key) => {
                if (event.is_all_day || !eventOccursOnDate(event, key)) return null;
                const span = eventDateSpan(event);
                const startParts = zonedParts(event.starts_at);
                const endParts = zonedParts(event.ends_at);
                const start = span.start === key ? startParts.hour * 60 + startParts.minute : 0;
                const endsAtMidnightNextDay = zonedDateKey(event.ends_at) > key
                    && endParts.hour === 0
                    && endParts.minute === 0
                    && endParts.second === 0;
                const end = span.end === key
                    ? endsAtMidnightNextDay ? 1440 : endParts.hour * 60 + endParts.minute
                    : 1440;
                if (end <= start) return null;
                return { start, end };
            };

            const layoutOverlappingEvents = (items, dateKey) => {
                const ordered = items
                    .map((event) => ({ event, ...eventSegmentForDate(event, dateKey) }))
                    .filter((item) => Number.isFinite(item.start) && Number.isFinite(item.end))
                    .sort((first, second) => first.start - second.start || second.end - first.end);
                const laidOut = [];
                let cluster = [];
                let clusterEnd = -1;

                const finishCluster = () => {
                    if (cluster.length === 0) return;
                    const laneEnds = [];
                    cluster.forEach((item) => {
                        let lane = laneEnds.findIndex((end) => end <= item.start);
                        if (lane === -1) {
                            lane = laneEnds.length;
                            laneEnds.push(item.end);
                        } else {
                            laneEnds[lane] = item.end;
                        }
                        item.lane = lane;
                    });
                    cluster.forEach((item) => {
                        laidOut.push({ ...item, lanes: laneEnds.length });
                    });
                    cluster = [];
                    clusterEnd = -1;
                };

                ordered.forEach((item) => {
                    if (cluster.length > 0 && item.start >= clusterEnd) finishCluster();
                    cluster.push(item);
                    clusterEnd = Math.max(clusterEnd, item.end);
                });
                finishCluster();

                return laidOut;
            };

            const expandedEventsMarkup = (dayEvents, key, kind, visibleLimit, renderEvent = (event) => renderEventButton(event, true, key)) => {
                const expansionKey = `${kind}:${key}`;
                const expanded = expandedDayKeys.has(expansionKey);
                const visibleEvents = expanded ? dayEvents : dayEvents.slice(0, visibleLimit);
                return `${visibleEvents.map(renderEvent).join('')}
                    ${dayEvents.length > visibleLimit ? `<button class="schedule-calendar__more" type="button" data-action="toggle-day-overflow" data-day-key="${key}" data-overflow-kind="${kind}" aria-expanded="${String(expanded)}">${expanded ? 'Tutup daftar' : `+${dayEvents.length - visibleLimit} lainnya`}</button>` : ''}`;
            };

            const renderAgenda = () => {
                const grouped = new Map();
                const [periodStart, periodEnd] = periodRange();
                const periodStartKey = dateKey(periodStart);
                const periodEndKey = dateKey(periodEnd);
                sortEvents(events).forEach((event) => {
                    const span = eventDateSpan(event);
                    if (span.end < periodStartKey || span.start > periodEndKey) return;
                    const key = span.start < periodStartKey ? periodStartKey : span.start;
                    if (!grouped.has(key)) grouped.set(key, []);
                    grouped.get(key).push(event);
                });

                agenda.innerHTML = Array.from(grouped.entries()).map(([key, dayEvents]) => {
                    const date = dateFromKey(key);
                    const fullDateLabel = formatDate(date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
                    const monthLabel = formatDate(date, { month: 'short' }).replace(/\./g, '').toUpperCase();
                    const weekdayLabel = formatDate(date, { weekday: 'long' });

                    return `
                        <section class="schedule-agenda__group" aria-labelledby="schedule-agenda-date-${key}">
                            <h3 id="schedule-agenda-date-${key}" class="schedule-agenda__date ${key === zonedDateKey(new Date()) ? 'is-today' : ''}" aria-label="${escapeHtml(fullDateLabel)}">
                                <button type="button" data-action="select-date" data-date="${key}" aria-pressed="${String(key === selectedDateKey)}">
                                    <span class="schedule-agenda__month">${escapeHtml(monthLabel)}</span>
                                    <strong>${escapeHtml(String(date.getDate()))}</strong>
                                    <span class="schedule-agenda__weekday">${escapeHtml(weekdayLabel)}</span>
                                </button>
                            </h3>
                            <div class="schedule-agenda__items">
                                ${dayEvents.map((event) => {
                                    const statusVariant = ({
                                        scheduled: 'scheduled',
                                        completed: 'completed',
                                        cancelled: 'cancelled',
                                    })[event.status] || 'neutral';
                                    const statusIcon = ({
                                        scheduled: 'event_available',
                                        completed: 'check_circle',
                                        cancelled: 'event_busy',
                                    })[event.status] || 'event';
                                    const participantCount = (event.participants || []).length;
                                    const branch = event.branch || (event.branches || []).join(', ');

                                    return `
                                        <article class="schedule-agenda__item schedule-agenda__item--${escapeHtml(event.source)}">
                                            <button class="schedule-agenda__event-button ${eventColorClass(event)} ${event.status === 'cancelled' ? 'is-cancelled' : ''} ${event.status === 'completed' ? 'is-completed' : ''}" type="button" data-event-id="${escapeHtml(event.id)}" data-event-date="${key}">
                                                <span class="schedule-agenda__time">${escapeHtml(eventAgendaTime(event))}</span>
                                                <strong>${escapeHtml(event.title)}</strong>
                                                <span class="schedule-agenda__meta">
                                                    <span class="schedule-agenda__event-type">${escapeHtml(eventCategoryLabel(event))}</span>
                                                    ${branch ? `<span>${escapeHtml(branch)}</span>` : ''}
                                                    ${participantCount ? `<span>${participantCount} peserta</span>` : ''}
                                                    <span class="schedule-agenda__status schedule-agenda__status--${statusVariant}">
                                                        <span class="material-symbols-outlined" aria-hidden="true">${statusIcon}</span>
                                                        ${escapeHtml(scheduleStatusLabel(event.status))}
                                                    </span>
                                                    <span class="schedule-agenda__source">${escapeHtml(sourceLabel(event.source))}</span>
                                                </span>
                                            </button>
                                        </article>`;
                                }).join('')}
                            </div>
                        </section>`;
                }).join('');
            };

            const renderTimeView = (days) => {
                const isWeek = currentView === 'week';
                const headerLabel = (day) => `
                    <button type="button" class="schedule-calendar__time-day ${dateKey(day) === zonedDateKey(new Date()) ? 'is-today' : ''} ${dateKey(day) === selectedDateKey ? 'is-selected' : ''}"
                        data-action="select-date" data-date="${dateKey(day)}" aria-pressed="${String(dateKey(day) === selectedDateKey)}">
                        <small>${escapeHtml(formatDate(day, { weekday: 'short' }))}</small>
                        <strong>${day.getDate()}</strong>
                    </button>`;
                weekdays.className = `schedule-calendar__weekdays schedule-calendar__weekdays--time ${isWeek ? '' : 'schedule-calendar__weekdays--day'}`;
                weekdays.innerHTML = `<span class="schedule-calendar__time-zone">${escapeHtml(calendarTimezone)}</span>${days.map(headerLabel).join('')}`;

                const weekStartKey = dateKey(days[0]);
                const weekEndKey = dateKey(days[days.length - 1]);
                const multiDayLayout = isWeek
                    ? layoutSpanningEvents(events.filter(isMultiDayEvent), weekStartKey, weekEndKey)
                    : { segments: [], laneCount: 0 };
                const allDayContent = days.map((day, index) => {
                    const key = dateKey(day);
                    const dayEvents = sortEvents(events.filter((event) =>
                        event.is_all_day && !isMultiDayEvent(event) && eventOccursOnDate(event, key)));
                    return `<div class="schedule-all-day__cell" style="grid-column:${index + 2};grid-row:1">${dayEvents.length
                        ? expandedEventsMarkup(dayEvents, key, 'all-day', 2)
                        : '<span class="schedule-all-day__empty">—</span>'}</div>`;
                }).join('');
                const multiDayBars = multiDayLayout.segments.map((segment) => {
                    const { event, start, end, continuesBefore, continuesAfter } = segment;
                    const label = event.is_all_day
                        ? (continuesBefore ? '' : '<span class="schedule-week-span__all-day">Sepanjang hari</span>')
                        : (continuesBefore ? '' : `<span class="schedule-week-span__time">${escapeHtml(formatTime(event.starts_at))}</span>`);

                    return `<button
                        class="schedule-week-span ${eventColorClass(event)} ${event.status === 'cancelled' ? 'is-cancelled' : ''} ${event.status === 'completed' ? 'is-completed' : ''}"
                        type="button"
                        data-event-id="${escapeHtml(event.id)}"
                        data-event-date="${escapeHtml(start)}"
                        aria-label="${escapeHtml(`${event.title} · ${eventAgendaTime(event)} · ${scheduleStatusLabel(event.status)}`)}"
                        title="${escapeHtml(`${event.title} · ${eventAgendaTime(event)} · ${scheduleStatusLabel(event.status)}`)}"
                        style="grid-column:${segment.startColumn + 2}/${segment.endColumn + 2};grid-row:${segment.lane + 2}"
                    >
                        ${continuesBefore ? '<span class="schedule-week-span__continuation" aria-hidden="true">←</span>' : ''}
                        ${label}
                        <strong>${escapeHtml(event.title)}</strong>
                        ${continuesAfter ? '<span class="schedule-week-span__continuation" aria-hidden="true">→</span>' : ''}
                    </button>`;
                }).join('');
                const hourLabels = Array.from({ length: 24 }, (_, hour) => `
                    <span class="schedule-time-label">${String(hour).padStart(2, '0')}:00</span>`).join('');
                const timeColumns = days.map((day) => {
                    const key = dateKey(day);
                    const timedEvents = sortEvents(events.filter((event) =>
                        !event.is_all_day && !isMultiDayEvent(event) && eventOccursOnDate(event, key)));
                    const positioned = layoutOverlappingEvents(timedEvents, key);
                    const timeSlots = Array.from({ length: 24 }, (_, hour) => {
                        const timeLabel = `${String(hour).padStart(2, '0')}:00`;

                        return `<button
                            class="schedule-time-slot"
                            type="button"
                            data-action="create-at-time"
                            data-date="${key}"
                            data-minute="${hour * 60}"
                            style="top:${hour * 56}px"
                            aria-label="Buat jadwal pada ${escapeHtml(formatDate(day, { weekday: 'long', day: 'numeric', month: 'long' }))} pukul ${timeLabel}"
                        ></button>`;
                    }).join('');
                    const eventMarkup = positioned.map(({ event, start, end, lane, lanes }) => {
                        const duration = end - start;
                        const top = start / 60 * 56;
                        const height = Math.max(duration / 60 * 56, 28);
                        const left = `calc(${lane / lanes * 100}% + 2px)`;
                        const width = `calc(${100 / lanes}% - 4px)`;
                        const startLabel = start === 0 && eventDateSpan(event).start < key ? '00:00' : `${String(Math.floor(start / 60)).padStart(2, '0')}:${String(start % 60).padStart(2, '0')}`;
                        const endLabel = end === 1440 && eventDateSpan(event).end > key ? '24:00' : `${String(Math.floor(end / 60)).padStart(2, '0')}:${String(end % 60).padStart(2, '0')}`;
                        return `<button
                            class="schedule-time-event schedule-time-event--${escapeHtml(event.source)} ${eventColorClass(event)} ${event.status === 'cancelled' ? 'is-cancelled' : ''} ${event.status === 'completed' ? 'is-completed' : ''}"
                            type="button"
                            data-event-id="${escapeHtml(event.id)}"
                            data-event-date="${key}"
                            title="${escapeHtml(`${event.title} · ${startLabel} – ${endLabel} · ${scheduleStatusLabel(event.status)}`)}"
                            style="top:${top}px;height:${height}px;left:${left};width:${width}"
                        >
                            <strong>${escapeHtml(event.title)}</strong>
                            <span>${startLabel} – ${endLabel}</span>
                        </button>`;
                    }).join('');
                    const now = new Date();
                    const nowParts = zonedParts(now);
                    const nowMinutes = nowParts.hour * 60 + nowParts.minute;
                    const nowMarkup = key === zonedDateKey(now)
                        ? `<span class="schedule-time-now" style="top:${nowMinutes / 60 * 56}px" aria-hidden="true"></span>`
                        : '';

                    return `<div class="schedule-time-column" data-date="${key}">
                        <div class="schedule-time-column__events">${timeSlots}${nowMarkup}${eventMarkup}</div>
                    </div>`;
                }).join('');

                calendar.classList.remove('schedule-calendar--month', 'schedule-calendar--agenda', 'schedule-calendar--day-planner');
                calendar.classList.add('schedule-calendar--time-view');
                grid.className = `schedule-calendar__grid schedule-calendar__grid--time ${isWeek ? 'schedule-calendar__grid--week' : 'schedule-calendar__grid--day'}`;
                grid.innerHTML = `
                    <div class="schedule-time-view ${isWeek ? 'schedule-time-view--week' : 'schedule-time-view--day'}">
                        <div class="schedule-all-day">
                            <strong class="schedule-all-day__label" style="grid-column:1;grid-row:1">Sepanjang hari</strong>
                            ${allDayContent}
                            ${multiDayBars}
                        </div>
                        <div class="schedule-time-scroll">
                            <div class="schedule-time-grid">
                                <div class="schedule-time-labels">${hourLabels}</div>
                                ${timeColumns}
                            </div>
                        </div>
                    </div>`;
                const timeScroll = grid.querySelector('.schedule-time-scroll');
                const focusHour = selectedDateKey === dateKey(currentCalendarDate())
                    ? Math.max(0, zonedParts(new Date()).hour - 2)
                    : 7;
                timeScroll.scrollTop = focusHour * 56;
            };

            const renderDayPlanner = () => {
                const date = dateFromKey(selectedDateKey);
                const dayEvents = sortEvents(events.filter((event) => eventOccursOnDate(event, selectedDateKey)));
                const fullDateLabel = formatDate(date, {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                });
                const eventRows = dayEvents.map((event) => {
                    const participants = eventParticipantsLabel(event);
                    const metadata = [
                        `<span class="schedule-day-planner__status">${escapeHtml(scheduleStatusLabel(event.status))}</span>`,
                        participants ? `<span><span class="material-symbols-outlined" aria-hidden="true">group</span>${escapeHtml(participants)}</span>` : '',
                        event.branch ? `<span><span class="material-symbols-outlined" aria-hidden="true">location_on</span>${escapeHtml(event.branch)}</span>` : '',
                        `<span><span class="material-symbols-outlined" aria-hidden="true">sync</span>${escapeHtml(sourceLabel(event.source))}</span>`,
                    ].filter(Boolean).join('');

                    return `<article class="schedule-day-planner__row ${eventColorClass(event)} ${event.status === 'cancelled' ? 'is-cancelled' : ''} ${event.status === 'completed' ? 'is-completed' : ''}">
                        <div class="schedule-day-planner__time">
                            ${event.is_all_day
                                ? '<span>Sepanjang hari</span>'
                                : `<time datetime="${escapeHtml(event.starts_at)}">${escapeHtml(formatTime(event.starts_at))}</time><span aria-hidden="true">–</span><time datetime="${escapeHtml(event.ends_at)}">${escapeHtml(formatTime(event.ends_at))}</time>`}
                        </div>
                        <button class="schedule-day-planner__event" type="button" data-event-id="${escapeHtml(event.id)}" data-event-date="${selectedDateKey}">
                            <span class="schedule-day-planner__heading">
                                <strong>${escapeHtml(event.title)}</strong>
                                <span>${escapeHtml(eventCategoryLabel(event))}</span>
                            </span>
                            <span class="schedule-day-planner__meta">${metadata}</span>
                        </button>
                    </article>`;
                }).join('');

                calendar.classList.remove('schedule-calendar--month', 'schedule-calendar--agenda', 'schedule-calendar--time-view');
                calendar.classList.add('schedule-calendar--day-planner');
                grid.className = 'schedule-calendar__grid schedule-calendar__grid--day-planner';
                grid.innerHTML = `<section class="schedule-day-planner" aria-labelledby="schedule-day-planner-title">
                    <header class="schedule-day-planner__header">
                        <div>
                            <span class="schedule-day-planner__eyebrow">Agenda harian</span>
                            <h3 id="schedule-day-planner-title">${escapeHtml(fullDateLabel)}</h3>
                            <p>${dayEvents.length} kegiatan</p>
                        </div>
                        <button class="button button--orange" type="button" data-action="add-selected-event">
                            <span class="material-symbols-outlined" aria-hidden="true">add</span>
                            Tambah Jadwal
                        </button>
                    </header>
                    ${dayEvents.length
                        ? `<div class="schedule-day-planner__timeline">${eventRows}</div>`
                        : `<div class="schedule-day-planner__empty" role="status">
                            <span class="material-symbols-outlined" aria-hidden="true">event_available</span>
                            <strong>Belum ada kegiatan</strong>
                            <p>Jadwal untuk tanggal ini akan muncul di sini.</p>
                        </div>`}
                </section>`;
            };

            const showError = (message) => {
                alertBox.textContent = message;
                alertBox.hidden = !message;
            };

            const copyMeetingLink = async (button) => {
                try {
                    await navigator.clipboard.writeText(button.dataset.meetingUrl);
                    button.classList.remove('is-error');
                    button.classList.add('is-copied');
                    button.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">check</span><span>Tersalin</span>';
                    button.setAttribute('aria-label', 'Tautan rapat tersalin');
                    button.title = 'Tersalin';
                } catch (error) {
                    console.error('Link meeting tidak dapat disalin.', error);
                    button.classList.remove('is-copied');
                    button.classList.add('is-error');
                    button.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">error</span><span>Gagal menyalin</span>';
                    button.setAttribute('aria-label', 'Gagal menyalin tautan rapat. Coba lagi.');
                    button.title = 'Gagal menyalin. Coba lagi.';
                }
            };

            const activeFilterDescriptors = () => {
                const activeFilters = [];
                if (eventTypeFilter.value) {
                    activeFilters.push({
                        key: 'event_type',
                        label: `Jenis: ${eventTypeFilter.selectedOptions[0].textContent.trim()}`,
                    });
                }
                if (searchFilter.value.trim()) {
                    activeFilters.push({ key: 'q', label: `Cari: ${searchFilter.value.trim()}` });
                }
                if (scheduleStatusFilter.value !== 'active') {
                    activeFilters.push({
                        key: 'schedule_status',
                        label: `Status: ${scheduleStatusFilter.selectedOptions[0].textContent.trim()}`,
                    });
                }
                if (sourceFilter.value) {
                    activeFilters.push({
                        key: 'source',
                        label: `Sumber: ${sourceFilter.selectedOptions[0].textContent.trim()}`,
                    });
                }
                if (selectedFilterParticipants.size > 0) {
                    activeFilters.push({
                        key: 'participants',
                        label: `${selectedFilterParticipants.size} peserta`,
                    });
                }
                if (rangeStartFilter.value) {
                    activeFilters.push({ key: 'range_start', label: `Mulai: ${rangeStartFilter.value}` });
                }
                if (rangeEndFilter.value) {
                    activeFilters.push({ key: 'range_end', label: `Selesai: ${rangeEndFilter.value}` });
                }
                if (selectedCreator) {
                    activeFilters.push({ key: 'creator', label: `Pembuat: ${selectedCreator.name}` });
                }
                if (syncFilter.value) {
                    activeFilters.push({
                        key: 'sync_status',
                        label: `Sinkronisasi: ${syncFilter.selectedOptions[0].textContent.trim()}`,
                    });
                }
                if (branchFilter?.value) {
                    activeFilters.push({
                        key: 'branch_id',
                        label: `Cabang: ${branchFilter.selectedOptions[0].textContent.trim()}`,
                    });
                }

                return activeFilters;
            };

            const updateFilterIndicators = () => {
                const activeFilters = activeFilterDescriptors();
                activeFilterChipsElement.innerHTML = activeFilters.map((filter) => `
                    <span class="schedule-active-filter">
                        <span>${escapeHtml(filter.label)}</span>
                        <button type="button" data-clear-filter="${filter.key}" aria-label="Hapus filter ${escapeHtml(filter.label)}">
                            <span class="material-symbols-outlined" aria-hidden="true">close</span>
                        </button>
                    </span>`).join('');
                activeFiltersElement.hidden = activeFilters.length === 0;
                if (creatorFilterLabel) {
                    creatorFilterLabel.textContent = selectedCreator?.name || 'Semua pembuat';
                }

                const moreCount = [
                    Boolean(searchFilter.value.trim()),
                    selectedFilterParticipants.size > 0,
                    scheduleStatusFilter.value !== 'active',
                    sourceFilter.value !== '',
                    Boolean(rangeStartFilter.value),
                    Boolean(rangeEndFilter.value),
                    selectedCreator !== null,
                    syncFilter.value !== '',
                    Boolean(branchFilter?.value),
                ].filter(Boolean).length;
                moreFilterCount.textContent = `(${moreCount})`;
                moreFilterCount.hidden = moreCount === 0;

                return activeFilters.length > 0;
            };

            const renderFilterParticipantSelected = () => {
                if (selectedFilterParticipants.size === 0) {
                    participantFilterSelectedElement.innerHTML = '<p class="schedule-participant-empty">Belum ada peserta dipilih.</p>';
                    return;
                }

                participantFilterSelectedElement.innerHTML = `
                    <div class="schedule-filter-selected-heading">
                        <strong>Peserta terpilih (${selectedFilterParticipants.size})</strong>
                        <button type="button" data-clear-filter-participants>Hapus semua</button>
                    </div>
                    <ul>${Array.from(selectedFilterParticipants.values()).map((participant) => `
                        <li>
                            <span title="${escapeHtml(participantDetails(participant))}">${escapeHtml(participant.name)}</span>
                            <button class="schedule-participant-remove" type="button" data-remove-filter-participant="${escapeHtml(participant.id)}" aria-label="Hapus ${escapeHtml(participant.name)} dari filter peserta">
                                <span class="material-symbols-outlined" aria-hidden="true">close</span>
                            </button>
                        </li>`).join('')}
                    </ul>`;
            };

            const renderFilterParticipantResults = () => {
                if (filterParticipantSearchError && !filterParticipantSearchLoading) {
                    participantFilterResultsElement.innerHTML = `<p class="schedule-participant-error" role="alert">${escapeHtml(filterParticipantSearchError)}</p>`;
                    return;
                }
                if (filterParticipantSearchLoading && filterParticipantResults.length === 0) {
                    participantFilterResultsElement.innerHTML = '<p class="schedule-participant-feedback" role="status">Memuat peserta...</p>';
                    return;
                }
                if (!filterParticipantResultsLoaded && !filterParticipantSearchLoading) {
                    participantFilterResultsElement.innerHTML = '<p class="schedule-participant-empty">Cari peserta berdasarkan nama atau nama pengguna.</p>';
                    return;
                }
                if (filterParticipantResults.length === 0 && !filterParticipantSearchLoading) {
                    participantFilterResultsElement.innerHTML = '<p class="schedule-participant-empty">Tidak ada peserta yang cocok.</p>';
                    return;
                }

                participantFilterResultsElement.innerHTML = `
                    ${filterParticipantResults.map((participant) => `
                        <label class="schedule-participant-option">
                            <input
                                type="checkbox"
                                value="${escapeHtml(participant.id)}"
                                data-filter-participant-option
                                aria-label="Pilih ${escapeHtml(participant.name)}"
                                ${selectedFilterParticipants.has(String(participant.id)) ? 'checked' : ''}
                            >
                            <span>
                                <strong>${escapeHtml(participant.name)}</strong>
                                <small>${escapeHtml(participantDetails(participant))}</small>
                            </span>
                        </label>`).join('')}
                    ${filterParticipantSearchLoading ? '<p class="schedule-participant-feedback" role="status">Memuat peserta...</p>' : ''}
                    ${filterParticipantCurrentPage < filterParticipantLastPage ? '<button class="schedule-participant-more" type="button" data-load-more-filter-participants>Hasil berikutnya</button>' : ''}`;
            };

            const loadFilterParticipants = async (page = 1, append = false) => {
                filterParticipantSearchController?.abort();
                const controller = new AbortController();
                filterParticipantSearchController = controller;
                filterParticipantSearchLoading = true;
                filterParticipantSearchError = null;
                renderFilterParticipantResults();

                const url = contextualUrl(root.dataset.participantsUrl);
                const searchTerm = participantFilterSearch.value.trim();
                if (searchTerm) url.searchParams.set('q', searchTerm);
                url.searchParams.set('page', String(page));
                url.searchParams.set('include_current', '1');

                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    });
                    if (!response.ok) throw new Error('Daftar peserta tidak dapat dimuat. Silakan coba kembali.');
                    const result = await response.json();
                    filterParticipantResults = append
                        ? [...filterParticipantResults, ...result.data]
                        : result.data;
                    filterParticipantCurrentPage = result.meta.current_page;
                    filterParticipantLastPage = result.meta.last_page;
                    filterParticipantResultsLoaded = true;
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        filterParticipantResults = [];
                        filterParticipantSearchError = error.message;
                    }
                } finally {
                    if (filterParticipantSearchController === controller) {
                        filterParticipantSearchLoading = false;
                        renderFilterParticipantResults();
                    }
                }
            };

            const renderCreatorFilterSelected = () => {
                if (!selectedCreator) {
                    creatorFilterSelectedElement.innerHTML = '<p class="schedule-participant-empty">Semua pembuat jadwal ditampilkan.</p>';
                    return;
                }

                creatorFilterSelectedElement.innerHTML = `
                    <div class="schedule-creator-selected-item">
                        <span>
                            <strong>${escapeHtml(selectedCreator.name)}</strong>
                            <small>${escapeHtml(selectedCreator.username ? `@${selectedCreator.username}` : selectedCreator.branch || '')}</small>
                        </span>
                        <button type="button" data-clear-creator-filter aria-label="Hapus filter pembuat ${escapeHtml(selectedCreator.name)}">
                            <span class="material-symbols-outlined" aria-hidden="true">close</span>
                        </button>
                    </div>`;
            };

            const renderCreatorFilterResults = () => {
                if (creatorFilterSearchError && !creatorFilterSearchLoading) {
                    creatorFilterResultsElement.innerHTML = `<p class="schedule-participant-error" role="alert">${escapeHtml(creatorFilterSearchError)}</p>`;
                    return;
                }
                if (creatorFilterSearchLoading && creatorFilterResults.length === 0) {
                    creatorFilterResultsElement.innerHTML = '<p class="schedule-participant-feedback" role="status">Memuat pembuat jadwal...</p>';
                    return;
                }
                if (!creatorFilterResultsLoaded && !creatorFilterSearchLoading) {
                    creatorFilterResultsElement.innerHTML = '<p class="schedule-participant-empty">Cari pembuat berdasarkan nama atau nama pengguna.</p>';
                    return;
                }
                if (creatorFilterResults.length === 0 && !creatorFilterSearchLoading) {
                    creatorFilterResultsElement.innerHTML = '<p class="schedule-participant-empty">Tidak ada pembuat yang cocok.</p>';
                    return;
                }

                creatorFilterResultsElement.innerHTML = `
                    ${creatorFilterResults.map((creator) => `
                        <button
                            class="schedule-creator-option"
                            type="button"
                            aria-pressed="${String(selectedCreator?.id === creator.id)}"
                            data-select-creator="${escapeHtml(creator.id)}"
                        >
                            <span>
                                <strong>${escapeHtml(creator.name)}</strong>
                                <small>${escapeHtml([creator.username ? `@${creator.username}` : null, creator.branch].filter(Boolean).join(' · '))}</small>
                            </span>
                            <span class="material-symbols-outlined" aria-hidden="true">${selectedCreator?.id === creator.id ? 'check' : ''}</span>
                        </button>`).join('')}
                    ${creatorFilterSearchLoading ? '<p class="schedule-participant-feedback" role="status">Memuat pembuat jadwal...</p>' : ''}
                    ${creatorFilterCurrentPage < creatorFilterLastPage ? '<button class="schedule-participant-more" type="button" data-load-more-creators>Hasil berikutnya</button>' : ''}`;
            };

            const loadCreatorFilterResults = async (page = 1, append = false) => {
                creatorFilterSearchController?.abort();
                const controller = new AbortController();
                creatorFilterSearchController = controller;
                creatorFilterSearchLoading = true;
                creatorFilterSearchError = null;
                renderCreatorFilterResults();

                const url = contextualUrl(root.dataset.creatorsUrl);
                const searchTerm = creatorFilterSearch.value.trim();
                if (searchTerm) url.searchParams.set('q', searchTerm);
                url.searchParams.set('page', String(page));

                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    });
                    if (!response.ok) throw new Error('Daftar pembuat jadwal tidak dapat dimuat. Silakan coba kembali.');
                    const result = await response.json();
                    creatorFilterResults = append
                        ? [...creatorFilterResults, ...result.data]
                        : result.data;
                    creatorFilterCurrentPage = result.meta.current_page;
                    creatorFilterLastPage = result.meta.last_page;
                    creatorFilterResultsLoaded = true;
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        creatorFilterResults = [];
                        creatorFilterSearchError = error.message;
                    }
                } finally {
                    if (creatorFilterSearchController === controller) {
                        creatorFilterSearchLoading = false;
                        renderCreatorFilterResults();
                    }
                }
            };

            const eventsUrl = (start, end) => {
                const url = contextualUrl(root.dataset.eventsUrl);
                url.searchParams.set('start', dateKey(start));
                url.searchParams.set('end', dateKey(end));
                if (eventTypeFilter.value) url.searchParams.set('event_type', eventTypeFilter.value);
                if (scheduleStatusFilter.value) url.searchParams.set('schedule_status', scheduleStatusFilter.value);
                if (sourceFilter.value) url.searchParams.set('source', sourceFilter.value);
                if (searchFilter.value.trim()) url.searchParams.set('q', searchFilter.value.trim());
                if (syncFilter.value) url.searchParams.set('sync_status', syncFilter.value);
                selectedFilterParticipants.forEach((participant) => {
                    url.searchParams.append('participant_ids[]', String(participant.id));
                });
                if (rangeStartFilter.value) url.searchParams.set('range_start', rangeStartFilter.value);
                if (rangeEndFilter.value) url.searchParams.set('range_end', rangeEndFilter.value);
                if (selectedCreator) url.searchParams.set('creator_id', String(selectedCreator.id));
                if (branchFilter?.value) url.searchParams.set('branch_id', branchFilter.value);

                return url;
            };

            const loadEvents = async () => {
                updateFilterIndicators();
                const [start, end] = periodRange();
                if (rangeStartFilter.value && rangeEndFilter.value && rangeEndFilter.value < rangeStartFilter.value) {
                    showError('Tanggal akhir harus sama dengan atau setelah tanggal mulai.');
                    return;
                }

                eventsController?.abort();
                const controller = new AbortController();
                eventsController = controller;
                const today = currentCalendarDate();
                const weekStart = startOfWeek(today);
                const weekEnd = shiftDate(weekStart, 6);
                loading.hidden = false;
                showError('');

                try {
                    const [response, summaryResponse] = await Promise.all([
                        fetch(eventsUrl(start, end), {
                            headers: { Accept: 'application/json' },
                            signal: controller.signal,
                        }),
                        fetch(eventsUrl(weekStart, weekEnd), {
                            headers: { Accept: 'application/json' },
                            signal: controller.signal,
                        }),
                    ]);
                    if (!response.ok || !summaryResponse.ok) {
                        throw new Error('Jadwal tidak dapat dimuat. Silakan coba kembali.');
                    }
                    const [calendarResult, summaryResult] = await Promise.all([
                        response.json(),
                        summaryResponse.json(),
                    ]);
                    events = calendarResult.data || [];
                    updateSummary(summaryResult.data || []);
                    render();
                } catch (error) {
                    if (error.name !== 'AbortError') showError(error.message);
                } finally {
                    if (eventsController === controller) loading.hidden = true;
                }
            };

            const dateRangeForGrid = () => {
                if (currentView === 'day') return [new Date(currentDate)];
                if (currentView === 'week') {
                    const start = startOfWeek(currentDate);
                    return Array.from({ length: 7 }, (_, index) => shiftDate(start, index));
                }
                const first = new Date(currentDate.getFullYear(), currentDate.getMonth(), 1);
                const last = new Date(currentDate.getFullYear(), currentDate.getMonth() + 1, 0);
                const start = startOfWeek(first);
                const end = shiftDate(startOfWeek(last), 6);
                const count = Math.round((end - start) / 86400000) + 1;
                return Array.from({ length: count }, (_, index) => shiftDate(start, index));
            };

            const renderEventButton = (event, compact = false, key = eventDateKey(event)) => `
                <button class="schedule-event-chip schedule-event-chip--${escapeHtml(event.source)} ${eventColorClass(event)} ${event.status === 'cancelled' ? 'is-cancelled' : ''} ${event.status === 'completed' ? 'is-completed' : ''} ${compact ? 'schedule-event-chip--compact' : ''}"
                    type="button" data-event-id="${escapeHtml(event.id)}" data-event-date="${key}" aria-label="${escapeHtml(`${event.title} · ${scheduleStatusLabel(event.status)}`)}" title="${escapeHtml(event.title)} · ${escapeHtml(scheduleStatusLabel(event.status))}">
                    <span>${escapeHtml(eventTime(event))}</span>
                    <strong>${escapeHtml(event.title)}</strong>
                </button>`;

            const renderMonthEventButton = (event, key) => {
                const time = event.is_all_day ? '' : formatTime(event.starts_at);
                const title = `${time ? `${time} · ` : ''}${event.title} · ${scheduleStatusLabel(event.status)}`;

                return `<button class="schedule-event-chip schedule-event-chip--${escapeHtml(event.source)} ${eventColorClass(event)} schedule-event-chip--compact ${event.status === 'cancelled' ? 'is-cancelled' : ''} ${event.status === 'completed' ? 'is-completed' : ''}"
                    type="button" data-event-id="${escapeHtml(event.id)}" data-event-date="${key}" title="${escapeHtml(title)}">
                    ${time ? `<span class="schedule-event-chip__time">${escapeHtml(time)}</span>` : ''}
                    <strong>${escapeHtml(event.title)}</strong>
                </button>`;
            };

            const renderMonth = (days) => {
                calendar.classList.remove('schedule-calendar--time-view', 'schedule-calendar--agenda', 'schedule-calendar--day-planner');
                calendar.classList.add('schedule-calendar--month');
                weekdays.className = 'schedule-calendar__weekdays';
                weekdays.innerHTML = weekdayNames.map((day) => `<span>${day}</span>`).join('');
                grid.className = 'schedule-calendar__grid schedule-calendar__grid--month';
                const monthStartKey = dateKey(new Date(currentDate.getFullYear(), currentDate.getMonth(), 1));
                const monthEndKey = dateKey(new Date(currentDate.getFullYear(), currentDate.getMonth() + 1, 0));
                const weeks = [];

                for (let offset = 0; offset < days.length; offset += 7) {
                    const weekDays = days.slice(offset, offset + 7);
                    const weekStartKey = dateKey(weekDays[0]);
                    const weekEndKey = dateKey(weekDays[weekDays.length - 1]);
                    const visibleStart = weekStartKey < monthStartKey ? monthStartKey : weekStartKey;
                    const visibleEnd = weekEndKey > monthEndKey ? monthEndKey : weekEndKey;
                    const spanLayout = layoutSpanningEvents(
                        events.filter(isMultiDayEvent),
                        visibleStart,
                        visibleEnd,
                    );
                    const eventBars = spanLayout.segments.map((segment) => {
                        const { event, start, end, continuesBefore, continuesAfter } = segment;
                        const startTime = event.is_all_day || continuesBefore
                            ? ''
                            : `<span class="schedule-month-span__time">${escapeHtml(formatTime(event.starts_at))}</span>`;
                        const allDay = event.is_all_day && !continuesBefore
                            ? '<span class="schedule-month-span__all-day">Sepanjang hari</span>'
                            : '';

                        return `<button
                            class="schedule-month-span ${eventColorClass(event)} ${event.status === 'cancelled' ? 'is-cancelled' : ''} ${event.status === 'completed' ? 'is-completed' : ''}"
                            type="button"
                            data-event-id="${escapeHtml(event.id)}"
                            data-event-date="${escapeHtml(start)}"
                            aria-label="${escapeHtml(`${event.title} · ${eventAgendaTime(event)} · ${scheduleStatusLabel(event.status)}`)}"
                            title="${escapeHtml(`${event.title} · ${eventAgendaTime(event)} · ${scheduleStatusLabel(event.status)}`)}"
                            style="left:calc((100% / 7) * ${segment.startColumn} + 6px);width:calc((100% / 7) * ${segment.endColumn - segment.startColumn} - 12px);top:calc(38px + ${segment.lane} * 24px)"
                        >
                            ${continuesBefore ? '<span class="schedule-month-span__continuation" aria-hidden="true">←</span>' : ''}
                            ${startTime}
                            ${allDay}
                            <strong>${escapeHtml(event.title)}</strong>
                            ${continuesAfter ? '<span class="schedule-month-span__continuation" aria-hidden="true">→</span>' : ''}
                        </button>`;
                    }).join('');
                    const daysMarkup = weekDays.map((day) => {
                        const key = dateKey(day);
                        const dayEvents = sortEvents(events.filter((event) =>
                            !isMultiDayEvent(event) && eventOccursOnDate(event, key)));
                        const outsideMonth = day.getMonth() !== currentDate.getMonth();
                        const today = key === zonedDateKey(new Date());
                        return `<div class="schedule-calendar__day ${outsideMonth ? 'is-outside-month' : ''} ${today ? 'is-today' : ''} ${key === selectedDateKey ? 'is-selected' : ''}">
                            <button class="schedule-calendar__date" type="button" data-action="select-date" data-date="${key}" aria-label="Pilih ${key}" aria-pressed="${String(key === selectedDateKey)}">${day.getDate()}</button>
                            <div class="schedule-calendar__events">${expandedEventsMarkup(dayEvents, key, 'month', 3, (event) => renderMonthEventButton(event, key))}</div>
                        </div>`;
                    }).join('');

                    weeks.push(`<div class="schedule-calendar__week" style="--schedule-month-span-lanes:${spanLayout.laneCount}">
                        ${daysMarkup}
                        ${eventBars}
                    </div>`);
                }

                grid.innerHTML = weeks.join('');
            };

            const render = () => {
                const hasActiveFilters = updateFilterIndicators();
                emptyState.hidden = currentView === 'day' || events.length > 0;
                if (events.length === 0) {
                    emptyStateTitle.textContent = hasActiveFilters
                        ? 'Tidak ada jadwal yang cocok dengan filter.'
                        : 'Belum ada jadwal pada periode ini.';
                    emptyStateDescription.textContent = hasActiveFilters
                        ? 'Ubah kriteria atau atur ulang filter untuk melihat jadwal lainnya.'
                        : 'Periode yang dipilih belum memiliki jadwal.';
                    emptyState.querySelector('[data-action="reset-filters"]').hidden = !hasActiveFilters;
                }

                const month = formatDate(currentDate, { month: 'long', year: 'numeric' });
                if (currentView === 'day') {
                    periodTitle.textContent = formatDate(currentDate, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
                } else if (currentView === 'week') {
                    const [start, end] = periodRange();
                    periodTitle.textContent = `${formatDate(start, { day: 'numeric', month: 'short' })} – ${formatDate(end, { day: 'numeric', month: 'short', year: 'numeric' })}`;
                } else if (currentView === 'agenda') {
                    periodTitle.textContent = `Agenda · ${month}`;
                } else {
                    periodTitle.textContent = month;
                }

                const isAgenda = currentView === 'agenda';
                const isDay = currentView === 'day';
                const fullWidth = currentView !== 'month';
                root.querySelector('.schedule-workspace').classList.toggle('schedule-workspace--full-width', fullWidth);
                grid.hidden = isAgenda;
                weekdays.hidden = isAgenda || isDay;
                agenda.hidden = !isAgenda;
                if (isAgenda) {
                    calendar.classList.remove('schedule-calendar--month', 'schedule-calendar--time-view', 'schedule-calendar--day-planner');
                    calendar.classList.add('schedule-calendar--agenda');
                    renderAgenda();
                    renderSelectedAgenda();
                    return;
                }

                const days = dateRangeForGrid();
                if (currentView === 'month') {
                    renderMonth(days);
                    renderSelectedAgenda();
                    return;
                }

                if (isDay) {
                    renderDayPlanner();
                    renderSelectedAgenda();
                    return;
                }

                renderTimeView(days);
                renderSelectedAgenda();
            };

            const participantDetails = (participant) => [
                participant.username ? `@${participant.username}` : null,
                participant.branch,
                participant.division,
            ].filter(Boolean).join(' · ');

            const renderSelectedParticipants = () => {
                if (selectedParticipants.size === 0) {
                    participantSelectedElement.innerHTML = '<p class="schedule-participant-empty">Belum ada peserta lain dipilih.</p>';
                    return;
                }

                participantSelectedElement.innerHTML = `
                    <strong>Peserta terpilih (${selectedParticipants.size})</strong>
                    <ul>${Array.from(selectedParticipants.values()).map((participant) => `
                        <li>
                            <span title="${escapeHtml(participantDetails(participant))}">${escapeHtml(participant.name)}</span>
                            <button class="schedule-participant-remove" type="button" data-remove-participant="${escapeHtml(participant.id)}" aria-label="Hapus ${escapeHtml(participant.name)} dari peserta">
                                <span class="material-symbols-outlined" aria-hidden="true">close</span>
                            </button>
                        </li>`).join('')}
                    </ul>`;
            };

            const updateParticipantSelectAllState = () => {
                const loadedIds = new Set(participantResults.map((participant) => String(participant.id)));
                const selectedResultCount = participantResults.filter((participant) => selectedParticipants.has(String(participant.id))).length;
                const allResultsLoaded = participantCurrentPage >= participantLastPage;
                const searchTerm = participantSearch.value.trim().toLowerCase();
                const hasSelectedUnloadedParticipant = !allResultsLoaded && Array.from(selectedParticipants.values()).some((participant) => {
                    if (loadedIds.has(String(participant.id))) return false;
                    if (!searchTerm) return true;

                    return [participant.name, participant.username]
                        .filter(Boolean)
                        .some((value) => String(value).toLowerCase().includes(searchTerm));
                });
                const allSelected = participantResults.length > 0
                    && allResultsLoaded
                    && selectedResultCount === participantResults.length;
                const partiallySelected = !allSelected
                    && (selectedResultCount > 0 || hasSelectedUnloadedParticipant);

                participantSelectAllCheckbox.checked = allSelected;
                participantSelectAllCheckbox.indeterminate = partiallySelected;
                participantSelectAllCheckbox.disabled = participantSearchLoading || participantResults.length === 0;
                participantSelectAllCheckbox.parentElement.classList.toggle('is-disabled', participantSelectAllCheckbox.disabled);
                participantSelectAllCheckbox.parentElement.title = participantSelectAllLoading
                    ? 'Memilih semua peserta...'
                    : allSelected
                        ? 'Batalkan pilihan semua peserta yang cocok'
                        : 'Pilih semua peserta yang cocok, termasuk halaman berikutnya';
                participantSelectAllCheckbox.parentElement.querySelector('[data-select-all-label]').textContent = participantSelectAllLoading
                    ? 'Memilih semua...'
                    : allSelected
                        ? 'Batalkan semua'
                        : 'Pilih semua';
            };

            const updateBranchSelectAllState = () => {
                if (!eventAllBranches) return;

                const selectedBranchCount = eventBranchOptions.filter((option) => option.checked).length;
                const hasBranches = eventBranchOptions.length > 0;
                const allSelected = hasBranches && selectedBranchCount === eventBranchOptions.length;
                const hasAllBranchesWithoutOptions = !hasBranches && eventAllBranches.checked;
                const isAllSelected = allSelected || hasAllBranchesWithoutOptions;
                const partiallySelected = selectedBranchCount > 0 && !allSelected;

                eventAllBranches.checked = isAllSelected;
                eventAllBranches.indeterminate = partiallySelected;
                eventAllBranches.disabled = !hasBranches;
                eventAllBranches.parentElement.classList.toggle('is-disabled', eventAllBranches.disabled);
                eventAllBranches.parentElement.title = isAllSelected
                        ? 'Batalkan pilihan semua cabang'
                        : 'Pilih semua cabang';
                eventAllBranches.parentElement.querySelector('[data-select-all-branches-label]').textContent = isAllSelected
                        ? 'Batalkan semua'
                        : 'Pilih semua';
            };

            const renderParticipantResults = () => {
                updateParticipantSelectAllState();
                const searchTerm = participantSearch.value.trim();
                if (participantSearchError && !participantSearchLoading) {
                    participantOptionsElement.innerHTML = `<p class="schedule-participant-error" role="alert">${escapeHtml(participantSearchError)}</p>`;
                    return;
                }
                if (participantResults.length === 0 && !participantSearchLoading) {
                    participantOptionsElement.innerHTML = `<p class="schedule-participant-empty">${searchTerm ? 'Tidak ada peserta yang cocok dengan pencarian.' : 'Tidak ada peserta lain yang tersedia di cakupan Anda.'}</p>`;
                    return;
                }

                participantOptionsElement.innerHTML = `
                    ${participantSearchLoading ? `<p class="schedule-participant-feedback" role="status">${participantSelectAllLoading ? 'Memilih semua peserta...' : 'Memuat peserta…'}</p>` : ''}
                    ${participantResults.map((participant) => `
                        <label class="schedule-participant-option">
                            <input type="checkbox" value="${escapeHtml(participant.id)}" data-participant-option ${selectedParticipants.has(String(participant.id)) ? 'checked' : ''}>
                            <span><strong>${escapeHtml(participant.name)}</strong><small>${escapeHtml(participantDetails(participant))}</small></span>
                        </label>`).join('')}
                    ${participantCurrentPage < participantLastPage ? '<button class="schedule-participant-more" type="button" data-load-more-participants>Muat lebih banyak</button>' : ''}`;
            };

            const loadParticipantResults = async (page = 1, append = false) => {
                participantSearchController?.abort();
                const controller = new AbortController();
                participantSearchController = controller;
                participantSearchLoading = true;
                participantSearchError = null;
                renderParticipantResults();

                const url = contextualUrl(root.dataset.participantsUrl);
                const searchTerm = participantSearch.value.trim();
                if (searchTerm) url.searchParams.set('q', searchTerm);
                url.searchParams.set('page', String(page));

                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    });
                    if (!response.ok) throw new Error('Daftar peserta tidak dapat dimuat. Silakan coba kembali.');
                    const result = await response.json();
                    participantResults = append
                        ? [...participantResults, ...result.data]
                        : result.data;
                    participantCurrentPage = result.meta.current_page;
                    participantLastPage = result.meta.last_page;
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        participantResults = [];
                        participantSearchError = error.message;
                    }
                } finally {
                    if (participantSearchController === controller) {
                        participantSearchLoading = false;
                        participantSearchController = null;
                        renderParticipantResults();
                    }
                }
            };

            const selectAllParticipants = async () => {
                if (participantSearchLoading || participantResults.length === 0) return;

                const controller = new AbortController();
                participantSearchController = controller;
                participantSearchLoading = true;
                participantSelectAllLoading = true;
                participantSearchError = null;
                renderParticipantResults();

                const url = contextualUrl(root.dataset.participantsUrl);
                const searchTerm = participantSearch.value.trim();
                if (searchTerm) url.searchParams.set('q', searchTerm);

                const allParticipants = [];
                let page = 1;
                let lastPage = 1;
                try {
                    while (page <= lastPage) {
                        url.searchParams.set('page', String(page));
                        const response = await fetch(url, {
                            headers: { Accept: 'application/json' },
                            signal: controller.signal,
                        });
                        if (!response.ok) throw new Error('Daftar peserta tidak dapat dimuat. Silakan coba kembali.');
                        const result = await response.json();
                        allParticipants.push(...result.data);
                        lastPage = result.meta.last_page;
                        page += 1;
                    }

                    if (participantSearchController !== controller) return;
                    participantResults = allParticipants;
                    participantCurrentPage = lastPage;
                    participantLastPage = lastPage;
                    allParticipants.forEach((participant) => {
                        selectedParticipants.set(String(participant.id), participant);
                    });
                    renderSelectedParticipants();
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        participantSearchError = error.message;
                    }
                } finally {
                    if (participantSearchController === controller) {
                        participantSearchLoading = false;
                        participantSelectAllLoading = false;
                        participantSearchController = null;
                        renderParticipantResults();
                    }
                }
            };

            const scheduleParticipantSearch = () => {
                window.clearTimeout(participantSearchTimer);
                participantSearchController?.abort();
                participantSearchController = null;
                participantResults = [];
                participantCurrentPage = 1;
                participantLastPage = 1;
                participantSearchError = null;
                participantSearchLoading = true;
                participantSelectAllLoading = false;
                renderParticipantResults();
                participantSearchTimer = window.setTimeout(() => loadParticipantResults(), 250);
            };

            const showEvent = (event) => {
                selectedEvent = event;
                const timezone = event.timezone || calendarTimezone;
                const formatEventDate = (date) => new Intl.DateTimeFormat(locale, {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                    timeZone: timezone,
                }).format(date);
                const dateLabel = event.is_all_day
                    ? `${formatDate(dateFromKey(event.start_date), { day: 'numeric', month: 'short', year: 'numeric' })}${event.end_date !== event.start_date ? ` – ${formatDate(dateFromKey(event.end_date), { day: 'numeric', month: 'short', year: 'numeric' })}` : ''}`
                    : `${formatEventDate(new Date(event.starts_at))}${zonedDateKey(event.starts_at, timezone) !== zonedDateKey(event.ends_at, timezone) ? ` – ${formatEventDate(new Date(event.ends_at))}` : ''}`;
                const timeLabel = event.is_all_day
                    ? `Sepanjang hari · ${timezone}`
                    : `${new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: timezone }).format(new Date(event.starts_at))} – ${new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: timezone }).format(new Date(event.ends_at))} · ${timezone}`;
                const statusVariant = ({
                    scheduled: 'scheduled',
                    completed: 'completed',
                    cancelled: 'cancelled',
                })[event.status] || 'neutral';
                const statusIcon = ({
                    scheduled: 'event_available',
                    completed: 'check_circle',
                    cancelled: 'event_busy',
                })[event.status] || 'event';
                const syncIcon = ({
                    synced: 'cloud_done',
                    pending: 'schedule',
                    failed: 'cloud_off',
                    not_connected: 'link_off',
                })[event.sync_status] || 'sync';
                const eventParticipants = event.participants || [];
                const eventLocation = typeof event.location === 'string' ? event.location.trim() : '';
                const meetingUrl = safeWebUrl(event.meeting_url);
                const participants = eventParticipants.map((person) => {
                    const initials = String(person.name || '')
                        .trim()
                        .split(/\s+/)
                        .filter(Boolean)
                        .slice(0, 2)
                        .map((part) => part.charAt(0))
                        .join('')
                        .toUpperCase() || 'U';

                    return `<li><span class="schedule-event-detail__participant-avatar" aria-hidden="true">${escapeHtml(initials)}</span><span>${escapeHtml(person.name)}</span></li>`;
                }).join('');
                const description = typeof event.description === 'string' ? event.description.trim() : '';
                const hasDescription = description !== '' && description !== '-';
                document.getElementById('schedule-event-detail-heading').innerHTML = `
                    <span class="schedule-event-detail__badge ${eventColorClass(event)}">${escapeHtml(eventCategoryLabel(event))}</span>
                    <h2 id="schedule-event-title">${escapeHtml(event.title)}</h2>
                    <div class="schedule-event-detail__heading-meta">
                        <span class="schedule-event-detail__badge schedule-event-detail__badge--${statusVariant}"><span class="material-symbols-outlined" aria-hidden="true">${statusIcon}</span>${escapeHtml(scheduleStatusLabel(event.status))}</span>
                        <span class="schedule-event-detail__sync-status"><span class="material-symbols-outlined" aria-hidden="true">${syncIcon}</span>Sinkronisasi: ${escapeHtml(statusLabel(event.sync_status || 'not_connected'))}</span>
                    </div>`;
                document.getElementById('schedule-event-detail-content').innerHTML = `
                    <dl class="schedule-event-detail__info">
                        <div class="schedule-event-detail__info-item">
                            <dt><span class="material-symbols-outlined" aria-hidden="true">calendar_month</span>Tanggal &amp; Waktu</dt>
                            <dd class="schedule-event-detail__date-time"><span class="schedule-event-detail__date">${escapeHtml(dateLabel)}</span><span class="schedule-event-detail__time">${escapeHtml(timeLabel)}</span></dd>
                        </div>
                        ${eventLocation ? `<div class="schedule-event-detail__info-item"><dt><span class="material-symbols-outlined" aria-hidden="true">location_on</span>Lokasi</dt><dd>${escapeHtml(eventLocation)}</dd></div>` : ''}
                        ${event.branch ? `<div class="schedule-event-detail__info-item"><dt><span class="material-symbols-outlined" aria-hidden="true">apartment</span>Cabang</dt><dd>${escapeHtml(event.branch)}</dd></div>` : ''}
                        <div class="schedule-event-detail__info-item">
                            <dt><span class="material-symbols-outlined" aria-hidden="true">group</span>Peserta (${eventParticipants.length})</dt>
                            <dd><ul class="schedule-event-detail__participants">${participants || '<li class="schedule-event-detail__participants-empty">Belum ada peserta lain</li>'}</ul></dd>
                        </div>
                        <div class="schedule-event-detail__info-item">
                            <dt><span class="material-symbols-outlined" aria-hidden="true">person</span>Pembuat jadwal</dt>
                            <dd>${escapeHtml(event.created_by || 'Sistem')}</dd>
                        </div>
                        <div class="schedule-event-detail__info-item">
                            <dt><span class="material-symbols-outlined" aria-hidden="true">notifications</span>Pengingat</dt>
                            <dd class="schedule-event-detail__reminder">${event.is_all_day
                                ? `Hari kegiatan pukul ${escapeHtml(event.reminder_at || '09:00')}`
                                : event.reminder_minutes === null
                                    ? 'Pengingat aplikasi belum diatur'
                                    : `${escapeHtml(event.reminder_minutes)} menit sebelum kegiatan`}${event.can_update
                                        ? '<button class="schedule-event-detail__reminder-edit" type="button" data-action="edit-event"><span class="material-symbols-outlined" aria-hidden="true">notifications_active</span>Atur Pengingat</button>'
                                        : ''}</dd>
                        </div>
                        <div class="schedule-event-detail__info-item">
                            <dt><span class="material-symbols-outlined" aria-hidden="true">cloud</span>Sumber</dt>
                            <dd>${escapeHtml(sourceLabel(event.source))}</dd>
                        </div>
                    </dl>
                    ${hasDescription ? `<section class="schedule-event-detail__supplement"><h3>Deskripsi</h3><p>${escapeHtml(description)}</p></section>` : ''}
                    ${meetingUrl || !eventLocation ? `
                        <section class="schedule-event-detail__meeting" aria-labelledby="schedule-event-meeting-title">
                            <h3 class="schedule-event-detail__meeting-label" id="schedule-event-meeting-title"><span class="material-symbols-outlined" aria-hidden="true">link</span>Tautan Rapat</h3>
                            ${meetingUrl ? `
                                <div class="schedule-event-detail__meeting-field">
                                    <a class="schedule-event-detail__meeting-url" href="${escapeHtml(meetingUrl)}" target="_blank" rel="noopener noreferrer">${escapeHtml(meetingUrl)}</a>
                                    <button
                                        class="schedule-event-detail__meeting-copy"
                                        type="button"
                                        data-action="copy-meeting-link"
                                        data-meeting-url="${escapeHtml(meetingUrl)}"
                                        aria-label="Salin tautan rapat"
                                        title="Salin Link"
                                    >
                                        <span class="material-symbols-outlined" aria-hidden="true">content_copy</span>
                                    </button>
                                </div>` : '<p class="schedule-event-detail__meeting-empty">Tautan rapat belum ditambahkan.</p>'}
                        </section>` : ''}
                    ${event.source === 'task' && event.task_id
                        ? `<a class="button button--outline-neutral schedule-event-detail__task-link" href="${escapeHtml(`${root.dataset.tasksUrl}?task=${encodeURIComponent(event.task_id)}`)}"><span class="material-symbols-outlined" aria-hidden="true">assignment</span>Lihat Detail Tugas</a>`
                        : ''}
                    <footer class="schedule-event-detail__actions">
                        ${meetingUrl && event.status !== 'cancelled' ? `<a class="button button--orange schedule-event-detail__meeting-join" href="${escapeHtml(meetingUrl)}" target="_blank" rel="noopener noreferrer"><span class="material-symbols-outlined" aria-hidden="true">open_in_new</span>Gabung Rapat</a>` : ''}
                        ${event.can_update ? '<button class="button button--outline-neutral" type="button" data-action="edit-event"><span class="material-symbols-outlined" aria-hidden="true">edit</span>Edit Jadwal</button>' : ''}
                        ${event.can_delete ? '<button class="button button--danger" type="button" data-action="delete-event"><span class="material-symbols-outlined" aria-hidden="true">event_busy</span>Batalkan</button>' : ''}
                    </footer>`;
                eventDialog.showModal();
                deleteConfirmError.hidden = true;
                deleteConfirmError.textContent = '';
            };

            const setAllDayFields = () => {
                const allDay = form.elements.is_all_day.checked;
                form.querySelectorAll('[data-time-fields]').forEach((field) => { field.hidden = allDay; });
                form.querySelectorAll('[data-date-fields]').forEach((field) => { field.hidden = !allDay; });
                form.elements.starts_at.disabled = allDay;
                form.elements.ends_at.disabled = allDay;
                form.elements.start_date.disabled = !allDay;
                form.elements.end_date.disabled = !allDay;
                form.elements.starts_at.required = !allDay;
                form.elements.ends_at.required = !allDay;
                form.elements.start_date.required = allDay;
                form.elements.end_date.required = allDay;
                form.elements.reminder_at.disabled = !allDay;
                form.elements.reminder_at.required = allDay;
                form.querySelector('[data-all-day-reminder-field]').hidden = !allDay;
                form.elements.ends_at.min = allDay ? '' : form.elements.starts_at.value;
                form.elements.end_date.min = allDay ? form.elements.start_date.value : '';
            };

            const openForm = (event = null, date = null) => {
                form.reset();
                window.clearTimeout(participantSearchTimer);
                participantSearchController?.abort();
                participantSearchController = null;
                participantSelectAllLoading = false;
                selectedParticipants = new Map((event?.participants || [])
                    .filter((participant) => String(participant.id) !== root.dataset.currentUserId)
                    .map((participant) => [String(participant.id), participant]));
                participantSearch.value = '';
                participantResults = [];
                participantCurrentPage = 1;
                participantLastPage = 1;
                participantSearchError = null;
                form.elements.event_id.value = event?.id || '';
                form.elements.title.value = event?.title || '';
                form.elements.event_type.value = event?.event_type || 'agenda';
                form.elements.description.value = event?.description || '';
                form.elements.location.value = event?.location || '';
                form.elements.meeting_url.value = event?.meeting_url || '';
                form.elements.is_all_day.checked = Boolean(event?.is_all_day);
                form.elements.starts_at.value = dateTimeLocalValue(event?.starts_at, event?.timezone);
                form.elements.ends_at.value = dateTimeLocalValue(event?.ends_at, event?.timezone);
                form.elements.start_date.value = event?.start_date || date || '';
                form.elements.end_date.value = event?.end_date || date || '';
                if (!event && date) {
                    form.elements.starts_at.value = `${date}T09:00`;
                    form.elements.ends_at.value = `${date}T10:00`;
                }
                form.elements.timezone.value = event?.timezone || root.dataset.timezone;
                formTimezone.textContent = `Zona waktu ${form.elements.timezone.value}`;
                form.elements.reminder_minutes.value = event?.reminder_minutes ?? '';
                form.elements.reminder_at.value = event?.reminder_at || '09:00';
                updateReminderPresets();
                if (eventBranchOptions.length > 0) {
                    const selectedBranchIds = new Set((event?.branch_ids || (event?.branch_id ? [event.branch_id] : [])).map(String));
                    eventBranchOptions.forEach((option) => {
                        option.checked = Boolean(event?.is_all_branches) || selectedBranchIds.has(option.value);
                    });
                }
                if (eventAllBranches) {
                    eventAllBranches.checked = Boolean(event?.is_all_branches);
                    updateBranchSelectAllState();
                }
                renderSelectedParticipants();
                document.getElementById('schedule-form-title').textContent = event ? 'Ubah Jadwal' : 'Buat Jadwal';
                document.getElementById('schedule-form-error').hidden = true;
                scheduleSuccess.hidden = true;
                scheduleWarning.hidden = true;
                setAllDayFields();
                eventDialog.close();
                formDialog.showModal();
                loadParticipantResults();
            };

            const updateReminderPresets = () => {
                reminderPresets.forEach((preset) => {
                    preset.setAttribute('aria-pressed', String(preset.dataset.reminderValue === form.elements.reminder_minutes.value));
                });
            };

            eventAllBranches?.addEventListener('change', () => {
                eventBranchOptions.forEach((option) => {
                    option.checked = eventAllBranches.checked;
                });
                updateBranchSelectAllState();
            });
            eventBranchOptions.forEach((option) => {
                option.addEventListener('change', updateBranchSelectAllState);
            });

            const updateBranchQuery = () => {
                if (!branchFilter) return;
                const url = new URL(window.location.href);
                if (branchFilter.value) {
                    url.searchParams.set('branch_id', branchFilter.value);
                } else {
                    url.searchParams.delete('branch_id');
                }
                window.history.replaceState({}, '', url);
            };

            const resetFilters = async () => {
                window.clearTimeout(filterParticipantSearchTimer);
                window.clearTimeout(creatorFilterSearchTimer);
                filterParticipantSearchController?.abort();
                creatorFilterSearchController?.abort();
                window.clearTimeout(searchTimer);
                searchFilter.value = '';
                eventTypeFilter.value = '';
                scheduleStatusFilter.value = 'active';
                sourceFilter.value = '';
                syncFilter.value = '';
                rangeStartFilter.value = '';
                rangeEndFilter.value = '';
                if (branchFilter) branchFilter.value = '';
                participantFilterSearch.value = '';
                if (creatorFilterSearch) creatorFilterSearch.value = '';
                selectedFilterParticipants.clear();
                selectedCreator = null;
                filterParticipantResults = [];
                creatorFilterResults = [];
                filterParticipantResultsLoaded = false;
                creatorFilterResultsLoaded = false;
                setParticipantFilterPanelOpen(false);
                if (creatorFilterDetails) creatorFilterDetails.open = false;
                document.getElementById('schedule-more-filters').open = false;
                renderFilterParticipantResults();
                renderFilterParticipantSelected();
                if (creatorFilterResultsElement) {
                    renderCreatorFilterResults();
                    renderCreatorFilterSelected();
                }
                updateBranchQuery();
                updateFilterIndicators();
                await loadEvents();
            };

            const clearScheduleFilter = async (filter) => {
                if (filter === 'event_type') eventTypeFilter.value = '';
                if (filter === 'q') searchFilter.value = '';
                if (filter === 'schedule_status') scheduleStatusFilter.value = 'active';
                if (filter === 'source') sourceFilter.value = '';
                if (filter === 'participants') {
                    selectedFilterParticipants.clear();
                    renderFilterParticipantResults();
                    renderFilterParticipantSelected();
                }
                if (filter === 'range_start') rangeStartFilter.value = '';
                if (filter === 'range_end') rangeEndFilter.value = '';
                if (filter === 'creator') {
                    selectedCreator = null;
                    if (creatorFilterSearch) creatorFilterSearch.value = '';
                    creatorFilterResults = [];
                    creatorFilterResultsLoaded = false;
                    renderCreatorFilterResults();
                    renderCreatorFilterSelected();
                }
                if (filter === 'sync_status') syncFilter.value = '';
                if (filter === 'branch_id' && branchFilter) {
                    branchFilter.value = '';
                    updateBranchQuery();
                }
                updateFilterIndicators();
                await loadEvents();
            };

            form.elements.is_all_day.addEventListener('change', setAllDayFields);
            form.elements.starts_at.addEventListener('input', setAllDayFields);
            form.elements.start_date.addEventListener('input', setAllDayFields);
            form.elements.reminder_minutes.addEventListener('input', updateReminderPresets);
            reminderPresets.forEach((preset) => {
                preset.addEventListener('click', () => {
                    form.elements.reminder_minutes.value = preset.dataset.reminderValue;
                    updateReminderPresets();
                });
            });
            participantSearch.addEventListener('input', scheduleParticipantSearch);
            participantFilterSearch.addEventListener('focus', () => {
                setParticipantFilterPanelOpen(true);
                if (!filterParticipantResultsLoaded) {
                    loadFilterParticipants();
                }
            });
            participantFilterSearch.addEventListener('input', () => {
                setParticipantFilterPanelOpen(true);
                window.clearTimeout(filterParticipantSearchTimer);
                filterParticipantResults = [];
                filterParticipantResultsLoaded = false;
                renderFilterParticipantResults();
                filterParticipantSearchTimer = window.setTimeout(() => loadFilterParticipants(), 250);
            });
            participantFilterContainer.addEventListener('focusout', (focusOut) => {
                if (!participantFilterContainer.contains(focusOut.relatedTarget)) {
                    setParticipantFilterPanelOpen(false);
                }
            });
            participantFilterSearch.addEventListener('keydown', (keyDown) => {
                if (keyDown.key === 'Escape') {
                    setParticipantFilterPanelOpen(false);
                    participantFilterSearch.blur();
                }
            });
            participantFilterResultsElement.addEventListener('change', (change) => {
                const checkbox = change.target.closest('[data-filter-participant-option]');
                if (!checkbox) return;
                const participant = filterParticipantResults.find((result) => String(result.id) === checkbox.value);
                if (checkbox.checked && participant) {
                    selectedFilterParticipants.set(String(participant.id), participant);
                } else {
                    selectedFilterParticipants.delete(checkbox.value);
                }
                renderFilterParticipantSelected();
                renderFilterParticipantResults();
                updateFilterIndicators();
                loadEvents();
            });
            participantFilterResultsElement.addEventListener('click', (click) => {
                if (!click.target.closest('[data-load-more-filter-participants]') || filterParticipantSearchLoading) return;
                loadFilterParticipants(filterParticipantCurrentPage + 1, true);
            });
            participantFilterSelectedElement.addEventListener('click', (click) => {
                if (click.target.closest('[data-clear-filter-participants]')) {
                    selectedFilterParticipants.clear();
                } else {
                    const removeButton = click.target.closest('[data-remove-filter-participant]');
                    if (!removeButton) return;
                    selectedFilterParticipants.delete(removeButton.dataset.removeFilterParticipant);
                }
                renderFilterParticipantSelected();
                renderFilterParticipantResults();
                updateFilterIndicators();
                loadEvents();
            });
            creatorFilterDetails?.addEventListener('toggle', () => {
                if (creatorFilterDetails.open && !creatorFilterResultsLoaded) {
                    loadCreatorFilterResults();
                }
            });
            creatorFilterSearch?.addEventListener('input', () => {
                window.clearTimeout(creatorFilterSearchTimer);
                creatorFilterResults = [];
                creatorFilterResultsLoaded = false;
                renderCreatorFilterResults();
                creatorFilterSearchTimer = window.setTimeout(() => loadCreatorFilterResults(), 250);
            });
            creatorFilterResultsElement?.addEventListener('click', (click) => {
                if (click.target.closest('[data-load-more-creators]')) {
                    if (!creatorFilterSearchLoading) loadCreatorFilterResults(creatorFilterCurrentPage + 1, true);
                    return;
                }
                const creatorButton = click.target.closest('[data-select-creator]');
                if (!creatorButton) return;
                selectedCreator = creatorFilterResults.find((creator) => String(creator.id) === creatorButton.dataset.selectCreator) || null;
                creatorFilterDetails.open = false;
                renderCreatorFilterResults();
                renderCreatorFilterSelected();
                updateFilterIndicators();
                loadEvents();
            });
            creatorFilterSelectedElement?.addEventListener('click', (click) => {
                if (!click.target.closest('[data-clear-creator-filter]')) return;
                selectedCreator = null;
                renderCreatorFilterResults();
                renderCreatorFilterSelected();
                updateFilterIndicators();
                loadEvents();
            });
            participantResultsElement.addEventListener('change', (change) => {
                const checkbox = change.target.closest('[data-participant-option]');
                if (!checkbox) return;
                const participant = participantResults.find((result) => String(result.id) === checkbox.value);
                if (checkbox.checked && participant) {
                    selectedParticipants.set(String(participant.id), participant);
                } else {
                    selectedParticipants.delete(checkbox.value);
                }
                participantSearchError = null;
                renderSelectedParticipants();
                renderParticipantResults();
            });
            participantResultsElement.addEventListener('click', (click) => {
                if (!click.target.closest('[data-load-more-participants]') || participantSearchLoading) return;
                loadParticipantResults(participantCurrentPage + 1, true);
            });
            participantSelectAllCheckbox.addEventListener('change', () => {
                if (participantSelectAllCheckbox.checked) {
                    selectAllParticipants();

                    return;
                }

                participantResults.forEach((participant) => {
                    selectedParticipants.delete(String(participant.id));
                });
                renderSelectedParticipants();
                renderParticipantResults();
            });
            participantSelectedElement.addEventListener('click', (click) => {
                const removeButton = click.target.closest('[data-remove-participant]');
                if (!removeButton) return;
                selectedParticipants.delete(removeButton.dataset.removeParticipant);
                renderSelectedParticipants();
                renderParticipantResults();
            });
            form.addEventListener('submit', async (submission) => {
                submission.preventDefault();
                const formData = new FormData(form);
                const isAllDay = form.elements.is_all_day.checked;
                const payload = {
                    title: formData.get('title'),
                    event_type: formData.get('event_type'),
                    description: formData.get('description') || null,
                    location: formData.get('location') || null,
                    meeting_url: formData.get('meeting_url') || null,
                    is_all_day: isAllDay,
                    starts_at: isAllDay ? null : formData.get('starts_at'),
                    ends_at: isAllDay ? null : formData.get('ends_at'),
                    start_date: isAllDay ? formData.get('start_date') : null,
                    end_date: isAllDay ? formData.get('end_date') : null,
                    timezone: formData.get('timezone'),
                    reminder_minutes: formData.get('reminder_minutes') === '' ? null : Number(formData.get('reminder_minutes')),
                    reminder_at: isAllDay ? formData.get('reminder_at') : null,
                    participant_ids: Array.from(selectedParticipants.keys()).map(Number),
                };
                if (eventBranchOptions.length > 0) {
                    payload.branch_ids = eventBranchOptions
                        .filter((option) => option.checked)
                        .map((option) => Number(option.value));
                    payload.is_all_branches = eventAllBranches.checked;
                }
                const eventId = form.elements.event_id.value;
                const url = contextualUrl(eventId
                    ? root.dataset.updateUrl.replace('__EVENT__', encodeURIComponent(eventId))
                    : root.dataset.storeUrl);
                const errorBox = document.getElementById('schedule-form-error');
                const isUpdate = Boolean(eventId);
                saveButton.disabled = true;
                saveButton.textContent = 'Menyimpan…';
                try {
                    const response = await fetch(url, {
                        method: eventId ? 'PUT' : 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify(payload),
                    });
                    const result = await response.json();
                    if (!response.ok) {
                        const message = Object.values(result.errors || {}).flat().join(' ');
                        throw new Error(message || result.message || 'Jadwal tidak dapat disimpan.');
                    }
                    formDialog.close();
                    if (result.warning) {
                        scheduleWarning.textContent = result.warning;
                        scheduleWarning.hidden = false;
                    } else {
                        scheduleSuccess.textContent = isUpdate ? 'Jadwal berhasil diperbarui.' : 'Jadwal berhasil dibuat.';
                        scheduleSuccess.hidden = false;
                    }
                    await loadEvents();
                } catch (error) {
                    errorBox.textContent = error.message;
                    errorBox.hidden = false;
                } finally {
                    saveButton.disabled = false;
                    saveButton.textContent = 'Simpan Jadwal';
                }
            });

            root.addEventListener('click', async (click) => {
                const clearFilterButton = click.target.closest('[data-clear-filter]');
                if (clearFilterButton) {
                    await clearScheduleFilter(clearFilterButton.dataset.clearFilter);
                    return;
                }

                const copyMeetingButton = click.target.closest('[data-action="copy-meeting-link"]');
                if (copyMeetingButton) {
                    await copyMeetingLink(copyMeetingButton);
                    return;
                }

                const eventButton = click.target.closest('[data-event-id]');
                if (eventButton && !click.target.closest('[data-action="edit-event"]')) {
                    const event = events.find((item) => String(item.id) === eventButton.dataset.eventId);
                    if (event) {
                        const selectedDate = eventButton.dataset.eventDate
                            || (eventOccursOnDate(event, selectedDateKey) ? selectedDateKey : eventDateKey(event));
                        const date = dateFromKey(selectedDate);
                        const periodChanged = (currentView === 'month' || currentView === 'agenda')
                            && (date.getMonth() !== currentDate.getMonth() || date.getFullYear() !== currentDate.getFullYear());
                        selectedDateKey = selectedDate;
                        currentDate = date;
                        expandedDayKeys.clear();
                        if (periodChanged) {
                            await loadEvents();
                        } else {
                            render();
                        }
                        showEvent(event);
                    }
                    return;
                }

                const action = click.target.closest('[data-action]')?.dataset.action;
                if (action === 'create-event') openForm();
                if (action === 'add-selected-event') openForm(null, selectedDateKey);
                if (action === 'create-at-time') {
                    const timeSlot = click.target.closest('[data-action="create-at-time"]');
                    const date = timeSlot.dataset.date;
                    const startMinute = Number(timeSlot.dataset.minute);
                    const dateTimeForMinute = (minute) => {
                        const dateTime = new Date(`${date}T00:00:00Z`);
                        dateTime.setUTCMinutes(minute);
                        const isoValue = dateTime.toISOString();

                        return `${isoValue.slice(0, 10)}T${isoValue.slice(11, 16)}`;
                    };

                    selectedDateKey = date;
                    currentDate = dateFromKey(date);
                    render();
                    openForm(null, date);
                    form.elements.starts_at.value = dateTimeForMinute(startMinute);
                    form.elements.ends_at.value = dateTimeForMinute(startMinute + 60);
                    setAllDayFields();
                    return;
                }
                if (action === 'select-date') {
                    const selectedDate = click.target.closest('[data-date]').dataset.date;
                    const date = dateFromKey(selectedDate);
                    const periodChanged = (currentView === 'month' || currentView === 'agenda')
                        && (date.getMonth() !== currentDate.getMonth() || date.getFullYear() !== currentDate.getFullYear());
                    selectedDateKey = selectedDate;
                    currentDate = date;
                    if (periodChanged) {
                        expandedDayKeys.clear();
                        await loadEvents();
                    } else {
                        render();
                    }
                    return;
                }
                if (action === 'toggle-day-overflow') {
                    const overflowButton = click.target.closest('[data-action="toggle-day-overflow"]');
                    const expansionKey = `${overflowButton.dataset.overflowKind}:${overflowButton.dataset.dayKey}`;
                    if (expandedDayKeys.has(expansionKey)) {
                        expandedDayKeys.delete(expansionKey);
                    } else {
                        expandedDayKeys.add(expansionKey);
                    }
                    render();
                    return;
                }
                if (action === 'close-form') formDialog.close();
                if (action === 'previous-period') {
                    if (currentView === 'month' || currentView === 'agenda') {
                        currentDate.setDate(1);
                        currentDate.setMonth(currentDate.getMonth() - 1);
                    } else {
                        currentDate.setDate(currentDate.getDate() - (currentView === 'week' ? 7 : 1));
                    }
                    expandedDayKeys.clear();
                    selectedDateKey = dateKey(currentDate);
                    await loadEvents();
                }
                if (action === 'next-period') {
                    if (currentView === 'month' || currentView === 'agenda') {
                        currentDate.setDate(1);
                        currentDate.setMonth(currentDate.getMonth() + 1);
                    } else {
                        currentDate.setDate(currentDate.getDate() + (currentView === 'week' ? 7 : 1));
                    }
                    expandedDayKeys.clear();
                    selectedDateKey = dateKey(currentDate);
                    await loadEvents();
                }
                if (action === 'today') {
                    currentDate = currentCalendarDate();
                    selectedDateKey = dateKey(currentDate);
                    expandedDayKeys.clear();
                    await loadEvents();
                }
                if (action === 'reset-filters') {
                    await resetFilters();
                }
                if (action === 'edit-event' && selectedEvent) openForm(selectedEvent);
                if (action === 'delete-event' && selectedEvent) {
                    deleteConfirmMessage.textContent = `Jadwal "${selectedEvent.title}" akan dibatalkan dan tidak lagi ditampilkan sebagai jadwal aktif.`;
                    deleteConfirmError.hidden = true;
                    deleteConfirmError.textContent = '';
                    deleteConfirmDialog.showModal();
                    return;
                }
                if (action === 'confirm-delete-event' && selectedEvent) {
                    confirmDeleteButton.disabled = true;
                    confirmDeleteButton.textContent = 'Membatalkan...';
                    try {
                        const response = await fetch(contextualUrl(root.dataset.deleteUrl.replace('__EVENT__', encodeURIComponent(selectedEvent.id))), {
                            method: 'DELETE',
                            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        });
                        if (!response.ok) throw new Error('Jadwal tidak dapat dibatalkan.');
                        deleteConfirmDialog.close();
                        eventDialog.close();
                        await loadEvents();
                    } catch (error) {
                        deleteConfirmError.textContent = error.message;
                        deleteConfirmError.hidden = false;
                    } finally {
                        confirmDeleteButton.disabled = false;
                        confirmDeleteButton.textContent = 'Batalkan Jadwal';
                    }
                }
            });

            document.querySelectorAll('[data-view]').forEach((button) => {
                button.addEventListener('click', async () => {
                    currentDate = dateFromKey(selectedDateKey);
                    currentView = button.dataset.view;
                    expandedDayKeys.clear();
                    document.querySelectorAll('[data-view]').forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
                    await loadEvents();
                });
            });
            [eventTypeFilter, scheduleStatusFilter, sourceFilter, syncFilter, rangeStartFilter, rangeEndFilter]
                .filter(Boolean)
                .forEach((filter) => filter.addEventListener('change', loadEvents));
            searchFilter.addEventListener('input', () => {
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(loadEvents, 250);
            });
            branchFilter?.addEventListener('change', () => {
                updateBranchQuery();
                loadEvents();
            });
            renderFilterParticipantResults();
            renderFilterParticipantSelected();
            if (creatorFilterResultsElement) {
                renderCreatorFilterResults();
                renderCreatorFilterSelected();
            }
            updateFilterIndicators();
            loadEvents();
        })();
    </script>
@endsection
