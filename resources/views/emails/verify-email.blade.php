@extends('emails.layout', ['title' => 'Verify your BookLoop email'])

@section('content')
    <p style="margin:0 0 14px;">Hi {{ $name }},</p>

    <p style="margin:0 0 18px;">
        Welcome to BookLoop. Enter this code in the app to confirm your email address:
    </p>

    <div style="margin:0 0 18px;padding:18px 12px;border:1px dashed #C9B6F2;border-radius:14px;background:#FAF9FF;text-align:center;">
        <span style="font-size:34px;font-weight:800;letter-spacing:12px;color:#6025C7;">{{ $code }}</span>
    </div>

    <p style="margin:0 0 18px;font-size:13px;color:#77758A;">
        This code expires in {{ $expiresInMinutes }} minutes. If you didn&rsquo;t create a BookLoop account, no action is needed.
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 6px;">
        <tr>
            <td style="border-radius:999px;background:#6025C7;">
                <a href="{{ $verifyUrl }}" style="display:inline-block;padding:13px 26px;font-size:14px;font-weight:700;color:#FFFFFF;text-decoration:none;">
                    Open BookLoop
                </a>
            </td>
        </tr>
    </table>
@endsection
