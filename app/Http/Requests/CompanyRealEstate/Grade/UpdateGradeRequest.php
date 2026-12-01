<?php

namespace App\Http\Requests\CompanyRealEstate\Grade;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGradeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('name') && $this->has('grade_name')) {
            $this->merge(['name' => $this->input('grade_name')]);
        }
        if (! $this->has('grade_name') && $this->has('name')) {
            $this->merge(['grade_name' => $this->input('name')]);
        }
    }

    public function rules(): array
    {
        return [
            'company_id' => [
                'nullable',
                'integer',
                'exists:companies,id',
            ],

            'department_id' => [
                'required',
                'integer',
                'exists:departments,id',
            ],

            'grade_code' => [
                'nullable',
                'string',
                'max:50',
            ],

            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'grade_name' => [
                'nullable',
                'string',
                'max:150',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'status' => [
                'nullable',
                'string',
                Rule::in(['active', 'inactive']),
            ],

            'designation_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'designation_ids.*' => [
                'integer',
                'exists:designations,id',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'department_id.required' => 'Department is required.',
            'department_id.exists' => 'The selected department is invalid.',
            'name.required' => 'Grade name is required.',
            'designation_ids.required' => 'Please assign at least one designation to this grade.',
            'designation_ids.min' => 'Please assign at least one designation to this grade.',
        ];
    }
}
