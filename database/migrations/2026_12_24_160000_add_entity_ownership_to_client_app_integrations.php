<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_app_integrations', function (Blueprint $table): void {
            $table->foreignId('organization_id')->nullable()->change();
            $table->string('owner_type')->nullable()->after('organization_id');
            $table->unsignedBigInteger('owner_id')->nullable()->after('owner_type');
            $table->index(['owner_type', 'owner_id', 'status'], 'client_app_integrations_owner_status_idx');
        });

        DB::table('client_app_integrations')->update([
            'owner_type' => \App\Models\Organization::class,
            'owner_id' => DB::raw('organization_id'),
        ]);
    }

    public function down(): void
    {
        DB::table('client_app_integrations')->whereNull('organization_id')->delete();

        Schema::table('client_app_integrations', function (Blueprint $table): void {
            $table->dropIndex('client_app_integrations_owner_status_idx');
            $table->dropColumn(['owner_type', 'owner_id']);
            $table->foreignId('organization_id')->nullable(false)->change();
        });
    }
};
