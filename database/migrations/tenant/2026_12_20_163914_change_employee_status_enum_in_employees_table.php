<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $connection = Schema::connection('tenant')->getConnection();

        if ($connection->getDriverName() === 'mysql') {
            DB::connection('tenant')->statement(
                "ALTER TABLE employees MODIFY COLUMN status ENUM('pending','in_progress','active','inactive') NOT NULL DEFAULT 'pending'"
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $connection = Schema::connection('tenant')->getConnection();

        if ($connection->getDriverName() === 'mysql') {
            DB::connection('tenant')->statement(
                "ALTER TABLE employees MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'pending'"
            );
        }
    }
};
