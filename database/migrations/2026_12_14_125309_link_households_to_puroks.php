<?php

use App\RegistryId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table): void {
            $table->renameColumn('purok', 'legacy_purok');
        });
        Schema::table('households', function (Blueprint $table): void {
            $table->string('legacy_purok', 100)->nullable()->change();
            $table->foreignId('purok_id')->nullable();
            $table->string('legacy_household_no', 30)->nullable();
            $table->string('household_no', 30)->nullable()->change();
            $table->string('review_number', 7)->nullable()->index();
        });

        DB::transaction(function (): void {
            $puroks = [];
            $frequencies = [];
            foreach (DB::table('households')->select('id', 'legacy_purok', 'household_no')->lazyById(250) as $row) {
                $name = RegistryId::purokName($row->legacy_purok);
                if ($name === '') {
                    $name = 'Unassigned (review required)';
                } elseif (mb_strlen($name) > 100) {
                    $name = $row->legacy_purok;
                }
                $key = mb_strtolower($name);
                $puroks[$key] ??= DB::table('puroks')->where('name_key', $key)->value('id')
                    ?? DB::table('puroks')->insertGetId([
                        'name' => $name, 'name_key' => $key, 'created_at' => now(), 'updated_at' => now(),
                    ]);

                $number = RegistryId::household($row->household_no);
                if ($number !== null) {
                    $frequencies[$number] = ($frequencies[$number] ?? 0) + 1;
                }
                DB::table('households')->where('id', $row->id)->update([
                    'purok_id' => $puroks[$key], 'legacy_household_no' => $row->household_no,
                    'household_no' => null, 'review_number' => $number,
                ]);
            }

            // Never guess which record owns a duplicate survey number.
            foreach (array_chunk(array_keys($frequencies, 1, true), 250) as $numbers) {
                DB::table('households')->whereIn('review_number', $numbers)
                    ->update(['household_no' => DB::raw('review_number'), 'review_number' => null]);
            }
        });

        Schema::table('households', function (Blueprint $table): void {
            $table->unsignedBigInteger('purok_id')->nullable(false)->change();
            $table->foreign('purok_id')->references('id')->on('puroks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $names = DB::table('puroks')->pluck('name', 'id');
            foreach (DB::table('households')->lazyById(250) as $row) {
                $purok = $names[$row->purok_id];
                $originalName = RegistryId::purokName($row->legacy_purok ?? '');
                $originalNumber = RegistryId::household($row->legacy_household_no ?? '');
                DB::table('households')->where('id', $row->id)->update([
                    'legacy_purok' => mb_strtolower($originalName) === mb_strtolower($purok) ? $row->legacy_purok : $purok,
                    'household_no' => $originalNumber === $row->household_no ? $row->legacy_household_no : $row->household_no,
                ]);
            }
            DB::table('households')->whereNull('household_no')->update(['household_no' => DB::raw('legacy_household_no')]);
        });
        Schema::table('households', function (Blueprint $table): void {
            $table->dropForeign(['purok_id']);
            $table->dropIndex(['review_number']);
            $table->dropColumn(['purok_id', 'legacy_household_no', 'review_number']);
        });
        Schema::table('households', function (Blueprint $table): void {
            $table->string('legacy_purok', 100)->nullable(false)->change();
            $table->string('household_no', 30)->nullable(false)->change();
        });
        Schema::table('households', function (Blueprint $table): void {
            $table->renameColumn('legacy_purok', 'purok');
        });
    }
};
