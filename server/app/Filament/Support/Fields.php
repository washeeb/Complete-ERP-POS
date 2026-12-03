<?php

namespace App\Filament\Support;

use App\Domain\Projects\Projects;
use App\Domain\Service\ServiceDesk;
use App\Models\Department;
use App\Models\MaintenanceOrder;
use App\Models\ProductUom;
use App\Models\Project;
use App\Models\Warehouse;
use App\Support\IndustryContext;
use App\Support\Ui\Fields as BaseFields;
use App\Support\Ui\FinanceUi;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/** Form fields shared by the purchasing and warehouse screens. */
final class Fields extends BaseFields
{
    /**
     * A line's optional extras (batch, expiry, cost, reason, note…) below the line, shown by the line's own Details
     * button ({@see detailsToggle()}). Shown and hidden in the browser, so what was typed is kept (and saved) while
     * folded away. It opens by itself for an edited line that holds extras, or for a batch-tracked product.
     *
     * @param  list<Component>  $fields
     */
    public static function more(array $fields, int $columns = 4): Group
    {
        return Group::make($fields)->columns($columns)->columnSpanFull()->visibleJs("\$get('more')");
    }

    /**
     * The end-of-line "Details" button (a drop-down for the line's extras) and its open/closed state. The state is not
     * saved. $open decides the first state of a line from its saved values.
     *
     * @return list<Component>
     */
    public static function detailsToggle(): array
    {
        return [
            Hidden::make('more')->dehydrated(false)->default(false),
            Actions::make([Action::make('details')->label('Details')->icon(Heroicon::ChevronUpDown)->iconPosition('after')->link()->color('gray')
                ->alpineClickHandler("\$set('more', ! \$get('more'))")])->alignment(Alignment::End)->verticallyAlignEnd(),
        ];
    }

    /** Opens the line's Details by itself when the chosen product tracks batches (medicines): the batch is not forgotten. */
    public static function openForBatches(Select $productUnit): Select
    {
        return $productUnit->afterStateUpdated(function ($state, Set $set) {
            if ($state && ProductUom::with('product')->find($state)?->product?->track_batches) {
                $set('more', true);
            }
        });
    }

    /** "12 PK" (and "batch B123: 4 PK"): what the line's store holds of the product now. */
    public static function available(string $warehousePath, ?string $batchField = null): TextEntry
    {
        return TextEntry::make('available')->label('Available')->state(function (Get $get) use ($warehousePath, $batchField) {
            $s = self::stockOf($get('product_uom_id'), $get($warehousePath), $batchField ? $get($batchField) : null);
            if (! $s) {
                return '—';
            }

            return self::qty((string) round($s['qty'], 3), $s['unit']).($s['batch'] !== null ? ' · batch '.self::qty((string) round($s['batch'], 3)) : '');
        })->color(fn ($state) => str_starts_with((string) $state, '-') ? 'danger' : null);
    }

    /**
     * "Also on line 2" when the same product (and batch, when given) is on another line of the same document — usually
     * a mistake; two lines are still allowed (e.g. two batches).
     */
    public static function duplicateWarning(?string $batchField = null): TextEntry
    {
        $others = function (Get $get, TextEntry $component) use ($batchField): array {
            $mine = $get('product_uom_id');
            if (! $mine) {
                return [];
            }
            $product = ProductUom::find($mine)?->product_id;
            $self = last(explode('.', $component->getContainer()->getStatePath()));
            $lines = array_keys((array) $get('../../lines'));
            $hits = [];
            foreach ((array) $get('../../lines') as $key => $line) {
                if ($key === $self || ! ($line['product_uom_id'] ?? null) || ProductUom::find($line['product_uom_id'])?->product_id !== $product) {
                    continue;
                }
                if ($batchField && trim((string) ($line[$batchField] ?? '')) !== trim((string) $get($batchField))) {
                    continue;
                }
                $hits[] = array_search($key, $lines, true) + 1;
            }

            return $hits;
        };

        return TextEntry::make('duplicate')->hiddenLabel()->color('warning')->icon(Heroicon::ExclamationTriangle)->columnSpanFull()
            ->state(fn (Get $get, TextEntry $component) => ($hits = $others($get, $component)) ? 'This product'.($batchField ? ' and batch' : '').' is also on line '.implode(', ', $hits).'.' : null)
            ->visible(fn (Get $get, TextEntry $component) => $others($get, $component) !== []);
    }

    /**
     * Search products by name, SKU or barcode; the value is the product unit (e.g. "Milo — CTN × 24"). $buying: only the
     * units the product is bought in, the usual buying unit first, each with what it holds ("BOX × 100 (= 100 TAB)").
     */
    public static function productUnit(string $name = 'product_uom_id', bool $buying = false): Select
    {
        return Select::make($name)->label('Product and unit')->required()->searchable()
            ->getSearchResultsUsing(fn (string $search) => ProductUom::with('product', 'uom')
                ->whereHas('product', fn (Builder $q) => IndustryContext::productScope($q)->whereNull('products.archived_at')) // archived products are not picked
                ->where(fn ($w) => $w->whereHas('product', fn (Builder $q) => $q->where('is_active', true)->where(fn ($q) => $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('sku', 'ilike', "%{$search}%")))
                    ->orWhereHas('barcodes', fn ($q) => $q->where('code', $search)))
                ->when($buying, fn ($q) => $q->where('is_purchasable', true))
                ->limit(30)->get()
                ->sortBy(fn ($u) => [$u->product->name, $buying && $u->product->buying_uom_id === $u->uom_id ? 0 : 1, -(float) $u->factor])
                ->mapWithKeys(fn ($u) => [$u->id => self::unitLabel($u, $buying)]))
            ->getOptionLabelUsing(fn ($value) => ($u = ProductUom::find($value)) ? self::unitLabel($u, $buying) : null);
    }

    /**
     * The first fields of a buying line that is either a product or a service / non-stock item (an expense or asset
     * account, a description and its unit), with the department (cost centre). The product field is the usual one.
     */
    public static function spendLine(): array
    {
        $service = fn (Get $get) => $get('kind') === 'service';

        return [
            ToggleButtons::make('kind')->hiddenLabel()->inline()->grouped()->live()->default('stock')->dehydrated(false)->columnSpanFull()
                ->options(['stock' => 'Product', 'service' => 'Service or non-stock item']),
            self::productUnit(buying: true)->live()->columnSpan(3)->required(fn (Get $get) => ! $service($get))->visible(fn (Get $get) => ! $service($get)),
            TextInput::make('description')->label('What')->placeholder('e.g. Servicing of the generator')->maxLength(160)->columnSpan(2)
                ->required($service)->visible($service),
            Select::make('account_id')->label('Kind of spending')->searchable()->options(fn () => FinanceUi::accounts(false, ['expense', 'asset']))
                ->required($service)->visible($service),
            TextInput::make('uom_code')->label('Unit')->default('EA')->maxLength(10)->visible($service)->helperText('EA, JOB, HOUR, MONTH…'),
        ];
    }

    public static function departmentField(string $name = 'department_id'): Select
    {
        return Select::make($name)->label('Department (cost centre)')->placeholder('—')->options(fn ($state) => Department::where(fn ($q) => $q->whereNull('archived_at')->orWhere('id', $state))->orderBy('name')->pluck('name', 'id'));
    }

    /** The project a cost is for (Projects add-on): open projects only; hidden without the add-on. */
    public static function projectField(string $name = 'project_id'): Select
    {
        return Select::make($name)->label('For project')->placeholder('—')->searchable()->visible(fn () => Projects::enabled())
            ->options(fn () => Project::whereIn('status', ['planned', 'active', 'on_hold'])->orderBy('number')->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->number} {$p->name}"]));
    }

    /** The maintenance work order an outside charge is for (Service desk add-on): open ones only; hidden without it. */
    public static function workOrderField(string $name = 'maintenance_order_id'): Select
    {
        return Select::make($name)->label('For work order')->placeholder('—')->searchable()->visible(fn () => ServiceDesk::enabled())
            ->options(fn () => MaintenanceOrder::whereIn('status', ['open', 'working', 'waiting'])->orderBy('number')->get()->mapWithKeys(fn ($o) => [$o->id => "{$o->number} {$o->title}"]));
    }
}
