<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_assignees', function (Blueprint $table): void {
            if (! Schema::hasColumn('task_assignees', 'deadline_at')) {
                $table->dateTime('deadline_at')->nullable();
            }
            if (! Schema::hasColumn('task_assignees', 'completed_at')) {
                $table->dateTime('completed_at')->nullable();
            }
            if (! Schema::hasColumn('task_assignees', 'completion_deadline_at')) {
                $table->dateTime('completion_deadline_at')->nullable();
            }
            if (! Schema::hasColumn('task_assignees', 'lifecycle_status')) {
                $table->string('lifecycle_status', 16)->default('active');
            }
            if (! Schema::hasColumn('task_assignees', 'lifecycle_ended_at')) {
                $table->dateTime('lifecycle_ended_at')->nullable();
            }
            if (! Schema::hasColumn('task_assignees', 'history_tracking_started_at')) {
                $table->dateTime('history_tracking_started_at')->nullable();
            }
            if (! Schema::hasColumn('task_assignees', 'baseline_task_status_id')) {
                $table->foreignId('baseline_task_status_id')->nullable();
            }
            if (! Schema::hasColumn('task_assignees', 'baseline_workflow_category')) {
                $table->string('baseline_workflow_category', 24)->nullable();
            }
            if (! Schema::hasColumn('task_assignees', 'baseline_deadline_at')) {
                $table->dateTime('baseline_deadline_at')->nullable();
            }
            if (! Schema::hasForeignKey('task_assignees', 'task_assignees_baseline_task_status_id_foreign')) {
                $table->foreign('baseline_task_status_id', 'task_assignees_baseline_task_status_id_foreign')
                    ->references('id')
                    ->on('task_statuses')
                    ->nullOnDelete();
            }
            if (! Schema::hasIndex('task_assignees', 'task_assignees_task_user_lifecycle_index')) {
                $table->index(['task_id', 'user_id', 'lifecycle_status'], 'task_assignees_task_user_lifecycle_index');
            }
            if (Schema::hasIndex('task_assignees', 'task_assignees_task_id_user_id_unique')) {
                $table->dropUnique('task_assignees_task_id_user_id_unique');
            }
            if (! Schema::hasIndex('task_assignees', 'task_assignees_branch_lifecycle_created_index')) {
                $table->index(['branch_id', 'lifecycle_status', 'created_at'], 'task_assignees_branch_lifecycle_created_index');
            }
            if (! Schema::hasIndex('task_assignees', 'task_assignees_deadline_lifecycle_index')) {
                $table->index(['deadline_at', 'lifecycle_status'], 'task_assignees_deadline_lifecycle_index');
            }
        });

        if (! Schema::hasTable('reporting_metadata')) {
            Schema::create('reporting_metadata', function (Blueprint $table): void {
                $table->unsignedTinyInteger('id')->primary();
                $table->dateTime('history_tracking_started_at');
            });
        }
        $trackingStartedAt = DB::table('reporting_metadata')->where('id', 1)->value('history_tracking_started_at');
        if ($trackingStartedAt === null) {
            $trackingStartedAt = now();
            DB::table('reporting_metadata')->insertOrIgnore([
                'id' => 1,
                'history_tracking_started_at' => $trackingStartedAt,
            ]);
        }

        DB::table('task_assignees')
            ->whereNull('history_tracking_started_at')
            ->orderBy('id')
            ->chunkById(500, function ($assignments) use ($trackingStartedAt): void {
                $tasks = DB::table('tasks')->whereIn('id', $assignments->pluck('task_id'))->get(['id', 'due_at'])->keyBy('id');
                $statuses = DB::table('task_statuses')->whereIn('id', $assignments->pluck('task_status_id'))->get(['id', 'progress'])->keyBy('id');

                foreach ($assignments as $assignment) {
                    $deadlineAt = $tasks->get($assignment->task_id)?->due_at;
                    $workflowCategory = $statuses->get($assignment->task_status_id)?->progress;

                    DB::table('task_assignees')->where('id', $assignment->id)->update([
                        'deadline_at' => $deadlineAt,
                        'baseline_deadline_at' => $deadlineAt,
                        'baseline_task_status_id' => $assignment->task_status_id,
                        'baseline_workflow_category' => $workflowCategory,
                        'history_tracking_started_at' => $trackingStartedAt,
                    ]);
                }
            });

        if (! Schema::hasTable('task_assignee_status_histories')) {
            Schema::create('task_assignee_status_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('task_assignee_id')->constrained()->cascadeOnDelete();
                $table->foreignId('previous_task_status_id')->nullable()->constrained('task_statuses')->nullOnDelete();
                $table->foreignId('new_task_status_id')->nullable()->constrained('task_statuses')->nullOnDelete();
                $table->string('previous_status_name', 80)->nullable();
                $table->string('new_status_name', 80);
                $table->string('previous_workflow_category', 24)->nullable();
                $table->string('new_workflow_category', 24);
                $table->dateTime('deadline_at')->nullable();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('changed_at');
                $table->timestamps();
                $table->index(['task_assignee_id', 'changed_at'], 'task_assignee_status_history_time_index');
                $table->index(['new_workflow_category', 'changed_at'], 'task_assignee_status_category_time_index');
            });
        }

        if (! Schema::hasTable('task_assignee_deadline_histories')) {
            Schema::create('task_assignee_deadline_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('task_assignee_id')->constrained()->cascadeOnDelete();
                $table->dateTime('previous_deadline_at')->nullable();
                $table->dateTime('new_deadline_at')->nullable();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('changed_at');
                $table->timestamps();
                $table->index(['task_assignee_id', 'changed_at'], 'task_assignee_deadline_history_time_index');
                $table->index(['new_deadline_at', 'changed_at'], 'task_assignee_deadline_history_deadline_index');
            });
        }

        if (! Schema::hasTable('task_assignee_reassignments')) {
            Schema::create('task_assignee_reassignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('task_assignee_id')->constrained()->cascadeOnDelete();
                $table->foreignId('new_task_assignee_id')->constrained('task_assignees')->cascadeOnDelete();
                $table->foreignId('previous_assignee_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('new_assignee_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('changed_at');
                $table->timestamps();
                $table->index(['task_assignee_id', 'changed_at'], 'task_assignee_reassignment_time_index');
            });
        }

        if (! Schema::hasTable('task_assignee_cancellations')) {
            Schema::create('task_assignee_cancellations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('task_assignee_id')->constrained()->cascadeOnDelete();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('reason');
                $table->dateTime('cancelled_at');
                $table->timestamps();
                $table->index(['task_assignee_id', 'cancelled_at'], 'task_assignee_cancellation_time_index');
                $table->index('cancelled_at');
            });
        }
    }

    public function down(): void
    {
        $hasReassignedDuplicates = DB::table('task_assignees')
            ->whereNotNull('user_id')
            ->select('task_id', 'user_id')
            ->groupBy('task_id', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasReassignedDuplicates) {
            throw new LogicException('Assignment reporting cannot be rolled back while reassignment history contains repeated assignees.');
        }

        Schema::dropIfExists('task_assignee_cancellations');
        Schema::dropIfExists('task_assignee_reassignments');
        Schema::dropIfExists('task_assignee_deadline_histories');
        Schema::dropIfExists('task_assignee_status_histories');
        Schema::dropIfExists('reporting_metadata');

        Schema::table('task_assignees', function (Blueprint $table): void {
            $table->dropIndex('task_assignees_task_user_lifecycle_index');
            $table->dropIndex('task_assignees_branch_lifecycle_created_index');
            $table->dropIndex('task_assignees_deadline_lifecycle_index');
            $table->dropForeign(['baseline_task_status_id']);
            $table->dropColumn([
                'deadline_at',
                'completed_at',
                'completion_deadline_at',
                'lifecycle_status',
                'lifecycle_ended_at',
                'history_tracking_started_at',
                'baseline_task_status_id',
                'baseline_workflow_category',
                'baseline_deadline_at',
            ]);
            $table->unique(['task_id', 'user_id'], 'task_assignees_task_id_user_id_unique');
        });
    }
};
