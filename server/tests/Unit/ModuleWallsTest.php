<?php

use Tests\Support\ClassRefs;

/*
 * Walls between the shared ERP and its industry and add-on modules (ZionEX product line, part 1, owner 2026-12-06).
 * An edition (ZionEX Pharmacy, ZionEX Restaurant…) is built without the other modules' folders, so:
 *  - shared code (app, routes, database, config, tests) never names a module's class: it asks ModuleParts instead;
 *  - a module names another module's classes only when its module.json `requires` that module;
 *  - every class a module names exists (a moved class that lost a neighbour's import fails here, not in production).
 */

$root = dirname(__DIR__, 2);

/** @return array<string, array{folder: string, requires: list<string>}> module key => folder and required keys */
function wallModules(string $root): array
{
    $out = [];
    foreach (glob($root.'/modules/*/module.json') ?: [] as $f) {
        $m = json_decode((string) file_get_contents($f), true, flags: JSON_THROW_ON_ERROR);
        $out[$m['key']] = ['folder' => basename(dirname($f)), 'requires' => $m['requires'] ?? []];
    }

    return $out;
}

function rel(string $root, string $file): string
{
    return str_replace('\\', '/', substr($file, strlen($root) + 1));
}

it('keeps shared code from naming a module class', function () use ($root) {
    $bad = [];
    $files = ClassRefs::phpFiles("{$root}/app", "{$root}/routes", "{$root}/database", "{$root}/config", "{$root}/bootstrap/app.php", "{$root}/tests");
    foreach ($files as $f) {
        foreach (ClassRefs::of($f) as $r) {
            if (str_starts_with($r['name'], 'Modules\\')) {
                $bad[] = rel($root, $f).":{$r['line']} names {$r['name']}";
            }
        }
    }

    expect($bad)->toBe([], "Shared code must ask App\\Modules\\ModuleParts for what a module adds (see App\\Modules\\Module), never name the module's classes:\n".implode("\n", $bad));
});

it('keeps each module to itself and the modules it requires', function () use ($root) {
    $mods = wallModules($root);
    $folderKey = array_column(array_map(fn ($k, $m) => ['f' => $m['folder'], 'k' => $k], array_keys($mods), $mods), 'k', 'f');
    $bad = [];
    foreach ($mods as $key => $m) {
        $allowed = array_merge([$m['folder']], array_map(fn ($k) => $mods[$k]['folder'] ?? $k, $m['requires']));
        foreach (ClassRefs::phpFiles("{$root}/modules/{$m['folder']}") as $f) {
            foreach (ClassRefs::of($f) as $r) {
                if (preg_match('/^Modules\\\\([^\\\\]+)\\\\/', $r['name'], $x) && ! in_array($x[1], $allowed, true)) {
                    $bad[] = rel($root, $f).":{$r['line']} names {$r['name']} (".($folderKey[$x[1]] ?? $x[1]).' is not in requires)';
                }
            }
        }
    }

    expect($bad)->toBe([], "A module may only use the shared ERP and the modules it requires:\n".implode("\n", $bad));
});

it('finds every class a module names', function () use ($root) {
    $bad = [];
    foreach (ClassRefs::phpFiles("{$root}/modules") as $f) {
        foreach (ClassRefs::of($f) as $r) {
            $n = $r['name'];
            if (! class_exists($n) && ! interface_exists($n) && ! trait_exists($n) && ! enum_exists($n)) {
                $bad[] = rel($root, $f).":{$r['line']} {$n}";
            }
        }
    }

    expect($bad)->toBe([], "Unknown classes (a missing import after a move?):\n".implode("\n", $bad));
});

it('gives each module with code a Module class the ERP can find', function () use ($root) {
    $bad = [];
    foreach (wallModules($root) as $m) {
        $dir = "{$root}/modules/{$m['folder']}";
        $hasCode = count(ClassRefs::phpFiles($dir)) > 0;
        if ($hasCode && ! class_exists("Modules\\{$m['folder']}\\Module")) {
            $bad[] = $m['folder'];
        }
    }

    expect($bad)->toBe([], 'These module folders hold code but no Module.php: '.implode(', ', $bad));
});
