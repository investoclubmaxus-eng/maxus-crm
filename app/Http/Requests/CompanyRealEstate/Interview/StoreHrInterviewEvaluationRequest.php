<?php

namespace App\Http\Requests\CompanyRealEstate\Interview;

use Illuminate\Foundation\Http\FormRequest;

class StoreHrInterviewEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'answers' => ['required', 'array', 'size:5'],
            'answers.*' => ['required', 'array:question_id,rating,remarks'],
            'answers.*.question_id' => ['required', 'integer', 'distinct'],
            'answers.*.rating' => ['required', 'integer', 'between:1,3'],
            'answers.*.remarks' => ['required', 'string', 'max:5000'],
        ];
    }
}
