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
        Schema::connection('tenant')->table('job_application_documents', function (Blueprint $table): void {
            $table->string('verification_status', 20)->default('not_required')->after('source_system');
            $table->unsignedBigInteger('verified_by')->nullable()->after('verification_status');
            $table->dateTime('verified_at')->nullable()->after('verified_by');
            $table->text('verification_remarks')->nullable()->after('verified_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('job_application_documents', function (Blueprint $table): void {
            $table->dropColumn([
                'verification_status',
                'verified_by',
                'verified_at',
                'verification_remarks',
            ]);
        });
    }
};
