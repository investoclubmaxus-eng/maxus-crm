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
        Schema::connection('landlord')->table('companies', function (Blueprint $table): void {
            $table->dropUnique('companies_database_unique');
            $table->index('database', 'companies_database_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('landlord')->table('companies', function (Blueprint $table): void {
            $table->dropIndex('companies_database_index');
            $table->unique('database', 'companies_database_unique');
        });
    }
};
