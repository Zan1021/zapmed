<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>New website enquiry</title></head>
<body style="margin:0;padding:24px;background:#f4f7f6;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1f2937;">
    <div style="max-width:560px;margin:0 auto;background:#fff;border-radius:8px;padding:28px;">
        <h1 style="margin:0 0 12px;font-size:18px;">New website enquiry</h1>
        <p style="margin:0 0 16px;font-size:14px;color:#4b5563;">Came from: <strong>{{ $lead->source_label }}</strong></p>
        <table style="font-size:14px;line-height:1.6;">
            <tr><td style="padding-right:12px;color:#6b7280;">Email</td><td>{{ $lead->email }}</td></tr>
            @if($lead->name)<tr><td style="padding-right:12px;color:#6b7280;">Name</td><td>{{ $lead->name }}</td></tr>@endif
            @if($lead->phone)<tr><td style="padding-right:12px;color:#6b7280;">Phone</td><td>{{ $lead->phone }}</td></tr>@endif
            @if($lead->question)<tr><td style="padding-right:12px;color:#6b7280;vertical-align:top;">Question</td><td>{{ $lead->question }}</td></tr>@endif
        </table>
        <p style="margin:20px 0 0;font-size:13px;color:#6b7280;">See it in the admin area under Leads, Website enquiries.</p>
    </div>
</body>
</html>
