<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 36pt 42pt 54pt;
        }

        body {
            color: #1f2937;
            font-family: DejaVu Sans, sans-serif;
            font-size: 10pt;
            line-height: 1.55;
        }

        .sample-label {
            margin-bottom: 14pt;
            color: #64748b;
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: 1.2pt;
            text-align: right;
            text-transform: uppercase;
        }

        .company-header {
            border-bottom: 1px solid #cbd5e1;
            margin-bottom: 22pt;
            padding-bottom: 12pt;
        }

        .company-header td {
            vertical-align: middle;
        }

        .company-logo {
            max-height: 58pt;
            max-width: 130pt;
        }

        .company-name {
            color: #0f172a;
            font-size: 14pt;
            font-weight: bold;
        }

        .company-details {
            color: #64748b;
            font-size: 8pt;
            white-space: pre-line;
        }

        .letter-content p {
            margin: 0 0 9pt;
        }

        .letter-content h1,
        .letter-content h2,
        .letter-content h3,
        .letter-content h4 {
            color: #0f172a;
            margin: 14pt 0 7pt;
        }

        .letter-content ul,
        .letter-content ol {
            margin: 5pt 0 10pt;
            padding-left: 20pt;
        }

        .letter-content img {
            max-height: 70pt;
            max-width: 180pt;
        }

        .signatory {
            margin-top: 22pt;
        }

        .signatory strong,
        .signatory span {
            display: block;
        }

        .signatory span {
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="sample-label">Sample template - placeholders are not populated</div>

    <table class="company-header" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            @if ($logoDataUri)
                <td width="150">
                    <img class="company-logo" src="{{ $logoDataUri }}" alt="Company logo">
                </td>
            @endif
            <td>
                <div class="company-name">{{ $companyDetails['company_name'] }}</div>
                <div class="company-details">{{ $companyDetails['company_address'] }}</div>
                <div class="company-details">{{ collect([$companyDetails['company_email'], $companyDetails['company_phone']])->filter()->implode(' | ') }}</div>
            </td>
        </tr>
    </table>

    <main class="letter-content">{!! $contentHtml !!}</main>
</body>
</html>
