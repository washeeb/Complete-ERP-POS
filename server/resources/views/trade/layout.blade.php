<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title') · {{ $company['name'] ?? '' }}</title>
    <style>
        :root { color-scheme: light dark; --bg: #f6f6f4; --card: #fff; --text: #1d1d1b; --muted: #6b6b66; --line: #e2e2dd; --accent: #031E4C; --ok: #166534; --err: #b91c1c; --warn: #92400e; }
        @media (prefers-color-scheme: dark) { :root { --bg: #111; --card: #1c1c1c; --text: #f2f2f0; --muted: #a3a39e; --line: #333; --accent: #8fb3ff; --ok: #4ade80; --err: #f87171; --warn: #fbbf24; } }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.45 system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { max-width: 56rem; margin: 0 auto; padding: 16px; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 16px; margin-bottom: 12px; }
        h1 { font-size: 1.25rem; margin: 0 0 4px; } h2 { font-size: 1.05rem; margin: 0 0 8px; }
        .muted { color: var(--muted); font-size: .9rem; }
        label { display: block; margin: .6rem 0 .2rem; font-weight: 600; }
        input, textarea, select { width: 100%; padding: .6rem; border: 1px solid var(--line); border-radius: 8px; background: transparent; color: inherit; font: inherit; }
        select option { color: #1d1d1b; }
        button, .btn { display: inline-block; margin-top: 1rem; padding: .7rem 1.1rem; border: 0; border-radius: 8px; background: var(--accent); color: #fff; font: 600 1rem system-ui; text-decoration: none; cursor: pointer; }
        .secondary { background: transparent !important; color: var(--accent) !important; border: 1px solid var(--line) !important; }
        @media (prefers-color-scheme: dark) { button, .btn { color: #111; } }
        .ok { color: var(--ok); font-weight: 600; } .err { color: var(--err); font-weight: 600; } .warn { color: var(--warn); }
        .table { width: 100%; border-collapse: collapse; font-size: .92rem; }
        .table th, .table td { text-align: left; padding: 6px 4px; border-top: 1px solid var(--line); vertical-align: top; }
        .table th { border-top: 0; color: var(--muted); font-weight: 600; font-size: .82rem; }
        .table tfoot th { color: inherit; font-size: inherit; font-weight: 700; border-top: 1px solid var(--line); }
        .num { text-align: right !important; white-space: nowrap; }
        .scroll { overflow-x: auto; }
        .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: .8rem; border: 1px solid var(--line); }
        nav { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-top: 10px; align-items: center; }
        nav a { color: var(--accent); text-decoration: none; font-weight: 600; padding: 4px 0; }
        nav a[aria-current="page"] { text-decoration: underline; text-underline-offset: 4px; }
        nav form { margin: 0 0 0 auto; } nav form button { margin: 0; padding: .35rem .8rem; font-size: .9rem; }
        .row { display: flex; gap: 8px; align-items: flex-end; flex-wrap: wrap; }
        .row > * { flex: 1 1 10rem; } .row > button, .row > .btn { flex: 0 0 auto; }
        .item { border-top: 1px solid var(--line); padding: 10px 0; } .item:first-of-type { border-top: 0; }
        .unit { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 6px; }
        .unit .what { flex: 1 1 12rem; }
        .unit input { width: 6rem; flex: 0 0 6rem; } .unit button { margin: 0; padding: .5rem .9rem; }
        .item .unit { scroll-margin-top: 40vh; }
        @media (max-width: 480px) { .unit .what { flex-basis: 100%; } .item .unit input { flex: 1 1 6rem; } }
        .pager { display: flex; gap: 12px; justify-content: space-between; align-items: center; }
        footer { text-align: center; color: var(--muted); font-size: .8rem; padding: 12px 0 24px; }
        .code { font-size: 1.6rem; letter-spacing: .3rem; text-align: center; }
        .shown { font: 700 1.4rem/1 ui-monospace, monospace; letter-spacing: .2rem; }
    </style>
    @stack('head')
</head>
<body>
<main>
    <div class="card">
        <div class="muted">{{ $company['name'] ?? '' }} · Trade portal</div>
        @yield('heading')
        @if ($contact)
            <nav aria-label="Trade portal">
                <a href="{{ route('trade.catalogue', $slug) }}" @if (request()->routeIs('trade.catalogue')) aria-current="page" @endif>Order</a>
                <a href="{{ route('trade.basket', $slug) }}" @if (request()->routeIs('trade.basket')) aria-current="page" @endif>Your order @if ($basketCount)<span class="badge">{{ $basketCount }}</span>@endif</a>
                <a href="{{ route('trade.orders', $slug) }}" @if (request()->routeIs('trade.orders', 'trade.order')) aria-current="page" @endif>Orders &amp; deliveries</a>
                <a href="{{ route('trade.account', $slug) }}" @if (request()->routeIs('trade.account', 'trade.payment')) aria-current="page" @endif>Statement &amp; payments</a>
                <form method="post" action="{{ route('trade.sign-out', $slug) }}">@csrf<button class="secondary" type="submit">Sign out</button></form>
            </nav>
        @endif
    </div>
    @if (! empty($error))<div class="card"><p class="err" role="alert">{{ $error }}</p></div>@endif
    @if ($errors->any())<div class="card" role="alert">@foreach ($errors->all() as $e)<p class="err">{{ $e }}</p>@endforeach</div>@endif
    @if (! empty($done))<div class="card"><p class="ok" role="status">{{ $done }}</p></div>@endif
    @yield('content')
    <footer>@if ($by = \App\Domain\Branding\Branding::poweredBy()){{ $by }}@endif</footer>
</main>
</body>
</html>
