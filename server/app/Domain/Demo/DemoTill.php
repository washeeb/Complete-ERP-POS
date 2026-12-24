<?php

namespace App\Domain\Demo;

use App\Domain\Devices\DeviceService;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Till;
use App\Models\User;

/**
 * The sales demo's "Open this branch's till" (owner 2026-12-24): one spare till per branch waits to be paired, and its
 * one-time code goes straight to the till page, so the presenter pairs a browser in one click. Only where the demo's
 * sign-in page shows its people (the presenter's own computer, or ERP_DEMO_SHOW_SIGN_INS); real installs keep the code
 * an administrator types. Registered by the demo's owner, like any device, so it is in the audit log and Setup → Devices.
 */
final class DemoTill
{
    public const NAME = 'Presenter till';

    public function __construct(private readonly DeviceService $devices) {}

    /** Branches with a till, for the sign-in page: [code, name]. */
    public static function branches(): array
    {
        return Branch::withoutGlobalScopes()->whereIn('id', Till::withoutGlobalScopes()->select('branch_id'))->orderBy('name')
            ->get(['code', 'name'])->map(fn (Branch $b) => ['code' => $b->code, 'name' => $b->name])->all();
    }

    /** A fresh one-time code for the branch's spare till: the one still waiting, or a new one once the last was paired. */
    public function code(string $branchCode): string
    {
        $branch = Branch::withoutGlobalScopes()->where('code', $branchCode)->first();
        $till = $branch ? Till::withoutGlobalScopes()->where('branch_id', $branch->id)->orderBy('code')->first() : null;
        if (! $till) {
            throw new DomainException('That branch has no till in the demo.');
        }
        $owner = User::withoutGlobalScopes()->where('username', config('demo.people.owner.username'))->firstOrFail();
        $actor = Actor::user($owner, 'demo');
        $waiting = Device::withoutGlobalScopes()->where('till_id', $till->id)->where('name', self::NAME)->where('status', 'pending')->first();

        return $waiting ? $this->devices->reissueCode($actor, $waiting)
            : $this->devices->register($actor, ['branch_id' => $branch->id, 'till_id' => $till->id, 'name' => self::NAME, 'kind' => 'pos'])[1];
    }
}
