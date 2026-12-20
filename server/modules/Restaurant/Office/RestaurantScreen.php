<?php

namespace Modules\Restaurant\Office;

use App\Domain\Office\CompanyScreen;
use App\Domain\Office\ReportDetail;
use App\Domain\Office\ReportTables;
use App\Domain\Office\SalesScreen;
use App\Models\Branch;
use App\Models\Product;
use App\Models\User;
use App\Support\Codes;
use App\Support\Erp;
use App\Support\IndustryContext;
use App\Support\Money;
use App\Support\People;
use App\Support\Ui\FinanceUi;
use App\Support\Words;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Restaurant\Models\DiningOrder;
use Modules\Restaurant\Models\DiningOrderItem;
use Modules\Restaurant\Models\DiningTable;
use Modules\Restaurant\Models\KitchenStation;
use Modules\Restaurant\Models\ModifierGroup;
use Modules\Restaurant\Models\Reservation;
use Modules\Restaurant\Office\Reports\RestaurantReport;
use Modules\Restaurant\Office\Rules\DiningOrderRules;
use Modules\Restaurant\Office\Rules\DiningTableRules;
use Modules\Restaurant\Office\Rules\KitchenStationRules;
use Modules\Restaurant\Office\Rules\ModifierGroupRules;
use Modules\Restaurant\Office\Rules\ReservationRules;
use Modules\Restaurant\Office\Rules\RestaurantReportRules;

/**
 * The restaurant in the new back office (part 30 of the rewrite), as the current pages: Bookings, Bills, Floor plan,
 * Kitchen stations, Modifiers and Tips & voids. Same queries (the resources' and page's, scoped to the person's branches)
 * and rules: the RestaurantSetup and ReservationService services (RestaurantController).
 */
final class RestaurantScreen
{
    public const PER_PAGE = [10, 25, 50, 100];

    public const BOOKING_TONE = ['booked' => 'informative', 'seated' => 'success', 'no_show' => 'danger', 'cancelled' => 'subtle'];

    public const BILL_STATUS = ['open' => 'Open', 'closed' => 'Paid', 'void' => 'Cancelled'];

    public function __construct(private readonly User $user) {}

    private static function choices(array $map): array
    {
        return collect($map)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => (string) $l])->values()->all();
    }

    private static function page(array $p): array
    {
        return [in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25, max(1, (int) ($p['page'] ?? 1))];
    }

    private function m(): array
    {
        $c = $this->user->tenant?->currency_code ?? 'GHS';

        return ['currency' => $c, 'exponent' => Money::exponent($c)];
    }

    private static function qty(mixed $v): string
    {
        $v = (string) $v;

        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }

    private static function shown(Builder $q, array $p): void
    {
        match ($p['show'] ?? '') {
            'archived' => $q->whereNotNull('archived_at'), 'both' => null, default => $q->whereNull('archived_at')
        };
    }

    /** @return array<string, string> branches the person manages the restaurant of (or serves in) */
    private static function branches(string $permission): array
    {
        $ids = Erp::branchIds($permission);

        return Branch::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('code')->pluck('name', 'id')->all();
    }

    public static function canBookings(): bool
    {
        return ReservationRules::canViewAny();
    }

    public static function canBills(): bool
    {
        return DiningOrderRules::canViewAny();
    }

    public static function canSetup(): bool
    {
        return DiningTableRules::canViewAny();
    }

    public static function canModifiers(): bool
    {
        return ModifierGroupRules::canViewAny();
    }

    public static function canReport(): bool
    {
        return RestaurantReportRules::canAccess();
    }

    // -------------------------------------------------------------------------------------------- Bookings

    public function bookingsQuery(): Builder
    {
        return ReservationRules::getEloquentQuery();
    }

    /** @param  array<string, mixed>  $p  q, upcoming (1 by default: from today), status, page, per */
    public function bookings(array $p): array
    {
        $q = $this->bookingsQuery();
        if (($s = trim((string) ($p['q'] ?? ''))) !== '') {
            $q->where(fn ($w) => $w->where('guest_name', 'ilike', "%{$s}%")->orWhere('number', 'ilike', "%{$s}%")->orWhere('phone', 'ilike', "%{$s}%"));
        }
        $upcoming = ($p['upcoming'] ?? '1') !== '0';
        if ($upcoming) {
            $q->where('starts_at', '>=', now()->startOfDay());
        }
        if (isset(Reservation::STATUSES[$p['status'] ?? ''])) {
            $q->where('status', $p['status']);
        }
        [$per, $page] = self::page($p);
        $total = (clone $q)->count();
        $serve = Erp::canAnywhere('restaurant.serve');

        return $this->m() + ['total' => $total, 'page' => $page, 'per' => $per, 'upcoming' => $upcoming, 'statuses' => self::choices(Reservation::STATUSES),
            'can_create' => ReservationRules::canCreate(),
            'rows' => $q->orderBy('starts_at')->forPage($page, $per)->get()->map(function (Reservation $r) use ($serve) {
                $branch = Branch::find($r->branch_id);

                return ['id' => $r->id, 'number' => $r->number, 'when' => $r->starts_at?->toIso8601String(), 'name' => $r->guest_name, 'phone' => $r->phone,
                    'guests' => (int) $r->party_size, 'table' => $r->table?->code, 'branch' => $r->branch?->name, 'status' => $r->status,
                    'status_label' => Reservation::STATUSES[$r->status] ?? $r->status, 'tone' => self::BOOKING_TONE[$r->status] ?? 'subtle',
                    'deposit' => $r->deposit_minor ? (int) $r->deposit_minor : null, 'deposit_status' => $r->deposit_status, 'note' => $r->note,
                    'can_change' => $serve && ReservationRules::canEdit($r), 'can_no_show' => $r->status === 'booked' && $r->starts_at->lt(now()) && Erp::can('restaurant.serve', $branch),
                    'can_cancel' => $r->status === 'booked' && Erp::can('restaurant.serve', $branch),
                    'can_forfeit' => in_array($r->status, ['no_show', 'cancelled'], true) && $r->depositLeft() > 0 && Erp::can('restaurant.manage', $branch),
                    'left' => $r->depositLeft(),
                    'values' => ['branch_id' => $r->branch_id, 'guest_name' => $r->guest_name, 'phone' => (string) $r->phone, 'party_size' => (string) $r->party_size,
                        'starts_at' => $r->starts_at?->format('Y-m-d\TH:i'), 'duration_minutes' => (string) ($r->duration_minutes ?? 90),
                        'dining_table_id' => (string) $r->dining_table_id, 'note' => (string) $r->note]];
            })->all()];
    }

    /** The booking form's branches and, for the chosen branch, its tables. */
    public function bookingForm(?string $branch): array
    {
        $branches = self::branches('restaurant.serve');
        $branch = isset($branches[$branch ?? '']) ? $branch : array_key_first($branches);

        return ['branches' => self::choices($branches), 'branch' => (string) $branch,
            'tables' => DiningTable::where('branch_id', $branch)->where('is_active', true)->whereNull('archived_at')->orderBy('code')->get()
                ->map(fn ($t) => ['id' => $t->id, 'label' => "{$t->code} ({$t->seats} seats)"])->all(),
            'starts_at' => now()->addHour()->startOfHour()->format('Y-m-d\TH:i')];
    }

    // -------------------------------------------------------------------------------------------- Bills

    public function billsQuery(): Builder
    {
        return DiningOrderRules::getEloquentQuery();
    }

    /** @param  array<string, mixed>  $p  q, status, kind, page, per */
    public function bills(array $p): array
    {
        $q = $this->billsQuery();
        if (($s = trim((string) ($p['q'] ?? ''))) !== '') {
            $q->where(fn ($w) => $w->where('number', 'ilike', "%{$s}%")->orWhere('waiter_name', 'ilike', "%{$s}%"));
        }
        if (isset(self::BILL_STATUS[$p['status'] ?? ''])) {
            $q->where('status', $p['status']);
        }
        if (isset(DiningOrder::KINDS[$p['kind'] ?? ''])) {
            $q->where('kind', $p['kind']);
        }
        [$per, $page] = self::page($p);
        $total = (clone $q)->count();

        return ['total' => $total, 'page' => $page, 'per' => $per, 'statuses' => self::choices(self::BILL_STATUS), 'kinds' => self::choices(DiningOrder::KINDS),
            'rows' => $q->orderByDesc('opened_at')->forPage($page, $per)->get()->map(fn (DiningOrder $o) => ['id' => $o->id, 'number' => $o->number,
                'opened' => $o->opened_at?->toIso8601String(), 'where' => $o->label(), 'waiter' => $o->waiter_name, 'renamed' => People::renamed(['waiter' => [$o->waiter_id, $o->waiter_name]]), 'status' => $o->status,
                'status_label' => self::BILL_STATUS[$o->status] ?? $o->status, 'tone' => ['open' => 'warning', 'closed' => 'success'][$o->status] ?? 'subtle',
                'voids' => $o->items->where('status', 'void')->count()])->all()];
    }

    public function bill(DiningOrder $o): array
    {
        return ['id' => $o->id, 'number' => $o->number, 'where' => $o->label(), 'waiter' => $o->waiter_name, 'renamed' => People::renamed(['waiter' => [$o->waiter_id, $o->waiter_name]]), 'status_label' => self::BILL_STATUS[$o->status] ?? $o->status,
            'opened' => $o->opened_at?->toIso8601String(), 'closed' => $o->closed_at?->toIso8601String(), 'guests' => $o->covers, 'note' => $o->note,
            'items' => $o->items->map(fn (DiningOrderItem $i) => ['id' => $i->id, 'qty' => self::qty($i->qty), 'name' => $i->name,
                'extras' => collect($i->modifiers ?? [])->pluck('name')->push($i->note)->filter()->implode(', '), 'status' => $i->status,
                'status_label' => DiningOrderItem::STATUSES[$i->status] ?? $i->status, 'void' => $i->status === 'void' ? trim("{$i->void_reason} ({$i->voided_by_name})") : null,
                'paid' => (bool) $i->sale_id])->values()->all()];
    }

    // -------------------------------------------------------------------------------------------- Floor plan, kitchen stations

    /** @param  array<string, mixed>  $p  q, branch, show */
    public function tables(array $p): array
    {
        $q = DiningTableRules::getEloquentQuery()->with('branch');
        if (($s = trim((string) ($p['q'] ?? ''))) !== '') {
            $q->where('code', 'ilike', "%{$s}%");
        }
        if (($p['branch'] ?? '') !== '') {
            $q->where('branch_id', $p['branch']);
        }
        self::shown($q, $p);
        $archive = new CompanyScreen($this->user);
        $branches = self::branches('restaurant.manage');

        return ['branches' => self::choices($branches), 'can_create' => DiningTableRules::canCreate(),
            'next' => collect($branches)->keys()->mapWithKeys(fn ($b) => [$b => Codes::after(DiningTable::where('branch_id', $b)->pluck('code')) ?? '1'])->all(),
            'rows' => $q->orderBy('branch_id')->orderByRaw('length(code), code')->get()->map(fn (DiningTable $t) => ['id' => $t->id, 'branch' => $t->branch?->code,
                'code' => $t->code, 'name' => $t->code, 'area' => $t->area, 'seats' => (int) $t->seats, 'position' => "column {$t->pos_x}, row {$t->pos_y}",
                'can_edit' => DiningTableRules::canEdit($t),
                'values' => ['branch_id' => $t->branch_id, 'code' => $t->code, 'area' => (string) $t->area, 'seats' => (string) $t->seats,
                    'pos_x' => (string) $t->pos_x, 'pos_y' => (string) $t->pos_y]] + $archive->archiveOf($t))->all()];
    }

    /** @param  array<string, mixed>  $p  show */
    public function stations(array $p): array
    {
        $q = KitchenStationRules::getEloquentQuery()->with('branch');
        self::shown($q, $p);
        $archive = new CompanyScreen($this->user);

        return ['branches' => self::choices(self::branches('restaurant.manage')), 'can_create' => KitchenStationRules::canCreate(),
            'rows' => $q->orderBy('code')->get()->map(fn (KitchenStation $s) => ['id' => $s->id, 'branch' => $s->branch?->code, 'code' => $s->code, 'name' => $s->name,
                'auto_print' => (bool) $s->auto_print, 'can_edit' => KitchenStationRules::canEdit($s),
                'values' => ['branch_id' => $s->branch_id, 'name' => $s->name, 'auto_print' => (bool) $s->auto_print]] + $archive->archiveOf($s))->all()];
    }

    // -------------------------------------------------------------------------------------------- Modifiers

    /** @param  array<string, mixed>  $p  q, show */
    public function modifiers(array $p): array
    {
        $q = ModifierGroupRules::getEloquentQuery()->with('options');
        if (($s = trim((string) ($p['q'] ?? ''))) !== '') {
            $q->where('name', 'ilike', "%{$s}%");
        }
        self::shown($q, $p);
        $archive = new CompanyScreen($this->user);
        $groups = $q->orderBy('name')->get();
        $products = Product::whereIn('id', $groups->flatMap(fn ($g) => $g->options->pluck('product_id'))->filter()->unique())->get()
            ->mapWithKeys(fn ($p) => [$p->id => "{$p->sku} · {$p->name}"]);
        $industries = IndustryContext::choices($this->user);
        $many = count(array_diff_key($industries, [IndustryContext::SHARED => true])) > 1 || isset($industries[IndustryContext::SHARED]);

        return ['can_create' => ModifierGroupRules::canCreate(), 'industries' => $many ? self::choices($industries) : null,
            'default_industry' => (string) IndustryContext::defaultId(),
            'rows' => $groups->map(fn (ModifierGroup $g) => ['id' => $g->id, 'name' => $g->name,
                'rule' => $g->min_choices === $g->max_choices ? (string) $g->min_choices : "{$g->min_choices}–{$g->max_choices}",
                'choices' => $g->options->pluck('name')->implode(', '), 'active' => (bool) $g->is_active,
                'values' => ['name' => $g->name, 'industry_id' => (string) ($g->industry_id ?? IndustryContext::SHARED), 'min_choices' => (string) $g->min_choices,
                    'max_choices' => (string) $g->max_choices, 'is_active' => (bool) $g->is_active,
                    'options' => $g->options->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'product_id' => (string) $o->product_id,
                        'product' => $products[$o->product_id] ?? null])->values()->all()]] + $archive->archiveOf($g))->all()];
    }

    /** Products a choice can be charged as. */
    public function products(string $q): array
    {
        return IndustryContext::productScope(Product::query())->where('is_active', true)->where(fn ($w) => $w->where('name', 'ilike', "%{$q}%")->orWhere('sku', 'ilike', "%{$q}%"))
            ->orderBy('name')->limit(30)->get()->map(fn ($p) => ['id' => $p->id, 'label' => "{$p->sku} · {$p->name}"])->all();
    }

    // -------------------------------------------------------------------------------------------- Tips & voids

    /** The current page's own queries (its period and branches), so both show the same figures. */
    private static function reportPage(mixed $from, mixed $to): RestaurantReport
    {
        $ok = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
        $page = new RestaurantReport;
        $page->from = $ok($from) ? $from : now()->startOfMonth()->toDateString();
        $page->to = $ok($to) ? $to : now()->toDateString();

        return $page;
    }

    /**
     * The bills behind one person's tips.
     *
     * @param  array<string, mixed>  $p  from, to, detail ("tips:{user id}")
     */
    public function reportDetail(array $p): ?array
    {
        $what = ReportDetail::parse($p['detail'] ?? null, ['tips']);
        if ($what === null || ($what[1] !== '' && ! Str::isUuid($what[1]))) {
            return null;
        }
        $page = self::reportPage($p['from'] ?? null, $p['to'] ?? null);
        $bills = $page->tipBills($what[1] === '' ? null : $what[1]);
        if ($bills->isEmpty()) {
            return null;
        }
        $tz = $this->user->tenant?->timezone ?: 'UTC';
        $m = fn ($v) => FinanceUi::money((int) $v);
        $day = fn ($d) => CarbonImmutable::parse($d)->format('j M Y');
        $tips = (int) $bills->sum('tip_minor');

        return ReportDetail::make($bills[0]->name ?? 'Nobody named', "{$day($page->from)} to {$day($page->to)}", [
            ['label' => 'Tips', 'value' => $m($tips), 'hint' => Words::count($bills->count(), 'bill')],
            ['label' => 'Average tip', 'value' => $m(intdiv($tips, $bills->count()))],
        ], [ReportTables::table('Bills with a tip', ['When', 'Receipt', '#Bill', '#Tip'], ReportTables::rows($bills, fn ($b) => [
            CarbonImmutable::parse($b->occurred_at, 'UTC')->setTimezone($tz)->format('j M Y, H:i'), ReportDetail::link($b->receipt_no, SalesScreen::canView() ? "/office/sales/{$b->id}" : null),
            $m($b->total_minor), $m($b->tip_minor)]), ['Total', '', $m($bills->sum('total_minor')), $m($tips)])]);
    }

    public function report(?string $from, ?string $to): array
    {
        $page = self::reportPage($from, $to);
        $tips = $page->tips();
        $voids = $page->voids();

        return $this->m() + ['from' => $page->from, 'to' => $page->to,
            'tips' => $tips->map(fn ($t) => ['id' => $t->id ?? '', 'name' => $t->name ?? '—', 'bills' => (int) $t->bills, 'tips' => (int) $t->tips])->all(),
            'voids' => $voids->map(fn ($v, $i) => ['id' => (string) $i, 'bill' => $v->number, 'added' => $v->added_at ? CarbonImmutable::parse($v->added_at)->toIso8601String() : null,
                'item' => self::qty($v->qty).' × '.$v->name, 'fired' => (bool) $v->fired_at, 'reason' => $v->void_reason, 'by' => $v->voided_by_name,
                'added_by' => $v->added_by_name])->all()];
    }
}
