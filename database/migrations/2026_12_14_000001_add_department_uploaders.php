<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each department gets its own uploader (spec 2.2). The campus-wide `campus_uploader` becomes the Extension Director,
 * and a Department Uploader is tied to one department through users.department_id (set only for that role).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->index()->constrained('departments')->nullOnDelete();
        });

        DB::table('users')->where('role', 'campus_uploader')->update(['role' => 'extension_director']);
    }

    public function down(): void
    {
        // The old system has one uploader role per campus, so both new roles go back to it.
        DB::table('users')->whereIn('role', ['extension_director', 'department_uploader'])->update(['role' => 'campus_uploader']);

        // The foreign key goes first (MySQL needs its index while it exists), then the index (SQLite refuses to drop an indexed column).
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropIndex(['department_id']);
            $table->dropColumn('department_id');
        });
    }
};
