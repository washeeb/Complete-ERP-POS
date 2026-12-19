@extends('trade.layout')
@php
    $m = fn (int $minor) => \App\Support\Money::display($minor, $list['currency'] ?? $currency);
@endphp
@section('title', 'Order')
@section('heading')
    <h1>{{ $customer->name }}</h1>
    <div class="muted">Hello {{ $contact->name }}. Prices are yours{{ ! empty($list['includes_tax']) ? ', with VAT' : ', before VAT' }}; mixed deals come off when your order reaches them.</div>
@endsection
@section('content')
    @if ($deals)
        <div class="card"><h2>Deals now</h2>@foreach ($deals as $d)<p class="muted" style="margin:.2rem 0">{{ $d }}</p>@endforeach</div>
    @endif
    <div class="card">
        <form method="get" action="{{ route('trade.catalogue', $slug) }}" class="row" role="search">
            <div><label for="q">Find</label><input id="q" name="q" value="{{ $q }}" placeholder="Name, code or barcode"></div>
            <div><label for="category">Group</label>
                <select id="category" name="category"><option value="">All</option>@foreach ($categories as $cat)<option value="{{ $cat->id }}" @selected($category === $cat->id)>{{ $cat->name }}</option>@endforeach</select></div>
            <button type="submit">Show</button>
        </form>
    </div>
    <div class="card">
        @forelse ($list['rows'] as $p)
            <div class="item">
                <strong>{{ $p['name'] }}</strong> <span class="muted">{{ $p['sku'] }}@if ($p['category']) · {{ $p['category'] }}@endif</span>
                @foreach ($p['units'] as $u)
                    <form method="post" action="{{ route('trade.put', $slug) }}" class="unit" id="u-{{ $u['unit_id'] }}">
                        @csrf<input type="hidden" name="unit_id" value="{{ $u['unit_id'] }}">
                        <span class="what">{{ $u['unit'] }}: <strong>{{ $m($u['price_minor']) }}</strong>
                            @if ($u['list_minor'])<s class="muted">{{ $m($u['list_minor']) }}</s> <span class="muted">{{ $u['note'] }}</span>@endif
                            <br><span class="muted">@if ($u['in_stock'] === null) Available @elseif ($u['in_stock'] > 0) {{ number_format($u['in_stock']) }} in stock @else <span class="warn">Out of stock: you can still order; we deliver when it arrives</span> @endif</span>
                            @if (isset($cart[$u['unit_id']]))<br><span class="ok">In your order</span>@endif</span>
                        <input name="qty" inputmode="decimal" aria-label="How many {{ $u['code'] }} of {{ $p['name'] }}" value="{{ isset($cart[$u['unit_id']]) ? rtrim(rtrim($cart[$u['unit_id']], '0'), '.') : '' }}" placeholder="0">
                        <button type="submit">{{ isset($cart[$u['unit_id']]) ? 'Change' : 'Add' }}</button>
                    </form>
                @endforeach
            </div>
        @empty
            <p class="muted">Nothing found. Try another word, or call us.</p>
        @endforelse
        @if ($list['pages'] > 1)
            <div class="pager">
                @if ($list['page'] > 1)<a class="btn secondary" href="{{ route('trade.catalogue', [$slug, 'q' => $q, 'category' => $category, 'page' => $list['page'] - 1]) }}">Back</a>@else<span></span>@endif
                <span class="muted">Page {{ $list['page'] }} of {{ $list['pages'] }}</span>
                @if ($list['page'] < $list['pages'])<a class="btn secondary" href="{{ route('trade.catalogue', [$slug, 'q' => $q, 'category' => $category, 'page' => $list['page'] + 1]) }}">More</a>@else<span></span>@endif
            </div>
        @endif
    </div>
    @if ($basketCount)
        <div class="card"><a class="btn" style="margin-top:0" href="{{ route('trade.basket', $slug) }}">See your order ({{ $basketCount }})</a></div>
    @endif
@endsection
