<?php

namespace Sabre\VObject\ITip;

use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Property;
use Sabre\VObject\Reader;

/**
 * The messages to several attendees hold the same events: each message, and
 * the calendar they come from, can be changed without changing the others.
 */
class BrokerMessagesIsolationTest extends TestCase
{
    private const ORGANIZER = 'mailto:organizer@example.org';

    private static function calendar(): VCalendar
    {
        $attendees = static fn (string ...$names) => implode('', array_map(
            static fn ($name) => "ATTENDEE;SCHEDULE-STATUS=1.2:mailto:$name@example.org\r\n",
            $names
        ));
        $event = static fn (string $start, string $lines) => "BEGIN:VEVENT\r\nUID:x\r\nDTSTAMP:20260101T000000Z\r\n"
            ."DTSTART;TZID=Europe/Paris:$start\r\nORGANIZER;SCHEDULE-STATUS=1.1:mailto:organizer@example.org\r\n$lines"
            ."BEGIN:VALARM\r\nACTION:EMAIL\r\nATTENDEE:mailto:organizer@example.org\r\nTRIGGER:-PT5M\r\nEND:VALARM\r\nEND:VEVENT\r\n";

        return Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:x\r\n"
            ."BEGIN:VTIMEZONE\r\nTZID:Europe/Paris\r\nBEGIN:STANDARD\r\nDTSTART:19700101T000000\r\nTZOFFSETFROM:+0100\r\nTZOFFSETTO:+0100\r\nEND:STANDARD\r\nEND:VTIMEZONE\r\n"
            .$event('20260101T100000', "RRULE:FREQ=DAILY\r\nEXDATE;TZID=Europe/Paris:20260109T100000\r\nSUMMARY:series\r\n".$attendees('a', 'b', 'c', 'd'))
            .$event('20260102T120000', "RECURRENCE-ID;TZID=Europe/Paris:20260102T100000\r\nSUMMARY:moved\r\n".$attendees('a', 'b'))
            .$event('20260103T120000', "RECURRENCE-ID:20260103T090000Z\r\nSUMMARY:moved too\r\n".$attendees('a', 'c', 'd', 'e'))
            ."END:VCALENDAR\r\n");
    }

    /**
     * @return array<string, Message>
     */
    private static function messages(VCalendar $calendar): array
    {
        $messages = [];
        foreach ((new Broker())->parseEvent($calendar, self::ORGANIZER) as $message) {
            $messages[$message->recipient] = $message;
        }

        return $messages;
    }

    public function testContents(): void
    {
        $contents = [];
        foreach (self::messages(self::calendar()) as $recipient => $message) {
            foreach ($message->message->VEVENT as $event) {
                self::assertSame($recipient, (string) $event->VALARM->ATTENDEE);
                $contents[$recipient][] = $event->SUMMARY.' '.$event->EXDATE.' '.count($event->ATTENDEE)
                    .(isset($event->ATTENDEE[0]['SCHEDULE-STATUS']) ? ' status' : '').' '.$event->ATTENDEE[0]['PARTSTAT'];
            }
        }

        $series = 'series 20260109T100000';
        self::assertSame([
            'mailto:a@example.org' => [$series.' 4 NEEDS-ACTION', 'moved  2 status ', 'moved too  4 status '],
            'mailto:b@example.org' => [$series.',20260103T100000 4 NEEDS-ACTION', 'moved  2 status '],
            'mailto:c@example.org' => [$series.',20260102T100000 4 NEEDS-ACTION', 'moved too  4 status '],
            'mailto:d@example.org' => [$series.',20260102T100000 4 NEEDS-ACTION', 'moved too  4 status '],
            'mailto:e@example.org' => ['moved too  4 status '],
        ], $contents);
    }

    public function testAMessageIsIndependentOfTheOthers(): void
    {
        $calendar = self::calendar();
        $messages = self::messages($calendar);
        $serialize = static fn (Message $message) => $message->message->serialize();
        $before = array_map($serialize, $messages);
        $calendarBefore = $calendar->serialize();

        foreach ($messages as $recipient => $message) {
            foreach ($message->message->VEVENT as $event) {
                foreach ($event->children() as $child) {
                    if ($child instanceof Property) {
                        $child['X-PARAM'] = 'changed';
                    }
                }
                foreach ($event->ATTENDEE as $attendee) {
                    $attendee['PARTSTAT'] = 'DECLINED';
                }
                $event->VALARM->TRIGGER->setValue('-PT1H');
                $event->add('ATTENDEE', 'mailto:z@example.org');
            }
            $message->message->VTIMEZONE->STANDARD->TZOFFSETTO->setValue('+0200');

            self::assertNotSame($before[$recipient], $serialize($message));
            unset($before[$recipient]);
            self::assertSame($before, array_map($serialize, array_intersect_key($messages, $before)));
        }
        self::assertSame($calendarBefore, $calendar->serialize());
    }

    public function testTheMessagesAreIndependentOfTheCalendar(): void
    {
        $calendar = self::calendar();
        $messages = self::messages($calendar);
        $before = array_map(static fn (Message $message) => $message->message->serialize(), $messages);

        foreach ($calendar->VEVENT as $event) {
            foreach ($event->ATTENDEE as $attendee) {
                $attendee['SCHEDULE-STATUS'] = '2.0';
            }
            $event->SUMMARY = 'changed';
        }
        $calendar->VTIMEZONE->STANDARD->TZOFFSETTO->setValue('+0200');

        self::assertSame($before, array_map(static fn (Message $message) => $message->message->serialize(), $messages));
    }

    /**
     * A date of an event that is not valid is the error to report, also when
     * one of its attendees cannot be read either.
     */
    public function testInvalidDateOfAnExcludedInstance(): void
    {
        $attendees = "ATTENDEE:mailto:a@example.org\r\nATTENDEE:mailto:b@example.org\r\nATTENDEE:mailto:c@example.org\r\n";
        $calendar = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:x\r\n"
            ."BEGIN:VEVENT\r\nUID:x\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260101T100000Z\r\nRRULE:FREQ=DAILY\r\n"
            ."ORGANIZER:mailto:organizer@example.org\r\n{$attendees}BEGIN:ATTENDEE\r\nX-A:1\r\nEND:ATTENDEE\r\nEND:VEVENT\r\n"
            ."BEGIN:VEVENT\r\nUID:x\r\nDTSTAMP:20260101T000000Z\r\nRECURRENCE-ID:\r\nDTSTART:20260102T110000Z\r\n"
            ."ORGANIZER:mailto:organizer@example.org\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n");

        $this->expectException(InvalidDataException::class);
        (new Broker())->parseEvent($calendar, self::ORGANIZER);
    }
}
