<?php

namespace Modules\Manufacturing\Office\Reports;

use App\Support\Erp;
use App\Support\Ui\Fields;
use Modules\Manufacturing\Domain\MrpPlanner;

/**
 * The figures and filters of ProductionPlanning (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's ProductionPlanning both use this one copy.
 */
trait ProductionPlanningData
{
    public string $warehouse = '';

    /** @var array{make: list<array<string, mixed>>, buy: list<array<string, mixed>>, load: list<array<string, mixed>>}|null */
    private ?array $planCache = null;

    public function mount(): void
    {
        $this->warehouse = $this->warehouse ?: (string) array_key_first($this->warehouses());
    }

    public function warehouses(): array
    {
        return Fields::warehouses('stock.view');
    }

    public function plan(): array
    {
        if (! $this->warehouse || ! array_key_exists($this->warehouse, $this->warehouses())) {
            return ['make' => [], 'buy' => [], 'load' => []];
        }

        return $this->planCache ??= app(MrpPlanner::class)->plan($this->warehouse);
    }

    public function canMake(): bool
    {
        return $this->warehouse !== '' && Erp::canAnywhere('manufacturing.produce');
    }
}
