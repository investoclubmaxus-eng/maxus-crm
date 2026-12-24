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
        Schema::connection('tenant')->table('candidates', function (Blueprint $table): void {
            $table->dropUnique('candidates_email_unique');
            $table->index('email', 'candidates_email_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('candidates', function (Blueprint $table): void {
            $table->dropIndex('candidates_email_index');
            $table->unique('email', 'candidates_email_unique');
        });
    }
};
