<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('sheet_driver'); // csv | google
            $table->json('sheet_config');
            $table->string('api_driver'); // fake | http
            $table->json('api_config');
            $table->string('key_column');
            $table->json('column_mapping'); // {sheet column: api field}
            $table->json('required_fields')->nullable(); // api fields that must be non-empty
            $table->unsignedInteger('schedule_interval_minutes')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->string('api_token', 64)->unique(); // authenticates the sandbox HTTP API for this profile
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_profiles');
    }
};
