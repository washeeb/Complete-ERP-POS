<?php

namespace Modules\RetailWholesale\Office;

use App\Domain\Customers\CustomerLedger;
use App\Domain\Modules\ModuleService;
use App\Domain\Office\CompanyScreen;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Security\Authorizer;
use App\Security\SecurityLevel;
use App\Support\Erp;
use App\Support\IndustryContext;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Modules\RetailWholesale\Domain\TradePortal;
use Modules\RetailWholesale\Domain\TradeStatements;
use Modules\RetailWholesale\Domain\TradeTerms;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradeDeal;
use Modules\RetailWholesale\Models\TradePortalContact;
use Modules\RetailWholesale\Models\TradeTier;

/** What Wholesale's pages show. Customers are those of the industries the person works in (Customer's own scope). */
final class TradeScreen
{
    public const PER_PAGE = [10, 25, 50, 100];

    public const SORTS = ['name' => 'customers.name', 'ordered' => 'ordered', 'last' => 'last_order', 'balance' => 'balance'];

    public function __construct(private readonly User $user) {}

    public static function canView(): bool
    {
        return Erp::canAnywhere('trade.view') && ModuleService::enabledAnywhere('retail_wholesale');
    }

    public static function canChange(): bool
    {
        return self::canView() && Erp::canAnywhere('trade.manage');
    }

    public function accounts(): Builder
    {
        return TradeAccount::query()->whereIn('trade_accounts.customer_id', Customer::query()->select('customers.id'));
    }

    /** @param  array<string, mixed>  $p  q, tier, rep (a user, or "none"), show, sort, dir, page, per */
    public function accountList(array $p): array
    {
        $per = in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25;
        $page = max(1, (int) ($p['page'] ?? 1));
        $sort = isset(self::SORTS[$p['sort'] ?? '']) ? $p['sort'] : 'name';
        $dir = ($p['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $q = self::shown($this->accounts()->join('customers', 'customers.id', '=', 'trade_accounts.customer_id'), $p, 'trade_accounts.');
        if (($s = mb_substr(trim((string) ($p['q'] ?? '')), 0, 60)) !== '') {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->where('customers.name', 'ilike', $like)->orWhere('customers.code', 'ilike', $like)->orWhere('customers.phone', 'ilike', $like));
        }
        filled($p['tier'] ?? null) && $q->where('trade_accounts.tier_id', (string) $p['tier']);
        filled($p['rep'] ?? null) && ($p['rep'] === 'none' ? $q->whereNull('trade_accounts.rep_id') : $q->where('trade_accounts.rep_id', (string) $p['rep']));
        $total = (clone $q)->count();

        $orders = CustomerOrder::query()->whereColumn('customer_orders.customer_id', 'trade_accounts.customer_id')->whereNotNull('customer_orders.confirmed_at')->where('customer_orders.status', '<>', 'cancelled');
        $rows = $q->select('trade_accounts.*')
            ->selectSub((clone $orders)->where('customer_orders.confirmed_at', '>=', now()->subDays(90))->selectRaw('COALESCE(SUM(customer_orders.total_minor), 0)'), 'ordered')
            ->selectSub((clone $orders)->selectRaw('MAX(customer_orders.confirmed_at)'), 'last_order')
            ->selectRaw('COALESCE((SELECT b.balance_minor FROM customer_balances b WHERE b.customer_id = trade_accounts.customer_id), 0) AS balance')
            ->with('customer.priceList', 'tier.priceList', 'rep')
            ->orderByRaw(self::SORTS[$sort]." {$dir} NULLS LAST")->orderBy('trade_accounts.id')->forPage($page, $per)->get();
        $ledger = app(CustomerLedger::class);
        $archive = new CompanyScreen($this->user);
        $people = TradePortal::licensed() ? TradePortalContact::whereIn('customer_id', $rows->pluck('customer_id'))->whereNull('archived_at')
            ->selectRaw('customer_id, COUNT(*) AS n')->groupBy('customer_id')->pluck('n', 'customer_id')->all() : [];

        return $this->m() + ['total' => $total, 'page' => $page, 'per' => $per, 'sort' => $sort, 'dir' => $dir, 'can_change' => self::canChange(), 'portal' => TradePortal::licensed(),
            'tiers' => $this->tierChoices(), 'reps' => $this->reps(),
            'can_send' => TradeStatements::mayUse($this->user, app(Authorizer::class)), 'periods' => array_map(fn ($k, $l) => ['id' => $k, 'label' => $l], array_keys(TradeStatements::PERIODS), TradeStatements::PERIODS),
            'monthly' => (bool) app(Settings::class)->get('wholesale.monthly_statements', $this->user->tenant_id),
            'rows' => $rows->map(function (TradeAccount $a) use ($ledger, $archive, $people) {
                $c = $a->customer;
                $tier = $a->activeTier();

                return ['id' => $a->id, 'customer_id' => $c->id, 'name' => $c->name, 'code' => $c->code, 'phone' => $c->phone, 'tier' => $tier?->name, 'rep' => $a->rep?->name,
                    'price_list' => $c->priceList?->name ?? $tier?->priceList?->name, 'discount' => $tier && $tier->discount_bp ? TradeTerms::percent($tier->discount_bp) : null,
                    'minimum' => $a->minimum(), 'ordered' => (int) $a->ordered, 'last' => $a->last_order ? substr((string) $a->last_order, 0, 10) : null, 'balance' => (int) $a->balance,
                    'overdue' => (int) $a->balance > 0 ? $ledger->overdueMinor($c->id) : 0, 'limit' => $c->credit_limit_minor, 'hold' => (bool) $c->credit_hold,
                    'statement_sent' => $a->statement_sent_at?->toIso8601String(), 'portal_people' => (int) ($people[$a->customer_id] ?? 0),
                    'values' => ['customer_id' => $c->id, 'tier_id' => $a->tier_id ?? '', 'rep_id' => $a->rep_id ?? '', 'minimum' => $this->amount($a->min_order_minor), 'order_note' => $a->order_note ?? '', 'backorders' => $a->backorders]]
                    + $archive->archiveOf($a);
            })->all()];
    }

    /** The trade portal for one account: its address, where orders come from, and who may sign in. */
    public function portal(TradeAccount $a): array
    {
        $tenant = Tenant::findOrFail($this->user->tenant_id);
        $portal = app(TradePortal::class);
        $customer = $a->customer;
        $from = $customer ? $portal->warehouse($a, $customer) : null;

        return ['link' => TradePortal::link($tenant), 'can_change' => self::canChange(), 'payments' => TradePortal::paymentsOn($tenant->id),
            'warehouse_id' => $a->portal_warehouse_id ?? '', 'supplied_from' => $from?->name,
            'warehouses' => Warehouse::query()->whereNull('archived_at')->sellable()->orderBy('name')->get(['id', 'name'])->map(fn ($w) => ['id' => $w->id, 'label' => $w->name])->all(),
            'people' => TradePortalContact::where('customer_id', $a->customer_id)->whereNull('archived_at')->orderBy('name')->get()->map(fn (TradePortalContact $c) => [
                'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'last' => $c->last_signed_in_at?->toIso8601String(), 'added_by' => $c->added_by_name])->all()];
    }

    /** @param  array<string, mixed>  $p */
    public function terms(array $p): array
    {
        $archive = new CompanyScreen($this->user);
        $tiers = self::shown(TradeTier::query(), $p)->with('priceList')->withCount(['accounts' => fn ($q) => $q->whereNull('archived_at')])->orderBy('name')->get();
        $deals = self::shown(TradeDeal::query(), $p)->orderBy('name')->get();
        $names = TradeTier::pluck('name', 'id');
        $categories = Category::withoutIndustryScope()->orderBy('name')->pluck('name', 'id')->all();
        $products = Product::withoutGlobalScopes(['industry'])->whereIn('id', $deals->flatMap(fn (TradeDeal $d) => $d->product_ids ?? [])->unique())->get(['id', 'sku', 'name'])->mapWithKeys(fn ($x) => [$x->id => "{$x->sku} · {$x->name}"]);
        $today = now()->toDateString();

        return $this->m() + ['can_change' => self::canChange(), 'count_in' => self::choices(TradeDeal::COUNT_IN),
            'categories' => self::choices(Category::whereNull('archived_at')->orderBy('name')->pluck('name', 'id')->all()),
            'price_lists' => self::choices(PriceList::whereNull('archived_at')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()), 'tier_choices' => $this->tierChoices(),
            'tiers' => $tiers->map(fn (TradeTier $t) => ['id' => $t->id, 'name' => $t->name, 'price_list' => $t->priceList?->name, 'accounts' => $t->accounts_count,
                'values' => ['name' => $t->name, 'price_list_id' => $t->price_list_id ?? '', 'discount' => $t->discount_bp ? rtrim(TradeTerms::percent($t->discount_bp), '%') : '', 'minimum' => $this->amount($t->min_order_minor)]]
                + $archive->archiveOf($t))->all(),
            'deals' => $deals->map(fn (TradeDeal $d) => ['id' => $d->id, 'name' => $d->name, 'for' => implode(', ', array_filter(array_map(fn ($id) => $names[$id] ?? null, $d->tier_ids ?? []))),
                'covers' => implode(', ', array_filter([...array_map(fn ($id) => $categories[$id] ?? null, $d->category_ids ?? []), ...array_map(fn ($id) => $products[$id] ?? null, $d->product_ids ?? [])])),
                'state' => match (true) {
                    $d->starts_on && $d->starts_on->toDateString() > $today => 'later', $d->ends_on && $d->ends_on->toDateString() < $today => 'ended', default => 'running'
                },
                'values' => ['name' => $d->name, 'count_in' => $d->count_in, 'steps' => array_map(fn ($s) => ['from' => (string) $s['from'], 'percent' => rtrim(TradeTerms::percent($s['bp']), '%')], $d->steps),
                    'products' => array_map(fn ($id) => ['id' => $id, 'label' => $products[$id] ?? 'A product that is gone'], $d->product_ids ?? []), 'category_ids' => $d->category_ids ?? [], 'tier_ids' => $d->tier_ids ?? [],
                    'starts_on' => $d->starts_on?->toDateString() ?? '', 'ends_on' => $d->ends_on?->toDateString() ?? '']]
                + $archive->archiveOf($d))->all()];
    }

    /** Customers without a trade account yet, by name, code or phone. */
    public function customers(string $q): array
    {
        $like = '%'.addcslashes(trim($q), '%_\\').'%';

        return mb_strlen(trim($q)) < 2 ? [] : Customer::where('is_active', true)->whereNotIn('id', TradeAccount::select('customer_id'))
            ->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('code', 'ilike', $like)->orWhere('phone', 'ilike', $like))->orderBy('name')->limit(20)->get()
            ->map(fn (Customer $c) => ['id' => $c->id, 'label' => $c->name, 'detail' => trim("{$c->code} {$c->phone}")])->all();
    }

    /** Products of the industries the person works in, by name or code. */
    public function products(string $q): array
    {
        $like = '%'.addcslashes(trim($q), '%_\\').'%';

        return mb_strlen(trim($q)) < 2 ? [] : IndustryContext::productScope(Product::query())->where('is_active', true)->whereNull('archived_at')->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('sku', 'ilike', $like))
            ->orderBy('name')->limit(20)->get()->map(fn ($x) => ['id' => $x->id, 'label' => "{$x->sku} · {$x->name}"])->all();
    }

    public function minor(?string $amount): ?int
    {
        return ($amount ?? '') === '' ? null : Money::toMinor($amount, $this->m()['currency']);
    }

    private function amount(?int $minor): string
    {
        return $minor === null ? '' : str_replace(',', '', Money::format($minor, $this->m()['currency']));
    }

    private function tierChoices(): array
    {
        return self::choices(TradeTier::whereNull('archived_at')->orderBy('name')->pluck('name', 'id')->all());
    }

    private function reps(): array
    {
        return self::choices(User::where('is_active', true)->whereNull('archived_at')->where('security_level', '<', SecurityLevel::Platform->value)->orderBy('name')->pluck('name', 'id')->all());
    }

    private function m(): array
    {
        $c = $this->user->tenant?->currency_code ?? 'GHS';

        return ['currency' => $c, 'exponent' => Money::exponent($c)];
    }

    /** @param  array<string, mixed>  $p */
    private static function shown(Builder $q, array $p, string $prefix = ''): Builder
    {
        return match ($p['show'] ?? '') {
            'archived' => $q->whereNotNull("{$prefix}archived_at"), 'both' => $q, default => $q->whereNull("{$prefix}archived_at"),
        };
    }

    private static function choices(array $map): array
    {
        return collect($map)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => (string) $l])->values()->all();
    }
}
