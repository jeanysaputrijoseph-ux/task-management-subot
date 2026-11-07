@extends('layouts.dashboard')

@section('title', 'Task Management')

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
        <section class="welcome-card task-page__heading">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1>Task Management</h1>
                    <span class="task-data-badge"><span aria-hidden="true"></span> Database operasional</span>
                </div>
                <p class="welcome-card__meta">
                    <span class="material-symbols-outlined" aria-hidden="true">assignment</span>
                    Kelola penugasan dan pantau progres pekerjaan seluruh cabang.
                </p>
            </div>
            <div class="task-page__actions">
                <button class="button button--subtle task-export-button" type="button" data-action="export-tasks">
                    <span class="material-symbols-outlined" aria-hidden="true">download</span>
                    <span>Export CSV</span>
                </button>
                @if (auth()->user()->isSuperAdmin() || (auth()->user()->role === 'branch_admin' && auth()->user()->branch_id))
                    <button class="button button--orange" type="button" data-action="open-task-form">
                        <span class="material-symbols-outlined" aria-hidden="true">add_task</span>
                        <span>Buat Task</span>
                    </button>
                @endif
            </div>
        </section>

        <p class="task-feedback" id="task-feedback" role="status" aria-live="polite" hidden></p>

        <section class="kpi-grid" aria-label="Ringkasan task">
            <button class="metric-card task-kpi" type="button" data-kpi-filter="all">
                <span class="metric-card__top"><span>Total Tasks</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">assignment</span></span>
                <span class="metric-card__value" data-kpi-value="all">—</span>
                <span class="metric-card__detail">Semua status</span>
                <span class="metric-card__footer">Klik untuk melihat tugas<span aria-hidden="true">→</span></span>
            </button>
            <button class="metric-card task-kpi" type="button" data-kpi-filter="todo">
                <span class="metric-card__top"><span>To Do</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">pending_actions</span></span>
                <span class="metric-card__value" data-kpi-value="todo">—</span>
                <span class="metric-card__detail">Menunggu PIC</span>
                <span class="metric-card__footer">Klik untuk melihat tugas<span aria-hidden="true">→</span></span>
            </button>
            <button class="metric-card metric-card--blue task-kpi" type="button" data-kpi-filter="in_progress">
                <span class="metric-card__top"><span>In Progress</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">autorenew</span></span>
                <span class="metric-card__value" data-kpi-value="in_progress">—</span>
                <span class="metric-card__detail">Aktif dikerjakan</span>
                <span class="metric-card__footer">Klik untuk melihat tugas<span aria-hidden="true">→</span></span>
            </button>
            <button class="metric-card task-kpi" type="button" data-kpi-filter="completed">
                <span class="metric-card__top"><span>Done</span><span class="material-symbols-outlined metric-card__icon" aria-hidden="true">task_alt</span></span>
                <span class="metric-card__value" data-kpi-value="completed">—</span>
                <span class="metric-card__detail">Selesai</span>
                <span class="metric-card__footer">Klik untuk melihat tugas<span aria-hidden="true">→</span></span>
            </button>
        </section>

        <section class="task-overdue-banner" id="task-overdue-banner" aria-live="polite">
            <span class="material-symbols-outlined" aria-hidden="true">warning</span>
            <div><strong data-overdue-count>—</strong><span> tugas melewati tenggat waktu</span><small>Gunakan filter untuk meninjau tugas yang membutuhkan tindak lanjut.</small></div>
            <button class="button button--orange" type="button" data-kpi-filter="overdue">Lihat Semua Overdue</button>
        </section>

        <section class="task-filter-panel card" aria-label="Filter task">
            <form class="task-filter-form" id="task-filters">
                <label class="task-search">
                    <span class="material-symbols-outlined" aria-hidden="true">search</span>
                    <span class="sr-only">Cari task</span>
                    <input id="task-search" type="search" placeholder="Cari nama tugas atau kode (#TSK)..." autocomplete="off">
                </label>
                <label class="task-filter-field">
                    <span class="sr-only">Status</span>
                    <select id="task-filter-status" aria-label="Filter status"><option value="all">Semua Status</option></select>
                </label>
                <label class="task-filter-field">
                    <span class="sr-only">Cabang</span>
                    <select id="task-filter-branch" aria-label="Filter cabang"><option value="all">Semua Cabang</option></select>
                </label>
                <label class="task-filter-field">
                    <span class="sr-only">Divisi</span>
                    <select id="task-filter-division" aria-label="Filter divisi"><option value="all">Semua Divisi</option></select>
                </label>
                <label class="task-filter-field">
                    <span class="sr-only">Penanggung jawab</span>
                    <select id="task-filter-assignee" aria-label="Filter penanggung jawab"><option value="all">Semua PIC</option></select>
                </label>
                <label class="task-filter-field">
                    <span class="sr-only">Tenggat waktu</span>
                    <select id="task-filter-deadline" aria-label="Filter tenggat waktu">
                        <option value="all">Semua Tenggat</option>
                        <option value="overdue">Terlambat</option>
                        <option value="today">Hari Ini</option>
                        <option value="next-7-days">7 Hari ke Depan</option>
                        <option value="no-deadline">Tanpa Tenggat</option>
                    </select>
                </label>
                <div class="task-filter-dates">
                    <label for="task-filter-start">Dari</label>
                    <input id="task-filter-start" type="date" aria-label="Tenggat dari tanggal">
                    <label for="task-filter-end">Sampai</label>
                    <input id="task-filter-end" type="date" aria-label="Tenggat sampai tanggal">
                </div>
                <button class="task-reset-button" type="reset" data-action="reset-task-filters">
                    <span class="material-symbols-outlined" aria-hidden="true">restart_alt</span> Reset Filter
                </button>
            </form>
            <div class="task-filter-summary">
                <div><span>Filter Aktif:</span><span id="task-active-filters">Semua task</span></div>
                <p id="task-result-summary" aria-live="polite"></p>
            </div>
        </section>

        <nav class="task-status-tabs" aria-label="Filter status task">
            <button type="button" class="is-active" data-status-tab="all" aria-pressed="true">Semua</button>
            <button type="button" data-status-tab="todo" aria-pressed="false">To Do</button>
            <button type="button" data-status-tab="in_progress" aria-pressed="false">In Progress</button>
            <button type="button" data-status-tab="completed" aria-pressed="false">Done</button>
            <button type="button" data-status-tab="overdue" aria-pressed="false">Terlambat</button>
        </nav>

        <section class="card task-results-card" id="tasks" aria-label="Daftar task">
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
                            <th scope="col"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody id="task-table-body"></tbody>
                </table>
            </div>
            <div class="task-mobile-list" id="task-mobile-list"></div>
            <div class="task-loading" id="task-loading" role="status">
                <span class="task-loading__spinner" aria-hidden="true"></span>
                Memuat task dari database…
            </div>
            <div class="task-empty" id="task-empty" hidden>
                <span class="material-symbols-outlined" aria-hidden="true">search_off</span>
                <strong>Tidak ada task yang cocok.</strong>
                <span>Ubah filter atau reset untuk melihat semua task.</span>
            </div>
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

        <noscript><p class="form-errors" role="alert">Aktifkan JavaScript untuk memuat dan mengelola task.</p></noscript>
    </div>

    @push('dialogs')
        <dialog class="dialog task-dialog" id="create-task-dialog" aria-labelledby="task-form-title">
            <form id="task-form" novalidate>
                <div class="dialog__header">
                    <div><span class="dialog__eyebrow">TASK OPERASIONAL</span><h2 id="task-form-title">Buat Task Baru</h2></div>
                    <button class="icon-button" type="button" data-close-dialog aria-label="Tutup">×</button>
                </div>
                <div class="dialog__body task-form-grid">
                    <label class="form-field task-form-field--full">Nama task<input name="title" maxlength="120" required></label>
                    <label class="form-field task-form-field--full">Deskripsi<textarea name="description" rows="3" maxlength="1000"></textarea></label>
                    <label class="form-field">Cabang<input name="branch" maxlength="255" list="task-branch-options" required><datalist id="task-branch-options"></datalist></label>
                    <label class="form-field">Divisi<input name="division" maxlength="255" list="task-division-options" required><datalist id="task-division-options"></datalist></label>
                    <label class="form-field">Penanggung jawab<select name="assigneeId"></select></label>
                    <label class="form-field">Tenggat<input name="dueAt" type="datetime-local"></label>
                    <label class="form-field">Status<select name="status" required></select></label>
                    <label class="form-field">Prioritas<select name="priority" required></select></label>
                    <p class="task-form-error task-form-field--full" id="task-form-error" role="alert" hidden></p>
                    <p class="task-form-note task-form-field--full">Perubahan disimpan ke database operasional.</p>
                </div>
                <div class="dialog__footer">
                    <button class="button button--subtle" type="button" data-close-dialog>Batal</button>
                    <button class="button button--orange" type="submit" id="task-form-submit">Simpan Task</button>
                </div>
            </form>
        </dialog>

        <dialog class="dialog task-dialog task-detail-dialog" id="task-detail-dialog" aria-labelledby="task-detail-title">
            <div class="dialog__header">
                <div><span class="dialog__eyebrow" id="task-detail-code"></span><h2 id="task-detail-title">Detail Task</h2></div>
                <button class="icon-button" type="button" data-close-dialog aria-label="Tutup">×</button>
            </div>
            <div class="dialog__body" id="task-detail-content"></div>
        </dialog>

        <dialog class="dialog task-confirm-dialog" id="task-confirm-dialog" aria-labelledby="task-confirm-title">
            <form method="dialog">
                <div class="dialog__header"><div><span class="dialog__eyebrow">KONFIRMASI</span><h2 id="task-confirm-title">Hapus task?</h2></div></div>
                <p id="task-confirm-message"></p>
                <div class="dialog__footer">
                    <button class="button button--subtle" value="cancel">Batal</button>
                    <button class="button button--danger" type="button" data-confirm-delete>Ya, Hapus</button>
                </div>
            </form>
        </dialog>
    @endpush
@endsection
