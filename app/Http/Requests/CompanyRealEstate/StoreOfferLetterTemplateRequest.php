<?php

namespace App\Http\Requests\CompanyRealEstate;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOfferLetterTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User || ! in_array($user->user_type, ['Admin', 'Super Admin'], true)) {
            return false;
        }

        if ($user->user_type === 'Super Admin') {
            return true;
        }

        $companies = $user->companies()
            ->where('companies.status', 'active')
            ->wherePivot('status', 'active');
        $companyId = $this->header('X-Company-Id')
            ?? $this->input('company_id')
            ?? $this->query('company_id');

        if ($companyId) {
            $companies->where('companies.id', $companyId);
        }

        return $companies->exists();
    }

    public function rules(): array
    {
        return [
            'template_type' => ['required', 'string', Rule::in(['experienced', 'fresher', 'intern'])],
            'name' => ['required', 'string', 'max:150'],
            'company_name' => ['prohibited'],
            'company_address' => ['prohibited'],
            'company_email' => ['prohibited'],
            'company_phone' => ['prohibited'],
            'logo_path' => ['prohibited'],
            'authorized_person_name' => ['prohibited'],
            'authorized_person_designation' => ['sometimes', 'nullable', 'string', 'max:255'],
            'authorized_person_signature_path' => ['prohibited'],
            'signature_image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg', 'max:2048'],
            'content_html' => ['sometimes', 'nullable', 'string', 'max:100000'],
        ];
    }
}
