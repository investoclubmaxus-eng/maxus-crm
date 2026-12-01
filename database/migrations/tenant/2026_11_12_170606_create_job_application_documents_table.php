
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('job_application_documents', function (Blueprint $table) {
            $table->id();

            $table->foreignId('job_application_id')
                ->constrained('job_applications')
                ->cascadeOnDelete();

            // Resume, photograph, certificate, experience letter, etc.
            $table->string('document_type', 100);

            // Original uploaded filename
            $table->string('original_name');

            // File location in CRM private storage
            $table->string('file_path');

            $table->string('mime_type', 150)->nullable();

            $table->unsignedBigInteger('file_size')->nullable();

            // Original document ID from Job Portal, for retry protection
            $table->unsignedBigInteger('source_document_id')->nullable();

            $table->string('source_system', 50)->nullable();

            $table->timestamps();

            $table->unique(
                ['source_system', 'source_document_id'],
                'job_application_documents_source_unique'
            );

            $table->index('job_application_id');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')
            ->dropIfExists('job_application_documents');
    }
};
