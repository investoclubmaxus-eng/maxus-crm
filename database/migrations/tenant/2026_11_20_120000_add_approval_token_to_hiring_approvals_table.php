<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('hiring_approvals', function (Blueprint $table) {
            if (! Schema::connection('tenant')->hasColumn('hiring_approvals', 'approval_token')) {
                $table->string('approval_token', 100)->nullable()->unique()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('hiring_approvals', function (Blueprint $table) {
            if (Schema::connection('tenant')->hasColumn('hiring_approvals', 'approval_token')) {
                $table->dropColumn('approval_token');
            }
        });
    }
};
