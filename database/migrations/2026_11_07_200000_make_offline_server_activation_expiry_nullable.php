<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_server_activations', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('offline_server_activations')->whereNull('expires_at')->exists()) {
            throw new \RuntimeException('Cannot make server activation expiry required while non-expiring activations exist.');
        }

        Schema::table('offline_server_activations', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable(false)->change();
        });
    }
};
