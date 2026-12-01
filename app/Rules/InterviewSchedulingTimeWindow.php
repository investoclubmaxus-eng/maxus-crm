<?php

namespace App\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class InterviewSchedulingTimeWindow implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        try {
            $scheduledAt = Carbon::parse($value)->setTimezone(config('app.timezone'));
        } catch (\InvalidArgumentException) {
            return;
        }

        $time = $scheduledAt->format('H:i:s');

        if ($time < '10:00:00' || $time > '20:00:00') {
            $fail('The interview time must be between 10:00 AM and 8:00 PM.');

            return;
        }

        if (! $scheduledAt->isAfter(now())) {
            $fail('The interview must be scheduled for a future date and time.');
        }
    }
}
