<!doctype html>
<html>
<body style="margin:0;padding:24px;background:#f5f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:10px;border:1px solid #e5e7eb;">
        <tr>
            <td style="padding:20px 24px;background:#b91c1c;color:#ffffff;border-radius:10px 10px 0 0;">
                <div style="font-size:13px;opacity:.9;">SetuCRM · Security warning</div>
                <div style="font-size:20px;font-weight:bold;margin-top:4px;">Company delete requested</div>
            </td>
        </tr>
        <tr>
            <td style="padding:22px 24px;font-size:14px;line-height:1.55;">
                <p style="margin:0 0 12px;">A request was made to <b>permanently delete</b> this company and all its data from SetuCRM:</p>
                <table role="presentation" cellpadding="0" cellspacing="0" style="font-size:14px;margin:0 0 14px;">
                    <tr><td style="padding:3px 14px 3px 0;color:#6b7280;">Company</td><td style="padding:3px 0;"><b>{{ $d->company_name }}</b> (#{{ $d->company_id }})</td></tr>
                    <tr><td style="padding:3px 14px 3px 0;color:#6b7280;">Email</td><td style="padding:3px 0;">{{ $d->company_email ?: '-' }}</td></tr>
                    <tr><td style="padding:3px 14px 3px 0;color:#6b7280;">Requested by</td><td style="padding:3px 0;">{{ $by ?: 'A super admin' }}</td></tr>
                    <tr><td style="padding:3px 14px 3px 0;color:#6b7280;">Requested at</td><td style="padding:3px 0;">{{ $d->created_at->format('d M Y, h:i A') }}</td></tr>
                    @if ($d->summary)
                        <tr><td style="padding:3px 14px 3px 0;color:#6b7280;">Backup</td><td style="padding:3px 0;">{{ number_format((int) ($d->summary['rows'] ?? 0)) }} records saved ({{ number_format(($d->backup_size ?? 0) / 1048576, 2) }} MB)</td></tr>
                    @endif
                </table>
                <p style="margin:0 0 18px;">Nothing has been deleted yet. Open the review page to see everything that will be removed, and approve the request only if it is expected.</p>
                <p style="margin:0 0 18px;">
                    <a href="{{ $url }}" style="display:inline-block;background:#b91c1c;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:6px;font-weight:bold;">Review &amp; approve delete</a>
                </p>
                <p style="margin:0 0 6px;font-size:12px;color:#6b7280;">After approval, the company is deleted only when someone presses <b>Final delete</b> in Super Admin → Companies and types DELETE.</p>
                <p style="margin:0;font-size:12px;color:#6b7280;">If you did not expect this, do not approve it — cancel the request from the review page and check who has super admin access.</p>
                <p style="margin:14px 0 0;font-size:11px;color:#9ca3af;word-break:break-all;">Link: {{ $url }}</p>
            </td>
        </tr>
    </table>
</body>
</html>
