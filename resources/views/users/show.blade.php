@extends('layouts.dashboard')

@section('title', 'Detail Pengguna')

@section('content')
    @php
        $profileInitial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($user->name), 0, 1));
    @endphp

    <div class="dashboard-content users-page users-details-page" data-user-management>
        <section class="users-details-shell" aria-label="Detail pengguna">
            <header class="dialog__header users-details-shell__header">
                <div>
                    <h1>Detail Pengguna</h1>
                    <p>{{ $user->name }}</p>
                </div>
                <div class="task-detail-header-actions">
                    <div class="task-detail-actions">
                        @can('update', $user)
                            <a class="button button--primary-blue task-detail-header-action" href="{{ route('users.edit', $user) }}" aria-label="Ubah pengguna" title="Ubah pengguna">
                                <span class="material-symbols-outlined" aria-hidden="true">edit</span>
                            </a>
                        @endcan
                        @can('delete', $user)
                            <button
                                class="button button--danger task-detail-header-action"
                                type="button"
                                data-action="confirm-user-action"
                                data-method="DELETE"
                                data-url="{{ route('users.destroy', $user) }}"
                                data-user-name="{{ $user->name }}"
                                data-action-kind="delete"
                                aria-label="Hapus Pengguna"
                                title="Hapus Pengguna"
                            >
                                <span class="material-symbols-outlined" aria-hidden="true">delete</span>
                            </button>
                        @endcan
                    </div>
                    <a class="icon-button users-details-close task-detail-header-action" href="{{ route('users.index') }}" aria-label="Kembali ke manajemen pengguna" title="Kembali ke manajemen pengguna">
                        <span class="material-symbols-outlined" aria-hidden="true">close</span>
                    </a>
                </div>
            </header>

            <div class="users-details-card grid grid-cols-1 md:grid-cols-2">
                <div class="users-details-card__identity flex flex-col pb-5 md:pb-0">
                    <span class="users-avatar users-avatar--large" aria-hidden="true">{{ $profileInitial }}</span>
                    <div><h2>{{ $user->name }}</h2><p>{{ $user->username ? '@'.$user->username : 'Nama pengguna belum tersedia' }}</p></div>
                    <span class="users-status-badge {{ $user->is_active ? 'is-active' : 'is-inactive' }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                </div>
                <aside class="task-detail-metadata users-details-metadata min-w-0 self-start" aria-label="Informasi pengguna">
                    <h3>Informasi pengguna</h3>
                    <dl class="users-detail-grid grid grid-cols-1 gap-0">
                        <div class="border-b border-slate-200 py-3"><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                        <div class="border-b border-slate-200 py-3"><dt>Cabang</dt><dd>{{ $user->branch?->name ?? '—' }}</dd></div>
                        <div class="border-b border-slate-200 py-3"><dt>Peran</dt><dd>{{ ['super_admin' => 'Admin Super', 'branch_admin' => 'Admin Cabang', 'staff' => 'Karyawan'][$user->role] ?? $user->role }}</dd></div>
                        <div class="border-b border-slate-200 py-3"><dt>Divisi</dt><dd>{{ $user->division?->name ?? '—' }}</dd></div>
                        <div class="py-3"><dt>Tanggal pembuatan akun</dt><dd>{{ $user->created_at?->format('d M Y, H:i') ?? '—' }}</dd></div>
                    </dl>
                </aside>
            </div>
        </section>
    </div>

    @can('delete', $user)
        <dialog class="dialog dialog--compact users-confirm-dialog" id="user-confirm-dialog" aria-labelledby="user-confirm-title">
            <form id="user-confirm-form" method="POST">
                @csrf
                <input id="user-confirm-method" type="hidden" name="_method" value="DELETE">
                <div class="dialog__header">
                    <div class="users-confirm-dialog__heading">
                        <span class="material-symbols-outlined task-confirm-dialog__icon users-confirm-dialog__icon" aria-hidden="true">warning</span>
                        <div>
                            <span class="dialog__eyebrow">KONFIRMASI</span>
                            <h2 id="user-confirm-title">Hapus pengguna?</h2>
                            <p id="user-confirm-message"></p>
                        </div>
                    </div>
                    <button class="icon-button users-confirm-dialog__close" type="button" data-close-dialog aria-label="Tutup dialog konfirmasi"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
                </div>
                <p class="users-confirm-dialog__delete-message" id="user-confirm-delete-message"></p>
                <div class="dialog__footer">
                    <button class="button button--subtle users-confirm-dialog__cancel" type="button" data-close-dialog>Batal</button>
                    <button class="button button--orange users-confirm-dialog__submit" type="submit" data-loading-label="Menghapus...">Hapus Pengguna</button>
                </div>
            </form>
        </dialog>
    @endcan
@endsection
