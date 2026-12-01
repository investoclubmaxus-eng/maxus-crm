<?php

namespace App\Http\Requests\CompanyRealEstate\JobApplication;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'alternate_phone' => ['nullable', 'string', 'max:30'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:30'],
            'current_location' => ['nullable', 'string', 'max:200'],
            'highest_qualification' => ['nullable', 'string', 'max:150'],
            'total_experience_years' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'current_ctc' => ['nullable', 'numeric', 'min:0'],
            'expected_ctc' => ['nullable', 'numeric', 'min:0'],
            'resume_path' => ['nullable', 'string', 'max:500'],
            'resume' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
            'additional_document_path' => ['nullable', 'string', 'max:500'],
            'additional_document' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'designation_id' => ['nullable', 'integer'],
            'application_status' => ['nullable', 'string', Rule::in(['submitted', 'screening', 'shortlisted', 'interview', 'hired', 'rejected'])],
            'current_stage' => ['nullable', 'string', Rule::in(['screening', 'interview', 'offer', 'hired', 'rejected'])],
            'screening_remarks' => ['nullable', 'string', 'max:2000'],
            'rejection_reason' => ['nullable', 'string', 'max:2000'],
            'job_opening_vacancies' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'Candidate first name is required.',
            'first_name.max' => 'First name cannot exceed 100 characters.',
            'email.required' => 'Candidate email address is required.',
            'email.email' => 'Please provide a valid email address.',
            'phone.required' => 'Primary contact number is required.',
            'resume.max' => 'Resume file cannot exceed 10MB in size.',
            'resume.mimes' => 'Resume must be a PDF, DOC, or DOCX document.',
        ];
    }
}
