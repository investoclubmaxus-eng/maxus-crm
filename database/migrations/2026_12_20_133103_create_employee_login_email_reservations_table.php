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
        Schema::connection($this->landlordConnection())->create('employee_login_email_reservations', function (Blueprint $table): void {
            $table->id();
            $table->string('email', 255)->unique();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('candidate_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->landlordConnection())->dropIfExists('employee_login_email_reservations');
    }

    private function landlordConnection(): string
    {
        return (string) (config('multitenancy.landlord_database_connection_name')
            ?: config('database.default'));
    }
};
