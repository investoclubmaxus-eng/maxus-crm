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
        Schema::connection('tenant')->create('offer_letter_template_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_letter_template_id')
                ->constrained('offer_letter_templates')
                ->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('name', 150);
            $table->string('company_name')->nullable();
            $table->longText('company_address')->nullable();
            $table->string('company_email')->nullable();
            $table->string('company_phone', 50)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('authorized_person_name')->nullable();
            $table->string('authorized_person_designation')->nullable();
            $table->longText('content_html')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(
                ['offer_letter_template_id', 'version'],
                'offer_letter_template_versions_template_version_unique'
            );
            $table->index(
                ['offer_letter_template_id', 'created_at'],
                'offer_letter_template_versions_history_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('offer_letter_template_versions');
    }
};
