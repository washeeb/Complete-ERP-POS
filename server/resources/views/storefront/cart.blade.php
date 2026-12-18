@extends('storefront.layout', ['title' => 'Your order · '.$shop->name])
@section('content')
    <h2>Your order</h2>
    @if ($lines === [])
        <p class="muted">Nothing here yet. <a href="{{ route('shop.index', $shop->settings['slug']) }}">Browse products</a></p>
    @else
        <form method="post" action="{{ route('shop.update', $shop->settings['slug']) }}">
            @csrf
            <table>
                <thead><tr><th>Item</th><th class="num">Price</th><th class="num">Qty</th><th class="num">Total</th></tr></thead>
                <tbody>
                @foreach ($lines as $l)
                    <tr>
                        <td>{{ $l['name'] }} @if ($l['short'])<br><small class="notice error">Only {{ max(0, $l['available']) }} available</small>@endif</td>
                        <td class="num">{{ \App\Support\Money::display($l['price_minor'], $shop->priceList->currency_code) }}</td>
                        <td class="num"><input type="number" name="qty[{{ $l['id'] }}]" value="{{ $l['qty'] }}" min="0" max="99" style="width:5em" aria-label="Quantity of {{ $l['name'] }}"></td>
                        <td class="num">{{ \App\Support\Money::display($l['total_minor'], $shop->priceList->currency_code) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><th colspan="3">{{ $delivery ? 'Goods' : 'Total (pay at pickup)' }}</th><th class="num">{{ \App\Support\Money::display($total, $shop->priceList->currency_code) }}</th></tr></tfoot>
            </table>
            <p><button type="submit">Update quantities</button></p>
        </form>

        <h3>Your details</h3>
        <form method="post" action="{{ route('shop.checkout', $shop->settings['slug']) }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <label for="name">Name</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name">
            <label for="phone">Phone</label><input id="phone" name="phone" value="{{ old('phone') }}" required autocomplete="tel" inputmode="tel">
            <label for="email">Email (optional)</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email">
            @if ($delivery)
                <fieldset class="how">
                    <legend>How would you like it?</legend>
                    <label class="pick"><input type="radio" name="how" value="pickup" @checked(old('how', 'pickup') === 'pickup')> Collect at {{ $shop->branch->name }} (free)</label>
                    <label class="pick"><input type="radio" name="how" value="delivery" @checked(old('how') === 'delivery')> Deliver to me</label>
                    <div class="deliver">
                        <label for="zone">Area</label>
                        <select id="zone" name="zone">
                            <option value="">Choose your area</option>
                            @foreach ($delivery['zones'] as $z)
                                @php($free = $z['fee_minor'] === 0 || ($z['free_over_minor'] !== null && $total >= $z['free_over_minor']))
                                <option value="{{ $z['id'] }}" data-pay="{{ \App\Support\Money::display($total + ($free ? 0 : $z['fee_minor']), $shop->priceList->currency_code) }}" @selected(old('zone') === $z['id'])>{{ $z['name'] }}: {{ $free ? 'free' : \App\Support\Money::display($z['fee_minor'], $shop->priceList->currency_code) }}{{ ! $free && $z['free_over_minor'] ? ', free from '.\App\Support\Money::display($z['free_over_minor'], $shop->priceList->currency_code) : '' }}{{ $z['places'] ? " ({$z['places']})" : '' }}</option>
                            @endforeach
                        </select>
                        <label for="address">Address</label><input id="address" name="address" value="{{ old('address') }}" maxlength="200" autocomplete="street-address" placeholder="House number, street">
                        <label for="landmark">Near (optional)</label><input id="landmark" name="landmark" value="{{ old('landmark') }}" maxlength="200" placeholder="Opposite the Total station">
                        @if ($delivery['slots'])
                            <label for="slot">When</label>
                            <select id="slot" name="slot"><option value="">Choose a time</option>@foreach ($delivery['slots'] as $x)<option value="{{ $x['value'] }}" @selected(old('slot') === $x['value'])>{{ $x['label'] }}</option>@endforeach</select>
                        @endif
                        <p class="to-pay" role="status" hidden>To pay at your door: <strong></strong></p>
                        <p class="muted">You pay the goods and the delivery at your door, by cash or mobile money.</p>
                    </div>
                </fieldset>
                <script>
                    (() => { // the price with delivery, before the order is placed
                        const zone = document.getElementById('zone'), line = document.querySelector('.to-pay');
                        const show = () => { const pay = zone.selectedOptions[0]?.dataset.pay; line.hidden = !pay; line.querySelector('strong').textContent = pay ?? ''; };
                        zone.addEventListener('change', show); show();
                    })();
                </script>
                <style>.how { border:1px solid var(--line); border-radius:8px; padding:8px 14px 14px; margin:14px 0; } .pick { display:flex; gap:8px; align-items:center; } .pick input { width:auto; } .how .deliver { display:none; } .how:has(input[value="delivery"]:checked) .deliver { display:block; } form:has(input[value="delivery"]:checked) .at-pickup { display:none; }</style>
            @endif
            <label for="note">Note (optional)</label><textarea id="note" name="note" maxlength="500">{{ old('note') }}</textarea>
            @foreach ($asks as $ask)
                <label for="files">{{ $ask['label'] }}</label>
                <input id="files" name="files[]" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" multiple required aria-describedby="files-hint">
                <p class="muted" id="files-hint">{{ $ask['hint'] }} Up to two files, 10 MB each.</p>
                @break
            @endforeach
            <div class="hp" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
            <p class="muted at-pickup">Pickup at {{ $shop->branch->name }}. {{ $text['pickup_note'] }}</p>
            <button type="submit">Place order</button>
        </form>
    @endif
@endsection
