@extends('layouts.dashboard')

@section('title', 'Manajemen Tugas')

@section('content')
    <div
        class="dashboard-content task-page"
        id="task-management"
        data-task-management
        data-current-user-id="{{ auth()->id() }}"
        data-current-user-name="{{ auth()->user()->name }}"
        data-current-user-role="{{ auth()->user()->role }}"
        data-current-branch-id="{{ auth()->user()->branch_id }}"
        data-current-branch-name="{{ $currentBranchName }}"
        data-base-url="{{ url('/tasks') }}"
        data-data-url="{{ route('tasks.data') }}"
        data-export-url="{{ route('tasks.export') }}"
    >
        <section class="welcome-card task-page__heading" aria-labelledby="task-page-title">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1 id="task-page-title">Manajemen Tugas</h1>
                    <p class="welcome-card__meta">
                        <span class="material-symbols-outlined" aria-hidden="true">assignment</span>
                        Kelola penugasan dan pantau progres cabang.
                    </p>
                </div>
            </div>
            <div class="task-page__actions">
                <button class="button button--subtle task-export-button" type="button" data-action="export-tasks">
                    <span class="material-symbols-outlined" aria-hidden="true">download</span>
                    <span>Ekspor PDF</span>
                </button>
                @if (auth()->user()->isSuperAdmin() || (auth()->user()->role === 'branch_admin' && auth()->user()->branch_id) || auth()->user()->role === 'staff')
                    <button class="button button--orange welcome-card__action task-page__create-button" type="button" data-action="open-task-form">
                        <span class="material-symbols-outlined" aria-hidden="true">add_task</span>
                        <span>Buat Tugas Baru</span>
                    </button>
                @endif
            </div>
        </section>

        <p class="task-feedback" id="task-feedback" role="status" aria-live="polite" hidden></p>

        <section class="kpi-grid" aria-label="Ringkasan tugas">
            <button class="metric-card task-kpi" type="button" data-kpi-filter="all">
                <span class="metric-card__top"><span>Total Tugas</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">assignment</span></span>
                <span class="metric-card__value" data-kpi-value="all">—</span>
                <span class="metric-card__detail">Semua status</span>
                <span class="metric-card__footer">Klik untuk melihat tugas<span aria-hidden="true">→</span></span>
            </button>
            <button class="metric-card task-kpi" type="button" data-kpi-filter="todo">
                <span class="metric-card__top"><span>Belum Dikerjakan</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">pending_actions</span></span>
                <span class="metric-card__value" data-kpi-value="todo">—</span>
                <span class="metric-card__detail">Menunggu penanggung jawab</span>
                <span class="metric-card__footer">Klik untuk melihat tugas<span aria-hidden="true">→</span></span>
            </button>
            <button class="metric-card metric-card--blue task-kpi" type="button" data-kpi-filter="in_progress">
                <span class="metric-card__top"><span>Sedang Dikerjakan</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">autorenew</span></span>
                <span class="metric-card__value" data-kpi-value="in_progress">—</span>
                <span class="metric-card__detail">Aktif dikerjakan</span>
                <span class="metric-card__footer">Klik untuk melihat tugas<span aria-hidden="true">→</span></span>
            </button>
            <button class="metric-card task-kpi" type="button" data-kpi-filter="completed">
                <span class="metric-card__top"><span>Selesai</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">task_alt</span></span>
                <span class="metric-card__value" data-kpi-value="completed">—</span>
                <span class="metric-card__detail">Selesai</span>
                <span class="metric-card__footer">Klik untuk melihat tugas<span aria-hidden="true">→</span></span>
            </button>
        </section>

        <section class="task-overdue-banner" id="task-overdue-banner" aria-live="polite">
            <span class="material-symbols-outlined" aria-hidden="true">warning</span>
            <div><strong data-overdue-count>—</strong><span> tugas melewati tenggat waktu</span><small>Gunakan filter untuk meninjau tugas yang membutuhkan tindak lanjut.</small></div>
            <button class="button button--orange" type="button" data-kpi-filter="overdue">Lihat Semua Tugas Terlambat</button>
        </section>

        <section class="task-filter-panel" aria-label="Filter tugas">
            <form class="task-filter-form filter-panel card" id="task-filters">
                <div class="task-filter-group task-filter-group--search filter-panel__select">
                    <label class="task-filter-label field-label" for="task-search">Cari Tugas</label>
                    <div class="task-search">
                        <span class="material-symbols-outlined" aria-hidden="true">search</span>
                        <input id="task-search" type="search" placeholder="Cari nama tugas atau kode (#TSK)..." autocomplete="off">
                    </div>
                </div>
                <div class="task-filter-group task-filter-group--date-range filter-panel__select">
                    <span class="task-filter-label field-label">Rentang Tenggat Waktu</span>
                    <div class="task-filter-date-range" role="group" aria-label="Rentang tenggat waktu">
                        <span class="material-symbols-outlined task-filter-date-range__icon" aria-hidden="true">date_range</span>
                        <label class="task-filter-date-range__input">
                            <span class="sr-only">Tenggat dari tanggal</span>
                            <input id="task-filter-start" type="date" aria-label="Tenggat dari tanggal">
                        </label>
                        <span class="task-filter-date-range__separator" aria-hidden="true">–</span>
                        <label class="task-filter-date-range__input">
                            <span class="sr-only">Tenggat sampai tanggal</span>
                            <input id="task-filter-end" type="date" aria-label="Tenggat sampai tanggal">
                        </label>
                    </div>
                </div>
                @if (auth()->user()->isSuperAdmin())
                    <label class="task-filter-field filter-panel__select">
                        <span class="task-filter-label field-label">Cabang Operasional</span>
                        <select id="task-filter-branch" class="field-control" aria-label="Filter cabang"><option value="all">Semua Cabang</option></select>
                    </label>
                @endif
                @if (auth()->user()->isSuperAdmin() || auth()->user()->isBranchAdmin())
                    <label class="task-filter-field filter-panel__select">
                        <span class="task-filter-label field-label">Divisi Tim</span>
                        <select id="task-filter-division" class="field-control" aria-label="Filter divisi"><option value="all">Semua Divisi</option></select>
                    </label>
                @endif
                <label class="task-filter-field filter-panel__select">
                    <span class="task-filter-label field-label">Penanggung Jawab</span>
                    <select id="task-filter-assignee" class="field-control" aria-label="Filter penanggung jawab"><option value="all">Semua penanggung jawab</option></select>
                </label>
                <label class="task-filter-field filter-panel__select">
                    <span class="task-filter-label field-label">Tenggat Waktu</span>
                    <select id="task-filter-deadline" class="field-control" aria-label="Filter tenggat waktu">
                        <option value="all">Semua Tenggat</option>
                        <option value="overdue">Terlambat</option>
                        <option value="today">Hari Ini</option>
                        <option value="next-7-days">7 Hari ke Depan</option>
                        <option value="no-deadline">Tanpa Tenggat</option>
                    </select>
                </label>
                <label class="task-filter-field filter-panel__select">
                    <span class="task-filter-label field-label">Prioritas</span>
                    <select id="task-filter-priority" class="field-control" aria-label="Filter prioritas">
                        <option value="all">Semua Prioritas</option>
                        <option value="low">Rendah</option>
                        <option value="medium">Sedang</option>
                        <option value="high">Tinggi</option>
                    </select>
                </label>
                <button class="task-reset-button reset-button" type="reset" data-action="reset-task-filters">
                    <span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Atur Ulang Filter
                </button>
                <div class="task-filter-summary">
                    <div><span>Filter Aktif:</span><span id="task-active-filters">Semua tugas</span></div>
                    <p id="task-result-summary" aria-live="polite"></p>
                </div>
            </form>
        </section>

        <div class="task-status-tabs-wrap">
            <nav class="task-status-tabs" aria-label="Filter status tugas">
                <button type="button" class="is-active" data-status-tab="all" aria-pressed="true">Semua</button>
                @foreach ($statuses as $status)
                    <button type="button" style="--status-color: {{ $status->color }}" data-status-tab="{{ $status->slug }}" aria-pressed="false"><span class="task-status-tabs__dot" aria-hidden="true"></span>{{ $status->name }}</button>
                @endforeach
                <button type="button" data-status-tab="overdue" aria-pressed="false">Terlambat</button>
            </nav>
        </div>

        <section class="card task-results-card" id="tasks" aria-label="Daftar tugas">
            <div class="task-table-wrap">
                <table class="task-table">
                    <thead>
                        <tr>
                            <th scope="col">Tugas &amp; Referensi</th>
                            <th scope="col">Ditugaskan ke</th>
                            <th scope="col">Cabang</th>
                            <th scope="col">Divisi</th>
                            <th scope="col">Tenggat</th>
                            <th scope="col">Prioritas</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="task-table-body"></tbody>
                </table>
            </div>
            <div class="task-mobile-list" id="task-mobile-list">            </div>
            <div class="task-loading" id="task-loading" role="status">
                <span class="task-loading__spinner" aria-hidden="true"></span>
                Memuat tugas dari basis data…
            </div>
            <div class="task-empty" id="task-empty" hidden></div>
            <div class="task-pagination" id="task-pagination" hidden>
                <label for="task-page-size">Baris per halaman</label>
                <select id="task-page-size" aria-label="Baris per halaman">
                    <option value="6">6</option>
                    <option value="10">10</option>
                    <option value="20">20</option>
                </select>
                <span id="task-page-summary"></span>
                <div class="task-pagination__buttons" id="task-pagination-buttons" aria-label="Navigasi halaman"></div>
            </div>
        </section>

        <noscript><p class="form-errors" role="alert">Aktifkan JavaScript untuk memuat dan mengelola tugas.</p></noscript>
    </div>

    @push('dialogs')
        <dialog class="dialog task-dialog" id="create-task-dialog" aria-labelledby="task-form-title">
            <form id="task-form" data-task-form enctype="multipart/form-data" novalidate>
                <div class="dialog__header">
                    <div><h2 id="task-form-title">Buat Tugas Baru</h2></div>
                    <button class="icon-button" type="button" data-close-dialog aria-label="Tutup">
                        <span class="material-symbols-outlined" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="dialog__body">
                    <div class="task-form-layout">
                        <div class="task-form-main">
                            <label class="form-field" for="task-title">Nama tugas
                                <input id="task-title" name="title" maxlength="120" required>
                            </label>
                            <div class="form-field">
                                <label for="task-description-editor">Deskripsi (opsional)</label>
                                <div class="task-rich-editor" data-rich-text-editor>
                                    <div class="task-rich-editor__toolbar" role="toolbar" aria-label="Pemformatan deskripsi">
                                        <button type="button" data-editor-command="bold" aria-label="Tebalkan teks" title="Tebalkan teks"><strong>B</strong></button>
                                        <button type="button" data-editor-command="italic" aria-label="Miringkan teks" title="Miringkan teks"><em>I</em></button>
                                        <button type="button" data-editor-command="insertUnorderedList" aria-label="Buat daftar bullet" title="Buat daftar bullet"><span aria-hidden="true">•</span> Daftar</button>
                                        <button type="button" data-editor-command="insertOrderedList" aria-label="Buat daftar bernomor" title="Buat daftar bernomor"><span aria-hidden="true">1.</span> Daftar Bernomor</button>
                                    </div>
                                    <div id="task-description-editor" class="task-rich-editor__content" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Deskripsi tugas" data-rich-text-content data-placeholder="Tulis deskripsi tugas..."></div>
                                </div>
                                <textarea name="description" rows="3" maxlength="5000" data-rich-text-source hidden></textarea>
                            </div>
                            <div class="form-field">
                                <label for="task-attachment">Lampiran (opsional)</label>
                                <div class="file-upload" data-file-upload>
                                    <input class="file-upload__input" id="task-attachment" name="attachment" type="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv" data-file-input data-max-size="5242880" tabindex="-1" aria-hidden="true">
                                    <button class="file-upload__dropzone" type="button" data-file-select aria-controls="task-attachment" aria-describedby="task-attachment-help">
                                        <span class="material-symbols-outlined" aria-hidden="true">cloud_upload</span>
                                        <span>Seret File ke sini atau <strong>Pilih File</strong></span>
                                    </button>
                                    <div class="file-upload__selected" data-file-selected role="status" aria-live="polite" hidden></div>
                                    <p class="task-form-error" data-file-error role="alert" hidden></p>
                                </div>
                                <small id="task-attachment-help">PDF, JPG, PNG, DOCX, XLSX, atau CSV; maksimal 5 MB. File disimpan privat di server.</small>
                            </div>
                        </div>
                        <div class="task-form-settings">
                            @if (auth()->user()->role === 'staff')
                                <p class="task-form-note">Tugas ini akan diberikan kepada akun Anda.</p>
                            @else
                                <div class="form-field assignee-picker" data-assignee-picker data-assignee-search-url="{{ route('tasks.assignees') }}">
                                    <label for="task-assignee-search">Penerima tugas</label>
                                    <div class="assignee-picker__control">
                                        <input id="task-assignee-search" type="search" placeholder="Cari nama, nama pengguna, cabang, atau divisi…" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="task-assignee-results" aria-describedby="task-assignee-help" data-assignee-search>
                                        <div class="assignee-picker__selected" data-assignee-selected aria-live="polite"></div>
                                        <div class="assignee-picker__results" id="task-assignee-results" role="listbox" aria-label="Pilih penerima tugas" aria-multiselectable="true" hidden data-assignee-results></div>
                                        <select class="assignee-picker__native" name="assignee_ids[]" multiple size="5" required aria-describedby="task-assignee-help" data-assignee-options></select>
                                    </div>
                                    <small id="task-assignee-help">Pilih satu atau beberapa penerima. Nama, nama pengguna, cabang, dan divisi mengikuti profil akun.</small>
                                </div>
                            @endif
                            <label class="form-field" for="task-due">Tenggat Waktu
                                <input id="task-due" name="due_at" type="datetime-local" required>
                            </label>
                            <label class="form-field" for="task-priority">Prioritas
                                <span class="task-priority-select" data-priority-select data-priority="low">
                                    <span class="task-priority-select__dot" aria-hidden="true"></span>
                                    <select id="task-priority" name="priority" required>
                                        <option value="low">Rendah</option>
                                        <option value="medium">Sedang</option>
                                        <option value="high">Tinggi</option>
                                    </select>
                                </span>
                            </label>
                            <label class="form-field" for="task-status">Status Task
                                <select id="task-status" name="status" required data-task-initial-status>
                                    @foreach ($statuses as $status)
                                        <option value="{{ $status->slug }}" @selected($status->slug === $defaultTaskStatus)>{{ $status->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="form-field" for="task-attachment-url">Link Lampiran (opsional)
                                <input id="task-attachment-url" name="attachment_url" type="url" maxlength="2048" placeholder="https://..." autocomplete="url">
                            </label>
                        </div>
                        <p class="task-form-error" id="task-form-error" role="alert" hidden></p>
                    </div>
                </div>
                <div class="dialog__footer">
                    <button class="button button--subtle" type="button" data-close-dialog>Batal</button>
                    <button class="button button--orange" type="submit" id="task-form-submit">Simpan Tugas</button>
                </div>
            </form>
        </dialog>

        <dialog class="dialog task-dialog task-detail-dialog" id="task-detail-dialog" aria-labelledby="task-detail-title">
            <div class="dialog__header">
                <div class="task-detail-heading">
                    <span class="dialog__eyebrow" id="task-detail-code"></span>
                    <div class="task-detail-heading__main">
                        <h2 id="task-detail-title">Detail Tugas</h2>
                        <div class="task-detail-header-badges" id="task-detail-badges"></div>
                    </div>
                </div>
                <div class="task-detail-header-actions">
                    <div class="task-detail-actions" id="task-detail-actions"></div>
                    <button class="icon-button task-detail-close-button" type="button" data-close-dialog aria-label="Tutup">
                        <span class="material-symbols-outlined" aria-hidden="true">close</span>
                    </button>
                </div>
            </div>
            <div class="dialog__body" id="task-detail-content"></div>
        </dialog>

        <dialog class="dialog task-confirm-dialog" id="task-confirm-dialog" aria-labelledby="task-confirm-title">
            <form method="dialog">
                <div class="dialog__header">
                    <div class="task-confirm-dialog__heading">
                        <span class="material-symbols-outlined task-confirm-dialog__icon" aria-hidden="true">warning</span>
                        <div>
                            <span class="dialog__eyebrow">KONFIRMASI</span>
                            <h2 id="task-confirm-title">Arsipkan tugas?</h2>
                        </div>
                    </div>
                </div>
                <p id="task-confirm-message"></p>
                <div class="dialog__footer">
                    <button class="button button--outline-neutral" value="cancel">Batal</button>
                    <button class="button button--danger" type="button" data-confirm-delete>Ya, Arsipkan</button>
                </div>
            </form>
        </dialog>
    @endpush
@endsection
