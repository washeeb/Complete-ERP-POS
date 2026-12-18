<?php

use App\Domain\Demo\DemoBuilder;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\BranchModule;
use App\Models\Industry;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

function demoSigningKey(): string
{
    $file = tempnam(sys_get_temp_dir(), 'demo-key');
    file_put_contents($file, json_encode(['kid' => 'dev', 'secret' => base64_encode(TestCase::$licenseKeys['secret'])]));

    return $file;
}

it('builds the sales demo: every industry in two or more branches, every add-on, a licence with every paid option, and the sign-ins', function () {
    config(['demo.enabled' => true]);
    $result = app(DemoBuilder::class)->build(null, demoSigningKey());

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
});

it('never builds over a real company, nor where the demo is not switched on', function () {
    config(['demo.enabled' => false]);
    expect(fn () => DemoBuilder::assertDemoDatabase())->toThrow(DomainException::class, 'not a demo');

    config(['demo.enabled' => true]);
    installCompany();
    expect(fn () => DemoBuilder::assertDemoDatabase())->toThrow(DomainException::class, 'not the demo');
});
