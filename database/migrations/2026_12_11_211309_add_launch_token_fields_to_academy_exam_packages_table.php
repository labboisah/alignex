<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('academy_exam_packages', function (Blueprint $table) {
            $table->char('launch_token_hash', 64)->nullable()->unique();
            $table->timestamp('launch_token_expires_at')->nullable();
            $table->timestamp('launch_token_used_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('academy_exam_packages', function (Blueprint $table) {
            $table->dropUnique(['launch_token_hash']);
            $table->dropColumn(['launch_token_hash', 'launch_token_expires_at', 'launch_token_used_at']);
        });
    }
};
