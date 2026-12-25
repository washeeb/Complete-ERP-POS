<?php

use App\Support\PdfLock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

// "Can this server lock payslips?", run by the packaging tests for Docker, Ubuntu and Windows (owner 2026-12-25).
beforeEach(function () {
    Storage::fake('local');
    config(['erp.qpdf' => env('ERP_QPDF', 'qpdf')]);
});

it('locks a test payslip, proves it opens with its password only, and leaves nothing behind', function () {
    if (! PdfLock::qpdf()) {
        $this->markTestSkipped('qpdf is not installed here (ERP_QPDF).');
    }
    $code = Artisan::call('erp:payslip-lock-check');
    expect(trim(Artisan::output()))->toContain('opened with its password only')->and($code)->toBe(0); // a failure shows qpdf's own reason
    expect(glob(sys_get_temp_dir().'/pdf-lock-*'))->toBe([]);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('fails, and says what to do, when qpdf is missing', function () {
    config(['erp.qpdf' => 'no-such-qpdf-here']);
    $this->artisan('erp:payslip-lock-check')->expectsOutputToContain('Install qpdf')->assertFailed();
});
