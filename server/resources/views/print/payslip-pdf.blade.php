@php
    use App\Domain\Licensing\Watermark;
    use App\Models\Employee;

    // One person's payslip as the PDF sent by e-mail (dompdf: tables, no flexbox, no script). Same content as print.payslips.
    $m = fn (int $minor) => \App\Support\Money::display($minor, $currency);
    $e = $p->employee;
    $earn = collect($p->lines)->where('kind', 'earning')->values();
    $ded = collect($p->lines)->where('kind', 'deduction')->values();
    $to = match ($e['pay_method']) { 'bank' => trim(($e['bank_name'] ?? '').' '.($e['bank_account_no'] ?? '')), 'momo' => $e['momo_number'] ?? '', default => '' };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip {{ $run->period_start->format('F Y') }} · {{ $e['name'] }}</title>
    <style>
        @page { size: A4 portrait; margin: 16mm 14mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1c1c1a; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; padding-bottom: 8px; }
        .head { border-bottom: 3px solid {{ $brand['color'] }}; margin-bottom: 10px; }
        h1 { font-size: 15pt; margin: 4px 0 2px; } h2 { font-size: 14pt; margin: 0 0 4px; letter-spacing: .08em; }
        .small { font-size: 8.5pt; color: #55554f; } .right { text-align: right; } .num { text-align: right; white-space: nowrap; }
        .who td { vertical-align: top; padding: 6px 0 10px; }
        .lines th, .lines td { border-bottom: 1px solid #d9d9d4; padding: 5px 6px; text-align: left; }
        .lines th.num, .lines td.num { text-align: right; }
        .lines thead th { background: #f1f1ee; }
        .net td { font-weight: bold; font-size: 12pt; border-top: 2px solid #1c1c1a; }
        .logo { max-height: 42px; max-width: 160px; }
        .foot { margin-top: 12px; }
        .foot p { margin: 4px 0; }
    </style>
</head>
<body>
<table class="head"><tr>
    <td>
        @if ($logo)<img class="logo" src="{{ $logo }}" alt="{{ $brand['company'] }}">@endif
        <h1>{{ Watermark::stamp(($company['trading_name'] ?? null) ?: $company['name']) }}</h1>
        @if (! empty($company['trading_name']))<div class="small">{{ $company['name'] }}</div>@endif
        <div class="small">{{ implode(' · ', array_filter([$company['address'], $company['phone'], $company['tin'] ? 'TIN '.$company['tin'] : null])) }}</div>
    </td>
    <td class="right">
        <h2>PAYSLIP</h2>
        <div><strong>{{ $run->period_start->format('F Y') }}</strong></div>
        <div class="small">{{ $run->number }} · pay day {{ $run->pay_date->format('j M Y') }}</div>
    </td>
</tr></table>
<table class="who"><tr>
    <td><strong>{{ $e['name'] }}</strong><br><span class="small">{{ implode(' · ', array_filter([$e['number'], $e['job_title'] ?? null, $e['department'] ?? null, $company['branch'] ?? null])) }}</span></td>
    <td class="right small">SSNIT {{ ($e['ssnit_no'] ?? null) ?: '—' }}<br>Ghana Card {{ ($e['ghana_card_no'] ?? null) ?: '—' }}<br>
        Paid by {{ Employee::PAY_METHODS[$e['pay_method']] ?? $e['pay_method'] }} {{ $to }}</td>
</tr></table>
<table class="lines">
    <thead><tr><th>Earnings</th><th class="num">Amount</th><th>Deductions</th><th class="num">Amount</th></tr></thead>
    <tbody>
    @for ($i = 0; $i < max($earn->count(), $ded->count()); $i++)
        <tr><td>{{ $earn[$i]['label'] ?? '' }}</td><td class="num">{{ isset($earn[$i]) ? $m($earn[$i]['amount_minor']) : '' }}</td>
            <td>{{ $ded[$i]['label'] ?? '' }}</td><td class="num">{{ isset($ded[$i]) ? $m($ded[$i]['amount_minor']) : '' }}</td></tr>
    @endfor
    <tr><th>Gross pay</th><th class="num">{{ $m($p->gross_minor) }}</th><th>Total deductions</th><th class="num">{{ $m($p->gross_minor - $p->net_minor) }}</th></tr>
    <tr class="net"><td colspan="3">NET PAY</td><td class="num">{{ $m($p->net_minor) }}</td></tr>
    </tbody>
</table>
<div class="foot small">
    <p>Taxable income {{ $m($p->taxable_minor) }} · Employer SSNIT {{ $m($p->ssnit_employer_minor) }} (Tier 1 {{ $m($p->tier1_minor) }}, Tier 2 {{ $m($p->tier2_minor) }})
        · Days worked {{ $p->days_worked }} · Overtime {{ number_format($p->overtime_hours, 2) }} h</p>
    @if ($y)<p>{{ $run->year }} so far: gross {{ $m($y['gross']) }} · SSNIT {{ $m($y['ssnit']) }} · PAYE {{ $m($y['paye']) }} · net {{ $m($y['net']) }}</p>@endif
    <p>@foreach ($brand['credit'] ?? [] as $line){{ $line }} · @endforeach{{ $brand['powered_by'] }}</p>
</div>
</body>
</html>
