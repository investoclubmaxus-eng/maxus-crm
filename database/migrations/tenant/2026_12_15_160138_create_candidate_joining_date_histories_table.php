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
        Schema::connection('tenant')->create('candidate_joining_date_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('candidate_id');
            $table->date('old_joining_date')->nullable();
            $table->date('new_joining_date');
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('changed_by');
            $table->timestamp('changed_at');

            $table->index(['candidate_id', 'changed_at'], 'candidate_joining_history_candidate_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('candidate_joining_date_histories');
    }
};
