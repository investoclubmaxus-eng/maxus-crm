
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create(
            'interview_evaluation_answers',
            function (Blueprint $table) {

                $table->id();

                // Link to the specific interview round
                $table->foreignId('evaluation_round_id')
                    ->constrained('interview_evaluation_rounds')
                    ->cascadeOnDelete();

                // Link to the question master
                $table->foreignId('question_id')
                    ->constrained('evaluation_questions')
                    ->restrictOnDelete();

                // Keep question snapshot for historical records
                $table->text('question_text');

                // Rating from 1 to 5
                $table->unsignedTinyInteger('rating')
                    ->nullable();

                // Optional answer or interviewer observation
                $table->text('answer')->nullable();

                $table->timestamps();

                // Avoid duplicate answers for the same question
                $table->unique(
                    ['evaluation_round_id', 'question_id'],
                    'evaluation_answer_unique'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists(
            'interview_evaluation_answers'
        );
    }
};
