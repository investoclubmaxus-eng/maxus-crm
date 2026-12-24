<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>Form Submitted | {{ $company->name }}</title>
    <style>
        body { margin: 0; padding: 30px 16px; background: #f1f5f9; color: #172033; font: 16px/1.6 Arial, sans-serif; }
        main { max-width: 620px; margin: 10vh auto; padding: 32px; border: 1px solid #dbe3ee; border-radius: 14px; background: #fff; text-align: center; box-shadow: 0 12px 32px rgba(15, 23, 42, .08); }
        h1 { color: #14532d; }
    </style>
</head>
<body>
<main>
    <h1>Thank you, {{ $candidateName }}</h1>
    <p>Your employment details were submitted successfully. {{ $company->name }}'s HR team has been notified.</p>
    <p>You may close this page now.</p>
</main>
</body>
</html>
