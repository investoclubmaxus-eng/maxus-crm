
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('grades', function (Blueprint $table) {

            // Remove the old unique index containing designation_id
            $table->dropUnique(
                'grades_company_department_designation_name_unique'
            );

            // Remove designation_id column
            $table->dropColumn('designation_id');

            // Add updated unique index
            $table->unique(
                ['company_id', 'department_id', 'grade_name'],
                'grades_company_department_name_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('grades', function (Blueprint $table) {

            $table->unsignedBigInteger('designation_id')->nullable();

            $table->dropUnique(
                'grades_company_department_name_unique'
            );

            $table->unique(
                ['company_id', 'department_id', 'designation_id', 'grade_name'],
                'grades_company_department_designation_name_unique'
            );
        });
    }
};
