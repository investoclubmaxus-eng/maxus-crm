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
        Schema::connection('tenant')->table('grade_designations', function (Blueprint $table) {
            $table->index(
                'designation_id',
                'grade_designations_designation_id_index'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('grade_designations', function (Blueprint $table) {
            $table->dropIndex('grade_designations_designation_id_index');
        });
    }
};
