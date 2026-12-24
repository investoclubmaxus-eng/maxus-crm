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
            $table->decimal('stipend_amount', 12, 2)->nullable();
            $table->string('stipend_period', 40)->nullable();
            $table->string('internship_duration', 100)->nullable();
            $table->string('reporting_manager', 150)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('hiring_approvals', function (Blueprint $table): void {
            $table->dropColumn([
                'stipend_amount',
                'stipend_period',
                'internship_duration',
                'reporting_manager',
            ]);
        });
    }
};
