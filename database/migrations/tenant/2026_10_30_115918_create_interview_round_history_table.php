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
        Schema::connection('tenant')->create('interview_round_history', function (Blueprint $table) {
            $table->id();

            $table->foreignId('application_id')
                ->constrained('job_applications')
                ->restrictOnDelete();

            $table->unsignedBigInteger('interview_schedule_id')->nullable();

            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');

            $table->string('action', 50);
            $table->string('old_stage', 40)->nullable();
            $table->string('new_stage', 40)->nullable();

            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();

            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['application_id', 'created_at'],
                'round_history_application_date_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('interview_round_history');

    }
};
