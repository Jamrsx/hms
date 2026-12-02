<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Room QR codes · {{ $hotel }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Libre Franklin", Arial, sans-serif; color: #2b1d14; background: #fff; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 16px 20px; border-bottom: 1px solid #e5ddd3; }
        header h1 { margin: 0; font-size: 18px; }
        header p { margin: 2px 0 0; font-size: 13px; color: #6b5a4c; }
        header button { padding: 10px 18px; border: 0; border-radius: 6px; background: #3b2a1e; color: #fff; font-size: 14px; cursor: pointer; }
        .sheet { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8mm; padding: 20px; }
        .tag { border: 1.5px dashed #b9a48c; border-radius: 10px; padding: 12px; text-align: center; break-inside: avoid; }
        .tag svg { width: 100%; max-width: 46mm; height: auto; display: block; margin: 0 auto; }
        .number { margin-top: 6px; font-size: 26px; font-weight: 800; letter-spacing: 0.02em; }
        .meta { font-size: 11px; color: #6b5a4c; }
        .empty { padding: 40px 20px; text-align: center; color: #6b5a4c; }
        @media print { header { display: none; } .sheet { padding: 0; } }
    </style>
</head>
<body>
    <header>
        <div>
            <h1>Room QR codes</h1>
            <p>Cut out each code and stick it inside its room. The codes never change, so print them once.</p>
        </div>
        <button type="button" onclick="window.print()">Print</button>
    </header>

    @if ($rooms->isEmpty())
        <p class="empty">There are no rooms yet. Add rooms in Setup first.</p>
    @else
        <main class="sheet">
            @foreach ($rooms as $room)
                <div class="tag">
                    {!! $room['svg'] !!}
                    <div class="number">Room {{ $room['number'] }}</div>
                    <div class="meta">{{ $room['floor'] }} · Scan with the HMS app to clean</div>
                </div>
            @endforeach
        </main>
    @endif
</body>
</html>
