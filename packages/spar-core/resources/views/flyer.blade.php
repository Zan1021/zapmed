<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Counter flyer: {{ $pharmacy->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #1f2937; background: #f3f4f6; }
        .sheet { width: 186mm; min-height: 270mm; margin: 12px auto; background: #fff; padding: 14mm 12mm; text-align: center; border-top: 14px solid {{ $color }}; }
        h1 { font-size: 34pt; line-height: 1.1; margin: 8mm 0 3mm; color: {{ $color }}; }
        .store { font-size: 16pt; color: #4b5563; margin-bottom: 8mm; }
        .lead { font-size: 15pt; margin: 0 auto 8mm; max-width: 150mm; }
        .qr { display: inline-block; padding: 6mm; border: 3px solid {{ $color }}; border-radius: 6mm; }
        .qr svg { width: 95mm; height: 95mm; display: block; }
        .scan { font-size: 20pt; font-weight: 700; margin: 6mm 0 8mm; }
        ol { text-align: left; display: inline-block; font-size: 14pt; line-height: 1.6; margin: 0; padding-left: 8mm; }
        .foot { margin-top: 10mm; font-size: 12pt; color: #6b7280; }
        .bar { text-align: center; padding: 10px; }
        .bar button { font-size: 14px; padding: 8px 16px; border-radius: 8px; border: 0; background: {{ $color }}; color: #fff; cursor: pointer; }
        @media print { body { background: #fff; } .sheet { margin: 0; width: auto; min-height: 0; } .bar { display: none; } }
    </style>
</head>
<body>
    <div class="bar"><button onclick="window.print()">Print this flyer</button></div>
    <div class="sheet">
        <div class="store">{{ \Illuminate\Support\Str::contains($pharmacy->name, $brand) ? $pharmacy->name : $brand . ' · ' . $pharmacy->name }}</div>
        <h1>Your medication,<br>on your phone</h1>
        <p class="lead">See your repeat medication, get a reminder before it is due, order ahead and chat to your pharmacy.</p>

        <div class="qr">{!! $qrSvg !!}</div>
        <div class="scan">Scan with your phone camera</div>

        <ol>
            <li>Scan the code and type in your cell number.</li>
            <li>Enter the code we text to you.</li>
            <li>Give your consent and check your details.</li>
        </ol>

        <p class="foot">No smartphone, or need help? Just ask us at the counter.</p>
    </div>
</body>
</html>
