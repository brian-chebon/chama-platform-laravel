{{--
    The member statement as a PDF (SPEC §6), rendered by dompdf, which understands CSS 2.1 and little else: tables for
    layout, no flexbox. Every value is escaped with {{ }}: names and descriptions come from users.

    @var array $statement  MemberStatement::build()
    @var \App\Domain\Groups\Models\Group $group
    @var string $locale
    @var \Carbon\CarbonImmutable $generatedAt
--}}
@php
    $date = fn (string $value): string => \Carbon\CarbonImmutable::parse($value)->locale($locale)->isoFormat('D MMM YYYY');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('statements.title', [], $locale) }} · {{ $statement['member']['name'] }}</title>
    <style>
        @page { margin: 28mm 16mm 20mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1b1b18; }
        header { position: fixed; top: -20mm; left: 0; right: 0; }
        footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 8pt; color: #706f6c; }
        footer .page:after { content: counter(page); }
        h1 { font-size: 15pt; margin: 0; }
        h2 { font-size: 11pt; margin: 18pt 0 6pt; }
        .muted { color: #706f6c; }
        table { width: 100%; border-collapse: collapse; }
        .facts td { padding: 2pt 0; }
        .lines th { text-align: left; font-weight: bold; border-bottom: 1pt solid #1b1b18; padding: 4pt 4pt; }
        .lines td { padding: 3pt 4pt; border-bottom: 0.5pt solid #e3e3e0; vertical-align: top; }
        .lines .money { text-align: right; white-space: nowrap; width: 17%; }
        .lines .total td { font-weight: bold; border-bottom: none; }
        .date { white-space: nowrap; width: 15%; }
    </style>
</head>
<body>
    <header>
        <h1>{{ $group->name }}</h1>
        <div class="muted">{{ __('statements.title', [], $locale) }}</div>
    </header>

    <footer>
        {{ __('statements.footer', ['app' => config('app.name')], $locale) }} <span class="page"></span>
    </footer>

    <table class="facts">
        <tr>
            <td style="width: 30%">{{ __('statements.member', [], $locale) }}</td>
            <td>{{ $statement['member']['name'] }}</td>
        </tr>
        <tr>
            <td>{{ __('statements.member_no', [], $locale) }}</td>
            <td>{{ $statement['member']['member_no'] }}</td>
        </tr>
        <tr>
            <td>{{ __('statements.period', [], $locale) }}</td>
            <td>{{ $date($statement['from']) }} – {{ $date($statement['to']) }}</td>
        </tr>
        <tr>
            <td colspan="2" class="muted">
                {{ __('statements.generated', ['date' => $generatedAt->locale($locale)->isoFormat('D MMM YYYY, HH:mm')], $locale) }}
            </td>
        </tr>
    </table>

    @forelse ($statement['accounts'] as $account)
        <h2>{{ $account['name'] }}</h2>
        <table class="lines">
            <thead>
                <tr>
                    <th class="date">{{ __('statements.date', [], $locale) }}</th>
                    <th>{{ __('statements.description', [], $locale) }}</th>
                    <th class="money">{{ __('statements.amount', [], $locale) }}</th>
                    <th class="money">{{ __('statements.balance', [], $locale) }}</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="date">{{ $date($statement['from']) }}</td>
                    <td>{{ __('statements.opening', [], $locale) }}</td>
                    <td class="money"></td>
                    <td class="money">{{ $account['opening']->format() }}</td>
                </tr>
                @foreach ($account['lines'] as $line)
                    <tr>
                        <td class="date">{{ $date($line['date']) }}</td>
                        <td>{{ $line['description'] }}</td>
                        <td class="money">{{ $line['amount']->format() }}</td>
                        <td class="money">{{ $line['balance']->format() }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td class="date">{{ $date($statement['to']) }}</td>
                    <td>{{ __('statements.closing', [], $locale) }}</td>
                    <td class="money"></td>
                    <td class="money">{{ $account['closing']->format() }}</td>
                </tr>
            </tbody>
        </table>
    @empty
        <p>{{ __('statements.no_activity', [], $locale) }}</p>
    @endforelse
</body>
</html>
