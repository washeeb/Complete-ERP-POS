<?php

namespace App\Modules\Hooks;

use App\Models\Branch;

/**
 * Home delivery for the built-in online shop (Module::shopDelivery()). Without a module that offers it, the shop is
 * "order online, collect at the branch". The fee is a line of the order, priced here and never by the browser.
 */
interface ShopDelivery
{
    /**
     * @return array{zones: list<array{id: string, name: string, places: string, fee_minor: int, free_over_minor: ?int}>,
     *   slots: list<array{value: string, label: string}>}|null null when the branch does not deliver
     */
    public function offer(Branch $branch): ?array;

    /**
     * The fee line and what the order must remember, for one choice. Refuses a zone or a time that is not offered by
     * throwing a DomainException. Call it inside the transaction that places the order: it holds the chosen time.
     *
     * @return array{line: array{product_uom_id: string, unit_price_minor: int}|null, details: array<string, string>}
     */
    public function choose(Branch $branch, string $zoneId, ?string $slot, int $goodsMinor): array;
}
