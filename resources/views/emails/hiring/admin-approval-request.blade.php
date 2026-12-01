<h1>LOI Permission Request — Admin Review Required</h1>

<p>
    Please review the proposed offer and the candidate's complete interview evaluation before recording your decision.
    Approval does not send an offer to the candidate.
</p>

<h2>Candidate and Proposed Offer</h2>
<table width="100%" cellpadding="0" cellspacing="0" border="0" class="interview-detail-table">
    <tr>
        <td class="interview-detail-label">Candidate</td>
        <td class="interview-detail-value">{{ $application->full_name }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Email / Contact</td>
        <td class="interview-detail-value">{{ $application->email }} / {{ $application->phone }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Designation</td>
        <td class="interview-detail-value">{{ $application->designation?->name ?? '—' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Department</td>
        <td class="interview-detail-value">{{ $application->department?->name ?? '—' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Branch</td>
        <td class="interview-detail-value">{{ $application->branch?->name ?? '—' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Experience</td>
        <td class="interview-detail-value">{{ $application->total_experience_years ?? '—' }} years</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Expected CTC</td>
        <td class="interview-detail-value">
            {{ $application->expected_ctc ? '₹'.number_format((float) $application->expected_ctc, 2).' INR' : '—' }}
        </td>
    </tr>
    <tr>
        <td class="interview-detail-label">Proposed Annual CTC</td>
        <td class="interview-detail-value">₹{{ number_format((float) $approval->proposed_ctc, 2) }} {{ $approval->currency ?? 'INR' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Proposed Joining Date</td>
        <td class="interview-detail-value">{{ $approval->proposed_joining_date?->format('d M Y') ?? '—' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Requester</td>
        <td class="interview-detail-value">
            {{ $approval->requester_name ?? '—' }} · {{ $approval->requested_at?->format('d M Y, h:i A') ?? '—' }}
        </td>
    </tr>
    <tr>
        <td class="interview-detail-label">Management Remarks</td>
        <td class="interview-detail-value">{{ $approval->management_remarks ?: '—' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">HR Request Remarks</td>
        <td class="interview-detail-value">{{ $approval->request_remarks ?: '—' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Compensation Details</td>
        <td class="interview-detail-value">{{ $approval->compensation_details ?: '—' }}</td>
    </tr>
    @if(data_get($evaluationReport, 'candidate.resume_url'))
        <tr>
            <td class="interview-detail-label">Resume</td>
            <td class="interview-detail-value">
                <a href="{{ data_get($evaluationReport, 'candidate.resume_url') }}" style="color: #1f4fa3;">View candidate resume</a>
            </td>
        </tr>
    @endif
</table>

@foreach(['hr' => 'HR Round 1', 'technical' => 'Technical Round 2', 'management' => 'Management Round 3'] as $key => $title)
    @php($round = data_get($evaluationReport, $key, []))
    <h2>{{ $title }} — {{ ucfirst(str_replace('_', ' ', $round['result'] ?? $round['decision'] ?? 'not recorded')) }}</h2>
    <table width="100%" cellpadding="0" cellspacing="0" border="0" class="interview-detail-table">
        <tr>
            <td class="interview-detail-label">Evaluator</td>
            <td class="interview-detail-value">{{ $round['evaluator_name'] ?? '—' }}</td>
        </tr>
        <tr>
            <td class="interview-detail-label">Score</td>
            <td class="interview-detail-value">{{ isset($round['score']) ? $round['score'] : 'Not applicable' }}</td>
        </tr>
        <tr>
            <td class="interview-detail-label">Submitted</td>
            <td class="interview-detail-value">
                {{ !empty($round['submitted_at']) ? \Illuminate\Support\Carbon::parse($round['submitted_at'])->format('d M Y, h:i A') : '—' }}
            </td>
        </tr>
        <tr>
            <td class="interview-detail-label">Overall Remarks</td>
            <td class="interview-detail-value">{{ $round['remarks'] ?? '—' }}</td>
        </tr>
    </table>

    @foreach($round['answers'] ?? [] as $answer)
        <p>
            <strong>{{ $answer['question_text'] }}</strong><br>
            @if(isset($answer['rating']))
                @php($maxRating = (int) ($answer['max_rating'] ?? 3))
                <span style="color: #d97706;">
                    Rating: {{ str_repeat('★', (int) $answer['rating']) }}{{ str_repeat('☆', max(0, $maxRating - (int) $answer['rating'])) }}
                    <!-- ({{ $answer['rating'] }}/{{ $maxRating }}) -->
                </span>
                <!-- @if(isset($answer['points']) || isset($answer['question_score']))
                    <span> · Question score: {{ $answer['points'] ?? $answer['question_score'] }} pts</span>
                @endif -->
                <br>
            @endif
            {{ ($answer['remarks'] ?? null) ?: 'No written answer.' }}
        </p>
    @endforeach
@endforeach

<p>
    Choose an action to open the secure review page, add your remarks, and submit your decision there.
    Clicking an email button does not approve or reject the request by itself.
</p>

<div class="button-wrapper">
    <a class="login-button" href="{{ $approveUrl }}" style="margin-right: 8px;">Accept LOI Permission</a>
    <a class="login-button" href="{{ $rejectUrl }}" style="background: #b91c1c;">Reject LOI Permission</a>
</div>
