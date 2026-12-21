<?php

namespace App\Office\Reports;

use App\Domain\Licensing\LicenseManager;
use App\Models\User;
use App\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The figures and filters of LicensePage (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's LicensePage both use this one copy.
 */
trait LicensePageData
{
    /** Included with the system when the licence does not narrow them; everything else is named on the licence. */
    private const STANDARD = ['finance', 'hr'];

    private const FEATURES = ['finance' => 'Finance', 'hr' => 'HR and payroll', 'white_label' => 'Own branding', 'remote_access' => 'Remote access', 'integrations' => 'Integrations',
        'crm' => 'CRM', 'projects' => 'Projects and job costing', 'service' => 'Service desk and maintenance', 'iot' => 'Sensors', 'offsite_backup' => 'Off-site backups', 'trade_portal' => 'Trade portal', 'clock_devices' => 'Clock-in devices'];

    public function status(): array
    {
        return app(LicenseManager::class)->status();
    }

    /** Archived branches do not count: they free their place. */
    public function usage(): array
    {
        return ['branches' => DB::table('branches')->whereNull('archived_at')->count(), 'devices' => DB::table('devices')->where('status', '<>', 'revoked')->count(),
            'users' => User::licensedCount()];
    }

    /** What the licence covers, in words: the licence itself holds short codes. A planned module says it is not ready. */
    public function covers(): array
    {
        $s = $this->status();
        $named = fn (array $keys) => array_map(fn ($k) => self::FEATURES[$k] ?? Str::headline($k), $keys);
        $features = $s['features'] ?? [];
        $registry = app(ModuleRegistry::class);

        return [
            // The product and edition the key is for (a key from before editions is the Suite's).
            'Licensed for' => ($s['product'] ?? config('editions.product')) === config('editions.product')
                ? (config('editions.editions.'.($s['edition'] ?? 'suite').'.name') ?? config('editions.editions.suite.name'))
                : (config('editions.products.'.$s['product']) ?? $s['product']),
            'Features' => $s['features'] === null ? 'All standard features' : (implode(', ', $named(array_values(array_intersect($features, self::STANDARD)))) ?: 'None'),
            'Paid add-ons' => implode(', ', $named(array_values(array_diff($features, self::STANDARD)))) ?: 'None',
            'Industry modules' => $s['modules'] === null ? 'All' : (implode(', ', array_map(function ($key) use ($registry) {
                if (! $registry->has($key)) {
                    return Str::headline($key);
                }
                $module = $registry->get($key);

                return $module->name.($module->isAvailable() ? '' : ' (not available yet)');
            }, $s['modules'])) ?: 'None'),
        ];
    }
}
