<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_one_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_two_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('resident_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('approved');
            $table->text('subject');
            $table->text('request_reason')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('last_message_id')->default(0);
            $table->unsignedBigInteger('one_last_read_id')->default(0);
            $table->unsignedBigInteger('two_last_read_id')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->unique(['user_one_id', 'user_two_id']);
            $table->index(['user_one_id', 'updated_at']);
            $table->index(['user_two_id', 'updated_at']);
            $table->index(['status', 'requested_at']);
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('conversation_id')->constrained()->restrictOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('kind', 10)->default('text');
            $table->longText('body');
            $table->uuid('client_token')->nullable();
            $table->timestamps();
            $table->unique(['sender_id', 'client_token']);
            $table->index(['conversation_id', 'id']);
        });

        Schema::create('message_broadcasts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->uuid('client_token');
            $table->text('subject');
            $table->longText('body');
            $table->string('audience', 20);
            $table->unsignedInteger('recipient_count')->default(0);
            $table->timestamps();
            $table->unique(['sender_id', 'client_token']);
        });

        Schema::create('message_broadcast_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('message_broadcast_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['message_broadcast_id', 'user_id'], 'broadcast_recipient_unique');
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_broadcast_recipients');
        Schema::dropIfExists('message_broadcasts');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
