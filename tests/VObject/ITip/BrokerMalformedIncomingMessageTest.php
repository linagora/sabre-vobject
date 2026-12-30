<?php

namespace Sabre\VObject\ITip;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Reader;

/**
 * Incoming iTIP messages, or stored objects, missing a property the broker
 * reads (ATTENDEE, PARTSTAT, a master event) or holding another value type
 * (RECURRENCE-ID;VALUE=PERIOD, ATTENDEE;VALUE=PERIOD) must not make the broker
 * fatal.
 */
class BrokerMalformedIncomingMessageTest extends TestCase
{
    private const EXISTING = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:meeting-1\r\n"
        ."DTSTART:20260302T090000Z\r\nDTEND:20260302T100000Z\r\nORGANIZER:mailto:org@x.com\r\n"
        ."ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:att@x.com\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

    private const RECURRING = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:meeting-1\r\n"
        ."DTSTART:20260302T090000Z\r\nDTEND:20260302T100000Z\r\nRRULE:FREQ=DAILY;COUNT=5\r\n"
        ."ORGANIZER:mailto:org@x.com\r\nATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:att@x.com\r\nEND:VEVENT\r\n";

    protected function setUp(): void
    {
        // Notices and warnings must not be swallowed.
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
    }

    private static function message(string $method, string $body): Message
    {
        $message = new Message();
        $message->component = 'VEVENT';
        $message->method = $method;
        $message->uid = 'meeting-1';
        // A REPLY comes from the attendee, a REQUEST or CANCEL from the organizer.
        $message->sender = 'REPLY' === $method ? 'mailto:att@x.com' : 'mailto:org@x.com';
        $message->recipient = 'REPLY' === $method ? 'mailto:org@x.com' : 'mailto:att@x.com';
        $message->message = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nMETHOD:$method\r\n".$body."END:VCALENDAR\r\n"
        );

        return $message;
    }

    public function testReplyWithoutPartstatDefaultsToNeedsAction(): void
    {
        $existing = Reader::read(self::EXISTING);
        $result = (new Broker())->processMessage(self::message('REPLY',
            "BEGIN:VEVENT\r\nUID:meeting-1\r\nDTSTART:20260302T090000Z\r\nORGANIZER:mailto:org@x.com\r\n"
            ."ATTENDEE:mailto:att@x.com\r\nEND:VEVENT\r\n"
        ), $existing);

        self::assertInstanceOf(VCalendar::class, $result);
        self::assertSame('NEEDS-ACTION', (string) $result->VEVENT->ATTENDEE['PARTSTAT']);
        self::assertSame('2.0', (string) $result->VEVENT->ATTENDEE['SCHEDULE-STATUS']);
    }

    public function testReplyWithoutAttendeeIsIgnored(): void
    {
        $existing = Reader::read(self::EXISTING);
        $result = (new Broker())->processMessage(self::message('REPLY',
            "BEGIN:VEVENT\r\nUID:meeting-1\r\nDTSTART:20260302T090000Z\r\nORGANIZER:mailto:org@x.com\r\n"
            ."END:VEVENT\r\n"
        ), $existing);

        self::assertInstanceOf(VCalendar::class, $result);
        self::assertCount(1, $result->VEVENT->select('ATTENDEE'));
        self::assertSame('NEEDS-ACTION', (string) $result->VEVENT->ATTENDEE['PARTSTAT']);
    }

    public function testCancelOfAnInstanceWithoutMaster(): void
    {
        $existing = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n"
            ."BEGIN:VEVENT\r\nUID:meeting-1\r\nRECURRENCE-ID:20260303T090000Z\r\nDTSTART:20260303T090000Z\r\n"
            ."ORGANIZER:mailto:org@x.com\r\nATTENDEE:mailto:att@x.com\r\nEND:VEVENT\r\n"
            ."BEGIN:VEVENT\r\nUID:meeting-1\r\nRECURRENCE-ID:20260304T090000Z\r\nDTSTART:20260304T090000Z\r\n"
            ."ORGANIZER:mailto:org@x.com\r\nATTENDEE:mailto:att@x.com\r\nEND:VEVENT\r\n"
            ."END:VCALENDAR\r\n"
        );
        $message = self::message('CANCEL',
            "BEGIN:VEVENT\r\nUID:meeting-1\r\nRECURRENCE-ID:20260303T090000Z\r\nDTSTART:20260303T090000Z\r\n"
            ."SEQUENCE:1\r\nORGANIZER:mailto:org@x.com\r\nATTENDEE:mailto:att@x.com\r\nEND:VEVENT\r\n"
        );
        $message->sequence = 1;
        $result = (new Broker())->processMessage($message, $existing);

        self::assertInstanceOf(VCalendar::class, $result);
        $vevents = $result->select('VEVENT');
        self::assertCount(2, $vevents);
        self::assertSame('20260303T090000Z', (string) $vevents[0]->{'RECURRENCE-ID'});
        self::assertSame('CANCELLED', (string) $vevents[0]->STATUS);
        self::assertSame('1', (string) $vevents[0]->SEQUENCE);
        self::assertSame('20260304T090000Z', (string) $vevents[1]->{'RECURRENCE-ID'});
        self::assertFalse(isset($vevents[1]->STATUS));
    }

    public function testCancelOfTheOnlyInstanceWithoutMasterKeepsAnEvent(): void
    {
        $existing = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n"
            ."BEGIN:VEVENT\r\nUID:meeting-1\r\nRECURRENCE-ID:20260303T090000Z\r\nDTSTART:20260303T090000Z\r\n"
            ."ORGANIZER:mailto:org@x.com\r\nATTENDEE:mailto:att@x.com\r\nEND:VEVENT\r\n"
            ."END:VCALENDAR\r\n"
        );
        $message = self::message('CANCEL',
            "BEGIN:VEVENT\r\nUID:meeting-1\r\nRECURRENCE-ID:20260303T090000Z\r\nDTSTART:20260303T090000Z\r\n"
            ."SEQUENCE:1\r\nORGANIZER:mailto:org@x.com\r\nATTENDEE:mailto:att@x.com\r\nEND:VEVENT\r\n"
        );
        $message->sequence = 1;
        $result = (new Broker())->processMessage($message, $existing);

        self::assertInstanceOf(VCalendar::class, $result);
        self::assertCount(1, $result->select('VEVENT'));
        self::assertSame('CANCELLED', (string) $result->VEVENT->STATUS);
        self::assertSame('1', (string) $result->VEVENT->SEQUENCE);
    }

    #[DataProvider('periodRecurrenceIds')]
    public function testPeriodRecurrenceIdIsInvalidData(string $method, string $existing, string $message): void
    {
        $this->expectException(InvalidDataException::class);
        (new Broker())->processMessage(self::message($method, $message), Reader::read($existing));
    }

    public static function periodRecurrenceIds(): array
    {
        $periodOverride = "BEGIN:VEVENT\r\nUID:meeting-1\r\nRECURRENCE-ID;VALUE=PERIOD:20260303T090000Z/PT1H\r\n"
            ."DTSTART:20260303T090000Z\r\nORGANIZER:mailto:org@x.com\r\nATTENDEE:mailto:att@x.com\r\nEND:VEVENT\r\n";
        $instance = "BEGIN:VEVENT\r\nUID:meeting-1\r\nRECURRENCE-ID:20260303T090000Z\r\nDTSTART:20260303T090000Z\r\n"
            ."SEQUENCE:1\r\nORGANIZER:mailto:org@x.com\r\nATTENDEE;PARTSTAT=ACCEPTED:mailto:att@x.com\r\nEND:VEVENT\r\n";
        $stored = self::RECURRING.$periodOverride."END:VCALENDAR\r\n";

        return [
            'REQUEST onto a period override' => ['REQUEST', $stored, $instance],
            'REPLY onto a period override' => ['REPLY', $stored, $instance],
            'CANCEL onto a period override' => ['CANCEL', $stored, $instance],
            'REPLY with a period RECURRENCE-ID' => ['REPLY', self::RECURRING."END:VCALENDAR\r\n", $periodOverride],
            'CANCEL with a period RECURRENCE-ID' => ['CANCEL', self::RECURRING."END:VCALENDAR\r\n", $periodOverride],
        ];
    }

    #[DataProvider('nonDateMasterDtStarts')]
    public function testCancelOntoAMasterWithANonDateDtstartIsInvalidData(string $dtStart): void
    {
        $stored = str_replace("DTSTART:20260302T090000Z\r\n", $dtStart."\r\n", self::RECURRING)."END:VCALENDAR\r\n";
        $instance = "BEGIN:VEVENT\r\nUID:meeting-1\r\nRECURRENCE-ID:20260303T090000Z\r\nDTSTART:20260303T090000Z\r\n"
            ."SEQUENCE:1\r\nORGANIZER:mailto:org@x.com\r\nATTENDEE:mailto:att@x.com\r\nEND:VEVENT\r\n";

        $this->expectException(InvalidDataException::class);
        (new Broker())->processMessage(self::message('CANCEL', $instance), Reader::read($stored));
    }

    public static function nonDateMasterDtStarts(): array
    {
        return [
            'TEXT' => ['DTSTART;VALUE=TEXT:tomorrow'],
            'PERIOD' => ['DTSTART;VALUE=PERIOD:20260302T090000Z/PT1H'],
        ];
    }

    public function testParseEventWithNonAddressOrganizer(): void
    {
        $vcal = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:meeting-1\r\nDTSTART:20260302T090000Z\r\n"
            ."ORGANIZER;VALUE=PERIOD:20260302T090000Z/PT1H\r\nATTENDEE:mailto:att@x.com\r\n"
            ."END:VEVENT\r\nEND:VCALENDAR\r\n"
        );

        self::assertSame([], (new Broker())->parseEvent($vcal, 'mailto:org@x.com'));
    }

    public function testParseEventWithNonAddressAttendee(): void
    {
        $vcal = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:meeting-1\r\nDTSTART:20260302T090000Z\r\n"
            ."ORGANIZER:mailto:org@x.com\r\nATTENDEE;VALUE=PERIOD:20260302T090000Z/PT1H\r\n"
            ."ATTENDEE:mailto:att@x.com\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );

        $messages = (new Broker())->parseEvent($vcal, 'mailto:org@x.com');

        $recipients = array_map(static fn (Message $message): string => $message->recipient, $messages);
        self::assertSame(['mailto:att@x.com'], $recipients);
    }

    /**
     * A property named VEVENT is filed with the events; it is not one.
     *
     * @return array<string, array{string, string}>
     */
    public static function propertiesNamedLikeComponents(): array
    {
        return [
            'VEVENT in the calendar' => ["VEVENT:x\r\n", ''],
            'VTIMEZONE in the calendar' => ["VTIMEZONE:x\r\n", ''],
            'VALARM in the event' => ['', "VALARM:x\r\n"],
        ];
    }

    #[DataProvider('propertiesNamedLikeComponents')]
    public function testPropertyNamedLikeAComponentIsNotAnEvent(string $calendarLine, string $eventLine): void
    {
        $event = static fn (string $start) => "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n".$calendarLine."BEGIN:VEVENT\r\nUID:meeting-1\r\n"
            ."DTSTART:$start\r\nDTEND:20260302T100000Z\r\nSUMMARY:s\r\nORGANIZER:mailto:org@x.com\r\n"
            ."ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:att@x.com\r\n".$eventLine."BEGIN:VALARM\r\nACTION:EMAIL\r\nTRIGGER:-PT5M\r\n"
            ."DESCRIPTION:d\r\nSUMMARY:s\r\nATTENDEE:mailto:org@x.com\r\nEND:VALARM\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $broker = new Broker();

        $messages = $broker->parseEvent($event('20260302T090000Z'), 'mailto:org@x.com', $event('20260302T080000Z'));
        self::assertCount(1, $messages);
        self::assertSame('REQUEST', $messages[0]->method);

        $cancel = $broker->parseEvent(str_replace('ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:att@x.com', 'ATTENDEE:mailto:other@x.com', $event('20260302T090000Z')), 'mailto:org@x.com', $event('20260302T090000Z'));
        self::assertSame('CANCEL', $cancel[0]->method);
        self::assertSame('s', (string) $cancel[0]->message->VEVENT->SUMMARY);

        $reply = $broker->parseEvent(str_replace('ATTENDEE;PARTSTAT=NEEDS-ACTION', 'ATTENDEE;PARTSTAT=ACCEPTED', $event('20260302T090000Z')), 'mailto:att@x.com', $event('20260302T090000Z'));
        self::assertSame('REPLY', $reply[0]->method);

        $body = str_replace(["BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", "END:VCALENDAR\r\n"], '', $event('20260302T090000Z'));
        $stored = $broker->processMessage(self::message('REQUEST', $body), Reader::read($event('20260302T080000Z')));
        self::assertInstanceOf(VCalendar::class, $stored);
        // The other children of the stored object are kept.
        self::assertSame(substr_count($calendarLine.$eventLine, ':x'), substr_count($stored->serialize(), ':x'));
        foreach ([$messages[0], $cancel[0], $reply[0]] as $message) {
            self::assertStringNotContainsString("\r\nVTIMEZONE:x", $message->message->serialize());
        }
        self::assertCount(1, $cancel[0]->message->VEVENT->select('VALARM'));
        self::assertSame('20260302T090000Z', (string) $stored->getBaseComponent('VEVENT')->DTSTART);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function propertyNames(): iterable
    {
        foreach (['UID', 'RRULE', 'RDATE', 'EXDATE', 'DTEND', 'DURATION', 'STATUS', 'TRANSP', 'SEQUENCE', 'SUMMARY', 'ORGANIZER', 'ATTENDEE', 'dtstamp'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('propertyNames')]
    public function testAMessageWithAComponentNamedAsAPropertyIsRefused(string $name): void
    {
        $component = "BEGIN:$name\r\nEND:$name\r\n";
        $alarm = "BEGIN:VALARM\r\nACTION:DISPLAY\r\nTRIGGER:-PT5M\r\n{$component}END:VALARM\r\n";
        foreach (['REQUEST', 'CANCEL'] as $method) {
            foreach ([$component, $alarm] as $lines) {
                $body = str_replace(["BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", "END:VCALENDAR\r\n", 'END:VEVENT'], ['', '', $lines.'END:VEVENT'], self::EXISTING);
                foreach ([null, Reader::read(self::EXISTING)] as $stored) {
                    $before = $stored?->serialize();
                    try {
                        (new Broker())->processMessage(self::message($method, $body), $stored);
                        self::fail("The $method was accepted.");
                    } catch (ITipException $e) {
                        self::assertSame('The message has a component with the name of a property.', $e->getMessage());
                    }
                    self::assertSame($before, $stored?->serialize());
                }
            }
        }
    }

    /**
     * A copy stored before such messages were refused can be answered and
     * deleted.
     */
    #[DataProvider('propertyNames')]
    public function testAStoredComponentNamedAsAPropertyIsNotSent(string $name): void
    {
        $component = "BEGIN:$name\r\nEND:$name\r\n";
        $stored = str_replace('END:VEVENT', $component.'END:VEVENT', self::EXISTING);
        $object = Reader::read($stored);
        $before = $object->serialize();

        $declined = (new Broker())->parseEvent(null, 'mailto:att@x.com', $object);
        self::assertSame(['REPLY'], array_column($declined, 'method'));
        self::assertSame($before, $object->serialize());

        $accepted = (new Broker())->parseEvent(str_replace('NEEDS-ACTION', 'ACCEPTED', $stored), 'mailto:att@x.com', $stored);
        self::assertSame(['REPLY'], array_column($accepted, 'method'));

        $invited = (new Broker())->parseEvent($stored, 'mailto:org@x.com');
        self::assertSame(['REQUEST'], array_column($invited, 'method'));
        foreach ([...$declined, ...$accepted, ...$invited] as $message) {
            self::assertStringNotContainsString("BEGIN:$name", $message->message->serialize());
        }
    }

    public function testAnEventWithoutUidIsRefused(): void
    {
        $this->expectException(ITipException::class);
        $this->expectExceptionMessage('An event MUST have a UID property.');
        (new Broker())->parseEvent(str_replace("UID:meeting-1\r\n", '', self::EXISTING), 'mailto:org@x.com');
    }

    public function testAnExceptionWhoseRecurrenceIdIsAComponentIsNotTakenForTheMaster(): void
    {
        $exception = str_replace(
            ["BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", "END:VCALENDAR\r\n", 'DTSTART:20260302T09'],
            ['', '', "BEGIN:RECURRENCE-ID\r\nEND:RECURRENCE-ID\r\nDTSTART:20260303T08"],
            self::EXISTING
        );
        $calendar = self::RECURRING.$exception."END:VCALENDAR\r\n";

        $invited = (new Broker())->parseEvent($calendar, 'mailto:org@x.com');
        $declined = (new Broker())->parseEvent(null, 'mailto:att@x.com', $calendar);

        self::assertCount(1, $invited);
        self::assertCount(1, $invited[0]->message->VEVENT);
        self::assertSame('20260302T090000Z', (string) $invited[0]->message->VEVENT->DTSTART);
        self::assertSame('FREQ=DAILY;COUNT=5', (string) $invited[0]->message->VEVENT->RRULE);
        self::assertCount(1, $declined);
        self::assertSame('20260302T090000Z', (string) $declined[0]->message->VEVENT->DTSTART);

        // No other event is left.
        $alone = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n".$exception."END:VCALENDAR\r\n";
        self::assertSame([], (new Broker())->parseEvent($alone, 'mailto:org@x.com'));
        self::assertSame([], (new Broker())->parseEvent(null, 'mailto:att@x.com', $alone));
    }
}
