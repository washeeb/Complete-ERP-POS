<?php

namespace App\Office\Rules;

use App\Domain\Pos\CashControl;
use App\Domain\Pos\ShiftService;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Models\TillDrawerEvent;
use App\Support\Erp;
use App\Support\Money;
use App\Support\RequestMemo;
use App\Support\Ui\FinanceUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Who may open and use ShiftResource's screens, and which records they see (moved from the classic class, part 3). */
class ShiftRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('sales.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('sales.view');

        return Shift::query()->with('branch', 'till', 'vault', 'latestCorrection', 'drawerEvents')->withCount('sales')
            ->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    /**
     * The day an open shift began, when it was left open overnight (began on an earlier day in the branch's time zone, over
     * 12 hours ago, so a night shift past midnight is not flagged); null otherwise.
     */
    public static function leftOpen(Shift $r): ?string
    {
        if ($r->status !== 'open' || ! $r->opened_at || $r->opened_at->gt(now()->subHours(12))) {
            return null;
        }
        $tz = $r->branch?->timezone ?: config('app.timezone');
        $opened = $r->opened_at->copy()->setTimezone($tz);

        return $opened->toDateString() < now($tz)->toDateString() ? $opened->format('D j M') : null;
    }

    /** "Balanced", "not checked", or each check with a difference ("MTN MoMo short GH₵ 20.00"). */
    /** "Sold by Ama (12), Kofi (3)" when more than one person sold in the shift; null when only the person who opened it did. */
    public static function sellers(Shift $r): ?string
    {
        $who = RequestMemo::get("shift-sellers:{$r->id}", fn () => $r->sales()->where('status', 'posted')->groupBy('cashier_id', 'cashier_name')
            ->selectRaw('cashier_id, cashier_name, COUNT(*) AS n')->orderByDesc('n')->orderBy('cashier_name')->get());
        if ($who->isEmpty() || ($who->count() === 1 && $who[0]->cashier_id === $r->opened_by)) {
            return null;
        }

        return 'Sold by '.$who->map(fn ($s) => "{$s->cashier_name} ({$s->n})")->implode(', ');
    }

    /** What the shift sold by every payment method, and the total (cash, mobile money, card, NHIS, on account…). */
    public static function takings(Shift $r): array
    {
        $t = RequestMemo::get("shift-takings:{$r->id}", fn () => app(ShiftService::class)->takings($r));
        $m = fn (int $v) => FinanceUi::money($v);

        $refunds = collect($t['refunds'])->map(fn ($l) => "{$l['label']} {$m($l['amount_minor'])}")->implode(' · ');

        return ['total' => $m($t['total_minor']), 'lines' => trim(collect($t['lines'])->map(fn ($l) => "{$l['label']} {$m($l['amount_minor'])}")->implode(' · ')
            .($refunds !== '' ? " · returns refunded: {$refunds}" : '')) ?: null];
    }

    public static function otherSummary(Shift $r): string
    {
        $checks = $r->otherChecks();
        if ($r->isOpen() || $checks === []) {
            return '—';
        }
        $off = array_filter($checks, fn ($c) => ($c['diff'] ?? 0) !== 0);
        if ($off === []) {
            return collect($checks)->contains(fn ($c) => $c['counted'] === null) ? 'Not checked' : 'Balanced';
        }

        return collect($off)->map(fn ($c) => $c['label'].' '.($c['diff'] < 0 ? 'short ' : 'over ').self::amount($c, abs($c['diff']), $r))->implode('; ');
    }

    /** Money, or pieces for coupons. */
    private static function amount(array $check, int $value, Shift $r): string
    {
        return $check['pieces'] ? (string) $value : Money::display($value, $r->currency_code);
    }

    /** e.g. "Paid out GH₵ 45.00 (2) · Dropped GH₵ 2,000.00 · 3 no-sale opens". */
    public static function drawerSummary(Shift $r): ?string
    {
        $by = $r->drawerEvents->groupBy('kind');
        $parts = [];
        foreach (['payout' => 'Paid out', 'payin' => 'Paid in', 'drop' => 'Dropped'] as $kind => $label) {
            if ($by->has($kind)) {
                $parts[] = "{$label} ".Money::display((int) $by[$kind]->sum('amount_minor'), $r->currency_code).($by[$kind]->count() > 1 ? ' ('.$by[$kind]->count().')' : '');
            }
        }
        if ($by->has('no_sale')) {
            $parts[] = $by['no_sale']->count().' no-sale open'.($by['no_sale']->count() > 1 ? 's' : '');
        }

        return $parts ? implode(' · ', $parts) : null;
    }

    /** @return array{intro: array, sheets: array} */
    public static function reportContent(Shift $r): array
    {
        $cur = $r->currency_code;
        $m = fn (?int $v) => $v === null ? '' : Money::display($v, $cur);
        $tz = $r->branch->timezone ?: config('app.timezone');
        $at = fn ($t) => $t?->copy()->setTimezone($tz)->format('D j M Y, H:i') ?? '';

        $posted = $r->sales()->where('status', 'posted');
        $byMethod = DB::table('sale_payments')->join('sales as s', 's.id', '=', 'sale_payments.sale_id')->where('s.shift_id', $r->id)->where('s.status', 'posted')
            ->groupBy('sale_payments.method', 'sale_payments.provider')
            ->orderByRaw("CASE sale_payments.method WHEN 'cash' THEN 0 WHEN 'momo' THEN 1 ELSE 2 END")->orderBy('sale_payments.method')->orderBy('sale_payments.provider')
            ->selectRaw("sale_payments.method, sale_payments.provider, SUM(CASE WHEN s.kind = 'return' THEN 0 ELSE 1 END) AS n,
                SUM(CASE WHEN s.kind = 'return' THEN 0 ELSE sale_payments.amount_minor END) AS sold,
                -SUM(CASE WHEN s.kind = 'return' THEN sale_payments.amount_minor ELSE 0 END) AS refunded")->get();
        $sold = (int) $byMethod->sum('sold');
        $refunded = (int) $byMethod->sum('refunded');
        $total = $sold - $refunded; // the grand total: everything the shift sold, however it was paid, less returns refunded
        $sales = (clone $posted)->where('kind', 'sale')->count();
        $returns = (clone $posted)->where('kind', 'return')->count();
        $methods = $byMethod->map(fn ($p) => [(SalePayment::METHODS[$p->method] ?? $p->method).($p->provider ? ' · '.(SalePayment::MOMO_PROVIDERS[$p->provider] ?? $p->provider) : ''),
            (string) $p->n, $m((int) $p->sold), (int) $p->refunded ? $m((int) $p->refunded) : '—', $m((int) $p->sold - (int) $p->refunded)])->all();

        $counted = $r->latestCorrection?->counted_after_minor ?? $r->checked_count_minor ?? $r->counted_cash_minor;
        $overShort = $r->latestCorrection?->over_short_after_minor ?? $r->over_short_minor;
        $cash = [['Opening float', $m($r->opening_float_minor)], ['Expected in the drawer', $m($r->expected_cash_minor)], ['Counted', $m($counted)]];
        if ($r->latestCorrection) {
            $cash[] = ['Count corrected', 'from '.$m($r->latestCorrection->counted_before_minor)." by {$r->latestCorrection->corrected_by_name}: {$r->latestCorrection->reason}"];
        }
        // The notes and coins counted at the close (and the manager's recount of a vault), largest first.
        // A personal vault waiting for the manager's blind count shows no notes yet: the teller's count would give it away.
        $blind = $r->vault_id && ! $r->checked_at;
        $counts = $blind ? [] : array_filter(['teller' => $r->counted_denoms, 'manager' => $r->checked_denoms]);
        $notes = CashControl::breakdown($cur, $counts);
        $both = isset($counts['teller'], $counts['manager']);
        $noteRows = array_map(fn ($d) => array_merge([$d['label']], ...array_map(fn ($who) => [(string) $d['pieces'][$who], $m($d['amounts'][$who])], array_keys($counts))), $notes);
        $noteFoot = array_merge(['Total'], ...array_map(fn ($who) => [(string) array_sum(array_column(array_column($notes, 'pieces'), $who)),
            $m(array_sum(array_column(array_column($notes, 'amounts'), $who)))], array_keys($counts)));
        $noteHeads = array_merge(['Note or coin'], ...array_map(fn ($who) => $both ? [ucfirst($who).' pieces', ucfirst($who).' amount'] : ['Pieces', 'Amount'], array_keys($counts)));
        $noteTitle = match (true) {
            $both => 'Notes and coins: counted at the close and recounted by the manager',
            isset($counts['manager']) => 'Notes and coins recounted by the manager',
            default => 'Notes and coins counted at the close',
        }.($r->latestCorrection ? ' (before the count was corrected)' : '');
        $v = fn (array $c, ?int $x) => $x === null ? '' : ($c['pieces'] ? (string) $x : $m($x));
        $checks = array_map(fn ($c) => [$c['label'], $v($c, $c['expected']), $c['counted'] === null ? 'not checked' : $v($c, $c['counted']),
            $v($c, $c['diff'])], $r->otherChecks());
        $drawer = $r->drawerEvents()->with('account')->orderBy('occurred_at')->get()->map(fn (TillDrawerEvent $e) => [$e->occurred_at->copy()->setTimezone($tz)->format('H:i'),
            TillDrawerEvent::KINDS[$e->kind] ?? $e->kind, $e->kind === 'no_sale' ? '' : $m($e->amount_minor),
            trim(($e->account?->name ? $e->account->name.': ' : '').($e->reason ?? '').($e->payee ? " (paid to {$e->payee})" : '')), $e->user_name, $e->approved_by_name ?? ''])->all();
        $coupons = (clone $posted)->where('kind', 'sale')->whereNotNull('coupon_code')->groupBy('coupon_code')->selectRaw('coupon_code, COUNT(*) AS n, SUM(discount_minor) AS d')->toBase()->get()
            ->map(fn ($c) => ["Coupon {$c->coupon_code}", (string) $c->n, $m((int) $c->d)])->all();

        $branch = $r->branch;
        $entity = $branch->legalEntity;
        $sellers = self::sellers($r);
        $intro = [
            // The branch under the company (and its own company when it belongs to another one in the group).
            'branch' => implode(' · ', array_filter([$entity && ! $entity->is_primary ? $entity->name : null, "{$branch->name} ({$branch->code})", $branch->address,
                $branch->phone ? "Tel {$branch->phone}" : null])),
            'tiles' => [
                ['label' => 'Grand total sold', 'value' => $m($total)],
                ['label' => 'Sales', 'value' => (string) $sales],
                ['label' => 'Average sale', 'value' => $sales ? $m(intdiv($sold, $sales)) : '—'],
                ['label' => 'Returns refunded', 'value' => $returns ? $m($refunded)." ({$returns})" : '—', 'tone' => $returns ? 'warn' : null],
                ['label' => 'Cash expected', 'value' => $r->expected_cash_minor === null ? '—' : $m($r->expected_cash_minor)],
                ['label' => 'Cash counted', 'value' => $counted === null ? '—' : $m($counted)],
                ['label' => 'Over / short', 'value' => $overShort === null ? '—' : $m($overShort),
                    'tone' => $overShort === null ? null : ($overShort < 0 ? 'bad' : ($overShort > 0 ? 'warn' : 'good'))],
                ['label' => 'Opening float', 'value' => $m($r->opening_float_minor)],
            ],
            'facts' => array_filter([
                'Till' => "{$branch->code} · {$r->till->code}".($r->shift_name ? " · {$r->shift_name}" : ''),
                'Teller' => $r->opened_by_name,
                'Opened' => $at($r->opened_at),
                'Closed' => $r->closed_at ? $at($r->closed_at).($r->closed_by_name ? " by {$r->closed_by_name}" : '') : 'still open',
                'Sold by' => $sellers ? substr($sellers, strlen('Sold by ')) : null,
                'Counted by' => $r->checked_at ? "{$r->checked_by_name} (manager)" : null,
                'Vault' => $r->vault?->name,
                'Note' => $r->close_note,
            ]),
            'sign' => ["Teller: {$r->opened_by_name}", 'Checked by (manager)', 'Date'],
        ];
        $sheets = [
            ['title' => 'Sales by payment method', 'headings' => ['Method', 'Payments', 'Sold', 'Refunded', 'Net'], 'rows' => $methods, 'numeric' => [1, 2, 3, 4],
                'foot' => ['Grand total', (string) $byMethod->sum('n'), $m($sold), $refunded ? $m($refunded) : '—', $m($total)]],
            ['title' => 'Cash drawer', 'headings' => ['', 'Amount'], 'rows' => $cash, 'numeric' => [1],
                'foot' => ['Over / short', $overShort === null ? '—' : $m($overShort)]],
            ['title' => $noteTitle, 'headings' => $noteHeads, 'rows' => $noteRows, 'numeric' => range(1, count($noteHeads) - 1),
                'foot' => $noteFoot, 'skip_empty' => true],
            ['title' => 'Mobile money, card, vouchers and coupons check', 'headings' => ['Check', 'Expected', 'Entered at close', 'Over / short'], 'rows' => $checks,
                'numeric' => [1, 2, 3], 'skip_empty' => true],
            ['title' => 'Drawer: expenses paid out, pay-ins, cash drops, no-sale opens', 'headings' => ['Time', 'What', 'Amount', 'Details', 'By', 'Approved by'], 'rows' => $drawer,
                'numeric' => [2], 'skip_empty' => true],
            ['title' => 'Coupons used (discount given)', 'headings' => ['Coupon', 'Sales', 'Discount on those sales'], 'rows' => $coupons, 'numeric' => [1, 2], 'skip_empty' => true],
        ];

        return ['intro' => $intro, 'sheets' => $sheets];
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    /** The classic framework's default. */
    public static function canView(Model $record): bool
    {
        return true;
    }

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
