<?php

namespace App\Domain\Demo;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A new demo is built beside the one in use and takes its place in a moment, when it is finished: an hour's build never
 * shows, and one that fails leaves yesterday's demo as it was. Both live in the demo's database, each in a schema of its
 * own. "public" keeps the database's extension (pg_trgm), which its owner may not move to another schema.
 */
final class DemoSwap
{
    /** Where the demo in use is; a first build without --swap is still in "public", and is found there. */
    public const LIVE = 'demo_live';

    public const PATH = self::LIVE.',public';

    private const NEXT = 'demo_next';

    private const OLD = 'demo_old';

    /** Runs $build with everything going into an empty schema; then use swap(). */
    public function beside(Closure $build): void
    {
        DB::statement('DROP SCHEMA IF EXISTS '.self::NEXT.' CASCADE'); // a build that was cut short
        DB::statement('CREATE SCHEMA '.self::NEXT);
        $key = 'database.connections.'.config('database.default').'.search_path';
        $usual = config($key);
        config([$key => self::NEXT.',public']);
        DB::purge();
        try {
            $build();
        } finally {
            config([$key => $usual]);
            DB::purge();
        }
    }

    public function swap(string $live = self::LIVE, string $next = self::NEXT): void
    {
        $first = ! DB::table('pg_namespace')->where('nspname', $live)->exists();
        DB::statement('DROP SCHEMA IF EXISTS '.self::OLD.' CASCADE');
        DB::transaction(function () use ($live, $next, $first) {
            if (! $first) {
                DB::statement("ALTER SCHEMA {$live} RENAME TO ".self::OLD);
            }
            DB::statement("ALTER SCHEMA {$next} RENAME TO {$live}");
        });
        DB::statement('DROP SCHEMA IF EXISTS '.self::OLD.' CASCADE');
        if ($first && $live === self::LIVE) { // the demo that was built without --swap
            foreach (DB::table('pg_tables')->where('schemaname', 'public')->pluck('tablename') as $table) {
                DB::statement("DROP TABLE IF EXISTS public.\"{$table}\" CASCADE");
            }
        }
    }
}
