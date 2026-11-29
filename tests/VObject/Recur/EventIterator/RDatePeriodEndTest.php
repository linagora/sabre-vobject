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
}
