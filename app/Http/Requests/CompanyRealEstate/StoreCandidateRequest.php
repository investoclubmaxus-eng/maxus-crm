<?php

namespace App\Http\Requests\CompanyRealEstate;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCandidateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'offer_letter_id' => ['required', 'integer'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:2000'],
            'experience_years' => ['required', 'numeric', 'min:0', 'max:99'],
            'experience_months' => ['required', 'integer', 'min:0', 'max:11'],
            'department_id' => ['required', 'integer'],
            'designation_id' => ['required', 'integer'],
            'grade_id' => ['nullable', 'integer'],
            'employment_type' => ['nullable', 'string', 'max:40'],
            'joining_date' => ['required', 'date'],
            'reporting_manager_id' => ['required', 'integer'],
            'password' => ['required', 'string', 'regex:/^\d{8}$/'],
        ];
    }
}
