<?php

use App\Models\Organization;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_license_associations', function (Blueprint $table): void {
            $table->foreignId('organization_id')->nullable()->change();
            $table->string('license_owner_type')->nullable()->after('organization_id');
            $table->unsignedBigInteger('license_owner_id')->nullable()->after('license_owner_type');
            $table->uuid('business_uuid')->nullable()->after('license_owner_id');
            $table->index(['license_owner_type', 'license_owner_id'], 'org_license_owner_index');
            $table->unique(
                ['license_owner_type', 'license_owner_id', 'provider', 'product_code'],
                'org_license_owner_provider_product_unique',
            );
        });

        DB::table('organization_license_associations')
            ->orderBy('id')
            ->get(['id', 'organization_id'])
            ->each(function (object $license): void {
                $businessUuid = DB::table('organizations')->where('id', $license->organization_id)->value('uuid');

                DB::table('organization_license_associations')->where('id', $license->id)->update([
                    'license_owner_type' => Organization::class,
                    'license_owner_id' => $license->organization_id,
                    'business_uuid' => $businessUuid,
                ]);
            });
    }

    public function down(): void
    {
        if (DB::table('organization_license_associations')->whereNull('organization_id')->exists()) {
            throw new RuntimeException('Cannot roll back entity license ownership while standalone entity licenses exist.');
        }

        Schema::table('organization_license_associations', function (Blueprint $table): void {
            $table->dropUnique('org_license_owner_provider_product_unique');
            $table->dropIndex('org_license_owner_index');
            $table->dropColumn(['license_owner_type', 'license_owner_id', 'business_uuid']);
            $table->foreignId('organization_id')->nullable(false)->change();
        });
    }
};