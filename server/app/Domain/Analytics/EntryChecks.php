<?php

namespace App\Domain\Analytics;

use App\Domain\Messaging\PhonePush;
use App\Domain\Org\OwnLists;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\EntryFinding;
use App\Models\RoleAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\BellNotice;
use App\Security\Authorizer;
use App\Support\Money;
use App\Support\NotifyPrefs;
use App\Support\Qty;
use App\Support\Settings;
use App\Support\Words;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Entry checks (owner 2026-12-04: "can the AI scrutinize entries made on the system? short falls, suspicious entries
 * among others"). Fixed rules over the entries themselves find what deserves a second look: till shifts short or over,
 * refunds without a receipt or soon after the sale, large discounts, kitchen voids, stock adjustments and count
 * differences, stock below zero, expired batches sold, sales out of hours, backdated journals, many reversals, and a
 * document entered and approved by the same person. No AI is needed to find them; the AI only explains and ranks them
 * (EntryCheckAdvisor). A finding is a reason to look, never proof; someone marks it checked (a real problem) or fine.
 *
 * Seen by whoever holds insights.entry_checks, unless the owner switched that person off (users.entry_checks_off);
 * Owner and Superadmin always see it. Branch-bound people see their branches' findings.
 */
final class EntryChecks
{
    public const AREAS = ['cash' => 'Cash', 'refunds' => 'Voids, refunds and discounts', 'stock' => 'Stock', 'timing' => 'Timing and edits'];

    /** check => [area, label] */
    public const CHECKS = [
        'short_shift' => ['cash', 'Till shift short'],
        'over_shift' => ['cash', 'Till shift over'],
        'often_short' => ['cash', 'Often short'],
        'no_sales' => ['cash', 'Drawer opened without a sale'],
        'payout_unapproved' => ['cash', 'Paid out without approval'],
        'no_receipt_refund' => ['refunds', 'Refund without a receipt'],
        'quick_refund' => ['refunds', 'Refund soon after the sale'],
        'big_discount' => ['refunds', 'Large discount'],
        'kitchen_voids' => ['refunds', 'Many kitchen voids'],
        'till_pattern' => ['refunds', 'Unusual till pattern'],
        'big_adjustment' => ['stock', 'Large stock adjustment'],
        'count_difference' => ['stock', 'Large count difference'],
        'negative_stock' => ['stock', 'Stock below zero'],
        'expired_sold' => ['stock', 'Expired batch sold'],
        'out_of_hours' => ['timing', 'Sales out of hours'],
        'backdated' => ['timing', 'Backdated journal'],
        'reversals' => ['timing', 'Many reversals'],
        'self_approved' => ['timing', 'Entered and approved by the same person'],
    ];

    public const SEVERITY = ['high' => 'High', 'warning' => 'Look at', 'info' => 'For information'];

    /** Fixed counts behind the patterns: a pattern needs repetition, one event is not one. */
    public const OFTEN_SHORT = 3; // short shifts by one person in a month

    public const NO_SALES = 5; // drawer opened without a sale in one shift

    public const QUICK_REFUND_MINUTES = 30;

    public const KITCHEN_VOIDS = 5; // by one person in a day

    public const REVERSALS = 3; // journals reversed by one person in a month

    public const BACKDATED_DAYS = 7;

    public function __construct(private readonly Recorder $recorder, private readonly Settings $settings, private readonly Authorizer $authz) {}

    // ------------------------------------------------------------------------------------------------ who sees it

    /** Owner and Superadmin always; others with the permission unless switched off. */
    public function canSee(User $user): bool
    {
        if (self::alwaysOn($user)) {
            return true;
        }

        return ! $user->entry_checks_off && $this->authz->allowsAnywhere($user, 'insights.entry_checks');
    }

    /** @return list<string>|null branches whose findings this person sees (null = all) */
    public function branchIds(User $user): ?array
    {
        return self::alwaysOn($user) ? null : $this->authz->branchIds($user, 'insights.entry_checks');
    }

    public static function alwaysOn(User $user): bool
    {
        return RoleAssignment::withoutGlobalScopes()->where('user_id', $user->id)->active()
            ->whereHas('role', fn ($q) => $q->withoutGlobalScopes()->whereIn('key', ['owner', 'superadmin']))->exists();
    }

    /** Owner or Superadmin switches one person in or out (never Owner or Superadmin themselves). */
    public function setAccess(Actor $actor, User $user, bool $on): User
    {
        if (! $actor->user || ! self::alwaysOn($actor->user)) {
            throw new DomainException('Only the owner or SyncLytics support chooses who sees Check entries.');
        }
        if ($user->tenant_id !== $actor->tenantId) {
            throw new DomainException('That person is not in this company.');
        }
        if (self::alwaysOn($user)) {
            throw new DomainException('The owner and SyncLytics support always see Check entries.');
        }
        $user->entry_checks_off = ! $on;

        return $this->recorder->save($actor, $user, $on ? 'entry_checks.access_on' : 'entry_checks.access_off');
    }

    // ------------------------------------------------------------------------------------------------ running

    /**
     * Look at the last $days days (7 by default: offline tills send late) and add what is new. A finding already there
     * keeps its review; an open one gets the latest figures.
     *
     * @return array{new: int, open: int}
     */
    public function run(string $tenantId, int $days = 7, ?CarbonImmutable $now = null): array
    {
        $tenant = Tenant::findOrFail($tenantId);
        $tz = $tenant->timezone ?: 'UTC';
        $now ??= CarbonImmutable::now($tz);
        $from = $now->setTimezone($tz)->startOfDay()->subDays($days)->utc();
        $to = $now->utc()->addMinutes(5); // a till clock a little ahead, and timestamps rounded up to the second
        $c = ['tenant' => $tenantId, 'tz' => $tz, 'cur' => $tenant->currency_code ?: 'GHS', 'from' => $from, 'to' => $to,
            'cash_off' => max(1, (int) $this->settings->get('checks.cash_off_minor', $tenantId)),
            'discount_pct' => (int) $this->settings->get('checks.discount_pct', $tenantId),
            'stock_value' => max(1, (int) $this->settings->get('checks.stock_value_minor', $tenantId)),
            'night_from' => (int) $this->settings->get('checks.night_from', $tenantId), 'night_to' => (int) $this->settings->get('checks.night_to', $tenantId)];

        $found = [...$this->cash($c), ...$this->refunds($c), ...$this->stock($c), ...$this->timing($c)];

        $new = 0;
        $actor = Actor::system($tenantId, 'Entry checks', 'system');
        $this->recorder->transaction(function () use ($tenantId, $found, &$new, $actor) {
            foreach ($found as $f) {
                $f['area'] = self::CHECKS[$f['check']][0];
                $row = EntryFinding::where('tenant_id', $tenantId)->where('fingerprint', $f['fingerprint'])->first();
                if (! $row) {
                    (new EntryFinding)->forceFill($f + ['tenant_id' => $tenantId, 'status' => 'open', 'data' => []])->save();
                    $new++;
                } elseif ($row->status === 'open') {
                    $row->forceFill(array_intersect_key($f, array_flip(['severity', 'title', 'detail', 'amount_minor', 'data', 'user_name'])))->save();
                }
            }
            if ($new > 0) {
                $this->recorder->audit->record($actor, 'entry_checks.run', 'entry_findings', [], Words::count($new, 'new finding'));
            }
        });

        return ['new' => $new, 'open' => EntryFinding::where('tenant_id', $tenantId)->where('status', 'open')->count()];
    }

    /** Someone has looked: checked (a real problem, note what was done) or fine (nothing wrong). */
    public function review(Actor $actor, EntryFinding $finding, string $status, ?string $note = null): EntryFinding
    {
        if (! in_array($status, ['checked', 'fine'], true)) {
            throw new DomainException('Mark it as checked or as fine.');
        }
        if ($finding->status !== 'open') {
            throw new DomainException('Someone has already looked at this one.');
        }
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null;
        if ($status === 'checked' && $note === null) {
            throw new DomainException('Say what was found or done, so the next person knows.');
        }
        if ($actor->user && $finding->user_id === $actor->user->id && ! self::alwaysOn($actor->user)) {
            throw new DomainException('This finding is about your own entry: someone else marks it.');
        }
        $finding->forceFill(['status' => $status, 'reviewed_by_name' => $actor->name, 'review_note' => $note, 'reviewed_at' => now()]);

        return $this->recorder->transaction(function () use ($actor, $finding, $status) {
            $finding->save();
            $this->recorder->audit->record($actor, "entry_finding.{$status}", $finding, ['status' => ['open', $status]], $finding->review_note, $finding->branch_id);
            $this->recorder->outbox->publish($actor, $finding, "entry_finding.{$status}", ['check' => $finding->check]);

            return $finding;
        });
    }

    /**
     * The morning summary on the bell: to each person who sees Check entries, the findings added since $since in the
     * branches they see, by area. Nothing new for someone = nothing sent to them.
     *
     * @return int people told
     */
    public function digest(string $tenantId, CarbonImmutable $since): int
    {
        $new = EntryFinding::where('tenant_id', $tenantId)->where('status', 'open')->where('created_at', '>=', $since->utc())->get(['area', 'severity', 'branch_id']);
        if ($new->isEmpty()) {
            return 0;
        }
        $told = 0;
        foreach (User::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('is_active', true)->whereNull('archived_at')->get() as $u) {
            if (! $this->canSee($u) || ! NotifyPrefs::wants($u, 'checks')) {
                continue;
            }
            $ids = $this->branchIds($u);
            $mine = $ids === null ? $new : $new->filter(fn ($f) => $f->branch_id !== null && in_array($f->branch_id, $ids, true));
            if ($mine->isEmpty()) {
                continue;
            }
            $high = $mine->where('severity', 'high')->count();
            $parts = $mine->groupBy('area')->map(fn ($g, $a) => count($g).' '.mb_strtolower(self::AREAS[$a] ?? $a))->values()->implode(', ');
            $title = $mine->count().' new entr'.($mine->count() === 1 ? 'y' : 'ies').' to check'.($high ? " ({$high} high)" : '');
            BellNotice::send($u, $title, "{$parts}. A reason to look, not proof.", '/office/entry-checks?status=open', 'Check entries');
            app(PhonePush::class)->send(new EloquentCollection([$u]), $title, $parts, '/office/entry-checks?status=open', 'checks');
            $told++;
        }

        return $told;
    }

    // ------------------------------------------------------------------------------------------------ the checks

    private function money(array $c, int $minor): string
    {
        return Money::display($minor, $c['cur']);
    }

    private function local(array $c, $utc): string
    {
        return CarbonImmutable::parse($utc, 'UTC')->setTimezone($c['tz'])->format('D j M, H:i');
    }

    /** Till shifts short or over, a person often short, the drawer opened without a sale, money paid out unapproved. */
    private function cash(array $c): array
    {
        $out = [];
        $shifts = DB::table('shifts')->where('tenant_id', $c['tenant'])->where('status', 'closed')
            ->where('closed_at', '>=', $c['from'])->where('closed_at', '<', $c['to'])->whereRaw('ABS(over_short_minor) >= ?', [$c['cash_off']])
            ->get(['id', 'branch_id', 'closed_by', 'closed_by_name', 'opened_by_name', 'closed_at', 'over_short_minor', 'expected_cash_minor', 'counted_cash_minor', 'close_note', 'shift_name']);
        foreach ($shifts as $s) {
            $short = $s->over_short_minor < 0;
            $off = abs((int) $s->over_short_minor);
            $out[] = ['check' => $short ? 'short_shift' : 'over_shift', 'severity' => $short ? ($off >= 5 * $c['cash_off'] ? 'high' : 'warning') : 'info',
                'fingerprint' => "shift:{$s->id}", 'branch_id' => $s->branch_id, 'subject_type' => 'shift', 'subject_id' => $s->id,
                'user_id' => $s->closed_by, 'user_name' => $s->closed_by_name, 'occurred_at' => $s->closed_at, 'amount_minor' => $off,
                'title' => ($short ? 'Short by ' : 'Over by ').$this->money($c, $off).' at the close of '.($s->shift_name ?: 'a shift'),
                'detail' => 'Expected '.$this->money($c, (int) $s->expected_cash_minor).', counted '.$this->money($c, (int) $s->counted_cash_minor)
                    .($s->close_note ? ". Note at close: \"{$s->close_note}\"" : '. No note at close.')
                    .($short ? ' Compare the receipts, paid-outs and drops of the shift.' : ' Money over can mean a sale not rung up.'),
                'data' => ['closed' => $this->local($c, $s->closed_at)]];
        }

        $month = CarbonImmutable::now($c['tz'])->startOfMonth();
        $often = DB::table('shifts')->where('tenant_id', $c['tenant'])->where('status', 'closed')->where('closed_at', '>=', $month->utc())
            ->where('over_short_minor', '<=', -$c['cash_off'])->whereNotNull('closed_by')
            ->groupBy('closed_by')->havingRaw('COUNT(*) >= ?', [self::OFTEN_SHORT])
            ->selectRaw('closed_by, MAX(closed_by_name) AS name, COUNT(*) AS n, -SUM(over_short_minor) AS total, MAX(closed_at) AS last, MAX(branch_id::text) AS branch_id')->get();
        foreach ($often as $o) {
            $out[] = ['check' => 'often_short', 'severity' => 'high', 'fingerprint' => "often_short:{$o->closed_by}:{$month->format('Y-m')}",
                'branch_id' => $o->branch_id, 'subject_type' => 'user', 'subject_id' => $o->closed_by, 'user_id' => $o->closed_by, 'user_name' => $o->name,
                'occurred_at' => $o->last, 'amount_minor' => (int) $o->total,
                'title' => "{$o->n} short shifts this month, ".$this->money($c, (int) $o->total).' in all',
                'detail' => 'A repeated shortfall by the same person is worth a talk and a closer look at their shifts (receipts, refunds, paid-outs).'];
        }

        $noSales = DB::table('till_drawer_events as e')->join('shifts as s', 's.id', '=', 'e.shift_id')->where('e.tenant_id', $c['tenant'])->where('e.kind', 'no_sale')
            ->where('e.occurred_at', '>=', $c['from'])->where('e.occurred_at', '<', $c['to'])
            ->groupBy('e.shift_id', 'e.user_id')->havingRaw('COUNT(*) >= ?', [self::NO_SALES])
            ->selectRaw('e.shift_id, e.user_id, MAX(e.user_name) AS name, MAX(e.branch_id::text) AS branch_id, COUNT(*) AS n, MAX(e.occurred_at) AS last')->get();
        foreach ($noSales as $n) {
            $out[] = ['check' => 'no_sales', 'severity' => $n->n >= 2 * self::NO_SALES ? 'high' : 'warning', 'fingerprint' => "no_sales:{$n->shift_id}:{$n->user_id}",
                'branch_id' => $n->branch_id, 'subject_type' => 'shift', 'subject_id' => $n->shift_id, 'user_id' => $n->user_id, 'user_name' => $n->name,
                'occurred_at' => $n->last, 'amount_minor' => null,
                'title' => "Drawer opened {$n->n} times without a sale in one shift",
                'detail' => 'Opening the drawer with no sale is how cash can leave unseen. Check the reasons given and the shift\'s count.'];
        }

        $payouts = DB::table('till_drawer_events')->where('tenant_id', $c['tenant'])->where('kind', 'payout')->whereNull('approved_by')
            ->where('amount_minor', '>=', $c['cash_off'])->where('occurred_at', '>=', $c['from'])->where('occurred_at', '<', $c['to'])
            ->get(['id', 'branch_id', 'user_id', 'user_name', 'amount_minor', 'payee', 'reason', 'occurred_at']);
        foreach ($payouts as $p) {
            $out[] = ['check' => 'payout_unapproved', 'severity' => 'warning', 'fingerprint' => "payout:{$p->id}", 'branch_id' => $p->branch_id,
                'subject_type' => 'till_drawer_event', 'subject_id' => $p->id, 'user_id' => $p->user_id, 'user_name' => $p->user_name,
                'occurred_at' => $p->occurred_at, 'amount_minor' => (int) $p->amount_minor,
                'title' => $this->money($c, (int) $p->amount_minor).' paid out of the till without approval',
                'detail' => trim(($p->payee ? "To {$p->payee}. " : '').($p->reason ? "Reason: {$p->reason}. " : '')).' Ask for the receipt.'];
        }

        return $out;
    }

    /** Refunds without a receipt or soon after the sale, large discounts, kitchen voids, cashiers with an unusual pattern. */
    private function refunds(array $c): array
    {
        $out = [];
        $base = fn () => DB::table('sales as r')->where('r.tenant_id', $c['tenant'])->where('r.status', 'posted')->where('r.kind', 'return')
            ->where('r.occurred_at', '>=', $c['from'])->where('r.occurred_at', '<', $c['to']);
        foreach ($base()->whereNull('r.original_sale_id')->get(['r.id', 'r.branch_id', 'r.cashier_id', 'r.cashier_name', 'r.receipt_no', 'r.total_minor', 'r.occurred_at', 'r.return_reason']) as $r) {
            $v = abs((int) $r->total_minor);
            $out[] = ['check' => 'no_receipt_refund', 'severity' => $v >= $c['cash_off'] * 5 ? 'high' : 'warning', 'fingerprint' => "refund:{$r->id}",
                'branch_id' => $r->branch_id, 'subject_type' => 'sale', 'subject_id' => $r->id, 'user_id' => $r->cashier_id, 'user_name' => $r->cashier_name,
                'occurred_at' => $r->occurred_at, 'amount_minor' => $v,
                'title' => $this->money($c, $v)." refunded without a receipt ({$r->receipt_no})",
                'detail' => ($r->return_reason ? "Reason given: \"{$r->return_reason}\". " : 'No reason given. ').'Check that the goods came back to the shelf.'];
        }
        $quick = $base()->join('sales as o', 'o.id', '=', 'r.original_sale_id')
            ->whereRaw('r.occurred_at - o.occurred_at <= make_interval(mins => ?)', [self::QUICK_REFUND_MINUTES])->whereColumn('r.cashier_id', 'o.cashier_id')
            ->get(['r.id', 'r.branch_id', 'r.cashier_id', 'r.cashier_name', 'r.receipt_no', 'r.total_minor', 'r.occurred_at', 'o.receipt_no as original', 'o.occurred_at as sold_at']);
        foreach ($quick as $r) {
            $v = abs((int) $r->total_minor);
            $mins = max(0, (int) round((strtotime($r->occurred_at) - strtotime($r->sold_at)) / 60));
            $out[] = ['check' => 'quick_refund', 'severity' => 'warning', 'fingerprint' => "quick_refund:{$r->id}", 'branch_id' => $r->branch_id,
                'subject_type' => 'sale', 'subject_id' => $r->id, 'user_id' => $r->cashier_id, 'user_name' => $r->cashier_name, 'occurred_at' => $r->occurred_at, 'amount_minor' => $v,
                'title' => $this->money($c, $v)." refunded {$mins} min after the sale, by the same cashier ({$r->original})",
                'detail' => 'A sale refunded at once by the person who rang it up can hide cash kept back. Ask whether the customer was there.'];
        }

        $pct = max(1, $c['discount_pct']);
        $discounts = DB::table('sales')->where('tenant_id', $c['tenant'])->where('status', 'posted')->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '<>', 'return'))
            ->where('occurred_at', '>=', $c['from'])->where('occurred_at', '<', $c['to'])->where('discount_minor', '>=', $c['cash_off'])
            ->whereRaw('discount_minor * 100 > ? * (total_minor + discount_minor)', [$pct])
            ->get(['id', 'branch_id', 'cashier_id', 'cashier_name', 'receipt_no', 'total_minor', 'discount_minor', 'discount_approved_by_name', 'coupon_code', 'occurred_at']);
        foreach ($discounts as $d) {
            $share = (int) round(100 * $d->discount_minor / max(1, $d->total_minor + $d->discount_minor));
            $out[] = ['check' => 'big_discount', 'severity' => $d->discount_approved_by_name || $d->coupon_code ? 'info' : 'warning', 'fingerprint' => "discount:{$d->id}",
                'branch_id' => $d->branch_id, 'subject_type' => 'sale', 'subject_id' => $d->id, 'user_id' => $d->cashier_id, 'user_name' => $d->cashier_name,
                'occurred_at' => $d->occurred_at, 'amount_minor' => (int) $d->discount_minor,
                'title' => "{$share} % discount (".$this->money($c, (int) $d->discount_minor).") on {$d->receipt_no}",
                'detail' => $d->discount_approved_by_name ? "Approved at the till by {$d->discount_approved_by_name}." : ($d->coupon_code ? "Coupon {$d->coupon_code}." : 'Nobody approved it at the till.')];
        }

        $voids = DB::table('dining_order_items as i')->join('dining_orders as o', 'o.id', '=', 'i.dining_order_id')->where('o.tenant_id', $c['tenant'])
            ->where('i.status', 'void')->where('i.added_at', '>=', $c['from'])->where('i.added_at', '<', $c['to'])->whereNotNull('i.voided_by_name')
            ->groupBy('i.voided_by_name', DB::raw("((i.added_at AT TIME ZONE 'UTC') AT TIME ZONE '{$this->zone($c)}')::date"))
            ->havingRaw('COUNT(*) >= ?', [self::KITCHEN_VOIDS])
            ->selectRaw("i.voided_by_name AS name, ((i.added_at AT TIME ZONE 'UTC') AT TIME ZONE '{$this->zone($c)}')::date AS day, COUNT(*) AS n, MAX(i.added_at) AS last, MAX(o.branch_id::text) AS branch_id")->get();
        foreach ($voids as $v) {
            $out[] = ['check' => 'kitchen_voids', 'severity' => 'warning', 'fingerprint' => "kitchen_voids:{$v->name}:{$v->day}", 'branch_id' => $v->branch_id,
                'subject_type' => null, 'subject_id' => null, 'user_id' => null, 'user_name' => $v->name, 'occurred_at' => $v->last, 'amount_minor' => null,
                'title' => "{$v->n} kitchen items voided in one day ({$v->day})",
                'detail' => 'Voids after an order is sent can hide food served and paid in cash. Compare with the bills and the kitchen.'];
        }

        $month = CarbonImmutable::now($c['tz'])->startOfMonth();
        foreach (app(LossPrevention::class)->cashiers($c['tenant'], CarbonImmutable::now($c['tz'])->subDays(30), CarbonImmutable::now($c['tz'])->addDay()) as $p) {
            if (($p['risk'] ?? 0) >= 50) {
                $out[] = ['check' => 'till_pattern', 'severity' => $p['risk'] >= 75 ? 'high' : 'warning', 'fingerprint' => "till_pattern:{$p['user_id']}:{$month->format('Y-m')}",
                    'branch_id' => null, 'subject_type' => 'user', 'subject_id' => $p['user_id'], 'user_id' => $p['user_id'], 'user_name' => $p['name'],
                    'occurred_at' => now(), 'amount_minor' => null, 'title' => "Unusual till pattern (score {$p['risk']} of 100)",
                    'detail' => 'Last 30 days, compared with the other cashiers: '.implode(', ', $p['flags']).'.', 'data' => ['flags' => $p['flags']]];
            }
        }

        return $out;
    }

    /** Large stock adjustments and count differences, stock below zero, expired batches sold. */
    private function stock(array $c): array
    {
        $out = [];
        foreach (DB::table('stock_adjustments')->where('tenant_id', $c['tenant'])->where('status', 'posted')->where('posted_at', '>=', $c['from'])->where('posted_at', '<', $c['to'])
            ->whereRaw('ABS(value_minor) >= ?', [$c['stock_value']])->get(['id', 'number', 'branch_id', 'reason_code', 'note', 'value_minor', 'created_by_name', 'posted_by_name', 'posted_at']) as $a) {
            $v = abs((int) $a->value_minor);
            $out[] = ['check' => 'big_adjustment', 'severity' => $v >= 5 * $c['stock_value'] ? 'high' : 'warning', 'fingerprint' => "adjustment:{$a->id}",
                'branch_id' => $a->branch_id, 'subject_type' => 'stock_adjustment', 'subject_id' => $a->id, 'user_id' => null, 'user_name' => $a->created_by_name,
                'occurred_at' => $a->posted_at, 'amount_minor' => $v,
                'title' => "Stock adjustment {$a->number} worth ".$this->money($c, $v),
                'detail' => 'Reason: '.($a->reason_code ? OwnLists::label('adjustment_reasons', $a->reason_code) : 'none').($a->note ? " — \"{$a->note}\"" : '').". Entered by {$a->created_by_name}, posted by {$a->posted_by_name}."];
        }
        foreach (DB::table('stock_counts')->where('tenant_id', $c['tenant'])->where('status', 'posted')->where('posted_at', '>=', $c['from'])->where('posted_at', '<', $c['to'])
            ->whereRaw('ABS(variance_value_minor) >= ?', [$c['stock_value']])->get(['id', 'number', 'branch_id', 'variance_value_minor', 'submitted_by_name', 'posted_by_name', 'posted_at']) as $s) {
            $v = (int) $s->variance_value_minor;
            $out[] = ['check' => 'count_difference', 'severity' => $v < 0 && abs($v) >= 5 * $c['stock_value'] ? 'high' : 'warning', 'fingerprint' => "count:{$s->id}",
                'branch_id' => $s->branch_id, 'subject_type' => 'stock_count', 'subject_id' => $s->id, 'user_id' => null, 'user_name' => $s->submitted_by_name,
                'occurred_at' => $s->posted_at, 'amount_minor' => abs($v),
                'title' => "Stock count {$s->number}: ".($v < 0 ? 'short by ' : 'over by ').$this->money($c, abs($v)),
                'detail' => 'Look at the lines with the biggest differences and the reasons given for them.'];
        }
        foreach (DB::table('stock_levels as l')->join('products as p', 'p.id', '=', 'l.product_id')->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')
            ->where('l.tenant_id', $c['tenant'])->where('l.on_hand', '<=', -1000) // at least one whole unit (on_hand is in thousandths): less is rounding->where('p.track_stock', true)->limit(200)
            ->get(['l.product_id', 'l.warehouse_id', 'l.on_hand', 'p.name', 'p.sku', 'w.name as warehouse', 'w.branch_id']) as $l) {
            $out[] = ['check' => 'negative_stock', 'severity' => 'info', 'fingerprint' => "negative:{$l->warehouse_id}:{$l->product_id}:".CarbonImmutable::now($c['tz'])->format('Y-m'),
                'branch_id' => $l->branch_id, 'subject_type' => 'product', 'subject_id' => $l->product_id, 'user_id' => null, 'user_name' => null,
                'occurred_at' => now(), 'amount_minor' => null,
                'title' => "{$l->name} shows ".Qty::format((int) $l->on_hand)." at {$l->warehouse}",
                'detail' => 'Sold more than was received: a delivery not entered, a wrong product rung up, or stock counted wrongly. Count it.'];
        }
        foreach (DB::table('stock_movements as m')->join('stock_batches as b', 'b.id', '=', 'm.batch_id')->join('products as p', 'p.id', '=', 'm.product_id')
            ->where('m.tenant_id', $c['tenant'])->where('m.type', 'sale')->where('m.occurred_at', '>=', $c['from'])->where('m.occurred_at', '<', $c['to'])
            ->whereRaw("b.expires_on < ((m.occurred_at AT TIME ZONE 'UTC') AT TIME ZONE '{$this->zone($c)}')::date")
            ->get(['m.id', 'm.branch_id', 'm.actor_id', 'm.actor_name', 'm.source_id', 'm.occurred_at', 'p.name', 'b.batch_no', 'b.expires_on']) as $m) {
            $out[] = ['check' => 'expired_sold', 'severity' => 'high', 'fingerprint' => "expired:{$m->id}", 'branch_id' => $m->branch_id,
                'subject_type' => 'sale', 'subject_id' => $m->source_id, 'user_id' => $m->actor_id, 'user_name' => $m->actor_name, 'occurred_at' => $m->occurred_at, 'amount_minor' => null,
                'title' => "{$m->name} sold from batch {$m->batch_no}, which expired on {$m->expires_on}",
                'detail' => 'Take the rest of the batch off the shelf, and check whether the customer should be called back.'];
        }

        return $out;
    }

    /** Sales out of hours, backdated journals, many reversals, documents entered and approved by the same person. */
    private function timing(array $c): array
    {
        $out = [];
        $zone = $this->zone($c);
        $hour = "EXTRACT(HOUR FROM (occurred_at AT TIME ZONE 'UTC') AT TIME ZONE '{$zone}')";
        [$a, $b] = [$c['night_from'], $c['night_to']];
        if ($a !== $b) {
            $night = $a > $b ? "({$hour} >= {$a} OR {$hour} < {$b})" : "({$hour} >= {$a} AND {$hour} < {$b})";
            $day = "((occurred_at AT TIME ZONE 'UTC') AT TIME ZONE '{$zone}' - make_interval(hours => {$b}))::date"; // a night belongs to the day it began
            foreach (DB::table('sales')->where('tenant_id', $c['tenant'])->where('status', 'posted')->where('occurred_at', '>=', $c['from'])->where('occurred_at', '<', $c['to'])
                ->whereRaw($night)->groupBy('branch_id', DB::raw($day))
                ->selectRaw("branch_id, {$day} AS day, COUNT(*) AS n, SUM(total_minor) AS total, MIN(occurred_at) AS first, string_agg(DISTINCT cashier_name, ', ') AS who")->get() as $n) {
                $out[] = ['check' => 'out_of_hours', 'severity' => 'warning', 'fingerprint' => "night:{$n->branch_id}:{$n->day}", 'branch_id' => $n->branch_id,
                    'subject_type' => null, 'subject_id' => null, 'user_id' => null, 'user_name' => $n->who, 'occurred_at' => $n->first, 'amount_minor' => (int) $n->total,
                    'title' => Words::count($n->n, 'sale')." out of hours on the night of {$n->day}, ".$this->money($c, (int) $n->total),
                    'detail' => "From {$this->local($c, $n->first)}, by {$n->who}. Fine if the branch was open late; otherwise ask why."];
            }
        }

        foreach (DB::table('journal_entries')->where('tenant_id', $c['tenant'])->where('kind', 'manual')->where('created_at', '>=', $c['from'])->where('created_at', '<', $c['to'])
            ->whereRaw('entry_date < (created_at::date - ?::int)', [self::BACKDATED_DAYS])->get(['id', 'number', 'entry_date', 'memo', 'total_minor', 'posted_by_name', 'created_at']) as $j) {
            $days = (int) floor((strtotime(substr((string) $j->created_at, 0, 10)) - strtotime((string) $j->entry_date)) / 86400);
            $out[] = ['check' => 'backdated', 'severity' => $days > 31 ? 'warning' : 'info', 'fingerprint' => "backdated:{$j->id}", 'branch_id' => null,
                'subject_type' => 'journal_entry', 'subject_id' => $j->id, 'user_id' => null, 'user_name' => $j->posted_by_name, 'occurred_at' => $j->created_at,
                'amount_minor' => (int) $j->total_minor, 'title' => "Journal {$j->number} dated {$j->entry_date}, entered {$days} days later",
                'detail' => ($j->memo ? "\"{$j->memo}\". " : '').'Entries dated in the past change figures already reported. Check it was agreed.'];
        }

        $month = CarbonImmutable::now($c['tz'])->startOfMonth();
        foreach (DB::table('journal_entries')->where('tenant_id', $c['tenant'])->whereNotNull('reverses_id')->where('created_at', '>=', $month->utc())
            ->whereNotNull('posted_by_name')->groupBy('posted_by_name')->havingRaw('COUNT(*) >= ?', [self::REVERSALS])
            ->selectRaw('posted_by_name AS name, COUNT(*) AS n, MAX(created_at) AS last')->get() as $r) {
            $out[] = ['check' => 'reversals', 'severity' => 'info', 'fingerprint' => "reversals:{$r->name}:{$month->format('Y-m')}", 'branch_id' => null,
                'subject_type' => null, 'subject_id' => null, 'user_id' => null, 'user_name' => $r->name, 'occurred_at' => $r->last, 'amount_minor' => null,
                'title' => "{$r->n} journals reversed this month by the same person",
                'detail' => 'Many reversals can be honest corrections or a sign of entries being reworked. Look at what was reversed and why.'];
        }

        $self = fn (string $table, string $by, string $approver, string $at, string $what, string $type) => DB::table($table)->where('tenant_id', $c['tenant'])
            ->where('status', 'posted')->where($at, '>=', $c['from'])->where($at, '<', $c['to'])->whereNotNull($by)->whereColumn($by, $approver)
            ->get(['id', 'number', 'branch_id', "{$by} as who", "{$at} as at"])->map(fn ($d) => ['check' => 'self_approved', 'severity' => 'warning',
                'fingerprint' => "self:{$type}:{$d->id}", 'branch_id' => $d->branch_id, 'subject_type' => $type, 'subject_id' => $d->id, 'user_id' => null,
                'user_name' => $d->who, 'occurred_at' => $d->at, 'amount_minor' => null,
                'title' => "{$what} {$d->number} entered and approved by the same person",
                'detail' => 'A second person approving is the check that stops mistakes and theft. Ask someone else to look at it, and see who may approve their own.'])->all();
        array_push($out, ...$self('stock_adjustments', 'submitted_by_name', 'posted_by_name', 'posted_at', 'Stock adjustment', 'stock_adjustment'),
            ...$self('stock_counts', 'submitted_by_name', 'posted_by_name', 'posted_at', 'Stock count', 'stock_count'),
            ...$self('supplier_bills', 'created_by_name', 'approved_by_name', 'posted_at', 'Supplier bill', 'supplier_bill'));

        return $out;
    }

    /** The company's time zone, safe to put in SQL (a named zone only). */
    private function zone(array $c): string
    {
        return preg_match('#^[A-Za-z_]+(/[A-Za-z_+-]+)*$#', $c['tz']) ? $c['tz'] : 'UTC';
    }
}
