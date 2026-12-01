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
        Schema::connection('tenant')->create('interview_schedules', function (Blueprint $table) {
            $table->id();

            $table->string('interview_code', 40)->unique();

            $table->foreignId('application_id')
                ->constrained('job_applications')
                ->restrictOnDelete();

            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');

            $table->string('round_type', 30); // written, technical, final
            $table->unsignedSmallInteger('attempt_number')->default(1);

            $table->dateTime('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes')->default(30);

            // Central user ID
            $table->unsignedBigInteger('interviewer_id');

            $table->string('meeting_type', 30)->nullable(); // online, in_person
            $table->string('meeting_link')->nullable();
            $table->string('location')->nullable();

            $table->string('status', 30)->default('scheduled');
            // scheduled, completed, cancelled, no_show, on_hold

            $table->text('remarks')->nullable();

            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(
                ['company_id', 'branch_id', 'scheduled_at'],
                'interview_company_branch_date_idx'
            );

            $table->index(
                ['application_id', 'round_type', 'attempt_number'],
                'interview_application_round_attempt_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('interview_schedules');
    }
};
