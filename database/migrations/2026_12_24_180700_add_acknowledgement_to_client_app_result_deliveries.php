<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_app_result_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_app_integration_id')
                ->constrained('client_app_integrations')
                ->restrictOnDelete();
            $table->foreignUlid('attempt_id')->constrained('candidate_exam_attempts')->restrictOnDelete();
            $table->string('event_id', 150);
            $table->text('callback_url');
            $table->longText('webhook_secret');
            $table->longText('payload');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('processing_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['client_app_integration_id', 'event_id'], 'client_app_result_event_unique');
            $table->unique(['client_app_integration_id', 'attempt_id'], 'client_app_result_attempt_unique');
            $table->index(['delivered_at', 'available_at', 'processing_at'], 'client_app_result_pending_idx');
        });
        
        Schema::table('client_app_result_deliveries', function (Blueprint $table): void {
            $table->timestamp('acknowledged_at')->nullable();
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->index(
                ['acknowledged_at', 'available_at', 'processing_at'],
                'client_app_result_ack_pending_idx',
            );
        });

        DB::table('client_app_result_deliveries')
            ->whereNotNull('delivered_at')
            ->update(['acknowledged_at' => DB::raw('delivered_at')]);
    }

    public function down(): void
    {
        Schema::table('client_app_result_deliveries', function (Blueprint $table): void {
            $table->dropIndex('client_app_result_ack_pending_idx');
            $table->dropColumn(['acknowledged_at', 'last_http_status']);
        });
    }
};
