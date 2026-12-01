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
        Schema::connection('tenant')->create('hiring_workflow_email_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('hiring_approval_id')->nullable();
            $table->string('event_type', 80);
            $table->string('recipient', 255);
            $table->string('notification_key', 190)->unique();
            $table->string('status', 20)->default('queued');
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('metadata')->nullable();
            $table->index(['application_id', 'event_type'], 'hiring_email_application_event_idx');
            $table->index(['hiring_approval_id', 'status'], 'hiring_email_approval_status_idx');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('hiring_workflow_email_logs');
    }
};
