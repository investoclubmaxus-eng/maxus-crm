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
        if (! Schema::connection('tenant')->hasTable('offer_letter_templates')) {
            return;
        }
        if (! Schema::connection('tenant')->hasTable('offer_letter_template_versions')) {
            return;
        }

        $templates = DB::connection('tenant')
            ->table('offer_letter_templates')
            ->orderBy('company_id')
            ->orderBy('template_type')
            ->orderBy('id')
            ->get(['id', 'company_id', 'template_type', 'is_active']);

        foreach ($templates as $template) {
            $hasActive = DB::connection('tenant')
                ->table('offer_letter_templates')
                ->where('company_id', $template->company_id)
                ->where('template_type', $template->template_type)
                ->where('is_active', true)
                ->exists();

            if ($hasActive) {
                continue;
            }

            $hasContent = DB::connection('tenant')
                ->table('offer_letter_template_versions')
                ->where('offer_letter_template_id', $template->id)
                ->whereNotNull('content_html')
                ->where('content_html', '!=', '')
                ->exists();

            if ($hasContent) {
                DB::connection('tenant')
                    ->table('offer_letter_templates')
                    ->where('id', $template->id)
                    ->update([
                        'is_active' => true,
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep activation changes; they are data restoration, not schema reversal.
    }
};
