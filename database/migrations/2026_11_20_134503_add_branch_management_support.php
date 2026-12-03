<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $divisionMappings = $this->divisionMappings();

        Schema::table('branches', function (Blueprint $table): void {
            $table->string('code', 32)->nullable();
            $table->string('active_name')->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->text('description')->nullable();
        });

        foreach (DB::table('branches')->orderBy('id')->get(['id', 'name', 'is_active']) as $branch) {
            DB::table('branches')->where('id', $branch->id)->update([
                'code' => 'BR-'.str_pad((string) $branch->id, 6, '0', STR_PAD_LEFT),
                'active_name' => $branch->is_active ? $branch->name : null,
            ]);
        }

        Schema::table('branches', function (Blueprint $table): void {
            $table->dropUnique('branches_name_unique');
            $table->string('code', 32)->nullable(false)->change();
            $table->unique('code', 'branches_code_unique');
            $table->unique('active_name', 'branches_active_name_unique');
        });

        Schema::table('divisions', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->dropUnique('divisions_name_unique');
        });

        DB::transaction(function () use ($divisionMappings): void {
            foreach ($divisionMappings as $mapping) {
                foreach ($mapping['branch_ids'] as $index => $branchId) {
                    if ($index === 0) {
                        $divisionId = $mapping['id'];
                        DB::table('divisions')->where('id', $divisionId)->update([
                            'branch_id' => $branchId,
                            'is_active' => true,
                        ]);
                    } else {
                        $divisionId = DB::table('divisions')->insertGetId([
                            'branch_id' => $branchId,
                            'name' => $mapping['name'],
                            'description' => null,
                            'is_active' => true,
                            'created_at' => $mapping['created_at'],
                            'updated_at' => $mapping['updated_at'],
                        ]);
                    }

                    foreach (['users', 'tasks', 'task_assignees'] as $table) {
                        DB::table($table)
                            ->where('division_id', $mapping['id'])
                            ->where('branch_id', $branchId)
                            ->update(['division_id' => $divisionId]);
                    }
                }
            }
        });

        Schema::table('divisions', function (Blueprint $table): void {
            $table->unsignedBigInteger('branch_id')->nullable(false)->change();
            $table->unique(['branch_id', 'name'], 'divisions_branch_id_name_unique');
        });

        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
        });

        Schema::table('tasks', function (Blueprint $table): void {
            $table->unsignedBigInteger('branch_id')->nullable()->change();
            $table->unsignedBigInteger('division_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        throw new LogicException(
            'Branch-scoped divisions and nullable personal task assignments cannot be safely rolled back after data is added.',
        );
    }

    /**
     * @return list<array{id: int, name: string, branch_ids: list<int>, created_at: ?string, updated_at: ?string}>
     */
    private function divisionMappings(): array
    {
        $mappings = [];

        foreach (DB::table('divisions')->orderBy('id')->get(['id', 'name', 'created_at', 'updated_at']) as $division) {
            $branchIds = [];

            foreach (['users', 'tasks', 'task_assignees'] as $table) {
                $divisionReferences = DB::table($table)->where('division_id', $division->id);

                if ((clone $divisionReferences)->whereNull('branch_id')->exists()) {
                    throw new LogicException(
                        "Division {$division->id} is referenced without a branch; resolve that data before migrating.",
                    );
                }

                array_push(
                    $branchIds,
                    ...$divisionReferences->whereNotNull('branch_id')->pluck('branch_id')->map(
                        fn (mixed $branchId): int => (int) $branchId,
                    )->all(),
                );
            }

            $branchIds = array_values(array_unique($branchIds));
            sort($branchIds);

            if ($branchIds === []) {
                throw new LogicException(
                    "Division {$division->id} has no branch usage; assign it to a branch before migrating.",
                );
            }

            $mappings[] = [
                'id' => (int) $division->id,
                'name' => $division->name,
                'branch_ids' => $branchIds,
                'created_at' => $division->created_at,
                'updated_at' => $division->updated_at,
            ];
        }

        return $mappings;
    }
};
