<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('task_assignee_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 16)->default('manual');
            $table->string('visibility', 16)->default('private');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->text('meeting_url')->nullable();
            $table->unsignedSmallInteger('reminder_minutes')->nullable();
            $table->boolean('is_all_day')->default(false);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['source', 'cancelled_at', 'starts_at']);
            $table->index(['source', 'cancelled_at', 'start_date']);
            $table->index(['branch_id', 'cancelled_at']);
        });

        Schema::create('calendar_event_user', function (Blueprint $table): void {
            $table->foreignId('calendar_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['calendar_event_id', 'user_id']);
            $table->index(['user_id', 'calendar_event_id']);
        });

        Schema::create('calendar_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('google_id', 255);
            $table->string('email');
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->text('sync_token')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            $table->text('last_sync_error')->nullable();
            $table->timestamps();
        });

        Schema::create('calendar_event_syncs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('calendar_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('google_event_id');
            $table->char('google_event_key', 64);
            $table->string('etag', 255)->nullable();
            $table->unsignedInteger('generation')->default(1);
            $table->string('sync_status', 16)->default('pending');
            $table->dateTime('google_updated_at')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            $table->text('last_sync_error')->nullable();
            $table->timestamps();

            $table->unique(['calendar_event_id', 'user_id']);
            $table->unique(['user_id', 'google_event_key']);
            $table->index(['user_id', 'sync_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_event_syncs');
        Schema::dropIfExists('calendar_connections');
        Schema::dropIfExists('calendar_event_user');
        Schema::dropIfExists('calendar_events');
    }
};
