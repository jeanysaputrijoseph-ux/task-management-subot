<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->string('actor_role', 32)->nullable()->after('user_id');
            $table->string('object_type', 32)->nullable()->after('branch_id');
            $table->unsignedBigInteger('object_id')->nullable()->after('object_type');
            $table->string('result', 16)->default('success')->after('new_values');
            $table->json('metadata')->nullable()->after('result');
            $table->index(['action', 'created_at']);
            $table->index(['branch_id', 'created_at']);
            $table->index(['object_type', 'object_id']);
            $table->index(['result', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            //
        });
    }
};
