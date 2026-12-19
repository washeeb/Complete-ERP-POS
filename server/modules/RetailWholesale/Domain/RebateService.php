<?php

namespace Modules\RetailWholesale\Domain;

use App\Domain\Modules\ModuleService;
use App\Domain\Sales\ReceivablesService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Security\Authorizer;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradeRebate;
use Modules\RetailWholesale\Models\TradeRebateScheme;

/**
 * Volume rebates. A scheme gives a percentage back on everything a trade customer bought (before tax, less credit
 * notes) in a month, quarter or year, once they reach a step. When a period ends the rebates are worked out (each
 * night, or on request) and wait for a manager, who issues each one as credit on the account, money paid out, or
 * credit kept for goods on the next orders. Depending on the scheme, the credit lowers VAT (part-credit notes on the
 * period's invoices, which go to GRA) or sits outside VAT (credit on the account). Issued rebates stay as they are.
 */
final class RebateService
{
    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly ReceivablesService $receivables,
        private readonly DocumentNumbers $numbers,
        private readonly ModuleService $modules,
    ) {}

    /**
     * @param array{name?: string, period?: string, steps?: list<array{from: int, bp: int}>, product_ids?: list<string>,
     *   category_ids?: list<string>, tier_ids?: list<string>, vat?: string, starts_on?: ?string, ends_on?: ?string} $d
     */
    public function saveScheme(Actor $actor, TradeRebateScheme $scheme, array $d): TradeRebateScheme
    {
        $this->require($actor);
        $scheme->fill(array_intersect_key($d, array_flip(['name', 'period', 'steps', 'product_ids', 'category_ids', 'tier_ids', 'vat', 'starts_on', 'ends_on'])));
        $scheme->name = trim((string) $scheme->name);
        $scheme->period ??= 'quarter';
        $scheme->vat ??= 'lower';
        foreach (['product_ids', 'category_ids', 'tier_ids'] as $f) {
            $scheme->{$f} = array_values(array_unique(array_filter($scheme->{$f} ?? [])));
        }
        if ($scheme->name === '') {
            throw new DomainException('Name the rebate, such as Quarterly volume rebate.');
        }
        if (TradeRebateScheme::whereRaw('lower(name) = ?', [mb_strtolower($scheme->name)])->when($scheme->exists, fn ($q) => $q->whereKeyNot($scheme->id))->exists()) {
            throw new DomainException("There is already a rebate named {$scheme->name}.");
        }
        if (! isset(TradeRebateScheme::PERIODS[$scheme->period])) {
            throw new DomainException('Choose how often the rebate is worked out.');
        }
        if (! isset(TradeRebateScheme::VAT[$scheme->vat])) {
            throw new DomainException('Choose how the rebate treats VAT.');
        }
        if ($scheme->exists && $scheme->isDirty(['period', 'vat']) && TradeRebate::where('scheme_id', $scheme->id)->where('status', 'issued')->exists()) {
            throw new DomainException('Rebates were already issued on this scheme. Its period and VAT stay as they are; start a new scheme instead.');
        }
        $steps = array_map(fn ($s) => ['from' => (int) $s['from'], 'bp' => (int) $s['bp']], $scheme->steps ?? []);
        usort($steps, fn ($a, $b) => $a['from'] <=> $b['from']);
        $last = null;
        foreach ($steps as $s) {
            if ($s['from'] < 1 || $s['bp'] < 1 || $s['bp'] > 5000) {
                throw new DomainException('Each step needs an amount above zero and a rebate between 0.01 and 50 percent.');
            }
            if ($last && ($s['from'] === $last['from'] || $s['bp'] <= $last['bp'])) {
                throw new DomainException('Each step must ask for more and give more than the one before it.');
            }
            $last = $s;
        }
        if (! $last) {
            throw new DomainException('Add at least one step, such as GHS 50,000 for 1 percent.');
        }
        $scheme->steps = $steps;
        if ($scheme->starts_on && $scheme->ends_on && $scheme->ends_on->lt($scheme->starts_on)) {
            throw new DomainException('The rebate ends before it starts.');
        }
        $new = ! $scheme->exists;
        if ($new) {
            $scheme->tenant_id = $actor->tenantId;
        }

        return $this->recorder->save($actor, $scheme, 'trade_rebate_scheme.'.($new ? 'created' : 'updated'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the period of this scheme that holds the day */
    public static function period(TradeRebateScheme $scheme, CarbonImmutable $day): array
    {
        return match ($scheme->period) {
            'month' => [$day->startOfMonth(), $day->endOfMonth()->startOfDay()],
            'year' => [$day->startOfYear(), $day->endOfYear()->startOfDay()],
            default => [$day->startOfQuarter(), $day->endOfQuarter()->startOfDay()],
        };
    }

    /** The last period that has ended, if the scheme was running in it. */
    public static function lastEnded(TradeRebateScheme $scheme, ?CarbonImmutable $today = null): ?array
    {
        $today ??= CarbonImmutable::today();
        [$start] = self::period($scheme, $today);
        [$s, $e] = self::period($scheme, $start->subDay());

        return self::runs($scheme, $s, $e) ? [$s, $e] : null;
    }

    private static function runs(TradeRebateScheme $scheme, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return (! $scheme->starts_on || $scheme->starts_on->toDateString() <= $end->toDateString())
            && (! $scheme->ends_on || $scheme->ends_on->toDateString() >= $start->toDateString());
    }

    /**
     * What a customer bought on the scheme in a period and what it earns.
     *
     * @return array{base: int, bp: int, amount: int, invoices: list<array{id: string, number: string, branch_id: string, base: int}>,
     *   next: ?array{from: int, bp: int, short: int}}
     */
    public function earned(TradeRebateScheme $scheme, string $customerId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $from = max($start->toDateString(), $scheme->starts_on?->toDateString() ?? '0000-01-01');
        $to = min($end->toDateString(), $scheme->ends_on?->toDateString() ?? '9999-12-31');
        $parents = $scheme->category_ids ? DB::table('categories')->where('tenant_id', $scheme->tenant_id)->pluck('parent_id', 'id')->all() : [];
        $enabled = [];
        $invoices = [];
        $rows = DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('i.customer_id', $customerId)->where('i.status', 'posted')->whereBetween('i.issued_on', [$from, $to])
            ->orderBy('i.issued_on')->orderBy('i.number')->get(['i.id', 'i.number', 'i.branch_id', 'i.net_minor as invoice_net', 'l.product_id', 'p.category_id', 'l.net_minor']);
        foreach ($rows as $r) {
            $enabled[$r->branch_id] ??= $this->modules->isEnabled($r->branch_id, 'retail_wholesale');
            if (! $enabled[$r->branch_id] || ! self::covers($scheme, $r->product_id, $r->category_id, $parents)) {
                continue;
            }
            $invoices[$r->id] ??= ['id' => $r->id, 'number' => $r->number, 'branch_id' => $r->branch_id, 'net' => (int) $r->invoice_net, 'lines' => 0];
            $invoices[$r->id]['lines'] += (int) $r->net_minor;
        }
        // Credit notes (not rebates) on these invoices take their share off what was bought.
        $credited = $invoices ? DB::table('credit_notes')->whereIn('invoice_id', array_keys($invoices))->where('kind', 'credit')
            ->groupBy('invoice_id')->pluck(DB::raw('SUM(net_minor)'), 'invoice_id')->all() : [];
        $out = [];
        foreach ($invoices as $id => $i) {
            $base = (int) round($i['lines'] * max(0, 1 - ((int) ($credited[$id] ?? 0)) / max(1, $i['net'])));
            if ($base > 0) {
                $out[] = ['id' => $id, 'number' => $i['number'], 'branch_id' => $i['branch_id'], 'base' => $base];
            }
        }
        $base = array_sum(array_column($out, 'base'));
        $bp = 0;
        $next = null;
        foreach ($scheme->steps as $s) {
            if ($base >= $s['from']) {
                $bp = $s['bp'];
            } elseif (! $next) {
                $next = ['from' => $s['from'], 'bp' => $s['bp'], 'short' => $s['from'] - $base];
            }
        }

        return ['base' => $base, 'bp' => $bp, 'amount' => (int) round($base * $bp / 10000), 'invoices' => $out, 'next' => $next];
    }

    /** Work out a finished period for every trade customer on the scheme; earlier proposals are brought up to date. */
    public function workOut(Actor $actor, TradeRebateScheme $scheme, CarbonImmutable $periodStart): int
    {
        if ($actor->source !== 'system') {
            $this->require($actor);
        }
        [$start, $end] = self::period($scheme, $periodStart);
        if ($end->gte(CarbonImmutable::today())) {
            throw new DomainException('This period has not ended yet. Rebates are worked out once it has.');
        }
        if ($scheme->archived_at || ! self::runs($scheme, $start, $end)) {
            throw new DomainException('The rebate was not running in that period.');
        }
        $currency = Tenant::findOrFail($scheme->tenant_id)->currency_code;
        $done = 0;
        $accounts = TradeAccount::whereNull('archived_at')->when($scheme->tier_ids, fn ($q) => $q->whereIn('tier_id', $scheme->tier_ids))->get();
        foreach ($accounts as $account) {
            $e = $this->earned($scheme, $account->customer_id, $start, $end);
            $this->recorder->transaction(function () use ($actor, $scheme, $account, $start, $end, $e, $currency, &$done) {
                $r = TradeRebate::where('scheme_id', $scheme->id)->where('customer_id', $account->customer_id)->where('period_start', $start->toDateString())->lockForUpdate()->first();
                if ($r && $r->status !== 'proposed') {
                    return; // issued or cancelled: stays as it is
                }
                if ($e['amount'] <= 0) {
                    $r?->delete(); // no longer reaches a step

                    return;
                }
                $biggest = collect($e['invoices'])->sortByDesc('base')->first();
                $r ??= new TradeRebate(['tenant_id' => $scheme->tenant_id, 'scheme_id' => $scheme->id, 'customer_id' => $account->customer_id, 'period_start' => $start->toDateString()]);
                $r->fill(['branch_id' => $biggest['branch_id'], 'period_end' => $end->toDateString(), 'base_minor' => $e['base'], 'rate_bp' => $e['bp'],
                    'amount_minor' => $e['amount'], 'currency_code' => $currency, 'vat' => $scheme->vat, 'status' => 'proposed',
                    'invoices' => array_map(fn ($i) => ['id' => $i['id'], 'number' => $i['number'], 'base' => $i['base']], $e['invoices']), 'worked_out_at' => now()]);
                if ($r->isDirty() || ! $r->exists) {
                    $this->recorder->save($actor, $r, $r->exists ? 'trade_rebate.updated' : 'trade_rebate.worked_out', branchId: $r->branch_id);
                }
                $done++;
            });
        }

        return $done;
    }

    /** Each night: the last finished period of every running scheme (rebates already issued are left alone). */
    public function workOutDue(string $tenantId): int
    {
        $actor = Actor::system($tenantId, 'Rebates (each night)');
        $n = 0;
        foreach (TradeRebateScheme::whereNull('archived_at')->get() as $scheme) {
            if ($p = self::lastEnded($scheme)) {
                $n += $this->workOut($actor, $scheme, $p[0]);
            }
        }

        return $n;
    }

    /**
     * Issue a worked-out rebate. Its numbers are worked out again first (an invoice may have been credited since).
     *
     * @param  array{method?: string, reference?: ?string, provider?: ?string}  $pay  for a rebate paid out
     */
    public function issue(Actor $actor, TradeRebate $rebate, string $payout, array $pay = []): TradeRebate
    {
        $this->require($actor);
        if (! isset(TradeRebate::PAYOUTS[$payout])) {
            throw new DomainException('Choose how the customer gets the rebate.');
        }
        if (! $this->modules->isEnabled($rebate->branch_id, 'retail_wholesale')) {
            throw new DomainException('Retail & Wholesale is not on for that branch.');
        }

        // One transaction: when the money cannot go out (no right to pay back, a missing reference), nothing is issued.
        return $this->recorder->transaction(function () use ($actor, $rebate, $payout, $pay) {
            $rebate = TradeRebate::lockForUpdate()->findOrFail($rebate->id);
            if ($rebate->status !== 'proposed') {
                throw new DomainException('This rebate is already '.mb_strtolower(TradeRebate::STATUSES[$rebate->status]).'.');
            }
            $scheme = TradeRebateScheme::findOrFail($rebate->scheme_id);
            $e = $this->earned($scheme, $rebate->customer_id, CarbonImmutable::parse($rebate->period_start), CarbonImmutable::parse($rebate->period_end));
            if ($e['amount'] <= 0) {
                throw new DomainException('This customer no longer reaches a step: their invoices for the period were credited. Work the period out again.');
            }
            $customer = Customer::findOrFail($rebate->customer_id);
            $number = $this->numbers->next($rebate->tenant_id, 'trade_rebate');
            $reason = "Volume rebate {$number}: {$scheme->name}, ".$rebate->period_start->format('j M Y').' to '.$rebate->period_end->format('j M Y')
                .', '.rtrim(rtrim(number_format($e['bp'] / 100, 2), '0'), '.').'% of '.Money::display($e['base'], $rebate->currency_code);
            $held = $payout !== 'credit'; // paid out or for goods: older debts do not take it
            $notes = [];
            if ($rebate->vat === 'lower') {
                foreach ($this->spread($e['amount'], $e['invoices']) as $id => $piece) {
                    $notes[] = $this->receivables->creditPart($actor, Invoice::findOrFail($id), $piece, $reason, 'rebate', $held);
                }
            } else {
                $notes[] = $this->receivables->accountCredit($actor, $customer, Branch::findOrFail($rebate->branch_id), $e['amount'], $reason, 'rebate', $held);
            }
            $rebate->fill(['number' => $number, 'base_minor' => $e['base'], 'rate_bp' => $e['bp'], 'amount_minor' => $e['amount'],
                'tax_minor' => array_sum(array_map(fn ($n) => (int) $n->tax_minor, $notes)), 'total_minor' => array_sum(array_map(fn ($n) => (int) $n->total_minor, $notes)),
                'invoices' => array_map(fn ($i) => ['id' => $i['id'], 'number' => $i['number'], 'base' => $i['base']], $e['invoices']),
                'credit_note_ids' => array_map(fn ($n) => $n->id, $notes), 'status' => 'issued', 'payout' => $payout,
                'issued_by_name' => $actor->name, 'issued_at' => now()]);

            if ($payout === 'payout') { // the money goes now, out of the rebate's own credit
                $rebate->refund_id = $this->receivables->refund($actor, $customer, Branch::findOrFail($rebate->branch_id), (string) ($pay['method'] ?? ''),
                    $rebate->total_minor, $pay['reference'] ?? null, $pay['provider'] ?? null, "Rebate {$number}", $rebate->credit_note_ids)->id;
            }

            return $this->recorder->save($actor, $rebate, 'trade_rebate.issued', $reason, $rebate->branch_id);
        });
    }

    public function cancel(Actor $actor, TradeRebate $rebate, string $reason): TradeRebate
    {
        $this->require($actor);
        if (trim($reason) === '') {
            throw new DomainException('Give the reason the customer does not get this rebate.');
        }

        return $this->recorder->transaction(function () use ($actor, $rebate, $reason) {
            $rebate = TradeRebate::lockForUpdate()->findOrFail($rebate->id);
            if ($rebate->status !== 'proposed') {
                throw new DomainException('Only a rebate that is still to check can be cancelled. An issued one stays on the customer\'s account.');
            }
            $rebate->fill(['status' => 'cancelled', 'cancel_reason' => mb_substr(trim($reason), 0, 255)]);

            return $this->recorder->save($actor, $rebate, 'trade_rebate.cancelled', $reason, $rebate->branch_id);
        });
    }

    /**
     * Where a customer stands in the running period of each scheme they are on (for statements and the account page).
     *
     * @return list<array{scheme: string, period_end: string, base: int, bp: int, next: ?array{from: int, bp: int, short: int}}>
     */
    public function progress(Customer $customer, ?CarbonImmutable $day = null): array
    {
        $day ??= CarbonImmutable::today();
        $account = TradeAccount::where('customer_id', $customer->id)->whereNull('archived_at')->first();
        if (! $account) {
            return [];
        }
        $out = [];
        foreach (TradeRebateScheme::whereNull('archived_at')->orderBy('name')->get() as $scheme) {
            [$start, $end] = self::period($scheme, $day);
            if (($scheme->tier_ids && ! in_array($account->tier_id, $scheme->tier_ids, true)) || ! self::runs($scheme, $start, $end)) {
                continue;
            }
            $e = $this->earned($scheme, $customer->id, $start, $day);
            $out[] = ['scheme' => $scheme->name, 'period_end' => $end->toDateString(), 'base' => $e['base'], 'bp' => $e['bp'], 'next' => $e['next']];
        }

        return $out;
    }

    /**
     * The rebate shared over the invoices in proportion to what each added; the last one takes the rounding.
     *
     * @param  list<array{id: string, base: int}>  $invoices
     * @return array<string, int>
     */
    private function spread(int $amount, array $invoices): array
    {
        $total = array_sum(array_column($invoices, 'base'));
        $out = [];
        $left = $amount;
        foreach (array_values($invoices) as $n => $i) {
            $piece = $n === count($invoices) - 1 ? $left : (int) floor($amount * $i['base'] / max(1, $total));
            if ($piece > 0) {
                $out[$i['id']] = $piece;
                $left -= $piece;
            }
        }

        return $out;
    }

    /** @param  array<string, ?string>  $parents */
    private static function covers(TradeRebateScheme $scheme, string $productId, ?string $categoryId, array $parents): bool
    {
        if (! $scheme->product_ids && ! $scheme->category_ids) {
            return true;
        }
        if (in_array($productId, $scheme->product_ids ?? [], true)) {
            return true;
        }
        for ($c = $categoryId, $n = 0; $c && $n < 20; $c = $parents[$c] ?? null, $n++) {
            if (in_array($c, $scheme->category_ids ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    private function require(Actor $actor): void
    {
        if (! $actor->user || ! $this->authz->allowsAnywhere($actor->user, 'trade.manage')) {
            throw new AccessDenied;
        }
    }
}
