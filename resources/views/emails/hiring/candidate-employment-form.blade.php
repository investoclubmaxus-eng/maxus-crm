<div style="font-family:Arial,Helvetica,sans-serif;color:#172033;line-height:1.6">
    <p>Hello {{ $candidateName }},</p>

    @if($eventType === 'candidate_employment_form_invitation')
        <p>{{ $companyName }} invites you to complete your employee onboarding details.</p>
        <p><a href="{{ $formUrl }}" style="display:inline-block;padding:12px 18px;border-radius:7px;background:#282b80;color:#fff;text-decoration:none;font-weight:bold">Complete Employment Form</a></p>
        <p>This secure link expires {{ \Illuminate\Support\Carbon::parse($formExpiresAt)->format('d M Y, h:i A') }}. Do not forward or share it.</p>
    @else
        <p>Your employment details form has been received by {{ $companyName }}. The HR team has been notified.</p>
    @endif

    <p>Regards,<br>{{ $companyName }} HR Team</p>
</div>
