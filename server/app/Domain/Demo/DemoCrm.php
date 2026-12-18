<?php

namespace App\Domain\Demo;

use App\Domain\Crm\Crm;
use App\Domain\Messaging\Messenger;
use App\Domain\Sales\CustomerOrderService;
use App\Models\CrmActivity;
use App\Models\CrmCampaign;
use App\Models\CrmLead;
use App\Models\Product;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * The sales team of the demo (CRM): a lead every few days, called back, made a customer with a deal, and won or lost. The
 * latest ones are still somewhere on the pipeline, with calls to make today; three message campaigns went out. Messages
 * are logged, never sent (Messenger).
 */
final class DemoCrm implements DemoLife
{
    /** By business: [company or person, contact, what they want, worth from GH₵, to GH₵]. */
    private const LEADS = [
        'electronics' => [['Accra Ridge School', 'Mrs Tandoh', '40 tablets and charging trolleys', 60000, 120000], ['Bright Future Insurance', 'Mr Ofosu', 'Laptops for the new branch', 45000, 98000],
            ['Labone Guest House', 'Ms Lokko', 'TVs for 18 rooms', 35000, 70000], ['Nsawam Farms', 'Mr Danso', 'Cold store and CCTV', 50000, 140000]],
        'retail_wholesale' => [['Ashaiman Cash and Carry', 'Alhaji Sule', 'Monthly supply of rice and oil', 30000, 90000], ['Winneba Campus Shop', 'Mr Eshun', 'Opening stock for a new shop', 20000, 55000],
            ['Koforidua Traders', 'Mrs Ampofo', 'Wholesale account', 15000, 60000]],
        'manufacturing' => [['Legon Hall Catering', 'Mr Teye', '500 loaves a week', 18000, 45000], ['Tema Shipping Canteen', 'Mrs Aryee', 'Bottled juice for events', 12000, 38000],
            ['Spintex Filling Stations', 'Mr Gyasi', 'Sachet water for 6 stations', 10000, 30000]],
        'services' => [['Airport City Offices', 'HR desk', 'Wellness days for 60 staff', 12000, 36000], ['Cynthia Mawuli', '', 'Bridal package for eight', 4000, 9000]],
        'restaurant' => [['East Legon Book Club', 'Mrs Banful', 'Monthly dinner for 25', 6000, 18000], ['Kwarteng Wedding', 'Ama Kwarteng', 'Catering for 300 guests', 35000, 80000]],
        'fashion' => [['Achimota Choir', 'Mr Mireku', '45 matching kente outfits', 18000, 42000], ['Trust Savings Bank', 'Ms Aidoo', 'Staff Friday wear', 25000, 70000]],
        'pharmacy' => [['Dzorwulu Nursing Home', 'Matron', 'Monthly medicines supply', 15000, 40000]],
        'grocery' => [['Baatsona Church', 'Deacon Tetteh', 'Christmas hampers, 120 pieces', 18000, 36000]],
    ];

    private const LOST = ['Went with a cheaper offer', 'No budget this year', 'Bought from a relative', 'Did not answer after three calls'];

    private const HOW = ['walk_in', 'whatsapp', 'referral', 'website', 'phone', 'event', 'social'];

    public function __construct(private readonly Crm $crm, private readonly CustomerOrderService $orders, private readonly Messenger $messenger) {}

    public function open(DemoScene $scene): void
    {
        if (! Crm::enabled()) {
            return;
        }
        $pool = [];
        foreach (array_intersect_key(self::LEADS, $scene->businesses) as $module => $leads) {
            foreach ($leads as $lead) {
                $pool[] = [$module, ...$lead];
            }
        }
        if ($pool === []) {
            return;
        }
        usort($pool, fn ($a, $b) => md5($a[1]) <=> md5($b[1])); // the businesses take turns
        $days = (int) $scene->start->diffInDays($scene->until);
        for ($i = 0, $ago = $days - 2; $ago >= 0; $i++, $ago -= $ago > 30 ? 6 : 3) {
            $this->lead($scene, $pool[$i % count($pool)], $i, $ago, intdiv($i, count($pool)));
        }
        foreach ([[95, 'Back to school week', 'Back to school: 10% off uniforms, bags and lunch boxes all week. Show this message at any branch.', []],
            [40, 'Thank you, regulars', 'Thank you for shopping with us this year. A small gift waits for you at the till this weekend.', ['bought_within_days' => 60]],
            [6, 'Christmas hampers', 'Christmas hampers from GHS 150, packed while you wait. Order on WhatsApp or in store.', []]] as [$ago, $name, $body, $audience]) {
            $scene->on($scene->ago($ago, 11), function () use ($scene, $name, $body, $audience) {
                $this->crm->send($scene->owner, $this->crm->saveCampaign($scene->owner, new CrmCampaign, ['name' => $name, 'channel' => 'sms', 'body' => $body, 'audience' => $audience]));
                $this->messenger->deliverDue(1000); // marked "never sent", as every message of the demo
                $scene->tally('campaigns');
            });
        }
        $scene->on($scene->ago(0, 9), fn () => $this->crm->saveCampaign($scene->owner, new CrmCampaign, ['name' => 'New Year stock-up', 'channel' => 'sms',
            'body' => 'Start the year right: free delivery on orders above GHS 500 until 10 January.', 'audience' => ['min_spent_minor' => 20000],
            'send_at' => $scene->ago(0, 9)->addDays(10)->toDateTimeString()])); // a draft to show and send
    }

    /** One lead: how far it came depends on how long ago it started. */
    private function lead(DemoScene $scene, array $lead, int $i, int $ago, int $round): void
    {
        [$module, $name, $contact, $wants, $from, $to] = $lead;
        $name .= $round ? [' (2nd branch)', ' (new site)', ' Annex', ' Extension'][($round - 1) % 4] : '';
        $manager = $scene->manager($module);
        $branch = $scene->branches($module)[$i % count($scene->branches($module))];
        $won = $i % 5 < 3;
        $next = fn (stdClass $s, string $what, int $inDays) => $this->crm->logActivity($manager, ['deal_id' => $s->deal->id, 'type' => 'call', 'subject' => $what,
            'due_at' => CarbonImmutable::now()->startOfDay()->addDays($inDays)->setTime(10, 0)->toDateTimeString()]);
        $steps = [
            [0, 11, function (stdClass $s) use ($scene, $manager, $branch, $name, $contact, $wants, $from, $to, $i) {
                $s->lead = $this->crm->saveLead($manager, new CrmLead, ['name' => $contact ?: $name, 'company_name' => $contact ? $name : null, 'phone' => sprintf('0200190%03d', $i + 1), 'branch_id' => $branch->id,
                    'source' => self::HOW[$i % count(self::HOW)], 'interest' => $wants, 'value_minor' => $scene->dice->between(intdiv($from, 500), intdiv($to, 500)) * 50000, 'consents' => ['sms' => true]]);
                $scene->tally('leads');
            }],
            [1, 10, fn (stdClass $s) => $this->crm->logActivity($manager, ['lead_id' => $s->lead->id, 'type' => 'call', 'subject' => 'First call', 'outcome' => 'Interested, wants a price'])],
            [4, 10, function (stdClass $s) use ($manager, $wants, $next) {
                $s->deal = $this->crm->convertLead($manager, $s->lead->fresh(), $wants)['deal'];
                $this->crm->saveDeal($manager, $s->deal, ['expected_close_on' => CarbonImmutable::now()->addDays(21)->toDateString()]);
                $s->call = $next($s, 'Call about the quotation', 3);
            }],
            [7, 11, function (stdClass $s) use ($scene, $module, $branch, $manager) {
                $this->crm->completeActivity($manager, $s->call, 'Asked for a written quotation');
                $quote = $this->crm->quoteForDeal($manager, $s->deal->fresh());
                $lines = array_map(fn (Product $p) => ['product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => (string) $scene->dice->between(1, 8)],
                    $scene->plenty($module, $scene->store($branch), 3, 8));
                if ($lines) {
                    $this->orders->saveQuotation($manager, $quote, ['lines' => $lines]);
                }
            }],
            [13, 15, function (stdClass $s) use ($manager, $next) {
                $last = $this->crm->openStages()->last(); // negotiating
                $s->deal = $this->crm->saveDeal($manager, $s->deal->fresh(), ['stage_id' => $last->id]);
                $s->call = $next($s, 'Agree the price and delivery date', 2);
            }],
            [20, 12, function (stdClass $s) use ($scene, $manager, $won, $i) {
                $this->crm->completeActivity($manager, CrmActivity::findOrFail($s->call->id), $won ? 'Agreed' : 'Not this time');
                $won ? $this->crm->winDeal($manager, $s->deal->fresh(), 'Good price and quick delivery') : $this->crm->loseDeal($manager, $s->deal->fresh(), self::LOST[$i % count(self::LOST)]);
                $scene->tally($won ? 'deals won' : 'deals lost');
            }],
        ];
        if ($i % 7 === 5) { // some go no further
            $steps = [$steps[0], $steps[1], [9, 16, fn (stdClass $s) => $this->crm->loseLead($manager, $s->lead->fresh(), self::LOST[3])]];
        }
        $scene->story($scene->ago($ago, 9), $steps);
    }
}
