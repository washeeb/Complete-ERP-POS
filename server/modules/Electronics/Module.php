<?php

namespace Modules\Electronics;

use App\Models\SerialNumber;
use App\Modules\Module as BaseModule;
use Modules\Electronics\Domain\ElectronicsDemoLife;
use Modules\Electronics\Domain\ElectronicsDemoRange;
use Modules\Electronics\Domain\ElectronicsSales;
use Modules\Electronics\Domain\TillParts\ElectronicsCatalog;
use Modules\Electronics\Models\RepairJob;
use Modules\Electronics\Office\Rules\RepairJobRules;
use Modules\Electronics\Office\Rules\SerialNumberRules;

/** Electronics: repairs, serial numbers, and trade-ins taken as part-payment at the till. */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Repairs', 'group' => 'Electronics', 'sort' => 1, 'order' => 138, 'icon' => 'o-wrench-screwdriver', 'path' => '/office/electronics/repairs', 'admin' => '/admin/repair-jobs', 'class' => RepairJobRules::class, 'badge' => false, 'create' => false, 'model' => 'repair job'],
            ['label' => 'Serial numbers', 'group' => 'Electronics', 'sort' => 2, 'order' => 148, 'icon' => 'o-qr-code', 'path' => '/office/electronics/serials', 'admin' => '/admin/serial-numbers', 'class' => SerialNumberRules::class, 'badge' => false, 'create' => false, 'model' => 'serial number'],
        ];
    }

    public function search(): array
    {
        $none = fn () => [];
        $customerStatus = fn ($r) => ['Customer' => $r->customer?->name, 'Status' => $r->status];

        return [
            ['repair jobs', RepairJob::class, RepairJobRules::class, 'number', ['number', 'phone', 'serial', 'customer.name'], ['customer'], 'repair-jobs', [true, false], true, $customerStatus],
            ['serial numbers', SerialNumber::class, SerialNumberRules::class, 'serial', ['serial'], [], 'serial-numbers', [true, false], false, $none],
        ];
    }

    public function syncChildren(): array
    {
        return [RepairJob::class => ['lines', 'repair_job_lines']];
    }

    public function saleSteps(): array
    {
        return [ElectronicsSales::class];
    }

    public function tillCatalog(): array
    {
        return ['electronics' => ElectronicsCatalog::class];
    }

    public function demoLives(): array
    {
        return [ElectronicsDemoLife::class];
    }

    public function demoRanges(): array
    {
        return [ElectronicsDemoRange::class];
    }
}
