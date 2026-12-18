<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @if (in_array($t['status'], ['waiting', 'planned', 'out'], true))<meta http-equiv="refresh" content="45">@endif
    <title>Delivery {{ $t['number'] }} · {{ $company }}</title>
    <link rel="icon" href="{{ $brand['icon_url'] }}">
    <meta name="theme-color" content="{{ $brand['color'] }}">
    <style>
        :root { --bg:#F8FAFC; --card:#fff; --ink:#0F172A; --muted:#475569; --line:#E2E8F0; --on:#1E293B; --on-ink:#fff; color-scheme:light; }
        @media (prefers-color-scheme: dark) { :root { --bg:#0F172A; --card:#1E293B; --ink:#F1F5F9; --muted:#94A3B8; --line:#334155; --on:#F1F5F9; --on-ink:#0F172A; color-scheme:dark; } }
        * { box-sizing:border-box; }
        body { margin:0; font:17px/1.5 system-ui, sans-serif; background:var(--bg); color:var(--ink); }
        main { max-width:520px; margin:0 auto; padding:20px 16px 40px; display:grid; gap:16px; }
        .brand { height:44px; max-width:220px; object-fit:contain; background:#fff; border-radius:8px; padding:4px 8px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:14px; padding:20px; display:grid; gap:10px; }
        h1 { font-size:1.6rem; line-height:1.2; margin:0; } p { margin:0; } .muted { color:var(--muted); }
        ol { list-style:none; margin:6px 0 0; padding:0; display:grid; grid-template-columns:repeat(3, 1fr); gap:6px; font-size:.85rem; color:var(--muted); }
        ol li { border-top:4px solid var(--line); padding-top:6px; } ol li.on { border-color:var(--on); color:var(--ink); font-weight:600; }
        .row { display:flex; justify-content:space-between; gap:12px; } .row strong { text-align:right; }
        a.btn { display:block; text-align:center; padding:12px; border-radius:10px; text-decoration:none; background:var(--on); color:var(--on-ink); font-weight:600; }
        a.plain { color:var(--ink); }
    </style>
</head>
<body>
<main>
    @if (\App\Domain\Demo\DemoMode::on())<p class="card" role="status">{{ \App\Domain\Demo\DemoMode::NOTICE }}</p>@endif
    @if ($brand['has_logo'])<img class="brand" src="{{ $brand['logo_url'] }}" alt="{{ $company }}">@else<strong>{{ $company }}</strong>@endif
    @php($step = ['waiting' => 1, 'planned' => 1, 'out' => 2, 'delivered' => 3][$t['status']] ?? 0)
    <section class="card">
        <p class="muted">Delivery {{ $t['number'] }}</p>
        <h1>{{ $t['headline'] }}</h1>
        @if ($step)
            <ol aria-label="Progress"><li class="on">Getting ready</li><li @class(['on' => $step >= 2])>On the way</li><li @class(['on' => $step >= 3])>Delivered</li></ol>
        @endif
        @if ($t['before'])<p>{{ \App\Support\Words::count($t['before'], 'stop') }} before yours.</p>@endif
        @if ($t['when'])<p class="row"><span class="muted">Expected</span><strong>{{ $t['when'] }}</strong></p>@endif
        @if ($t['done'])<p class="row"><span class="muted">Delivered</span><strong>{{ $t['done'] }}</strong></p>@endif
        @if ($t['rider'])<p class="row"><span class="muted">Your rider</span><strong>{{ $t['rider'] }}</strong></p>@endif
        @if ($t['to_pay'])<p class="row"><span class="muted">To pay at the door</span><strong>{{ $t['to_pay'] }}</strong></p>@endif
        @if ($t['reason'])<p>{{ $t['reason'] }}. {{ $t['branch'] }} will contact you about another time.</p>@endif
        @if ($t['map'])<a class="btn" href="{{ $t['map'] }}" target="_blank" rel="noopener noreferrer">See where your rider is</a><p class="muted">Last seen at {{ $t['seen'] }}.</p>@endif
    </section>
    @if ($t['needs_code'])<p class="card">Give your rider the 4-number code we sent you only when you have your goods.</p>@endif
    @if ($t['phone'])<p class="muted">Questions? Call {{ $t['branch'] }}: <a class="plain" href="tel:{{ preg_replace('/[^+\d]/', '', $t['phone']) }}">{{ $t['phone'] }}</a></p>@endif
</main>
</body>
</html>
