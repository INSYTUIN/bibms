<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('residents', function (Blueprint $table): void {
            $table->boolean('is_househead')->nullable();
            $table->unique(['household_id', 'is_househead']);
        });

        DB::table('households')->select('id')->chunkById(500, function ($households): void {
            $firstResidents = DB::table('residents')->whereIn('household_id', $households->pluck('id'))
                ->groupBy('household_id')->selectRaw('MIN(id) as first_resident_id')->pluck('first_resident_id');

            DB::table('residents')->whereIn('id', $firstResidents)->update(['is_househead' => true]);
        });
    }

    public function down(): void
    {
        Schema::table('residents', function (Blueprint $table): void {
            $table->dropUnique(['household_id', 'is_househead']);
            $table->dropColumn('is_househead');
        });
    }
};
