<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A shift people work (Morning 08:00–16:00, Night 22:00–06:00
), with the unpaid break in it. The vaults' own shifts are ShiftTemplate. */
class WorkShift extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    public const COLOURS = ['brand' => 'Blue', 'success' => 'Green', 'warning' => 'Amber', 'danger' => 'Red', 'important' => 'Dark', 'informative' => 'Grey'];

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

    /** Minutes to be at work, without the break. */
    public static function netMinutes(array $v): int
    {
        $m = fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
        $span = $m($v['ends_at']) - $m($v['starts_at']);

        return max(0, ($span <= 0 ? $span + 1440 : $span) - (int) ($v['break_minutes'] ?? 0));
    }

    public function label(string $date): string
    {
        $v = $this->asOf($date);

        return "{$this->name} ({$v['starts_at']}–{$v['ends_at']})";
    }
}
