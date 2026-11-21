{{-- Sign-in confirmation e-mail. Inline styles: e-mail clients ignore the portal's stylesheet. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MPP USIM Portal</title>
</head>
<body style="margin:0;padding:0;background:#f7f7ec;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f7f7ec;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;overflow:hidden;">
                <tr>
                    <td style="background:#55142b;border-bottom:4px solid #c9a227;padding:18px 24px;color:#ffffff;font-size:18px;font-weight:bold;">
                        MPP USIM Portal
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px;font-size:15px;line-height:1.5;">
                        <p style="margin:0 0 12px;">Hello {{ $name }},</p>
                        <p style="margin:0 0 16px;font-weight:bold;">Your account was just used to sign in to the MPP USIM Portal.</p>
                        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;font-size:14px;">
                            <tr><td style="padding:2px 16px 2px 0;color:#6b7280;">When</td><td style="padding:2px 0;">{{ $when }}</td></tr>
                            <tr><td style="padding:2px 16px 2px 0;color:#6b7280;">Device</td><td style="padding:2px 0;">{{ $device }}</td></tr>
                            <tr><td style="padding:2px 16px 2px 0;color:#6b7280;">IP address</td><td style="padding:2px 0;">{{ $ip }}</td></tr>
                        </table>
                        <p style="margin:0 0 12px;">If this was you, you don't need to do anything.</p>
                        <p style="margin:0 0 20px;"><strong>If this wasn't you</strong>, reset your password straight away with <strong>Forgot password?</strong> on the sign-in page (this signs out every device), then tell the MPP.</p>
                        <p style="margin:0;">
                            <a href="{{ $url }}" style="display:inline-block;background:#55142b;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;">Open the portal</a>
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 24px;background:#f9fafb;color:#6b7280;font-size:12px;">
                        Majlis Perwakilan Pelajar · Universiti Sains Islam Malaysia. This is an automatic message; please do not reply.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
