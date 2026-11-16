<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->foreign('notifiable_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('source_id', 36);
            $table->unsignedInteger('source_version')->nullable();
            $table->string('event_key', 180);
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['notifiable_type', 'notifiable_id', 'event_key'], 'notifications_event_unique');
            $table->index(['notifiable_id', 'read_at', 'created_at'], 'notifications_inbox_index');
            $table->index(['notifiable_id', 'kind', 'source_id', 'source_version'], 'notifications_source_index');
        });
        Schema::table('announcements', function (Blueprint $table): void {
            $table->unsignedInteger('notification_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table): void {
            $table->dropColumn('notification_version');
        });
        Schema::dropIfExists('notifications');
    }
};
