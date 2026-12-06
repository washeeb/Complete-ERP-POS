<?php

namespace Modules\Restaurant\Domain\TillParts;

use App\Modules\Hooks\ArchiveGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A table with an open bill on it stays on the floor plan. */
final class TableArchiveGuard implements ArchiveGuard
{
    public function why(Model $record): array
    {
        return DB::table('dining_orders')->where('dining_table_id', $record->getKey())->where('status', 'open')->exists()
            ? ['An order is still open on it. Close it first.'] : [];
    }
}
