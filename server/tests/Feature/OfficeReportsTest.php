<?php

use App\Office\Rules\MyApprovalsRules;
use App\Security\ScopeType;
use App\Support\RequestMemo;

/*
 * Classic removal, part 3 (second half): the new back office no longer borrows the classic report pages. Their figures and
 * filters live in App\Office\Reports (one copy, the classic pages use it too until part 4 removes them), and the Home's
 * "to approve" counts come from MyApprovalsRules with the new back office's links.
 */

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
});

it('gives the Home the same approvals as the classic dashboard, linked to the new back office', function (string $role, int $level, ?string $scope) {
    $user = $role === 'owner' ? $this->owner
        : staff($this->owner, 'u'.$level.$role, $level, $role, $scope === 'branch' ? ScopeType::Branch : null, $scope === 'branch' ? $this->branches['HQ']->id : null);
    $this->actingAs(withMfa($user->fresh()), 'web');
    app()->forgetInstance(RequestMemo::class);
    // The classic dashboard's list, frozen when it went (part 4).
    $classic = json_decode(file_get_contents(base_path('tests/fixtures/office-approvals.json')), true)[$role.'|'.$level];
    expect(MyApprovalsRules::items())->toBe($classic);
})->with([
    'owner' => ['owner', 9, null],
    'branch manager' => ['branch_manager', 4, 'branch'],
    'accountant' => ['accountant', 4, null],
    'it admin' => ['it_admin', 4, null],
    'pharmacist' => ['pharmacist', 4, 'branch'],
    'hr manager' => ['hr_manager', 4, null],
    'general manager' => ['general_manager', 5, null],
    'purchasing officer' => ['purchasing_officer', 2, 'branch'],
    'teller' => ['teller', 2, 'branch'],
]);

it('keeps the classic back office out of the application: no Filament or Livewire left', function () {
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php' && preg_match('/^use (Filament|Livewire|App\\\\Filament)\\\\/m', (string) file_get_contents($file->getPathname()))) {
            $found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(app_path()) + 1));
        }
    }

    expect($found)->toBe([]);
});
