<?php

use App\Models\CbtCenter;
use App\Models\Center;
use App\Models\Institution;
use App\Models\Organization;
use App\Models\ProfessionalSchool;
use App\Models\School;
use App\Models\SecondarySchool;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_activation_codes', function (Blueprint $table): void {
            $table->string('license_owner_type')->nullable()->after('cbt_center_id');
            $table->unsignedBigInteger('license_owner_id')->nullable()->after('license_owner_type');
            $table->index(['license_owner_type', 'license_owner_id'], 'offline_code_owner_index');
        });

        DB::table('offline_activation_codes')
            ->orderBy('id')
            ->get(['id', 'organization_id', 'cbt_center_id', 'created_by_user_id'])
            ->each(function (object $code): void {
                $ownerType = null;
                $ownerId = null;

                if ($code->cbt_center_id) {
                    $ownerType = CbtCenter::class;
                    $ownerId = $code->cbt_center_id;
                } elseif ($code->organization_id) {
                    $ownerType = Organization::class;
                    $ownerId = $code->organization_id;
                } elseif ($code->created_by_user_id) {
                    $user = DB::table('users')->where('id', $code->created_by_user_id)->first([
                        'organization_id', 'institution_id', 'secondary_school_id', 'professional_school_id', 'cbt_center_id', 'school_id', 'center_id',
                    ]);

                    foreach ([
                        'cbt_center_id' => CbtCenter::class,
                        'professional_school_id' => ProfessionalSchool::class,
                        'secondary_school_id' => SecondarySchool::class,
                        'institution_id' => Institution::class,
                        'school_id' => School::class,
                        'center_id' => Center::class,
                        'organization_id' => Organization::class,
                    ] as $column => $type) {
                        if ($user?->{$column}) {
                            $ownerType = $type;
                            $ownerId = $user->{$column};
                            break;
                        }
                    }
                }

                if ($ownerType && $ownerId) {
                    DB::table('offline_activation_codes')->where('id', $code->id)->update([
                        'license_owner_type' => $ownerType,
                        'license_owner_id' => $ownerId,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('offline_activation_codes', function (Blueprint $table): void {
            $table->dropIndex('offline_code_owner_index');
            $table->dropColumn(['license_owner_type', 'license_owner_id']);
        });
    }
};