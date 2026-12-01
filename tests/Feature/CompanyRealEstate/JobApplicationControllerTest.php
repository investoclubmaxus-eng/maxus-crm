<?php

namespace Tests\Feature\CompanyRealEstate;

use App\Models\Company;
use App\Models\User;
use Tests\TestCase;

class JobApplicationControllerTest extends TestCase
{
    private function authenticateAdmin(): array
    {
        $user = User::where('user_type', 'Super Admin')->first() ?? User::factory()->create([
            'user_type' => 'Super Admin',
            'status' => 'active',
        ]);

        $company = Company::first();
        if ($company) {
            $company->makeCurrent();
        }

        $token = $user->createToken('test-token')->plainTextToken;

        return [
            'user' => $user,
            'company' => $company,
            'headers' => [
                'Authorization' => "Bearer {$token}",
                'X-Company-Id' => (string) ($company?->id ?? 1),
                'Accept' => 'application/json',
            ],
        ];
    }

    public function test_unauthenticated_request_cannot_list_applications(): void
    {
        $response = $this->getJson('/api/company/hiring-process/applications');
        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_list_applications(): void
    {
        $auth = $this->authenticateAdmin();

        $response = $this->getJson('/api/company/hiring-process/applications', $auth['headers']);

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data',
                'pagination' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }

    public function test_authenticated_user_can_get_applications_stats(): void
    {
        $auth = $this->authenticateAdmin();

        $response = $this->getJson('/api/company/hiring-process/applications/stats', $auth['headers']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'data']);
    }

    public function test_authenticated_user_can_get_next_application_code(): void
    {
        $auth = $this->authenticateAdmin();

        $response = $this->getJson('/api/company/hiring-process/applications/next-code', $auth['headers']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'code']);
    }

    public function test_can_create_and_update_application_with_documents(): void
    {
        $auth = $this->authenticateAdmin();

        // 1. Create with resume and additional document
        $payload = [
            'first_name' => 'TestApplicant',
            'last_name' => 'Documents',
            'email' => 'test.documents.'.uniqid().'@example.com',
            'phone' => '9876543210',
            'resume_path' => 'http://127.0.0.1:8000/storage/resumes/test_resume.pdf',
            'additional_document_path' => 'http://127.0.0.1:8000/storage/documents/test_additional.pdf',
            'application_status' => 'submitted',
        ];

        $createRes = $this->postJson('/api/company/hiring-process/applications-store', $payload, $auth['headers']);
        $createRes->assertCreated()
            ->assertJsonPath('success', true);

        $appId = $createRes->json('data.id');
        $this->assertNotNull($appId);

        // 2. Show application and assert documents loaded
        $showRes = $this->getJson("/api/company/hiring-process/applications-show/{$appId}", $auth['headers']);
        $showRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.resume_path', 'http://127.0.0.1:8000/storage/resumes/test_resume.pdf')
            ->assertJsonPath('data.additional_document_path', 'http://127.0.0.1:8000/storage/documents/test_additional.pdf');

        // 3. Update application additional document
        $updatePayload = [
            'first_name' => 'TestApplicant',
            'last_name' => 'DocumentsUpdated',
            'email' => $payload['email'],
            'phone' => '9876543210',
            'resume_path' => 'http://127.0.0.1:8000/storage/resumes/test_resume_v2.pdf',
            'additional_document_path' => 'http://127.0.0.1:8000/storage/documents/test_additional_v2.pdf',
        ];

        $updateRes = $this->putJson("/api/company/hiring-process/applications-update/{$appId}", $updatePayload, $auth['headers']);
        $updateRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.resume_path', 'http://127.0.0.1:8000/storage/resumes/test_resume_v2.pdf')
            ->assertJsonPath('data.additional_document_path', 'http://127.0.0.1:8000/storage/documents/test_additional_v2.pdf');

        // Clean up
        $this->deleteJson("/api/company/hiring-process/applications-destroy/{$appId}", [], $auth['headers']);
    }
}
