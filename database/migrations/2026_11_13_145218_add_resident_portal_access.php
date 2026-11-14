<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('resident_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });
        Schema::table('emergency_incidents', function (Blueprint $table): void {
            $table->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('emergency_incident_updates', function (Blueprint $table): void {
            $table->text('resident_message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('emergency_incident_updates', fn (Blueprint $table) => $table->dropColumn('resident_message'));
        Schema::table('emergency_incidents', fn (Blueprint $table) => $table->dropConstrainedForeignId('reporter_user_id'));
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['resident_id']);
            $table->dropUnique(['resident_id']);
            $table->dropColumn('resident_id');
        });
    }
};
