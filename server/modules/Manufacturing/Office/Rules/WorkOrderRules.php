<?php

namespace Modules\Manufacturing\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use App\Support\Ui\Fields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Manufacturing\Models\Bom;
use Modules\Manufacturing\Models\WorkCentre;
use Modules\Manufacturing\Models\WorkOrder;

/** Who may open and use WorkOrderResource's screens, and which records they see (moved from the classic class, part 3). */
class WorkOrderRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.view') && ModuleService::enabledAnywhere('manufacturing');
    }

    public static function canCreate(): bool
    {
        return false; // "New work order" on the list, "Make…" on a BOM, or from production planning
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('stock.view');

        return WorkOrder::query()->with('product', 'warehouse')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    /** @return array{0: list<string>, 1: list<list<string>>, 2: list<int>} */
    public static function materialRows(WorkOrder $r): array
    {
        $rows = $r->materials()->with('product')->get()->map(fn ($l) => [$l->kind === 'material' ? 'Material' : 'By-product', $l->product->sku, $l->product->name,
            Fields::qty($l->planned_qty), Fields::qty($l->issued_qty), $l->kind === 'material' ? ($l->backflush ? 'Backflushed' : 'By hand') : 'With output'])->all();

        return [['Type', 'SKU', 'Item', 'Planned', 'Used / received', 'How'], $rows, [3, 4]];
    }

    /** @return array{0: list<string>, 1: list<list<string>>, 2: list<int>} */
    public static function operationRows(WorkOrder $r): array
    {
        $ops = $r->status === 'draft' ? (Bom::find($r->bom_id)?->operations ?? []) : ($r->operations ?? []);
        $rows = array_map(fn ($op) => [$op['seq'], $op['name'], WorkCentre::whereKey($op['work_centre_id'])->value('name'), $op['planned_minutes'] ?? '—', $op['actual_minutes'] ?? '—',
            $op['backflush'] ? 'Backflushed' : 'Recorded'], $ops);

        return [['Step', 'Operation', 'Work centre', 'Planned min', 'Charged min', 'Time'], $rows, [3, 4]];
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    /** The classic framework's default. */
    public static function canView(Model $record): bool
    {
        return true;
    }

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
