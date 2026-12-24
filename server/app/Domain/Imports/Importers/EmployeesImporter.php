<?php

namespace App\Domain\Imports\Importers;

use App\Domain\Hr\HrService;
use App\Domain\Hr\Salaries;
use App\Domain\Imports\CsvFile;
use App\Domain\Imports\Importer;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePayItem;
use App\Models\PayItem;
use App\Models\Tenant;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Employees and their pay (owner 2026-12-24): new people, and changed details, salaries, allowances and deductions of the
 * people already here. Matched by employee number, else Ghana Card, else SSNIT number. The company's own allowances and
 * deductions are columns too. Bank and MoMo details of someone already here are changed on their page only, where the
 * person making the change proves who they are, since that is how wages are stolen.
 */
final class EmployeesImporter extends Importer
{
    private const TEXT = ['name', 'job_title', 'phone', 'email', 'address', 'ghana_card_no', 'ssnit_no'];

    private const DATES = ['hire_date', 'contract_end', 'date_of_birth'];

    private const ACCOUNT = ['bank_name', 'bank_account_no', 'momo_number'];

    /** @var ?Collection<string, PayItem> by column */
    private ?Collection $items = null;

    public function __construct(private readonly HrService $hr, private readonly Salaries $salaries) {}

    public function key(): string
    {
        return 'employees';
    }

    public function label(): string
    {
        return 'Employees and pay (create and update)';
    }

    public function description(): string
    {
        return 'One row per person, matched by employee number, else Ghana Card, else SSNIT number; anyone else is a new employee. Empty cells leave a detail unchanged. '
            .'For a pay rise, download the current data, change the amounts and put the month they start in pay_from: earlier months keep the old pay. '
            .'Write 0 to stop an allowance or deduction. Bank and MoMo details of people already here are changed on their own page. The file is deleted from the server after it is imported, or after two days if it never is.';
    }

    public function permission(): string
    {
        return 'hr.manage';
    }

    public function available(): bool
    {
        return config('erp.node.role') !== 'branch';
    }

    public function confidential(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            ['name' => 'number', 'required' => false, 'help' => 'Employee number (e.g. EMP-HQ-000012). Empty for a new person: they get the next number.', 'example' => ''],
            ['name' => 'name', 'required' => 'new', 'help' => 'Full name.', 'example' => 'Ama Mensah'],
            ['name' => 'branch', 'required' => 'new', 'help' => 'Branch code or name. Can be left out if you have one branch.', 'example' => 'HQ'],
            ['name' => 'department', 'required' => false, 'help' => 'Department code or name, already set up under Departments.', 'example' => ''],
            ['name' => 'job_title', 'required' => false, 'help' => 'Job title.', 'example' => 'Cashier'],
            ['name' => 'employment_type', 'required' => false, 'help' => 'permanent, contract or casual (new person: permanent).', 'example' => 'permanent'],
            ['name' => 'hire_date', 'required' => 'new', 'help' => 'The day they started (YYYY-MM-DD or 31/12/2026).', 'example' => '2026-01-05'],
            ['name' => 'contract_end', 'required' => false, 'help' => 'The day a fixed-term contract ends.', 'example' => ''],
            ['name' => 'gender', 'required' => false, 'help' => 'female or male.', 'example' => 'female'],
            ['name' => 'date_of_birth', 'required' => false, 'help' => 'Date of birth.', 'example' => '1995-06-30'],
            ['name' => 'phone', 'required' => false, 'help' => 'Phone number.', 'example' => '0244123456'],
            ['name' => 'email', 'required' => false, 'help' => 'E-mail address, for payslips.', 'example' => ''],
            ['name' => 'address', 'required' => false, 'help' => 'Address.', 'example' => ''],
            ['name' => 'ghana_card_no', 'required' => false, 'help' => 'Ghana Card number.', 'example' => 'GHA-000000000-0'],
            ['name' => 'ssnit_no', 'required' => false, 'help' => 'SSNIT number.', 'example' => ''],
            ['name' => 'pay_method', 'required' => false, 'help' => 'bank, momo or cash. Empty for a new person: bank or momo if its number is given, else cash.', 'example' => 'momo'],
            ['name' => 'bank_name', 'required' => false, 'help' => 'Bank name (new people only).', 'example' => ''],
            ['name' => 'bank_account_no', 'required' => false, 'help' => 'Account number (new people only). Format the column as Text in Excel, or it drops the zeros in front.', 'example' => ''],
            ['name' => 'momo_number', 'required' => false, 'help' => 'Mobile money number (new people only).', 'example' => '0244123456'],
            ['name' => 'basic_salary', 'required' => false, 'help' => 'Basic salary a month.', 'example' => '2500'],
            ['name' => 'tier3_pct', 'required' => false, 'help' => 'Provident fund (Tier 3), % of basic.', 'example' => ''],
            ['name' => 'welfare', 'required' => false, 'help' => 'Welfare dues a month.', 'example' => ''],
            ['name' => 'pay_from', 'required' => false, 'help' => 'The month a changed salary, allowance or deduction in this row starts, e.g. 2027-01. Empty: the first month not paid yet. New people: the month they joined.', 'example' => ''],
            ...$this->items()->map(fn (PayItem $i, string $column) => ['name' => $column, 'required' => false, 'example' => '',
                'help' => $i->name.($i->kind === 'deduction' ? ' (taken from pay)' : ' (added to pay)').': '.($i->basis === 'percent' ? '% of basic' : 'amount a month').', 0 to stop it.'])->values()->all(),
        ];
    }

    public function reference(array $row): string
    {
        return (string) ($row['name'] ?? '') ?: (string) ($row['number'] ?? '');
    }

    /** @return Collection<string, PayItem> the allowances and deductions in use, by their column in the file */
    private function items(): Collection
    {
        if ($this->items === null) {
            $this->items = collect();
            $taken = ['number', 'branch', 'department', 'employment_type', 'gender', 'pay_method', 'basic_salary', 'tier3_pct', 'welfare', 'pay_from', ...self::TEXT, ...self::DATES, ...self::ACCOUNT];
            foreach (PayItem::whereNull('archived_at')->orderBy('kind')->orderBy('name')->get() as $i) {
                $column = CsvFile::key($i->name);
                if ($column === '' || in_array($column, $taken, true)) {
                    $column = 'item_'.mb_strtolower($i->code);
                }
                $taken[] = $column;
                $this->items[$column] = $i;
            }
        }

        return $this->items;
    }

    public function apply(Actor $actor, array $row, array $options, ?Model $context): string
    {
        $e = $this->find($row);
        $new = ! $e;
        if ($e?->termination_date || $e?->archived_at) {
            throw new DomainException("{$e->name} no longer works here, so nothing was changed.");
        }
        $currency = Tenant::find($actor->tenantId)->currency_code;
        $data = $new ? $this->fresh($row) : $e->only(['name', 'branch_id', 'department_id', 'employment_type', 'pay_method', ...self::TEXT, ...self::ACCOUNT])
            + ['hire_date' => $e->hire_date->toDateString()];
        foreach (self::TEXT as $f) {
            if (self::has($row, $f)) {
                $data[$f] = trim($row[$f]);
            }
        }
        if (self::has($row, 'email') && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new DomainException("email: \"{$data['email']}\" is not an e-mail address.");
        }
        foreach (self::DATES as $f) {
            if (self::has($row, $f)) {
                $data[$f] = substr(self::date($row[$f], $f), 0, 10);
            }
        }
        if (self::has($row, 'branch')) {
            $data['branch_id'] = self::named(Branch::whereNull('archived_at'), $row['branch'], 'branch');
        }
        if (self::has($row, 'department')) {
            $data['department_id'] = self::named(Department::whereNull('archived_at'), $row['department'], 'department');
        }
        if (self::has($row, 'employment_type')) {
            $data['employment_type'] = self::choice($row['employment_type'], Employee::TYPES, 'employment_type');
        }
        if (self::has($row, 'gender')) {
            $data['gender'] = self::choice($row['gender'], ['female' => 'F', 'male' => 'M'], 'gender');
        }
        $account = array_filter(['pay_method' => self::has($row, 'pay_method') ? self::choice($row['pay_method'], Employee::PAY_METHODS + ['momo' => 'Mobile money'], 'pay_method') : null]
            + collect(self::ACCOUNT)->mapWithKeys(fn ($f) => [$f => self::has($row, $f) ? trim(CsvFile::unformula(trim($row[$f])), " '") : null])->all());
        foreach ($account as $f => $v) {
            if (! $new && $v !== (string) $e->{$f}) {
                throw new DomainException("{$f} is not the same as on {$e->name}'s page. Change how someone is paid on their page, not in a file.");
            }
            $data[$f] = $v;
        }
        if ($new && ! isset($account['pay_method'])) {
            $data['pay_method'] = isset($account['bank_account_no']) ? 'bank' : (isset($account['momo_number']) ? 'momo' : 'cash');
        }
        if (self::has($row, 'tier3_pct')) {
            $data['tier3_bp'] = self::percent($row['tier3_pct'], 'tier3_pct');
        }
        if (self::has($row, 'welfare')) {
            $data['welfare_minor'] = self::money($row['welfare'], 'welfare', $currency);
        }
        $basic = self::has($row, 'basic_salary') ? self::money($row['basic_salary'], 'basic_salary', $currency) : null;
        if ($new) {
            $data['basic_salary_minor'] = $basic ?? 0;
            $data['pay_items'] = $this->changedItems($row, collect(), null, $currency) ?? [];
            $this->hr->saveEmployee($actor, new Employee, $data);

            return 'created';
        }

        $open = Salaries::openMonth($e);
        $from = self::has($row, 'pay_from') ? self::month($row['pay_from']) : $open;
        $have = EmployeePayItem::where('employee_id', $e->id)->get();
        $items = $this->changedItems($row, $have, $from, $currency);
        $raise = $basic !== null && $basic !== Salaries::of($e, $from);
        if (($items !== null || $raise) && $from->lt($open)) {
            throw new DomainException("pay_from: {$from->format('F Y')} is already paid or past. A change can start from {$open->format('F Y')}.");
        }
        $changed = collect($data)->contains(fn ($v, $f) => (string) $v !== (string) ($e->{$f} instanceof Carbon ? $e->{$f}->toDateString() : $e->{$f}));
        if ($changed || $items !== null) {
            $this->hr->saveEmployee($actor, $e, $data + ($items !== null ? ['pay_items' => $items] : []));
        }
        if ($raise) {
            $this->salaries->set($actor, $e, $basic, $from->toDateString(), 'Import');
        }

        return $changed || $items !== null || $raise ? 'updated' : 'unchanged';
    }

    /**
     * Their whole list of allowances and deductions with this row's changes: the old amount ends the month before.
     *
     * @param  Collection<int, EmployeePayItem>  $have
     * @return ?list<array<string, mixed>> null = nothing changes
     */
    private function changedItems(array $row, Collection $have, ?Carbon $from, string $currency): ?array
    {
        $list = $have->map(fn ($h) => ['id' => $h->id, 'pay_item_id' => $h->pay_item_id, 'amount_minor' => $h->amount_minor, 'percent_bp' => $h->percent_bp,
            'starts_on' => $h->starts_on?->toDateString(), 'ends_on' => $h->ends_on?->toDateString()])->values()->all();
        $changed = false;
        foreach ($this->items() as $column => $item) {
            if (! self::has($row, $column)) {
                continue;
            }
            $key = $item->basis === 'percent' ? 'percent_bp' : 'amount_minor';
            $value = $item->basis === 'percent' ? self::percent($row[$column], $column) : self::money($row[$column], $column, $currency);
            $month = $from?->toDateString();
            $at = null;
            $next = null; // the first one planned for later
            foreach ($list as $i => $x) {
                if ($x['pay_item_id'] !== $item->id) {
                    continue;
                }
                if (($x['starts_on'] ?? '') <= $month && ($x['ends_on'] ?? '9999') >= $month) {
                    $at = $i;
                } elseif (($x['starts_on'] ?? '') > $month) {
                    $next = min($next ?? '9999', $x['starts_on']);
                }
            }
            if ($value === ($at === null ? 0 : (int) $list[$at][$key])) {
                continue;
            }
            $changed = true;
            $end = $at !== null ? $list[$at]['ends_on'] : ($next ? Carbon::parse($next)->subDay()->toDateString() : null);
            if ($at !== null && $list[$at]['starts_on'] === $month) {
                unset($list[$at]);
            } elseif ($at !== null) {
                $list[$at]['ends_on'] = $from->copy()->subDay()->toDateString();
            }
            if ($value > 0) {
                $list[] = ['pay_item_id' => $item->id, $key => $value, 'starts_on' => $month, 'ends_on' => $end];
            }
        }

        return $changed ? array_values($list) : null;
    }

    private function find(array $row): ?Employee
    {
        if (self::has($row, 'number')) {
            return Employee::where('number', strtoupper(trim($row['number'])))->first() ?? throw new DomainException("No employee {$row['number']}. Leave the number empty for a new person.");
        }
        foreach (['ghana_card_no' => 'Ghana Card', 'ssnit_no' => 'SSNIT number'] as $f => $what) {
            if (self::has($row, $f)) {
                $found = Employee::whereRaw("upper({$f}) = ?", [mb_strtoupper(trim($row[$f]))])->limit(2)->get();
                if ($found->count() > 1) {
                    throw new DomainException("More than one employee has this {$what}. Give the employee number.");
                }
                if ($found->isNotEmpty()) {
                    return $found->first();
                }
            }
        }

        return null;
    }

    /** What a new person needs. The same name again is refused unless the row shows it is someone else. */
    private function fresh(array $row): array
    {
        $name = self::need($row, 'name', 'the name (new person)');
        $same = Employee::whereRaw('lower(name) = ?', [mb_strtolower($name)])->get();
        foreach ($same as $s) {
            $other = collect(['ghana_card_no', 'ssnit_no', 'phone'])->contains(fn ($f) => self::has($row, $f) && (string) $s->{$f} !== '' && trim($row[$f]) !== (string) $s->{$f});
            if (! $other) {
                throw new DomainException("There is already an employee called {$name} ({$s->number}). Give that number to change them, or a different Ghana Card, SSNIT or phone number if this is someone else.");
            }
        }
        $data = ['employment_type' => 'permanent', 'hire_date' => self::need($row, 'hire_date', 'the day they started')];
        if (! self::has($row, 'branch')) {
            $only = Branch::whereNull('archived_at')->limit(2)->pluck('id');
            $data['branch_id'] = $only->count() === 1 ? $only[0] : throw new DomainException('Missing the branch (branch).');
        }

        return $data;
    }

    /** A record by its code or its name. */
    private static function named($query, string $value, string $what): string
    {
        $v = mb_strtolower(trim($value));

        return $query->where(fn ($q) => $q->whereRaw('lower(code) = ?', [$v])->orWhereRaw('lower(name) = ?', [$v]))->orderByRaw('lower(code) = ? desc', [$v])->value('id')
            ?? throw new DomainException("No {$what} \"{$value}\". Add it first, or check the spelling.");
    }

    /** A choice by its key or its label, in any case. */
    private static function choice(string $value, array $choices, string $column): string
    {
        $v = mb_strtolower(trim($value));
        foreach ($choices as $key => $label) {
            if ($v === $key || $v === mb_strtolower($label)) {
                return $key;
            }
        }
        throw new DomainException("{$column}: write ".implode(', ', array_keys($choices)).'.');
    }

    private static function money(string $value, string $column, string $currency): int
    {
        $minor = Money::toMinor(self::number($value, $column), $currency);

        return $minor >= 0 ? $minor : throw new DomainException("{$column}: an amount cannot be negative.");
    }

    private static function percent(string $value, string $column): int
    {
        $bp = (int) round((float) self::number(rtrim(trim($value), '% '), $column) * 100);

        return $bp >= 0 && $bp <= 10000 ? $bp : throw new DomainException("{$column}: a percentage from 0 to 100.");
    }

    /** 2027-01, 01/2027, Jan 2027 or any day of the month. */
    private static function month(string $value): Carbon
    {
        $v = trim($value);
        if (preg_match('#^(\d{4})-(\d{1,2})$#', $v, $m) || (preg_match('#^(\d{1,2})[/.\-](\d{4})$#', $v, $x) && $m = [0, $x[2], $x[1]])) {
            return (int) $m[2] >= 1 && (int) $m[2] <= 12 ? Carbon::create((int) $m[1], (int) $m[2], 1) : throw new DomainException("pay_from: \"{$value}\" is not a month (use 2027-01).");
        }

        return Carbon::parse(self::date($v, 'pay_from'))->startOfMonth();
    }

    public function exportRows(Actor $actor, array $options, ?Model $context): iterable
    {
        $places = Money::exponent(Tenant::find($actor->tenantId)->currency_code);
        $money = fn (?int $minor) => $minor ? number_format($minor / 10 ** $places, $places, '.', '') : '';
        $people = Employee::with('branch', 'department')->whereNull('termination_date')->whereNull('archived_at')->orderBy('number')->get();
        $ids = $people->pluck('id');
        $month = Salaries::openMonth();
        $salaries = Salaries::on($ids, $month);
        $have = EmployeePayItem::whereIn('employee_id', $ids)->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $month->toDateString()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $month->toDateString()))->get()->groupBy('employee_id');
        foreach ($people as $e) {
            $mine = $have->get($e->id, collect())->keyBy('pay_item_id');
            yield [$e->number, $e->name, $e->branch?->code, $e->department?->name, $e->job_title, $e->employment_type, $e->hire_date->toDateString(), $e->contract_end?->toDateString(),
                $e->gender, $e->date_of_birth?->toDateString(), $e->phone, $e->email, $e->address, $e->ghana_card_no, $e->ssnit_no, $e->pay_method, $e->bank_name, $e->bank_account_no, $e->momo_number,
                $money($salaries->get($e->id)), $e->tier3_bp ? (string) ($e->tier3_bp / 100) : '', $money($e->welfare_minor), '',
                ...$this->items()->map(fn (PayItem $i) => ! ($x = $mine->get($i->id)) ? '' : ($i->basis === 'percent' ? (string) ($x->percent_bp / 100) : $money($x->amount_minor)))->values()->all()];
        }
    }
}
