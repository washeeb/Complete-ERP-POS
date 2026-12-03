<?php

use App\Office\MenuRegistry;
use App\Security\ScopeType;
use App\Support\Look;
use App\Support\OfficeUrl;
use App\Support\RequestMemo;
use Filament\Facades\Filament;

/**
 * The new back office's own menu (classic removal part 1, owner 2026-12-02): built from App\Office\MenuRegistry, not
 * from the classic panel's navigation, and showing each person exactly what the classic menu showed them: the same
 * tabs, sections, headings, pages in the same order, icons and counts, and the same "+ New" list.
 */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    Filament::setCurrentPanel('admin');
});

/** The classic menu with its addresses turned into the new back office's, as the office API used to send it. */
function classicAsOffice(): array
{
    $path = fn (string $url) => (string) OfficeUrl::from(parse_url($url, PHP_URL_PATH) ?: $url);
    $item = fn ($i) => ['label' => $i['label'], 'url' => $path($i['url']), 'icon' => $i['icon'] instanceof BackedEnum ? $i['icon']->value : $i['icon'], 'badge' => $i['badge']];

    return [
        array_map(fn ($t) => ['label' => $t['label'], 'sections' => array_map(fn ($s) => ['label' => $s['label'],
            'groups' => array_map(fn ($g) => ['label' => $g['label'], 'items' => array_map($item, $g['items'])], $s['groups'])], $t['sections'])], Look::classicTabs()),
        array_map(fn ($l) => array_map(fn ($i) => ['label' => $i['label'], 'url' => $path($i['url'])], $l), Look::classicQuickCreate()),
    ];
}

function officeMenu(): array
{
    $item = fn ($i) => ['label' => $i['label'], 'url' => $i['url'], 'icon' => $i['icon'], 'badge' => $i['badge']];

    return [
        array_map(fn ($t) => ['label' => $t['label'], 'sections' => array_map(fn ($s) => ['label' => $s['label'],
            'groups' => array_map(fn ($g) => ['label' => $g['label'], 'items' => array_map($item, $g['items'])], $s['groups'])], $t['sections'])], Look::tabs()),
        Look::quickCreate(),
    ];
}

it('lists every page once, at a new back office address', function () {
    $items = collect(MenuRegistry::items());
    expect($items->pluck('class')->duplicates())->toBeEmpty()
        ->and($items->pluck('path')->every(fn ($p) => str_starts_with($p, '/office/')))->toBeTrue()
        ->and($items->pluck('order')->all())->toBe(range(0, $items->count() - 1));

    // Every classic page is listed, except those never in the menu (until the classic panel goes, part 6).
    $never = ['BankReconciliation', 'ConfirmItsYou', 'PayrollProfilePage', 'AssetClassResource', 'DepartmentResource'];
    $panel = Filament::getPanel('admin');
    $missing = collect(array_merge($panel->getPages(), $panel->getResources()))
        ->reject(fn ($c) => in_array(class_basename($c), $never, true) || $items->contains('admin', rtrim((string) parse_url($c::getUrl(), PHP_URL_PATH), '/') ?: '/admin'))->values()->all();
    expect($missing)->toBe([])
        // and each page's rules are the new back office's own (part 3), not the classic class
        ->and($items->pluck('class')->every(fn ($c) => str_starts_with($c, 'App\\Office\\Rules\\')))->toBeTrue();
});

it('shows each person the same menu and "+ New" list as the classic panel did', function (string $role, int $level, ?string $scope) {
    $beforeSetup = $role === 'owner, before setup';
    if ($beforeSetup) {
        $this->tenant->forceFill(['setup_completed_at' => null])->save(); // "Set up your company" is in the menu
        $role = 'owner';
    }
    $user = $role === 'owner' ? $this->owner
        : staff($this->owner, 'u'.$level.$role, $level, $role, $scope === 'branch' ? ScopeType::Branch : null, $scope === 'branch' ? $this->branches['HQ']->id : null);
    $this->actingAs(withMfa($user->fresh()), 'web');
    app()->forgetInstance(RequestMemo::class);

    [$classicTabs, $classicCreate] = classicAsOffice();
    [$tabs, $create] = officeMenu();
    expect($tabs)->toBe($classicTabs)->and($create)->toBe($classicCreate)->and($tabs)->not->toBeEmpty();
    expect(str_contains(json_encode($tabs), '\/office\/setup-wizard'))->toBe($beforeSetup);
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
]);
