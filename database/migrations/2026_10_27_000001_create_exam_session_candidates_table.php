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
        Schema::create('exam_session_candidates', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('exam_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('candidate_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['exam_session_id', 'candidate_id'], 'exam_session_candidates_session_candidate_unique');
            $table->unique(['exam_id', 'candidate_id'], 'exam_session_candidates_exam_candidate_unique');
            $table->index(['exam_session_id', 'created_at'], 'exam_session_candidates_session_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exam_session_candidates');
    }
};
