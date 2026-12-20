<?php

namespace App\Domain\Hr;

use App\Domain\Analytics\GhanaHolidays;
use App\Models\PublicHoliday;
use App\Models\Tenant;
use App\Support\TenantContext;

/**
 * The company's public holidays: Ghana's statutory days with a known date, plus and minus what the company changed
 * (Eid when it is announced, a day moved by the government, a day worked as usual).
 */
final class Holidays
{
    /** @return array<string, string> date => name, in order */
    public static function between(string $from, string $to): array
    {
        $out = [];
        if (Tenant::find(app(TenantContext::class)->id())?->country_code === 'GH') {
            for ($y = (int) substr($from, 0, 4); $y <= (int) substr($to, 0, 4); $y++) {
                $out += GhanaHolidays::named($y);
            }
        }
        foreach (PublicHoliday::whereBetween('holiday_date', [$from, $to])->get() as $h) {
            $date = $h->holiday_date->toDateString();
            if ($h->is_holiday) {
                $out[$date] = $h->name;
            } else {
                unset($out[$date]);
            }
        }
        $out = array_filter($out, fn ($d) => $d >= $from && $d <= $to, ARRAY_FILTER_USE_KEY);
        ksort($out);

        return $out;
    }
}
