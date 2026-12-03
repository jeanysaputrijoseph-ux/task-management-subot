<div class="users-row-actions">
    <button class="button button--slate" type="button" aria-label="Lihat detail pengguna {{ $user->name }}" data-action="view-user-details" data-url="{{ route('users.show', ['user' => $user->id] + $queryParameters) }}">Lihat</button>
    @can('update', $user)
        <a class="button button--primary-blue" href="{{ route('users.edit', ['user' => $user->id] + $queryParameters) }}" aria-label="Ubah pengguna {{ $user->name }}" data-preserve-users-scroll>Ubah</a>
    @endcan
    @can('toggleStatus', $user)
        <button
            class="button button--amber"
            type="button"
            data-action="confirm-user-action"
            data-method="PATCH"
            data-url="{{ route('users.status', ['user' => $user->id] + $queryParameters) }}"
            data-user-name="{{ $user->name }}"
            data-action-kind="{{ $user->is_active ? 'deactivate' : 'activate' }}"
        >{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
    @endcan
    @can('delete', $user)
        <button
            class="button button--danger"
            type="button"
            data-action="confirm-user-action"
            data-method="DELETE"
            data-url="{{ route('users.destroy', ['user' => $user->id] + $queryParameters) }}"
            data-user-name="{{ $user->name }}"
            data-action-kind="delete"
        >Hapus</button>
    @endcan
</div>
