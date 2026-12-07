<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Unanswered questions</title></head>
<body style="margin:0;padding:24px;background:#f4f7f6;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1f2937;">
    <div style="max-width:560px;margin:0 auto;background:#fff;border-radius:8px;padding:28px;">
        <h1 style="margin:0 0 12px;font-size:18px;">Questions the website could not answer</h1>
        <p style="margin:0 0 16px;font-size:14px;color:#4b5563;">
            {{ $questions->count() }} new since the last email. {{ $totalOpen }} waiting for an answer in total.
        </p>
        <ol style="font-size:14px;line-height:1.6;padding-left:20px;">
            @foreach($questions as $question)
                <li style="margin-bottom:8px;">{{ $question->example_question }}
                    <span style="color:#6b7280;">(asked {{ $question->ask_count }} time{{ $question->ask_count === 1 ? '' : 's' }})</span>
                </li>
            @endforeach
        </ol>
        <p style="margin:20px 0 0;"><a href="{{ route('admin.ai', ['tab' => 'unanswered']) }}" style="color:#10b981;">Answer them in the admin area</a></p>
    </div>
</body>
</html>
