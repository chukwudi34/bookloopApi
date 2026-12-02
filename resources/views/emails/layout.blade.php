<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'BookLoop' }}</title>
</head>
<body style="margin:0;padding:0;background:#F5F1FF;font-family:'Segoe UI',Helvetica,Arial,sans-serif;color:#17152B;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F1FF;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border-radius:18px;border:1px solid #E9E5F1;overflow:hidden;">
                    <tr>
                        <td style="background:#6025C7;padding:26px 28px;">
                            <div style="font-size:22px;font-weight:800;color:#FFFFFF;letter-spacing:-0.4px;">BookLoop</div>
                            <div style="font-size:12px;color:#E4D8FF;margin-top:4px;">School textbooks, shared.</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:30px 28px;font-size:15px;line-height:1.65;color:#17152B;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:0 28px 28px;">
                            <div style="border-top:1px solid #E9E5F1;padding-top:16px;font-size:12px;line-height:1.6;color:#77758A;">
                                You are receiving this email because of activity on your BookLoop account.
                                If it wasn&rsquo;t you, you can ignore this message.
                            </div>
                        </td>
                    </tr>
                </table>
                <div style="max-width:560px;margin-top:16px;font-size:11px;color:#9A97AB;">
                    BookLoop &middot; Ijebu Ode, Ogun State, Nigeria
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
