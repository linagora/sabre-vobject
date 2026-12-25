<?php

namespace Sabre\VObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FreeBusyGeneratorTest extends TestCase
{
    use PHPUnitAssertions;

    public function testGeneratorBaseObject(): void
    {
        $obj = new Component\VCalendar();
        $obj->METHOD = 'PUBLISH';

        $gen = new FreeBusyGenerator();
        $gen->setObjects([]);
        $gen->setBaseObject($obj);

        $result = $gen->getResult();

        self::assertEquals('PUBLISH', $result->METHOD->getValue());
    }

    public function testInvalidArg(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new FreeBusyGenerator(
            new \DateTime('2012-01-01'),
            new \DateTime('2012-12-31'),
            new \stdClass()
        );
    }

    /**
     * This function takes a list of objects (icalendar objects), and turns
     * them into a freebusy report.
     *
     * Then it takes the expected output and compares it to what we actually
     * got.
     *
     * It only generates the freebusy report for the following time-range:
     * 2011-01-01 11:00:00 until 2011-01-03 11:11:11
     *
     * @param array|string $input
     *
     * @throws ParseException
     */
    public function assertFreeBusyReport(string $expected, $input, ?\DateTimeZone $timeZone = null, ?string $vavailability = null): void
    {
        $gen = new FreeBusyGenerator(
            new \DateTime('20110101T110000Z', new \DateTimeZone('UTC')),
            new \DateTime('20110103T110000Z', new \DateTimeZone('UTC')),
            $input,
            $timeZone
        );

        if ($vavailability) {
            if (is_string($vavailability)) {
                $vavailability = Reader::read($vavailability);
            }
            $gen->setVAvailability($vavailability);
        }

        $output = $gen->getResult();

        // Removing DTSTAMP because it changes every time.
        unset($output->VFREEBUSY->DTSTAMP);

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VFREEBUSY
DTSTART:20110101T110000Z
DTEND:20110103T110000Z
$expected
END:VFREEBUSY
END:VCALENDAR
ICS;

        self::assertVObjectEqualsVObject($expected, $output);
    }

    public function testSimple(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T120000Z/20110101T130000Z',
            $blob
        );
    }

    public function testSource(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
END:VEVENT
END:VCALENDAR
ICS;
        $h = fopen('php://memory', 'r+');
        fwrite($h, $blob);
        rewind($h);

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T120000Z/20110101T130000Z',
            $h
        );
    }

    /**
     * Testing TRANSP:OPAQUE.
     */
    public function testOpaque(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar2
TRANSP:OPAQUE
DTSTART:20110101T130000Z
DTEND:20110101T140000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T130000Z/20110101T140000Z',
            $blob
        );
    }

    /**
     * Testing TRANSP:TRANSPARENT.
     */
    public function testTransparent(): void
    {
        // transparent, hidden
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar3
TRANSP:TRANSPARENT
DTSTART:20110101T140000Z
DTEND:20110101T150000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            '',
            $blob
        );
    }

    /**
     * Testing STATUS:CANCELLED.
     */
    public function testCancelled(): void
    {
        // transparent, hidden
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar4
STATUS:CANCELLED
DTSTART:20110101T160000Z
DTEND:20110101T170000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            '',
            $blob
        );
    }

    /**
     * Testing STATUS:TENTATIVE.
     */
    public function testTentative(): void
    {
        // tentative, shows up
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar5
STATUS:TENTATIVE
DTSTART:20110101T180000Z
DTEND:20110101T190000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY;FBTYPE=BUSY-TENTATIVE:20110101T180000Z/20110101T190000Z',
            $blob
        );
    }

    /**
     * Testing an event that falls outside the report time-range.
     */
    public function testOutsideTimeRange(): void
    {
        // outside time-range, hidden
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar6
DTSTART:20110101T090000Z
DTEND:20110101T100000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            '',
            $blob
        );
    }

    /**
     * Testing an event that falls outside the report time-range.
     */
    public function testOutsideTimeRange2(): void
    {
        // outside time-range, hidden
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar7
DTSTART:20110104T090000Z
DTEND:20110104T100000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            '',
            $blob
        );
    }

    /**
     * Testing an event that uses DURATION.
     */
    public function testDuration(): void
    {
        // using duration, shows up
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar8
DTSTART:20110101T190000Z
DURATION:PT1H
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T190000Z/20110101T200000Z',
            $blob
        );
    }

    /**
     * Testing an all-day event.
     */
    public function testAllDay(): void
    {
        // Day-long event, shows up
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar9
DTSTART;VALUE=DATE:20110102
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110102T000000Z/20110103T000000Z',
            $blob
        );
    }

    /**
     * Testing an event that has no end or duration.
     */
    public function testNoDuration(): void
    {
        // No duration, does not show up
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar10
DTSTART:20110101T200000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            '',
            $blob
        );
    }

    /**
     * Testing feeding the freebusy generator an object instead of a string.
     */
    public function testObject(): void
    {
        // encoded as object, shows up
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar11
DTSTART:20110101T210000Z
DURATION:PT1H
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T210000Z/20110101T220000Z',
            Reader::read($blob)
        );
    }

    /**
     * Testing feeding VFREEBUSY objects instead of VEVENT.
     */
    public function testVFreeBusy(): void
    {
        // Freebusy. Some parts show up
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VFREEBUSY
FREEBUSY:20110103T010000Z/20110103T020000Z
FREEBUSY;FBTYPE=FREE:20110103T020000Z/20110103T030000Z
FREEBUSY:20110103T030000Z/20110103T040000Z,20110103T040000Z/20110103T050000Z
FREEBUSY:20120101T000000Z/20120101T010000Z
FREEBUSY:20110103T050000Z/PT1H
END:VFREEBUSY
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            "FREEBUSY:20110103T010000Z/20110103T020000Z\n".
            'FREEBUSY:20110103T030000Z/20110103T060000Z',
            $blob
        );
    }

    public function testYearlyRecurrence(): void
    {
        // Yearly recurrence rule, shows up
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar13
DTSTART:20100101T220000Z
DTEND:20100101T230000Z
RRULE:FREQ=YEARLY
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T220000Z/20110101T230000Z',
            $blob
        );
    }

    public function testYearlyRecurrenceDuration(): void
    {
        // Yearly recurrence rule + duration, shows up
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar14
DTSTART:20100101T230000Z
DURATION:PT1H
RRULE:FREQ=YEARLY
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T230000Z/20110102T000000Z',
            $blob
        );
    }

    public function testFloatingTime(): void
    {
        // Floating time, no timezone
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000
DTEND:20110101T130000
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T120000Z/20110101T130000Z',
            $blob
        );
    }

    public function testFloatingTimeReferenceTimeZone(): void
    {
        // Floating time + reference timezone
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000
DTEND:20110101T130000
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T170000Z/20110101T180000Z',
            $blob,
            new \DateTimeZone('America/Toronto')
        );
    }

    public function testAllDay2(): void
    {
        // All-day event, slightly outside the VFREEBUSY range.
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART;VALUE=DATE:20110101
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T110000Z/20110102T000000Z',
            $blob
        );
    }

    public function testAllDayReferenceTimeZone(): void
    {
        // All-day event + reference timezone
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART;VALUE=DATE:20110101
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T110000Z/20110102T050000Z',
            $blob,
            new \DateTimeZone('America/Toronto')
        );
    }

    public function testNoValidInstances(): void
    {
        // Recurrence rule with no valid instances
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T100000Z
DTEND:20110103T120000Z
RRULE:FREQ=WEEKLY;COUNT=1
EXDATE:20110101T100000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            '',
            $blob
        );
    }

    /**
     * This VAVAILABILITY object overlaps with the time-range, but we're just
     * busy the entire time.
     */
    public function testVAvailabilitySimple(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:lalala
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        $vavail = <<<ICS
BEGIN:VCALENDAR
BEGIN:VAVAILABILITY
DTSTART:20110101T000000Z
DTEND:20120101T000000Z
BEGIN:AVAILABLE
DTSTART:20110101T000000Z
DTEND:20110101T010000Z
END:AVAILABLE
END:VAVAILABILITY
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            "FREEBUSY;FBTYPE=BUSY-UNAVAILABLE:20110101T110000Z/20110101T120000Z\n".
            "FREEBUSY:20110101T120000Z/20110101T130000Z\n".
            'FREEBUSY;FBTYPE=BUSY-UNAVAILABLE:20110101T130000Z/20110103T110000Z',
            $blob,
            null,
            $vavail
        );
    }

    /**
     * This VAVAILABILITY object does not overlap at all with the freebusy
     * report, so it should be ignored.
     */
    public function testVAvailabilityIrrelevant(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:lalala
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        $vavail = <<<ICS
BEGIN:VCALENDAR
BEGIN:VAVAILABILITY
DTSTART:20150101T000000Z
DTEND:20160101T000000Z
BEGIN:AVAILABLE
DTSTART:20150101T000000Z
DTEND:20150101T010000Z
END:AVAILABLE
END:VAVAILABILITY
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T120000Z/20110101T130000Z',
            $blob,
            null,
            $vavail
        );
    }

    /**
     * This VAVAILABILITY object has a 9am-5pm AVAILABLE object for office
     * hours.
     */
    public function testVAvailabilityOfficeHours(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:lalala
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        $vavail = <<<ICS
BEGIN:VCALENDAR
BEGIN:VAVAILABILITY
DTSTART:20100101T000000Z
DTEND:20120101T000000Z
BUSYTYPE:BUSY-TENTATIVE
BEGIN:AVAILABLE
DTSTART:20101213T090000Z
DTEND:20101213T170000Z
RRULE:FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR
END:AVAILABLE
END:VAVAILABILITY
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            "FREEBUSY;FBTYPE=BUSY-TENTATIVE:20110101T110000Z/20110101T120000Z\n".
            "FREEBUSY:20110101T120000Z/20110101T130000Z\n".
            "FREEBUSY;FBTYPE=BUSY-TENTATIVE:20110101T130000Z/20110103T090000Z\n",
            $blob,
            null,
            $vavail
        );
    }

    /**
     * This test has the same office hours, but has a vacation blocked off for
     * the relevant time, using a higher priority. (lower number).
     */
    public function testVAvailabilityOfficeHoursVacation(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:lalala
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        $vavail = <<<ICS
BEGIN:VCALENDAR
BEGIN:VAVAILABILITY
DTSTART:20100101T000000Z
DTEND:20120101T000000Z
BUSYTYPE:BUSY-TENTATIVE
PRIORITY:2
BEGIN:AVAILABLE
DTSTART:20101213T090000Z
DTEND:20101213T170000Z
RRULE:FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR
END:AVAILABLE
END:VAVAILABILITY
BEGIN:VAVAILABILITY
PRIORITY:1
DTSTART:20101214T000000Z
DTEND:20110107T000000Z
BUSYTYPE:BUSY
END:VAVAILABILITY
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY:20110101T110000Z/20110103T110000Z',
            $blob,
            null,
            $vavail
        );
    }

    /**
     * This test has the same input as the last, except somebody mixed up the
     * PRIORITY values.
     *
     * The end-result is that the vacation VAVAILABILITY is completely ignored.
     */
    public function testVAvailabilityOfficeHoursVacation2(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:lalala
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        $vavail = <<<ICS
BEGIN:VCALENDAR
BEGIN:VAVAILABILITY
DTSTART:20100101T000000Z
DTEND:20120101T000000Z
BUSYTYPE:BUSY-TENTATIVE
PRIORITY:1
BEGIN:AVAILABLE
DTSTART:20101213T090000Z
DTEND:20101213T170000Z
RRULE:FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR
END:AVAILABLE
END:VAVAILABILITY
BEGIN:VAVAILABILITY
PRIORITY:2
DTSTART:20101214T000000Z
DTEND:20110107T000000Z
BUSYTYPE:BUSY
END:VAVAILABILITY
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            "FREEBUSY;FBTYPE=BUSY-TENTATIVE:20110101T110000Z/20110101T120000Z\n".
            "FREEBUSY:20110101T120000Z/20110101T130000Z\n".
            "FREEBUSY;FBTYPE=BUSY-TENTATIVE:20110101T130000Z/20110103T090000Z\n",
            $blob,
            null,
            $vavail
        );
    }

    public function testNoEmptyOrInvertedPeriods(): void
    {
        $objects = [];
        foreach ([
            "DTSTART:20251231T230000Z\r\nDTEND:20260101T000000Z", // ends at the window start
            "DTSTART:20260105T100000Z\r\nDTEND:20260105T100000Z", // zero length
            "DTSTART:20260106T100000Z\r\nDURATION:-PT1H",         // negative duration
            "DTSTART:20260303T000000Z\r\nDURATION:PT1H",          // starts at the window end
        ] as $i => $times) {
            $objects[] = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//a//EN\r\nBEGIN:VEVENT\r\nUID:$i\r\n"
                ."DTSTAMP:20260101T000000Z\r\n$times\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n");
        }
        $generator = new FreeBusyGenerator(
            new \DateTimeImmutable('2026-01-01T00:00:00Z'), new \DateTimeImmutable('2026-03-03T00:00:00Z'), $objects
        );
        self::assertCount(0, $generator->getResult()->VFREEBUSY->select('FREEBUSY'));
    }

    public function testInvertedEventDoesNotHideBusyTime(): void
    {
        $objects = [];
        foreach ([
            "DTSTART:20260105T120000Z\r\nDTEND:20260105T100000Z",
            "DTSTART:20260105T090000Z\r\nDTEND:20260105T120000Z",
        ] as $i => $times) {
            $objects[] = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//a//EN\r\nBEGIN:VEVENT\r\nUID:$i\r\n"
                ."DTSTAMP:20260101T000000Z\r\n$times\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n");
        }
        $generator = new FreeBusyGenerator(
            new \DateTimeImmutable('2026-01-01T00:00:00Z'), new \DateTimeImmutable('2026-03-03T00:00:00Z'), $objects
        );
        self::assertSame(
            ['20260105T090000Z/20260105T120000Z'],
            array_map(strval(...), $generator->getResult()->VFREEBUSY->select('FREEBUSY'))
        );
    }

    public static function unreadableEvents(): array
    {
        return [
            'DTSTART is a period' => ['DTSTART;VALUE=PERIOD:20260105T100000Z/PT1H'],
            'DTSTART is a text' => ['DTSTART;VALUE=TEXT:today'],
            'no DTSTART' => ['SUMMARY:x'],
            'DTSTART is not a date' => ['DTSTART:today'],
            'DTEND is a period' => ["DTSTART:20260105T100000Z\r\nDTEND;VALUE=PERIOD:20260105T100000Z/PT1H"],
            'DTEND is a text' => ["DTSTART:20260105T100000Z\r\nDTEND;VALUE=TEXT:later"],
            'DTEND is not a date' => ["DTSTART:20260105T100000Z\r\nDTEND:later"],
            'DURATION is not a duration' => ["DTSTART:20260105T100000Z\r\nDURATION:long"],
            'recurring, DTSTART is a text' => ["DTSTART;VALUE=TEXT:today\r\nRRULE:FREQ=DAILY;COUNT=3"],
            'recurring, no DTSTART' => ['RRULE:FREQ=DAILY;COUNT=3'],
            'recurring, unknown rule' => ["DTSTART:20260105T100000Z\r\nDURATION:PT1H\r\nRRULE:FREQ=SOMETIMES"],
        ];
    }

    /**
     * A stored event that cannot be read does not fail the whole report.
     */
    #[DataProvider('unreadableEvents')]
    public function testUnreadableEventDoesNotHideBusyTime(string $lines): void
    {
        $event = static fn (string $uid, string $lines) => "BEGIN:VEVENT\r\nUID:$uid\r\nDTSTAMP:20260101T000000Z\r\n$lines\r\nEND:VEVENT\r\n";
        $calendar = static fn (string $events) => Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//a//EN\r\n{$events}END:VCALENDAR\r\n");
        $generator = new FreeBusyGenerator(
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            new \DateTimeImmutable('2026-03-03T00:00:00Z'),
            [
                // Followed by an event of the same object, then of another one.
                $calendar($event('a', $lines).$event('b', "DTSTART:20260106T100000Z\r\nDTEND:20260106T110000Z")),
                $calendar($event('c', "DTSTART:20260107T100000Z\r\nDTEND:20260107T110000Z")),
            ]
        );
        self::assertSame(
            ['20260106T100000Z/20260106T110000Z', '20260107T100000Z/20260107T110000Z'],
            array_map(strval(...), $generator->getResult()->VFREEBUSY->select('FREEBUSY'))
        );
    }

    /**
     * An override that cannot be read does not hide the instances before it.
     */
    public function testUnreadableOverrideKeepsTheInstancesBeforeIt(): void
    {
        $generator = new FreeBusyGenerator(
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            new \DateTimeImmutable('2026-03-03T00:00:00Z'),
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//a//EN\r\n"
            ."BEGIN:VEVENT\r\nUID:a\r\nDTSTART:20260105T100000Z\r\nDTEND:20260105T110000Z\r\nRRULE:FREQ=DAILY;COUNT=5\r\nEND:VEVENT\r\n"
            ."BEGIN:VEVENT\r\nUID:a\r\nRECURRENCE-ID:20260108T100000Z\r\nDTSTART:20260108T100000Z\r\nDTEND:later\r\nEND:VEVENT\r\n"
            ."END:VCALENDAR\r\n"
        );
        self::assertSame(
            ['20260105T100000Z/20260105T110000Z', '20260106T100000Z/20260106T110000Z', '20260107T100000Z/20260107T110000Z'],
            array_map(strval(...), $generator->getResult()->VFREEBUSY->select('FREEBUSY'))
        );
    }

    /**
     * An AVAILABLE with neither DTEND nor DURATION makes no time free.
     */
    public function testVAvailabilityAvailableWithoutEnd(): void
    {
        $vavail = <<<ICS
BEGIN:VCALENDAR
BEGIN:VAVAILABILITY
DTSTART:20110101T000000Z
DTEND:20120101T000000Z
BEGIN:AVAILABLE
DTSTART:20110102T000000Z
END:AVAILABLE
END:VAVAILABILITY
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            'FREEBUSY;FBTYPE=BUSY-UNAVAILABLE:20110101T110000Z/20110103T110000Z',
            [],
            null,
            $vavail
        );
    }

    /**
     * An AVAILABLE without DTSTART is ignored: it makes no time free.
     */
    public function testVAvailabilityAvailableWithoutDtstart(): void
    {
        $vavail = <<<ICS
BEGIN:VCALENDAR
BEGIN:VAVAILABILITY
DTSTART:20110101T000000Z
DTEND:20120101T000000Z
BEGIN:AVAILABLE
DTEND:20110102T000000Z
END:AVAILABLE
BEGIN:AVAILABLE
DTSTART:20110102T000000Z
DTEND:20110102T010000Z
END:AVAILABLE
END:VAVAILABILITY
END:VCALENDAR
ICS;

        self::assertFreeBusyReport(
            "FREEBUSY;FBTYPE=BUSY-UNAVAILABLE:20110101T110000Z/20110102T000000Z\n".
            'FREEBUSY;FBTYPE=BUSY-UNAVAILABLE:20110102T010000Z/20110103T110000Z',
            [],
            null,
            $vavail
        );
    }

    public function testRdateOnlyEvent(): void
    {
        $vcal = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//a//EN\r\nBEGIN:VEVENT\r\nUID:b\r\n"
            ."DTSTAMP:20260102T000000Z\r\nDTSTART:20260106T080000Z\r\nDURATION:PT30M\r\n"
            ."RDATE:20260109T080000Z,20260112T080000Z\r\nEND:VEVENT\r\n"
            ."BEGIN:VEVENT\r\nUID:b\r\nDTSTAMP:20260102T000000Z\r\nRECURRENCE-ID:20260112T080000Z\r\n"
            ."DTSTART:20260112T100000Z\r\nDTEND:20260112T110000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n");
        $generator = new FreeBusyGenerator(
            new \DateTimeImmutable('2026-01-01T00:00:00Z'), new \DateTimeImmutable('2026-03-03T00:00:00Z'), $vcal
        );
        self::assertSame([
            '20260106T080000Z/20260106T083000Z',
            '20260109T080000Z/20260109T083000Z',
            '20260112T100000Z/20260112T110000Z',
        ], array_map(strval(...), $generator->getResult()->VFREEBUSY->select('FREEBUSY')));
    }

    public static function malformedVFreeBusyData(): array
    {
        return [
            'no FREEBUSY' => [''],
            'empty value' => ["FREEBUSY;FBTYPE=BUSY-UNAVAILABLE:\r\n"],
            'no slash' => ["FREEBUSY:20260310T120000Z\r\n"],
            'invalid start' => ["FREEBUSY:20260310T10Z/20260310T130000Z\r\n"],
            'invalid end' => ["FREEBUSY:20260310T120000Z/20201611T100000Z\r\n"],
            'invalid duration' => ["FREEBUSY:20260310T120000Z/PXT\r\n"],
        ];
    }

    #[DataProvider('malformedVFreeBusyData')]
    public function testMalformedVFreeBusyIsIgnored(string $freebusy): void
    {
        $vcal = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//a//EN\r\n"
            ."BEGIN:VEVENT\r\nUID:a\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260310T100000Z\r\nDURATION:PT1H\r\nEND:VEVENT\r\n"
            ."BEGIN:VFREEBUSY\r\nUID:fb\r\nDTSTAMP:20260101T000000Z\r\n{$freebusy}"
            ."FREEBUSY:20260311T100000Z/PT1H\r\nEND:VFREEBUSY\r\nEND:VCALENDAR\r\n");
        if ('' === $freebusy) {
            $vcal->VFREEBUSY->remove('FREEBUSY');
        }
        set_error_handler(fn (int $no, string $str, string $file, int $line) => throw new \ErrorException($str, 0, $no, $file, $line));
        try {
            $generator = new FreeBusyGenerator(
                new \DateTimeImmutable('2026-03-01T00:00:00Z'), new \DateTimeImmutable('2026-04-01T00:00:00Z'), $vcal
            );
            $result = $generator->getResult();
        } finally {
            restore_error_handler();
        }
        self::assertSame(
            '' === $freebusy ? ['20260310T100000Z/20260310T110000Z'] : ['20260310T100000Z/20260310T110000Z', '20260311T100000Z/20260311T110000Z'],
            array_map(strval(...), $result->VFREEBUSY->select('FREEBUSY'))
        );
    }

    public function testAvailableRruleIsBounded(): void
    {
        $availability = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//a//EN\r\n"
            ."BEGIN:VAVAILABILITY\r\nUID:av\r\nDTSTAMP:20260101T000000Z\r\n"
            ."BEGIN:AVAILABLE\r\nUID:a\r\nDTSTAMP:20260101T000000Z\r\n"
            ."DTSTART:20200101T090000Z\r\nDTEND:20200101T090001Z\r\nRRULE:FREQ=SECONDLY\r\n"
            ."END:AVAILABLE\r\nEND:VAVAILABILITY\r\nEND:VCALENDAR\r\n");
        $generator = new FreeBusyGenerator(
            new \DateTimeImmutable('2026-01-05T00:00:00Z'), new \DateTimeImmutable('2026-01-17T00:00:00Z')
        );
        $generator->setVAvailability($availability);

        $start = microtime(true);
        try {
            $generator->getResult();
            self::fail('Expected MaxInstancesExceededException');
        } catch (Recur\MaxInstancesExceededException) {
        }
        self::assertLessThan(2, microtime(true) - $start);
    }

    public function testOverrideWithoutMaster(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110102T100000Z
DTSTART:20110102T100000Z
DTEND:20110102T110000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport('FREEBUSY:20110102T100000Z/20110102T110000Z', $blob);
    }

    public function testOverridesWithoutMasterOfSameUid(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110102T100000Z
DTSTART:20110102T100000Z
DTEND:20110102T110000Z
END:VEVENT
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110102T140000Z
DTSTART:20110102T140000Z
DTEND:20110102T150000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport("FREEBUSY:20110102T100000Z/20110102T110000Z\nFREEBUSY:20110102T140000Z/20110102T150000Z", $blob);
    }

    public function testOverrideMovesNonRecurringMaster(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
END:VEVENT
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110101T120000Z
DTSTART:20110102T120000Z
DTEND:20110102T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport('FREEBUSY:20110102T120000Z/20110102T130000Z', $blob);
    }

    public function testCancelledOverrideIsNotBusy(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
RRULE:FREQ=DAILY;COUNT=2
END:VEVENT
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110102T120000Z
DTSTART:20110102T120000Z
DTEND:20110102T130000Z
STATUS:CANCELLED
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport('FREEBUSY:20110101T120000Z/20110101T130000Z', $blob);
    }

    public function testTransparentOverrideIsNotBusy(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
RRULE:FREQ=DAILY;COUNT=2
END:VEVENT
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110102T120000Z
DTSTART:20110102T120000Z
DTEND:20110102T130000Z
TRANSP:TRANSPARENT
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport('FREEBUSY:20110101T120000Z/20110101T130000Z', $blob);
    }

    public function testOpaqueOverrideOfTransparentSeriesIsBusy(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
RRULE:FREQ=DAILY;COUNT=2
TRANSP:TRANSPARENT
END:VEVENT
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110102T120000Z
DTSTART:20110102T120000Z
DTEND:20110102T130000Z
TRANSP:OPAQUE
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport('FREEBUSY:20110102T120000Z/20110102T130000Z', $blob);
    }

    public function testOverrideOfCancelledSeriesIsBusy(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
RRULE:FREQ=DAILY;COUNT=2
STATUS:CANCELLED
END:VEVENT
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110102T120000Z
DTSTART:20110102T120000Z
DTEND:20110102T130000Z
STATUS:CONFIRMED
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport('FREEBUSY:20110102T120000Z/20110102T130000Z', $blob);
    }

    public function testConfirmedOverrideOfTentativeSeriesIsBusy(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
RRULE:FREQ=DAILY;COUNT=2
STATUS:TENTATIVE
END:VEVENT
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110102T120000Z
DTSTART:20110102T120000Z
DTEND:20110102T130000Z
STATUS:CONFIRMED
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport("FREEBUSY;FBTYPE=BUSY-TENTATIVE:20110101T120000Z/20110101T130000Z\nFREEBUSY:20110102T120000Z/20110102T130000Z", $blob);
    }

    public function testTentativeOverrideOfConfirmedSeries(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
BEGIN:VEVENT
UID:foobar
DTSTART:20110101T120000Z
DTEND:20110101T130000Z
RRULE:FREQ=DAILY;COUNT=2
END:VEVENT
BEGIN:VEVENT
UID:foobar
RECURRENCE-ID:20110102T120000Z
DTSTART:20110102T120000Z
DTEND:20110102T130000Z
STATUS:TENTATIVE
END:VEVENT
END:VCALENDAR
ICS;

        self::assertFreeBusyReport("FREEBUSY:20110101T120000Z/20110101T130000Z\nFREEBUSY;FBTYPE=BUSY-TENTATIVE:20110102T120000Z/20110102T130000Z", $blob);
    }

    #[DataProvider('allDayMastersWithDateTimeRDate')]
    public function testAllDayMasterWithDateTimeRDateMatchesExpand(string $rdate): void
    {
        $vcal = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:a\r\nDTSTAMP:20260101T000000Z\r\n"
            ."DTSTART;VALUE=DATE:20260115\r\n$rdate\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );
        $zone = new \DateTimeZone('America/St_Johns');
        $start = new \DateTimeImmutable('2026-01-01T00:00:00Z');
        $end = new \DateTimeImmutable('2026-03-03T00:00:00Z');

        $periods = [];
        $result = (new FreeBusyGenerator($start, $end, $vcal, $zone))->getResult();
        foreach ($result->VFREEBUSY->select('FREEBUSY') as $freebusy) {
            $periods[] = (string) $freebusy;
        }

        self::assertSame([
            '20260109T033000Z/20260110T033000Z',
            '20260115T033000Z/20260116T033000Z',
        ], $periods);
    }

    public static function allDayMastersWithDateTimeRDate(): array
    {
        return [
            'date-time' => ['RDATE:20260109T080000Z'],
            'period' => ['RDATE;VALUE=PERIOD:20260109T080000Z/PT1H'],
            'date' => ['RDATE;VALUE=DATE:20260109'],
        ];
    }

    public function testRecurringEventWithUidZero(): void
    {
        $vcal = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//fuzz//EN\r\nBEGIN:VEVENT\r\nUID:0\r\n"
            ."DTSTAMP:20260101T000000Z\r\nDTSTART:20260106T080000Z\r\nDURATION:PT30M\r\nRRULE:FREQ=DAILY;COUNT=3\r\n"
            ."END:VEVENT\r\nEND:VCALENDAR\r\n");
        $generator = new FreeBusyGenerator(
            new \DateTimeImmutable('20260101T000000Z'),
            new \DateTimeImmutable('20260303T000000Z'),
            $vcal,
            new \DateTimeZone('UTC')
        );

        $periods = array_map(strval(...), $generator->getResult()->VFREEBUSY->select('FREEBUSY'));

        self::assertSame([
            '20260106T080000Z/20260106T083000Z',
            '20260107T080000Z/20260107T083000Z',
            '20260108T080000Z/20260108T083000Z',
        ], array_values($periods));
    }

    /**
     * A VFREEBUSY sharing the UID of a recurring event is not one of its
     * instances (#203).
     */
    public function testComponentSharingTheUidOfARecurringEventIsIgnored(): void
    {
        $obj = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//test//EN
BEGIN:VEVENT
UID:fb
DTSTAMP:20260101T000000Z
DTSTART:20260106T080000Z
DURATION:PT30M
RDATE:20260109T080000Z,20260112T080000Z
END:VEVENT
BEGIN:VFREEBUSY
UID:fb
DTSTAMP:20260101T000000Z
END:VFREEBUSY
END:VCALENDAR
ICS;
        $gen = new FreeBusyGenerator(
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            new \DateTimeImmutable('2026-03-01T00:00:00Z'),
            Reader::read($obj),
            new \DateTimeZone('UTC')
        );
        $result = $gen->getResult();
        self::assertSame(
            '20260106T080000Z/20260106T083000Z,20260109T080000Z/20260109T083000Z,20260112T080000Z/20260112T083000Z',
            implode(',', array_map(strval(...), $result->VFREEBUSY->select('FREEBUSY')))
        );
    }

    public function testVAvailabilityAndAvailablePropertiesAreIgnored(): void
    {
        $availability = Reader::read(
            "BEGIN:VCALENDAR\r\nVAVAILABILITY:x\r\nBEGIN:VAVAILABILITY\r\nUID:a\r\n"
            ."BEGIN:AVAILABLE\r\nUID:b\r\nDTSTART:20260105T090000Z\r\nDTEND:20260105T170000Z\r\nEND:AVAILABLE\r\n"
            ."AVAILABLE:y\r\nEND:VAVAILABILITY\r\nEND:VCALENDAR\r\n"
        );
        $gen = new FreeBusyGenerator(
            new \DateTimeImmutable('20260105T000000Z'),
            new \DateTimeImmutable('20260106T000000Z'),
            [],
            new \DateTimeZone('UTC')
        );
        $gen->setVAvailability($availability);
        $result = $gen->getResult();

        self::assertSame(
            ['20260105T000000Z/20260105T090000Z', '20260105T170000Z/20260106T000000Z'],
            array_map(strval(...), $result->VFREEBUSY->select('FREEBUSY'))
        );
    }

    public function testOnlyAVAvailabilityPropertyGivesNoAvailability(): void
    {
        $gen = new FreeBusyGenerator(
            new \DateTimeImmutable('20260105T000000Z'),
            new \DateTimeImmutable('20260106T000000Z'),
            [],
            new \DateTimeZone('UTC')
        );
        $gen->setVAvailability(Reader::read("BEGIN:VCALENDAR\r\nVAVAILABILITY:x\r\nEND:VCALENDAR\r\n"));

        self::assertSame([], $gen->getResult()->VFREEBUSY->select('FREEBUSY'));
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function childrenOfTheWrongKind(): array
    {
        $office = ['20260105T000000Z/20260105T090000Z', '20260105T170000Z/20260106T000000Z'];
        $available = "BEGIN:AVAILABLE\r\nUID:b\r\nDTSTART:20260105T090000Z\r\nDTEND:20260105T170000Z\r\nEND:AVAILABLE\r\n";

        return [
            'BUSYTYPE component' => ["BEGIN:BUSYTYPE\r\nEND:BUSYTYPE\r\n", $available, $office],
            'PRIORITY component' => ["BEGIN:PRIORITY\r\nEND:PRIORITY\r\n", $available, $office],
            'VAVAILABILITY DTSTART component' => ["BEGIN:DTSTART\r\nEND:DTSTART\r\n", $available, []],
            'VAVAILABILITY DTSTART text' => ["DTSTART;VALUE=TEXT:foo\r\n", $available, []],
            'VAVAILABILITY DTEND component' => ["BEGIN:DTEND\r\nEND:DTEND\r\n", $available, []],
            'VAVAILABILITY DTSTART not a date' => ["DTSTART:garbage\r\n", $available, []],
            'VAVAILABILITY DURATION not a duration' => ["DTSTART:20260105T000000Z\r\nDURATION:xx\r\n", $available, []],
            'VAVAILABILITY DURATION component' => ["DTSTART:20260105T000000Z\r\nBEGIN:DURATION\r\nEND:DURATION\r\n", $available, []],
            'RRULE component' => ['', str_replace('UID:b', "UID:b\r\nBEGIN:RRULE\r\nEND:RRULE", $available), $office],
            'AVAILABLE DTEND component' => ['', str_replace('DTEND:20260105T170000Z', "BEGIN:DTEND\r\nEND:DTEND", $available), ['20260105T000000Z/20260106T000000Z']],
            'AVAILABLE DTEND text' => ['', str_replace('DTEND:', 'DTEND;VALUE=TEXT:', $available), ['20260105T000000Z/20260106T000000Z']],
            'AVAILABLE DURATION component' => ['', str_replace('DTEND:20260105T170000Z', "BEGIN:DURATION\r\nEND:DURATION", $available), ['20260105T000000Z/20260106T000000Z']],
        ];
    }

    /**
     * A child that is not the property these components expect is ignored,
     * or makes its component one that cannot be placed, as a value that does
     * not parse does: such a VAVAILABILITY is skipped, as an AVAILABLE is.
     *
     * @param list<string> $expected
     */
    #[DataProvider('childrenOfTheWrongKind')]
    public function testAvailabilityChildOfTheWrongKindDoesNotThrow(string $vavailabilityChildren, string $available, array $expected): void
    {
        $gen = new FreeBusyGenerator(
            new \DateTimeImmutable('20260105T000000Z'),
            new \DateTimeImmutable('20260106T000000Z'),
            [],
            new \DateTimeZone('UTC')
        );
        $gen->setVAvailability(Reader::read(
            "BEGIN:VCALENDAR\r\nBEGIN:VAVAILABILITY\r\nUID:a\r\n".$vavailabilityChildren.$available."END:VAVAILABILITY\r\n"
            ."BEGIN:VAVAILABILITY\r\nUID:c\r\nPRIORITY:9\r\nDTSTART:20270101T000000Z\r\nEND:VAVAILABILITY\r\nEND:VCALENDAR\r\n"
        ));

        self::assertSame($expected, array_map(strval(...), $gen->getResult()->VFREEBUSY->select('FREEBUSY')));
    }

    /**
     * A VFREEBUSY stored next to an event counts against the bound with the
     * values of its FREEBUSY properties.
     */
    public function testTooManyFreeBusyValuesThrow(): void
    {
        $vcal = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VFREEBUSY\r\nUID:fb\r\n"
            ."FREEBUSY;FBTYPE=BUSY:20260106T080000Z/PT1H,20260107T080000Z/PT1H\r\n"
            ."FREEBUSY;FBTYPE=X-OTHER:20260108T080000Z/PT1H,20260109T080000Z/PT1H\r\n"
            ."END:VFREEBUSY\r\nEND:VCALENDAR\r\n");
        $generator = new FreeBusyGenerator(
            new \DateTimeImmutable('20260101T000000Z'),
            new \DateTimeImmutable('20260201T000000Z'),
            $vcal,
            new \DateTimeZone('UTC')
        );

        $maxFreeBusyPeriods = Settings::$maxFreeBusyPeriods;
        Settings::$maxFreeBusyPeriods = 3;
        try {
            $this->expectException(Recur\MaxInstancesExceededException::class);
            $generator->getResult();
        } finally {
            Settings::$maxFreeBusyPeriods = $maxFreeBusyPeriods;
        }
    }

    public function testPropertyNamedLikeAComponentDoesNotHideIt(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nVFREEBUSY:x\r\n"
            ."BEGIN:VFREEBUSY\r\nUID:fb\r\nDTSTAMP:20260101T000000Z\r\n"
            ."FREEBUSY:20260110T100000Z/20260110T120000Z\r\nEND:VFREEBUSY\r\nEND:VCALENDAR\r\n";
        $vcal = Reader::read($ics);
        self::assertInstanceOf(Component\VCalendar::class, $vcal);

        self::assertCount(1, $vcal->getBaseComponents());

        $gen = new FreeBusyGenerator(
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            new \DateTimeImmutable('2026-03-01T00:00:00Z'),
            $vcal
        );
        self::assertSame('20260110T100000Z/20260110T120000Z', (string) $gen->getResult()->VFREEBUSY->FREEBUSY);
    }

    public function testPropertyNamedVEventDoesNotBreakTheGenerator(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nVEVENT:x\r\n"
            ."BEGIN:VEVENT\r\nUID:ev\r\nDTSTAMP:20260101T000000Z\r\n"
            ."DTSTART:20260105T100000Z\r\nDTEND:20260105T110000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $gen = new FreeBusyGenerator(
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            new \DateTimeImmutable('2026-03-01T00:00:00Z'),
            Reader::read($ics)
        );
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            $result = $gen->getResult();
        } finally {
            restore_error_handler();
        }
        self::assertSame('20260105T100000Z/20260105T110000Z', (string) $result->VFREEBUSY->FREEBUSY);
    }

    public function testAllDayEventWithHourlyRuleIsBusyForItsDaysOnly(): void
    {
        $blob = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//test//EN
BEGIN:VEVENT
UID:a
DTSTAMP:20260101T000000Z
DTSTART;VALUE=DATE:20260115
RRULE:FREQ=HOURLY;COUNT=24
END:VEVENT
END:VCALENDAR
ICS;
        $utc = new \DateTimeZone('UTC');
        $generator = new FreeBusyGenerator(
            new \DateTimeImmutable('20260101T000000Z'),
            new \DateTimeImmutable('20260201T000000Z'),
            [Reader::read($blob)],
            $utc
        );
        $freebusy = $generator->getResult()->VFREEBUSY->FREEBUSY;

        // the instances are all on 2026-01-15: one day of busy time
        self::assertSame('20260115T000000Z/20260116T000000Z', (string) $freebusy);

        // and expand() agrees: one all-day instance, not 24 copies of it
        $expanded = Reader::read($blob)->expand(
            new \DateTimeImmutable('20260101T000000Z'),
            new \DateTimeImmutable('20260201T000000Z'),
            $utc
        );
        self::assertCount(1, $expanded->select('VEVENT'));
    }
}
