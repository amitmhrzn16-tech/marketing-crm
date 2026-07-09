<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body  { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; }
        h1    { font-size: 15px; margin: 0 0 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; }
        th    { background: #f1f5f9; font-weight: bold; }
        tr:nth-child(even) td { background: #f8fafc; }
        .totals { margin-top: 10px; font-size: 10px; color: #334155; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <table>
        <thead>
            <tr>
                @foreach ($headers as $h)<th>{{ $h }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($cells as $row)
                <tr>
                    @foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($headers) }}">No data for this period.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if (!empty($totals))
        <p class="totals">
            @foreach ($totals as $k => $v){{ ucfirst(str_replace('_', ' ', $k)) }}: <strong>{{ $v }}</strong>@if (!$loop->last) &nbsp;·&nbsp; @endif @endforeach
        </p>
    @endif
</body>
</html>
