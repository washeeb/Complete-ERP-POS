<?php

namespace Modules\RetailWholesale\Domain;

use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\User;
use App\Security\Authorizer;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradeDeal;
use Modules\RetailWholesale\Models\TradeTier;

/** Trade tiers, accounts and mixed deals. A change counts for quotations saved from then on; saved ones keep their prices. */
final class TradeService
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    /** @param array{name?: string, price_list_id?: ?string, discount_bp?: int, min_order_minor?: ?int} $d */
    public function saveTier(Actor $actor, TradeTier $tier, array $d): TradeTier
    {
        $this->require($actor);
        $tier->fill(array_intersect_key($d, array_flip(['name', 'price_list_id', 'discount_bp', 'min_order_minor'])));
        $tier->name = trim((string) $tier->name);
        $tier->discount_bp ??= 0;
        if ($tier->name === '') {
            throw new DomainException('Name the tier, such as Gold or Distributor.');
        }
        if (TradeTier::whereRaw('lower(name) = ?', [mb_strtolower($tier->name)])->when($tier->exists, fn ($q) => $q->whereKeyNot($tier->id))->exists()) {
            throw new DomainException("There is already a tier named {$tier->name}.");
        }
        if ($tier->discount_bp < 0 || $tier->discount_bp >= 10000) {
            throw new DomainException('A discount is between 0 and 99.99 percent.');
        }
        $this->minimum($tier->min_order_minor);
        if ($tier->price_list_id && $tier->isDirty('price_list_id') && ! PriceList::whereKey($tier->price_list_id)->whereNull('archived_at')->exists()) {
            throw new DomainException('Choose a price list from the list.');
        }

        return $this->save($actor, $tier, 'trade_tier');
    }

    /** @param array{tier_id?: ?string, rep_id?: ?string, min_order_minor?: ?int, order_note?: ?string} $d */
    public function saveAccount(Actor $actor, Customer $customer, array $d): TradeAccount
    {
        $this->require($actor);
        if (! $customer->is_active) {
            throw new DomainException("{$customer->name} is inactive.");
        }
        $account = TradeAccount::where('customer_id', $customer->id)->first() ?? new TradeAccount(['customer_id' => $customer->id]);
        if ($account->archived_at) {
            throw new DomainException("{$customer->name} had a trade account before. Restore it instead.");
        }
        $account->fill(array_intersect_key($d, array_flip(['tier_id', 'rep_id', 'min_order_minor', 'order_note', 'backorders'])));
        if ($account->tier_id && $account->isDirty('tier_id') && ! TradeTier::whereKey($account->tier_id)->whereNull('archived_at')->exists()) {
            throw new DomainException('Choose a tier from the list.');
        }
        if ($account->rep_id && $account->isDirty('rep_id') && ! User::whereKey($account->rep_id)->where('is_active', true)->exists()) {
            throw new DomainException('Choose a rep from the list.');
        }
        $this->minimum($account->min_order_minor);

        return $this->save($actor, $account, 'trade_account', $customer->home_branch_id);
    }

    /**
     * @param array{name?: string, count_in?: string, steps?: list<array{from: int, bp: int}>, product_ids?: list<string>,
     *   category_ids?: list<string>, tier_ids?: list<string>, starts_on?: ?string, ends_on?: ?string} $d
     */
    public function saveDeal(Actor $actor, TradeDeal $deal, array $d): TradeDeal
    {
        $this->require($actor);
        $deal->fill(array_intersect_key($d, array_flip(['name', 'count_in', 'steps', 'product_ids', 'category_ids', 'tier_ids', 'starts_on', 'ends_on'])));
        $deal->name = trim((string) $deal->name);
        $deal->count_in ??= 'pack';
        foreach (['product_ids', 'category_ids', 'tier_ids'] as $f) {
            $deal->{$f} = array_values(array_unique(array_filter($deal->{$f} ?? [])));
        }
        if ($deal->name === '') {
            throw new DomainException('Name the deal. The customer sees the name on the quotation.');
        }
        if (! isset(TradeDeal::COUNT_IN[$deal->count_in])) {
            throw new DomainException('Choose what is counted.');
        }
        $steps = array_map(fn ($s) => ['from' => (int) $s['from'], 'bp' => (int) $s['bp']], $deal->steps ?? []);
        usort($steps, fn ($a, $b) => $a['from'] <=> $b['from']);
        $last = null;
        foreach ($steps as $s) {
            if ($s['from'] < 1 || $s['bp'] < 1 || $s['bp'] >= 10000) {
                throw new DomainException('Each step needs a number of at least 1 and a discount between 0.01 and 99.99 percent.');
            }
            if ($last && ($s['from'] === $last['from'] || $s['bp'] <= $last['bp'])) {
                throw new DomainException('Each step must ask for more and give more than the one before it.');
            }
            $last = $s;
        }
        if (! $last) {
            throw new DomainException('Add at least one step, such as 10 cartons for 5 percent off.');
        }
        $deal->steps = $steps;
        if ($deal->starts_on && $deal->ends_on && $deal->ends_on->lt($deal->starts_on)) {
            throw new DomainException('The deal ends before it starts.');
        }

        return $this->save($actor, $deal, 'trade_deal');
    }

    private function save(Actor $actor, TradeTier|TradeAccount|TradeDeal $record, string $name, ?string $branchId = null): TradeTier|TradeAccount|TradeDeal
    {
        $new = ! $record->exists;
        if ($new) {
            $record->tenant_id = $actor->tenantId;
        }

        return $this->recorder->save($actor, $record, $name.($new ? '.created' : '.updated'), branchId: $branchId);
    }

    private function minimum(?int $minor): void
    {
        if ($minor !== null && $minor < 0) {
            throw new DomainException('A minimum order cannot be negative.');
        }
    }

    private function require(Actor $actor): void
    {
        if (! $actor->user || ! $this->authz->allowsAnywhere($actor->user, 'trade.manage')) {
            throw new AccessDenied;
        }
    }
}
