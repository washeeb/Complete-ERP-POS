<?php

namespace App\Models\Vendor;

use App\Models\Vendor\Concerns\Syncable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A version SyncLytics has released of one product (licence server), published from the SES Licensing app. The newest
 * published one goes back in each check-in answer, so an installation can say an update is out.
 */
class VendorRelease extends Model
{
    use HasUuids, Syncable;

    public const SYNC_ENTITY = 'release';

    public const SYNC_FIELDS = ['product', 'number', 'released_on', 'notes', 'is_published'];

    protected $table = 'vendor_releases';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['released_on' => 'date', 'is_published' => 'boolean'];
    }

    /** The newest published release of a product, by version number (1.10.0 after 1.9.0). */
    public static function latest(string $product): ?self
    {
        return self::query()->where('product', $product)->where('is_published', true)->get()
            ->sort(fn (self $a, self $b) => version_compare($b->number, $a->number))->first();
    }
}
