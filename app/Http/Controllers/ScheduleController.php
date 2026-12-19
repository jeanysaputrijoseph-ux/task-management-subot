<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CalendarConnection;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Services\CalendarEventService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'branch_id' => $user->isSuperAdmin()
                ? ['nullable', 'integer', Rule::exists('branches', 'id')]
                : ['prohibited'],
        ]);
        $branches = $user->isSuperAdmin()
            ? Branch::query()->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('schedule.index', [
            'branches' => $branches,
            'connection' => CalendarConnection::query()->where('user_id', $user->id)->first(),
            'selectedBranchId' => $user->isSuperAdmin() ? ($filters['branch_id'] ?? null) : $user->branch_id,
            'contextBranch' => null,
            'timezone' => config('app.timezone'),
            'isSuperAdmin' => $user->isSuperAdmin(),
            'canFilterCreator' => $user->isSuperAdmin() || $user->isBranchAdmin(),
        ]);
    }

    public function branch(Request $request, Branch $branch, CalendarEventService $events): View
    {
        $this->authorizeBranchContext($request, $branch, $events, 'view_branch_schedule');
        $user = $request->user();
        $branchScheduleMetrics = $this->branchScheduleMetrics($branch);

        return view('schedule.index', [
            'branches' => collect(),
            'connection' => CalendarConnection::query()->where('user_id', $user->id)->first(),
            'branchScheduleMetrics' => $branchScheduleMetrics,
            'selectedBranchId' => $branch->id,
            'contextBranch' => $branch,
            'timezone' => config('app.timezone'),
            'isSuperAdmin' => $user->isSuperAdmin(),
            'canFilterCreator' => $user->isSuperAdmin() || $user->isBranchAdmin(),
        ]);
    }

    /**
     * @return array{total: int, upcoming: int, this_month: int, participants: int}
     */
    private function branchScheduleMetrics(Branch $branch): array
    {
        $now = now();
        $today = $now->toDateString();
        $monthStart = $now->copy()->startOfMonth()->toDateString();
        $monthEnd = $now->copy()->endOfMonth()->toDateString();
        $eventMetrics = CalendarEvent::query()
            ->where(function (Builder $events) use ($branch): void {
                $events->where('branch_id', $branch->id)
                    ->orWhere('is_all_branches', true)
                    ->orWhereHas('branches', fn (Builder $branches): Builder => $branches->whereKey($branch->id));
            })
            ->whereNull('cancelled_at')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN (is_all_day = ? AND end_date >= ?) OR (is_all_day = ? AND ends_at >= ?) THEN 1 ELSE 0 END), 0) as upcoming',
                [true, $today, false, $now],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN (is_all_day = ? AND start_date BETWEEN ? AND ?) OR (is_all_day = ? AND starts_at BETWEEN ? AND ?) THEN 1 ELSE 0 END), 0) as this_month',
                [true, $monthStart, $monthEnd, false, $now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            )
            ->first();
        $participantCount = DB::table('calendar_event_user as participants')
            ->join('calendar_events as events', 'events.id', '=', 'participants.calendar_event_id')
            ->where(function (QueryBuilder $events) use ($branch): void {
                $events->where('events.branch_id', $branch->id)
                    ->orWhere('events.is_all_branches', true)
                    ->orWhereExists(function ($branches) use ($branch): void {
                        $branches->selectRaw('1')
                            ->from('calendar_event_branch')
                            ->whereColumn('calendar_event_branch.calendar_event_id', 'events.id')
                            ->where('calendar_event_branch.branch_id', $branch->id);
                    });
            })
            ->whereNull('events.cancelled_at')
            ->distinct()
            ->count('participants.user_id');

        return [
            'total' => (int) $eventMetrics->total,
            'upcoming' => (int) $eventMetrics->upcoming,
            'this_month' => (int) $eventMetrics->this_month,
            'participants' => $participantCount,
        ];
    }

    public function participants(Request $request, CalendarEventService $events): JsonResponse
    {
        $branchContext = $this->branchContext($request, $events, 'search_schedule_participants');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'include_current' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $query = User::query()
            ->where('is_active', true)
            ->when(
                ! (bool) ($filters['include_current'] ?? false),
                fn ($query) => $query->where('id', '!=', $user->id),
            )
            ->when(! $user->isSuperAdmin(), function ($query) use ($user): void {
                if ($user->isBranchAdmin()) {
                    $query->whereNotNull('branch_id');

                    return;
                }

                if ($user->branch_id === null) {
                    $query->where('role', 'super_admin');

                    return;
                }

                $query->where(function (Builder $participants) use ($user): void {
                    $participants->where('branch_id', $user->branch_id)
                        ->orWhere('role', 'super_admin');
                });
            })
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters): void {
                $search = '%'.mb_strtolower(trim($filters['q'])).'%';
                $query->where(function (Builder $matches) use ($search): void {
                    $matches->whereRaw('LOWER(name) LIKE ?', [$search])
                        ->orWhereRaw('LOWER(username) LIKE ?', [$search])
                        ->orWhereHas('branch', fn (Builder $branch) => $branch->whereRaw('LOWER(name) LIKE ?', [$search]));
                });
            })
            ->with(['branch:id,name', 'division:id,name'])
            ->orderBy('name')
            ->orderBy('id');

        $participants = $query->paginate(
            20,
            ['id', 'name', 'username', 'branch_id', 'division_id'],
            'page',
            $filters['page'] ?? 1,
        );

        return response()->json([
            'data' => $participants->getCollection()->map(static fn (User $participant): array => [
                'id' => $participant->id,
                'name' => $participant->name,
                'username' => $participant->username,
                'branch' => $participant->branch?->name,
                'division' => $participant->division?->name,
            ])->values(),
            'meta' => [
                'current_page' => $participants->currentPage(),
                'last_page' => $participants->lastPage(),
            ],
        ]);
    }

    public function creators(Request $request, CalendarEventService $events): JsonResponse
    {
        $user = $request->user();
        $branchContext = $this->branchContext($request, $events, 'search_schedule_creators');
        abort_unless($user->isSuperAdmin() || $user->isBranchAdmin(), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $visibleCreatorIds = CalendarEvent::query()
            ->visibleTo($user, $branchContext)
            ->whereNotNull('created_by')
            ->select('created_by')
            ->distinct();
        $query = User::withTrashed()
            ->when(
                ! $user->isSuperAdmin() || $branchContext !== null,
                fn ($query) => $query->whereIn('id', $visibleCreatorIds),
            )
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters): void {
                $search = '%'.$filters['q'].'%';
                $query->where(function ($matches) use ($search): void {
                    $matches->where('name', 'like', $search)
                        ->orWhere('username', 'like', $search);
                });
            })
            ->with('branch:id,name')
            ->orderBy('name')
            ->orderBy('id');

        $creators = $query->paginate(
            20,
            ['id', 'name', 'username', 'branch_id'],
            'page',
            $filters['page'] ?? 1,
        );

        return response()->json([
            'data' => $creators->getCollection()->map(static fn (User $creator): array => [
                'id' => $creator->id,
                'name' => $creator->name,
                'username' => $creator->username,
                'branch' => $creator->branch?->name,
            ])->values(),
            'meta' => [
                'current_page' => $creators->currentPage(),
                'last_page' => $creators->lastPage(),
            ],
        ]);
    }

    private function branchContext(Request $request, CalendarEventService $events, string $attemptedAction): ?Branch
    {
        $filters = $request->validate([
            'branch_context_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
        ]);

        if (! isset($filters['branch_context_id'])) {
            return null;
        }

        $branch = Branch::query()->findOrFail($filters['branch_context_id']);
        $this->authorizeBranchContext($request, $branch, $events, $attemptedAction);

        return $branch;
    }

    private function authorizeBranchContext(
        Request $request,
        Branch $branch,
        CalendarEventService $events,
        string $attemptedAction,
    ): void {
        if (Gate::forUser($request->user())->allows('view', $branch)) {
            return;
        }

        $events->recordAccessDenied($request->user(), $branch, null, $attemptedAction);
        Gate::authorize('view', $branch);
    }
}
