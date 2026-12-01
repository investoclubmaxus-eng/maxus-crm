<?php

namespace App\Http\Requests\CompanyRealEstate\Interview;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreLoiPermissionRequest extends FormRequest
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
            'proposed_ctc' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'proposed_joining_date' => ['required', 'date', 'after_or_equal:today'],
            'compensation_details' => ['nullable', 'string', 'max:10000'],
            'request_remarks' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
