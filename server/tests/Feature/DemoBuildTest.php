<?php

use App\Domain\Banking\BankingService;
use App\Domain\Demo\DemoBuilder;
use App\Domain\Finance\GlCheck;
use App\Domain\Inventory\StockLedger;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Payments\MomoCollections;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\BranchModule;
use App\Models\Employee;
use App\Models\Industry;
use App\Models\LegalEntity;
use App\Models\PayrollRun;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\Till;
use App\Models\User;
use App\Models\Warehouse;
use App\Security\Authorizer;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

function demoSigningKey(): string
{
    $file = tempnam(sys_get_temp_dir(), 'demo-key');
    file_put_contents($file, json_encode(['kid' => 'dev', 'secret' => base64_encode(TestCase::$licenseKeys['secret'])]));

    return $file;
}

/**
 * The demo is built for real, every document in a transaction of its own, as on a live system, and the database is made
 * again for the next test. In a test's usual single transaction each change walks past all earlier versions of the rows it
 * changes (ten minutes instead of one or two), and work done outside a transaction goes unseen.
 */
function buildForReal(): void
{
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    RefreshDatabaseState::$migrated = false;
    DocumentNumbers::$outerTransactions = 0;
    app()->instance('db.transactions', $manager = new DatabaseTransactionsManager); // the tests' own counts the outer transaction
    DB::connection()->setTransactionManager($manager);
}

it('builds the sales demo: every industry in two or more branches, every add-on and paid option, the sign-ins and each business\'s range', function () {
    buildForReal();
    config(['demo.enabled' => true, 'clock.brands' => ['hikvision', 'zkteco']]); // as ERP_DEMO switches them on
    // Always seen from the same Sunday evening: what is left for the presenter depends on the last working day.
    $today = CarbonImmutable::parse('2026-12-20 19:30', 'UTC');
    CarbonImmutable::setTestNow($today);
    Carbon::setTestNow($today->toMutable());
    $result = app(DemoBuilder::class)->build(null, demoSigningKey(), days: 3, density: 0.2);
    $this->travelTo($today); // the build gives the real clock back

    $industries = Industry::orderBy('sort')->get();
    expect($industries->pluck('module_key')->all())->toBe(array_keys(config('demo.industries')))
        ->and($industries->first()->name)->toBe('Demo Pharmacy');
    foreach ($industries as $industry) {
        expect(Branch::where('industry_id', $industry->id)->count())->toBeGreaterThanOrEqual(2)
            ->and(LegalEntity::find($industry->legal_entity_id)->name)->toBe($industry->name); // separate books, named plainly
    }
    expect(Branch::where('is_hq', true)->value('code'))->toBe('HQ');

    $on = BranchModule::whereIn('status', ['enabled', 'reserved'])->pluck('module_key')->unique()->all();
    foreach (['storefront', 'distribution', 'logistics', ...array_keys(config('demo.industries'))] as $key) {
        expect($on)->toContain($key);
    }
    expect(BranchModule::where('module_key', 'pharmacy')->value('status'))->toBe('enabled'); // released modules are switched on

    $licence = app(LicenseManager::class);
    foreach (['crm', 'projects', 'service', 'iot', 'integrations', 'offsite_backup', 'remote_access'] as $addon) {
        expect($licence->hasAddon($addon))->toBeTrue();
    }
    expect($licence->allowsFeature('finance'))->toBeTrue()->and($licence->allowsFeature('hr'))->toBeTrue();

    // Owner, a manager per industry, a till person per branch, accountant and HR; all with the demo password.
    $branches = Branch::where('is_hq', false)->count();
    $vans = collect(config('demo.industries'))->flatMap(fn ($i) => $i['branches'])->whereNotNull('van')->count();
    $riders = collect(config('demo.industries'))->flatMap(fn ($i) => $i['branches'])->whereNotNull('rider')->count();
    expect(count($result['logins']))->toBe(1 + count(config('demo.industries')) + $branches * 2 + $vans + $riders + 2) // two people share each branch's till
        ->and(User::count())->toBe(count($result['logins']));
    $till = User::where('username', 'till.phosu')->firstOrFail();
    expect(Hash::check('2411', $till->pin_hash))->toBeTrue()
        ->and(Hash::check(config('demo.password'), User::where('username', 'mgr.pharmacy')->value('password')))->toBeTrue();
    // Every till person can ring sales at their branch's tills (the cash-office "Cashier" role cannot).
    foreach (Branch::where('is_hq', false)->get() as $branch) {
        foreach (['till', 'relief'] as $turn) {
            $person = User::where('username', $turn.'.'.strtolower($branch->code))->firstOrFail();
            expect(app(Authorizer::class)->allows($person, 'pos.access', Till::where('branch_id', $branch->id)->firstOrFail()))->toBeTrue("{$turn}.{$branch->code}");
        }
    }

    // Part 2: each business's range, priced, with cartons, barcodes and opening stock in every branch.

    $trade = Industry::where('module_key', 'retail_wholesale')->firstOrFail();
    $rice = Product::where('industry_id', $trade->id)->where('name', 'ROYAL AROMA PERFUMED RICE 5KG')->firstOrFail();
    expect($rice->units()->count())->toBe(2) // the piece and the carton of 4
        ->and($rice->barcodes()->count())->toBeGreaterThan(0);
    foreach (Branch::where('industry_id', $trade->id)->get() as $branch) {
        expect((int) StockLevel::where('product_id', $rice->id)->whereIn('warehouse_id', Warehouse::where('branch_id', $branch->id)->pluck('id'))->sum('on_hand'))
            ->toBeGreaterThan(0);
    }
    foreach (Industry::all() as $industry) { // every business has a range to sell
        expect(Product::where('industry_id', $industry->id)->count())->toBeGreaterThan(10);
    }
    expect(DB::table('stock_batches')->where('expires_on', '<=', now()->addDays(60))->exists())->toBeTrue() // something for the expiry screens
        ->and(DB::table('serial_numbers')->count())->toBeGreaterThan(50)
        ->and(Product::whereNotNull('style_id')->count())->toBe(79) // 9 styles in their sizes × colours
        ->and(DB::table('recipe_lines')->count())->toBeGreaterThan(20)
        ->and(DB::table('boms')->where('status', 'active')->count())->toBe(5)
        ->and(DB::table('membership_plans')->count())->toBe(2)
        ->and(Product::whereNotNull('plu')->count())->toBeGreaterThan(10); // sold by weight from the scale

    // Part 3: trading, posted through the till's own services on the days it happened (here at a small part of the pace).
    $days = DB::table('sales')->selectRaw('count(distinct date(occurred_at)) d')->value('d');
    expect(DB::table('sales')->count())->toBeGreaterThan(50)
        ->and($days)->toBeGreaterThanOrEqual(3)
        ->and(DB::table('sales')->where('occurred_at', '>', now())->exists())->toBeFalse()
        ->and(DB::table('shifts')->where('status', 'closed')->whereNotNull('counted_denoms')->count())->toBeGreaterThan(20) // counted note by note
        ->and(DB::table('shifts')->where('status', 'open')->whereDate('opened_at', '<', today())->exists())->toBeFalse() // only today's are still open
        ->and(DB::table('sale_payments')->distinct()->pluck('method')->sort()->values()->all())->toBe(['card', 'cash', 'momo', 'nhis'])
        ->and(DB::table('sales')->min('occurred_at'))->toBeGreaterThan(DB::table('role_assignments')->max('starts_at')); // nobody sells before being hired

    // Part 5: what else goes on, from every business's add-ons; nothing was refused by the rules.
    expect(strstr($result['trading'], 'Left out') ?: '')->toBe('');
    foreach (['customer_orders', 'sales_orders', 'online_prescriptions', 'tickets', 'maintenance_assets', 'iot_readings', 'work_orders', 'repair_jobs', 'alterations', 'appointments', 'reservations',
        'patient_profiles', 'routes', 'crm_campaigns', 'delivery_jobs', 'delivery_runs', 'trade_accounts', 'trade_portal_contacts'] as $table) {
        expect(DB::table($table)->count())->toBeGreaterThan(0, $table);
    }
    expect(DB::table('messages')->whereIn('status', ['sent', 'delivered', 'queued'])->count())->toBe(0); // no one's phone rings

    // Clock-in devices: staff without a sign-in scan in at the factory and the warehouse; one casual's number waits for HR.
    expect(DB::table('clock_devices')->orderBy('brand')->pluck('brand')->all())->toBe(['hikvision', 'zkteco'])
        ->and(DB::table('clock_scans')->where('status', 'counted')->count())->toBeGreaterThan(10)
        ->and(DB::table('clock_scans')->where('status', 'unknown')->distinct()->pluck('clock_no')->all())->toBe(['1099'])
        ->and(DB::table('attendance_events')->whereNull('user_id')->whereNotNull('employee_id')->where('source', 'clock')->exists())->toBeTrue();

    // What is left for the presenter: goods on the road, cash to count, a list to pick and one to send, a portal order on hold.
    expect(DB::table('delivery_jobs')->distinct()->pluck('status')->all())->toContain('waiting', 'planned', 'out', 'delivered')
        ->and(DB::table('delivery_runs')->distinct()->pluck('status')->all())->toContain('back', 'out', 'planned')
        ->and(DB::table('pick_lists')->distinct()->pluck('status')->sort()->values()->all())->toBe(['done', 'packing', 'picking'])
        ->and(DB::table('customer_orders')->where('source', 'portal')->distinct()->pluck('status')->sort()->values()->all())->toBe(['confirmed', 'on_hold'])
        ->and(DB::table('customer_orders')->where('status', 'partially_delivered')->exists())->toBeTrue()
        ->and(DB::table('customer_orders')->where('status', 'on_hold')->count())->toBeLessThan(10); // the manager decides on them; they do not pile up

    // Payment requests are played out at the till; the bell holds the last days' notices only.
    expect(app(MomoCollections::class)->mode($result['tenant']->id))->toBe('prompt')
        ->and(DB::table('notifications')->count())->toBeGreaterThan(0)
        ->and((int) DB::table('sales')->sum('tip_minor'))->toBeGreaterThan(0); // Restaurant → Tips & voids has something to show

    expect(is_readable(storage_path('app/demo-owner-authenticator.html')))->toBeTrue()
        ->and(User::where('username', 'owner')->first()->app_authentication_secret)->not->toBeEmpty();
});

it('keeps the demo\'s books and people for seven weeks: payroll, bills, the bank and month-end agree to the pesewa', function () {
    // One branch of three businesses (one sells by serial number, one from recipes, one wholesale from bins) is enough for the office's work.
    buildForReal();
    $one = fn (string $module, string $code) => ['branches' => collect(config("demo.industries.{$module}.branches"))->where('code', $code)->values()->all()] + config("demo.industries.{$module}");
    $shop = $one('electronics', 'ELTML');
    $shop['branches'][0]['rider'] = ['name' => 'Desmond Okine', 'vehicle' => 'Blue motorbike', 'kind' => 'motorbike', 'reg' => 'M-24-GR 3307']; // cash at the door is in the books too
    config(['demo.enabled' => true, 'demo.industries' => ['restaurant' => $one('restaurant', 'RSAHO'), 'electronics' => $shop, 'retail_wholesale' => $one('retail_wholesale', 'RWMAK')]]);
    // Always seen from the same day, seven weeks in: a whole November, so payroll, the bank statement and month-end all happen.
    $today = CarbonImmutable::parse('2026-12-18 19:30', 'UTC');
    CarbonImmutable::setTestNow($today);
    Carbon::setTestNow($today->toMutable());
    $result = app(DemoBuilder::class)->build(null, demoSigningKey(), days: 48, density: 0.04);
    $this->travelTo($today); // the build gives the real clock back
    $branches = Branch::where('is_hq', false)->count();

    // Part 4: the books agree with themselves, with stock and suppliers, and with the bank.
    $tenantId = $result['tenant']->id;
    $check = app(GlCheck::class)->run($tenantId);
    $bank = BankAccount::where('kind', 'bank')->firstOrFail();
    $november = app(BankingService::class)->reconciliation($bank, '2026-11-30');
    expect(app(BankingService::class)->reconciliation($bank, '2026-10-31')['difference'])->toBe(0); // also once its late items are matched
    $owed = fn (string ...$codes) => (int) DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('a.code', $codes)->sum('l.amount_minor');
    expect($check['problems'])->toBe([])
        ->and($check['opening_left'])->toBe(0) // what the owner put in is capital
        ->and($owed('2110'))->toBe(0) // every delivery was billed
        ->and($november['statement'])->not->toBeNull()
        ->and($november['difference'])->toBe(0)
        ->and(DB::table('bank_statement_lines')->where('status', 'open')->min('line_date'))->toBeGreaterThanOrEqual('2026-12-01') // only the newest is left to match
        ->and(app(BankingService::class)->suggestions($bank))->not->toBeEmpty()
        ->and(DB::table('fiscal_periods')->where('starts_on', '2026-10-01')->value('status'))->toBe('closed')
        ->and(DB::table('fiscal_periods')->where('starts_on', '2026-11-01')->value('status'))->toBe('open') // for the presenter to close
        ->and(DB::table('budget_amounts')->distinct()->count('branch_id'))->toBe($branches + 1)
        ->and(DB::table('stock_levels')->where('on_hand', '<', 0)->count())->toBe(0);

    // Part 5: the repair bench, table bookings, trade accounts and a project ran beside it, and agree with the books above.
    expect(strstr($result['trading'], 'Left out') ?: '')->toBe('')
        ->and(DB::table('delivery_runs')->where('status', 'closed')->whereNotNull('settled_at')->exists())->toBeTrue()
        ->and(DB::table('fuel_logs')->count())->toBeGreaterThanOrEqual(6) // each Monday
        ->and(DB::table('trade_rebates')->where('status', 'issued')->exists())->toBeTrue()
        ->and(DB::table('trade_rebates')->where('status', 'proposed')->exists())->toBeTrue() // November's, for the manager
        ->and(DB::table('trade_accounts')->whereNotNull('statement_sent_at')->exists())->toBeTrue()
        ->and(app(StockLedger::class)->check())->toBe([]) // the bins hold what the store holds
        ->and(DB::table('repair_jobs')->where('status', 'collected')->count())->toBeGreaterThan(5)
        ->and(DB::table('reservations')->where('starts_at', '>', $today)->count())->toBeGreaterThan(5)
        ->and(DB::table('projects')->count())->toBe(2)
        ->and(DB::table('sales')->where('kind', 'return')->count())->toBeGreaterThan(3)
        ->and(DB::table('crm_deals')->where('status', 'won')->count())->toBeGreaterThan(0)
        ->and(DB::table('messages')->where('status', 'practice')->count())->toBeGreaterThan(0)
        ->and(DB::table('messages')->where('status', '<>', 'practice')->count())->toBe(0);

    // The people: everyone with a sign-in but the owner is employed, November was paid and its PAYE and pensions paid over.
    $overtime = fn (string $username) => (float) PayrollRun::where('month', 11)->firstOrFail()->payslips()
        ->where('employee_id', Employee::where('user_id', User::where('username', $username)->value('id'))->value('id'))->value('overtime_hours');
    $run = PayrollRun::where('year', 2026)->where('month', 11)->firstOrFail();
    expect(Employee::whereNotNull('user_id')->count())->toBe(User::count() - 1)
        ->and($run->status)->toBe('paid')
        ->and($run->payslips()->count())->toBe(Employee::count())
        ->and($run->prepared_by_name)->not->toBe($run->approved_by_name)
        ->and($owed('2220', '2230', '2231', '2232', '2233', '2250'))->toBe(0)
        // Straight days: covered by the salary in Tamale, paid as overtime in Ahodwo.
        ->and(DB::table('shifts')->where('shift_name', 'Straight day')->distinct()->count('opened_by'))->toBe(4)
        ->and($overtime('till.eltml'))->toEqual(0)
        ->and($overtime('till.rsaho'))->toBeGreaterThan(20)
        ->and(DB::table('leave_requests')->where('status', 'requested')->count())->toBe(3) // for the presenter to answer
        ->and(DB::table('expense_claims')->where('status', 'submitted')->exists())->toBeTrue()
        ->and(DB::table('attendance_events')->count())->toBeGreaterThan(500);
});

it('never builds over a real company, nor where the demo is not switched on', function () {
    config(['demo.enabled' => false]);
    expect(fn () => DemoBuilder::assertDemoDatabase())->toThrow(DomainException::class, 'not a demo');

    config(['demo.enabled' => true]);
    installCompany();
    expect(fn () => DemoBuilder::assertDemoDatabase())->toThrow(DomainException::class, 'not the demo');
});
