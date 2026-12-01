<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {
            $table->unsignedBigInteger('interviewer_id')->nullable()->change();
            $table->string('meeting_type', 30)->nullable()->change();
            $table->string('meeting_link', 500)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('interview_schedules', function (Blueprint $table) {
            $table->unsignedBigInteger('interviewer_id')->nullable(false)->change();
        });
    }
};
