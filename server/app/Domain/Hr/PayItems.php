<?php

namespace App\Domain\Hr;

use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeePayItem;
use App\Models\PayItem;
use App\Models\Tenant;
use App\Security\Authorizer;
use App\Support\Codes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The company's own allowances and deductions (owner 2026-12-24): whoever prepares payroll adds the types, HR gives them
 * to people with an amount or a percentage of basic, from a month and, when known, until one. Payroll is monthly, so an
 * item counts for whole months. Payslips keep a copy of what they paid, so changing an item never changes the past.
 */
final class PayItems
{
    /** The codes payslips use for lines of their own. */
    public const RESERVED = ['BASIC', 'UNPAID', 'ABSENT', 'LATE', 'OVERTIME', 'OVERTIME_REST', 'OVERTIME_HOLIDAY', 'TIPS', 'COMMISSION', 'BONUS', 'BONUS_TAX', 'SSNIT', 'PAYE', 'OT_TAX',
        'TIER3', 'WELFARE', 'LOANS', 'SSNIT_ER'];

    /** Every company starts with these two; payroll had them before types could be added. */
    public const STANDARD = [['TRANSPORT', 'Transport allowance'], ['MEAL', 'Meal allowance']];

    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    public static function ensure(Tenant $tenant): void
    {
        if (! Schema::hasTable('pay_items')) {
            return; // an older migration of a new installation, before the table exists
        }
        foreach (self::STANDARD as [$code, $name]) {
            if (! DB::table('pay_items')->where('tenant_id', $tenant->id)->where('code', $code)->exists()) {
                DB::table('pay_items')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id, 'code' => $code, 'name' => $name, 'kind' => 'allowance',
                    'basis' => 'amount', 'taxable' => true, 'follows_leave' => false, 'origin_node' => (string) config('erp.node.id'), 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** @param  array{name: string, kind: string, basis: string, default_minor?: ?int, default_bp?: ?int, taxable?: bool, follows_leave?: bool, account_id?: ?string}  $d */
    public function save(Actor $actor, PayItem $item, array $d): PayItem
    {
        $this->require($actor, 'payroll.prepare');
        $name = mb_substr(trim($d['name']), 0, 60);
        if ($name === '') {
            throw new DomainException('Enter the name.');
        }
        if (! isset(PayItem::KINDS[$d['kind']], PayItem::BASES[$d['basis']])) {
            throw new DomainException('Choose what it is and how it is worked out.');
        }
        $percent = $d['basis'] === 'percent';
        if ($percent && ! self::validPercent($d['default_bp'] ?? null, true)) {
            throw new DomainException('A percentage is above 0 and at most 100.');
        }

        return $this->recorder->transaction(function () use ($actor, $item, $d, $name, $percent) {
            if (PayItem::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->when($item->exists, fn ($q) => $q->whereKeyNot($item->id))->exists()) {
                throw new DomainException('There is already an allowance or deduction with that name (it may be archived).');
            }
            if ($item->exists && ($item->kind !== $d['kind'] || $item->basis !== $d['basis']) && EmployeePayItem::where('pay_item_id', $item->id)->exists()) {
                throw new DomainException('People already have it, so what it is and how it is worked out stay as they are. Add another one instead.');
            }
            $deduction = $d['kind'] === 'deduction';
            $account = $deduction && ($d['account_id'] ?? null) ? Account::find($d['account_id']) : null;
            if (($d['account_id'] ?? null) && $deduction && (! $account || $account->type !== 'liability' || $account->is_header || $account->control || $account->archived_at)) {
                throw new DomainException('Choose a liability account you can post to: the money is owed to someone until you pay it over.');
            }
            $item->forceFill(['tenant_id' => $actor->tenantId, 'name' => $name, 'kind' => $d['kind'], 'basis' => $d['basis'],
                'code' => $item->exists ? $item->code : Codes::fromName($name, [...PayItem::pluck('code'), ...self::RESERVED], 20, '_', 'ITEM'),
                'default_minor' => $percent ? null : (($d['default_minor'] ?? 0) ?: null), 'default_bp' => $percent ? (($d['default_bp'] ?? 0) ?: null) : null,
                'taxable' => ! $deduction && ($d['taxable'] ?? true), 'follows_leave' => ! $deduction && ($d['follows_leave'] ?? false), 'account_id' => $account?->id]);

            return $this->recorder->save($actor, $item, $item->exists ? 'pay_item.updated' : 'pay_item.created');
        });
    }

    /**
     * What one employee gets and has taken: the whole list as it should be. A line left out is removed.
     *
     * @param  list<array{id?: ?string, pay_item_id?: ?string, code?: ?string, amount_minor?: ?int, percent_bp?: ?int, starts_on?: ?string, ends_on?: ?string}>  $rows
     */
    public function give(Actor $actor, Employee $e, array $rows): void
    {
        $this->require($actor, 'hr.manage');
        $this->recorder->transaction(function () use ($actor, $e, $rows) {
            Employee::lockForUpdate()->findOrFail($e->id);
            $items = PayItem::all();
            $have = EmployeePayItem::where('employee_id', $e->id)->get()->keyBy('id');
            $spans = $kept = [];
            foreach ($rows as $r) {
                $item = ($r['pay_item_id'] ?? null) ? $items->firstWhere('id', $r['pay_item_id']) : $items->firstWhere('code', $r['code'] ?? '');
                $row = ($r['id'] ?? null) ? $have->get($r['id']) : null;
                if (! $item || (($r['id'] ?? null) && ! $row)) {
                    throw new DomainException('An allowance or deduction on this page has changed. Open the employee again.');
                }
                if ($item->archived_at && $row?->pay_item_id !== $item->id) {
                    throw new DomainException("{$item->name} is archived.");
                }
                $percent = $item->basis === 'percent';
                if ($percent ? ! self::validPercent($r['percent_bp'] ?? null) : ($r['amount_minor'] ?? 0) <= 0) {
                    throw new DomainException($percent ? "{$item->name}: enter a percentage above 0 and at most 100." : "{$item->name}: enter an amount above zero.");
                }
                $from = ($r['starts_on'] ?? null) ? Carbon::parse($r['starts_on'])->startOfMonth()->toDateString() : null;
                $to = ($r['ends_on'] ?? null) ? Carbon::parse($r['ends_on'])->endOfMonth()->toDateString() : null;
                if ($from && $to && $to < $from) {
                    throw new DomainException("{$item->name}: the last month is before the first.");
                }
                foreach ($spans[$item->id] ?? [] as [$f, $t]) {
                    if (($from ?? '') <= ($t ?? '9999') && ($f ?? '') <= ($to ?? '9999')) {
                        throw new DomainException("{$item->name} is there twice for the same months. Give the first one a last month.");
                    }
                }
                $spans[$item->id][] = [$from, $to];
                $new = ! $row;
                $row ??= (new EmployeePayItem)->forceFill(['tenant_id' => $actor->tenantId, 'employee_id' => $e->id]);
                $row->forceFill(['pay_item_id' => $item->id, 'amount_minor' => $percent ? null : (int) $r['amount_minor'], 'percent_bp' => $percent ? (int) $r['percent_bp'] : null,
                    'starts_on' => $from, 'ends_on' => $to]);
                $this->recorder->save($actor, $row, $new ? 'employee.pay_item_added' : 'employee.pay_item_changed', "{$e->name}: {$item->name}", $e->branch_id);
                $kept[] = $row->id;
            }
            foreach ($have->except($kept) as $row) {
                $name = $items->firstWhere('id', $row->pay_item_id)?->name;
                $this->recorder->audit->record($actor, 'employee.pay_item_removed', $row, ['amount_minor' => [$row->amount_minor, null], 'percent_bp' => [$row->percent_bp, null]], "{$e->name}: {$name}", $e->branch_id);
                $this->recorder->outbox->publish($actor, $row, 'employee.pay_item_removed');
                $row->delete();
            }
        });
    }

    /**
     * What payroll pays and takes in one month, per employee, in the order payslips list it.
     *
     * @param  Collection<int, string>  $employees
     * @return Collection<string, list<array<string, mixed>>>
     */
    public static function forMonth(Collection $employees, Carbon $start, Carbon $end): Collection
    {
        return EmployeePayItem::with('payItem')->whereIn('employee_id', $employees)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $end->toDateString()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $start->toDateString()))->get()
            ->sortBy(fn ($r) => [array_search($r->payItem->code, array_column(self::STANDARD, 0), true) === false, mb_strtolower($r->payItem->name)])
            ->groupBy('employee_id')->map(fn ($rows) => $rows->map(fn ($r) => ['item' => $r->pay_item_id, 'code' => $r->payItem->code, 'name' => $r->payItem->name, 'kind' => $r->payItem->kind,
                'amount_minor' => $r->amount_minor, 'percent_bp' => $r->percent_bp, 'taxable' => $r->payItem->taxable, 'follows_leave' => $r->payItem->follows_leave,
                'account' => $r->payItem->account_id])->values()->all());
    }

    private static function validPercent(?int $bp, bool $empty = false): bool
    {
        return $bp ? $bp > 0 && $bp <= 10000 : $empty;
    }

    private function require(Actor $actor, string $permission): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, $permission)) {
            throw new AccessDenied;
        }
    }
}
