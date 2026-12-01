<?php

use App\Domain\Access\AccessService;
use App\Domain\Devices\DeviceService;
use App\Domain\Pos\DisplayImages;
use App\Domain\Support\AccessDenied;
use App\Models\Branch;
use App\Models\DisplayImage;
use App\Models\Till;
use App\Security\ScopeType;
use Illuminate\Http\UploadedFile;

/**
 * The customer screen's pictures (owner 2026-11-29): promotion slides and the mobile money QR code, for every branch or
 * one branch; a till gets its branch's and every branch's at start.
 */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->o = actorFor($this->owner);
    $this->images = app(DisplayImages::class);
    $this->ba = Branch::find($this->branches['BA']->id);
    $this->tmp = tempnam(sys_get_temp_dir(), 'cd');
});

function displayPicture(string $path, int $w = 2400, int $h = 1350, bool $jpeg = true): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 30, 120, 200));
    $jpeg ? imagejpeg($img, $path, 90) : imagepng($img, $path);
    imagedestroy($img);

    return $path;
}

it('keeps slides and a QR code per branch or for every branch, resized and cleaned, and gives a till its own', function () {
    $everyone = $this->images->upload($this->o, 'slide', displayPicture($this->tmp.'a.jpg'), null, 'Fresh bread every morning');
    $mine = $this->images->upload($this->o, 'slide', displayPicture($this->tmp.'b.jpg'), $this->ba, 'Kasoa special');
    $qr = $this->images->upload($this->o, 'momo_qr', displayPicture($this->tmp.'q.png', 600, 600, false), $this->ba, 'MoMo merchant 123456');
    expect($everyone->width)->toBe(1920)->and($everyone->mime)->toBe('image/jpeg')->and($qr->mime)->toBe('image/png');

    // A second QR code for the same branch replaces the first.
    $again = $this->images->upload($this->o, 'momo_qr', displayPicture($this->tmp.'r.png', 500, 500, false), $this->ba, 'MoMo merchant 654321');
    expect($again->id)->toBe($qr->id)->and(DisplayImage::where('kind', 'momo_qr')->count())->toBe(1);

    $till = $this->images->forTill($this->ba);
    expect(collect($till['slides'])->pluck('caption')->all())->toBe(['Kasoa special', 'Fresh bread every morning']) // the branch's own first
        ->and($till['momo_qr']['caption'])->toBe('MoMo merchant 654321');
    $hq = $this->images->forTill(Branch::find($this->branches['HQ']->id));
    expect(collect($hq['slides'])->pluck('caption')->all())->toBe(['Fresh bread every morning'])->and($hq['momo_qr'])->toBeNull();
    $this->get(parse_url($till['slides'][0]['url'], PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    // Hidden, moved, removed.
    $two = $this->images->upload($this->o, 'slide', displayPicture($this->tmp.'c.jpg'), $this->ba, 'Second');
    $this->images->change($this->o, $two, ['move' => 'up']);
    expect(collect($this->images->of($this->ba->id)['slides'])->pluck('caption')->all())->toBe(['Second', 'Kasoa special']);
    $this->images->change($this->o, $two, ['is_active' => false]);
    expect(collect($this->images->forTill($this->ba)['slides'])->pluck('caption')->all())->toBe(['Kasoa special', 'Fresh bread every morning']);
    $this->images->remove($this->o, $mine);
    expect(DisplayImage::find($mine->id)->bytes)->toBe(0); // emptied, so the removal reaches branch servers
    $this->get(parse_url($till['slides'][0]['url'], PHP_URL_PATH))->assertNotFound();

    // Only who may change a branch's till settings.
    $teller = staff($this->owner, 'esi', 2, 'teller', ScopeType::Till, Till::where('branch_id', $this->ba->id)->first()->id);
    expect(fn () => $this->images->upload(actorFor($teller), 'slide', displayPicture($this->tmp.'d.jpg'), $this->ba, null))->toThrow(AccessDenied::class);
});

it('sends a till its pictures at start, and serves the back office page', function () {
    $this->images->upload($this->o, 'slide', displayPicture($this->tmp.'a.jpg'), $this->ba, 'Kasoa special');
    $till = Till::where('branch_id', $this->ba->id)->first();
    [, $code] = app(DeviceService::class)->register($this->o, ['branch_id' => $this->ba->id, 'till_id' => $till->id, 'name' => 'Kasoa till', 'kind' => 'pos']);
    $deviceToken = $this->postJson('/api/v1/devices/enroll', ['code' => $code, 'public_key' => str_repeat('k', 64)])->assertCreated()->json('token');
    $cashier = staff($this->owner, 'esi', 2, 'teller', ScopeType::Till, $till->id);
    app(AccessService::class)->setPin($this->o, $cashier, '4826');
    $token = $this->withToken($deviceToken)->postJson('/api/v1/pos/login', ['username' => 'esi', 'pin' => '4826'])->assertOk()->json('token');
    app('auth')->forgetGuards();
    expect($this->withToken($token)->getJson('/api/v1/pos/bootstrap')->assertOk()->json('display'))
        ->toMatchArray(['momo_qr' => null, 'slide_seconds' => 8])->and($this->withToken($token)->getJson('/api/v1/pos/bootstrap')->json('display.slides.0.caption'))->toBe('Kasoa special');

    app('auth')->forgetGuards();
    $this->actingAs(withMfa($this->owner), 'web');
    $page = $this->getJson("/office-api/customer-screen?branch={$this->ba->id}")->assertOk()->json();
    expect($page['every'])->toBeTrue()->and($page['slides'])->toHaveCount(1)->and($page['branches'])->not->toBeEmpty();
    $this->post('/office-api/customer-screen/upload', ['file' => new UploadedFile(displayPicture($this->tmp.'q.png', 400, 400, false), 'qr.png', 'image/png', null, true),
        'kind' => 'momo_qr', 'branch' => $this->ba->id, 'caption' => 'MoMo 123456'])->assertOk()->assertJsonPath('momo_qr.caption', 'MoMo 123456');
    $id = $page['slides'][0]['id'];
    $this->postJson("/office-api/customer-screen/{$id}", ['caption' => 'Kasoa weekend special'])->assertOk()->assertJsonPath('slides.0.caption', 'Kasoa weekend special');
    $this->postJson("/office-api/customer-screen/{$id}/remove")->assertOk()->assertJsonPath('slides', []);
});
