@extends('trade.layout')
@section('title', 'Sign in')
@section('heading')
    <h1>Sign in</h1>
    <div class="muted">For our trade customers: order at your prices, follow your deliveries, see your statement and pay.</div>
@endsection
@section('content')
    <div class="card">
        @if ($waiting)
            <form method="post" action="{{ route('trade.code', $slug) }}">
                @csrf
                <p>We sent a six-digit code to {{ $sentTo ?? 'you' }}. It works for {{ \Modules\RetailWholesale\Domain\TradePortal::CODE_MINUTES }} minutes.</p>
                @if ($shown)<p class="warn">Practice company: messages are never sent, so here is the code: <span class="shown">{{ $shown }}</span></p>@endif
                <label for="code">Code</label>
                <input id="code" name="code" class="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" required autofocus>
                <button type="submit">Sign in</button>
            </form>
            <form method="post" action="{{ route('trade.code', $slug) }}">
                @csrf<input type="hidden" name="again" value="1">
                <button class="secondary" type="submit">Use another number or e-mail</button>
            </form>
        @else
            <form method="post" action="{{ route('trade.sign-in', $slug) }}">
                @csrf
                <label for="login">Your phone number or e-mail address</label>
                <input id="login" name="login" value="{{ old('login') }}" autocomplete="username" required autofocus placeholder="024 123 4567">
                <p class="muted">We send you a code: no password needed. Only people your sales contact added can sign in; ask them to add you.</p>
                <button type="submit">Send me a code</button>
            </form>
        @endif
    </div>
@endsection
