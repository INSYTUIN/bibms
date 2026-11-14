<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('residents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('household_id')->constrained()->restrictOnDelete();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('suffix', 20)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('sex', 30)->nullable();
            $table->string('civil_status', 30)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->timestamps();
            $table->index(['last_name', 'first_name', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('residents');
    }
};
