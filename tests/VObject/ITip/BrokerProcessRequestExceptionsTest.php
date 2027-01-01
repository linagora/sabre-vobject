<?php

namespace Sabre\VObject\ITip;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Reader;

/**
 * Which stored exceptions to a recurring event a REQUEST replaces, and in
 * which order the events are left.
 */
class BrokerProcessRequestExceptionsTest extends TestCase
{
    private const NEW_YORK = "BEGIN:VTIMEZONE\r\nTZID:Office\r\nBEGIN:STANDARD\r\nDTSTART:19700101T000000\r\n"
        ."TZOFFSETFROM:-0500\r\nTZOFFSETTO:-0500\r\nEND:STANDARD\r\nEND:VTIMEZONE\r\n";

    private static function calendar(string ...$components): VCalendar
    {
        return Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:x\r\n".implode('', $components)."END:VCALENDAR\r\n");
    }

    private static function event(string $summary, ?string $recurrenceId = null): string
    {
        return "BEGIN:VEVENT\r\nUID:x\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260101T100000Z\r\n"
            .(null === $recurrenceId ? "RRULE:FREQ=DAILY\r\n" : "RECURRENCE-ID$recurrenceId\r\n")
            ."ORGANIZER:mailto:organizer@example.org\r\nATTENDEE:mailto:attendee@example.org\r\nSUMMARY:$summary\r\nEND:VEVENT\r\n";
    }

    private static function process(VCalendar $stored, VCalendar $request): void
    {
        $message = new Message();
        $message->component = 'VEVENT';
        $message->method = 'REQUEST';
        $message->uid = 'x';
        $message->sender = 'mailto:organizer@example.org';
        $message->recipient = 'mailto:attendee@example.org';
        $message->message = $request;

        self::assertSame($stored, (new Broker())->processMessage($message, $stored));
    }

    /**
     * @return string[]
     */
    private static function summaries(VCalendar $calendar): array
    {
        return array_values(array_map(
            static fn ($event) => $event instanceof Component ? (string) $event->SUMMARY : 'property '.$event,
            $calendar->select('VEVENT')
        ));
    }

    /**
     * @return iterable<string, array{string[], string[], string[]}>
     */
    public static function requests(): iterable
    {
        $first = ':20260102T100000Z';
        $second = ':20260103T100000Z';
        $third = ':20260104T100000Z';
        $stored = [self::event('master'), self::event('1', $first), self::event('2', $second), self::event('3', $third)];

        yield 'replaced exceptions go last, in the order of the request' => [
            $stored,
            [self::event('new 3', $third), self::event('new 1', $first)],
            ['master', '2', 'new 3', 'new 1'],
        ];
        yield 'an exception that is not stored is added' => [
            $stored,
            [self::event('new', ':20260109T100000Z')],
            ['master', '1', '2', '3', 'new'],
        ];
        yield 'only the first of two stored exceptions of the same date is replaced' => [
            [self::event('1a', $first), self::event('2', $second), self::event('1b', $first)],
            [self::event('new 1', $first)],
            ['2', '1b', 'new 1'],
        ];
        yield 'as many stored exceptions of the same date are replaced as the request has' => [
            [self::event('1a', $first), self::event('2', $second), self::event('1b', $first)],
            [self::event('new 1a', $first), self::event('new 1b', $first)],
            ['2', 'new 1a', 'new 1b'],
        ];
        yield 'the last of two exceptions of the same date in the request is kept' => [
            $stored,
            [self::event('new 1a', $first), self::event('new 1b', $first)],
            ['master', '2', '3', 'new 1b'],
        ];
        yield 'a master replaces everything, and so does a later exception of the same date' => [
            $stored,
            [self::event('new 1a', $first), self::event('new master'), self::event('new 1b', $first)],
            ['new master', 'new 1b'],
        ];
        yield 'two masters are both kept' => [
            $stored,
            [self::event('new master a'), self::event('new 1', $first), self::event('new master b')],
            ['new master a', 'new 1', 'new master b'],
        ];
        yield 'a date is the same in another time zone' => [
            $stored,
            [self::event('paris 1', ';TZID=Europe/Paris:20260102T110000'), self::event('office 2', ';TZID=Office:20260103T050000'), self::NEW_YORK],
            ['master', '3', 'paris 1', 'office 2'],
        ];
        yield 'a date only is midnight' => [
            [self::event('day', ';VALUE=DATE:20260102'), self::event('1', $first)],
            [self::event('new', ':20260102T000000Z')],
            ['1', 'new'],
        ];
        yield 'THISANDFUTURE is compared by its date' => [
            $stored,
            [self::event('new', ';RANGE=THISANDFUTURE:20260103T100000Z')],
            ['master', '1', '3', 'new'],
        ];
        yield 'a property named VEVENT is not an event' => [
            [self::event('1', $first), "VEVENT:x\r\n", self::event('2', $second)],
            [self::event('new 2', $second)],
            ['1', 'property x', 'new 2'],
        ];
        yield 'a stored date that is not valid, after the one to replace' => [
            [self::event('1', $first), self::event('invalid', ':tomorrow')],
            [self::event('new 1', $first)],
            ['invalid', 'new 1'],
        ];
        yield 'a date that is not valid, without any exception to compare it with' => [
            [self::event('master')],
            [self::event('invalid', ':tomorrow')],
            ['master', 'invalid'],
        ];
    }

    /**
     * @param string[] $stored
     * @param string[] $request
     * @param string[] $expected
     */
    #[DataProvider('requests')]
    public function testEventsLeft(array $stored, array $request, array $expected): void
    {
        $stored = self::calendar(...$stored);
        $request = self::calendar(...$request);
        $requestText = $request->serialize();

        self::process($stored, $request);

        self::assertSame($expected, self::summaries($stored));
        self::assertSame($requestText, $request->serialize());
        foreach ($stored->getComponents() as $component) {
            self::assertSame($stored, $component->parent);
        }
    }

    public function testTheTimeZonesAreThoseOfTheRequest(): void
    {
        $stored = self::calendar(self::NEW_YORK, self::event('1', ';TZID=Office:20260102T050000'));

        self::process($stored, self::calendar(str_replace('-0500', '+0200', self::NEW_YORK), self::event('new', ';TZID=Office:20260102T050000')));

        self::assertSame(['new'], self::summaries($stored));
        $timezones = $stored->select('VTIMEZONE');
        self::assertCount(1, $timezones);
        self::assertStringContainsString('TZOFFSETTO:+0200', reset($timezones)->serialize());
    }

    /**
     * @return iterable<string, array{string[], string[]}>
     */
    public static function invalidDates(): iterable
    {
        $first = ':20260102T100000Z';
        $second = ':20260103T100000Z';

        yield 'stored, before the one to replace' => [
            [self::event('1', $first), self::event('invalid', ':tomorrow'), self::event('2', $second)],
            [self::event('new 1', $first), self::event('new 2', $second)],
        ];
        yield 'in the request' => [
            [self::event('1', $first), self::event('2', $second)],
            [self::event('new 1', $first), self::event('invalid', ':tomorrow')],
        ];
        yield 'in the request, onto an object with a time zone' => [
            [self::NEW_YORK, self::event('1', ';TZID=Office:20260102T050000')],
            [self::NEW_YORK, self::event('invalid', ':tomorrow')],
        ];
        yield 'in the request, with a master' => [
            [self::NEW_YORK, "VEVENT:x\r\n", self::event('master'), self::event('1', $first)],
            [self::NEW_YORK, self::event('new master'), self::event('new 1', $first), self::event('invalid', ':tomorrow')],
        ];
    }

    /**
     * @param string[] $stored
     * @param string[] $request
     */
    #[DataProvider('invalidDates')]
    public function testARequestWithADateThatIsNotValidChangesNothing(array $stored, array $request): void
    {
        $stored = self::calendar(...$stored);
        $before = $stored->serialize();

        try {
            self::process($stored, self::calendar(...$request));
            self::fail('The date is not valid');
        } catch (InvalidDataException) {
            self::assertSame($before, $stored->serialize());
        }
        foreach ($stored->getComponents() as $component) {
            self::assertSame($stored, $component->parent);
        }
    }
}
