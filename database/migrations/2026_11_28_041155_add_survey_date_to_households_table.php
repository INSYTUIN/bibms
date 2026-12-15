<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table): void {
            $table->date('survey_date')->nullable();
            $table->string('address')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('households')->whereNull('address')->update(['address' => '']);

        Schema::table('households', function (Blueprint $table): void {
            $table->dropColumn('survey_date');
            $table->string('address')->nullable(false)->change();
        });
    }
};
