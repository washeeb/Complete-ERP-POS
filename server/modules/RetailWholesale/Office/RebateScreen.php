<?php

namespace Modules\RetailWholesale\Office;

use App\Domain\Customers\CustomerLedger;
use App\Domain\Modules\ModuleService;
use App\Domain\Office\CompanyScreen;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\CustomerRefund;
use App\Models\Product;
use App\Models\SalePayment;
use App\Models\User;
use App\Support\Erp;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\RetailWholesale\Domain\RebateService;
use Modules\RetailWholesale\Domain\TradeTerms;
use Modules\RetailWholesale\Models\TradeRebate;
use Modules\RetailWholesale\Models\TradeRebateScheme;
use Modules\RetailWholesale\Models\TradeTier;

/** What Wholesale's rebates page shows: the rebates worked out and issued, and the schemes behind them. */
final class RebateScreen
{
    public const PER_PAGE = [10, 25, 50, 100];

    public function __construct(private readonly User $user) {}

    public static function canView(): bool
    {
        return Erp::canAnywhere('trade.view') && ModuleService::enabledAnywhere('retail_wholesale');
    }

    public static function canChange(): bool
    {
        return self::canView() && Erp::canAnywhere('trade.manage');
    }

    /** Rebates of customers the person can see (Customer's own scope: the industries they work in). */
    public static function rebates(): Builder
    {
        return TradeRebate::query()->whereHas('customer');
    }

    /** @param  array<string, mixed>  $p  status (proposed|issued|cancelled|all), scheme, q, page, per */
    public function page(array $p): array
    {
        $per = in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25;
        $page = max(1, (int) ($p['page'] ?? 1));
        $status = in_array($p['status'] ?? '', ['proposed', 'issued', 'cancelled', 'all'], true) ? $p['status'] : 'proposed';
        $q = self::rebates()->with('customer', 'scheme');
        $status !== 'all' && $q->where('status', $status);
        filled($p['scheme'] ?? null) && $q->where('scheme_id', (string) $p['scheme']);
        if (($s = mb_substr(trim((string) ($p['q'] ?? '')), 0, 60)) !== '') {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->where('number', 'ilike', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'ilike', $like)->orWhere('code', 'ilike', $like)));
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('period_end')->orderByDesc('amount_minor')->orderBy('id')->forPage($page, $per)->get();
        $notes = CreditNote::whereIn('id', $rows->flatMap(fn ($r) => $r->credit_note_ids ?? [])->all())->with('invoice:id,number')->get()->keyBy('id');
        $refunds = CustomerRefund::whereIn('id', $rows->pluck('refund_id')->filter()->all())->get()->keyBy('id');
        $ledger = app(CustomerLedger::class);
        $counts = self::rebates()->toBase()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->all();

        return $this->m() + ['total' => $total, 'page' => $page, 'per' => $per, 'status' => $status, 'counts' => array_map('intval', $counts),
            'can_change' => self::canChange(), 'can_pay' => Erp::canAnywhere('receivables.credit_note'),
            'payouts' => self::choices(TradeRebate::PAYOUTS), 'methods' => self::choices(CustomerRefund::METHODS), 'networks' => self::choices(SalePayment::MOMO_PROVIDERS),
            'scheme_choices' => self::choices(TradeRebateScheme::orderBy('name')->pluck('name', 'id')->all()),
            'rows' => $rows->map(function (TradeRebate $r) use ($notes, $refunds, $ledger) {
                $mine = collect($r->credit_note_ids ?? [])->map(fn ($id) => $notes[$id] ?? null)->filter();
                $left = $r->payout === 'goods' ? array_sum(array_map(fn ($c) => max(0, (int) $c->free_minor),
                    array_filter($ledger->unallocatedCredits($r->customer_id, withHeld: true), fn ($c) => in_array($c->doc_id, $r->credit_note_ids ?? [], true)))) : null;

                return ['id' => $r->id, 'number' => $r->number, 'customer' => $r->customer->name, 'customer_id' => $r->customer_id, 'scheme' => $r->scheme->name,
                    'period' => self::periodLabel($r->scheme, $r->period_start, $r->period_end), 'base' => $r->base_minor, 'rate' => TradeTerms::percent($r->rate_bp),
                    'amount' => $r->amount_minor, 'total' => $r->total_minor, 'vat' => $r->vat, 'status' => $r->status, 'status_label' => TradeRebate::STATUSES[$r->status],
                    'payout' => $r->payout ? TradeRebate::PAYOUTS[$r->payout] : null, 'goods_left' => $left, 'invoices' => count($r->invoices ?? []),
                    'issued' => $r->issued_at ? ['by' => $r->issued_by_name, 'on' => $r->issued_at->toIso8601String()] : null, 'cancel_reason' => $r->cancel_reason,
                    'credit_notes' => $mine->map(fn (CreditNote $n) => ['number' => $n->number, 'invoice' => $n->invoice?->number, 'total' => (int) $n->total_minor,
                        'open' => $n->invoice_id ? "/office/invoices/{$n->invoice_id}" : null])->values()->all(),
                    'refund' => ($f = $refunds[$r->refund_id] ?? null) ? ['number' => $f->number, 'method' => CustomerRefund::METHODS[$f->method], 'reference' => $f->reference] : null,
                    'worked_out' => $r->worked_out_at?->toDateString()];
            })->all()];
    }

    /** @param  array<string, mixed>  $p  show (archived|both) */
    public function schemes(array $p): array
    {
        $archive = new CompanyScreen($this->user);
        $q = TradeRebateScheme::query();
        match ($p['show'] ?? '') {
            'archived' => $q->whereNotNull('archived_at'), 'both' => null, default => $q->whereNull('archived_at'),
        };
        $schemes = $q->orderBy('name')->get();
        $tiers = TradeTier::pluck('name', 'id');
        $categories = Category::withoutIndustryScope()->pluck('name', 'id')->all();
        $products = Product::withoutGlobalScopes(['industry'])->whereIn('id', $schemes->flatMap(fn ($s) => $s->product_ids ?? [])->unique())->get(['id', 'sku', 'name'])
            ->mapWithKeys(fn ($x) => [$x->id => "{$x->sku} · {$x->name}"]);
        $today = CarbonImmutable::today();

        return $this->m() + ['can_change' => self::canChange(), 'periods' => self::choices(TradeRebateScheme::PERIODS), 'vat' => self::choices(TradeRebateScheme::VAT),
            'tier_choices' => self::choices(TradeTier::whereNull('archived_at')->orderBy('name')->pluck('name', 'id')->all()),
            'categories' => self::choices(Category::whereNull('archived_at')->orderBy('name')->pluck('name', 'id')->all()),
            'schemes' => $schemes->map(function (TradeRebateScheme $s) use ($tiers, $categories, $products, $today, $archive) {
                $ended = [];
                for ($day = $today, $n = 0; $n < 4; $n++) { // the last four finished periods, to work out again on request
                    [$start] = RebateService::period($s, $day);
                    [$ps, $pe] = RebateService::period($s, $start->subDay());
                    $ended[] = ['id' => $ps->toDateString(), 'label' => self::periodLabel($s, $ps, $pe)];
                    $day = $ps;
                }

                return ['id' => $s->id, 'name' => $s->name, 'period' => TradeRebateScheme::PERIODS[$s->period], 'vat' => $s->vat,
                    'steps' => implode(' · ', array_map(fn ($x) => 'from '.Money::display($x['from'], $this->m()['currency']).': '.TradeTerms::percent($x['bp']), $s->steps)),
                    'for' => implode(', ', array_filter(array_map(fn ($id) => $tiers[$id] ?? null, $s->tier_ids ?? []))),
                    'covers' => implode(', ', array_filter([...array_map(fn ($id) => $categories[$id] ?? null, $s->category_ids ?? []), ...array_map(fn ($id) => $products[$id] ?? null, $s->product_ids ?? [])])),
                    'ended' => $ended, 'state' => match (true) {
                        $s->starts_on && $s->starts_on->gt($today) => 'later', $s->ends_on && $s->ends_on->lt($today) => 'ended', default => 'running'
                    },
                    'values' => ['name' => $s->name, 'period' => $s->period, 'vat' => $s->vat,
                        'steps' => array_map(fn ($x) => ['from' => $this->amount($x['from']), 'percent' => rtrim(TradeTerms::percent($x['bp']), '%')], $s->steps),
                        'products' => array_map(fn ($id) => ['id' => $id, 'label' => $products[$id] ?? 'A product that is gone'], $s->product_ids ?? []),
                        'category_ids' => $s->category_ids ?? [], 'tier_ids' => $s->tier_ids ?? [], 'starts_on' => $s->starts_on?->toDateString() ?? '', 'ends_on' => $s->ends_on?->toDateString() ?? '']]
                    + $archive->archiveOf($s);
            })->all()];
    }

    public static function periodLabel(TradeRebateScheme $s, $start, $end): string
    {
        $start = CarbonImmutable::parse($start);

        return match ($s->period) {
            'month' => $start->format('F Y'), 'year' => $start->format('Y'), default => 'Q'.$start->quarter.' '.$start->format('Y'),
        };
    }

    public function minor(string $amount): int
    {
        return Money::toMinor($amount, $this->m()['currency']);
    }

    private function amount(int $minor): string
    {
        return str_replace(',', '', Money::format($minor, $this->m()['currency']));
    }

    private function m(): array
    {
        $c = $this->user->tenant?->currency_code ?? 'GHS';

        return ['currency' => $c, 'exponent' => Money::exponent($c)];
    }

    private static function choices(array $map): array
    {
        return collect($map)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => (string) $l])->values()->all();
    }
}
