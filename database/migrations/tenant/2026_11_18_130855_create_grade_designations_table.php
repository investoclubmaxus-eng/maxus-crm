
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create(
            'grade_designations',
            function (Blueprint $table) {
                $table->id();

                $table->unsignedBigInteger('grade_id');
                $table->unsignedBigInteger('designation_id');

                $table->timestamps();

                $table->unique(
                    ['grade_id', 'designation_id'],
                    'grade_designations_unique'
                );

                $table->foreign('grade_id')
                    ->references('id')
                    ->on('grades')
                    ->cascadeOnDelete();

                // Add a designation foreign key only after
                // verifying the existing designation table.
            }
        );
    }

    public function down(): void
    {
        Schema::connection('tenant')
            ->dropIfExists('grade_designations');
    }
};
