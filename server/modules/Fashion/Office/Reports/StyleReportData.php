<?php

namespace Modules\Fashion\Office\Reports;

use App\Domain\Purchasing\ConsignmentService;
use App\Models\Branch;
use App\Support\Erp;
use Modules\Fashion\Domain\FashionReports;
use Modules\Fashion\Models\Style;

/**
 * The figures and filters of StyleReport (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's StyleReport both use this one copy.
 */
trait StyleReportData
{
    public string $from = '';

    public string $to = '';

    public string $season = '';

    public function mount(): void
    {
        $this->from = $this->from ?: now()->startOfMonth()->toDateString();
        $this->to = $this->to ?: now()->toDateString();
    }

    public function seasons(): array
    {
        return Style::whereNotNull('season')->distinct()->orderBy('season')->pluck('season')->all();
    }

    public function styles(): array
    {
        return FashionReports::styles($this->from, $this->to, $this->season ?: null, Erp::branchIds('sales.view'));
    }

    public function canSettle(): bool
    {
        return Erp::canAnywhere('fashion.consignment') && Erp::canAnywhere('payables.manage');
    }

    public function owed()
    {
        return Erp::canAnywhere('fashion.consignment') ? ConsignmentService::owed(null, $this->to) : collect();
    }

    public function branchCode(string $id): string
    {
        return (string) Branch::whereKey($id)->value('code');
    }
}
