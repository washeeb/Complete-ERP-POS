<?php

namespace App\Filament\Pages;

use App\Domain\Inventory\TransferService;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Filament\Support\Erp;
use App\Models\ProductUom;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Office\Reports\SlowStockData;
use App\Office\Rules\SlowStockRules;
use App\Support\Qty;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Slow and dead stock (Stock Controller release 4): what has not sold in a store for 60, 90 or 180 days, its value at
 * cost, and what to do with it — move it to the store where it sells (a draft transfer in one click), ask the supplier to
 * take it back (where they do), or mark it down. Money tied up on the shelf is money not available for what sells.
 */
class SlowStock extends Page
{
    use SlowStockData;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Stock';

    protected static ?string $navigationLabel = 'Slow & dead stock';

    protected static ?string $title = 'Slow and dead stock';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'stock/slow-stock';

    protected string $view = 'filament.pages.slow-stock';

    #[Url]
    public string $warehouse = '';

    #[Url]
    public int $days = 90;

    public static function canAccess(): bool
    {
        return SlowStockRules::canAccess();
    }

    public function mount(): void
    {
        $this->updatedWarehouse();
    }

    public function updatedDays(): void
    {
        $this->updatedWarehouse();
    }

    /** A draft transfer of the product's stock to the store where it sells; opened for checking and dispatching. */
    public function moveAction(): Action
    {
        return Action::make('move')->label('Move')->link()->icon(Heroicon::OutlinedArrowRight)
            ->visible(fn () => ($w = Warehouse::find($this->warehouse)) && Erp::can('stock.transfer', $w))
            ->requiresConfirmation()
            ->modalDescription(fn (array $arguments) => 'A draft transfer of all of it to '.(Warehouse::find($arguments['to'] ?? null)?->name ?? 'the other store').'. Check the quantity, then dispatch it.')
            ->action(function (array $arguments) {
                $unit = ProductUom::where('product_id', $arguments['product'])->where('is_base', true)->firstOrFail();
                $qty = (string) DB::table('stock_levels')->where('warehouse_id', $this->warehouse)->where('product_id', $arguments['product'])->value('on_hand');
                $t = Erp::run(fn ($actor) => app(TransferService::class)->saveDraft($actor, new StockTransfer, ['from_warehouse_id' => $this->warehouse,
                    'to_warehouse_id' => $arguments['to'], 'note' => 'Slow stock here, sells there', 'lines' => [['product_uom_id' => $unit->id, 'qty' => Qty::format(Qty::toMilli($qty))]]]));
                Notification::make()->success()->title("{$t->number} prepared")->body('Check it and dispatch it.')->send();
                $this->redirect(StockTransferResource::getUrl('view', ['record' => $t]));
            });
    }
}
