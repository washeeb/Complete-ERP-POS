<?php

use App\Http\Controllers\Office\OfficeController;
use App\Support\Loader;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    setUpBranches($this->owner);
});

it('inlines the ZionEX loader at the size asked, from the one source file', function () {
    $svg = Loader::svg(30);
    expect($svg)->toContain('class="zx-loader"')->toContain('width="30" height="30"')->not->toContain('<!--')
        ->and(substr_count($svg, '<rect'))->toBe(9)
        ->and(file_get_contents(public_path('brand/loader.svg')))->toBe(file_get_contents(base_path('../branding/product/loader.svg')));
});

it('shows the loader while the back office (and its sign-in page) opens, until its program starts', function () {
    $html = officePage();
    expect($html)->toContain('<div id="root"><div id="zx-page-loader"')->toContain('class="zx-loader"')->toContain('Opening…');
    // Long work in progress: the new back office's ProgressCard (pos/office/src/shell/Frame.tsx) reads this.
    $this->actingAs(withMfa($this->owner), 'web')->getJson('/progress-status')->assertOk();
});

/** The back office's page as the server sends it, from a built page's shell (CI has no build of the back office). */
function officePage(): string
{
    $index = tempnam(sys_get_temp_dir(), 'office');
    file_put_contents($index, '<!doctype html><html><head><title>x</title></head><body><div id="root"></div></body></html>');
    try {
        return (new ReflectionMethod(OfficeController::class, 'page'))->invoke(null, $index)->getContent();
    } finally {
        @unlink($index);
    }
}
