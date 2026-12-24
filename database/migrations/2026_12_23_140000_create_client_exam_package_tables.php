<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_exam_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_app_integration_id')
                ->constrained('client_app_integrations')
                ->restrictOnDelete();
            $table->string('package_id', 100);
            $table->unsignedInteger('revision');
            $table->char('content_hash', 64);
            $table->string('external_exam_id', 100);
            $table->foreignUlid('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 30)->default('importing');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['client_app_integration_id', 'package_id', 'revision'],
                'client_exam_packages_identity_unique',
            );
            $table->index(
                ['client_app_integration_id', 'external_exam_id'],
                'client_exam_packages_integration_external_exam_idx',
            );
        });

        Schema::create('client_app_candidate_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_app_integration_id')
                ->constrained('client_app_integrations')
                ->cascadeOnDelete();
            $table->string('external_candidate_id', 100);
            $table->foreignUlid('candidate_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(
                ['client_app_integration_id', 'external_candidate_id'],
                'client_candidate_external_identity_unique',
            );
            $table->unique(
                ['client_app_integration_id', 'candidate_id'],
                'client_candidate_local_identity_unique',
            );
        });

        Schema::create('client_exam_package_candidates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_exam_package_id')
                ->constrained('client_exam_packages')
                ->cascadeOnDelete();
            $table->string('external_candidate_id', 100);
            $table->foreignUlid('candidate_id')->constrained('candidates')->restrictOnDelete();
            $table->foreignUlid('attempt_id')->constrained('candidate_exam_attempts')->restrictOnDelete();
            $table->string('status', 30)->default('assigned');
            $table->char('launch_token_hash', 64)->nullable()->unique();
            $table->timestamp('launch_token_expires_at')->nullable();
            $table->timestamp('launch_token_used_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['client_exam_package_id', 'external_candidate_id'],
                'client_exam_package_candidate_unique',
            );
            $table->unique(['client_exam_package_id', 'attempt_id'], 'client_exam_package_attempt_unique');
            $table->index(['attempt_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_exam_package_candidates');
        Schema::dropIfExists('client_app_candidate_mappings');
        Schema::dropIfExists('client_exam_packages');
    }
};
