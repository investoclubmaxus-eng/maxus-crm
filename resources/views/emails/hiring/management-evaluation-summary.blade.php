<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Management Evaluation - {{ $companyName }}</title>
    <style>
        body { margin: 0; padding: 0; background: #f1f5f9; color: #334155; font: 15px/1.6 Arial, Helvetica, sans-serif; }
        .wrapper { padding: 26px 12px; }
        .card { max-width: 700px; margin: auto; overflow: hidden; border-radius: 14px; background: #fff; }
        .header { padding: 24px 28px; background: #172554; color: #fff; }
        .logo { display: block; max-width: 150px; max-height: 44px; margin-bottom: 12px; object-fit: contain; object-position: left center; }
        h1 { margin: 0; font-size: 21px; line-height: 1.35; }
        .content { padding: 24px 28px; }
        h2 { margin: 24px 0 10px; color: #1e3a8a; font-size: 16px; }
        .grid, .answers { width: 100%; border-collapse: collapse; }
        .grid td, .answers td, .answers th { padding: 9px 10px; border: 1px solid #e2e8f0; text-align: left; vertical-align: top; font-size: 13px; overflow-wrap: anywhere; }
        .grid td:first-child { width: 34%; color: #64748b; font-weight: 700; }
        .answers th { background: #f8fafc; }
        .note { margin: 9px 0; padding: 10px; background: #f8fafc; border-radius: 8px; }
        .footer { padding: 16px 24px; border-top: 1px solid #e2e8f0; background: #f8fafc; color: #64748b; font-size: 12px; text-align: center; }
        @media (max-width: 600px) {
            .wrapper { padding: 12px 6px; }
            .header, .content { padding: 20px 15px; }
            h1 { font-size: 19px; }
            .grid td, .answers td, .answers th { padding: 7px 6px; font-size: 12px; }
            .grid td:first-child { width: 39%; }
        }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="card">
        <div class="header">
            @if($companyLogoUrl)
                <img class="logo" src="{{ $companyLogoUrl }}" alt="{{ $companyName }} logo">
            @endif
            <h1>Management Round 3 — {{ ucfirst(str_replace('_', ' ', $decision)) }}</h1>
        </div>
        <div class="content">
            <h2>Candidate Details</h2>
            <table class="grid">
                <tr><td>Name</td><td>{{ data_get($evaluationReport, 'candidate.name', '—') }}</td></tr>
                <tr><td>Email / Contact</td><td>{{ data_get($evaluationReport, 'candidate.email', '—') }} / {{ data_get($evaluationReport, 'candidate.phone', '—') }}</td></tr>
                <tr><td>Designation / Department</td><td>{{ data_get($evaluationReport, 'candidate.designation', '—') }} / {{ data_get($evaluationReport, 'candidate.department', '—') }}</td></tr>
                <tr><td>Branch</td><td>{{ data_get($evaluationReport, 'candidate.branch', '—') }}</td></tr>
                <tr><td>Experience</td><td>{{ data_get($evaluationReport, 'candidate.experience_years', '—') }} years</td></tr>
                <tr><td>Expected CTC</td><td>{{ data_get($evaluationReport, 'candidate.expected_ctc', '—') }}</td></tr>
                @if(data_get($evaluationReport, 'candidate.resume_url'))
                    <tr><td>Resume</td><td><a href="{{ data_get($evaluationReport, 'candidate.resume_url') }}">View candidate resume</a></td></tr>
                @endif
            </table>

            @foreach(['hr' => 'HR Round 1', 'technical' => 'Technical Round 2', 'management' => 'Management Round 3'] as $key => $title)
                @php($round = data_get($evaluationReport, $key, []))
                <h2>{{ $title }}</h2>
                <table class="grid">
                    <tr><td>Evaluator</td><td>{{ $round['evaluator_name'] ?? '—' }}</td></tr>
                    <tr><td>Score</td><td>{{ isset($round['score']) ? $round['score'].' / 10' : 'Not applicable' }}</td></tr>
                    <tr><td>Result / Decision</td><td>{{ ucfirst(str_replace('_', ' ', $round['result'] ?? $round['decision'] ?? $round['status'] ?? 'not recorded')) }}</td></tr>
                    <tr><td>Evaluation Date</td><td>{{ !empty($round['submitted_at']) ? \Illuminate\Support\Carbon::parse($round['submitted_at'])->format('d M Y, h:i A') : '—' }}</td></tr>
                    <tr><td>Overall Remarks</td><td>{{ $round['remarks'] ?? '—' }}</td></tr>
                </table>
                @if(!empty($round['answers']))
                    <div class="answer-list">
                        @foreach($round['answers'] as $answer)
                            <div class="note">
                                <strong>{{ $answer['question_text'] }}</strong><br>
                                @if(isset($answer['rating']))
                                    @php($maxRating = (int) ($answer['max_rating'] ?? 3))
                                    <span>Rating: {{ str_repeat('★', (int) $answer['rating']) }}{{ str_repeat('☆', max(0, $maxRating - (int) $answer['rating'])) }}</span>
                                    <!-- @if(isset($answer['points']) || isset($answer['question_score']))
                                        <span> · Question score: {{ $answer['points'] ?? $answer['question_score'] }} pts</span>
                                    @endif -->
                                    <br>
                                @endif
                                <span>{{ $answer['remarks'] ?: 'No written answer.' }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </div>
        <div class="footer">{{ $companyName }} · Confidential hiring workflow notification</div>
    </div>
</div>
</body>
</html>
