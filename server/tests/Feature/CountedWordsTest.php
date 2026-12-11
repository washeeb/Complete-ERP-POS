<?php

use App\Support\Words;

// Messages say "1 line", "3 lines", "2 batches": never "line(s)" (2026-12-11, review items people could not act on).

it('counts words the way people write them', function () {
    expect(Words::count(1, 'line'))->toBe('1 line')
        ->and(Words::count(3, 'line'))->toBe('3 lines')
        ->and(Words::count(0, 'sale'))->toBe('0 sales')
        ->and(Words::count(2, 'batch', 'batches'))->toBe('2 batches')
        ->and(Words::count(1240, 'row'))->toBe('1,240 rows')
        ->and(Words::count(4, 'person', 'people'))->toBe('4 people')
        ->and(Words::count('3', 'sale'))->toBe('3 sales')
        ->and(Words::count(1.5, 'day'))->toBe('1.5 days')
        ->and(Words::count('1.000', 'day'))->toBe('1 day')
        ->and(Words::verb(1, 'has', 'have'))->toBe('has')
        ->and(Words::verb(2, 'has', 'have'))->toBe('have');
});

it('lists names and shortens long ones', function () {
    expect(Words::list(['A']))->toBe('A')
        ->and(Words::list(['A', 'B']))->toBe('A and B')
        ->and(Words::list(['A', 'B', 'C', 'D', 'E']))->toBe('A, B, C and 2 more')
        ->and(Words::fit(str_repeat('word ', 80), 40))->toEndWith('…')
        ->and(mb_strlen(Words::fit(str_repeat('word ', 80), 40)))->toBeLessThanOrEqual(40);
});

it('shows quantities without trailing zeros, with the unit', function () {
    expect(Words::qty('-2.000', 'BOX'))->toBe('-2 BOX')
        ->and(Words::qty('1500.500'))->toBe('1,500.5')
        ->and(Words::qty(-2000, null, true))->toBe('-2')
        ->and(Words::qty('0.000', 'PC'))->toBe('0 PC');
});

it('leaves no word(s) in what the server says to people', function () {
    $bad = [];
    foreach (['app', 'modules', 'resources', 'routes'] as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! str_ends_with($path, '.php') || str_contains($path, '/tests/') || str_ends_with($path, 'Test.php')) {
                continue;
            }
            foreach (file($path) as $i => $line) {
                if (preg_match('~^\s*(//|\*|/\*|#)~', $line)) {
                    continue;
                }
                if (preg_match('~(^|[\s>\'"{(])[a-z]{3,}\((s|es|ies)\)[ .,:;!?\'"<)]~', $line)) {
                    $bad[] = substr($path, strlen(str_replace('\\', '/', base_path())) + 1).':'.($i + 1);
                }
            }
        }
    }
    expect($bad)->toBe([]);
});
