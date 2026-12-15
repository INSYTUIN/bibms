<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evacuation_stays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evacuation_center_id')->constrained()->restrictOnDelete();
            $table->foreignId('resident_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('active_resident_id')->nullable()->unique();
            $table->dateTime('checked_in_at')->index();
            $table->dateTime('checked_out_at')->nullable()->index();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_out_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['evacuation_center_id', 'checked_out_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evacuation_stays');
    }
};
