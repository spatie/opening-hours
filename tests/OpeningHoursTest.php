<?php

namespace Spatie\OpeningHours\Test;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Spatie\OpeningHours\Day;
use Spatie\OpeningHours\Exceptions\InvalidDateRange;
use Spatie\OpeningHours\Exceptions\MaximumLimitExceeded;
use Spatie\OpeningHours\Exceptions\SearchLimitReached;
use Spatie\OpeningHours\OpeningHours;
use Spatie\OpeningHours\OpeningHoursForDay;
use Spatie\OpeningHours\Time;
use Spatie\OpeningHours\TimeRange;

class OpeningHoursTest extends TestCase
{
    #[Test]
    public function it_can_return_the_opening_hours_for_a_regular_week()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
        ]);

        $openingHoursForWeek = $openingHours->forWeek();

        $this->assertCount(7, $openingHoursForWeek);
        $this->assertSame('09:00-18:00', (string) $openingHoursForWeek['monday'][0]);
        $this->assertCount(0, $openingHoursForWeek['tuesday']);
        $this->assertCount(0, $openingHoursForWeek['wednesday']);
        $this->assertCount(0, $openingHoursForWeek['thursday']);
        $this->assertCount(0, $openingHoursForWeek['friday']);
        $this->assertCount(0, $openingHoursForWeek['saturday']);
        $this->assertCount(0, $openingHoursForWeek['sunday']);
    }

    #[Test]
    public function it_can_return_consecutive_opening_hours_for_a_regular_week()
    {
        $openingHours = OpeningHours::create([
            'monday' => [],
            'tuesday' => ['09:00-18:00'],
            'wednesday' => ['09:00-18:00'],
            'thursday' => ['09:00-18:00'],
            'friday' => ['09:00-20:00'],
            'saturday' => ['09:00-17:00'],
            'sunday' => [],
        ]);

        $openingHoursForWeek = $openingHours->forWeekConsecutiveDays();

        $this->assertCount(5, $openingHoursForWeek);
        $this->assertInstanceOf(OpeningHoursForDay::class, $openingHoursForWeek['tuesday']['opening_hours']);
        $this->assertSame('09:00-18:00', (string) $openingHoursForWeek['tuesday']['opening_hours']);
        $this->assertSame('wednesday', array_values($openingHoursForWeek['tuesday']['days'])[1]);

        $openingHours = OpeningHours::create([
            'monday' => [],
            'tuesday' => ['09:00-18:00'],
            'wednesday' => ['09:00-15:00'],
            'thursday' => ['09:00-18:00'],
            'friday' => ['09:00-18:00'],
            'saturday' => ['09:00-15:00'],
            'sunday' => [],
        ]);

        $dump = array_map(function ($data) {
            return implode(', ', $data['days']).': '.((string) $data['opening_hours']);
        }, $openingHours->forWeekConsecutiveDays());

        $this->assertSame([
            'monday' => 'monday: ',
            'tuesday' => 'tuesday: 09:00-18:00',
            'wednesday' => 'wednesday: 09:00-15:00',
            'thursday' => 'thursday, friday: 09:00-18:00',
            'saturday' => 'saturday: 09:00-15:00',
            'sunday' => 'sunday: ',
        ], $dump);

        $openingHours = OpeningHours::create([
            'tuesday' => ['09:00-18:00'],
            'wednesday' => ['09:00-15:00'],
            'thursday' => ['09:00-18:00'],
            'friday' => ['09:00-18:00'],
            'saturday' => ['09:00-15:00'],
            'sunday' => [],
            'monday' => [],
        ]);

        $dump = array_map(function ($data) {
            return implode(', ', $data['days']).': '.((string) $data['opening_hours']);
        }, $openingHours->forWeekConsecutiveDays());

        $this->assertSame([
            'monday' => 'monday: ',
            'tuesday' => 'tuesday: 09:00-18:00',
            'wednesday' => 'wednesday: 09:00-15:00',
            'thursday' => 'thursday, friday: 09:00-18:00',
            'saturday' => 'saturday: 09:00-15:00',
            'sunday' => 'sunday: ',
        ], $dump);
    }

    #[Test]
    public function it_can_return_combined_opening_hours_for_a_regular_week()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
            'tuesday' => ['09:00-18:00'],
            'wednesday' => ['11:00-15:00'],
            'thursday' => ['11:00-15:00'],
            'friday' => ['12:00-14:00'],
        ]);

        $openingHoursForWeek = $openingHours->forWeekCombined();

        $this->assertCount(4, $openingHoursForWeek);
        $this->assertInstanceOf(OpeningHoursForDay::class, $openingHoursForWeek['wednesday']['opening_hours']);
        $this->assertSame('11:00-15:00', (string) $openingHoursForWeek['wednesday']['opening_hours']);
        $this->assertSame('thursday', array_values($openingHoursForWeek['wednesday']['days'])[1]);

        $openingHours = OpeningHours::create([
            'monday' => [],
            'tuesday' => ['09:00-18:00'],
            'wednesday' => ['09:00-15:00'],
            'thursday' => ['09:00-18:00'],
            'friday' => ['09:00-18:00'],
            'saturday' => ['09:00-15:00'],
            'sunday' => [],
        ]);

        $dump = array_map(function ($data) {
            return implode(', ', $data['days']).': '.((string) $data['opening_hours']);
        }, $openingHours->forWeekCombined());

        $this->assertSame([
            'monday' => 'monday, sunday: ',
            'tuesday' => 'tuesday, thursday, friday: 09:00-18:00',
            'wednesday' => 'wednesday, saturday: 09:00-15:00',
        ], $dump);
    }

    #[Test]
    public function it_can_validate_the_opening_hours()
    {
        $valid = OpeningHours::isValid([
            'monday' => ['09:00-18:00'],
        ]);

        $invalid = OpeningHours::isValid([
            'notaday' => ['18:00-09:00'],
        ]);

        $this->assertTrue($valid);
        $this->assertFalse($invalid);
    }

    #[Test]
    public function it_can_return_the_exceptions()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
            'exceptions' => [
                '2016-09-26' => [],
            ],
        ]);

        $exceptions = $openingHours->exceptions();

        $this->assertCount(1, $exceptions);
        $this->assertCount(0, $exceptions['2016-09-26']);
    }

    #[Test]
    public function it_can_return_the_opening_hours_for_a_regular_week_day()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
        ]);

        $openingHoursForMonday = $openingHours->forDay('monday');
        $this->assertCount(1, $openingHoursForMonday);
        $this->assertInstanceOf(TimeRange::class, $openingHoursForMonday[0]);
        $this->assertSame('09:00-18:00', (string) $openingHoursForMonday[0]);

        $openingHoursForTuesday = $openingHours->forDay('tuesday');
        $this->assertCount(0, $openingHoursForTuesday);
    }

    #[Test]
    public function it_can_determine_that_its_regularly_open_on_a_week_day()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
        ]);

        $this->assertTrue($openingHours->isOpenOn('monday'));
        $this->assertFalse($openingHours->isOpenOn('tuesday'));
        $this->assertFalse($openingHours->isOpenOn('2019-08-31'));
        $this->assertFalse($openingHours->isOpenOn('2019-09-01'));
        $this->assertTrue($openingHours->isOpenOn('2020-08-31'));
        $this->assertFalse($openingHours->isOpenOn('2020-09-01'));
        $this->assertTrue($openingHours->isOpenOn((new DateTime('First Monday of January'))->format('m-d')));
        $this->assertFalse($openingHours->isOpenOn((new DateTime('First Tuesday of January'))->format('m-d')));
    }

    #[Test]
    public function it_can_determine_that_its_regularly_closed_on_a_week_day()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
        ]);

        $this->assertFalse($openingHours->isClosedOn('monday'));
        $this->assertTrue($openingHours->isClosedOn('tuesday'));
        $this->assertTrue($openingHours->isClosedOn('2019-08-31'));
        $this->assertTrue($openingHours->isClosedOn('2019-09-01'));
        $this->assertFalse($openingHours->isClosedOn('2020-08-31'));
        $this->assertTrue($openingHours->isClosedOn('2020-09-01'));
        $this->assertFalse($openingHours->isClosedOn((new DateTime('First Monday of January'))->format('m-d')));
        $this->assertTrue($openingHours->isClosedOn((new DateTime('First Tuesday of January'))->format('m-d')));
    }

    #[Test]
    public function it_can_return_the_opening_hours_for_a_specific_date()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
            'exceptions' => [
                '2016-09-26' => [],
            ],
        ]);

        $openingHoursForMonday1909 = $openingHours->forDate(new DateTime('2016-09-19 00:00:00'));
        $openingHoursForMonday2609 = $openingHours->forDate(new DateTime('2016-09-26 00:00:00'));

        $this->assertCount(1, $openingHoursForMonday1909);
        $this->assertInstanceOf(TimeRange::class, $openingHoursForMonday1909[0]);
        $this->assertSame('09:00-18:00', (string) $openingHoursForMonday1909[0]);

        $this->assertCount(0, $openingHoursForMonday2609);

        $openingHoursForMonday1909 = $openingHours->forDate(new DateTimeImmutable('2016-09-19 00:00:00'));
        $openingHoursForMonday2609 = $openingHours->forDate(new DateTimeImmutable('2016-09-26 00:00:00'));

        $this->assertCount(1, $openingHoursForMonday1909);
        $this->assertInstanceOf(TimeRange::class, $openingHoursForMonday1909[0]);
        $this->assertSame('09:00-18:00', (string) $openingHoursForMonday1909[0]);

        $this->assertCount(0, $openingHoursForMonday2609);
    }

    #[Test]
    public function it_can_determine_that_its_open_at_a_certain_date_and_time()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
        ]);

        $shouldBeOpen = new DateTime('2016-09-26 11:00:00');
        $this->assertTrue($openingHours->isOpenAt($shouldBeOpen));
        $this->assertFalse($openingHours->isClosedAt($shouldBeOpen));

        $shouldBeOpen = new DateTimeImmutable('2016-09-26 11:00:00');
        $this->assertTrue($openingHours->isOpenAt($shouldBeOpen));
        $this->assertFalse($openingHours->isClosedAt($shouldBeOpen));

        $shouldBeOpenAlternativeDate = date_create_immutable('2016-09-26 11:12:13.123456');
        $this->assertTrue($openingHours->isOpenAt($shouldBeOpenAlternativeDate));
        $this->assertFalse($openingHours->isClosedAt($shouldBeOpenAlternativeDate));

        $shouldBeClosedBecauseOfTime = new DateTime('2016-09-26 20:00:00');
        $this->assertFalse($openingHours->isOpenAt($shouldBeClosedBecauseOfTime));
        $this->assertTrue($openingHours->isClosedAt($shouldBeClosedBecauseOfTime));

        $shouldBeClosedBecauseOfTime = new DateTimeImmutable('2016-09-26 20:00:00');
        $this->assertFalse($openingHours->isOpenAt($shouldBeClosedBecauseOfTime));
        $this->assertTrue($openingHours->isClosedAt($shouldBeClosedBecauseOfTime));

        $shouldBeClosedBecauseOfDay = new DateTime('2016-09-27 11:00:00');
        $this->assertFalse($openingHours->isOpenAt($shouldBeClosedBecauseOfDay));
        $this->assertTrue($openingHours->isClosedAt($shouldBeClosedBecauseOfDay));

        $shouldBeClosedBecauseOfDay = new DateTimeImmutable('2016-09-27 11:00:00');
        $this->assertFalse($openingHours->isOpenAt($shouldBeClosedBecauseOfDay));
        $this->assertTrue($openingHours->isClosedAt($shouldBeClosedBecauseOfDay));
    }

    #[Test]
    public function it_can_determine_that_its_open_at_a_certain_date_and_time_on_an_exceptional_day()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
            'exceptions' => [
                '2016-09-26' => [],
            ],
        ]);

        $shouldBeClosed = new DateTime('2016-09-26 11:00:00');
        $this->assertFalse($openingHours->isOpenAt($shouldBeClosed));
        $this->assertTrue($openingHours->isClosedAt($shouldBeClosed));

        $shouldBeClosed = new DateTimeImmutable('2016-09-26 11:00:00');
        $this->assertFalse($openingHours->isOpenAt($shouldBeClosed));
        $this->assertTrue($openingHours->isClosedAt($shouldBeClosed));
    }

    #[Test]
    public function it_can_determine_that_its_open_at_a_certain_date_and_time_on_an_recurring_exceptional_day()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
            'exceptions' => [
                '01-01' => [],
                '12-25' => ['09:00-12:00'],
                '12-26' => [],
            ],
        ]);

        $closedOnNewYearDay = new DateTime('2017-01-01 11:00:00');
        $this->assertFalse($openingHours->isOpenAt($closedOnNewYearDay));
        $this->assertTrue($openingHours->isClosedAt($closedOnNewYearDay));

        $closedOnNewYearDay = new DateTimeImmutable('2017-01-01 11:00:00');
        $this->assertFalse($openingHours->isOpenAt($closedOnNewYearDay));
        $this->assertTrue($openingHours->isClosedAt($closedOnNewYearDay));

        $closedOnSecondChristmasDay = new DateTime('2025-12-16 12:00:00');
        $this->assertFalse($openingHours->isOpenAt($closedOnSecondChristmasDay));
        $this->assertTrue($openingHours->isClosedAt($closedOnSecondChristmasDay));

        $closedOnSecondChristmasDay = new DateTimeImmutable('2025-12-16 12:00:00');
        $this->assertFalse($openingHours->isOpenAt($closedOnSecondChristmasDay));
        $this->assertTrue($openingHours->isClosedAt($closedOnSecondChristmasDay));

        $openOnChristmasMorning = new DateTime('2025-12-25 10:00:00');
        $this->assertTrue($openingHours->isOpenAt($openOnChristmasMorning));
        $this->assertFalse($openingHours->isClosedAt($openOnChristmasMorning));

        $openOnChristmasMorning = new DateTimeImmutable('2025-12-25 10:00:00');
        $this->assertTrue($openingHours->isOpenAt($openOnChristmasMorning));
        $this->assertFalse($openingHours->isClosedAt($openOnChristmasMorning));
    }

    #[Test]
    public function it_can_prioritize_exceptions_by_giving_full_dates_priority()
    {
        $openingHours = OpeningHours::create([
            'exceptions' => [
                '2018-01-01' => ['09:00-18:00'],
                '01-01' => [],
                '12-25' => ['09:00-12:00'],
                '12-26' => [],
            ],
        ]);

        $openOnNewYearDay2018 = new DateTime('2018-01-01 11:00:00');
        $this->assertTrue($openingHours->isOpenAt($openOnNewYearDay2018));
        $this->assertFalse($openingHours->isClosedAt($openOnNewYearDay2018));

        $openOnNewYearDay2018 = new DateTimeImmutable('2018-01-01 11:00:00');
        $this->assertTrue($openingHours->isOpenAt($openOnNewYearDay2018));
        $this->assertFalse($openingHours->isClosedAt($openOnNewYearDay2018));

        $closedOnNewYearDay2019 = new DateTime('2019-01-01 11:00:00');
        $this->assertFalse($openingHours->isOpenAt($closedOnNewYearDay2019));
        $this->assertTrue($openingHours->isClosedAt($closedOnNewYearDay2019));

        $closedOnNewYearDay2019 = new DateTimeImmutable('2019-01-01 11:00:00');
        $this->assertFalse($openingHours->isOpenAt($closedOnNewYearDay2019));
        $this->assertTrue($openingHours->isClosedAt($closedOnNewYearDay2019));
    }

    #[Test]
    public function it_can_handle_consecutive_open_hours()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-24:00'],
            'tuesday' => ['00:00-24:00'],
            'wednesday' => ['00:00-03:00', '09:00-24:00'],
            'friday' => ['00:00-03:00'],
        ]);

        $monday = new DateTime('2019-02-04 11:00:00');
        $dayHours = $openingHours->forDay('monday');
        $this->assertTrue($openingHours->isOpenAt($monday));
        $this->assertFalse($openingHours->isClosedAt($monday));
        $this->assertSame('09:00-24:00', $dayHours->nextOpenRange(Time::fromString('08:00'))->format());
        //$this->assertFalse($dayHours->previousOpenRange(Time::fromString('08:00')));
        $this->assertNull($dayHours->nextOpenRange(Time::fromString('10:00')));
        $this->assertNull($dayHours->previousOpenRange(Time::fromString('10:00')));
        $this->assertSame('09:00-24:00', $dayHours->nextCloseRange(Time::fromString('08:00'))->format());
        $this->assertNull($dayHours->previousCloseRange(Time::fromString('10:00')));
        $this->assertSame('09:00-24:00', $dayHours->nextCloseRange(Time::fromString('10:00'))->format());
        $this->assertSame('2019-02-06 03:00:00', $openingHours->nextClose($monday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-06 09:00:00', $openingHours->nextOpen($monday)->format('Y-m-d H:i:s'));

        $this->assertSame('2019-02-01 03:00:00', $openingHours->previousClose($monday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-04 09:00:00', $openingHours->previousOpen($monday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-01 00:00:00', $openingHours->previousOpen(new DateTime('2019-02-04 08:50:00'))->format('Y-m-d H:i:s'));

        $monday = new DateTimeImmutable('2019-02-04 11:00:00');
        $this->assertTrue($openingHours->isOpenAt($monday));
        $this->assertFalse($openingHours->isClosedAt($monday));
        $this->assertSame('2019-02-06 03:00:00', $openingHours->nextClose($monday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-06 09:00:00', $openingHours->nextOpen($monday)->format('Y-m-d H:i:s'));

        $wednesday = new DateTime('2019-02-06 09:00:00');
        $dayHours = $openingHours->forDay('wednesday');
        $this->assertTrue($openingHours->isOpenAt($wednesday));
        $this->assertFalse($openingHours->isClosedAt($wednesday));
        $this->assertSame('00:00-03:00', $dayHours->previousCloseRange(Time::fromString('08:00'))->format());
        $this->assertSame('00:00-03:00', $dayHours->previousCloseRange(Time::fromString('08:00'))->format());
        $this->assertSame('00:00', $dayHours->previousOpen(Time::fromString('08:00'))->format());
        $this->assertSame('03:00', $dayHours->previousClose(Time::fromString('08:00'))->format());
        $this->assertSame('2019-02-07 00:00:00', $openingHours->nextClose($wednesday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-08 00:00:00', $openingHours->nextOpen($wednesday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-06 03:00:00', $openingHours->previousClose($wednesday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-04 09:00:00', $openingHours->previousOpen($wednesday)->format('Y-m-d H:i:s'));

        $wednesday = new DateTimeImmutable('2019-02-06 09:00:00');
        $this->assertTrue($openingHours->isOpenAt($wednesday));
        $this->assertFalse($openingHours->isClosedAt($wednesday));
        $this->assertSame('2019-02-07 00:00:00', $openingHours->nextClose($wednesday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-08 00:00:00', $openingHours->nextOpen($wednesday)->format('Y-m-d H:i:s'));

        $friday = new DateTimeImmutable('2019-02-08 09:00:00');
        $this->assertSame('2019-02-08 03:00:00', $openingHours->previousClose($friday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-08 00:00:00', $openingHours->previousOpen($friday)->format('Y-m-d H:i:s'));

        $friday = new DateTimeImmutable('2019-02-08 02:00:00');
        $this->assertSame('2019-02-07 00:00:00', $openingHours->previousClose($friday)->format('Y-m-d H:i:s'));
        $this->assertSame('2019-02-08 00:00:00', $openingHours->previousOpen($friday)->format('Y-m-d H:i:s'));

        $friday = new DateTimeImmutable('2022-08-05 03:00:00.000001');
        $this->assertSame('2022-08-05 03:00:00', $openingHours->previousClose($friday)->format('Y-m-d H:i:s'));

        $friday = new DateTimeImmutable('2022-08-05 00:00:00.000000');
        $this->assertSame('2022-08-04 00:00:00', $openingHours->previousClose($friday)->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_does_not_close_where_two_ranges_touch()
    {
        $openingHours = OpeningHours::create([
            'tuesday' => ['08:00-12:00', '12:00-18:00'],
            'thursday' => ['09:00-17:00'],
        ]);

        $tuesday = new DateTimeImmutable('2026-03-10 10:00:00');
        $this->assertSame('2026-03-10 18:00:00', $openingHours->nextClose($tuesday)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-12 09:00:00', $openingHours->nextOpen($tuesday)->format('Y-m-d H:i:s'));

        $tuesday = new DateTimeImmutable('2026-03-10 15:00:00');
        $this->assertSame('2026-03-10 08:00:00', $openingHours->previousOpen($tuesday)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-05 17:00:00', $openingHours->previousClose($tuesday)->format('Y-m-d H:i:s'));

        $openingHours = OpeningHours::create([
            'overflow' => true,
            'tuesday' => ['20:00-02:00'],
            'wednesday' => ['02:00-06:00'],
            'friday' => ['09:00-17:00'],
        ]);

        $tuesday = new DateTimeImmutable('2026-03-10 21:00:00');
        $this->assertSame('2026-03-11 06:00:00', $openingHours->nextClose($tuesday)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-13 09:00:00', $openingHours->nextOpen($tuesday)->format('Y-m-d H:i:s'));

        $wednesday = new DateTimeImmutable('2026-03-11 05:00:00');
        $this->assertSame('2026-03-10 20:00:00', $openingHours->previousOpen($wednesday)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-06 17:00:00', $openingHours->previousClose($wednesday)->format('Y-m-d H:i:s'));
    }

    #[Test]
    #[TestWith([null, 'Asia/Tokyo'])]
    #[TestWith(['Europe/Brussels', 'Pacific/Honolulu'])]
    #[TestWith(['Europe/Brussels', null])]
    public function it_preserves_timezones_when_skipping_touching_ranges(?string $timezone, ?string $outputTimezone)
    {
        $openingHours = OpeningHours::create([
            'tuesday' => ['08:00-12:00', '12:00-18:00'],
            'thursday' => ['09:00-17:00'],
        ], $timezone, $outputTimezone);
        $scheduleTimezone = new DateTimeZone($timezone ?? 'UTC');
        $expectedTimezone = new DateTimeZone($outputTimezone ?? 'UTC');

        foreach ([DateTime::class, DateTimeImmutable::class] as $dateTimeClass) {
            $from = (new $dateTimeClass('2026-03-10 10:00:00', $scheduleTimezone))->setTimezone(new DateTimeZone('UTC'));
            $original = $from->format('c e');

            foreach ([
                'nextOpen' => '2026-03-12 09:00:00',
                'nextClose' => '2026-03-10 18:00:00',
                'previousOpen' => '2026-03-10 08:00:00',
                'previousClose' => '2026-03-05 17:00:00',
            ] as $method => $expected) {
                $result = $openingHours->$method($from);
                $expectedDate = new DateTimeImmutable($expected, $scheduleTimezone);

                $this->assertSame($expectedDate->getTimestamp(), $result->getTimestamp(), $method);
                $this->assertSame($expectedTimezone->getName(), $result->getTimezone()->getName(), $method);
                $this->assertInstanceOf($dateTimeClass, $result);
                $this->assertSame($original, $from->format('c e'));
            }

            $from = (new $dateTimeClass('2026-03-10 15:00:00', $scheduleTimezone))->setTimezone(new DateTimeZone('UTC'));
            $expected = new DateTimeImmutable('2026-03-10 08:00:00', $scheduleTimezone);
            $this->assertSame($expected->getTimestamp(), $openingHours->previousOpen($from)->getTimestamp());
        }
    }

    #[Test]
    #[TestWith(['nextOpen', '2026-03-10 10:00:00', '2026-03-10 13:00:00'])]
    #[TestWith(['nextClose', '2026-03-10 10:00:00', '2026-03-10 15:00:00'])]
    #[TestWith(['previousOpen', '2026-03-10 15:00:00', '2026-03-10 10:00:00'])]
    #[TestWith(['previousClose', '2026-03-10 15:00:00', '2026-03-10 10:00:00'])]
    public function it_preserves_search_limits_when_skipping_touching_ranges(string $method, string $from, string $limit)
    {
        $openingHours = OpeningHours::create([
            'tuesday' => ['08:00-12:00', '12:00-18:00'],
            'thursday' => ['09:00-17:00'],
        ]);
        $from = new DateTimeImmutable($from);
        $limit = new DateTimeImmutable($limit);

        $this->assertSame($limit, $openingHours->$method($from, cap: $limit));
        $this->expectException(SearchLimitReached::class);

        $openingHours->$method($from, searchUntil: $limit);
    }

    #[Test]
    #[TestWith(['nextOpen', '2026-03-14 00:00:00'])]
    #[TestWith(['nextClose', '2026-03-13 00:00:00'])]
    #[TestWith(['previousOpen', '2026-03-08 00:00:00'])]
    #[TestWith(['previousClose', '2026-03-07 00:00:00'])]
    public function it_counts_the_day_limit_from_the_original_search_when_ranges_touch(string $method, string $expected)
    {
        $schedule = array_fill_keys(array_column(Day::cases(), 'value'), ['00:00-12:00', '12:00-24:00']);
        $schedule['exceptions'] = ['2026-03-07' => [], '2026-03-13' => []];
        $openingHours = OpeningHours::create($schedule)->setDayLimit(5);
        $from = new DateTimeImmutable('2026-03-10 10:00:00');

        $this->assertSame($expected, $openingHours->$method($from)->format('Y-m-d H:i:s'));
        $this->expectException(MaximumLimitExceeded::class);

        $openingHours->setDayLimit(1)->$method($from);
    }

    #[Test]
    #[TestWith(['nextOpen'])]
    #[TestWith(['nextClose'])]
    #[TestWith(['previousOpen'])]
    #[TestWith(['previousClose'])]
    public function it_stops_searching_when_touching_ranges_never_close(string $method)
    {
        $openingHours = OpeningHours::create(array_fill_keys(array_column(Day::cases(), 'value'), ['00:00-12:00', '12:00-24:00']));

        $this->expectException(MaximumLimitExceeded::class);

        $openingHours->$method(new DateTimeImmutable('2026-03-10 10:00:00'));
    }

    #[Test]
    public function it_can_determine_next_open_hours_from_non_working_date_time()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 12:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-26 13:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-26 12:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-26 09:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_open_hours_from_edges_time()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'], // 2016-09-26
            'tuesday' => ['09:00-11:00', '13:00-19:00'], // 2016-09-27
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 00:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-26 09:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-26 00:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-20 13:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 09:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-26 13:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-26 09:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-20 13:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 11:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-26 13:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-26 11:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-26 09:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 12:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-26 13:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-26 12:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-26 09:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 13:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-27 09:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-26 13:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-26 09:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 19:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-27 09:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-26 19:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-26 13:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 23:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-27 09:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-26 23:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-26 13:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-27 23:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-27 13:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));

        $previousTimeOpen = $openingHours->previousOpen(new DateTime('2016-09-27 08:00:00'));

        $this->assertInstanceOf(DateTime::class, $previousTimeOpen);
        $this->assertSame('2016-09-26 13:00:00', $previousTimeOpen->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_open_hours_from_mixed_structures()
    {
        $openingHours = OpeningHours::create([
            'monday' => [
                [
                    'hours' => '09:00-11:00',
                    'data' => ['foobar'],
                ],
                '13:00-19:00',
            ],
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2019-02-11 00:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2019-02-11 09:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeClose = $openingHours->nextClose(new DateTime('2019-02-11 00:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2019-02-11 11:00:00', $nextTimeClose->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2019-02-11 09:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2019-02-11 13:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeClose = $openingHours->nextClose(new DateTime('2019-02-11 09:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2019-02-11 11:00:00', $nextTimeClose->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2019-02-11 10:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2019-02-11 13:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeClose = $openingHours->nextClose(new DateTime('2019-02-11 10:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2019-02-11 11:00:00', $nextTimeClose->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2019-02-11 11:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2019-02-11 13:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeClose = $openingHours->nextClose(new DateTime('2019-02-11 11:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2019-02-11 19:00:00', $nextTimeClose->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2019-02-11 12:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2019-02-11 13:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeClose = $openingHours->nextClose(new DateTime('2019-02-11 12:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2019-02-11 19:00:00', $nextTimeClose->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2019-02-11 13:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2019-02-18 09:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeClose = $openingHours->nextClose(new DateTime('2019-02-11 13:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2019-02-11 19:00:00', $nextTimeClose->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2019-02-11 15:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2019-02-18 09:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeClose = $openingHours->nextClose(new DateTime('2019-02-11 15:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2019-02-11 19:00:00', $nextTimeClose->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2019-02-11 19:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2019-02-18 09:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeClose = $openingHours->nextClose(new DateTime('2019-02-11 19:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2019-02-18 11:00:00', $nextTimeClose->format('Y-m-d H:i:s'));

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2019-02-11 21:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2019-02-18 09:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        $nextTimeClose = $openingHours->nextClose(new DateTime('2019-02-11 21:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2019-02-18 11:00:00', $nextTimeClose->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_open_hours_from_non_working_date_time_immutable()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 12:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-26 13:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));

        /** @var CustomDate $nextTimeOpen */
        $nextTimeOpen = $openingHours->nextOpen(new CustomDate('2016-09-26 12:00:00'));

        $this->assertInstanceOf(CustomDate::class, $nextTimeOpen);
        $this->assertSame('2016-09-26 13:00:00', $nextTimeOpen->foo());
    }

    #[Test]
    public function it_can_determine_next_close_hours_from_non_working_date_time()
    {
        $ranges = [
            'monday' => ['09:00-18:00'],
            /* all the default week settings */
            'exceptions' => [
                // add non-dynamic exceptions, else let empty
            ],
        ];
        $dynamicClosedRanges = [
            '2016-11-07' => ['12:30-13:00'],
        ];
        foreach ($dynamicClosedRanges as $day => $closedRanges) {
            $weekDay = strtolower((new DateTime($day))->format('l'));
            $dayRanges = \Spatie\OpeningHours\OpeningHoursForDay::fromStrings($ranges[$weekDay]);
            $newRanges = [];

            foreach ($dayRanges as $dayRange) {
                /* @var \Spatie\OpeningHours\TimeRange $dayRange */
                foreach ($closedRanges as $exceptionRange) {
                    $range = \Spatie\OpeningHours\TimeRange::fromString($exceptionRange);
                    if ($dayRange->containsTime($range->start()) && $dayRange->containsTime($range->end())) {
                        $newRanges[] = \Spatie\OpeningHours\TimeRange::fromString($dayRange->start()->format().'-'.$range->start()->format())->format();
                        $newRanges[] = \Spatie\OpeningHours\TimeRange::fromString($range->end()->format().'-'.$dayRange->end()->format())->format();
                        continue 2;
                    }
                    if ($dayRange->containsTime($range->start())) {
                        $newRanges[] = \Spatie\OpeningHours\TimeRange::fromString($dayRange->start()->format().'-'.$range->start()->format())->format();
                        continue 2;
                    }
                    if ($dayRange->containsTime($range->end())) {
                        $newRanges[] = \Spatie\OpeningHours\TimeRange::fromString($range->end()->format().'-'.$dayRange->end()->format())->format();
                        continue 2;
                    }
                }

                $newRanges[] = $dayRange->format();
            }

            $ranges['exceptions'][$day] = $newRanges;
        }

        $openingHours = OpeningHours::createAndMergeOverlappingRanges($ranges);

        $this->assertSame('09:00-12:30,13:00-18:00', strval($openingHours->forDate(new DateTime('2016-11-07'))));
        $this->assertSame('09:00-18:00', strval($openingHours->forDate(new DateTime('2016-11-14'))));
    }

    #[Test]
    public function it_can_determine_next_close_hours_from_non_working_date_time_immutable()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
        ]);

        $nextTimeOpen = $openingHours->nextClose(new DateTimeImmutable('2016-09-26 12:00:00'));

        $this->assertInstanceOf(DateTimeImmutable::class, $nextTimeOpen);
        $this->assertSame('2016-09-26 19:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_open_hours_from_working_date_time()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
            'tuesday' => ['10:00-11:00', '14:00-19:00'],
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 16:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-27 10:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_open_hours_from_working_date_time_immutable()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
            'tuesday' => ['10:00-11:00', '14:00-19:00'],
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTimeImmutable('2016-09-26 16:00:00'));

        $this->assertInstanceOf(DateTimeImmutable::class, $nextTimeOpen);
        $this->assertSame('2016-09-27 10:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_close_hours_from_working_date_time()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
            'tuesday' => ['10:00-11:00', '14:00-19:00'],
        ]);

        $nextTimeClose = $openingHours->nextClose(new DateTime('2016-09-26 16:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeClose);
        $this->assertSame('2016-09-26 19:00:00', $nextTimeClose->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_close_hours_from_working_date_time_immutable()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
            'tuesday' => ['10:00-11:00', '14:00-19:00'],
        ]);

        $nextTimeClose = $openingHours->nextClose(new DateTimeImmutable('2016-09-26 16:00:00'));

        $this->assertInstanceOf(DateTimeImmutable::class, $nextTimeClose);
        $this->assertSame('2016-09-26 19:00:00', $nextTimeClose->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_open_hours_from_early_morning()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
            'tuesday' => ['10:00-11:00', '14:00-19:00'],
            'exceptions' => [
                '2016-09-26' => [],
            ],
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTime('2016-09-26 04:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
        $this->assertSame('2016-09-27 10:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_open_hours_from_early_morning_immutable()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
            'tuesday' => ['10:00-11:00', '14:00-19:00'],
            'exceptions' => [
                '2016-09-26' => [],
            ],
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTimeImmutable('2016-09-26 04:00:00'));

        $this->assertInstanceOf(DateTimeImmutable::class, $nextTimeOpen);
        $this->assertSame('2016-09-27 10:00:00', $nextTimeOpen->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_close_hours_from_early_morning()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
            'tuesday' => ['10:00-11:00', '14:00-19:00'],
            'exceptions' => [
                '2016-09-26' => [],
            ],
        ]);

        $nextClosedTime = $openingHours->nextClose(new DateTime('2016-09-26 04:00:00'));

        $this->assertInstanceOf(DateTime::class, $nextClosedTime);
        $this->assertSame('2016-09-27 11:00:00', $nextClosedTime->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_determine_next_close_hours_from_early_morning_immutable()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-11:00', '13:00-19:00'],
            'tuesday' => ['10:00-11:00', '14:00-19:00'],
            'exceptions' => [
                '2016-09-26' => [],
            ],
        ]);

        $nextClosedTime = $openingHours->nextClose(new DateTimeImmutable('2016-09-26 04:00:00'));

        $this->assertInstanceOf(DateTimeImmutable::class, $nextClosedTime);
        $this->assertSame('2016-09-27 11:00:00', $nextClosedTime->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_returns_next_close_in_the_output_timezone_while_open()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
        ], 'Europe/Amsterdam');

        // 2016-10-10 08:00 UTC is 10:00 in Amsterdam, which is inside the open range.
        $now = new DateTimeImmutable('2016-10-10 08:00', new DateTimeZone('UTC'));

        $nextClose = $openingHours->nextClose($now);
        $this->assertSame('UTC', $nextClose->getTimezone()->getName());
        $this->assertSame('2016-10-10 16:00:00', $nextClose->format('Y-m-d H:i:s'));

        // When closed, the result was already returned in the timezone of the given date.
        $closedNow = new DateTimeImmutable('2016-10-10 05:00', new DateTimeZone('UTC'));
        $this->assertSame('2016-10-10 16:00:00', $openingHours->nextClose($closedNow)->format('Y-m-d H:i:s'));

        $outputOpeningHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
        ], 'Europe/Amsterdam', 'America/Denver');

        $nextClose = $outputOpeningHours->nextClose($now);
        $this->assertSame('America/Denver', $nextClose->getTimezone()->getName());
        $this->assertSame('2016-10-10 10:00:00', $nextClose->format('Y-m-d H:i:s'));
    }

    #[Test]
    #[TestWith(['Asia/Tokyo', '2016-10-10 16:00:00', '2016-10-10 19:00:00'])]
    #[TestWith(['America/Los_Angeles', '2016-10-10 00:00:00', '2016-10-10 03:00:00'])]
    #[TestWith(['Pacific/Honolulu', '2016-10-09 21:00:00', '2016-10-10 00:00:00'])]
    #[TestWith(['Pacific/Kiritimati', '2016-10-10 21:00:00', '2016-10-11 00:00:00'])]
    #[TestWith(['Asia/Kathmandu', '2016-10-10 12:45:00', '2016-10-10 15:45:00'])]
    public function it_returns_next_close_on_the_same_schedule_day_with_an_output_timezone_while_closed(
        string $outputTimezone,
        string $expectedOpen,
        string $expectedClose
    ) {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-12:00'],
        ], 'Europe/Amsterdam', $outputTimezone);

        $now = new DateTimeImmutable('2016-10-10 05:00', new DateTimeZone('UTC'));

        $this->assertSame($expectedOpen, $openingHours->nextOpen($now)->format('Y-m-d H:i:s'));

        $nextClose = $openingHours->nextClose($now);
        $this->assertSame($outputTimezone, $nextClose->getTimezone()->getName());
        $this->assertSame($expectedClose, $nextClose->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_can_set_the_timezone_on_the_openings_hours_object()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
            'exceptions' => [
                '2016-11-14' => ['09:00-13:00'],
            ],
        ], 'Europe/Amsterdam');

        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-10-10 10:00', new DateTimeZone('UTC'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-10-10 15:59', new DateTimeZone('UTC'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-10-10 08:00', new DateTimeZone('UTC'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-10-10 07:00', new DateTimeZone('UTC'))));
        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-10-10 06:00', new DateTimeZone('UTC'))));
        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-10-10 06:59', new DateTimeZone('UTC'))));

        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-10-10 06:00', new DateTimeZone('Europe/Amsterdam'))));
        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-10-10 08:59', new DateTimeZone('Europe/Amsterdam'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-10-10 09:00', new DateTimeZone('Europe/Amsterdam'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-10-10 17:59', new DateTimeZone('Europe/Amsterdam'))));
        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-10-10 18:01', new DateTimeZone('Europe/Amsterdam'))));

        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-11-14 17:59', new DateTimeZone('Europe/Amsterdam'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-11-14 12:59', new DateTimeZone('Europe/Amsterdam'))));

        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-11-14 15:59', new DateTimeZone('America/Denver'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-10-10 09:59', new DateTimeZone('America/Denver'))));

        $this->assertTrue($openingHours->isOpenAt(new DateTimeImmutable('2016-10-10 10:00', new DateTimeZone('UTC'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTimeImmutable('2016-10-10 15:59', new DateTimeZone('UTC'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTimeImmutable('2016-10-10 08:00', new DateTimeZone('UTC'))));
        $this->assertFalse($openingHours->isOpenAt(new DateTimeImmutable('2016-10-10 06:00', new DateTimeZone('UTC'))));

        $this->assertFalse($openingHours->isOpenAt(new DateTimeImmutable('2016-10-10 06:00', new DateTimeZone('Europe/Amsterdam'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTimeImmutable('2016-10-10 09:00', new DateTimeZone('Europe/Amsterdam'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTimeImmutable('2016-10-10 17:59', new DateTimeZone('Europe/Amsterdam'))));

        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-11-14 17:59', new DateTimeZone('Europe/Amsterdam'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-11-14 12:59', new DateTimeZone('Europe/Amsterdam'))));

        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-11-14 15:59', new DateTimeZone('America/Denver'))));
        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-10-10 09:59', new DateTimeZone('America/Denver'))));

        $timezone = date_default_timezone_get();
        date_default_timezone_set('America/Denver');

        $this->assertTrue($openingHours->isOpenAt(new DateTime('2016-10-10 09:59')));
        $this->assertFalse($openingHours->isOpenAt(new DateTime('2016-10-10 10:00')));

        $this->assertTrue($openingHours->isOpenAt(new DateTimeImmutable('2016-10-10 09:59')));
        $this->assertFalse($openingHours->isOpenAt(new DateTimeImmutable('2016-10-10 10:00')));

        date_default_timezone_set($timezone);
    }

    #[Test]
    #[DataProvider('timezones')]
    public function it_can_handle_timezone_for_date_string($timezone)
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
        ], $timezone);
        $this->assertFalse($openingHours->isOpenOn('2020-10-20'));
        $this->assertTrue($openingHours->isOpenOn('2020-10-19'));
    }

    public static function timezones(): array
    {
        return [
            ['-12:00'],
            ['America/Denver'],
            ['UTC'],
            ['+13:30'],
        ];
    }

    #[Test]
    public function it_can_determine_that_its_open_now()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['00:00-23:59'],
            'tuesday' => ['00:00-23:59'],
            'wednesday' => ['00:00-23:59'],
            'thursday' => ['00:00-23:59'],
            'friday' => ['00:00-23:59'],
            'saturday' => ['00:00-23:59'],
            'sunday' => ['00:00-23:59'],
        ]);

        $this->assertTrue($openingHours->isOpen());
    }

    #[Test]
    public function it_can_use_day_enum()
    {
        $openingHours = new class extends OpeningHours
        {
            public readonly array $days;

            public function __construct()
            {
                $this->days = $this->readDatesRange(Day::MONDAY);
            }
        };

        $this->assertSame(['monday'], $openingHours->days);
    }

    #[Test]
    public function it_can_determine_that_its_closed_now()
    {
        $openingHours = OpeningHours::create([]);

        $this->assertTrue($openingHours->isClosed());
    }

    #[Test]
    public function it_can_retrieve_regular_closing_days_as_strings()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
            'tuesday' => ['09:00-18:00'],
            'wednesday' => ['09:00-18:00'],
            'thursday' => ['09:00-18:00'],
            'friday' => ['09:00-18:00'],
            'saturday' => [],
            'sunday' => [],
        ]);

        $this->assertSame(['saturday', 'sunday'], $openingHours->regularClosingDays());
    }

    #[Test]
    public function it_can_retrieve_regular_closing_days_as_iso_numbers()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-18:00'],
            'tuesday' => ['09:00-18:00'],
            'wednesday' => ['09:00-18:00'],
            'thursday' => ['09:00-18:00'],
            'friday' => ['09:00-18:00'],
            'saturday' => [],
            'sunday' => [],
        ]);

        $this->assertSame([6, 7], $openingHours->regularClosingDaysISO());
    }

    #[Test]
    public function it_can_retrieve_a_list_of_exceptional_closing_dates()
    {
        $openingHours = OpeningHours::create([
            'exceptions' => [
                '2017-06-01' => [],
                '2017-06-02' => [],
            ],
        ]);

        $exceptionalClosingDates = $openingHours->exceptionalClosingDates();

        $this->assertCount(2, $exceptionalClosingDates);
        $this->assertSame('2017-06-01', $exceptionalClosingDates[0]->format('Y-m-d'));
        $this->assertSame('2017-06-02', $exceptionalClosingDates[1]->format('Y-m-d'));
    }

    #[Test]
    public function it_returns_recurring_exceptional_closing_dates_in_the_current_year()
    {
        $openingHours = OpeningHours::create([
            'exceptions' => [
                '01-01' => [],
                '02-29' => [],
                '05-01' => ['10:00-12:00'],
                '2017-06-01' => [],
                '12-25' => [],
            ],
        ]);

        $year = date('Y');
        $expected = ["$year-01-01", '2017-06-01', "$year-12-25"];

        if (date('L') === '1') {
            array_splice($expected, 1, 0, "$year-02-29");
        }

        $this->assertSame($expected, array_map(
            static fn (DateTime $date) => $date->format('Y-m-d'),
            $openingHours->exceptionalClosingDates(),
        ));
    }

    #[Test]
    public function it_works_when_starting_at_midnight()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['00:00-16:00'],
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTime());
        $this->assertInstanceOf(DateTime::class, $nextTimeOpen);
    }

    #[Test]
    public function it_works_when_starting_at_midnight_immutable()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['00:00-16:00'],
        ]);

        $nextTimeOpen = $openingHours->nextOpen(new DateTimeImmutable());
        $this->assertInstanceOf(DateTimeImmutable::class, $nextTimeOpen);
    }

    #[Test]
    public function it_can_set_the_timezone_on_construct_with_date_time_zone()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['00:00-16:00'],
        ], new DateTimeZone('Asia/Taipei'));
        $openingHoursForWeek = $openingHours->forWeek();

        $this->assertCount(7, $openingHoursForWeek);
        $this->assertSame('00:00-16:00', (string) $openingHoursForWeek['monday'][0]);
        $this->assertCount(0, $openingHoursForWeek['tuesday']);
        $this->assertCount(0, $openingHoursForWeek['wednesday']);
        $this->assertCount(0, $openingHoursForWeek['thursday']);
        $this->assertCount(0, $openingHoursForWeek['friday']);
        $this->assertCount(0, $openingHoursForWeek['saturday']);
        $this->assertCount(0, $openingHoursForWeek['sunday']);
    }

    #[Test]
    public function it_can_set_the_timezone_on_construct_with_string()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['00:00-16:00'],
        ], 'Asia/Taipei');
        $openingHoursForWeek = $openingHours->forWeek();

        $this->assertCount(7, $openingHoursForWeek);
        $this->assertSame('00:00-16:00', (string) $openingHoursForWeek['monday'][0]);
        $this->assertCount(0, $openingHoursForWeek['tuesday']);
        $this->assertCount(0, $openingHoursForWeek['wednesday']);
        $this->assertCount(0, $openingHoursForWeek['thursday']);
        $this->assertCount(0, $openingHoursForWeek['friday']);
        $this->assertCount(0, $openingHoursForWeek['saturday']);
        $this->assertCount(0, $openingHoursForWeek['sunday']);
    }

    #[Test]
    public function it_throws_an_exception_on_invalid_timezone()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Timezone');

        OpeningHours::create([
            'timezone' => ['input' => ['foo']],
        ]);
    }

    #[Test]
    public function it_throws_an_exception_on_limit_exceeded_void_array_next_open()
    {
        $this->expectException(MaximumLimitExceeded::class);
        $this->expectExceptionMessage('No open date/time found in the next 8 days, use $openingHours->setDayLimit() to increase the limit.');

        OpeningHours::create([])->nextOpen(new DateTime('2019-06-06 19:02:00'));
    }

    #[Test]
    public function it_throws_an_exception_on_limit_exceeded_void_array_previous_open()
    {
        $this->expectException(MaximumLimitExceeded::class);
        $this->expectExceptionMessage('No open date/time found in the previous 8 days, use $openingHours->setDayLimit() to increase the limit.');

        OpeningHours::create([])->previousOpen(new DateTime('2019-06-06 19:02:00'));
    }

    #[Test]
    public function it_throws_an_exception_on_limit_exceeded_full_array_next_open()
    {
        $this->expectException(MaximumLimitExceeded::class);
        $this->expectExceptionMessage('No open date/time found in the next 8 days, use $openingHours->setDayLimit() to increase the limit.');

        OpeningHours::create([
            'monday' => ['00:00-24:00'],
            'tuesday' => ['00:00-24:00'],
            'wednesday' => ['00:00-24:00'],
            'thursday' => ['00:00-24:00'],
            'friday' => ['00:00-24:00'],
            'saturday' => ['00:00-24:00'],
            'sunday' => ['00:00-24:00'],
        ])->nextOpen(new DateTime('2019-06-06 19:02:00'));
    }

    #[Test]
    public function it_throws_an_exception_on_limit_exceeded_full_array_previous_open()
    {
        $this->expectException(MaximumLimitExceeded::class);
        $this->expectExceptionMessage('No open date/time found in the previous 8 days, use $openingHours->setDayLimit() to increase the limit.');

        OpeningHours::create([
            'monday' => ['00:00-24:00'],
            'tuesday' => ['00:00-24:00'],
            'wednesday' => ['00:00-24:00'],
            'thursday' => ['00:00-24:00'],
            'friday' => ['00:00-24:00'],
            'saturday' => ['00:00-24:00'],
            'sunday' => ['00:00-24:00'],
        ])->previousOpen(new DateTime('2019-06-06 19:02:00'));
    }

    #[Test]
    public function it_throws_an_exception_on_limit_exceeded_full_array_next_open_with_exceptions()
    {
        $this->expectException(MaximumLimitExceeded::class);
        $this->expectExceptionMessage('No open date/time found in the next 366 days, use $openingHours->setDayLimit() to increase the limit.');

        OpeningHours::create([
            'monday' => ['00:00-24:00'],
            'tuesday' => ['00:00-24:00'],
            'wednesday' => ['00:00-24:00'],
            'thursday' => ['00:00-24:00'],
            'friday' => ['00:00-24:00'],
            'saturday' => ['00:00-24:00'],
            'sunday' => ['00:00-24:00'],
            'exceptions' => [
                '2022-09-05' => [],
            ],
        ])->nextOpen(new DateTime('2019-06-06 19:02:00'));
    }

    #[Test]
    public function it_throws_an_exception_on_search_limit_exceeded_with_next_open()
    {
        $this->expectException(SearchLimitReached::class);
        $this->expectExceptionMessage('Search reached the limit: 2019-06-13 19:02:00.000000 UTC');

        OpeningHours::create([])->nextOpen(
            new DateTime('2019-06-06 19:02:00'),
            new DateTime('2019-06-13 19:02:00'),
        );
    }

    #[Test]
    public function it_throws_an_exception_on_search_limit_exceeded_with_next_close()
    {
        $this->expectException(SearchLimitReached::class);
        $this->expectExceptionMessage('Search reached the limit: 2019-06-13 19:02:00.000000 UTC');

        OpeningHours::create([])->nextClose(
            new DateTime('2019-06-06 19:02:00'),
            new DateTime('2019-06-13 19:02:00'),
        );
    }

    #[Test]
    public function it_throws_an_exception_on_search_limit_exceeded_with_previous_open()
    {
        $this->expectException(SearchLimitReached::class);
        $this->expectExceptionMessage('Search reached the limit: 2019-06-03 19:02:00.000000 UTC');

        OpeningHours::create([])->previousOpen(
            new DateTime('2019-06-06 19:02:00'),
            new DateTime('2019-06-03 19:02:00'),
        );
    }

    #[Test]
    public function it_throws_an_exception_on_search_limit_exceeded_with_previous_close()
    {
        $this->expectException(SearchLimitReached::class);
        $this->expectExceptionMessage('Search reached the limit: 2019-06-03 19:02:00.000000 UTC');

        OpeningHours::create([])->previousClose(
            new DateTime('2019-06-06 19:02:00'),
            new DateTime('2019-06-03 19:02:00'),
        );
    }

    #[Test]
    public function it_stops_at_cap_limit_with_next_open()
    {
        $this->assertSame(
            '2019-06-13 19:02:00',
            OpeningHours::create([])->nextOpen(
                new DateTime('2019-06-06 19:02:00'),
                null,
                new DateTime('2019-06-13 19:02:00'),
            )->format('Y-m-d H:i:s'),
        );
    }

    #[Test]
    public function it_stops_at_cap_limit_exceeded_with_next_close()
    {
        $this->assertSame(
            '2019-06-13 19:02:00',
            OpeningHours::create([])->nextClose(
                new DateTime('2019-06-06 19:02:00'),
                null,
                new DateTime('2019-06-13 19:02:00'),
            )->format('Y-m-d H:i:s'),
        );
    }

    #[Test]
    public function it_stops_at_cap_limit_with_previous_open()
    {
        $this->assertSame(
            '2019-06-03 19:02:00',
            OpeningHours::create([])->previousOpen(
                new DateTime('2019-06-06 19:02:00'),
                null,
                new DateTime('2019-06-03 19:02:00'),
            )->format('Y-m-d H:i:s'),
        );
    }

    #[Test]
    public function it_stops_at_cap_limit_exceeded_with_previous_close()
    {
        $this->assertSame(
            '2019-06-03 19:02:00',
            OpeningHours::create([])->previousClose(
                new DateTime('2019-06-06 19:02:00'),
                null,
                new DateTime('2019-06-03 19:02:00'),
            )->format('Y-m-d H:i:s'),
        );
    }

    #[Test]
    public function it_throws_an_exception_on_limit_exceeded_void_array_next_close()
    {
        $this->expectException(MaximumLimitExceeded::class);
        $this->expectExceptionMessage('No close date/time found in the next 8 days, use $openingHours->setDayLimit() to increase the limit.');

        OpeningHours::create([])->nextClose(new DateTime('2019-06-06 19:02:00'));
    }

    #[Test]
    public function it_throws_an_exception_on_limit_exceeded_void_array_previous_close()
    {
        $this->expectException(MaximumLimitExceeded::class);
        $this->expectExceptionMessage('No close date/time found in the previous 8 days, use $openingHours->setDayLimit() to increase the limit.');

        OpeningHours::create([])->previousClose(new DateTime('2019-06-06 19:02:00'));
    }

    #[Test]
    public function it_throws_an_exception_on_limit_exceeded_full_array_next_close()
    {
        $this->expectException(MaximumLimitExceeded::class);
        $this->expectExceptionMessage('No close date/time found in the next 8 days, use $openingHours->setDayLimit() to increase the limit.');

        OpeningHours::create([
            'monday' => ['00:00-24:00'],
            'tuesday' => ['00:00-24:00'],
            'wednesday' => ['00:00-24:00'],
            'thursday' => ['00:00-24:00'],
            'friday' => ['00:00-24:00'],
            'saturday' => ['00:00-24:00'],
            'sunday' => ['00:00-24:00'],
        ])->nextClose(new DateTime('2019-06-06 19:02:00'));
    }

    #[Test]
    public function it_throws_an_exception_on_limit_exceeded_full_array_previous_close()
    {
        $this->expectException(MaximumLimitExceeded::class);
        $this->expectExceptionMessage('No close date/time found in the previous 8 days, use $openingHours->setDayLimit() to increase the limit.');

        OpeningHours::create([
            'monday' => ['00:00-24:00'],
            'tuesday' => ['00:00-24:00'],
            'wednesday' => ['00:00-24:00'],
            'thursday' => ['00:00-24:00'],
            'friday' => ['00:00-24:00'],
            'saturday' => ['00:00-24:00'],
            'sunday' => ['00:00-24:00'],
        ])->previousClose(new DateTime('2019-06-06 19:02:00'));
    }

    #[Test]
    public function it_should_handle_far_exception()
    {
        $this->assertSame('2019-12-25 00:00:00', OpeningHours::create([
            'monday' => ['00:00-24:00'],
            'tuesday' => ['00:00-24:00'],
            'wednesday' => ['00:00-24:00'],
            'thursday' => ['00:00-24:00'],
            'friday' => ['00:00-24:00'],
            'saturday' => ['00:00-24:00'],
            'sunday' => ['00:00-24:00'],
            'exceptions' => [
                '12-25' => [],
            ],
        ])->nextClose(new DateTime('2019-06-06 19:02:00'))->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_should_handle_very_far_future_exception_by_changing_limit()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['00:00-24:00'],
            'tuesday' => ['00:00-24:00'],
            'wednesday' => ['00:00-24:00'],
            'thursday' => ['00:00-24:00'],
            'friday' => ['00:00-24:00'],
            'saturday' => ['00:00-24:00'],
            'sunday' => ['00:00-24:00'],
            'exceptions' => [
                '2022-12-25' => [],
            ],
        ]);
        $openingHours->setDayLimit(3000);

        $this->assertSame('2022-12-25 00:00:00', $openingHours->nextClose(new DateTime('2019-06-06 19:02:00'))->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_should_handle_very_far_past_exception_by_changing_limit()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['00:00-24:00'],
            'tuesday' => ['00:00-24:00'],
            'wednesday' => ['00:00-24:00'],
            'thursday' => ['00:00-24:00'],
            'friday' => ['00:00-24:00'],
            'saturday' => ['00:00-24:00'],
            'sunday' => ['00:00-24:00'],
            'exceptions' => [
                '2013-12-25' => [],
            ],
        ]);
        $openingHours->setDayLimit(3000);

        $this->assertSame('2013-12-26 00:00:00', $openingHours->previousOpen(new DateTime('2019-06-06 19:02:00'))->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_should_handle_open_range()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['10:00-16:00', '19:30-20:30'],
            'tuesday' => ['22:30-04:00'],
            'wednesday' => ['07:00-10:00'],
            'thursday' => ['09:00-12:00'],
            'friday' => ['09:00-12:00'],
            'saturday' => [],
            'sunday' => [],
        ]);

        $this->assertNull($openingHours->currentOpenRange(new DateTime('2019-07-15 08:00:00')));
        $this->assertNull($openingHours->currentOpenRange(new DateTime('2019-07-15 17:00:00')));
        $this->assertNull($openingHours->currentOpenRange(new DateTime('2019-07-16 22:00:00')));
        $this->assertNull($openingHours->currentOpenRange(new DateTime('2019-07-17 04:00:00')));
        $range = $openingHours->currentOpenRange(new DateTime('2019-07-15 11:00:00'));
        $this->assertInstanceOf(TimeRange::class, $range);
        $this->assertSame('10:00-16:00', $range->format());
        $this->assertSame('19:30-20:30', $openingHours->currentOpenRange(new DateTime('2019-07-15 20:00:00'))->format());
        $this->assertSame('22:30-04:00', $openingHours->currentOpenRange(new DateTime('2019-07-16 22:30:00'))->format());
        $this->assertSame('22:30-04:00', $openingHours->currentOpenRange(new DateTime('2019-07-16 22:40:00'))->format());
        $this->assertSame('22:30-04:00', $openingHours->currentOpenRange(new DateTime('2019-07-17 03:59:59'))->format());
        $this->assertSame('07:00-10:00', $openingHours->currentOpenRange(new DateTime('2019-07-17 07:59:59'))->format());

        $this->assertNull($openingHours->currentOpenRange(new DateTime('2019-07-15 08:00:00')));
        $period = $openingHours->currentOpenRange(new DateTime('2019-07-15 11:00:00'));
        $this->assertSame('2019-07-15 10:00:00', $period->start()->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-15 16:00:00', $period->end()->format('Y-m-d H:i:s'));

        $openingHours = OpeningHours::create([
            'overflow' => true,
            'monday' => ['10:00-16:00', '19:30-02:30'],
        ]);

        $this->assertNull($openingHours->currentOpenRange(new DateTime('2020-09-21 18:00')));
        $range = $openingHours->currentOpenRange(new DateTime('2020-09-21 22:00'));
        $this->assertSame('2020-09-21 19:30', $range->start()->format('Y-m-d H:i'));
        $this->assertSame('2020-09-22 02:30', $range->end()->format('Y-m-d H:i'));
        $this->assertInstanceOf(DateTime::class, $range->start()->date());
        $this->assertSame('2020-09-21 19:30', $range->start()->date()->format('Y-m-d H:i'));
        $this->assertInstanceOf(DateTime::class, $range->end()->date());
        $this->assertSame('2020-09-22 02:30', $range->end()->date()->format('Y-m-d H:i'));
    }

    #[Test]
    public function it_keeps_the_data_of_the_current_open_range()
    {
        $openingHours = OpeningHours::create([
            'overflow' => true,
            'monday' => [
                '09:00-12:00',
                ['13:00-17:00', 'data' => 'By appointment'],
                ['hours' => '20:00-02:00', 'data' => 'Emergencies only'],
            ],
            'exceptions' => [
                '2020-09-28' => [['10:00-11:00', 'data' => 'Holiday']],
            ],
        ]);

        $this->assertNull($openingHours->currentOpenRange(new DateTimeImmutable('2020-09-21 10:00'))->data);
        $this->assertSame('By appointment', $openingHours->currentOpenRange(new DateTimeImmutable('2020-09-21 14:00'))->data);
        $this->assertSame('Emergencies only', $openingHours->currentOpenRange(new DateTimeImmutable('2020-09-22 01:00'))->data);
        $this->assertSame('Holiday', $openingHours->currentOpenRange(new DateTimeImmutable('2020-09-28 10:30'))->data);
    }

    #[Test]
    public function it_should_handle_open_start_date_time()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['10:00-16:00', '19:30-20:30'],
            'tuesday' => ['22:30-04:00'],
            'wednesday' => ['07:00-10:00'],
            'thursday' => ['09:00-12:00'],
            'friday' => ['09:00-12:00'],
            'saturday' => [],
            'sunday' => [],
        ]);

        $this->assertNull($openingHours->currentOpenRangeStart(new DateTime('2019-07-15 08:00:00')));
        $this->assertNull($openingHours->currentOpenRangeStart(new DateTime('2019-07-15 17:00:00')));
        $this->assertNull($openingHours->currentOpenRangeStart(new DateTime('2019-07-16 22:00:00')));
        $this->assertNull($openingHours->currentOpenRangeStart(new DateTime('2019-07-17 04:00:00')));
        $this->assertSame('2019-07-15 10:00:00', $openingHours->currentOpenRangeStart(new DateTime('2019-07-15 11:00:00'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-15 19:30:00', $openingHours->currentOpenRangeStart(new DateTime('2019-07-15 20:00:00'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-16 22:30:00', $openingHours->currentOpenRangeStart(new DateTime('2019-07-16 22:30:00'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-16 22:30:00', $openingHours->currentOpenRangeStart(new DateTime('2019-07-16 22:40:00'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-16 22:30:00', $openingHours->currentOpenRangeStart(new DateTime('2019-07-17 03:59:59'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-17 07:00:00', $openingHours->currentOpenRangeStart(new DateTime('2019-07-17 07:59:59'))->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_should_handle_open_end_date_time()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['10:00-16:00', '19:30-20:30'],
            'tuesday' => ['22:30-04:00'],
            'wednesday' => ['07:00-10:00'],
            'thursday' => ['09:00-12:00'],
            'friday' => ['09:00-12:00'],
            'saturday' => [],
            'sunday' => [],
        ]);

        $this->assertNull($openingHours->currentOpenRangeEnd(new DateTime('2019-07-15 08:00:00')));
        $this->assertNull($openingHours->currentOpenRangeEnd(new DateTime('2019-07-15 17:00:00')));
        $this->assertNull($openingHours->currentOpenRangeEnd(new DateTime('2019-07-16 22:00:00')));
        $this->assertNull($openingHours->currentOpenRangeEnd(new DateTime('2019-07-17 04:00:00')));
        $this->assertSame('2019-07-15 16:00:00', $openingHours->currentOpenRangeEnd(new DateTime('2019-07-15 11:00:00'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-15 20:30:00', $openingHours->currentOpenRangeEnd(new DateTime('2019-07-15 20:00:00'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-17 04:00:00', $openingHours->currentOpenRangeEnd(new DateTime('2019-07-16 22:30:00'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-17 04:00:00', $openingHours->currentOpenRangeEnd(new DateTime('2019-07-16 22:40:00'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-17 04:00:00', $openingHours->currentOpenRangeEnd(new DateTime('2019-07-17 03:59:59'))->format('Y-m-d H:i:s'));
        $this->assertSame('2019-07-17 10:00:00', $openingHours->currentOpenRangeEnd(new DateTime('2019-07-17 07:59:59'))->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_reports_a_24_00_close_on_the_next_midnight()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['09:00-24:00'],
            'tuesday' => ['10:00-17:00'],
        ]);

        $monday = new DateTime('2024-01-01 10:00:00');

        $this->assertSame('2024-01-02 00:00:00', $openingHours->currentOpenRangeEnd($monday)->format('Y-m-d H:i:s'));
        $this->assertSame('2024-01-02 00:00:00', $openingHours->nextClose($monday)->format('Y-m-d H:i:s'));
        $this->assertSame('2024-01-02 17:00:00', $openingHours->currentOpenRangeEnd(new DateTime('2024-01-02 11:00:00'))->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_should_keep_the_options_with_merge()
    {
        $hours = OpeningHours::createAndMergeOverlappingRanges([
            'overflow' => true,
            'timezone' => 'Asia/Taipei',
            'dateTimeClass' => DateTimeImmutable::class,
            'data' => ['name' => 'Bar'],
            'filters' => [
                static fn ($date) => $date->format('m-d') === '01-08' ? [] : null,
            ],
            'monday' => ['20:00-22:00', '21:00-23:00'],
            'tuesday' => ['20:00-02:00', '21:00-03:00'],
        ]);

        $this->assertSame(['name' => 'Bar'], $hours->getData());
        $this->assertSame('20:00-23:00', (string) $hours->forDay('monday'));
        $this->assertSame('20:00-03:00', (string) $hours->forDay('tuesday'));
        $this->assertTrue($hours->isOpenAt(new DateTimeImmutable('2024-01-01 13:00:00 UTC')));
        $this->assertTrue($hours->isOpenAt(new DateTimeImmutable('2024-01-02 17:00:00 UTC')));
        $this->assertTrue($hours->isOpenAt(new DateTimeImmutable('2024-01-02 18:59:59 UTC')));
        $this->assertTrue($hours->isClosedAt(new DateTimeImmutable('2024-01-02 19:00:00 UTC')));
        $this->assertTrue($hours->isClosedAt(new DateTimeImmutable('2024-01-08 13:00:00 UTC')));

        $nextOpen = $hours->nextOpen(new DateTime('2024-01-01 00:00:00 UTC'));
        $this->assertInstanceOf(DateTime::class, $nextOpen);
        $this->assertSame('2024-01-01 12:00:00 +00:00', $nextOpen->format('Y-m-d H:i:s P'));
        $this->assertInstanceOf(DateTimeImmutable::class, $hours->nextOpen());
    }

    #[Test]
    #[TestWith([[], 'Asia/Taipei', 'Europe/Paris', '2024-01-08 02:00:00 +01:00'])]
    #[TestWith([['timezone' => 'Asia/Taipei'], 'UTC', 'Europe/Paris', '2024-01-08 02:00:00 +01:00'])]
    #[TestWith([['timezone' => ['input' => 'Asia/Taipei', 'output' => 'America/New_York']], 'UTC', 'Europe/Paris', '2024-01-07 20:00:00 -05:00'])]
    #[TestWith([['timezone' => ['output' => 'America/New_York']], 'Asia/Taipei', 'Europe/Paris', '2024-01-07 20:00:00 -05:00'])]
    #[TestWith([['timezone' => ['input' => null, 'output' => null]], 'Asia/Taipei', 'Europe/Paris', '2024-01-08 09:00:00 +00:00'])]
    public function it_preserves_timezone_precedence_with_merge(array $options, string $timezone, string $outputTimezone, string $expected)
    {
        $hours = OpeningHours::createAndMergeOverlappingRanges(
            $options + ['monday' => ['09:00-11:00', '10:00-12:00']],
            $timezone,
            $outputTimezone,
        );

        $this->assertSame($expected, $hours->nextOpen(new DateTimeImmutable('2024-01-07 12:00:00 UTC'))->format('Y-m-d H:i:s P'));
    }

    #[Test]
    public function it_preserves_filter_precedence_and_fallthrough_with_merge()
    {
        $hours = OpeningHours::createAndMergeOverlappingRanges([
            'monday' => ['08:00-09:00'],
            'filters' => [
                static fn ($date) => $date->format('Y-m-d') === '2024-01-08' ? [] : null,
                static fn ($date) => $date->format('Y-m-d') === '2024-01-09' ? ['10:00-11:00'] : null,
            ],
            'exceptions' => [
                static fn ($date) => in_array($date->format('Y-m-d'), ['2024-01-08', '2024-01-09', '2024-01-11']) ? ['14:00-15:00'] : null,
                '2024-01-10' => ['12:00-14:00', '13:00-16:00'],
            ],
        ]);

        $this->assertSame('', (string) $hours->forDate(new DateTimeImmutable('2024-01-08')));
        $this->assertSame('10:00-11:00', (string) $hours->forDate(new DateTimeImmutable('2024-01-09')));
        $this->assertSame('12:00-16:00', (string) $hours->forDate(new DateTimeImmutable('2024-01-10')));
        $this->assertSame('14:00-15:00', (string) $hours->forDate(new DateTimeImmutable('2024-01-11')));
        $this->assertSame('08:00-09:00', (string) $hours->forDate(new DateTimeImmutable('2024-01-15')));
    }

    #[Test]
    public function it_should_support_empty_arrays_with_merge()
    {
        $hours = OpeningHours::createAndMergeOverlappingRanges(
            [
                'exceptions' => [
                    '01-01' => [
                        'hours' => [],
                        'data' => [
                            'id' => 'my_id',
                        ],
                    ],
                    '02-02' => [
                        'hours' => [],
                        'data' => [
                            'id' => 'my_id',
                        ],
                    ],
                ],
            ]
        );

        $this->assertTrue($hours->isClosedAt(new DateTimeImmutable('2020-01-01')));
    }

    #[Test]
    #[TestWith(['Europe/Brussels', '2026-03-29', ['02:00-12:00'], '03:00', '12:00', 9.0])]
    #[TestWith(['Europe/Brussels', '2026-03-29', ['02:30-12:00'], '03:00', '12:00', 9.0])]
    #[TestWith(['Europe/Brussels', '2026-03-29', ['03:00-12:00'], '03:00', '12:00', 9.0])]
    #[TestWith(['Europe/Brussels', '2026-03-29', ['00:00-02:30'], '00:00', '03:00', 2.0])]
    #[TestWith(['Europe/Brussels', '1996-03-31', ['02:00-12:00'], '03:00', '12:00', 9.0])]
    #[TestWith(['America/New_York', '2026-03-08', ['02:00-12:00'], '03:00', '12:00', 9.0])]
    #[TestWith(['Asia/Beirut', '2026-03-29', ['00:00-12:00'], '01:00', '12:00', 11.0])]
    #[TestWith(['Asia/Beirut', '2026-03-29', ['00:30-12:00'], '01:00', '12:00', 11.0])]
    public function it_finds_openings_and_closes_on_the_day_the_clock_goes_forward(
        string $timezone,
        string $date,
        array $ranges,
        string $open,
        string $close,
        float $hours
    ) {
        $openingHours = OpeningHours::create(['monday' => ['09:00-17:00'], 'exceptions' => [$date => $ranges]]);
        $before = new DateTimeImmutable("$date 12:00 -1 day", new DateTimeZone($timezone));
        $after = new DateTimeImmutable("$date 20:00", new DateTimeZone($timezone));

        $this->assertSame("$date $open", $openingHours->nextOpen($before)->format('Y-m-d H:i'));
        $this->assertSame("$date $close", $openingHours->nextClose($before)->format('Y-m-d H:i'));
        $this->assertSame("$date $open", $openingHours->previousOpen($after)->format('Y-m-d H:i'));
        $this->assertSame("$date $close", $openingHours->previousClose($after)->format('Y-m-d H:i'));
        $this->assertSame($hours, $openingHours->diffInOpenHours($before, $after));
    }

    #[Test]
    public function it_finds_the_open_of_a_night_range_that_touches_a_skipped_opening_time()
    {
        $openingHours = OpeningHours::create([
            'overflow' => true,
            'exceptions' => ['2026-03-28' => ['22:00-01:00'], '2026-03-29' => ['00:30-12:00']],
        ]);

        $this->assertSame(
            '2026-03-28 22:00',
            $openingHours->previousOpen(new DateTimeImmutable('2026-03-29 20:00', new DateTimeZone('Asia/Beirut')))->format('Y-m-d H:i')
        );
    }

    #[Test]
    public function it_can_calculate_time_diff()
    {
        $openingHours = OpeningHours::create([
            'monday' => ['10:00-16:00', '19:30-20:30'],
            'tuesday' => ['22:30-04:00'],
            'wednesday' => ['07:00-10:00'],
            'thursday' => ['09:00-12:00'],
            'friday' => ['09:00-12:00'],
            'saturday' => [],
            'sunday' => [],
        ]);

        $this->assertSame(2.0, $openingHours->diffInClosedSeconds(new DateTimeImmutable('Monday 09:59:58'), new DateTimeImmutable('Monday 10:59:58')));
        $this->assertSame(3600.0 - 2.0, $openingHours->diffInOpenSeconds(new DateTimeImmutable('Monday 09:59:58'), new DateTimeImmutable('Monday 10:59:58')));

        if (version_compare(PHP_VERSION, '7.1.0-dev', '>=')) {
            $this->assertSame(1.5, $openingHours->diffInClosedSeconds(new DateTimeImmutable('Monday 09:59:58.5'), new DateTimeImmutable('Monday 10:59:58.5')));
            $this->assertSame(3600.0 - 1.5, $openingHours->diffInOpenSeconds(new DateTimeImmutable('Monday 09:59:58.5'), new DateTimeImmutable('Monday 10:59:58.5')));
        }

        $this->assertSame(1.5 * 60, $openingHours->diffInOpenMinutes(new DateTimeImmutable('Monday 3pm'), new DateTimeImmutable('Monday 8pm')));
        $this->assertSame(3.5 * 60, $openingHours->diffInClosedMinutes(new DateTimeImmutable('Monday 3pm'), new DateTimeImmutable('Monday 8pm')));
        $this->assertSame(18.5, $openingHours->diffInOpenHours(new DateTimeImmutable('2020-06-21 3pm'), new DateTimeImmutable('2020-06-25 2pm')));
        $this->assertSame(76.5, $openingHours->diffInClosedHours(new DateTimeImmutable('2020-06-21 3pm'), new DateTimeImmutable('2020-06-25 2pm')));
        $this->assertSame(-18.5, $openingHours->diffInOpenHours(new DateTimeImmutable('2020-06-25 2pm'), new DateTimeImmutable('2020-06-21 3pm')));
        $this->assertSame(-76.5, $openingHours->diffInClosedHours(new DateTimeImmutable('2020-06-25 2pm'), new DateTimeImmutable('2020-06-21 3pm')));
    }

    #[Test]
    #[TestWith([['20:00-23:00', '22:00-02:00'], '20:00-02:00'])]
    #[TestWith([['22:00-02:00', '23:00-23:30'], '22:00-02:00'])]
    #[TestWith([['20:00-02:00', '21:00-03:00'], '20:00-03:00'])]
    #[TestWith([['20:00-23:00', '23:00-02:00'], '20:00-02:00'])]
    #[TestWith([['20:00-24:00', '22:00-02:00'], '20:00-02:00'])]
    #[TestWith([['20:00-00:00', '22:00-02:00'], '20:00-02:00'])]
    #[TestWith([['18:00-21:00', '20:00-23:00', '22:00-02:00'], '18:00-02:00'])]
    #[TestWith([['09:00-12:00', '11:00-17:00'], '09:00-17:00'])]
    #[TestWith([['09:00-12:00', '12:00-17:00'], '09:00-17:00'])]
    #[TestWith([['09:00-12:00', '13:00-17:00'], '09:00-12:00,13:00-17:00'])]
    #[TestWith([['04:00-06:00', '22:00-02:00'], '04:00-06:00,22:00-02:00'])]
    #[TestWith([['08:00-12:00', '22:00-09:00'], '08:00-12:00,22:00-09:00'])]
    #[TestWith([['00:00-03:00', '20:00-00:00'], '00:00-03:00,20:00-00:00'])]
    public function it_merges_ranges_without_losing_their_overnight_end(array $ranges, string $expected)
    {
        foreach ([$ranges, array_reverse($ranges)] as $orderedRanges) {
            $data = OpeningHours::mergeOverlappingRanges(['friday' => $orderedRanges]);

            $this->assertSame($expected, (string) OpeningHours::create($data)->forDay('friday'));
        }
    }

    #[Test]
    public function an_overnight_range_can_end_after_the_first_range_of_its_day_starts()
    {
        $hours = OpeningHours::create([
            'overflow' => true,
            'friday' => ['08:00-12:00', '22:00-09:00'],
        ]);

        $this->assertTrue($hours->isClosedAt(new DateTimeImmutable('2024-01-05 12:00:00')));
        $this->assertTrue($hours->isOpenAt(new DateTimeImmutable('2024-01-06 08:59:59')));
        $this->assertSame('2024-01-06 09:00:00', $hours->nextClose(new DateTimeImmutable('2024-01-05 23:00:00'))->format('Y-m-d H:i:s'));
    }

    #[Test]
    #[TestWith([['00:00-20:00', '18:00-02:00'], '00:00-18:00,18:00-02:00'])]
    #[TestWith([['00:00-18:00', '18:00-00:00'], '00:00-18:00,18:00-00:00'])]
    #[TestWith([['06:00-22:00', '18:00-06:00'], '06:00-18:00,18:00-06:00'])]
    #[TestWith([['08:00-12:00', '11:00-20:00', '19:00-09:00'], '08:00-19:00,19:00-09:00'])]
    #[TestWith([['08:00-04:00', '16:00-10:00'], '08:00-16:00,16:00-10:00'])]
    public function it_keeps_the_overnight_range_when_merged_ranges_cover_24_hours_or_more(array $ranges, string $expected)
    {
        foreach ([$ranges, array_reverse($ranges)] as $orderedRanges) {
            $data = OpeningHours::mergeOverlappingRanges(['friday' => $orderedRanges]);

            $this->assertSame($expected, (string) OpeningHours::create($data)->forDay('friday'));
        }
    }

    #[Test]
    public function merged_ranges_that_cover_24_hours_or_more_stay_open_all_day()
    {
        $hours = OpeningHours::createAndMergeOverlappingRanges([
            'overflow' => true,
            'friday' => ['00:00-20:00', '18:00-02:00'],
        ]);

        $this->assertTrue($hours->isOpenAt(new DateTimeImmutable('2024-01-05 12:00:00')));
        $this->assertSame('2024-01-06 02:00:00', $hours->nextClose(new DateTimeImmutable('2024-01-05 01:00:00'))->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function merged_overnight_ranges_stay_open_until_the_next_day_end()
    {
        $hours = OpeningHours::createAndMergeOverlappingRanges([
            'overflow' => true,
            'friday' => ['20:00-23:00', '22:00-02:00'],
        ]);

        $this->assertTrue($hours->isOpenAt(new DateTimeImmutable('2024-01-05 23:30:00')));
        $this->assertTrue($hours->isOpenAt(new DateTimeImmutable('2024-01-06 01:59:59')));
        $this->assertTrue($hours->isClosedAt(new DateTimeImmutable('2024-01-06 02:00:00')));
        $this->assertSame('2024-01-06 02:00:00', $hours->nextClose(new DateTimeImmutable('2024-01-05 21:00:00'))->format('Y-m-d H:i:s'));
    }

    public function testMergeOverlappingSupportsHoursAndIgnoreData()
    {
        $data = OpeningHours::mergeOverlappingRanges([
            'monday' => [
                ['hours' => '09:00-21:00', 'data' => 'foobar'],
                ['hours' => '20:00-23:00'],
            ],
            'tuesday' => [[' hours' => '09:00-18:00']],
        ]);

        $monday = OpeningHours::create($data)->forDay('Monday');

        $this->assertNull($monday->data);
        $this->assertNull($monday[0]->data);
        $this->assertSame('09:00-23:00', (string) $monday);
    }

    public function testHoursRangeAreKept()
    {
        $data = OpeningHours::mergeOverlappingRanges([
            'monday' => [
                'hours' => [
                    '09:00-12:00',
                    '13:00-18:00',
                ],
            ],
        ]);

        $monday = OpeningHours::create($data)->forDay('Monday');

        $this->assertNull($monday->data);
        $this->assertNull($monday[0]->data);
        $this->assertSame('09:00-12:00,13:00-18:00', (string) $monday);
    }

    public function testSearchWithEmptyHours()
    {
        $openingHours = OpeningHours::create([
            'monday' => [],
            'tuesday' => [],
            'wednesday' => [],
            'thursday' => [],
            'friday' => [],
            'saturday' => [],
            'sunday' => [],
            'exceptions' => [
                '2016-11-11' => ['09:00-12:00'],
            ],
        ]);

        $minutes = $openingHours->diffInClosedMinutes(
            new DateTimeImmutable('2023-05-17 12:00'),
            new DateTimeImmutable('2023-05-23 12:00')
        );

        $this->assertSame(6.0, $minutes / 60 / 24);

        $minutes = $openingHours->diffInOpenMinutes(
            new DateTimeImmutable('2023-05-17 12:00'),
            new DateTimeImmutable('2023-05-23 12:00')
        );

        $this->assertSame(0.0, $minutes);
    }

    public function testRanges()
    {
        $openingHours = OpeningHours::create([
            'monday - wednesday' => ['08:30-12:00', '14:30-16:00'],
            'thursday to friday' => ['14:30-18:00'],
            'saturday-sunday' => [],
            'exceptions' => [
                '2016-11-11-2016-11-14' => ['09:00-12:00'],
                '11-30-12-01' => ['09:00-14:00'],
                '12-24 to 12-26' => [],
                '11-10 - 11-12' => ['07:00-10:00'],
            ],
        ]);

        $this->assertSame([
            'monday' => '08:30-12:00,14:30-16:00',
            'tuesday' => '08:30-12:00,14:30-16:00',
            'wednesday' => '08:30-12:00,14:30-16:00',
            'thursday' => '14:30-18:00',
            'friday' => '14:30-18:00',
            'saturday' => '',
            'sunday' => '',
        ], array_map(
            static fn (OpeningHoursForDay $day) => (string) $day,
            $openingHours->forWeek(),
        ));
        $this->assertSame('07:00-10:00', (string) $openingHours->forDate(new DateTimeImmutable('2016-11-10 11:00')));
        $this->assertSame('09:00-12:00', (string) $openingHours->forDate(new DateTimeImmutable('2016-11-12 11:00')));
        $this->assertSame('09:00-14:00', (string) $openingHours->forDate(new DateTimeImmutable('2023-12-01 11:00')));
        $this->assertSame('', (string) $openingHours->forDate(new DateTimeImmutable('2024-12-25 11:00')));
    }

    public function testRecurringRangesOverTheNewYear()
    {
        $openingHours = OpeningHours::create([
            'monday to sunday' => ['09:00-17:00'],
            'exceptions' => [
                '12-24 to 01-02' => [],
            ],
        ]);

        $this->assertCount(10, $openingHours->exceptions());
        $this->assertSame('09:00-17:00', (string) $openingHours->forDate(new DateTimeImmutable('2026-12-23')));
        $this->assertSame('', (string) $openingHours->forDate(new DateTimeImmutable('2026-12-24')));
        $this->assertSame('', (string) $openingHours->forDate(new DateTimeImmutable('2026-12-31')));
        $this->assertSame('', (string) $openingHours->forDate(new DateTimeImmutable('2027-01-01')));
        $this->assertSame('', (string) $openingHours->forDate(new DateTimeImmutable('2027-01-02')));
        $this->assertSame('09:00-17:00', (string) $openingHours->forDate(new DateTimeImmutable('2027-01-03')));

        $openingHours = OpeningHours::create([
            'exceptions' => [
                '12-31-01-01' => ['10:00-12:00'],
            ],
        ]);

        $this->assertSame(['12-31', '01-01'], array_keys($openingHours->exceptions()));
    }

    public function testRangesWeekOverlap()
    {
        $this->expectException(InvalidDateRange::class);
        $this->expectExceptionMessage('Unable to record `tuesday to friday` as it would override `tuesday`.');

        OpeningHours::create([
            'monday - wednesday' => ['08:30-12:00', '14:30-16:00'],
            'tuesday to friday' => ['14:30-18:00'],
        ]);
    }

    public function testRangesExceptionOverlap()
    {
        $this->expectException(InvalidDateRange::class);
        $this->expectExceptionMessage('Unable to record `11-10 to 11-12` as it would override `11-11`.');

        OpeningHours::create([
            'monday - wednesday' => ['08:30-12:00', '14:30-16:00'],
            'exceptions' => [
                '11-11-11-14' => ['09:00-12:00'],
                '11-10 to 11-12' => ['07:00-10:00'],
            ],
        ]);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testFirstDayMinuteOpenEveryDay(bool $overflow)
    {
        $config = [
            'monday' => ['00:01-00:00'],
            'tuesday' => ['00:01-00:00'],
            'wednesday' => ['00:01-00:00'],
            'thursday' => ['00:01-00:00'],
            'friday' => ['00:01-00:00'],
            'saturday' => ['00:01-00:00'],
            'sunday' => ['00:01-00:00'],
            'overflow' => $overflow,
        ];
        $openingHoursObject = OpeningHours::create($config);

        $nextOpen = $openingHoursObject->nextOpen(new DateTimeImmutable('2024-10-22 00:00:00'));

        $this->assertSame('2024-10-22 00:01:00.000000', $nextOpen->format('Y-m-d H:i:s.u'));

        $nextOpen = $openingHoursObject->nextOpen(new DateTimeImmutable('2024-10-22 00:00:30'));

        $this->assertSame('2024-10-22 00:01:00.000000', $nextOpen->format('Y-m-d H:i:s.u'));

        $nextOpen = $openingHoursObject->nextOpen(new DateTimeImmutable('2024-10-22 00:01:00'));

        $this->assertSame('2024-10-23 00:01:00.000000', $nextOpen->format('Y-m-d H:i:s.u'));

        $nextOpen = $openingHoursObject->nextOpen(new DateTimeImmutable('2024-10-22 00:01:00'));

        $this->assertSame('2024-10-23 00:01:00.000000', $nextOpen->format('Y-m-d H:i:s.u'));

        $nextOpen = $openingHoursObject->nextOpen(new DateTimeImmutable('2024-10-22 23:59:59.999999'));

        $this->assertSame('2024-10-23 00:01:00.000000', $nextOpen->format('Y-m-d H:i:s.u'));
    }

    #[Test]
    public function it_can_determine_next_close_of_an_overflowing_range_from_a_closed_day_before()
    {
        $openingHours = OpeningHours::create([
            'overflow' => true,
            'thursday' => ['10:00-12:00'],
            'friday' => ['20:00-02:00'],
        ]);

        $this->assertSame('2026-01-17 02:00', $openingHours->nextClose(new DateTimeImmutable('2026-01-15 20:00'))->format('Y-m-d H:i'));
        $this->assertSame('2026-01-17 02:00', $openingHours->nextClose(new DateTimeImmutable('2026-01-15 23:59:59'))->format('Y-m-d H:i'));
    }

    #[Test]
    public function it_can_determine_previous_close_of_an_overflowing_range_on_the_day_it_ends()
    {
        $openingHours = OpeningHours::create([
            'overflow' => true,
            'thursday' => ['10:00-12:00'],
            'friday' => ['20:00-02:00'],
        ]);

        $this->assertSame('2026-12-05 02:00', $openingHours->previousClose(new DateTimeImmutable('2026-12-05 03:00'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-05 02:00', $openingHours->previousClose(new DateTimeImmutable('2026-12-05 12:00'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-03 12:00', $openingHours->previousClose(new DateTimeImmutable('2026-12-04 22:00'))->format('Y-m-d H:i'));
    }

    #[Test]
    public function it_can_determine_previous_close_of_an_overflowing_range_ending_at_midnight()
    {
        $openingHours = OpeningHours::create([
            'overflow' => true,
            'thursday' => ['10:00-12:00'],
            'friday' => ['20:00-00:00'],
        ]);

        $this->assertSame('2026-12-05 00:00', $openingHours->previousClose(new DateTimeImmutable('2026-12-05 03:00'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-03 12:00', $openingHours->previousClose(new DateTimeImmutable('2026-12-04 22:00'))->format('Y-m-d H:i'));
    }

    #[Test]
    #[TestWith([DateTime::class])]
    #[TestWith([DateTimeImmutable::class])]
    public function it_searches_for_previous_open_and_close_before_the_given_midnight(string $dateTimeClass)
    {
        $openingHours = OpeningHours::create([
            'wednesday' => ['00:00-06:00'],
            'thursday' => ['12:00-24:00'],
        ]);

        $wednesday = new $dateTimeClass('2026-12-09 00:00');
        $friday = new $dateTimeClass('2026-12-11 00:00');

        $this->assertSame('2026-12-03 12:00', $openingHours->previousOpen($wednesday)->format('Y-m-d H:i'));
        $this->assertSame('2026-12-09 06:00', $openingHours->previousClose($friday)->format('Y-m-d H:i'));

        // Midnight is still found from any later time
        $this->assertSame('2026-12-09 00:00', $openingHours->previousOpen($wednesday->modify('+1 second'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-11 00:00', $openingHours->previousClose($friday->modify('+1 second'))->format('Y-m-d H:i'));
    }

    #[Test]
    #[TestWith([DateTime::class])]
    #[TestWith([DateTimeImmutable::class])]
    public function it_can_print_the_current_open_range_until_24_00(string $dateTimeClass)
    {
        $openingHours = OpeningHours::create([
            'wednesday' => ['22:00-24:00'],
            'thursday' => ['00:00-07:00'],
        ]);

        $range = $openingHours->currentOpenRange(new $dateTimeClass('2026-03-11 23:00:00'));

        $this->assertSame('22:00-24:00', (string) $range);
        $this->assertSame('24:00', (string) $range->end());
        $this->assertSame('24:00:00', $range->end()->format('H:i:s'));
    }
}
