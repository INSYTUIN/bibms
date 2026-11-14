<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedBigInteger('allocated_cents');
            $table->text('notes')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['fiscal_year', 'name']);
        });

        Schema::create('finance_transactions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('entry_token')->unique();
            $table->foreignId('budget_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->date('transaction_date');
            $table->unsignedBigInteger('amount_cents');
            $table->string('description');
            $table->string('party_name', 150)->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('posted');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->index(['transaction_date', 'id']);
            $table->index(['status', 'type', 'transaction_date']);
        });

        Schema::create('finance_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('budget_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('finance_transaction_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type', 40);
            $table->json('snapshot');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_audit_logs');
        Schema::dropIfExists('finance_transactions');
        Schema::dropIfExists('budgets');
    }
};
