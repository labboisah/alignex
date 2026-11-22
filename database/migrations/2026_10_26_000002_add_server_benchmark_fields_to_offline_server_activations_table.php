<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_server_activations', function (Blueprint $table): void {
            $table->foreignId('server_benchmark_id')->nullable()->after('offline_activation_code_id')->constrained('server_benchmarks')->nullOnDelete();
            $table->unsignedInteger('cpu_cores')->nullable()->after('server_benchmark_id');
            $table->unsignedInteger('ram_gb')->nullable()->after('cpu_cores');
            $table->unsignedInteger('storage_gb')->nullable()->after('ram_gb');
            $table->string('os')->nullable()->after('storage_gb');
            $table->json('hardware_summary')->nullable()->after('os');
        });
    }

    public function down(): void
    {
        Schema::table('offline_server_activations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('server_benchmark_id');
            $table->dropColumn(['cpu_cores', 'ram_gb', 'storage_gb', 'os', 'hardware_summary']);
        });
    }
};
