<?php

namespace App\Http\Controllers\Office;

use App\Domain\Hr\HrService;
use App\Domain\Office\CompanyScreen;
use App\Domain\Org\ArchiveService;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\Department;
use App\Models\PayrollProfile;
use App\Office\Rules\DepartmentRules;
use App\Office\Rules\PayrollProfileRules;
use App\Support\Erp;
use App\Support\Exports\Exporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The last two HR pages in the new back office (part 38): Departments (reached from Employees: new, rename, archive,
 * restore) and the Tax and SSNIT rules payroll uses (reached from Payroll: read, Check and confirm, export) — through the
 * HrService the current pages use.
 */
class HrSetupController extends Controller
{
    use ActsOnAccess;

    // -------------------------------------------------------------------------------------------- Departments

    public function departments(Request $request): JsonResponse
    {
        $this->allowed(DepartmentRules::canViewAny());
        $q = DepartmentRules::getEloquentQuery();
        match ((string) $request->query('show', '')) {
            'archived' => $q->whereNotNull('archived_at'), 'both' => null, default => $q->whereNull('archived_at')
        };
        $archive = new CompanyScreen($request->user());

        return response()->json(['can_create' => DepartmentRules::canCreate(),
            'rows' => $q->orderBy('code')->get()->map(fn (Department $d) => ['id' => $d->id, 'code' => $d->code, 'name' => $d->name,
                'can_edit' => DepartmentRules::canEdit($d) && ! $d->archived_at] + $archive->archiveOf($d))->all()]);
    }

    public function departmentSave(Request $request, HrService $svc, ?string $id = null): JsonResponse
    {
        $this->allowed(DepartmentRules::canCreate());
        $name = $request->validate(['name' => ['required', 'string', 'max:255']], ['name.*' => 'Name the department.'])['name'];
        $d = $id ? DepartmentRules::getEloquentQuery()->findOrFail($id) : new Department;

        return $this->act(fn (Actor $actor) => ['id' => $svc->saveDepartment($actor, $d, '', $name)->id, 'message' => 'Saved.']);
    }

    public function departmentArchive(Request $request, string $id, ArchiveService $svc): JsonResponse
    {
        $this->allowed(DepartmentRules::canViewAny());
        $d = DepartmentRules::getEloquentQuery()->findOrFail($id);
        $v = $request->validate(['restore' => ['boolean'], 'reason' => ['required_unless:restore,true', 'nullable', 'string', 'min:3', 'max:255']], ['reason.*' => 'Say why (at least 3 letters).']);
        $this->allowed($svc->allowed($request->user(), $d));

        return $this->act(function (Actor $actor) use ($svc, $d, $v) {
            ($v['restore'] ?? false) ? $svc->restore($actor, $d) : $svc->archive($actor, $d, $v['reason']);

            return ['message' => ($v['restore'] ?? false) ? 'Restored.' : 'Archived.'];
        });
    }

    // -------------------------------------------------------------------------------------------- Tax and SSNIT rules

    /** The set asked for, or the one in force this month. */
    private static function profile(Request $request): ?PayrollProfile
    {
        $id = $request->validate(['id' => ['nullable', 'uuid']])['id'] ?? null;

        return $id ? PayrollProfile::findOrFail($id) : PayrollProfile::inForce() ?? PayrollProfile::orderBy('effective_from')->first();
    }

    private static function pct(int $bp): string
    {
        $v = number_format($bp / 100, 2, '.', '');

        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }

    /** The PAYE bands as the current page lists them: "First GHS 490.00", "Next GHS 110.00"… "Above GHS 50,000.00". */
    private static function bands(array $r): array
    {
        $from = 0;
        $out = [];
        foreach ($r['paye_bands'] as $i => [$w, $bp]) {
            $out[] = ['band' => $w === null ? 'Above GHS '.number_format($from / 100, 2) : ($i === 0 ? 'First' : 'Next').' GHS '.number_format($w / 100, 2),
                'rate' => self::pct((int) $bp).' %'];
            $from += (int) $w;
        }

        return $out;
    }

    private static function note(array $r): string
    {
        $p = fn ($bp) => self::pct((int) $bp);

        return "SSNIT: employee {$p($r['ssnit']['employee_bp'])} %, employer {$p($r['ssnit']['employer_bp'])} % of basic — Tier 1 {$p($r['ssnit']['tier1_bp'])} %, Tier 2 {$p($r['ssnit']['tier2_bp'])} %. "
            .(($max = (int) ($r['ssnit']['max_basic_minor'] ?? 0)) ? 'Contributions stop at a basic of GHS '.number_format($max / 100, 2).' a month. ' : '')
            ."Tier 3 relieved up to {$p($r['tier3_relief_bp'] ?? 0)} % of basic. Junior staff overtime: {$p($r['overtime_junior']['low_bp'])} % up to {$p($r['overtime_junior']['threshold_bp'])} % of basic, "
            ."{$p($r['overtime_junior']['high_bp'])} % above. Standard day ".($r['standard_day_hours'] ?? 8).' hours (time beyond it is overtime).';
    }

    public function rules(Request $request): JsonResponse
    {
        $this->allowed(PayrollProfileRules::canAccess());
        $p = self::profile($request);
        if (! $p) {
            return response()->json(['profile' => null, 'can_verify' => false, 'sets' => []]);
        }
        $r = $p->rules;
        $sets = PayrollProfile::orderByDesc('effective_from')->get();
        $now = PayrollProfile::inForce()?->id;
        $used = $p->usedBy();

        return response()->json(['can_verify' => Erp::canAnywhere('payroll.approve'),
            'sets' => $sets->map(fn ($x) => ['id' => $x->id, 'from' => $x->effective_from->format('F Y'), 'current' => $x->id === $now, 'checked' => $x->verified_at !== null])->all(),
            'profile' => ['id' => $p->id, 'name' => $p->name, 'from' => $p->effective_from->format('Y-m'), 'current' => $p->id === $now,
                'used' => $used?->period_start->format('F Y'), 'own' => str_starts_with($p->code, 'OWN-'),
                'verified' => $p->verified_at ? 'Checked by '.$p->verified_by_name.' on '.$p->verified_at->format('j M Y') : null,
                'bands' => self::bands($r), 'note' => self::note($r),
                'values' => ['bands' => array_map(fn ($b) => ['width' => $b[0] === null ? '' : number_format($b[0] / 100, 2, '.', ''), 'rate' => self::pct((int) $b[1])], $r['paye_bands']),
                    'employee' => self::pct($r['ssnit']['employee_bp']), 'employer' => self::pct($r['ssnit']['employer_bp']), 'tier1' => self::pct($r['ssnit']['tier1_bp']),
                    'max_basic' => ($r['ssnit']['max_basic_minor'] ?? 0) ? number_format($r['ssnit']['max_basic_minor'] / 100, 2, '.', '') : '',
                    'tier3_relief' => self::pct($r['tier3_relief_bp'] ?? 0), 'ot_threshold' => self::pct($r['overtime_junior']['threshold_bp']),
                    'ot_low' => self::pct($r['overtime_junior']['low_bp']), 'ot_high' => self::pct($r['overtime_junior']['high_bp']), 'hours' => (string) ($r['standard_day_hours'] ?? 8)]]]);
    }

    /** Check and confirm: the accountant's figures replace the rules (unless a payroll used them), and they are recorded as the person who checked them. */
    public function verify(Request $request, HrService $svc): JsonResponse
    {
        $this->allowed(PayrollProfileRules::canAccess() && Erp::canAnywhere('payroll.approve'));
        $p = self::profile($request) ?? abort(404);
        [$rules, $from] = self::figures($request, $p->rules, false);

        return $this->act(fn (Actor $actor) => ['message' => $svc->verifyProfile($actor, $p, $rules, str_starts_with($p->code, 'OWN-') ? $from : null) ? 'Rules confirmed.' : '']);
    }

    /** New rules: another set of figures from the month it starts, copied from the set on screen and changed. */
    public function addRules(Request $request, HrService $svc): JsonResponse
    {
        $this->allowed(PayrollProfileRules::canAccess() && Erp::canAnywhere('payroll.approve'));
        $p = self::profile($request) ?? abort(404);
        [$rules, $from] = self::figures($request, $p->rules, true);

        return $this->act(function (Actor $actor) use ($svc, $from, $rules) {
            $new = $svc->addProfile($actor, $from, $rules);

            return ['id' => $new->id, 'message' => "Saved. Payroll uses these rules from {$new->effective_from->format('F Y')}; earlier months keep theirs."];
        });
    }

    /** @return array{0: array<string, mixed>, 1: ?string}  the rules, and the first day of the month they start */
    private static function figures(Request $request, array $rules, bool $new): array
    {
        $n = ['required', 'numeric', 'min:0', 'max:100'];
        $d = $request->validate(['bands' => ['required', 'array', 'min:1'], 'bands.*.width' => ['nullable', 'numeric', 'min:0.01'], 'bands.*.rate' => $n,
            'employee' => $n, 'employer' => $n, 'tier1' => $n, 'tier3_relief' => $n, 'ot_threshold' => ['required', 'numeric', 'min:0'], 'ot_low' => $n, 'ot_high' => $n,
            'max_basic' => ['nullable', 'numeric', 'min:0', 'max:1000000000'], 'from' => [$new ? 'required' : 'nullable', 'date_format:Y-m'],
            'hours' => ['required', 'integer', 'min:1', 'max:24']], ['bands.*' => 'Add the PAYE bands.', 'bands.*.rate.*' => 'Each band needs a rate from 0 to 100 %.',
                'from.*' => 'Choose the month these rules start.']);
        $bp = fn ($v) => (int) round((float) $v * 100);
        $rules['paye_bands'] = array_values(array_map(fn ($b) => [($b['width'] ?? '') === '' || $b['width'] === null ? null : (int) round((float) $b['width'] * 100), $bp($b['rate'])], $d['bands']));
        $rules['ssnit'] = ['employee_bp' => $bp($d['employee']), 'employer_bp' => $bp($d['employer']), 'tier1_bp' => $bp($d['tier1']),
            'tier2_bp' => $bp($d['employee']) + $bp($d['employer']) - $bp($d['tier1'])] + (($max = $bp($d['max_basic'] ?? 0)) ? ['max_basic_minor' => $max] : []);
        $rules['tier3_relief_bp'] = $bp($d['tier3_relief']);
        $rules['overtime_junior'] = ['threshold_bp' => $bp($d['ot_threshold']), 'low_bp' => $bp($d['ot_low']), 'high_bp' => $bp($d['ot_high'])];
        $rules['standard_day_hours'] = (int) $d['hours'];

        return [$rules, ($d['from'] ?? null) ? $d['from'].'-01' : null];
    }

    public function rulesExport(Request $request, Exporter $exporter): StreamedResponse|JsonResponse
    {
        $this->allowed(PayrollProfileRules::canAccess());
        $p = self::profile($request) ?? abort(404);
        $format = (string) $request->query('format', 'xlsx');
        abort_unless(in_array($format, ['xlsx', 'csv', 'pdf'], true), 422, 'Choose Excel, CSV or PDF.');
        $sheets = [['title' => $p->name, 'headings' => ['Monthly taxable income', 'Rate'], 'rows' => array_map(fn ($b) => [$b['band'], $b['rate']], self::bands($p->rules)),
            'note' => self::note($p->rules)]];
        $actor = Actor::user($request->user(), 'web');
        try {
            return match ($format) {
                'pdf' => $exporter->pdf($actor, 'Tax and SSNIT rules', $sheets, []),
                'xlsx' => $exporter->xlsx($actor, 'Tax and SSNIT rules', $sheets, []),
                default => $exporter->csv($actor, 'Tax and SSNIT rules', $sheets, []),
            };
        } catch (DomainException $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
        }
    }
}
