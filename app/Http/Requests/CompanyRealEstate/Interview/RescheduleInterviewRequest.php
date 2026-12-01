<?php

namespace App\Http\Requests\CompanyRealEstate\Interview;

use App\Rules\InterviewSchedulingTimeWindow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RescheduleInterviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'scheduled_at' => ['required', 'date', new InterviewSchedulingTimeWindow],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:480'],
            'interviewer_id' => ['nullable', 'integer'],
            'interviewer_name' => ['nullable', 'string', 'max:150'],
            'interviewer_email' => ['nullable', 'email', 'max:150'],
            'meeting_type' => ['nullable', 'string', Rule::in(['online', 'in_person', 'telephonic'])],
            'meeting_link' => ['required_if:meeting_type,online', 'nullable', 'string', 'max:500'],
            'location' => ['required_if:meeting_type,in_person', 'nullable', 'string', 'max:500'],
            'reschedule_reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
