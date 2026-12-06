<?php

namespace App\Office;

use App\Domain\Customers\CustomerService;
use App\Models;
use App\Modules\ModuleParts;
use App\Support\OfficeUrl;
use App\Support\Ui\FinanceUi;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The search box at the top of the new back office: records whose number, name or code holds every word typed, from
 * each kind of record the person may open (its page's rules, App\Office\Rules), at most 50 of a kind, in the order and
 * with the details the classic back office's search gave (moved from its resources, classic removal part 4).
 */
class Search
{
    /**
     * Each kind of record, in the classic order: [label, model, rules, title column, columns searched (a relation's as
     * relation.column), relations loaded, classic address, pages (view, edit), opens its list when it has no page,
     * details (label => value)].
     *
     * @return list<array{0: string, 1: class-string<Model>, 2: class-string, 3: string, 4: list<string>, 5: list<string>, 6: string, 7: array{bool, bool}, 8: bool, 9: Closure}>
     */
    public static function kinds(): array
    {
        $none = fn () => [];
        $code = fn ($r) => ['Code' => $r->code];
        $status = fn ($r) => ['Status' => $r->status];
        $customerStatus = fn ($r) => ['Customer' => $r->customer?->name, 'Status' => $r->status];

        $kinds = [
            ['accounts', Models\Account::class, Rules\AccountRules::class, 'name', ['code', 'name'], [], 'accounts', [false, false], true, $code],
            ['branches', Models\Branch::class, Rules\BranchRules::class, 'name', ['code', 'name'], [], 'branches', [false, true], true, $code],
            ['brands', Models\Brand::class, Rules\BrandRules::class, 'name', ['name'], [], 'brands', [false, false], true, $none],
            ['categories', Models\Category::class, Rules\CategoryRules::class, 'name', ['name'], [], 'categories', [false, false], true, $none],
            ['quotations', Models\CustomerOrder::class, Rules\CustomerOrderRules::class, 'number', ['number', 'customer.name'], ['customer'], 'customer-orders', [true, true], true, $customerStatus],
            ['customer payments', Models\CustomerPayment::class, Rules\CustomerPaymentRules::class, 'number', ['number', 'reference', 'customer.name'], ['customer'], 'customer-payments', [false, false], true,
                fn ($r) => ['Customer' => $r->customer?->name, 'Reference' => $r->reference]],
            ['customers', Models\Customer::class, Rules\CustomerRules::class, 'name', ['name', 'code', 'phone', 'email'], [], 'customers', [true, true], true, fn ($r) => ['Code' => $r->code, 'Phone' => $r->phone]],
            ['devices', Models\Device::class, Rules\DeviceRules::class, 'name', ['name'], [], 'devices', [false, false], true, $status],
            ['bills', Models\DiningOrder::class, Rules\DiningOrderRules::class, 'number', ['number'], [], 'dining-orders', [true, false], false, $none],
            ['employees', Models\Employee::class, Rules\EmployeeRules::class, 'name', ['number', 'name', 'phone', 'email'], [], 'employees', [false, true], true, fn ($r) => ['Staff no.' => $r->number, 'Phone' => $r->phone]],
            ['expense claims', Models\ExpenseClaim::class, Rules\ExpenseClaimRules::class, 'number', ['number', 'description'], [], 'expense-claims', [true, false], true, fn ($r) => ['For' => $r->description, 'Status' => $r->status]],
            ['fixed assets', Models\FixedAsset::class, Rules\FixedAssetRules::class, 'name', ['number', 'name'], [], 'fixed-assets', [true, false], true, fn ($r) => ['Number' => $r->number]],
            ['goods received notes', Models\GoodsReceipt::class, Rules\GoodsReceiptRules::class, 'number', ['number', 'supplier_ref', 'supplier.name'], ['supplier'], 'goods-receipts', [true, false], true,
                fn ($r) => ['Supplier' => $r->supplier?->name, 'Delivery note' => $r->supplier_ref]],
            ['invoices', Models\Invoice::class, Rules\InvoiceRules::class, 'number', ['number', 'customer.name'], ['customer'], 'invoices', [true, false], true, $customerStatus],
            ['sensors', Models\IotSensor::class, Rules\IotSensorRules::class, 'name', ['name'], [], 'sensors', [false, true], false, $none],
            ['journals', Models\JournalEntry::class, Rules\JournalEntryRules::class, 'number', ['number'], [], 'journal-entries', [true, false], true, $none],
            ['equipment', Models\MaintenanceAsset::class, Rules\MaintenanceAssetRules::class, 'name', ['name'], [], 'equipment', [false, true], false, $none],
            ['money transfers', Models\MoneyTransfer::class, Rules\MoneyTransferRules::class, 'number', ['number', 'reference'], [], 'money-transfers', [false, false], true, fn ($r) => ['Reference' => $r->reference]],
            ['payrolls', Models\PayrollRun::class, Rules\PayrollRunRules::class, 'number', ['number'], [], 'payroll-runs', [true, false], true, $status],
            ['prescriptions', Models\Prescription::class, Rules\PrescriptionRules::class, 'number', ['number', 'reference', 'customer.name'], ['customer'], 'prescriptions', [true, false], true,
                fn ($r) => ['Patient' => $r->customer?->name, 'Prescriber' => $r->prescriber_name]],
            ['price lists', Models\PriceList::class, Rules\PriceListRules::class, 'name', ['code', 'name'], [], 'price-lists', [false, false], true, $code],
            ['products', Models\Product::class, Rules\ProductRules::class, 'name', ['sku', 'name', 'barcodes.code'], ['category'], 'products', [false, true], true,
                fn ($r) => ['SKU' => $r->sku, 'Category' => $r->category?->name]],
            ['projects', Models\Project::class, Rules\ProjectRules::class, 'name', ['name'], [], 'projects', [false, true], false, $none],
            ['promotions', Models\Promotion::class, Rules\PromotionRules::class, 'name', ['name'], [], 'promotions', [false, true], true, $none],
            ['purchase orders', Models\PurchaseOrder::class, Rules\PurchaseOrderRules::class, 'number', ['number', 'supplier.name'], ['supplier'], 'purchase-orders', [true, true], true,
                fn ($r) => ['Supplier' => $r->supplier?->name, 'Status' => $r->status]],
            ['repair jobs', Models\RepairJob::class, Rules\RepairJobRules::class, 'number', ['number', 'phone', 'serial', 'customer.name'], ['customer'], 'repair-jobs', [true, false], true, $customerStatus],
            ['bookings', Models\Reservation::class, Rules\ReservationRules::class, 'number', ['number'], [], 'reservations', [false, false], false, $none],
            ['roles', Models\Role::class, Rules\RoleRules::class, 'name', ['name'], [], 'roles', [false, true], true, $none],
            ['online orders', Models\SalesOrder::class, Rules\SalesOrderRules::class, 'number', ['number'], [], 'sales-orders', [true, false], true, $status],
            ['sales', Models\Sale::class, Rules\SaleRules::class, 'receipt_no', ['receipt_no'], [], 'sales', [true, false], true,
                fn ($r) => ['Date' => $r->occurred_at?->format('j M Y H:i'), 'Cashier' => $r->cashier_name, 'Total' => FinanceUi::money((int) $r->total_minor)]],
            ['serial numbers', Models\SerialNumber::class, Rules\SerialNumberRules::class, 'serial', ['serial'], [], 'serial-numbers', [true, false], false, $none],
            ['stock adjustments', Models\StockAdjustment::class, Rules\StockAdjustmentRules::class, 'number', ['number', 'reference'], [], 'stock-adjustments', [true, true], true,
                fn ($r) => ['Reference' => $r->reference, 'Status' => $r->status]],
            ['stock counts', Models\StockCount::class, Rules\StockCountRules::class, 'number', ['number'], [], 'stock-counts', [true, false], true, $status],
            ['stock requests', Models\StockRequest::class, Rules\StockRequestRules::class, 'number', ['number'], [], 'stock-requests', [true, false], true, $status],
            ['stock transfers', Models\StockTransfer::class, Rules\StockTransferRules::class, 'number', ['number'], [], 'stock-transfers', [true, true], true, $status],
            ['styles', Models\Style::class, Rules\StyleRules::class, 'name', ['name'], [], 'styles', [true, false], false, $none],
            ['supplier bills', Models\SupplierBill::class, Rules\SupplierBillRules::class, 'number', ['number', 'supplier_invoice_no', 'supplier.name'], ['supplier'], 'supplier-bills', [true, false], true,
                fn ($r) => ['Supplier' => $r->supplier?->name, 'Their invoice' => $r->supplier_invoice_no]],
            ['supplier payments', Models\SupplierPayment::class, Rules\SupplierPaymentRules::class, 'number', ['number', 'reference', 'supplier.name'], ['supplier'], 'supplier-payments', [false, false], true,
                fn ($r) => ['Supplier' => $r->supplier?->name, 'Reference' => $r->reference]],
            ['supplier returns', Models\SupplierReturn::class, Rules\SupplierReturnRules::class, 'number', ['number', 'supplier.name'], ['supplier'], 'supplier-returns', [true, false], true,
                fn ($r) => ['Supplier' => $r->supplier?->name, 'Status' => $r->status]],
            ['suppliers', Models\Supplier::class, Rules\SupplierRules::class, 'name', ['name', 'code', 'phone', 'email'], [], 'suppliers', [false, true], true, fn ($r) => ['Code' => $r->code, 'Phone' => $r->phone]],
            ['tax groups', Models\TaxGroup::class, Rules\TaxGroupRules::class, 'name', ['code', 'name'], [], 'tax-groups', [false, false], true, $code],
            ['tickets', Models\Ticket::class, Rules\TicketRules::class, 'subject', ['subject'], [], 'tickets', [true, false], false, $none],
            ['uoms', Models\Uom::class, Rules\UomRules::class, 'name', ['code', 'name'], [], 'uoms', [false, false], true, $code],
            ['users', Models\User::class, Rules\UserRules::class, 'name', ['name', 'username', 'email'], [], 'users', [false, true], true, fn ($r) => ['Username' => $r->username]],
            ['van settlements', Models\VanSettlement::class, Rules\VanSettlementRules::class, 'number', ['number'], [], 'van-settlements', [true, false], false, $none],
            ['waybills', Models\Waybill::class, Rules\WaybillRules::class, 'number', ['number', 'source_number', 'reference', 'to_name', 'vehicle_no'], [], 'waybills', [true, false], true,
                fn ($r) => ['To' => $r->to_name, 'For' => $r->source_number, 'Status' => Models\Waybill::STATUSES[$r->status] ?? $r->status]],
        ];

        return self::withModules($kinds);
    }

    /** Each module's kinds go where the classic order put them: before the first shared kind whose rules class sorts after. */
    private static function withModules(array $kinds): array
    {
        foreach (ModuleParts::get()->search() as $k) {
            $at = count($kinds);
            foreach ($kinds as $i => $s) {
                if (strcmp(class_basename($s[2]), class_basename($k[2])) > 0) {
                    $at = $i;

                    break;
                }
            }
            array_splice($kinds, $at, 0, [$k]);
        }

        return $kinds;
    }

    /** @return list<array{group: string, title: string, url: string, details: string}> at most $max */
    public static function run(string $q, int $max = 30): array
    {
        $out = [];
        foreach (self::kinds() as [$label, $model, $rules, $title, $columns, $with, $slug, [$view, $edit], $toList, $details]) {
            if (! (method_exists($rules, 'canAccess') ? $rules::canAccess() : $rules::canViewAny())) {
                continue;
            }
            $query = method_exists($rules, 'getEloquentQuery') ? $rules::getEloquentQuery() : $model::query();
            self::match($query, $q, $columns, $model);
            foreach ($query->with($with)->limit(50)->get() as $record) {
                $url = self::url($record, $rules, $slug, $view, $edit, $toList, $title);
                if ($url === null) {
                    continue;
                }
                $shown = array_filter(array_map(fn ($v) => $v === null ? null : (string) $v, $details($record)), fn ($v) => $v !== null && $v !== '');
                $out[] = ['group' => $label, 'title' => strip_tags((string) ($record->getAttribute($title) ?? '')), 'url' => $url,
                    'details' => collect($shown)->map(fn ($v, $k) => "{$k}: ".strip_tags($v))->values()->take(2)->implode(' · ')];
                if (count($out) >= $max) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /** Every word typed (quotes keep words together) in one of the columns, any case. */
    private static function match(Builder $query, string $q, array $columns, string $model): void
    {
        $typed = $q;
        $q = Str::lower(mb_substr($q, 0, 1000));
        $words = array_filter(str_getcsv(preg_replace('/(\s|\x{3164}|\x{1160})+/u', ' ', $q), ' ', '"', '\\'), fn ($w) => filled($w));
        if (count($words) > 50) {
            $words = [$q];
        }
        $grammar = $query->getQuery()->getGrammar();
        $query->where(function (Builder $all) use ($words, $columns, $grammar, $typed, $model) {
            foreach ($words as $word) {
                $pattern = '%'.str_replace(['!', '[', '%', '_'], ['!!', '![', '!%', '!_'], $word).'%';
                $all->where(function (Builder $w) use ($columns, $pattern, $grammar) {
                    foreach ($columns as $i => $column) {
                        $bool = $i === 0 ? 'and' : 'or';
                        if (str_contains($column, '.')) {
                            $w->has(Str::beforeLast($column, '.'), '>=', 1, $bool, fn (Builder $r) => $r->whereRaw(
                                'lower('.$grammar->wrap($r->qualifyColumn(Str::afterLast($column, '.'))).'::text) like ? escape \'!\'', [$pattern]));
                        } else {
                            $w->whereRaw('lower('.$grammar->wrap($w->qualifyColumn($column)).'::text) like ? escape \'!\'', [$pattern], $bool);
                        }
                    }
                });
            }
            // Customers: a phone typed as 024… also finds the number stored as +233… (as the classic search, but within the
            // records the person may see, and a number that is not a phone number is simply not one).
            if ($model === Models\Customer::class && ($phone = rescue(fn () => CustomerService::normalisePhone($typed), null, false)) && strlen($phone) >= 8) {
                $all->orWhere($all->qualifyColumn('phone'), $phone);
            }
        });
    }

    /** The record's page in the new back office: its view page, else its edit page, else its list showing it. */
    private static function url(Model $record, string $rules, string $slug, bool $view, bool $edit, bool $toList, string $title): ?string
    {
        $canView = method_exists($rules, 'canView') ? $rules::canView($record) : true;
        $canEdit = method_exists($rules, 'canEdit') ? $rules::canEdit($record) : true;
        $key = $record->getRouteKey();
        $admin = match (true) {
            $view && $canView => "/admin/{$slug}/{$key}",
            $edit && $canEdit => "/admin/{$slug}/{$key}/edit",
            $toList => "/admin/{$slug}?".http_build_query(['tableSearch' => (string) $record->getAttribute($title)]),
            $canView => "/admin/{$slug}?".http_build_query(['tableAction' => 'view', 'tableActionRecord' => $key]),
            $canEdit => "/admin/{$slug}?".http_build_query(['tableAction' => 'edit', 'tableActionRecord' => $key]),
            default => null,
        };
        if ($admin === null) {
            return null;
        }
        $office = (string) OfficeUrl::from(url($admin));
        $parts = parse_url($office);
        $path = '/'.ltrim((string) ($parts['path'] ?? ''), '/');

        return str_starts_with($path, '/office') ? $path.(isset($parts['query']) ? '?'.$parts['query'] : '') : '/office/';
    }
}
