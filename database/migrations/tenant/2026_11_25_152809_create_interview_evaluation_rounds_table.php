
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create(
            'interview_evaluation_rounds',
            function (Blueprint $table) {

                $table->id();

                // Connect to existing main evaluation table
                $table->foreignId('interview_evaluation_id')
                    ->constrained('interview_evaluations')
                    ->cascadeOnDelete();

                $table->string('round_type', 30);
                // hr, technical, management

                // Evaluator information
                $table->unsignedBigInteger('evaluator_id')
                    ->nullable();

                $table->string('evaluator_name', 150)
                    ->nullable();

                // Total question ratings (maximum 25)
                $table->unsignedTinyInteger('total_rating')
                    ->nullable();

                // Calculated score out of 10
                $table->decimal('score', 5, 2)
                    ->nullable();

                // pending, pass, on_hold, fail
                $table->string('status', 20)
                    ->default('pending');

                // HR, Technical and Management remarks
                $table->text('remarks')->nullable();

                $table->dateTime('submitted_at')->nullable();

                $table->timestamps();

                // One record per round for each evaluation
                $table->unique(
                    ['interview_evaluation_id', 'round_type'],
                    'evaluation_round_unique'
                );

                $table->index(['round_type', 'status']);
                $table->index('evaluator_id');
            }
        );
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists(
            'interview_evaluation_rounds'
        );
    }
};
