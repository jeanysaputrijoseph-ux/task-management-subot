@extends('layouts.dashboard')

@section('title', 'Audit Trail')

@section('content')
    <div class="dashboard-content audit-trail-page">
        <section class="welcome-card audit-trail-header" aria-labelledby="audit-trail-title">
            <div class="welcome-card__copy">
                <div class="welcome-card__title-row">
                    <h1 id="audit-trail-title"><span class="material-symbols-outlined" aria-hidden="true">history</span>Audit Trail</h1>
                </div>
            </div>
            <a class="button button--orange audit-trail-export" href="{{ route('audit-trail.export', $filters) }}">
                <span class="material-symbols-outlined" aria-hidden="true">download</span>
                Export CSV
            </a>
        </section>

        <form class="filter-panel card audit-trail-filters" method="GET" action="{{ route('audit-trail.index') }}" aria-label="Filter audit trail">
            <div class="audit-trail-filter-grid">
                <div class="audit-trail-search">
                    <label class="field-label" for="audit-q">Cari</label>
                    <input class="field-control" id="audit-q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="Pengguna, aktivitas, atau objek">
                </div>
                <div>
                    <label class="field-label" for="audit-start">Dari</label>
                    <input class="field-control" id="audit-start" name="start" type="date" value="{{ $filters['start'] ?? '' }}">
                </div>
                <div>
                    <label class="field-label" for="audit-end">Sampai</label>
                    <input class="field-control" id="audit-end" name="end" type="date" value="{{ $filters['end'] ?? '' }}">
                </div>
                @if (auth()->user()->isSuperAdmin())
                    <div>
                        <label class="field-label" for="audit-branch">Cabang</label>
                        <select class="field-control" id="audit-branch" name="branch">
                            <option value="">Semua Cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string) ($filters['branch'] ?? '') === (string) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div>
                    <label class="field-label" for="audit-category">Kategori</label>
                    <select class="field-control" id="audit-category" name="category">
                        <option value="">Semua Kategori</option>
                        @foreach (['auth' => 'Autentikasi', 'user' => 'Pengguna', 'branch' => 'Cabang', 'division' => 'Divisi', 'task' => 'Task', 'task_status' => 'Status', 'audit' => 'Export'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['category'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="field-label" for="audit-user">Pengguna</label>
                    <select class="field-control" id="audit-user" name="user">
                        <option value="">Semua Pengguna</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected((string) ($filters['user'] ?? '') === (string) $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="field-label" for="audit-role">Role</label>
                    <select class="field-control" id="audit-role" name="role">
                        <option value="">Semua Role</option>
                        @foreach (['super_admin' => 'Super Admin', 'branch_admin' => 'Admin Cabang', 'staff' => 'Karyawan'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['role'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="field-label" for="audit-result">Status</label>
                    <select class="field-control" id="audit-result" name="result">
                        <option value="">Semua Status</option>
                        @foreach (['success' => 'Berhasil', 'failed' => 'Gagal', 'denied' => 'Ditolak'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['result'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="field-label" for="audit-sort">Urutan</label>
                    <select class="field-control" id="audit-sort" name="sort">
                        <option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>Terbaru</option>
                        <option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>Terlama</option>
                    </select>
                </div>
            </div>
            <div class="audit-trail-filter-actions">
                <a class="reset-button" href="{{ route('audit-trail.index') }}"><span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Reset Filter</a>
                <button class="button button--orange audit-trail-apply" type="submit">Terapkan</button>
            </div>
        </form>

        <section class="card audit-trail-table-card" aria-labelledby="audit-trail-table-title">
            <div class="audit-trail-table-heading">
                <div>
                    <h2 id="audit-trail-table-title">Riwayat Aktivitas</h2>
                    <p>{{ number_format($logs->total()) }} log ditemukan</p>
                </div>
            </div>
            @if ($logs->isEmpty())
                <div class="audit-trail-empty">
                    <span class="material-symbols-outlined" aria-hidden="true">history</span>
                    <p>Belum ada aktivitas yang sesuai dengan filter.</p>
                </div>
            @else
                <div class="audit-trail-table-wrap">
                    <table class="audit-trail-table">
                        <thead>
                            <tr><th>Waktu</th><th>Pengguna</th><th>Role</th><th>Cabang</th><th>Aktivitas</th><th>Objek</th><th>Status</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                @php
                                    $initials = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($log->user?->name ?? 'Tanpa actor'), 0, 1));
                                    $roleLabels = [
                                        'super_admin' => 'Super Admin',
                                        'branch_admin' => 'Admin Cabang',
                                        'staff' => 'Karyawan',
                                    ];
                                @endphp
                                <tr>
                                    <td>{{ $log->created_at?->locale('id')->translatedFormat('d M Y, H:i') }}</td>
                                    <th scope="row">
                                        <span class="audit-trail-person">
                                            <span class="audit-trail-avatar" aria-hidden="true">{{ $initials }}</span>
                                            <span><strong>{{ $log->user?->name ?? 'Tanpa actor' }}</strong><small>{{ $log->user?->username ? '@'.$log->user->username : 'Tanpa nama pengguna' }}</small></span>
                                        </span>
                                    </th>
                                    <td><span class="audit-trail-role">{{ $log->actor_role ? ($roleLabels[$log->actor_role] ?? str_replace('_', ' ', ucfirst($log->actor_role))) : '-' }}</span></td>
                                    <td>{{ $log->branch?->name ?? '-' }}</td>
                                    <td>
                                        <span class="audit-trail-action">{{ str_replace(['.', '_'], [' / ', ' '], $log->action) }}</span>
                                        <small>{{ $log->description }}</small>
                                    </td>
                                    <td>{{ $log->object_type ? ucfirst(str_replace('_', ' ', $log->object_type)).($log->object_id ? ' #'.$log->object_id : '') : '-' }}</td>
                                    <td><span class="audit-trail-status audit-trail-status--{{ $log->result }}">{{ ucfirst($log->result) }}</span></td>
                                    <td>
                                        <details class="audit-trail-detail">
                                            <summary class="audit-trail-detail__button" aria-label="Lihat detail aktivitas">Lihat detail</summary>
                                            <div class="audit-trail-detail__panel">
                                                <dl>
                                                    <div><dt>Waktu</dt><dd>{{ $log->created_at?->locale('id')->translatedFormat('d M Y, H:i:s') }}</dd></div>
                                                    <div><dt>Actor</dt><dd>{{ $log->user?->name ?? 'Tanpa actor' }}</dd></div>
                                                    <div><dt>Role</dt><dd>{{ $log->actor_role ?? '-' }}</dd></div>
                                                    <div><dt>Cabang</dt><dd>{{ $log->branch?->name ?? '-' }}</dd></div>
                                                    <div><dt>Aktivitas</dt><dd>{{ $log->action }}</dd></div>
                                                    <div><dt>Objek</dt><dd>{{ $log->object_type ?? '-' }} {{ $log->object_id ? '#'.$log->object_id : '' }}</dd></div>
                                                    <div><dt>Hasil</dt><dd>{{ $log->result }}</dd></div>
                                                </dl>
                                                @if ($log->old_values)<div class="audit-trail-changes"><strong>Sebelum</strong><pre>{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>@endif
                                                @if ($log->new_values)<div class="audit-trail-changes"><strong>Sesudah</strong><pre>{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>@endif
                                                @if ($log->metadata)<div class="audit-trail-changes"><strong>Metadata</strong><pre>{{ json_encode($log->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>@endif
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <nav class="audit-trail-pagination" aria-label="Navigasi halaman audit trail">
                    <form class="audit-trail-page-size" method="GET" action="{{ route('audit-trail.index') }}">
                        <label for="audit-page-size">Baris per halaman</label>
                        @foreach ($filters as $filterKey => $filterValue)
                            @if (! in_array($filterKey, ['per_page', 'page'], true))
                                <input type="hidden" name="{{ $filterKey }}" value="{{ $filterValue }}">
                            @endif
                        @endforeach
                        <select id="audit-page-size" name="per_page" aria-label="Baris per halaman" onchange="this.form.submit()">
                            @foreach ($pageSizeOptions as $pageSize)
                                <option value="{{ $pageSize }}" @selected((int) ($filters['per_page'] ?? 20) === $pageSize)>{{ $pageSize }}</option>
                            @endforeach
                        </select>
                    </form>
                    <span>{{ $logs->firstItem() ?? 0 }}–{{ $logs->lastItem() ?? 0 }} dari {{ number_format($logs->total()) }} log</span>
                    <div class="audit-trail-pagination__buttons">
                        <a href="{{ $logs->previousPageUrl() ?? '#' }}" aria-label="Halaman sebelumnya" @if (! $logs->previousPageUrl()) aria-disabled="true" tabindex="-1" @endif>
                            <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
                        </a>
                        @php
                            $auditVisiblePages = array_values(array_unique(array_filter(
                                [1, $logs->currentPage() - 1, $logs->currentPage(), $logs->currentPage() + 1, $logs->lastPage()],
                                fn (int $page): bool => $page >= 1 && $page <= $logs->lastPage(),
                            )));
                            sort($auditVisiblePages);
                        @endphp
                        @foreach ($auditVisiblePages as $pageIndex => $page)
                            @if ($pageIndex > 0 && $page - $auditVisiblePages[$pageIndex - 1] > 1)
                                <span class="audit-trail-pagination__ellipsis" aria-hidden="true">…</span>
                            @endif
                            <a href="{{ $logs->url($page) }}" aria-label="Halaman {{ $page }}" @if ($page === $logs->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                        @endforeach
                        <a href="{{ $logs->nextPageUrl() ?? '#' }}" aria-label="Halaman berikutnya" @if (! $logs->nextPageUrl()) aria-disabled="true" tabindex="-1" @endif>
                            <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
                        </a>
                    </div>
                </nav>
            @endif
        </section>
    </div>
@endsection
