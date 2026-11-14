<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_incidents', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 150);
            $table->string('category', 30);
            $table->string('priority', 20)->default('medium');
            $table->string('status', 20)->default('open');
            $table->string('location');
            $table->text('description');
            $table->dateTime('reported_at');
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contact_name', 100)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->timestamps();
            $table->index(['status', 'reported_at']);
            $table->index(['reported_at', 'id']);
        });

        Schema::create('emergency_incident_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('emergency_incident_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type', 30);
            $table->string('previous_status', 20)->nullable();
            $table->string('status', 20);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['emergency_incident_id', 'created_at', 'id'], 'incident_updates_timeline_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_incident_updates');
        Schema::dropIfExists('emergency_incidents');
    }
};
