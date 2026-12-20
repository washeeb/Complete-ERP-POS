<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A fixed week: which shift on which day, Monday (1) to Sunday (7); a day without a shift is a day off. */
class WorkPattern extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['versions' => 'array'];
    }

    /** What counts on this day: the latest version that had started. @return array<string, mixed> */
    public function asOf(string $date): array
    {
        $hit = $this->versions[0] ?? [];
        foreach ($this->versions ?? [] as $v) {
            if (($v['from'] ?? null) === null || $v['from'] <= $date) {
                $hit = $v;
            }
        }

        return $hit;
    }
}
