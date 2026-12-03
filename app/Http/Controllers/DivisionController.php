<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Division;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DivisionController extends Controller
{
    public function create(Branch $branch): View
    {
        Gate::authorize('manageDivisions', $branch);
        abort_unless($branch->is_active, 403);

        return view('branches.divisions.form', [
            'branch' => $branch,
            'division' => null,
        ]);
    }

    public function store(Request $request, Branch $branch): RedirectResponse
    {
        Gate::authorize('manageDivisions', $branch);
        abort_unless($branch->is_active, 403);
        $data = $this->validatedDivisionData($request, $branch);

        DB::transaction(function () use ($data, $request, $branch): void {
            $lockedBranch = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            Gate::authorize('manageDivisions', $lockedBranch);
            abort_unless($lockedBranch->is_active, 403);
            $division = $lockedBranch->divisions()->create($data);
            $this->recordActivity(
                $request->user(),
                $lockedBranch,
                $division,
                'division.created',
                'Membuat divisi '.$division->name.' pada cabang '.$lockedBranch->name,
                null,
                $this->activityValues($division),
            );
        });

        return redirect()->route('branches.show', ['branch' => $branch, 'tab' => 'divisions'])
            ->with('status', 'Divisi berhasil ditambahkan.');
    }

    public function edit(Branch $branch, Division $division): View
    {
        Gate::authorize('manageDivisions', $branch);

        return view('branches.divisions.form', [
            'branch' => $branch,
            'division' => $division,
        ]);
    }

    public function update(Request $request, Branch $branch, Division $division): RedirectResponse
    {
        Gate::authorize('manageDivisions', $branch);
        $data = $this->validatedDivisionData($request, $branch, $division);

        DB::transaction(function () use ($data, $request, $branch, $division): void {
            $lockedBranch = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            Gate::authorize('manageDivisions', $lockedBranch);
            $lockedDivision = $lockedBranch->divisions()->lockForUpdate()->findOrFail($division->id);
            abort_unless($lockedBranch->is_active || $lockedDivision->is_active, 403);
            $oldValues = $this->activityValues($lockedDivision);
            $lockedDivision->update($data);

            $this->recordActivity(
                $request->user(),
                $lockedBranch,
                $lockedDivision,
                'division.updated',
                'Memperbarui divisi '.$lockedDivision->name.' pada cabang '.$lockedBranch->name,
                $oldValues,
                $this->activityValues($lockedDivision),
            );
        });

        return redirect()->route('branches.show', ['branch' => $branch, 'tab' => 'divisions'])
            ->with('status', 'Informasi divisi berhasil diperbarui.');
    }

    public function updateStatus(Request $request, Branch $branch, Division $division): RedirectResponse
    {
        Gate::authorize('manageDivisions', $branch);

        DB::transaction(function () use ($request, $branch, $division): void {
            $lockedBranch = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            Gate::authorize('manageDivisions', $lockedBranch);
            $lockedDivision = $lockedBranch->divisions()->lockForUpdate()->findOrFail($division->id);
            abort_unless($lockedBranch->is_active || $lockedDivision->is_active, 403);
            $oldValues = $this->activityValues($lockedDivision);
            $lockedDivision->is_active = ! $lockedDivision->is_active;
            $lockedDivision->save();
            $status = $lockedDivision->is_active ? 'diaktifkan' : 'dinonaktifkan';

            $this->recordActivity(
                $request->user(),
                $lockedBranch,
                $lockedDivision,
                'division.status_updated',
                'Mengubah status divisi '.$lockedDivision->name.' menjadi '.$status,
                $oldValues,
                $this->activityValues($lockedDivision),
            );
        });

        return back()->with('status', 'Status divisi berhasil diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedDivisionData(Request $request, Branch $branch, ?Division $division = null): array
    {
        abort_unless(
            $branch->is_active || $division?->is_active || ! $request->boolean('is_active'),
            403,
        );

        $request->merge(['name' => trim((string) $request->input('name'))]);
        $uniqueName = Rule::unique('divisions', 'name')
            ->where(fn (QueryBuilder $query): QueryBuilder => $query->where('branch_id', $branch->id));

        if ($division !== null) {
            $uniqueName->ignore($division);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', $uniqueName],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $data['is_active'] = $data['is_active'] ?? ($division?->is_active ?? true);

        return $data;
    }

    /**
     * @return array<string, string|bool|null>
     */
    private function activityValues(Division $division): array
    {
        return [
            'name' => $division->name,
            'description' => $division->description,
            'is_active' => $division->is_active,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordActivity(
        User $actor,
        Branch $branch,
        Division $division,
        string $action,
        string $description,
        ?array $oldValues,
        ?array $newValues,
    ): void {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'branch_id' => $branch->id,
            'object_type' => 'division',
            'object_id' => $division->id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }
}
