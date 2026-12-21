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
        if (! Schema::hasTable('google_calendar_watch_channels')) {
            Schema::create('google_calendar_watch_channels', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('calendar_connection_id')->constrained()->cascadeOnDelete();
                $table->string('channel_id', 64)->unique();
                $table->char('channel_token_hash', 64);
                $table->string('resource_id')->nullable();
                $table->string('status', 16)->default('pending');
                $table->unsignedBigInteger('last_message_number')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('google_calendar_watch_channels', 'google_calendar_watch_connection_status_expires_idx')) {
            Schema::table('google_calendar_watch_channels', function (Blueprint $table): void {
                $table->index(
                    ['calendar_connection_id', 'status', 'expires_at'],
                    'google_calendar_watch_connection_status_expires_idx',
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('google_calendar_watch_channels');
    }
};
