<?php

namespace Tests\Feature\CompanyRealEstate;

use App\Models\Company;
use App\Models\User;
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
}
