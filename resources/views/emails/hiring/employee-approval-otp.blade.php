<div style="font-family:Arial,Helvetica,sans-serif;color:#172033;line-height:1.6">
    <p>Hello {{ $employeeName }},</p>
    <p>{{ $companyName }} has requested employee approval verification.</p>
    <p style="margin:18px 0">
        <strong style="display:inline-block;padding:12px 18px;border-radius:8px;background:#eff6ff;color:#102f5b;font-size:24px;letter-spacing:5px">
            {{ $otp }}
        </strong>
    </p>
    <p>This OTP expires in 10 minutes. Do not share it with anyone.</p>
    <p>Regards,<br>{{ $companyName }} HR Team</p>
</div>
