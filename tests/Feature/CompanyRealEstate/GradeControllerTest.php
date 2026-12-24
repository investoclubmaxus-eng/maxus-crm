<?php

namespace Tests\Feature\CompanyRealEstate;

use App\Models\Company;
use App\Models\Department;
use App\Models\Grade;
use App\Models\User;
use Tests\TestCase;

class GradeControllerTest extends TestCase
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

    public function test_unauthenticated_request_cannot_list_grades(): void
    {
        $response = $this->getJson('/api/company/grades');
        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_list_grades(): void
    {
        $auth = $this->authenticateAdmin();

        $response = $this->getJson('/api/company/grades', $auth['headers']);

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data',
                'stats' => ['total', 'active', 'inactive'],
                'pagination' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }

    public function test_authenticated_user_can_get_next_grade_code(): void
    {
        $auth = $this->authenticateAdmin();

        $response = $this->getJson('/api/company/grades/next-code', $auth['headers']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'code']);
    }

    public function test_grade_creation_requires_name_and_department(): void
    {
        $auth = $this->authenticateAdmin();

        $response = $this->postJson('/api/company/grades-store', [], $auth['headers']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'department_id']);
    }

    public function test_authenticated_user_can_create_update_and_delete_grade(): void
    {
        $auth = $this->authenticateAdmin();
        $companyId = $auth['company']?->id ?? 1;

        $dept = Department::where('company_id', $companyId)->first() ?? Department::first();

        $this->assertNotNull($dept, 'Department must exist for test.');

        // 1. Create Grade
        $createPayload = [
            'name' => 'Automated Test Grade',
            'department_id' => $dept->id,
            'grade_code' => 'GRD-TEST-01',
            'description' => 'Test grade description',
            'status' => 'active',
        ];

        $createResponse = $this->postJson('/api/company/grades-store', $createPayload, $auth['headers']);

        $createResponse->assertCreated()
            ->assertJsonPath('success', true);
        $this->assertArrayNotHasKey('designations', $createResponse->json('data'));

        $gradeId = $createResponse->json('data.id');
        $this->assertNotEmpty($gradeId);

        // 2. Confirm list responses do not include designation mappings
        $listResponse = $this->getJson('/api/company/grades?search=GRD-TEST-01', $auth['headers']);
        $listResponse->assertOk();
        $this->assertArrayNotHasKey('designations', $listResponse->json('data.0'));

        // 3. View Grade
        $showResponse = $this->getJson("/api/company/grades-show/{$gradeId}", $auth['headers']);
        $showResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $gradeId);
        $this->assertArrayNotHasKey('designations', $showResponse->json('data'));

        // 4. Update Grade
        $updatePayload = [
            'name' => 'Automated Test Grade Updated',
            'department_id' => $dept->id,
            'description' => 'Updated description',
            'status' => 'active',
        ];

        $updateResponse = $this->putJson("/api/company/grades-update/{$gradeId}", $updatePayload, $auth['headers']);
        $updateResponse->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(
            'Automated Test Grade Updated',
            Grade::on('tenant')->findOrFail($gradeId)->grade_name
        );

        // 5. Update Status
        $statusResponse = $this->patchJson("/api/company/grades-status/{$gradeId}", ['status' => 'inactive'], $auth['headers']);
        $statusResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'inactive');

        // 6. Delete Grade
        $deleteResponse = $this->deleteJson("/api/company/grades-destroy/{$gradeId}", [], $auth['headers']);
        $deleteResponse->assertOk()
            ->assertJsonPath('success', true);
    }
}
