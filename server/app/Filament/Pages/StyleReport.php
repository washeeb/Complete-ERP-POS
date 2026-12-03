<?php

namespace App\Filament\Pages;

use App\Domain\Fashion\ConsignmentService;
use App\Filament\Support\Erp;
use App\Filament\Support\ExportsPage;
use App\Models\Branch;
use App\Models\Style;
use App\Models\Supplier;
use App\Office\Reports\StyleReportData;
use App\Office\Rules\StyleReportRules;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Sell-through by style and season, and what consignors are owed (with settlement). */
class StyleReport extends Page
{
    use ExportsPage;
    use StyleReportData;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    protected static string|UnitEnum|null $navigationGroup = 'Fashion';

    protected static ?string $navigationLabel = 'Sell-through & consignment';

    protected static ?string $title = 'Sell-through & consignment';

    protected static ?string $slug = 'fashion-report';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.style-report';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $season = '';

    public string $statementNo = '';

    public static function canAccess(): bool
    {
        return StyleReportRules::canAccess();
    }

    public function settle(string $consignorId, string $branchId): void
    {
        try {
            $bill = Erp::run(fn ($actor) => app(ConsignmentService::class)->settle($actor, Supplier::findOrFail($consignorId), Branch::findOrFail($branchId), $this->to,
                $this->statementNo ?: 'CONS-'.str_replace('-', '', $this->to)));
            Notification::make()->success()->title("Bill {$bill->number} raised")->body('It is in Payables → Supplier bills, to be approved and paid as usual.')->send();
        } catch (\Throwable) {
            // Erp::run already showed the reason
        }
    }
}
