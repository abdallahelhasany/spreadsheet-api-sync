<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sync_record_id')->nullable()->constrained('sync_records')->nullOnDelete();
            $table->foreignId('sync_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('record_key');
            $table->unsignedInteger('row_number')->nullable();
            $table->string('type'); // edit_edit | edit_delete | delete_edit | duplicate_new
            $table->json('sheet_data')->nullable();
            $table->json('api_data')->nullable();
            $table->json('base_data')->nullable(); // last synced common state
            $table->string('status')->default('open'); // open | resolved
            $table->string('resolution')->nullable(); // sheet | api | merge
            $table->json('resolved_data')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['sync_profile_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_conflicts');
    }
};
