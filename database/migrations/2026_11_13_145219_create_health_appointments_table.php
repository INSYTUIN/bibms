<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('resident_id')->constrained()->restrictOnDelete();
            $table->string('service_type', 30);
            $table->date('preferred_date');
            $table->string('preferred_period', 10);
            $table->text('appointment_reason')->nullable();
            $table->string('contact_phone', 30);
            $table->string('status', 20)->default('requested');
            $table->dateTime('scheduled_at')->nullable();
            $table->text('resident_message')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['status', 'preferred_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_appointments');
    }
};
