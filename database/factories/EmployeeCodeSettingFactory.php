<?php

namespace Database\Factories;

use App\Models\EmployeeCodeSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeCodeSetting>
 */
class EmployeeCodeSettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => 1,
            'code_prefix' => 'MAXUS',
            'next_number' => 1,
            'number_padding' => 4,
            'is_active' => true,
        ];
    }
}
