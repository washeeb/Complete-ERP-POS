<?php

namespace Modules\Logistics\Domain;

use App\Modules\Hooks\ArchiveGuard;
use Illuminate\Database\Eloquent\Model;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliveryVehicle;

/** A vehicle or courier with goods still to deliver is not archived. */
final class OnARun implements ArchiveGuard
{
    public function why(Model $record): array
    {
        $run = DeliveryRun::where($record instanceof DeliveryVehicle ? 'vehicle_id' : 'courier_id', $record->getKey())->whereIn('status', ['planned', 'out', 'back'])->first();

        return $run ? ["Finish run {$run->number} first, or change who takes it."] : [];
    }
}
