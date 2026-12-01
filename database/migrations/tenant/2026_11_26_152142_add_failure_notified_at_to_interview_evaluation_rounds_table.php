<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::connection('tenant')->hasColumn('interview_evaluation_rounds', 'candidate_failure_notified_at')) {
            Schema::connection('tenant')->table('interview_evaluation_rounds', function ($table): void {
                $table->dateTime('candidate_failure_notified_at')->nullable()->after('submitted_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::connection('tenant')->hasColumn('interview_evaluation_rounds', 'candidate_failure_notified_at')) {
            Schema::connection('tenant')->table('interview_evaluation_rounds', function ($table): void {
                $table->dropColumn('candidate_failure_notified_at');
            });
        }
    }
};
