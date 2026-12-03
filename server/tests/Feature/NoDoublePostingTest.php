<?php

use App\Domain\Imports\ImportService;
use App\Domain\Support\DomainException;
use App\Models\Customer;
use App\Models\DataImport;
use App\Models\Industry;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    [, $this->owner] = installCompany();
    setUpBranches($this->owner);
    $this->csv = "name,phone\nAma Owusu,0241112222\nKofi Mensah,0201234567\n";
    $this->path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($this->path, $this->csv);
});

it('refuses to import the same file a second time unless asked to', function () {
    $run = fn (array $o = []) => app(ImportService::class)->run(actorFor($this->owner), 'customers', $this->path, 'customers.csv', $o, null, true);
    expect($run()->status)->toBe('imported');
    expect(fn () => $run())->toThrow(DomainException::class, 'already imported');
    expect($run(['import_again' => true])->status)->toBe('imported')
        ->and(Customer::count())->toBe(2) // customers are matched by phone: no copies
        ->and(DataImport::where('status', 'imported')->whereNotNull('file_hash')->count())->toBe(2);
    // Only checking it is always allowed.
    expect(app(ImportService::class)->run(actorFor($this->owner), 'customers', $this->path, 'customers.csv', [], null, false)->status)->toBe('checked');
});

it('warns before the same file goes in again, and imports it again only when asked', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    $send = function (string $name, array $extra = []) {
        $token = $this->post('/office-api/system/import/upload', ['type' => 'customers', 'file' => UploadedFile::fake()->createWithContent($name, $this->csv)],
            ['Accept' => 'application/json'])->assertOk()->json('token');

        return $this->postJson('/office-api/system/import/run', ['type' => 'customers', 'token' => $token, 'industry' => Industry::value('id'), 'commit' => true] + $extra)->assertOk();
    };
    expect($send('customers.csv')->json('duplicate'))->toBeNull();
    expect($send('customers-again.csv')->json('duplicate'))->toContain('already imported')
        ->and(DataImport::where('status', 'imported')->count())->toBe(1);
    $send('customers-again.csv', ['import_again' => true]);
    expect(DataImport::where('status', 'imported')->count())->toBe(2);
});
