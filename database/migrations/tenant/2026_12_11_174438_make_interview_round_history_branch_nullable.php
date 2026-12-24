<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('tenant')->table('interview_round_history', function (Blueprint $table): void {
            $table->unsignedBigInteger('branch_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection('tenant')->table('interview_round_history')->whereNull('branch_id')->exists()) {
            throw new RuntimeException(
                'Cannot require a branch for interview history while branchless offer response records exist.'
            );
        }

        Schema::connection('tenant')->table('interview_round_history', function (Blueprint $table): void {
            $table->unsignedBigInteger('branch_id')->nullable(false)->change();
        });
    }
};
