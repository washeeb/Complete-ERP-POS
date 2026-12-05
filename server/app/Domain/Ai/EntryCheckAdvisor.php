<?php

namespace App\Domain\Ai;

use App\Domain\Analytics\EntryChecks;
use App\Domain\Support\Actor;
use App\Models\EntryFinding;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * ZionEX Business Intelligence reads the open entry-check findings and says, in plain words, what to look at first
 * and which findings seem to belong together (the same person in several areas, the same day…). The findings come
 * from fixed rules (EntryChecks); the AI only orders and explains them, from the list it is given. Staff names go to a
 * cloud model as [Staff 1], [Staff 2] and are put back in the answer.
 */
final class EntryCheckAdvisor
{
    public const MAX = 40; // findings sent at once: the most serious first

    public function __construct(private readonly AiGateway $gateway) {}

    /** @param  Collection<int, EntryFinding>  $findings */
    public function explain(Actor $actor, Collection $findings, string $currency): string
    {
        if ($findings->isEmpty()) {
            return 'There is nothing to check right now.';
        }
        $provider = $this->gateway->provider($actor->tenantId); // staff names masked for a cloud model (owner 2026-12-04: masked)
        $masker = new Masker($provider->isCloud());
        $lines = $findings->sortBy(fn (EntryFinding $f) => [array_search($f->severity, array_keys(EntryChecks::SEVERITY), true), -$f->occurred_at->timestamp])
            ->take(self::MAX)->values()->map(function (EntryFinding $f, int $i) use ($masker, $currency) {
                $who = $masker->token('Staff', $f->user_name);

                return ($i + 1).'. ['.(EntryChecks::SEVERITY[$f->severity] ?? $f->severity).'] '.(EntryChecks::CHECKS[$f->check][1] ?? $f->check)
                    .' — '.$f->occurred_at->format('D j M').($who ? " — {$who}" : '').' — '.$f->title
                    .($f->amount_minor ? ' ('.Money::display($f->amount_minor, $currency).')' : '').'. '.$f->detail;
            })->all();
        $system = 'You help the owner of a business check entries made in their ERP. You are given findings from fixed rules '
            .'(till shifts short or over, refunds, discounts, voids, stock adjustments and counts, out-of-hours sales, backdated or self-approved entries). '
            .'Use only these findings; never invent figures, people or events. A finding is a reason to look, not proof: never accuse anyone. '
            .'Write in short plain sentences for a shop owner, no jargon. Answer with: one or two sentences on the overall picture; '
            .'"Look first at:" then up to five numbered items, each naming the finding by its number, why it matters and the first thing to do; '
            .'then any pattern linking findings (the same person or branch in several areas, the same day), or say there is none. '
            .'Keep the placeholders like [Staff 1] exactly as written.';
        $reply = $this->gateway->chat($actor, 'entry_checks', $provider, $system,
            [['role' => 'user', 'content' => $masker->mask("Findings to check:\n".implode("\n", $lines))]]);

        return trim($masker->unmask($reply->text)) ?: 'The AI gave no answer. The findings below are still there to check one by one.';
    }
}
