<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The departments (colleges) of each campus, and the department a service belongs to.
 * The column is nullable because records published before departments existed have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained();
            $table->string('code', 20);
            $table->string('name');
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->unique(['campus_id', 'code']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });

        Schema::dropIfExists('departments');
    }
};
