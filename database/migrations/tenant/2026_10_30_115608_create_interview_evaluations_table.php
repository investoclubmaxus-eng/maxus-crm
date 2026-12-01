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
        Schema::connection('tenant')->create('interview_evaluations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('interview_schedule_id')
                ->constrained('interview_schedules')
                ->restrictOnDelete();

            $table->foreignId('application_id')
                ->constrained('job_applications')
                ->restrictOnDelete();

            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');

            $table->unsignedBigInteger('interviewer_id');
            $table->decimal('score', 5, 2)->nullable();

            $table->string('result', 30);
            // pass, fail, on_hold, no_show

            $table->text('feedback')->nullable();
            $table->dateTime('evaluated_at')->nullable();

            $table->timestamps();

            $table->index(
                ['application_id', 'result'],
                'evaluation_application_result_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('interview_evaluations');
    }
};
