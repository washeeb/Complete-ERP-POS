<?php

namespace App\Http\Controllers\Office;

use App\Domain\Pos\DisplayImages;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Filament\Support\Erp;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\DisplayImage;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sales → Customer screen (owner 2026-11-29): the promotion slides shown between sales and the mobile money QR code,
 * for every branch or one branch (App\Domain\Pos\DisplayImages).
 */
class CustomerScreenController extends Controller
{
    public function __construct(private readonly DisplayImages $images) {}

    public static function can(): bool
    {
        return Erp::canAnywhere('pos.settings');
    }

    private function allowed(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        abort_unless(self::can(), 403, 'You cannot see this.');
    }

    /** The places this person may set (every branch, if allowed, and each branch), and one place's pictures. */
    public function index(Request $request): JsonResponse
    {
        $this->allowed();
        $actor = Actor::user($request->user(), 'web');
        $branchId = $request->validate(['branch' => ['nullable', 'uuid']])['branch'] ?? null;
        $branches = Branch::where('is_active', true)->whereNull('archived_at')->orderBy('code')->get()
            ->filter(fn ($b) => $this->images->allowed($actor, $b))->map(fn ($b) => ['id' => $b->id, 'label' => "{$b->code} · {$b->name}"])->values();
        $every = $this->images->allowed($actor, null);
        if (! $branchId && ! $every) {
            $branchId = $branches->first()['id'] ?? null;
        }

        return response()->json(['every' => $every, 'branches' => $branches, 'branch' => $branchId, 'max_slides' => DisplayImages::MAX_SLIDES]
            + $this->images->of($branchId));
    }

    public function upload(Request $request): JsonResponse
    {
        $this->allowed();
        $d = $request->validate(['file' => ['required', 'file', 'max:6144'], 'kind' => ['required', 'in:slide,momo_qr'], 'branch' => ['nullable', 'uuid'], 'caption' => ['nullable', 'string', 'max:160']],
            ['file.required' => 'Choose the picture.', 'file.max' => 'The picture is larger than 6 MB.']);

        return $this->run(fn (Actor $a) => $this->images->upload($a, $d['kind'], $d['file']->getRealPath(), ($d['branch'] ?? null) ? Branch::findOrFail($d['branch']) : null, $d['caption'] ?? null),
            $request, $d['branch'] ?? null, $d['kind'] === 'slide' ? 'Slide added.' : 'QR code saved.');
    }

    public function change(Request $request, string $id): JsonResponse
    {
        $this->allowed();
        $d = $request->validate(['caption' => ['sometimes', 'nullable', 'string', 'max:160'], 'is_active' => ['sometimes', 'boolean'], 'move' => ['sometimes', 'in:up,down']]);
        $image = DisplayImage::findOrFail($id);

        return $this->run(fn (Actor $a) => $this->images->change($a, $image, $d), $request, $image->branch_id, 'Saved.');
    }

    public function remove(Request $request, string $id): JsonResponse
    {
        $this->allowed();
        $image = DisplayImage::findOrFail($id);

        return $this->run(fn (Actor $a) => $this->images->remove($a, $image), $request, $image->branch_id, 'Removed.');
    }

    private function run(callable $fn, Request $request, ?string $branchId, string $message): JsonResponse
    {
        try {
            $fn(Actor::user($request->user(), 'web'));
        } catch (AccessDenied $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 403);
        } catch (DomainException $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
        }

        return response()->json(['message' => $message] + $this->images->of($branchId));
    }
}
