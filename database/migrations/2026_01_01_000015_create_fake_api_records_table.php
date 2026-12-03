<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fake_api_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_profile_id')->constrained()->cascadeOnDelete();
            $table->string('record_key');
            $table->json('data');
            $table->timestamps();

            $table->unique(['sync_profile_id', 'record_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fake_api_records');
    }
};
