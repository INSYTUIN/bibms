<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->string('filename', 200);
            $table->string('fingerprint', 64);
            $table->string('status', 20)->default('invalid');
            $table->unsignedSmallInteger('row_count');
            $table->longText('payload');
            $table->longText('errors');
            $table->dateTime('expires_at');
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
        Schema::create('data_import_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('data_import_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->string('fingerprint', 64);
            $table->unsignedBigInteger('record_id');
            $table->timestamps();
            $table->unique(['type', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_import_items');
        Schema::dropIfExists('data_imports');
    }
};
