@php
    $displayMessage = $message ?: 'The candidate document upload link has expired.';
    $formattedExpiredAt = $expiredAt?->format('d M Y, h:i A');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>Link Expired | MAXUS</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            padding: 24px 16px;
            display: grid;
            place-items: center;
            background: #f3f6fb;
            color: #334155;
            font-family: Arial, Helvetica, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .email-container {
            width: 100%;
            max-width: 540px;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 12px 36px rgba(16, 47, 95, 0.10);
        }

        .email-header {
            background: #102f5f;
            padding: 26px 24px;
            text-align: center;
        }

        .email-logo {
            color: #ffffff;
            font-size: clamp(24px, 5vw, 28px);
            font-weight: 800;
            letter-spacing: 6px;
            line-height: 1.2;
        }

        .email-tagline {
            margin-top: 8px;
            color: #dbeafe;
            font-size: 13px;
            line-height: 1.5;
        }

        .email-content {
            padding: 36px 28px;
            text-align: center;
        }

        .status-icon {
            width: 50px;
            height: 50px;
            margin: 0 auto 16px;
            display: grid;
            place-items: center;
            border: 1px solid #fecaca;
            border-radius: 50%;
            background: #fef2f2;
            color: #b91c1c;
            font-size: 24px;
            font-weight: 700;
            line-height: 1;
        }

        .email-content h1 {
            margin: 0 0 12px;
            color: #163b70;
            font-size: clamp(21px, 4.5vw, 25px);
            font-weight: 700;
            line-height: 1.3;
        }

        .email-content p {
            margin: 0;
            color: #526b8d;
            font-size: 15px;
            line-height: 1.65;
        }

        .expiry-meta {
            margin-top: 12px !important;
            color: #71839d !important;
            font-size: 13.5px !important;
        }

        .help-text {
            margin-top: 16px !important;
            color: #71839d !important;
            font-size: 14px !important;
        }

        .help-text a {
            color: #1f4fa3;
            font-weight: 600;
        }

        .email-footer {
            background: #f8fafc;
            padding: 20px 18px;
            text-align: center;
            border-top: 1px solid #e5e7eb;
        }

        .footer-title {
            display: block;
            color: #163b70;
            font-size: 15px;
            font-weight: 800;
            margin-bottom: 6px;
        }

        .footer-text {
            display: block;
            color: #8ca0ba;
            font-size: 12.5px;
            line-height: 1.55;
        }

        @media only screen and (max-width: 600px) {
            body {
                padding: 16px 12px;
            }

            .email-header {
                padding: 22px 18px;
            }

            .email-logo {
                letter-spacing: 4px;
            }

            .email-content {
                padding: 28px 20px;
            }

            .email-content p {
                font-size: 14px;
            }
        }
    </style>
</head>
<body>
    <main class="email-container" role="status">
        <header class="email-header">
            <div class="email-logo">MAXUS</div>
            <div class="email-tagline">Powering Performance. Managing Growth.</div>
        </header>

        <section class="email-content">
            <div class="status-icon" aria-hidden="true">!</div>
            <h1>Document Upload Link Expired</h1>
            <p>{{ $displayMessage }}</p>
            @if($formattedExpiredAt)
                <p class="expiry-meta">Expired on {{ $formattedExpiredAt }}.</p>
            @endif
            <p class="help-text">
                Please contact Human Resources
                @if($hrContactEmail)
                    at <a href="mailto:{{ $hrContactEmail }}">{{ $hrContactEmail }}</a>
                @endif
                to request a new secure upload link.
            </p>
        </section>

        <footer class="email-footer">
            <span class="footer-title">MAXUS</span>
            <span class="footer-text">Powering Performance. Managing Growth.</span>
            <span class="footer-text">&copy; {{ date('Y') }} Maxus Professionals Pvt Ltd. All rights reserved.</span>
        </footer>
    </main>
</body>
</html>
