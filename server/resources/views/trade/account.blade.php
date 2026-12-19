@extends('trade.layout')
@php
    $m = fn (int $minor) => \App\Support\Money::display($minor, $currency);
@endphp
@section('title', 'Statement')
@section('heading')
    <h1>Statement &amp; payments</h1>
    <div class="muted">{{ $customer->name }}</div>
@endsection
@section('content')
    <div class="card">
        <p style="margin:0">Balance: <strong>{{ $m($balance) }}</strong>@if ($overdue > 0) · <span class="warn">overdue {{ $m($overdue) }}</span>@endif</p>
        @foreach ($notes as $n)<p class="muted" style="margin:.3rem 0">{{ $n }}</p>@endforeach
        <a class="btn secondary" href="{{ $pdf }}" target="_blank" rel="noopener">Statement as PDF (last three months)</a>
    </div>
    <div class="card scroll">
        <h2>Open invoices</h2>
        @if ($open->isEmpty())
            <p class="muted">Nothing to pay. Thank you.</p>
        @else
            <form method="post" action="{{ route('trade.pay', $slug) }}">
                @csrf
                <table class="table">
                    <thead><tr>@if ($canPay)<th><span class="muted">Pay</span></th>@endif<th>Document</th><th>Due</th><th class="num">To pay</th></tr></thead>
                    <tbody>
                    @foreach ($open as $i)
                        <tr>@if ($canPay)<td><input type="checkbox" name="invoices[]" value="{{ $i->doc_id }}" style="width:auto" aria-label="Pay {{ $i->doc_number }}" @checked(in_array($i->doc_id, old('invoices', []), true))></td>@endif
                            <td>@if ($i->doc_type === 'invoice')<a href="{{ route('trade.invoice', [$slug, $i->doc_id]) }}" target="_blank" rel="noopener">{{ $i->doc_number }}</a>@else{{ $i->doc_number }}@endif</td>
                            <td>@if ($i->due_on){{ \Illuminate\Support\Carbon::parse($i->due_on)->format('j M Y') }}@if (\Illuminate\Support\Carbon::parse($i->due_on)->isPast()) <span class="warn">overdue</span>@endif @endif</td>
                            <td class="num">{{ $m((int) $i->open_minor) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                @if ($canPay)
                    <h2 style="margin-top:12px">Pay by mobile money</h2>
                    <p class="muted">Tick the invoices this pays (or none: the oldest are paid first). A request comes to your phone: approve it with your PIN. It shows on your account by itself.</p>
                    <div class="row">
                        <div><label for="amount">Amount</label><input id="amount" name="amount" inputmode="decimal" value="{{ old('amount') }}" required></div>
                        <div><label for="network">Network</label><select id="network" name="network">@foreach ($networks as $k => $label)<option value="{{ $k }}" @selected(old('network') === $k)>{{ $label }}</option>@endforeach</select></div>
                        <div><label for="phone">Mobile money number</label><input id="phone" name="phone" inputmode="tel" value="{{ old('phone', $contact->phone) }}" required></div>
                    </div>
                    <button type="submit">Send the request to my phone</button>
                @else
                    <p class="muted">Pay as you usually do; payments show here once we record them.</p>
                @endif
            </form>
        @endif
    </div>
    @if ($rebates->isNotEmpty())
        <div class="card scroll">
            <h2>Rebates given</h2>
            <table class="table">
                <thead><tr><th>Rebate</th><th>For</th><th class="num">Amount</th></tr></thead>
                <tbody>@foreach ($rebates as $r)<tr><td>{{ $r->number }}</td><td>{{ $r->period_start->format('j M') }} – {{ $r->period_end->format('j M Y') }}<br><span class="muted">{{ \Modules\RetailWholesale\Models\TradeRebate::PAYOUTS[$r->payout] ?? '' }}</span></td>
                    <td class="num">{{ \App\Support\Money::display((int) $r->total_minor, $r->currency_code) }}</td></tr>@endforeach</tbody>
            </table>
        </div>
    @endif
@endsection
