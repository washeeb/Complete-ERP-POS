<?php

namespace App\Http\Controllers\Office;

use App\Domain\Hr\LeaveTypes;
use App\Domain\Org\OwnLists;
use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Office\Rules\OwnListsRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Setup → Your own lists: the reasons, sources, categories and types of leave people choose from, each shown to who may
 * change it. Through OwnLists and LeaveTypes.
 */
class OwnListsController extends Controller
{
    use ActsOnAccess;

    private const LEAVE = 'leave_types';

    public function index(): JsonResponse
    {
        $this->allowed(OwnListsRules::canAccess());
        $lists = array_map(OwnLists::page(...), OwnListsRules::lists());
        if (OwnListsRules::canLeaveTypes()) {
            array_unshift($lists, $this->leaveTypes());
        }

        return response()->json(['lists' => $lists]);
    }

    private function leaveTypes(): array
    {
        $used = LeaveRequest::distinct()->pluck('leave_type_id')->flip();

        return ['key' => self::LEAVE, 'label' => 'Types of leave', 'for' => 'The kinds of leave staff can ask for, and how many working days a year each one gives.', 'flags' => [],
            'rows' => LeaveType::orderBy('name')->get()->map(fn (LeaveType $t) => ['code' => $t->id, 'name' => $t->name, 'own' => true, 'shown' => $t->is_active, 'can_hide' => true, 'flags' => [],
                'days' => $t->days_per_year === null ? '' : (string) $t->days_per_year, 'paid' => $t->paid, 'needs_document' => $t->needs_document, 'used' => $used->has($t->id)])->all()];
    }

    public function save(Request $request, string $list): JsonResponse
    {
        $this->mayChange($list);
        $d = $request->validate(['code' => ['nullable', 'string', 'max:40'], 'name' => ['required', 'string', 'max:60'], 'flags' => ['array'], 'flags.*' => ['string', 'max:20'],
            'days' => ['nullable', 'integer', 'min:1', 'max:366'], 'paid' => ['boolean'], 'needs_document' => ['boolean']],
            ['name.*' => 'Enter the name (at most 60 letters).', 'days.*' => 'Enter whole days a year, from 1 to 366, or leave it empty for no limit.']);
        $code = ($d['code'] ?? '') ?: null;

        return $this->act(function (Actor $actor) use ($list, $code, $d) {
            $list === self::LEAVE
                ? app(LeaveTypes::class)->save($actor, $code ? LeaveType::whereKey($code)->firstOrFail() : new LeaveType,
                    ['days_per_year' => isset($d['days']) ? (int) $d['days'] : null] + $d)
                : app(OwnLists::class)->save($actor, $list, $code, $d);

            return ['message' => 'Saved.'];
        });
    }

    public function show(Request $request, string $list): JsonResponse
    {
        $this->mayChange($list);
        $d = $request->validate(['code' => ['required', 'string', 'max:40'], 'shown' => ['required', 'boolean']]);

        return $this->act(function (Actor $actor) use ($list, $d) {
            $list === self::LEAVE
                ? app(LeaveTypes::class)->show($actor, LeaveType::whereKey($d['code'])->firstOrFail(), $d['shown'])
                : app(OwnLists::class)->show($actor, $list, $d['code'], $d['shown']);

            return ['message' => $d['shown'] ? 'Shown again.' : 'Hidden. Old records keep it.'];
        });
    }

    private function mayChange(string $list): void
    {
        $this->allowed($list === self::LEAVE ? OwnListsRules::canLeaveTypes() : in_array($list, OwnListsRules::lists(), true));
    }
}
