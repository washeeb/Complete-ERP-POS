<?php

namespace App\Modules\Hooks;

use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;

/**
 * Something a module must see before an online order is accepted (Module::onlineOrderChecks()), for example Pharmacy's
 * prescription for prescription-only medicines. When it asks, the customer attaches files at the shop's checkout and the
 * order waits as "pending" with its stock held: nobody can pack it or hand it over until accept(). Refusing is cancelling.
 */
interface OnlineOrderCheck
{
    /**
     * What the customer must attach for these items at this branch; null when nothing.
     *
     * @param  list<array{product: Product, qty_base: int}>  $items  qty in base units (thousandths)
     * @return array{label: string, hint: string, tag: string}|null
     */
    public function asks(Branch $branch, array $items): ?array;

    /**
     * The order is recorded and waits: keep what the customer sent (in the order's transaction).
     *
     * @param  list<array{bytes: string, mime: string, name: ?string}>  $files
     */
    public function hold(Actor $actor, SalesOrder $order, array $files): void;

    /**
     * What the order's page in the back office shows about it; null when the order did not need it.
     *
     * @return array{title: string, waiting: bool, can: bool, note: ?string, files: list<array{url: string, name: string, image: bool}>, warnings: list<string>,
     *   facts: list<array{label: string, value: string}>, fields: list<array{id: string, label: string, type: string, required: bool, value: string}>}|null
     */
    public function panel(User $user, SalesOrder $order): ?array;

    /** Someone who may do so has checked it. Refuses by throwing a DomainException. */
    public function accept(Actor $actor, SalesOrder $order, array $data): void;

    /** A file the customer sent, as a path on the private disk; null when there is none or this person may not see it. */
    public function file(User $user, SalesOrder $order, int $index): ?string;

    public function handedOver(Actor $actor, SalesOrder $order): void;

    public function cancelled(Actor $actor, SalesOrder $order): void;
}
