
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('job_applications', function (Blueprint $table) {

            $table->unsignedInteger('job_opening_vacancies')
                ->nullable();

        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('job_applications', function (Blueprint $table) {

            $table->dropColumn('job_opening_vacancies');

        });
    }
};
