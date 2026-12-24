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
        Schema::connection('tenant')->table('hiring_approvals', function (Blueprint $table): void {
            $table->dateTime('offer_letter_requested_at')->nullable();
            $table->dateTime('offer_letter_sent_at')->nullable();
            $table->unsignedBigInteger('offer_letter_sent_by')->nullable();
            $table->string('offer_letter_sent_by_name', 150)->nullable();
            $table->string('offer_letter_email_status', 30)->nullable();
            $table->dateTime('offer_letter_failed_at')->nullable();
            $table->text('offer_letter_error')->nullable();
            $table->string('offer_letter_reference', 100)->nullable();
        });

        Schema::connection('tenant')->table('candidate_loi_submissions', function (Blueprint $table): void {
            $table->dateTime('expired_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('candidate_loi_submissions', function (Blueprint $table): void {
            $table->dropColumn('expired_at');
        });

        Schema::connection('tenant')->table('hiring_approvals', function (Blueprint $table): void {
            $table->dropColumn([
                'offer_letter_requested_at',
                'offer_letter_sent_at',
                'offer_letter_sent_by',
                'offer_letter_sent_by_name',
                'offer_letter_email_status',
                'offer_letter_failed_at',
                'offer_letter_error',
                'offer_letter_reference',
            ]);
        });
    }
};
