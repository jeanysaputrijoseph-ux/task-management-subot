@props([
    'branches',
    'divisionOptions',
    'editingUser',
    'editingSuperAdmin',
    'selectedRole',
    'selectedBranch',
    'selectedDivision',
    'queryParameters',
    'returnBranch' => null,
])

<dialog class="dialog users-dialog" id="user-form-dialog" aria-labelledby="user-form-title">
    <form method="POST" action="{{ $editingUser ? route('users.update', ['user' => $editingUser->id] + $queryParameters) : route('users.store') }}" class="users-form">
        @csrf
        @if ($editingUser)
            @method('PUT')
            <input type="hidden" name="user_id" value="{{ $editingUser->id }}">
            <input type="hidden" name="user_form" value="edit">
        @else
            <input type="hidden" name="user_form" value="create">
        @endif
        @if ($returnBranch)
            <input type="hidden" name="return_branch_id" value="{{ $returnBranch->id }}">
        @endif
        <div class="dialog__header">
            <div>
                <h2 id="user-form-title">{{ $editingUser ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h2>
                @if ($editingUser)
                    <p>Perbarui profil dan informasi organisasi pengguna.</p>
                @endif
            </div>
            <button class="icon-button" type="button" data-close-dialog aria-label="Tutup formulir pengguna"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
        </div>
        <div class="dialog__body users-form-grid">
            <label class="form-field">Nama Lengkap
                <input name="name" value="{{ old('name', $editingUser?->name) }}" maxlength="80" required autocomplete="name" placeholder="Contoh: Budi Santoso">
                @error('name')<small class="users-field-error">{{ $message }}</small>@enderror
            </label>
            <label class="form-field">Nama Pengguna
                <input name="username" value="{{ old('username', $editingUser?->username) }}" maxlength="64" required autocomplete="username" placeholder="Contoh: budi.santoso">
                @error('username')<small class="users-field-error">{{ $message }}</small>@enderror
            </label>
            <label class="form-field users-form-field--full">Email
                <input name="email" type="email" value="{{ old('email', $editingUser?->email) }}" maxlength="255" required autocomplete="email" placeholder="nama@perusahaan.com">
                @error('email')<small class="users-field-error">{{ $message }}</small>@enderror
            </label>
            @if ($editingSuperAdmin)
                <input type="hidden" name="role" value="super_admin">
                <div class="form-field"><span>Peran</span><input value="Admin Super" disabled></div>
            @elseif (auth()->user()->isSuperAdmin())
                <label class="form-field">Peran
                    <select name="role" required data-user-role-select>
                        <option value="staff" @selected($selectedRole === 'staff')>Karyawan</option>
                        <option value="branch_admin" @selected($selectedRole === 'branch_admin')>Admin Cabang</option>
                    </select>
                    @error('role')<small class="users-field-error">{{ $message }}</small>@enderror
                </label>
            @else
                <input type="hidden" name="role" value="staff">
                <div class="form-field"><span>Peran</span><input value="Karyawan" disabled></div>
            @endif
            @if (! $editingSuperAdmin)
                @if (auth()->user()->isSuperAdmin())
                    <label class="form-field">Cabang
                        <select name="branch_id" required data-user-branch-select>
                            <option value="">Pilih cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" data-active="{{ $branch->is_active ? 'true' : 'false' }}" @disabled(! $branch->is_active && (string) $selectedBranch !== (string) $branch->id) @selected((string) $selectedBranch === (string) $branch->id)>{{ $branch->name }}@if (! $branch->is_active) · Nonaktif @endif</option>
                            @endforeach
                        </select>
                        @error('branch_id')<small class="users-field-error">{{ $message }}</small>@enderror
                    </label>
                @else
                    <input type="hidden" name="branch_id" value="{{ auth()->user()->branch_id }}">
                    <div class="form-field"><span>Cabang</span><input value="{{ auth()->user()->branch?->name }}" disabled></div>
                @endif
                <label class="form-field">Divisi
                    <select name="division_id" data-user-division-select data-selected-division="{{ $selectedDivision }}" @disabled(blank($selectedBranch)) @required($selectedRole === 'staff')>
                        <option value="">{{ filled($selectedBranch) ? 'Pilih divisi' : 'Pilih cabang terlebih dahulu' }}</option>
                    </select>
                    <template data-user-division-options>
                        @foreach ($divisionOptions as $division)
                            <option value="{{ $division->id }}" data-branch-id="{{ $division->branch_id }}" data-active="{{ $division->is_active ? 'true' : 'false' }}" data-existing="{{ $editingUser?->division_id === $division->id ? 'true' : 'false' }}">{{ $division->name }} · {{ $division->branch?->name }}@if (! $division->is_active) · Nonaktif @endif</option>
                        @endforeach
                    </template>
                    @error('division_id')<small class="users-field-error">{{ $message }}</small>@enderror
                </label>
            @else
                <div class="form-field"><span>Cabang</span><input value="—" disabled></div>
                <div class="form-field"><span>Divisi</span><input value="—" disabled></div>
            @endif
            <label class="form-field">Kata Sandi
                <input name="password" type="password" minlength="8" maxlength="12" @required(! $editingUser) autocomplete="new-password" placeholder="{{ $editingUser ? 'Kosongkan jika tidak ingin mengganti kata sandi' : '8-12 karakter' }}">
                @error('password')<small class="users-field-error">{{ $message }}</small>@enderror
            </label>
            <label class="form-field">Konfirmasi Kata Sandi
                <input name="password_confirmation" type="password" minlength="8" maxlength="12" @required(! $editingUser) autocomplete="new-password" placeholder="Ulangi kata sandi">
            </label>
        </div>
        <div class="dialog__footer">
            <button class="button button--subtle" type="button" data-close-dialog>Batal</button>
            <button class="button button--orange" type="submit" data-loading-label="Menyimpan...">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                <span>{{ $editingUser ? 'Simpan Perubahan' : 'Tambah Pengguna' }}</span>
            </button>
        </div>
    </form>
</dialog>
