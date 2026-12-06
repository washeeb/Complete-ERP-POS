<?php

namespace Modules\Services\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Models\Device;
use App\Modules\Hooks\TillCatalogPart;
use App\Support\Settings;
use Modules\Services\Domain\AppointmentService;

/** Staff who take appointments (the "done by" list) and the booking day (null when Services is off at the branch). */
final class ServicesCatalog implements TillCatalogPart
{
    public function for(Device $device): mixed
    {
        return app(ModuleService::class)->isEnabled($device->branch_id, 'services') ? [
            'staff' => AppointmentService::staff($device->branch_id)->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'job_title' => $e->job_title])->values(),
            'slot_minutes' => (int) app(Settings::class)->get('services.slot_minutes', $device->tenant_id),
            'day_start' => (string) app(Settings::class)->get('services.day_start', $device->tenant_id),
            'day_end' => (string) app(Settings::class)->get('services.day_end', $device->tenant_id),
        ] : null;
    }
}
