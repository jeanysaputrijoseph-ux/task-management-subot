<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Division;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        return $this->userIndex($request);
    }

    public function show(Request $request, User $user): View
    {
        $user = $this->visibleUser($request->user(), $user->id);
        Gate::authorize('view', $user);

        return view('users.show', ['user' => $user->load(['branch', 'division'])]);
    }

    public function edit(Request $request, User $user): View
    {
        $user = $this->visibleUser($request->user(), $user->id);
        Gate::authorize('update', $user);

        return $this->userIndex($request, $user);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);
        $returnBranch = null;

        if ($request->has('return_branch_id')) {
            $returnBranchData = $request->validate([
                'return_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            ]);
            $returnBranch = Branch::query()->findOrFail((int) $returnBranchData['return_branch_id']);
            Gate::authorize('view', $returnBranch);
        }

        $data = $this->validatedUserData($request, $request->user());

        DB::transaction(function () use ($data, $request): void {
            $user = User::query()->create($data);
            $this->recordActivity(
                $request->user(),
                'user.created',
                'menambahkan pengguna '.$user->name,
                $user->branch_id,
                'user',
                $user->id,
                null,
                ['name' => $user->name, 'role' => $user->role, 'branch_id' => $user->branch_id, 'division_id' => $user->division_id],
            );
        });

        if ($returnBranch !== null) {
            return redirect()->route('branches.show', [
                'branch' => $returnBranch,
                'tab' => 'members',
            ])->with('status', 'Pengguna berhasil ditambahkan.');
        }

        return redirect()->route('users.index')->with('status', 'Pengguna berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $user = $this->visibleUser($request->user(), $user->id);
        Gate::authorize('update', $user);
        $data = $this->validatedUserData($request, $request->user(), $user);

        DB::transaction(function () use ($data, $request, $user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::authorize('update', $lockedUser);
            $oldValues = [
                'name' => $lockedUser->name,
                'role' => $lockedUser->role,
                'branch_id' => $lockedUser->branch_id,
                'division_id' => $lockedUser->division_id,
                'email' => $lockedUser->email,
            ];
            $lockedUser->update($data);
            $this->recordActivity(
                $request->user(),
                'user.updated',
                'memperbarui pengguna '.$lockedUser->name,
                $lockedUser->branch_id,
                'user',
                $lockedUser->id,
                $oldValues,
                [
                    'name' => $lockedUser->name,
                    'role' => $lockedUser->role,
                    'branch_id' => $lockedUser->branch_id,
                    'division_id' => $lockedUser->division_id,
                    'email' => $lockedUser->email,
                ],
            );
        });

        return redirect()->route('users.index', $request->query())->with('status', 'Data pengguna berhasil diperbarui.');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        $user = $this->visibleUser($request->user(), $user->id);
        Gate::authorize('toggleStatus', $user);

        DB::transaction(function () use ($request, $user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::authorize('toggleStatus', $lockedUser);

            if ($lockedUser->isSuperAdmin() && $lockedUser->is_active) {
                $this->ensureAnotherActiveSuperAdminExists();
            }

            $lockedUser->is_active = ! $lockedUser->is_active;
            $lockedUser->save();
            $status = $lockedUser->is_active ? 'diaktifkan' : 'dinonaktifkan';
            $this->recordActivity(
                $request->user(),
                'user.status_updated',
                'mengubah status pengguna '.$lockedUser->name.' menjadi '.$status,
                $lockedUser->branch_id,
                'user',
                $lockedUser->id,
                ['is_active' => ! $lockedUser->is_active],
                ['is_active' => $lockedUser->is_active],
            );
        });

        return redirect()->route('users.index', $request->query())->with('status', 'Status pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $user = $this->visibleUser($request->user(), $user->id);
        Gate::authorize('delete', $user);

        DB::transaction(function () use ($request, $user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::authorize('delete', $lockedUser);

            if ($lockedUser->isSuperAdmin() && $lockedUser->is_active) {
                $this->ensureAnotherActiveSuperAdminExists();
            }

            $lockedUser->delete();
            $this->recordActivity(
                $request->user(),
                'user.deleted',
                'menghapus pengguna '.$lockedUser->name,
                $lockedUser->branch_id,
                'user',
                $lockedUser->id,
                ['name' => $lockedUser->name, 'role' => $lockedUser->role, 'branch_id' => $lockedUser->branch_id],
                null,
            );
        });

        return redirect()->route('users.index', $request->query())->with('status', 'Pengguna berhasil dihapus.');
    }

    private function userIndex(Request $request, ?User $editingUser = null): View
    {
        $actor = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', Rule::in(['super_admin', 'branch_admin', 'staff'])],
            'branch' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'division' => ['nullable', 'integer', Rule::exists('divisions', 'id')],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50])],
        ]);
        $filters = array_merge([
            'q' => '',
            'role' => '',
            'branch' => '',
            'division' => '',
            'status' => '',
            'per_page' => 10,
        ], array_filter($filters, fn (mixed $value): bool => $value !== null));

        $visibleUsers = $this->visibleUsers($actor);
        $metrics = [
            'total' => (clone $visibleUsers)->count(),
            'active' => (clone $visibleUsers)->where('is_active', true)->count(),
            'inactive' => (clone $visibleUsers)->where('is_active', false)->count(),
            'roles' => (clone $visibleUsers)->distinct()->count('role'),
        ];
        $usersQuery = (clone $visibleUsers)->with(['branch:id,name', 'division:id,name']);

        if ($filters['q'] !== '') {
            $search = $filters['q'];
            $usersQuery->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        if ($filters['role'] !== '') {
            $usersQuery->where('role', $filters['role']);
        }

        if ($filters['branch'] !== '') {
            $usersQuery->where('branch_id', $filters['branch']);
        }

        if ($filters['division'] !== '') {
            $usersQuery->where('division_id', $filters['division']);
        }

        if ($filters['status'] !== '') {
            $usersQuery->where('is_active', $filters['status'] === 'active');
        }

        $branches = Branch::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'code', 'is_active']);
        $divisionsQuery = Division::query()
            ->with('branch:id,name')
            ->when($actor->isBranchAdmin(), fn (Builder $query): Builder => $query->where('branch_id', $actor->branch_id));
        $divisions = (clone $divisionsQuery)->orderBy('name')->orderBy('id')->get();
        $divisionOptionsQuery = Division::query()
            ->with('branch:id,name')
            ->where(function (Builder $query) use ($editingUser): void {
                $query->where('is_active', true);
                if ($editingUser?->division_id !== null) {
                    $query->orWhereKey($editingUser->division_id);
                }
            })
            ->whereHas('branch', function (Builder $query) use ($editingUser): void {
                $query->where('is_active', true);
                if ($editingUser?->branch_id !== null) {
                    $query->orWhereKey($editingUser->branch_id);
                }
            })
            ->when($actor->isBranchAdmin(), fn (Builder $query): Builder => $query->where('branch_id', $actor->branch_id));
        $divisionOptions = $divisionOptionsQuery->orderBy('name')->orderBy('id')->get();
        $roleOptions = $actor->isSuperAdmin()
            ? ['super_admin' => 'Admin Super', 'branch_admin' => 'Admin Cabang', 'staff' => 'Karyawan']
            : ['staff' => 'Karyawan'];

        return view('users.index', [
            'users' => $usersQuery->orderBy('name')->orderBy('id')->paginate((int) $filters['per_page'])->withQueryString(),
            'metrics' => $metrics,
            'filters' => $filters,
            'branches' => $branches,
            'divisions' => $divisions,
            'divisionOptions' => $divisionOptions,
            'roleOptions' => $roleOptions,
            'editingUser' => $editingUser,
            'queryParameters' => array_filter($filters, fn (mixed $value): bool => $value !== '' && $value !== null),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedUserData(Request $request, User $actor, ?User $user = null): array
    {
        $isBranchAdmin = $actor->isBranchAdmin();
        $isExistingSuperAdmin = $user?->isSuperAdmin() ?? false;
        $roleOptions = $isBranchAdmin
            ? ['staff']
            : ($isExistingSuperAdmin ? ['super_admin'] : ['branch_admin', 'staff']);

        $branchRules = $isBranchAdmin
            ? [
                'required',
                'integer',
                Rule::in([$actor->branch_id]),
                Rule::exists('branches', 'id')->where(
                    fn ($query) => $query->where(fn ($query) => $query
                        ->where('is_active', true)
                        ->orWhere('id', $user?->branch_id ?? 0)),
                ),
            ]
            : ($isExistingSuperAdmin
                ? ['prohibited']
                : [
                    'required',
                    'integer',
                    Rule::exists('branches', 'id')->where(
                        fn ($query) => $query->where(fn ($query) => $query
                            ->where('is_active', true)
                            ->orWhere('id', $user?->branch_id ?? 0)),
                    ),
                ]);
        $divisionRules = ['prohibited'];

        if (! $isExistingSuperAdmin) {
            $divisionRule = Rule::exists('divisions', 'id')->where(
                fn ($query) => $query->where(fn ($query) => $query
                    ->where(fn ($query) => $query
                        ->where('branch_id', $request->input('branch_id'))
                        ->where('is_active', true))
                    ->orWhere(fn ($query) => $query
                        ->where('id', $user?->division_id ?? 0)
                        ->where('branch_id', $user?->branch_id ?? 0))),
            );
            $divisionRules = [
                $request->input('role') === 'branch_admin' ? 'nullable' : 'required',
                'integer',
                $divisionRule,
            ];
        }
        $usernameRule = Rule::unique('users', 'username');
        $emailRule = Rule::unique('users', 'email');

        if ($user !== null) {
            $usernameRule->ignore($user);
            $emailRule->ignore($user);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'max:64', $usernameRule],
            'email' => ['required', 'email', 'max:255', $emailRule],
            'role' => ['required', Rule::in($roleOptions)],
            'branch_id' => $branchRules,
            'division_id' => $divisionRules,
            'password' => [$user === null ? 'required' : 'nullable', 'string', 'min:8', 'max:12', 'confirmed'],
        ], [
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 12 karakter.',
        ]);

        if ($user !== null && blank($data['password'])) {
            unset($data['password']);
        }

        return $data;
    }

    private function visibleUser(User $actor, int $userId): User
    {
        return $this->visibleUsers($actor)->findOrFail($userId);
    }

    private function visibleUsers(User $actor): Builder
    {
        $query = User::query();

        if ($actor->isSuperAdmin()) {
            return $query;
        }

        if ($actor->isBranchAdmin()) {
            return $query->where('role', 'staff')->where('branch_id', $actor->branch_id);
        }

        return $query->whereRaw('1 = 0');
    }

    private function ensureAnotherActiveSuperAdminExists(): void
    {
        $activeSuperAdmins = User::query()
            ->where('role', 'super_admin')
            ->where('is_active', true)
            ->lockForUpdate()
            ->get(['id']);

        if ($activeSuperAdmins->count() <= 1) {
            throw ValidationException::withMessages([
                'account' => 'Akun Admin Super aktif terakhir tidak dapat dinonaktifkan atau dihapus.',
            ]);
        }
    }

    private function recordActivity(
        User $actor,
        string $action,
        string $description,
        ?int $branchId,
        ?string $objectType = null,
        ?int $objectId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): void {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'branch_id' => $branchId,
            'actor_role' => $actor->role,
            'object_type' => $objectType,
            'object_id' => $objectId,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'result' => 'success',
        ]);
    }
}
