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
        Schema::table('task_statuses', function (Blueprint $table) {
            $table->string('color', 7)->default('#8b5cf6')->after('name');
        });

        DB::table('task_statuses')->where('slug', 'todo')->update(['color' => '#64748b']);
        DB::table('task_statuses')->where('slug', 'in_progress')->update(['color' => '#2563eb']);
        DB::table('task_statuses')->where('slug', 'completed')->update(['color' => '#16a34a']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('task_statuses', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }
};
