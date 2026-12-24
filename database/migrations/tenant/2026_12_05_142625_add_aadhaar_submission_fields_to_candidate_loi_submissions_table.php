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
        Schema::connection('tenant')->table('candidate_loi_submissions', function (Blueprint $table): void {
            $table->text('aadhaar_name')->nullable();
            $table->text('aadhaar_last_four')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('candidate_loi_submissions', function (Blueprint $table): void {
            $table->dropColumn(['aadhaar_name', 'aadhaar_last_four']);
        });
    }
};
