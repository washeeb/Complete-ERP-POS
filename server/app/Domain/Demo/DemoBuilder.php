<?php

namespace App\Domain\Demo;

use App\Domain\Access\AccessService;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Licensing\LicenseService;
use App\Domain\Licensing\Vendor\LicenseIssuer;
use App\Domain\Licensing\Vendor\VendorKeys;
use App\Domain\Modules\ModuleService;
use App\Domain\Org\IndustryService;
use App\Domain\Org\OrgService;
use App\Domain\Org\TenantInstaller;
use App\Domain\Payments\MomoCollections;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Models\Industry;
use App\Models\LegalEntity;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\ModuleRegistry;
use App\Security\AuthenticatorApp;
use App\Security\ScopeType;
use App\Security\SecurityLevel;
use App\Support\Settings;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The sales demo (owner 2026-12-17), part 1: the group company, one business per industry with its branches and
 * add-ons, a licence with every module and paid option, and the people who sign in. Everything goes through the same
 * services the screens use, so the demo behaves exactly like a client's system. Layout and names: config/demo.php.
 */
final class DemoBuilder
{
    /** system_meta key marking a database as the demo's: only such a database is ever wiped and built again. */
    public const MARK = 'demo_built_at';

    /** @var callable(string): void */
    private $say;

    public function __construct(
        private readonly TenantInstaller $installer,
        private readonly OrgService $org,
        private readonly IndustryService $industries,
        private readonly ModuleService $modules,
        private readonly AccessService $access,
        private readonly Settings $settings,
        private readonly ModuleRegistry $registry,
        private readonly DemoRanges $ranges,
        private readonly DemoTrading $trading,
        private readonly AuthenticatorApp $authenticator,
    ) {
        $this->say = fn (string $line) => null;
    }

    public function onProgress(callable $say): self
    {
        $this->say = $say;

        return $this;
    }

    /** Refuses unless this copy is set aside for the demo (ERP_DEMO=true) and holds no company but the demo's. */
    public static function assertDemoDatabase(): void
    {
        if (! config('demo.enabled')) {
            throw new DomainException('This copy is not a demo (ERP_DEMO is not true): the demo is never built over a real company.');
        }
        if (! DemoMode::isLocal((string) parse_url((string) config('app.url'), PHP_URL_HOST)) && ! config('demo.own_password')) {
            throw new DomainException('This demo is on the internet: give it a password of its own (ERP_DEMO_PASSWORD in .env) first.');
        }
        if (Tenant::exists() && ! DB::table('system_meta')->where('key', self::MARK)->exists()) {
            throw new DomainException('This database holds a company that is not the demo: build the demo in a database of its own.');
        }
    }

    /**
     * @param  string|null  $licenceKey  a licence key issued for this copy (hosted demo)
     * @param  string|null  $signingKey  path to a signing key file, to issue one here (the owner's PC: the development key)
     * @return array{tenant: Tenant, owner: User, logins: list<array{who: string, username: string, pin: ?string, where: string}>, trading: string}
     */
    public function build(?string $licenceKey, ?string $signingKey, int $days = 180, float $density = 1.0): array
    {
        self::assertDemoDatabase();
        // The group opens on the first day of its history: everything is dated from then, the trading walks to today.
        $until = CarbonImmutable::now();
        $opened = $until->startOfDay()->subDays($days + 1)->setTime(8, 0);
        DemoClock::at($opened);
        DB::statement('SET synchronous_commit TO OFF'); // this session only: a power cut would cost the demo its last second, and it builds faster
        try {
            return $this->buildAll($licenceKey, $signingKey, $until, $days, $density);
        } finally {
            DemoClock::release();
            DB::statement('RESET synchronous_commit');
        }
    }

    private function buildAll(?string $licenceKey, ?string $signingKey, CarbonImmutable $until, int $days, float $density): array
    {
        if (Tenant::exists()) {
            throw new DomainException('The demo is already built. Build it again with --fresh.');
        }
        $cfg = config('demo');
        $password = (string) $cfg['password'];
        $logins = [];

        ($this->say)('Company and owner');
        [$tenant, $owner] = $this->installer->install($cfg['company'], ['name' => $cfg['people']['owner']['name'],
            'username' => $cfg['people']['owner']['username'], 'email' => self::email($cfg['people']['owner']['username']), 'password' => $password]);
        app(TenantContext::class)->set($tenant->id);
        DB::table('system_meta')->updateOrInsert(['key' => self::MARK], ['value' => now()->toIso8601String(), 'updated_at' => now()]);
        $this->ownerAuthenticator($owner);
        $logins[] = ['who' => $owner->name.' (owner, every business)', 'username' => $owner->username, 'pin' => null, 'where' => 'Back office'];

        ($this->say)('Licence: every industry and paid option');
        $this->license($tenant, $licenceKey, $signingKey);
        $actor = Actor::user($owner->fresh(), 'cli');

        // A demo is shown, not run: an authenticator app for every manager would only slow the presenter down.
        $this->settings->set($actor, 'security.mfa_from_level', SecurityLevel::Platform->value, 'Sales demo: sign in with the password only');

        $this->settings->set($actor, 'pos.auto_shifts', true, 'Sales demo: shifts are named, and a long one is a straight day');

        ($this->say)('Head office');
        $hq = $cfg['head_office'];
        $this->org->completeSetup($actor, [
            'deployment_mode' => 'cloud',
            'company' => ['name' => $cfg['company'], 'country_code' => 'GH', 'currency_code' => 'GHS', 'timezone' => 'Africa/Accra'],
            'legal_entity' => ['name' => $cfg['company'], 'registration_no' => 'CS000100001', 'tin' => 'C0000100001'],
            'branches' => [['code' => $hq['code'], 'name' => $hq['name'], 'is_hq' => true, 'tills' => 1, 'address' => $hq['address'], 'phone' => $hq['phone']]],
        ]);

        $n = 0;
        $made = [];
        foreach ($cfg['industries'] as $module => $ind) {
            $n++;
            ($this->say)($ind['name']);
            $industry = $this->industries->save($actor, new Industry, ['name' => $ind['name'], 'code' => $ind['code'] ?? '', 'module_key' => $module, 'sort' => $n]);
            $entity = LegalEntity::findOrFail($industry->fresh()->legal_entity_id);
            $this->org->saveLegalEntity($actor, $entity, ['name' => $ind['name'], 'registration_no' => sprintf('CS%09d', 100001 + $n),
                'tin' => sprintf('C%010d', 100001 + $n)]);

            $managerRole = Role::where('key', 'branch_manager')->firstOrFail();
            $tillRole = Role::where('key', $ind['till_role'])->firstOrFail();
            $made[$module] = ['industry' => $industry, 'branches' => []];
            foreach ($ind['branches'] as $i => $b) {
                $branch = $this->org->createBranch($actor, ['code' => $b['code'], 'name' => $b['name'], 'address' => $b['address'].', '.$b['town'],
                    'phone' => sprintf('030%d %03d %03d', 2 + $n % 3, 100 + $n * 10 + $i, 200 + $i)], (int) $b['tills']);
                $this->industries->assign($actor, $branch, $industry);
                $made[$module]['branches'][] = $branch;
                foreach ([$module, ...$ind['addons']] as $key) {
                    $status = $this->registry->get($key)->isAvailable() ? ModuleService::ENABLED : ModuleService::RESERVED;
                    $this->modules->setStatus($actor, $branch->fresh(), $key, $status, 'Sales demo');
                }

                // Easy to read off the sign-in sheet: 2411, 2412, 2421… in the morning, 2611, 2612, 2621… in the afternoon.
                foreach (['till' => ['staff', 2400, 'mornings'], 'relief' => ['relief', 2600, 'afternoons']] as $prefix => [$who, $series, $turn]) {
                    $turn = isset($b['straight']) ? 'straight days, '.($prefix === 'till' ? 'one day' : 'the next') : $turn;
                    $pin = (string) ($series + $n * 10 + $i + 1);
                    $person = $this->person($actor, $b[$who], $prefix.'.'.strtolower($b['code']), SecurityLevel::Staff, $tillRole, ScopeType::Branch, $branch->id, $password);
                    $this->access->setPin($actor, $person, $pin);
                    $logins[] = ['who' => "{$person->name} ({$tillRole->name}, {$branch->name}, {$turn})", 'username' => $person->username, 'pin' => $pin, 'where' => 'Till'];
                }
                if (isset($b['van'])) {
                    $pin = (string) (2800 + $n * 10 + $i + 1);
                    $role = Role::where('key', 'van_sales_rep')->firstOrFail();
                    $rep = $this->person($actor, $b['van']['rep'], 'rep.'.strtolower($b['code']), SecurityLevel::Staff, $role, ScopeType::Branch, $branch->id, $password);
                    $this->access->setPin($actor, $rep, $pin);
                    $logins[] = ['who' => "{$rep->name} ({$role->name}, {$branch->name}, van {$b['van']['route']})", 'username' => $rep->username, 'pin' => $pin, 'where' => 'Van till'];
                }
                if (isset($b['rider'])) {
                    $pin = (string) (2900 + $n * 10 + $i + 1);
                    $role = Role::where('key', 'delivery_rider')->firstOrFail();
                    $rider = $this->person($actor, $b['rider']['name'], 'rider.'.strtolower($b['code']), SecurityLevel::Staff, $role, ScopeType::Branch, $branch->id, $password);
                    $this->access->setPin($actor, $rider, $pin);
                    $logins[] = ['who' => "{$rider->name} ({$role->name}, {$branch->name})", 'username' => $rider->username, 'pin' => $pin, 'where' => 'Rider phone'];
                }
            }
            $manager = $this->person($actor, $ind['manager'], 'mgr.'.str_replace('_', '', $module), SecurityLevel::Manager, $managerRole,
                ScopeType::Industry, $industry->id, $password);
            $this->access->setPin($actor, $manager, self::managerPin($module)); // approves returns, voids and discounts at the till
            $logins[] = ['who' => "{$manager->name} (manager, every {$ind['name']} branch)", 'username' => $manager->username, 'pin' => self::managerPin($module), 'where' => 'Back office; approvals at the till'];
        }

        // Payment requests at the till: played out here, never sent (MomoProviders). The key is made up.
        app(MomoCollections::class)->saveGateway($actor, ['provider' => 'paystack', 'is_active' => true, 'credentials' => ['secret_key' => 'sk_test_demo']]);
        $this->settings->set($actor, 'momo.confirm', 'prompt', 'Sales demo: payment requests are played out');

        foreach (['accountant', 'hr'] as $key) {
            $p = $cfg['people'][$key];
            $role = Role::where('key', $p['role'])->firstOrFail();
            $user = $this->person($actor, $p['name'], $p['username'], SecurityLevel::Manager, $role, ScopeType::Tenant, $tenant->id, $password);
            $logins[] = ['who' => "{$user->name} ({$role->name}, the whole group)", 'username' => $user->username, 'pin' => null, 'where' => 'Back office'];
        }

        // Part 2: each business's product range, priced, with barcodes and opening stock in every branch.
        $ranges = DemoRanges::all();
        foreach ($made as $module => $m) {
            if (isset($ranges[$module])) {
                ($this->say)("{$m['industry']->name}: ".$this->ranges->build($actor, $m['industry']->fresh(), $m['branches'], $ranges[$module]));
            }
        }

        // Parts 3 to 5: the months of trading, with the books, the people and what else goes on, day by day up to now.
        $trading = '';
        if ($days > 0) {
            $trading = $this->trading->run($actor, $made, $this->ranges->stock($actor), $until, $days, $density);
            ($this->say)('Trading: '.$trading);
        }

        return ['tenant' => $tenant->fresh(), 'owner' => $owner->fresh(), 'logins' => $logins, 'trading' => $trading];
    }

    /**
     * The owner always signs in with an authenticator app (owner rule 2026-11-13). The demo owner keeps the same one on
     * every rebuild (owner 2026-12-18): its secret lives beside the demo, outside the database, and a page with its QR
     * code is written for the presenter to scan once. The secret is never printed.
     */
    private function ownerAuthenticator(User $owner): void
    {
        $file = storage_path('app/demo-owner-authenticator.txt');
        $secret = is_readable($file) ? trim((string) file_get_contents($file)) : '';
        if ($secret === '') {
            $secret = $this->authenticator->generateSecret();
            file_put_contents($file, $secret);
        }
        $owner->forceFill(['app_authentication_secret' => $secret])->saveQuietly();
        file_put_contents(storage_path('app/demo-owner-authenticator.html'), '<!doctype html><meta charset="utf-8"><title>Demo owner authenticator</title>'
            .'<body style="font-family:sans-serif;text-align:center;padding:40px"><h1>Demo owner: scan once</h1>'
            .'<p>Scan with Google or Microsoft Authenticator. It keeps working after every rebuild of the demo.</p>'
            .'<img alt="QR code" style="width:260px" src="'.$this->authenticator->qrCodeDataUri($owner, $secret).'"></body>');
    }

    private function license(Tenant $tenant, ?string $licenceKey, ?string $signingKey): void
    {
        $system = Actor::system($tenant->id, 'Sales demo (erp:demo-build)', 'system');
        if (! $licenceKey) {
            if (! $signingKey) {
                throw new DomainException('Give the demo\'s licence key (--licence) or a signing key file to issue one (--key).');
            }
            $keys = VendorKeys::load($signingKey, ''); // the key's own id (dev on a PC)
            $licenceKey = LicenseIssuer::issue(['customer' => config('demo.company'), 'request_code' => LicenseService::installationCode(),
                'expires_at' => now()->addYear()->toDateString(), 'features' => config('demo.features'), 'modules' => null, 'checkin_days' => 0,
                'dev' => $keys['kid'] === 'dev'], $keys, record: false)['key'];
        }
        app(LicenseService::class)->activate($system, $licenceKey);
        LicenseManager::forget();
    }

    /** 2701, 2702… in the order of config/demo.php. */
    public static function managerPin(string $module): string
    {
        return (string) (2701 + (int) array_search($module, array_keys(config('demo.industries')), true));
    }

    private function person(Actor $actor, string $name, string $username, SecurityLevel $level, Role $role, ScopeType $scope, string $scopeId, string $password): User
    {
        $user = $this->access->createUser($actor, ['name' => $name, 'username' => $username, 'email' => self::email($username),
            'password' => $password, 'security_level' => max($level->value, (int) $role->security_level)]); // cleared for the role it is given
        $this->access->grant($actor, $user, $role, $scope, $scopeId, $role->default_limits ?? [], reason: 'Sales demo');

        return $user->fresh();
    }

    /** Addresses under .test, a name the internet keeps for testing: nothing is ever delivered to them. */
    private static function email(string $username): string
    {
        return str_replace('_', '', $username).'@demo.zionex.test';
    }
}
