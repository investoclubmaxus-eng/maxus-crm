<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $offer->offer_type === 'intern' ? 'Internship Offer' : 'Employment Offer' }} - {{ $offer->reference }}</title>
    <style>
        @page {
            margin: 22mm 20mm 24mm;
        }

        body {
            color: #1f2937;
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 10.5pt;
            line-height: 1.55;
        }

        .company-heading {
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 1px solid #d6deea;
            color: #334155;
            font-size: 9pt;
            text-align: left;
        }

        .company-name {
            color: #163b70;
            font-size: 14pt;
            font-weight: bold;
        }

        .company-contact {
            margin-top: 3px;
            color: #64748b;
        }

        .letter-content img {
            max-width: 180px;
            max-height: 70px;
        }

        .letter-content h1,
        .letter-content h2,
        .letter-content h3 {
            color: #163b70;
            line-height: 1.3;
        }

        .letter-content h1 {
            font-size: 17pt;
        }

        .letter-content h2 {
            margin-top: 18px;
            font-size: 12pt;
        }

        .letter-content p {
            margin: 8px 0;
        }

        .letter-content ul,
        .letter-content ol {
            padding-left: 22px;
        }

        .letter-content li {
            margin: 4px 0;
        }
    </style>
</head>
<body>
    <header class="company-heading">
        <div class="company-name">{{ $companyDetails['company_name'] }}</div>
        @if($companyDetails['company_address'])
            <div class="company-contact">{{ $companyDetails['company_address'] }}</div>
        @endif
        @if($companyDetails['company_email'] || $companyDetails['company_phone'])
            <div class="company-contact">
                {{ collect([$companyDetails['company_email'], $companyDetails['company_phone']])->filter()->implode(' · ') }}
            </div>
        @endif
    </header>

    <main class="letter-content">
        {!! $contentHtml !!}
    </main>
</body>
</html>
