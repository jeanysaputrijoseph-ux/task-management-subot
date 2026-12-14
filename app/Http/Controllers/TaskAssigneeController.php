<?php

namespace App\Http\Controllers;

use App\Models\TaskAssignee;
use App\Models\User;
use App\Services\TaskAssignmentWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class TaskAssigneeController extends Controller
{
    public function updateDeadline(
        Request $request,
        TaskAssignee $assignment,
        TaskAssignmentWorkflowService $workflow,
    ): RedirectResponse {
        $this->authorizeAssignmentManagement($request, $assignment);
        $data = $request->validate([
            'deadline_at' => ['bail', 'required', 'date', function (string $attribute, mixed $value, \Closure $fail): void {
                if (Carbon::parse($value)->lt(now())) {
                    $fail('Tenggat waktu penugasan harus sekarang atau di masa mendatang.');
                }
            }],
        ]);

        $workflow->updateDeadline($assignment, Carbon::parse($data['deadline_at']), $request->user());

        return back()->with('status', 'Tenggat waktu penugasan berhasil diperbarui.');
    }

    public function reassign(
        Request $request,
        TaskAssignee $assignment,
        TaskAssignmentWorkflowService $workflow,
    ): RedirectResponse {
        $this->authorizeAssignmentManagement($request, $assignment);
        $data = $request->validate([
            'replacement_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
        ]);
        $replacement = User::query()->findOrFail($data['replacement_user_id']);

        $workflow->reassign($assignment, $replacement, $request->user());

        return back()->with('status', 'Penugasan berhasil dialihkan dan riwayat sebelumnya tetap tersimpan.');
    }

    public function cancel(
        Request $request,
        TaskAssignee $assignment,
        TaskAssignmentWorkflowService $workflow,
    ): RedirectResponse {
        $this->authorizeAssignmentManagement($request, $assignment);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $workflow->cancel($assignment, $data['reason'], $request->user());

        return back()->with('status', 'Penugasan berhasil dibatalkan.');
    }

    private function authorizeAssignmentManagement(Request $request, TaskAssignee $assignment): void
    {
        $user = $request->user();
        abort_unless(
            $user->isSuperAdmin()
                || ($user->isBranchAdmin()
                    && $user->branch_id
                    && (int) $assignment->branch_id === (int) $user->branch_id),
            403,
        );
    }
}
