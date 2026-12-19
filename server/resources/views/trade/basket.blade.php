@extends('trade.layout')
@php
    $m = fn (int $minor) => \App\Support\Money::display($minor, $preview['currency'] ?? $currency);
@endphp
@section('title', 'Your order')
@section('heading')
    <h1>Your order</h1>
    <div class="muted">Check it, then send it. Change a quantity to 0 to take a line out.</div>
@endsection
@section('content')
    @if ($basketError)
        <div class="card"><p class="err">{{ $basketError }}</p></div>
    @elseif (! $preview || $preview['lines'] === [])
        <div class="card"><p>Nothing in your order yet.</p><a class="btn" href="{{ route('trade.catalogue', $slug) }}">Choose items</a></div>
    @else
        <div class="card scroll">
            <table class="table">
                <thead><tr><th>Item</th><th class="num">Price</th><th>Quantity</th><th class="num">Total</th></tr></thead>
                <tbody>
                @foreach ($preview['lines'] as $l)
                    <tr>
                        <td>{{ $l['name'] }} <span class="muted">{{ $l['unit'] }}</span>@if ($l['note'])<br><span class="muted">{{ $l['note'] }}</span>@endif</td>
                        <td class="num">{{ $m($l['price_minor']) }}@if ($l['list_minor'])<br><s class="muted">{{ $m((int) $l['list_minor']) }}</s>@endif</td>
                        <td><form method="post" action="{{ route('trade.put', $slug) }}" class="unit" style="margin:0">@csrf
                            <input type="hidden" name="unit_id" value="{{ $l['unit_id'] }}"><input name="qty" inputmode="decimal" value="{{ $l['qty'] }}" aria-label="Quantity of {{ $l['name'] }}">
                            <button type="submit" class="secondary">Change</button></form></td>
                        <td class="num">{{ $m($l['total_minor']) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr><td colspan="3">Before VAT</td><td class="num">{{ $m($preview['net_minor']) }}</td></tr>
                    <tr><td colspan="3">VAT and levies</td><td class="num">{{ $m($preview['tax_minor']) }}</td></tr>
                    <tr><th colspan="3">Total</th><th class="num">{{ $m($preview['total_minor']) }}</th></tr>
                </tfoot>
            </table>
        </div>
        <div class="card">
            @if ($preview['problems'])
                <p class="warn">You can still send it; we confirm it once someone has looked at this: {{ implode('; ', $preview['problems']) }}.</p>
            @endif
            <form method="post" action="{{ route('trade.place', $slug) }}">
                @csrf
                <label for="reference">Your order number (if you use one)</label>
                <input id="reference" name="reference" maxlength="80" value="{{ old('reference') }}">
                <label for="note">Note for us</label>
                <textarea id="note" name="note" rows="2" maxlength="300" placeholder="{{ $account->order_note ?? 'Delivery times, gate, who receives it' }}">{{ old('note') }}</textarea>
                <button type="submit">Send the order</button>
            </form>
        </div>
    @endif
@endsection
