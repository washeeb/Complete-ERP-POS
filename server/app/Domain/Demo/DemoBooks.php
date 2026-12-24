<?php

namespace App\Domain\Demo;

use App\Domain\Assets\AssetService;
use App\Domain\Banking\BankingService;
use App\Domain\Budgets\BudgetService;
use App\Domain\Expenses\ExpenseService;
use App\Domain\Finance\AutoPoster;
use App\Domain\Finance\GeneralLedger;
use App\Domain\Finance\JournalService;
use App\Domain\Finance\PeriodService;
use App\Domain\Hr\Bonuses;
use App\Domain\Hr\PayrollService;
use App\Domain\Payables\BillService;
use App\Domain\Payables\SupplierPaymentService;
use App\Domain\Purchasing\SupplierService;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Models\Account;
use App\Models\AssetClass;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\FiscalPeriod;
use App\Models\PayrollRun;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sales demo, part 4: the books, kept as a bookkeeper would, day by day beside the trading (DemoTrading). The ledger is
 * posted every night; takings are banked on Mondays; rent, power and internet are billed on the 1st; suppliers are paid
 * on Fridays; payroll runs on the 25th and is paid on the 28th; PAYE, SSNIT and VAT go to GRA and SSNIT the month
 * after; the bank statement is imported and matched on the 3rd, and the month closed on the 10th. The latest month and
 * the newest statement are left open on purpose: closing and matching them is part of the presentation.
 */
final class DemoBooks
{
    /** Monthly rent and electricity of a branch, in GH₵. */
    private const RUNNING = ['pharmacy' => [4500, 1300], 'restaurant' => [6500, 3200], 'grocery' => [7500, 4200], 'fashion' => [6800, 900], 'electronics' => [7000, 1100],
        'retail_wholesale' => [5200, 900], 'manufacturing' => [5500, 4800], 'services' => [6000, 1500]];

    /** Equipment in use on the first day: [name, kind, cost in GH₵, age in months], for every branch of the business. */
    private const EQUIPMENT = [
        'pharmacy' => [['Medicine shelving', 'FURN', 18000, 20], ['Vaccine fridge', 'COMP', 14500, 10]],
        'restaurant' => [['Dining furniture', 'FURN', 32000, 18], ['Industrial gas cooker', 'COMP', 21000, 14]],
        'grocery' => [['Gondola shelving', 'FURN', 45000, 24], ['Display chiller', 'COMP', 38000, 12]],
        'fashion' => [['Display racks and mirrors', 'FURN', 22000, 15]],
        'electronics' => [['Glass display counters', 'FURN', 26000, 22]],
        'retail_wholesale' => [['Pallet racking', 'FURN', 30000, 26], ['Delivery van', 'VEH', 185000, 16]],
        'manufacturing' => [['Production line', 'COMP', 240000, 9], ['Delivery truck', 'VEH', 260000, 20]],
        'services' => [['Treatment beds and chairs', 'FURN', 36000, 12]],
    ];

    /** Small spending claimed back: [account, what for, paid to, from GH₵, to GH₵]. */
    private const CLAIMS = [
        ['6500', 'Fuel for deliveries', 'Filling station', 150, 420], ['6600', 'Air conditioner servicing', 'CoolTech Repairs', 180, 450],
        ['6950', 'Cleaning materials', 'Market supplier', 60, 180], ['6700', 'Flyers and banners', 'PrintHub', 200, 480],
        ['6500', 'Taxi to the bank', 'Taxi', 40, 90], ['6600', 'Replaced light fittings', 'Electrician', 90, 260],
        ['6950', 'Stationery and till rolls', 'Office supplier', 80, 220], ['6400', 'Airtime for the shop phone', 'MTN', 50, 120],
    ];

    private DemoClock $dice;

    private Actor $owner;

    private Actor $accountant;

    private Actor $hr;

    private CarbonImmutable $start;

    private CarbonImmutable $until;

    /** @var array<string, array{branch: Branch, module: string, manager: Actor}> by branch id */
    private array $branches = [];

    private Branch $hq;

    private BankAccount $current;

    /** @var array<string, Account> by code */
    private array $accounts = [];

    /** @var array<string, Supplier> */
    private array $suppliers = [];

    /** @var list<string> */
    private array $paidBills = [];

    private int $statement = 0; // the bank's own running balance

    private int $claims = 0;

    private array $problems = [];

    private array $made = ['bills' => 0, 'payments' => 0, 'payrolls' => 0, 'statements' => 0, 'closed' => 0];

    public function __construct(
        private readonly AutoPoster $poster,
        private readonly GeneralLedger $ledger,
        private readonly JournalService $journals,
        private readonly PeriodService $periods,
        private readonly BankingService $banking,
        private readonly AssetService $assets,
        private readonly BudgetService $budgets,
        private readonly ExpenseService $expenses,
        private readonly PayrollService $payroll,
        private readonly Bonuses $bonuses,
        private readonly BillService $bills,
        private readonly SupplierPaymentService $payments,
        private readonly SupplierService $supplierService,
    ) {
        $this->dice = new DemoClock(202);
    }

    /** @param array<string, array{branches: list<Branch>}> $businesses */
    public function open(Actor $owner, array $businesses, CarbonImmutable $start, CarbonImmutable $until): void
    {
        $person = fn (string $username) => Actor::user(User::where('username', $username)->firstOrFail(), 'cli');
        $this->owner = $owner;
        $this->accountant = $person(config('demo.people.accountant.username'));
        $this->hr = $person(config('demo.people.hr.username'));
        $this->start = $start;
        $this->until = $until;
        $this->hq = Branch::where('is_hq', true)->firstOrFail();
        foreach ($businesses as $module => $b) {
            foreach ($b['branches'] as $branch) {
                $this->branches[$branch->id] = ['branch' => $branch, 'module' => $module, 'manager' => $person('mgr.'.str_replace('_', '', $module))];
            }
        }
        $this->current = $this->banking->saveAccount($this->accountant, new BankAccount, ['account_id' => $this->account('1130')->id, 'kind' => 'bank',
            'name' => 'Group current account', 'provider' => 'GCB Bank', 'number' => '0000000000001']);
        $this->banking->saveAccount($this->accountant, new BankAccount, ['account_id' => $this->account('1140')->id, 'kind' => 'momo',
            'name' => 'Merchant wallet', 'provider' => 'MTN MoMo', 'number' => '0200000000']);
        $this->banking->saveAccount($this->accountant, new BankAccount, ['account_id' => $this->account('1170')->id, 'kind' => 'cash', 'name' => 'Petty cash']);
        foreach (['rent' => ['Osu Court Properties', 'LANDLORD'], 'power' => ['Volta Power and Water', 'UTILITY'], 'internet' => ['SkyLink Internet', 'INTERNET'],
            'media' => ['Accra Media House', 'MEDIA'], 'equipment' => ['ColdChain Equipment', 'EQUIPMENT']] as $key => [$name, $code]) {
            $this->suppliers[$key] = $this->supplierService->save($this->owner, new Supplier, ['name' => $name, 'code' => $code]);
        }
        $this->openingBalances();
    }

    public function bank(): Account
    {
        return $this->account('1130');
    }

    /** The office's work of one day. */
    public function day(CarbonImmutable $day): void
    {
        if ($day->equalTo($this->start->addDay())) {
            $this->openingStockToCapital($day);
        }
        $wholeMonth = $day->subMonthNoOverflow()->startOfMonth(); // the month before this one
        $had = $wholeMonth->endOfMonth()->gte($this->start); // and whether the group traded in it
        $jobs = [
            [$day->isMonday() && $day->gt($this->start->addDays(6)), fn () => $this->bankTakings($day)],
            [$day->day === 1, fn () => $this->monthlyBills($day)],
            [$day->day === 3 && $had, fn () => $this->bankStatement($wholeMonth, $wholeMonth->endOfMonth(), match: true)],
            [in_array($day->day, [4, 11, 18, 24], true), fn () => $this->claims($day)],
            [$day->isFriday(), fn () => $this->paySuppliers($day)],
            [$day->day === 10 && $had && $day->diffInDays($this->until) > 31, fn () => $this->close($wholeMonth)],
            [$day->day === 14 && $had, fn () => $this->remitPayroll($day, $wholeMonth)],
            [$day->day === 25 && $day->startOfMonth()->gte($this->start), fn () => $this->preparePayroll($day)],
            [$day->day === 27, fn () => $this->approvePayroll($day)],
            [$day->day === 28, fn () => $this->payPayroll($day)],
            [$day->day === 28 && $had, fn () => $this->payVat($day, $wholeMonth)],
            [(int) $this->start->diffInDays($day) === 95, fn () => $this->newFreezer($day)],
        ];
        foreach ($jobs as [$due, $job]) {
            if ($due) {
                DemoClock::at($day->setTime(16, 0));
                try {
                    $job();
                } catch (DomainException $e) {
                    $this->problem($e->getMessage());
                }
            }
        }
    }

    /** The scheduled posting of a live system (erp:gl-post), once a day. */
    public function night(CarbonImmutable $day): void
    {
        $late = $day->setTime(22, 30);
        DemoClock::at($late->gt($this->until) ? $this->until : $late);
        foreach ($this->poster->run($this->accountant->tenantId)['errors'] as $kind => $why) {
            $this->problem("Posting {$kind}: {$why}");
        }
    }

    public function finish(): void
    {
        DemoClock::at($this->until);
        $month = $this->until->startOfMonth();
        if ($this->until->day > 3 && $month->gte($this->start)) {
            $this->bankStatement($month, $this->until->subDay()->endOfDay(), match: false); // for the presenter to match
        }
        $this->budgets();
        foreach ($this->periods->blockers($this->ledger->period($this->accountant->tenantId, $this->start->toDateString())) as $why) {
            if (! str_contains($why, 'first.')) {
                $this->problem("Month-end check: {$why}");
            }
        }
    }

    public function problems(): array
    {
        return $this->problems;
    }

    public function summary(): string
    {
        return sprintf('%d running-cost bills, %d supplier payments, %d payrolls, %d claims, %d bank statements, %d months closed', $this->made['bills'], $this->made['payments'],
            $this->made['payrolls'], $this->claims, $this->made['statements'], $this->made['closed']);
    }

    /** Money, till floats and equipment on the first day, against the owner's capital. */
    private function openingBalances(): void
    {
        $lines = [];
        $add = function (string $code, int $amount, ?string $branchId) use (&$lines) { // + debit, − credit, with the owner's capital on the other side
            $lines[] = $this->line($code, $amount, $branchId);
            $lines[] = $this->line('3100', -$amount, $branchId);
        };
        $add('1130', 120000000, $this->hq->id);
        $add('1170', 1500000, $this->hq->id);
        $kinds = AssetClass::all()->keyBy('code');
        $equip = function (Branch $branch, array $row) use ($add, $kinds) {
            [$name, $kind, $cost, $age] = $row;
            $class = $kinds[$kind];
            $worn = intdiv($cost * 100, $class->life_months) * $age;
            $this->assets->register($this->accountant, ['name' => $name, 'asset_class_id' => $class->id, 'branch_id' => $branch->id,
                'acquired_on' => $this->start->subMonths($age)->toDateString(), 'cost_minor' => $cost * 100, 'opening_depreciation_minor' => $worn]);
            $add(['FURN' => '1610', 'COMP' => '1620', 'VEH' => '1630'][$kind], $cost * 100, $branch->id);
            $add('1690', -$worn, $branch->id);
        };
        $equip($this->hq, ['Office computers and server', 'COMP', 28000, 11]);
        $equip($this->hq, ['Office furniture', 'FURN', 24000, 30]);
        foreach ($this->branches as $id => $b) {
            $add('1110', 50000, $id); // the float in the till
            foreach ([['Till, printer and scanner', 'COMP', 8500, 8], ...self::EQUIPMENT[$b['module']]] as $row) {
                $equip($b['branch'], $row);
            }
        }
        $this->journals->opening($this->accountant, $this->start->toDateString(), $lines);
    }

    /** The opening stock posts against "Opening balances (to clear)"; what the owner put in is capital. */
    private function openingStockToCapital(CarbonImmutable $day): void
    {
        DemoClock::at($day->setTime(9, 30));
        $lines = [];
        foreach ($this->balances(['3300'], null, null) as $r) {
            $lines[] = $this->line('3300', -(int) $r->amount, $r->branch_id);
            $lines[] = $this->line('3100', (int) $r->amount, $r->branch_id);
        }
        if ($lines) {
            $this->journals->manual($this->accountant, $day->toDateString(), 'Opening stock put in by the owner', $lines);
        }
    }

    /** Last week's cash, MoMo and card takings of every branch go to the bank; the card company keeps its 1.5 %. */
    private function bankTakings(CarbonImmutable $day): void
    {
        $from = $day->subWeek();
        $taken = [];
        foreach (DB::table('sale_payments as p')->join('sales as s', 's.id', '=', 'p.sale_id')->where('s.status', 'posted')->where('s.occurred_at', '>=', $from)
            ->where('s.occurred_at', '<', $day)->groupBy('s.branch_id', 'p.method')->selectRaw('s.branch_id, p.method, sum(p.amount_minor) as amount')->get() as $r) {
            $taken[$r->branch_id][$r->method] = (int) $r->amount;
        }
        foreach (DB::table('shifts')->where('closed_at', '>=', $from)->where('closed_at', '<', $day)->groupBy('branch_id')->selectRaw('branch_id, sum(over_short_minor) as amount')->get() as $r) {
            $taken[$r->branch_id]['cash'] = ($taken[$r->branch_id]['cash'] ?? 0) + (int) $r->amount; // only what was really in the drawer can be banked
        }
        $fees = [];
        foreach ($this->branches as $id => $b) {
            $card = $taken[$id]['card'] ?? 0;
            $fee = intdiv($card * 15, 1000);
            foreach ([['1110', $taken[$id]['cash'] ?? 0, 'DEP', 'Cash banked'], ['1140', intdiv(($taken[$id]['momo'] ?? 0) * 97, 100), 'MOMO', 'MoMo moved to the bank'],
                ['1150', $card - $fee, 'CARD', 'Card settlement']] as [$code, $amount, $ref, $note]) {
                if ($amount > 0) {
                    $this->banking->transfer($this->accountant, $this->account($code), $this->bank(), $b['branch'], $b['branch'], $amount, $day->toDateString(),
                        "{$ref}-{$day->format('ymd')}-{$b['branch']->code}", "{$note}, week to {$day->subDay()->format('j M')}");
                }
            }
            if ($fee > 0) {
                array_push($fees, $this->line('6800', $fee, $id), $this->line('1150', -$fee, $id));
            }
        }
        if ($fees) {
            $this->journals->manual($this->accountant, $day->toDateString(), 'Card company charges, week to '.$day->subDay()->format('j M'), $fees);
        }
    }

    private function monthlyBills(CarbonImmutable $day): void
    {
        $bill = function (string $supplier, Branch $branch, string $account, string $what, int $cedis) use ($day) {
            $this->bills->create($this->accountant, $this->suppliers[$supplier], $branch, ['supplier_invoice_no' => strtoupper(substr($supplier, 0, 3)).'-'.$day->format('ym').'-'.$branch->code,
                'bill_date' => $day->toDateString(), 'due_on' => $day->addDays(7)->toDateString(),
                'lines' => [['account_id' => $this->account($account)->id, 'description' => "{$what}, {$day->format('F Y')}", 'amount_minor' => $cedis * 100]]]);
            $this->made['bills']++;
        };
        foreach ([['branch' => $this->hq, 'module' => null], ...array_values($this->branches)] as $b) {
            [$rent, $power] = self::RUNNING[$b['module']] ?? [8000, 1600];
            $bill('rent', $b['branch'], '6200', 'Rent', $rent);
            $bill('power', $b['branch'], '6300', 'Electricity and water', (int) ($power * (0.88 + $this->dice->rand() * 0.24)));
            $bill('internet', $b['branch'], '6400', 'Internet', 450);
        }
        $bill('media', $this->hq, '6700', 'Radio and social media advertising', 4500 + 500 * $this->dice->between(0, 5));
        $spent = -(int) (collect($this->balances(['1170'], $day->subMonthNoOverflow(), $day->subDay()))->where('amount', '<', 0)->sum('amount'));
        if ($spent > 0) {
            $this->banking->transfer($this->accountant, $this->bank(), $this->account('1170'), $this->hq, $this->hq, $spent, $day->toDateString(), 'PETTY-'.$day->format('ym'), 'Petty cash topped up');
        }
    }

    /** Bills due in the next three days, one payment for each supplier and branch; one supplier is kept waiting, for the overdue report. */
    private function paySuppliers(CarbonImmutable $day): void
    {
        $due = DB::table('supplier_bills')->where('status', 'posted')->where('due_on', '<=', $day->addDays(3))->whereNotIn('id', $this->paidBills)->orderBy('due_on')->orderBy('number')->get();
        foreach ($due->groupBy(fn ($b) => "{$b->supplier_id}|{$b->branch_id}") as $bills) {
            $b = $this->branches[$bills[0]->branch_id] ?? ['branch' => $this->hq, 'module' => null];
            $recent = $day->diffInDays($this->until) < 45;
            if ($recent && $b['branch']->code === 'FAKCM' && ! in_array($bills[0]->supplier_id, array_map(fn ($s) => $s->id, $this->suppliers), true)) {
                continue;
            }
            $this->payments->pay($this->owner, Supplier::findOrFail($bills[0]->supplier_id), $b['branch'], $this->bank(), 'bank', (int) $bills->sum('total_minor'),
                'TRF-'.$day->format('ymd').'-'.(++$this->made['payments']), $day->toDateString(), $bills->pluck('id')->all());
            array_push($this->paidBills, ...$bills->pluck('id')->all());
        }
    }

    /** Managers claim small spending back: approved by the owner, paid from petty cash; the newest wait for approval. */
    private function claims(CarbonImmutable $day): void
    {
        foreach (array_values($this->branches) as $i => $b) {
            if (($i + intdiv($day->day, 4)) % 4 !== 0) {
                continue;
            }
            $n = ++$this->claims;
            [$code, $what, $payee, $low, $high] = self::CLAIMS[$n % count(self::CLAIMS)];
            $claim = $this->expenses->submit($b['manager'], $b['branch'], ['spent_on' => $day->subDay()->toDateString(), 'account_id' => $this->account($code)->id,
                'description' => $what, 'payee' => $payee, 'amount_minor' => $this->dice->between($low, $high) * 100]);
            if ($day->diffInDays($this->until) < 10) {
                continue;
            }
            if ($n % 17 === 9) {
                $this->expenses->reject($this->owner, $claim, 'No receipt attached');
            } else {
                $this->expenses->approve($this->owner, $claim);
                $this->expenses->pay($this->accountant, ExpenseClaim::findOrFail($claim->id), $this->account('1170'), $day->toDateString());
            }
        }
    }

    private function preparePayroll(CarbonImmutable $day): void
    {
        // 13th month in December, and a bonus for the shop floor at the end of each other quarter.
        if ($day->month === 12) {
            $this->bonuses->give($this->hr, Employee::where('status', 'active')->get(), '13th month', $day->year, 12, 'percent', 10000, true);
        } elseif ($day->month % 3 === 0) {
            $this->bonuses->give($this->hr, Employee::where('status', 'active')->whereHas('department', fn ($q) => $q->where('name', 'Shop floor'))->get(), 'Sales bonus', $day->year, $day->month, 'percent', 1500, false);
        }
        $this->payroll->prepare($this->hr, $day->year, $day->month, $day->setDay(28)->toDateString());
    }

    private function approvePayroll(CarbonImmutable $day): void
    {
        if ($run = PayrollRun::where('year', $day->year)->where('month', $day->month)->where('status', 'draft')->first()) {
            $this->payroll->approve($this->owner, $run);
        }
    }

    private function payPayroll(CarbonImmutable $day): void
    {
        if ($run = PayrollRun::where('year', $day->year)->where('month', $day->month)->where('status', 'approved')->first()) {
            $this->payroll->pay($this->owner, $run, $this->bank(), $this->bank(), $day->toDateString()); // cash staff: drawn from the bank that morning
            $this->made['payrolls']++;
        }
    }

    /** By the 14th: last month's PAYE to GRA, and SSNIT, pensions and welfare to their funds. */
    private function remitPayroll(CarbonImmutable $day, CarbonImmutable $month): void
    {
        $this->payOver($day, $this->balances(['2220', '2230', '2231', '2232', '2233', '2234'], $month, $month->endOfMonth(), creditsOnly: true),
            'PAYE, SSNIT and pensions for '.$month->format('F Y'));
    }

    /** VAT, NHIL and GETFund of last month, less what was paid to suppliers, for each branch that owes some. */
    private function payVat(CarbonImmutable $day, CarbonImmutable $month): void
    {
        $owed = collect($this->balances(['2210', '2211', '2212', '1410', '1411', '1412'], $month, $month->endOfMonth(), notManual: true))
            ->groupBy('branch_id')->filter(fn ($g) => $g->sum('amount') < 0)->flatten(1)->all();
        $this->payOver($day, $owed, 'VAT return for '.$month->format('F Y'));
    }

    private function payOver(CarbonImmutable $day, iterable $balances, string $memo): void
    {
        $lines = [];
        foreach ($balances as $r) {
            $lines[] = $this->line($r->code, -(int) $r->amount, $r->branch_id);
            $lines[] = $this->line('1130', (int) $r->amount, $r->branch_id);
        }
        if ($lines) {
            $this->journals->manual($this->accountant, $day->toDateString(), $memo, $lines);
        }
    }

    /** A new freezer half-way: billed to the books, then on the asset register. */
    private function newFreezer(CarbonImmutable $day): void
    {
        $branch = (collect($this->branches)->firstWhere('module', 'grocery') ?? reset($this->branches))['branch'];
        $this->bills->create($this->accountant, $this->suppliers['equipment'], $branch, ['supplier_invoice_no' => 'CC-'.$day->format('ymd'), 'bill_date' => $day->toDateString(),
            'due_on' => $day->addDays(14)->toDateString(), 'lines' => [['account_id' => $this->account('1620')->id, 'description' => 'Island freezer', 'amount_minor' => 2650000]]]);
        $this->assets->register($this->accountant, ['name' => 'Island freezer', 'asset_class_id' => AssetClass::where('code', 'COMP')->value('id'), 'branch_id' => $branch->id,
            'acquired_on' => $day->toDateString(), 'cost_minor' => 2650000, 'serial_no' => 'DEMO-IF-001']);
    }

    /**
     * The bank's statement for a month: one line for each payment or deposit, a day or so after the books, with the
     * bank's own charges. Earlier months are matched; the newest is imported only, for the presenter to match.
     */
    private function bankStatement(CarbonImmutable $from, CarbonImmutable $to, bool $match): void
    {
        $rows = [];
        foreach (collect($this->banking->unmatchedLedger($this->current, $to->toDateString()))->groupBy('number') as $number => $lines) {
            $date = CarbonImmutable::parse($lines[0]->entry_date)->addDays($this->dice->between(0, 2));
            $date = $date->lt($from) ? $from : $date;
            if ($date->lte($to)) { // later ones show on the next statement
                $rows[] = [$date, $lines[0]->memo, $number, (int) $lines->sum('amount_minor'), $lines->pluck('id')->all()];
            }
        }
        $rows[] = [$to, 'ACCOUNT MAINTENANCE FEE', 'FEE-'.$from->format('ym'), -4500, null];
        $rows[] = [$to, 'SMS ALERT CHARGES', 'SMS-'.$from->format('ym'), -1200, null];
        usort($rows, fn ($a, $b) => [$a[0]->toDateString(), $a[2]] <=> [$b[0]->toDateString(), $b[2]]);
        $money = fn (int $minor) => number_format($minor / 100, 2, '.', '');
        $csv = "Date,Description,Reference,Money in,Money out,Balance\n";
        foreach ($rows as [$date, $what, $ref, $amount]) {
            $this->statement += $amount;
            $csv .= implode(',', [$date->format('d/m/Y'), '"'.str_replace('"', '', mb_strtoupper($what)).'"', $ref, $amount > 0 ? $money($amount) : '', $amount < 0 ? $money(-$amount) : '',
                $money($this->statement)])."\n";
        }
        $this->banking->import($this->accountant, $this->current, 'gcb-statement-'.$from->format('Y-m').'.csv', $csv, ['delimiter' => ',', 'header_rows' => 1, 'date' => 'Date',
            'date_format' => 'd/m/Y', 'description' => 'Description', 'reference' => 'Reference', 'money_in' => 'Money in', 'money_out' => 'Money out', 'balance' => 'Balance']);
        $this->made['statements']++;
        if (! $match) {
            return;
        }
        $open = BankStatementLine::where('bank_account_id', $this->current->id)->where('status', 'open')->get()->keyBy('reference');
        foreach ($rows as [, $what, $ref, , $ledgerIds]) {
            $ledgerIds ? $this->banking->match($this->accountant, $this->current, [$open[$ref]->id], $ledgerIds)
                : $this->banking->postFromStatement($this->accountant, $this->current, $open[$ref], $this->account('6800'), $this->hq, ucfirst(mb_strtolower($what)));
        }
    }

    private function close(CarbonImmutable $month): void
    {
        $this->ledger->period($this->owner->tenantId, $month->toDateString());
        // Months close in order: the first time, the empty ones before the group opened close with it.
        foreach (FiscalPeriod::where('status', 'open')->where('starts_on', '<=', $month->toDateString())->orderBy('starts_on')->get() as $period) {
            $this->periods->close($this->owner, $period);
        }
        $this->made['closed']++;
    }

    /** This year's budget for every branch, near what really happened: some lines over, some under, as in life. */
    private function budgets(): void
    {
        $year = $this->until->year;
        $actual = [];
        foreach (DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('a.type', ['income', 'expense'])->whereNotNull('l.branch_id')
            ->whereIn('a.code', ['4100', '5100', '6100', '6110', '6200', '6300', '6400', '6500', '6600', '6700'])->whereYear('l.entry_date', $year)
            ->groupBy('l.branch_id', 'l.account_id', 'a.type')->groupByRaw('extract(month from l.entry_date)')
            ->selectRaw('l.branch_id, l.account_id, a.type, extract(month from l.entry_date)::int as m, sum(l.amount_minor) as amount')->orderBy('l.branch_id')->orderBy('l.account_id')->get() as $r) {
            $actual[$r->branch_id][$r->account_id][(int) $r->m] = (int) ($r->type === 'income' ? -$r->amount : $r->amount);
        }
        foreach ($actual as $branchId => $accounts) {
            $rows = [];
            foreach ($accounts as $accountId => $months) {
                unset($months[$this->until->month]); // only whole months say what is normal
                if ($this->start->day > 1 && $this->start->year === $year) {
                    unset($months[$this->start->month]);
                }
                $usual = $months ? array_sum($months) / count($months) : 0;
                $aim = 0.93 + $this->dice->rand() * 0.16;
                $rows[$accountId] = array_map(fn ($m) => max(0, (int) round($usual * $aim * (0.94 + $m * 0.01) / 10000) * 10000), range(1, 12)); // whole hundreds of cedis
            }
            $this->budgets->save($this->owner, $year, Branch::findOrFail($branchId), $rows);
        }
    }

    /**
     * Ledger balances by account and branch between two dates (both included).
     *
     * @return list<object{code: string, branch_id: ?string, amount: int}>
     */
    private function balances(array $codes, ?CarbonImmutable $from, ?CarbonImmutable $to, bool $creditsOnly = false, bool $notManual = false): array
    {
        return DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->whereIn('a.code', $codes)->when($from, fn ($q) => $q->where('l.entry_date', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->where('l.entry_date', '<=', $to->toDateString()))->when($creditsOnly, fn ($q) => $q->where('l.amount_minor', '<', 0))
            ->when($notManual, fn ($q) => $q->where('e.kind', '<>', 'manual'))
            ->groupBy('a.code', 'l.branch_id')->havingRaw('sum(l.amount_minor) <> 0')->orderBy('a.code')->orderBy('l.branch_id')
            ->selectRaw('a.code, l.branch_id, sum(l.amount_minor) as amount')->get()->all();
    }

    /** + debit, − credit. */
    private function line(string $code, int $amount, ?string $branchId): array
    {
        return ['account_id' => $this->account($code)->id, 'debit_minor' => max(0, $amount), 'credit_minor' => max(0, -$amount), 'branch_id' => $branchId];
    }

    private function account(string $code): Account
    {
        return $this->accounts[$code] ??= Account::where('code', $code)->firstOrFail();
    }

    private function problem(string $why): void
    {
        $this->problems[$why] = ($this->problems[$why] ?? 0) + 1;
    }
}
