<?php

namespace Modules\Logistics\Domain;

use Modules\Logistics\Models\DeliveryJob;

/**
 * A sensible order for a run's stops, without a paid map service: the place of an address is learned from earlier
 * deliveries there (the rider's phone records it with the proof). Known places go nearest first; an address not seen
 * before goes next to the stops of its own zone. Whoever plans the run can still change the order.
 */
final class RoutePlanner
{
    /**
     * @param  list<DeliveryJob>  $jobs
     * @return array{ids: list<string>, known: int} the order, and how many places were known
     */
    public function order(array $jobs): array
    {
        $at = [];
        foreach ($jobs as $j) {
            $at[$j->id] = $this->placeOf($j);
        }
        $known = array_values(array_filter($jobs, fn ($j) => $at[$j->id] !== null));
        $order = $this->shorten($this->nearestFirst($known, $at), $at);
        foreach ($jobs as $j) {
            if ($at[$j->id] === null) {
                $same = array_keys(array_filter($order, fn ($o) => $j->zone_id !== null && $o->zone_id === $j->zone_id));
                array_splice($order, $same ? max($same) + 1 : count($order), 0, [$j]);
            }
        }

        return ['ids' => array_map(fn ($j) => $j->id, $order), 'known' => count($known)];
    }

    /** @return array{0: float, 1: float}|null where this address was last delivered to, at this branch */
    private function placeOf(DeliveryJob $j): ?array
    {
        $seen = DeliveryJob::where('branch_id', $j->branch_id)->where('status', 'delivered')->whereNotNull('lat')->whereNotNull('lng')
            ->whereRaw('lower(trim(address)) = ?', [mb_strtolower(trim($j->address))])->orderByDesc('done_at')->first(['lat', 'lng']);

        return $seen ? [(float) $seen->lat, (float) $seen->lng] : null;
    }

    /** @param  list<DeliveryJob>  $jobs  the first chosen stays first: whoever plans knows which is urgent */
    private function nearestFirst(array $jobs, array $at): array
    {
        $order = $jobs ? [array_shift($jobs)] : [];
        while ($jobs) {
            $from = $at[end($order)->id];
            usort($jobs, fn ($a, $b) => self::km($from, $at[$a->id]) <=> self::km($from, $at[$b->id]));
            $order[] = array_shift($jobs);
        }

        return $order;
    }

    /** Uncrosses the route: turns a stretch round whenever that makes it shorter (2-opt; runs are a few dozen stops). */
    private function shorten(array $o, array $at): array
    {
        $n = count($o);
        for ($round = 0, $better = true; $better && $round < 20; $round++) {
            $better = false;
            for ($i = 0; $i < $n - 2; $i++) {
                for ($k = $i + 1; $k < $n; $k++) {
                    $d = fn ($a, $b) => self::km($at[$o[$a]->id], $at[$o[$b]->id]);
                    $now = $d($i, $i + 1) + ($k + 1 < $n ? $d($k, $k + 1) : 0);
                    $turned = $d($i, $k) + ($k + 1 < $n ? $d($i + 1, $k + 1) : 0);
                    if ($turned + 0.001 < $now) {
                        array_splice($o, $i + 1, $k - $i, array_reverse(array_slice($o, $i + 1, $k - $i)));
                        $better = true;
                    }
                }
            }
        }

        return $o;
    }

    /** Straight-line distance: good enough to put stops in order. */
    public static function km(array $a, array $b): float
    {
        $r = fn (float $x) => deg2rad($x);
        $h = sin($r($b[0] - $a[0]) / 2) ** 2 + cos($r($a[0])) * cos($r($b[0])) * sin($r($b[1] - $a[1]) / 2) ** 2;

        return 12742 * asin(min(1, sqrt($h)));
    }
}
