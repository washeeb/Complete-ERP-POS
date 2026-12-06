<?php

namespace App\Modules\Hooks;

use App\Models\SalesChannel;

/**
 * Orders from a kind of online channel that a module takes in itself (Module::channelIntakes()), for example delivery
 * apps, whose orders become Restaurant bills for the kitchen. WebhookIntake hands it the order already normalised by
 * the channel's connector; a failure is retried, then put up for review.
 */
interface ChannelIntake
{
    public function ingest(SalesChannel $channel, array $order): mixed;
}
