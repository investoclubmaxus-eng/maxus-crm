<?php

namespace App\Services\CompanyRealEstate;

use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeCodeSetting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class EmployeeCodeGenerator
{
    public function preview(Company $company): ?string
    {
        if (! Schema::connection('tenant')->hasTable('employee_code_settings')) {
            return null;
        }

        $settings = EmployeeCodeSetting::on('tenant')
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->first();

        if (! $settings) {
            return null;
        }

        return $this->format(
            $settings->code_prefix,
            $settings->next_number,
            $settings->number_padding
        );
    }

    public function assign(Employee $employee, Company $company): string
    {
        $settings = EmployeeCodeSetting::on('tenant')
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if (! $settings) {
            throw ValidationException::withMessages([
                'employee_code' => [
                    'Configure an active Employee Code Prefix in Organization Setup before creating an employee.',
                ],
            ]);
        }

        $nextNumber = $settings->next_number;
        do {
            $employeeCode = $this->format(
                $settings->code_prefix,
                $nextNumber,
                $settings->number_padding
            );

            $codeExists = Employee::on('tenant')
                ->where('company_id', $company->id)
                ->where('employee_code', $employeeCode)
                ->exists();

            if ($codeExists) {
                $nextNumber++;
            }
        } while ($codeExists);

        $employee->update(['employee_code' => $employeeCode]);
        $settings->update(['next_number' => $nextNumber + 1]);

        return $employeeCode;
    }

    private function format(string $prefix, int $number, int $padding): string
    {
        return $prefix.str_pad((string) $number, $padding, '0', STR_PAD_LEFT);
    }
}
