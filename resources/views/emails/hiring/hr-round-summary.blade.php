<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>{{ $subject ?? 'HR Alert - Technical Round Evaluated' }}</title>

    <style>
        body {
            margin: 0;
            padding: 0;
            background: #f3f6fb;
            font-family:
                Arial,
                Helvetica,
                sans-serif;
            color: #334155;
            font-size: 15px;
            line-height: 1.6;
        }

        table {
            border-collapse: collapse;
        }

        .email-wrapper {
            width: 100%;
            background: #f3f6fb;
            padding: 32px 16px;
        }

        .email-container {
            width: 100%;
            max-width: 640px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 14px;
            overflow: hidden;
        }

        /* =========================
           HEADER
        ========================== */

        .email-header {
            background: #102f5f;
            padding: 30px 28px;
            text-align: center;
        }

        .email-logo {
            color: #ffffff;
            font-size: 28px;
            font-weight: 800;
            letter-spacing: 6px;
            line-height: 1.2;
        }

        .email-tagline {
            margin-top: 10px;
            color: #dbeafe;
            font-size: 13px;
            line-height: 1.5;
        }

        /* =========================
           INFORMATION
        ========================== */

        .email-information {
            padding: 20px 28px;
            border-bottom: 1px solid #e5e7eb;
        }

        .information-row {
            padding: 7px 0;
        }

        .information-label {
            width: 100px;
            padding: 6px 0;
            color: #94a3b8;
            font-size: 13px;
            font-weight: 600;
            vertical-align: top;
        }

        .information-value {
            padding: 6px 0;
            color: #163b70;
            font-size: 14px;
            font-weight: 700;
            vertical-align: top;
        }

        /* =========================
           BODY
        ========================== */

        .email-content {
            padding: 32px 28px;
        }

        .email-content p {
            margin: 0 0 16px 0;
            color: #526b8d;
            font-size: 15px;
            line-height: 1.65;
        }

        .email-content h1,
        .email-content h2,
        .email-content h3 {
            color: #163b70;
            font-weight: 700;
            line-height: 1.35;
        }

        .email-content h1 {
            margin: 0 0 16px;
            font-size: 22px;
        }

        .email-content h2 {
            margin: 12px 0 12px;
            font-size: 19px;
        }

        .email-content h3 {
            margin: 22px 0 10px;
            font-size: 16px;
        }

        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            background: #e0e7ff;
            color: #163b70;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
            margin-bottom: 12px;
        }

        .table th,
        .table td {
            padding: 9px 10px;
            border: 1px solid #e2e8f0;
            font-size: 13px;
            line-height: 1.45;
            text-align: left;
            overflow-wrap: anywhere;
        }

        .table th {
            background: #f3f6fb;
            font-weight: 700;
            color: #163b70;
        }

        .table td {
            color: #526b8d;
        }

        .detail-label {
            width: 38%;
            background: #f8fafc;
            color: #71839d !important;
            font-weight: 600;
        }

        .detail-value {
            color: #163b70 !important;
            font-weight: 600;
        }

        .next-step-box {
            margin-top: 22px;
            padding: 14px 18px;
            background: #f3f6fb;
            border-left: 4px solid #1f4fa3;
            border-radius: 9px;
            font-size: 14px;
            line-height: 1.6;
            color: #163b70;
        }

        /* =========================
           FOOTER
        ========================== */

        .email-footer {
            background: #f8fafc;
            padding: 24px 18px;
            text-align: center;
            border-top: 1px solid #e5e7eb;
        }

        .footer-title {
            display: block;
            color: #163b70;
            font-size: 16px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .footer-text {
            display: block;
            color: #8ca0ba;
            font-size: 13px;
            line-height: 1.6;
        }

        /* =========================
           MOBILE
        ========================== */

        @media only screen and (max-width: 600px) {

            .email-wrapper {
                padding: 15px 8px;
            }

            .email-header {
                padding: 28px 20px;
            }

            .email-logo {
                font-size: 24px;
                letter-spacing: 5px;
            }

            .email-information {
                padding: 18px;
            }

            .information-label {
                width: 80px;
            }

            .email-content {
                padding: 24px 18px;
            }

            .email-content p {
                font-size: 14px;
            }

            .table th,
            .table td {
                padding: 7px 6px;
                font-size: 12px;
            }

            .detail-label {
                width: 42%;
            }

            .email-content h1 {
                font-size: 20px;
            }

            .email-content h2 {
                font-size: 18px;
            }
        }
    </style>
</head>

<body>

<table
    width="100%"
    cellpadding="0"
    cellspacing="0"
    border="0"
    class="email-wrapper"
>
    <tr>
        <td align="center">

            <table
                width="100%"
                cellpadding="0"
                cellspacing="0"
                border="0"
                class="email-container"
            >

                {{-- =========================
                    HEADER
                ========================== --}}

                <tr>
                    <td class="email-header">

                        <div class="email-logo">
                            MAXUS
                        </div>

                        <div class="email-tagline">
                            {{ $companyName }} &mdash; Powering Performance. Managing Growth.
                        </div>

                    </td>
                </tr>

                {{-- =========================
                    FROM / SUBJECT
                ========================== --}}

                <tr>
                    <td class="email-information">

                        <table
                            width="100%"
                            cellpadding="0"
                            cellspacing="0"
                            border="0"
                        >

                            <tr>
                                <td class="information-label">
                                    From
                                </td>

                                <td class="information-value">
                                    {{ $fromName ?? ($companyName . ' Talent Acquisition') }}
                                </td>
                            </tr>

                            <tr>
                                <td class="information-label">
                                    Subject
                                </td>

                                <td class="information-value">
                                    {{ $subject ?? 'HR Alert - Technical Round Evaluated' }}
                                </td>
                            </tr>

                        </table>

                    </td>
                </tr>

                {{-- =========================
                    EMAIL BODY
                ========================== --}}

                <tr>
                    <td class="email-content">

                        <span class="badge">Round 2 Completed</span>

                        <h2>Technical Round Evaluated</h2>

                        <p>
                            Candidate <strong>{{ $application->full_name }}</strong> (<code>{{ $application->application_code }}</code>) has completed Round 2 (Technical &amp; Domain). Here is the consolidated progress across completed rounds:
                        </p>

                        {{-- =========================
                            CANDIDATE DETAILS
                        ========================== --}}

                        <h3>Candidate Details</h3>

                        <table class="table">
                            <tbody>
                                <tr>
                                    <td class="detail-label">Full Name</td>
                                    <td class="detail-value">{{ $application->full_name ?? 'N/A' }}</td>
                                </tr>
                                <tr>
                                    <td class="detail-label">Application Code</td>
                                    <td class="detail-value"><code>{{ $application->application_code ?? 'N/A' }}</code></td>
                                </tr>
                                @if(!empty($application->email))
                                <tr>
                                    <td class="detail-label">Email</td>
                                    <td class="detail-value">{{ $application->email }}</td>
                                </tr>
                                @endif
                                @if(!empty($application->phone))
                                <tr>
                                    <td class="detail-label">Phone</td>
                                    <td class="detail-value">{{ $application->phone }}</td>
                                </tr>
                                @endif
                                @if(!empty($application->branch?->name) || !empty($application->branch_name))
                                <tr>
                                    <td class="detail-label">Branch</td>
                                    <td class="detail-value">{{ $application->branch?->name ?? $application->branch_name }}</td>
                                </tr>
                                @endif
                                @if(!empty($application->department?->name) || !empty($application->department_name))
                                <tr>
                                    <td class="detail-label">Department</td>
                                    <td class="detail-value">{{ $application->department?->name ?? $application->department_name }}</td>
                                </tr>
                                @endif
                                @if(!empty($application->designation?->name) || !empty($application->designation_name))
                                <tr>
                                    <td class="detail-label">Designation</td>
                                    <td class="detail-value">{{ $application->designation?->name ?? $application->designation_name }}</td>
                                </tr>
                                @endif
                            </tbody>
                        </table>

                        {{-- =========================
                            ROUND SUMMARY TABLE
                        ========================== --}}

                        @if(!empty($technicalEvaluatorName))
                        <p>
                            <strong>Technical Evaluator:</strong> {{ $technicalEvaluatorName }}
                        </p>
                        @endif

                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Round</th>
                                    <th>Status</th>
                                    <th>Score</th>
                                    <th>Evaluator Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($roundHistorySummary as $r)
                                @php($roundResult = $r['result'] ?? '')
                                @php($scoreDenominator = in_array($r['round_type'] ?? '', ['written', 'technical'], true) ? 10 : 100)
                                <tr>
                                    <td style="font-weight: 600; text-transform: capitalize; color: #163b70;">{{ $r['round_type'] ?? 'N/A' }}</td>
                                    <td style="text-transform: uppercase; font-weight: 700; color: {{ $roundResult === 'pass' ? '#10b981' : ($roundResult === 'on_hold' ? '#d97706' : '#ef4444') }};">
                                        {{ $r['result'] ?? 'Pending' }}
                                    </td>
                                    <td>{{ $r['score'] !== null ? $r['score'] : 'N/A' }}</td>                                    
                                    <td>{{ $r['feedback'] ?? 'None recorded' }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>

                        {{-- =========================
                            HR EVALUATION DETAILS
                        ========================== --}}

                        @if(!empty($hrAnswers) || !empty($hrEvaluatorName))
                        <h3>HR Evaluation Details</h3>

                        @if(!empty($hrEvaluatorName))
                        <p>
                            <strong>HR Evaluator:</strong> {{ $hrEvaluatorName }}
                        </p>
                        @endif

                        @if(!empty($hrAnswers))
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Question</th>
                                    <th>Rating</th>
                                    <th>Remarks</th>
                                    
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($hrAnswers as $hrItem)
                                <tr>
                                    <td>{{ $hrItem['question_text'] ?? ($hrItem['criteria'] ?? 'N/A') }}</td>
                                    <td>
                                        @if(isset($hrItem['rating']))
                                            @php($rating = (int) $hrItem['rating'])
                                            <span style="color: #f59e0b; font-size: 16px; letter-spacing: 2px;">
                                                @for($star = 1; $star <= 3; $star++)
                                                    @if($star <= $rating)
                                                        &#9733;
                                                    @else
                                                        &#9734;
                                                    @endif
                                                @endfor
                                            </span>
                                           
                                        @elseif(isset($hrItem['score']))
                                            {{ $hrItem['score'] }}
                                        @else
                                            N/A
                                        @endif
                                    </td>
                                    <td>
                                        {{ $hrItem['remarks'] ?? ($hrItem['feedback'] ?? 'No answer recorded') }}
                                    </td>
                                    
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @endif
                        @endif

                        {{-- =========================
                            TECHNICAL EVALUATION DETAILS
                        ========================== --}}

                        @if(!empty($technicalAnswers))
                        <h3>Technical Evaluation Details</h3>

                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Question</th>
                                    <th>Rating</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($technicalAnswers as $answer)
                                <tr>
                                    <td>{{ $answer['question_text'] }}</td>
                                    <td>
                                        @php($rating = (int) ($answer['rating'] ?? 0))
                                        <span style="color: #f59e0b; font-size: 16px; letter-spacing: 2px;">
                                            @for($star = 1; $star <= 3; $star++)
                                                @if($star <= $rating)
                                                    &#9733;
                                                @else
                                                    &#9734;
                                                @endif
                                            @endfor
                                        </span>
                                    </td>
                                                
                                    <td>{{ $answer['remarks'] ?: 'No remarks recorded' }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @endif

                        @php($technicalResult = collect($roundHistorySummary)->firstWhere('round_type', 'technical')['result'] ?? null)
                        <div class="next-step-box">
                            @if($technicalResult === 'pass')
                                <strong>Next Step:</strong> Candidate has cleared the Written and Technical rounds. You may schedule <strong>Round 3 (Final / Management Round)</strong> from Maxus CRM.
                            @elseif($technicalResult === 'on_hold')
                                <strong>Next Step:</strong> The Technical result is <strong>On Hold</strong>. Review the evaluation details and determine the follow-up action before scheduling another round.
                            @else
                                <strong>Next Step:</strong> The candidate did not clear the Technical round. No Final Round should be scheduled.
                            @endif
                        </div>

                    </td>
                </tr>

                {{-- =========================
                    FOOTER
                ========================== --}}

                <tr>
                    <td class="email-footer">

                        <span class="footer-title">
                            MAXUS
                        </span>

                        <span class="footer-text">
                            Powering Performance. Managing Growth.
                        </span>

                        <span class="footer-text">
                            &copy; {{ date('Y') }}
                            Maxus Professionals Pvt Ltd.
                            All rights reserved.
                        </span>

                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>