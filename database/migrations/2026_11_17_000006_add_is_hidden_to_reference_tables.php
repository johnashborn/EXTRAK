<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets the extension office retire a category, sector or barangay without touching the records that use it,
 * and add barangays by hand (they have no PSGC code). Campuses get a stable `code` (reference-code prefix and map
 * colour key) so renaming a campus changes nothing else. The column stays nullable: unique allows several NULLs on
 * both SQLite and MySQL, and a campus added without a code falls back to the first letters of its name.
 */
return new class extends Migration
{
    private const TABLES = ['categories', 'beneficiary_sectors', 'barangays'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('is_hidden')->default(false);
            });
        }

        Schema::table('barangays', function (Blueprint $table) {
            $table->string('psgc_code', 10)->nullable()->change();
        });

        Schema::table('campuses', function (Blueprint $table) {
            $table->string('code', 10)->nullable()->unique();
        });

        foreach ((array) config('extrack.campus_prefixes') as $name => $code) {
            DB::table('campuses')->where('name', $name)->update(['code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('campuses', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('is_hidden');
            });
        }
    }
};
