<?php

namespace Modules\RetailWholesale\Http;

use App\Domain\Org\ArchiveService;
use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\CustomerRefund;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\RetailWholesale\Domain\RebateService;
use Modules\RetailWholesale\Models\TradeRebate;
use Modules\RetailWholesale\Models\TradeRebateScheme;
use Modules\RetailWholesale\Office\RebateScreen;

/** Wholesale in the back office: volume rebate schemes, and the rebates they earn. */
class RebateController extends Controller
{
    use ActsOnAccess;

    private const AMOUNT = 'regex:/^\d{1,11}(\.\d{1,3})?$/';

    private const PERCENT = 'regex:/^\d{1,2}(\.\d{1,2})?$/';

    public function __construct(private readonly RebateService $rebates) {}

    private function screen(Request $r, bool $change = false): RebateScreen
    {
        $this->allowed($change ? RebateScreen::canChange() : RebateScreen::canView());

        return new RebateScreen($r->user());
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->page($request->query()));
    }

    public function schemes(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->schemes($request->query()));
    }

    public function schemeSave(Request $request, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request, true);
        $d = $request->validate(['name' => ['required', 'string', 'max:80'], 'period' => ['required', Rule::in(array_keys(TradeRebateScheme::PERIODS))],
            'vat' => ['required', Rule::in(array_keys(TradeRebateScheme::VAT))], 'steps' => ['required', 'array', 'min:1', 'max:10'],
            'steps.*.from' => ['required', self::AMOUNT], 'steps.*.percent' => ['required', self::PERCENT],
            'product_ids' => ['array', 'max:500'], 'product_ids.*' => ['uuid', 'exists:products,id'], 'category_ids' => ['array', 'max:200'], 'category_ids.*' => ['uuid', 'exists:categories,id'],
            'tier_ids' => ['array', 'max:50'], 'tier_ids.*' => ['uuid', 'exists:trade_tiers,id'], 'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d']],
            ['name.*' => 'Name the rebate (at most 80 letters).', 'steps.required' => 'Add at least one step.', 'steps.*.from.*' => 'Enter each step as an amount, such as 50000.',
                'steps.*.percent.*' => 'Enter each rebate as a percentage, such as 1 or 2.5.']);
        $d['steps'] = array_map(fn ($s) => ['from' => $screen->minor((string) $s['from']), 'bp' => (int) round(((float) $s['percent']) * 100)], array_values($d['steps']));
        $scheme = $id ? TradeRebateScheme::findOrFail($id) : new TradeRebateScheme;

        return $this->act(fn (Actor $actor) => ['id' => $this->rebates->saveScheme($actor, $scheme, $d + ['product_ids' => [], 'category_ids' => [], 'tier_ids' => [], 'starts_on' => null, 'ends_on' => null])->id,
            'message' => 'Saved. Rebates are worked out each night once a period ends.']);
    }

    public function workOut(Request $request, string $id): JsonResponse
    {
        $this->screen($request, true);
        $d = $request->validate(['period' => ['required', 'date_format:Y-m-d']], ['period.*' => 'Choose the period.']);
        $scheme = TradeRebateScheme::findOrFail($id);

        return $this->act(function (Actor $actor) use ($scheme, $d) {
            $n = $this->rebates->workOut($actor, $scheme, CarbonImmutable::parse($d['period']));

            return ['message' => $n ? ($n === 1 ? 'One customer earned a rebate. It is waiting under To check.' : "{$n} customers earned a rebate. They are waiting under To check.")
                : 'No customer reached a step in that period.'];
        });
    }

    public function action(Request $request, string $id): JsonResponse
    {
        $this->screen($request, true);
        $rebate = RebateScreen::rebates()->findOrFail($id);
        $d = $request->validate(['action' => ['required', Rule::in(['issue', 'cancel'])], 'payout' => ['required_if:action,issue', 'nullable', Rule::in(array_keys(TradeRebate::PAYOUTS))],
            'method' => ['required_if:payout,payout', 'nullable', Rule::in(array_keys(CustomerRefund::METHODS))], 'provider' => ['nullable', 'string', 'max:20'],
            'reference' => ['nullable', 'string', 'max:80'], 'reason' => ['required_if:action,cancel', 'nullable', 'string', 'max:255']],
            ['payout.*' => 'Choose how the customer gets the rebate.', 'method.*' => 'Choose how the money is paid.', 'reason.*' => 'Give the reason (at most 255 letters).']);

        return $this->act(function (Actor $actor) use ($rebate, $d) {
            if ($d['action'] === 'cancel') {
                $this->rebates->cancel($actor, $rebate, (string) $d['reason']);

                return ['message' => 'Cancelled. The customer does not get this rebate.'];
            }
            $r = $this->rebates->issue($actor, $rebate, $d['payout'], ['method' => $d['method'] ?? null, 'provider' => $d['provider'] ?? null, 'reference' => $d['reference'] ?? null]);

            return ['message' => "Issued {$r->number}. ".match ($r->payout) {
                'payout' => 'The money paid out is recorded.', 'goods' => 'It is kept for their next invoices.', default => 'It is on their account.',
            }];
        });
    }

    public function archive(Request $request, string $id, ArchiveService $svc): JsonResponse
    {
        $this->screen($request, true);
        $scheme = TradeRebateScheme::findOrFail($id);
        $d = $request->validate(['restore' => ['boolean'], 'reason' => ['required_unless:restore,true', 'nullable', 'string', 'min:3', 'max:255']], ['reason.*' => 'Say why (at least 3 letters).']);
        $restore = $d['restore'] ?? false;

        return $this->act(function (Actor $actor) use ($svc, $scheme, $restore, $d) {
            $restore ? $svc->restore($actor, $scheme) : $svc->archive($actor, $scheme, $d['reason']);

            return ['message' => $restore ? 'Restored.' : 'Archived. No more rebates are worked out on it.'];
        });
    }
}
