# Changelog

All notable changes to `opening-hours` will be documented in this file

## 4.2.17 - 2027-01-02

- Fix `exceptionalClosingDates()` for recurring exceptions
- Keep the overnight range when merged ranges cover 24 hours or more

## 4.2.16 - 2026-12-31

- Keep the data of the range in `currentOpenRange()`
- Fix a TypeError when printing a current open range that ends at 24:00

## 4.2.15 - 2026-12-25

- Fix `overlaps()` for overnight ranges and for ranges inside another one

## 4.2.14 - 2026-12-24

- Fix opening and closing searches across spring-forward daylight-saving transitions

## 4.2.13 - 2026-12-23

- Preserve the next-day closing time when merging overlapping or touching ranges that cross midnight

## 4.2.12 - 2026-12-23

- Preserve overflow, timezone, filters, data and dateTimeClass options in `createAndMergeOverlappingRanges()`

## 4.2.11 - 2026-12-17

- Skip false opening and closing boundaries where ranges touch, including overnight ranges
- Preserve timezones and search limits when searching past touching ranges
- Stop at the day limit when touching ranges keep a schedule open continuously

## 4.2.10 - 2026-12-16

- Fix `nextClose()` skipping the same day's close when the output and schedule timezones differ

## 4.2.9 - 2026-12-13

- Fix `previousOpen()` and `previousClose()` returning the given midnight

## 4.2.8 - 2026-12-12

- Return `nextClose()` in the output timezone while currently open

## 4.2.7 - 2026-12-10

- Support recurring exception ranges that run over the new year

## 4.2.6 - 2026-12-09

- Accept recurring `02-29` exceptions regardless of the current year. These exceptions apply only on February 29 in leap years; February 28 and March 1 retain their normal schedules in non-leap years
- Add fixed-date regression coverage for leap and non-leap years, including 2100, while continuing to reject impossible recurring dates such as `02-30`

## 4.2.5 - 2026-12-03

- Fix `previousClose()` returning the end of an overnight range on its start day

## 4.2.4 - 2026-12-02

- Fix `nextClose()` returning the start day for an overnight range reached from a closed day

## 4.2.3 - 2026-09-27

- Fix `currentOpenRangeEnd()` when a range ends at 24:00

## 4.2.2 - 2026-07-09

- Add `Time::isSameOrBefore()`
- Fix `Time::isBefore()` and `Time::isAfter()` comparing metadata and date context instead of clock time only

## 4.2.1 - 2025-05-24

- Fix previousClose with custom timezone

## 4.2.0 - 2025-02-17

- Merge time ranges takes into account the data field

## 4.1.3 - 2025-02-11

- Allow 'dateTimeClass' in mergeOverlappingRanges and createAndMerge*

## 4.1.2 - 2024-12-18

- Update implicit nullable

## 4.1.1 - 2024-12-11

- Update implicit nullable

## 4.1.0 - 2024-11-27

- Fix `isAlwaysClosed` and `isAlwaysOpen` when opening hours contain exceptions

## 4.0.3 - 2024-11-17

- Fix `nextClose()` result with overflow overnight

## 4.0.2 - 2024-10-24

- Handle opening-time with the first minute of day only

## 4.0.1 - 2024-10-19

- Allow date without year in validFrom/validTo structured data

## 4.0.0 - 2024-06-26

- Replace `getData()` with readonly property `->data`
- Added `isAlwaysOpen()` and `isAlwaysClosed()` methods
- Converted `Day` to an `enum`
- Made `Time` and `TimeRange` readonly
- Support OpeningHoursSpecification structured data for creating `OpeningHours`
- Improve `createFromStructuredData()`
- Update PHPUnit from 10 to 11 and multiple testing tools
- Check both start and end to consider a range before/after
- Drop PHP < 8.2

## 4.0.0 - 2024-06-26

- Replace `getData()` with readonly property `->data`

## 3.0.0 - 2023-11-12

- Add `Time::date()` method
- Add `DateTimeRange` class
- Add ranges support via `to` or `-` separator
- Deprecate `fill()` and `setData()`
- Remove `setFilters()`

## 2.41.0 - 2023-06-02

- Cap holidays check to end date when calculating diff

## 2.13.0 - 2022-08-07

- Make comparison microsecond-precise

## 2.12.0 - 2022-07-24

- Apply timezone for all methods and both input/output

## 2.11.3 - 2022-07-23

- Copy non immutable dates to apply timezone

## 2.11.2 - 2021-12-09

- Add array-shape create() PHPDoc

## 2.11.1 - 2021-12-04

- Fix compatibility with PHP 8.1

## 2.11.0 - 2021-10-16

- Add dateTimeClass option to use other class for date objects

## 2.10.1 - 2020-12-10

- Fix "hours" merge in mergeOverlappingRanges

## 2.10.0 - 2020-11-06

- Add "hours" key support in mergeOverlappingRanges

## 2.9.1 - 2020-10-15

- Use OpeningHours timezone for isOpenOn()

## 2.9.0 - 2020-09-03

- Allow `isOpenOn()` to take date string as parameter

## 2.8.0 - 2020-06-19

- Add `Time::diff()` methods

## 2.7.2 - 2020-06-19

- Fix support of data/filters/overflow with
  `OpeningHours::createAndMergeOverlappingRanges()` and
  `OpeningHours::mergeOverlappingRanges()`

## 2.7.1 - 2020-05-30

- Added `InvalidTimezone` exception

## 2.7.0 - 2019-08-27

- Added `forWeekConsecutiveDays()` method

## 2.6.0 - 2019-07-18

- Allowed to retrieve current and previous opening hours
- Added `previousOpen()`
- Added `previousClose()`
- Added `currentOpenRange()`
- Added `currentOpenRangeStart()`
- Added `currentOpenRangeEnd()`

## 2.5.0 - 2019-06-19

- Allowed [#128](https://github.com/spatie/opening-hours/issues/128) un-ordered ranges

## 2.4.1 - 2019-06-19

- Added [#121](https://github.com/spatie/opening-hours/issues/121) timezone supporrt in `TimeRange::format()`

## 2.4.0 - 2019-06-19

- Added [#121](https://github.com/spatie/opening-hours/issues/121) custom format and timezone support in `asStructuredData()`

## 2.3.3 - 2019-06-15

- Fixed merge when last range of day ends with `24:00`

## 2.3.2 - 2019-06-10

- Fixed [#115](https://github.com/spatie/opening-hours/issues/115) return `24:00` when `Time::fromString('24:00')` is casted to string

## 2.3.1 - 2019-06-07

- Added a `MaximumLimitExceeded` exception to prevent infinite loop

## 2.3.0 - 2019-06-05

⚠ TimeRange no longer return true on containsTime for times overflowing next day.
Overflow is now calculated at the day level (OpeningHoursForDay).

- Added `OpeningHoursForDay::isOpenAtNight()`
- Added `TimeRange::overflowsNextDay()`

## 2.2.1 - 2019-06-04

- Fixed [#111](https://github.com/spatie/opening-hours/issues/111) overflow with simple ranges and add tests

## 2.2.0 - 2019-05-07

- Allowed opening hours overflowing on the next day by passing `'overflow' => true` option in array definition

## 2.1.2 - 2019-03-14

- Fixed [#98](https://github.com/spatie/opening-hours/issues/98) Set precise time bounds

## 2.1.1 - 2019-02-22

- Fixed [#95](https://github.com/spatie/opening-hours/issues/95) Handle hours/data in any order

## 2.1.0 - 2019-02-18

- Fixed [#88](https://github.com/spatie/opening-hours/issues/88) Opening hours across Midnight
- Fixed [#89](https://github.com/spatie/opening-hours/issues/89) Data support for next open hours
- Implemented [#93](https://github.com/spatie/opening-hours/issues/93) Enable PHP 8

## 2.0.0 - 2018-12-13

- Added support for immutable dates
- Allowed to add meta-data to global/exceptions config, days config, ranges settings via `setData()` and `getData()`
- Allowed dynamic opening hours settings
- Added `TimeRange::fromArray()` and `TimeRange::fromDefinition()` (to support array of hours+data or string[] or string)
- Added `setFilters()` and `getFilters()`

⚠ Breaking changes:
- `nextOpen()` and `nextClose()` return type changed for `DateTimeInterface` as it can now return `DateTimeImmutable` too
- `toDateTime()` changed both input type and return type for `DateTimeInterface` as it can now take and return `DateTimeImmutable` too

## 1.9.0 - 2018-12-07

- Allowed to merge overlapping hours [#43](https://github.com/spatie/opening-hours/issues/43)
- Fixed `nextOpen()` and `nextClose()` consecutive calls [#73](https://github.com/spatie/opening-hours/issues/73)

## 1.8.1 - 2018-10-18

- Added start time to overspilling timeranges

## 1.8.0 - 2018-09-17
- Added `nextClose`

## 1.7.0 - 2018-08-02
- Added additional helpers on `Time`

## 1.6.0 - 2018-03-26
- Added the ability to pass a `DateTime` instance to mutate to `Time::toDateTime`

## 1.5.0 - 2018-02-26
- Added `OpeningHours::forWeekCombined()`

## 1.4.0 - 2017-09-15
- Added the ability to add recurring exceptions

## 1.3.1 - 2017-09-13
- Fixed bug where checking on times starting at midnight would cause an infinite loop

## 1.3.0 - 2017-06-01
- Added `regularClosingDays`, `regularClosingDaysISO` and `exceptionalClosingDates` methods

## 1.2.0 - 2017-01-03
- Added `asStructuredData` to retrieve the opening hours as a Schema.org structured data array
- Added `nextOpen` method to determine the next time the business will be open
- Added utility methods: `OpeningHours::map`, `OpeningHours::flatMap`, `OpeningHours::mapExceptions`, `OpeningHours::flatMapExceptions`,`OpeningHoursForDay::map` and `OpeningHoursForDay::empty`

## 1.1.0 - 2016-11-09
- Added timezone support

## 1.0.3 - 2016-10-18
- `isClosedOn` fix

## 1.0.2 - 2016-10-13

- Fixed missing import in `Time` class

## 1.0.1 - 2016-10-13

- Replaced `DateTime` by `DateTimeInterface`

## 1.0.0 - 2016-10-07

- First release
