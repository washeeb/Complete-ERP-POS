<?php

use App\Domain\Demo\DemoBuilder;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\BranchModule;
use App\Models\Industry;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\Till;
use App\Models\User;
use App\Models\Warehouse;
use App\Security\Authorizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

function demoSigningKey(): string
{
    $file = tempnam(sys_get_temp_dir(), 'demo-key');
    file_put_contents($file, json_encode(['kid' => 'dev', 'secret' => base64_encode(TestCase::$licenseKeys['secret'])]));

    return $file;
}

it('builds the sales demo: every industry in two or more branches, every add-on and paid option, the sign-ins and each business\'s range', function () {
    config(['demo.enabled' => true]);
    $result = app(DemoBuilder::class)->build(null, demoSigningKey(), days: 3, density: 0.2);

    $industries = Industry::orderBy('sort')->get();
    expect($industries->pluck('module_key')->all())->toBe(array_keys(config('demo.industries')))
        ->and($industries->first()->name)->toBe('Demo Pharmacy');
    foreach ($industries as $industry) {
        expect(Branch::where('industry_id', $industry->id)->count())->toBeGreaterThanOrEqual(2)
            ->and(LegalEntity::find($industry->legal_entity_id)->name)->toBe($industry->name); // separate books, named plainly
    }
    expect(Branch::where('is_hq', true)->value('code'))->toBe('HQ');

    $on = BranchModule::whereIn('status', ['enabled', 'reserved'])->pluck('module_key')->unique()->all();
    foreach (['storefront', 'distribution', ...array_keys(config('demo.industries'))] as $key) {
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
    expect(count($result['logins']))->toBe(1 + count(config('demo.industries')) + $branches + 2)
        ->and(User::count())->toBe(count($result['logins']));
    $till = User::where('username', 'till.phosu')->firstOrFail();
    expect(Hash::check('2411', $till->pin_hash))->toBeTrue()
        ->and(Hash::check(config('demo.password'), User::where('username', 'mgr.pharmacy')->value('password')))->toBeTrue();
    // Every till person can ring sales at their branch's tills (the cash-office "Cashier" role cannot).
    foreach (Branch::where('is_hq', false)->get() as $branch) {
        $person = User::where('username', 'till.'.strtolower($branch->code))->firstOrFail();
        expect(app(Authorizer::class)->allows($person, 'pos.access', Till::where('branch_id', $branch->id)->firstOrFail()))->toBeTrue("till.{$branch->code}");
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

    // Part 3: trading, posted through the till's own services on the days it happened (here 3 days at a fifth of the pace).
    $days = DB::table('sales')->selectRaw('count(distinct date(occurred_at)) d')->value('d');
    expect(DB::table('sales')->count())->toBeGreaterThan(50)
        ->and($days)->toBeGreaterThanOrEqual(3)
        ->and(DB::table('sales')->where('occurred_at', '>', now())->exists())->toBeFalse()
        ->and(DB::table('shifts')->where('status', 'closed')->whereNotNull('counted_denoms')->count())->toBeGreaterThan(20) // counted note by note
        ->and(DB::table('shifts')->where('status', 'open')->whereDate('opened_at', '<', today())->exists())->toBeFalse() // only today's are still open
        ->and(DB::table('sale_payments')->distinct()->pluck('method')->sort()->values()->all())->toBe(['card', 'cash', 'momo'])
        ->and(DB::table('sales')->min('occurred_at'))->toBeGreaterThan(DB::table('role_assignments')->max('starts_at')); // nobody sells before being hired

    expect(is_readable(storage_path('app/demo-owner-authenticator.html')))->toBeTrue()
        ->and(User::where('username', 'owner')->first()->app_authentication_secret)->not->toBeEmpty();
});

it('never builds over a real company, nor where the demo is not switched on', function () {
    config(['demo.enabled' => false]);
    expect(fn () => DemoBuilder::assertDemoDatabase())->toThrow(DomainException::class, 'not a demo');

    config(['demo.enabled' => true]);
    installCompany();
    expect(fn () => DemoBuilder::assertDemoDatabase())->toThrow(DomainException::class, 'not the demo');
});
