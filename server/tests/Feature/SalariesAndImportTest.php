<?php

use App\Domain\Hr\HrService;
use App\Domain\Hr\PayrollService;
use App\Domain\Hr\Salaries;
use App\Domain\Imports\ImportService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\DataImport;
use App\Models\Employee;
use App\Models\EmployeePayItem;
use App\Models\EmployeeSalary;
use App\Models\PayItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Salaries by month, and employees with their pay from a file (owner 2026-12-24).
beforeEach(function () {
    Carbon::setTestNow('2026-10-10 09:00:00');
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    $this->hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->fm = withMfa(staff($this->owner, 'kwame', 5, 'finance_manager'));
    $this->hire = fn (string $name, array $more = []) => app(HrService::class)->saveEmployee(actorFor($this->hrm), new Employee, $more + ['name' => $name, 'branch_id' => $this->hq->id, 'hire_date' => '2025-01-15',
        'employment_type' => 'permanent', 'pay_method' => 'cash', 'basic_salary_minor' => 300000]);
    $this->month = function (int $m) {
        $run = app(PayrollService::class)->prepare(actorFor($this->hrm), 2026, $m);
        app(PayrollService::class)->approve(actorFor($this->fm), $run);

        return $run->payslips()->get()->mapWithKeys(fn ($p) => [$p->employee['name'] => collect($p->lines)->firstWhere('code', 'BASIC')['amount_minor']])->all();
    };
    $this->import = function (string $csv, bool $commit = true, $user = null) {
        $path = tempnam(sys_get_temp_dir(), 'emp');
        file_put_contents($path, $csv);

        return app(ImportService::class)->run(actorFor($user ?? $this->hrm), 'employees', $path, 'staff.csv', [], null, $commit);
    };
});
afterEach(fn () => Carbon::setTestNow());

it('pays each month the salary that holds in it', function () {
    $ama = ($this->hire)('Ama');
    $svc = app(Salaries::class);
    $svc->set(actorFor($this->hrm), $ama, 350000, '2026-11-01', 'Yearly review');
    expect(Salaries::of($ama, '2026-10-31'))->toBe(300000)->and(Salaries::of($ama, '2026-11-01'))->toBe(350000);
    expect(($this->month)(10))->toBe(['Ama' => 300000])->and(($this->month)(11))->toBe(['Ama' => 350000]);
    expect(fn () => $svc->set(actorFor($this->hrm), $ama, 400000, '2026-11-01'))->toThrow(DomainException::class, 'from December 2026')
        ->and(fn () => $svc->remove(actorFor($this->hrm), EmployeeSalary::orderByDesc('starts_on')->first()))->toThrow(DomainException::class, 'already approved')
        ->and(fn () => $svc->set(actorFor($this->hrm), $ama, 350000, '2026-12-01'))->toThrow(DomainException::class, 'already')
        ->and(fn () => $svc->set(actorFor($this->fm), $ama, 1, '2026-12-01'))->toThrow(AccessDenied::class);

    // A draft worked out before a rise cannot be approved.
    $dec = app(PayrollService::class)->prepare(actorFor($this->hrm), 2026, 12);
    $rise = $svc->set(actorFor($this->hrm), $ama, 400000); // no month: the first one not paid
    expect($rise->starts_on->toDateString())->toBe('2026-12-01');
    expect(fn () => app(PayrollService::class)->approve(actorFor($this->fm), $dec))->toThrow(DomainException::class, 'Recalculate');
    $svc->remove(actorFor($this->hrm), $rise);
    expect(app(PayrollService::class)->approve(actorFor($this->fm), $dec)->status)->toBe('approved');
});

it('keeps the salary through the upgrade and back', function () {
    $ama = ($this->hire)('Ama');
    app(Salaries::class)->set(actorFor($this->hrm), $ama, 350000, '2027-06-01');
    $m = require database_path('migrations/2027_02_20_100001_employee_salaries.php');
    $m->down();
    expect((int) DB::table('employees')->value('basic_salary_minor'))->toBe(300000);
    $m->up();
    expect(EmployeeSalary::sole())->amount_minor->toBe(300000)->and(EmployeeSalary::sole()->starts_on->toDateString())->toBe('2025-01-01');
});

it('changes a salary on the page and shows the history', function () {
    $ama = ($this->hire)('Ama');
    $this->actingAs($this->hrm, 'web');
    $form = $this->postJson("/office-api/employees/{$ama->id}/salary", ['amount' => '3500', 'from' => '2027-01', 'reason' => 'Promotion'])->assertOk()->json('form');
    expect($form['values']['basic_salary'])->toBe('3000.00')->and($form['salaries'][0])->toMatchArray(['from' => 'January 2027', 'amount' => 350000, 'when' => 'later', 'can_remove' => true, 'reason' => 'Promotion'])
        ->and($form['salaries'][1])->toMatchArray(['when' => 'now', 'can_remove' => false]);
    // Saving the page does not touch the planned rise.
    $this->postJson("/office-api/employees/{$ama->id}", array_diff_key($form['values'], ['basic_salary' => 1]))->assertOk();
    $this->postJson("/office-api/employees/{$ama->id}", $form['values'])->assertOk();
    expect(EmployeeSalary::count())->toBe(2);
    $this->postJson("/office-api/employees/{$ama->id}/salary/{$form['salaries'][0]['id']}/remove")->assertOk();
    expect(EmployeeSalary::count())->toBe(1);
    $this->actingAs($this->fm, 'web')->postJson("/office-api/employees/{$ama->id}/salary", ['amount' => '1', 'from' => '2027-01'])->assertForbidden();
});

it('imports new people and raises from a file, and leaves the rest alone', function () {
    $transport = PayItem::where('code', 'TRANSPORT')->sole();
    $ama = ($this->hire)('Ama', ['ghana_card_no' => 'GHA-1', 'pay_items' => [['code' => 'TRANSPORT', 'amount_minor' => 20000]]]);
    $kojo = ($this->hire)('Kojo');
    $csv = "number,name,branch,hire_date,ghana_card_no,pay_method,momo_number,basic_salary,pay_from,Transport allowance,Meal allowance\n"
        .",,,,GHA-1,,,3500,2026-12,300,\n"
        ."{$kojo->number},,,,,,,3000,,,150\n"
        .",Esi Badu,HQ,05/10/2026,GHA-3,,0244000111,\"2,500\",,200,\n";
    $check = ($this->import)($csv, false);
    expect($check->rows_error)->toBe(0, json_encode($check->errors))->and(Employee::count())->toBe(2);
    $done = ($this->import)($csv);
    expect($done->status)->toBe('imported')->and(array_intersect_key($done->summary, ['created' => 1, 'updated' => 1]))->toEqual(['created' => 1, 'updated' => 2])
        ->and(is_file($done->stored_path))->toBeFalse(); // it held pay
    expect(Salaries::of($ama, '2026-11-30'))->toBe(300000)->and(Salaries::of($ama, '2026-12-01'))->toBe(350000);
    $lines = EmployeePayItem::where('employee_id', $ama->id)->orderBy('amount_minor')->get()->map(fn ($x) => [$x->amount_minor, $x->starts_on?->toDateString(), $x->ends_on?->toDateString()])->all();
    expect($lines)->toBe([[20000, null, '2026-11-30'], [30000, '2026-12-01', null]]);
    $esi = Employee::where('name', 'Esi Badu')->sole();
    expect($esi)->pay_method->toBe('momo')->and($esi->hire_date->toDateString())->toBe('2026-10-05')->and(Salaries::of($esi, '2026-10-31'))->toBe(250000);

    // The current data, imported again as it is, changes nothing.
    $i = ImportService::importer('employees');
    $out = fopen('php://temp', 'r+');
    fputcsv($out, $i->headings());
    foreach ($i->exportRows(actorFor($this->hrm), [], null) as $r) {
        fputcsv($out, $r);
    }
    rewind($out);
    $same = ($this->import)(stream_get_contents($out));
    expect($same->rows_error)->toBe(0, json_encode($same->errors))->and($same->summary['unchanged'])->toBe(3);
    // 0 stops an allowance from the month given.
    ($this->import)("number,Transport allowance,pay_from\n{$ama->number},0,2027-02\n");
    expect(EmployeePayItem::where('employee_id', $ama->id)->where('pay_item_id', $transport->id)->max('ends_on'))->toStartWith('2027-01-31');
});

it('refuses rows that would redirect wages, repeat a person or change a paid month', function () {
    $ama = ($this->hire)('Ama', ['pay_method' => 'momo', 'momo_number' => '0244000111', 'phone' => '0244000111']);
    ($this->month)(10);
    $errors = fn (string $csv) => collect(($this->import)($csv)->errors)->pluck('message')->implode(' ');
    expect($errors("number,momo_number\n{$ama->number},0244999999\n"))->toContain('on their page')
        ->and($errors("name,hire_date,branch\nama,2026-10-01,HQ\n"))->toContain('already an employee')
        ->and($errors("number,basic_salary,pay_from\n{$ama->number},4000,2026-10\n"))->toContain('from November 2026')
        ->and($errors("name,hire_date,branch\nYaw,2026-10-01,Nowhere\n"))->toContain('No branch')
        ->and($errors("number,basic_salary\nEMP-9,1\n"))->toContain('No employee');
    expect(Salaries::of($ama, '2026-12-01'))->toBe(300000)->and(Employee::count())->toBe(1);
    expect(fn () => ($this->import)("name\nX\n", true, $this->fm))->toThrow(AccessDenied::class);
});

it('shows an import only to people who may run that kind', function () {
    $r = ($this->import)("name,hire_date,branch,basic_salary\nYaw,2026-10-01,Nowhere,9000\n");
    $this->actingAs($this->hrm, 'web');
    $page = $this->getJson('/office-api/system/import?type=employees')->assertOk()->json();
    expect($page['type'])->toBe('employees')->and($page['history'])->toHaveCount(1)->and(array_column($page['types'], 'id'))->toBe(['employees']);
    $this->getJson("/office-api/system/import/{$r->id}")->assertOk();
    $keeper = withMfa(staff($this->owner, 'yaw', 4, 'pharmacist')); // imports medicines, not staff
    $this->actingAs($keeper, 'web');
    $other = $this->getJson('/office-api/system/import')->assertOk()->json();
    expect(array_column($other['types'], 'id'))->not->toContain('employees')->and($other['history'])->toBe([]);
    $this->getJson("/office-api/system/import/{$r->id}")->assertNotFound();
    $this->get("/office-api/system/import/{$r->id}/errors")->assertNotFound();
    expect(DataImport::count())->toBe(1);
});

it('deletes a staff file that nobody imported', function () {
    Storage::fake('local');
    $this->actingAs($this->hrm, 'web');
    $file = UploadedFile::fake()->createWithContent('staff.csv', "name,basic_salary\nYaw,9000\n");
    $this->post('/office-api/system/import/upload?type=employees', ['type' => 'employees', 'file' => $file])->assertOk();
    Storage::disk('local')->put('imports/products.csv', 'x'); // other imports are kept
    [$kept] = Storage::disk('local')->files(ImportService::CONFIDENTIAL);
    Artisan::call('erp:imports');
    Storage::disk('local')->assertExists($kept);
    touch(Storage::disk('local')->path($kept), now()->subDays(3)->getTimestamp());
    touch(Storage::disk('local')->path('imports/products.csv'), now()->subDays(3)->getTimestamp());
    clearstatcache();
    Artisan::call('erp:imports');
    Storage::disk('local')->assertMissing($kept);
    Storage::disk('local')->assertExists('imports/products.csv');
});
