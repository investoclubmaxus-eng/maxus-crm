<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $expired ? 'Evaluation window closed' : 'Evaluation link unavailable' }} | MAXUS</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            margin: 0;
            padding: 16px;
            display: grid;
            place-items: center;
            background: #f3f6fb;
            color: #334155;
            font-family: Arial, Helvetica, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .evaluation-card {
            width: 100%;
            max-width: 520px;          /* slightly narrower for better proportion */
            overflow: hidden;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            background: #ffffff;
            box-shadow: 0 12px 36px rgba(16, 47, 95, 0.10);
        }

        /* Header */
        .evaluation-header {
            padding: 22px 20px;
            background: #102f5f;
            color: #ffffff;
            text-align: center;
        }

        .evaluation-logo {
            font-size: clamp(22px, 5vw, 28px);
            font-weight: 800;
            letter-spacing: 6px;
            line-height: 1.2;
        }

        .evaluation-tagline {
            margin-top: 6px;
            color: #dbeafe;
            font-size: clamp(11px, 2.8vw, 13px);
            letter-spacing: 0.2px;
            opacity: 0.95;
        }

        /* Content */
        .evaluation-content {
            padding: clamp(28px, 6vw, 40px) clamp(20px, 5vw, 36px);
            text-align: center;
        }

        .evaluation-icon {
            width: clamp(44px, 10vw, 52px);
            height: clamp(44px, 10vw, 52px);
            margin: 0 auto 16px;
            display: grid;
            place-items: center;
            border: 1px solid #bfdbfe;
            border-radius: 50%;
            background: #eff6ff;
            color: #1f4fa3;
            font-size: clamp(20px, 5vw, 26px);
            font-weight: 700;
            line-height: 1;
        }

        .evaluation-eyebrow {
            margin: 0 0 6px;
            color: #1f4fa3;
            font-size: clamp(11px, 2.6vw, 12px);
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        h1 {
            margin: 0 0 12px;
            color: #163b70;
            font-size: clamp(22px, 5.5vw, 28px);
            font-weight: 700;
            line-height: 1.25;
        }

        .evaluation-message {
            margin: 0;
            color: #526b8d;
            font-size: clamp(14px, 3.5vw, 15.5px);
            line-height: 1.65;
        }

        .evaluation-help {
            margin: 18px 0 0;
            color: #71839d;
            font-size: clamp(13px, 3.2vw, 14px);
            line-height: 1.55;
        }

        /* Footer */
        .evaluation-footer {
            padding: 16px 18px;
            border-top: 1px solid #e5e7eb;
            background: #f8fafc;
            color: #8ca0ba;
            font-size: clamp(11px, 2.6vw, 12px);
            text-align: center;
            line-height: 1.4;
        }

        /* Extra small phones */
        @media (max-width: 380px) {
            body {
                padding: 12px;
            }

            .evaluation-header {
                padding: 18px 16px;
            }

            .evaluation-content {
                padding: 24px 16px;
            }

            .evaluation-logo {
                letter-spacing: 4px;
            }
        }

        /* Tablets & up – keep card comfortably centered */
        @media (min-width: 768px) {
            body {
                padding: 24px;
            }

            .evaluation-card {
                max-width: 540px;
            }
        }
    </style>
</head>
<body>
    <main class="evaluation-card">
        <header class="evaluation-header">
            <div class="evaluation-logo">MAXUS</div>
            <p class="evaluation-tagline"> Powering Performance. Managing Growth.</p>
        </header>

        <section class="evaluation-content" role="status">
            <div class="evaluation-icon" aria-hidden="true">!</div>
            <p class="evaluation-eyebrow">{{ $expired ? '24-hour window closed' : 'Secure link unavailable' }}</p>
            <h1>{{ $expired ? 'Evaluation window closed' : 'Link unavailable' }}</h1>
            <p class="evaluation-message">{{ $message }}</p>
            <p class="evaluation-help">
                {{ $expired ? 'Please contact your hiring administrator if you need assistance.' : 'Please use the original invitation link or contact your hiring administrator.' }}
            </p>
        </section>

        <footer class="evaluation-footer">
            MAXUS &bull; Powering Performance. Managing Growth.
        </footer>
    </main>
</body>
</html>