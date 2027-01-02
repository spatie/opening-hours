<?php

namespace Spatie\OpeningHours;

use DateInterval;
use DatePeriod;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Generator;
use Spatie\OpeningHours\Exceptions\Exception;
use Spatie\OpeningHours\Exceptions\InvalidDate;
use Spatie\OpeningHours\Exceptions\InvalidDateRange;
use Spatie\OpeningHours\Exceptions\InvalidDateTimeClass;
use Spatie\OpeningHours\Exceptions\InvalidTimezone;
use Spatie\OpeningHours\Exceptions\MaximumLimitExceeded;
use Spatie\OpeningHours\Exceptions\SearchLimitReached;
use Spatie\OpeningHours\Helpers\Arr;
use Spatie\OpeningHours\Helpers\DataTrait;
use Spatie\OpeningHours\Helpers\DateTimeCopier;
use Spatie\OpeningHours\Helpers\DiffTrait;

class OpeningHours
{
    public const DEFAULT_DAY_LIMIT = 8;

    use DataTrait;
    use DateTimeCopier;
    use DiffTrait;

    public readonly mixed $data;

    /** @var \Spatie\OpeningHours\OpeningHoursForDay[] */
    protected array $openingHours = [];

    /** @var \Spatie\OpeningHours\OpeningHoursForDay[] */
    protected array $exceptions = [];

    /** @var callable[] */
    protected array $filters = [];

    protected ?DateTimeZone $timezone = null;

    protected ?DateTimeZone $outputTimezone = null;

    /** @var bool Allow for overflowing time ranges which overflow into the next day */
    protected bool $overflow = false;

    /** @var int|null Number of days to try before abandoning the search of the next close/open time */
    protected ?int $dayLimit = null;

    /** @var string Class of new date instances used for now, nextOpen, nextClose */
    protected string $dateTimeClass = DateTime::class;

    private function __construct(
        array $data,
        string|DateTimeZone|null $timezone = null,
        string|DateTimeZone|null $outputTimezone = null,
    ) {
        $this->setTimezone($timezone);
        $this->setOutputTimezone($outputTimezone);

        $days = Day::cases();

        $timezones = array_key_exists('timezone', $data) ? $data['timezone'] : [];
        unset($data['timezone']);

        if (! is_array($timezones)) {
            $timezones = ['input' => $timezones];
        }

        if (array_key_exists('input', $timezones)) {
            $this->timezone = $this->parseTimezone($timezones['input']);
        }

        if (array_key_exists('output', $timezones)) {
            $this->outputTimezone = $this->parseTimezone($timezones['output']);
        }

        [$openingHours, $exceptions, $metaData, $filters, $overflow, $dateTimeClass] = $this
            ->parseOpeningHoursAndExceptions($data);

        $this->overflow = $overflow;

        $this->openingHours = array_combine(
            array_map(static fn (Day $day) => $day->value, $days),
            array_map(fn (Day $day) => $this->getOpeningHoursFromStrings($openingHours[$day->value] ?? []), $days),
        );

        $this->setExceptionsFromStrings($exceptions);
        $this->data = $metaData;
        $this->filters = $filters;

        if ($dateTimeClass !== null && ! is_a($dateTimeClass, DateTimeInterface::class, true)) {
            throw InvalidDateTimeClass::forString($dateTimeClass);
        }

        $this->dateTimeClass = $dateTimeClass ?? DateTime::class;
    }

    /**
     * @param  array{
     *             monday?: array<string|array>,
     *             tuesday?: array<string|array>,
     *             wednesday?: array<string|array>,
     *             thursday?: array<string|array>,
     *             friday?: array<string|array>,
     *             saturday?: array<string|array>,
     *             sunday?: array<string|array>,
     *             exceptions?: array<array<string|array>>,
     *             filters?: callable[],
     *             overflow?: bool,
     *             data?: mixed,
     *             dateTimeClass?: class-string,
     *         }                         $data
     * @param  string|DateTimeZone|null  $timezone
     * @param  string|DateTimeZone|null  $outputTimezone
     * @return static
     */
    public static function create(
        array $data,
        string|DateTimeZone|null $timezone = null,
        string|DateTimeZone|null $outputTimezone = null,
    ): self {
        return new static($data, $timezone, $outputTimezone);
    }

    public static function createFromStructuredData(
        array|string $structuredData,
        string|DateTimeZone|null $timezone = null,
        string|DateTimeZone|null $outputTimezone = null,
    ): self {
        return new static(
            array_merge(
                // https://schema.org/OpeningHoursSpecification allows overflow by default
                ['overflow' => true],
                OpeningHoursSpecificationParser::create($structuredData)->getOpeningHours(),
            ),
            $timezone,
            $outputTimezone,
        );
    }

    /**
     * @param  array  $data  hours definition array or sub-array
     * @param  bool  $ignoreData  should ignore data
     * @param  array  $excludedKeys  keys to ignore from parsing
     * @return array
     */
    public static function mergeOverlappingRanges(array $data, bool $ignoreData = true, array $excludedKeys = ['data', 'dateTimeClass', 'filters', 'overflow']): array
    {
        $result = [];
        /** @var array<string, TimeRange[][]> $groups Ranges that overlap or touch, by data */
        $groups = [];

        foreach (static::filterHours($data, $excludedKeys) as $key => [$value, $data]) {
            $dataString = $ignoreData ? '' : json_encode($data);

            $value = is_array($value)
                ? static::mergeOverlappingRanges($value, $ignoreData)
                : (is_string($value) ? TimeRange::fromString($value, $data) : $value);

            if ($value instanceof TimeRange) {
                $connected = [];
                $separate = [];

                foreach (($groups[$dataString] ?? []) as $group) {
                    foreach ($group as $range) {
                        if ($value->format() === $range->format() || $value->overlaps($range) || $range->overlaps($value)) {
                            array_push($connected, ...$group);

                            continue 2;
                        }
                    }

                    $separate[] = $group;
                }

                $groups[$dataString] = [...$separate, [...$connected, $value]];

                continue;
            }

            $result[$key] = $value;
        }

        foreach ($groups as $groupsWithSameData) {
            foreach ($groupsWithSameData as $group) {
                array_push($result, ...static::mergeConnectedRanges($group));
            }
        }

        return $result;
    }

    /**
     * Merge ranges that all overlap or touch. When they cover 24 hours or more, one range can't hold them
     * (00:00-20:00 and 18:00-02:00 would become 00:00-02:00), so the overnight range is kept on its own.
     *
     * @param  non-empty-list<TimeRange>  $ranges
     * @return non-empty-list<TimeRange>
     */
    private static function mergeConnectedRanges(array $ranges): array
    {
        $data = $ranges[count($ranges) - 1]->data;
        $merged = TimeRange::fromList($ranges, $data);
        $overnight = null;

        foreach ($ranges as $range) {
            if ($range->overflowsNextDay() && ($overnight === null || $range->end()->isAfter($overnight->end()))) {
                $overnight = $range;
            }
        }

        if ($overnight === null || $merged->overflowsNextDay()) {
            return [$merged];
        }

        return [
            TimeRange::fromString($merged->start()->format().'-'.$overnight->start()->format(), $data),
            $overnight,
        ];
    }

    /**
     * @param  array{
     *             monday?: array<string|array>,
     *             tuesday?: array<string|array>,
     *             wednesday?: array<string|array>,
     *             thursday?: array<string|array>,
     *             friday?: array<string|array>,
     *             saturday?: array<string|array>,
     *             sunday?: array<string|array>,
     *             exceptions?: array<array<string|array>>,
     *             filters?: callable[],
     *             overflow?: bool,
     *         }                         $data
     * @param  string|DateTimeZone|null  $timezone
     * @param  string|DateTimeZone|null  $outputTimezone
     * @param  bool  $ignoreData
     * @return static
     */
    public static function createAndMergeOverlappingRanges(array $data, $timezone = null, $outputTimezone = null, bool $ignoreData = true): self
    {
        $options = array_intersect_key($data, array_flip(['data', 'dateTimeClass', 'filters', 'overflow', 'timezone']));
        $ranges = static::mergeOverlappingRanges(array_diff_key($data, $options), $ignoreData);

        return static::create($ranges + $options, $timezone, $outputTimezone);
    }

    /**
     * @param  array  $data
     * @return bool
     */
    public static function isValid(array $data): bool
    {
        try {
            static::create($data);

            return true;
        } catch (Exception) {
            return false;
        }
    }

    /**
     * Set the number of days to try before abandoning the search of the next close/open time.
     *
     * @param  int  $dayLimit  number of days
     * @return $this
     */
    public function setDayLimit(int $dayLimit): self
    {
        $this->dayLimit = $dayLimit;

        return $this;
    }

    /**
     * Get the number of days to try before abandoning the search of the next close/open time.
     *
     * @return int
     */
    public function getDayLimit(): int
    {
        return $this->dayLimit ?: static::DEFAULT_DAY_LIMIT;
    }

    public function getFilters(): array
    {
        return $this->filters;
    }

    public function forWeek(): array
    {
        return $this->openingHours;
    }

    public function forWeekCombined(): array
    {
        $equalDays = [];
        $allOpeningHours = $this->openingHours;
        $uniqueOpeningHours = array_unique($allOpeningHours);
        $nonUniqueOpeningHours = $allOpeningHours;

        foreach ($uniqueOpeningHours as $day => $value) {
            $equalDays[$day] = ['days' => [$day], 'opening_hours' => $value];
            unset($nonUniqueOpeningHours[$day]);
        }

        foreach ($uniqueOpeningHours as $uniqueDay => $uniqueValue) {
            foreach ($nonUniqueOpeningHours as $nonUniqueDay => $nonUniqueValue) {
                if ((string) $uniqueValue === (string) $nonUniqueValue) {
                    $equalDays[$uniqueDay]['days'][] = $nonUniqueDay;
                }
            }
        }

        return $equalDays;
    }

    public function forWeekConsecutiveDays(): array
    {
        $concatenatedDays = [];
        $allOpeningHours = $this->openingHours;

        foreach ($allOpeningHours as $day => $value) {
            $previousDay = end($concatenatedDays);

            if ($previousDay && (string) $previousDay['opening_hours'] === (string) $value) {
                $key = key($concatenatedDays);
                $concatenatedDays[$key]['days'][] = $day;

                continue;
            }

            $concatenatedDays[$day] = [
                'opening_hours' => $value,
                'days' => [$day],
            ];
        }

        return $concatenatedDays;
    }

    public function forDay(Day|string $day): OpeningHoursForDay
    {
        return $this->openingHours[$this->normalizeDayName($day)];
    }

    public function forDate(DateTimeInterface $date): OpeningHoursForDay
    {
        $date = $this->applyTimezone($date);

        foreach ($this->filters as $filter) {
            $result = $filter($date);

            if (is_array($result)) {
                return OpeningHoursForDay::fromStrings($result);
            }
        }

        return $this->exceptions[$date->format('Y-m-d')]
            ?? $this->exceptions[$date->format('m-d')]
            ?? $this->forDay(Day::onDateTime($date));
    }

    /**
     * @param  DateTimeInterface  $date
     * @return TimeRange[]
     */
    public function forDateTime(DateTimeInterface $date): array
    {
        $date = $this->applyTimezone($date);

        return array_merge(
            iterator_to_array($this->forDate(
                $this->yesterday($date),
            )->forNightTime(Time::fromDateTime($date))),
            iterator_to_array($this->forDate($date)->forTime(Time::fromDateTime($date))),
        );
    }

    public function exceptions(): array
    {
        return $this->exceptions;
    }

    public function isOpenOn(string $day): bool
    {
        if (preg_match('/^(?:(\d+)-)?(\d{1,2})-(\d{1,2})$/', $day, $match)) {
            [, $year, $month, $day] = $match;
            $year = $year ?: date('Y');

            return count($this->forDate(new DateTimeImmutable("$year-$month-$day", $this->timezone))) > 0;
        }

        return count($this->forDay($day)) > 0;
    }

    public function isClosedOn(string $day): bool
    {
        return ! $this->isOpenOn($day);
    }

    public function isOpenAt(DateTimeInterface $dateTime): bool
    {
        $dateTime = $this->applyTimezone($dateTime);

        if ($this->overflow) {
            $dateTimeMinus1Day = $this->yesterday($dateTime);
            $openingHoursForDayBefore = $this->forDate($dateTimeMinus1Day);

            if ($openingHoursForDayBefore->isOpenAtNight(PreciseTime::fromDateTime($dateTimeMinus1Day))) {
                return true;
            }
        }

        $openingHoursForDay = $this->forDate($dateTime);

        return $openingHoursForDay->isOpenAt(PreciseTime::fromDateTime($dateTime));
    }

    public function isClosedAt(DateTimeInterface $dateTime): bool
    {
        return ! $this->isOpenAt($dateTime);
    }

    public function isOpen(): bool
    {
        return $this->isOpenAt(new $this->dateTimeClass());
    }

    public function isClosed(): bool
    {
        return $this->isClosedAt(new $this->dateTimeClass());
    }

    public function currentOpenRange(DateTimeInterface $dateTime): ?DateTimeRange
    {
        $dateTime = $this->applyTimezone($dateTime);
        $list = $this->forDateTime($dateTime);
        $range = end($list);

        return $range ? DateTimeRange::fromTimeRange($dateTime, $range) : null;
    }

    public function currentOpenRangeStart(DateTimeInterface $dateTime): ?DateTimeInterface
    {
        $outputTimezone = $this->getOutputTimezone($dateTime);
        $dateTime = $this->applyTimezone($dateTime);
        /** @var TimeRange $range */
        $range = $this->currentOpenRange($dateTime);

        if (! $range) {
            return null;
        }

        $dateTime = $this->copyDateTime($dateTime);

        $nextDateTime = $range->start()->toDateTime();

        if ($range->overflowsNextDay() && $nextDateTime->format('Hi') > $dateTime->format('Hi')) {
            $dateTime = $dateTime->modify('-1 day');
        }

        return $this->getDateWithTimezone(
            $this->setClockTime($dateTime, $range->start()),
            $outputTimezone
        );
    }

    public function currentOpenRangeEnd(DateTimeInterface $dateTime): ?DateTimeInterface
    {
        $outputTimezone = $this->getOutputTimezone($dateTime);
        $dateTime = $this->applyTimezone($dateTime);
        /** @var TimeRange $range */
        $range = $this->currentOpenRange($dateTime);

        if (! $range) {
            return null;
        }

        $dateTime = $this->copyDateTime($dateTime);
        $end = $range->end();

        if ($end->hours() >= 24) {
            return $this->getDateWithTimezone(
                $dateTime->modify('+1 day')->setTime(0, 0, 0),
                $outputTimezone
            );
        }

        $nextDateTime = $end->toDateTime();

        if ($range->overflowsNextDay() && $nextDateTime->format('Hi') < $dateTime->format('Hi')) {
            $dateTime = $dateTime->modify('+1 day');
        }

        return $this->getDateWithTimezone(
            $this->setClockTime($dateTime, $end),
            $outputTimezone
        );
    }

    public function nextOpen(
        ?DateTimeInterface $dateTime = null,
        ?DateTimeInterface $searchUntil = null,
        ?DateTimeInterface $cap = null
    ): DateTimeInterface {
        return $this->skipTouchingRanges(
            fn (?DateTimeInterface $from) => $this->findNextOpen($from, $searchUntil, $cap),
            $dateTime,
            $searchUntil,
            $cap,
            open: true,
            backward: false
        );
    }

    public function nextClose(
        ?DateTimeInterface $dateTime = null,
        ?DateTimeInterface $searchUntil = null,
        ?DateTimeInterface $cap = null
    ): DateTimeInterface {
        return $this->skipTouchingRanges(
            fn (?DateTimeInterface $from) => $this->findNextClose($from, $searchUntil, $cap),
            $dateTime,
            $searchUntil,
            $cap,
            open: false,
            backward: false
        );
    }

    public function previousOpen(
        DateTimeInterface $dateTime,
        ?DateTimeInterface $searchUntil = null,
        ?DateTimeInterface $cap = null
    ): DateTimeInterface {
        return $this->skipTouchingRanges(
            fn (DateTimeInterface $from) => $this->findPreviousOpen($from, $searchUntil, $cap),
            $dateTime,
            $searchUntil,
            $cap,
            open: true,
            backward: true
        );
    }

    public function previousClose(
        DateTimeInterface $dateTime,
        ?DateTimeInterface $searchUntil = null,
        ?DateTimeInterface $cap = null
    ): DateTimeInterface {
        return $this->skipTouchingRanges(
            fn (DateTimeInterface $from) => $this->findPreviousClose($from, $searchUntil, $cap),
            $dateTime,
            $searchUntil,
            $cap,
            open: false,
            backward: true
        );
    }

    /**
     * Where two ranges touch (08:00-12:00 and 12:00-18:00, or a night range ending where the next
     * day's first range starts), nothing opens or closes, so keep searching from there.
     */
    protected function skipTouchingRanges(
        callable $search,
        ?DateTimeInterface $dateTime,
        ?DateTimeInterface $searchUntil,
        ?DateTimeInterface $cap,
        bool $open,
        bool $backward
    ): DateTimeInterface {
        $outputTimezone = $this->getOutputTimezone($dateTime);
        $dateTime ??= new $this->dateTimeClass();
        $scheduleTimezone = $this->applyTimezone($dateTime)->getTimezone();
        $limit = $this->copyAndModify(
            $this->applyTimezone($dateTime),
            ($backward ? '-' : '+').$this->getDayLimit().' days'
        );
        $limit = $backward ? $limit->setTime(0, 0) : $limit->setTime(23, 59, 59, 999999);
        $found = $search($dateTime);

        while (true) {
            if ($cap && ($backward ? $found <= $cap : $found >= $cap)) {
                return $cap;
            }

            if ($searchUntil && ($backward ? $found < $searchUntil : $found > $searchUntil)) {
                throw SearchLimitReached::forDate($searchUntil);
            }

            if ($backward ? $found < $limit : $found > $limit) {
                throw MaximumLimitExceeded::forString(
                    'No '.($open ? 'open' : 'close').' date/time found in the '.($backward ? 'previous' : 'next').' '.
                    $this->getDayLimit().' days, use $openingHours->setDayLimit() to increase the limit.'
                );
            }

            $scheduleDate = $this->getDateWithTimezone($found, $scheduleTimezone);

            if (! $this->isOpenAt($open ? $this->oneSecondBefore($scheduleDate) : $scheduleDate)) {
                return $this->getDateWithTimezone($found, $outputTimezone);
            }

            $found = $search($backward ? $this->oneSecondBefore($scheduleDate) : $scheduleDate);
        }
    }

    protected function findNextOpen(
        ?DateTimeInterface $dateTime = null,
        ?DateTimeInterface $searchUntil = null,
        ?DateTimeInterface $cap = null
    ): DateTimeInterface {
        $outputTimezone = $this->getOutputTimezone($dateTime);
        $dateTime = $this->applyTimezone($dateTime ?? new $this->dateTimeClass());
        $dateTime = $this->copyDateTime($dateTime);
        $openingHoursForDay = $this->forDate($dateTime);
        $nextOpen = $openingHoursForDay->nextOpen(PreciseTime::fromDateTime($dateTime));
        $tries = $this->getDayLimit();

        while (! $nextOpen || $nextOpen->hours() >= 24) {
            if (--$tries < 0) {
                throw MaximumLimitExceeded::forString(
                    'No open date/time found in the next '.$this->getDayLimit().' days,'.
                    ' use $openingHours->setDayLimit() to increase the limit.'
                );
            }

            $dateTime = $dateTime
                ->modify('+1 day')
                ->setTime(0, 0, 0);

            if ($this->isOpenAt($dateTime) && ! $openingHoursForDay->isOpenAtTheEndOfTheDay()) {
                return $this->getDateWithTimezone($dateTime, $outputTimezone);
            }

            if ($cap && $dateTime > $cap) {
                return $cap;
            }

            if ($searchUntil && $dateTime > $searchUntil) {
                throw SearchLimitReached::forDate($searchUntil);
            }

            $openingHoursForDay = $this->forDate($dateTime);

            $nextOpen = $openingHoursForDay->nextOpen(PreciseTime::fromDateTime($dateTime));
        }

        if ($dateTime->format(TimeDataContainer::TIME_FORMAT) === TimeDataContainer::MIDNIGHT &&
            $this->isOpenAt($this->oneSecondBefore($dateTime))
        ) {
            return $this->getDateWithTimezone(
                $this->findNextOpen($dateTime->modify('+1 second'), $searchUntil, $cap),
                $outputTimezone
            );
        }

        return $this->getDateWithTimezone(
            $this->setClockTime($dateTime, $nextOpen),
            $outputTimezone
        );
    }

    protected function findNextClose(
        ?DateTimeInterface $dateTime = null,
        ?DateTimeInterface $searchUntil = null,
        ?DateTimeInterface $cap = null
    ): DateTimeInterface {
        $outputTimezone = $this->getOutputTimezone($dateTime);
        $dateTime = $this->applyTimezone($dateTime ?? new $this->dateTimeClass());
        $dateTime = $this->copyDateTime($dateTime);
        $openRangeEnd = $this->currentOpenRange($dateTime)?->end();

        if ($openRangeEnd && $openRangeEnd->hours() < 24) {
            return $this->getDateWithTimezone(
                $openRangeEnd->date() ?? $this->setClockTime($dateTime, $openRangeEnd),
                $outputTimezone
            );
        }

        $nextClose = null;

        if ($this->overflow) {
            $dateTimeMinus1Day = $this->yesterday($dateTime);
            $openingHoursForDayBefore = $this->forDate($dateTimeMinus1Day);

            if ($openingHoursForDayBefore->isOpenAtNight(PreciseTime::fromDateTime($dateTimeMinus1Day))) {
                $nextClose = $openingHoursForDayBefore->nextClose(PreciseTime::fromDateTime($dateTime));
            }
        }

        $openingHoursForDay = $this->forDate($dateTime);

        if (! $nextClose) {
            $nextClose = $openingHoursForDay->nextClose(PreciseTime::fromDateTime($dateTime));

            if (
                $nextClose
                && $nextClose->hours() < 24
                && (
                    $nextClose->format('Gi') < $dateTime->format('Gi')
                    || (
                        $this->isClosedAt($dateTime)
                        // nextOpen() answers in the output timezone, $nextClose is in the timezone of $dateTime
                        && $this->getDateWithTimezone($this->nextOpen($dateTime), $dateTime->getTimezone())->format('Gi') > $nextClose->format('Gi')
                    )
                )
            ) {
                $dateTime = $dateTime->modify('+1 day');
            }
        }

        $tries = $this->getDayLimit();

        while (! $nextClose || $nextClose->hours() >= 24) {
            if (--$tries < 0) {
                throw MaximumLimitExceeded::forString(
                    'No close date/time found in the next '.$this->getDayLimit().' days,'.
                    ' use $openingHours->setDayLimit() to increase the limit.'
                );
            }

            $dateTime = $dateTime
                ->modify('+1 day')
                ->setTime(0, 0, 0);

            if ($this->isClosedAt($dateTime) && $openingHoursForDay->isOpenAtTheEndOfTheDay()) {
                return $this->getDateWithTimezone($dateTime, $outputTimezone);
            }

            if ($cap && $dateTime > $cap) {
                return $cap;
            }

            if ($searchUntil && $dateTime > $searchUntil) {
                throw SearchLimitReached::forDate($searchUntil);
            }

            $openingHoursForDay = $this->forDate($dateTime);

            $nextCloseRange = $openingHoursForDay->nextCloseRange(PreciseTime::fromDateTime($dateTime));
            $nextClose = $nextCloseRange?->end();

            if ($nextCloseRange?->overflowsNextDay()) {
                $dateTime = $dateTime->modify('+1 day');
            }
        }

        return $this->getDateWithTimezone(
            $this->setClockTime($dateTime, $nextClose),
            $outputTimezone
        );
    }

    protected function findPreviousOpen(
        DateTimeInterface $dateTime,
        ?DateTimeInterface $searchUntil = null,
        ?DateTimeInterface $cap = null
    ): DateTimeInterface {
        $outputTimezone = $this->getOutputTimezone($dateTime);
        $dateTime = $this->copyDateTime($this->applyTimezone($dateTime));
        $searchFrom = $this->copyDateTime($dateTime);
        $openingHoursForDay = $this->forDate($dateTime);
        $previousOpen = $openingHoursForDay->previousOpen(PreciseTime::fromDateTime($dateTime));
        $tries = $this->getDayLimit();

        while (! $previousOpen || ($previousOpen->hours() === 0 && $previousOpen->minutes() === 0)) {
            if (--$tries < 0) {
                throw MaximumLimitExceeded::forString(
                    'No open date/time found in the previous '.$this->getDayLimit().' days,'.
                    ' use $openingHours->setDayLimit() to increase the limit.'
                );
            }

            $midnight = $dateTime->setTime(0, 0, 0);
            $dateTime = $this->oneSecondBefore($midnight);

            $openingHoursForDay = $this->forDate($dateTime);

            if ($midnight < $searchFrom && $this->isOpenAt($midnight) && ! $openingHoursForDay->isOpenAtTheEndOfTheDay()) {
                return $this->getDateWithTimezone($midnight, $outputTimezone);
            }

            if ($cap && $dateTime < $cap) {
                return $cap;
            }

            if ($searchUntil && $dateTime < $searchUntil) {
                throw SearchLimitReached::forDate($searchUntil);
            }

            $previousOpen = $openingHoursForDay->previousOpen(PreciseTime::fromDateTime($dateTime));
        }

        return $this->getDateWithTimezone(
            $this->setClockTime($dateTime, $previousOpen),
            $outputTimezone
        );
    }

    protected function findPreviousClose(
        DateTimeInterface $dateTime,
        ?DateTimeInterface $searchUntil = null,
        ?DateTimeInterface $cap = null
    ): DateTimeInterface {
        $outputTimezone = $this->getOutputTimezone($dateTime);
        $dateTime = $this->copyDateTime($this->applyTimezone($dateTime));
        $searchFrom = $this->copyDateTime($dateTime);
        $previousClose = $this->previousCloseOnDay($dateTime);

        $tries = $this->getDayLimit();

        while (! $previousClose || ($previousClose->hours() === 0 && $previousClose->minutes() === 0)) {
            if (--$tries < 0) {
                throw MaximumLimitExceeded::forString(
                    'No close date/time found in the previous '.$this->getDayLimit().' days,'.
                    ' use $openingHours->setDayLimit() to increase the limit.'
                );
            }

            $midnight = $dateTime->setTime(0, 0, 0);
            $dateTime = $this->oneSecondBefore($midnight);
            $openingHoursForDay = $this->forDate($dateTime);

            if ($midnight < $searchFrom && $this->isClosedAt($midnight) && $openingHoursForDay->isOpenAtTheEndOfTheDay()) {
                return $this->getDateWithTimezone($midnight, $outputTimezone);
            }

            if ($cap && $dateTime < $cap) {
                return $cap;
            }

            if ($searchUntil && $dateTime < $searchUntil) {
                throw SearchLimitReached::forDate($searchUntil);
            }

            $previousClose = $this->previousCloseOnDay($dateTime);
        }

        return $this->getDateWithTimezone(
            $this->setClockTime($dateTime, $previousClose),
            $outputTimezone
        );
    }

    /**
     * Latest close before the time of $dateTime that happens on the same date: the end of a range of that
     * date, or the end of an overflowing range that started the day before.
     */
    private function previousCloseOnDay(DateTimeInterface $dateTime): ?Time
    {
        $time = PreciseTime::fromDateTime($dateTime);

        if (! $this->overflow) {
            return $this->forDate($dateTime)->previousClose($time);
        }

        $sameDayClose = $this->forDate($dateTime)->previousCloseEndingOnSameDay($time);
        $overnightClose = $this->forDate($this->yesterday($dateTime))->previousCloseEndingOnNextDay($time);

        return $overnightClose && (! $sameDayClose || $overnightClose->isAfter($sameDayClose))
            ? $overnightClose
            : $sameDayClose;
    }

    public function regularClosingDays(): array
    {
        return array_keys($this->filter(
            static fn (OpeningHoursForDay $openingHoursForDay) => $openingHoursForDay->isEmpty(),
        ));
    }

    public function regularClosingDaysISO(): array
    {
        return array_map(
            static fn (string $dayName) => Day::from($dayName)->toISO(),
            $this->regularClosingDays(),
        );
    }

    /**
     * Returns the dates of the exceptions without opening hours, recurring ones in the current year.
     *
     * @return DateTime[]
     */
    public function exceptionalClosingDates(): array
    {
        $closedExceptions = $this->filterExceptions(
            static fn (OpeningHoursForDay $openingHoursForDay) => $openingHoursForDay->isEmpty(),
        );
        $year = date('Y');
        $dates = [];

        foreach (array_keys($closedExceptions) as $day) {
            // Recurring exceptions such as `12-25` have no year, use the current one like isOpenOn() does
            $day = strlen($day) === 5 ? "$year-$day" : $day;
            $date = DateTime::createFromFormat('Y-m-d', $day);

            // The recurring `02-29` does not exist in every year
            if ($date->format('Y-m-d') === $day) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    public function setTimezone(string|DateTimeZone|null $timezone): void
    {
        $this->timezone = $this->parseTimezone($timezone);
    }

    public function setOutputTimezone(string|DateTimeZone|null $timezone): void
    {
        $this->outputTimezone = $this->parseTimezone($timezone);
    }

    protected function parseOpeningHoursAndExceptions(array $data): array
    {
        $dateTimeClass = Arr::pull($data, 'dateTimeClass', null);
        $metaData = Arr::pull($data, 'data', null);
        $overflow = (bool) Arr::pull($data, 'overflow', false);
        [$exceptions, $filters] = $this->parseExceptions(
            Arr::pull($data, 'exceptions', []),
            Arr::pull($data, 'filters', []),
        );
        $openingHours = $this->parseDaysOfWeeks($data);

        return [$openingHours, $exceptions, $metaData, $filters, $overflow, $dateTimeClass];
    }

    protected function parseExceptions(array $data, array $filters): array
    {
        $exceptions = [];

        foreach ($data as $key => $exception) {
            if (is_callable($exception)) {
                $filters[] = $exception;

                continue;
            }

            foreach ($this->readDatesRange($key) as $date) {
                if (isset($exceptions[$date])) {
                    throw InvalidDateRange::invalidDateRange($key, $date);
                }

                $exceptions[$date] = $exception;
            }
        }

        return [$exceptions, $filters];
    }

    protected function parseDaysOfWeeks(array $data): array
    {
        $openingHours = [];

        foreach ($data as $dayKey => $openingHoursData) {
            foreach ($this->readDatesRange($dayKey) as $rawDay) {
                $day = $this->normalizeDayName($rawDay);

                if (isset($openingHours[$day])) {
                    throw InvalidDateRange::invalidDateRange($dayKey, $day);
                }

                $openingHours[$day] = $openingHoursData;
            }
        }

        return $openingHours;
    }

    protected function readDatesRange(Day|string $key): iterable
    {
        if ($key instanceof Day) {
            return [$key->value];
        }

        $toChunks = preg_split('/\sto\s/', $key, 2);

        if (count($toChunks) === 2) {
            return $this->daysBetween(trim($toChunks[0]), trim($toChunks[1]));
        }

        $dashChunks = explode('-', $key);
        $chunksCount = count($dashChunks);
        $firstChunk = trim($dashChunks[0]);

        if ($chunksCount === 2 && preg_match('/^[A-Za-z]+$/', $firstChunk)) {
            return $this->daysBetween($firstChunk, trim($dashChunks[1]));
        }

        if ($chunksCount >= 4) {
            $middle = ceil($chunksCount / 2);

            return $this->daysBetween(
                trim(implode('-', array_slice($dashChunks, 0, $middle))),
                trim(implode('-', array_slice($dashChunks, $middle))),
            );
        }

        return [$key];
    }

    /** @return Generator<string> */
    protected function daysBetween(string $start, string $end): Generator
    {
        $count = count(explode('-', $start));

        if ($count === 2) {
            // Use an arbitrary leap year
            $start = "2024-$start";
            $end = "2024-$end";
        }

        $startDate = new DateTimeImmutable($start);
        $endDate = $startDate->modify($end)->modify('+12 hours');

        if ($count === 2 && $endDate < $startDate) {
            // A recurring range such as `12-24 to 01-02` runs over the new year
            yield from $this->daysBetween(substr($start, 5), '12-31');
            yield from $this->daysBetween('01-01', substr($end, 5));

            return;
        }

        $format = [
            2 => 'm-d',
            3 => 'Y-m-d',
        ][$count] ?? 'l';

        foreach (new DatePeriod($startDate, new DateInterval('P1D'), $endDate) as $date) {
            yield $date->format($format);
        }
    }

    protected function getOpeningHoursFromStrings(array $openingHours): OpeningHoursForDay
    {
        $data = $openingHours['data'] ?? null;
        unset($openingHours['data']);

        return OpeningHoursForDay::fromStrings($openingHours, $data);
    }

    protected function setExceptionsFromStrings(array $exceptions): void
    {
        if ($exceptions === []) {
            return;
        }

        if (! $this->dayLimit) {
            $this->dayLimit = 366;
        }

        $this->exceptions = Arr::map($exceptions, static function (array $openingHours, string $date) {
            // Parse in an arbitrary leap year so the recurring `02-29` stays valid whatever the current year is
            $recurring = DateTime::createFromFormat('Y-m-d', "2024-$date");

            if ($recurring === false || $recurring->format('Y-m-d') !== "2024-$date") {
                $dateTime = DateTime::createFromFormat('Y-m-d', $date);

                if ($dateTime === false || $dateTime->format('Y-m-d') !== $date) {
                    throw InvalidDate::invalidDate($date);
                }
            }

            return OpeningHoursForDay::fromStrings($openingHours);
        });
    }

    protected function normalizeDayName(Day|string $day): string
    {
        return (is_string($day) ? Day::fromName($day) : $day)->value;
    }

    protected function applyTimezone(DateTimeInterface $date): DateTimeInterface
    {
        return $this->getDateWithTimezone($date, $this->timezone);
    }

    protected function getDateWithTimezone(DateTimeInterface $date, ?DateTimeZone $timezone): DateTimeInterface
    {
        if ($timezone) {
            if ($date instanceof DateTime) {
                $date = clone $date;
            }

            $date = $date->setTimezone($timezone);
        }

        return $date;
    }

    /**
     * Returns opening hours for the days that match a given condition as an array.
     *
     * @return OpeningHoursForDay[]
     */
    public function filter(callable $callback): array
    {
        return Arr::filter($this->openingHours, $callback);
    }

    public function map(callable $callback): array
    {
        return Arr::map($this->openingHours, $callback);
    }

    public function flatMap(callable $callback): array
    {
        return Arr::flatMap($this->openingHours, $callback);
    }

    /**
     * Returns opening hours for the exceptions that match a given condition as an array.
     *
     * @return OpeningHoursForDay[]
     */
    public function filterExceptions(callable $callback): array
    {
        return Arr::filter($this->exceptions, $callback);
    }

    /** Checks that all exceptions match a given condition */
    public function everyExceptions(callable $callback): bool
    {
        return $this->filterExceptions(
            static fn (OpeningHoursForDay $day) => ! $callback($day),
        ) === [];
    }

    public function mapExceptions(callable $callback): array
    {
        return Arr::map($this->exceptions, $callback);
    }

    public function flatMapExceptions(callable $callback): array
    {
        return Arr::flatMap($this->exceptions, $callback);
    }

    /** Checks that opening hours for every day of the week matches a given condition */
    public function every(callable $callback): bool
    {
        return $this->filter(
            static fn (OpeningHoursForDay $day) => ! $callback($day),
        ) === [];
    }

    public function asStructuredData(
        string $format = TimeDataContainer::TIME_FORMAT,
        DateTimeZone|string|null $timezone = null,
    ): array {
        $regularHours = $this->flatMap(
            static fn (OpeningHoursForDay $openingHoursForDay, string $day) => $openingHoursForDay->map(
                static fn (TimeRange $timeRange) => [
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => ucfirst($day),
                    'opens' => $timeRange->start()->format($format, $timezone),
                    'closes' => $timeRange->end()->format($format, $timezone),
                ],
            ),
        );

        $exceptions = $this->flatMapExceptions(
            static function (OpeningHoursForDay $openingHoursForDay, string $date) use ($format, $timezone) {
                if ($openingHoursForDay->isEmpty()) {
                    $zero = Time::fromString(TimeDataContainer::MIDNIGHT)->format($format, $timezone);

                    return [[
                        '@type' => 'OpeningHoursSpecification',
                        'opens' => $zero,
                        'closes' => $zero,
                        'validFrom' => $date,
                        'validThrough' => $date,
                    ]];
                }

                return $openingHoursForDay->map(
                    static fn (TimeRange $timeRange) => [
                        '@type' => 'OpeningHoursSpecification',
                        'opens' => $timeRange->start()->format($format, $timezone),
                        'closes' => $timeRange->end()->format($format, $timezone),
                        'validFrom' => $date,
                        'validThrough' => $date,
                    ],
                );
            },
        );

        return array_merge($regularHours, $exceptions);
    }

    public function isAlwaysClosed(): bool
    {
        $isAlwaysClosedCallback = static fn (OpeningHoursForDay $day) => $day->isEmpty();
        $allExceptionsAlwaysClosed = $this->everyExceptions($isAlwaysClosedCallback);
        $allOpeningHoursAlwaysClosed = $this->every($isAlwaysClosedCallback);
        $noFiltersApplied = $this->filters === [];

        return $allExceptionsAlwaysClosed && $noFiltersApplied && $allOpeningHoursAlwaysClosed;
    }

    public function isAlwaysOpen(): bool
    {
        $isAlwaysOpenCallback = static fn (OpeningHoursForDay $day) => ((string) $day) === '00:00-24:00';
        $allExceptionsAlwaysOpen = $this->everyExceptions($isAlwaysOpenCallback);
        $allOpeningHoursAlwaysOpen = $this->every($isAlwaysOpenCallback);
        $noFiltersApplied = $this->filters === [];

        return $allExceptionsAlwaysOpen && $noFiltersApplied && $allOpeningHoursAlwaysOpen;
    }

    private static function filterHours(array $data, array $excludedKeys): Generator
    {
        foreach ($data as $key => $value) {
            if (in_array($key, $excludedKeys, true)) {
                continue;
            }

            if (is_int($key) && is_array($value) && isset($value['hours'])) {
                foreach ((array) $value['hours'] as $subKey => $hour) {
                    yield "$key.$subKey" => [$hour, $value['data'] ?? null];
                }

                continue;
            }

            yield $key => [$value, null];
        }
    }

    private function parseTimezone(mixed $timezone): ?DateTimeZone
    {
        if ($timezone instanceof DateTimeZone) {
            return $timezone;
        }

        if (is_string($timezone)) {
            return new DateTimeZone($timezone);
        }

        if ($timezone) {
            throw InvalidTimezone::create();
        }

        return null;
    }

    private function getOutputTimezone(?DateTimeInterface $dateTime = null): ?DateTimeZone
    {
        if ($this->outputTimezone !== null) {
            return $this->outputTimezone;
        }

        if ($this->timezone === null || $dateTime === null) {
            return $this->timezone;
        }

        return $dateTime->getTimezone();
    }
}
