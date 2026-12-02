@extends('emails.layout', ['title' => 'Your BookLoop handover code'])

@section('content')
    <p style="margin:0 0 14px;">Hi {{ $name }},</p>

    <p style="margin:0 0 18px;">
        {{ $buyerName }} paid for {{ $itemCount }} book{{ $itemCount === 1 ? '' : 's' }}
        on order <strong>#{{ $reference }}</strong> ({{ $total }}). When you hand the books over,
        give the buyer this 4-digit code so they can confirm receipt in the app:
    </p>

    <div style="margin:0 0 18px;padding:18px 12px;border:1px dashed #C9B6F2;border-radius:14px;background:#FAF9FF;text-align:center;">
        <span style="font-size:34px;font-weight:800;letter-spacing:12px;color:#6025C7;">{{ $code }}</span>
    </div>

    <p style="margin:0 0 18px;font-size:13px;color:#77758A;">
        Only share it once the books are in the buyer&rsquo;s hands. Entering the code marks the
        order delivered and releases your payout. Keep it to yourself until then &mdash; anyone
        with the code can confirm the order.
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0;">
        <tr>
            <td style="border-radius:999px;background:#6025C7;">
                <a href="{{ $ordersUrl }}" style="display:inline-block;padding:13px 26px;font-size:14px;font-weight:700;color:#FFFFFF;text-decoration:none;">
                    View my orders
                </a>
            </td>
        </tr>
    </table>
@endsection
