<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::connection('tenant')->hasTable('evaluation_questions')) {
            return;
        }

        $questions = [
            "How is the candidate's subject knowledge?",
            "How are the candidate's problem-solving skills?",
            "How are the candidate's practical skills?",
            'How well does the candidate understand the work process?',
            'How well did the candidate complete the assigned task?',
        ];

        $existingTechnicalQuestions = DB::connection('tenant')
            ->table('evaluation_questions')
            ->where('round_type', 'technical')
            ->exists();

        if ($existingTechnicalQuestions) {
            return;
        }

        $now = now();
        $rows = [];

        foreach ($questions as $index => $questionText) {
            $number = $index + 1;
            $rows[] = [
                'round_type' => 'technical',
                'question_code' => sprintf('TECH-%02d', $number),
                'question_text' => $questionText,
                'max_rating' => 3,
                'display_order' => $number,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::connection('tenant')->table('evaluation_questions')->insert($rows);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Technical evaluation questions are tenant configuration and may already have answers.
    }
};
