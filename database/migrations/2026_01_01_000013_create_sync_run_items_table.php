<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_run_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_run_id')->constrained()->cascadeOnDelete();
            $table->string('record_key')->nullable();
            $table->unsignedInteger('row_number')->nullable(); // spreadsheet row, 1 = header
            $table->string('action'); // created_sheet | created_api | updated_sheet | updated_api | deleted_sheet | deleted_api | conflict | skipped
            $table->string('detail')->nullable();
            $table->timestamps();

            $table->index(['sync_run_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_run_items');
    }
};
