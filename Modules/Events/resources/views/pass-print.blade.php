<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Event pass — {{ $event->title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f3f4f6; color: #111827; font-family: Arial, sans-serif; }
        .toolbar { max-width: 720px; margin: 0 auto 16px; display: flex; justify-content: flex-end; gap: 8px; }
        .toolbar button { border: 0; border-radius: 8px; padding: 10px 16px; background: #4f46e5; color: white; font-weight: 700; cursor: pointer; }
        .toolbar a { padding: 10px 16px; color: #374151; text-decoration: none; }
        .pass { max-width: 720px; margin: 0 auto; padding: 32px; background: white; border: 1px solid #e5e7eb; border-radius: 16px; }
        .org { color: #6b7280; font-size: 13px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        h1 { margin: 8px 0 4px; font-size: 28px; }
        .muted { color: #6b7280; }
        .body { display: grid; grid-template-columns: 1fr 220px; gap: 24px; align-items: center; margin-top: 28px; }
        .details { display: grid; gap: 18px; }
        .label { color: #6b7280; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; }
        .value { margin-top: 4px; font-size: 16px; font-weight: 700; overflow-wrap: anywhere; }
        .qr { display: flex; align-items: center; justify-content: center; min-height: 200px; padding: 12px; border: 1px solid #e5e7eb; border-radius: 12px; }
        .qr svg { width: 100%; max-width: 190px; height: auto; }
        .notice { margin-top: 24px; padding: 12px; border-radius: 8px; background: #fffbeb; color: #92400e; font-size: 13px; }
        .footer { margin-top: 28px; padding-top: 16px; border-top: 1px solid #e5e7eb; color: #6b7280; font-size: 12px; }
        @media (max-width: 560px) { body { padding: 12px; } .pass { padding: 20px; } .body { grid-template-columns: 1fr; } .qr { grid-row: 1; } }
        @media print {
            body { padding: 0; background: white; }
            .toolbar { display: none; }
            .pass { max-width: none; border: 0; border-radius: 0; padding: 18mm; }
            @page { size: A4; margin: 10mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="javascript:window.close()">Close</a>
        <button type="button" onclick="window.print()">Print / Download PDF</button>
    </div>

    <main class="pass">
        <div class="org">{{ $organization->name ?? 'Organization' }}</div>
        <h1>{{ $event->title }}</h1>
        <div class="muted">
            {{ $event->starts_at?->timezone($event->timezone ?: config('app.timezone'))->format('d M Y, h:i A') }}
            @if($event->ends_at)
                – {{ $event->ends_at->timezone($event->timezone ?: config('app.timezone'))->format('h:i A') }}
            @endif
        </div>

        <div class="body">
            <div class="details">
                <div>
                    <div class="label">Pass holder</div>
                    <div class="value">{{ $participantName }}</div>
                </div>
                @if($participant->member?->display_membership_number)
                    <div>
                        <div class="label">Membership number</div>
                        <div class="value">{{ $participant->member->display_membership_number }}</div>
                    </div>
                @endif
                <div>
                    <div class="label">Pass number</div>
                    <div class="value">#{{ $pass->id }}</div>
                </div>
                <div>
                    <div class="label">Pass capacity</div>
                    <div class="value">{{ $pass->capacity }} {{ $pass->capacity === 1 ? 'person' : 'people' }}</div>
                </div>
                <div>
                    <div class="label">Pass status</div>
                    <div class="value">{{ ucfirst($pass->status) }}</div>
                </div>
            </div>

            <div class="qr">
                @if($qrSvg)
                    {!! $qrSvg !!}
                @else
                    <span class="muted" style="text-align:center;font-size:13px">QR code unavailable for this older pass. Contact the event administrator to replace it.</span>
                @endif
            </div>
        </div>

        <div class="footer">
            Present this QR code at the event entrance. Each attendee must follow the event's admission instructions.
        </div>
    </main>
</body>
</html>
