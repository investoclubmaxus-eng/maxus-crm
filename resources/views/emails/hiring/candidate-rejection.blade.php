<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Interview Update | MAXUS</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background: #f3f6fb;
            font-family: Arial, Helvetica, sans-serif;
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
            box-shadow: 0 4px 20px rgba(16, 47, 95, 0.08);
        }

        /* Header */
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

        .email-information {
            padding: 20px 28px;
            border-bottom: 1px solid #e5e7eb;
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

        /* Body */
        .email-content {
            padding: 32px 28px;
        }

        .email-content p {
            margin: 0 0 18px 0;
            color: #526b8d;
            font-size: 15px;
            line-height: 1.7;
        }

        .greeting {
            font-size: 17px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 16px;
        }

        .closing {
            margin-top: 28px;
            color: #334155;
            font-size: 15px;
            line-height: 1.6;
        }

        .closing strong {
            color: #163b70;
        }

        /* Footer */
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

        /* Mobile */
        @media only screen and (max-width: 600px) {
            .email-wrapper {
                padding: 16px 8px;
            }

            .email-header {
                padding: 26px 20px;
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

            .greeting {
                font-size: 16px;
            }
        }
    </style>
</head>
<body>

<table width="100%" cellpadding="0" cellspacing="0" border="0" class="email-wrapper">
    <tr>
        <td align="center">

            <table width="100%" cellpadding="0" cellspacing="0" border="0" class="email-container">

                <!-- Header -->
                <tr>
                    <td class="email-header">
                        <div class="email-logo">MAXUS</div>
                        <div class="email-tagline">
                            Powering Performance. Managing Growth.
                        </div>
                    </td>
                </tr>

                <!-- From / Subject -->
                <tr>
                    <td class="email-information">
                        <table width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td class="information-label">From</td>
                                <td class="information-value">{{ $companyName }} Talent Acquisition</td>
                            </tr>
                            <tr>
                                <td class="information-label">Subject</td>
                                <td class="information-value">{{ $subjectLine ?? 'Update Regarding Your Application' }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <!-- Body -->
                <tr>
                    <td class="email-content">

                        <div class="greeting">Dear {{ $application->full_name }},</div>

                        <p>
                            Thank you very much for taking the time to interview with our team for the <strong>{{ $roleTitle ?? 'position' }}</strong> position. We truly appreciate the effort you put into the process and the opportunity to learn more about your background and skills.
                        </p>

                        <p>
                            After careful consideration, we have decided to move forward with other candidates whose experience more closely aligns with our current needs for this role.
                        </p>

                        <p>
                            We genuinely appreciate your interest in joining <strong>{{ $companyName }}</strong> and wish you all the best in your job search and future endeavors.
                        </p>

                        <div class="closing">
                            Warm regards,<br>
                            <strong>{{ $companyName }}</strong>
                        </div>

                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td class="email-footer">
                        <span class="footer-title">MAXUS</span>
                        <span class="footer-text">
                            Powering Performance. Managing Growth.
                        </span>
                        <span class="footer-text">
                            &copy; {{ date('Y') }} Maxus Professionals Pvt Ltd. All rights reserved.
                        </span>
                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>