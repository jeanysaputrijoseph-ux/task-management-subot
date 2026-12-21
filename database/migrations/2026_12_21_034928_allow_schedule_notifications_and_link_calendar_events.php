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
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropForeign(['task_id']);
            $table->unsignedBigInteger('task_id')->nullable()->change();
            $table->foreign('task_id')->references('id')->on('tasks')->cascadeOnDelete();
            $table->foreignId('calendar_event_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('notifications')->whereNotNull('calendar_event_id')->delete();

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropForeign(['calendar_event_id']);
            $table->dropColumn('calendar_event_id');
            $table->dropForeign(['task_id']);
            $table->unsignedBigInteger('task_id')->nullable(false)->change();
            $table->foreign('task_id')->references('id')->on('tasks')->cascadeOnDelete();
        });
    }
};
