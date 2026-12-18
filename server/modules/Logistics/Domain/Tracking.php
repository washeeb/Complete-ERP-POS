<?php

namespace Modules\Logistics\Domain;

use App\Models\Branch;
use App\Models\Tenant;
use App\Support\Money;
use Modules\Logistics\Models\DeliveryJob;

/**
 * What the customer's private link shows: where their delivery is, never the address, the phone number or the code (a
 * link gets forwarded). The rider's place only while this customer is next, and only when it is fresh.
 */
final class Tracking
{
    public const DAYS = 7;

    public static function url(DeliveryJob $job): ?string
    {
        return $job->track_token ? route('delivery.track', $job->track_token) : null;
    }

    public static function find(string $token): ?DeliveryJob
    {
        $job = DeliveryJob::withoutGlobalScopes()->where('track_token', $token)->first();

        return $job && ($job->done_at === null || $job->done_at->gt(now()->subDays(self::DAYS))) && $job->status !== 'cancelled' ? $job : null;
    }

    /** @return array<string, mixed> */
    public static function page(DeliveryJob $job): array
    {
        $tenant = Tenant::findOrFail($job->tenant_id);
        $branch = Branch::findOrFail($job->branch_id);
        $zone = $branch->timezone ?: ($tenant->timezone ?: 'UTC');
        $run = $job->status === 'out' ? $job->run : null;
        $before = $run ? DeliveryJob::where('run_id', $run->id)->where('status', 'out')->where('sequence', '<', $job->sequence)->count() : null;
        $at = fn ($t) => $t?->copy()->setTimezone($zone);
        $when = match (true) {
            $job->slot_start !== null => $at($job->slot_start)->format('D j M, H:i').' to '.$at($job->slot_end)->format('H:i'),
            $job->promised_at !== null => 'by '.$at($job->promised_at)->format('D j M, H:i'),
            default => null,
        };
        $seen = $run && $before === 0 && $run->lat !== null && $run->seen_at?->gt(now()->subMinutes(10));

        return ['number' => $job->source_number ?? $job->number, 'status' => $job->status, 'headline' => match ($job->status) {
            'out' => $before === 0 ? 'You are next' : 'On the way', 'delivered' => 'Delivered', 'failed' => 'We could not deliver', default => 'Getting ready'
        }, 'before' => $before, 'rider' => $run ? strtok($run->rider_name, ' ') : null, 'when' => in_array($job->status, ['waiting', 'planned', 'out'], true) ? $when : null,
            'done' => $job->status === 'delivered' ? $at($job->done_at)->format('D j M, H:i') : null, 'reason' => $job->status === 'failed' ? $job->reason : null,
            'to_pay' => $job->status !== 'delivered' && $job->collect_minor > 0 ? Money::display($job->collect_minor, $tenant->currency_code) : null, 'needs_code' => $job->code !== null && $job->status === 'out',
            'map' => $seen ? "https://www.openstreetmap.org/?mlat={$run->lat}&mlon={$run->lng}#map=15/{$run->lat}/{$run->lng}" : null, 'seen' => $seen ? $at($run->seen_at)->format('H:i') : null,
            'branch' => $branch->name, 'phone' => $branch->phone];
    }
}
