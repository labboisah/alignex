<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        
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
