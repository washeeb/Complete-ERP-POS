<?php

namespace App\Domain\Demo;

use App\Domain\Clock\ClockService;
use App\Domain\Hr\AttendanceService;
use App\Domain\Hr\HrService;
use App\Domain\Hr\PayItems;
use App\Domain\Hr\Salaries;
use App\Domain\Hr\Timesheet;
use App\Domain\Hr\WorkTimeService;
use App\Domain\Support\Actor;
use App\Models\Account;
use App\Models\Branch;
use App\Models\ClockDevice;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayItem;
use App\Models\User;
use App\Models\WorkPattern;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Sales demo, part 4: the people. Everyone who signs in is an employee, and each branch has staff who do not; with
 * departments, salaries, hours clocked at the till, leave (some still waiting for an answer) and salary advances.
 * Names, numbers and accounts are made up.
 */
final class DemoPeople
{
    /** Two more people a branch, who do not sign in: [job title, department, basic salary in GH₵]. */
    private const SUPPORT = [
        'pharmacy' => [['Medicine Counter Assistant', 'SHOP', 1700], ['Delivery Rider', 'OPS', 1400]],
        'restaurant' => [['Head Cook', 'OPS', 2600], ['Kitchen Assistant', 'OPS', 1300]],
        'grocery' => [['Stock Keeper', 'OPS', 1800], ['Shelf Attendant', 'SHOP', 1300]],
        'fashion' => [['Visual Merchandiser', 'SHOP', 1900], ['Tailor', 'OPS', 1700]],
        'electronics' => [['Repair Technician', 'OPS', 2400], ['Sales Adviser', 'SHOP', 1800]],
        'retail_wholesale' => [['Warehouse Supervisor', 'OPS', 2300], ['Loader', 'OPS', 1300]],
        'manufacturing' => [['Production Supervisor', 'OPS', 3200], ['Machine Operator', 'OPS', 1900]],
        'services' => [['Senior Therapist', 'SHOP', 2200], ['Receptionist', 'SHOP', 1600]],
    ];

    private const TILL_TITLE = ['pharmacy' => 'Pharmacist', 'restaurant' => 'Waiter', 'services' => 'Stylist / Therapist'];

    private const TILL_PAY = ['pharmacy' => 4600, 'restaurant' => 1500, 'services' => 1900];

    private const FIRST = ['Kwame', 'Akua', 'Kofi', 'Ama', 'Yaw', 'Esi', 'Kwaku', 'Adjoa', 'Kojo', 'Afua', 'Fiifi', 'Maame', 'Nii', 'Naa', 'Edem', 'Sena', 'Ibrahim', 'Amina', 'Paa', 'Araba'];

    private const LAST = ['Boateng', 'Ansah', 'Tetteh', 'Osei', 'Asare', 'Lamptey', 'Agyei', 'Addai', 'Quaye', 'Donkor', 'Amoah', 'Mensah', 'Sackey', 'Gyasi', 'Abubakar', 'Ofosu', 'Nartey'];

    private const BANKS = ['GCB Bank', 'Ecobank Ghana', 'Absa Bank Ghana', 'Fidelity Bank Ghana', 'Stanbic Bank Ghana'];

    /** @var list<Employee> */
    private array $staff = [];

    /** @var array<string, array{0: User, 1: Device, 2: Employee}> managers who clock in, by username */
    private array $managers = [];

    private DemoClock $dice;

    private Actor $hr;

    private Actor $owner;

    private int $leaves = 0;

    /** @var array<string, string> name => id */
    private array $shifts = [];

    /** @var list<array{0: Employee, 1: ClockDevice}> staff without a sign-in who scan in at a clock-in device (add-on) */
    private array $scanners = [];

    /** @var list<ClockDevice> */
    private array $clocks = [];

    public function __construct(private readonly HrService $service, private readonly AttendanceService $attendance, private readonly WorkTimeService $time,
        private readonly ClockService $clock, private readonly PayItems $items, private readonly Salaries $salaries)
    {
        $this->dice = new DemoClock(101);
    }

    /** @param array<string, array{branches: list<Branch>}> $businesses */
    public function open(Actor $owner, array $businesses, CarbonImmutable $start): void
    {
        $login = fn (string $username) => User::where('username', $username)->firstOrFail();
        $this->owner = $owner;
        $this->hr = Actor::user($login(config('demo.people.hr.username')), 'cli');
        $departments = [];
        foreach (['MGMT' => 'Management', 'FIN' => 'Finance and HR', 'SHOP' => 'Shop floor', 'OPS' => 'Operations'] as $code => $name) {
            $departments[$code] = $this->service->saveDepartment($this->hr, new Department, $code, $name)->id;
        }
        // The company's own types beside transport and meal, as a client would add them.
        $housing = $this->items->save($this->hr, new PayItem, ['name' => 'Housing allowance', 'kind' => 'allowance', 'basis' => 'percent', 'default_bp' => 1000, 'follows_leave' => true])->id;
        $union = $this->items->save($this->hr, new PayItem, ['name' => 'Staff union dues', 'kind' => 'deduction', 'basis' => 'percent', 'default_bp' => 100])->id;
        $hire = function (string $name, Branch $branch, string $title, string $department, int $pay, ?User $user = null, array $more = []) use ($departments, $start, $housing, $union): Employee {
            $n = count($this->staff) + 1;
            $method = $pay >= 2000 ? 'bank' : ($n % 5 === 0 ? 'cash' : 'momo');
            $contract = $n % 9 === 0;

            $e = $this->staff[] = $this->service->saveEmployee($this->hr, new Employee, $more + [
                'name' => $name, 'branch_id' => $branch->id, 'department_id' => $departments[$department], 'job_title' => $title, 'user_id' => $user?->id,
                'employment_type' => $contract ? 'contract' : 'permanent', 'contract_end' => $contract ? $start->addMonths(18)->toDateString() : null,
                'hire_date' => $start->subMonths($this->dice->between(4, 60))->startOfMonth()->toDateString(),
                'date_of_birth' => $start->subYears($this->dice->between(23, 52))->subDays($this->dice->between(0, 360))->toDateString(),
                // Payslips by e-mail: made-up addresses that can never be delivered (the demo sends nothing anyway); every
                // seventh person without a sign-in has none, so the sent list shows why one went by message only.
                'email' => $user?->email ?? ($n % 7 === 0 ? null : Str::slug($name, '.').'@demo.zionex.test'),
                'phone' => sprintf('0200 000 %03d', $n), 'ssnit_no' => sprintf('DEMO%08d', $n), 'ghana_card_no' => sprintf('GHA-%09d-%d', $n, $n % 10),
                'pay_method' => $method, 'bank_name' => $method === 'bank' ? self::BANKS[$n % count(self::BANKS)] : null,
                'bank_account_no' => $method === 'bank' ? sprintf('000000%07d', $n) : null, 'momo_number' => $method === 'momo' ? sprintf('0200000%03d', $n) : null,
                'basic_salary_minor' => $pay * 100, 'welfare_minor' => 2000,
                'pay_items' => array_merge([['code' => 'TRANSPORT', 'amount_minor' => $pay >= 4000 ? 60000 : 20000]], $pay >= 4000 ? [['pay_item_id' => $housing, 'percent_bp' => 1000]] : [['code' => 'MEAL', 'amount_minor' => 15000]],
                    $n % 3 === 0 ? [['pay_item_id' => $union, 'percent_bp' => 100]] : [])]);
            if ($n % 4 === 0) { // a rise from the second month, so the salary history has something to show
                $this->salaries->set($this->hr, $e, (int) round($pay * 1.08 / 10) * 1000, $start->addMonth()->startOfMonth()->toDateString(), 'Yearly review');
            }

            return $e;
        };

        $hq = Branch::where('is_hq', true)->firstOrFail();
        $accountant = $login(config('demo.people.accountant.username'));
        $hire($accountant->name, $hq, 'Accountant', 'FIN', 6500, $accountant, ['tier3_bp' => 500]);
        $hire($this->hr->user->name, $hq, 'HR Manager', 'FIN', 6200, $this->hr->user, ['tier3_bp' => 500]);
        $k = 0;
        foreach ($businesses as $module => $b) {
            $manager = $login('mgr.'.str_replace('_', '', $module));
            $this->managers[$manager->username] = [$manager, Device::where('branch_id', $b['branches'][0]->id)->where('kind', 'pos')->firstOrFail(),
                $hire($manager->name, $b['branches'][0], 'Branch Manager', 'MGMT', $module === 'manufacturing' ? 7200 : 5800, $manager)];
            foreach ($b['branches'] as $branch) {
                $straight = DemoTrading::straight($branch->code);
                foreach (['till', 'relief'] as $turn) {
                    $person = $login($turn.'.'.strtolower($branch->code));
                    $hire($person->name, $branch, self::TILL_TITLE[$module] ?? 'Teller', 'SHOP', self::TILL_PAY[$module] ?? 1600, $person,
                        ($module === 'services' ? ['takes_appointments' => true] : []) + ($straight === 'agreed' ? ['standard_day_hours' => 10, 'overtime_paid' => false] : []));
                }
                if ($rep = User::where('username', 'rep.'.strtolower($branch->code))->first()) {
                    $hire($rep->name, $branch, 'Van Sales Rep', 'SHOP', 2200, $rep);
                }
                if ($rider = User::where('username', 'rider.'.strtolower($branch->code))->first()) {
                    $hire($rider->name, $branch, 'Delivery Rider', 'OPS', 1700, $rider);
                }
                foreach (self::SUPPORT[$module] as [$title, $department, $pay]) {
                    $hire(self::FIRST[$k % count(self::FIRST)].' '.self::LAST[($k * 5 + 3) % count(self::LAST)], $branch, $title, $department, $pay);
                    $k++;
                }
            }
        }
        $this->hours($start);
        $this->clocks($businesses);
    }

    /**
     * Where the add-on is on: a Hikvision face terminal at the factory and a ZKTeco fingerprint reader at the wholesale
     * warehouse. The staff there without a sign-in scan in and out on them; a new casual's number waits for HR to link it.
     *
     * @param  array<string, array{branches: list<Branch>}>  $businesses
     */
    private function clocks(array $businesses): void
    {
        if (! ClockService::enabled()) {
            return;
        }
        $at = ['manufacturing' => ['Staff door (face)', 'hikvision'], 'retail_wholesale' => ['Warehouse gate (fingerprint)', 'zkteco']];
        $no = 1001;
        foreach ($at as $module => [$name, $brand]) {
            $branch = collect($businesses[$module]['branches'] ?? [])->last();
            if (! $branch || ! in_array($brand, ClockService::brands(), true)) {
                continue;
            }
            $device = $this->clocks[] = $this->clock->save($this->hr, new ClockDevice, ['name' => $name, 'brand' => $brand, 'branch_id' => $branch->id,
                'connection' => 'push', 'serial_no' => $brand === 'zkteco' ? 'DEMO'.strtoupper(substr($branch->code, 0, 4)).'01' : null, 'kind_from' => $brand === 'zkteco' ? 'order' : 'device']);
            foreach ($this->staff as $e) {
                if ($e->branch_id === $branch->id && $e->user_id === null) {
                    $this->clock->link($this->hr, $e, (string) $no++);
                    $this->scanners[] = [$e->fresh(), $device];
                }
            }
        }
    }

    /** Shifts and the weekly hours of the branch managers, who clock in without a till shift. */
    private function hours(CarbonImmutable $start): void
    {
        foreach ([['Office', '08:00', '16:00', 0, 'brand'], ['Morning', '07:30', '14:00', 0, 'success'], ['Afternoon', '14:00', '21:00', 0, 'warning'], ['Straight day', '07:30', '19:00', 60, 'important']] as [$name, $from, $to, $break, $colour]) {
            $this->shifts[$name] = $this->time->saveShift($this->hr, new WorkShift, ['name' => $name, 'starts_at' => $from, 'ends_at' => $to, 'break_minutes' => $break, 'colour' => $colour])->id;
        }
        $week = $this->time->savePattern($this->hr, new WorkPattern, 'Monday to Saturday, office', array_fill_keys(range(1, 6), $this->shifts['Office']));
        $this->time->assign($this->hr, $week, array_map(fn ($m) => $m[2]->id, array_values($this->managers)), [], $start->toDateString());
    }

    /** The tellers' shifts this week and next, as they really work them (DemoTrading); next week's is a draft to publish. */
    private function rota(CarbonImmutable $monday, CarbonImmutable $start): void
    {
        foreach (Branch::where('is_hq', false)->get() as $branch) {
            $straight = DemoTrading::straight($branch->code);
            $cells = [];
            foreach (['till', 'relief'] as $k => $turn) {
                $person = User::where('username', $turn.'.'.strtolower($branch->code))->value('id');
                if (! $e = Employee::where('user_id', $person)->where('branch_id', $branch->id)->first()) {
                    continue;
                }
                foreach (range(0, 13) as $i) {
                    $day = $monday->addDays($i);
                    $shift = $straight ? ((int) $start->diffInDays($day) % 2 === $k ? 'Straight day' : '') : ['Morning', 'Afternoon'][$k];
                    $cells[$shift][] = ['employee' => $e->id, 'date' => $day->toDateString()];
                }
            }
            foreach ($cells as $shift => $some) {
                $this->time->setRota($this->hr, $branch, $some, $shift === '' ? null : $this->shifts[$shift]);
            }
            $this->time->publishRota($this->hr, $branch, $monday->toDateString());
        }
    }

    /** Before the payroll HR approves the month's overtime; what comes after is left for the presenter. */
    private function approveOvertime(CarbonImmutable $day): void
    {
        $people = Employee::whereNotNull('user_id')->where('user_id', '<>', $this->hr->id)->get();
        $sheets = new Timesheet($people, $day->startOfMonth()->toDateString(), $day->toDateString(), 'UTC');
        $days = $people->flatMap(fn ($e) => collect($sheets->of($e->id)['days'])->filter(fn ($d) => ($d['overtime']['status'] ?? '') === 'waiting')->map(fn ($d) => ['employee' => $e->id, 'date' => $d['date']])->values())->all();
        if ($days) {
            $this->time->decideOvertime($this->hr, $days, true, null, 'UTC');
        }
    }

    /** The day's clocking, leave and advances (tellers clock in with their shifts: DemoTrading). */
    public function day(CarbonImmutable $day, CarbonImmutable $start, CarbonImmutable $until, Account $bank): void
    {
        $this->leave($day, $until);
        if ($day->day === 25) { // the payroll is prepared today
            DemoClock::at($day->setTime(9, 0));
            $this->approveOvertime($day->subDay());
        }
        if ((int) $day->diffInDays($until->startOfDay()) === 1) {
            DemoClock::at($day->setTime(12, 0));
            $this->rota($until->startOfWeek(), $start);
        }
        $since = (int) $start->diffInDays($day);
        if (in_array($since, [21, 75, 130], true)) {
            DemoClock::at($day->setTime(11, 0));
            $loan = $since === 75;
            $this->service->issueLoan($this->hr, $this->staff[(10 + $since) % count($this->staff)], $loan ? 'loan' : 'advance', $loan ? 600000 : 80000, $loan ? 100000 : 40000,
                $day->addMonthNoOverflow()->startOfMonth()->toDateString(), $bank, $day->toDateString(), $loan ? 'School fees' : 'Advance on salary');
        }
        if ($day->isSunday()) {
            return;
        }
        $this->scans($day, $until);
        foreach ($this->managers as [$user, $device, $employee]) {
            if ($this->away($employee, $day)) {
                continue;
            }
            $late = $this->dice->rand() < 0.06 ? $this->dice->between(20, 55) : 0;
            $this->clock($device, $user, 'in', $day->setTime(7, 50)->addMinutes($this->dice->between(0, 12) + $late), $until);
            $out = $day->day >= 28 ? $day->setTime(18, 0) : $day->setTime(15, 50); // month-end stock-taking runs late
            $this->clock($device, $user, 'out', $out->addMinutes($this->dice->between(0, 15)), $until);
        }
    }

    /** The day's scans on the clock-in devices; the last three days a casual nobody has linked yet scans in too. */
    private function scans(CarbonImmutable $day, CarbonImmutable $until): void
    {
        $by = [];
        foreach ($this->scanners as [$e, $device]) {
            if ($this->away($e, $day)) {
                continue;
            }
            $in = $day->setTime(7, 25)->addMinutes($this->dice->between(0, 30) + ($this->dice->rand() < 0.05 ? $this->dice->between(25, 50) : 0));
            $by[$device->id][] = ['clock_no' => $e->clock_no, 'at' => $in, 'state' => 'in', 'verify' => $device->brand === 'zkteco' ? '1' : 'face'];
            if ($this->dice->rand() < 0.08) { // scanned twice to be sure
                $by[$device->id][] = ['clock_no' => $e->clock_no, 'at' => $in->addSeconds(40), 'state' => 'in', 'verify' => $device->brand === 'zkteco' ? '1' : 'face'];
            }
            $by[$device->id][] = ['clock_no' => $e->clock_no, 'at' => $day->setTime(16, 30)->addMinutes($this->dice->between(0, 25)), 'state' => 'out', 'verify' => $device->brand === 'zkteco' ? '1' : 'face'];
        }
        $first = $this->clocks[0] ?? null;
        if ($first && (int) $day->diffInDays($until->startOfDay()) <= 3) {
            $by[$first->id][] = ['clock_no' => '1099', 'name' => 'Kwesi (casual)', 'at' => $day->setTime(7, 40)->addMinutes($this->dice->between(0, 10)), 'state' => 'in', 'verify' => 'face'];
        }
        foreach ($this->clocks as $device) {
            $scans = array_values(array_filter($by[$device->id] ?? [], fn ($s) => $s['at']->lte($until)));
            if ($scans) {
                DemoClock::at(max(array_column($scans, 'at')));
                $this->clock->record(Actor::system($device->tenant_id, $device->name, 'device'), $device, $device->branch_id, $scans);
                ClockService::seen($device->fresh());
            }
        }
    }

    public function clock(Device $device, User $user, string $kind, CarbonImmutable $at, CarbonImmutable $until): void
    {
        if ($at->lte($until)) {
            DemoClock::at($at);
            $this->attendance->clock($device, $user, $kind, (string) Str::uuid7(), $at, 'till');
        }
    }

    public function summary(): string
    {
        return count($this->staff)." employees, {$this->leaves} leave requests".($this->clocks ? ', '.count($this->clocks).' clock-in devices' : '');
    }

    private function away(Employee $e, CarbonImmutable $day): bool
    {
        return LeaveRequest::where('employee_id', $e->id)->where('status', 'approved')->where('starts_on', '<=', $day->toDateString())
            ->where('ends_on', '>=', $day->toDateString())->exists();
    }

    /** Every other Wednesday someone asks for leave; those of the last three days are left for the presenter to answer. */
    private function leave(CarbonImmutable $day, CarbonImmutable $until): void
    {
        $left = (int) $day->diffInDays($until->startOfDay());
        $waiting = $left >= 1 && $left <= 3;
        if (! $waiting && ! ($day->isWednesday() && $day->weekOfYear % 2 === 0)) {
            return;
        }
        $n = ++$this->leaves;
        // Managers and staff who are not on a till (the tills trade every day).
        $pool = array_values(array_filter($this->staff, fn (Employee $e) => ! $e->user_id || in_array($e->job_title, ['Branch Manager', 'Accountant'], true)));
        $from = $day->addDays(12)->next(CarbonImmutable::MONDAY);
        DemoClock::at($day->setTime(10, 15));
        $type = LeaveType::where('code', $n % 8 === 5 ? 'UNPAID' : 'ANNUAL')->firstOrFail();
        [$first, $last] = [$from->toDateString(), $from->addDays([4, 2, 4, 11][$n % 4])->toDateString()];
        // Whoever is next, has the days left and is not already away.
        $person = collect($pool)->keys()->map(fn (int $i) => $pool[($n * 7 + $i) % count($pool)])->first(fn (Employee $e) => (HrService::leaveBalance($e, $type, $from->year) ?? 99) >= HrService::workingDays($first, $last)
            && ! LeaveRequest::where('employee_id', $e->id)->where('starts_on', '<=', $last)->where('ends_on', '>=', $first)->exists());
        if (! $person) {
            return;
        }
        $request = $this->service->requestLeave($this->hr, $person, $type, $first, $last, ['Family visit', 'Rest', 'Wedding', 'Funeral in the home town'][$n % 4]);
        if (! $waiting) {
            DemoClock::at($day->setTime(15, 30));
            $refuse = $n % 7 === 6;
            $this->service->decideLeave($this->owner, $request, ! $refuse, $refuse ? 'Stock-taking week: please choose another date' : null);
        }
    }
}
