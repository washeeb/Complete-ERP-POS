<?php

namespace Modules\Pharmacy\Office;

use App\Models\Customer;
use App\Models\TaxGroup;
use App\Models\User;
use App\Support\Erp;
use App\Support\Money;
use App\Support\People;
use App\Support\Ui\FinanceUi;
use Modules\Pharmacy\Models\HealthReading;
use Modules\Pharmacy\Office\Rules\HealthReadingsRules;

/**
 * Pharmacy → Health checks in the new back office (part 20 of the rewrite), as the current page: every reading taken,
 * Record a reading, Add a fee service. Same queries and rules: HealthReadings and CatalogService (HealthChecksController).
 */
final class HealthChecksScreen
{
    public const PER_PAGE = [10, 25, 50, 100];

    public const FLAG_TONE = ['urgent' => 'danger', 'high' => 'warning', 'low' => 'warning', 'retest' => 'warning', 'normal' => 'success'];

    public function __construct(private readonly User $user) {}

    private static function choices(array $map): array
    {
        return collect($map)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => (string) $l])->values()->all();
    }

    private function currency(): string
    {
        return $this->user->tenant?->currency_code ?? 'GHS';
    }

    public static function canHealth(): bool
    {
        return HealthReadingsRules::canAccess();
    }

    public static function canAddService(): bool
    {
        return Erp::canAnywhere('catalog.manage') && Erp::canAnywhere('pricing.manage');
    }

    /** @param  array<string, mixed>  $p  from, to, kind, flags (comma-separated), patient, page, per */
    public function readings(array $p): array
    {
        $ids = Erp::branchIds('pharmacy.patients'); // null = every branch
        $q = HealthReading::query()->with('customer', 'branch')->when($ids !== null, fn ($x) => $x->whereIn('branch_id', $ids));
        $date = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : null;
        if ($from = $date($p['from'] ?? '')) {
            $q->where('taken_at', '>=', $from.' 00:00:00');
        }
        if ($to = $date($p['to'] ?? '')) {
            $q->where('taken_at', '<=', $to.' 23:59:59');
        }
        if (array_key_exists($p['kind'] ?? '', HealthReading::KINDS)) {
            $q->where('kind', $p['kind']);
        }
        $flags = array_values(array_intersect(explode(',', (string) ($p['flags'] ?? '')), array_keys(HealthReading::FLAGS)));
        if ($flags) {
            $q->whereIn('flag', $flags);
        }
        $patient = null;
        if (preg_match('/^[0-9a-f-]{36}$/i', (string) ($p['patient'] ?? ''))) {
            $q->where('customer_id', $p['patient']);
            $patient = Customer::find($p['patient'])?->name;
        }
        $per = in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25;
        $page = max(1, (int) ($p['page'] ?? 1));
        $total = (clone $q)->count();

        return ['total' => $total, 'page' => $page, 'per' => $per, 'patient_name' => $patient, 'kinds' => self::choices(HealthReading::KINDS),
            'flags' => self::choices(HealthReading::FLAGS), 'can_service' => self::canAddService(),
            'rows' => $q->orderByDesc('taken_at')->orderByDesc('id')->forPage($page, $per)->get()->map(fn (HealthReading $r) => ['id' => $r->id,
                'taken_at' => $r->taken_at?->toIso8601String(), 'person' => $r->customer?->name ?? 'Walk-in', 'customer_id' => $r->customer_id,
                'kind' => HealthReading::KINDS[$r->kind] ?? $r->kind, 'reading' => $r->summary(), 'flag' => $r->flag,
                'flag_label' => HealthReading::FLAGS[$r->flag] ?? (string) $r->flag, 'tone' => self::FLAG_TONE[$r->flag] ?? 'subtle',
                'note' => $r->note, 'branch' => $r->branch?->code, 'by' => $r->taken_by_name, 'renamed' => People::renamed(['by' => [$r->taken_by, $r->taken_by_name]])])->all()];
    }

    /** What Record a reading and Add a fee service offer. */
    public function readingForm(): array
    {
        $branches = array_intersect_key(FinanceUi::branches(), array_flip(HealthReadingsRules::branchIds()));
        $hq = (string) FinanceUi::hq();

        return ['branches' => self::choices($branches), 'branch' => isset($branches[$hq]) ? $hq : (string) array_key_first($branches), 'kinds' => self::choices(HealthReading::KINDS),
            'results' => collect(HealthReading::RESULTS)->map(fn ($r) => self::choices($r))->all(), 'currency' => $this->currency(),
            'exponent' => Money::exponent($this->currency()),
            'tax_groups' => self::canAddService() ? self::choices(TaxGroup::orderBy('name')->pluck('name', 'id')->all()) : []];
    }

    public function patients(string $q): array
    {
        return Customer::where('name', 'ilike', "%{$q}%")->orderBy('name')->limit(30)->get(['id', 'name', 'phone'])
            ->map(fn ($c) => ['id' => $c->id, 'label' => $c->name, 'detail' => $c->phone])->all();
    }
}
