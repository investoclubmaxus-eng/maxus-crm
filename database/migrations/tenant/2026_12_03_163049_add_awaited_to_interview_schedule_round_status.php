<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::connection('tenant')->hasTable('interview_schedules')
            || ! Schema::connection('tenant')->hasColumn('interview_schedules', 'round_status')
        ) {
            return;
        }

        DB::connection('tenant')->statement(
            "ALTER TABLE `interview_schedules` MODIFY COLUMN `round_status` ENUM('pending','pass','reject','expired','awaited') NOT NULL DEFAULT 'pending'"
        );
    }

    public function down(): void
    {
        if (
            ! Schema::connection('tenant')->hasTable('interview_schedules')
            || ! Schema::connection('tenant')->hasColumn('interview_schedules', 'round_status')
        ) {
            return;
        }

        DB::connection('tenant')->statement(
            "ALTER TABLE `interview_schedules` MODIFY COLUMN `round_status` VARCHAR(30) NOT NULL DEFAULT 'pending'"
        );
    }
};
