<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection('tenant');

        if (! Schema::connection('tenant')->hasTable('offer_letter_templates')
            || ! Schema::connection('tenant')->hasTable('offer_letter_template_versions')) {
            return;
        }

        $templates = $connection->table('offer_letter_templates')
            ->where('template_type', 'fresher')
            ->get();

        foreach ($templates as $template) {
            $currentVersion = $connection->table('offer_letter_template_versions')
                ->where('offer_letter_template_id', $template->id)
                ->orderByDesc('version')
                ->first();

            if (! $currentVersion) {
                continue;
            }

            $content = str_ireplace(
                ['FRESHER CANDIDATE', 'Fresher Candidate'],
                ['TRAINEE CANDIDATE', 'Trainee Candidate'],
                (string) $currentVersion->content_html
            );

            if (
                $currentVersion->name === 'Trainee Candidate Offer Letter'
                && $currentVersion->content_html === $content
            ) {
                continue;
            }

            $now = now();
            $connection->table('offer_letter_template_versions')->insert([
                'offer_letter_template_id' => $template->id,
                'version' => $currentVersion->version + 1,
                'name' => 'Trainee Candidate Offer Letter',
                'company_name' => $currentVersion->company_name,
                'company_address' => $currentVersion->company_address,
                'company_email' => $currentVersion->company_email,
                'company_phone' => $currentVersion->company_phone,
                'logo_path' => $currentVersion->logo_path,
                'authorized_person_name' => $currentVersion->authorized_person_name,
                'authorized_person_designation' => $currentVersion->authorized_person_designation,
                'content_html' => $content,
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Keep the new version so existing offer history remains consistent.
    }
};
