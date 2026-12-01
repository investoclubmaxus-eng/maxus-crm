<p>
    Hello {{ $schedule->interviewer_name ?: 'Interviewer' }},
</p>

<p>
    @if($isRescheduled)
        The interview appointment with <strong>{{ $application->full_name }}</strong> has been rescheduled. Please review the updated details below.
    @else
        You have been assigned to evaluate <strong>{{ $application->full_name }}</strong> for the <strong>{{ ucfirst($schedule->round_type) }} Round</strong>.
    @endif
</p>

<h2 style="margin: 28px 0 12px; font-size: 19px;">Interview Appointment Details</h2>
<table width="100%" cellpadding="0" cellspacing="0" border="0" class="interview-detail-table">
    <tr>
        <td class="interview-detail-label">Interview Code:</td>
        <td class="interview-detail-value">{{ $schedule->interview_code }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Round:</td>
        <td class="interview-detail-value">{{ ucfirst($schedule->round_type) }} Round</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Date &amp; Time:</td>
        <td class="interview-detail-value">
            {{ optional($schedule->scheduled_at)->format('l, d F Y - h:i A') ?? 'To be confirmed' }}
        </td>
    </tr>
    <tr>
        <td class="interview-detail-label">Duration:</td>
        <td class="interview-detail-value">
            {{ $schedule->duration_minutes ? $schedule->duration_minutes.' minutes' : 'Not specified' }}
        </td>
    </tr>
    <tr>
        <td class="interview-detail-label">Interview Mode:</td>
        <td class="interview-detail-value">
            {{ $schedule->meeting_type ? ucfirst(str_replace('_', ' ', $schedule->meeting_type)) : 'Written / Offline Assessment' }}
        </td>
    </tr>
   
    @if($schedule->meeting_type === 'online' && filled($schedule->meeting_link))
        <tr>
            <td class="interview-detail-label">Meeting Link:</td>
            <td class="interview-detail-value">
                <a href="{{ $schedule->meeting_link }}" style="color: #1f4fa3; word-break: break-all;" target="_blank" rel="noopener noreferrer">
                    {{ $schedule->meeting_link }}
                </a>
            </td>
        </tr>
    @endif
    @if($schedule->location)
        <tr>
            <td class="interview-detail-label">Venue:</td>
            <td class="interview-detail-value">{{ $schedule->location }}</td>
        </tr>
    @endif
    <tr>
        <td class="interview-detail-label">Instructions / Focus:</td>
        <td class="interview-detail-value">
            {{ $schedule->remarks ?: 'Please join the interview 5-10 minutes before the scheduled start time.' }}
        </td>
    </tr>
    @if($isRescheduled && filled($rescheduleReason ?? null))
        <tr>
            <td class="interview-detail-label">Reschedule Reason:</td>
            <td class="interview-detail-value">{{ $rescheduleReason }}</td>
        </tr>
    @endif
</table>

@if($schedule->meeting_type === 'online' && filled($schedule->meeting_link))
    <div class="button-wrapper" style="text-align: center;">
        <a class="login-button" href="{{ $schedule->meeting_link }}" target="_blank" rel="noopener noreferrer">
            Join Interview
        </a>
    </div>
@endif

@if($schedule->round_type === 'technical' && $evaluationUrl)
    <div style="margin: 20px 0; padding: 18px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; text-align: center;">
        <p style="margin-bottom: 10px; color: #163b70; font-weight: 700;">
            Submit the Technical evaluation within 24 hours of the scheduled interview time.
        </p>
        <p style="font-size: 13px;">
            This secure link expires {{ optional($schedule->expires_at)->format('l, d F Y - h:i A') ?? '24 hours after the scheduled interview time' }}.
        </p>
        <a class="login-button" href="{{ $evaluationUrl }}" target="_blank" rel="noopener noreferrer">
            Open Technical Evaluation
        </a>
    </div>
@elseif($schedule->round_type === 'final' && $evaluationUrl)
    <div style="margin: 20px 0; padding: 18px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; text-align: center;">
        <p style="margin-bottom: 10px; color: #163b70; font-weight: 700;">
            Review the HR and Technical evaluations, then submit your Management decision and remarks.
        </p>
        <p style="font-size: 13px;">
            This secure link opens at the scheduled interview time and expires {{ optional($schedule->expires_at)->format('l, d F Y - h:i A') ?? '24 hours after the scheduled interview time' }}.
        </p>
        <a class="login-button" href="{{ $evaluationUrl }}" target="_blank" rel="noopener noreferrer">
            Open Management Evaluation
        </a>
    </div>
@endif

<h2 style="margin: 28px 0 12px; font-size: 19px;">Candidate Profile Summary</h2>
<table width="100%" cellpadding="0" cellspacing="0" border="0" class="interview-detail-table">
    <tr>
        <td class="interview-detail-label">Candidate Name:</td>
        <td class="interview-detail-value">{{ $application->full_name }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Application Code:</td>
        <td class="interview-detail-value">{{ $application->application_code }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Contact Email:</td>
        <td class="interview-detail-value">{{ $application->email }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Contact Phone:</td>
        <td class="interview-detail-value">{{ $application->phone ?: 'Not provided' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Experience:</td>
        <td class="interview-detail-value">
            @if((float) $application->total_experience_years > 0)
                {{ number_format((float) $application->total_experience_years, 2) }} yrs
            @else
                Fresher
            @endif
        </td>
    </tr>
    <tr>
        <td class="interview-detail-label">Expected CTC:</td>
        <td class="interview-detail-value">
            @if((float) $application->expected_ctc > 0)
                &#8377;{{ number_format((float) $application->expected_ctc, 2) }} LPA
            @else
                Not disclosed
            @endif
        </td>
    </tr>
    @if($application->resume_path)
        <tr>
            <td class="interview-detail-label">Candidate Resume:</td>
            <td class="interview-detail-value">
                <a href="{{ $application->resume_path }}" style="color: #1f4fa3; font-weight: 700;" target="_blank" rel="noopener noreferrer">
                    View Resume Document
                </a>
            </td>
        </tr>
    @endif
</table>

<p style="margin-top: 20px;">
    Please record your evaluation in Maxus CRM after completing the interview.
</p>
