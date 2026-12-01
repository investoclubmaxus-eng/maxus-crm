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
        Schema::connection('tenant')->table('interview_evaluation_rounds', function (Blueprint $table): void {
            $table->text('candidate_suitability')->nullable()->after('remarks');
            $table->text('strengths')->nullable()->after('candidate_suitability');
            $table->text('concerns')->nullable()->after('strengths');
            $table->text('salary_recommendation')->nullable()->after('concerns');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('interview_evaluation_rounds', function (Blueprint $table): void {
            $table->dropColumn([
                'candidate_suitability',
                'strengths',
                'concerns',
                'salary_recommendation',
            ]);
        });
    }
};
