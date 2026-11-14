<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resident_id')->constrained()->restrictOnDelete();
            $table->string('service_type', 30);
            $table->date('visited_on');
            $table->string('provider_name', 150)->nullable();
            $table->text('visit_notes');
            $table->date('follow_up_on')->nullable();
            $table->string('follow_up_status', 20)->default('none');
            $table->dateTime('follow_up_completed_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['visited_on', 'id']);
            $table->index(['follow_up_status', 'follow_up_on']);
        });

        Schema::create('health_record_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('health_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type', 30);
            $table->text('notes')->nullable();
            $table->text('snapshot');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_record_updates');
        Schema::dropIfExists('health_records');
    }
};
