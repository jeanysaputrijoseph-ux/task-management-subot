<div class="users-row-actions">
    <a class="button button--subtle" href="{{ route('users.show', ['user' => $user->id] + $queryParameters) }}" aria-label="View details for {{ $user->name }}">View</a>
    @can('update', $user)
        <a class="button button--subtle" href="{{ route('users.edit', ['user' => $user->id] + $queryParameters) }}" aria-label="Edit {{ $user->name }}">Edit</a>
    @endcan
    @can('toggleStatus', $user)
        <button
            class="button {{ $user->is_active ? 'button--subtle' : 'button--orange' }}"
            type="button"
            data-action="confirm-user-action"
            data-method="PATCH"
            data-url="{{ route('users.status', ['user' => $user->id] + $queryParameters) }}"
            data-user-name="{{ $user->name }}"
            data-action-kind="{{ $user->is_active ? 'deactivate' : 'activate' }}"
        >{{ $user->is_active ? 'Deactivate' : 'Activate' }}</button>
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
        >Delete</button>
    @endcan
</div>
