<?php

namespace Modules\RetailWholesale;

use App\Modules\Module as BaseModule;
use Modules\RetailWholesale\Domain\TierInUse;
use Modules\RetailWholesale\Domain\TradeAccountMerge;
use Modules\RetailWholesale\Domain\TradeTerms;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradeDeal;
use Modules\RetailWholesale\Models\TradeTier;
use Modules\RetailWholesale\Office\Rules\TradeAccountRules;
use Modules\RetailWholesale\Office\Rules\TradeTermsRules;

/** Retail & Wholesale: trade tiers and accounts, mixed-carton deals and minimum orders. */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Trade accounts', 'group' => 'Wholesale', 'sort' => 1, 'order' => 189, 'icon' => 'o-briefcase', 'path' => '/office/wholesale/accounts', 'admin' => '/admin/trade-accounts', 'class' => TradeAccountRules::class, 'badge' => false, 'create' => false, 'model' => 'trade account'],
            ['label' => 'Tiers & deals', 'group' => 'Wholesale', 'sort' => 2, 'order' => 190, 'icon' => 'o-tag', 'path' => '/office/wholesale/terms', 'admin' => '/admin/trade-terms', 'class' => TradeTermsRules::class, 'badge' => false, 'create' => false, 'model' => 'trade tier'],
        ];
    }

    public function orderTerms(): ?string
    {
        return TradeTerms::class;
    }

    public function mergeSteps(): array
    {
        return ['customer' => [TradeAccountMerge::class]];
    }

    public function archiveTypes(): array
    {
        return [TradeTier::class => ['tier', 'trade_tier', 'trade.manage', 'none', false, TierInUse::class],
            TradeAccount::class => ['trade account', 'trade_account', 'trade.manage', 'none', false],
            TradeDeal::class => ['deal', 'trade_deal', 'trade.manage', 'none', false]];
    }
}
