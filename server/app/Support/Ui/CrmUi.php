<?php

namespace App\Support\Ui;

use App\Domain\Crm\Crm;
use App\Models\Branch;
use App\Models\User;
use App\Security\Authorizer;
use App\Support\Erp;
use App\Support\IndustryContext;
use Illuminate\Database\Eloquent\Builder;

/** What the CRM pages share: who may see them (the add-on and the rights), and the branches and people shown. */
class CrmUi
{
    public static function canView(): bool
    {
        return Crm::enabled() && Erp::canAnywhere('crm.view');
    }

    public static function canManage(): bool
    {
        return Crm::enabled() && Erp::canAnywhere('crm.manage');
    }

    /** Only records of the branches the person sees CRM records for. */
    public static function scope(Builder $q, string $column = 'branch_id'): Builder
    {
        $b = Erp::branchIds('crm.view');

        return $b === null ? $q : $q->whereIn($column, $b);
    }

    /** @return array<string, string> branches the person may put CRM records in */
    public static function branches(): array
    {
        $b = Erp::branchIds('crm.manage');

        return Branch::where('is_active', true)->when($b !== null, fn ($q) => $q->whereIn('id', $b))->orderBy('code')->pluck('name', 'id')->all();
    }

    /** @return array<string, string> people who work CRM records (all branches the person sees) */
    public static function people(): array
    {
        $authz = app(Authorizer::class);

        return IndustryContext::userScope(User::where('is_active', true))->orderBy('name')->get()->filter(fn (User $u) => $authz->allowsAnywhere($u, 'crm.manage'))->pluck('name', 'id')->all();
    }
}
