<?php

namespace Modules\Pharmacy\Domain;

use App\Domain\Channels\OnlineOrderService;
use App\Domain\Demo\DemoCounter;
use App\Domain\Demo\DemoScene;
use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\SalesChannel;
use App\Models\SalesOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Hooks\DemoLife;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use stdClass;

/**
 * The demo's patients: regulars with their conditions, allergies and NHIS cards, whose prescriptions are dispensed at the
 * till with NHIS paying its part, claimed from the NHIA each month and paid about four weeks later. The latest claim is
 * still waiting, and refill reminders are due.
 */
final class PharmacyDemoLife implements DemoLife
{
    /** [conditions, allergies, what they take every month, what else] */
    private const PATIENTS = [['Hypertension', [], 'Amlodipine 10mg Tablets 28s'], ['Type 2 diabetes', ['Penicillin'], 'Metformin 500mg Tablets 28s'], ['Hypertension', [], 'Lisinopril 10mg Tablets 28s'],
        ['Diabetes and hypertension', [], 'Metformin 500mg Tablets 28s'], [null, ['Sulphonamides'], 'Coartem 20/120 Tablets 24s'], [null, [], 'Amoxicillin 500mg Capsules 21s']];

    private const DOCTORS = [['Dr. Akwasi Sarkodie', 'Ridge Polyclinic'], ['Dr. Yaa Agyekum', 'Osu Community Clinic'], ['Dr. Rashid Alhassan', 'Adum Medical Centre']];

    public function __construct(private readonly PharmacyService $pharmacy, private readonly NhisClaims $claims, private readonly RefillReminders $refills, private readonly Settings $settings,
        private readonly OnlineOrderService $orders) {}

    public function open(DemoScene $scene): void
    {
        if (! $scene->has('pharmacy')) {
            return;
        }
        $this->settings->set($scene->owner, 'pharmacy.nhis_at_till', true, 'Sales demo: both pharmacies take NHIS');
        $patients = [];
        foreach (array_slice($scene->customers['pharmacy'], 0, 12) as $i => $customer) {
            [$conditions, $allergies, $medicine] = self::PATIENTS[$i % count(self::PATIENTS)];
            $this->pharmacy->savePatient($scene->owner, $customer, ['date_of_birth' => $scene->start->subYears(28 + $i * 4)->subDays($i * 37)->toDateString(), 'sex' => $i % 2 ? 'male' : 'female',
                'conditions' => $conditions, 'allergies' => $allergies, 'nhis_no' => $i % 4 === 3 ? null : sprintf('DEMO%04d', $i + 1), 'nhis_expires_on' => $scene->until->addMonths(8)->toDateString()]);
            $patients[] = [$customer, $medicine, $i % 4 !== 3];
        }
        foreach ($scene->branches('pharmacy') as $b => $branch) {
            $scene->every(1, 9, function (CarbonImmutable $when, int $n) use ($scene, $branch, $b, $patients) {
                $scene->atTill($branch, fn (DemoCounter $till) => $this->dispense($scene, $till, $patients[($n + $b * 5) % count($patients)], $n + $b), 10);
            });
            $this->claimMonthly($scene, $branch);
        }
        $this->orderedOnline($scene, $patients);
        $scene->on($scene->until->subMinutes(5), fn () => $this->refills->collect(Tenant::findOrFail($scene->owner->tenantId)));
    }

    /** @param array{0: Customer, 1: string, 2: bool} $patient */
    private function dispense(DemoScene $scene, DemoCounter $till, array $patient, int $n): void
    {
        [$customer, $name, $insured] = $patient;
        $medicine = $scene->product('pharmacy', $name);
        if ($scene->onHand($till->warehouse, $medicine->id) < 2) {
            return; // out until Monday's delivery
        }
        [$doctor, $clinic] = self::DOCTORS[$n % count(self::DOCTORS)];
        $item = DemoCounter::item($medicine, 1, line: ['dosage' => 'One tablet each morning with water']);
        $till->sell([$item], ['customer_id' => $customer->id, 'prescription' => ['prescriber_name' => $doctor, 'prescriber_reg_no' => sprintf('MDC/DEMO/%03d', $n % 40 + 1), 'facility' => $clinic,
            'issued_on' => CarbonImmutable::now()->subDay()->toDateString()]], $scene->dice->rand(), $insured && $medicine->nhis_price_minor ? min($item['price'], $medicine->nhis_price_minor) : 0);
        $scene->tally('prescriptions');
    }

    /**
     * Prescriptions sent with online orders: one every twelve days, checked and collected the next day, and one this
     * morning that still waits for the presenter.
     *
     * @param  list<array{0: Customer, 1: string, 2: bool}>  $patients
     */
    private function orderedOnline(DemoScene $scene, array $patients): void
    {
        $branch = $scene->branches('pharmacy')[0];
        $manager = $scene->manager('pharmacy');
        $pharmacist = Actor::user(User::where('username', 'till.'.strtolower($branch->code))->firstOrFail(), 'cli'); // the manager runs the shop, but is no pharmacist
        $order = function (int $n) use ($scene, $branch, $patients): ?SalesOrder {
            [$customer, $name] = $patients[$n % count($patients)];
            $shop = SalesChannel::where('branch_id', $branch->id)->where('type', 'storefront')->first();
            $medicine = $scene->product('pharmacy', $name);
            if (! $shop || $scene->onHand($scene->store($branch), $medicine->id) < 5) {
                return null;
            }
            [$doctor, $clinic] = self::DOCTORS[$n % count(self::DOCTORS)];
            $item = DemoCounter::item($medicine);
            $scene->tally('prescriptions online');

            return $this->orders->ingest($shop, ['external_id' => (string) Str::uuid7(), 'number' => 'WEB-RX'.sprintf('%04d', $n + 1), 'customer' => ['name' => $customer->name, 'phone' => $customer->phone],
                'payment_status' => 'pay_at_pickup', 'lines' => [['product_uom_id' => $item['uom'], 'qty' => '1', 'unit_price_minor' => $item['price']]],
                'files' => [['bytes' => self::paper($doctor, $clinic, $customer->name, $medicine->name), 'mime' => 'image/png', 'name' => 'prescription.png']]])['order'];
        };
        $scene->every(12, 11, fn (CarbonImmutable $when, int $n) => $scene->story($when, [
            [0, 11, fn (stdClass $s) => $s->order = $order($n)],
            [1, 9, fn (stdClass $s) => $s->order && $this->orders->accept($pharmacist, $s->order, ['prescriber_name' => self::DOCTORS[$n % count(self::DOCTORS)][0], 'prescriber_reg_no' => sprintf('MDC/DEMO/%03d', $n + 1),
                'facility' => self::DOCTORS[$n % count(self::DOCTORS)][1], 'issued_on' => CarbonImmutable::now()->subDays(2)->toDateString()])],
            [1, 16, fn (stdClass $s) => $s->order && $this->orders->fulfil($manager, $s->order->fresh('lines'), 'momo', strtoupper(Str::random(10)))],
        ]), 3);
        $scene->on($scene->until->subHours(2), fn () => $order(1000));
    }

    /** A made-up prescription, plainly marked as a sample. */
    private static function paper(string $doctor, string $clinic, string $patient, string $medicine): string
    {
        $font = fn (string $name) => base_path("vendor/dompdf/dompdf/lib/fonts/{$name}.ttf");
        $im = imagecreatetruecolor(900, 1200);
        imagefill($im, 0, 0, imagecolorallocate($im, 252, 250, 244));
        [$ink, $grey, $red] = [imagecolorallocate($im, 28, 45, 90), imagecolorallocate($im, 110, 110, 110), imagecolorallocate($im, 214, 178, 172)];
        imagettftext($im, 90, 35, 170, 900, $red, $font('DejaVuSans-Bold'), 'SAMPLE');
        $y = 110;
        foreach ([[30, 'DejaVuSans-Bold', mb_strtoupper($clinic)], [16, 'DejaVuSans', 'For the sales demo only. Not a real prescription.'], [20, 'DejaVuSans', 'Date: '.CarbonImmutable::now()->subDay()->format('j F Y')],
            [20, 'DejaVuSans', 'Patient: '.$patient], [44, 'DejaVuSerif-Bold', 'Rx'], [22, 'DejaVuSerif-Bold', $medicine], [20, 'DejaVuSans', 'One tablet each morning with water'],
            [20, 'DejaVuSans', 'Quantity: 1 pack'], [22, 'DejaVuSerif-Bold', $doctor]] as [$size, $face, $text]) {
            imagettftext($im, $size, 0, 70, $y, $size === 16 ? $grey : $ink, $font($face), $text);
            $y += $size > 40 ? 90 : 84;
        }
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    /** On the 3rd, last month's NHIS sales are claimed; sent the next day; paid four weeks later, a little of it rejected. */
    private function claimMonthly(DemoScene $scene, Branch $branch): void
    {
        for ($month = $scene->start->startOfMonth()->addMonth(); $month->lte($scene->until); $month = $month->addMonth()) {
            $upTo = $month->subDay()->toDateString();
            $scene->story($month->addDays(2), [
                [0, 10, function (stdClass $s) use ($scene, $branch, $upTo) {
                    $s->claim = $this->claims->prepare($scene->accountant, $branch, $upTo);
                    $scene->tally('NHIS claims');
                }],
                [1, 10, fn (stdClass $s) => $this->claims->submit($scene->accountant, $s->claim, 'NHIA-'.$month->format('ym').'-'.$branch->code)],
                [28, 10, fn (stdClass $s) => $this->claims->settle($scene->accountant, $s->claim->fresh(), (int) (round($s->claim->claimed_minor * 0.96 / 100) * 100),
                    CarbonImmutable::now()->toDateString(), 'bank', 'Two lines without a diagnosis were not paid')],
            ]);
        }
    }
}
