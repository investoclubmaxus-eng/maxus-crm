
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create(
            'evaluation_questions',
            function (Blueprint $table) {

                $table->id();

                $table->string('round_type', 30);
                // hr, technical

                $table->string('question_code', 50)->unique();

                $table->text('question_text');

                $table->unsignedTinyInteger('max_rating')
                    ->default(5);

                $table->unsignedTinyInteger('display_order')
                    ->default(1);

                $table->boolean('is_active')
                    ->default(true);

                $table->timestamps();

                $table->index(['round_type', 'is_active']);
            }
        );
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists(
            'evaluation_questions'
        );
    }
};
