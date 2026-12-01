<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {
            if (! Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_name')) {
                $table->string('interviewer_name', 150)->nullable()->after('interviewer_id');
            }
            if (! Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_email')) {
                $table->string('interviewer_email', 150)->nullable()->after('interviewer_name');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {
            if (Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_name')) {
                $table->dropColumn('interviewer_name');
            }
            if (Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_email')) {
                $table->dropColumn('interviewer_email');
            }
        });
    }
};
