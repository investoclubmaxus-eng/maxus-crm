<?php

namespace App\Http\Requests\CompanyRealEstate\Interview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInterviewEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'interview_schedule_id' => ['required', 'integer'],
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'result' => ['required', 'string', Rule::in(['pass', 'fail', 'on_hold', 'no_show'])],
            'round_status' => ['required', 'string', Rule::in(['pending', 'pass', 'reject'])],
            'feedback' => ['nullable', 'string', 'max:3000'],
            // Optional details if evaluating Round 3 and proposing CTC
            'proposed_ctc' => ['nullable', 'numeric', 'min:0'],
            'proposed_joining_date' => ['nullable', 'date'],
            'work_location' => ['nullable', 'string', 'max:255'],
        ];
    }
}
