<?php

namespace Spatie\OpeningHours\Helpers;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Spatie\OpeningHours\Time;

trait DateTimeCopier
{
    protected function copyDateTime(DateTimeInterface $date): DateTimeInterface
    {
        return $date instanceof DateTimeImmutable ? $date : clone $date;
    }

    protected function copyAndModify(DateTimeInterface $date, string $modifier): DateTimeInterface
    {
        return $this->copyDateTime($date)->modify($modifier);
    }

    /**
     * modify('-1 second') changes the clock time, so right after the clock goes forward it returns a later date.
     */
    protected function oneSecondBefore(DateTimeInterface $date): DateTimeInterface
    {
        return $this->copyDateTime($date)->sub(new DateInterval('PT1S'));
    }

    /**
     * A clock time that is skipped when the clock goes forward becomes the first moment after the skipped times,
     * as isOpenAt() compares clock times: a range from 02:30 is open at 03:00 when that comes right after 01:59.
     */
    protected function setClockTime(DateTimeInterface $date, Time $time): DateTimeInterface
    {
        $date = $this->copyDateTime($date)->setTime($time->hours(), $time->minutes());

        if ($time->hours() === 24 || $date->format(Time::TIME_FORMAT) === $time->format()) {
            return $date;
        }

        // The first entry is the state at the begin, and a transition exactly at the end may be left out, so add a second.
        $transitions = $date->getTimezone()->getTransitions($date->getTimestamp() - 86400, $date->getTimestamp() + 1);

        return $transitions && count($transitions) > 1 ? $date->setTimestamp(end($transitions)['ts']) : $date;
    }

    protected function yesterday(DateTimeInterface $date): DateTimeInterface
    {
        return $this->copyAndModify($date, '-1 day');
    }
}
