<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_statuses', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 48)->unique();
            $table->string('name', 80);
            $table->string('progress', 24);
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        DB::table('task_statuses')->insert([
            ['slug' => 'todo', 'name' => 'Belum Dikerjakan', 'progress' => 'todo', 'is_default' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['slug' => 'in_progress', 'name' => 'Sedang Dikerjakan', 'progress' => 'in_progress', 'is_default' => true, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['slug' => 'completed', 'name' => 'Selesai', 'progress' => 'completed', 'is_default' => true, 'sort_order' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::create('task_assignees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('task_status_id')->constrained('task_statuses')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('division_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['task_id', 'user_id']);
            $table->index(['user_id', 'task_status_id']);
            $table->index(['branch_id', 'task_id']);
        });

        Schema::create('task_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size');
            $table->timestamps();
            $table->index(['task_id', 'created_at']);
        });

        Schema::table('task_comments', function (Blueprint $table): void {
            $table->foreignId('task_assignee_id')->nullable()
                ->after('task_id')
                ->constrained('task_assignees')
                ->cascadeOnDelete();
            $table->index(['task_assignee_id', 'created_at']);
        });

        $statusIds = DB::table('task_statuses')->pluck('id', 'slug');
        $tasks = DB::table('tasks')
            ->join('users', 'users.id', '=', 'tasks.assignee_id')
            ->whereNotNull('tasks.assignee_id')
            ->get([
                'tasks.id', 'tasks.assignee_id', 'tasks.status',
                'users.branch_id as assignee_branch_id', 'users.division_id as assignee_division_id',
            ]);

        foreach ($tasks as $task) {
            DB::table('task_assignees')->insert([
                'task_id' => $task->id,
                'user_id' => $task->assignee_id,
                'task_status_id' => $statusIds->get($task->status, $statusIds['todo']),
                'branch_id' => $task->assignee_branch_id,
                'division_id' => $task->assignee_division_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $assignmentIds = DB::table('task_assignees')->pluck('id', 'task_id');
        foreach ($assignmentIds as $taskId => $assignmentId) {
            DB::table('task_comments')->where('task_id', $taskId)
                ->whereNull('task_assignee_id')
                ->update(['task_assignee_id' => $assignmentId]);
        }

        DB::table('tasks')->where('priority', 'normal')->update(['priority' => 'low']);
        Schema::table('tasks', function (Blueprint $table): void {
            $table->string('priority', 16)->default('low')->change();
        });
    }

    public function down(): void
    {
        DB::table('tasks')->where('priority', 'low')->update(['priority' => 'normal']);
        Schema::table('tasks', function (Blueprint $table): void {
            $table->string('priority', 16)->default('normal')->change();
        });

        Schema::table('task_comments', function (Blueprint $table): void {
            $table->dropForeign(['task_assignee_id']);
            $table->dropIndex(['task_assignee_id', 'created_at']);
            $table->dropColumn('task_assignee_id');
        });
        Schema::dropIfExists('task_attachments');
        Schema::dropIfExists('task_assignees');
        Schema::dropIfExists('task_statuses');
    }
};
