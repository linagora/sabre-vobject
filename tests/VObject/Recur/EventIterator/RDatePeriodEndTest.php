<?php

namespace Sabre\VObject\Recur\EventIterator;

use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\EventIterator;

class RDatePeriodEndTest extends TestCase
{
    private const ICS = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
UID:u
DTSTART:20240325T090000Z
DTEND:20240325T100000Z
RDATE;VALUE=PERIOD:20240401T090000Z/20240401T170000Z,20240402T090000Z/PT2H
END:VEVENT
END:VCALENDAR
ICS;

    /**
     * @return array<string, string>
     */
    private static function ends(string $ics): array
    {
        $it = new EventIterator(Reader::read($ics), 'u');
        $ends = [];
        foreach ($it as $start) {
            $ends[$start->format('Ymd\THis')] = $it->getDtEnd()->format('Ymd\THis');
        }

        return $ends;
    }

    public function testPeriodGivesTheInstanceItsEnd(): void
    {
        self::assertSame([
            '20240325T090000' => '20240325T100000',
            '20240401T090000' => '20240401T170000',
            '20240402T090000' => '20240402T110000',
        ], self::ends(self::ICS));
    }

    public function testTimeRangeAfterTheMasterDuration(): void
    {
        $vcal = Reader::read(self::ICS);
        self::assertTrue($vcal->VEVENT->isInTimeRange(
            new \DateTimeImmutable('2024-04-01T12:00:00Z'),
            new \DateTimeImmutable('2024-04-01T13:00:00Z')
        ));
    }

    public function testExpandWritesThePeriodEnd(): void
    {
        $expanded = Reader::read(self::ICS)->expand(
            new \DateTimeImmutable('2024-04-01T00:00:00Z'),
            new \DateTimeImmutable('2024-04-02T00:00:00Z')
        );
        self::assertSame('20240401T170000Z', (string) $expanded->VEVENT->DTEND);
    }

    public function testMasterWithDurationOrNoEnd(): void
    {
        foreach (["DURATION:PT1H\n", ''] as $end) {
            $ics = "BEGIN:VCALENDAR\nVERSION:2.0\nBEGIN:VEVENT\nUID:u\nDTSTART:20240325T090000Z\n{$end}RDATE;VALUE=PERIOD:20240401T090000Z/20240401T170000Z\nEND:VEVENT\nEND:VCALENDAR\n";
            self::assertSame([
                '20240325T090000' => '' === $end ? '20240325T090000' : '20240325T100000',
                '20240401T090000' => '20240401T170000',
            ], self::ends($ics));

            $expanded = Reader::read($ics)->expand(
                new \DateTimeImmutable('2024-04-01T00:00:00Z'),
                new \DateTimeImmutable('2024-04-02T00:00:00Z')
            );
            self::assertSame('20240401T170000Z', (string) $expanded->VEVENT->DTEND);
            self::assertNull($expanded->VEVENT->DURATION);
        }
    }

    public function testPeriodAtTheMasterStartKeepsTheMasterEnd(): void
    {
        $ics = str_replace('20240401T090000Z/20240401T170000Z', '20240325T090000Z/20240325T170000Z', self::ICS);
        self::assertSame('20240325T100000', self::ends($ics)['20240325T090000']);
    }

    public function testAllDayMasterCoversTheDaysOfThePeriod(): void
    {
        $ics = "BEGIN:VCALENDAR\nVERSION:2.0\nBEGIN:VEVENT\nUID:u\nDTSTART;VALUE=DATE:20240325\nRDATE;VALUE=PERIOD:20240401T090000Z/20240402T100000Z,20240410T090000Z/PT1H\nEND:VEVENT\nEND:VCALENDAR\n";
        self::assertSame([
            '20240325T000000' => '20240326T000000',
            '20240401T000000' => '20240403T000000',
            '20240410T000000' => '20240411T000000',
        ], self::ends($ics));
    }

    public function testPeriodWithoutReadableEndLastsAsTheMaster(): void
    {
        $ics = str_replace('20240401T090000Z/20240401T170000Z', '20240401T090000Z/garbage', self::ICS);
        self::assertSame('20240401T100000', self::ends($ics)['20240401T090000']);
    }

    /**
     * A duration that takes the end of a period past the year 9999 ends it
     * on 9999-12-31, as for any other date of the iterator. P10000000D ends
     * in 29403 and P3000000D in 10237, years PHP misreads from text.
     */
    public function testPeriodEndingPastYear9999EndsIn9999(): void
    {
        $starts = [
            ':20240325T090000Z' => '99991231T235959Z',
            ';TZID=Pacific/Kiritimati:20240325T090000' => '99991231T235959Z',
            ';VALUE=DATE:20240325' => '99991231',
        ];
        foreach (['P10000000D', 'P3000000D'] as $duration) {
            foreach ($starts as $dtStart => $dtEnd) {
                $ics = "BEGIN:VCALENDAR\nVERSION:2.0\nBEGIN:VEVENT\nUID:u\nDTSTART{$dtStart}\nRDATE;VALUE=PERIOD:20240401T090000Z/{$duration}\nEND:VEVENT\nEND:VCALENDAR\n";
                $vcal = Reader::read($ics);

                $it = new EventIterator($vcal, 'u');
                $it->fastForward(new \DateTimeImmutable('2024-04-01T00:00:00Z'));
                self::assertSame('9999-12-31', $it->getDtEnd()->format('Y-m-d'), $duration.$dtStart);

                self::assertTrue($vcal->VEVENT->isInTimeRange(
                    new \DateTimeImmutable('9000-01-01T00:00:00Z'),
                    new \DateTimeImmutable('9000-01-02T00:00:00Z')
                ), $duration.$dtStart);

                $expanded = $vcal->expand(
                    new \DateTimeImmutable('2024-04-01T00:00:00Z'),
                    new \DateTimeImmutable('2024-04-02T00:00:00Z')
                );
                self::assertSame($dtEnd, (string) $expanded->VEVENT->DTEND, $duration.$dtStart);
            }
        }
    }

    /**
     * In Atlantic/Azores midnight happens twice on 2024-10-27: an all-day
     * RDATE on that day is the same instant as its RECURRENCE-ID and EXDATE.
     */
    public function testAllDayRDateOnAnAmbiguousMidnight(): void
    {
        $base = "BEGIN:VCALENDAR\nVERSION:2.0\nBEGIN:VEVENT\nUID:u\nDTSTART;VALUE=DATE:20241020\nRDATE;VALUE=DATE:20241027\n%sEND:VEVENT\n%sEND:VCALENDAR\n";
        $azores = new \DateTimeZone('Atlantic/Azores');
        $count = static fn (string $ics): int => iterator_count(new EventIterator(Reader::read($ics), 'u', $azores));

        $override = "BEGIN:VEVENT\nUID:u\nDTSTART;VALUE=DATE:20241027\nRECURRENCE-ID;VALUE=DATE:20241027\nEND:VEVENT\n";
        self::assertSame(2, $count(sprintf($base, '', $override)));
        self::assertSame(1, $count(sprintf($base, "EXDATE;VALUE=DATE:20241027\n", '')));
    }
}
