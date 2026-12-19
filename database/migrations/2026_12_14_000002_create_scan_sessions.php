<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A phone scan in progress: the pages photographed so far wait here (and as files under scans/{id}/) until the record form is saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scan_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->char('device_hash', 64)->nullable();
            $table->string('status', 20)->default('open'); // open | finished | consumed | cancelled
            $table->json('pages'); // [{page_id, file}] in page order
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_sessions');
    }
};
