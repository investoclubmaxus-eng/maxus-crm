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
        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_minutes')->nullable()->default(30)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::connection('tenant')
            ->table('interview_schedules')
            ->whereNull('duration_minutes')
            ->update(['duration_minutes' => 30]);

        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_minutes')->nullable(false)->default(30)->change();
        });
    }
};
