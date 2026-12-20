@php
    use App\Domain\Hr\PayslipPaper;
    use App\Domain\Licensing\Watermark;
    use App\Models\Employee;

    $m = fn (int $minor) => \App\Support\Money::display($minor, $currency);
    [$pw, $ph] = $paper->page();
    [$sw, $sh] = $paper->slip();
    $size = $paper->paper === 'a4' ? 11 : ($sw > 160 ? 9 : 8.5);
    $pad = $paper->paper === 'a4' ? 14 : 9;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payslips {{ $run->number }}</title>
    {!! Watermark::meta() !!}
    <style>
        @page { size: {{ $pw }}mm {{ $ph }}mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; color: #1d1d1b; background: #e9e9e6; }
        .sheet { width: {{ $pw }}mm; height: {{ $ph - 0.5 }}mm; margin: 6mm auto; background: #fff; box-shadow: 0 1px 6px rgba(0, 0, 0, .25); overflow: hidden; display: flex;
            flex-direction: {{ $paper->turn === 'portrait' ? 'column' : 'row' }}; }
        .slip { flex: none; width: {{ $sw }}mm; height: {{ $sh - 0.25 }}mm; padding: {{ $pad }}mm; overflow: hidden; font-size: {{ $size }}pt; line-height: 1.35; }
        .slip + .slip { {{ $paper->turn === 'portrait' ? 'border-top' : 'border-left' }}: 1px dashed #9a9a95; }
        .head, .who { display: flex; justify-content: space-between; gap: 1.5em; }
        .head { border-bottom: 2px solid #1d1d1b; padding-bottom: .7em; margin-bottom: .8em; }
        .who { margin-bottom: .8em; }
        .logo { display: block; max-height: 4.2em; max-width: 14em; margin-bottom: .3em; object-fit: contain; }
        h1, h2 { font-size: 1.45em; line-height: 1.2; margin: 0 0 .15em; }
        .right { text-align: right; } .small { font-size: .82em; } .muted { color: #6b6b66; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: .38em .3em; border-bottom: 1px solid #ddd; text-align: left; vertical-align: top; }
        th { font-size: .8em; text-transform: uppercase; color: #6b6b66; }
        .num { text-align: right; white-space: nowrap; }
        td.num + td, th.num + th { padding-left: 1.2em; }
        tfoot th { font-size: .95em; text-transform: none; color: inherit; border-bottom: 0; }
        .net td { font-size: 1.25em; font-weight: 700; border-bottom: 0; }
        .small p { margin: .5em 0 0; }
        .tools { position: sticky; top: 0; z-index: 1; display: flex; flex-wrap: wrap; align-items: end; gap: 10px 14px; padding: 10px 16px; background: #fff; border-bottom: 1px solid #c9c9c4; font-size: 14px; }
        .tools label { display: grid; gap: 3px; } .tools select, .tools button { font: inherit; padding: 6px 10px; }
        .tools span { align-self: center; color: #55554f; }
        @media print { .tools { display: none; } body { background: #fff; } .sheet { margin: 0; box-shadow: none; } .sheet:not(.last) { break-after: page; } }
    </style>
</head>
<body>
<form class="tools" method="get" onchange="location.replace('?' + new URLSearchParams(new FormData(this)))">
    @foreach ($query as $k => $v)
        @foreach ((array) $v as $x)<input type="hidden" name="{{ is_array($v) ? $k.'[]' : $k }}" value="{{ $x }}">@endforeach
    @endforeach
    <label>Paper
        <select name="paper">@foreach (PayslipPaper::PAPERS as $k => $l)<option value="{{ $k }}" @selected($paper->paper === $k)>{{ $l }}</option>@endforeach</select></label>
    <label>Direction
        <select name="turn">@foreach (PayslipPaper::TURNS as $k => $l)<option value="{{ $k }}" @selected($paper->asked === $k)>{{ $l }}</option>@endforeach</select></label>
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
    <button type="button" data-zx-leave onclick="history.length > 1 ? history.back() : window.close()">Close</button>
    <span>{{ $slips->count() === 1 ? '1 payslip' : $slips->count().' payslips' }}. In the print window choose {{ $paper->paper === 'a5' ? 'A5' : 'A4' }} paper and 100% scale.</span>
</form>
@forelse ($slips->chunk($paper->perPage()) as $pair)
    <div class="sheet{{ $loop->last ? ' last' : '' }}">
    @foreach ($pair as $p)
        @php
            $e = $p->employee;
            [$company, $brand, $logo] = $heads[$p->branch_id];
            $earn = collect($p->lines)->where('kind', 'earning')->values();
            $ded = collect($p->lines)->where('kind', 'deduction')->values();
            $y = $year[$p->employee_id] ?? null;
            $to = match ($e['pay_method']) { 'bank' => trim(($e['bank_name'] ?? '').' '.($e['bank_account_no'] ?? '')), 'momo' => $e['momo_number'] ?? '', default => '' };
        @endphp
        <section class="slip">
            <div class="head" style="border-bottom-color: {{ $brand['color'] }}">
                <div>
                    @if ($logo)<img class="logo" src="{{ $logo }}" alt="{{ $brand['company'] }}">@endif
                    <h1>{{ Watermark::stamp(($company['trading_name'] ?? null) ?: $company['name']) }}</h1>
                    @if (! empty($company['trading_name']))<div class="small">{{ $company['name'] }}</div>@endif
                    <div class="small">{{ implode(' · ', array_filter([$company['address'], $company['phone'], $company['tin'] ? 'TIN '.$company['tin'] : null])) }}</div>
                </div>
                <div class="right">
                    <h2>PAYSLIP</h2>
                    <div><strong>{{ $run->period_start->format('F Y') }}</strong></div>
                    <div class="small">{{ $run->number }} · pay day {{ $run->pay_date->format('j M Y') }}</div>
                    @if ($run->status === 'draft')<div class="small" style="color:#b91c1c"><strong>DRAFT — not approved</strong></div>@endif
                </div>
            </div>
            <div class="who">
                <div><strong>{{ $e['name'] }}</strong><br><span class="small">{{ implode(' · ', array_filter([$e['number'], $e['job_title'] ?? null, $e['department'] ?? null, $company['branch'] ?? null])) }}</span></div>
                <div class="right small">SSNIT {{ ($e['ssnit_no'] ?? null) ?: '—' }}<br>Ghana Card {{ ($e['ghana_card_no'] ?? null) ?: '—' }}<br>
                    Paid by {{ Employee::PAY_METHODS[$e['pay_method']] ?? $e['pay_method'] }} {{ $to }}</div>
            </div>
            <table>
                <thead><tr><th>Earnings</th><th class="num">Amount</th><th>Deductions</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @for ($i = 0; $i < max($earn->count(), $ded->count()); $i++)
                    <tr><td>{{ $earn[$i]['label'] ?? '' }}</td><td class="num">{{ isset($earn[$i]) ? $m($earn[$i]['amount_minor']) : '' }}</td>
                        <td>{{ $ded[$i]['label'] ?? '' }}</td><td class="num">{{ isset($ded[$i]) ? $m($ded[$i]['amount_minor']) : '' }}</td></tr>
                @endfor
                </tbody>
                <tfoot>
                    <tr><th>Gross pay</th><th class="num">{{ $m($p->gross_minor) }}</th><th>Total deductions</th><th class="num">{{ $m($p->gross_minor - $p->net_minor) }}</th></tr>
                    <tr class="net"><td colspan="3">NET PAY</td><td class="num">{{ $m($p->net_minor) }}</td></tr>
                </tfoot>
            </table>
            <div class="small muted">
                <p>Taxable income {{ $m($p->taxable_minor) }} · Employer SSNIT {{ $m($p->ssnit_employer_minor) }} (Tier 1 {{ $m($p->tier1_minor) }}, Tier 2 {{ $m($p->tier2_minor) }})
                    · Days worked {{ $p->days_worked }} · Overtime {{ number_format($p->overtime_hours, 2) }} h</p>
                @if ($y)<p>{{ $run->year }} so far: gross {{ $m($y['gross']) }} · SSNIT {{ $m($y['ssnit']) }} · PAYE {{ $m($y['paye']) }} · net {{ $m($y['net']) }}</p>@endif
                <p>@foreach ($brand['credit'] ?? [] as $line){{ $line }} · @endforeach{{ $brand['powered_by'] }}</p>
            </div>
        </section>
    @endforeach
    </div>
@empty
    <p style="text-align: center">No payslips match.</p>
@endforelse
<script>
    // A long payslip is set a little smaller until it fits its own page or half page: never a second page for one person.
    const fit = () => document.querySelectorAll('.slip').forEach((s) => {
        let pt = {{ $size }}
        s.style.fontSize = pt + 'pt'
        while (pt > 5 && (s.scrollHeight > s.clientHeight + 1 || s.scrollWidth > s.clientWidth + 1)) { pt -= 0.25; s.style.fontSize = pt + 'pt' }
    })
    fit()
    addEventListener('load', fit) // once more with the logos in place
    document.querySelectorAll('[data-zx-leave]').forEach((b) => { if (history.length > 1) b.textContent = 'Back' })
</script>
</body>
</html>
