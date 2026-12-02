@extends('emails.layout', ['title' => 'Reset your BookLoop password'])

@section('content')
    <p style="margin:0 0 14px;">Hi {{ $name }},</p>

    <p style="margin:0 0 18px;">
        We received a request to reset the password for your BookLoop account. Choose a new password here:
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 18px;">
        <tr>
            <td style="border-radius:999px;background:#6025C7;">
                <a href="{{ $resetUrl }}" style="display:inline-block;padding:13px 26px;font-size:14px;font-weight:700;color:#FFFFFF;text-decoration:none;">
                    Reset password
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 12px;font-size:13px;color:#77758A;word-break:break-all;">
        If the button doesn&rsquo;t work, paste this link into your browser:<br>
        <a href="{{ $resetUrl }}" style="color:#6025C7;">{{ $resetUrl }}</a>
    </p>

    <p style="margin:0;font-size:13px;color:#77758A;">
        This link expires in {{ $expiresInMinutes }} minutes and can only be used once.
        If you didn&rsquo;t request it, your password stays unchanged.
    </p>
@endsection
