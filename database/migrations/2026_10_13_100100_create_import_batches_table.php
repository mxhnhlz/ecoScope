<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // История импортов: один запуск импорта — одна строка.
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->index();
            $table->json('parameters');
            $table->unsignedInteger('total_found')->default(0);
            $table->unsignedInteger('fetched_count')->default(0);
            $table->unsignedInteger('added_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->unsignedInteger('invalid_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
