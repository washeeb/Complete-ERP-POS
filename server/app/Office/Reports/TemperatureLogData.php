<?php

namespace App\Office\Reports;

use App\Models\IotAlarm;
use App\Models\IotCheck;
use App\Models\IotDay;
use App\Models\IotSensor;
use App\Office\Rules\IotSensorRules;
use App\Support\Erp;
use Carbon\CarbonImmutable;

/**
 * The figures and filters of TemperatureLog (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's TemperatureLog both use this one copy.
 */
trait TemperatureLogData
{
    public ?string $sensor = null;

    public string $month = '';

    public function mount(): void
    {
        $this->month = preg_match('/^\d{4}-\d{2}$/', $this->month) ? $this->month : now()->format('Y-m');
        $this->sensor ??= array_key_first($this->sensors());
    }

    /** @return array<string, string> */
    public function sensors(): array
    {
        return IotSensorRules::scoped(IotSensor::query())->whereIn('kind', ['fridge', 'cold_room', 'freezer', 'room'])->orderBy('name')->pluck('name', 'id')->all();
    }

    public function data(): ?array
    {
        $s = $this->sensor ? IotSensorRules::scoped(IotSensor::query())->find($this->sensor) : null;
        if (! $s) {
            return null;
        }
        $tz = Erp::user()?->tenant?->timezone ?: 'UTC';
        $from = CarbonImmutable::parse($this->month.'-01', $tz)->startOfMonth();
        $to = $from->endOfMonth();
        $days = IotDay::where('sensor_id', $s->id)->whereBetween('day', [$from->toDateString(), $to->toDateString()])->get()->keyBy(fn ($d) => $d->day->toDateString());
        $checks = IotCheck::where('sensor_id', $s->id)->whereBetween('checked_at', [$from->utc(), $to->utc()])->orderBy('checked_at')->get()
            ->groupBy(fn ($c) => $c->checked_at->timezone($tz)->toDateString());
        $alarms = IotAlarm::where('sensor_id', $s->id)->where('started_at', '<=', $to->utc())
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from->utc()))->orderBy('started_at')->get();
        $rows = [];
        for ($d = $from; $d->lte($to) && $d->lte(now($tz)); $d = $d->addDay()) {
            $key = $d->toDateString();
            $rows[] = ['date' => $d, 'day' => $days[$key] ?? null, 'checks' => $checks[$key] ?? collect()];
        }

        return ['sensor' => $s, 'rows' => $rows, 'alarms' => $alarms, 'tz' => $tz, 'from' => $from,
            'out' => (int) $days->sum('out_minutes'), 'min' => $days->min('min_temp'), 'max' => $days->max('max_temp')];
    }
}
