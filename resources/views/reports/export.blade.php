{{--
    A statement exported as PDF (SPEC §19), rendered by dompdf (CSS 2.1, tables for layout). Every value is escaped:
    account names come from users. The first row is the header; rows with no account code are totals.

    @var \App\Domain\Groups\Models\Group $group
    @var string $title
    @var string $period
    @var list<list<string>> $rows
    @var string $locale
    @var string $generatedAt
--}}
@php
    // Columns from the third on are amounts, written as plain decimals: shown with thousands separators here.
    $cell = fn (int $column, string $value): string => $column >= 2 && is_numeric($value) ? number_format((float) $value, 2) : $value;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} · {{ $group->name }}</title>
    <style>
        @page { margin: 24mm 16mm 20mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1b1b18; }
        footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 8pt; color: #706f6c; }
        footer .page:after { content: counter(page); }
        h1 { font-size: 15pt; margin: 0 0 2pt; }
        .muted { color: #706f6c; }
        table { width: 100%; border-collapse: collapse; margin-top: 12pt; }
        th { text-align: left; font-weight: bold; border-bottom: 1pt solid #1b1b18; padding: 4pt; }
        td { padding: 3pt 4pt; border-bottom: 0.5pt solid #e3e3e0; }
        .money { text-align: right; white-space: nowrap; }
        .total td { font-weight: bold; }
    </style>
</head>
<body>
    <footer>
        {{ __('Made by :app on :date. Amounts in KES.', ['app' => config('app.name'), 'date' => $generatedAt]) }}
        <span class="page"></span>
    </footer>

    <h1>{{ $group->name }}</h1>
    <div>{{ $title }}</div>
    <div class="muted">{{ $period }}</div>

    <table>
        <thead>
            <tr>
                @foreach ($rows[0] as $i => $heading)
                    <th @class(['money' => $i >= 2])>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach (array_slice($rows, 1) as $row)
                <tr @class(['total' => $row[0] === ''])>
                    @foreach ($row as $column => $value)
                        <td @class(['money' => $column >= 2])>{{ $cell($column, $value) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
