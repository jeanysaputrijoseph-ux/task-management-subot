<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('calendar_events', function (Blueprint $table): void {
            $table->boolean('is_all_branches')->default(false)->after('branch_id');
        });

        Schema::create('calendar_event_branch', function (Blueprint $table): void {
            $table->foreignId('calendar_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->primary(['calendar_event_id', 'branch_id']);
            $table->index(['branch_id', 'calendar_event_id']);
        });

        DB::table('calendar_events')
            ->whereNotNull('branch_id')
            ->orderBy('id')
            ->eachById(function (object $event): void {
                DB::table('calendar_event_branch')->insert([
                    'calendar_event_id' => $event->id,
                    'branch_id' => $event->branch_id,
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('calendar_event_branch');
        Schema::table('calendar_events', function (Blueprint $table): void {
            $table->dropColumn('is_all_branches');
        });
    }
};
