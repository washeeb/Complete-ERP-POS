<?php

namespace App\Filament\Resources\Products;

use App\Domain\Catalog\CatalogService;
use App\Domain\Catalog\UnitChangeService;
use App\Domain\Modules\ModuleService;
use App\Domain\Pricing\PricingRules;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Filament\Pages\PriceListExport;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\StockCostRuns\StockCostRunResource;
use App\Filament\Support\ArchiveUi;
use App\Filament\Support\Erp;
use App\Filament\Support\FinanceUi;
use App\Filament\Support\GlobalSearch;
use App\Filament\Support\LabelsAction;
use App\Filament\Support\QuickCreate;
use App\Models\Brand;
use App\Models\Category;
use App\Models\HealthReading;
use App\Models\Industry;
use App\Models\KitchenStation;
use App\Models\ModifierGroup;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\Supplier;
use App\Models\TaxGroup;
use App\Models\Uom;
use App\Support\IndustryContext;
use App\Support\Money;
use App\Support\Progress;
use App\Support\Qty;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class ProductResource extends Resource
{
    use GlobalSearch;

    public const BATCHES_NOTE = 'Products already switched on are left as they are. Stock on hand goes into a batch called OPENING with no expiry date, so it gets no expiry warnings; new deliveries need a batch and expiry. This cannot be switched off once batches exist.';

    public static function switchOnBatches(iterable $products): void
    {
        @set_time_limit(1800);
        Progress::start('Switching on batches', is_countable($products) ? count($products) : 0);
        $r = Erp::run(fn ($actor) => app(CatalogService::class)->switchOnBatches($actor, $products));
        Progress::finish();
        if ($r) {
            $n = Notification::make()->title("{$r['done']} product(s) switched on, {$r['untouched']} already on")
                ->body($r['skipped'] ? count($r['skipped']).' left out: '.implode(' · ', array_slice($r['skipped'], 0, 8)).(count($r['skipped']) > 8 ? ' …' : '') : null);
            ($r['skipped'] ? $n->warning()->persistent() : $n->success())->send();
        }
    }

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['sku', 'name', 'barcodes.code'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return static::searchDetails(['SKU' => $record->sku, 'Category' => $record->category?->name]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['category']);
    }

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('catalog.view');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('catalog.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::canAnywhere('catalog.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false; // sales and stock history reference products; deactivate instead
    }

    public static function form(Schema $schema): Schema
    {
        $uoms = fn () => Uom::whereNull('merged_into_id')->orderBy('code')->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->code} · {$u->name}"]);

        return $schema->columns(1)->components([
            Section::make('Product')->columns(3)->schema([
                TextInput::make('sku')->label('SKU')->disabled()->dehydrated(false)->placeholder('Given automatically when saved')
                    ->helperText('Set by the system so no two products share one; it never changes.'),
                TextInput::make('name')->required()->maxLength(160)->caps()->columnSpan(2),
                self::industryField(),
                TextInput::make('location')->label('Location / shelf')->maxLength(60)->placeholder('e.g. Shelf B2')
                    ->helperText('Where it is kept: shows on the stock and count sheets and in the till\'s search.'),
                QuickCreate::on(Select::make('category_id')->label('Category')->options(fn () => Category::where('is_active', true)->orderBy('name')->pluck('name', 'id'))->searchable(), 'category'),
                QuickCreate::on(Select::make('brand_id')->label('Brand')->options(fn () => Brand::orderBy('name')->pluck('name', 'id'))->searchable(), 'brand'),
                Select::make('tax_group_id')->label('Tax')->required()
                    ->options(fn () => TaxGroup::orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => TaxGroup::where('code', 'STD')->value('id')),
                QuickCreate::on(Select::make('base_uom_id')->label('Base unit (stock is kept in this)')->required()->options($uoms)
                    ->default(fn () => Uom::where('code', 'PC')->value('id'))
                    ->disabled(fn (?Product $record) => (bool) $record?->hasMoved())
                    ->helperText(fn (?Product $record) => $record?->hasMoved() ? 'Stock has moved: use Correct the unit (top of the page) if it is wrong.' : null), 'uom'),
                Select::make('buying_uom_id')->label('Usually bought in')->options($uoms)->placeholder('The largest unit bought')
                    ->helperText('e.g. Box: purchase orders offer it first. Add the box (with how many base units it holds) under Barcodes and units, marked Bought.'),
                Toggle::make('track_stock')->label('Track stock')->default(true)->inline(false),
                Toggle::make('is_active')->label('For sale')->default(true)->inline(false),
                Toggle::make('track_batches')->label('Batches and expiry dates')->inline(false)
                    ->helperText('Received with batch number and expiry; sold oldest expiry first; expired stock cannot be sold.'),
                TextInput::make('plu')->label('Scale code (PLU)')->maxLength(5)->regex('/^\d{1,5}$/')
                    ->helperText('For items weighed on the label scale (Grocery): the item number the scale prints in the barcode.'),
                Textarea::make('description')->rows(2)->columnSpanFull(),
            ]),
            Section::make('Medicine')->columns(3)->visible(fn () => ModuleService::enabledAnywhere('pharmacy'))
                ->description('Pharmacy: prescription-only and controlled medicines need a pharmacist’s approval at the till. Medicines must track batches and expiry.')
                ->schema([
                    Select::make('drug_schedule')->label('Schedule')->options(Product::SCHEDULES)->placeholder('Not a medicine'),
                    TextInput::make('generic_name')->label('Generic name')->maxLength(255)->caps(),
                    TextInput::make('strength')->maxLength(60)->placeholder('500 mg'),
                    TextInput::make('dosage_form')->label('Form')->maxLength(40)->placeholder('Capsule'),
                    TextInput::make('fda_reg_no')->label('FDA registration no.')->maxLength(60),
                    TagsInput::make('active_ingredients')->label('Active ingredients')->placeholder('Type, then Enter')
                        ->helperText('Used for allergy and interaction warnings.'),
                    TextInput::make('dosage')->label('Usual dosage (directions)')->maxLength(255)->caps()->columnSpanFull()
                        ->placeholder('1 TABLET 3 TIMES DAILY AFTER MEALS FOR 5 DAYS')
                        ->helperText('Filled in on the till for each sale (it can be changed there) and printed on the dosage label and the receipt.'),
                    TextInput::make('nhis_price_minor')->label('NHIS price (per base unit)')->numeric()->minValue(0)
                        ->formatStateUsing(fn ($state) => $state === null ? null : number_format($state / 10 ** Money::exponent(FinanceUi::currency()), Money::exponent(FinanceUi::currency()), '.', ''))
                        ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : Money::toMinor((string) $state, FinanceUi::currency()))
                        ->helperText('What the NHIS pays for one base unit (e.g. one tablet), from the NHIS Medicines List. Empty = not covered by the NHIS.'),
                    TextInput::make('daily_use')->label('Used a day (refill reminders)')->numeric()->minValue(0)->maxValue(1000)
                        ->helperText('For medicines taken every day (blood pressure, diabetes…): how much one patient uses a day, in the base unit — e.g. 1 tablet, or 2 for twice a day. Customers who buy it get a reminder before it runs out. Empty = no reminder.'),
                ]),
            Section::make('Serial numbers and warranty')->columns(2)->visible(fn () => ModuleService::enabledAnywhere('electronics'))
                ->description('Electronics: each unit is received, transferred and sold by its serial / IMEI number; the warranty runs from the date sold.')
                ->schema([
                    Toggle::make('track_serials')->label('Serial / IMEI numbers')->inline(false)
                        ->helperText('Needs "Track stock"; not with batches. Stock already on hand gets its numbers under Electronics → Serial numbers.'),
                    TextInput::make('warranty_months')->label('Warranty (months)')->numeric()->minValue(0)->maxValue(120),
                ]),
            Section::make('Returnable containers (empties)')->columns(3)->visible(fn () => ModuleService::enabledAnywhere('distribution'))
                ->description('Crates, bottles, gas cylinders: the container is a product of its own, sold at its deposit and bought back at the same price when the empty comes back.')
                ->schema([
                    Toggle::make('is_container')->label('This product is a returnable container')->inline(false)
                        ->helperText('Its price is the deposit. Empties handed back at the till come in as a minus quantity.'),
                    Select::make('deposit_product_id')->label('Sold with this container (deposit)')->placeholder('No deposit')->searchable()
                        ->options(fn () => Product::where('is_container', true)->orderBy('name')->pluck('name', 'id')),
                    TextInput::make('deposit_per_unit')->label('Containers per unit sold')->numeric()->minValue(0.001)->default('1')
                        ->helperText('1 for a bottle; 0.042 if a crate holds 24 and you sell single bottles.'),
                ]),
            Section::make('Consignment')->columns(2)->visible(fn () => ModuleService::enabledAnywhere('fashion'))
                ->description('Stock that belongs to a supplier: received at no cost (Stock → adjustment "Consignment received"); each sale owes them their share, settled from Fashion → Sell-through & consignment.')
                ->schema([
                    Select::make('consignor_id')->label('Consignor (supplier)')->placeholder('Our own stock')->searchable()
                        ->options(fn () => Supplier::orderBy('name')->pluck('name', 'id')),
                    TextInput::make('consignment_bp')->label('Their share (basis points of the price before tax)')->numeric()->minValue(1)->maxValue(10000)
                        ->helperText('6000 = 60 %.'),
                ]),
            Section::make('Health check')->columns(3)->visible(fn () => Erp::canAnywhere('pharmacy.patients'))
                ->description('A fee service such as a blood pressure check: switch off stock for it, and choose the reading. The till then asks for it.')
                ->schema([Select::make('reading_kind')->label('Reading taken')->placeholder('None')->options(HealthReading::KINDS)]),
            Section::make('Services')->columns(3)->visible(fn () => ModuleService::enabledAnywhere('services'))
                ->description('A bookable service has a duration (it appears in the appointment book). A prepaid pack is sold once and gives the customer sessions, used later at the till at no charge. Packs and licence-key products do not track stock.')
                ->schema([
                    TextInput::make('service_minutes')->label('Duration (minutes)')->numeric()->minValue(5)->maxValue(720)
                        ->helperText('Fill in for a service that is booked, e.g. 45 for a haircut.'),
                    TextInput::make('commission_bp')->label('Commission (basis points)')->numeric()->minValue(0)->maxValue(10000)
                        ->helperText('Empty = the staff member’s own rate. 1000 = 10 % of the price before tax.'),
                    Toggle::make('licence_keys')->label('Hands out a licence key')->inline(false)
                        ->helperText('Software: one key per unit sold, from the keys loaded under More → Licence keys.'),
                    Repeater::make('pack.items')->label('Prepaid pack: what it includes')->defaultItems(0)->columns(3)->reorderable(false)->columnSpanFull()
                        ->helperText('Leave empty if this is not a pack. Example: "10 massages" = one row with the massage services and 10 sessions.')
                        ->schema([
                            Select::make('product_ids')->label('Used for (services)')->multiple()->required()->searchable()
                                ->options(fn () => Product::where('is_active', true)->whereNotNull('service_minutes')->orderBy('name')->pluck('name', 'id')),
                            TextInput::make('sessions')->label('Sessions')->required()->numeric()->minValue(1)->maxValue(1000),
                            TextInput::make('label')->label('Shown as (optional)')->maxLength(120),
                        ]),
                    TextInput::make('pack.valid_days')->label('Pack valid for (days)')->numeric()->minValue(1)->maxValue(3650)
                        ->helperText('Empty = no expiry.'),
                ]),
            Section::make('Restaurant')->columns(2)->visible(fn () => ModuleService::enabledAnywhere('restaurant'))
                ->description('Dishes and drinks: where they are prepared, the choices offered, and the ingredients one portion uses (taken from stock when the bill is paid; switch "Track stock" off for the dish itself).')
                ->schema([
                    Select::make('station')->label('Prepared at (kitchen station)')->placeholder('Not sent to a kitchen')
                        ->options(fn () => KitchenStation::where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($s) => [$s->code => "{$s->code} · {$s->name}"])->all()),
                    Select::make('modifier_group_ids')->label('Choices offered')->multiple()
                        ->options(fn () => ModifierGroup::where('is_active', true)->orderBy('name')->pluck('name', 'id')),
                    Repeater::make('recipe')->label('Recipe (per one)')->defaultItems(0)->columns(2)->reorderable(false)->columnSpanFull()
                        ->schema([
                            Select::make('product_uom_id')->label('Ingredient')->required()->searchable()
                                ->getSearchResultsUsing(fn (string $search) => self::ingredientOptions($search))
                                ->getOptionLabelUsing(fn ($value) => self::ingredientLabel($value)),
                            TextInput::make('qty')->label('Quantity')->required()->numeric()->minValue(0.001),
                        ]),
                ]),
            Section::make('Barcodes and units')->description('Scanning a barcode adds that unit to the till. Buy in boxes or cartons, sell in tablets, strips or pieces: add each pack with how many base units it holds, and mark whether it is Sold, Bought, or both (e.g. a carton only Bought).')
                ->schema([
                    TagsInput::make('base_barcodes')->label('Barcodes for the base unit')->placeholder('Scan or type, then Enter'),
                    Repeater::make('units')->label('Other units')->defaultItems(0)->columns(5)->reorderable(false)
                        ->schema([
                            QuickCreate::on(Select::make('uom_id')->label('Unit')->required()->options($uoms), 'uom'),
                            TextInput::make('factor')->label('Base units in one')->required()->numeric()->minValue(0.000001),
                            Toggle::make('is_sellable')->label('Sold')->default(true)->inline(false),
                            Toggle::make('is_purchasable')->label('Bought')->default(true)->inline(false),
                            TagsInput::make('barcodes')->label('Barcodes'),
                        ]),
                ]),
            Section::make('Prices')->visible(fn (?Product $record) => $record ? Erp::canForIndustry('pricing.manage', $record->industry_id) : Erp::canAnywhere('pricing.manage'))
                ->description('One row per price list and unit. Add rows with a minimum quantity for bulk prices, or with dates for a promotion.')
                ->schema([
                    Text::make(fn (?Product $record) => $record ? self::pricingNote($record) : 'After saving, the pricing rules (Stock → Pricing rules) set this product\'s prices from its cost.')
                        ->color(fn (?Product $record) => $record && self::belowCost($record) ? 'danger' : 'gray'),
                    Repeater::make('prices')->hiddenLabel()->defaultItems(0)->columns(6)->reorderable(false)
                        ->schema([
                            Select::make('price_list_id')->label('List')->required()
                                ->options(fn () => PriceList::where('is_active', true)->orderByDesc('is_default')->pluck('name', 'id'))
                                ->default(fn () => PriceList::where('is_default', true)->value('id')),
                            Select::make('uom_id')->label('Unit')->required()->options($uoms)->default(fn () => Uom::where('code', 'PC')->value('id')),
                            TextInput::make('min_qty')->label('From qty')->required()->numeric()->default('1'),
                            TextInput::make('amount')->label('Price')->required()->numeric()->minValue(0)->prefix(fn () => Erp::user()?->tenant->currency_code),
                            DateTimePicker::make('starts_at')->label('From')->seconds(false),
                            DateTimePicker::make('ends_at')->label('Until')->seconds(false),
                        ]),
                ]),
            Section::make('Reason')->visibleOn('edit')->schema([
                TextInput::make('reason')->label('Reason for change (optional, kept in the audit log)')->maxLength(255),
            ]),
        ]);
    }

    /** "Price set by the rule: Cost × 1.40 (whole company); latest cost 10.00 per PC (GRN-HQ-000012 with freight)." */
    public static function pricingNote(Product $product): string
    {
        $rules = app(PricingRules::class);
        $list = PriceList::where('is_default', true)->first();
        $rule = $list ? $rules->ruleFor($product, $list) : null;
        $cost = $rules->latestCost($product);
        $text = match (true) {
            ! $rule => 'No pricing rule: these prices are kept as typed.',
            $rule->method === 'manual' => 'Manual pricing: these prices are kept as typed (a rule says so).',
            default => 'Prices on '.$list->name.' follow the rule '.$rule->describe().' ('.($rule->scope === 'product' ? 'this product' : ($rule->scope === 'category' ? 'its category' : 'whole company')).'): a new delivery\'s cost updates them.',
        };
        if ($cost) {
            $text .= ' Latest cost: '.FinanceUi::money((int) round($cost['cost'])).' per base unit ('.$cost['source'].').';
        }
        if (self::belowCost($product)) {
            $text .= ' Warning: a price is below the cost — each sale loses money.';
        }

        return $text;
    }

    /** Any standard price below the latest cost of its unit (before tax). */
    public static function belowCost(Product $product): bool
    {
        $cost = app(PricingRules::class)->latestCost($product);
        if (! $cost) {
            return false;
        }
        $taxBp = (int) ($product->taxGroup?->rates->where('is_active', true)->sum('rate_bp') ?? 0);

        return $product->prices()->with(['productUom', 'priceList'])->where('min_qty', 1)->get()->contains(function ($p) use ($cost, $taxBp) {
            $net = $p->priceList?->prices_include_tax ? $p->amount_minor * 10000 / (10000 + $taxBp) : $p->amount_minor;

            return $net < $cost['cost'] * (float) ($p->productUom?->factor ?? 1);
        });
    }

    /** Ingredients for recipes: stocked products, by unit. */
    public static function ingredientOptions(string $search): array
    {
        return ProductUom::with(['uom', 'product'])->whereHas('product', fn ($q) => IndustryContext::productScope($q)->where('track_stock', true)->where(fn ($q) => $q->where('name', 'ilike', "%{$search}%")->orWhere('sku', 'ilike', "%{$search}%")))
            ->limit(30)->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->product->name} ({$u->uom->code})"])->all();
    }

    public static function ingredientLabel(?string $id): ?string
    {
        $u = $id ? ProductUom::with(['uom', 'product'])->find($id) : null;

        return $u ? "{$u->product->name} ({$u->uom->code})" : null;
    }

    /** Model → form arrays (units/barcodes/prices) for editing. */
    public static function toFormData(Product $p): array
    {
        return CatalogService::inputOf($p) + [
            'recipe' => $p->recipe()->get()->map(fn ($r) => ['product_uom_id' => $r->ingredient_uom_id, 'qty' => rtrim(rtrim((string) $r->qty, '0'), '.')])->all(),
        ];
    }

    public static function table(Table $table): Table
    {
        $default = PriceList::where('is_default', true)->first();

        return ArchiveUi::apply($table
            ->columns([
                // Search matches SKU, name, or an exact barcode (scan into the search box).
                TextColumn::make('sku')->label('SKU')->sortable()->searchable(query: fn (Builder $query, string $search) => $query
                    ->where(fn ($q) => $q->where('sku', 'ilike', "%{$search}%")->orWhere('name', 'ilike', "%{$search}%")
                        ->orWhereHas('barcodes', fn ($b) => $b->where('code', trim($search))))),
                TextColumn::make('name')->sortable()->wrap(),
                TextColumn::make('category.name')->label('Category')->toggleable(),
                TextColumn::make('location')->label('Location')->placeholder('—')->toggleable()->searchable(),
                TextColumn::make('drug_schedule')->label('Schedule')->badge()->placeholder('—')->toggleable()
                    ->formatStateUsing(fn ($state) => ['otc' => 'OTC', 'pom' => 'POM', 'controlled' => 'Controlled'][$state] ?? $state)
                    ->color(fn ($state) => ['controlled' => 'danger', 'pom' => 'warning'][$state] ?? 'gray')
                    ->visible(fn () => ModuleService::enabledAnywhere('pharmacy')),
                TextColumn::make('industry.name')->label('Industry')->placeholder('Shared')->toggleable()->visible(fn () => Industry::exists()),
                TextColumn::make('price')->label($default ? $default->name.' price' : 'Price')
                    ->state(function (Product $r) use ($default) {
                        $p = $r->prices->first(fn ($x) => $x->price_list_id === $default?->id && $x->product_uom_id === $r->units->firstWhere('is_base', true)?->id
                            && Qty::toMilli((string) $x->min_qty) === 1000 && ! $x->starts_at);

                        return $p ? Money::display($p->amount_minor, $default->currency_code) : '—';
                    }),
                TextColumn::make('stock')->label('On hand (all)')
                    ->state(fn (Product $r) => $r->track_stock ? rtrim(rtrim(Qty::format((int) $r->stockLevels->sum(fn ($l) => Qty::toMilli((string) $l->on_hand))), '0'), '.').' '.$r->baseUom->code : 'not tracked'),
                IconColumn::make('is_active')->boolean()->label('For sale'),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with('category', 'industry', 'baseUom', 'units', 'prices', 'stockLevels')
            )
            ->filters([
                SelectFilter::make('industry')->label('Industry')->visible(fn () => Industry::licensed()->exists())
                    ->options(fn () => Industry::licensed()->orderBy('sort')->pluck('name', 'id')->all() + [IndustryContext::SHARED => 'Shared by all industries'])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => $v === IndustryContext::SHARED ? $q->whereNull('industry_id') : $q->where('industry_id', $v))),
                SelectFilter::make('category_id')->label('Category')->options(fn () => Category::orderBy('name')->pluck('name', 'id')),
                TernaryFilter::make('is_active')->label('For sale'),
                SelectFilter::make('drug_schedule')->label('Medicine schedule')->options(Product::SCHEDULES + ['none' => 'Not a medicine'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query, 'none' => $query->whereNull('drug_schedule'), default => $query->where('drug_schedule', $data['value'])
                    })
                    ->visible(fn () => ModuleService::enabledAnywhere('pharmacy')),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                LabelsAction::bulk(),
                BulkAction::make('prices')->label('Export prices')->icon(Heroicon::OutlinedListBullet)
                    ->action(function (Collection $records, $livewire) {
                        session()->put('price_list.products', $records->pluck('id')->all());
                        $livewire->redirect(PriceListExport::getUrl());
                    }),
                BulkAction::make('batches')->label('Switch on batches and expiry')->icon(Heroicon::OutlinedCalendarDays)
                    ->visible(fn () => Erp::canAnywhere('catalog.manage'))->requiresConfirmation()
                    ->modalDescription(self::BATCHES_NOTE)
                    ->action(fn (Collection $records) => self::switchOnBatches($records))->deselectRecordsAfterCompletion(),
                BulkAction::make('costRun')->label('Work out cost from selling price')->icon(Heroicon::OutlinedCalculator)
                    ->visible(fn () => StockCostRunResource::canCreate())
                    ->action(function (Collection $records, $livewire) {
                        session()->put('stock_cost_run.products', $records->pluck('id')->all()); // hundreds may be ticked: too long for an address
                        $livewire->redirect(StockCostRunResource::getUrl('create'));
                    }),
                BulkAction::make('changeUnit')->label('Change the unit')->icon(Heroicon::OutlinedScale)
                    ->visible(fn () => Erp::canAnywhere('catalog.manage'))
                    ->modalDescription('The same change for every ticked product. Products on open documents, or already in that unit, are skipped and listed.')
                    ->schema(self::unitChangeSchema())
                    ->action(function (Collection $records, array $data) {
                        @set_time_limit(1800);
                        $done = 0;
                        $skipped = [];
                        Progress::start('Changing the unit of products', $records->count());
                        $progress = 0;
                        foreach ($records as $p) {
                            Progress::tick(++$progress);
                            try {
                                self::changeUnit(Erp::actor(), $p, $data);
                                $done++;
                            } catch (DomainException $e) {
                                $skipped[] = "{$p->name}: {$e->getMessage()}";
                            }
                        }
                        $n = Notification::make()->title("{$done} product(s) changed")->body($skipped ? 'Not changed: '.implode(' · ', array_slice($skipped, 0, 8)).(count($skipped) > 8 ? ' …' : '') : null);
                        ($skipped ? $n->warning()->persistent() : $n->success())->send();
                    }),
                BulkAction::make('move')->label('Change category, brand or tax')->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->visible(fn () => Erp::canAnywhere('catalog.manage'))
                    ->schema([
                        Select::make('field')->label('Change')->required()->live()->default('category_id')
                            ->options(['category_id' => 'Category', 'brand_id' => 'Brand', 'tax_group_id' => 'Tax group']),
                        Select::make('to')->label('To')->searchable()->placeholder('None')->required(fn ($get) => $get('field') === 'tax_group_id')
                            ->options(fn ($get) => match ($get('field')) {
                                'brand_id' => Brand::orderBy('name')->pluck('name', 'id')->all(),
                                'tax_group_id' => TaxGroup::orderBy('name')->pluck('name', 'id')->all(),
                                default => Category::orderBy('name')->pluck('name', 'id')->all(),
                            }),
                    ])
                    ->action(function (Collection $records, array $data) {
                        @set_time_limit(1800);
                        $n = Erp::run(fn ($actor) => app(CatalogService::class)->moveProducts($actor, $records, $data['field'], $data['to'] ?? null));
                        Notification::make()->success()->title("{$n} product(s) moved")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('schedule')->label('Set medicine schedule')->icon(Heroicon::OutlinedShieldCheck)
                    ->visible(fn () => ModuleService::enabledAnywhere('pharmacy') && Erp::canAnywhere('catalog.manage'))
                    ->modalDescription('Prescription-only and controlled medicines need a pharmacist\'s approval at the till; controlled drugs go in the controlled-drug register. Medicines are switched to batches and expiry dates.')
                    ->schema([Select::make('drug_schedule')->label('Schedule for the ticked products')->required()
                        ->options(Product::SCHEDULES + ['none' => 'Not a medicine'])])
                    ->action(function (Collection $records, array $data) {
                        @set_time_limit(1800);
                        $schedule = $data['drug_schedule'] === 'none' ? null : $data['drug_schedule'];
                        $n = Erp::run(fn ($actor) => DB::transaction(function () use ($actor, $records, $schedule) {
                            Progress::start('Setting the medicine schedule', $records->count());
                            $progress = 0;
                            foreach ($records as $p) {
                                Progress::tick(++$progress);
                                app(CatalogService::class)->saveProduct($actor, $p, ['drug_schedule' => $schedule] + ($schedule && ! $p->track_batches ? ['track_batches' => true] : []),
                                    'Medicine schedule set from the products list');
                            }

                            return $records->count();
                        }));
                        Notification::make()->success()->title("{$n} product(s) updated")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                // Products in the wrong industry's catalogue (e.g. imported before the import asked): move the ticked ones.
                BulkAction::make('moveIndustry')->label('Move to industry')->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->visible(fn () => Industry::licensed()->exists() && Erp::canAnywhere('catalog.manage'))
                    ->schema([Select::make('industry')->label('Move the ticked products to')->required()
                        ->options(fn () => IndustryContext::choices(Erp::user()))])
                    ->action(function (Collection $records, array $data) {
                        @set_time_limit(1800);
                        $n = Erp::run(fn ($actor) => app(CatalogService::class)->moveToIndustry($actor, $records, $data['industry'] === IndustryContext::SHARED ? null : $data['industry']));
                        Notification::make()->success()->title("{$n} product(s) moved")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]));
    }

    /** Which industry a product belongs to: required, and only what this person may choose. Used wherever a product is added. */
    /** Screens, links and search stay inside the person's own industries. */
    public static function getEloquentQuery(): Builder
    {
        return IndustryContext::productScope(parent::getEloquentQuery());
    }

    public static function industryField(): Select
    {
        $choices = fn ($record = null) => IndustryContext::choices(Erp::user())
            + ($record instanceof Product && $record->exists && $record->industry_id === null ? [IndustryContext::SHARED => 'Shared by all industries'] : []);

        return Select::make('industry_id')->label('Industry')->required()->options($choices)
            ->default(function () use ($choices) {
                $ids = array_keys(array_diff_key($choices(), [IndustryContext::SHARED => true]));

                return IndustryContext::selected() ?? (count($ids) === 1 ? $ids[0] : null);
            })
            ->formatStateUsing(fn ($state, $record) => $record instanceof Product && $record->exists ? ($state ?: IndustryContext::SHARED) : $state)
            ->visible(fn () => Industry::licensed()->exists())
            ->helperText('Each industry has its own catalogue: its tills and screens show only its products. Shared items are sold by every industry.');
    }

    /** The Change the unit form: convert by pack size (default) or correct a wrong label. */
    public static function unitChangeSchema(): array
    {
        return [
            Radio::make('mode')->label('What is changing')->required()->default('convert')->live()->options([
                'convert' => 'Convert by pack size (e.g. a strip of 10 becomes 10 tablets: stock × 10, price ÷ 10)',
                'relabel' => 'The label was wrong (same numbers: 40 Pack becomes 40 Tablet)',
            ]),
            Select::make('uom_id')->label('New unit')->required()->searchable()
                ->options(fn () => Uom::whereNull('merged_into_id')->orderBy('code')->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->code} · {$u->name}"])),
            TextInput::make('per')->label('How many of the new unit in one of the current unit')->numeric()->minValue(0.001)
                ->required(fn ($get) => $get('mode') === 'convert')->visible(fn ($get) => $get('mode') === 'convert')
                ->helperText('e.g. 10 tablets in a strip, 30 tablets in a pack. Stock is multiplied by it; the new unit\'s price is the old price divided by it. The old unit stays as a selling unit.'),
            TextInput::make('reason')->label('Reason')->required()->maxLength(255)->placeholder('e.g. sold in single tablets from now on'),
        ];
    }

    public static function changeUnit(Actor $actor, Product $product, array $data): Product
    {
        $svc = app(UnitChangeService::class);

        return ($data['mode'] ?? 'convert') === 'relabel'
            ? $svc->relabel($actor, $product, $data['uom_id'], $data['reason'])
            : $svc->convert($actor, $product, $data['uom_id'], (string) $data['per'], $data['reason']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
