<h1>{{ $offerType === 'intern' ? 'Internship Offer' : 'Employment Offer' }} — {{ $application->designation?->name ?? 'Your New Role' }}</h1>

<p>Dear {{ $application->first_name }},</p>

<p>
    Please find your {{ $offerType === 'intern' ? 'internship offer' : 'employment offer' }} from
    <strong>{{ $companyName }}</strong> attached as a PDF.
</p>

<h2>Offer Summary</h2>
<table width="100%" cellpadding="0" cellspacing="0" border="0" class="interview-detail-table">
    <tr>
        <td class="interview-detail-label">Offer Reference</td>
        <td class="interview-detail-value"><strong>{{ $offerLetterReference }}</strong></td>
    </tr>
    <tr>
        <td class="interview-detail-label">Candidate</td>
        <td class="interview-detail-value">{{ $application->full_name }}</td>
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
        <td class="interview-detail-label">Joining Date</td>
        <td class="interview-detail-value">
            {{ $approval->approved_joining_date?->format('d M Y') ?? $approval->proposed_joining_date?->format('d M Y') ?? '—' }}
        </td>
    </tr>
    @if($offerType === 'intern')
        <tr>
            <td class="interview-detail-label">Approved Stipend</td>
            <td class="interview-detail-value">
                ₹{{ number_format((float) $stipendAmount, 2) }} {{ $approval->currency ?? 'INR' }} per {{ $stipendPeriod }}
            </td>
        </tr>
        <tr>
            <td class="interview-detail-label">Internship Duration</td>
            <td class="interview-detail-value">{{ $internshipDuration }}</td>
        </tr>
    @else
        <tr>
            <td class="interview-detail-label">Approved Annual CTC</td>
            <td class="interview-detail-value">
                <strong>₹{{ number_format((float) ($approval->approved_ctc ?? $approval->proposed_ctc), 2) }} {{ $approval->currency ?? 'INR' }}</strong>
            </td>
        </tr>
    @endif
</table>

<p>
    Review the attached PDF, then choose one of the buttons below to record your response.
    @if($responseExpiresAt)
        Your response link is active until <strong>{{ $responseExpiresAt }}</strong> (48 hours after sending).
    @endif
</p>

<div class="button-wrapper">
    @if($acceptUrl)
        <a class="login-button" href="{{ $acceptUrl }}" style="margin-right: 8px;">Accept Offer</a>
    @endif
    @if($declineUrl)
        <a class="login-button" href="{{ $declineUrl }}" style="background: #b91c1c;">Decline Offer</a>
    @endif
</div>

<p>
    @if($hrContactEmail)
        If you have questions, contact Human Resources at
        <a href="mailto:{{ $hrContactEmail }}" style="color: #1f4fa3;">{{ $hrContactEmail }}</a>.
    @else
        If you have questions, contact {{ $companyName }} Human Resources.
    @endif
</p>

<p>We look forward to hearing from you.</p>
<p>Kind regards,<br><strong>{{ $companyName }} Talent Acquisition</strong></p>
