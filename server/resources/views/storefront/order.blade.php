@extends('storefront.layout', ['title' => 'Order '.$order->number.' · '.$shop->name])
@section('content')
    <h2>Thank you — order {{ $order->number }}</h2>
    <p>Status: <strong>{{ ['pending' => 'Waiting for your prescription to be checked', 'confirmed' => 'Received', 'ready' => $order->fulfilment === 'delivery' ? 'Packed' : 'Ready for pickup', 'fulfilled' => $order->fulfilment === 'delivery' ? 'Delivered' : 'Collected', 'cancelled' => 'Cancelled'][$order->status] ?? ucfirst($order->status) }}</strong></p>
    @if ($order->status === 'pending')
        <p class="notice">Your items are held for you. A pharmacist checks your prescription first; come back to this page to see when your order is accepted.</p>
    @elseif ($order->status === 'cancelled' && $order->cancel_reason)
        <p class="notice error">{{ $order->cancel_reason }}</p>
    @endif
    @if ($order->fulfilment === 'delivery')
        @php($to = (array) $order->delivery_address)
        <p class="muted">We deliver to {{ $to['address'] ?? '' }}{{ isset($to['zone']) ? ', '.$to['zone'] : '' }}@isset($to['slot_start']), {{ \Illuminate\Support\Carbon::parse($to['slot_start'])->format('l j M, H:i') }} to {{ \Illuminate\Support\Carbon::parse($to['slot_end'])->format('H:i') }}@endisset. We let you know when it leaves.</p>
    @else
        <p class="muted">Pickup at {{ $order->branch->name }}. {{ $text['pickup_note'] }}</p>
    @endif
    <table>
        <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Total</th></tr></thead>
        <tbody>
        @foreach ($order->lines as $l)
            <tr><td>{{ $l->name }}</td><td class="num">{{ rtrim(rtrim($l->qty, '0'), '.') }}</td><td class="num">{{ \App\Support\Money::display($l->line_total_minor, $order->currency_code) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><th colspan="2">Total{{ $order->payment_status === 'paid' ? ' (paid)' : ($order->fulfilment === 'delivery' ? ' (pay at the door)' : ' (pay at pickup)') }}</th><th class="num">{{ \App\Support\Money::display($order->total_minor, $order->currency_code) }}</th></tr></tfoot>
    </table>
@endsection
