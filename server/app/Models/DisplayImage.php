<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A picture for the customer screen: a promotion slide, or the branch's mobile money QR code (owner 2026-11-29). */
class DisplayImage extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    public const KINDS = ['slide' => 'Promotion slide', 'momo_qr' => 'Mobile money QR code'];

    protected $guarded = [];

    /** Large: never loaded unless asked for. */
    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer', 'width' => 'integer', 'height' => 'integer', 'bytes' => 'integer'];
    }
}
