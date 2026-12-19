<?php

namespace Modules\RetailWholesale\Domain;

use App\Domain\Messaging\Messenger;
use App\Domain\Messaging\Phone;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Security\Authorizer;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradePortalContact;

/**
 * Who may sign in to the trade portal for a customer: added and taken off by staff with trade.manage, never by the
 * customer. A phone number or e-mail address opens one customer's portal only; the same person buying for two
 * customers needs a second number or address.
 */
final class PortalPeople
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    /** Add a person (or change one), and optionally send them the portal's address. */
    public function save(Actor $actor, TradeAccount $account, ?TradePortalContact $contact, string $name, ?string $phone, ?string $email, bool $invite): TradePortalContact
    {
        $this->require($actor);
        if ($account->archived_at) {
            throw new DomainException('Restore the trade account first.');
        }
        $name = trim($name);
        $phone = trim((string) $phone) === '' ? null : trim((string) $phone);
        $email = trim((string) $email) === '' ? null : mb_strtolower(trim((string) $email));
        if ($name === '') {
            throw new DomainException('Enter the person\'s name.');
        }
        if (! $phone && ! $email) {
            throw new DomainException('Enter their phone number or e-mail address: the sign-in code goes there.');
        }
        if ($phone && ! Phone::looksValid($phone)) {
            throw new DomainException('That phone number does not look right, e.g. 024 123 4567.');
        }
        if ($email && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('That e-mail address does not look right.');
        }
        $phone = $phone ? mb_substr(Phone::international($phone), 0, 20) : null;
        $clash = TradePortalContact::whereNull('archived_at')->when($contact, fn ($q) => $q->whereKeyNot($contact->id))
            ->where(fn ($q) => $q->when($phone, fn ($x) => $x->orWhere('phone', $phone))->when($email, fn ($x) => $x->orWhereRaw('lower(email) = ?', [$email])))
            ->with('customer')->first();
        if ($clash) {
            throw new DomainException("That number or address already signs in for {$clash->customer?->name}. Each one opens one customer's portal.");
        }
        $contact ??= new TradePortalContact(['customer_id' => $account->customer_id]);
        if ($contact->customer_id !== $account->customer_id) {
            throw new AccessDenied;
        }
        $new = ! $contact->exists;
        $contact->forceFill(['tenant_id' => $actor->tenantId, 'name' => mb_substr($name, 0, 120), 'phone' => $phone, 'email' => $email ? mb_substr($email, 0, 160) : null]);
        if ($new) {
            $contact->added_by_name = mb_substr($actor->name, 0, 120);
        }
        $customer = Customer::findOrFail($account->customer_id);
        $saved = $this->recorder->save($actor, $contact, $new ? 'trade_portal_contact.created' : 'trade_portal_contact.updated', branchId: $customer->home_branch_id);
        if ($invite) {
            $this->invite($actor, $saved);
        }

        return $saved;
    }

    /** Send the person the portal's address (WhatsApp or SMS, and e-mail). */
    public function invite(Actor $actor, TradePortalContact $c): int
    {
        $this->require($actor);
        $tenant = Tenant::findOrFail($c->tenant_id);
        $sent = app(Messenger::class)->toCustomer($c->tenant_id, 'trade_portal_invite', $c->phone, $c->email,
            ['company' => $tenant->name, 'name' => $c->name, 'customer' => $c->customer?->name ?? '', 'link' => TradePortal::link($tenant)], 'Trade portal', $actor->name);
        if ($sent === []) {
            throw new DomainException('Nothing could be sent: switch on the "Trade portal invitation" message (Messaging → Templates), or give them the address yourself.');
        }

        return count($sent);
    }

    public function remove(Actor $actor, TradePortalContact $c): void
    {
        $this->require($actor);
        if ($c->archived_at) {
            return;
        }
        $c->forceFill(['archived_at' => now(), 'archived_by' => $actor->id, 'archive_reason' => 'Taken off the trade portal']);
        $this->recorder->save($actor, $c, 'trade_portal_contact.removed', 'Taken off the trade portal', Customer::find($c->customer_id)?->home_branch_id);
    }

    /** Where this customer's portal orders are supplied from (null: their home branch's, else head office's). */
    public function warehouse(Actor $actor, TradeAccount $account, ?string $warehouseId): TradeAccount
    {
        $this->require($actor);
        if ($warehouseId && ! Warehouse::whereKey($warehouseId)->whereNull('archived_at')->exists()) {
            throw new DomainException('Choose a warehouse from the list.');
        }
        $account->portal_warehouse_id = $warehouseId ?: null;

        return $account->isDirty() ? $this->recorder->save($actor, $account, 'trade_account.updated', branchId: Customer::find($account->customer_id)?->home_branch_id) : $account;
    }

    private function require(Actor $actor): void
    {
        if (! TradePortal::licensed() || ! $actor->user || ! $this->authz->allowsAnywhere($actor->user, 'trade.manage')) {
            throw new AccessDenied;
        }
    }
}
