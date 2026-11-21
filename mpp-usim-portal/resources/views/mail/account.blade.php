{{-- Account e-mail (verification, password reset, password changed). Inline styles: e-mail clients ignore the portal's stylesheet. --}}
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
                        <p style="margin:0 0 12px;font-weight:bold;font-size:17px;">{{ $heading }}</p>
                        @foreach ($lines as $line)
                            <p style="margin:0 0 12px;">{{ $line }}</p>
                        @endforeach
                        <p style="margin:8px 0 20px;">
                            <a href="{{ $url }}" style="display:inline-block;background:#55142b;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;">{{ $buttonLabel }}</a>
                        </p>
                        <p style="margin:0 0 8px;color:#6b7280;font-size:13px;">If the button does not work, copy this address into your browser:</p>
                        <p style="margin:0 0 16px;font-size:12px;word-break:break-all;"><a href="{{ $url }}" style="color:#55142b;">{{ $url }}</a></p>
                        <p style="margin:0;color:#6b7280;font-size:13px;">{{ $note }}</p>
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
