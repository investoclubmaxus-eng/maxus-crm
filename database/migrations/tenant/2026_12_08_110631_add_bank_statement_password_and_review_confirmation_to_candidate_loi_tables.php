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
            $table->text('bank_statement_pdf_password')->nullable();
        });

        Schema::connection('tenant')->table('candidate_loi_documents', function (Blueprint $table): void {
            $table->boolean('carefully_reviewed')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('candidate_loi_documents', function (Blueprint $table): void {
            $table->dropColumn('carefully_reviewed');
        });

        Schema::connection('tenant')->table('candidate_loi_submissions', function (Blueprint $table): void {
            $table->dropColumn('bank_statement_pdf_password');
        });
    }
};
