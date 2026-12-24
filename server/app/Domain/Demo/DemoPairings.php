<?php

namespace App\Domain\Demo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tills and tablets the presenter paired with the demo keep working after it is built again: the same device and key, at
 * the same till of the new demo. Tills are found by their branch's and their own code.
 */
final class DemoPairings
{
    private const BUILT = 'demo_built_at';

    /** Devices the build itself registers are older than this; everything paired later is a person's. */
    public static function built(): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => self::BUILT], ['value' => now()->toIso8601String(), 'updated_at' => now()]);
    }

    /** @return list<array{device: array<string, mixed>, branch: string, till: ?string, tokens: list<array<string, mixed>>}> */
    public static function read(): array
    {
        $built = Schema::hasTable('system_meta') ? DB::table('system_meta')->where('key', self::BUILT)->value('value') : null;
        if (! $built) {
            return [];
        }

        return DB::table('devices as d')->join('branches as b', 'b.id', '=', 'd.branch_id')->leftJoin('tills as t', 't.id', '=', 'd.till_id')
            // Only devices that have called in: the build's own tills never do (their keys are thrown away). Without this, a
            // demo's own tills once counted as paired and were copied into every later demo (found 2026-12-24).
            ->where('d.status', 'active')->where('d.enrolled_at', '>=', $built)->whereNotNull('d.last_seen_at')->get(['d.*', 'b.code as _branch', 't.code as _till'])
            ->map(fn (object $d) => ['branch' => $d->_branch, 'till' => $d->_till, 'device' => array_diff_key((array) $d, ['_branch' => 1, '_till' => 1]),
                'tokens' => DB::table('personal_access_tokens')->where('tokenable_id', $d->id)->get()->map(fn (object $t) => (array) $t)->all()])->all();
    }

    /** @param  list<array{device: array<string, mixed>, branch: string, till: ?string, tokens: list<array<string, mixed>>}>  $paired */
    public static function restore(array $paired): int
    {
        $n = 0;
        foreach ($paired as $p) {
            $branch = DB::table('branches')->where('code', $p['branch'])->first(['id', 'tenant_id']);
            $till = $p['till'] === null ? null : DB::table('tills')->where('branch_id', $branch?->id)->where('code', $p['till'])->value('id');
            if (! $branch || ($p['till'] !== null && ! $till)) {
                continue; // that branch or till is no longer in the demo
            }
            $used = DB::table('devices')->where('till_id', $till)->pluck('receipt_series')->all();
            $series = in_array($p['device']['receipt_series'], $used, true) ? collect(range('A', 'Z'))->diff($used)->first() : $p['device']['receipt_series'];
            DB::table('devices')->insert(['tenant_id' => $branch->tenant_id, 'branch_id' => $branch->id, 'till_id' => $till, 'receipt_series' => $series,
                'enrolled_at' => now(), 'created_by' => DB::table('users')->where('username', config('demo.people.owner.username'))->value('id') ?? $p['device']['created_by']] + $p['device']);
            foreach ($p['tokens'] as $token) {
                DB::table('personal_access_tokens')->where('id', $token['id'])->delete(); // the number is part of the key; the build's own tills are never signed in to
                DB::table('personal_access_tokens')->insert($token);
            }
            $n++;
        }
        DB::statement("SELECT setval(pg_get_serial_sequence('personal_access_tokens', 'id'), (SELECT coalesce(max(id), 0) + 1 FROM personal_access_tokens), false)");

        return $n;
    }
}
