@extends('trade.layout')
@section('title', 'Orders')
@section('heading')
    <h1>Orders &amp; deliveries</h1>
    <div class="muted">Your last 50 orders, however you placed them.</div>
@endsection
@section('content')
    <div class="card scroll">
        @if ($orders->isEmpty())
            <p class="muted">No orders yet.</p>
        @else
            <table class="table">
                <thead><tr><th>Order</th><th>Date</th><th>Status</th><th class="num">Total</th></tr></thead>
                <tbody>
                @foreach ($orders as $o)
                    <tr>
                        <td><a href="{{ route('trade.order', [$slug, $o->id]) }}">{{ $o->number }}</a>@if ($o->customer_ref)<br><span class="muted">{{ $o->customer_ref }}</span>@endif</td>
                        <td>{{ $o->confirmed_at?->format('j M Y') }}</td>
                        <td>{{ $o->status === 'on_hold' ? 'Waiting for us to confirm' : (\App\Models\CustomerOrder::STATUSES[$o->status] ?? $o->status) }}</td>
                        <td class="num">{{ \App\Support\Money::display((int) $o->total_minor, $o->currency_code) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
