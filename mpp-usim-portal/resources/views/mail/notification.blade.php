{{-- E-mail copy of an in-app notification. Inline styles: e-mail clients ignore the portal's stylesheet. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MPP USIM Portal</title>
</head>
<body style="margin:0;padding:0;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f9;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;overflow:hidden;">
                <tr>
                    <td style="background:#0b2545;border-bottom:4px solid #c9a227;padding:18px 24px;color:#ffffff;font-size:18px;font-weight:bold;">
                        MPP USIM Portal
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px;font-size:15px;line-height:1.5;">
                        <p style="margin:0 0 12px;">Hello {{ $name }},</p>
                        <p style="margin:0 0 4px;color:#6b7280;font-size:13px;">{{ $module }}</p>
                        <p style="margin:0 0 20px;font-weight:bold;">{{ $messageText }}</p>
                        <p style="margin:0 0 24px;">
                            <a href="{{ $url }}" style="display:inline-block;background:#0b2545;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;">Open the portal</a>
                        </p>
                        <p style="margin:0;color:#6b7280;font-size:13px;">
                            Sign in to see the details. For your privacy, this e-mail does not include the content of your records.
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
