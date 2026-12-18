<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewItem extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    public const TYPES = [
        'offline_price' => 'Sold offline at a different price',
        'grant_expired' => 'Sold after the offline sign-in expired',
        'grant_revoked' => 'Sold by a person or device later revoked',
        'clock_skew' => 'Till clock was wrong',
        'after_count' => 'Sale reached the server after its shift was counted (check the count)',
        'negative_stock' => 'Stock went below zero after syncing',
        'sync_conflict' => 'Sync conflict',
        'sync_failed' => 'Change from another node could not be applied',
        'oversell' => 'Online order larger than available stock',
        'channel_total' => 'Store total differs from the items',
        'channel_failed' => 'Could not update an online store',
        'webhook_failed' => 'Store notification could not be processed',
        'transfer_short' => 'Transfer arrived with a different quantity',
        'delivery_code' => 'Wrong delivery code given without a signal (kept with its photo or signature)',
        'rider_cash' => 'Rider handed in a different amount than was collected',
        'grn_held' => 'Delivery above the over-delivery tolerance',
        'credit_hold' => 'Customer order on credit hold',
        'credit_over_limit' => 'Credit sale over the customer’s limit',
        'customer_conflict' => 'Customer edited in two places',
        'discount_over_limit' => 'Discount above the cashier’s limit (offline)',
        'points_overdrawn' => 'Loyalty points used beyond the balance (offline)',
        'stored_value_overdrawn' => 'Gift card or store credit used beyond its balance (offline)',
        'return_no_receipt' => 'Return without a receipt', 'return_unsigned' => 'Return with no manager\'s approval',
        'expired_sold' => 'Expired batch sold offline',
        'pharmacy_unapproved' => 'Prescription medicine sold offline without a valid pharmacist approval',
        'nhis_problem' => 'NHIS taken offline that the card or the NHIS prices did not allow',
        'details_missing' => 'Sold offline without the customer details the branch requires',
        'dining_conflict' => 'Restaurant bill paid offline that had changed (items voided or already paid)',
        'deposit_overdrawn' => 'Booking deposit used offline beyond what was left of it',
        'serial_problem' => 'Serial-numbered item sold offline without its number, or with a number not in stock',
        'trade_in_unapproved' => 'Trade-in taken offline without a supervisor',
        'repair_conflict' => 'Repair job paid offline that was no longer open',
        'alteration_conflict' => 'Alteration paid offline that was no longer open',
        'drawer_unapproved' => 'Drawer opened offline without a manager’s approval',
        'shift_other_person' => 'Sold offline in another person’s shift',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['details' => 'array', 'resolved_at' => 'datetime', 'last_seen_at' => 'datetime', 'occurrences' => 'integer'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
