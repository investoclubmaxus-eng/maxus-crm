
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('job_applications', function (Blueprint $table) {
            // Identify applications received from external systems
            $table->string('source_system', 50)
                ->nullable()
                ->after('candidate_id');

            // Original application ID from Job Portal
            $table->unsignedBigInteger('source_application_id')
                ->nullable()
                ->after('source_system');

            // Prevent duplicate application transfers
            $table->unique(
                ['source_system', 'source_application_id'],
                'job_applications_source_unique'
            );

            // Match the Job Portal application_code length
            $table->string('application_code', 50)
                ->change();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('job_applications', function (Blueprint $table) {
            $table->dropUnique('job_applications_source_unique');

            $table->dropColumn([
                'source_system',
                'source_application_id',
            ]);

            $table->string('application_code', 40)
                ->change();
        });
    }
};
