<?php

namespace App\Http\Requests\CompanyRealEstate\Interview;

use App\Rules\InterviewSchedulingTimeWindow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInterviewScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'application_id' => ['required', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'round_type' => ['required', 'string', Rule::in(['written', 'technical', 'final'])],
            'attempt_number' => ['nullable', 'integer', 'min:1'],
            'scheduled_at' => ['required', 'date', new InterviewSchedulingTimeWindow],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:480'],
            'interviewer_id' => ['nullable', 'integer'],
            'interviewer_name' => ['nullable', 'required_if:round_type,technical', 'string', 'max:150'],
            'interviewer_email' => ['nullable', 'required_if:round_type,technical', 'email', 'max:150'],
            'meeting_type' => ['required', 'string', Rule::in(['online', 'in_person', 'telephonic'])],
            'meeting_link' => ['required_if:meeting_type,online', 'nullable', 'string', 'max:500'],
            'location' => ['required_if:meeting_type,in_person', 'nullable', 'string', 'max:500'],
            'remarks' => ['nullable', 'string', 'max:2000'],

            // Assessment file
            'assessment_file' => [
                'nullable',
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,zip,rar',
                'max:10240', // 10 MB
            ],
        ];
    }
}
