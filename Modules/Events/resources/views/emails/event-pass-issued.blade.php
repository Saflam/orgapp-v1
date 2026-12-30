<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Event invitation — {{ $event->title }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;color:#172033;font-family:Arial,Helvetica,sans-serif;line-height:1.55;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f1f5f9;padding:28px 12px;">
<tr><td align="center">
<table role="presentation" width="620" cellspacing="0" cellpadding="0" style="width:100%;max-width:620px;background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;">
<tr><td style="background:#176da8;padding:26px 30px;color:#ffffff;">
    <div style="font-size:12px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;opacity:.9;">{{ $organization?->name ?? 'Event invitation' }}</div>
    <div style="font-size:27px;font-weight:700;line-height:1.2;margin-top:10px;">You're invited!</div>
    <div style="font-size:14px;margin-top:8px;color:#eaf4fb;">We would be delighted to have you join us.</div>
</td></tr>
@if($event->cover_image_path)
<tr><td><img src="{{ \Illuminate\Support\Facades\Storage::url($event->cover_image_path) }}" alt="{{ $event->title }}" width="620" style="display:block;width:100%;max-height:260px;object-fit:cover;border:0;"></td></tr>
@endif
<tr><td style="padding:28px 30px;">
    @if($event->thumbnail_image_path)
        <img src="{{ \Illuminate\Support\Facades\Storage::url($event->thumbnail_image_path) }}" alt="Event thumbnail" width="88" height="88" style="float:right;width:88px;height:88px;object-fit:cover;border-radius:12px;margin:0 0 14px 18px;">
    @endif
    <p style="margin:0 0 8px;color:#64748b;font-size:14px;">Hello {{ $inviteeName }},</p>
    <h1 style="margin:0 0 12px;font-size:25px;line-height:1.25;color:#0f172a;">{{ $event->title }}</h1>
    @if($event->description)
        <p style="margin:0 0 20px;color:#475569;font-size:14px;">{{ \Illuminate\Support\Str::limit(strip_tags($event->description), 420) }}</p>
    @else
        <p style="margin:0 0 20px;color:#475569;font-size:14px;">You have been added to the guest list. Your individual event pass is ready.</p>
    @endif
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;">
        <tr><td style="padding:16px 18px;">
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:1px;color:#64748b;font-weight:bold;">Date and time</div>
            <div style="font-size:15px;font-weight:bold;color:#172033;margin-top:4px;">{{ $event->starts_at?->timezone($event->timezone ?: config('app.timezone'))->format('D, d M Y · g:i A') }}@if($event->ends_at) – {{ $event->ends_at->timezone($event->timezone ?: config('app.timezone'))->format('g:i A') }}@endif</div>
            <div style="font-size:12px;color:#64748b;margin-top:3px;">{{ $event->timezone ?: config('app.timezone') }}</div>
            @if($event->venue_name || $event->venue_address)
                <div style="font-size:11px;text-transform:uppercase;letter-spacing:1px;color:#64748b;font-weight:bold;margin-top:16px;">Venue</div>
                <div style="font-size:14px;font-weight:bold;color:#172033;margin-top:4px;">{{ $event->venue_name }}</div>
                @if($event->venue_address)<div style="font-size:13px;color:#475569;margin-top:2px;">{{ $event->venue_address }}</div>@endif
            @endif
        </td></tr>
    </table>
    <div style="text-align:center;padding:26px 0 12px;">
        <a href="{{ $passUrl }}" style="display:inline-block;background:#176da8;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;padding:14px 26px;border-radius:9px;">View My Event Pass</a>
        <p style="margin:12px 0 0;font-size:12px;color:#64748b;">Your pass link is unique to you. Please do not share it.</p>
    </div>
    @if(!empty($qrSvg))
        <div style="text-align:center;border-top:1px solid #e2e8f0;padding-top:18px;margin-top:8px;">
            <div style="font-size:12px;color:#64748b;margin-bottom:10px;">You can also present this QR code at check-in.</div>
            <div style="display:inline-block;padding:12px;border:1px solid #e2e8f0;border-radius:12px;">{!! $qrSvg !!}</div>
        </div>
    @endif
    <div style="border-top:1px solid #e2e8f0;margin-top:18px;padding-top:18px;text-align:center;">
        <div style="font-size:12px;color:#64748b;">If the button does not work, copy this link into your browser:</div>
        <div style="font-size:11px;word-break:break-all;margin-top:6px;"><a href="{{ $passUrl }}" style="color:#176da8;">{{ $passUrl }}</a></div>
    </div>
</td></tr>
<tr><td style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:18px 30px;text-align:center;font-size:11px;color:#64748b;">
    Sent by {{ $organization?->name ?? 'the event organizer' }}. Present your individual pass at check-in.
</td></tr>
</table>
</td></tr></table>
</body>
</html>
