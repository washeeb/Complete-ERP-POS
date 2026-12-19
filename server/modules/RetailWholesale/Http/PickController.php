<?php

namespace Modules\RetailWholesale\Http;

use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\RetailWholesale\Domain\PickService;
use Modules\RetailWholesale\Models\PickList;
use Modules\RetailWholesale\Office\PickScreen;

/** Wholesale in the back office: pick lists (pick, pack, deliver) and back-orders. */
class PickController extends Controller
{
    use ActsOnAccess;

    private const QTY = 'regex:/^\d{1,12}(\.\d{1,3})?$/';

    public function __construct(private readonly PickService $picks) {}

    private function screen(Request $r): PickScreen
    {
        $this->allowed(PickScreen::canView());

        return new PickScreen($r->user());
    }

    private function find(string $id): PickList
    {
        return PickScreen::lists()->findOrFail($id); // only stores the person may deliver from
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->page($request->query()));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json($this->screen($request)->show($this->find($id)));
    }

    public function backorders(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->backorders($request->query()));
    }

    public function create(Request $request): JsonResponse
    {
        $this->screen($request);
        $d = $request->validate(['store' => ['required', 'uuid'], 'orders' => ['required', 'array', 'min:1', 'max:50'], 'orders.*' => ['uuid'], 'note' => ['nullable', 'string', 'max:255']],
            ['orders.*' => 'Choose the orders to pick (at most 50).', 'store.*' => 'Choose the store.', 'note.*' => 'Keep the note to 255 letters.']);
        abort_unless(isset(PickScreen::stores()[$d['store']]), 403, 'You cannot see this.');
        $store = Warehouse::findOrFail($d['store']);

        return $this->act(function (Actor $actor) use ($store, $d) {
            $list = $this->picks->create($actor, $store, $d['orders'], $d['note'] ?? null);

            return ['id' => $list->id, 'message' => "{$list->number} made: {$list->lines()->count()} lines to pick."];
        });
    }

    public function action(Request $request, string $id): JsonResponse
    {
        $screen = $this->screen($request);
        $list = $this->find($id);
        $a = $request->validate(['action' => ['required', Rule::in(['picked', 'pack', 'dispatch', 'cancel'])]])['action'];
        $d = $request->validate(match ($a) {
            'picked' => ['found' => ['present', 'array'], 'found.*' => ['nullable', self::QTY]],
            'pack' => ['packages' => ['present', 'array', 'max:500'], 'packages.*.kind' => ['required', Rule::in(array_keys(PickList::KINDS))],
                'packages.*.order_id' => ['required', 'uuid'], 'packages.*.weight' => ['nullable', self::QTY], 'packages.*.lines' => ['required', 'array'],
                'packages.*.lines.*' => ['nullable', self::QTY]],
            'dispatch' => ['delivered_to' => ['nullable', 'string', 'max:255'], 'vehicle' => ['nullable', 'string', 'max:40']],
            'cancel' => ['reason' => ['required', 'string', 'max:255']],
        }, ['found.*' => 'Enter what was found on each line (0 if none).', 'packages.*.kind' => 'Choose carton, pallet, bag or crate.',
            'packages.*.weight' => 'Enter the weight in kg, such as 12.5.', 'packages.*.lines.*' => 'Enter how many of each item are in the package.',
            'reason.required' => 'Say why.', 'vehicle.*' => 'Keep the vehicle to 40 letters.']);

        return $this->act(function (Actor $actor) use ($a, $d, $list, $screen) {
            $message = match ($a) {
                'picked' => $this->picks->picked($actor, $list, array_map(fn ($q) => (string) ($q ?? '0'), $d['found'])) ? 'Picking recorded. Pack the goods next.' : '',
                'pack' => ($x = $this->picks->pack($actor, $list, $d['packages'])) ? 'Packing saved: '.(PickService::packageSummary($x->packages) ?: 'nothing packed').'.' : '',
                'dispatch' => (function () use ($actor, $list, $d) {
                    $r = $this->picks->dispatch($actor, $list, ['delivered_to' => $d['delivered_to'] ?? null, 'vehicle' => $d['vehicle'] ?? null]);

                    return 'Delivered: '.implode(', ', $r['deliveries']).'. Each has its invoice.'.($r['skipped'] ? ' Left out: '.implode(', ', $r['skipped']).'.' : '');
                })(),
                'cancel' => $this->picks->cancel($actor, $list, $d['reason']) ? 'Cancelled. The goods go back on the shelves; the orders wait for them again.' : '',
            };

            return ['message' => $message, 'list' => $screen->show($list->fresh())];
        });
    }
}
