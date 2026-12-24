<?php

use App\Domain\Hr\HrService;
use App\Domain\Hr\LeaveTypes;
use App\Domain\Inventory\InventoryService;
use App\Domain\Inventory\StockAdjustmentService;
use App\Domain\Org\OwnLists;
use App\Domain\Pos\OfficeReturns;
use App\Domain\Pos\ReturnService;
use App\Domain\Service\ServiceDesk;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Domain\Sync\Replication;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\ListEntry;
use App\Models\OutboxEvent;
use App\Models\Sale;
use App\Models\Ticket;
use App\Models\Warehouse;
use App\Security\ScopeType;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

// The company's own entries in the lists people choose from (owner 2026-12-24).
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    activateTestLicense(['features' => ['finance', 'hr', 'service', 'crm']]);
    withMfa($this->owner);
    $this->a = actorFor($this->owner);
    $this->lists = app(OwnLists::class);
    $this->hq = Warehouse::where('branch_id', $this->branches['HQ']->id)->first();
});

it('adds, renames and hides entries on the page, and never the ones the system needs', function () {
    $this->actingAs($this->owner, 'web');
    $keys = array_column($this->getJson('/office-api/own-lists')->assertOk()->json('lists'), 'key');
    expect($keys)->toBe(['leave_types', ...array_keys(OwnLists::LISTS)]);

    $url = '/office-api/own-lists/adjustment_reasons';
    $this->postJson($url, ['name' => 'Flood damage', 'flags' => ['photo', 'made_up']])->assertOk();
    $e = ListEntry::sole();
    expect($e)->code->toBe('flood_damage')->flags->toBe(['photo' => true])->and(OutboxEvent::where('event_type', 'list_entry.created')->exists())->toBeTrue();
    $this->postJson($url, ['name' => 'flood DAMAGE'])->assertStatus(422);
    $this->postJson($url, ['name' => 'Damaged'])->assertStatus(422); // the system's own
    $this->postJson($url, ['name' => 'Water: rain'])->assertStatus(422); // reports split at the colon
    $this->postJson($url, ['code' => 'theft', 'name' => 'Shrinkage'])->assertStatus(422);
    $this->postJson($url, ['name' => '2026 stock write-off'])->assertOk(); // never a code of digits only
    expect(OwnLists::find('adjustment_reasons', '2026 stock WRITE-off'))->toBe('own_2026_stock_write_off');

    $this->postJson($url, ['code' => 'flood_damage', 'name' => 'Flood or rain'])->assertOk();
    expect(OwnLists::label('adjustment_reasons', 'flood_damage'))->toBe('Flood or rain')->and(OwnLists::that('adjustment_reasons', 'photo'))->not->toContain('flood_damage');
    $this->postJson("{$url}/show", ['code' => 'flood_damage', 'shown' => false])->assertOk();
    $this->postJson("{$url}/show", ['code' => 'kitchen_waste', 'shown' => false])->assertOk(); // one of the system's
    $this->postJson("{$url}/show", ['code' => 'correction', 'shown' => false])->assertStatus(422);
    expect(OwnLists::choices('adjustment_reasons'))->not->toHaveKeys(['flood_damage', 'kitchen_waste'])
        ->and(OwnLists::choices('adjustment_reasons', 'flood_damage'))->toHaveKey('flood_damage') // a record that has it keeps it
        ->and(OwnLists::label('adjustment_reasons', 'kitchen_waste'))->toBe('Kitchen waste');
    $this->postJson("{$url}/show", ['code' => 'kitchen_waste', 'shown' => true])->assertOk();
    expect(OwnLists::choices('adjustment_reasons'))->toHaveKey('kitchen_waste');
    $this->postJson('/office-api/own-lists/made_up', ['name' => 'X'])->assertForbidden();
});

it('shows each person only the lists they may change, company-wide', function () {
    $lists = fn ($u) => array_column($this->actingAs(withMfa($u), 'web')->getJson('/office-api/own-lists')->assertOk()->json('lists'), 'key');
    expect($lists($hr = staff($this->owner, 'abena', 4, 'hr_manager')))->toBe(['leave_types']);
    $this->postJson('/office-api/own-lists/return_reasons', ['name' => 'X'])->assertForbidden();
    expect(fn () => $this->lists->save(actorFor($hr), 'return_reasons', null, ['name' => 'X']))->toThrow(AccessDenied::class);
    // A branch's manager may not change what every branch chooses from.
    $this->actingAs(withMfa(staff($this->owner, 'yaw', 4, 'branch_manager', ScopeType::Branch, $this->branches['HQ']->id)), 'web')->getJson('/office-api/own-lists')->assertForbidden();
    $this->actingAs(withMfa(staff($this->owner, 'ama', 2, 'teller')), 'web')->getJson('/office-api/own-lists')->assertForbidden();
});

it('uses an own adjustment reason like the system\'s: a photo when it is a loss, and its name on the movement', function () {
    $item = makeProduct($this->owner, 'ITEM', 'Vitamin C', retail: '10.00')->fresh(['units']);
    app(InventoryService::class)->adjust($this->a, $this->hq, $item, $item->units->first(), '10', 'opening', '', 'x', '4.00');
    $this->lists->save($this->a, 'adjustment_reasons', null, ['name' => 'Flood damage', 'flags' => ['photo']]);
    app(Settings::class)->set($this->a, 'stock.adjustment_photos', 'losses');
    $svc = app(StockAdjustmentService::class);
    $draft = function (string $reason) use ($svc, $item) {
        $a = $svc->create($this->a, $this->hq, ['reason_code' => $reason, 'note' => 'store 2']);
        $svc->addLine($this->a, $a, ['product_id' => $item->id, 'product_uom_id' => $item->units->first()->id, 'mode' => 'remove', 'qty' => '1']);

        return $a->fresh();
    };
    $lost = $draft('flood_damage');
    expect(fn () => $svc->submit($this->a, $lost))->toThrow(DomainException::class, 'Flood damage');
    expect(fn () => $draft('made_up'))->toThrow(DomainException::class);

    app(InventoryService::class)->adjust($this->a, $this->hq, $item, $item->units->first(), '-1', 'adjustment', 'flood_damage', 'rain', null);
    expect(DB::table('stock_movements')->where('type', 'adjustment')->value('reason'))->toBe('Flood damage: rain');
    $this->actingAs($this->owner, 'web');
    expect(collect($this->getJson('/office-api/adjustments')->assertOk()->json('rows'))->pluck('reason'))->toContain('Flood damage');
});

it('sends goods returned for an own reason to quarantine when they may not be sold again', function () {
    $this->lists->save($this->a, 'return_reasons', null, ['name' => 'Seal broken', 'flags' => ['quarantine']]);
    $this->lists->save($this->a, 'return_reasons', null, ['name' => 'Bought two']);
    $svc = app(ReturnService::class);
    $goes = fn (string $code) => (fn () => $this->goesToQuarantine(['product' => (object) ['drug_schedule' => null]], $code, 'x'))->call($svc);
    expect($goes('seal_broken'))->toBeTrue()->and($goes('bought_two'))->toBeFalse()->and($goes('damaged'))->toBeTrue()->and($goes('changed_mind'))->toBeFalse();
    expect(array_key_last(OwnLists::choices('return_reasons')))->toBe('other'); // last, as people expect
    expect(fn () => app(OfficeReturns::class)->submit($this->a, new Sale, ['reason_code' => 'made_up', 'lines' => []]))->toThrow(DomainException::class);
});

it('offers own ticket types to customers only when asked, and keeps the source of a ticket', function () {
    app(Settings::class)->set($this->a, 'service.web_form', true);
    $this->lists->save($this->a, 'ticket_kinds', null, ['name' => 'Installation', 'flags' => ['public']]);
    $this->lists->save($this->a, 'ticket_kinds', null, ['name' => 'Legal matter']);
    $this->lists->save($this->a, 'ticket_sources', null, ['name' => 'Radio advert phone-in']);
    $this->lists->show($this->a, 'ticket_kinds', 'warranty', false);
    $page = $this->get("/help/{$this->tenant->slug}")->assertOk()->assertSee('Installation')->assertSee('A question or help')->assertDontSee('Legal matter')->assertDontSee('Something under warranty');
    $code = array_key_last(array_diff_key(OwnLists::labels('ticket_sources'), Ticket::SOURCES));
    expect(strlen($code))->toBeLessThanOrEqual(10)->and(OwnLists::choices('ticket_sources'))->not->toHaveKeys(['web', 'sensor', 'staff'])->toHaveKeys(['counter', $code]);

    $t = app(ServiceDesk::class)->open($this->a, ['subject' => 'Mount the TV', 'description' => 'Tomorrow', 'kind' => 'installation', 'source' => $code, 'contact_phone' => '0244000111']);
    expect($t->fresh())->kind->toBe('installation')->source->toBe($code);
    $this->actingAs($this->owner, 'web');
    $one = $this->getJson("/office-api/tickets/{$t->id}")->assertOk()->json();
    expect($one['kind'])->toBe('Installation')->and($one['source'])->toBe('Radio advert phone-in')->and($one['messages'][0]['channel'])->toBe('Radio advert phone-in');
});

it('lets HR add a type of leave with its days, and keeps paid as it was once taken', function () {
    $hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->actingAs($hrm, 'web');
    $url = '/office-api/own-lists/leave_types';
    $this->postJson($url, ['name' => 'Study leave', 'days' => '3', 'paid' => false, 'needs_document' => false])->assertOk();
    $study = LeaveType::where('code', 'STUDY_LEAVE')->sole();
    expect($study)->days_per_year->toBe(3)->paid->toBeFalse();
    $this->postJson($url, ['name' => 'study LEAVE'])->assertStatus(422);
    $this->postJson($url, ['name' => 'Long', 'days' => '0'])->assertStatus(422);

    $hr = app(HrService::class);
    $ama = $hr->saveEmployee(actorFor($hrm), new Employee, ['name' => 'Ama', 'branch_id' => $this->branches['HQ']->id, 'hire_date' => '2026-01-01', 'employment_type' => 'permanent', 'pay_method' => 'cash', 'basic_salary_minor' => 300000]);
    $monday = now()->addWeeks(2)->startOfWeek();
    $hr->requestLeave(actorFor($hrm), $ama, $study, $monday->toDateString(), $monday->copy()->addDay()->toDateString());
    $this->postJson($url, ['code' => $study->id, 'name' => 'Study leave', 'days' => '5', 'paid' => true])->assertStatus(422);
    $this->postJson($url, ['code' => $study->id, 'name' => 'Study and exams', 'days' => '5', 'paid' => false])->assertOk();
    expect($study->fresh())->name->toBe('Study and exams')->days_per_year->toBe(5)->code->toBe('STUDY_LEAVE');

    $this->postJson("{$url}/show", ['code' => $study->id, 'shown' => false])->assertOk();
    expect(array_column($this->getJson('/office-api/leave/form')->assertOk()->json('types'), 'label'))->not->toContain('Study and exams');
    expect(fn () => app(LeaveTypes::class)->save(actorFor(staff($this->owner, 'esi', 2, 'teller')), new LeaveType, ['name' => 'X']))->toThrow(AccessDenied::class);
});

it('travels to branch servers with the company\'s settings', function () {
    expect(Replication::groupOf('list_entry'))->toBe('org')->and(Replication::MASTER_GROUPS)->toContain('org');
});

it('gives every list codes that fit where they are kept', function () {
    foreach (['adjustment_reasons' => ['stock_adjustments.reason_code', 'stock_adjustment_lines.reason_code'], 'count_reasons' => ['stock_count_lines.reason'],
        'return_reasons' => ['sales.return_reason_code', 'office_returns.reason_code'], 'supplier_return_reasons' => ['supplier_returns.reason'], 'disposal_methods' => ['stock_adjustments.disposal_method'],
        'import_costs' => ['landed_cost_charges.kind'], 'lead_sources' => ['crm_leads.source'], 'ticket_kinds' => ['tickets.kind'], 'ticket_sources' => ['tickets.source', 'ticket_messages.channel'],
        'equipment_categories' => ['maintenance_assets.category']] as $list => $columns) {
        foreach ($columns as $c) {
            [$table, $column] = explode('.', $c);
            $room = DB::table('information_schema.columns')->where('table_schema', 'public')->where('table_name', $table)->where('column_name', $column)->value('character_maximum_length');
            expect((int) $room)->toBeGreaterThanOrEqual(OwnLists::LISTS[$list]['length'], $c);
        }
    }
});
