<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Offer response - {{ $company_name }}</title>
    <style>
        body { margin: 0; padding: 24px 12px; background: #f1f5f9; color: #0f172a; font-family: Arial, sans-serif; font-size: 14px; }
        main { box-sizing: border-box; width: 100%; max-width: 560px; margin: 0 auto; padding: 24px; border-radius: 12px; background: #fff; box-shadow: 0 12px 32px #0f172a12; }
        h1 { margin: 0 0 10px; font-size: 22px; }
        h2 { margin: 20px 0 12px; font-size: 19px; }
        .muted { color: #475569; line-height: 1.5; }
        .notice, .error { margin: 18px 0; padding: 12px; border-radius: 8px; background: #eff6ff; }
        .error { color: #991b1b; background: #fef2f2; }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 18px; }
        button, .button { display: inline-block; padding: 10px 14px; border: 0; border-radius: 7px; color: #fff; background: #1f4fa3; font-size: 14px; text-decoration: none; cursor: pointer; }
        button:hover, .button:hover { background: #163b70; }
        label { display: block; margin: 16px 0 6px; font-weight: 600; }
        textarea { box-sizing: border-box; width: 100%; min-height: 80px; padding: 10px; border: 1px solid #cbd5e1; border-radius: 7px; font: inherit; }
        .details { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-top: 18px; }
        .details div { min-width: 0; padding: 10px; border-radius: 7px; background: #f8fafc; }
        .details span { display: block; margin-bottom: 4px; color: #64748b; font-size: 11px; }
        .details strong { font-size: 14px; overflow-wrap: anywhere; }
        @media (max-width: 560px) { main { padding: 20px; } .details { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<main>
    <h1>{{ $offer->offer_type === 'intern' ? 'Internship offer response' : 'Employment offer response' }}</h1>
    <p class="muted">Hello {{ $candidate_name }}, review your offer from <strong>{{ $company_name }}</strong>.</p>

    <div class="details">
        <div><span>Position</span><strong>{{ $designation ?: 'Not specified' }}</strong></div>
        <div><span>Department</span><strong>{{ $department ?: 'Not specified' }}</strong></div>
        <div><span>Joining date</span><strong>{{ $joining_date ?: 'Not specified' }}</strong></div>
    </div>

    @if($notice)
        <div class="notice" role="status">{{ $notice }}</div>
    @elseif($offer->status === 'awaiting_response')
        <p class="muted">Your response link expires at <strong>{{ $response_expiry }}</strong>.</p>

        @if($decision)
            <h2>{{ $decision === 'accepted' ? 'Confirm acceptance' : 'Confirm decline' }}</h2>
            <form method="post" action="{{ route('candidate-offer-letter.response.store', ['company' => $offer->company_id, 'token' => request()->route('token')]) }}">
                @csrf
                <input type="hidden" name="decision" value="{{ $decision }}">
                <label for="remarks">Remarks <span aria-hidden="true">*</span></label>
                <textarea id="remarks" name="remarks" maxlength="2000" required>{{ old('remarks') }}</textarea>
                @error('remarks')
                    <div class="error">{{ $message }}</div>
                @enderror
                @error('decision')
                    <div class="error">{{ $message }}</div>
                @enderror
                <div class="actions">
                    <button type="submit">
                        Confirm {{ $decision === 'accepted' ? 'acceptance' : 'decline' }}
                    </button>
                </div>
            </form>
        @else
            <p>Please choose whether to accept or decline this offer.</p>
            <div class="actions">
                <a class="button" href="{{ route('candidate-offer-letter.response.show', ['company' => $offer->company_id, 'token' => request()->route('token'), 'decision' => 'accepted']) }}">Accept Offer</a>
                <a class="button" href="{{ route('candidate-offer-letter.response.show', ['company' => $offer->company_id, 'token' => request()->route('token'), 'decision' => 'declined']) }}">Decline Offer</a>
            </div>
        @endif
    @elseif($offer->status === 'acceptance_expired')
        <div class="error" role="status">This offer response link has expired. Please contact {{ $company_name }}.</div>
    @elseif(in_array($offer->status, ['accepted', 'declined'], true))
        <div class="notice" role="status">
            This offer was {{ $offer->status }} on {{ $responded_at }}.
        </div>
        @if($offer->response_remarks)
            <p><strong>Your remarks:</strong> {{ $offer->response_remarks }}</p>
        @endif
    @else
        <div class="error" role="status">This offer response link is no longer available.</div>
    @endif
</main>
</body>
</html>
