<h1>Employment Offer — {{ $application->designation?->name ?? 'Your New Role' }}</h1>

<p>Dear {{ $application->first_name }},</p>

<p>
    Congratulations! We are pleased to offer you employment with <strong>{{ $companyName }}</strong>.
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
    <tr>
        <td class="interview-detail-label">Approved Annual CTC</td>
        <td class="interview-detail-value">
            <strong>₹{{ number_format((float) ($approval->approved_ctc ?? $approval->proposed_ctc), 2) }} {{ $approval->currency ?? 'INR' }}</strong>
        </td>
    </tr>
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

<h2>Documents Required for Onboarding</h2>
<p>Please upload the following within {{ $submissionDeadlineDays }} days of receiving this offer:</p>
<ul>
    @forelse($requiredDocuments as $document)
        <li>{{ $document }}</li>
    @empty
        <li>Aadhaar Card</li>
        <li>PAN Card</li>
        <li>Bank Account Details (Account Number and IFSC)</li>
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
