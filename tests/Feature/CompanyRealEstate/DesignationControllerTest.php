<?php

namespace Tests\Feature\CompanyRealEstate;

use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Grade;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DesignationControllerTest extends TestCase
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

    public function test_unauthenticated_request_cannot_list_designations(): void
    {
        $response = $this->getJson('/api/company/designations');
        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_list_designations(): void
    {
        $auth = $this->authenticateAdmin();

        $response = $this->getJson('/api/company/designations', $auth['headers']);

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data',
            ]);
    }

    public function test_authenticated_user_can_get_next_designation_code(): void
    {
        $auth = $this->authenticateAdmin();

        $response = $this->getJson('/api/company/designations/next-code', $auth['headers']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'code']);
    }

    public function test_selected_grade_is_saved_and_returned_for_designation(): void
    {
        $auth = $this->authenticateAdmin();
        $company = $auth['company'];
        $this->assertNotNull($company, 'An active company must exist for this test.');

        $department = Department::where('company_id', $company->id)->first();
        $this->assertNotNull($department, 'A department must exist for the active company.');

        $gradeIds = [];
        $designationId = null;
        $designationName = 'Designation Grade Test '.Str::random(8);

        try {
            foreach (['First', 'Second'] as $label) {
                $grade = Grade::on('tenant')->create([
                    'company_id' => $company->id,
                    'department_id' => $department->id,
                    'grade_code' => 'GRD-DESIG-'.Str::upper(Str::random(8)),
                    'grade_name' => "Designation Test {$label} Grade",
                    'status' => 'active',
                ]);
                $gradeIds[] = $grade->id;
            }

            $createResponse = $this->postJson('/api/company/designations-store', [
                'name' => $designationName,
                'department_id' => $department->id,
                'grade_id' => $gradeIds[0],
                'status' => 'active',
            ], $auth['headers']);

            $createResponse->assertCreated()
                ->assertJsonPath('data.grade.id', $gradeIds[0]);
            $designationId = $createResponse->json('data.id');

            $updateResponse = $this->putJson("/api/company/designations-update/{$designationId}", [
                'name' => $createResponse->json('data.name'),
                'department_id' => $department->id,
                'grade_id' => $gradeIds[1],
                'status' => 'active',
            ], $auth['headers']);

            $updateResponse->assertOk()
                ->assertJsonPath('data.grade.id', $gradeIds[1]);

            $this->assertSame(
                1,
                DB::connection('tenant')
                    ->table('grade_designations')
                    ->where('designation_id', $designationId)
                    ->count()
            );
            $this->assertSame(
                $gradeIds[1],
                DB::connection('tenant')
                    ->table('grade_designations')
                    ->where('designation_id', $designationId)
                    ->value('grade_id')
            );

            $this->getJson('/api/company/designations?search='.urlencode($designationName), $auth['headers'])
                ->assertOk()
                ->assertJsonPath('data.0.grade.id', $gradeIds[1]);

            $this->getJson("/api/company/designations-show/{$designationId}", $auth['headers'])
                ->assertOk()
                ->assertJsonPath('data.grade.id', $gradeIds[1]);
        } finally {
            if ($designationId !== null) {
                DB::connection('tenant')
                    ->table('grade_designations')
                    ->where('designation_id', $designationId)
                    ->delete();
                Designation::find($designationId)?->delete();
            }

            if ($gradeIds !== []) {
                Grade::on('tenant')->whereIn('id', $gradeIds)->delete();
            }
        }
    }
}
