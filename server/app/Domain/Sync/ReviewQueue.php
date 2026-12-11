<?php

namespace App\Domain\Sync;

use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ReviewItem;
use App\Models\Warehouse;
use App\Security\Authorizer;
use App\Support\Words;

/** The human conflict queue (spec §4.2): anything sync cannot or must not decide by itself. */
final class ReviewQueue
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    /**
     * Open an item for a person to decide. With a group, the same situation still open (one product below zero in one
     * warehouse, again and again) is brought up to date instead: one item, how many times it happened, the latest
     * wording, and each occasion in its details.
     */
    public function add(Actor $actor, string $type, string $subjectType, ?string $subjectId, string $summary, array $details = [], ?string $branchId = null, ?string $group = null): ReviewItem
    {
        $open = $group ? ReviewItem::where('type', $type)->where('group_key', $group)->where('status', 'open')->lockForUpdate()->first() : null;
        if ($open) {
            $seen = array_slice([...((array) ($open->details['occasions'] ?? [])), $details], -20);
            $open->forceFill(['summary' => Words::fit($summary), 'occurrences' => $open->occurrences + 1, 'last_seen_at' => now(),
                'details' => [...$details, 'occasions' => $seen]]);

            return $this->recorder->save($actor, $open, 'review.repeated', null, $branchId);
        }
        $item = new ReviewItem([
            'tenant_id' => $actor->tenantId, 'branch_id' => $branchId, 'type' => $type, 'subject_type' => $subjectType,
            'subject_id' => $subjectId, 'summary' => Words::fit($summary), 'details' => $group ? [...$details, 'occasions' => [$details]] : $details,
            'status' => 'open', 'group_key' => $group, 'occurrences' => 1, 'last_seen_at' => now(),
        ]);

        return $this->recorder->save($actor, $item, 'review.opened', null, $branchId);
    }

    /**
     * A product below zero in a warehouse: name it, the quantity in its unit and what took it there; one open item per
     * product and warehouse, however many sales or syncs take it further down.
     *
     * @param  array<string, mixed>  $details  what took it there (sale_id, receipt_no, origin_node…)
     */
    public function negativeStock(Actor $actor, Product $product, Warehouse $warehouse, string $onHand, string $after, array $details = [], ?string $branchId = null): ReviewItem
    {
        $unit = $product->baseUom?->code;

        return $this->add($actor, 'negative_stock', 'product', $product->id,
            "{$product->name} ({$product->sku}) is at ".Words::qty($onHand, $unit)." in {$warehouse->code} after {$after}: count it and put the stock right",
            $details + ['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'on_hand' => $onHand, 'unit' => $unit, 'after' => $after],
            $branchId ?? $warehouse->branch_id, "negative_stock:{$warehouse->id}:{$product->id}");
    }

    /** The system itself fixed the cause (e.g. a failed sync event applied on retry). */
    public function closeBySystem(string $subjectType, string $subjectId, string $resolution): void
    {
        foreach (ReviewItem::withoutGlobalScopes()->where('subject_type', $subjectType)->where('subject_id', $subjectId)->where('status', 'open')->get() as $item) {
            $item->forceFill(['status' => 'resolved', 'resolved_by_name' => 'System', 'resolved_at' => now(), 'resolution' => $resolution]);
            $this->recorder->save(Actor::system($item->tenant_id, 'Sync', 'sync'), $item, 'review.resolved', $resolution, $item->branch_id);
        }
    }

    public function resolve(Actor $actor, ReviewItem $item, string $resolution): ReviewItem
    {
        $branch = $item->branch_id ? Branch::find($item->branch_id) : null;
        if (! $actor->user || ! $this->authz->allows($actor->user, 'sync.review', $branch)) {
            throw new AccessDenied;
        }
        if ($item->status !== 'open') {
            throw new DomainException('This item is already resolved.');
        }
        if (trim($resolution) === '') {
            throw new DomainException('Say what was checked or done.');
        }
        $item->forceFill(['status' => 'resolved', 'resolved_by' => $actor->id, 'resolved_by_name' => $actor->name,
            'resolved_at' => now(), 'resolution' => mb_substr($resolution, 0, 255)]);

        return $this->recorder->save($actor, $item, 'review.resolved', $resolution, $item->branch_id);
    }
}
