<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('tenant')->hasColumn('offer_letter_template_versions', 'authorized_person_signature_path')) {
            Schema::connection('tenant')->table('offer_letter_template_versions', function (Blueprint $table): void {
                $table->string('authorized_person_signature_path')->nullable();
            });
        }

        $templates = DB::connection('tenant')
            ->table('offer_letter_templates')
            ->get(['id']);

        foreach ($templates as $template) {
            $version = DB::connection('tenant')
                ->table('offer_letter_template_versions')
                ->where('offer_letter_template_id', $template->id)
                ->orderByDesc('version')
                ->first();

            if (! $version || ! is_string($version->content_html)) {
                continue;
            }

            $contentHtml = preg_replace(
                '/\{\{\s*authorized_person_name\s*\}\}/i',
                '{{authorized_person_signature}}',
                $version->content_html
            );

            if ($contentHtml === $version->content_html || $contentHtml === null) {
                continue;
            }

            $newVersion = (array) $version;
            unset($newVersion['id']);
            $newVersion['version'] = $version->version + 1;
            $newVersion['authorized_person_name'] = null;
            $newVersion['content_html'] = $contentHtml;
            $newVersion['created_at'] = now();
            $newVersion['updated_at'] = now();

            DB::connection('tenant')
                ->table('offer_letter_template_versions')
                ->insert($newVersion);
        }
    }

    public function down(): void
    {
        if (Schema::connection('tenant')->hasColumn('offer_letter_template_versions', 'authorized_person_signature_path')) {
            Schema::connection('tenant')->table('offer_letter_template_versions', function (Blueprint $table): void {
                $table->dropColumn('authorized_person_signature_path');
            });
        }
    }
};
