<?php

namespace App\Domain\Hr;

use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Employee;
use App\Models\PayrollBonus;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Security\Authorizer;
use App\Support\Money;
use App\Support\Qty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bonuses and 13th month pay (owner 2026-12-24), paid with a month's payroll until it is approved. GRA taxes a year's
 * bonuses at 5 % up to 15 % of the annual basic salary; the rest is income like any other (PayrollCalculator).
 */
final class Bonuses
{
    public const BASES = ['amount' => 'The same amount for each', 'percent' => '% of a month\'s basic salary'];

    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    /**
     * Give a bonus to these people. Someone who already has one of that name in that month is left as they are.
     *
     * @param  Collection<int, Employee>  $people
     * @param  int  $value  minor units, or basis points of a month's basic (10000 = a full month)
     * @param  bool  $share  people who joined this year get the share of the months they worked, up to that month
     * @return array{given: int, had: int, none: int}
     */
    public function give(Actor $actor, Collection $people, string $name, int $year, int $month, string $basis, int $value, bool $share): array
    {
        $this->require($actor);
        $name = mb_substr(trim($name), 0, 60);
        if ($name === '' || $value <= 0 || ! isset(self::BASES[$basis])) {
            throw new DomainException('Enter the name and how much it is.');
        }
        if ($people->isEmpty()) {
            throw new DomainException('Nobody matches. Choose who gets it.');
        }
        $start = Carbon::create($year, $month, 1);
        $end = $start->copy()->endOfMonth();
        $places = Money::exponent(Tenant::find($actor->tenantId)->currency_code);
        $money = fn (int $minor) => number_format($minor / 10 ** $places, $places);

        return $this->recorder->transaction(function () use ($actor, $people, $name, $year, $month, $basis, $value, $share, $start, $end, $money) {
            $this->open($year, $month);
            $has = PayrollBonus::where('year', $year)->where('month', $month)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->pluck('employee_id')->flip();
            $salaries = Salaries::on($people->pluck('id'), $end);
            $n = ['given' => 0, 'had' => 0, 'none' => 0];
            foreach ($people as $e) {
                if ($has->has($e->id)) {
                    $n['had']++;

                    continue;
                }
                $basic = $salaries->get($e->id, 0);
                $worked = min($month, max(0, $e->hire_date->year < $year ? $month : ($e->hire_date->year > $year ? 0 : $month - $e->hire_date->month + 1)));
                $amount = $basis === 'percent' ? Qty::divRound($basic * $value, 10000) : $value;
                $amount = $share ? Qty::divRound($amount * $worked, $month) : $amount;
                if ($amount <= 0 || $e->hire_date->gt($end) || ($e->termination_date && $e->termination_date->lt($start))) {
                    $n['none']++; // no basic salary, or not employed that month

                    continue;
                }
                $how = $basis === 'percent' ? ($value / 100).'% of '.$money($basic) : null;
                if ($share && $worked < $month) {
                    $how = ($how ?? $money($value)).", {$worked} of {$month} months";
                }
                $b = (new PayrollBonus)->forceFill(['tenant_id' => $actor->tenantId, 'employee_id' => $e->id, 'name' => $name, 'year' => $year, 'month' => $month,
                    'amount_minor' => $amount, 'how' => $how, 'created_by' => $actor->user->id, 'created_by_name' => $actor->name]);
                $this->recorder->save($actor, $b, 'payroll_bonus.added', "{$e->name}: {$name}", $e->branch_id);
                $n['given']++;
            }

            return $n;
        });
    }

    /** Another amount for one person; who changed it can no longer approve that payroll. */
    public function change(Actor $actor, PayrollBonus $b, int $amount): PayrollBonus
    {
        $this->require($actor);
        if ($amount <= 0) {
            throw new DomainException('Enter an amount above zero, or remove it.');
        }

        return $this->recorder->transaction(function () use ($actor, $b, $amount) {
            $this->open($b->year, $b->month);
            if ($b->amount_minor !== $amount) {
                $b->forceFill(['amount_minor' => $amount, 'how' => 'Changed by hand', 'created_by' => $actor->user->id, 'created_by_name' => $actor->name]);
            }

            return $this->recorder->save($actor, $b, 'payroll_bonus.changed', "{$b->employee->name}: {$b->name}", $b->employee->branch_id);
        });
    }

    /** @param  Collection<int, PayrollBonus>  $bonuses */
    public function remove(Actor $actor, Collection $bonuses): int
    {
        $this->require($actor);

        return $this->recorder->transaction(function () use ($actor, $bonuses) {
            $bonuses->unique(fn ($b) => "{$b->year}-{$b->month}")->each(fn ($b) => $this->open($b->year, $b->month));
            foreach ($bonuses as $b) {
                $this->recorder->audit->record($actor, 'payroll_bonus.removed', $b, ['amount_minor' => [$b->amount_minor, null]], "{$b->employee->name}: {$b->name}", $b->employee->branch_id);
                $this->recorder->outbox->publish($actor, $b, 'payroll_bonus.removed');
                $b->delete();
            }

            return $bonuses->count();
        });
    }

    /**
     * What each person was already taxed on at the bonus rate in the year's other approved payrolls.
     *
     * @return Collection<string, int>
     */
    public static function usedThisYear(int $year, ?string $exceptRun): Collection
    {
        return DB::table('payslips')->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')->where('payroll_runs.year', $year)->whereIn('payroll_runs.status', ['approved', 'paid'])
            ->when($exceptRun, fn ($q) => $q->where('payroll_runs.id', '!=', $exceptRun))->where('payslips.bonus_low_minor', '>', 0)
            ->groupBy('payslips.employee_id')->selectRaw('payslips.employee_id, SUM(payslips.bonus_low_minor) AS n')->pluck('n', 'employee_id')->map(fn ($n) => (int) $n);
    }

    /** A draft no longer matches the bonuses entered for its month, or the year's limit since taken by another payroll. */
    public static function changedSince(PayrollRun $run): bool
    {
        $now = PayrollBonus::where('year', $run->year)->where('month', $run->month)->groupBy('employee_id')->selectRaw('employee_id, SUM(amount_minor) AS n')->pluck('n', 'employee_id')
            ->map(fn ($n) => (int) $n)->sortKeys()->all();
        $slips = $run->payslips()->where('bonus_minor', '>', 0)->get(['employee_id', 'bonus_minor', 'bonus_low_minor', 'bonus_room_minor']);
        if ($now !== $slips->pluck('bonus_minor', 'employee_id')->sortKeys()->all()) {
            return true;
        }
        $used = $slips->isEmpty() ? collect() : self::usedThisYear($run->year, $run->id);

        return $slips->contains(fn ($p) => $p->bonus_low_minor !== min($p->bonus_minor, max(0, $p->bonus_room_minor - ($used[$p->employee_id] ?? 0))));
    }

    /** The payroll of that month still takes changes; its row is held so it cannot be approved meanwhile. */
    private function open(int $year, int $month): void
    {
        $run = PayrollRun::where('year', $year)->where('month', $month)->lockForUpdate()->first();
        if ($run && $run->status !== 'draft') {
            throw new DomainException("The payroll of {$run->period_start->format('F Y')} is already {$run->status}. Choose a later month.");
        }
    }

    private function require(Actor $actor): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'payroll.prepare')) {
            throw new AccessDenied;
        }
    }
}
