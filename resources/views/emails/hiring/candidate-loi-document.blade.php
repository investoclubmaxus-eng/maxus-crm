<h1>{{ \Illuminate\Support\Str::contains(\Illuminate\Support\Str::lower((string) $approval->employment_type), 'intern') ? 'Internship Offer' : 'Employment Offer' }} — {{ $application->designation?->name ?? 'Your New Role' }}</h1>

<p>Dear {{ $application->first_name }},</p>

<p>
    Congratulations! We are pleased to offer you
    {{ \Illuminate\Support\Str::contains(\Illuminate\Support\Str::lower((string) $approval->employment_type), 'intern') ? 'an internship' : 'employment' }}
    with <strong>{{ $companyName }}</strong>.
    Please review the approved offer details below and submit the requested onboarding documents through our secure portal.
</p>

<h2>Approved Offer Terms</h2>
<table width="100%" cellpadding="0" cellspacing="0" border="0" class="interview-detail-table">
    <tr>
        <td class="interview-detail-label">Designation</td>
        <td class="interview-detail-value">{{ $application->designation?->name ?? '—' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Department</td>
        <td class="interview-detail-value">{{ $application->department?->name ?? '—' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Branch / Location</td>
        <td class="interview-detail-value">{{ $approval->work_location ?? $application->branch?->name ?? '—' }}</td>
    </tr>
    @if(\Illuminate\Support\Str::contains(\Illuminate\Support\Str::lower((string) $approval->employment_type), 'intern'))
        <tr>
            <td class="interview-detail-label">Approved Stipend</td>
            <td class="interview-detail-value">
                <strong>₹{{ number_format((float) $approval->stipend_amount, 2) }} {{ $approval->currency ?? 'INR' }} per {{ $approval->stipend_period }}</strong>
            </td>
        </tr>
        <tr>
            <td class="interview-detail-label">Internship Duration</td>
            <td class="interview-detail-value">{{ $approval->internship_duration }}</td>
        </tr>
        <tr>
            <td class="interview-detail-label">Reporting Supervisor</td>
            <td class="interview-detail-value">{{ $approval->reporting_manager }}</td>
        </tr>
        <tr>
            <td class="interview-detail-label">Reporting Supervisor</td>
            <td class="interview-detail-value">{{ $approval->reporting_manager }}</td>
        </tr>
    @else
        <tr>
            <td class="interview-detail-label">Approved Annual CTC</td>
            <td class="interview-detail-value">
                <strong>₹{{ number_format((float) ($approval->approved_ctc ?? $approval->proposed_ctc), 2) }} {{ $approval->currency ?? 'INR' }}</strong>
            </td>
        </tr>
    @endif
    <tr>
        <td class="interview-detail-label">Joining Date</td>
        <td class="interview-detail-value">
            {{ $approval->approved_joining_date?->format('d M Y') ?? $approval->proposed_joining_date?->format('d M Y') ?? 'To be confirmed' }}
        </td>
    </tr>
    @if($approval->compensation_details)
        <tr>
            <td class="interview-detail-label">Compensation Details</td>
            <td class="interview-detail-value">{{ $approval->compensation_details }}</td>
        </tr>
    @endif
</table>

@if($departmentInstructions)
    <h2>Department Onboarding Information</h2>
    <p>{{ $departmentInstructions }}</p>
@endif

<h2>Accepting This Offer</h2>
<p>
    Please review the approved offer terms above. To accept, reply to this email with your confirmation or contact Human Resources at
    @if($hrContactEmail)
        <a href="mailto:{{ $hrContactEmail }}" style="color: #1f4fa3;">{{ $hrContactEmail }}</a>.
    @else
        {{ $companyName }}.
    @endif
</p>

@php
    $deadlineHours = $submissionDeadlineHours
        ?? (isset($submissionDeadlineDays) ? (int) $submissionDeadlineDays * 24 : \App\Models\HiringApproval::CANDIDATE_LOI_UPLOAD_EXPIRY_HOURS);
@endphp

<h2>Documents Required for Onboarding</h2>
<p>
    Please upload the following within {{ $deadlineHours }} hours of receiving this offer.
    The secure link expires on
    <strong>{{ $approval->document_upload_token_expires_at?->format('d M Y, h:i A') ?? '—' }}</strong>.
</p>
<ul>
    @forelse($requiredDocuments as $document)
        <li>{{ $document }}</li>
    @empty
        <li>Masked Aadhaar document (showing the last four digits only)</li>
        <li>Bank statements for the previous three months (three monthly files or one combined PDF)</li>
    @endforelse
</ul>

@if($uploadUrl)
    <div class="button-wrapper" style="text-align: center;">
        <a class="login-button" href="{{ $uploadUrl }}">Securely Upload Documents</a>
    </div>
@endif

<p>
    For assistance, contact Human Resources at
    @if($hrContactEmail)
        <a href="mailto:{{ $hrContactEmail }}" style="color: #1f4fa3;">{{ $hrContactEmail }}</a>.
    @else
        {{ $companyName }}.
    @endif
</p>

<p>We look forward to welcoming you to the team.</p>
<p>Kind regards,<br><strong>{{ $companyName }} Talent Acquisition</strong></p>
