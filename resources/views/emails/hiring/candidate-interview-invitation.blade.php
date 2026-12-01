<p>Dear {{ $application->first_name }},</p>

<p>
    @if($isRescheduled)
        Your interview appointment with <strong>{{ $companyName }}</strong> has been rescheduled. Please review the updated details below.
    @else
        We are pleased to invite you to the <strong>{{ ucfirst($schedule->round_type) }} Round</strong> interview with <strong>{{ $companyName }}</strong>.
    @endif
</p>

<h2 style="margin: 28px 0 12px; font-size: 19px;">Interview Appointment Details</h2>
<table width="100%" cellpadding="0" cellspacing="0" border="0" class="interview-detail-table">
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
    <tr>
        <td class="interview-detail-label">Interviewer / Panel:</td>
        <td class="interview-detail-value">{{ $schedule->interviewer_name ?: 'Not assigned' }}</td>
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
        <td class="interview-detail-value">{{ $schedule->remarks ?: 'Please join the interview 5-10 minutes before the scheduled start time.' }}</td>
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

<p style="margin-top: 20px;">
    If you need help or have a scheduling conflict, please reply to this email.
</p>
