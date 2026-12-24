<?php

namespace Tests\Feature\CompanyRealEstate;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\OfferLetterTemplate;
use App\Models\User;
use App\Services\CompanyRealEstate\OfferLetterTemplateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfferLetterTemplateControllerTest extends TestCase
{
    public function test_unauthenticated_user_receives_401_for_template_endpoints(): void
    {
        $this->getJson('/api/company/hiring-process/offer-letter-templates')
            ->assertUnauthorized();

        $this->getJson('/api/company/hiring-process/offer-letter-templates/1/sample-pdf')
            ->assertUnauthorized();
    }

    public function test_authenticated_company_admin_receives_company_profile_details_from_template_api(): void
    {
        $context = $this->createCompanyContext();

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/offer-letter-templates', $context['headers'])
            ->assertOk()
            ->assertJsonPath('company_details.company_name', 'Template Test Company')
            ->assertJsonPath('company_details.company_address', "10 Test Street\nTest City, India")
            ->assertJsonPath('company_details.company_email', 'hr@example.test')
            ->assertJsonPath('company_details.company_phone', '+91-555-0101');
    }

    public function test_company_admin_cannot_override_company_profile_details_in_template_request(): void
    {
        $context = $this->createCompanyContext();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson('/api/company/hiring-process/offer-letter-templates', [
                'template_type' => 'experienced',
                'name' => 'Experienced Offer',
                'company_name' => 'Different Company',
                'company_address' => 'Different address',
                'company_email' => 'different@example.test',
                'company_phone' => '123456789',
                'logo_path' => 'another-company/logo.png',
            ], $context['headers'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'company_name',
                'company_address',
                'company_email',
                'company_phone',
                'logo_path',
            ]);

        $this->assertDatabaseCount('offer_letter_templates', 0, 'tenant');

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson('/api/company/hiring-process/offer-letter-templates', [
                'template_type' => 'experienced',
                'name' => 'Experienced Offer',
                'content_html' => '<p>Original content</p>',
            ], $context['headers'])
            ->assertCreated();

        $template = OfferLetterTemplate::on('tenant')->firstOrFail();
        $this->assertTrue($template->is_active);

        $this->actingAs($context['admin'], 'sanctum')
            ->putJson("/api/company/hiring-process/offer-letter-templates/{$template->id}", [
                'content_html' => '<p>Changed content</p>',
                'logo_path' => 'another-company/logo.png',
            ], $context['headers'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('logo_path');

        $this->assertDatabaseCount('offer_letter_template_versions', 1, 'tenant');
    }

    public function test_default_templates_seed_for_every_company_sharing_a_tenant_database_without_overwriting_existing_templates(): void
    {
        $context = $this->createCompanyContext();
        $existingTemplate = OfferLetterTemplate::on('tenant')->create([
            'company_id' => $context['company']->id,
            'template_type' => 'experienced',
            'is_active' => true,
            'created_by' => $context['admin']->id,
        ]);
        $existingTemplate->versions()->create([
            'version' => 1,
            'name' => 'Company-edited experienced letter',
            'content_html' => '<p>Approved company wording</p>',
            'created_by' => $context['admin']->id,
        ]);
        $secondCompany = Company::create([
            'name' => 'Shared Database Company',
            'code' => 'SHARED-'.Str::upper(Str::random(8)),
            'email' => 'shared@example.test',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        $migration = require base_path('database/migrations/tenant/2026_12_11_160832_seed_default_offer_letter_templates.php');

        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('offer_letter_templates', 6, 'tenant');
        $this->assertDatabaseCount('offer_letter_template_versions', 6, 'tenant');
        $this->assertDatabaseHas('offer_letter_template_versions', [
            'offer_letter_template_id' => $existingTemplate->id,
            'version' => 1,
            'content_html' => '<p>Approved company wording</p>',
        ], 'tenant');
        $this->assertTrue($existingTemplate->fresh()->is_active);

        $experiencedTemplate = OfferLetterTemplate::on('tenant')
            ->where('company_id', $secondCompany->id)
            ->where('template_type', 'experienced')
            ->firstOrFail();
        $experiencedVersion = $experiencedTemplate->versions()->firstOrFail();
        $internTemplate = OfferLetterTemplate::on('tenant')
            ->where('company_id', $secondCompany->id)
            ->where('template_type', 'intern')
            ->firstOrFail();
        $internVersion = $internTemplate->versions()->firstOrFail();
        $fresherTemplate = OfferLetterTemplate::on('tenant')
            ->where('company_id', $secondCompany->id)
            ->where('template_type', 'fresher')
            ->firstOrFail();
        $fresherVersion = $fresherTemplate->versions()->firstOrFail();

        $this->assertSame($secondCompany->name, $experiencedVersion->company_name);
        $this->assertStringContainsString('6 months', $experiencedVersion->content_html);
        $this->assertStringContainsString('{{annual_ctc}}', $experiencedVersion->content_html);
        $this->assertFalse($internTemplate->is_active);
        $this->assertStringContainsString('{{internship_duration}}', $internVersion->content_html);
        $this->assertStringContainsString('{{stipend_amount}}', $internVersion->content_html);
        $this->assertStringContainsString('Training and probation', $fresherVersion->content_html);
        $this->assertStringNotContainsString('6 months', $fresherVersion->content_html);
        $this->assertSame('Trainee Candidate Offer Letter', $fresherVersion->name);
        $this->assertStringContainsString('TRAINEE CANDIDATE', $fresherVersion->content_html);
    }

    public function test_signature_migration_preserves_old_version_and_replaces_the_name_placeholder(): void
    {
        $context = $this->createCompanyContext();
        $template = OfferLetterTemplate::on('tenant')->create([
            'company_id' => $context['company']->id,
            'template_type' => 'experienced',
            'is_active' => true,
        ]);
        $template->versions()->create([
            'version' => 1,
            'name' => 'Legacy offer',
            'authorized_person_name' => 'Old signatory',
            'content_html' => '<p>{{ authorized_person_name }}</p>',
        ]);

        (require base_path('database/migrations/tenant/2026_12_13_120426_add_authorized_person_signature_path_to_offer_letter_template_versions_table.php'))->up();

        $this->assertDatabaseHas('offer_letter_template_versions', [
            'offer_letter_template_id' => $template->id,
            'version' => 1,
            'authorized_person_name' => 'Old signatory',
            'content_html' => '<p>{{ authorized_person_name }}</p>',
        ], 'tenant');

        $currentVersion = $template->versions()->orderByDesc('version')->firstOrFail();
        $this->assertSame(2, $currentVersion->version);
        $this->assertNull($currentVersion->authorized_person_name);
        $this->assertSame('<p>{{authorized_person_signature}}</p>', $currentVersion->content_html);
    }

    public function test_renaming_fresher_template_preserves_old_version_and_active_status(): void
    {
        $context = $this->createCompanyContext();
        $seedMigration = require base_path('database/migrations/tenant/2026_12_11_160832_seed_default_offer_letter_templates.php');
        $seedMigration->up();

        $template = OfferLetterTemplate::on('tenant')
            ->where('company_id', $context['company']->id)
            ->where('template_type', 'fresher')
            ->firstOrFail();
        $template->update(['is_active' => true]);
        $firstVersion = $template->versions()->firstOrFail();
        $firstVersion->update([
            'name' => 'Fresher Candidate Offer Letter',
            'content_html' => str_replace('TRAINEE CANDIDATE', 'FRESHER CANDIDATE', $firstVersion->content_html),
        ]);
        $migration = require base_path('database/migrations/tenant/2026_12_13_115640_rename_fresher_offer_templates_to_trainee.php');

        $migration->up();
        $migration->up();

        $versions = $template->versions()->get();
        $this->assertCount(2, $versions);
        $this->assertSame('Trainee Candidate Offer Letter', $versions[0]->name);
        $this->assertStringContainsString('TRAINEE CANDIDATE', $versions[0]->content_html);
        $this->assertSame('Fresher Candidate Offer Letter', $versions[1]->name);
        $this->assertStringContainsString('FRESHER CANDIDATE', $versions[1]->content_html);
        $this->assertTrue($template->fresh()->is_active);
        $this->assertSame(1, $firstVersion->version);
    }

    public function test_company_admin_downloads_a_pdf_sample_for_a_template_with_content(): void
    {
        $context = $this->createCompanyContext();
        Storage::fake('public');
        $signaturePath = $this->fakeSignatureImage('signature.jpg')
            ->store("offer-letter-signatures/{$context['company']->id}", 'public');
        $template = OfferLetterTemplate::on('tenant')->create([
            'company_id' => $context['company']->id,
            'template_type' => 'experienced',
            'is_active' => false,
        ]);
        $template->versions()->create([
            'version' => 1,
            'name' => 'Experienced Sample',
            'company_name' => 'Template Test Company',
            'authorized_person_signature_path' => $signaturePath,
            'content_html' => '<h2>Offer letter</h2><p>{{candidate_name}}</p><p>{{authorized_person_signature}}</p>',
        ]);

        $response = $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/hiring-process/offer-letter-templates/{$template->id}/sample-pdf", $context['headers'])
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertSame('%PDF-', substr($response->getContent(), 0, 5));
    }

    public function test_signature_image_is_converted_to_pdf_safe_data_uri_html(): void
    {
        Storage::fake('public');
        $context = $this->createCompanyContext();
        $signaturePath = $this->fakeSignatureImage('signature.jpg')
            ->store("offer-letter-signatures/{$context['company']->id}", 'public');

        $signatureHtml = app(OfferLetterTemplateService::class)->signatureImageHtml($signaturePath);

        $this->assertStringContainsString('data:image/jpeg;base64,', $signatureHtml);
        $this->assertStringContainsString('alt="Authorized signature"', $signatureHtml);
        $this->assertSame('', app(OfferLetterTemplateService::class)->signatureImageHtml(null));
    }

    public function test_sample_pdf_returns_422_when_template_content_is_missing(): void
    {
        $context = $this->createCompanyContext();
        $emptyTemplate = OfferLetterTemplate::on('tenant')->create([
            'company_id' => $context['company']->id,
            'template_type' => 'fresher',
            'is_active' => false,
        ]);
        $emptyTemplate->versions()->create([
            'version' => 1,
            'name' => 'Empty Sample',
        ]);

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/hiring-process/offer-letter-templates/{$emptyTemplate->id}/sample-pdf", $context['headers'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Add letter content before downloading a sample PDF.');
    }

    public function test_template_html_sanitizer_removes_executable_markup_and_preserves_formatting(): void
    {
        $sanitizedHtml = app(OfferLetterTemplateService::class)
            ->sanitizeContentHtml('<p style="text-align: center" onclick="alert(1)">Hello <strong>candidate</strong></p><script>alert(2)</script>');

        $this->assertStringContainsString('<p style="text-align: center;">Hello <strong>candidate</strong></p>', $sanitizedHtml);
        $this->assertStringNotContainsString('onclick', $sanitizedHtml);
        $this->assertStringNotContainsString('script', $sanitizedHtml);
        $this->assertStringNotContainsString('alert(', $sanitizedHtml);
    }

    public function test_company_admin_creates_and_edits_templates_as_immutable_versions(): void
    {
        $context = $this->createCompanyContext();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson('/api/company/hiring-process/offer-letter-templates', [
                'template_type' => 'experienced',
                'name' => 'Experienced Offer',
                'content_html' => '<p>Initial content</p>',
            ], $context['headers'])
            ->assertCreated()
            ->assertJsonPath('data.template_type', 'experienced')
            ->assertJsonPath('data.current_version.version', 1)
            ->assertJsonPath('data.current_version.company_name', 'Template Test Company');

        $template = OfferLetterTemplate::on('tenant')->firstOrFail();

        $this->actingAs($context['admin'], 'sanctum')
            ->putJson("/api/company/hiring-process/offer-letter-templates/{$template->id}", [
                'content_html' => '<p>Updated content</p>',
            ], $context['headers'])
            ->assertOk()
            ->assertJsonPath('data.current_version.version', 2)
            ->assertJsonPath('data.current_version.content_html', '<p>Updated content</p>');

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/hiring-process/offer-letter-templates/{$template->id}/history", $context['headers'])
            ->assertOk()
            ->assertJsonPath('data.data.0.version', 2)
            ->assertJsonPath('data.data.1.version', 1);

        $this->actingAs($context['admin'], 'sanctum')
            ->patchJson("/api/company/hiring-process/offer-letter-templates/{$template->id}/status", [
                'is_active' => true,
            ], $context['headers'])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->actingAs($context['admin'], 'sanctum')
            ->patchJson("/api/company/hiring-process/offer-letter-templates/{$template->id}/status", [
                'is_active' => false,
            ], $context['headers'])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseCount('offer_letter_template_versions', 2, 'tenant');
        $this->assertDatabaseHas('offer_letter_template_versions', [
            'offer_letter_template_id' => $template->id,
            'version' => 1,
            'content_html' => '<p>Initial content</p>',
        ], 'tenant');
        $this->assertDatabaseHas('offer_letter_template_versions', [
            'offer_letter_template_id' => $template->id,
            'version' => 2,
            'content_html' => '<p>Updated content</p>',
        ], 'tenant');
        $this->assertSame(3, ActivityLog::on('landlord')
            ->where('module', 'offer_letter_templates')
            ->count());
    }

    public function test_company_admin_uploads_and_removes_signature_images_as_immutable_versions(): void
    {
        Storage::fake('public');
        $context = $this->createCompanyContext();

        $created = $this->actingAs($context['admin'], 'sanctum')
            ->post('/api/company/hiring-process/offer-letter-templates', [
                'template_type' => 'experienced',
                'name' => 'Experienced Offer',
                'content_html' => '<p>{{authorized_person_signature}}</p>',
                'signature_image' => $this->fakeSignatureImage('signature.jpg'),
            ], $context['headers'])
            ->assertCreated()
            ->assertJsonMissingPath('data.current_version.authorized_person_name');

        $template = OfferLetterTemplate::on('tenant')->firstOrFail();
        $signaturePath = $created->json('data.current_version.authorized_person_signature_path');
        $this->assertNotEmpty($signaturePath);
        Storage::disk('public')->assertExists($signaturePath);

        $replacement = $this->actingAs($context['admin'], 'sanctum')
            ->post("/api/company/hiring-process/offer-letter-templates/{$template->id}", [
                '_method' => 'PUT',
                'name' => 'Experienced Offer',
                'content_html' => '<p>{{authorized_person_signature}}</p>',
                'signature_image' => $this->fakeSignatureImage('replacement.jpg'),
            ], $context['headers'])
            ->assertOk();
        $replacementPath = $replacement->json('data.current_version.authorized_person_signature_path');
        $this->assertNotSame($signaturePath, $replacementPath);
        Storage::disk('public')->assertExists($replacementPath);

        $this->actingAs($context['admin'], 'sanctum')
            ->post("/api/company/hiring-process/offer-letter-templates/{$template->id}", [
                '_method' => 'PUT',
                'name' => 'Experienced Offer',
                'authorized_person_designation' => 'HR Director',
                'content_html' => '<p>{{authorized_person_signature}}</p>',
                'remove_signature_image' => '1',
            ], $context['headers'])
            ->assertOk()
            ->assertJsonPath('data.current_version.authorized_person_signature_path', null);

        $this->assertDatabaseHas('offer_letter_template_versions', [
            'offer_letter_template_id' => $template->id,
            'version' => 1,
            'authorized_person_signature_path' => $signaturePath,
        ], 'tenant');
        $this->assertDatabaseHas('offer_letter_template_versions', [
            'offer_letter_template_id' => $template->id,
            'version' => 2,
            'authorized_person_signature_path' => $replacementPath,
        ], 'tenant');
        $this->assertDatabaseHas('offer_letter_template_versions', [
            'offer_letter_template_id' => $template->id,
            'version' => 3,
            'authorized_person_signature_path' => null,
        ], 'tenant');
        Storage::disk('public')->assertExists($signaturePath);
        Storage::disk('public')->assertExists($replacementPath);
    }

    public function test_signature_upload_rejects_non_png_and_jpeg_files(): void
    {
        $context = $this->createCompanyContext();

        $this->actingAs($context['admin'], 'sanctum')
            ->post('/api/company/hiring-process/offer-letter-templates', [
                'template_type' => 'experienced',
                'name' => 'Experienced Offer',
                'signature_image' => UploadedFile::fake()->create('signature.svg', 2, 'image/svg+xml'),
            ], $context['headers'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('signature_image');

        $this->assertDatabaseCount('offer_letter_templates', 0, 'tenant');
    }

    public function test_template_cannot_be_activated_without_content_and_duplicate_types_are_rejected(): void
    {
        $context = $this->createCompanyContext();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson('/api/company/hiring-process/offer-letter-templates', [
                'template_type' => 'fresher',
                'name' => 'Fresher Offer',
            ], $context['headers'])
            ->assertCreated();

        $template = OfferLetterTemplate::on('tenant')->firstOrFail();

        $this->actingAs($context['admin'], 'sanctum')
            ->patchJson("/api/company/hiring-process/offer-letter-templates/{$template->id}/status", [
                'is_active' => true,
            ], $context['headers'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson('/api/company/hiring-process/offer-letter-templates', [
                'template_type' => 'fresher',
                'name' => 'Duplicate Fresher Offer',
                'content_html' => '<p>Content</p>',
            ], $context['headers'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('template_type');

        $this->assertDatabaseCount('offer_letter_templates', 1, 'tenant');
        $this->assertFalse($template->fresh()->is_active);
    }

    public function test_admin_cannot_select_another_company_or_view_its_template(): void
    {
        $context = $this->createCompanyContext();
        $otherCompany = Company::create([
            'name' => 'Other Company',
            'code' => 'OTHER-'.Str::upper(Str::random(8)),
            'email' => 'other@example.test',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        $otherTemplate = OfferLetterTemplate::on('tenant')->create([
            'company_id' => $otherCompany->id,
            'template_type' => 'intern',
            'is_active' => false,
        ]);

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/offer-letter-templates', [
                ...$context['headers'],
                'X-Company-Id' => (string) $otherCompany->id,
            ])
            ->assertForbidden();

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/hiring-process/offer-letter-templates/{$otherTemplate->id}", $context['headers'])
            ->assertNotFound();

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/hiring-process/offer-letter-templates/{$otherTemplate->id}/sample-pdf", $context['headers'])
            ->assertNotFound();
    }

    public function test_sub_admin_cannot_manage_company_wide_templates(): void
    {
        $context = $this->createCompanyContext('Sub Admin');

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/offer-letter-templates', $context['headers'])
            ->assertForbidden();
    }

    /**
     * @return array{admin: User, company: Company, headers: array<string, string>}
     */
    private function createCompanyContext(string $userType = 'Admin'): array
    {
        config([
            'multitenancy.landlord_database_connection_name' => 'landlord',
            'database.connections.landlord.driver' => 'sqlite',
            'database.connections.landlord.database' => ':memory:',
            'database.connections.tenant.driver' => 'sqlite',
            'database.connections.tenant.database' => ':memory:',
        ]);
        DB::purge('landlord');
        DB::purge('tenant');

        Schema::connection('landlord')->create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('status');
            $table->string('database')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::connection('landlord')->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('user_type');
            $table->string('status');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::connection('landlord')->create('company_user_access', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role');
            $table->string('status');
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamps();
        });
        Schema::connection('landlord')->create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('module');
            $table->string('action');
            $table->text('description');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        $company = Company::create([
            'name' => 'Template Test Company',
            'code' => 'TEMPLATE-'.Str::upper(Str::random(8)),
            'email' => 'hr@example.test',
            'phone' => '+91-555-0101',
            'address' => '10 Test Street',
            'city' => 'Test City',
            'country' => 'India',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        $admin = User::create([
            'name' => 'Template Admin',
            'email' => Str::lower(Str::random(12)).'@example.test',
            'password' => 'password',
            'user_type' => $userType,
            'status' => 'active',
        ]);
        DB::connection('landlord')->table('company_user_access')->insert([
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'role' => Str::lower(str_replace(' ', '_', $userType)),
            'status' => 'active',
            'is_default' => true,
        ]);

        $company->makeCurrent();
        (require base_path('database/migrations/tenant/2026_12_11_153004_create_offer_letter_templates_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_11_153006_create_offer_letter_template_versions_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_13_120426_add_authorized_person_signature_path_to_offer_letter_template_versions_table.php'))->up();

        return [
            'admin' => $admin,
            'company' => $company,
            'headers' => [
                'X-Company-Id' => (string) $company->id,
                'Accept' => 'application/json',
            ],
        ];
    }

    private function fakeSignatureImage(string $filename): UploadedFile
    {
        $imageContent = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAFU/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9k=', true);
        if ($imageContent === false) {
            throw new \RuntimeException('The JPEG test image could not be decoded.');
        }

        return UploadedFile::fake()->createWithContent(
            $filename,
            $imageContent
        );
    }
}
