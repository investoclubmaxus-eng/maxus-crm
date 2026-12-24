<?php

namespace App\Http\Requests\CompanyRealEstate;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CandidateOnboardingDocumentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $documentRules = [
            'required',
            'file',
            'mimes:pdf,jpg,jpeg,png',
            'extensions:pdf,jpg,jpeg,png',
            'max:10240',
        ];

        return [
            'identity_document' => $documentRules,
            'pan_document' => $documentRules,
            'aadhaar_name' => ['nullable', 'string', 'max:150'],
            'aadhaar_last_four' => ['nullable', 'digits:4'],
            'aadhaar_ocr_proof' => ['required', 'string', 'max:20000'],
            'aadhaar_manual_review_requested' => ['sometimes', 'accepted'],
            'pan_name' => ['nullable', 'string', 'max:150'],
            'pan_number' => ['nullable', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/D'],
            'pan_ocr_proof' => ['required', 'string', 'max:20000'],
            'pan_manual_review_requested' => ['sometimes', 'accepted'],
            'bank_statements' => ['prohibited'],
            'bank_statement_combined' => [
                'required',
                'file',
                'mimes:pdf',
                'extensions:pdf',
                'max:30720',
            ],
            'bank_statement_pdf_password' => ['nullable', 'string', 'max:255'],
            'previous_employer_offer_letter' => [
                'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'extensions:pdf,jpg,jpeg,png',
                'max:10240',
            ],
            'consent' => ['required', 'accepted'],
            'additional_documents' => ['sometimes', 'array', 'max:10'],
            'additional_documents.*' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'extensions:pdf,jpg,jpeg,png',
                'max:10240',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'aadhaar_last_four.digits' => 'Enter exactly four digits from your Aadhaar number.',
            'aadhaar_ocr_proof.required' => 'Scan your Aadhaar document before submitting the form.',
            'pan_number.regex' => 'Enter a valid PAN number from the scanned document.',
            'pan_ocr_proof.required' => 'Scan your PAN document before submitting the form.',
            'bank_statement_combined.required' => 'Upload one combined PDF covering the previous three months.',
            'consent.accepted' => 'You must consent to the stated identity verification and hiring document processing to submit this form.',
        ];
    }
}
