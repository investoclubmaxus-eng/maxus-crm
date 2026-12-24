<div style="color: #334155; font: 15px/1.6 Arial, Helvetica, sans-serif;">
    <h1 style="margin: 0 0 18px; color: #163b70; font-size: 22px;">{{ $subjectLine }}</h1>

            @if($eventType === 'candidate_submission_confirmation')
                <p>Dear {{ $application->first_name }},</p>
                <p>We have securely received your LOI documents for your application with <strong>{{ $companyName }}</strong>.</p>
                <p>Our HR and background verification team will review your submission and contact you if any clarification or additional documents are needed. Please do not send identity or financial documents by email.</p>
                <p>Kind regards,<br><strong>{{ $companyName }} HR Team</strong></p>
            @elseif($eventType === 'additional_document_request')
                <p>Dear {{ $application->first_name }},</p>
                <p>Our HR team needs a correction or additional information to continue reviewing your submitted documents.</p>
                @if(!empty($metadata['requested_documents']))
                    <p><strong>Documents requested:</strong></p>
                    <ul>
                        @foreach($metadata['requested_documents'] as $document)
                            <li>{{ $document }}</li>
                        @endforeach
                    </ul>
                @endif
                @if(!empty($metadata['remarks']))
                    <p><strong>Request details:</strong><br>{{ $metadata['remarks'] }}</p>
                @endif
                @if($metadata['submission_deadline'] ?? null)
                    <p>Please submit the requested information by {{ \Illuminate\Support\Carbon::parse($metadata['submission_deadline'])->format('d M Y') }}.</p>
                @endif
                @if($uploadUrl)
                    <p style="margin: 25px 0; text-align: center;">
                        <a href="{{ $uploadUrl }}" style="display: inline-block; padding: 13px 22px; border-radius: 7px; background: #1f4fa3; color: #ffffff; text-decoration: none; font-weight: 700;">Open secure document form</a>
                    </p>
                @endif
                <p>For assistance, contact {{ $companyName }} HR. Do not reply to this email with document attachments.</p>
                <p>Kind regards,<br><strong>{{ $companyName }} HR Team</strong></p>
            @elseif($eventType === 'bgv_rejected_outcome')
                <p>Dear {{ $application->first_name }},</p>
                <p>We regret to inform you that your background verification was not approved for your application with <strong>{{ $companyName }}</strong>.</p>
                <p>If you have questions about this outcome, please contact the HR team directly. We appreciate your time and interest.</p>
                <p>Kind regards,<br><strong>{{ $companyName }} HR Team</strong></p>
            @elseif($eventType === 'bgv_senior_hr_permission')
                <p>Dear Senior HR,</p>
                <p>All required onboarding documents have been checked for <strong>{{ $application->full_name }}</strong>. Please log in to the CRM to review the case and update the BGV status.</p>
                <table width="100%" cellpadding="8" cellspacing="0" border="0" style="border-collapse: collapse;">
                    <tr>
                        <td style="width: 36%; border-bottom: 1px solid #e2e8f0; color: #64748b;">Candidate</td>
                        <td style="border-bottom: 1px solid #e2e8f0;"><strong>{{ $application->full_name }}</strong></td>
                    </tr>
                    <tr>
                        <td style="border-bottom: 1px solid #e2e8f0; color: #64748b;">Application code</td>
                        <td style="border-bottom: 1px solid #e2e8f0;">{{ $metadata['application_code'] ?? $application->application_code }}</td>
                    </tr>
                    <tr>
                        <td style="border-bottom: 1px solid #e2e8f0; color: #64748b;">Current BGV status</td>
                        <td style="border-bottom: 1px solid #e2e8f0;">{{ \Illuminate\Support\Str::headline($metadata['bgv_status'] ?? 'in_progress') }}</td>
                    </tr>
                    @if(!empty($metadata['reviewer_name']))
                        <tr>
                            <td style="border-bottom: 1px solid #e2e8f0; color: #64748b;">Requested by</td>
                            <td style="border-bottom: 1px solid #e2e8f0;">{{ $metadata['reviewer_name'] }}</td>
                        </tr>
                    @endif
                </table>
                @if(!empty($metadata['remarks']))
                    <p style="margin-top: 18px;"><strong>HR remarks:</strong><br>{{ $metadata['remarks'] }}</p>
                @endif
                @if(!empty($metadata['portal_url']))
                    <p style="margin: 25px 0; text-align: center;">
                        <a href="{{ $metadata['portal_url'] }}" style="display: inline-block; padding: 13px 22px; border-radius: 7px; background: #1f4fa3; color: #ffffff; text-decoration: none; font-weight: 700;">Login &amp; Open CRM</a>
                    </p>
                @endif
                <p>Candidate documents remain in the secure CRM portal and are not attached to this email.</p>
            @else
                <p>The BGV case for the following candidate has been updated.</p>
                <table width="100%" cellpadding="8" cellspacing="0" border="0" style="border-collapse: collapse;">
                    <tr>
                        <td style="width: 36%; border-bottom: 1px solid #e2e8f0; color: #64748b;">Candidate</td>
                        <td style="border-bottom: 1px solid #e2e8f0;"><strong>{{ $application->full_name }}</strong></td>
                    </tr>
                    <tr>
                        <td style="border-bottom: 1px solid #e2e8f0; color: #64748b;">Application code</td>
                        <td style="border-bottom: 1px solid #e2e8f0;">{{ $metadata['application_code'] ?? $application->application_code }}</td>
                    </tr>
                    <tr>
                        <td style="border-bottom: 1px solid #e2e8f0; color: #64748b;">BGV status</td>
                        <td style="border-bottom: 1px solid #e2e8f0;">{{ \Illuminate\Support\Str::headline($metadata['bgv_status'] ?? 'submitted') }}</td>
                    </tr>
                    @if(!empty($metadata['reviewer_name']))
                        <tr>
                            <td style="border-bottom: 1px solid #e2e8f0; color: #64748b;">Reviewer</td>
                            <td style="border-bottom: 1px solid #e2e8f0;">{{ $metadata['reviewer_name'] }}</td>
                        </tr>
                    @endif
                </table>
                @if(!empty($metadata['remarks']))
                    <p style="margin-top: 18px;"><strong>Reviewer remarks:</strong><br>{{ $metadata['remarks'] }}</p>
                @endif
                @if(!empty($metadata['portal_url']))
                    <p style="margin: 25px 0; text-align: center;">
                        <a href="{{ $metadata['portal_url'] }}" style="display: inline-block; padding: 13px 22px; border-radius: 7px; background: #1f4fa3; color: #ffffff; text-decoration: none; font-weight: 700;">Open BGV case in CRM</a>
                    </p>
                @endif
                <p>Candidate documents remain in the secure CRM portal and are not attached to this email.</p>
            @endif
</div>
