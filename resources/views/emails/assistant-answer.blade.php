<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Your question to Zapmed</title></head>
<body style="margin:0;padding:24px;background:#f4f7f6;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1f2937;">
    <div style="max-width:560px;margin:0 auto;background:#fff;border-radius:8px;padding:28px;">
        <p style="margin:0 0 12px;font-size:15px;">Hi{{ $lead->name ? ' '.$lead->name : '' }},</p>
        <p style="margin:0 0 12px;font-size:15px;line-height:1.6;">Thanks for your question on the Zapmed website. Here is our answer:</p>
        <p style="margin:0 0 16px;font-size:15px;line-height:1.6;white-space:pre-line;">{{ $answer }}</p>
        @if($link)
            <p style="margin:0 0 16px;"><a href="{{ str_starts_with($link, 'http') ? $link : url($link) }}" style="color:#10b981;">More on our website</a></p>
        @endif
        <p style="margin:0;font-size:13px;color:#6b7280;">This is general information, not a diagnosis. A Zapmed doctor can assess your situation in a consultation.</p>
    </div>
</body>
</html>
