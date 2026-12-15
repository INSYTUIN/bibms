<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('residents', function (Blueprint $table): void {
            $table->string('portal_registration_hash', 64)->nullable();
            $table->timestamp('portal_registration_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('residents', function (Blueprint $table): void {
            $table->dropColumn(['portal_registration_hash', 'portal_registration_expires_at']);
        });
    }
};
