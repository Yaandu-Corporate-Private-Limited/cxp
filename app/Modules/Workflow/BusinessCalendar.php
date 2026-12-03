<?php

namespace App\Modules\Workflow;

use Carbon\CarbonImmutable;
use RuntimeException;

class BusinessCalendar
{
    public function add(CarbonImmutable $from, int $seconds, array $calendar): CarbonImmutable
    {
        if ($seconds === 0) {
            return $from->utc();
        }
        $point = $from->setTimezone($calendar['timezone']);
        for ($day = 0; $day < 4000; $day++) {
            $window = $this->window($point, $calendar);
            if ($window !== null) {
                [$opens, $closes] = $window;
                $start = $point->greaterThan($opens) ? $point : $opens;
                if ($start->lessThan($closes)) {
                    $room = $closes->getTimestamp() - $start->getTimestamp();
                    if ($seconds <= $room) {
                        return CarbonImmutable::createFromTimestampUTC($start->getTimestamp() + $seconds);
                    }
                    $seconds -= $room;
                }
            }
            $point = $point->startOfDay()->addDay();
        }

        throw new RuntimeException('The calendar does not provide enough working time.');
    }

    public function between(CarbonImmutable $from, CarbonImmutable $to, array $calendar): int
    {
        $start = $from->setTimezone($calendar['timezone']);
        $end = $to->setTimezone($calendar['timezone']);
        $seconds = 0;
        for ($day = $start->startOfDay(); $day->lessThan($end); $day = $day->addDay()) {
            $window = $this->window($day, $calendar);
            if ($window !== null) {
                [$opens, $closes] = $window;
                $seconds += max(0, min($end->getTimestamp(), $closes->getTimestamp())
                    - max($start->getTimestamp(), $opens->getTimestamp()));
            }
        }

        return $seconds;
    }

    private function window(CarbonImmutable $day, array $calendar): ?array
    {
        if (in_array($day->toDateString(), $calendar['holidays'], true)) {
            return null;
        }
        $day = $day->startOfDay();
        if ($calendar['hours'] === []) {
            return [$day, $day->addDay()];
        }
        $hours = $calendar['hours'][strtolower(substr($day->englishDayOfWeek, 0, 3))] ?? null;

        return $hours === null ? null : [$day->setTimeFromTimeString($hours['opens']), $day->setTimeFromTimeString($hours['closes'])];
    }
}
