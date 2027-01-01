<?php

namespace Sabre\VObject\Component;

use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\MaxInstancesExceededException;
use Sabre\VObject\Settings;
use Sabre\VObject\Writer;

/**
 * The size of what VCalendar::expand() makes of an event with many instances.
 */
#[Medium]
class VCalendarExpandSizeTest extends TestCase
{
    private int $maxExpandedLines;

    protected function setUp(): void
    {
        $this->maxExpandedLines = Settings::$maxExpandedLines;
    }

    protected function tearDown(): void
    {
        Settings::$maxExpandedLines = $this->maxExpandedLines;
    }

    private static function calendar(string $rule, string $more): VCalendar
    {
        $calendar = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:x\r\nDTSTAMP:20260101T000000Z\r\n"
            ."DTSTART:20260105T100000Z\r\n$rule\r\n{$more}END:VEVENT\r\nEND:VCALENDAR\r\n"
        );
        self::assertInstanceOf(VCalendar::class, $calendar);

        return $calendar;
    }

    private static function expand(VCalendar $calendar): VCalendar
    {
        return $calendar->expand(new \DateTimeImmutable('2026-01-01T00:00:00Z'), new \DateTimeImmutable('2026-03-01T00:00:00Z'));
    }

    public function testTheInstancesShareWhatTheyHaveInCommon(): void
    {
        $calendar = self::calendar(
            'RRULE:FREQ=HOURLY;COUNT=400',
            str_repeat("X-A:1\r\n", 1000)."CREATED;TZID=Europe/Paris:20260101T010000\r\n"
        );

        $before = memory_get_usage();
        $expanded = self::expand($calendar);
        // 400 copies of the event take more than 150 MB.
        self::assertLessThan(20_000_000, memory_get_usage() - $before);

        $events = $expanded->select('VEVENT');
        self::assertCount(400, $events);
        self::assertSame('20260101T000000Z', (string) $events[399]->CREATED);

        // They are still independent.
        $events[0]->{'X-A'}->setValue('2');
        self::assertSame('2', (string) $events[0]->{'X-A'});
        self::assertSame('1', (string) $events[1]->{'X-A'});
        self::assertSame($events[1], $events[1]->{'X-A'}->parent);
        self::assertSame($expanded, $events[1]->{'X-A'}->root);
    }

    /**
     * The other formats read what the instances share without copying it.
     */
    public function testTheInstancesStaySharedOnceWrittenInJsonOrXml(): void
    {
        $calendar = self::calendar('RRULE:FREQ=HOURLY;COUNT=100', str_repeat("X-A:1\r\n", 1000));
        $expanded = self::expand($calendar);

        $before = memory_get_usage();
        $json = json_encode($expanded);
        $xml = Writer::writeXml($expanded);
        self::assertLessThan(20_000_000, memory_get_usage() - $before);

        // Each instance now has its own copies.
        foreach ($expanded->select('VEVENT') as $event) {
            self::assertCount(1004, $event->children());
        }
        self::assertSame(json_encode($expanded), $json);
        self::assertSame(Writer::writeXml($expanded), $xml);
    }

    public function testALargeEventWithManyInstancesIsRefused(): void
    {
        $calendar = self::calendar('RRULE:FREQ=HOURLY;COUNT=500', str_repeat("X-A:1\r\n", 20000));

        $this->expectException(MaxInstancesExceededException::class);
        $this->expectExceptionMessage('The expanded events have more than 500000 lines');
        self::expand($calendar);
    }

    public function testALongValueCountsForItsSize(): void
    {
        $attachment = 'ATTACH;ENCODING=BASE64;VALUE=BINARY:'.str_repeat('YWFh', 250000)."\r\n";
        self::assertCount(50, self::expand(self::calendar('RRULE:FREQ=DAILY;COUNT=50', $attachment))->select('VEVENT'));

        // 6 lines, one for DESCRIPTION and 7 for its size, 4 times.
        $calendar = self::calendar('RRULE:FREQ=DAILY;COUNT=5', 'DESCRIPTION:'.str_repeat('a', 7000)."\r\n");
        Settings::$maxExpandedLines = 60;
        self::assertCount(5, self::expand($calendar)->select('VEVENT'));

        Settings::$maxExpandedLines = 50;
        $this->expectException(MaxInstancesExceededException::class);
        self::expand($calendar);
    }

    public function testTheLimitIsForAllTheEvents(): void
    {
        // An instance has 6 lines, and the first one of each event is free.
        $calendar = self::calendar('RRULE:FREQ=DAILY;COUNT=5', '');
        $other = clone $calendar->VEVENT;
        $other->UID = 'y';
        $calendar->add($other);

        Settings::$maxExpandedLines = 48;
        self::assertCount(10, self::expand($calendar)->select('VEVENT'));

        Settings::$maxExpandedLines = 47;
        $this->expectException(MaxInstancesExceededException::class);
        self::expand($calendar);
    }

    public function testTheLimitCanBeDisabled(): void
    {
        Settings::$maxExpandedLines = -1;

        self::assertCount(5, self::expand(self::calendar('RRULE:FREQ=DAILY;COUNT=5', ''))->select('VEVENT'));
    }

    public function testADateOfTheMasterThatIsNotValidIsOnlyReadForAnInstance(): void
    {
        $calendar = self::calendar('RRULE:FREQ=DAILY;COUNT=5', "CREATED:x\r\n");

        self::assertCount(0, $calendar->expand(new \DateTimeImmutable('2027-01-01'), new \DateTimeImmutable('2027-02-01'))->select('VEVENT'));

        $this->expectException(InvalidDataException::class);
        self::expand($calendar);
    }
}
