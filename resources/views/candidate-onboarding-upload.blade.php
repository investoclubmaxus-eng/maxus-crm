<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Document Upload - {{ $company->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px 12px; background: #f1f5f9; color: #1e293b; font: 15px/1.6 Arial, Helvetica, sans-serif; }
        .card { max-width: 720px; margin: auto; overflow: hidden; border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; box-shadow: 0 8px 26px rgba(15, 23, 42, .08); }
        header { padding: 24px 28px; background: #064e3b; color: #fff; }
        h1 { margin: 0; font-size: 22px; line-height: 1.35; }
        main { padding: 24px 28px; }
        .details, .document { padding: 16px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc; }
        .details { margin-bottom: 20px; }
        .document { margin: 12px 0; }
        .row { display: flex; justify-content: space-between; gap: 16px; padding: 5px 0; }
        .label { color: #64748b; font-weight: 700; }
        .status { color: #047857; font-size: 13px; font-weight: 700; text-transform: capitalize; }
        label { display: block; margin: 12px 0 6px; font-weight: 700; }
        input[type=file] { display: block; width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; }
        button { margin-top: 12px; padding: 10px 16px; border: 0; border-radius: 8px; background: #047857; color: #fff; font-weight: 700; cursor: pointer; }
        .alert { margin-bottom: 16px; padding: 12px 14px; border-radius: 8px; }
        .success { background: #dcfce7; color: #166534; }
        .error { background: #fee2e2; color: #991b1b; }
        footer { padding: 16px 24px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 12px; text-align: center; }
        @media (max-width: 600px) {
            body { padding: 12px 6px; }
            header, main { padding: 20px 15px; }
            .row { display: block; }
        }
    </style>
</head>
<body>
<div class="card">
    <header>
        <h1>Secure Onboarding Document Upload</h1>
        <div>{{ $company->name }}</div>
    </header>
    <main>
        <p>Dear {{ $application->first_name }}, please upload the requested onboarding documents using the secure form below. Your files are private and will be reviewed by the hiring team.</p>
        @if(session('uploaded_document_name'))
            <div class="alert success">{{ session('uploaded_document_name') }} was uploaded and is pending verification.</div>
        @endif
        @if($errors->any())
            <div class="alert error">
                <ul style="margin:0;padding-left:20px">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="details">
            <div class="row"><span class="label">Candidate</span><span>{{ $application->full_name }}</span></div>
            <div class="row"><span class="label">Designation</span><span>{{ $application->designation?->name ?? '—' }}</span></div>
            <div class="row"><span class="label">Department</span><span>{{ $application->department?->name ?? '—' }}</span></div>
            <div class="row"><span class="label">Joining Date</span><span>{{ $approval->approved_joining_date?->format('d M Y') ?? '—' }}</span></div>
            <div class="row"><span class="label">Upload Link Expires</span><span>{{ $approval->document_upload_token_expires_at?->format('d M Y') ?? '—' }}</span></div>
        </div>

        <h2 style="font-size:17px">Required Documents</h2>
        @foreach($requiredDocuments as $documentLabel)
            @php($uploaded = $uploadedDocuments->firstWhere('document_type', \Illuminate\Support\Str::slug($documentLabel)))
            <section class="document">
                <div class="row">
                    <strong>{{ $documentLabel }}</strong>
                    @if($uploaded)
                        <span class="status">{{ $uploaded->verification_status }}</span>
                    @endif
                </div>
                @if($uploaded)
                    <div style="font-size:13px;color:#64748b">{{ $uploaded->original_name }}</div>
                    @if($uploaded->verification_status === 'rejected' && $uploaded->verification_remarks)
                        <div class="alert error" style="margin:10px 0 0">{{ $uploaded->verification_remarks }}</div>
                    @endif
                    @if($uploaded->verification_status === 'verified')
                        <p style="margin:8px 0 0;color:#047857">This document has been verified.</p>
                    @endif
                @endif
                @if(! $uploaded || $uploaded->verification_status === 'rejected')
                    <form method="POST" action="{{ $uploadUrl }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="document_type" value="{{ $documentLabel }}">
                        <label for="document-{{ $loop->index }}">Select a PDF, JPG or PNG file (maximum 10 MB)</label>
                        <input id="document-{{ $loop->index }}" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" required>
                        <button type="submit">Upload {{ $documentLabel }}</button>
                    </form>
                @endif
            </section>
        @endforeach
    </main>
    <footer>Secure onboarding portal · {{ $company->name }}</footer>
</div>
</body>
</html>
