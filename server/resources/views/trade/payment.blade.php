@extends('trade.layout')
@php $waiting = in_array($charge->status, ['pending', 'otp'], true); @endphp
@push('head')@if ($waiting)<meta http-equiv="refresh" content="5">@endif @endpush
@section('title', 'Payment')
@section('heading')
    <h1>Mobile money payment</h1>
    <div class="muted">{{ \App\Support\Money::display((int) $charge->amount_minor, $charge->currency_code) }} from {{ $charge->phone }}</div>
@endsection
@section('content')
    <div class="card" role="status">
        @if ($charge->status === 'success')
            <p class="ok">Paid. Thank you.@if ($number) It is on your account as {{ $number }}.@endif</p>
        @elseif ($waiting)
            <p>Approve the request on your phone with your mobile money PIN. This page checks every few seconds.</p>
        @else
            <p class="err">{{ $status }}.@if ($charge->message) {{ $charge->message }}@endif</p>
        @endif
        <a class="btn secondary" href="{{ route('trade.account', $slug) }}">Back to your statement</a>
    </div>
@endsection
