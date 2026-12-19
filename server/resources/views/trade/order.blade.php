@extends('trade.layout')
@php
    $m = fn (int $minor) => \App\Support\Money::display($minor, $order->currency_code);
    $q = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
@endphp
@section('title', $order->number)
@section('heading')
    <h1>Order {{ $order->number }}</h1>
    <div class="muted">{{ $order->confirmed_at?->format('j M Y H:i') }} · {{ $order->status === 'on_hold' ? 'Waiting for us to confirm' : (\App\Models\CustomerOrder::STATUSES[$order->status] ?? $order->status) }}
        @if ($order->customer_ref) · your number {{ $order->customer_ref }}@endif</div>
@endsection
@section('content')
    <div class="card scroll">
        <table class="table">
            <thead><tr><th>Item</th><th class="num">Ordered</th><th class="num">Delivered</th><th class="num">Total</th></tr></thead>
            <tbody>
            @foreach ($order->lines->sortBy('line_no') as $l)
                <tr><td>{{ $l->name }} <span class="muted">{{ $l->uom_code }}</span></td><td class="num">{{ $q($l->qty) }}</td>
                    <td class="num">{{ $q($l->delivered_qty) }}@if ((float) ($l->closed_qty ?? 0) > 0)<br><span class="muted">{{ $q($l->closed_qty) }} not coming</span>@endif</td>
                    <td class="num">{{ $m((int) $l->total_minor) }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr><th colspan="3">Total</th><th class="num">{{ $m((int) $order->total_minor) }}</th></tr></tfoot>
        </table>
    </div>
    <div class="card">
        <h2>Deliveries</h2>
        @forelse ($deliveries as $d)
            <p style="margin:.3rem 0"><a href="{{ route('trade.delivery', [$slug, $d->id]) }}" target="_blank" rel="noopener">{{ $d->number }}</a>
                <span class="muted">· {{ $d->delivered_at->format('j M Y H:i') }} · {{ $d->lines->count() }} {{ \Illuminate\Support\Str::plural('line', $d->lines->count()) }}@if ($d->delivered_to) · received by {{ $d->delivered_to }}@endif</span></p>
        @empty
            <p class="muted">Nothing delivered yet.</p>
        @endforelse
        <h2 style="margin-top:12px">Invoices</h2>
        @forelse ($invoices as $i)
            <p style="margin:.3rem 0"><a href="{{ route('trade.invoice', [$slug, $i->id]) }}" target="_blank" rel="noopener">{{ $i->number }}</a>
                <span class="muted">· {{ $i->issued_on->format('j M Y') }} · {{ \App\Support\Money::display((int) $i->total_minor, $i->currency_code) }} · due {{ $i->due_on->format('j M Y') }}</span></p>
        @empty
            <p class="muted">The invoice comes with the delivery.</p>
        @endforelse
        <div class="row" style="margin-top:4px">
            <a class="btn secondary" href="{{ route('trade.order-print', [$slug, $order->id]) }}" target="_blank" rel="noopener">Print the order</a>
            <form method="post" action="{{ route('trade.again', [$slug, $order->id]) }}">@csrf<button type="submit">Order the same again</button></form>
        </div>
    </div>
@endsection
