<?php

namespace Modules\Logistics\Domain;

use App\Domain\Branding\Branding;
use App\Domain\Channels\OutboxConsumers;
use App\Domain\Messaging\Messenger;
use App\Models\Branch;
use App\Models\OutboxEvent;
use App\Models\Tenant;
use App\Modules\Hooks\Relay;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryRun;

/**
 * Tells the customer by WhatsApp or SMS: on its way (with their code and the tracking link), delivered, or not delivered.
 * The wording and which of them go out are under Messaging → Templates. Nothing is sent without a provider.
 */
final class CustomerMessages implements Relay
{
    private const SEND = ['delivery_job.sent' => ['delivery_out', 'out'], 'delivery_job.delivered' => ['delivery_done', 'delivered'], 'delivery_job.failed' => ['delivery_failed', 'failed']];

    public function __construct(private readonly OutboxConsumers $consumers, private readonly Messenger $messenger) {}

    public function run(): int
    {
        return $this->consumers->consume('delivery_messages', function (OutboxEvent $e) {
            [$key, $status] = self::SEND[$e->event_type];
            $job = DeliveryJob::withoutGlobalScopes()->find($e->aggregate_id);
            if (! $job || ! $job->contact_phone || $job->status !== $status) {
                return; // it has moved on since: an old message would only confuse
            }
            $tenant = Tenant::findOrFail($job->tenant_id);
            $branch = Branch::withoutGlobalScopes()->find($job->branch_id);
            $run = $job->run_id ? DeliveryRun::withoutGlobalScopes()->find($job->run_id) : null;
            $this->messenger->toCustomer($job->tenant_id, $key, $job->contact_phone, null, ['company' => Branding::nameForBranch($tenant, $job->branch_id), 'branch' => $branch?->name, 'customer' => $job->contact_name,
                'number' => $job->source_number ?? $job->number, 'code' => $job->code, 'rider' => $run ? strtok($run->rider_name, ' ') : '', 'link' => Tracking::url($job),
                'phone' => $branch?->phone, 'reason' => $job->reason, 'received_by' => $job->received_by], $job->number, 'Delivery messages');
        }, 200, fn (OutboxEvent $e) => $e->aggregate_type === 'delivery_job' && isset(self::SEND[$e->event_type]));
    }
}
