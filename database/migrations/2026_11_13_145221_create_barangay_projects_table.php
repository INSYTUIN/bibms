<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barangay_projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('budget_id')->unique()->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->string('location');
            $table->text('description');
            $table->string('status', 20)->default('planned');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->dateTime('published_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['published_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barangay_projects');
    }
};
