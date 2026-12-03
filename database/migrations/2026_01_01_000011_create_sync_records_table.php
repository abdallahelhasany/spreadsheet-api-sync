<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_profile_id')->constrained()->cascadeOnDelete();
            $table->string('record_key');
            $table->string('sheet_hash', 32)->nullable(); // fingerprint of the sheet row at last sync; null = absent
            $table->string('api_hash', 32)->nullable();
            $table->json('snapshot')->nullable(); // canonical data as last synced
            $table->unsignedInteger('sheet_row')->nullable(); // last known spreadsheet row number
            $table->boolean('sheet_present')->default(false);
            $table->boolean('api_present')->default(false);
            $table->timestamps();

            $table->unique(['sync_profile_id', 'record_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_records');
    }
};
