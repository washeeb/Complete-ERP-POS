<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Something an entry check found in a past entry (EntryChecks). Node-local (recomputed where it runs), not synced. */
class EntryFinding extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUSES = ['open' => 'To check', 'checked' => 'Checked: a real problem', 'fine' => 'Fine: nothing wrong'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'occurred_at' => 'datetime', 'reviewed_at' => 'datetime', 'amount_minor' => 'integer'];
    }
}
