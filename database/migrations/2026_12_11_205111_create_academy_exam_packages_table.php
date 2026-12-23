<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('academy_exam_packages', function (Blueprint $table) {
            $table->id();
            $table->string('package_id', 100)->unique();
            $table->char('package_hash', 64);
            $table->foreignUlid('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('candidate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('attempt_id')->nullable()->constrained('candidate_exam_attempts')->nullOnDelete();
            $table->string('external_exam_id', 100);
            $table->string('external_candidate_id', 100);
            $table->text('academy_result_url');
            $table->text('academy_return_url');
            $table->string('status', 20)->default('received');
            $table->timestamp('acknowledged_at')->useCurrent();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('academy_exam_packages');
    }
};
