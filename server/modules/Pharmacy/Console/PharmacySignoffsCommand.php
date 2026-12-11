<?php

namespace Modules\Pharmacy\Console;

use App\Domain\Messaging\Notifier;
use App\Domain\Modules\ModuleService;
use App\Models\Branch;
use App\Models\Tenant;
use App\Support\TenantContext;
use App\Support\Words;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Pharmacy\Domain\PharmacyRules;

/** Each evening: remind pharmacists of medicine sales to sign off, or send the day's summary (Settings → Pharmacy). */
class PharmacySignoffsCommand extends Command
{
    protected $signature = 'erp:pharmacy-signoffs';

    protected $description = 'Remind pharmacists of medicine sales made without their approval';

    public function handle(PharmacyRules $rules, Notifier $notifier, ModuleService $modules): int
    {
        foreach (Tenant::all() as $tenant) {
            app(TenantContext::class)->set($tenant->id);
            $tz = $tenant->timezone ?: 'UTC';
            foreach (Branch::where('tenant_id', $tenant->id)->where('is_active', true)->get() as $branch) {
                $after = $rules->forBranch($branch)['after'];
                if ($after === 'none' || ! $modules->isEnabled($branch, 'pharmacy')) {
                    continue;
                }
                [$from, $to] = $after === 'signoff' // waiting from the last 30 days; the summary covers today
                    ? [CarbonImmutable::now($tz)->subDays(30)->startOfDay()->utc(), CarbonImmutable::now($tz)->endOfDay()->utc()]
                    : [CarbonImmutable::now($tz)->startOfDay()->utc(), CarbonImmutable::now($tz)->endOfDay()->utc()];
                $n = PharmacyRules::unapproved($tenant->id, [$branch->id], $from->toDateTimeString(), $to->toDateTimeString())
                    ->when($after === 'signoff', fn ($q) => $q->whereNull('so.id'))->get()->count();
                if ($n === 0) {
                    continue;
                }
                $after === 'signoff'
                    ? $notifier->toPermission($tenant->id, 'pharmacy.dispense', $branch->id, Words::count($n, 'medicine sale')." to sign off at {$branch->name}",
                        'Prescription-only or controlled medicines sold without a pharmacist. Industries → Pharmacy → Sales to sign off.', url('/office/medicine-signoffs'), topic: 'pharmacy')
                    : $notifier->toPermission($tenant->id, 'pharmacy.manage', $branch->id, Words::count($n, 'medicine sale')." without a pharmacist today at {$branch->name}",
                        'Industries → Pharmacy → Sales to sign off lists them.', url('/office/medicine-signoffs'), topic: 'pharmacy');
                $this->info("{$branch->code}: {$n}");
            }
        }

        return self::SUCCESS;
    }
}
