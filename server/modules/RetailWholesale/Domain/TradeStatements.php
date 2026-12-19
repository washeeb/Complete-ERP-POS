<?php

namespace Modules\RetailWholesale\Domain;

use App\Domain\Customers\CustomerLedger;
use App\Domain\Customers\StatementSender;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\User;
use App\Security\Authorizer;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\RetailWholesale\Models\TradeAccount;
use Throwable;

/**
 * Statements for trade customers: sent by staff to one customer or all of them, and each month by themselves (setting
 * wholesale.monthly_statements) to every trade customer with a balance, once per month.
 */
final class TradeStatements
{
    public const PERIODS = ['last' => 'Last month', 'this' => 'This month so far'];

    public function __construct(private readonly StatementSender $sender, private readonly CustomerLedger $ledger, private readonly Recorder $recorder,
        private readonly Authorizer $authz, private readonly Settings $settings) {}

    public static function mayUse(?User $user, Authorizer $authz): bool
    {
        return $user && $authz->allowsAnywhere($user, 'receivables.view')
            && ($authz->allowsAnywhere($user, 'trade.manage') || $authz->allowsAnywhere($user, 'receivables.collect'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function period(string $which, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();

        return $which === 'this' ? [$today->startOfMonth(), $today] : [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()];
    }

    public function sendOne(Actor $actor, TradeAccount $account, string $which, bool $later = false): int
    {
        if ($actor->source !== 'system' && ! self::mayUse($actor->user, $this->authz)) {
            throw new AccessDenied;
        }
        if ($account->archived_at) {
            throw new DomainException('That trade account is archived.');
        }
        [$from, $to] = self::period($which);
        $sent = $this->sender->send($actor, $account->customer, $from, $to, $later);
        $this->recorder->transaction(function () use ($actor, $account, $from, $sent) {
            $account->forceFill(['statement_sent_for' => $from->toDateString(), 'statement_sent_at' => now()]);
            $this->recorder->save($actor, $account, 'trade_account.statement_sent', 'Statement for '.$from->format('F Y').' by '.implode(', ', array_map(fn ($m) => $m->channel, $sent)),
                $account->customer->home_branch_id);
        });

        return count($sent);
    }

    /**
     * Everyone with a balance at the period's end (and, for the monthly run, not sent this month yet).
     *
     * @return array{sent: int, skipped: list<string>}
     */
    public function sendAll(Actor $actor, string $which, bool $onlyUnsent = false): array
    {
        if ($actor->source !== 'system' && ! self::mayUse($actor->user, $this->authz)) {
            throw new AccessDenied;
        }
        [$from, $to] = self::period($which);
        $sent = 0;
        $skipped = [];
        $accounts = TradeAccount::whereNull('archived_at')->whereHas('customer', fn ($q) => $q->where('is_active', true))
            ->when($onlyUnsent, fn ($q) => $q->where(fn ($w) => $w->whereNull('statement_sent_for')->orWhere('statement_sent_for', '<>', $from->toDateString())))
            ->with('customer')->get();
        foreach ($accounts as $account) {
            if ($this->ledger->statement($account->customer_id, $from, $to)['closing'] === 0) {
                continue;
            }
            try {
                DB::transaction(fn () => $this->sendOne($actor, $account, $which, later: true)); // a savepoint: one failure leaves the others
                $sent++;
            } catch (DomainException) {
                $skipped[] = $account->customer->name; // no phone or e-mail
            } catch (Throwable $e) {
                report($e);
                $skipped[] = $account->customer->name;
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /** Each morning: in the first ten days of a month, last month's statements that have not gone yet. */
    public function monthly(string $tenantId, ?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        if ($today->day > 10 || ! $this->settings->get('wholesale.monthly_statements', $tenantId)) {
            return 0;
        }

        return $this->sendAll(Actor::system($tenantId, 'Monthly statements'), 'last', onlyUnsent: true)['sent'];
    }
}
