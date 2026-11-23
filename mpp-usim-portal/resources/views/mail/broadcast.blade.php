{{-- Announcement or volunteer program the MPP e-mailed to students (decision 30). Inline styles: e-mail clients ignore the portal's stylesheet. --}}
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
                        <p style="margin:0 0 4px;color:#6b7280;font-size:13px;">{{ $kind }}</p>
                        <p style="margin:0 0 12px;font-size:18px;font-weight:bold;color:#55142b;">{{ $title }}</p>
                        @if ($summary !== '')
                            <p style="margin:0 0 16px;">{{ $summary }}</p>
                        @endif
                        @if ($facts)
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;font-size:14px;">
                                @foreach ($facts as $label => $value)
                                    <tr>
                                        <td style="padding:2px 12px 2px 0;color:#6b7280;white-space:nowrap;">{{ $label }}</td>
                                        <td style="padding:2px 0;font-weight:bold;">{{ $value }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                        <p style="margin:0 0 8px;">
                            <a href="{{ $url }}" style="display:inline-block;background:#55142b;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;">{{ $button }}</a>
                        </p>
                        <p style="margin:0;color:#6b7280;font-size:13px;">You will be asked to sign in first.</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 24px;background:#f9fafb;color:#6b7280;font-size:12px;line-height:1.5;">
                        You receive these e-mails because MPP e-mails are turned on for your account.
                        <a href="{{ $unsubscribeUrl }}" style="color:#55142b;">Stop these e-mails</a>, or change it in <a href="{{ $settingsUrl }}" style="color:#55142b;">Settings</a>.
                        E-mails about your own proposals, letterheads and E-Aduan reports still come.<br>
                        Majlis Perwakilan Pelajar · Universiti Sains Islam Malaysia. This is an automatic message; please do not reply.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
