
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {

            $table->string('assessment_file_name', 255)
                ->nullable()
                ->after('location');

            $table->string('assessment_file_path', 500)
                ->nullable()
                ->after('assessment_file_name');

            $table->string('assessment_file_mime_type', 100)
                ->nullable()
                ->after('assessment_file_path');

            $table->unsignedBigInteger('assessment_file_size')
                ->nullable()
                ->after('assessment_file_mime_type');

        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {

            $table->dropColumn([
                'assessment_file_name',
                'assessment_file_path',
                'assessment_file_mime_type',
                'assessment_file_size',
            ]);

        });
    }
};
