<?php

namespace Modules\RetailWholesale\Domain;

use App\Domain\Customers\CustomerLedger;
use App\Domain\Customers\StatementSender;
use App\Domain\Inventory\StockAvailability;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Messaging\Messenger;
use App\Domain\Messaging\Notifier;
use App\Domain\Messaging\Phone;
use App\Domain\Messaging\PhonePush;
use App\Domain\Modules\ModuleService;
use App\Domain\Payments\MomoCollections;
use App\Domain\Pricing\PriceResolver;
use App\Domain\Sales\CustomerOrderService;
use App\Domain\Support\Actor;
use App\Domain\Support\AuditLog;
use App\Domain\Support\DomainException;
use App\Models\Barcode;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\MomoCharge;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Modules\ModuleParts;
use App\Notifications\BellNotice;
use App\Support\Money;
use App\Support\OfficeUrl;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradePortalContact;
use Modules\RetailWholesale\Models\TradeRebate;
use SensitiveParameter;
use Throwable;

/**
 * The trade portal (paid add-on trade_portal, owner decisions 2026-12-19). People of a trade customer, added by staff,
 * sign in with a six-digit code sent to their phone (WhatsApp, else SMS) or e-mail — no passwords. They order at their
 * own prices (price list, tier, deals) from the stock there is, follow orders and deliveries with their documents, see
 * their statement and rebate progress, and pay by mobile money through the company's own Paystack or Hubtel account;
 * the payment goes on their account by itself. An order within their minimum and credit is confirmed at once, otherwise
 * it waits for a manager. Their rep is told (bell, phone and To-do), else the branch's managers; the person gets a
 * message saying the order arrived.
 */
final class TradePortal
{
    public const ADDON = 'trade_portal';

    public const CODE_MINUTES = 10;

    public const SIGNED_IN_HOURS = 12;

    public function __construct(private readonly ModuleService $modules, private readonly PriceResolver $prices, private readonly StockAvailability $stock) {}

    public static function licensed(): bool
    {
        return app(LicenseManager::class)->hasAddon(self::ADDON);
    }

    /** The company whose portal this address is, or null when there is no portal there. */
    public function tenant(string $slug): ?Tenant
    {
        $tenant = Tenant::where('slug', $slug)->first();

        return $tenant && self::licensed() ? $tenant : null;
    }

    public static function link(Tenant $tenant): string
    {
        return route('trade.home', ['slug' => $tenant->slug]);
    }

    // ------------------------------------------------------------------------------------------------ Signing in

    /** The person for a phone number or e-mail address, when they may use the portal now. */
    public function contactFor(string $tenantId, string $login): ?TradePortalContact
    {
        $login = trim($login);
        $q = TradePortalContact::withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNull('archived_at');
        if (str_contains($login, '@')) {
            $q->whereRaw('lower(email) = ?', [mb_strtolower($login)]);
        } elseif (Phone::looksValid($login)) {
            $q->where('phone', Phone::international($login));
        } else {
            return null;
        }

        return $q->get()->first(fn (TradePortalContact $c) => $this->allowed($c));
    }

    /** Still allowed: the person, the customer and their trade account in use, and the module on where they are supplied from. */
    public function allowed(TradePortalContact $c): bool
    {
        $customer = $c->customer;
        $account = TradeAccount::withoutGlobalScopes()->where('customer_id', $c->customer_id)->whereNull('archived_at')->first();

        return ! $c->archived_at && $customer && $customer->is_active && ! $customer->archived_at && $account
            && ($w = $this->warehouse($account, $customer)) && $this->modules->isEnabled($w->branch_id, 'retail_wholesale');
    }

    /**
     * Send a sign-in code to what the person typed. The code is kept only as a hash in their session, works once for 10
     * minutes, and at most three go out in 10 minutes. A practice company or the sales demo sends nothing: it shows the
     * code instead (returned), as its messages never leave.
     *
     * @return array{to: string, shown: ?string}|null null when too many were sent
     */
    public function sendCode(TradePortalContact $c, string $login): ?array
    {
        $key = "trade-portal-code:{$c->id}";
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return null;
        }
        RateLimiter::hit($key, self::CODE_MINUTES * 60);
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        session()->put($this->codeKey($c->tenant_id), [$c->id, Hash::make($code), now()->addMinutes(self::CODE_MINUTES)->getTimestamp(), 0]);
        $company = Tenant::find($c->tenant_id)?->name ?? config('app.name');
        $byEmail = str_contains($login, '@');
        $sent = app(Messenger::class)->toCustomer($c->tenant_id, 'trade_portal_code', $byEmail ? null : $c->phone, $byEmail ? $c->email : null,
            ['code' => $code, 'company' => $company, 'minutes' => self::CODE_MINUTES], 'Trade portal sign-in', 'Trade portal');
        foreach ($sent as $m) { // the message log keeps that a code went out, never the code
            $m->forceFill(['body' => str_replace($code, '······', $m->body), 'params' => [], 'next_attempt_at' => null])->save();
        }
        DB::transaction(fn () => app(AuditLog::class)->record($this->actor($c), 'trade_portal.code_sent', $c, ['to' => [null, $byEmail ? 'e-mail' : 'phone']]));

        return ['to' => self::sentTo($login), 'shown' => Tenant::isPractice($c->tenant_id) ? $code : null];
    }

    /**
     * Somebody nobody added asks for a code: nothing is sent, and they read exactly what a customer would (where it
     * went, and the same limit on codes), so the page cannot be used to find out who buys here.
     *
     * @return array{to: string, shown: null}|null null when too many were asked for
     */
    public function pretendCode(string $tenantId, string $login): ?array
    {
        $key = "trade-portal-code:{$tenantId}:".sha1(mb_strtolower(preg_replace('/\s+/', '', $login)));
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return null;
        }
        RateLimiter::hit($key, self::CODE_MINUTES * 60);
        session()->put($this->codeKey($tenantId), [null, null, now()->addMinutes(self::CODE_MINUTES)->getTimestamp(), 0]);

        return ['to' => self::sentTo($login), 'shown' => null];
    }

    /** Where a code goes, told from what the person typed and never from what is on file. */
    private static function sentTo(string $login): string
    {
        return str_contains($login, '@') ? self::maskEmail(mb_strtolower(trim($login))) : 'your phone ending '.substr(preg_replace('/\D/', '', $login), -3);
    }

    /** The code typed: signs the person in when right. Five wrong tries end the code. */
    public function verify(string $tenantId, #[SensitiveParameter] string $code): ?TradePortalContact
    {
        [$id, $hash, $until, $tries] = session($this->codeKey($tenantId)) ?? [null, null, 0, 0];
        if (! $until || now()->getTimestamp() > $until || $tries >= 5) {
            session()->forget($this->codeKey($tenantId));

            return null;
        }
        // A number nobody here has gets the same answers as a wrong code, so the page tells nobody who buys here.
        if (! $id || ! $hash || ! Hash::check(preg_replace('/\D/', '', $code), $hash)) {
            session()->put($this->codeKey($tenantId), [$id, $hash, $until, $tries + 1]);

            return null;
        }
        session()->forget($this->codeKey($tenantId));
        $c = TradePortalContact::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($id);
        if (! $c || ! $this->allowed($c)) {
            return null;
        }
        session()->regenerate();
        session()->put($this->sessionKey($tenantId), [$c->id, now()->addHours(self::SIGNED_IN_HOURS)->getTimestamp()]);
        DB::transaction(function () use ($c) {
            $c->forceFill(['last_signed_in_at' => now()])->saveQuietly();
            app(AuditLog::class)->record($this->actor($c), 'trade_portal.signed_in', $c, []);
        });

        return $c;
    }

    public function waitingForCode(string $tenantId): bool
    {
        return (bool) session($this->codeKey($tenantId));
    }

    /** The person signed in to this company's portal, while they still may use it. */
    public function current(string $tenantId): ?TradePortalContact
    {
        [$id, $until] = session($this->sessionKey($tenantId)) ?? [null, 0];
        if (! $id || now()->getTimestamp() > $until) {
            return null;
        }
        $c = TradePortalContact::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($id);

        return $c && $this->allowed($c) ? $c : null;
    }

    public function signOut(string $tenantId): void
    {
        session()->forget([$this->sessionKey($tenantId), $this->codeKey($tenantId), $this->cartKey($tenantId)]);
    }

    // ------------------------------------------------------------------------------------------------ Ordering

    public function account(TradePortalContact $c): TradeAccount
    {
        return TradeAccount::withoutGlobalScopes()->with('tier', 'rep')->where('customer_id', $c->customer_id)->whereNull('archived_at')->firstOrFail();
    }

    /** Where their orders are supplied from: as set on their account, else their home branch's, else head office's first warehouse that sells. */
    public function warehouse(TradeAccount $account, Customer $customer): ?Warehouse
    {
        $sells = fn (?string $branchId) => $branchId ? Warehouse::withoutGlobalScopes()->where('tenant_id', $customer->tenant_id)->where('branch_id', $branchId)->sellable()->orderBy('name')->first() : null;
        $own = $account->portal_warehouse_id ? Warehouse::withoutGlobalScopes()->whereNull('archived_at')->find($account->portal_warehouse_id) : null;

        return $own ?? $sells($customer->home_branch_id)
            ?? $sells(Branch::withoutGlobalScopes()->where('tenant_id', $customer->tenant_id)->where('is_hq', true)->value('id'));
    }

    public function priceList(Customer $customer, Warehouse $warehouse): ?PriceList
    {
        $id = $customer->price_list_id ?? ModuleParts::get()->orderTerms()?->priceListId($customer, $warehouse);

        return $id ? PriceList::find($id) : PriceList::where('is_default', true)->first();
    }

    /**
     * What they can order: each product's units with their own price (their list, less their tier's discount; mixed
     * deals are worked out on the whole order) and how many there are now.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function catalogue(TradePortalContact $c, string $q = '', ?string $categoryId = null, int $page = 1): array
    {
        $customer = $c->customer;
        $warehouse = $this->warehouse($this->account($c), $customer);
        $list = $this->priceList($customer, $warehouse);
        if (! $list) {
            return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
        }
        $query = $this->sold($list, $warehouse)->with('category')
            ->when($categoryId, fn ($x) => $x->where('category_id', $categoryId))
            ->when(trim($q) !== '', fn ($x) => $x->where(fn ($y) => $y->where('name', 'ilike', '%'.trim($q).'%')->orWhere('sku', 'ilike', '%'.trim($q).'%')
                ->orWhereIn('id', Barcode::where('code', trim($q))->select('product_id'))));
        $total = (clone $query)->count();
        $per = 30;
        $pages = max(1, (int) ceil($total / $per));
        $page = min(max(1, $page), $pages);
        $products = $query->orderBy('name')->forPage($page, $per)->get();
        $available = $products->isEmpty() ? [] : $this->stock->available($warehouse->id, $products->pluck('id')->all());
        $units = ProductUom::with('uom')->whereIn('product_id', $products->pluck('id'))->get()->groupBy('product_id');
        $terms = ModuleParts::get()->orderTerms();
        $rows = [];
        foreach ($products as $p) {
            $options = [];
            foreach ($units[$p->id] ?? [] as $u) {
                $price = $this->prices->resolve($list, $p->id, $u->id, 1000, now())?->amount_minor;
                if ($price === null) {
                    continue;
                }
                $off = $terms?->discounts($customer, $warehouse, [['product' => $p, 'unit' => $u, 'qty_milli' => 1000, 'price_minor' => $price]])[0] ?? null;
                $mine = $off ? $price - Qty::divRound($price * $off['bp'], 10000) : $price;
                $options[] = ['unit_id' => $u->id, 'unit' => $u->uom->name ?? $u->uom->code, 'code' => $u->uom->code, 'factor' => (string) $u->factor, 'price_minor' => $mine,
                    'list_minor' => $off ? $price : null, 'note' => $off['note'] ?? null,
                    'in_stock' => $p->track_stock ? intdiv(max(0, (int) ($available[$p->id] ?? 0)) * 1000, max(1, Qty::factorMicro((string) $u->factor))) : null];
            }
            if ($options) {
                $rows[] = ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'category' => $p->category?->name, 'units' => $options];
            }
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'currency' => $list->currency_code, 'includes_tax' => (bool) $list->prices_include_tax];
    }

    /** What this store sells from a price list: its own kind of business and what every business shares, not its sister companies' goods. */
    private function sold(PriceList $list, Warehouse $warehouse): Builder
    {
        $industry = Branch::withoutGlobalScopes()->whereKey($warehouse->branch_id)->value('industry_id');

        return Product::where('is_active', true)->whereIn('id', DB::table('prices')->where('price_list_id', $list->id)->select('product_id'))
            ->when($industry, fn ($x) => $x->where(fn ($y) => $y->whereNull('industry_id')->orWhere('industry_id', $industry)));
    }

    /** @return Collection<int, Category> the groups there is something to order from */
    public function categories(TradePortalContact $c): Collection
    {
        $warehouse = $this->warehouse($this->account($c), $c->customer);
        $list = $this->priceList($c->customer, $warehouse);

        return $list ? Category::where('is_active', true)->whereIn('id', $this->sold($list, $warehouse)->select('category_id'))->orderBy('name')->get(['id', 'name']) : collect();
    }

    /** @return array<string, string> unit id => quantity, as the person left it */
    public function cart(string $tenantId): array
    {
        return (array) session($this->cartKey($tenantId), []);
    }

    public function putInCart(TradePortalContact $c, string $unitId, string $qty): void
    {
        $warehouse = $this->warehouse($this->account($c), $c->customer) ?? throw new DomainException('Ordering is not open for you yet. Call us.');
        $list = $this->priceList($c->customer, $warehouse);
        $unit = ($list ? ProductUom::whereKey($unitId)->whereIn('product_id', $this->sold($list, $warehouse)->select('id'))->first() : null)
            ?? throw new DomainException('That item is not on sale now.');
        $milli = Qty::toMilli(trim($qty) === '' ? '0' : $qty);
        if ($milli < 0 || $milli > 1_000_000_000) {
            throw new DomainException('Enter a quantity from 0.');
        }
        $cart = $this->cart($c->tenant_id);
        if ($milli === 0) {
            unset($cart[$unit->id]);
        } else {
            $cart[$unit->id] = Qty::format($milli);
        }
        session()->put($this->cartKey($c->tenant_id), array_slice($cart, 0, 200, true));
    }

    /** The cart priced as the order will be (deals on the whole order), and why it would wait for a manager; nothing saved. */
    public function preview(TradePortalContact $c): array
    {
        $cart = $this->cart($c->tenant_id);
        $currency = Tenant::find($c->tenant_id)?->currency_code ?? 'GHS';
        if ($cart === []) {
            return ['lines' => [], 'net_minor' => 0, 'tax_minor' => 0, 'total_minor' => 0, 'currency' => $currency, 'problems' => []];
        }
        $customer = $c->customer;
        $warehouse = $this->warehouse($this->account($c), $customer) ?? throw new DomainException('Ordering is not open for you yet. Call us.');
        $p = app(CustomerOrderService::class)->priceFor($customer, $warehouse, $this->lines($cart));
        $p['lines'] = array_map(fn ($l) => ['unit_id' => $l['product_uom_id'], 'name' => $l['name'], 'sku' => $l['sku'], 'unit' => $l['uom_code'],
            'qty' => rtrim(rtrim((string) $l['qty'], '0'), '.'), 'price_minor' => (int) $l['unit_price_minor'], 'list_minor' => $l['list_price_minor'],
            'note' => $l['terms_note'], 'total_minor' => (int) $l['total_minor']], $p['lines']);

        return $p;
    }

    /** Place the order: confirmed, or on hold for a manager; the rep (else the managers) and the person are told. */
    public function place(TradePortalContact $c, ?string $reference, ?string $note): CustomerOrder
    {
        $cart = $this->cart($c->tenant_id);
        if ($cart === []) {
            throw new DomainException('Your order is empty.');
        }
        $order = DB::transaction(fn () => $this->write($c, $cart, $reference, $note));
        session()->forget($this->cartKey($c->tenant_id));
        $this->tell($c, $order);

        return $order;
    }

    /** The lines of an earlier order, back in the cart (only what is still on sale). */
    public function repeat(TradePortalContact $c, string $orderId): int
    {
        $order = $this->order($c, $orderId) ?? throw new DomainException('That order is not yours.');
        $n = 0;
        foreach ($order->lines as $l) {
            try {
                $this->putInCart($c, $l->product_uom_id, rtrim(rtrim((string) $l->qty, '0'), '.'));
                $n++;
            } catch (DomainException) {
                continue;
            }
        }

        return $n;
    }

    private function write(TradePortalContact $c, array $cart, ?string $reference, ?string $note): CustomerOrder
    {
        $customer = $c->customer;
        $warehouse = $this->warehouse($this->account($c), $customer) ?? throw new DomainException('Ordering is not open for you yet. Call us.');

        return app(CustomerOrderService::class)->placeForCustomer($this->actor($c), $customer, $warehouse, $this->lines($cart),
            $reference ? mb_substr(trim($reference), 0, 80) : null, trim("From the trade portal ({$c->name}). ".trim((string) $note)))->load('lines');
    }

    /** @return list<array{product_uom_id: string, qty: string}> */
    private function lines(array $cart): array
    {
        return array_map(fn ($unit, $qty) => ['product_uom_id' => (string) $unit, 'qty' => (string) $qty], array_keys($cart), array_values($cart));
    }

    private function tell(TradePortalContact $c, CustomerOrder $order): void
    {
        $customer = $c->customer;
        $held = $order->status === 'on_hold';
        $total = Money::display((int) $order->total_minor, $order->currency_code);
        try {
            app(Messenger::class)->toCustomer($c->tenant_id, 'trade_portal_order', $c->phone, $c->email, ['company' => Tenant::find($c->tenant_id)?->name ?? '',
                'customer' => $customer->name, 'number' => $order->number, 'total' => $total,
                'status' => $held ? 'We will confirm it shortly.' : 'It is confirmed.', 'link' => route('trade.order', ['slug' => Tenant::find($c->tenant_id)->slug, 'id' => $order->id])],
                $order->number, 'Trade portal');
        } catch (Throwable) {
            // the order stands; the message log shows what could not go
        }
        $title = $held ? "Portal order {$order->number} is waiting for you" : "New portal order {$order->number}";
        $body = "{$customer->name} ({$c->name}) ordered {$total}.".($held ? " On hold: {$order->hold_reason}" : '');
        $url = (string) OfficeUrl::from("/admin/customer-orders/{$order->id}");
        $rep = $this->account($c)->rep;
        if ($rep && $rep->is_active) {
            BellNotice::send($rep, $title, $body, $url);
            app(PhonePush::class)->send(User::whereKey($rep->id)->get(), $title, $body, $url, 'general');
        } else {
            app(Notifier::class)->toPermission($c->tenant_id, 'customers.credit.override', $order->branch_id, $title, $body, $url);
        }
    }

    // ------------------------------------------------------------------------------------------------ Following orders

    /** @return Collection<int, CustomerOrder> */
    public function orders(TradePortalContact $c)
    {
        return CustomerOrder::where('customer_id', $c->customer_id)->whereNotNull('number')->orderByDesc('confirmed_at')->limit(50)->get();
    }

    public function order(TradePortalContact $c, string $id): ?CustomerOrder
    {
        return CustomerOrder::with('lines')->where('customer_id', $c->customer_id)->whereNotNull('number')->find($id);
    }

    /** @return array{deliveries: Collection<int, Delivery>, invoices: Collection<int, Invoice>} */
    public function documents(CustomerOrder $order): array
    {
        return ['deliveries' => Delivery::with('lines')->where('customer_order_id', $order->id)->orderBy('created_at')->get(),
            'invoices' => Invoice::where('customer_order_id', $order->id)->orderBy('issued_on')->get()];
    }

    public function invoice(TradePortalContact $c, string $id): ?Invoice
    {
        return Invoice::with('lines')->where('customer_id', $c->customer_id)->find($id);
    }

    public function delivery(TradePortalContact $c, string $id): ?Delivery
    {
        return Delivery::with('lines')->where('customer_id', $c->customer_id)->find($id);
    }

    // ------------------------------------------------------------------------------------------------ Account

    /** Balance, what is overdue, open invoices, rebate progress and rebates given, with the statement's PDF link. */
    public function statement(TradePortalContact $c): array
    {
        $customer = $c->customer;
        $ledger = app(CustomerLedger::class);
        $from = now()->subMonthsNoOverflow(2)->startOfMonth();
        $data = app(StatementSender::class)->data($customer, $from, now());
        $open = collect($ledger->openItems($customer->id))->filter(fn ($i) => (int) $i->open_minor > 0)->values();

        return $data + ['open' => $open, 'balance' => (int) DB::table('customer_balances')->where('customer_id', $customer->id)->value('balance_minor'),
            'overdue' => $ledger->overdueMinor($customer->id), 'pdf' => StatementSender::link($customer, $from, now()),
            'rebates' => TradeRebate::where('customer_id', $customer->id)->where('status', 'issued')->orderByDesc('period_end')->limit(12)->get()];
    }

    /** @param list<string> $invoiceIds */
    public function pay(TradePortalContact $c, string $network, string $phone, int $amountMinor, array $invoiceIds): MomoCharge
    {
        $customer = $c->customer;
        $open = collect(app(CustomerLedger::class)->openItems($customer->id))->filter(fn ($i) => (int) $i->open_minor > 0);
        $chosen = $open->whereIn('doc_id', $invoiceIds)->pluck('doc_id')->values()->all();
        $warehouse = $this->warehouse($this->account($c), $customer);
        $branch = Branch::withoutGlobalScopes()->findOrFail($customer->home_branch_id ?? $warehouse->branch_id);
        $charge = app(MomoCollections::class)->requestForCustomer($customer, $branch, $c->name, $network, $phone, $amountMinor, $chosen);
        DB::transaction(fn () => app(AuditLog::class)->record($this->actor($c), 'trade_portal.payment_requested', $charge,
            ['amount_minor' => [null, $amountMinor], 'invoices' => [null, count($chosen)]]));

        return $charge;
    }

    public function payment(TradePortalContact $c, string $id): MomoCharge
    {
        return app(MomoCollections::class)->customerStatus($c->customer, $id);
    }

    public static function paymentsOn(string $tenantId): bool
    {
        return app(MomoCollections::class)->gateway($tenantId) !== null;
    }

    public function actor(TradePortalContact $c): Actor
    {
        $customer = Customer::withoutGlobalScopes()->find($c->customer_id);

        return new Actor(id: null, name: mb_substr("{$c->name} for {$customer?->name} (trade portal)", 0, 120), source: 'portal', tenantId: $c->tenant_id,
            ip: request()?->ip(), requestId: request()?->attributes->get('request_id'));
    }

    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).'…@'.$domain;
    }

    private function sessionKey(string $tenantId): string
    {
        return "trade_portal.{$tenantId}";
    }

    private function codeKey(string $tenantId): string
    {
        return "trade_portal_code.{$tenantId}";
    }

    private function cartKey(string $tenantId): string
    {
        return "trade_portal_cart.{$tenantId}";
    }
}
