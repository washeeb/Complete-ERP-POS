<?php

namespace Modules\RetailWholesale\Domain;

use App\Models\CustomerOrder;
use App\Models\User;
use App\Modules\Hooks\TodoPart;
use App\Security\Authorizer;
use App\Support\OfficeUrl;
use Illuminate\Database\Eloquent\Builder;
use Modules\RetailWholesale\Models\TradeAccount;

/**
 * Trade portal orders on hold, on the To-do of the customer's rep; those of customers without a rep on the To-do of
 * whoever may release holds at that branch (owner decision 2026-12-19: "their rep, else the managers").
 */
final class PortalOrdersTodo implements TodoPart
{
    public function __construct(private readonly Authorizer $authz) {}

    public function group(User $user): ?array
    {
        if (! TradePortal::licensed()) {
            return null;
        }
        $mine = TradeAccount::where('rep_id', $user->id)->whereNull('archived_at')->pluck('customer_id')->all();
        $branches = $this->authz->allowsAnywhere($user, 'customers.credit.override') ? $this->authz->branchIds($user, 'customers.credit.override') : [];
        $noRep = TradeAccount::where(fn ($q) => $q->whereNull('rep_id')->orWhereIn('rep_id', User::where('is_active', false)->select('id')))->select('customer_id');
        $q = CustomerOrder::with('customer')->where('source', 'portal')->where('status', 'on_hold')
            ->where(function (Builder $w) use ($mine, $branches, $noRep) {
                $w->whereIn('customer_id', $mine ?: ['00000000-0000-0000-0000-000000000000']);
                if ($branches !== []) {
                    $w->orWhere(fn (Builder $x) => $x->whereIn('customer_id', $noRep)->when($branches !== null, fn ($y) => $y->whereIn('branch_id', $branches)));
                }
            });
        $count = (clone $q)->count();
        if ($count === 0) {
            return null;
        }

        return ['key' => 'trade_portal', 'label' => 'Portal orders on hold', 'hint' => 'Customers ordered online; release the order or call them.', 'count' => $count,
            'url' => (string) OfficeUrl::from('/admin/customer-orders'), 'inline' => false,
            'items' => $q->orderBy('confirmed_at')->limit(10)->get()->map(fn (CustomerOrder $o) => ['id' => $o->id, 'title' => (string) $o->number,
                'detail' => mb_substr(($o->customer?->name ?? '').' · '.(string) $o->hold_reason, 0, 160), 'who' => $o->created_by_name, 'where' => null,
                'amount' => (int) $o->total_minor, 'percent' => null, 'at' => $o->confirmed_at?->toIso8601String() ?? '', 'expires_at' => null, 'lines' => [],
                'url' => (string) OfficeUrl::from("/admin/customer-orders/{$o->id}")])->all()];
    }
}
