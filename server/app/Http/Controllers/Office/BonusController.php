<?php

namespace App\Http\Controllers\Office;

use App\Domain\Hr\Bonuses;
use App\Domain\Office\HrScreen;
use App\Domain\Office\PeopleFilter;
use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\Employee;
use App\Models\PayrollBonus;
use App\Support\Erp;
use App\Support\Ui\FinanceUi;
use App\Support\Words;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Payroll → Bonuses: bonuses and 13th month pay of one month's payroll (owner 2026-12-24). */
class BonusController extends Controller
{
    use ActsOnAccess;

    public function index(Request $request): JsonResponse
    {
        $this->allowed(HrScreen::canPayroll());
        $month = (string) $request->query('month', '');

        return response()->json((new HrScreen($request->user()))->bonuses(preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) ? $month : now()->format('Y-m')));
    }

    public function give(Request $request, Bonuses $svc): JsonResponse
    {
        $this->allowed(HrScreen::canPayroll() && Erp::canAnywhere('payroll.prepare'));
        $d = $request->validate(['name' => ['required', 'string', 'max:60'], 'month' => ['required', 'date_format:Y-m'], 'basis' => ['required', Rule::in(array_keys(Bonuses::BASES))],
            'value' => ['required', 'numeric', 'gt:0', 'max:1000000000'], 'share' => ['boolean'], 'who' => ['required', 'in:everyone,some,people'],
            'branch' => ['array'], 'department' => ['array'], 'type' => ['array'], 'people' => ['required_if:who,people', 'array'], 'people.*' => ['uuid']],
            ['name.*' => 'Enter the name (at most 60 letters).', 'month.*' => 'Choose the month.', 'value.*' => 'Enter how much it is (above zero).', 'people.*' => 'Choose who gets it.']);
        if ($d['who'] === 'some' && ! PeopleFilter::any($d)) {
            return response()->json(['message' => 'Choose a branch, a department or an employment type.'], 422);
        }
        if ($d['basis'] === 'percent' && $d['value'] > 1200) {
            return response()->json(['message' => 'At most 1200%: a year of basic salary.'], 422);
        }
        $q = Employee::where('status', 'active')->whereNull('archived_at')->orderBy('number');
        match ($d['who']) {
            'people' => $q->whereIn('id', $d['people']), 'some' => PeopleFilter::apply($q, $d), default => null
        };
        [$y, $m] = array_map('intval', explode('-', $d['month']));

        return $this->act(function (Actor $actor) use ($svc, $q, $d, $y, $m) {
            $n = $svc->give($actor, $q->get(), $d['name'], $y, $m, $d['basis'], $d['basis'] === 'percent' ? (int) round($d['value'] * 100) : FinanceUi::toMinor($d['value']), (bool) ($d['share'] ?? false));

            return ['message' => implode(' ', array_filter([$n['given'] ? 'Given to '.Words::count($n['given'], 'person', 'people').'.' : 'Nobody was given it.',
                $n['had'] ? Words::count($n['had'], 'person', 'people').' already had it.' : null, $n['none'] ? Words::count($n['none'], 'person', 'people').' left out: no basic salary, or not employed that month.' : null]))];
        });
    }

    public function change(Request $request, string $id, Bonuses $svc): JsonResponse
    {
        $this->allowed(HrScreen::canPayroll() && Erp::canAnywhere('payroll.prepare'));
        $d = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:1000000000']], ['amount.*' => 'Enter an amount above zero.']);
        $b = PayrollBonus::findOrFail($id);

        return $this->act(function (Actor $actor) use ($svc, $b, $d) {
            $svc->change($actor, $b, FinanceUi::toMinor($d['amount']));

            return ['message' => 'Saved.'];
        });
    }

    public function remove(Request $request, Bonuses $svc): JsonResponse
    {
        $this->allowed(HrScreen::canPayroll() && Erp::canAnywhere('payroll.prepare'));
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:5000'], 'ids.*' => ['uuid']])['ids'];

        return $this->act(fn (Actor $actor) => ['message' => 'Removed '.Words::count($svc->remove($actor, PayrollBonus::with('employee')->findMany($ids)), 'bonus', 'bonuses').'.']);
    }
}
