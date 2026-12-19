<?php

namespace Modules\RetailWholesale;

use App\Modules\Module as BaseModule;
use Illuminate\Console\Scheduling\Schedule;
use Modules\RetailWholesale\Console\RebatesCommand;
use Modules\RetailWholesale\Console\StatementsCommand;
use Modules\RetailWholesale\Domain\PortalOrdersTodo;
use Modules\RetailWholesale\Domain\RebateNotes;
use Modules\RetailWholesale\Domain\RetailWholesaleDemoLife;
use Modules\RetailWholesale\Domain\TierInUse;
use Modules\RetailWholesale\Domain\TradeAccountMerge;
use Modules\RetailWholesale\Domain\TradeTerms;
use Modules\RetailWholesale\Models\PickList;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradeDeal;
use Modules\RetailWholesale\Models\TradeRebateScheme;
use Modules\RetailWholesale\Models\TradeTier;
use Modules\RetailWholesale\Office\Rules\BackorderRules;
use Modules\RetailWholesale\Office\Rules\PickListRules;
use Modules\RetailWholesale\Office\Rules\RebateRules;
use Modules\RetailWholesale\Office\Rules\TradeAccountRules;
use Modules\RetailWholesale\Office\Rules\TradeTermsRules;

/** Retail & Wholesale: trade tiers and accounts, mixed-carton deals and minimum orders; pick lists, packing and back-orders; volume rebates; monthly statements; the trade portal (paid add-on trade_portal). */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Trade accounts', 'group' => 'Wholesale', 'sort' => 1, 'order' => 189, 'icon' => 'o-briefcase', 'path' => '/office/wholesale/accounts', 'admin' => '/admin/trade-accounts', 'class' => TradeAccountRules::class, 'badge' => false, 'create' => false, 'model' => 'trade account'],
            ['label' => 'Tiers & deals', 'group' => 'Wholesale', 'sort' => 2, 'order' => 190, 'icon' => 'o-tag', 'path' => '/office/wholesale/terms', 'admin' => '/admin/trade-terms', 'class' => TradeTermsRules::class, 'badge' => false, 'create' => false, 'model' => 'trade tier'],
            ['label' => 'Pick lists', 'group' => 'Wholesale', 'sort' => 3, 'order' => 191, 'icon' => 'o-clipboard-document-list', 'path' => '/office/wholesale/picking', 'admin' => '/admin/pick-lists', 'class' => PickListRules::class, 'badge' => true, 'create' => false, 'model' => 'pick list'],
            ['label' => 'Back-orders', 'group' => 'Wholesale', 'sort' => 4, 'order' => 192, 'icon' => 'o-clock', 'path' => '/office/wholesale/backorders', 'admin' => '/admin/back-orders', 'class' => BackorderRules::class, 'badge' => false, 'create' => false, 'model' => 'back-order'],
            ['label' => 'Rebates', 'group' => 'Wholesale', 'sort' => 5, 'order' => 193, 'icon' => 'o-receipt-percent', 'path' => '/office/wholesale/rebates', 'admin' => '/admin/rebates', 'class' => RebateRules::class, 'badge' => true, 'create' => false, 'model' => 'rebate'],
        ];
    }

    public function syncChildren(): array
    {
        return [PickList::class => ['lines', 'pick_list_lines']];
    }

    public function demoLives(): array
    {
        return [RetailWholesaleDemoLife::class];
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
            TradeDeal::class => ['deal', 'trade_deal', 'trade.manage', 'none', false],
            TradeRebateScheme::class => ['rebate scheme', 'trade_rebate_scheme', 'trade.manage', 'none', false]];
    }

    public function commands(): array
    {
        return [RebatesCommand::class, StatementsCommand::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('erp:rebates')->dailyAt('02:40')->withoutOverlapping(30); // periods that ended: ready for a manager each morning
        $schedule->command('erp:trade-statements')->dailyAt('07:10')->withoutOverlapping(60); // last month's statements, once each, in the first days of a month
    }

    public function statementParts(): array
    {
        return [RebateNotes::class];
    }

    public function todoParts(): array
    {
        return [PortalOrdersTodo::class];
    }
}
