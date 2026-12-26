<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_license_associations', function (Blueprint $table): void {
            $table->unsignedBigInteger('entitlement_revision')->nullable()->after('entitlements');
            $table->json('entitlement_framework')->nullable()->after('entitlement_revision');
        });
    }

    public function down(): void
    {
        Schema::table('organization_license_associations', function (Blueprint $table): void {
            $table->dropColumn(['entitlement_framework', 'entitlement_revision']);
        });
    }
};
