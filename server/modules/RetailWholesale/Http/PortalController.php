<?php

namespace Modules\RetailWholesale\Http;

use App\Domain\Customers\CustomerLedger;
use App\Domain\Support\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PrintController;
use App\Models\Customer;
use App\Models\MomoCharge;
use App\Models\SalePayment;
use App\Models\Tenant;
use App\Support\Money;
use App\Support\TenantContext;
use App\Support\Ui\Fields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\RetailWholesale\Domain\TradePortal;
use Modules\RetailWholesale\Domain\TradeTerms;
use Modules\RetailWholesale\Models\TradeDeal;
use Modules\RetailWholesale\Models\TradePortalContact;
use Symfony\Component\HttpFoundation\Response;

/**
 * The trade portal's pages (App\…\TradePortal). Server-made pages that work on any phone without an app; every page
 * checks the person is still allowed, and shows only their own customer's records.
 */
class PortalController extends Controller
{
    public function __construct(private readonly TradePortal $portal) {}

    public function home(Request $request, string $slug): View|RedirectResponse
    {
        $tenant = $this->tenant($slug);
        if ($this->portal->current($tenant->id)) {
            return redirect()->route('trade.catalogue', $slug);
        }

        session()->keep(['trade_sent_to', 'trade_shown']); // still there after a wrong code

        return view('trade.sign-in', $this->page($tenant, null) + ['waiting' => $this->portal->waitingForCode($tenant->id), 'sentTo' => session('trade_sent_to'),
            'shown' => session('trade_shown')]);
    }

    public function signIn(Request $request, string $slug): RedirectResponse
    {
        $tenant = $this->tenant($slug);
        $login = trim((string) $request->validate(['login' => ['required', 'string', 'max:160']], ['login.required' => 'Enter your phone number or e-mail address.'])['login']);
        $contact = $this->portal->contactFor($tenant->id, $login);
        // The same answer whether or not the number is known, so the page cannot be used to find out who buys here.
        $sent = $contact ? $this->portal->sendCode($contact, $login) : $this->portal->pretendCode($tenant->id, $login);
        if ($sent === null) {
            return back()->with('trade_error', 'Too many codes were sent. Wait 10 minutes and try again.');
        }

        return redirect()->route('trade.home', $slug)->with(['trade_sent_to' => $sent['to'], 'trade_shown' => $sent['shown']]);
    }

    public function code(Request $request, string $slug): RedirectResponse
    {
        $tenant = $this->tenant($slug);
        if ($request->boolean('again')) {
            $this->portal->signOut($tenant->id);

            return redirect()->route('trade.home', $slug);
        }
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => 'Enter the six-digit code.'])['code'];
        if (! $this->portal->verify($tenant->id, $code)) {
            session()->keep(['trade_sent_to', 'trade_shown']);

            return redirect()->route('trade.home', $slug)->with('trade_error', $this->portal->waitingForCode($tenant->id)
                ? 'That code is not right. Check it and try again.' : 'That code has run out or was tried too often. Ask for a new one.');
        }

        // Its own note of where they were going: the back office in the same browser keeps one too (url.intended).
        return redirect()->to((string) session()->pull("trade_portal_to.{$tenant->id}", route('trade.catalogue', $slug)));
    }

    public function signOut(string $slug): RedirectResponse
    {
        $this->portal->signOut($this->tenant($slug)->id);

        return redirect()->route('trade.home', $slug)->with('trade_done', 'You are signed out.');
    }

    public function catalogue(Request $request, string $slug): View|RedirectResponse
    {
        [$tenant, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $category = $request->query('category');
        $category = is_string($category) && preg_match('/^[0-9a-f-]{36}$/', $category) ? $category : null;

        return view('trade.catalogue', $this->page($tenant, $c) + ['list' => $this->portal->catalogue($c, $q, $category, (int) $request->query('page', 1)),
            'q' => $q, 'category' => $category, 'categories' => $this->portal->categories($c),
            'cart' => $this->portal->cart($tenant->id), 'deals' => $this->deals($c)]);
    }

    public function put(Request $request, string $slug): RedirectResponse
    {
        [, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        $data = $request->validate(['unit_id' => ['required', 'uuid'], 'qty' => ['nullable', 'string', 'max:12', 'regex:/^\d+(\.\d{1,3})?$/']],
            ['qty.regex' => 'Enter a quantity such as 5 or 2.5.']);
        try {
            $this->portal->putInCart($c, $data['unit_id'], (string) ($data['qty'] ?? '0'));
        } catch (DomainException $e) {
            return back()->with('trade_error', $e->getMessage());
        }

        // Back to the same item, not to the top of a long list.
        return back()->withFragment('u-'.$data['unit_id'])->with('trade_done', (float) ($data['qty'] ?? 0) > 0 ? 'In your order.' : 'Taken out of your order.');
    }

    public function basket(string $slug): View|RedirectResponse
    {
        [$tenant, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        try {
            $preview = $this->portal->preview($c);
            $error = null;
        } catch (DomainException $e) {
            $preview = null;
            $error = $e->getMessage();
        }

        return view('trade.basket', $this->page($tenant, $c) + ['preview' => $preview, 'basketError' => $error, 'account' => $this->portal->account($c)]);
    }

    public function place(Request $request, string $slug): RedirectResponse
    {
        [, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:80'], 'note' => ['nullable', 'string', 'max:300']]);
        try {
            $order = $this->portal->place($c, $data['reference'] ?? null, $data['note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('trade_error', $e->getMessage());
        }

        return redirect()->route('trade.order', [$slug, $order->id])->with('trade_done', $order->status === 'on_hold'
            ? "Thank you. We have your order {$order->number}; it waits for us to confirm it: {$order->hold_reason}" : "Thank you. Your order {$order->number} is confirmed.");
    }

    public function orders(string $slug): View|RedirectResponse
    {
        [$tenant, $c] = $this->signedIn($slug);

        return $c ? view('trade.orders', $this->page($tenant, $c) + ['orders' => $this->portal->orders($c)]) : $this->toSignIn($slug);
    }

    public function order(string $slug, string $id): View|RedirectResponse
    {
        [$tenant, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        $order = $this->portal->order($c, $id) ?? abort(404);

        return view('trade.order', $this->page($tenant, $c) + ['order' => $order] + $this->portal->documents($order));
    }

    public function again(string $slug, string $id): RedirectResponse
    {
        [, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        try {
            $n = $this->portal->repeat($c, $id);
        } catch (DomainException $e) {
            return back()->with('trade_error', $e->getMessage());
        }

        return redirect()->route('trade.basket', $slug)->with('trade_done', $n > 0 ? "{$n} items are in your order again. Change the quantities if you need to, then send it."
            : 'None of those items are on sale now.');
    }

    public function orderPrint(string $slug, string $id): View|RedirectResponse
    {
        [$tenant, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        $order = $this->portal->order($c, $id) ?? abort(404);

        return view('print.order', ['doc' => $order, 'company' => PrintController::companyOf($tenant->id, $order->branch_id), 'customer' => $c->customer]);
    }

    public function invoice(string $slug, string $id): View|RedirectResponse
    {
        [$tenant, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        $invoice = $this->portal->invoice($c, $id) ?? abort(404);

        return view('print.invoice', ['doc' => $invoice, 'company' => PrintController::companyOf($tenant->id, $invoice->branch_id), 'customer' => $c->customer,
            'open' => (int) (collect(app(CustomerLedger::class)->openItems($c->customer_id))->firstWhere('doc_id', $invoice->id)?->open_minor ?? 0)]);
    }

    public function delivery(string $slug, string $id): View|RedirectResponse
    {
        [$tenant, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        $d = $this->portal->delivery($c, $id) ?? abort(404);
        $order = DB::table('customer_orders')->where('id', $d->customer_order_id)->value('number');

        return view('print.stock-document', ['company' => PrintController::companyOf($tenant->id, $d->branch_id), 'title' => 'Delivery note', 'number' => $d->number,
            'date' => $d->delivered_at->format('j M Y H:i'), 'status' => null,
            'boxes' => [['Customer', array_filter([$c->customer->name, $d->delivered_to ? "Received by {$d->delivered_to}" : null])], ['Order', array_filter([$order, $d->vehicle])]],
            'columns' => [['#', false], ['Item', false], ['Quantity', true]],
            'rows' => $d->lines->sortBy('line_no')->map(fn ($l) => [$l->line_no, e($l->name).'<br><span class="small muted">'.e($l->sku).'</span>', e(Fields::qty((string) $l->qty, $l->uom_code))])->values()->all(),
            'note' => $d->note, 'signatures' => [['Delivered by', $d->delivered_by_name], ['Received by', (string) $d->delivered_to]]]);
    }

    public function account(string $slug): View|RedirectResponse
    {
        [$tenant, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }

        return view('trade.account', $this->page($tenant, $c) + $this->portal->statement($c) + ['canPay' => TradePortal::paymentsOn($tenant->id),
            'networks' => SalePayment::MOMO_PROVIDERS]);
    }

    public function pay(Request $request, string $slug): RedirectResponse
    {
        [$tenant, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        $data = $request->validate(['amount' => ['required', 'string', 'max:16', 'regex:/^\d+(\.\d{1,2})?$/'], 'network' => ['required', 'string', 'max:12'],
            'phone' => ['required', 'string', 'max:20'], 'invoices' => ['nullable', 'array', 'max:50'], 'invoices.*' => ['uuid']],
            ['amount.regex' => 'Enter the amount, such as 1500 or 1500.50.']);
        try {
            $charge = $this->portal->pay($c, $data['network'], $data['phone'], Money::toMinor($data['amount'], $tenant->currency_code), $data['invoices'] ?? []);
        } catch (DomainException $e) {
            return back()->withInput()->with('trade_error', $e->getMessage());
        }

        return redirect()->route('trade.payment', [$slug, $charge->id]);
    }

    public function payment(string $slug, string $id): View|RedirectResponse|Response
    {
        [$tenant, $c] = $this->signedIn($slug);
        if (! $c) {
            return $this->toSignIn($slug);
        }
        $charge = $this->portal->payment($c, $id);

        return view('trade.payment', $this->page($tenant, $c) + ['charge' => $charge, 'status' => MomoCharge::STATUSES[$charge->status] ?? $charge->status,
            'number' => $charge->payment?->number]);
    }

    // ------------------------------------------------------------------------------------------------

    private function tenant(string $slug): Tenant
    {
        $tenant = $this->portal->tenant($slug) ?? abort(404);
        app(TenantContext::class)->set($tenant->id);

        return $tenant;
    }

    /** @return array{0: Tenant, 1: ?TradePortalContact} */
    private function signedIn(string $slug): array
    {
        $tenant = $this->tenant($slug);

        return [$tenant, $this->portal->current($tenant->id)];
    }

    private function toSignIn(string $slug): RedirectResponse
    {
        if (request()->isMethod('GET')) { // a form that was being sent cannot be opened again
            session()->put('trade_portal_to.'.app(TenantContext::class)->id(), request()->fullUrl());
        }

        return redirect()->route('trade.home', $slug)->with('trade_error', 'Sign in to carry on.');
    }

    private function page(Tenant $tenant, ?TradePortalContact $c): array
    {
        $customer = $c ? Customer::withoutGlobalScopes()->find($c->customer_id) : null;

        return ['tenant' => $tenant, 'slug' => $tenant->slug, 'contact' => $c, 'customer' => $customer,
            'company' => PrintController::companyOf($tenant->id, $customer?->home_branch_id), 'currency' => $tenant->currency_code,
            'basketCount' => $c ? count($this->portal->cart($tenant->id)) : 0,
            'error' => session('trade_error'), 'done' => session('trade_done')];
    }

    /** @return list<string> the mixed deals their order can reach, in words */
    private function deals(TradePortalContact $c): array
    {
        $tier = $this->portal->account($c)->activeTier();
        $out = [];
        foreach (TradeDeal::whereNull('archived_at')->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->orderBy('name')->get() as $deal) {
            $tiers = (array) ($deal->tier_ids ?? []);
            if ($tiers !== [] && ! in_array($tier?->id, $tiers, true)) {
                continue;
            }
            $steps = collect((array) $deal->steps)->sortBy('from')->map(fn ($s) => TradeTerms::percent((int) $s['bp']).' off from '.$s['from'])->implode(', ');
            $out[] = "{$deal->name}: {$steps} ".($deal->count_in === 'pack' ? 'packs' : 'pieces').' together'.($deal->ends_on ? ', until '.$deal->ends_on->format('j M') : '').'.';
        }

        return $out;
    }
}
