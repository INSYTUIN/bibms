<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barangay_projects', function (Blueprint $table): void {
            $table->string('proof_image_path')->nullable();
            $table->string('proof_image_mime_type', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('barangay_projects', function (Blueprint $table): void {
            $table->dropColumn(['proof_image_path', 'proof_image_mime_type']);
        });
    }
};
