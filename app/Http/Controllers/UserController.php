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
        $data = $this->validatedUserData($request, $request->user());
        $divisionName = $data['division'] ?? null;
        unset($data['division']);

        DB::transaction(function () use ($data, $divisionName, $request): void {
            $data['division_id'] = Division::query()->firstOrCreate(['name' => $divisionName])->id;
            $user = User::query()->create($data);
            $this->recordActivity($request->user(), 'user.created', 'menambahkan pengguna '.$user->name);
        });

        return redirect()->route('users.index')->with('status', 'Pengguna berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $user = $this->visibleUser($request->user(), $user->id);
        Gate::authorize('update', $user);
        $data = $this->validatedUserData($request, $request->user(), $user);
        $divisionName = $data['division'] ?? null;
        unset($data['division']);

        DB::transaction(function () use ($data, $divisionName, $request, $user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::authorize('update', $lockedUser);
            if ($divisionName !== null) {
                $data['division_id'] = Division::query()->firstOrCreate(['name' => $divisionName])->id;
            }
            $lockedUser->update($data);
            $this->recordActivity($request->user(), 'user.updated', 'memperbarui pengguna '.$lockedUser->name);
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
            $this->recordActivity($request->user(), 'user.status_updated', 'mengubah status pengguna '.$lockedUser->name.' menjadi '.$status);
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
            $this->recordActivity($request->user(), 'user.deleted', 'menghapus pengguna '.$lockedUser->name);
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
        ], $filters);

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

        $branches = Branch::query()->orderBy('name')->get(['id', 'name']);
        $divisions = Division::query()->orderBy('name')->get(['id', 'name']);
        $roleOptions = $actor->isSuperAdmin()
            ? ['super_admin' => 'Super Admin', 'branch_admin' => 'Admin Cabang', 'staff' => 'Karyawan']
            : ['staff' => 'Karyawan'];

        return view('users.index', [
            'users' => $usersQuery->orderBy('name')->orderBy('id')->paginate((int) $filters['per_page'])->withQueryString(),
            'metrics' => $metrics,
            'filters' => $filters,
            'branches' => $branches,
            'divisions' => $divisions,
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
            ? ['required', 'integer', Rule::in([$actor->branch_id])]
            : ($isExistingSuperAdmin
                ? ['prohibited']
                : ['required', 'integer', Rule::exists('branches', 'id')]);
        $divisionRules = $isExistingSuperAdmin
            ? ['prohibited']
            : ['required', 'string', 'max:255'];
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
            'division' => $divisionRules,
            'password' => [$user === null ? 'required' : 'nullable', 'string', 'min:12', 'confirmed'],
        ]);

        if ($user !== null && blank($data['password'])) {
            unset($data['password']);
        }

        if (isset($data['division'])) {
            $data['division'] = trim($data['division']);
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
                'account' => 'Akun Super Admin aktif terakhir tidak dapat dinonaktifkan atau dihapus.',
            ]);
        }
    }

    private function recordActivity(User $actor, string $action, string $description): void
    {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'action' => $action,
            'description' => $description,
        ]);
    }
}
