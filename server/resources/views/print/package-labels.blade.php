{{-- Wholesale: one label per carton, pallet, bag or crate of a pick list, four to an A4 sheet. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Package labels {{ $list->number }}</title>
    <style>
        @page { size: A4; margin: 8mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; color: #000; background: #fff; }
        .sheet { display: grid; grid-template-columns: repeat(2, 1fr); gap: 6mm; padding: 6mm; }
        .label { border: 1.5px solid #000; border-radius: 3mm; padding: 5mm; min-height: 128mm; display: flex; flex-direction: column; gap: 3mm; break-inside: avoid; }
        .from { font-size: 9pt; color: #333; }
        .count { font-size: 22pt; font-weight: 800; line-height: 1; }
        .to { font-size: 15pt; font-weight: 700; line-height: 1.15; }
        .small { font-size: 9pt; }
        .order { font-size: 13pt; font-weight: 700; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 2mm 0; display: flex; justify-content: space-between; gap: 4mm; }
        ul { margin: 0; padding-left: 5mm; font-size: 10pt; }
        .foot { margin-top: auto; font-size: 8pt; color: #333; display: flex; justify-content: space-between; }
        .bar { padding: 10px 14px; background: #f1f5f9; font: 14px system-ui; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .bar button { padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #000; font: inherit; cursor: pointer; }
        .bar .primary { background: #2563eb; border-color: #2563eb; color: #fff; }
        @media print { .bar { display: none; } .sheet { padding: 0; } }
    </style>
</head>
<body>
<div class="bar">
    <button class="primary" onclick="window.print()">Print</button>
    <button type="button" data-zx-leave onclick="history.length > 1 ? history.back() : window.close()">Close</button><script>document.querySelectorAll('[data-zx-leave]').forEach((b) => { if (history.length > 1) b.textContent = 'Back' })</script>
    <span>{{ count($labels) }} label{{ count($labels) === 1 ? '' : 's' }} for {{ $list->number }}</span>
</div>
<div class="sheet">
    @forelse ($labels as $l)
        <div class="label">
            <div class="from">From {{ \App\Domain\Licensing\Watermark::stamp($company['trading_name'] ?: $company['name']) }}@if ($company['phone']) · {{ $company['phone'] }}@endif</div>
            <div class="count">{{ $l['kind'] }} {{ $l['no'] }} of {{ $l['of'] }}</div>
            <div>
                <div class="to">{{ $l['customer'] }}</div>
                @if ($l['address'])<div class="small">{!! nl2br(e($l['address'])) !!}</div>@endif
                @if ($l['phone'])<div class="small">{{ $l['phone'] }}</div>@endif
            </div>
            <div class="order"><span>{{ $l['order'] }}</span>@if ($l['ref'])<span>Your ref {{ $l['ref'] }}</span>@endif</div>
            <ul>@foreach ($l['contents'] as $c)<li>{{ $c }}</li>@endforeach</ul>
            <div class="foot"><span>{{ $list->number }}</span>@if ($l['weight'])<span>{{ $l['weight'] }}</span>@endif</div>
        </div>
    @empty
        <p>Nothing is packed on this pick list yet.</p>
    @endforelse
</div>
</body>
</html>
