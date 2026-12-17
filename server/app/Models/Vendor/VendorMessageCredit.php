<?php

namespace App\Models\Vendor;

use App\Models\Vendor\Concerns\Syncable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** SyncLytics SMS or WhatsApp credit added to (or taken back from) a licence. Added once, never changed. */
class VendorMessageCredit extends Model
{
    use HasUuids, Syncable;

    public const SYNC_ENTITY = 'credit';

    public const SYNC_FIELDS = ['license_id', 'channel', 'units', 'invoice_id', 'note', 'recorded_by'];

    public const CHANNELS = ['sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

    protected $table = 'vendor_message_credits';

    protected $guarded = [];

    public function license(): BelongsTo
    {
        return $this->belongsTo(VendorLicense::class, 'license_id');
    }

    protected function casts(): array
    {
        return ['units' => 'integer'];
    }
}
