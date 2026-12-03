<?php

use App\Filament\Widgets\Panels\MyApprovals;
use App\Office\Rules\MyApprovalsRules;
use App\Security\ScopeType;
use App\Support\OfficeUrl;
use App\Support\RequestMemo;
use Filament\Facades\Filament;

/*
 * Classic removal, part 3 (second half): the new back office no longer borrows the classic report pages. Their figures and
 * filters live in App\Office\Reports (one copy, the classic pages use it too until part 4 removes them), and the Home's
 * "to approve" counts come from MyApprovalsRules with the new back office's links.
 */

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    Filament::setCurrentPanel('admin');
});

it('gives the Home the same approvals as the classic dashboard, linked to the new back office', function (string $role, int $level, ?string $scope) {
    $user = $role === 'owner' ? $this->owner
        : staff($this->owner, 'u'.$level.$role, $level, $role, $scope === 'branch' ? ScopeType::Branch : null, $scope === 'branch' ? $this->branches['HQ']->id : null);
    $this->actingAs(withMfa($user->fresh()), 'web');
    app()->forgetInstance(RequestMemo::class);

    $classic = array_map(fn ($i) => ['label' => $i['label'], 'count' => $i['count'], 'url' => $i['url'] === null ? null : (string) OfficeUrl::from($i['url'])],
        (new MyApprovals)->items());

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

it('keeps classic pages and widgets out of the new back office', function () {
    // Still waiting for part 5 (sign-in, setup wizard, licence redirect) and part 4 (the classic dashboard).
    $allowed = ['Http/Middleware/EnforceLicense.php', 'Http/Middleware/RedirectToSetupWizard.php', 'Providers/Filament/AdminPanelProvider.php', 'Support/Dashboard/Panels.php'];
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen(app_path()) + 1));
        if ($file->getExtension() !== 'php' || str_starts_with($rel, 'Filament/') || in_array($rel, $allowed, true)) {
            continue;
        }
        if (preg_match('/^use App\\\\Filament\\\\(Pages|Widgets)\\\\/m', (string) file_get_contents($file->getPathname()))) {
            $found[] = $rel;
        }
    }

    expect($found)->toBe([]);
});
