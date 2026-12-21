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
            $table->time('reminder_at')->nullable();
        });

        Schema::table('calendar_event_syncs', function (Blueprint $table): void {
            $table->char('local_hash', 64)->nullable();
        });

        DB::table('calendar_events')
            ->where('is_all_day', true)
            ->where('source', '!=', 'task')
            ->whereNull('reminder_at')
            ->update(['reminder_at' => '09:00:00']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('calendar_event_syncs', function (Blueprint $table): void {
            $table->dropColumn('local_hash');
        });

        Schema::table('calendar_events', function (Blueprint $table): void {
            $table->dropColumn('reminder_at');
        });
    }
};
