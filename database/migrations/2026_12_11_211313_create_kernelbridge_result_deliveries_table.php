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
        Schema::create('kernelbridge_result_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('attempt_id')
                ->unique()
                ->constrained('candidate_exam_attempts')
                ->cascadeOnDelete();
            $table->string('package_id', 100)->nullable();
            $table->string('event_id', 150)->unique();
            $table->json('payload');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at')->index();
            $table->timestamp('delivered_at')->nullable()->index();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kernelbridge_result_deliveries');
    }
};
