<?php

use App\Office\MenuRegistry;
use App\Security\ScopeType;
use App\Support\Look;
use App\Support\RequestMemo;

/**
 * The new back office's own menu (classic removal part 1, owner 2026-12-02): built from App\Office\MenuRegistry, not
 * from the classic panel's navigation, and showing each person exactly what the classic menu showed them: the same
 * tabs, sections, headings, pages in the same order, icons and counts, and the same "+ New" list (frozen in
 * tests/fixtures/office-menu.json when the classic panel went, part 4).
 */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
});

function officeMenu(): array
{
    $item = fn ($i) => ['label' => $i['label'], 'url' => $i['url'], 'icon' => $i['icon'], 'badge' => $i['badge']];

    return [
        array_map(fn ($t) => ['label' => $t['label'], 'sections' => array_map(fn ($s) => ['label' => $s['label'],
            'groups' => array_map(fn ($g) => ['label' => $g['label'], 'items' => array_map($item, $g['items'])], $s['groups'])], $t['sections'])], Look::tabs()),
        Look::quickCreate(),
    ];
}

it('lists every page once, at a new back office address, with the new back office\'s own rules', function () {
    $items = collect(MenuRegistry::items());
    expect($items->pluck('class')->duplicates())->toBeEmpty()
        ->and($items->pluck('path')->every(fn ($p) => str_starts_with($p, '/office/')))->toBeTrue()
        ->and($items->pluck('order')->all())->toBe(range(0, $items->count() - 1))
        ->and($items->pluck('class')->every(fn ($c) => str_starts_with($c, 'App\\Office\\Rules\\') || preg_match('/^Modules\\\\\w+\\\\Office\\\\Rules\\\\/', $c) === 1))->toBeTrue(); // shared pages, or a module's own
});

it('shows each person the menu and "+ New" list the classic panel showed them', function (string $role, int $level, ?string $scope) {
    $beforeSetup = $role === 'owner, before setup';
    if ($beforeSetup) {
        $this->tenant->forceFill(['setup_completed_at' => null])->save(); // "Set up your company" is in the menu
        $role = 'owner';
    }
    config(['license.server.enabled' => false]); // a client's server, as the frozen menu was; the licence server adds Support console
    $user = $role === 'owner' ? $this->owner
        : staff($this->owner, 'u'.$level.$role, $level, $role, $scope === 'branch' ? ScopeType::Branch : null, $scope === 'branch' ? $this->branches['HQ']->id : null);
    $this->actingAs(withMfa($user->fresh()), 'web');
    app()->forgetInstance(RequestMemo::class);

    // The classic menu, frozen when the classic panel went (tests/fixtures/office-menu.json); a deliberate menu change
    // updates the file in the same change.
    $classic = json_decode(file_get_contents(base_path('tests/fixtures/office-menu.json')), true)[($beforeSetup ? 'owner, before setup' : $role).'|'.$level];
    [$tabs, $create] = officeMenu();
    expect($tabs)->toBe($classic['tabs'])->and($create)->toBe($classic['create'])->and($tabs)->not->toBeEmpty();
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
