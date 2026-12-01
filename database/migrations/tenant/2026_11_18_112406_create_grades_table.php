
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('grades', function (Blueprint $table) {
            $table->id();

            // Company reference from central CRM database
            $table->unsignedBigInteger('company_id')->index();

            // Grade information
            $table->string('grade_code', 50);
            $table->string('grade_name', 100);

            // Department reference from central CRM database
            $table->unsignedBigInteger('department_id')->index();

            // Designation reference
            $table->unsignedBigInteger('designation_id')->index();

            $table->text('description')->nullable();

            $table->enum('status', ['active', 'inactive'])
                ->default('active');

            $table->timestamps();

            // Grade code must be unique within a company
            $table->unique(
                ['company_id', 'grade_code'],
                'grades_company_code_unique'
            );

            // Prevent duplicate grade names for the same
            // company, department and designation
            $table->unique(
                [
                    'company_id',
                    'department_id',
                    'designation_id',
                    'grade_name',
                ],
                'grades_company_department_designation_name_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('grades');
    }
};
