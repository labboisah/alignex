<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->uuid('uuid')->nullable()->unique()->after('id');
        });

        DB::table('organizations')->whereNull('uuid')->orderBy('id')->each(function (object $organization): void {
            DB::table('organizations')->where('id', $organization->id)->update(['uuid' => (string) Str::uuid()]);
        });

        Schema::create('organization_license_associations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40)->default('kernelbridge');
            $table->string('product_code', 40);
            $table->uuid('license_uuid')->nullable();
            $table->uuid('subscription_uuid')->nullable()->index();
            $table->string('status', 40)->default('active');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('grace_expires_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->json('entitlements')->nullable();
            $table->json('provider_metadata')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'provider', 'product_code'], 'org_license_provider_product_unique');
        });

        Schema::table('offline_server_activations', function (Blueprint $table): void {
            $table->uuid('kernelbridge_grant_uuid')->nullable()->after('license_key');
            $table->uuid('installation_uuid')->nullable()->after('kernelbridge_grant_uuid');
        });
    }

    public function down(): void
    {
        Schema::table('offline_server_activations', function (Blueprint $table): void {
            $table->dropColumn(['kernelbridge_grant_uuid', 'installation_uuid']);
        });

        Schema::dropIfExists('organization_license_associations');

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
