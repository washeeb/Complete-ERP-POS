<?php

namespace Modules\Logistics\Domain;

use App\Domain\Demo\DemoMode;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Sync\ReviewQueue;
use App\Models\Device;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Models\FuelLog;
use Throwable;

/**
 * What the rider's phone shows and sends. Only the signed-in rider's own runs, whatever else the person may do in the
 * office. The same work arrives either at once or later from the phone's queue; a second time changes nothing.
 */
final class RiderWork
{
    public const REASONS = ['Nobody home', 'Could not find the address', 'Customer does not answer the phone', 'Customer refused the goods', 'Customer has no money now', 'Customer asked for another day'];

    public function __construct(
        private readonly DeliveryService $deliveries,
        private readonly RunService $runs,
        private readonly ReviewQueue $reviews,
        private readonly FleetService $fleet,
    ) {}

    public function day(Device $device, User $user): array
    {
        $branch = $device->branch;
        $tenant = Tenant::findOrFail($device->tenant_id);
        $runs = DeliveryRun::with('jobs.zone')->where('branch_id', $branch->id)->where('rider_id', $user->id)
            ->where(fn ($q) => $q->whereIn('status', ['planned', 'out', 'back'])->orWhere(fn ($w) => $w->where('status', 'closed')->where('finished_at', '>=', now()->subHours(12))))
            ->orderByRaw("case status when 'out' then 0 when 'planned' then 1 when 'back' then 2 else 3 end")->orderBy('created_at')->limit(30)->get();

        return ['user' => ['id' => $user->id, 'name' => $user->name], 'branch' => ['id' => $branch->id, 'code' => $branch->code, 'name' => $branch->name, 'country' => self::country($tenant)],
            'company' => ['name' => $tenant->name, 'currency' => $tenant->currency_code, 'demo' => DemoMode::on() ? DemoMode::NOTICE : null],
            'methods' => array_map(fn ($k, $v) => ['value' => $k, 'label' => $v], array_keys(DeliveryService::PAID), DeliveryService::PAID), 'reasons' => self::REASONS,
            'vehicles' => DeliveryVehicle::where('branch_id', $branch->id)->whereNull('archived_at')->whereNotIn('fuel', ['none', 'electric'])->orderBy('reg_no')->get()->map(fn ($v) => ['id' => $v->id, 'label' => $v->name ? "{$v->reg_no} ({$v->name})" : $v->reg_no, 'km' => $v->odometer_km])->all(),
            'runs' => $runs->map(fn (DeliveryRun $r) => ['id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'vehicle_no' => $r->vehicle_no, 'note' => $r->status === 'closed' ? null : $r->note,
                'cash_minor' => (int) $r->cash_expected_minor, 'jobs' => $r->jobs->map(fn (DeliveryJob $j) => ['id' => $j->id, 'number' => $j->number, 'status' => $j->status,
                    'name' => $j->contact_name, 'phone' => $j->contact_phone, 'address' => $j->address, 'landmark' => $j->landmark, 'zone' => $j->zone?->name, 'items' => $j->items ?? [],
                    'packages' => $j->packages, 'note' => $j->note, 'promised_at' => $j->promised_at?->toIso8601String(), 'collect_minor' => $j->collect_minor, 'collected_minor' => (int) $j->collected_minor,
                    'paid_method' => $j->paid_method, 'received_by' => $j->received_by, 'reason' => $j->reason,
                    'has_code' => $j->code !== null && $j->code_tries < DeliveryService::CODE_TRIES])->values()->all()])->all()];
    }

    /** @return string accepted, or duplicate when it was already done */
    public function start(Device $device, User $user, string $runId, array $p = []): string
    {
        $run = DeliveryRun::where('branch_id', $device->branch_id)->where('rider_id', $user->id)->find($runId) ?? throw new DomainException('This run is no longer yours. Ask the office.', 'not_found');
        if (in_array($run->status, ['out', 'back', 'closed'], true)) {
            return 'duplicate';
        }
        $this->runs->start(self::actor($device, $user), $run, self::when($p['at'] ?? null));

        return 'accepted';
    }

    /**
     * @param  bool  $late  from the phone's queue: the goods are already with the customer, so a wrong code next to a photo
     *                      or a signature does not undo the delivery; it is kept without the code and a manager looks at it
     */
    public function deliver(Device $device, User $user, string $jobId, array $p, bool $late = false): string
    {
        $job = $this->job($device, $user, $jobId);
        if ($job->status === 'delivered') {
            return 'duplicate';
        }
        $actor = self::actor($device, $user);
        $text = fn (string $k) => is_scalar($p[$k] ?? null) ? (string) $p[$k] : null;
        $data = ['received_by' => $text('received_by'), 'code' => $text('code'), 'photo' => self::picture($text('photo'), 'jpeg'), 'signature' => self::picture($text('signature'), 'png'),
            'paid_method' => $text('paid_method'), 'paid_reference' => mb_substr((string) $text('paid_reference'), 0, 80), 'at' => self::when($p['at'] ?? null)?->toIso8601String()] + self::place($p);
        try {
            $this->deliveries->deliver($actor, $job, $data);
        } catch (DomainException $e) {
            if (! $late || ! in_array($e->errorCode, ['wrong_code', 'code_locked'], true) || (! $data['photo'] && ! $data['signature'])) {
                throw $e;
            }
            $job = $this->deliveries->deliver($actor, $job->fresh(), ['code' => null] + $data);
            DB::transaction(fn () => $this->reviews->add($actor, 'delivery_code', 'delivery_job', $job->id,
                "Delivery {$job->number} to {$job->contact_name}: {$user->name} gave a wrong code while without a signal. Check the photo or signature.", [], $job->branch_id));
        }

        return 'accepted';
    }

    public function fail(Device $device, User $user, string $jobId, array $p): string
    {
        $job = $this->job($device, $user, $jobId);
        if ($job->status === 'failed') {
            return 'duplicate';
        }
        $this->deliveries->fail(self::actor($device, $user), $job, is_scalar($p['reason'] ?? null) ? (string) $p['reason'] : '', ['at' => self::when($p['at'] ?? null)?->toIso8601String()] + self::place($p));

        return 'accepted';
    }

    /** Fuel put in on the way. The phone chose its id, so the same fuel arriving twice is one entry. */
    public function fuel(Device $device, User $user, array $p): string
    {
        if (FuelLog::whereKey($p['id'])->exists()) {
            return 'duplicate';
        }
        $v = DeliveryVehicle::with('branch')->where('branch_id', $device->branch_id)->whereNull('archived_at')->find($p['vehicle_id']) ?? throw new DomainException('This vehicle is not at your branch. Ask the office.', 'not_found');
        $n = fn (string $k) => is_numeric($p[$k] ?? null) ? $p[$k] : 0;
        $this->fleet->fuel(self::actor($device, $user), $v, ['id' => $p['id'], 'litres' => $n('litres'), 'amount_minor' => (int) $n('amount_minor'), 'odometer_km' => (int) $n('odometer_km'),
            'own_money' => (bool) ($p['own_money'] ?? false), 'filled_on' => (self::when($p['at'] ?? null) ?? now())->toDateString()]);

        return 'accepted';
    }

    /**
     * The rider's last place, for the customer who is next (Tracking). Only the newest is kept, only while a run is out,
     * and outside the audit log on purpose: a trail of where a person went is not something to collect.
     */
    public function seen(Device $device, User $user, float $lat, float $lng): void
    {
        DeliveryRun::where('branch_id', $device->branch_id)->where('rider_id', $user->id)->where('status', 'out')
            ->toBase()->update(['lat' => $lat, 'lng' => $lng, 'seen_at' => now()]);
    }

    private function job(Device $device, User $user, string $id): DeliveryJob
    {
        return DeliveryJob::with('run', 'branch')->where('branch_id', $device->branch_id)->whereHas('run', fn ($q) => $q->where('rider_id', $user->id))->find($id)
            ?? throw new DomainException('This delivery is no longer yours. Ask the office.', 'not_found');
    }

    private static function actor(Device $device, User $user): Actor
    {
        return Actor::user($user, 'rider', $device->id);
    }

    /** When it happened on the phone: never in the future, nor older than a week (a phone with a wrong clock). */
    private static function when(mixed $at): ?Carbon
    {
        if (! is_string($at) || $at === '') {
            return null;
        }
        try {
            $t = Carbon::parse($at);
        } catch (Throwable) {
            return null;
        }

        return $t->gt(now()) || $t->lt(now()->subWeek()) ? now() : $t;
    }

    /** @return array{lat?: float, lng?: float} */
    private static function place(array $p): array
    {
        $ok = is_numeric($p['lat'] ?? null) && is_numeric($p['lng'] ?? null) && abs((float) $p['lat']) <= 90 && abs((float) $p['lng']) <= 180;

        return $ok ? ['lat' => (float) $p['lat'], 'lng' => (float) $p['lng']] : [];
    }

    private static function picture(?string $dataUrl, string $type): ?string
    {
        if (! $dataUrl) {
            return null;
        }
        $bytes = preg_match('#^data:image/'.$type.';base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m) && strlen($m[1]) <= 4_000_000 ? base64_decode($m[1], true) : false;
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $info || $info['mime'] !== "image/{$type}") {
            throw new DomainException($type === 'png' ? 'The signature could not be read; sign again.' : 'The photo could not be read; take it again.');
        }

        return $bytes;
    }

    /** For directions: the country's name makes "High Street, Osu" the right one. */
    private static function country(Tenant $tenant): ?string
    {
        $code = (string) ($tenant->country_code ?? '');

        return $code === '' ? null : (class_exists(\Locale::class) ? \Locale::getDisplayRegion('-'.$code, 'en') : $code);
    }
}
