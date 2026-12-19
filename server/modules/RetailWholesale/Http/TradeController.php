<?php

namespace Modules\RetailWholesale\Http;

use App\Domain\Org\ArchiveService;
use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\Customer;
use App\Support\Words;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\RetailWholesale\Domain\TradeService;
use Modules\RetailWholesale\Domain\TradeStatements;
use Modules\RetailWholesale\Models\TradeDeal;
use Modules\RetailWholesale\Models\TradeTier;
use Modules\RetailWholesale\Office\TradeScreen;

/** Wholesale in the back office: trade accounts, tiers and mixed deals. */
class TradeController extends Controller
{
    use ActsOnAccess;

    private const AMOUNT = 'regex:/^\d{1,11}(\.\d{1,3})?$/';

    private const PERCENT = 'regex:/^\d{1,2}(\.\d{1,2})?$/';

    public function __construct(private readonly TradeService $trade) {}

    private function screen(Request $r, bool $change = false): TradeScreen
    {
        $this->allowed($change ? TradeScreen::canChange() : TradeScreen::canView());

        return new TradeScreen($r->user());
    }

    public function accounts(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->accountList($request->query()));
    }

    public function customers(Request $request): JsonResponse
    {
        return response()->json(['results' => $this->screen($request, true)->customers(mb_substr((string) $request->query('q'), 0, 60))]);
    }

    public function products(Request $request): JsonResponse
    {
        return response()->json(['results' => $this->screen($request, true)->products(mb_substr((string) $request->query('q'), 0, 60))]);
    }

    public function accountSave(Request $request): JsonResponse
    {
        $screen = $this->screen($request, true);
        $d = $request->validate(['customer_id' => ['required', 'uuid'], 'tier_id' => ['nullable', 'uuid'], 'rep_id' => ['nullable', 'uuid'], 'minimum' => ['nullable', self::AMOUNT], 'order_note' => ['nullable', 'string', 'max:255'], 'backorders' => ['sometimes', 'boolean']],
            ['customer_id.*' => 'Choose the customer.', 'minimum.*' => 'Enter the minimum as an amount, such as 500.', 'order_note.*' => 'Keep the note to 255 letters.']);
        $customer = Customer::findOrFail($d['customer_id']); // within the industries the person works in

        return $this->act(fn (Actor $actor) => ['id' => $this->trade->saveAccount($actor, $customer, ['tier_id' => $d['tier_id'] ?? null, 'rep_id' => $d['rep_id'] ?? null,
            'min_order_minor' => $screen->minor($d['minimum'] ?? null), 'order_note' => ($d['order_note'] ?? '') ?: null, 'backorders' => (bool) ($d['backorders'] ?? true)])->id, 'message' => 'Saved. New quotations use these terms.']);
    }

    public function terms(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->terms($request->query()));
    }

    public function tierSave(Request $request, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request, true);
        $d = $request->validate(['name' => ['required', 'string', 'max:60'], 'price_list_id' => ['nullable', 'uuid'], 'discount' => ['nullable', self::PERCENT], 'minimum' => ['nullable', self::AMOUNT]],
            ['name.*' => 'Name the tier (at most 60 letters).', 'discount.*' => 'Enter the discount as a percentage, such as 5 or 7.5.', 'minimum.*' => 'Enter the minimum as an amount, such as 500.']);
        $tier = $id ? TradeTier::findOrFail($id) : new TradeTier;

        return $this->act(fn (Actor $actor) => ['id' => $this->trade->saveTier($actor, $tier, ['name' => $d['name'], 'price_list_id' => $d['price_list_id'] ?? null,
            'discount_bp' => self::bp($d['discount'] ?? null), 'min_order_minor' => $screen->minor($d['minimum'] ?? null)])->id, 'message' => 'Saved. New quotations use these terms.']);
    }

    public function dealSave(Request $request, ?string $id = null): JsonResponse
    {
        $this->screen($request, true);
        $d = $request->validate(['name' => ['required', 'string', 'max:80'], 'count_in' => ['required', Rule::in(array_keys(TradeDeal::COUNT_IN))], 'steps' => ['required', 'array', 'min:1', 'max:10'],
            'steps.*.from' => ['required', 'integer', 'min:1', 'max:1000000'], 'steps.*.percent' => ['required', self::PERCENT], 'product_ids' => ['array', 'max:500'], 'product_ids.*' => ['uuid', 'exists:products,id'],
            'category_ids' => ['array', 'max:200'], 'category_ids.*' => ['uuid', 'exists:categories,id'], 'tier_ids' => ['array', 'max:50'], 'tier_ids.*' => ['uuid', 'exists:trade_tiers,id'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d']],
            ['name.*' => 'Name the deal (at most 80 letters).', 'steps.required' => 'Add at least one step.', 'steps.*.from.*' => 'Enter how many as a whole number.', 'steps.*.percent.*' => 'Enter each discount as a percentage, such as 5 or 7.5.']);
        $d['steps'] = array_map(fn ($s) => ['from' => (int) $s['from'], 'bp' => self::bp((string) $s['percent'])], array_values($d['steps']));
        $deal = $id ? TradeDeal::findOrFail($id) : new TradeDeal;

        return $this->act(fn (Actor $actor) => ['id' => $this->trade->saveDeal($actor, $deal, $d + ['product_ids' => [], 'category_ids' => [], 'tier_ids' => [], 'starts_on' => null, 'ends_on' => null])->id,
            'message' => 'Saved. New quotations use this deal.']);
    }

    /** accounts, tiers or deals: archive with a reason, or restore */
    /** "Send statements now": one trade customer (id) or everyone with a balance. */
    public function statements(Request $request, TradeStatements $statements): JsonResponse
    {
        $screen = $this->screen($request);
        $d = $request->validate(['period' => ['required', Rule::in(array_keys(TradeStatements::PERIODS))], 'account_id' => ['nullable', 'uuid']]);
        $account = filled($d['account_id'] ?? null) ? $screen->accounts()->with('customer')->findOrFail($d['account_id']) : null;

        return $this->act(function (Actor $actor) use ($statements, $account, $d) {
            if ($account) {
                $statements->sendOne($actor, $account, $d['period']);

                return ['message' => "Statement sent to {$account->customer->name}."];
            }
            $r = $statements->sendAll($actor, $d['period']);
            $msg = $r['sent'] === 0 ? 'No trade customer has a balance to send a statement for.' : Words::count($r['sent'], 'statement').' sent.';
            if ($r['skipped']) {
                $msg .= ' Not sent (no phone or e-mail): '.implode(', ', array_slice($r['skipped'], 0, 10)).(count($r['skipped']) > 10 ? ' and '.(count($r['skipped']) - 10).' more' : '').'.';
            }

            return ['message' => $msg];
        });
    }

    public function archive(Request $request, string $what, string $id, ArchiveService $svc): JsonResponse
    {
        $screen = $this->screen($request, true);
        $row = match ($what) {
            'accounts' => $screen->accounts()->findOrFail($id), 'tiers' => TradeTier::findOrFail($id), 'deals' => TradeDeal::findOrFail($id),
        };
        $d = $request->validate(['restore' => ['boolean'], 'reason' => ['required_unless:restore,true', 'nullable', 'string', 'min:3', 'max:255']], ['reason.*' => 'Say why (at least 3 letters).']);
        $restore = $d['restore'] ?? false;

        return $this->act(function (Actor $actor) use ($svc, $row, $restore, $d) {
            $restore ? $svc->restore($actor, $row) : $svc->archive($actor, $row, $d['reason']);

            return ['message' => $restore ? 'Restored.' : 'Archived.'];
        });
    }

    private static function bp(?string $percent): int
    {
        return (int) round(((float) ($percent ?: 0)) * 100);
    }
}
