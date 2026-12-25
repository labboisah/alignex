<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_app_integration_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_app_integration_id')
                ->nullable()
                ->constrained('client_app_integrations')
                ->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('client_id', 36)->nullable();
            $table->string('event_type', 80);
            $table->json('metadata')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('occurred_at')->useCurrent();

            $table->index(['organization_id', 'occurred_at'], 'client_app_events_org_time_idx');
            $table->index(['client_app_integration_id', 'occurred_at'], 'client_app_events_integration_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_app_integration_events');
    }
};
