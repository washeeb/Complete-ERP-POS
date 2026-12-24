<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** An entry a company added to one of the system's lists, or one of the system's own that it hides (App\Domain\Org\OwnLists). */
class ListEntry extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn () => app(RequestMemo::class)->forget());
    }

    protected function casts(): array
    {
        return ['flags' => 'array', 'is_active' => 'boolean'];
    }
}
