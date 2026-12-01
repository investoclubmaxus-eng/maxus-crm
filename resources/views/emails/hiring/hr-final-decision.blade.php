<h1>LOI Permission {{ $decision === 'approved' ? 'Approved' : 'Rejected' }}</h1>

@if($decision === 'approved')
    <p style="padding: 14px 16px; border: 1px solid #bbf7d0; border-radius: 8px; background: #f0fdf4; color: #166534;">
        <strong>LOI permission approved.</strong>
        The proposed offer for <strong>{{ $application->full_name }}</strong> has been approved.
        The offer has not yet been sent to the candidate; HR can preview and send it from the hiring workflow.
    </p>
@else
    <p style="padding: 14px 16px; border: 1px solid #fecaca; border-radius: 8px; background: #fef2f2; color: #991b1b;">
        <strong>LOI permission rejected.</strong>
        The proposed offer for <strong>{{ $application->full_name }}</strong> was not approved.
        The candidate's interview history remains available and HR may submit a revised request.
    </p>
@endif

<table width="100%" cellpadding="0" cellspacing="0" border="0" class="interview-detail-table">
    <tr>
        <td class="interview-detail-label">Candidate Name</td>
        <td class="interview-detail-value">{{ $application->full_name }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Application Code</td>
        <td class="interview-detail-value">{{ $application->application_code }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Department</td>
        <td class="interview-detail-value">{{ $application->department?->name ?? 'Facility Ops' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Designation</td>
        <td class="interview-detail-value">{{ $application->designation?->name ?? 'Executive' }}</td>
    </tr>
    <tr>
        <td class="interview-detail-label">Proposed CTC</td>
        <td class="interview-detail-value">
            ₹{{ number_format((float) ($approval->approved_ctc ?? $approval->proposed_ctc ?? 0), 2) }} {{ $approval->currency ?? 'INR' }}
        </td>
    </tr>
    @if($adminRemarks)
        <tr>
            <td class="interview-detail-label">Admin Feedback</td>
            <td class="interview-detail-value">{{ $adminRemarks }}</td>
        </tr>
    @endif
    <tr>
        <td class="interview-detail-label">Action Timestamp</td>
        <td class="interview-detail-value">{{ now()->format('d M Y, h:i A') }}</td>
    </tr>
</table>

<p>
    All hiring records have been synchronized in Maxus CRM. You can review the updated candidate file in the Hiring Process module.
</p>
