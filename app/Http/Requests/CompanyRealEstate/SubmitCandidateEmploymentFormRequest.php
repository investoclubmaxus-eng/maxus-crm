<?php

namespace App\Http\Requests\CompanyRealEstate;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;

class SubmitCandidateEmploymentFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'father_mother_name' => ['required', 'string', 'max:150'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender' => ['required', 'in:Male,Female,Other,Prefer not to say'],
            'marital_status' => ['required', 'in:Single,Married,Divorced,Widowed'],
            'nationality' => ['required', 'string', 'max:100'],
            'blood_group' => ['required', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-'],
            'alternate_mobile' => ['required', 'string', 'max:30'],
            'highest_education' => ['required', 'string', 'max:200'],
            'current_address_line' => ['required', 'string', 'max:2000'],
            'current_city' => ['required', 'string', 'max:150'],
            'current_pincode' => ['required', 'digits:6'],
            'permanent_address_line' => ['required', 'string', 'max:2000'],
            'permanent_city' => ['required', 'string', 'max:150'],
            'permanent_pincode' => ['required', 'digits:6'],
            'uan' => ['nullable', 'string', 'max:30'],
            'esic_number' => ['nullable', 'string', 'max:30'],
            'passport_number' => ['nullable', 'string', 'max:30'],
            'bank_name' => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'regex:/^[0-9]+$/', 'max:50'],
            'ifsc_code' => ['required', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/i'],
            'bank_branch' => ['required', 'string', 'max:150'],
            'previous_employments_count' => ['nullable', 'integer', 'min:1', 'max:50'],
            'previous_employments' => ['nullable', 'array', 'min:1', 'max:50'],
            'previous_employments.*' => ['required', 'array:company_name,designation,start_date,end_date,last_ctc,notice_period_served,reason_for_leaving'],
            'previous_employments.*.company_name' => ['required', 'string', 'max:200'],
            'previous_employments.*.designation' => ['required', 'string', 'max:150'],
            'previous_employments.*.start_date' => ['required', 'date'],
            'previous_employments.*.end_date' => ['required', 'date'],
            'previous_employments.*.last_ctc' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'previous_employments.*.notice_period_served' => ['required', 'string', 'max:100'],
            'previous_employments.*.reason_for_leaving' => ['required', 'string', 'max:1000'],
            'emergency_contact_name' => ['required', 'string', 'max:150'],
            'emergency_contact_number' => ['required', 'string', 'max:30'],
            'emergency_contact_relationship' => ['required', 'string', 'max:100'],
            'emergency_contact_address' => ['required', 'string', 'max:1000'],
            'emergency_contact_city' => ['required', 'string', 'max:150'],
            'emergency_contact_pincode' => ['required', 'digits:6'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:10240'],
            'education_certificate' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'cancelled_cheque' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'relieving_letter' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $sensitiveFields = [
            'aadhaar_number',
            'pan_number',
            'uan',
            'driving_license_number',
            'passport_number',
            'esic_number',
            'account_number',
            'ifsc_code',
            'alternate_mobile',
            'emergency_contact_number',
        ];

        throw new HttpResponseException(
            redirect()
                ->to($this->getRedirectUrl())
                ->withErrors($validator)
                ->withInput(Arr::except($this->input(), $sensitiveFields))
        );
    }
}
