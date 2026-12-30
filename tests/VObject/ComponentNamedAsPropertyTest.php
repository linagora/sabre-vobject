<?php

namespace Sabre\VObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Splitter\ICalendar;

/**
 * The parser accepts a component with the name of a property
 * ("BEGIN:RRULE"), and such an object may be stored: reading it gives a
 * result or an InvalidDataException, not an Error, and does not hide the
 * other events.
 */
class ComponentNamedAsPropertyTest extends TestCase
{
    private const OTHER = "BEGIN:VEVENT\r\nUID:other\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260112T100000Z\r\nDTEND:20260112T110000Z\r\nEND:VEVENT\r\n";

    private static function calendar(string $components): VCalendar
    {
        return Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:x\r\n".$components."END:VCALENDAR\r\n");
    }

    private static function component(string $name): string
    {
        return "BEGIN:$name\r\nEND:$name\r\n";
    }

    private static function event(string $lines): string
    {
        return "BEGIN:VEVENT\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260110T100000Z\r\n".$lines."END:VEVENT\r\n";
    }

    /**
     * @return array<string, array{string, bool, bool}> the lines of an event,
     *                                                  whether expand() accepts it, whether it is busy
     */
    public static function events(): array
    {
        $end = "DTEND:20260110T110000Z\r\n";
        $uid = "UID:a\r\n";
        $rule = "RRULE:FREQ=DAILY;COUNT=1\r\n";

        return [
            'RRULE' => [$uid.$end.self::component('RRULE'), false, false],
            'RRULE with an RDATE' => [$uid.$end."RDATE:20260110T100000Z\r\n".self::component('RRULE'), false, false],
            'RDATE' => [$uid.$end.self::component('RDATE'), false, false],
            'RDATE after an RDATE' => [$uid.$end."RDATE:20260110T100000Z\r\n".self::component('RDATE'), false, false],
            'EXDATE' => [$uid.$end.$rule.self::component('EXDATE'), false, false],
            'DURATION' => [$uid.self::component('DURATION'), false, false],
            'DURATION of a recurring event' => [$uid.$rule.self::component('DURATION'), false, false],
            'STATUS' => [$uid.$end.self::component('STATUS'), true, true],
            'STATUS of a recurring event' => [$uid.$end.$rule.self::component('STATUS'), true, true],
            'TRANSP' => [$uid.$end.self::component('TRANSP'), true, true],
            'UID' => [$end.self::component('UID'), true, true],
            'TRANSP before the property' => [$uid.$end.self::component('TRANSP')."TRANSP:TRANSPARENT\r\n", true, false],
            'STATUS before the property' => [$uid.$end.self::component('STATUS')."STATUS:CANCELLED\r\n", true, false],
            'UID before the property' => [self::component('UID').$uid.$end.$rule, true, true],
            'no UID in a recurring event' => [$end.$rule, false, false],
            'UID of a recurring event' => [$end.$rule.self::component('UID'), false, false],
        ];
    }

    #[DataProvider('events')]
    public function testEvent(string $lines, bool $expands, bool $busy): void
    {
        $start = new \DateTimeImmutable('2026-01-01');
        $end = new \DateTimeImmutable('2026-02-01');

        $report = (new FreeBusyGenerator($start, $end, self::calendar(self::event($lines).self::OTHER)))->getResult()->serialize();
        self::assertStringContainsString('20260112T100000Z/20260112T110000Z', $report);
        self::assertSame($busy, str_contains($report, '20260110T100000Z/20260110T110000Z'));

        try {
            self::assertCount(2, self::calendar(self::event($lines).self::OTHER)->expand($start, $end)->VEVENT);
            self::assertTrue($expands);
        } catch (InvalidDataException) {
            self::assertFalse($expands);
        }

        self::calendar(self::event($lines))->validate(Node::PROFILE_CALDAV);
    }

    public function testAUidThatIsAComponentIsInvalid(): void
    {
        $messages = array_column(self::calendar(self::event(self::component('UID')))->validate(Node::PROFILE_CALDAV), 'level', 'message');

        self::assertSame(3, $messages['The UID property of a VEVENT component must not be empty'] ?? null);
        self::assertCount(1, self::calendar(self::event(self::component('UID')).self::OTHER)->getByUID('other'));
    }

    public function testTodoAndAlarm(): void
    {
        $start = new \DateTimeImmutable('2026-01-01');
        $end = new \DateTimeImmutable('2026-02-01');
        $todo = "BEGIN:VTODO\r\nUID:a\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260110T100000Z\r\n";

        self::assertTrue(self::calendar($todo.self::component('DURATION')."END:VTODO\r\n")->VTODO->isInTimeRange($start, $end));
        self::assertSame([], self::calendar($todo.self::component('DUE')."END:VTODO\r\n")->validate());

        $alarm = "UID:a\r\nBEGIN:VALARM\r\nACTION:DISPLAY\r\nDESCRIPTION:x\r\nTRIGGER%s:-PT5M\r\n%sEND:VALARM\r\n%s";
        $withRepeat = self::event(sprintf($alarm, '', "DURATION:PT1M\r\n".self::component('REPEAT'), ''));
        self::assertTrue(self::calendar($withRepeat)->VEVENT->VALARM->isInTimeRange($start, $end));

        foreach ([
            self::event(sprintf($alarm, '', "REPEAT:1\r\n".self::component('DURATION'), '')),
            self::event(sprintf($alarm, ';RELATED=END', '', self::component('DURATION'))),
        ] as $event) {
            try {
                self::calendar($event)->VEVENT->VALARM->isInTimeRange($start, $end);
                self::fail($event);
            } catch (InvalidDataException $e) {
                self::assertStringContainsString('DURATION', $e->getMessage());
            }
        }
    }

    public function testTzidAndSplitter(): void
    {
        $timeZone = "BEGIN:VTIMEZONE\r\n".self::component('TZID')."END:VTIMEZONE\r\n";
        self::assertSame(date_default_timezone_get(), self::calendar($timeZone)->VTIMEZONE->getTimeZone()->getName());

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, self::calendar($timeZone.self::event(self::component('UID')).self::OTHER)->serialize());
        rewind($stream);
        $splitter = new ICalendar($stream);
        $uids = [];
        while ($object = $splitter->getNext()) {
            $uids[] = (string) $object->VEVENT->UID;
        }
        self::assertCount(2, $uids);
        self::assertStringEndsWith('-vobjectimport', $uids[0]);
        self::assertSame('other', $uids[1]);
    }

    public function testAComponentBeforeTheUidDoesNotSplitASeries(): void
    {
        $series = self::event(self::component('UID')."UID:a\r\nDTEND:20260110T110000Z\r\nRRULE:FREQ=DAILY;COUNT=2\r\n")
            .self::event("UID:a\r\nRECURRENCE-ID:20260111T100000Z\r\n");

        self::assertCount(2, self::calendar($series)->getByUID('a'));

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, self::calendar($series)->serialize());
        rewind($stream);
        $splitter = new ICalendar($stream);
        self::assertCount(2, $splitter->getNext()->getByUID('a'));
        self::assertNull($splitter->getNext());
    }
}
