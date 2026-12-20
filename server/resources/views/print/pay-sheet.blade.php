@extends('print.layout')
@php($m = fn (int $minor) => \App\Support\Money::display($minor, $currency))
@section('title', 'Pay sheet '.$run->number)
@section('heading')
    <h1>PAY SHEET</h1>
    <div><strong>{{ $run->period_start->format('F Y') }}</strong></div>
    <div class="small">{{ $run->number }} · {{ \App\Models\PayrollRun::STATUSES[$run->status] ?? $run->status }}</div>
    @foreach ($filters as $f)<div class="small">{{ $f }}</div>@endforeach
@endsection
@section('content')
    <table>
        <thead><tr><th>Employee</th><th>Paid by</th><th>Account / wallet</th><th class="num">Net pay</th><th>Signature (cash)</th></tr></thead>
        @foreach ($groups as $name => $people)
        <tbody>
            @if ($group)<tr><th colspan="5" style="padding-top: 12px; color: inherit">{{ $group }}: {{ $name ?: 'None' }}</th></tr>@endif
            @foreach ($people as $r)
                @php($e = $r['slip']->employee)
                <tr style="break-inside: avoid"><td>{{ $e['name'] }}<br><span class="small muted">{{ $e['number'] }}</span></td>
                    <td>{{ $r['pay'] }}</td>
                    <td>{{ $e['pay_method'] === 'bank' ? ($e['bank_name'].' '.$e['bank_account_no']) : ($e['pay_method'] === 'momo' ? $e['momo_number'] : '') }}</td>
                    <td class="num">{{ $m($r['net']) }}</td>
                    <td style="min-width: 40mm">{{ $e['pay_method'] === 'cash' ? '' : '—' }}</td></tr>
            @endforeach
            @if ($group)<tr><td colspan="3"><strong>{{ $people->count() === 1 ? '1 person' : $people->count().' people' }}</strong></td><td class="num"><strong>{{ $m((int) $people->sum('net')) }}</strong></td><td></td></tr>@endif
        </tbody>
        @endforeach
        <tfoot><tr><th colspan="3">Total, {{ $rows->count() === 1 ? '1 person' : $rows->count().' people' }}</th><th class="num">{{ $m((int) $rows->sum('net')) }}</th><th></th></tr></tfoot>
    </table>
@endsection
