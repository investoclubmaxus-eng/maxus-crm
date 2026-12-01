<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {
            if (! Schema::connection('tenant')->hasColumn('interview_schedules', 'round_status')) {
                $table->string('round_status', 30)->default('pending')->after('status');
            }
            if (! Schema::connection('tenant')->hasColumn('interview_schedules', 'expires_at')) {
                $table->dateTime('expires_at')->nullable()->after('scheduled_at');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {
            if (Schema::connection('tenant')->hasColumn('interview_schedules', 'round_status')) {
                $table->dropColumn('round_status');
            }
            if (Schema::connection('tenant')->hasColumn('interview_schedules', 'expires_at')) {
                $table->dropColumn('expires_at');
            }
        });
    }
};
