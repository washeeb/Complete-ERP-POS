<?php

use App\Office\Search;
use App\Security\ScopeType;
use App\Support\RequestMemo;
use Illuminate\Support\Facades\Artisan;

/**
 * The search box of the new back office has its own search (classic removal part 4): it finds what the classic back
 * office's search found, for the same people, with the same pages and details. Both were asked and agreed while the
 * classic pages existed; those answers are frozen in tests/fixtures/office-search.json. (Where the classic search failed
 * on a number too short for a phone number, 00 and 100%, it showed nothing; the new one finds the records.)
 * After a deliberate change, run this file with OFFICE_SEARCH_FREEZE=1 and read the file's difference before committing it.
 */
const SEARCHES = ['mi', 'milo', 'po', 'grn', 'hq', 'ama', 'cash', '00', 'ke', 'a b', '"head office"', '100%', 'zzz'];

/** One line per result; ids and times differ from run to run. */
function searchLines(array $results): array
{
    return array_map(fn ($r) => preg_replace(['/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '/Date: [^·]+/'], ['<id>', 'Date: <time>'],
        "{$r['group']} | {$r['title']} | {$r['url']} | {$r['details']}"), $results);
}

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    foreach (['erp:demo-catalog', 'erp:demo-purchasing', 'erp:demo-sales'] as $cmd) {
        expect(Artisan::call($cmd, ['--as' => $this->owner->email]))->toBe(0, Artisan::output());
    }
});

it('finds what the classic search found, for each person', function (string $role, int $level, ?string $scope) {
    $user = $role === 'owner' ? $this->owner
        : staff($this->owner, 'u'.$level.$role, $level, $role, $scope === 'branch' ? ScopeType::Branch : null, $scope === 'branch' ? $this->branches['HQ']->id : null);
    $this->actingAs(withMfa($user->fresh()), 'web');
    app()->forgetInstance(RequestMemo::class);
    $key = "{$role}|{$level}";

    $file = base_path('tests/fixtures/office-search.json');
    $frozen = is_file($file) ? json_decode(file_get_contents($file), true) : [];
    $answers = [];
    foreach (SEARCHES as $q) {
        $answers[$q] = searchLines(Search::run($q));
    }
    // The endpoint answers the same.
    expect(searchLines($this->getJson('/office-api/search?q=milo')->assertOk()->json('results')))->toBe($answers['milo']);

    // Frozen: which results, not their order (the database gives no fixed order, as with the classic search); a search
    // that reaches the 30 shown keeps only that count (which 30 also depends on that order).
    $answers = array_map(function (array $lines) {
        sort($lines);

        return count($lines) >= 30 ? ['30 results'] : $lines;
    }, $answers);
    if (getenv('OFFICE_SEARCH_FREEZE')) {
        $frozen[$key] = $answers;
        ksort($frozen);
        file_put_contents($file, json_encode($frozen, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }
    expect($frozen[$key] ?? null)->toBe($answers);
    expect(collect($answers)->flatten()->count())->toBeGreaterThan(0);
})->with([
    'owner' => ['owner', 9, null],
    'teller' => ['teller', 2, 'branch'],
    'storekeeper' => ['storekeeper', 2, 'branch'],
    'branch manager' => ['branch_manager', 4, 'branch'],
    'accountant' => ['accountant', 4, null],
    'it admin' => ['it_admin', 4, null],
    'pharmacist' => ['pharmacist', 4, 'branch'],
    'purchasing officer' => ['purchasing_officer', 2, 'branch'],
    'auditor' => ['auditor', 1, null],
]);
