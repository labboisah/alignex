<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_benchmarks', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('cpu_model')->nullable();
            $table->unsignedInteger('cpu_cores')->default(0);
            $table->unsignedInteger('ram_gb')->default(0);
            $table->unsignedInteger('storage_gb')->default(0);
            $table->string('os')->nullable();
            $table->string('network')->nullable();
            $table->unsignedInteger('recommended_exam_minutes')->default(120);
            $table->unsignedInteger('approved_candidate_capacity')->default(0);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_benchmarks');
    }
};
