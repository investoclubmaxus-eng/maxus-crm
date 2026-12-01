<?php

namespace Tests\Feature\CompanyRealEstate;

use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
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

    public function test_grade_creation_requires_name_department_and_designations(): void
    {
        $auth = $this->authenticateAdmin();

        $response = $this->postJson('/api/company/grades-store', [], $auth['headers']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'department_id', 'designation_ids']);
    }

    public function test_authenticated_user_can_create_update_and_delete_grade(): void
    {
        $auth = $this->authenticateAdmin();
        $companyId = $auth['company']?->id ?? 1;

        $dept = Department::where('company_id', $companyId)->first() ?? Department::first();
        $desig = Designation::where('company_id', $companyId)->first() ?? Designation::first();

        $this->assertNotNull($dept, 'Department must exist for test.');
        $this->assertNotNull($desig, 'Designation must exist for test.');

        // 1. Create Grade
        $createPayload = [
            'name' => 'Automated Test Grade',
            'department_id' => $dept->id,
            'grade_code' => 'GRD-TEST-01',
            'description' => 'Test grade description',
            'status' => 'active',
            'designation_ids' => [$desig->id],
        ];

        $createResponse = $this->postJson('/api/company/grades-store', $createPayload, $auth['headers']);

        $createResponse->assertCreated()
            ->assertJsonPath('success', true);

        $gradeId = $createResponse->json('data.id');
        $this->assertNotEmpty($gradeId);

        // 2. View Grade
        $showResponse = $this->getJson("/api/company/grades-show/{$gradeId}", $auth['headers']);
        $showResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $gradeId);

        // 3. Update Grade
        $updatePayload = [
            'name' => 'Automated Test Grade Updated',
            'department_id' => $dept->id,
            'description' => 'Updated description',
            'status' => 'active',
            'designation_ids' => [$desig->id],
        ];

        $updateResponse = $this->putJson("/api/company/grades-update/{$gradeId}", $updatePayload, $auth['headers']);
        $updateResponse->assertOk()
            ->assertJsonPath('success', true);

        // 4. Update Status
        $statusResponse = $this->patchJson("/api/company/grades-status/{$gradeId}", ['status' => 'inactive'], $auth['headers']);
        $statusResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'inactive');

        // 5. Delete Grade
        $deleteResponse = $this->deleteJson("/api/company/grades-destroy/{$gradeId}", [], $auth['headers']);
        $deleteResponse->assertOk()
            ->assertJsonPath('success', true);
    }
}
