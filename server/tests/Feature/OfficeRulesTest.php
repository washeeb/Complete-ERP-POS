<?php

use App\Security\ScopeType;
use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The new back office's own page rules (classic removal part 3, owner 2026-12-02): each App\Office\Rules class answers
 * exactly as the classic page it came from did (who may open it, add, change, delete or view a record, whether it is in
 * the menu, its count, and which records it lists), for the owner and many roles. The classic answers were frozen in
 * tests/fixtures/office-rules.json when the classic pages went (part 4). After a deliberate rule change, run this file
 * with OFFICE_RULES_FREEZE=1 and read the file's difference before committing it.
 */
function rulesAnswer(callable $ask): string
{
    try {
        // Each question in its own savepoint: in PostgreSQL one failed query refuses every later one in the transaction,
        // which once froze 43 answers as errors (2026-12-18).
        $v = DB::transaction(fn () => $ask());
        $text = $v instanceof Builder ? $v->toRawSql().' | with: '.implode(',', array_keys($v->getEagerLoads())) : var_export($v, true);
        $sql = $v instanceof Builder;
    } catch (Throwable $e) {
        return 'error: '.$e::class;
    }

    // ids and times differ from run to run
    $text = preg_replace(['/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '/\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(\.\d+)?/', '/\d{4}-\d{2}-\d{2}/'],
        ['<id>', '<time>', '<date>'], $text);

    return $sql ? 'query '.substr(sha1($text), 0, 16) : $text; // the full query would make the frozen file huge
}

/** @param array<class-string, string> $classes */
function rulesAnswers(array $classes): array
{
    $out = [];
    foreach ($classes as $rules => $kind) {
        $asks = match ($kind) {
            'resource' => ['canAccess', 'canViewAny', 'canCreate', 'shouldRegisterNavigation', 'getNavigationBadge', 'getEloquentQuery'],
            'page' => ['canAccess', 'shouldRegisterNavigation', 'getNavigationBadge'],
            default => ['canView'],
        };
        foreach ($asks as $m) {
            if (method_exists($rules, $m)) {
                $out[class_basename($rules)."::$m"] = rulesAnswer(fn () => $rules::$m());
            }
        }
        if ($kind === 'resource' && ($record = DB::transaction(fn () => ($model = $rules::getEloquentQuery()->getModel())::query()->oldest($model->getKeyName())->first()))) {
            foreach (['canEdit', 'canDelete', 'canView'] as $m) {
                if (method_exists($rules, $m)) {
                    $out[class_basename($rules)."::$m(record)"] = rulesAnswer(fn () => $rules::$m($record));
                }
            }
        }
    }

    return $out;
}

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
});

it('answers every page rule as the classic page did', function (string $role, int $level, ?string $scope) {
    $key = $role.'|'.$level;
    if ($role === 'owner, before setup') {
        $this->tenant->forceFill(['setup_completed_at' => null])->save();
        $role = 'owner';
    }
    $user = $role === 'owner' ? $this->owner
        : staff($this->owner, 'u'.$level.$role, $level, $role, $scope === 'branch' ? ScopeType::Branch : null, $scope === 'branch' ? $this->branches['HQ']->id : null);
    $this->actingAs(withMfa($user->fresh()), 'web');
    app()->forgetInstance(RequestMemo::class);

    $file = base_path('tests/fixtures/office-rules.json');
    $frozen = json_decode(file_get_contents($file), true);
    $answers = rulesAnswers($frozen['classes']);
    // A rule that fails is a fault to fix, never an answer to freeze.
    expect(array_keys(array_filter($answers, fn ($x) => str_starts_with($x, 'error: '))))->toBe([]);
    if (getenv('OFFICE_RULES_FREEZE')) { // one line per question, each person's answer on it
        foreach ($frozen['answers'] as $q => $who) {
            unset($frozen['answers'][$q][$key]);
        }
        foreach ($answers as $q => $a) {
            $frozen['answers'][$q][$key] = $a;
        }
        $json = json_encode(array_map(fn ($v) => $v ?: new stdClass, $frozen), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        file_put_contents($file, preg_replace_callback('/\{\n(?:\s+"[^"\n]*": "[^"\n]*",?\n)+\s+\}/', fn ($m) => json_encode(json_decode($m[0]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $json)."\n");
    }
    $was = array_filter(array_map(fn ($who) => $who[$key] ?? null, $frozen['answers']), fn ($a) => $a !== null);
    expect($was)->not->toBeEmpty();
    $differences = array_keys(array_diff_assoc($answers, $was) + array_diff_assoc($was, $answers));
    expect($differences)->toBe([]);
})->with([
    'owner' => ['owner', 9, null],
    'owner before setup' => ['owner, before setup', 9, null],
    'teller' => ['teller', 2, 'branch'],
    'storekeeper' => ['storekeeper', 2, 'branch'],
    'branch manager' => ['branch_manager', 4, 'branch'],
    'accountant' => ['accountant', 4, null],
    'it admin' => ['it_admin', 4, null],
    'pharmacist' => ['pharmacist', 4, 'branch'],
    'hr manager' => ['hr_manager', 4, null],
    'customer service' => ['customer_service', 2, 'branch'],
    'technician' => ['technician', 2, 'branch'],
    'general manager' => ['general_manager', 5, null],
    'purchasing officer' => ['purchasing_officer', 2, 'branch'],
    'auditor' => ['auditor', 1, null],
]);
